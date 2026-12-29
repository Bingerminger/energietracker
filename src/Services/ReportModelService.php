<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\Pdf\Chart;

/**
 * v3.4.0 (F1025) — Das Datenmodell des Jahresberichts.
 *
 * Eine Quelle für PDF (PdfReportService) und Druckansicht (report-print.js,
 * über GET /api/reports/yearly → `model`). Das Modell trägt Zahlen für die
 * Grafiken UND die fertigen Sätze in der Sprache der Anfrage — beide Ausgaben
 * zeigen so dieselben Texte.
 *
 * Zielgruppe: Menschen ohne Technikhintergrund. Vorne das Wichtigste (große
 * Zahlen, vier Ampeln, die drei wichtigsten Aufgaben), dann was sich gelohnt
 * hat, was zu tun ist, Fristen, Geld, je Verbrauchsart eine Seite und
 * Themenseiten, die nur mit Daten erscheinen. Die heutigen Monatstabellen
 * stehen als Anhang „Zahlen im Detail“ (`detail`).
 *
 * Zeitbezug: das Kalenderjahr (Standard Vorjahr). Was sich nur „Stand heute“
 * sagen lässt (Saldo, Fristen, Aufgaben), trägt `as_of_today` und erscheint
 * im Bericht in einem Kasten mit dem Datum.
 *
 * Jede Sektion ist einzeln abgesichert: Wirft ein Dienst, fehlt diese Sektion
 * (Name in `errors`), der Bericht entsteht trotzdem — wie im SummaryService.
 *
 * Summen nur über Zähler, die in Summen zählen (MeterService::countsInTotals):
 * Subzähler und Speicher- bzw. Wärmemengenzähler stehen als „davon“ daneben.
 */
final class ReportModelService
{
    public const VERSION = 1;
    /** Verlauf in den Kacheln: so viele Jahre bis einschließlich Berichtsjahr. */
    public const HISTORY_YEARS = 3;
    /** Fristen und Termine: so weit voraus. */
    public const AGENDA_DAYS = 365;

    /** @var array<string,array> */
    private array $rowCache = [];
    /** @var list<string> */
    private array $errors = [];
    /** @var array<string,true> */
    private array $terms = [];
    /** @var array<string,true> */
    private array $sources = [];
    private string $today = '';
    private int $year = 0;

    public function __construct(
        private MeterService $meters,
        private ConsumptionService $consumption,
        private ContractService $contracts,
        private SettingsService $settings,
        private I18nService $i18n,
        private BenchmarkService $benchmark,
        private RecommendationService $recommendations,
        private ReportAdviceService $advice,
        private ?AgendaService $agenda = null,
        private ?PvSummaryService $pv = null,
        private ?HeatPumpService $heatPumps = null,
        private ?FlexibilityService $flexibility = null,
        private ?EvccService $evcc = null,
        private ?EvChargingReportService $evReport = null,
        private ?TenancyService $tenancies = null,
        private ?TenancyBudgetService $tenancyBudget = null,
        private ?Co2SplitService $co2Split = null,
        private ?BillService $bills = null,
        private ?TariffSwitchService $tariffSwitch = null,
        private ?DeliveryService $deliveries = null,
        private ?ForecastService $forecasts = null,
    ) {}

    /** v3.6.0 (F1030) — Abrechnungsperioden (nachträglich: entsteht nach BillService). */
    private ?BillingPeriodService $billing = null;

    public function attachBillingPeriods(BillingPeriodService $billing): void
    {
        $this->billing = $billing;
    }

    /** v3.6.0 — Seite „Flexibilität“ (Ampel, Hebel, Zeitfenster); nachträglich wie die Abrechnungsperioden. */
    private ?FlexibilityInsightService $flexInsights = null;
    /** Auswertung des Berichtsjahres aus flexFacts(), für die Seite wiederverwendet. */
    private ?array $flexAnalysis = null;

    public function attachFlexInsights(FlexibilityInsightService $insights): void
    {
        $this->flexInsights = $insights;
    }

    /**
     * v3.6.0 (F1030, #33) — je Art mit Rechnungsprüfung eine Tabelle der
     * Abrechnungsperioden, die im Berichtsjahr enden (Rechnungsjahr = Jahr des
     * Periodenendes, wie Co2SplitService): Periode, Grundlage, Menge, Kosten,
     * Abschläge, Saldo. Die übrigen Seiten bleiben Kalenderjahr — artübergreifende
     * Summen passten sonst nicht zusammen.
     *
     * @return list<array<string,mixed>>
     */
    private function billingSection(array $utilities): array
    {
        $out = [];
        $nf = fn(float $v, int $d) => $this->i18n->number($v, $d);
        foreach ($utilities as $u) {
            if (!Utilities::supportsBillCheck($u)) continue;
            $data = $this->billing->forUtility($u, false, $this->today);
            $qk = (string)$data['unit_key']; $dec = $this->decimals($u);
            $rows = []; $sum = ['q' => 0.0, 'cost' => 0.0, 'bonus' => 0.0, 'adv' => 0.0, 'bal' => 0.0];
            $running = false; $partial = false; $items = []; $missing = false;
            $dayNotes = [];   // v3.14.0 (Paket D4b, W2-50)
            $noPrice = $this->i18n->t('priceMissing.short');
            foreach ($data['periods'] as $p) {
                if ((int)substr((string)$p['until'], 0, 4) !== $this->year) continue;
                $name = $p['label'] ?? ($this->i18n->date((string)$p['from']) . '–' . $this->i18n->date((string)$p['until']));
                // v3.14.0 (Paket D4b, W2-50) — Tage ohne Arbeitspreis in der Periode: ein Satz je Periode unter der Tabelle (Kosten
                // und Saldo zählen nur die Tage mit Preis)
                $pmd = empty($p['price_missing']) ? (int)($p['price_missing_days'] ?? 0) : 0;
                if ($pmd > 0) $dayNotes[] = $this->i18n->tp('report.money.priceMissingDays', $pmd, ['label' => $this->i18n->utilityLabel($u), 'year' => $name]);
                if (!empty($p['running'])) { $name .= ' *'; $running = true; }
                elseif (empty($p['complete'])) { $name .= ' †'; $partial = true; }
                // v3.13.0 (Paket K3) — Preis fehlt wie in Abrechnungsjahr, Oberfläche und KI: kein Kosten- und kein Saldobetrag
                $pm = !empty($p['price_missing']);
                if ($pm) { $name .= ' ‡'; $missing = true; }
                // v3.7.0 (#33) — Kosten ohne Bonus wie die Kachel, der Bonus als eigene Spalte:
                // Saldo = Kosten − Bonus − Abschläge (− zusätzliche Abschlagszahlungen)
                $bonus = (float)($p['bonus'] ?? 0);
                $rows[] = [$name, $this->i18n->t($p['source'] === 'bill' ? 'report.billing.sourceBill' : 'report.billing.sourceAnchor'),
                           $nf((float)($p[$qk] ?? 0), $dec), $pm ? $noPrice : $nf((float)$p['cost'] + $bonus, 2), $nf($bonus, 2),
                           $nf((float)$p['advances'], 2), $pm ? $noPrice : $nf((float)$p['balance'], 2)];
                $sum['q'] += (float)($p[$qk] ?? 0); $sum['cost'] += (float)$p['cost'] + $bonus; $sum['bonus'] += $bonus;
                $sum['adv'] += (float)$p['advances']; $sum['bal'] += (float)$p['balance'];
                foreach ((array)($p['bonus_items'] ?? []) as $b) $items[] = $b;
            }
            if ($rows === []) continue;
            $notes = [$this->i18n->t('report.billing.note')];
            if ($running) $notes[] = $this->i18n->t('report.billing.running', ['date' => $this->i18n->date($this->today)]);
            if ($partial) $notes[] = $this->i18n->t('report.billing.partial');
            if ($missing) $notes[] = '‡ ' . $this->i18n->t('priceMissing.period');
            foreach ($dayNotes as $n) $notes[] = $n;   // v3.14.0 (Paket D4b, W2-50)
            if ($items !== []) $notes[] = $this->bonusSentence($items);
            $out[] = ['utility' => $u, 'label' => $this->i18n->utilityLabel($u),
                      'head' => [$this->i18n->t('report.billing.period'), $this->i18n->t('report.billing.source'), self::unit($u),
                                 $this->i18n->t('report.tableCost'), $this->i18n->t('report.billing.bonus'),
                                 $this->i18n->t('report.billing.advances'), $this->i18n->t('report.billing.balance')],
                      'rows' => $rows,
                      'total' => [$this->i18n->t('report.appendix.total'), '', $nf($sum['q'], $dec), $missing ? $noPrice : $nf($sum['cost'], 2), $nf($sum['bonus'], 2),
                                  $nf($sum['adv'], 2), $missing ? $noPrice : $nf($sum['bal'], 2)],
                      'notes' => $notes, 'numeric_from' => 2];
        }
        return $out;
    }

    /**
     * @param array{utilities?:?list<string>,detail?:bool,billing?:bool,today?:string} $opts
     * @return array<string,mixed>
     */
    public function build(int $year, array $opts = []): array
    {
        // v3.12.0 — mit `today` rechnen auch Monatszeilen, Prognosen und Tanks an diesem Tag (bis v3.11 am echten Datum)
        return $this->consumption->atDate(is_string($opts['today'] ?? null) ? $opts['today'] : null, fn() => $this->buildOn($year, $opts));
    }

    /**
     * @param array{utilities?:?list<string>,detail?:bool,billing?:bool,today?:string} $opts
     * @return array<string,mixed>
     */
    private function buildOn(int $year, array $opts): array
    {
        $this->rowCache = []; $this->errors = []; $this->terms = []; $this->sources = []; $this->flexAnalysis = null;
        $this->today = (string)($opts['today'] ?? date('Y-m-d'));
        $this->year = $year;
        $utilities = $this->reportUtilities($opts['utilities'] ?? null);
        $consumptionU = array_values(array_filter($utilities, fn($u) => Utilities::accountingKind($u) === 'consumption'));

        // Jahreswerte je Art für das Berichtsjahr und die Jahre davor
        $years = range($year - self::HISTORY_YEARS + 1, $year);
        $yd = [];
        foreach ($utilities as $u) foreach (array_merge([$year - 1], $years) as $y) $yd[$u][$y] ??= $this->safe("year.$u", fn() => $this->yearData($u, $y), $this->emptyYear());

        $pvYear = in_array('pv_erzeugung', $utilities, true) || in_array('pv_einspeisung', $utilities, true)
            ? $this->safe('pv', fn() => $this->pvYears(), []) : [];
        $totals = $this->totals($consumptionU, $yd, $years);
        $contracts = $this->safe('contracts', fn() => $this->contractFacts($utilities), []);
        $agenda = $this->safe('agenda', fn() => $this->agendaEvents($utilities), []);
        $tenancy = $this->safe('tenancy', fn() => $this->tenancyFacts(), null);
        $hp = $this->safe('heatPump', fn() => $this->heatPumpFacts($utilities), []);
        $flex = $this->safe('flexibility', fn() => $this->flexFacts($utilities), null);
        $ev = $this->safe('ev', fn() => $this->evFacts($utilities), null);
        // v3.15.0 (zr2) — Regel der Kennzahl am Tag des Berichts (bis v3.14 an der echten Uhr)
        $eff = $this->safe('efficiency', fn() => $this->benchmark->efficiency($year, $this->today), []);

        $facts = [
            'year' => $year, 'today' => $this->today,
            'country' => (string)$this->settings->get('country', 'DE'),
            'contracts' => $contracts,
            'heating' => $this->heatingFacts($consumptionU, $yd),
            'anomalies' => $this->safe('anomalies', fn() => $this->anomalyFacts($consumptionU), []),
            'efficiency' => $this->efficiencyFacts($eff, $consumptionU, $yd),
            'heat_pumps' => $hp,
            'pv' => $this->pvFacts($pvYear[$year] ?? null, $contracts),
            'flex' => $flex['meters'] ?? [],
            'module3_eur' => $flex['module3_eur'] ?? 0.0,
            'tenancy' => $tenancy['budget'] ?? null,
            'co2_claim' => $tenancy['co2'] ?? null,
            'agenda' => $agenda,
            'bills' => $this->safe('bills', fn() => $this->billFacts($consumptionU), []),
            'baselines' => $this->safe('baselines', fn() => $this->baselineFacts($consumptionU, $yd), []),
            'ev' => $ev !== null ? $ev['facts'] : null,
            'totals' => $totals,
            'dismissed' => $this->recommendations->dismissedIds($this->today),
        ];
        $advice = $this->safe('advice', fn() => $this->advice->evaluate($facts), ['tasks' => [], 'successes' => [], 'infos' => [], 'lights' => []]);

        $pages = [];
        foreach ($consumptionU as $u) {
            $p = $this->safe("page.$u", fn() => $this->utilityPage($u, $yd, $eff, $pvYear[$year] ?? null), null);
            if ($p !== null) $pages[] = $p;
        }

        $model = [
            'version'       => self::VERSION,
            'year'          => $year,
            'today'         => $this->today,
            'today_text'    => $this->i18n->date($this->today),
            'lang'          => $this->i18n->locale(),
            'created_on'    => date('Y-m-d'),
            'location_name' => (string)$this->settings->get('location_name', ''),
            'options'       => ['utilities' => $opts['utilities'] ?? null, 'detail' => !empty($opts['detail'])],
            'texts'         => $this->noSuccessText($this->texts($year), $advice, $totals, $year),
            'utilities'     => array_map(fn($u) => $this->utilityInfo($u), $utilities),
            'headline'      => [
                'tiles'     => $this->tiles($totals, $pvYear, $years),
                'lights'    => $advice['lights'],
                'top_tasks' => array_slice($advice['tasks'], 0, 3),
            ],
            'successes'     => $advice['successes'],
            'tasks'         => $advice['tasks'],
            'infos'         => $advice['infos'],
            'agenda'        => $this->safe('agendaSection', fn() => $this->agendaSection($agenda, $contracts), ['events' => [], 'timelines' => []]),
            'money'         => $this->safe('money', fn() => $this->moneySection($consumptionU, $utilities, $yd, $totals, $contracts), null),
            'pages'         => $pages,
            'topics'        => [
                'pv'          => $this->safe('topic.pv', fn() => $this->pvTopic($pvYear, $contracts), null),
                'heat_pump'   => $this->safe('topic.heatPump', fn() => $this->heatPumpTopic($hp), null),
                'ev'          => $ev !== null ? $ev['topic'] : null,
                'flexibility' => $flex !== null ? $flex['topic'] : null,
                'tenancy'     => $tenancy !== null ? $tenancy['topic'] : null,
            ],
        ];
        if (!empty($opts['detail'])) {
            $model['appendix'] = $this->safe('appendix', fn() => $this->appendix($consumptionU, $utilities), []);
        }
        // v3.6.0 (F1030) — Anhang „Abrechnungsjahre“ (PDF mit `billing`); die
        // Druckansicht holt den Bericht immer mit Anhang und blendet ihn ein
        $model['options']['billing'] = !empty($opts['billing']);
        if ((!empty($opts['detail']) || !empty($opts['billing'])) && $this->billing !== null) {
            $model['billing'] = $this->safe('billing', fn() => $this->billingSection($utilities), []);
        }
        // v3.6.0 — Seite „Flexibilität“ (PDF mit `flex`); die Druckansicht holt
        // sie mit dem Anhang und zeigt sie auf Wunsch (`flex=1` in der Adresse)
        $model['options']['flex'] = !empty($opts['flex']);
        if ((!empty($opts['detail']) || !empty($opts['flex'])) && $this->flexInsights !== null) {
            $model['flex_page'] = $this->safe('flexPage', fn() => $this->flexPage($utilities), null);
        }
        $model['glossary'] = $this->glossary();
        $model['sources'] = $this->sourcesList();
        $model['errors'] = $this->errors;
        return $model;
    }

    // ── Grundlagen ───────────────────────────────────────────────────────

    /** Aktive Arten, auf Wunsch eingeschränkt (`?utilities=`); Reihenfolge der SSOT. */
    private function reportUtilities(?array $filter): array
    {
        $active = $this->settings->activeUtilities();   // v3.14.0 (O1) — eine Regel (SettingsService)
        $out = array_values(array_filter(Utilities::keys(), fn($u) => in_array($u, $active, true)));
        if ($filter !== null) $out = array_values(array_filter($out, fn($u) => in_array($u, $filter, true)));
        return $out;
    }

    /** @template T @param callable():T $fn @param T $fallback @return T */
    private function safe(string $name, callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            $this->errors[] = $name;
            return $fallback;
        }
    }

    private function rows(string $u, array $m): array
    {
        $key = $u . '|' . ($m['id'] ?? '');
        return $this->rowCache[$key] ??= $this->consumption->forMeter($u, $m);
    }

    /**
     * v3.7.0 (wirklichkeit-2, Schritt 3, N2) — Gütesperre einer Heizart: die erste
     * nicht bestandene eines Zählers, der in Summen zählt (AnomalyService::quality),
     * sonst null. Dann vergleicht der Bericht nicht witterungsbereinigt: Der
     * bereinigte Wert wäre vor allem der Fehler des Modells.
     *
     * @return array<string,mixed>|null
     */
    private function poorFit(string $u): ?array
    {
        if (!Utilities::isHgtRelevant($u) || Utilities::isDelivery($u)) return null;
        if (!array_key_exists($u, $this->poorFitCache)) {
            $this->poorFitCache[$u] = null;
            foreach ($this->rootMeters($u) as $m) {
                $q = $this->consumption->anomalyQuality($u, $this->rows($u, $m));
                if (($q['model_quality'] ?? null) === 'poor') { $this->poorFitCache[$u] = $q; break; }
            }
        }
        return $this->poorFitCache[$u];
    }

    /** @var array<string,?array> */
    private array $poorFitCache = [];

    /** Hinweis an der Stelle der witterungsbereinigten Vergleiche (N2). */
    private function poorFitNote(array $q): string
    {
        return $this->i18n->t('report.page.poorFit', ['pct' => $this->advice->share((float)$q['ratio'] * 100)]);
    }

    private static function valueField(string $u): string
    {
        return (Utilities::get($u)['consumption_unit'] ?? '') === 'kWh' ? 'kwh' : 'm3';
    }

    private static function unit(string $u): string
    {
        return (Utilities::get($u)['consumption_unit'] ?? '') === 'kWh' ? 'kWh' : 'm³';
    }

    private function decimals(string $u): int
    {
        return self::unit($u) === 'kWh' ? 0 : 1;
    }

    /** @return list<array> Zähler, die in Summen zählen */
    private function rootMeters(string $u): array
    {
        return array_values(array_filter($this->meters->list($u), fn($m) => MeterService::countsInTotals($m)));
    }

    /**
     * v3.13.0 (Paket vertrag, #40) — Ziele der erwarteten Kosten: die Zähler, die in Summen zählen; die
     * Mitglieder einer Gruppe mit Gruppenvertrag einmal als Gruppe, auch wenn sie Subzähler sind (dann rechnet
     * der Zähler davor nur den Rest, ihr Geld zählt wie im Jahr). Ohne solche Gruppe dieselbe Liste wie
     * rootMeters().
     * v3.13.0 (Paket K1) — dazu ein Subzähler mit eigenem Vertrag ohne Gruppe: Der Zähler davor rechnet nur den Rest
     * (Abzug an den Tagen dieses Vertrags), bis v3.12 fehlte das Geld des Subzählers in den erwarteten Kosten ganz.
     * Bei ihm zählt nur das Geld seiner Vertragstage (ownContractCost).
     *
     * @return list<array<string,mixed>>
     */
    private function forecastTargets(string $u): array
    {
        $out = []; $seen = [];
        foreach ($this->meters->list($u) as $m) {
            $gid = (string)($m['meter_group_id'] ?? '');
            $grouped = $gid !== '' && $this->consumption->contractScope($u, $m)[1] !== null;
            if (!MeterService::countsInTotals($m) && !$this->consumption->isDeductingSubmeter($u, $m)) continue;
            if ($grouped) {
                $g = isset($seen[$gid]) ? null : $this->meters->groupTarget($u, $gid);
                $seen[$gid] = true;
                if ($g !== null) $out[] = $g;
                continue;
            }
            $out[] = $m;
        }
        return $out;
    }

    private function emptyYear(): array
    {
        return ['value' => 0.0, 'cost' => 0.0, 'kwh_cost' => 0.0, 'co2' => 0.0, 'adj' => null, 'hdd' => 0.0,
                'months' => array_fill(1, 12, null), 'cost_months' => array_fill(1, 12, null), 'estimated' => array_fill(1, 12, false),
                'bonus' => 0.0, 'bonus_months' => [], 'coverage' => 0, 'has_contract' => false, 'priced' => false, 'adj_months' => 0, 'full_months' => 0,
                // v3.7.0 (#33) — Kosten ohne Bonus (Kacheln, Geld, Seiten) und die Boni einzeln
                'cost_gross' => 0.0, 'cost_months_gross' => array_fill(1, 12, null), 'bonus_items' => [],
                // v3.7.0 (#37) — Monate, die aus längeren Ablesungsabständen verteilt sind;
                // wirklichkeit-2: beide Jahresgrenzen in kurzen Abständen (Jahressumme exakt)
                'interpolated' => 0, 'interp_months' => [], 'bounds_measured' => true,
                // v3.9.0 (Skeptiker M2) — erfasste Tage je Monat (größter Wert über die Zähler)
                'days_months' => [],
                // v3.9.0 (Skeptiker R2-7) — Menge der Monate mit Preis (Vertrag oder eigene Kosten), für den Ø Arbeitspreis
                'value_priced' => 0.0, 'priced_months' => [],
                // v3.13.0 — in einem Monat fehlt einem Vertrag der Arbeitspreis
                'price_missing' => false];
    }

    /** Jahreswerte einer Art über die Zähler, die in Summen zählen. */
    private function yearData(string $u, int $y): array
    {
        $out = $this->emptyYear();
        $vf = self::valueField($u);
        $adj = 0.0; $adjN = 0;
        $missingDays = [];   // v3.14.0 (E22) — Monat → die meisten Tage ohne Preis eines Zählers (Teilmonate)
        $carried = [];   // v3.15.0 (b4c, #88) — JJJJ-MM → true: Monate mit übernommenem Monatspreis
        foreach ($this->rootMeters($u) as $m) {
            foreach ($this->rows($u, $m) as $r) {
                if ((int)($r['year'] ?? 0) !== $y) continue;
                $mo = (int)$r['month'];
                if ((int)($r['price_missing_days'] ?? 0) > 0) $missingDays[$mo] = max($missingDays[$mo] ?? 0, (int)$r['price_missing_days']);
                $v = (float)($r[$vf] ?? 0);
                $out['value'] += $v;
                $out['cost'] += (float)($r['cost'] ?? 0);
                $out['kwh_cost'] += (float)($r['kwh_cost'] ?? 0);
                $out['co2'] += (float)($r['co2_kg'] ?? 0);
                $out['hdd'] += (float)($r['hdd'] ?? 0);
                $out['months'][$mo] = ($out['months'][$mo] ?? 0.0) + $v;
                $out['cost_months'][$mo] = ($out['cost_months'][$mo] ?? 0.0) + (float)($r['cost'] ?? 0);
                // v3.7.0 (#33) — ohne Bonus: Kosten der Zeile plus ihr Bonus
                $out['cost_gross'] += (float)($r['cost'] ?? 0) + (float)($r['bonus_eur'] ?? 0);
                $out['cost_months_gross'][$mo] = ($out['cost_months_gross'][$mo] ?? 0.0) + (float)($r['cost'] ?? 0) + (float)($r['bonus_eur'] ?? 0);
                if ((int)($r['estimated_days'] ?? 0) > 0) $out['estimated'][$mo] = true;
                if ((float)($r['bonus_eur'] ?? 0) > 0) {
                    $out['bonus'] += (float)$r['bonus_eur'];
                    $out['bonus_months'][$mo] = ($out['bonus_months'][$mo] ?? 0.0) + (float)$r['bonus_eur'];
                    foreach ((array)($r['bonus_items'] ?? []) as $b) $out['bonus_items'][] = $b;
                }
                if (!empty($r['contract_id'])) $out['has_contract'] = true;
                // v3.6.0 — Kosten, die mitzählen: aus dem Vertrag oder (Heizöl,
                // Pellets) aus den Lieferungen, wie in der Übersicht
                if (!empty($r['contract_id']) || (Utilities::isDelivery($u) && (float)($r['cost'] ?? 0) != 0.0)) $out['priced'] = true;
                if (($r['heat_adjusted'] ?? null) !== null) { $adj += (float)$r['heat_adjusted']; $adjN++; }
                if (!empty($r['interpolated'])) $out['interp_months'][$mo] = true;
                if ((int)($r['days'] ?? 0) >= (int)date('t', mktime(0, 0, 0, $mo, 1, $y))) $out['full_months']++;
                $out['days_months'][$mo] = max($out['days_months'][$mo] ?? 0, (int)($r['days'] ?? 0));
                // v3.14.0 (Paket A1) — der Preis je Einheit auf der Menge, die der Vertrag rechnet: nach dem Wetter
                // verteilt ist das die Menge nach Tagen (`billed_kwh`), nicht der Monatswert. v3.15.0 (F1045) — ebenso nach der
                // Mengenaufteilung (`billed_by`)
                if (self::pricedRow($r)) { $out['value_priced'] += (!empty($r['distributed_by']) || !empty($r['billed_by'])) && $vf === 'kwh' ? ConsumptionService::billedQuantity($r) : $v; $out['priced_months'][$mo] = true; }
                // v3.13.0 — ein Monat, in dem ein Vertrag ohne Arbeitspreis rechnet (ConsumptionService::markPriceMissing)
                if (!empty($r['price_missing'])) $out['price_missing'] = true;
                // v3.15.0 (b4c, #88, E86) — Preise je Monat: ein vergangener Monat mit dem Preis eines früheren (der laufende ist
                // vorläufig und bleibt ungenannt, wie an der Saldo-Karte)
                if (isset($r['price_carried']) && empty($r['price_carried']['running'])) $carried[sprintf('%04d-%02d', $y, $mo)] = true;
            }
        }
        // v3.9.0 (F1032, #40) — Subzähler mit eigenem Vertrag: ihr Geld zählt (der Elternvertrag
        // rechnet nur den Rest), ihre Menge steckt im Elternzähler
        foreach ($this->meters->list($u) as $m) {
            if (MeterService::countsInTotals($m) || !$this->consumption->isDeductingSubmeter($u, $m)) continue;
            foreach ($this->rows($u, $m) as $r) {
                if ((int)($r['year'] ?? 0) !== $y || empty($r['contract_id'])) continue;
                $mo = (int)$r['month'];
                if ((int)($r['price_missing_days'] ?? 0) > 0) $missingDays[$mo] = max($missingDays[$mo] ?? 0, (int)$r['price_missing_days']);   // v3.14.0 (E22)
                // nur das Geld seiner Verträge (Tage ohne Vertrag rechnet der Elternzähler brutto)
                $loose = (float)($r['uncontracted_cost'] ?? 0);
                $c = (float)($r['cost'] ?? 0) - $loose; $b = (float)($r['bonus_eur'] ?? 0);
                $out['cost'] += $c;
                $out['kwh_cost'] += (float)($r['kwh_cost'] ?? 0) - $loose;
                // Monat ohne Preis am Elternzähler: die Menge des Subzählers gehört zu seinem Geld (R2-7)
                if (empty($out['priced_months'][$mo])) $out['value_priced'] += (float)($r[$vf] ?? 0);
                $out['cost_months'][$mo] = ($out['cost_months'][$mo] ?? 0.0) + $c;
                $out['cost_gross'] += $c + $b;
                $out['cost_months_gross'][$mo] = ($out['cost_months_gross'][$mo] ?? 0.0) + $c + $b;
                if ($b > 0) {
                    $out['bonus'] += $b;
                    $out['bonus_months'][$mo] = ($out['bonus_months'][$mo] ?? 0.0) + $b;
                    foreach ((array)($r['bonus_items'] ?? []) as $bi) $out['bonus_items'][] = $bi;
                }
                $out['has_contract'] = true;
                $out['priced'] = true;
                if (!empty($r['price_missing'])) $out['price_missing'] = true;   // v3.13.0
            }
        }
        // v3.13.0 — Preis fehlt in einem Monat des Jahres: Die Kosten der Art sind keine Verbrauchskosten (nur Grundpreis
        // oder ein Teil der Monate). Der Bericht nennt sie dann nicht (Kacheln, Kosten je Art und Monat, Seite) und sagt
        // „Preis fehlt“, wie Saldo-Karte, Abrechnungsjahr und KI (ReadTools::noPriceInYear). Bis dahin standen als
        // „Energiekosten“ nur der Grundpreis bzw. die Monate mit Preis da.
        if ($out['price_missing']) $out['priced'] = false;
        // v3.14.0 (E22) — Teilmonate ohne Preis zählen mit (Kosten der Tage mit Preis); ihre Tage ohne Preis (nur wenn welche)
        elseif ($missingDays !== []) $out['price_missing_days'] = (int)array_sum($missingDays);
        $out['coverage'] = count(array_filter($out['months'], fn($v) => $v !== null));
        $out['interpolated'] = count($out['interp_months']);
        // v3.7.0 (wirklichkeit-2) — mit verteilten Monaten: Liegen beide Jahresgrenzen
        // in kurzen Abständen (oder genau auf einer Ablesung), ist die Jahressumme
        // trotzdem die Differenz gemessener Stände
        if ($out['interpolated'] > 0) {
            foreach ($this->rootMeters($u) as $m) {
                if (!$this->consumption->boundaryMeasured($u, $m, sprintf('%d-01-01', $y))
                    || !$this->consumption->boundaryMeasured($u, $m, sprintf('%d-01-01', $y + 1))) { $out['bounds_measured'] = false; break; }
            }
        }
        $out['adj_months'] = $adjN;
        // witterungsbereinigt nur, wenn jeder Monat mit Verbrauch einen Wert hat
        // v3.7.0 (Schritt 3, N2) — und nur bei bestandener Gütesperre
        $out['adj'] = $adjN > 0 && $adjN >= $out['coverage'] && $out['coverage'] >= 12 && $this->poorFit($u) === null ? $adj : null;
        // v3.15.0 (b4c, #88, additiv, nur wenn gesetzt) — Monate des Jahres mit übernommenem Monatspreis
        if ($carried !== [] && !$out['price_missing']) { ksort($carried); $out['price_carried_months'] = array_keys($carried); }
        return $out;
    }

    /**
     * v3.7.0 (#37, wirklichkeit-2) — Ist die Jahressumme gemessen? Ja ohne verteilte
     * Monate, und mit verteilten Monaten, wenn beide Jahresgrenzen in kurzen
     * Abständen liegen. Vorjahresvergleiche der Summen („gemessen −X %“) nur dann;
     * Monatsvergleiche bleiben streng (verteilte Monate zählen dort nicht).
     */
    private static function yearExact(array $y): bool
    {
        return (int)$y['interpolated'] === 0 || !empty($y['bounds_measured']);
    }

    /**
     * Ø Arbeitspreis eines Jahres in ct je Einheit (nur der verbrauchsabhängige Teil) — null ohne Preis.
     * v3.9.0 (Skeptiker R2-7) — geteilt durch die Menge der Monate mit Preis: Monate ohne Vertrag
     * zählten bis dahin in die Menge, nicht ins Geld („Arbeitspreis im Mittel 332 ct/m³“, die
     * Vertragspreise lagen deutlich höher).
     */
    private static function priceCt(array $y): ?float
    {
        $q = (float)($y['value_priced'] ?? $y['value']);
        return $q > 0 && $y['kwh_cost'] > 0 ? $y['kwh_cost'] / $q * 100 : null;
    }

    /** Hat die Monatszeile einen Preis? Ein Vertrag oder eigene Kosten (Ablesepreis, Lieferungen). R2-7 */
    private static function pricedRow(array $r): bool
    {
        return !empty($r['contract_id']) || (float)($r['kwh_cost'] ?? 0) > 0;
    }

    private function utilityInfo(string $u): array
    {
        $hex = (string)(Utilities::get($u)['color'] ?? '#64748b');
        return [
            'utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'unit' => self::unit($u),
            'accounting_kind' => Utilities::accountingKind($u), 'color' => $hex,
            'print_color' => self::hex(Chart::printColor($hex)),
        ];
    }

    private static function hex(array $c): string
    {
        return sprintf('#%02x%02x%02x', $c[0], $c[1], $c[2]);
    }

    private function term(string ...$ids): void
    {
        foreach ($ids as $id) $this->terms[$id] = true;
    }

    // ── Summen und Kacheln ───────────────────────────────────────────────

    /**
     * Kosten, Verbrauch (Heizarten witterungsbereinigt, wo möglich) und CO₂ der
     * Verbrauchsarten. Kosten zählen aus dem Vertrag und — seit v3.6.0 —
     * bei Heizöl und Pellets aus den Lieferungen (`priced`); bis v3.5 fehlten
     * diese in der Kachel „Kosten“, obwohl die Übersicht sie zählte.
     * Preis- und Mengeneffekt je Art:
     *   Mengeneffekt = (Menge jetzt − Menge Vorjahr) × Ø Preis Vorjahr
     *   Preiseffekt  = Kostenänderung − Mengeneffekt
     */
    private function totals(array $consumptionU, array $yd, array $years): array
    {
        $y = $this->year; $p = $y - 1;
        $t = ['cost_now' => null, 'cost_prev' => null, 'cost_pct' => null, 'price_effect' => 0.0, 'volume_effect' => 0.0, 'cost_new' => [],
              'consumption_now' => null, 'consumption_prev' => null, 'consumption_pct' => null, 'consumption_adjusted' => false,
              'co2_now' => null, 'co2_prev' => null, 'co2_pct' => null,
              'history' => ['years' => $years, 'cost' => [], 'consumption' => [], 'co2' => []]];
        $cn = $cp = 0.0; $hasCost = false;
        $en = $ep = 0.0; $hasEnergy = false; $adjUsed = false;
        $energyRule = [];   // v3.12.0 — verglichene Arten → bereinigt ja/nein (für die Linie)
        $co2n = $co2p = $co2nCmp = 0.0;
        // v3.9.0 (Skeptiker M3) — der Vergleich nur über Arten mit Kosten in beiden Jahren; was neu
        // abgerechnet wird (etwa Wasser aus dem Vertrag der Rechnung), steht getrennt da. Bis dahin
        // verglich „+33 %“ alle Kosten jetzt mit den vergleichbaren des Vorjahres, und Preis- und
        // Mengeneffekt (−21 € und +197 €) gingen nicht in rund 806 € Mehrkosten auf
        $cnCmp = 0.0; $newCost = [];
        // v3.9.0 (Skeptiker M2, N17) — wie viele Monate beider Jahre erfasst sind
        $t['coverage_now'] = 0; $t['coverage_prev'] = 0;
        // v3.7.0 (#37) — stecken verteilte Monate im Vergleich, ist eine Ersparnis nicht „gemessen“
        $t['interpolated'] = false;
        $partlyPriced = false;   // v3.14.0 (Paket D4b) — eine Art mit Tagen ohne Arbeitspreis in einem der beiden Jahre
        foreach ($consumptionU as $u) {
            $now = $yd[$u][$y]; $prev = $yd[$u][$p];
            if ($now['priced'] && ((int)($now['price_missing_days'] ?? 0) > 0 || (int)($prev['price_missing_days'] ?? 0) > 0)) $partlyPriced = true;
            if (!self::yearExact($now) || !self::yearExact($prev)) $t['interpolated'] = true;
            if ($now['value'] > 0) $t['coverage_now'] = max($t['coverage_now'], (int)$now['coverage']);
            if ($prev['value'] > 0) $t['coverage_prev'] = max($t['coverage_prev'], (int)$prev['coverage']);
            // v3.9.0 (Skeptiker M2) — CO₂ wie Kosten und Verbrauch nur über ganze Jahre beider Seiten
            // (bis dahin „CO₂ 90 kg −97 % gegenüber 2025“ aus einem erfassten Monat)
            $co2n += $now['co2'];
            if ($now['coverage'] >= 12 && $prev['coverage'] >= 12) { $co2nCmp += $now['co2']; $co2p += $prev['co2']; }
            // v3.7.0 (#33) — Kosten ohne Bonus, wie die Kachel der Verbrauchsart: Eine
            // einmalige Gutschrift wäre sonst ein „Preiseffekt“ im Jahr danach
            if ($now['priced'] && $now['cost_gross'] != 0.0) {
                $cn += $now['cost_gross']; $hasCost = true;
                if ($prev['priced'] && $prev['value'] > 0 && $prev['coverage'] >= 12 && $now['coverage'] >= 12) {
                    $cnCmp += $now['cost_gross'];
                    $cp += $prev['cost_gross'];
                    $pp = $prev['cost_gross'] / $prev['value'];
                    $vol = ($now['value'] - $prev['value']) * $pp;
                    $t['volume_effect'] += $vol;
                    $t['price_effect'] += ($now['cost_gross'] - $prev['cost_gross']) - $vol;
                } elseif ($now['coverage'] >= 12) {
                    $newCost[$u] = $now['cost_gross'];
                }
            }
            if (self::unit($u) === 'kWh' && $now['value'] > 0 && $prev['value'] > 0 && $now['coverage'] >= 12 && $prev['coverage'] >= 12) {
                $useAdj = Utilities::isHgtRelevant($u) && $now['adj'] !== null && $prev['adj'] !== null;
                $en += $useAdj ? $now['adj'] : $now['value'];
                $ep += $useAdj ? $prev['adj'] : $prev['value'];
                $hasEnergy = true; $adjUsed = $adjUsed || $useAdj;
                $energyRule[$u] = $useAdj;   // v3.12.0 — dieselbe Wahl für die Linie
            }
        }
        // v3.14.0 (Paket D4b, W2-31) — wie ohne Arbeitspreis kein Kostenvergleich gegen das Vorjahr, solange in einem der beiden
        // Jahre Tage ohne Preis liegen: Die Kosten zählen dort nur die Tage mit Preis. Die Kosten selbst bleiben (E22).
        if ($partlyPriced) { $cp = 0.0; $cnCmp = 0.0; }
        if ($hasCost) {
            $t['cost_now'] = round($cn, 2);
            $t['cost_prev'] = $cp > 0 ? round($cp, 2) : null;
            $t['cost_pct'] = $cp > 0 ? round(($cnCmp / $cp - 1) * 100, 1) : null;
            if ($cp <= 0) { $t['price_effect'] = 0.0; $t['volume_effect'] = 0.0; }
            // die Arten, die nicht mitverglichen werden (nur mit Vergleich): Zerlegung geht auf
            $t['cost_new'] = $cp > 0 ? array_map(fn($u, $v) => ['utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'amount' => round($v, 2)],
                array_keys($newCost), array_values($newCost)) : [];
        }
        if ($hasEnergy && $ep > 0) {
            $t['consumption_now'] = round($en, 1); $t['consumption_prev'] = round($ep, 1);
            $t['consumption_pct'] = round(($en / $ep - 1) * 100, 1);
            $t['consumption_adjusted'] = $adjUsed;
            // witterungsbereinigt heißt: aus Temperaturen gerechnet — Quelle nennen (CC BY 4.0)
            if ($adjUsed) { $this->term('heatAdjusted'); $this->sources['weather'] = true; }
        }
        $t['co2_now'] = round($co2n, 1); $t['co2_prev'] = $co2p > 0 ? round($co2p, 1) : null;
        $t['co2_pct'] = $co2p > 0 ? round(($co2nCmp / $co2p - 1) * 100, 1) : null;
        // v3.12.0 — die Linie der Verbrauchskachel zeigt dieselbe Größe wie Zahl und Prozentangabe: mit Vergleich
        // die verglichenen Arten, jede bereinigt genau dann, wenn die Kachel sie bereinigt nimmt (fehlt einem Jahr der
        // Linie dann die bereinigte Menge, bleibt dieser Punkt leer statt roh); ohne Vergleich roh. Bis v3.11 nahm die
        // Linie je Jahr für sich „bereinigt, wo es geht“: Nach einer Zäsur endete sie nicht bei der großen Zahl.
        $lineRule = $hasEnergy && $ep > 0 ? $energyRule : null;
        foreach ($years as $hy) {
            $c = 0.0; $e = 0.0; $k = 0.0; $comparable = true;
            foreach ($consumptionU as $u) {
                $d = $yd[$u][$hy];
                if ($d['priced']) $c += $d['cost_gross'];
                if (self::unit($u) === 'kWh') {
                    if ($lineRule === null) {
                        $e += $d['value'];
                    } elseif (array_key_exists($u, $lineRule)) {
                        if ($lineRule[$u] && $d['adj'] === null && $d['value'] > 0) $comparable = false;
                        $e += $lineRule[$u] ? (float)($d['adj'] ?? 0.0) : $d['value'];
                    }
                }
                $k += $d['co2'];
            }
            $t['history']['cost'][] = $c > 0 ? round($c, 2) : null;
            $t['history']['consumption'][] = $e > 0 && $comparable ? round($e, 1) : null;
            $t['history']['co2'][] = $k > 0 ? round($k, 1) : null;
        }
        $t['price_effect'] = round($t['price_effect'], 2);
        $t['volume_effect'] = round($t['volume_effect'], 2);
        return $t;
    }

    /** Große Zahlen auf Seite 1 mit Verlauf über drei Jahre. */
    private function tiles(array $t, array $pvYear, array $years): array
    {
        $prev = $this->year - 1;
        $tiles = [];
        $vs = fn(?float $pct) => $pct === null ? $this->i18n->t('report.tile.noPrevious', ['prev' => $prev])
            : $this->i18n->t('report.tile.vsPrevious', ['pct' => $this->advice->pct($pct), 'prev' => $prev]);
        if ($t['cost_now'] !== null) {
            // v3.9.0 (Skeptiker M3) — neu abgerechnete Arten zählen im Vergleich nicht mit: die Kachel sagt es
            $newLabels = implode(', ', array_column((array)($t['cost_new'] ?? []), 'label'));
            $tiles[] = ['key' => 'cost', 'label' => $this->i18n->t('report.tile.cost'), 'value' => $t['cost_now'],
                'value_text' => $this->i18n->money(round($t['cost_now']), 0), 'pct' => $t['cost_pct'],
                'sub' => $t['cost_pct'] !== null && $newLabels !== ''
                    ? $this->i18n->t('report.tile.vsPreviousWithout', ['pct' => $this->advice->pct((float)$t['cost_pct']), 'prev' => $prev, 'labels' => $newLabels])
                    : $vs($t['cost_pct']),
                'spark' => $t['history']['cost'], 'better' => 'lower'];
        }
        if ($t['consumption_now'] !== null || array_filter($t['history']['consumption'])) {
            $now = $t['consumption_now'] ?? end($t['history']['consumption']);
            $tiles[] = ['key' => 'consumption',
                'label' => $this->i18n->t($t['consumption_adjusted'] ? 'report.tile.consumptionAdjusted' : 'report.tile.consumption'),
                'value' => $now, 'value_text' => $now !== null ? $this->i18n->number((float)$now, 0) . ' kWh' : '–',
                'pct' => $t['consumption_pct'], 'sub' => $vs($t['consumption_pct']), 'spark' => $t['history']['consumption'], 'better' => 'lower'];
        }
        if (($t['co2_now'] ?? 0) > 0) {
            $tiles[] = ['key' => 'co2', 'label' => $this->i18n->t('report.tile.co2'), 'value' => $t['co2_now'],
                'value_text' => $this->co2Text((float)$t['co2_now']), 'pct' => $t['co2_pct'], 'sub' => $vs($t['co2_pct']),
                'spark' => $t['history']['co2'], 'better' => 'lower'];
        }
        $pv = $pvYear[$this->year] ?? null;
        if ($pv !== null && ($pv['pv_benefit_eur'] ?? null) !== null) {
            $spark = array_map(fn($y) => isset($pvYear[$y]['pv_benefit_eur']) ? (float)$pvYear[$y]['pv_benefit_eur'] : null, $years);
            $pp = $pvYear[$prev]['pv_benefit_eur'] ?? null;
            // v3.9.0 (V5) — nur zwei ganze, vergleichbare Jahre (pvComparable)
            $pct = $pp !== null && (float)$pp > 0 && $this->pvComparable($this->year, $pvYear) && $this->pvComparable($prev, $pvYear)
                ? round(((float)$pv['pv_benefit_eur'] / (float)$pp - 1) * 100, 1) : null;
            $approx = (int)($pv['flow_period']['interpolated_months'] ?? 0) > 0 ? '≈ ' : '';
            $tiles[] = ['key' => 'pv', 'label' => $this->i18n->t('report.tile.pv'), 'value' => (float)$pv['pv_benefit_eur'],
                'value_text' => $approx . $this->i18n->money(round((float)$pv['pv_benefit_eur']), 0), 'pct' => $pct, 'sub' => $vs($pct),
                'spark' => $spark, 'better' => 'higher'];
        }
        return $tiles;
    }

    private function co2Text(float $kg): string
    {
        return $kg >= 1000 ? $this->i18n->number($kg / 1000, 1) . ' t' : $this->i18n->number($kg, 0) . ' kg';
    }

    // ── Fakten für die Empfehlungen ──────────────────────────────────────

    /** Laufende und künftige Verträge (Stand heute), auch Gruppenverträge. */
    private function contractFacts(array $utilities): array
    {
        $out = [];
        foreach ($utilities as $u) {
            if (!Utilities::hasContracts($u)) continue;
            $targets = $this->contracts->targets($u);
            foreach ($targets as $target) {
                if (empty($target['is_group']) && !MeterService::inService($target)) continue;
                // mehrere Zähler einer Art: der Name gehört in die Überschrift („Strom · Wärmepumpe“)
                $label = $this->i18n->utilityLabel($u) . (count($targets) > 1 ? ' · ' . (string)($target['name'] ?? '') : '');
                $status = $this->consumption->contractStatus($u, $target, $this->today);   // v3.9.0 (V1) — Stand des Berichts
                foreach ($status['contracts'] ?? [] as $c) {
                    if (empty($c['is_current']) && empty($c['is_future'])) continue;
                    $cid = (string)($c['contract_id'] ?? '');
                    $mid = (string)($target['id'] ?? '');
                    // v3.10.0 (Wirklichkeitsabgleich) — rechnet eine Abrechnung mehrere Verträge ab
                    // (ConsumptionService::withSettleTotals), erwartet der Bericht ihre Summe; Spanne
                    // und Band wandern mit. Der Vertrag selbst bleibt für „Wohin geht mein Geld?“
                    $own = ['projected_end_balance' => $c['projected_end_balance'] ?? null, 'projection_band' => $c['projection_band'] ?? null,
                        'projection_uncertain' => $c['projection_uncertain'] ?? null,
                        // v3.10.0 (Skeptiker H1) — die Summe der Abrechnung für „Wohin geht mein Geld?“ (expectedBalance im Browser)
                        'settle' => array_intersect_key($c, array_flip(['settle_balance', 'settle_range', 'settle_uncertain', 'settle_parts']))];
                    // v3.13.0 — ohne Arbeitspreis (in diesem Vertrag oder einem anderen derselben Abrechnung) ist der erwartete
                    // Saldo nur Grundpreis minus Abschläge: kein Betrag, keine Spanne, kein Rat zum Abschlag. Die Leser des
                    // Berichts (Abschnitt „Abrechnung“, „Auf einen Blick“, Empfehlungen) sehen dann `price_missing`.
                    $pm = !empty($c['price_missing']);
                    if (($c['settle_balance'] ?? null) !== null) {
                        foreach ($status['contracts'] ?? [] as $o) {
                            if (($o['settle_on'] ?? null) === ($c['settle_on'] ?? null) && ($o['settle_balance'] ?? null) !== null && !empty($o['price_missing'])) $pm = true;
                        }
                    }
                    if ($pm) {
                        $c['projected_end_balance'] = null; $c['settle_balance'] = null; $c['projection_uncertain'] = null;
                        $c['projection_band'] = null; $c['suggested_advance'] = null; $c['balance_path'] = null;
                        $own = ['projected_end_balance' => null, 'projection_band' => null, 'projection_uncertain' => null, 'settle' => []];
                    }
                    if (($c['settle_balance'] ?? null) !== null) {
                        $c['projected_end_balance'] = $c['settle_balance'];
                        $sr = is_array($c['settle_range'] ?? null) ? $c['settle_range'] : null;
                        // v3.10.0 (Skeptiker H1/H3) — die Spanne der Summe; unsicher, wenn ein Teil unsicher ist
                        $c['projection_uncertain'] = is_array($c['settle_uncertain'] ?? null) ? $c['settle_uncertain'] : null;
                        $c['projection_band'] = $c['projection_uncertain'] === null && $sr !== null && abs($sr[1] - $sr[0]) >= 2
                            ? ['low' => $sr[0], 'high' => $sr[1], 'half' => round(($sr[1] - $sr[0]) / 2, 2)] + (array)($c['projection_band'] ?? []) + ['weather' => 0.0]
                            : null;
                    }
                    // v3.15.1 (#137) — vor dem ersten Abschlag der nächste eingetragene: Bis dahin rechnete die Ampel gegen 0 €, und die
                    // Aufgabe nannte „Abschläge von 0 € im Monat“
                    $next = is_array($c['next_advance'] ?? null) ? $c['next_advance'] : null;
                    if ($next !== null) {
                        $c['current_advance_amount'] = $next['amount_eur'];
                        $c['current_advance_every_months'] = $next['every_months'] ?? 1;
                        if (isset($next['dates_per_year'])) $c['current_advance_dates_per_year'] = $next['dates_per_year'];
                    }
                    $row = [
                        'key' => "$u|$mid|$cid", 'utility' => $u, 'label' => $label, 'meter_id' => $mid,
                        'meter_name' => (string)($target['name'] ?? $mid), 'provider' => (string)(($c['provider'] ?? '') ?: ($c['tariff_name'] ?? '')),
                        'unit' => self::unit($u),
                        'switchable' => Utilities::isSwitchable($u),
                        // v3.7.0 (#34-Nachzug) — auch Wasser mit Abschlägen: Saldo und Abschlags-Rat
                        'has_advance' => Utilities::hasAdvancePaymentContracts($u) || ($u === 'wasser' && array_key_exists('suggested_advance', $c)),
                        'is_current' => !empty($c['is_current']), 'is_future' => !empty($c['is_future']),
                        'start' => $c['start'] ?? null, 'end' => $c['end'] ?? null, 'effective_end' => $c['effective_end'] ?? null,
                        'is_open_ended' => !empty($c['is_open_ended']), 'renewed' => !empty($c['renewed']),
                        'cancel_by' => $c['cancel_by'] ?? null, 'days_to_cancel' => $c['days_to_cancel'] ?? null,
                        'cancel_missed' => !empty($c['cancel_missed']), 'switch_date' => $c['switch_date'] ?? null,
                        // v3.11.0 (Nachprüfung NP3) — Fernwärme ohne Frist: Verlängerung nach § 32 AVBFernwärmeV
                        'renewal_term' => $c['renewal_term'] ?? null,
                        // v3.9.0 (L14) — Folgevertrag bei einem anderen Versorger
                        'successor' => $c['successor'] ?? null, 'successor_switch' => !empty($c['successor_switch']),
                        'price_increase' => $c['price_increase'] ?? null,
                        'projected_end_balance' => $c['projected_end_balance'] ?? null,
                        'price_missing' => $pm,   // v3.13.0
                        // v3.14.0 (Paket D4b, W2-31) — Tage ohne Arbeitspreis in diesem Saldo (einer Abrechnung über mehrere
                        // Verträge: aller Teile); der Betrag bleibt, die Ampel urteilt nicht (ReportAdviceService)
                        'price_missing_days' => $pm ? 0 : (int)($c['settle_price_missing_days'] ?? $c['price_missing_days'] ?? 0),
                        // v3.13.0 — zu wenig Ablesungen für eine Erwartung (Vertragsstatus `projection_missing`)
                        'projection_missing' => is_string($c['projection_missing'] ?? null) ? $c['projection_missing'] : null,
                        // v3.15.0 (E79, #122) — kein Abschlag für den laufenden Zeitraum (Vertragsstatus `advance_missing`)
                        'advance_missing' => !empty($c['advance_missing']),
                    ] + ($next !== null ? ['advance_upcoming' => true] : []) + (!empty($c['feed_in_plan']) ? [
                        // v3.15.0 (#128, E99 F5, nur wenn gesetzt) — Einspeisung mit Abschlagsplan (Vertragsstatus `feed_in_plan`): der
                        // Saldo kommt als ein Satz in den Bericht; mit erfassten Auszahlungen vor dem Plan wie die Karte, was offen bleibt
                        'feed_in_plan' => true,
                        'payouts_open_at_settle' => (int)($c['payouts']['count'] ?? 0) > 0 && is_numeric($c['payouts']['open_at_settle'] ?? null)
                            ? (float)$c['payouts']['open_at_settle'] : null,
                    ] : []) + (!empty($c['feed_in_outlook_missing']) ? [
                        'feed_in_outlook_missing' => true,   // v3.15.1 (#136, nur wenn gesetzt) — noch zu wenig gemessen für eine Erwartung
                    ] : []) + [
                        'current_advance' => $c['current_advance_amount'] ?? null,
                        'suggested_advance' => $c['suggested_advance'] ?? null,
                        // v3.9.0 (Skeptiker M15, H1) — kurz vor der Abrechnung kein Nachholbetrag; Rhythmus des Plans
                        'suggestion_withheld' => $c['suggestion_withheld'] ?? null, 'months_left' => $c['months_left'] ?? null,
                        'advance_every_months' => (int)($c['current_advance_every_months'] ?? 1),
                        // v3.7.0 (wirklichkeit-2) — Saldo-Schätzung unsicher: Spanne statt Vorschlag
                        'projection_uncertain' => $c['projection_uncertain'] ?? null,
                        // v3.10.0 (R2-3) — Breite einer sicheren Schätzung (dieselbe Quelle wie die Karte)
                        'projection_band' => $c['projection_band'] ?? null,
                        'own' => $own,
                        // v3.9.0 (L1) — der letzte Tag des Abrechnungszeitraums, wie überall
                        'settle_date' => $c['settle_on'] ?? ConsumptionService::periodLastDay($c),
                        'balance_path' => $c['balance_path'] ?? null,
                        'energy_cost_to_date' => $c['energy_cost_to_date'] ?? null,
                        'base_to_date' => $c['base_to_date'] ?? null,
                        'bonus_to_date' => $c['bonus_to_date'] ?? null,
                        'working_price_ct' => $c['current_working_price_ct'] ?? null,
                        'rec_r6' => RecommendationService::ruleId('r6', [$u, $mid, $cid]),
                        'rec_price' => is_array($c['price_increase'] ?? null)
                            ? RecommendationService::ruleId('r_price_increase', [$u, $mid, $cid, (string)$c['price_increase']['from']]) : '',
                        'expected_consumption' => null, 'offer' => null,
                    ];
                    // v3.14.0 (additiv) — genannte Termine ohne Rhythmus: Raten je Jahr, der Rat nennt den Betrag je Termin
                    if (isset($c['current_advance_dates_per_year'])) $row['advance_dates_per_year'] = (int)$c['current_advance_dates_per_year'];
                    // v3.14.0 (additiv, nur wenn wahr) — Grundversorgung mit zwei Wochen Frist (`notice_basis: basic_supply`)
                    if (($c['notice_basis'] ?? null) === 'basic_supply') $row['basic_supply'] = true;
                    // Wechselentscheidung: erwarteter Verbrauch und gespeichertes Angebot
                    if ($this->tariffSwitch !== null && empty($target['is_group']) && Utilities::hasAdvancePaymentContracts($u)
                        && !empty($c['is_current']) && ($row['cancel_by'] !== null || $row['price_increase'] !== null)) {
                        try {
                            $a = $this->tariffSwitch->analyze($u, $mid, ['today' => $this->today]);   // v3.15.0 (zr2) — Tag des Berichts
                            $row['expected_consumption'] = $a['expected_consumption'] ?? null;
                            $best = null;
                            foreach ($a['candidates'] ?? [] as $cand) {
                                if (!empty($cand['is_reference']) || ($cand['vs_reference_year2_eur'] ?? null) === null) continue;
                                if ($best === null || $cand['vs_reference_year2_eur'] < $best['vs_reference_year2_eur']) $best = $cand;
                            }
                            if ($best !== null) $row['offer'] = ['label' => (string)($best['label'] ?? ''), 'vs_reference_year2_eur' => (float)$best['vs_reference_year2_eur']];
                            // v3.15.0 (additiv, nur wenn vorhanden) — Angebote, die nicht rechenbar sind, mit Grund
                            $skipped = $this->tariffSwitch->skippedOffers($a);
                            if ($skipped !== []) $row['offers_skipped'] = $skipped;
                        } catch (\Throwable) {
                            // ohne Prognose kein Verbrauch fürs Vergleichsportal
                        }
                    }
                    $out[] = $row;
                }
            }
        }
        return $out;
    }

    private function agendaEvents(array $utilities): array
    {
        if ($this->agenda === null) return [];
        $out = [];
        foreach ($this->agenda->events(self::AGENDA_DAYS, $this->today) as $e) {
            // Teilbericht: Ereignisse anderer Arten weglassen
            $u = $e['ref']['utility'] ?? null;
            if ($u !== null && !in_array($u, $utilities, true)) continue;
            $e['days'] = ReportAdviceService::days($this->today, (string)$e['date']);
            $out[] = $e;
        }
        return $out;
    }

    /** Heizarten: witterungsbereinigter Verbrauch beider Jahre und Ø Arbeitspreis. */
    private function heatingFacts(array $consumptionU, array $yd): array
    {
        $out = [];
        foreach ($consumptionU as $u) {
            if (!Utilities::isHgtRelevant($u) || Utilities::isDelivery($u)) continue;
            $now = $yd[$u][$this->year]; $prev = $yd[$u][$this->year - 1];
            if ($now['adj'] === null || $prev['adj'] === null) continue;
            // v3.7.0 (#37) — „gemessen −X %“ nur aus gemessenen Jahressummen beider Jahre
            if (!self::yearExact($now) || !self::yearExact($prev)) continue;
            $out[] = ['utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'adj_now' => $now['adj'], 'adj_prev' => $prev['adj'],
                      'price_ct' => self::priceCt($now)];
        }
        return $out;
    }

    /** Auffällige Monate des Berichtsjahres aus R1/R4 — ausgeblendete fehlen schon. */
    private function anomalyFacts(array $consumptionU): array
    {
        $out = [];
        foreach ($this->recommendations->allAt($this->today) as $r) {   // v3.12.0 — am Stichtag des Berichts
            $rule = substr((string)$r['id'], 0, 3);
            if (!in_array($rule, ['r1_', 'r4_'], true)) continue;
            $ev = $r['evidence'] ?? [];
            $u = (string)($ev['utility'] ?? '');
            $ym = (string)($ev['ym'] ?? '');
            if (!in_array($u, $consumptionU, true) || !str_starts_with($ym, $this->year . '-')) continue;
            $meter = $this->meters->get($u, (string)($ev['meter_id'] ?? ''));
            if ($meter === null) continue;
            $row = null;
            foreach ($this->rows($u, $meter) as $x) if ((string)$x['ym'] === $ym) $row = $x;
            if ($row === null) continue;
            $vf = self::valueField($u);
            $expected = $rule === 'r1_' ? ($row['expected_heat'] ?? null) : $this->typicalMonth($u, $meter, $ym);
            if ($expected === null) continue;
            $price = (float)($row[$vf] ?? 0) > 0 && (float)($row['kwh_cost'] ?? 0) > 0 ? (float)$row['kwh_cost'] / (float)$row[$vf] * 100 : null;
            $out[] = ['id' => (string)$r['id'], 'utility' => $u, 'label' => $this->i18n->utilityLabel($u) . ($this->multiMeter($u) ? ' · ' . (string)$meter['name'] : ''),
                      'ym' => $ym, 'actual' => (float)($row[$vf] ?? 0), 'expected' => (float)$expected, 'unit' => self::unit($u), 'price_ct' => $price];
        }
        usort($out, fn($a, $b) => ($b['actual'] - $b['expected']) * ($b['price_ct'] ?? 0) <=> ($a['actual'] - $a['expected']) * ($a['price_ct'] ?? 0));
        return $out;
    }

    private function multiMeter(string $u): bool
    {
        return count($this->meters->list($u)) > 1;
    }

    /** Erwartung eines Monats ohne Wetterbezug: Mittel desselben Kalendermonats der anderen Jahre (wie die Anomalie-Erkennung). */
    private function typicalMonth(string $u, array $meter, string $ym): ?float
    {
        $vf = self::valueField($u);
        $vals = [];
        foreach ($this->rows($u, $meter) as $r) {
            if ((string)$r['ym'] === $ym || substr((string)$r['ym'], 5) !== substr($ym, 5)) continue;
            if ((int)($r['days'] ?? 0) < 20) continue;
            if (!empty($r['interpolated'])) continue;   // v3.7.0 (#37) — wie die Anomalie-Erkennung
            $vals[] = (float)($r[$vf] ?? 0);
        }
        if ($vals === []) return null;
        sort($vals);
        $n = count($vals);
        return $n % 2 ? $vals[intdiv($n, 2)] : ($vals[$n / 2 - 1] + $vals[$n / 2]) / 2;
    }

    private function efficiencyFacts(array $eff, array $consumptionU, array $yd): array
    {
        if (($eff['scale'] ?? null) === null) return [];
        $out = [];
        foreach ($eff['per_source'] ?? [] as $s) {
            $u = (string)($s['utility'] ?? '');
            if (!in_array($u, $consumptionU, true) || empty($s['class'])) continue;
            $out[] = ['utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'class' => (string)$s['class'],
                      'kwh_per_m2' => (float)$s['kwh_per_m2'], 'kwh' => (float)($s['kwh'] ?? 0),
                      'price_ct' => self::priceCt($yd[$u][$this->year]),
                      'rec_id' => RecommendationService::ruleId('r7', ['efficiency', $u, (string)($eff['year'] ?? $this->year)])];
        }
        return $out;
    }

    private function heatPumpFacts(array $utilities): array
    {
        if ($this->heatPumps === null || !in_array('waerme', $this->allActive(), true)) return [];
        $r = $this->heatPumps->forYear($this->year);
        $ref = (float)(($r['reference'] ?? [])['air_water'] ?? HeatPumpService::FIELD_TEST['air_water']);
        $out = [];
        foreach ($r['pumps'] ?? [] as $p) {
            if (($p['jaz'] ?? null) === null || (int)($p['months_covered'] ?? 0) < 12) continue;
            // Preis des Wärmepumpenstroms aus dessen eigenen Monatszeilen
            $cost = 0.0; $kwh = 0.0;
            foreach ($p['elec_meter_ids'] ?? [] as $id) {
                $m = $this->meters->get('strom', (string)$id);
                if ($m === null) continue;
                foreach ($this->rows('strom', $m) as $row) {
                    if ((int)$row['year'] !== $this->year || !self::pricedRow($row)) continue;   // R2-7 — nur Monate mit Preis
                    $cost += (float)($row['kwh_cost'] ?? 0); $kwh += (float)($row['kwh'] ?? 0);
                }
            }
            $out[] = ['id' => (string)$p['heat_meter_id'], 'name' => (string)$p['name'], 'jaz' => (float)$p['jaz'],
                      'jaz_season' => $p['jaz_heating_season'] ?? null, 'reference' => $ref,
                      'reference_ground' => (float)(($r['reference'] ?? [])['ground_water'] ?? HeatPumpService::FIELD_TEST['ground_water']),
                      'elec_kwh' => (float)$p['elec_kwh'], 'heat_kwh' => (float)$p['heat_kwh'],
                      'price_ct' => $kwh > 0 && $cost > 0 ? $cost / $kwh * 100 : null, 'months' => $p['months'] ?? []];
        }
        return $out;
    }

    private function allActive(): array
    {
        // v3.14.0 (O1) — eine Regel (SettingsService); bis v3.13 hieß eine leere Liste hier „keine“, und die Seite
        // der Wärmepumpe fehlte im Bericht, obwohl alle Arten eingeschaltet waren
        return $this->settings->activeUtilities();
    }

    /** PV-Jahreszeilen (PvSummaryService) nach Jahr. */
    private function pvYears(): array
    {
        if ($this->pv === null) return [];
        $c = $this->pv->compute();
        $out = [];
        foreach ($c['yearly'] ?? [] as $y) $out[(int)$y['year']] = $y;
        $out['_payback'] = $c['payback'] ?? null;
        $out['_has_generation'] = !empty($c['has_generation_meter']);
        $out['_interpolation'] = $c['interpolation'] ?? null;   // v3.9.0 (V5)
        return $out;
    }

    /**
     * v3.9.0 (V5) — Lässt sich die Solaranlage eines Jahres mit einem anderen
     * vergleichen? Nur ein ganzes Jahr: zwölf volle Monate Erzeugung, eine
     * gemessene Jahressumme (ohne verteilte Monate oder mit Ablesungen an
     * beiden Jahreswechseln, yearExact) und ein Energiefluss über alle zwölf
     * Monate. Sonst sagt eine Notiz, warum der Vergleich fehlt. Bis v3.7
     * verglich der Bericht ein Teiljahr (Erzeugung bis August) mit einem
     * ganzen Jahr („Erzeugt −38 % gegenüber 2024“).
     */
    private function pvComparable(int $y, array $pvYear): bool
    {
        if (!Utilities::exists('pv_erzeugung') || (int)($pvYear[$y]['flow_period']['months'] ?? 0) !== 12) return false;
        $g = $this->yearData('pv_erzeugung', $y);
        if ($g['coverage'] < 12 || $g['full_months'] < 12 || !self::yearExact($g)) return false;
        if (Utilities::exists('pv_einspeisung') && $this->rootMeters('pv_einspeisung') !== []) {
            $f = $this->yearData('pv_einspeisung', $y);
            if (!self::yearExact($f)) return false;
        }
        return true;
    }

    /**
     * v3.9.0 (V5) — Der Energiefluss eines PV-Jahres als Mengen über die Monate
     * mit Daten aller Reihen (dieselben Monate wie das Schaubild): Sonne
     * (selbst genutzt + eingespeist, mindestens die Einspeisung), direkt
     * genutzt, eingespeist, aus dem Netz, Speicher.
     *
     * @return array{gen:float,direct:float,feed:float,grid:float,charged:float,discharged:float}
     */
    private static function pvFlowTotals(array $pv): array
    {
        $f = (array)($pv['flow'] ?? []);
        $v = fn(string $k): float => (float)($f[$k] ?? 0.0);
        return ['gen' => $v('pv_house') + $v('pv_battery') + $v('pv_grid'), 'direct' => $v('pv_house'), 'feed' => $v('pv_grid'),
                'grid' => $v('grid_house') + $v('grid_battery'), 'charged' => $v('pv_battery') + $v('grid_battery'), 'discharged' => $v('battery_house')];
    }

    /** Bezugspreis (Haushalt) und Einspeisevergütung aus den eigenen Verträgen des Berichtsjahres. */
    private function gridAndFeedCt(): array
    {
        $grid = null; $feed = null;
        foreach (['strom' => 'household', 'pv_einspeisung' => null] as $u => $role) {
            if (!Utilities::exists($u)) continue;
            $cost = 0.0; $kwh = 0.0;
            foreach ($this->rootMeters($u) as $m) {
                if ($role !== null && Utilities::roleOf($u, $m) !== $role) continue;
                foreach ($this->rows($u, $m) as $r) {
                    if ((int)$r['year'] !== $this->year || !self::pricedRow($r)) continue;   // R2-7 — nur Monate mit Preis
                    // v3.14.0 (Paket A1) — nach dem Wetter verteilt: die Menge, auf die der Vertrag rechnet (v3.15.0: auch `billed_by`)
                    $cost += (float)($r['kwh_cost'] ?? 0); $kwh += (!empty($r['distributed_by']) || !empty($r['billed_by'])) ? ConsumptionService::billedQuantity($r) : (float)($r['kwh'] ?? 0);
                }
            }
            $ct = $kwh > 0 && $cost > 0 ? $cost / $kwh * 100 : null;
            if ($u === 'strom') $grid = $ct; else $feed = $ct;
        }
        return [$grid, $feed];
    }

    private function pvFacts(?array $pv, array $contracts): ?array
    {
        if ($pv === null || (float)($pv['erzeugung_kwh'] ?? 0) <= 0) return null;
        [$grid, $feed] = $this->gridAndFeedCt();
        return [
            'benefit_eur' => $pv['pv_benefit_eur'] ?? null, 'savings_eur' => $pv['savings_eur'] ?? null,
            // v3.9.0 (V5) — „(gemessen)“ nur, wenn kein Monat des Energieflusses verteilt ist
            'estimated' => (int)($pv['flow_period']['interpolated_months'] ?? 0) > 0,
            'feed_in_revenue_eur' => $pv['feed_in_revenue_eur'] ?? null,
            'self_rate' => $pv['eigenverbrauchsquote'] ?? null, 'autarky' => $pv['autarkiequote'] ?? null,
            'battery' => $pv['battery'] ?? null, 'grid_ct' => $grid, 'feed_ct' => $feed,
        ];
    }

    private function flexFacts(array $utilities): ?array
    {
        if ($this->flexibility === null || !in_array('strom', $utilities, true)) return null;
        $r = $this->flexAnalysis = $this->flexibility->analyze($this->year);
        if (empty($r['prices']['available']) || ($r['meters'] ?? []) === []) return null;
        $meters = []; $rows = [];
        foreach ($r['meters'] as $m) {
            $t = $m['total'] ?? [];
            if (($t['priced_kwh'] ?? 0) <= 0) continue;
            $name = (string)($m['name'] ?? $m['meter_id']);
            $meters[] = ['meter_id' => (string)$m['meter_id'], 'name' => $name, 'role' => (string)($m['role'] ?? ''),
                         'controllable' => !empty($m['controllable']), 'profile_factor' => $t['profile_factor'] ?? null,
                         'own_ct' => $t['own_ct'] ?? null, 'market_ct' => $t['market_ct'] ?? null, 'kwh' => (float)$t['priced_kwh']];
            $rows[] = ['name' => $name, 'cheap_share' => (float)($t['cheap_share'] ?? 0), 'profile_factor' => $t['profile_factor'] ?? null,
                       'advantage_eur' => (float)($t['advantage_eur'] ?? 0), 'controllable' => !empty($m['controllable']),
                       'text' => $this->i18n->t('report.topic.flex.row', [
                           'share' => $this->advice->share((float)($t['cheap_share'] ?? 0) * 100),
                           'pf' => $this->i18n->number((float)($t['profile_factor'] ?? 0), 2),
                       ])];
        }
        if ($meters === []) return null;
        $m3 = 0.0;
        foreach ($r['module3'] ?? [] as $x) $m3 += (float)($x['total']['saving_eur'] ?? 0);
        $bat = (float)($r['battery']['total']['value_eur'] ?? 0);
        $this->term('profileFactor');
        // v3.15.1 (#149) — ein Verlust ab 1 € steht im Bericht wie ein Gewinn (bis v3.15.0 fehlte er)
        $m3Loss = $m3 <= -1.0;
        if ($m3 > 0 || $m3Loss) $this->term('module14a');
        $this->sources['market'] = true;
        if (!empty($r['prices']['energy_charts_days'])) $this->sources['marketEnergyCharts'] = true;   // v3.15.0 (b4c, #88)
        return [
            'meters' => $meters,
            'module3_eur' => round($m3, 2),
            'topic' => [
                'rows' => $rows,
                'module3_eur' => round($m3, 2), 'battery_value_eur' => round($bat, 2),
                'sentence' => $this->i18n->t('report.topic.flex.sentence'),
                'module3_text' => $m3 > 0 ? $this->i18n->t('report.topic.flex.module3', ['amount' => $this->advice->approx($m3)])
                    : ($m3Loss ? $this->i18n->t('report.topic.flex.module3Loss', ['amount' => $this->advice->approx(-$m3)]) : null),
                'battery_text' => abs($bat) >= 1 ? $this->i18n->t('report.topic.flex.battery', ['amount' => $this->advice->approx($bat)]) : null,
            ],
        ];
    }

    /**
     * v3.6.0 — Seite „Flexibilität“: dieselben Zahlen wie die Seite in der App
     * (FlexibilityInsightService), als fertige Sätze in der Sprache des
     * Berichts. Große Zahl, Handlungssätze mit Zeitfenster der laufenden
     * Jahreszeit (Stand heute), Tagesband für Winter- und Sommerhalbjahr,
     * beste Zeitfenster, „Dein Hebel“ als Tabelle, Sonnenstrom.
     *
     * @return array<string,mixed>|null null ohne Ampel und ohne Hebel
     */
    private function flexPage(array $utilities): ?array
    {
        if ($this->flexibility === null || $this->flexInsights === null || !in_array('strom', $utilities, true)) return null;
        $r = $this->flexAnalysis ?? $this->flexibility->analyze($this->year);
        $x = $this->flexInsights->insights($this->year, $r, $this->today);
        if ($x['levers'] === [] && $x['pattern'] === null) return null;
        $t = fn(string $k, array $p = []): string => $this->i18n->t($k, $p);
        $eur = fn(float $v): string => $this->i18n->money(round($v), 0);
        $ct = fn(?float $v): string => $v === null ? '–' : $this->i18n->number($v, 1) . ' ct';
        $hh = fn(int $h): string => sprintf('%02d:00', $h);
        $often = array_map('trim', explode(',', $t('flex.weekdays.often')));
        $win = function (?array $w) use ($t, $hh, $often): string {
            if ($w === null) return '';
            $span = ['from' => $hh((int)$w['from']), 'to' => $hh((int)$w['to'])];
            return !empty($w['weekday']) ? $t('flex.window.week', ['day' => $often[(int)$w['weekday'] - 1] ?? ''] + $span) : $t('flex.window.day', $span);
        };
        // „Wärmepumpe (Wärmepumpe)“ vermeiden: Den Zählernamen nur, wenn er etwas sagt
        $label = function (array $l) use ($t): string {
            $name = trim((string)($l['name'] ?? ''));
            if (!in_array($l['kind'], ['ev', 'heat_pump'], true)) return $t("flex.lever.kind.{$l['kind']}", ['name' => $name]);
            $plain = $t("flex.lever.plain.{$l['kind']}");
            return $name === '' || mb_strtolower($name) === mb_strtolower($plain) ? $plain : $t("flex.lever.kind.{$l['kind']}", ['name' => $name]);
        };
        $season = (string)$x['season_now'];
        $other = $season === 'summer' ? 'winter' : 'summer';
        // v3.6.0 (Paket flexplus) — große Zahl aus `summary`, eine Regel mit Seite und Übersicht
        $sum = $x['summary'];
        $useReal = (bool)($sum['real'] ?? false);
        // Grundlage der Ladefenster des Autos: Steckzeiten aus evcc oder Beispielwert
        // (v3.7.0: oder die eigene Steckzeit aus den Einstellungen, `window`)
        $ev = $x['ev_availability'];
        $evSpan = $ev !== null && $ev['basis'] === 'window' && is_array($ev['window'] ?? null)
            ? ['from' => $hh((int)$ev['window']['from']), 'until' => $hh((int)$ev['window']['until'])] : null;
        $evTag = $ev === null ? '' : ' · ' . ($evSpan !== null ? $t('flex.availability.window', $evSpan)
            : $t($ev['basis'] === 'sessions' ? 'flex.availability.sessions' : 'flex.availability.day'));
        $evNote = null;
        if ($ev !== null) {
            $evNote = $evSpan !== null ? $t('flex.lever.evWindow', $evSpan)
                : ($ev['basis'] !== 'sessions' ? $t('flex.lever.evDay')
                : $this->i18n->tp('flex.lever.evSessions', (int)$ev['sessions'], ['count' => $this->i18n->number((float)$ev['sessions'], 0)])
                  . ((float)$ev['share'] < 0.995 ? ' ' . $t('flex.lever.evPart', ['share' => $this->advice->share((float)$ev['share'] * 100)]) : ''));
        }
        // v3.7.0 — „Beispielwert“ oder „eigener Wert“ (aus den Einstellungen)
        $basisTag = fn(string $basis): string => $basis === 'assumed' ? $t('flex.basis.assumed') : ($basis === 'own' ? $t('flex.basis.own') : '');

        $actions = [];
        foreach ($x['actions'] as $a) {
            if ($a['window'] === null) continue;
            $actions[] = [
                'text' => $t("flex.actions.{$a['kind']}.{$a['window']['what']}", ['window' => $win($a['window']), 'eur' => $eur((float)$a['eur'])]),
                'tag' => $t($a['real'] ? 'flex.real.yes' : 'flex.real.no') . ($basisTag($a['basis']) !== '' ? ' · ' . $basisTag($a['basis']) : '')
                    . ($a['kind'] === 'ev' ? $evTag : ''),
                'other' => $a['other'] !== null ? $t('flex.actions.other', ['season' => $t("flex.seasonBtn.$other"), 'window' => $win($a['other'])]) : null,
                'signal' => $a['signal'],
            ];
        }
        $facts = [];
        $best = $sum['action'] ?? ($x['actions'][0] ?? null);
        if ($best !== null) $facts[] = ['label' => $t('flex.card.factBest', ['name' => $label($best)]), 'value' => $eur((float)$best['eur'])];
        if (($sum['dynamic_eur'] ?? null) !== null) $facts[] = ['label' => $t('flex.card.factDynamic'), 'value' => $t('flex.card.upTo', ['eur' => $eur((float)$sum['dynamic_eur'])])];
        if ($x['solar'] !== null) $facts[] = ['label' => $t('flex.card.factSelf'), 'value' => $this->advice->share((float)$x['solar']['self_share'] * 100)];

        $bands = [];
        foreach (['winter', 'summer'] as $s) {
            $p = $x['pattern'][$s] ?? null;
            if ($p === null || array_filter(array_column($p['hours'], 'level')) === [] && array_filter(array_column($p['hours'], 'sun_level'), fn($v) => $v === 'strong') === []) continue;
            $bands[] = ['season' => $s, 'label' => $t("flex.seasonBtn.$s"),
                'hours' => array_map(fn($h) => ['level' => $h['level'], 'sun' => $h['sun_level'], 'ct' => $h['ct']], $p['hours']),
                'summary' => isset($p['windows'][0]) && $x['signal'] !== null
                    ? $t('flex.ampel.summary', ['cheap' => $win($p['windows'][0]), 'peak' => $win($p['day_peak'] ?? null)]) : null];
        }
        $windows = [];
        foreach ($x['signal'] !== null ? ($x['pattern'][$season]['windows'] ?? []) : [] as $w) {
            $windows[] = [$win($w), $ct($w['ct']), $w['below_ct'] !== null ? $t('flex.windows.below', ['ct' => $ct($w['below_ct'])]) : '–'];
        }
        $rows = [];
        foreach ($x['levers'] as $l) {
            // Grundlage der Ladefenster des Autos: in den Hinweisen unter der Tabelle (die Spalte bleibt schmal)
            $rows[] = ['label' => $label($l) . ($basisTag($l['basis']) !== '' ? ' (' . $basisTag($l['basis']) . ')' : ''),
                'signal' => $t("flex.signal.{$l['signal']}"), 'real' => (bool)$l['real'], 'real_text' => $t($l['real'] ? 'flex.real.yes' : 'flex.real.no'),
                'kwh' => $this->i18n->number((float)$l['shift_kwh'], 0) . ' kWh', 'eur' => $eur((float)$l['eur'])];
        }
        $s = $x['solar'];
        $a = $x['assumptions'];
        if ($x['signal'] === 'spot') $this->sources['market'] = true;
        // v3.15.0 (b4c, #88) — dieselben Preise des Jahres, zum Teil aus der Ausweichquelle: auch sie genannt (wie flexFacts)
        if ($x['signal'] === 'spot' && !empty($r['prices']['energy_charts_days'])) $this->sources['marketEnergyCharts'] = true;
        return [
            'year' => $this->year,
            'big' => $eur((float)($sum['eur'] ?? 0.0)),
            'sentence' => $t($useReal ? 'flex.card.real' : 'flex.card.dynamic'),
            'facts' => $facts,
            'footer' => $t($x['signal'] === 'spot' ? 'flex.card.footer' : 'flex.card.footerOwn', ['year' => $this->year, 'date' => $this->i18n->date($this->today)]),
            'actions' => $actions,
            'actions_lead' => $t('flex.actions.lead', ['season' => $t("flex.season.$season")]),
            'bands' => $bands,
            'band_lead' => $x['signal'] === null ? $t('flex.ampel.leadSun') : ($x['signal'] === 'tou' ? $t('flex.ampel.leadTou') : $t('flex.ampel.lead', ['year' => $this->year])),
            // PDF (CP1252): ohne ☀ — die Sonne ist dort ein Punkt über der Stunde
            'band_lead_pdf' => $x['signal'] === 'spot' ? $t('report.flexPage.bandLead', ['year' => $this->year]) : null,
            'windows' => $windows === [] ? null : [
                'lead' => $t('flex.windows.lead', ['season' => $t("flex.seasonBtn.$season"), 'hours' => $a['window_hours']]),
                'head' => [$t('flex.windows.col.window'), $t($x['signal'] === 'tou' ? 'flex.windows.col.grid' : 'flex.windows.col.price'), $t('flex.windows.col.vsMean')],
                'rows' => $windows,
            ],
            'levers' => $rows === [] ? null : [
                'head' => [$t('flex.lever.col.device'), $t('flex.lever.col.signal'), $t('flex.lever.col.shift'), $t('flex.lever.col.eur')],
                'rows' => $rows,
                'total' => $t('flex.lever.total', ['eur' => $eur((float)$x['total_eur']), 'real' => $eur((float)$x['total_real_eur'])]),
                'dynamic_note' => '* ' . $t('flex.real.no'),
            ],
            'solar_text' => $s === null ? null : trim($t('flex.solar.now', ['year' => $this->year, 'self' => $this->i18n->number((float)$s['self_kwh'], 0) . ' kWh',
                'gen' => $this->i18n->number((float)$s['generation_kwh'], 0) . ' kWh', 'share' => $this->advice->share((float)$s['self_share'] * 100),
                'feed' => $this->i18n->number((float)$s['feed_kwh'], 0) . ' kWh'])
                . ((float)$s['more_kwh'] > 0 ? ' ' . $t('flex.solar.more', ['more' => $this->i18n->number((float)$s['more_kwh'], 0) . ' kWh',
                    'after' => $this->advice->share((float)$s['self_share_after'] * 100), 'share' => $this->advice->share((float)$s['self_share'] * 100),
                    'eur' => $eur((float)$s['more_eur']), 'wp' => $ct($s['working_ct']), 'feed' => $ct($s['feed_ct'])]) : '')),
            'notes' => [
                $this->assumptionsText($a),
                ...($evNote !== null ? [$evNote] : []),
                $t('flex.lever.upper', ['vat' => $this->advice->share((float)$x['vat_pct'])]),
                // Nachtrag — ct-Werte von Ampel und Zeitfenstern: reiner Börsenanteil, netto
                ...($x['signal'] === 'spot' ? [$t('flex.netNote')] : []),
            ],
            'legend' => [$t('flex.ampel.level.cheap'), $t('flex.ampel.level.mid'), $t('flex.ampel.level.expensive'), $t('flex.ampel.sun.strong')],
        ];
    }

    /**
     * v3.7.0 — die Annahmen der Hebel als Satz, je Teil „(Beispielwert)“ oder
     * „(eigener Wert)“ — dieselbe Regel wie lib/flex-text.js assumptionsText().
     *
     * @param array<string,mixed> $a FlexibilityInsightService `assumptions`
     */
    private function assumptionsText(array $a): string
    {
        $t = fn(string $k, array $p = []): string => $this->i18n->t($k, $p);
        $own = (array)($a['own'] ?? []);
        $mark = fn(bool $on, string $part): string => $t($on ? 'flex.assume.own' : 'flex.assume.example', ['part' => $part]);
        $parts = [$mark(!empty($own['heat_pump_share']), $t('flex.assume.hp', ['hp' => $this->advice->share((float)$a['heat_pump_share'] * 100)]))];
        foreach (['washer', 'dishwasher'] as $k) {
            $ap = $a['appliances'][$k] ?? null;
            if ($ap === null) continue;
            $parts[] = $mark(!empty($own[$k]), $t("flex.assume.$k", ['kwh' => $this->i18n->number((float)$ap['kwh_per_cycle'], 1),
                'n' => $this->i18n->number((float)$ap['cycles_per_week'], fmod((float)$ap['cycles_per_week'], 1.0) == 0.0 ? 0 : 1)]));
        }
        $parts[] = $t('flex.assume.hours', ['h' => $this->i18n->number((float)($a['appliances']['washer']['hours'] ?? 2), 0)]);
        return $t('flex.assume.lead', ['parts' => implode('; ', $parts)]);
    }

    private function evFacts(array $utilities): ?array
    {
        if (!in_array('strom', $utilities, true)) return null;
        $evMeters = array_values(array_filter($this->meters->list('strom'), fn($m) => Utilities::roleOf('strom', $m) === 'ev_charger'));
        if ($evMeters === []) return null;
        [$grid, $feed] = $this->gridAndFeedCt();
        $topicMeters = []; $kwhAll = 0.0; $solarAll = 0.0;
        $names = $this->i18n->t('format.monthsShort');
        $short = array_map('trim', explode(',', $names));
        foreach ($evMeters as $m) {
            $rows = array_values(array_filter($this->rows('strom', $m), fn($r) => (int)$r['year'] === $this->year));
            if ($rows === []) continue;
            $kwh = array_sum(array_map(fn($r) => (float)($r['kwh'] ?? 0), $rows));
            $evcc = [];
            if ($this->evcc !== null) {
                try { $evcc = $this->evcc->monthly((string)$m['id'], $this->year); } catch (\Throwable) { $evcc = []; }
            }
            $solar = array_sum(array_map(fn($x) => (float)($x['solar_kwh'] ?? 0), $evcc));
            $months = [];
            for ($mo = 1; $mo <= 12; $mo++) {
                $ym = sprintf('%d-%02d', $this->year, $mo);
                $v = null;
                foreach ($rows as $r) if ((string)$r['ym'] === $ym) $v = (float)($r['kwh'] ?? 0);
                $months[] = ['ym' => $ym, 'label' => $short[$mo - 1] ?? (string)$mo, 'value' => $v, 'prev' => null,
                             'part' => isset($evcc[$ym]) ? (float)($evcc[$ym]['solar_kwh'] ?? 0) : null];
            }
            $cost = null;
            if ($this->evReport !== null) {
                try { $cost = (float)($this->evReport->report((string)$m['id'], $this->year)['total']['amount_eur'] ?? 0); } catch (\Throwable) { $cost = null; }
            }
            $parent = !empty($m['parent_meter_id']) ? $this->meters->get('strom', (string)$m['parent_meter_id']) : null;
            $topicMeters[] = [
                'name' => (string)$m['name'], 'kwh' => round($kwh, 1), 'solar_kwh' => round($solar, 1),
                'solar_pct' => $kwh > 0 && $solar > 0 ? round($solar / $kwh * 100, 1) : null,
                'cost_eur' => $cost, 'months' => $months, 'has_solar' => $solar > 0,
                'sentence' => $this->i18n->t($solar > 0 ? 'report.topic.ev.sentenceSolar' : 'report.topic.ev.sentence', [
                    'name' => (string)$m['name'], 'kwh' => $this->i18n->number($kwh, 0),
                    'pct' => $kwh > 0 ? $this->advice->share($solar / $kwh * 100) : '–', 'solar' => $this->i18n->number($solar, 0),
                ]),
                'cost_text' => $cost !== null && $cost > 0 ? $this->i18n->t('report.topic.ev.cost', ['amount' => $this->advice->approx($cost)]) : null,
                'sub_text' => $parent !== null ? $this->i18n->t('report.topic.ev.subMeter', ['parent' => (string)$parent['name']]) : null,
            ];
            $kwhAll += $kwh; $solarAll += $solar;
        }
        if ($topicMeters === []) return null;
        if ($solarAll > 0) $this->term('subMeter');
        return [
            'facts' => ['kwh' => $kwhAll, 'solar_kwh' => $solarAll, 'grid_ct' => $grid, 'feed_ct' => $feed],
            'topic' => ['meters' => $topicMeters],
        ];
    }

    /**
     * v3.13.0 (Paket K2a) — Budget des Mietverhältnisses für das Berichtsjahr: Zeitraum um den 31.12., Daten vom Tag des
     * Berichts (Lektion 103: den Stichtag durchreichen). Bis dahin war der 31.12. auch die Grenze der Daten: Die Ablesung,
     * die den Dezember abschließt, liegt am 01.01. des Folgejahres (eine Ablesung am Tag D zählt bis D − 1), der Dezember
     * eines abgeschlossenen Jahres galt nie als gemessen, und der Bericht nahm den Dezember des Vorjahres.
     *
     * @return array<string,mixed>
     */
    private function yearBudget(array $t): array
    {
        return $this->tenancyBudget->budget((string)$t['id'], $this->year . '-12-31', $this->today);
    }

    /** Mietverhältnis: Vorauszahlung (Stand heute), Abrechnung und CO₂-Aufteilung des Berichtsjahres. */
    private function tenancyFacts(): ?array
    {
        if ($this->tenancies === null || $this->tenancyBudget === null) return null;
        $list = $this->tenancies->list();
        if ($list === []) return null;
        $t = null;
        foreach ($list as $x) {
            if ((string)($x['start'] ?? '') <= $this->today && (empty($x['end']) || (string)$x['end'] >= $this->today)) { $t = $x; break; }
        }
        $t ??= $list[0];
        $budget = $this->tenancyBudget->budget((string)$t['id'], $this->today);
        $yearBudget = null;
        try { $yearBudget = $this->yearBudget($t); } catch (\Throwable) { $yearBudget = null; }
        $statement = null;
        foreach ($this->tenancies->statementsOf((string)$t['id']) as $s) {
            if (substr((string)($s['period_to'] ?? ''), 0, 4) === (string)$this->year) $statement = $s;
        }
        $co2 = null;
        if ($this->co2Split !== null) {
            try {
                $c = $this->co2Split->forYear($this->year);
                if (!empty($c['supported']) && ($c['landlord_amount_eur'] ?? null) !== null) {
                    $co2 = ['landlord_amount_eur' => (float)$c['landlord_amount_eur'], 'case' => (string)($c['case'] ?? ''),
                            'stage' => $c['stage'] ?? null, 'deadline' => $c['deadline'] ?? null, 'co2_cost_eur' => $c['co2_cost_eur'] ?? null,
                            'area_assumed' => !empty($c['area_assumed']), 'area_m2' => $c['area_m2'] ?? null];   // v3.6.0
                    $this->term('co2Split');
                }
            } catch (\Throwable) {
                $co2 = null;
            }
        }
        $label = (string)($t['label'] ?? '');
        $this->term('prepayment');
        $sentences = [];
        // v3.13.0 — ohne Preise (oder einem Zähler ohne Preis) kennt die App die Kosten nicht: kein Guthaben aus der ganzen
        // Vorauszahlung, keine Empfehlung, kein Verlauf
        $noPrice = !empty($budget['price_missing']);
        $sentences[] = $this->i18n->t($noPrice ? 'report.topic.tenancy.budgetPriceMissing' : 'report.topic.tenancy.budget', [
            'from' => $this->i18n->date((string)$budget['period_from']), 'to' => $this->i18n->date((string)$budget['period_to']),
            'expected' => $this->advice->approx((float)$budget['expected_eur']), 'prepaid' => $this->advice->approx((float)$budget['prepaid_eur']),
        ]);
        if ($statement !== null && ($statement['result_eur'] ?? null) !== null) {
            $sentences[] = $this->i18n->t((float)$statement['result_eur'] > 0 ? 'report.topic.tenancy.statementDue' : 'report.topic.tenancy.statementCredit', [
                'year' => $this->year, 'amount' => $this->advice->approx(abs((float)$statement['result_eur'])),
            ]);
        }
        if ($co2 !== null) {
            $sentences[] = $this->i18n->t($co2['case'] === 'central' ? 'report.topic.tenancy.co2Central' : 'report.topic.tenancy.co2Claim', [
                'year' => $this->year, 'amount' => $this->advice->approx((float)$co2['landlord_amount_eur']),
                'date' => $co2['deadline'] !== null ? $this->i18n->date((string)$co2['deadline']) : '–',
            ]);
            // v3.6.0 — Stufe und Betrag hängen an einer nur angenommenen Fläche
            if ($co2['area_assumed']) {
                $sentences[] = $this->i18n->t('report.topic.tenancy.co2AreaAssumed', ['area' => $this->i18n->number((float)$co2['area_m2'], 0)]);
            }
        }
        $months = [];
        $names = array_map('trim', explode(',', $this->i18n->t('format.monthsShort')));
        $cumExp = 0.0; $cumPaid = 0.0;
        foreach ($noPrice ? [] : $budget['months'] ?? [] as $i => $m) {
            $cumExp += (float)($m['expected_eur'] ?? 0); $cumPaid += (float)($m['prepaid_eur'] ?? 0);
            $mo = (int)substr((string)($m['ym'] ?? ''), 5, 2);
            $months[] = ['label' => $names[$mo - 1] ?? (string)$mo, 'value' => round($cumExp - $cumPaid, 2), 'projected' => empty($m['measured'])];
        }
        return [
            'budget' => ['id' => (string)$t['id'], 'label' => $label, 'projected_result_eur' => $noPrice ? null : $budget['projected_result_eur'] ?? null,
                         'suggested_prepayment_eur' => $noPrice ? null : $budget['suggested_prepayment_eur'] ?? null, 'period_to' => $budget['period_to'] ?? null,
                         'price_missing' => $noPrice],
            'co2' => $co2,
            'year_costs' => !empty($yearBudget['price_missing']) ? null : $yearBudget['components'] ?? null,
            'topic' => [
                'label' => $label, 'sentences' => $sentences,
                'as_of_today' => true, 'path' => $months,
                'projected_result_eur' => $noPrice ? null : $budget['projected_result_eur'] ?? null,
                'statement_result_eur' => $statement['result_eur'] ?? null,
                'co2' => $co2,
            ],
        ];
    }

    private function billFacts(array $consumptionU): array
    {
        if ($this->bills === null) return [];
        $out = [];
        foreach ($consumptionU as $u) {
            if (!Utilities::supportsBillCheck($u)) continue;
            foreach ($this->bills->list($u) as $b) {
                if (substr((string)($b['period_to'] ?? ''), 0, 4) !== (string)$this->year) continue;
                $c = $this->bills->compare($u, (string)$b['id']);
                $out[] = ['id' => (string)$b['id'], 'utility' => $u, 'label' => $this->i18n->utilityLabel($u),
                          'verdict' => (string)($c['verdict'] ?? 'ok'), 'delta_eur' => (float)($c['delta']['eur'] ?? 0),
                          'from' => (string)($c['period_from'] ?? $b['period_from'] ?? ''), 'to' => (string)($c['period_to'] ?? $b['period_to'] ?? '')];
            }
        }
        return $out;
    }

    /** Zäsur (F1011): Steigung je Gradtag vorher/nachher, nur wenn belegt. */
    private function baselineFacts(array $consumptionU, array $yd): array
    {
        $out = [];
        $normal = 0.0;
        foreach ($this->consumption->hddNormals() as $n) $normal += (float)($n['mean'] ?? 0);
        foreach ($consumptionU as $u) {
            if (!Utilities::isHgtRelevant($u) || Utilities::isDelivery($u)) continue;
            foreach ($this->rootMeters($u) as $m) {
                $ev = MeterService::activeBaselineEvent($m, $this->today);
                if ($ev === null) continue;
                $b = $this->consumption->baselineComparison($u, $m, $this->rows($u, $m));
                if ($b === null || empty($b['significant'])) continue;
                $this->term('baseline');
                $out[] = ['utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'significant' => true,
                          'delta_pct' => (float)$b['delta_pct'], 'slope_before' => (float)$b['before']['slope'],
                          'slope_after' => (float)$b['after']['slope'], 'hdd_normal_year' => $normal,
                          'price_ct' => self::priceCt($yd[$u][$this->year]),
                          'date' => (string)($ev['date'] ?? ''), 'event' => (string)($ev['label'] ?? '')];
            }
        }
        return $out;
    }

    // ── Sektionen ────────────────────────────────────────────────────────

    /**
     * v3.9.0 (Skeptiker N3) — Einträge aus „Zu tun“ ohne eigenes Datum (Vorschlag zur Heizgrenze,
     * Ablesung prüfen, doppelt eingetragen, Hinweis auf die Zäsur) sind keine Fristen oder Termine.
     * Bis dahin standen sie im Bericht als Termine „heute“. v3.14.0 (#69) — ebenso „Stand aus Home Assistant steht“
     * und der Nachholverbrauch danach (E11). v3.15.0 (#112, E78) — ebenso der Hinweis auf das Klimanormal der Beispiele.
     */
    public const AGENDA_NOT_DATES = ['climate_normal_sample',
                                     'attachment_damaged',   // v3.15.1 (#142) — beschädigter Beleg
                                     'heat_limit', 'reading_check', 'reading_duplicate', 'reading_catchup', 'level_shift', 'reading_stale'];

    private function agendaSection(array $events, array $contracts): array
    {
        $rows = [];
        // v3.11.0 (F1035) — ein Befund „Rechte als Kunde“ ist nur mit Frist ein Termin (A3, A7)
        $events = array_values(array_filter($events, fn($e) => !in_array((string)($e['kind'] ?? ''), self::AGENDA_NOT_DATES, true)
            && !(($e['kind'] ?? '') === 'rights' && empty($e['ref']['deadline']))));
        // fällige Ablesungen in einer Zeile statt einer je Zähler
        $readings = array_values(array_filter($events, fn($e) => ($e['kind'] ?? '') === 'reading_due' && !empty($e['due_now'])));
        if (count($readings) > 1) {
            $events = array_values(array_filter($events, fn($e) => !(($e['kind'] ?? '') === 'reading_due' && !empty($e['due_now']))));
            $names = array_values(array_unique(array_map(fn($e) => (string)($e['params']['meter'] ?? $e['title']), $readings)));
            $events[] = ['date' => $this->today, 'kind' => 'reading_due', 'severity' => 'due', 'days' => 0,
                         'title' => $this->i18n->t('report.advice.readings.title') . ': ' . implode(', ', $names)];
        }
        foreach ($events as $e) {
            $rows[] = ['date' => (string)$e['date'], 'date_text' => $this->i18n->date((string)$e['date']), 'title' => (string)$e['title'],
                       'kind' => (string)$e['kind'], 'severity' => (string)($e['severity'] ?? ''), 'days' => (int)$e['days'],
                       'state' => $e['days'] < 0 ? $this->i18n->t('report.agenda.overdue')
                           : ($e['days'] === 0 ? $this->i18n->t('report.agenda.today') : $this->i18n->tp('report.agenda.inDays', $e['days'], ['days' => $e['days']]))];
        }
        usort($rows, fn($a, $b) => strcmp($a['date'], $b['date']));
        $timelines = [];
        foreach ($contracts as $c) {
            if (empty($c['is_current']) || empty($c['start'])) continue;
            // v3.9.0 (L1) — „endet zum“: der letzte Tag (switch_date ist der Tag danach; bis v3.7 „zum 01.12.“ bei Ende 30.11.)
            $end = $c['is_open_ended']
                ? ($c['cancel_by'] !== null && !empty($c['switch_date']) ? date('Y-m-d', (int)strtotime($c['switch_date'] . ' -1 day')) : null)
                : ($c['end'] ?? $c['effective_end']);
            $points = [['date' => (string)$c['start'], 'label' => $this->i18n->t('report.timeline.start'), 'text' => $this->i18n->date((string)$c['start'])]];
            if ($c['cancel_by'] !== null && $c['switchable']) {
                $points[] = ['date' => (string)$c['cancel_by'], 'label' => $this->i18n->t('report.timeline.cancel'), 'text' => $this->i18n->date((string)$c['cancel_by'])];
                $this->term('noticeDeadline');
            }
            if (is_array($c['price_increase'])) {
                $points[] = ['date' => (string)$c['price_increase']['from'], 'label' => $this->i18n->t('report.timeline.price'),
                             'text' => $this->i18n->date((string)$c['price_increase']['from'])];
            }
            if ($end !== null) $points[] = ['date' => (string)$end, 'label' => $this->i18n->t('report.timeline.end'), 'text' => $this->i18n->date((string)$end)];
            $sentence = $c['cancel_by'] !== null && $c['switchable']
                ? $this->i18n->t($c['is_open_ended'] ? 'report.timeline.textOpen' : 'report.timeline.text', [
                    'start' => $this->i18n->date((string)$c['start']), 'cancel' => $this->i18n->date((string)$c['cancel_by']),
                    'end' => $end !== null ? $this->i18n->date((string)$end) : '–'])
                : ($end !== null
                    ? $this->i18n->t('report.timeline.textNoNotice', ['start' => $this->i18n->date((string)$c['start']), 'end' => $this->i18n->date((string)$end)])
                    : $this->i18n->t('report.timeline.textRunning', ['start' => $this->i18n->date((string)$c['start'])]));
            // v3.14.0 — Grundversorgung (Strom, Gas, Land mit Regeln): jederzeit mit zwei Wochen Frist, wie Vertragskarte und
            // Zeitstrahl; frühestes Ende = der Tag vor `switch_date`. Bis v3.13 stand hier ohne Stichtag nur „Vertrag von … bis
            // …“ bzw. „ohne festes Ende“, mit eingetragener Frist ein Stichtag, der in der Grundversorgung nicht gilt
            $basic = !empty($c['basic_supply']) && !empty($c['switch_date']);
            if ($basic) {
                $sentence = $this->i18n->t('report.timeline.textBasic', ['start' => $this->i18n->date((string)$c['start']),
                    'end' => $this->i18n->date(date('Y-m-d', (int)strtotime($c['switch_date'] . ' -1 day')))]);
            }
            $timelines[] = [
                'utility' => $c['utility'], 'label' => $c['label'], 'provider' => $c['provider'], 'meter_name' => $c['meter_name'],
                'points' => $points, 'sentence' => $sentence,
                // für explainer.js timelineHtml() in der Druckansicht
                'explainer' => ['start' => $c['start'], 'end' => $c['end'], 'effective_end' => $c['effective_end'],
                    'is_open_ended' => $c['is_open_ended'], 'cancel_by' => $c['switchable'] ? $c['cancel_by'] : null,
                    'switch_date' => $c['switch_date'], 'price_increase' => $c['price_increase']],
            ];
            // … und das Bild der Druckansicht sagt dasselbe (explainer.js liest `notice_basis` und `renewed`, additiv)
            if ($basic) $timelines[count($timelines) - 1]['explainer'] += ['notice_basis' => 'basic_supply', 'renewed' => $c['renewed']];
            // v3.15.0 (#120, additiv, nur wenn wahr) — die Vertragszeile nach außen trägt die Grundversorgung selbst. Der
            // CHANGELOG 3.14.0 sagte `basic_supply` zu; gesetzt war es nur an der internen Zeile (contractFacts)
            if (!empty($c['basic_supply'])) $timelines[array_key_last($timelines)]['basic_supply'] = true;
        }
        return ['events' => $rows, 'timelines' => $timelines, 'as_of_today' => true];
    }

    private function moneySection(array $consumptionU, array $utilities, array $yd, array $totals, array $contracts): ?array
    {
        $y = $this->year; $p = $y - 1;
        // v3.13.0 — Arten, denen in diesem Jahr ein Arbeitspreis fehlt: keine Kosten, dafür „Preis fehlt“ (yearData)
        $missing = array_values(array_filter($consumptionU, fn($u) => !empty($yd[$u][$y]['price_missing'])));
        // ebenso ein laufender Vertrag mit Abschlag ohne gemessenen Verbrauch: Der Abschnitt sagt, warum kein Betrag dasteht
        $tooFewAny = array_filter($contracts, fn($c) => !empty($c['has_advance']) && !empty($c['is_current']) && !empty($c['projection_missing'])) !== [];
        if (($totals['cost_now'] ?? 0) <= 0 && $missing === [] && !$tooFewAny) return null;
        $by = [];
        // v3.7.0 (#33) — Kosten ohne Bonus, wie die Kachel; die Boni stehen darunter (bonus_notes)
        foreach ($consumptionU as $u) {
            $now = $yd[$u][$y];
            if (!$now['priced'] || $now['cost_gross'] == 0.0) continue;
            $prev = $yd[$u][$p];
            $by[] = ['utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'cost' => round($now['cost_gross'], 2),
                     'prev' => $prev['priced'] && $prev['coverage'] >= 12 && (int)($now['price_missing_days'] ?? 0) === 0
                        && (int)($prev['price_missing_days'] ?? 0) === 0 ? round($prev['cost_gross'], 2) : null,   // v3.14.0 (Paket D4b)
                     'color' => (string)Utilities::get($u)['color'], 'text' => $this->i18n->money(round($now['cost_gross']), 0)];
        }
        usort($by, fn($a, $b) => $b['cost'] <=> $a['cost']);
        $revenue = [];
        foreach ($utilities as $u) {
            if (Utilities::accountingKind($u) !== 'feed_in') continue;
            $now = $yd[$u][$y];
            if ($now['cost'] <= 0) continue;
            $revenue[] = ['utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'value' => round($now['cost'], 2),
                          'text' => $this->i18n->t('report.money.revenue', ['label' => $this->i18n->utilityLabel($u), 'amount' => $this->advice->approx($now['cost'])])];
        }
        // Kosten je Monat (Summe der Arten mit Vertrag bzw. Lieferungen) gegen Vorjahr
        $names = array_map('trim', explode(',', $this->i18n->t('format.monthsShort')));
        $monthly = []; $bonusItems = [];
        for ($mo = 1; $mo <= 12; $mo++) {
            $v = null; $pv = null;
            foreach ($consumptionU as $u) {
                if ($yd[$u][$y]['priced'] && $yd[$u][$y]['cost_months_gross'][$mo] !== null) $v = ($v ?? 0.0) + $yd[$u][$y]['cost_months_gross'][$mo];
                if ($yd[$u][$p]['priced'] && $yd[$u][$p]['cost_months_gross'][$mo] !== null) $pv = ($pv ?? 0.0) + $yd[$u][$p]['cost_months_gross'][$mo];
            }
            $monthly[] = ['ym' => sprintf('%d-%02d', $y, $mo), 'label' => $names[$mo - 1] ?? (string)$mo,
                          'value' => $v !== null ? round(max(0.0, $v), 2) : null, 'prev' => $pv !== null ? round(max(0.0, $pv), 2) : null];
        }
        // v3.7.0 (#33, #35) — je Bonus ein Satz mit Datum, Art und Notiz, dazu was er bewirkt
        foreach ($consumptionU as $u) if ($yd[$u][$y]['priced']) foreach ($yd[$u][$y]['bonus_items'] as $b) $bonusItems[] = $b;
        $bonusNotes = $bonusItems === [] ? [] : [$this->bonusSentence($bonusItems)];
        // Saldo je laufendem Vertrag (Stand heute)
        $balances = [];
        foreach ($contracts as $c) {
            // v3.13.0 — ohne Arbeitspreis kein erwarteter Saldo: der Satz „Preis fehlt“ statt eines Guthabens, kein Rat zum Abschlag;
            // ebenso ohne gemessenen Verbrauch (`projection_missing`, nur der Anfangsstand): „noch kein Betrag“
            $tooFew = !empty($c['projection_missing']) && empty($c['price_missing']);
            // v3.15.0 (E79, #122) — ebenso ohne Abschlag im laufenden Zeitraum: kein Saldo, der Satz „kein Abschlag eingetragen“
            $noAdv = !empty($c['advance_missing']) && empty($c['price_missing']) && !$tooFew;
            if (!empty($c['has_advance']) && !empty($c['is_current']) && (!empty($c['price_missing']) || $tooFew || $noAdv)) {
                $balances[] = [
                    'utility' => $c['utility'], 'label' => $c['label'], 'provider' => $c['provider'], 'meter_name' => $c['meter_name'],
                    'projected_end_balance' => null, 'current_advance' => (float)($c['current_advance'] ?? 0), 'suggested_advance' => null,
                    'uncertain' => null, 'band' => null, 'price_missing' => !$tooFew && !$noAdv, 'projection_missing' => $tooFew ? (string)$c['projection_missing'] : null,
                    'text' => $this->i18n->t($noAdv ? 'report.money.balanceNoAdvance' : ($tooFew ? 'report.money.balanceTooFewReadings' : 'report.money.balancePriceMissing'),
                        ['date' => $this->i18n->date((string)($c['settle_date'] ?? $this->today))]),
                    'advance_text' => null, 'path' => [], 'color' => (string)Utilities::get($c['utility'])['color'],
                    'settle_on' => $c['settle_date'] ?? null, 'explainer' => null,
                ];
                continue;
            }
            // v3.15.0 (#128, E99 F5) — Einspeisung mit Abschlagsplan: ein Satz wie die Saldo-Karte (Abschläge der Vergütung zu niedrig,
            // zu hoch oder ausgeglichen), ohne Ampel (`has_advance` bleibt falsch), ohne Rat zum Abschlag, ohne Verlauf und ohne
            // „Wohin geht mein Geld?“ (beide sprechen von Kosten). Vorzeichen der Einspeisung: positiv kommt etwas nach.
            // v3.15.1 (#136) — noch weniger Tage gemessen als offen: kein Betrag, der Satz sagt es (bis dahin „voraussichtlich zu hoch“)
            if (!empty($c['feed_in_outlook_missing']) && !empty($c['is_current'])) {
                $balances[] = [
                    'utility' => $c['utility'], 'label' => $c['label'], 'provider' => $c['provider'], 'meter_name' => $c['meter_name'],
                    'projected_end_balance' => null, 'current_advance' => (float)($c['current_advance'] ?? 0), 'suggested_advance' => null,
                    'uncertain' => null, 'band' => null,
                    'text' => $this->i18n->t('report.money.balanceTooFewReadings', ['date' => $this->i18n->date((string)($c['settle_date'] ?? $this->today))]),
                    'advance_text' => null, 'path' => [], 'color' => (string)Utilities::get($c['utility'])['color'],
                    'settle_on' => $c['settle_date'] ?? null, 'explainer' => null, 'feed_in' => true,
                ];
                continue;
            }
            if (!empty($c['feed_in_plan']) && !empty($c['is_current']) && ($c['projected_end_balance'] ?? null) !== null) {
                $bal = (float)($c['payouts_open_at_settle'] ?? $c['projected_end_balance']);
                $date = $this->i18n->date((string)($c['settle_date'] ?? $this->today));
                $text = abs($bal) < 1 ? $this->i18n->t('report.money.balanceFeedInEven', ['date' => $date])
                    : $this->i18n->t($bal > 0 ? 'report.money.balanceFeedInDue' : 'report.money.balanceFeedInCredit', ['date' => $date, 'amount' => $this->advice->approx(abs($bal))]);
                $balances[] = [
                    'utility' => $c['utility'], 'label' => $c['label'], 'provider' => $c['provider'], 'meter_name' => $c['meter_name'],
                    'projected_end_balance' => round($bal, 2), 'current_advance' => (float)($c['current_advance'] ?? 0), 'suggested_advance' => null,
                    'uncertain' => null, 'band' => null, 'text' => $text, 'advance_text' => null, 'path' => [],
                    'color' => (string)Utilities::get($c['utility'])['color'], 'settle_on' => $c['settle_date'] ?? null, 'explainer' => null,
                    'feed_in' => true,
                ];
                $this->term('balance', 'advance');
                continue;
            }
            if (empty($c['has_advance']) || empty($c['is_current']) || ($c['projected_end_balance'] ?? null) === null) continue;
            $bal = (float)$c['projected_end_balance'];
            $adv = (float)($c['current_advance'] ?? 0);
            $sugg = $c['suggested_advance'];
            // Mangel 11 — ein Vorschlag ≤ 0 wird nicht als Betrag gezeigt
            $show = $sugg !== null && (float)$sugg > 0 && abs((float)$sugg - $adv) >= 1;
            $date = $this->i18n->date((string)($c['settle_date'] ?? $this->today));
            $text = abs($bal) < 1 ? $this->i18n->t('report.money.balanceEven', ['date' => $date])
                : $this->i18n->t($bal > 0 ? 'report.money.balanceDue' : 'report.money.balanceCredit', ['date' => $date, 'amount' => $this->advice->approx(abs($bal))]);
            $advText = $show ? $this->i18n->t('report.money.advanceSuggested', ['old' => $this->i18n->money(round($adv), 0), 'new' => $this->i18n->money(round((float)$sugg), 0)])
                : ($bal < 0 && ($sugg === null || (float)$sugg <= 0) ? $this->i18n->t('report.money.advanceLower') : null);
            // v3.15.1 (#137) — vor dem ersten Abschlag ist noch keiner gezahlt: nicht „die gezahlten Abschläge reichen schon“
            if (!empty($c['advance_upcoming']) && !$show) $advText = null;
            // v3.7.0 (wirklichkeit-2) — unsichere Schätzung: Spanne und Grund statt eines Betrags
            $unc = $c['projection_uncertain'] ?? null;
            $band = !is_array($unc) && is_array($c['projection_band'] ?? null) ? $c['projection_band'] : null;
            if (is_array($unc)) {
                [$text, $advText] = $this->advice->uncertainBalance($unc, $date);
            } elseif ($band !== null) {
                // v3.10.0 (R2-3) — sichere Schätzung mit Breite: der Satz der Karte („je nach Wetter und Schätzung …“)
                $text .= ' ' . $this->advice->bandSentence($band);
            }
            // v3.14.0 (Paket D4b, W2-50) — Tage ohne Arbeitspreis im Saldo (contractFacts `price_missing_days`, über eine Abrechnung
            // mehrerer Verträge die aller Teile): wie die Saldo-Karte kein Guthaben und keine Nachzahlung, keine Spanne und kein Rat
            // zum Abschlag, sondern der vorläufige Betrag und die Tage. Der Saldo zählt sie ohne Verbrauchskosten, ist also zu günstig.
            $pmDays = (int)($c['price_missing_days'] ?? 0);
            if ($pmDays > 0) {
                $text = $this->i18n->tp('report.money.balanceProvisional', $pmDays, ['date' => $date, 'count' => $pmDays,
                    'amount' => $this->i18n->t('utility.balance.provisionalAmount', ['value' => $this->advice->approx(abs($bal))])]);
                $advText = null; $unc = null; $band = null; $show = false;
            }
            $path = [];
            foreach ((array)($c['balance_path'] ?? []) as $pt) {
                $path[] = ['label' => $this->i18n->month((string)$pt['ym']), 'value' => (float)$pt['balance'], 'projected' => !empty($pt['estimated'])];
            }
            $balances[] = [
                'utility' => $c['utility'], 'label' => $c['label'], 'provider' => $c['provider'], 'meter_name' => $c['meter_name'],
                'projected_end_balance' => round($bal, 2), 'current_advance' => $adv, 'suggested_advance' => $show ? (float)$sugg : null,
                'uncertain' => is_array($unc) ? $unc : null,
                'band' => $band,   // v3.10.0 (R2-3, additiv)
                'text' => $text, 'advance_text' => $advText, 'path' => $path, 'color' => (string)Utilities::get($c['utility'])['color'],
                // v3.9.0 (L1) — der Abrechnungstag (letzter Tag des Zeitraums), wie Karte und Werkstatt
                'settle_on' => $c['settle_date'] ?? null,
                // v3.10.0 — „Wohin geht mein Geld?“ beschreibt den Vertrag selbst (sein Verlauf endet bei seinem Saldo)
                'explainer' => ['balance_path' => $c['balance_path'], 'energy_cost_to_date' => $c['energy_cost_to_date'],
                    'base_to_date' => $c['base_to_date'], 'bonus_to_date' => $c['bonus_to_date'],
                    'projected_end_balance' => $c['own']['projected_end_balance'] ?? $c['projected_end_balance'],
                    'settle_on' => $c['settle_date'] ?? null,
                    // v3.7.0 (Schritt 3) — „Wohin geht mein Geld?“ zeigt dann die Spanne; v3.10.0 (Skeptiker H1) — die
                    // Felder des Vertrags und die Summe der Abrechnung (`settle_*`), das Bild nimmt sie wie die Karte
                    'projection_uncertain' => $c['own']['projection_uncertain'] ?? null,
                    'projection_band' => $c['own']['projection_band'] ?? null] + (array)($c['own']['settle'] ?? []),
            ];
            // v3.14.0 (Paket D4b, W2-50, additiv) — vorläufig: die Tage am Eintrag, ohne „Wohin geht mein Geld?“ (es nennt Guthaben
            // oder Nachzahlung)
            if ($pmDays > 0) $balances[array_key_last($balances)] = ['explainer' => null, 'price_missing_days' => $pmDays] + $balances[array_key_last($balances)];
            $this->term('balance', 'advance');
        }
        $forecast = $this->forecastNextYear($consumptionU);
        $t = $totals;
        $sentence = ($t['cost_now'] ?? 0) <= 0 ? '' : ($t['cost_pct'] === null
            ? $this->i18n->t('report.money.sentenceNoPrevious', ['amount' => $this->advice->approx((float)$t['cost_now']), 'year' => $y])
            : $this->i18n->t('report.money.sentence', [
                'amount' => $this->advice->approx((float)$t['cost_now']), 'year' => $y, 'pct' => $this->advice->pct((float)$t['cost_pct']), 'prev' => $p,
                'price' => $this->signed((float)$t['price_effect']), 'volume' => $this->signed((float)$t['volume_effect']),
            ]));
        // v3.13.0 — die Arten ohne Arbeitspreis nennt der Satz, statt ihre Kosten als Grundpreis mitzuzählen
        if ($missing !== []) {
            $sentence = trim($sentence . ' ' . $this->i18n->t('report.money.priceMissing', ['year' => $y,
                'labels' => implode(', ', array_map(fn($u) => $this->i18n->utilityLabel($u), $missing))]));
        }
        // v3.14.0 (E22) — Arten mit Teilmonaten ohne Preis: Ihre Kosten zählen nur die Tage mit Preis, der Satz nennt die Tage
        foreach ($consumptionU as $u) {
            $n = (int)($yd[$u][$y]['price_missing_days'] ?? 0);
            if ($n > 0) $sentence = trim($sentence . ' ' . $this->i18n->tp('report.money.priceMissingDays', $n, ['year' => $y, 'label' => $this->i18n->utilityLabel($u)]));
            // v3.15.0 (b4c, #88, E86) — Preise je Monat: die Monate, die mit dem Preis eines früheren rechnen, beim Namen
            $carried = (array)($yd[$u][$y]['price_carried_months'] ?? []);
            if ($carried !== []) {
                $sentence = trim($sentence . ' ' . $this->i18n->tp('report.money.priceCarried', count($carried), ['year' => $y,
                    'label' => $this->i18n->utilityLabel($u), 'list' => implode(', ', array_map(fn($ym) => $this->i18n->month((string)$ym), $carried))]));
            }
        }
        return [
            'total' => ['cost' => $t['cost_now'], 'prev' => $t['cost_prev'], 'pct' => $t['cost_pct'],
                        'price_effect' => $t['price_effect'], 'volume_effect' => $t['volume_effect'], 'sentence' => $sentence],
            'by_utility' => $by, 'revenue' => $revenue,
            'monthly' => $monthly, 'bonus_notes' => $bonusNotes,
            'balances' => $balances, 'balances_as_of_today' => true,
            'forecast' => $forecast,
        ];
    }

    /**
     * v3.7.0 (GitHub #33, #35) — die Boni als ein Satz: je Bonus Art, Datum,
     * Betrag und Notiz („Bonus (Neukunde) am 15.03.2025: ca. 100 €;
     * Sonstige Gutschrift am … (Kulanz)“), dann was er bewirkt: Die Kosten
     * zählen ohne ihn, der Saldo mit ihm — wie die Kachel der Verbrauchsart.
     *
     * @param list<array<string,mixed>> $items
     */
    private function bonusSentence(array $items): string
    {
        usort($items, fn($a, $b) => (string)($a['credit_date'] ?? '') <=> (string)($b['credit_date'] ?? ''));
        $parts = [];
        foreach ($items as $b) {
            $type = (string)($b['type'] ?? '');
            $what = $type === 'sonstige' ? $this->i18n->t('contracts.bonusTypes.sonstige')
                : (in_array($type, ContractService::BONUS_TYPES, true)
                    ? $this->i18n->t('bonus.typed', ['type' => $this->i18n->t("contracts.bonusTypes.$type")]) : $this->i18n->t('bonus.generic'));
            $line = $this->i18n->t('report.money.bonus', ['what' => $what, 'date' => $this->i18n->date((string)($b['credit_date'] ?? '')),
                'amount' => $this->advice->approx((float)($b['amount_eur'] ?? 0))]);
            $note = trim((string)($b['label'] ?? ''));
            $parts[] = $note !== '' ? $this->i18n->t('bonus.withNote', ['line' => $line, 'note' => $note]) : $line;
        }
        return implode('; ', $parts) . '. ' . $this->i18n->t('report.money.bonusEffect');
    }

    private function signed(float $v): string
    {
        $r = round($v);
        return ($r > 0 ? '+' : ($r < 0 ? '-' : '±')) . $this->i18n->money(abs($r), 0);
    }

    /**
     * Erwartete Kosten der nächsten zwölf Monate (Prognose je Zähler, wie im SummaryService).
     *
     * v3.13.0 (Paket vertrag, #40) — ein Gruppenvertrag (HT/NT) zählt einmal über die Gruppe, mit
     * Grundpreis und Abschlag, statt je Zählwerk ohne beides; auch, wenn die Zählwerke Subzähler mit diesem
     * Vertrag sind (Rest-Abrechnung am Zähler davor), deren Geld zählt wie im Jahr (yearData).
     */
    private function forecastNextYear(array $consumptionU): ?array
    {
        if ($this->forecasts === null) return null;
        $sum = 0.0; $any = false;
        $estimated = 0.0; $estimatedNames = [];   // v3.14.0 (Paket D3, E21) — Geld zur Tagesrate (geschätzt)
        $missingDays = 0;   // v3.15.0 (B-03, E17) — Tage ohne Arbeitspreis in den Prognosemonaten (zum letzten bekannten Preis gerechnet)
        $assumed = [];   // v3.15.0 (b4c, #88) — JJJJ-MM → true: Prognosemonate mit angenommenem Monatspreis (über alle Arten einmal)
        foreach ($consumptionU as $u) {
            if (Utilities::isDelivery($u)) continue;
            foreach ($this->forecastTargets($u) as $m) {
                try { $f = $this->forecasts->forMeter($u, $m); } catch (\Throwable) { continue; }
                // v3.14.0 (Paket D3, E21, W2-28) — Subzähler mit eigenem Vertrag ohne eigene Prognose: Der Zähler davor zieht
                // ihn zu seiner Tagesrate ab, sein Geld zählt zur selben Rate (bis dahin fehlte es, die Summe war kleiner als
                // ihre Teile). Seine eigene Prognose bleibt leer
                $atRate = empty($f['valid']) && ($rateRows = $this->submeterRateRows($u, $m)) !== null;
                if ($atRate) $f = ['valid' => true, 'forecast' => $rateRows];
                if (empty($f['valid']) || empty($f['forecast'])) continue;
                $rows = array_slice($f['forecast'], 0, 12);
                // v3.13.0 — rechnet ein Prognosemonat ohne Arbeitspreis, sind seine Kosten keine Verbrauchskosten (wie `/api/summary`)
                if ($this->consumption->priceMissingIn($u, $m, $rows) !== []) continue;
                $missingDays += (int)array_sum($this->consumption->priceMissingDaysIn($u, $m, $rows));
                // v3.15.0 (b4c, #88, E86) — Preise je Monat: Prognosemonate mit angenommenem Preis (ForecastService `price_assumed`)
                foreach ($rows as $r) if (isset($r['price_assumed'])) $assumed[(string)($r['ym'] ?? '')] = true;
                // v3.13.0 (Paket K1) — Subzähler mit eigenem Vertrag ohne Gruppe: nur das Geld seiner Vertragstage
                $cost = MeterService::countsInTotals($m) || !empty($m['is_group'])
                    ? array_sum(array_map(fn($r) => (float)($r['cost_estimated'] ?? 0), $rows))
                    : $this->ownContractCost($u, $m, $rows);
                if ($cost > 0) { $sum += $cost; $any = true; }
                if ($atRate && $cost > 0) { $estimated += $cost; $estimatedNames[] = (string)($m['name'] ?? $m['id']); }
            }
        }
        if (!$any) return null;
        $out = ['cost' => round($sum, 2), 'text' => $this->i18n->t('report.money.forecast', ['amount' => $this->advice->approx($sum)]), 'as_of_today' => true];
        // v3.14.0 (Paket D3, E21) — gekennzeichnet: der geschätzte Teil und für welche Zähler (additiv), dazu ein Satz
        if ($estimatedNames !== []) {
            $out['estimated_cost'] = round($estimated, 2);
            $out['estimated_meters'] = $estimatedNames;
            $out['text'] .= ' ' . $this->i18n->t('report.money.forecastEstimated',
                ['amount' => $this->advice->approx($estimated), 'names' => implode(', ', $estimatedNames)]);
        }
        // v3.15.0 (B-03, E17) — die Prognose rechnet Tage ohne Arbeitspreis zum letzten bekannten Preis: sagen, wie viele (additiv)
        if ($missingDays > 0) {
            $out['price_missing_days'] = $missingDays;
            $out['text'] .= ' ' . $this->i18n->tp('report.money.forecastPriceMissingDays', $missingDays, ['count' => $missingDays]);
        }
        // v3.15.0 (b4c, #88, E86, additiv, nur wenn gesetzt) — Monate mit angenommenem Monatspreis: wie viele, als Annahme genannt
        if ($assumed !== []) {
            $out['price_assumed'] = count($assumed);
            $out['text'] .= ' ' . $this->i18n->tp('report.money.forecastPriceAssumed', count($assumed), ['count' => count($assumed)]);
        }
        return $out;
    }

    /**
     * v3.14.0 (Paket D3, E21, W2-28) — Subzähler mit eigenem Vertrag ohne eigene Prognose: seine Monate zur Tagesrate, mit
     * der ihn der Zähler davor abzieht (ForecastService::atDailyRate), in dessen ersten Prognosemonaten. Der Zähler davor
     * ist sein Elternzähler oder, rechnet der über einen Gruppenvertrag, dessen Gruppe (wie forecastTargets). Null ohne
     * Abzug: kein Subzähler mit eigenem Vertrag, oder der Zähler davor hat selbst keine Prognose (dann zählt keiner von
     * beiden, wie bisher).
     *
     * @return list<array<string,mixed>>|null
     */
    private function submeterRateRows(string $u, array $m): ?array
    {
        if ($this->forecasts === null || !empty($m['is_group']) || !$this->consumption->isDeductingSubmeter($u, $m)) return null;
        $parent = $this->meters->get($u, (string)$m['parent_meter_id']);
        if ($parent === null) return null;
        $gid = (string)($parent['meter_group_id'] ?? '');
        $target = $gid !== '' && $this->consumption->contractScope($u, $parent)[1] !== null ? $this->meters->groupTarget($u, $gid) : $parent;
        $rows = $target !== null ? $this->consumption->forMeter($u, $target) : [];
        if (count($rows) < ForecastService::MIN_MONTHS) return null;
        $start = (new \DateTimeImmutable((string)end($rows)['ym'] . '-01'))->modify('first day of next month')->format('Y-m');
        return $this->forecasts->atDailyRate($u, $m, $start);
    }

    /**
     * v3.13.0 (Paket K1) — Erwartete Kosten eines Subzählers mit eigenem Vertrag (ohne Gruppe): nur das Geld der Tage,
     * an denen sein Vertrag rechnet. An den übrigen Tagen rechnet der Zähler davor die ganze Menge (er zieht den
     * Subzähler nur an diesen Tagen ab, dieselben Verträge und Schnitttage wie ForecastService::deductionForecast);
     * die Prognose des Subzählers rechnet sie zum letzten Preis weiter und stünde sonst doppelt im Bericht (etwa nach
     * einem Vertragsende ohne Verlängerung). Im Teilmonat der feste Teil (`fixed_eur`, nur Vertragstage) und von der
     * Arbeit der Anteil zum Vertragspreis: Vertragstage ÷ Monatstage × Arbeitspreis ÷ Preis je Einheit (`unit_eur`).
     *
     * @param list<array<string,mixed>> $rows die ersten zwölf Prognosemonate
     */
    private function ownContractCost(string $u, array $meter, array $rows): float
    {
        $contracts = $this->consumption->contractScope($u, $meter)[0];
        $cuts = $this->contracts->cutDates($contracts);
        $sum = 0.0;
        foreach ($rows as $r) {
            $from = sprintf('%04d-%02d-01', (int)($r['year'] ?? 0), (int)($r['month'] ?? 0));
            $next = date('Y-m-d', (int)strtotime($from . ' +1 month'));
            $dim = (int)date('t', (int)strtotime($from));
            $days = 0;
            foreach ($this->contracts->segmentsWithin($contracts, $cuts, $from, $next) as $seg) {
                if ($seg['contract'] !== null) $days += (int)$seg['days'];
            }
            $cost = (float)($r['cost_estimated'] ?? 0);
            if ($days >= $dim) { $sum += $cost; continue; }
            if ($days <= 0) continue;
            $fixed = (float)($r['fixed_eur'] ?? 0);
            $unit = (float)($r['unit_eur'] ?? 0);
            $share = $unit > 0 && is_numeric($r['working_price_ct'] ?? null)
                ? min(1.0, $days / $dim * (float)$r['working_price_ct'] / 100 / $unit) : 0.0;
            $sum += $fixed + ($cost - $fixed) * $share;
        }
        return $sum;
    }

    /** Je Verbrauchsart eine Seite. */
    private function utilityPage(string $u, array $yd, array $eff, ?array $pvNow): ?array
    {
        $y = $this->year; $p = $y - 1;
        $now = $yd[$u][$y]; $prev = $yd[$u][$p];
        if ($now['value'] <= 0) return null;
        $unit = self::unit($u); $dec = $this->decimals($u);
        $label = $this->i18n->utilityLabel($u);
        $names = array_map('trim', explode(',', $this->i18n->t('format.monthsShort')));
        $months = [];
        for ($mo = 1; $mo <= 12; $mo++) {
            $months[] = ['ym' => sprintf('%d-%02d', $y, $mo), 'label' => $names[$mo - 1] ?? (string)$mo,
                         'value' => $now['months'][$mo] !== null ? round($now['months'][$mo], 2) : null,
                         'prev' => $prev['months'][$mo] !== null ? round($prev['months'][$mo], 2) : null,
                         'estimated' => $now['estimated'][$mo]];
        }
        $pct = $prev['value'] > 0 && $prev['coverage'] >= 12 && $now['coverage'] >= 12 ? round(($now['value'] / $prev['value'] - 1) * 100, 1) : null;
        $valueText = $this->i18n->number($now['value'], $dec) . ' ' . $unit;
        $sentence = $pct === null
            ? $this->i18n->t('report.page.sentenceNoPrevious', ['label' => $label, 'value' => $valueText, 'year' => $y])
            : $this->i18n->t('report.page.sentence', ['label' => $label, 'value' => $valueText, 'year' => $y,
                'pct' => $this->advice->pct($pct), 'prev' => $p, 'prevValue' => $this->i18n->number($prev['value'], $dec) . ' ' . $unit]);
        $notes = [];
        if ($now['coverage'] < 12) $notes[] = $this->i18n->tp('report.page.coverage', $now['coverage'], ['count' => $now['coverage']]);
        if (in_array(true, $now['estimated'], true)) { $notes[] = $this->i18n->t('report.page.estimatedNote'); $this->term('estimated'); }
        // v3.7.0 (#33, #35) — die Boni der Art mit Datum, Art und Notiz
        if ($now['has_contract'] && $now['bonus_items'] !== []) $notes[] = $this->bonusSentence($now['bonus_items']);

        $page = [
            'utility' => $u, 'label' => $label, 'unit' => $unit, 'color' => (string)Utilities::get($u)['color'],
            'value' => round($now['value'], 2), 'prev_value' => $prev['value'] > 0 ? round($prev['value'], 2) : null, 'pct' => $pct,
            'value_text' => $valueText, 'months' => $months, 'sentence' => $sentence,
            'cost' => $this->costNote($u, $now),
            'weather' => null, 'efficiency' => null, 'roles' => null, 'water' => null, 'tank' => null,
            'sub_meters' => $this->subMeters($u), 'notes' => $notes, 'weather_rows' => [],
        ];
        if ($page['sub_meters'] !== []) $this->term('subMeter');
        // Heizung: kälter oder mehr verbraucht? v3.7.0 (#37) — „Gemessen −X %“ nur, wenn
        // beide Jahre gemessen sind; sonst sagt eine Notiz, warum der Vergleich fehlt
        $interp = $now['interpolated'] + $prev['interpolated'];
        // wirklichkeit-2 — erlaubt, wenn beide Jahresgrenzen gemessen sind (die Summe ist exakt)
        $exact = self::yearExact($now) && self::yearExact($prev);
        // v3.7.0 (Schritt 3, N2) — Gütesperre nicht bestanden: der Hinweis statt „kälter oder mehr verbraucht?“
        if (($q = $this->poorFit($u)) !== null && ($now['value'] > 0 || $prev['value'] > 0)) $page['notes'][] = $this->poorFitNote($q);
        if (Utilities::isHgtRelevant($u) && $interp > 0 && $now['adj'] !== null && $prev['adj'] !== null) {
            $page['notes'][] = $exact
                ? $this->i18n->tp('report.page.interpolatedYearExact', $interp, ['count' => $interp])
                : $this->i18n->tp('report.page.interpolatedNoCompare', $interp, ['count' => $interp, 'prev' => $this->year - 1]);
        }
        if (Utilities::isHgtRelevant($u) && $exact && $now['adj'] !== null && $prev['adj'] !== null && $prev['value'] > 0) {
            [$hddNow, $hddPrev] = $this->hddPair($u);
            $cons = ($now['value'] / $prev['value'] - 1) * 100;
            $hdd = $hddPrev > 0 ? ($hddNow / $hddPrev - 1) * 100 : 0.0;
            $adj = ($now['adj'] / $prev['adj'] - 1) * 100;
            $verdict = $adj < -2 ? 'less' : ($adj > 2 ? 'more' : 'same');
            $page['weather'] = [
                'cons_pct' => round($cons, 1), 'hdd_pct' => round($hdd, 1), 'adj_pct' => round($adj, 1), 'verdict' => $verdict,
                'adj_now' => round($now['adj'], 1), 'adj_prev' => round($prev['adj'], 1),
                'text' => $this->i18n->t("report.page.weather.$verdict", ['cons' => $this->advice->pct($cons), 'hdd' => $this->advice->pct($hdd), 'adj' => $this->advice->pct($adj)]),
            ];
            $page['weather_rows'] = $this->weatherRows($u);
            $this->term('heatAdjusted', 'hdd');
            $this->sources['weather'] = true;
        }
        // Effizienzskala — ohne Skala des Landes (v2.7.0) nur die Zahl und der Grund
        foreach ($eff['per_source'] ?? [] as $s) {
            if (($s['utility'] ?? null) !== $u || ($s['kwh_per_m2'] ?? null) === null) continue;
            $params = ['class' => (string)($s['class'] ?? ''), 'value' => $this->i18n->number((float)$s['kwh_per_m2'], 0),
                       'area' => $this->i18n->number((float)($eff['wohnflaeche_m2'] ?? 0), 0)];
            $scaled = !empty($eff['scale']) && !empty($s['class']);
            // v3.9.0 (Skeptiker M2) — kein ganzes Jahr erfasst: „bisher“, nicht „je m² und Jahr“
            // (aus einem Monat stand „3 kWh je m² und Jahr“ da)
            $partial = empty($s['complete']);
            $page['efficiency'] = ['class' => $scaled ? (string)$s['class'] : null, 'kwh_per_m2' => (float)$s['kwh_per_m2'],
                'thresholds' => $scaled ? ($eff['thresholds'] ?? []) : [],
                'value_text' => $this->i18n->number((float)$s['kwh_per_m2'], 0) . ($partial ? ' kWh/m²' : ' kWh/m²·a'),
                'partial' => $partial,
                'text' => $partial
                    ? $this->i18n->tp('report.page.heatDemandPartial', (int)($s['coverage_days'] ?? 0), $params + ['count' => (int)($s['coverage_days'] ?? 0)])
                    : ($scaled ? $this->i18n->t('report.page.efficiency', $params)
                    : trim($this->i18n->t('report.page.heatDemand', $params) . ' ' . (string)($eff['scale_note'] ?? ''))),
                // v3.6.0 — Fläche nur angenommen (Default): sagen, nicht still rechnen
                'area_assumed' => !empty($eff['area_assumed']),
                'area_note' => !empty($eff['area_assumed']) ? $this->i18n->t('report.page.areaAssumed', ['area' => $params['area']]) : null];
            if ($scaled) $this->term('efficiency');
        }
        if ($u === 'strom') $page['roles'] = $this->stromRoles($pvNow);
        if ($u === 'wasser') {
            $persons = (int)$this->settings->get('wasser_personen_anzahl', 0);
            // v3.9.0 (Skeptiker M2) — je Tag über die erfassten Tage, nicht über 365 (ein erfasster
            // Monat ergab „rund 25 Liter je Person und Tag“, über seine Tage waren es rund 100)
            $yearDays = (int)date('z', mktime(0, 0, 0, 12, 31, $y)) + 1;
            $days = min($yearDays, array_sum((array)($now['days_months'] ?? [])));
            if ($persons > 0 && $days > 0) {
                $l = $now['value'] * 1000 / $persons / $days;
                $text = $this->i18n->tp('report.page.water', $persons, ['liters' => $this->i18n->number($l, 0), 'count' => $persons]);
                if ($days < $yearDays) $text .= ' ' . $this->i18n->tp('report.page.waterDays', $days, ['count' => $days]);
                // v3.9.0 (Skeptiker N14) — die Personenzahl ist nur angenommen (nicht eingetragen): sagen
                $assumed = in_array('wasser_personen_anzahl', $this->settings->assumedKeys(), true);
                if ($assumed) $text .= ' ' . $this->i18n->tp('report.page.personsAssumed', $persons, ['count' => $persons]);
                $page['water'] = ['liters_per_person_day' => round($l, 0), 'persons' => $persons, 'days' => $days,
                    'persons_assumed' => $assumed, 'text' => $text];
            }
        }
        if (Utilities::isDelivery($u)) $page['tank'] = $this->tank($u);
        return $page;
    }

    /** Heizgradtage beider Jahre (aus den Monatszeilen des ersten Zählers mit Temperaturen). */
    private function hddPair(string $u): array
    {
        foreach ($this->rootMeters($u) as $m) {
            $now = 0.0; $prev = 0.0;
            foreach ($this->rows($u, $m) as $r) {
                if ((int)$r['year'] === $this->year) $now += (float)($r['hdd'] ?? 0);
                if ((int)$r['year'] === $this->year - 1) $prev += (float)($r['hdd'] ?? 0);
            }
            if ($now > 0 && $prev > 0) return [$now, $prev];
        }
        return [0.0, 0.0];
    }

    /** Monatszeilen (bis Dezember des Berichtsjahres) für explainer.js weatherHtml(). */
    private function weatherRows(string $u): array
    {
        $out = [];
        foreach ($this->rootMeters($u) as $m) {
            foreach ($this->rows($u, $m) as $r) {
                $yr = (int)$r['year'];
                if ($yr < $this->year - 1 || $yr > $this->year) continue;
                $ym = (string)$r['ym'];
                $out[$ym] ??= ['ym' => $ym, 'kwh' => 0.0, 'hdd' => (float)($r['hdd'] ?? 0), 'heat_adjusted' => 0.0, 'days' => (int)($r['days'] ?? 0)];
                $out[$ym]['kwh'] += (float)($r['kwh'] ?? 0);
                $out[$ym]['heat_adjusted'] = ($r['heat_adjusted'] ?? null) === null || $out[$ym]['heat_adjusted'] === null
                    ? null : $out[$ym]['heat_adjusted'] + (float)$r['heat_adjusted'];
            }
        }
        ksort($out);
        return array_values($out);
    }

    /**
     * Wie die Kosten einer Art zustande kommen — statt „0,00 €“ (Mangel 4):
     * Vertrag, Nebenkosten des Mietverhältnisses oder keine Preise.
     */
    private function costNote(string $u, array $now): array
    {
        // v3.13.0 — einem Vertrag fehlt in diesem Jahr der Arbeitspreis: kein Betrag (er wäre nur der Grundpreis)
        if ($now['has_contract'] && !empty($now['price_missing'])) {
            return ['basis' => 'price_missing', 'value' => null, 'text' => $this->i18n->t('report.page.costPriceMissing')];
        }
        if ($now['has_contract']) {
            $this->term('workingPrice', 'basePrice');
            // v3.7.0 (#33) — ohne Bonus, wie die Kachel; der Bonus steht in den Hinweisen der Seite
            return ['basis' => 'contract', 'value' => round($now['cost_gross'], 2),
                    'text' => $this->i18n->t('report.page.cost', ['amount' => $this->advice->approx($now['cost_gross']),
                        'price' => self::priceCt($now) !== null ? $this->i18n->number((float)self::priceCt($now), $u === 'wasser' ? 0 : 1) : '–',
                        'unit' => self::unit($u)])];
        }
        // v3.6.0 — Heizöl, Pellets: Kosten aus den Lieferungen (Tankbuch), wie in der Übersicht
        if ($now['priced'] && Utilities::isDelivery($u)) {
            $this->term('tankBook');
            return ['basis' => 'deliveries', 'value' => round($now['cost'], 2),
                    'text' => $this->i18n->t('report.page.costDeliveries', ['amount' => $this->advice->approx($now['cost']),
                        'price' => self::priceCt($now) !== null ? $this->i18n->number((float)self::priceCt($now), 1) : '–',
                        'unit' => self::unit($u)])];
        }
        if ($this->tenancies !== null) {
            foreach ($this->tenancies->list() as $t) {
                $ids = array_merge(...array_values(array_map(fn($x) => (array)$x, (array)($t['meter_ids'] ?? []))));
                $mine = array_filter($this->rootMeters($u), fn($m) => in_array($m['id'], $ids, true));
                if ($mine === []) continue;
                $est = null;
                if ($this->tenancyBudget !== null) {
                    try {
                        $yb = $this->yearBudget($t);
                        $c = $yb['components'] ?? [];
                        $est = $u === 'waerme' ? ($c['heat_eur'] ?? null)
                            : ($u === 'wasser' ? (float)($c['warm_water_eur'] ?? 0) + (float)($c['cold_water_eur'] ?? 0) : null);
                        // v3.13.0 — ohne Preis für diese Rolle kein Betrag (er wäre 0 € oder nur ein Teil)
                        $roles = $u === 'waerme' ? ['heat'] : ['warm_water', 'cold_water'];
                        foreach ($roles as $role) if (in_array("price_missing_$role", (array)($yb['assumptions'] ?? []), true)) $est = null;
                    } catch (\Throwable) {
                        $est = null;
                    }
                }
                return ['basis' => 'tenancy', 'value' => $est !== null ? round((float)$est, 2) : null,
                        'text' => $est !== null && (float)$est > 0
                            ? $this->i18n->t('report.page.costTenancyEstimate', ['amount' => $this->advice->approx((float)$est), 'label' => (string)($t['label'] ?? '')])
                            : $this->i18n->t('report.page.costTenancy', ['label' => (string)($t['label'] ?? '')])];
            }
        }
        return ['basis' => 'none', 'value' => null, 'text' => $this->i18n->t('report.page.costNone')];
    }

    /** Subzähler und Zähler außerhalb der Summen dieser Art — als „davon“, mit Erklärung statt 0 €. */
    private function subMeters(string $u): array
    {
        $out = [];
        $vf = self::valueField($u); $dec = $this->decimals($u);
        foreach ($this->meters->list($u) as $m) {
            if (MeterService::countsInTotals($m)) continue;
            $v = 0.0; $n = 0;
            foreach ($this->rows($u, $m) as $r) if ((int)$r['year'] === $this->year) { $v += (float)($r[$vf] ?? 0); $n++; }
            if ($n === 0) continue;
            $role = Utilities::roleOf($u, $m);
            $parent = !empty($m['parent_meter_id']) ? $this->meters->get($u, (string)$m['parent_meter_id']) : null;
            // v3.9.0 (Skeptiker M8) — mit eigenem Vertrag rechnet der Elternvertrag nur den Rest;
            // „die Kosten laufen über dessen Vertrag“ stimmt nur ohne
            $key = $parent !== null
                ? ($this->consumption->isDeductingSubmeter($u, $m) ? 'report.page.subMeterOwnContract' : 'report.page.subMeter')
                : ($role === 'heat_pump_output' ? 'report.page.heatPumpOutput' : 'report.page.outsideTotals');
            $out[] = ['name' => (string)$m['name'], 'role' => $role, 'value' => round($v, 2),
                      'text' => $this->i18n->t($key, ['name' => (string)$m['name'], 'value' => $this->i18n->number($v, $dec) . ' ' . self::unit($u),
                          'parent' => (string)($parent['name'] ?? '')])];
        }
        return $out;
    }

    /**
     * Strom nach Rollen. Mit Sonnenstrom hinter dem Hauszähler ist der
     * Haushaltsverbrauch Bezug + selbst genutzter Sonnenstrom; die Wallbox
     * (Subzähler) ist davon ein Teil — sonst könnte sie im Sommer mehr messen
     * als der Bezug.
     */
    private function stromRoles(?array $pvNow): ?array
    {
        $y = $this->year;
        $sum = fn(array $m): float => array_sum(array_map(fn($r) => (int)$r['year'] === $y ? (float)($r['kwh'] ?? 0) : 0.0, $this->rows('strom', $m)));
        // v3.9.0 (F1032, #40) — je Zähler der eigene Verbrauch nach seiner Rolle: ein Subzähler
        // zählt bei seiner Rolle und fehlt dafür seinem Elternzähler. Bis v3.7 zählte nur die
        // Wallbox als Subzähler; in der Kaskade (vorn Wärmepumpe, dahinter der Haushalt) stand
        // sonst der ganze Strom bei der Wärmepumpe, und eine Wärmepumpe hinter dem
        // Haushaltszähler (Modul 2) fehlte ganz
        $household = 0.0; $hp = 0.0; $ev = 0.0;
        $bucket = function (string $role, float $v) use (&$household, &$hp, &$ev): void {
            if ($role === 'heat_pump') $hp += $v; elseif ($role === 'ev_charger') $ev += $v; else $household += $v;
        };
        $all = $this->meters->list('strom');
        foreach ($all as $m) {
            $role = Utilities::roleOf('strom', $m);
            if (MeterService::countsInTotals($m)) {
                $subs = array_filter($all, fn($s) => (string)($s['parent_meter_id'] ?? '') === (string)$m['id']);
                $bucket((string)$role, $sum($m) - array_sum(array_map($sum, $subs)));
            } elseif (!empty($m['parent_meter_id'])) {
                $bucket((string)$role, $sum($m));
            }
        }
        if ($hp <= 0 && $ev <= 0) return null;
        $self = $pvNow !== null ? (float)($pvNow['eigenverbrauch_kwh'] ?? 0) : 0.0;
        // v3.10.0 (#40) — Einspeisung in der Kaskade: Jeder Strang bekommt seinen Sonnenstrom
        // (dahinter Erzeugung − Z2, vorn Z2 − Z1, etwa die Wärmepumpe); was übrig bleibt (Monate
        // ohne alle drei Reihen) wie bisher der Haushalt
        $selfLeft = $self;
        foreach ((array)($pvNow['cascade']['strands'] ?? []) as $s) {
            $v = max(0.0, min((float)($s['kwh'] ?? 0), $selfLeft));
            $selfLeft -= $v;
            $bucket((string)($s['role'] ?? 'household'), $v);
        }
        // Sonnenstrom hinter dem Hauszähler: Haushalt = eigener Bezug + selbst genutzter Sonnenstrom
        // (die Wallbox kann im Sommer mehr messen als der Bezug, deshalb erst hier begrenzt)
        $rest = max(0.0, $household + $selfLeft);
        $total = $rest + $ev + $hp;
        $rows = [];
        foreach ([['household', $rest], ['heat_pump', $hp], ['ev_charger', $ev]] as [$role, $v]) {
            if ($v <= 0) continue;
            $rows[] = ['role' => $role, 'label' => $this->i18n->t("report.page.role.$role"), 'kwh' => round($v, 1),
                       'share' => $total > 0 ? round($v / $total * 100, 1) : null,
                       'text' => $this->i18n->number($v, 0) . ' kWh · ' . $this->advice->share($total > 0 ? $v / $total * 100 : 0)];
        }
        // v3.9.0 (Skeptiker N11) — der Satz zur Wallbox nur, wenn es eine gibt
        return ['rows' => $rows, 'with_pv' => $self > 0,
                'text' => $this->i18n->t($self > 0 ? 'report.page.rolesWithPv' : 'report.page.roles', ['total' => $this->i18n->number($total, 0)])
                    . ($self > 0 && $ev > 0 ? ' ' . $this->i18n->t('report.page.rolesEvNote') : '')];
    }

    /** Tank: Bestand heute und wie lange er bei üblichem Verbrauch etwa reicht. */
    private function tank(string $u): ?array
    {
        if ($this->deliveries === null) return null;
        foreach ($this->rootMeters($u) as $m) {
            // v3.13.0 — nur die Tage ab dem Berichtsjahr bzw. dem Stichtag (Stand und Verbrauch des Jahres)
            $h = $this->deliveries->stockHistory($u, (string)$m['id'], $this->consumption, $this->today, min($this->year . '-01-01', $this->today));   // v3.15.0 (zr2) — Stichtag mitgeben
            $days = $h['days'] ?? [];
            if ($days === []) continue;
            // Tageszeilen: [date, stock, consumption, …] (DeliveryService::stockHistory)
            $stock = null;
            foreach ($days as $x) if ((string)($x['date'] ?? '') <= $this->today) $stock = (float)($x['stock'] ?? 0);
            if ($stock === null) continue;
            $cap = (float)($h['capacity'] ?? $m['capacity'] ?? 0);
            // Verbrauch je Kalendermonat aus dem Berichtsjahr, ab heute fortgeschrieben
            $draw = array_fill(1, 12, 0.0);
            foreach ($days as $x) {
                $d = (string)($x['date'] ?? '');
                if (substr($d, 0, 4) === (string)$this->year) $draw[(int)substr($d, 5, 2)] += (float)($x['consumption'] ?? 0);
            }
            $until = null;
            $left = $stock;
            $t = strtotime(substr($this->today, 0, 7) . '-01');
            for ($i = 0; $i < 36 && array_sum($draw) > 0; $i++) {
                $mo = (int)date('n', $t);
                $left -= $draw[$mo];
                if ($left <= 0) { $until = date('Y-m', $t); break; }
                $t = strtotime('+1 month', $t);
            }
            $unit = (string)($h['capacity_unit'] ?? $m['capacity_unit'] ?? (Utilities::get($u)['volume_unit'] ?? ''));
            $this->term('tankBook');
            return ['stock' => round($stock, 0), 'capacity' => $cap > 0 ? $cap : null, 'unit' => $unit,
                    'percent' => $cap > 0 ? round($stock / $cap * 100, 0) : null, 'until' => $until,
                    'text' => $this->i18n->t($until !== null ? 'report.page.tank' : 'report.page.tankNoRange', [
                        'stock' => $this->i18n->number($stock, 0), 'unit' => $unit,
                        'until' => $until !== null ? $this->i18n->month($until) : '–']),
                    'as_of_today' => true];
        }
        return null;
    }

    // ── Themenseiten ─────────────────────────────────────────────────────

    /**
     * v3.15.1 (#155) — worauf die Amortisation rechnet, als Sätze hinter ihrem Text (Ansicht, Druck und PDF): aus wie vielen
     * Monaten hochgerechnet, wie viele ohne Strompreis und wie viele vor der ersten Stromablesung. Leer ohne Anlass.
     */
    private function paybackNotes(array $payback): string
    {
        $months = (int)($payback['months'] ?? 0);
        $counts = ['fromMonths' => !empty($payback['break_even_projected']) && $months < 12 ? $months : 0,
            'withoutPrice' => (int)($payback['months_without_price'] ?? 0), 'withoutReadings' => (int)($payback['months_without_readings'] ?? 0)];
        $out = '';
        foreach (array_filter($counts) as $key => $n) $out .= ' ' . mb_ucfirst($this->i18n->tp("pv.payback.$key", $n, ['count' => $n])) . '.';
        return $out;
    }

    private function pvTopic(array $pvYear, array $contracts): ?array
    {
        $pv = $pvYear[$this->year] ?? null;
        if ($pv === null || (float)($pv['erzeugung_kwh'] ?? 0) <= 0) return null;
        $prev = $pvYear[$this->year - 1] ?? null;
        $bat = $pv['battery'] ?? null;
        $self = (float)($pv['eigenverbrauch_kwh'] ?? 0);
        // v3.9.0 (V5) — alle Mengen aus einem Zeitraum: den Monaten des
        // Energieflusses (Daten aller Reihen). Bis v3.7 stand die Erzeugung von
        // acht Monaten neben der Einspeisung und dem Netzbezug von zwölf
        // („1.296 kWh: 435 selbst genutzt, 1.211 eingespeist“).
        $flow = self::pvFlowTotals($pv);
        $period = (array)($pv['flow_period'] ?? []);
        $approx = (int)($period['interpolated_months'] ?? 0) > 0 || ($period['feed_above_generation'] ?? []) !== [];
        $ap = fn(string $text): string => ($approx ? '≈ ' : '') . $text;
        $this->term('selfConsumption', 'autarky', 'feedIn');
        $comparable = $prev !== null && (float)($prev['erzeugung_kwh'] ?? 0) > 0
            && $this->pvComparable($this->year, $pvYear) && $this->pvComparable($this->year - 1, $pvYear);
        $prevGen = $comparable ? self::pvFlowTotals($prev)['gen'] : 0.0;
        $tiles = [
            ['label' => $this->i18n->t('report.topic.pv.generated'), 'text' => $ap($this->i18n->number($flow['gen'], 0) . ' kWh'),
             'sub' => $comparable && $prevGen > 0
                ? $this->i18n->t('report.tile.vsPrevious', ['pct' => $this->advice->pct(($flow['gen'] / $prevGen - 1) * 100), 'prev' => $this->year - 1])
                : ($prev !== null && (float)($prev['erzeugung_kwh'] ?? 0) > 0 ? $this->i18n->t('report.tile.noPrevious', ['prev' => $this->year - 1]) : '')],
            ['label' => $this->i18n->t('report.topic.pv.autarky'), 'text' => $pv['autarkiequote'] !== null ? $ap($this->advice->share((float)$pv['autarkiequote'] * 100)) : '–', 'sub' => ''],
            ['label' => $this->i18n->t('report.topic.pv.selfRate'), 'text' => $pv['eigenverbrauchsquote'] !== null ? $ap($this->advice->share((float)$pv['eigenverbrauchsquote'] * 100)) : '–', 'sub' => ''],
            ['label' => $this->i18n->t('report.topic.pv.benefit'), 'text' => ($pv['pv_benefit_eur'] ?? null) !== null ? $ap($this->i18n->money(round((float)$pv['pv_benefit_eur']), 0)) : '–', 'sub' => ''],
        ];
        // v3.9.0 (V5) — Notizen: Zeitraum, Schätzung, Widerspruch, warum kein Vergleich
        $notes = [];
        $nMonths = (int)($period['months'] ?? 0);
        if ($nMonths > 0 && $nMonths < 12 && !empty($period['from'])) {
            $notes[] = $this->i18n->t('report.topic.pv.span', ['from' => $this->i18n->month((string)$period['from']), 'to' => $this->i18n->month((string)$period['to']),
                'span' => $this->i18n->tp('explainer.energy.months', $nMonths, ['count' => $nMonths])]);
        }
        if ((int)($period['interpolated_months'] ?? 0) > 0) {
            $inf = $pvYear['_interpolation'] ?? null;
            $readings = is_array($inf) && !empty($inf['from']) && !empty($inf['to'])
                ? ' (' . $this->i18n->tp('interpolation.readingsRange', (int)$inf['readings'], ['count' => (int)$inf['readings'],
                    'from' => $this->i18n->month((string)$inf['from']), 'to' => $this->i18n->month((string)$inf['to'])]) . ')' : '';
            $notes[] = $this->i18n->t('report.topic.pv.estimated', ['readings' => $readings]);
        }
        // v3.15.1 (#155) — der Nutzen des Jahres ohne die Monate, deren Strompreis fehlt
        $unpriced = (int)($pv['months_without_price'] ?? 0);
        if ($unpriced > 0 && ($pv['pv_benefit_eur'] ?? null) !== null) $notes[] = $this->i18n->t('report.topic.pv.benefit') . ' ' . $this->i18n->tp('pv.payback.withoutPrice', $unpriced, ['count' => $unpriced]) . '.';
        $above = (array)($period['feed_above_generation'] ?? []);
        if ($above !== []) {
            $notes[] = $this->i18n->tp('report.topic.pv.feedAbove', count($above), ['count' => count($above),
                'months' => implode(', ', array_map(fn($ym) => $this->i18n->month((string)$ym), $above))]);
        }
        if ($prev !== null && (float)($prev['erzeugung_kwh'] ?? 0) > 0 && !$comparable) {
            $notes[] = $this->i18n->t('report.topic.pv.noCompare', ['prev' => $this->year - 1]);
        }
        $payback = $pvYear['_payback'] ?? null;
        $pb = null;
        if (is_array($payback) && (float)($payback['investment_eur'] ?? 0) > 0) {
            $pb = ['investment_eur' => (float)$payback['investment_eur'], 'benefit_to_date_eur' => (float)($payback['benefit_to_date_eur'] ?? 0),
                   'break_even_ym' => $payback['break_even_ym'] ?? null,
                   'text' => $this->i18n->t(($payback['break_even_ym'] ?? null) !== null ? 'report.topic.pv.payback' : 'report.topic.pv.paybackOpen', [
                       'paid' => $this->advice->approx((float)($payback['benefit_to_date_eur'] ?? 0)),
                       'investment' => $this->i18n->money(round((float)$payback['investment_eur']), 0),
                       'date' => ($payback['break_even_ym'] ?? null) !== null ? $this->i18n->month((string)$payback['break_even_ym']) : '–',
                   ]) . $this->paybackNotes($payback), 'as_of_today' => true];
        }
        $battery = null;
        if (is_array($bat) && (float)($bat['charged_kwh'] ?? 0) > 0) {
            $battery = ['text' => $this->i18n->t('report.topic.pv.battery', [
                'charged' => $this->i18n->number((float)$bat['charged_kwh'], 0), 'discharged' => $this->i18n->number((float)($bat['discharged_kwh'] ?? 0), 0),
                'cycles' => $this->i18n->number((float)($bat['full_cycles'] ?? 0), 0),
                'eff' => $bat['efficiency_pct'] !== null ? $this->advice->share((float)$bat['efficiency_pct']) : '–',
            ])];
        }
        // Erzeugung je Monat gegen Vorjahr
        $gen = $this->monthlyOf('pv_erzeugung', true);
        // vermiedenes CO₂ genau einmal: bei der Erzeugung, ohne Erzeugungszähler bei der Einspeisung
        $co2 = Utilities::exists('pv_erzeugung') ? $this->yearData('pv_erzeugung', $this->year)['co2'] : 0.0;
        if ($co2 <= 0 && Utilities::exists('pv_einspeisung')) $co2 = $this->yearData('pv_einspeisung', $this->year)['co2'];
        return [
            'flow' => $flow, 'tiles' => $tiles, 'payback' => $pb, 'battery' => $battery, 'months' => $gen,
            'co2_text' => $co2 > 0 ? $this->i18n->t('report.topic.pv.co2Avoided', ['kg' => $this->co2Text($co2)]) : null,
            'sentence' => $this->i18n->t('report.topic.pv.sentence', [
                'gen' => $ap($this->i18n->number($flow['gen'], 0)), 'self' => $ap($this->i18n->number($self, 0)), 'feed' => $this->i18n->number($flow['feed'], 0),
                'grid' => $this->i18n->number($flow['grid'], 0), 'autarky' => $pv['autarkiequote'] !== null ? $this->advice->share((float)$pv['autarkiequote'] * 100) : '–',
            ]),
            // v3.9.0 (V5) — Zeitraum, Schätzung, Widerspruch, fehlender Vergleich (additiv)
            'notes' => $notes,
            'estimated' => $approx,
            'year_row' => $pv,   // für explainer.js energyHtml()
            'labels' => ['pv' => $this->i18n->t('report.topic.pv.nodePv'), 'grid' => $this->i18n->t('report.topic.pv.nodeGrid'),
                         'house' => $this->i18n->t('report.topic.pv.nodeHouse'), 'battery' => $this->i18n->t('report.topic.pv.nodeBattery')],
        ];
    }

    /** Monatswerte einer Art (Zähler in Summen, bei PV nur die Erzeugung) gegen Vorjahr. */
    private function monthlyOf(string $u, bool $generationOnly = false): array
    {
        $names = array_map('trim', explode(',', $this->i18n->t('format.monthsShort')));
        $now = array_fill(1, 12, null); $prev = array_fill(1, 12, null); $interp = [];
        foreach ($this->rootMeters($u) as $m) {
            if ($generationOnly && Utilities::roleOf($u, $m) !== 'generation' && Utilities::roleOf($u, $m) !== null) continue;
            foreach ($this->rows($u, $m) as $r) {
                $mo = (int)$r['month'];
                if ((int)$r['year'] === $this->year) {
                    $now[$mo] = ($now[$mo] ?? 0.0) + (float)($r['kwh'] ?? 0);
                    if (!empty($r['interpolated'])) $interp[$mo] = true;   // v3.9.0 (V5) — verteilt: schraffiert
                }
                if ((int)$r['year'] === $this->year - 1) $prev[$mo] = ($prev[$mo] ?? 0.0) + (float)($r['kwh'] ?? 0);
            }
        }
        $out = [];
        for ($mo = 1; $mo <= 12; $mo++) $out[] = ['label' => $names[$mo - 1] ?? (string)$mo, 'value' => $now[$mo], 'prev' => $prev[$mo], 'estimated' => !empty($interp[$mo])];
        return $out;
    }

    private function heatPumpTopic(array $hp): ?array
    {
        if ($hp === []) return null;
        $this->term('jaz');
        $this->sources['heatPump'] = true;
        $names = array_map('trim', explode(',', $this->i18n->t('format.monthsShort')));
        $pumps = [];
        foreach ($hp as $p) {
            $months = [];
            // v3.10.0 (Skeptiker M5) — ein Monat mit geschätztem Strom (Kaskade) ohne Arbeitszahl
            foreach ($p['months'] as $m) $months[] = ['label' => $names[(int)$m['month'] - 1] ?? '', 'value' => $m['cop'] !== null ? (float)$m['cop'] : null,
                'prev' => null, 'estimated' => !empty($m['estimated'])];
            $pumps[] = ['name' => $p['name'], 'jaz' => $p['jaz'], 'jaz_season' => $p['jaz_season'], 'reference' => $p['reference'],
                'months' => $months,
                'sentence' => $this->i18n->t('report.topic.heatPump.sentence', [
                    'heat' => $this->i18n->number((float)$p['heat_kwh'], 0), 'elec' => $this->i18n->number((float)$p['elec_kwh'], 0),
                    'jaz' => $this->i18n->number((float)$p['jaz'], 1),
                ]),
                'reference_text' => $this->i18n->t('report.topic.heatPump.reference', [
                    'air' => $this->i18n->number((float)$p['reference'], 1), 'ground' => $this->i18n->number((float)$p['reference_ground'], 1)])];
        }
        return ['pumps' => $pumps];
    }

    // ── Anhang ───────────────────────────────────────────────────────────

    /**
     * „Zahlen im Detail“: eine Tabelle je Verbrauchsart (Summe der Zähler in
     * Summen). Temperatur, Gradtage und Witterungsbereinigung nur bei
     * Heizarten (Mangel 3); Kostenspalte nur, wo Verträge rechnen (Mangel 4).
     */
    private function appendix(array $consumptionU, array $utilities): array
    {
        $out = [];
        foreach ($utilities as $u) {
            $kind = Utilities::accountingKind($u);
            $vf = self::valueField($u); $dec = $this->decimals($u);
            $heating = Utilities::isHgtRelevant($u) && $kind === 'consumption';
            $poor = $heating ? $this->poorFit($u) : null;   // v3.7.0 (Schritt 3, N2)
            $rows = [];
            $hasCost = false;
            $sum = ['value' => 0.0, 'cost' => 0.0];
            $byYm = [];
            foreach ($this->rootMeters($u) as $m) {
                foreach ($this->rows($u, $m) as $r) {
                    if ((int)$r['year'] !== $this->year) continue;
                    $ym = (string)$r['ym'];
                    $byYm[$ym] ??= ['value' => 0.0, 'cost' => 0.0, 'temp' => $r['avg_temp'] ?? null, 'hdd' => $r['hdd'] ?? null, 'adj' => 0.0, 'delta' => $r['weather_delta_pct'] ?? null];
                    $byYm[$ym]['value'] += (float)($r[$vf] ?? 0);
                    // v3.7.0 (#33) — Kosten ohne Bonus wie Kachel und Seiten; die Boni stehen in den Hinweisen
                    $byYm[$ym]['cost'] += (float)($r['cost'] ?? 0) + ($kind === 'consumption' ? (float)($r['bonus_eur'] ?? 0) : 0.0);
                    $byYm[$ym]['adj'] = ($r['heat_adjusted'] ?? null) === null || $byYm[$ym]['adj'] === null ? null : $byYm[$ym]['adj'] + (float)$r['heat_adjusted'];
                    if (!empty($r['contract_id'])) $hasCost = true;
                }
            }
            if ($byYm === []) continue;
            ksort($byYm);
            $nf = fn(?float $v, int $d) => $v === null ? '–' : $this->i18n->number($v, $d);
            foreach ($byYm as $ym => $x) {
                $row = [$this->i18n->month($ym), $nf($x['value'], $dec)];
                if ($hasCost && $kind !== 'generation') $row[] = $nf($x['cost'], 2);
                if ($heating) {
                    $row[] = $x['temp'] !== null ? $nf((float)$x['temp'], 1) : '–';
                    $row[] = $x['hdd'] !== null ? $nf((float)$x['hdd'], 0) : '–';
                    $row[] = $poor === null && $x['adj'] !== null && $x['adj'] > 0 ? $nf((float)$x['adj'], 0) : '–';
                    $row[] = $poor === null && $x['delta'] !== null ? $this->advice->pct((float)$x['delta']) : '–';
                }
                $rows[] = $row;
                $sum['value'] += $x['value']; $sum['cost'] += $x['cost'];
            }
            $head = [$this->i18n->t('report.tableMonth'), self::unit($u)];
            if ($hasCost && $kind !== 'generation') $head[] = $kind === 'feed_in' ? $this->i18n->t('report.tableRevenue') : $this->i18n->t('report.tableCost');
            if ($heating) array_push($head, $this->i18n->t('report.tableTemp'), $this->i18n->t('report.tableHdd'),
                $this->i18n->t('report.tableWeatherAdj'), $this->i18n->t('report.tableDelta'));
            $total = [$this->i18n->t('report.appendix.total'), $nf($sum['value'], $dec)];
            if ($hasCost && $kind !== 'generation') $total[] = $nf($sum['cost'], 2);
            $notes = [];
            if ($heating) $notes[] = $poor !== null ? $this->poorFitNote($poor) : $this->i18n->t('report.weatherNote');
            if ($hasCost && $kind === 'consumption') {
                $items = [];
                foreach ($this->rootMeters($u) as $m) foreach ($this->rows($u, $m) as $r) {
                    if ((int)$r['year'] === $this->year) foreach ((array)($r['bonus_items'] ?? []) as $b) $items[] = $b;
                }
                if ($items !== []) $notes[] = $this->bonusSentence($items);
            }
            foreach ($this->subMeters($u) as $s) $notes[] = $s['text'];
            if ($heating && array_filter(array_column($byYm, 'temp'), fn($v) => $v !== null) !== []) {
                $notes[] = $this->i18n->t('report.weatherSource');
                $this->sources['weather'] = true;
            }
            $out[] = ['utility' => $u, 'label' => $this->i18n->utilityLabel($u), 'head' => $head, 'rows' => $rows, 'total' => $total, 'notes' => $notes,
                      'numeric_from' => 1];
        }
        return $out;
    }

    // ── Wörterbuch, Quellen, feste Texte ─────────────────────────────────

    /** Nur Begriffe, die im Bericht vorkommen, je ein Satz. */
    private function glossary(): array
    {
        $out = [];
        foreach (array_keys($this->terms) as $id) {
            $term = $this->i18n->t("report.glossary.$id.term");
            if ($term === "report.glossary.$id.term") continue;
            $out[] = ['id' => $id, 'term' => $term, 'text' => $this->i18n->t("report.glossary.$id.text")];
        }
        // Bytefolge wie bisher strcoll() unter der Locale „C“; strcoll() ist ab PHP 8.6 abgekündigt.
        usort($out, fn($a, $b) => strcmp($a['term'], $b['term']));
        return $out;
    }

    private function sourcesList(): array
    {
        $out = [];
        if (isset($this->sources['weather'])) $out[] = $this->i18n->t('report.weatherSource');
        if (isset($this->sources['heatPump'])) $out[] = $this->i18n->t('report.sources.heatPump');
        if (isset($this->sources['market'])) $out[] = $this->i18n->t('report.sources.market');
        // v3.15.0 (b4c, #88) — Preise des Jahres zum Teil aus der Ausweichquelle: auch sie genannt (CC BY 4.0)
        if (isset($this->sources['marketEnergyCharts'])) $out[] = $this->i18n->t('report.sources.marketEnergyCharts');
        $out[] = $this->i18n->t('report.sources.own');
        return $out;
    }

    /**
     * v3.9.0 (L17) — Ohne Erfolg, obwohl weniger verbraucht wurde: Die Ampel sagt
     * „Weniger verbraucht −18 %“, der Abschnitt bisher „lässt sich keine Einsparung
     * belegen“. Gemeint ist: als Einsparung nicht belegbar, weil der Vergleich nicht
     * witterungsbereinigt ist (oder Monate verteilt sind). Das sagt der Satz jetzt.
     */
    private function noSuccessText(array $texts, array $advice, array $totals, int $year): array
    {
        $pct = $totals['consumption_pct'] ?? null;
        if (($advice['successes'] ?? []) !== [] || $pct === null || (float)$pct >= -ReportAdviceService::LIGHT_LESS_PCT) return $texts;
        // bereinigt und ohne verteilte Monate: Der Grund liegt anderswo (Schwelle der Regel), der Satz bleibt
        $key = empty($totals['consumption_adjusted']) ? 'report.section.successesNoneUnadjusted'
            : (!empty($totals['interpolated']) ? 'report.section.successesNoneUnproven' : null);
        // „18 % weniger“, nicht „-18 % weniger“
        if ($key !== null) $texts['successesNone'] = $this->i18n->t($key, ['year' => $year, 'prev' => $year - 1, 'pct' => $this->advice->share(abs((float)$pct))]);
        return $texts;
    }

    /** Überschriften und feste Sätze, die beide Ausgaben brauchen. */
    private function texts(int $year): array
    {
        $k = ['important', 'successes', 'successesNone', 'goodToKnow', 'tasks', 'tasksIntro', 'tasksNone', 'tasksNoneButAgenda',
              'agenda', 'agendaIntro', 'agendaNone', 'money', 'topicPv', 'topicHeatPump', 'topicEv', 'topicFlex', 'topicTenancy',
              'glossary', 'sources', 'appendix', 'topTasks', 'lights', 'asOfToday', 'contracts', 'balances', 'costsByUtility',
              'costsByMonth', 'estimated', 'reference', 'cop', 'solarShare', 'cheapShare', 'errors', 'billing', 'flexPage'];
        $out = [];
        foreach ($k as $key) $out[$key] = $this->i18n->t("report.section.$key", ['year' => $year, 'prev' => $year - 1, 'date' => $this->i18n->date($this->today)]);
        $out['title'] = $this->i18n->t('report.title', ['year' => $year]);
        return $out;
    }
}
