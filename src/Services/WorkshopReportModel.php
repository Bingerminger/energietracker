<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.0 (K5, E87) — Inhalt des Berichts der Werkstatt („Was können wir sparen?“) als Daten: Kapitel mit Blöcken
 * (Überschrift, Absatz, Tabelle, Bild), daraus setzt WorkshopReportService das PDF.
 *
 * ── Grundsatz ───────────────────────────────────────────────────────────
 * Der Bericht ist eine zweite Darstellung derselben Rechnung. Er liest die Antwort von ScenarioStages::compute (und für
 * Kapitel 6 die Antwort der Rechnung „Wie sicher ist das?“) und rechnet nichts nach. Wo die Seite einen Betrag aus gezeigten
 * Beträgen bildet (Treppe, „Unser Monat“, Vorschläge: lib/werkstatt.js stairsView, resultView, proposalsView), bildet ihn der
 * Bericht auf dieselbe Weise aus denselben ganzen Euro; so stehen auf Seite und Papier dieselben Zahlen.
 *
 * ── Belege ──────────────────────────────────────────────────────────────
 * Jeder Betrag der Kapitel 1, 4 und 5 steht zusätzlich in `figures`: Kapitel, Schlüssel, Wert in ganzen Euro und entweder
 * der Pfad in der Antwort (`path`) oder der Name der Ansicht der Seite (`key`, z. B. `stairs.invested.less`). Die Tests
 * prüfen den Pfad gegen die Antwort, die Ansicht gegen lib/werkstatt.js und den Text gegen das PDF.
 *
 * Unbekannte Schlüssel (neue Hebel, Werte, Codes) bekommen einen allgemeinen Satz, nie einen rohen Schlüssel; `null` mit
 * Grund druckt den Grund, nie 0 €.
 */
final class WorkshopReportModel
{
    public const DETAILS = ['short', 'full'];
    /** Kapitel der Kurzfassung (Konzept 10: 1 bis 5). */
    public const SHORT_CHAPTERS = 5;
    private const STAGE_NO = ['today' => 1, 'saved' => 2, 'invested' => 3];
    /** v3.15.0 (K3b) — eine Größe, die das Plus um weniger bewegt, wirkt auf diese Wahl nicht (lib/werkstatt-sure.js TORNADO_MIN_EUR). */
    public const TORNADO_MIN_EUR = 1.0;
    private const TAGS = ['smallest', 'lowest', 'fastest', 'most'];
    private const WHY = ['costs_more', 'dearer_month', 'pays_later', 'less_plus', 'over_budget', 'never_pays'];
    /** Werte, die leer bleiben dürfen: dieselbe Liste wie lib/werkstatt.js OPTIONAL_VALUES (v3.15.0 Lead L-K3f, Test in werkstatt-stages). */
    private const OPTIONAL = ['jaz', 'disconnect_eur', 'subsidy_eur', 'hp_kw', 'pv_kwp_now', 'p14a_install_eur', 'co2_scenario_eur_t', 'maintenance_eur_year'];
    /** Begriffe im Anhang (Katalog glossary.*), je nachdem, was im Bericht vorkommt. */
    private const GLOSSARY_ALWAYS = ['scenario', 'workingPrice', 'basePrice', 'heatingLimit', 'hdd', 'climateNormal', 'breakEven'];

    /** @var array<string,mixed> */
    private array $r = [];
    private int $ch = 0;
    /** @var list<array<string,mixed>> */
    private array $figures = [];
    /** v3.15.0 (K3b) — Energieträger der Preisreihe der Brennstoffe in Kapitel 6 (`dims[].carrier` von K4), sonst null. */
    private ?string $fuelCarrier = null;

    public function __construct(private I18nService $i18n) {}

    // ══ Einstieg ═══════════════════════════════════════════════════════════

    /**
     * @param array<string,mixed> $r Antwort von ScenarioStages::compute
     * @param array<string,mixed>|null $unc Antwort der Rechnung „Wie sicher ist das?“ (Form aus dem Auftrag K4) oder null
     * @param array{detail?:string, place?:string, sample?:bool, contracts?:array<string,mixed>} $ctx
     *        place: Ort aus den Einstellungen · sample: Beispielhaushalt geladen · contracts: je Energieträger der Vertrag
     *        (provider, tariff, end, assumed) oder null
     * @return array<string,mixed>
     */
    public function build(array $r, ?array $unc, array $ctx = []): array
    {
        $this->r = $r; $this->figures = []; $this->ch = 0;
        $detail = in_array($ctx['detail'] ?? 'full', self::DETAILS, true) ? (string)($ctx['detail'] ?? 'full') : 'full';
        $asOf = (string)($r['as_of'] ?? date('Y-m-d'));
        $date = $this->i18n->date($asOf);
        $who = !empty($ctx['sample']) ? $this->t('werkstatt.report.sample') : trim((string)($ctx['place'] ?? ''));
        $name = $this->t('werkstatt.report.name');

        $chapters = [$this->chGlance($detail)];
        if (!empty($r['valid'])) {
            $chapters[] = $this->chHouse($ctx['contracts'] ?? []);
            $chapters[] = $this->chSaving();
            $chapters[] = $this->chInvest();
            $chapters[] = $this->chMoney();
            if ($detail === 'full') {
                $chapters[] = $this->chUncertainty($unc);
                $chapters[] = $this->chWay();
                $chapters[] = $this->chValues();
                $chapters[] = $this->chNext();
                $chapters[] = $this->chAppendix();
            }
        }
        return [
            'lang' => $this->i18n->locale(), 'detail' => $detail, 'as_of' => $asOf, 'valid' => !empty($r['valid']),
            'title' => $this->t('werkstatt.title'), 'name' => $name,
            'subtitle' => $this->t($detail === 'full' ? 'werkstatt.report.versionFull' : 'werkstatt.report.versionShort'),
            'who' => $who, 'date' => $date, 'sample' => !empty($ctx['sample']),
            'footer' => implode(' · ', array_values(array_filter([$name, $who, $date], fn($x) => $x !== ''))),
            'chapters' => $chapters, 'figures' => $this->figures,
        ];
    }

    // ══ Kapitel ════════════════════════════════════════════════════════════

    /** 1 Auf einen Blick: Treppe, gewählte Lösung, Kosten im Monat, wann es sich trägt. */
    private function chGlance(string $detail): array
    {
        $this->ch = 1;
        $r = $this->r;
        $b = [['t' => 'box', 'blocks' => [['t' => 'p', 'text' => $this->t('werkstatt.report.what')],
            ['t' => 'p', 'text' => $this->basisLine(), 'small' => true, 'mute' => true]]]];
        if (empty($r['valid'])) {
            $b[] = ['t' => 'p', 'text' => $this->code((string)($r['reason_code'] ?? 'no_priced_meter'))];
            return $this->chapter('glance', $b);
        }
        $bars = [];
        foreach (self::stairsView($r, (string)($r['inputs']['basis'] ?? 'saved')) as $k => $s) {
            if ($s['skip']) continue;
            $label = $s['stage'] !== null ? $s['stage'] . ' ' . $this->t('werkstatt.stage.' . $s['stage']) : $this->t('werkstatt.stage.reference');
            $sub = $s['less'] === null ? $this->t('werkstatt.stairs.today')
                : ($s['less'] > 0 ? $this->t('werkstatt.less', ['amount' => $this->eurFig("stairs.$k.less", $s['less'])])
                    : ($s['less'] < 0 ? $this->t('werkstatt.more', ['amount' => $this->eurFig("stairs.$k.less", $s['less'], abs: true)]) : $this->t('werkstatt.stairs.same')));
            $bars[] = ['label' => $label, 'value' => $s['eur_month'], 'text' => $this->eurFig("stairs.$k.month", $s['eur_month']), 'rate' => $s['rate'],
                       'rate_text' => $s['rate'] !== null ? $this->t('werkstatt.stairs.rate', ['amount' => $this->eurFig("stairs.$k.rate", $s['rate'])]) : null,
                       'sub' => $sub, 'per' => $this->t('werkstatt.perMonth')];
        }
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.stairs.label')];
        $b[] = ['t' => 'stairs', 'bars' => $bars];
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.choice')];
        $tech = $this->techList(self::choiceOf($r['inputs']['invest'] ?? []));
        $b[] = ['t' => 'p', 'text' => $tech === [] ? $this->t('werkstatt.result.nothing') : '**' . $this->techJoin($tech) . '**'];
        // ohne Wahl sagt der Satz darüber schon „Ihr investiert nichts“
        $b = array_merge($b, array_values(array_filter($this->answerBlocks(), fn($x) => $x['text'] !== $this->t('werkstatt.result.nothing'))));
        $b[] = ['t' => 'p', 'text' => $this->t($detail === 'full' ? 'werkstatt.report.readOnFull' : 'werkstatt.report.readOnShort'), 'small' => true, 'mute' => true];
        return $this->chapter('glance', $b);
    }

    /** 2 Euer Haus heute: Verbrauch und Kosten je Energie, Verträge, Heizung aus den Messungen, Güte der Daten. */
    private function chHouse(array $contracts): array
    {
        $this->ch = 2;
        $r = $this->r; $t = $r['stages']['today'] ?? [];
        $b = [['t' => 'p', 'text' => $this->t('werkstatt.report.house.lead')]];
        $rows = []; $behind = [];
        foreach ($t['by_carrier'] ?? [] as $c) {
            // v3.15.0 (skw, L-SK5) — ein Subzähler mit eigenem Vertrag (`behind`): Menge „davon“, kein „0 kg“, ein Satz unter der Tabelle
            $sub = ($c['behind'] ?? null) !== null;
            $qty = $this->qty($c['qty'] ?? null, (string)($c['unit'] ?? 'kWh'));
            $rows[] = [$this->carrierName((string)$c['key']), $sub ? $this->t('werkstatt.today.qtyPart', ['qty' => $qty]) : $qty,
                       $this->eur($c['eur_month'] ?? null), $this->eur($c['eur_year'] ?? null), $sub ? '–' : $this->kg($c['co2_kg'] ?? null)];
            if ($sub) $behind[] = $this->t('werkstatt.report.house.behindNote', ['sub' => $this->carrierName((string)$c['key']), 'carrier' => $this->carrierName((string)$c['behind'])]);
        }
        $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.x.wayCarrier'), $this->t('werkstatt.report.col.qtyYear'), $this->t('werkstatt.perMonth'),
                $this->t('werkstatt.report.col.year'), $this->t('werkstatt.kept.co2')], 'rows' => $rows,
                'total' => [$this->t('werkstatt.saving.sum'), '', $this->eur($t['eur_month'] ?? null), $this->eur($t['eur_year'] ?? null), $this->kg($t['co2_kg'] ?? null)],
                'widths' => [0.28, 0.2, 0.16, 0.18, 0.18]];
        foreach ($behind as $x) $b[] = ['t' => 'p', 'text' => $x, 'small' => true, 'mute' => true];
        if (($r['uncounted'] ?? []) !== []) {
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.x.uncountedTitle'), 'small' => true];
            $b[] = ['t' => 'list', 'small' => true, 'items' => array_map(fn($c) => $this->carrierName((string)($c['utility'] ?? $c['key'] ?? '')) . ': ' . $this->code((string)($c['reason_code'] ?? '')), $r['uncounted'])];
        }

        // Verträge: Anbieter, Tarif und Laufzeit; die Preise stehen im Rechenweg (Kapitel 7)
        $crow = [];
        foreach ($r['carriers'] ?? [] as $c) {
            if (($c['meter_id'] ?? null) === null) continue;
            $x = $contracts[$c['key']] ?? null;
            $crow[] = [$this->carrierName((string)$c['key']), $x === null ? $this->t('werkstatt.report.contracts.none') : (trim((string)($x['provider'] ?? '')) ?: '–'),
                       $x === null ? '' : trim((string)($x['tariff'] ?? '')),
                       $x === null ? '' : (($x['end'] ?? null) !== null && empty($x['assumed']) ? $this->i18n->date((string)$x['end']) : $this->t('werkstatt.report.contracts.renews'))];
        }
        if ($crow !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.contracts.title')];
            $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.x.wayCarrier'), $this->t('werkstatt.report.contracts.provider'), $this->t('werkstatt.report.contracts.tariff'),
                    $this->t('werkstatt.report.contracts.until')], 'rows' => $crow, 'widths' => [0.24, 0.28, 0.28, 0.2], 'align' => 'l'];
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.contracts.note'), 'small' => true, 'mute' => true];
        }

        // Heizung aus den Messungen
        $h = $r['heating'] ?? null;
        if (is_array($h)) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.x.todayTitle')];
            $surf = $this->valueOf('surface');
            $kv = [[$this->t('werkstatt.value.surface'), $this->t('werkstatt.surface.' . self::known((string)($h['surface'] ?? 'old'), ['old', 'large', 'floor'], 'old'))
                . ($surf !== null ? ' (' . $this->origin($surf) . ')' : '')]];
            if (($h['load_kw'] ?? null) !== null) $kv[] = [$this->t('werkstatt.x.load', ['t' => $this->num((float)($h['design_c'] ?? -12), 0)]), $this->num((float)$h['load_kw'], 1) . ' kW'];
            $kv[] = [$this->t('werkstatt.x.roomHeat'), $this->qty($h['room_heat_kwh'] ?? null, 'kWh')];
            $kv[] = [$this->t('werkstatt.x.hotWater'), $this->qty($h['hot_water_kwh'] ?? null, 'kWh')];
            // v3.15.0 (skw, L-SK4) — Kapitel 2 ist das Haus heute: die Arbeitszahl-Grenze mit den heutigen Preisen (ohne Hebel)
            if (($h['break_even_cop_today'] ?? null) !== null) $kv[] = [$this->t('werkstatt.x.breakEven'), $this->num((float)$h['break_even_cop_today'], 1)];
            $b[] = ['t' => 'kv', 'rows' => $kv];
            $years = $h['days']['years'] ?? [];
            $b[] = ['t' => 'p', 'small' => true, 'mute' => true, 'text' => ($years !== [] ? $this->t('werkstatt.x.days', ['years' => implode(', ', $years)]) : $this->t('werkstatt.x.daysNone'))
                . ' ' . $this->t('werkstatt.x.limit', ['t' => $this->num((float)($h['limit_c'] ?? 15), 0)])];
            if (($h['curve'] ?? []) !== []) {
                $b[] = ['t' => 'h3', 'text' => $this->t('werkstatt.x.curve')];
                $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.x.outside'), $this->t('werkstatt.x.flow'), $this->t('werkstatt.x.return'), $this->t('werkstatt.x.cop')],
                        'rows' => array_map(fn($c) => [$this->num((float)$c['t'], 0) . ' °C', $this->num((float)$c['flow'], 1) . ' °C', $this->num((float)$c['return'], 1) . ' °C',
                            ($c['cop'] ?? null) !== null ? $this->num((float)$c['cop'], 2) : '–'], $h['curve']), 'widths' => [0.25, 0.25, 0.25, 0.25]];
            }
        }

        // Güte der Daten
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.quality.title')];
        $q = [];
        $lp = $this->valueOf('load_profile');
        if ($lp !== null && is_string($lp['used'] ?? null)) $q[] = $this->t('werkstatt.value.load_profile') . ': ' . $this->valueText((string)$lp['used']);
        $warn = 0;
        foreach ($r['warnings'] ?? [] as $w) { $q[] = $this->warning($w); $warn++; }
        $b[] = ['t' => 'list', 'items' => $q];
        if ($warn === 0) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.quality.none'), 'small' => true];
        $missing = array_values(array_unique(array_map(fn($m) => $this->valueLabel((string)($m['key'] ?? '')), $r['missing'] ?? [])));
        if ($missing !== []) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.quality.missing', ['list' => implode(', ', $missing)])];
        return $this->chapter('house', $b);
    }

    /** 3 Sofort sparen: jede Änderung mit Beitrag, so wie eingestellt. */
    private function chSaving(): array
    {
        $this->ch = 3;
        $r = $this->r; $s = $r['inputs']['saving'] ?? [];
        $b = [['t' => 'p', 'text' => $this->t('werkstatt.report.saving.lead')]];
        if (($r['inputs']['basis'] ?? 'saved') === 'today') {
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.saving.withoutSaving')];
            return $this->chapter('saving', $b);
        }
        $rows = [];
        foreach ($r['stairs'] ?? [] as $x) {
            if (($x['kind'] ?? '') !== 'step' || ($x['stage'] ?? '') !== 'saved') continue;
            $rows[] = [$this->leverTitle((string)$x['key']), $this->leverSetting((string)$x['key'], $s), $this->eur(-(float)$x['eur_month']), $this->eur(-(float)$x['eur_year'])];
        }
        if ($rows === []) {
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.saving.none')];
        } else {
            $st = self::stairsView($r, 'saved');
            $today = $st['today'] ?? null; $saved = $st['saved'] ?? null;
            $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.report.saving.colChange'), $this->t('werkstatt.report.saving.colSetting'),
                    $this->t('werkstatt.report.saving.colMonth'), $this->t('werkstatt.report.saving.colYear')], 'rows' => $rows,
                    // v3.15.0 (skw, L-SK5) — die Summe der Hebel im Monat ist der Unterschied der Jahre (stairsView `less`), wie die Seite
                    'total' => $today !== null && $saved !== null ? [$this->t('werkstatt.saving.sum'), '', $this->eur((float)($saved['less'] ?? 0)),
                        $this->eur(round($today['eur_year'], 2) - round($saved['eur_year'], 2))] : null,
                    'widths' => [0.3, 0.34, 0.18, 0.18]];
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.saving.note'), 'small' => true, 'mute' => true];
        }
        $notes = [];
        foreach ($r['warnings'] ?? [] as $w) {
            if (in_array($w['code'] ?? '', ['lever_without_meter', 'room_temp_unavailable', 'tariff_without_meter', 'no_offers', 'tariff_no_price'], true)) $notes[] = $this->warning($w);
        }
        if ($notes !== []) $b[] = ['t' => 'list', 'small' => true, 'items' => $notes];
        return $this->chapter('saving', $b);
    }

    /** 4 Investieren: Rahmen, Vorschläge im Vergleich, eure Auswahl, warum andere ausschieden, „jeder weitere Euro“. */
    private function chInvest(): array
    {
        $this->ch = 4;
        $r = $this->r; $in = $r['inputs'] ?? []; $s = is_array($r['search'] ?? null) ? $r['search'] : null; $q = $in['search'] ?? null;
        $tenant = (bool)($q['tenant'] ?? false);
        $horizon = (int)($r['money']['horizon_years'] ?? $in['money']['years'] ?? 20);
        // Rahmen
        $b = [['t' => 'h2', 'text' => $this->t($tenant ? 'werkstatt.frame.tenantTitle' : 'werkstatt.frame.title')]];
        $kv = [[$this->t('werkstatt.frame.basis'), $this->t(($in['basis'] ?? 'saved') === 'today' ? 'werkstatt.frame.withoutSaving' : 'werkstatt.frame.withSaving')]];
        $mode = self::known((string)($in['money']['mode'] ?? 'own'), ScenarioMoney::MODES, 'own');
        if (!$tenant) $kv[] = [$this->t('werkstatt.frame.mode'), $this->t("werkstatt.frame.$mode")];
        if ($s !== null) $kv[] = [$this->t('werkstatt.frame.budget'), $this->eurFig('search.budget_eur', $s['budget_eur'] ?? null, path: 'search.budget_eur')];
        if ($mode === 'mix' && ($in['money']['own_eur'] ?? null) !== null) $kv[] = [$this->t('werkstatt.frame.ownPart'), $this->eurFig('inputs.money.own_eur', $in['money']['own_eur'], path: 'inputs.money.own_eur')];
        if (is_array($r['heating'] ?? null) && !$tenant) $kv[] = [$this->t('werkstatt.frame.boilerDue'), $this->t(!empty($in['boiler_due']) ? 'werkstatt.yes' : 'werkstatt.no')];
        if (is_array($q)) {
            $allowed = array_keys(array_filter(array_intersect_key($q['allow'] ?? [], array_flip(['heat_pump', 'hybrid', 'district', 'surface', 'pv', 'battery', 'roof', 'plug'])), fn($v) => $v === true));
            $kv[] = [$this->t('werkstatt.frame.what'), $allowed === [] ? '–' : implode(', ', array_map(fn($k) => $this->techName($k), $allowed))];
        }
        $b[] = ['t' => 'kv', 'rows' => $kv];
        if ($tenant) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.frame.tenantLead'), 'small' => true];

        // Vorschläge im Vergleich
        $chosen = self::choiceOf($in['invest'] ?? []);
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.proposals.title')];
        $cards = $s !== null ? self::proposalsView($s) : [];
        if ($s === null) {
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.invest.noSearch')];
        } elseif ($cards === []) {
            $b[] = ['t' => 'p', 'text' => $this->code((string)($s['reason_code'] ?? 'nothing_pays'))];
        } else {
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.proposals.lead', ['evaluated' => $this->num((float)($s['evaluated'] ?? 0), 0), 'within' => $this->num((float)($s['within_budget'] ?? 0), 0)])];
            $head = [''];
            $rows = ['tech' => [$this->t('werkstatt.report.invest.rowTech')], 'during' => [$this->t('werkstatt.report.invest.rowMonth')], 'rate' => [$this->t('werkstatt.report.invest.rowRate')],
                     'net' => [$this->t('werkstatt.proposals.net')], 'saving' => [$this->t('werkstatt.x.frontierSaving')], 'paid' => [$this->t('werkstatt.proposals.paid')],
                     'plus' => [$this->t('werkstatt.proposals.plus', ['years' => $horizon])], 'co2' => [$this->t('werkstatt.kept.co2')]];
            $anyRate = false;
            foreach ($cards as $i => $c) {
                $head[] = implode(' / ', array_map(fn($g) => $this->t("werkstatt.proposals.tag.$g"), $c['tags']))
                    . (self::sameChoice($c['choice'], $chosen) ? ' (' . $this->t('werkstatt.report.invest.chosenMark') . ')' : '');
                $rows['tech'][] = $this->techJoin($this->techList($c['choice'])) ?: $this->t('werkstatt.techValue.stay');
                $rows['during'][] = $this->eurFig("proposal.$i.during", $c['during']);
                $rows['rate'][] = $c['rate'] > 0 ? $this->eurFig("proposal.$i.rate", $c['rate']) : '–';
                $anyRate = $anyRate || $c['rate'] > 0;
                $rows['net'][] = $this->eurFig("proposal.$i.net", $c['net']);
                $rows['saving'][] = $this->eurFig("proposal.$i.saving_eur_year", $c['saving_eur_year'], path: "search.proposals.$i.saving_eur_year");
                $rows['paid'][] = $this->paidValue($c['paid']);
                $rows['plus'][] = $this->eurFig("proposal.$i.plus", $c['plus']);
                $rows['co2'][] = $this->kg($c['co2']);
            }
            if (!$anyRate) unset($rows['rate']);
            $n = count($cards);
            $b[] = ['t' => 'table', 'head' => $head, 'rows' => array_values($rows), 'widths' => array_merge([0.25], array_fill(0, $n, 0.75 / $n)), 'first_bold' => true];
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.invest.monthNote'), 'small' => true, 'mute' => true];
            $noHeat = $this->whyNoHeat($cards[0], !empty($q['allow']['heat_pump']) || !empty($q['allow']['hybrid']));
            if ($noHeat !== null) $b[] = ['t' => 'p', 'text' => $noHeat];
        }
        $excl = array_values(array_filter($s['excluded'] ?? [], fn($x) => !in_array($x['reason_code'] ?? '', ['not_allowed', 'tenant', 'no_fuel_heating'], true)));
        if ($excl !== []) {
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.invest.excluded'), 'small' => true];
            $b[] = ['t' => 'list', 'small' => true, 'items' => array_map(fn($x) => $this->techName((string)$x['key']) . ': ' . $this->code((string)$x['reason_code']), $excl)];
        }

        // eure Auswahl
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.choice')];
        $tech = $this->techList($chosen);
        $which = null;
        foreach ($cards as $c) if (self::sameChoice($c['choice'], $chosen)) { $which = $c; break; }
        $b[] = ['t' => 'p', 'text' => $tech === [] ? $this->t('werkstatt.result.nothing')
            : $this->t($which !== null ? 'werkstatt.report.invest.isProposal' : 'werkstatt.report.invest.isOwn',
                ['tech' => $this->techJoin($tech), 'tag' => $which !== null ? $this->t('werkstatt.proposals.tag.' . $which['tags'][0]) : ''])];

        // warum andere ausschieden (wie die Seite: je Vorschlag sein erstes Merkmal)
        $why = [];
        foreach ($cards as $pi => $c) {
            foreach ($c['why'] as $wi => $x) {
                if (($x['criterion'] ?? '') !== $c['tags'][0]) continue;
                $why[] = [$this->t('werkstatt.proposals.tag.' . self::known((string)$x['criterion'], self::TAGS, 'fastest')),
                          $this->techJoin($this->techList($x['other'] ?? [])) ?: $this->t('werkstatt.techValue.stay'),
                          $this->t('werkstatt.why.short.' . self::known((string)($x['reason_code'] ?? ''), self::WHY, 'other')),
                          $this->eurFig("why.$pi.$wi", $x['plus_eur'] ?? null, path: "search.proposals.$pi.why.$wi.plus_eur")];
            }
        }
        if ($why !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.x.whyTitle')];
            $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.x.whyFor'), $this->t('werkstatt.x.whyOther'), $this->t('werkstatt.x.whyReason'), $this->t('werkstatt.proposals.plus', ['years' => $horizon])],
                    'rows' => $why, 'widths' => [0.22, 0.38, 0.22, 0.18], 'align' => 'lllr'];
        }

        // „Was bringt jeder weitere Euro?“
        // wie die Seite (views/werkstatt.js paintFrontier): die Karte, sobald die Suche Punkte hat; die Tabelle nur mit Linie
        $front = $s['frontier'] ?? [];
        if (($s['points'] ?? []) !== [] && !$tenant) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.x.frontier')];
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.x.frontierLead'), 'small' => true];
            $b[] = ['t' => 'scatter', 'points' => array_map(fn($p) => [(float)$p[0], (float)$p[1]], $s['points']),
                    'line' => array_map(fn($f) => [(float)$f['net_eur'], (float)$f['saving_eur_year']], $front),
                    'x_label' => $this->t('werkstatt.proposals.net'), 'y_label' => $this->t('werkstatt.x.frontierSaving')];
        }
        if (($s['points'] ?? []) !== [] && $front !== [] && !$tenant) {
            $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.x.frontierChoice'), $this->t('werkstatt.proposals.net'), $this->t('werkstatt.x.frontierSaving'), $this->t('werkstatt.x.frontierExtra')],
                    'rows' => array_map(fn($f, $i) => [$this->techJoin($this->techList($f['choice'] ?? [])) ?: $this->t('werkstatt.techValue.stay'),
                        $this->eurFig("frontier.$i.net", $f['net_eur'] ?? null, path: "search.frontier.$i.net_eur"),
                        $this->eurFig("frontier.$i.saving", $f['saving_eur_year'] ?? null, path: "search.frontier.$i.saving_eur_year"),
                        ($f['extra_eur_year_per_1000'] ?? null) === null ? '' : $this->eurFig("frontier.$i.extra", $f['extra_eur_year_per_1000'], path: "search.frontier.$i.extra_eur_year_per_1000")],
                        $front, array_keys($front)),
                    'widths' => [0.36, 0.19, 0.19, 0.26]];
        }
        return $this->chapter('invest', $b);
    }

    /** 5 Euer Geld: Unser Monat, Anschaffung, Kredit oder Erspartes, Durststrecke, Jahr für Jahr. */
    private function chMoney(): array
    {
        $this->ch = 5;
        $r = $this->r; $m = is_array($r['money'] ?? null) ? $r['money'] : null;
        $b = $this->answerBlocks();
        $v = self::resultView($r);
        // Unser Monat (views/werkstatt.js paintResult: heute, die Zeit des Abzahlens oder Auffüllens, danach)
        $rows = []; $note = '';
        if ($v['today'] !== null) $rows[] = ['label' => $this->t('werkstatt.result.today'), 'value' => (float)$v['today'], 'text' => $this->eurFig('result.today', $v['today'])];
        if (in_array($v['state'], ['own', 'loan', 'dearer'], true)) {
            $p = $v['paid'];
            $until = $v['loan'] ? $this->t('werkstatt.result.forYears', ['years' => $v['loanYears']]) : ($p['state'] === 'years' ? $this->t('werkstatt.result.forPaid', ['time' => $this->durationText($p)]) : '');
            $rows[] = ['label' => $this->t($v['loan'] ? 'werkstatt.result.paying' : 'werkstatt.result.refilling') . ($until !== '' ? ' (' . $until . ')' : ''),
                       'value' => (float)$v['during'], 'text' => $this->eurFig('result.during', $v['during'])];
            $rows[] = ['label' => $this->t('werkstatt.result.afterwards'), 'value' => (float)$v['after'], 'text' => $this->eurFig('result.after', $v['after'])];
            $note = $v['loan'] ? $this->t('werkstatt.result.rateNote', ['a' => $this->eurFig('result.after', $v['after']), 'b' => $this->eurFig('result.rate', $v['rate'])])
                : ($v['back'] ? $this->t('werkstatt.result.backNote', ['a' => $this->eurFig('result.after', $v['after']), 'b' => $this->eurFig('result.back', $v['back'])]) : '');
        }
        // v3.15.0 (K3b, Lead F4 A) — nichts investiert: „Nach dem Sparen“ unter „Heute“, wenn Stufe 2 etwas ändert (wie die Seite)
        if (($saved = self::savedRow($v)) !== null) $rows[] = ['label' => $this->t('werkstatt.result.afterSaving'), 'value' => (float)$saved, 'text' => $this->eurFig('result.saved', $saved)];
        if ($rows !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.result.month')];
            $b[] = ['t' => 'bars', 'rows' => $rows];
            if ($note !== '') $b[] = ['t' => 'p', 'text' => $note, 'small' => true, 'mute' => true];
        }
        if ($m === null) {
            if ($v['state'] === 'nothing' && $b === []) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.result.nothing')];
            return $this->chapter('money', $b);
        }

        // Anschaffung
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.proposals.net')];
        $rows = [];
        foreach ($m['items'] ?? [] as $i => $it) $rows[] = [$this->techName((string)$it['key']), $this->eurFig("money.items.$i", $it['eur'] ?? null, path: "money.items.$i.eur")];
        if ((float)($m['subsidy_eur'] ?? 0) > 0) $rows[] = [$this->t('werkstatt.value.subsidy_eur'), '- ' . $this->eurFig('money.subsidy_eur', $m['subsidy_eur'], path: 'money.subsidy_eur')];
        if ((float)($m['avoided_eur'] ?? 0) > 0) $rows[] = [$this->t('werkstatt.report.money.avoided'), '- ' . $this->eurFig('money.avoided_eur', $m['avoided_eur'], path: 'money.avoided_eur')];
        $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.report.money.colItem'), $this->t('werkstatt.report.money.colEur')], 'rows' => $rows,
                'total' => [$this->t('werkstatt.report.money.net'), $this->eurFig('money.net_eur', $m['net_eur'] ?? null, path: 'money.net_eur')], 'widths' => [0.7, 0.3]];
        // v3.15.1 (#144) — eine eingetragene Förderung: wofür sie zählt (derselbe Satz wie am Feld)
        if ((float)($r['inputs']['costs']['subsidy_eur'] ?? 0) > 0) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.values.subsidyFor'), 'small' => true, 'mute' => true];
        if (($m['reason_code'] ?? null) !== null) {
            $b[] = ['t' => 'p', 'text' => $this->code((string)$m['reason_code'])];
            return $this->chapter('money', $b);
        }

        // Bezahlen
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.frame.mode')];
        $kv = [[$this->t('werkstatt.frame.own'), $this->eurFig('money.own_eur', $m['own_eur'] ?? null, path: 'money.own_eur')]];
        if ((float)($m['loan_eur'] ?? 0) > 0) {
            $kv[] = [$this->t('werkstatt.frame.loan'), $this->eurFig('money.loan_eur', $m['loan_eur'], path: 'money.loan_eur')];
            $kv[] = [$this->t('werkstatt.value.loan_interest_pct'), $this->num((float)($m['loan_interest_pct'] ?? 0), 2) . ' %'];
            $kv[] = [$this->t('werkstatt.value.loan_years'), $this->t('werkstatt.result.forYears', ['years' => (int)round((int)($m['loan_months'] ?? 0) / 12)])];
            $kv[] = [$this->t('werkstatt.report.money.rate'), $this->eurFig('result.rate', self::shownInt($m['rate_eur_month'] ?? null))];
        }
        $kv[] = [$this->t('werkstatt.value.maintenance_eur_year'), $this->eurFig('money.maintenance_eur_year', $m['maintenance_eur_year'] ?? 0, path: 'money.maintenance_eur_year')];
        foreach ($m['replacements'] ?? [] as $i => $x) {
            $kv[] = [$this->t('werkstatt.report.money.replacement', ['what' => $this->techName((string)($x['key'] ?? '')), 'years' => (int)($x['after_years'] ?? 0)]),
                     $this->eurFig("money.replacements.$i", $x['eur'] ?? null, path: "money.replacements.$i.eur")];
        }
        // v3.15.0 (co2w, E90, Lead F1) — „davon CO₂-Preis ab {year} ({eur} €/t): +x € im Jahr“ ohne und mit der Investition, wie die Seite
        foreach ($this->co2Lines($m) as [$label, $amount]) $kv[] = [$label, $amount];
        // v3.15.1 (#144, E125) — die Restschuld vor dem Plus, das sie schon abzieht
        if ((float)($m['rest_debt_eur'] ?? 0) > 0) $kv[] = [$this->t('werkstatt.report.money.restDebt', ['years' => (int)($m['horizon_years'] ?? 20)]), $this->eurFig('money.rest_debt_eur', $m['rest_debt_eur'], path: 'money.rest_debt_eur')];
        $kv[] = [$this->t('werkstatt.proposals.plus', ['years' => (int)($m['horizon_years'] ?? 20)]), $this->eurFig('result.plus', $v['plus'] ?? self::shownInt($m['plus_eur'] ?? null))];
        if (($m['npv_eur'] ?? null) !== null) $kv[] = [$this->t('werkstatt.report.money.npv', ['pct' => $this->num((float)($m['discount_pct'] ?? 0), 1)]), $this->eurFig('money.npv_eur', $m['npv_eur'], path: 'money.npv_eur')];
        $b[] = ['t' => 'kv', 'rows' => $kv];

        // Durststrecke und Jahr für Jahr
        $pts = self::dryPoints($r);
        if ((float)($m['net_eur'] ?? 0) > 0 && count($pts) >= 2) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.result.dry')];
            $p = self::paidView($m);
            $b[] = ['t' => 'p', 'text' => $p['state'] === 'years' ? $this->t('werkstatt.result.dryAltPaid', ['time' => $this->paidText($p)]) : $this->t('werkstatt.result.dryAlt'), 'small' => true];
            $b[] = ['t' => 'line', 'points' => array_map(fn($x) => ['label' => $this->t('werkstatt.result.yearN', ['n' => $x['x']]), 'value' => $x['y']], $pts)];
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.result.dryNote'), 'small' => true, 'mute' => true];
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.money.years')];
            $rows = [];
            foreach ($m['years'] ?? [] as $i => $y) {
                if ((int)($y['year'] ?? 0) === 0) continue;
                $p = "money.years.$i";
                $rows[] = [$this->t('werkstatt.result.yearN', ['n' => (int)$y['year']]), $this->eurFig("$p.reference", $y['reference_eur'] ?? null, path: "$p.reference_eur"),
                           $this->eurFig("$p.with", $y['with_eur'] ?? null, path: "$p.with_eur"), $this->eurFig("$p.rate", $y['rate_eur'] ?? null, path: "$p.rate_eur"),
                           $this->eurFig("$p.upkeep", (float)($y['maintenance_eur'] ?? 0) + (float)($y['replacement_eur'] ?? 0), path: "$p.maintenance_eur+$p.replacement_eur"),
                           $this->eurFig('dry.' . (int)$y['year'], self::halfUp($y['sum_eur'] ?? null))];
            }
            $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.result.year'), $this->t('werkstatt.report.money.colRef'), $this->t('werkstatt.report.money.colWith'),
                    $this->t('werkstatt.report.money.colRate'), $this->t('werkstatt.report.money.colUpkeep'), $this->t('werkstatt.result.sum')], 'rows' => $rows,
                    'widths' => [0.12, 0.18, 0.18, 0.14, 0.18, 0.2]];
            // v3.15.1 (#144) — im letzten Jahr geht die Restschuld von der Summe ab: sonst ginge die Zeile nicht auf
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.money.yearsNote')
                . ((float)($m['rest_debt_eur'] ?? 0) > 0 ? ' ' . $this->t('werkstatt.report.money.restDebt', ['years' => (int)($m['horizon_years'] ?? 20)]) . ': ' . $this->eurFig('money.rest_debt_eur', $m['rest_debt_eur'], path: 'money.rest_debt_eur') . '.' : ''),
                'small' => true, 'mute' => true];
        }
        return $this->chapter('money', $b);
    }

    /**
     * 6 Wie sicher ist das? Aus der Rechnung von K4 (`POST /api/forecast/scenario/stages/uncertainty`); ohne sie ein Satz.
     * Varianten: chosen (nur mit gewählter Anschaffung), smallest (beim Kredit die kleinste Belastung), fastest, largest; ein
     * Vorschlag mit zwei Merkmalen steht unter beiden Schlüsseln, beim zweiten mit `same_as`. Mit `reason_code` sind alle
     * Zahlen der Variante null.
     */
    private function chUncertainty(?array $u): array
    {
        $this->ch = 6;
        // K4 nicht rechenbar (`valid` false mit Grund): ein Satz mit dem Grund, wie ohne Rechnung
        if (is_array($u) && ($u['valid'] ?? true) === false) {
            return $this->chapter('uncertainty', [['t' => 'p', 'text' => $this->t('werkstatt.report.unc.none')],
                ['t' => 'p', 'small' => true, 'mute' => true, 'text' => $this->code((string)($u['reason_code'] ?? ''))]]);
        }
        $vars = is_array($u) ? array_values(array_filter($u['variants'] ?? [], 'is_array')) : [];
        if ($vars === []) return $this->chapter('uncertainty', [['t' => 'p', 'text' => $this->t('werkstatt.report.unc.none')]]);
        $years = (int)($u['horizon_years'] ?? $this->r['money']['horizon_years'] ?? 20);
        $loan = ($this->r['inputs']['money']['mode'] ?? 'own') !== 'own';
        $label = fn(string $k) => match ($k) {
            'chosen' => $this->t('werkstatt.report.choice'),
            'smallest', 'lowest' => $this->t('werkstatt.proposals.tag.' . ($loan ? 'lowest' : 'smallest')),
            'largest', 'most' => $this->t('werkstatt.proposals.tag.most'),
            'fastest' => $this->t('werkstatt.proposals.tag.fastest'),
            default => $this->t('werkstatt.report.unc.variantOther'),
        };
        $byKey = []; $alias = [];
        foreach ($vars as $v) {
            $k = (string)($v['key'] ?? '');
            $byKey[$k] = $v;
            if (!empty($v['same_as'])) $alias[(string)$v['same_as']][] = $label($k);
        }
        $ok = fn(?array $v) => $v !== null && ($v['reason_code'] ?? null) === null && empty($v['same_as']);
        $main = $ok($byKey['chosen'] ?? null) ? $byKey['chosen'] : null;
        foreach ($vars as $v) if ($main === null && $ok($v)) $main = $v;

        $b = [['t' => 'p', 'text' => $this->t('werkstatt.report.unc.lead', ['n' => $this->num((float)($u['n'] ?? 0) * max(1, (int)($u['r'] ?? 1)), 0)])]];
        if ($main !== null) {
            $sv = $main['saving_eur'] ?? [];
            if (isset($main['pays_off']['share'])) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.unc.share', ['what' => $label((string)$main['key']), 'share' => (int)round(100 * (float)$main['pays_off']['share'])])];
            if (isset($sv['p10'], $sv['p50'], $sv['p90'])) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.unc.span', ['years' => $years,
                'p10' => $this->eur($sv['p10']), 'p90' => $this->eur($sv['p90']), 'p50' => $this->eur($sv['p50'])])];
        }
        $rows = []; $why = [];
        foreach ($vars as $v) {
            $k = (string)($v['key'] ?? '');
            if (!empty($v['same_as'])) continue;
            // v3.15.0 (K3b) — in der Klammer klein: „Eure Wahl (kleinste Anschaffung, am schnellsten bezahlt)“
            $name = $label($k) . (isset($alias[$k]) ? ' (' . implode(', ', array_map(self::lcFirst(...), $alias[$k])) . ')' : '');
            // ohne Zahlen (K4: mit `reason_code` ist alles null): der Grund unter der Tabelle, in der Zeile nur Striche
            if (($v['reason_code'] ?? null) !== null) { $rows[] = [$name, '–', '–', '–', '–', '–', '–']; $why[] = "**$name:** " . $this->code((string)$v['reason_code']); continue; }
            $s = $v['saving_eur'] ?? [];
            $rows[] = [$name, isset($v['pays_off']['share']) ? $this->t('werkstatt.report.unc.ofHundred', ['n' => (int)round(100 * (float)$v['pays_off']['share'])]) : '–',
                       $this->eur($s['p10'] ?? null), $this->eur($s['p50'] ?? null), $this->eur($s['p90'] ?? null), $this->eur($v['month_eur']['p50'] ?? null), $this->paidYear($v['paid_year'] ?? [], $years)];
        }
        $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.report.unc.colVariant'), $this->t('werkstatt.report.unc.colPays'), 'P10', 'P50', 'P90',
                $this->t('werkstatt.report.unc.colMonth'), $this->t('werkstatt.proposals.paid')], 'rows' => $rows, 'widths' => [0.22, 0.13, 0.12, 0.12, 0.12, 0.13, 0.16]];
        if ($why !== []) $b[] = ['t' => 'list', 'small' => true, 'items' => $why];
        $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.unc.percentiles', ['years' => $years]), 'small' => true, 'mute' => true];

        // Fächer: je Jahr P10 bis P90 der aufgelaufenen Ersparnis, für die Variante des Tornados (sonst die erste mit Zahlen)
        $for = $byKey[(string)($u['tornado_for'] ?? '')] ?? $main;
        $fan = array_values(array_filter($for['fan'] ?? $u['fan'] ?? [], fn($f) => is_array($f) && isset($f['p10'], $f['p50'], $f['p90'])));
        if (count($fan) >= 2) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.unc.fan')];
            if ($for !== null) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.unc.fanFor', ['what' => $label((string)($for['key'] ?? ''))]), 'small' => true];
            $b[] = ['t' => 'fan', 'rows' => array_map(fn($f) => ['label' => $this->t('werkstatt.result.yearN', ['n' => (int)($f['year'] ?? 0)]), 'p10' => (float)$f['p10'],
                'p25' => isset($f['p25']) ? (float)$f['p25'] : null, 'p50' => (float)$f['p50'], 'p75' => isset($f['p75']) ? (float)$f['p75'] : null, 'p90' => (float)$f['p90']], $fan)];
            $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.unc.fanNote'), 'small' => true, 'mute' => true];
        }

        // was das Ergebnis am stärksten bewegt
        $tor = array_values(array_filter($u['tornado'] ?? [], 'is_array'));
        $dims = [];
        foreach ($u['dims'] ?? [] as $d) if (is_array($d)) $dims[(string)($d['key'] ?? '')] = $d;
        $fc = $dims['fuel_growth']['carrier'] ?? $dims['fuel_growth']['origin']['detail']['carrier'] ?? null;
        $this->fuelCarrier = is_string($fc) ? $fc : null;
        if ($tor !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.unc.tornado')];
            if ($for !== null) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.unc.tornadoFor', ['what' => $label((string)($for['key'] ?? '')), 'years' => $years]), 'small' => true];
            $bars = []; $rows = []; $idle = [];
            foreach ($tor as $x) {
                $k = (string)($x['key'] ?? ''); $unit = (string)($dims[$k]['unit'] ?? '');
                $lo = $x['low']['saving_eur'] ?? null; $hi = $x['high']['saving_eur'] ?? null;
                if (!is_numeric($lo) || !is_numeric($hi)) continue;
                // v3.15.0 (K3b, Lead F5 A) — ohne Wirkung auf diese Wahl: kein leerer Balken, ein Satz darunter (wie die Seite)
                if (!(abs((float)($x['span_eur'] ?? ((float)$hi - (float)$lo))) >= self::TORNADO_MIN_EUR)) { $idle[] = $this->dimLabel($k); continue; }
                $bars[] = ['label' => $this->dimLabel($k), 'low' => (float)$lo, 'high' => (float)$hi];
                $rows[] = [$this->dimLabel($k), $this->dimValue($x['low']['at'] ?? null, $unit) . ': ' . $this->eur($lo), $this->dimValue($x['high']['at'] ?? null, $unit) . ': ' . $this->eur($hi)];
            }
            $mid = $for['saving_eur']['p50'] ?? $for['saving_eur']['mean'] ?? null;
            if ($bars !== []) {
                $b[] = ['t' => 'tornado', 'bars' => $bars, 'mid' => is_numeric($mid) ? (float)$mid : null];
                $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.report.unc.colDim'), $this->t('werkstatt.report.unc.colLow'), $this->t('werkstatt.report.unc.colHigh')],
                        'rows' => $rows, 'widths' => [0.4, 0.3, 0.3]];
            }
            if ($idle !== []) $b[] = ['t' => 'p', 'small' => true, 'mute' => true, 'text' => $this->t('werkstatt.sure.x.idle', ['list' => implode('; ', $idle)])];
        }
        $active = array_values(array_filter($dims, fn($d) => ($d['active'] ?? true) !== false));
        if ($active !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.unc.dims')];
            $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.report.unc.colDim'), $this->t('werkstatt.report.unc.colAssumed'), $this->t('werkstatt.report.unc.colSpread'),
                    $this->t('werkstatt.report.values.colSource')],
                    'rows' => array_map(fn($d) => [$this->dimLabel((string)($d['key'] ?? '')), $this->dimValue($d['mean'] ?? null, (string)($d['unit'] ?? '')),
                        $this->dimSpread($d), $this->dimSource($d['origin'] ?? null)], $active),
                    'widths' => [0.36, 0.17, 0.2, 0.27], 'align' => 'lrrl'];
            // gemeinsam schwankende Größen (K4: `corr`, Normal-Copula)
            foreach ($active as $d) {
                if (!is_array($d['corr'] ?? null) || !is_numeric($d['corr']['rho'] ?? null)) continue;
                $b[] = ['t' => 'p', 'small' => true, 'mute' => true, 'text' => $this->t('werkstatt.report.unc.corr', ['a' => $this->dimLabel((string)($d['key'] ?? '')),
                    'b' => $this->dimLabel((string)($d['corr']['with'] ?? '')), 'rho' => $this->num((float)$d['corr']['rho'], 2)])];
            }
        }
        // was die Rechnung der Sicherheit nicht kennt (K4: `not_included`)
        $ni = array_values(array_filter($u['not_included'] ?? [], 'is_string'));
        if ($ni !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.unc.notIn')];
            // v3.15.0 (co2w, Auftrag 3) — mit CO₂-Szenario nennt der Weg des CO₂-Preises den eingetragenen Wert (wie lib/werkstatt-sure.js)
            $c = is_array($u['co2_scenario'] ?? null) && is_numeric($u['co2_scenario']['eur_t'] ?? null) && is_int($u['co2_scenario']['from'] ?? null) ? $u['co2_scenario'] : null;
            $b[] = ['t' => 'list', 'small' => true, 'items' => array_values(array_unique(array_map(fn($k) => $k === 'co2_path_after_2027' && $c !== null
                ? $this->t('werkstatt.report.unc.notIncluded.co2_path_after_2027_set', ['price' => $this->co2Price((float)$c['eur_t']), 'year' => (int)$c['from']])
                : ($this->has("werkstatt.report.unc.notIncluded.$k") ? $this->t("werkstatt.report.unc.notIncluded.$k") : $this->t('werkstatt.notIncluded.other')), $ni)))];
        }
        $err = $main['saving_eur']['err'] ?? null;
        $b[] = ['t' => 'p', 'small' => true, 'mute' => true, 'text' => $this->t('werkstatt.report.unc.method', ['n' => $this->num((float)($u['n'] ?? 0), 0), 'r' => (int)($u['r'] ?? 0),
            'seed' => (int)($u['seed'] ?? 0), 'err' => $this->eur($err)])];
        return $this->chapter('uncertainty', $b);
    }

    /** 7 So haben wir gerechnet: jede Formel mit den eingesetzten Zahlen des Hauses (`steps`). */
    private function chWay(): array
    {
        $this->ch = 7;
        $b = [['t' => 'p', 'text' => $this->t('werkstatt.report.way.lead')]];
        $any = false;
        $co2From = null;
        foreach ($this->r['steps'] ?? [] as $s) {
            $for = (string)($s['for'] ?? ''); $key = (string)($s['key'] ?? ''); $v = $s['values'] ?? [];
            if ($for === 'money' && $key === 'co2') {
                $co2From = (int)($v['from'] ?? 0);
                // v3.15.0 (co2w, Auftrag 4) — CO₂-Preis ab einem Jahr: eine Zeile je Jahr des Zeitraums (dieselben Beträge wie Kapitel 5)
                $b[] = ['t' => 'h3', 'text' => $this->t('werkstatt.report.way.money.co2Title')];
                $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.way.money.co2Lead', ['price' => $this->co2Price((float)($v['eur_t'] ?? 0)), 'year' => (int)($v['from'] ?? 0)])];
                $lines = [];
                foreach ($v['lines'] ?? [] as $l) $lines[] = $this->co2YearLine($l);
                if ($lines !== []) $b[] = ['t' => 'list', 'items' => $lines, 'small' => true];
                $any = true;
                continue;
            }
            if ($for === 'money') {
                $line = $this->moneyStep($key, $v, $s['result'] ?? []);
                if ($line === null) continue;
                // v3.15.0 (co2w) — die Ersparnis im Satz ist die von heute; ab dem Szenariojahr kommt der Unterschied der Aufschläge dazu
                if ($key === 'paid' && $co2From !== null) $line .= ' ' . $this->t('werkstatt.report.way.money.paidCo2', ['year' => $co2From]);
                if ($key === 'paid') $line .= $this->paidMore($v);
                $b[] = ['t' => 'h3', 'text' => $this->t('werkstatt.report.way.money.' . $key . 'Title')];
                $b[] = ['t' => 'p', 'text' => $line];
                $any = true;
                continue;
            }
            $b[] = ['t' => 'h3', 'text' => $this->stageName($for) . ': ' . $this->leverTitle($key)];
            $lines = [];
            foreach ($v['lines'] ?? [] as $l) {
                $unit = str_starts_with((string)($l['carrier'] ?? ''), 'wasser') ? 'm³' : 'kWh';
                $side = fn(string $w) => (float)($l["qty_$w"] ?? 0) > 0 && ($l["ct_$w"] ?? null) !== null
                    ? $this->t('werkstatt.report.way.line', ['qty' => $this->num((float)$l["qty_$w"], 1), 'unit' => $unit, 'ct' => $this->num((float)$l["ct_$w"], 2),
                        'fixed' => $this->money((float)($l["fixed_$w"] ?? 0), 2), 'eur' => $this->money((float)($l["eur_$w"] ?? 0), 2)])
                    : $this->money((float)($l["eur_$w"] ?? 0), 2);
                $lines[] = '**' . $this->carrierName((string)($l['carrier'] ?? '')) . ':** ' . $side('before') . '  ->  ' . $side('after');
            }
            if (isset($v['jaz'], $v['hp_power_kwh'], $v['hp_heat_kwh'])) {
                $lines[] = $this->t('werkstatt.report.way.heatPump', ['power' => $this->num((float)$v['hp_power_kwh'], 1), 'jaz' => $this->num((float)$v['jaz'], 2),
                    'heat' => $this->num((float)$v['hp_heat_kwh'], 1), 'surface' => $this->valueText((string)($v['surface'] ?? 'old'))]);
            }
            if (isset($v['kwp'], $v['yield_kwh'])) $lines[] = $this->t('werkstatt.report.way.pv', ['kwp' => $this->num((float)$v['kwp'], 1), 'yield' => $this->num((float)$v['yield_kwh'], 1)]);
            if (isset($v['battery_kwh'])) $lines[] = $this->t('werkstatt.report.way.battery', ['kwh' => $this->num((float)$v['battery_kwh'], 1)]);
            // v3.15.0 (W4) — § 14a: dieselben Zahlen wie die Seite (Antwort `steps[].values.p14a`)
            foreach ($v['p14a'] ?? [] as $i => $d) foreach ($this->p14aWay($d, $i === 0) as $l) $lines[] = $l;
            $b[] = ['t' => 'list', 'items' => $lines, 'small' => true];
            if (is_numeric($s['result']['eur_year'] ?? null)) $b[] = ['t' => 'p', 'small' => true, 'text' => '**' . $this->t('werkstatt.x.wayResult', ['amount' => $this->money((float)$s['result']['eur_year'], 2)]) . '**'];
            $any = true;
        }
        if (!$any) $b[] = ['t' => 'p', 'text' => $this->t('werkstatt.report.way.none')];
        $b[] = ['t' => 'p', 'small' => true, 'mute' => true, 'text' => $this->t('werkstatt.report.way.rounding')];
        return $this->chapter('way', $b);
    }

    /** 8 Annahmen und Quellen: jeder Wert mit Herkunft, die Quellen mit Stand, was nicht gerechnet ist. */
    private function chValues(): array
    {
        $this->ch = 8;
        $b = [['t' => 'p', 'text' => $this->t('werkstatt.report.values.lead')]];
        $rows = []; $sources = [];
        foreach ($this->r['values'] ?? [] as $v) {
            $num = fn($x) => is_int($x) || is_float($x);
            $shown = $num($v['used'] ?? null) ? (float)$v['used'] : ($num($v['value'] ?? null) ? (float)$v['value'] : null);
            $text = is_string($v['used'] ?? null) ? $v['used'] : (is_string($v['value'] ?? null) ? $v['value'] : null);
            $unit = $this->unitText((string)($v['unit'] ?? ''));
            // v3.15.0 (co2w) — ein Jahr ohne Tausenderpunkt (2028, nicht 2.028)
            $val = $shown !== null && ($v['unit'] ?? null) === 'year' ? (string)(int)round($shown)
                : ($shown !== null ? trim($this->num($shown, abs($shown - round($shown)) > 1e-9 ? 2 : 0) . ' ' . $unit)
                : ($text !== null ? $this->valueText($text) : '–'));
            if ($num($v['low'] ?? null) && $num($v['high'] ?? null)) {
                $val .= ' (' . $this->t('werkstatt.values.span', ['low' => $this->num((float)$v['low'], 2), 'high' => $this->num((float)$v['high'], 2), 'unit' => $unit]) . ')';
            }
            $src = '';
            if (is_string($v['source_name'] ?? null) && $v['source_name'] !== '') {
                $src = $v['source_name'] . (($v['as_of'] ?? null) !== null ? ', ' . $this->t('werkstatt.report.values.asOf', ['date' => (string)$v['as_of']]) : '');
                $sources[(string)($v['source'] ?? $v['source_name'])] ??= $v;
            }
            $rows[] = [$this->valueName($v), $val,
                       $this->origin($v) . (($v['basis'] ?? null) === 'comparison_only' ? ', ' . $this->t('werkstatt.report.values.comparison') : ''), $src];
        }
        if ($rows !== []) $b[] = ['t' => 'table', 'head' => [$this->t('werkstatt.report.values.colValue'), $this->t('werkstatt.report.values.colNumber'),
            $this->t('werkstatt.report.values.colOrigin'), $this->t('werkstatt.report.values.colSource')], 'rows' => $rows, 'widths' => [0.3, 0.26, 0.2, 0.24], 'align' => 'l', 'size' => 8.5];
        // v3.15.0 (co2w, Lead F5 A) — ohne CO₂-Preis im Szenario: womit die App weiterrechnet (derselbe Satz wie am Feld)
        $co2 = $this->valueOf('co2_scenario_eur_t');
        if ($co2 !== null && ($co2['origin'] ?? null) === 'open' && is_numeric($co2['detail']['assumed_eur_t'] ?? null)) {
            $b[] = ['t' => 'p', 'small' => true, 'mute' => true, 'text' => $this->t('werkstatt.values.optional.co2_scenario_eur_t', ['year' => (int)$co2['detail']['assumed_from'],
                'eur' => $this->num((float)$co2['detail']['assumed_eur_t'], abs((float)$co2['detail']['assumed_eur_t'] - round((float)$co2['detail']['assumed_eur_t'])) > 1e-9 ? 2 : 0),
                'cur' => $this->i18n->currencyParams()['cur']])];
        }
        if ($sources !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.values.sources')];
            $items = [];
            foreach ($sources as $v) {
                $items[] = '**' . (string)$v['source_name'] . '**'
                    . (($v['as_of'] ?? null) !== null ? ', ' . $this->t('werkstatt.report.values.asOf', ['date' => (string)$v['as_of']]) : '')
                    . (($v['checked_on'] ?? null) !== null ? ', ' . $this->t('werkstatt.report.values.checked', ['date' => $this->i18n->date((string)$v['checked_on'])]) : '')
                    . (is_string($v['source_url'] ?? null) && preg_match('#^https?://\S+$#', $v['source_url']) ? ': ' . $v['source_url'] : '');
            }
            $b[] = ['t' => 'list', 'items' => $items, 'small' => true];
        }
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.how.from')];
        $b[] = ['t' => 'list', 'items' => [$this->t('werkstatt.how.fromUse'), $this->t('werkstatt.how.fromWeather'), $this->t('werkstatt.report.values.fromValues')]];
        // v3.15.0 (k7b, L-K7b2) — grob, dann fein gesucht: derselbe Satz wie auf der Seite unter „Womit gerechnet ist“
        $coarse = $this->r['search']['coarse'] ?? null;
        if (is_array($coarse)) {
            $b[] = ['t' => 'p', 'small' => true, 'text' => $this->t('werkstatt.how.coarse', ['n' => $this->num((float)($this->r['search']['evaluated'] ?? 0), 0),
                'total' => $this->num((float)$coarse['of'], 0), 'step' => $this->num((float)$coarse['step_kwp'], 0)])];
        }
        if (($this->r['not_included'] ?? []) !== []) {
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.how.notIn')];
            $b[] = ['t' => 'list', 'items' => array_values(array_unique(array_map(fn($k) => $this->has("werkstatt.notIncluded.$k") ? $this->t("werkstatt.notIncluded.$k") : $this->t('werkstatt.notIncluded.other'), $this->r['not_included'])))];
        }
        return $this->chapter('values', $b);
    }

    /** 9 Nächste Schritte: was ein Fachbetrieb klären muss, Fragen fürs Angebot. Keine Rechts- und Förderaussagen. */
    private function chNext(): array
    {
        $this->ch = 9;
        $r = $this->r; $tenant = (bool)($r['inputs']['search']['tenant'] ?? false);
        $c = self::choiceOf($r['inputs']['invest'] ?? []);
        $heat = in_array($c['heating'], ['heat_pump', 'hybrid'], true) || $c['surface_new'] !== null;
        $sun = $c['pv_kwp'] > 0 || $c['battery_kwh'] > 0;
        $b = [['t' => 'p', 'text' => $this->t('werkstatt.report.next.lead')]];
        if ($tenant) {
            $b[] = ['t' => 'list', 'items' => [$this->t('werkstatt.frame.tenantLead'), $this->t('werkstatt.report.next.tenantPlug')]];
        } else {
            $items = [];
            if (is_numeric($r['heating']['load_kw'] ?? null)) $items[] = $this->t('werkstatt.pro.load', ['kw' => $this->num((float)$r['heating']['load_kw'], 1)]);
            if (is_array($r['heating'] ?? null)) $items[] = $this->t('werkstatt.report.next.rooms');
            if (is_array($r['heating'] ?? null)) $items[] = $this->t('werkstatt.pro.balance');
            array_push($items, $this->t('werkstatt.report.next.statics'), $this->t('werkstatt.report.next.cabinet'), $this->t('werkstatt.pro.subsidy'));
            $b[] = ['t' => 'list', 'items' => $items];
        }
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.next.questions')];
        $qs = [];
        if (!$tenant && $heat) array_push($qs, 'qLoad', 'qJaz', 'qBalance');
        if (!$tenant && $sun) array_push($qs, 'qYield', 'qCabinet');
        if ($tenant || $c['plug']) $qs[] = 'qPlug';
        array_push($qs, 'qMaintenance', 'qSubsidy', 'qCompare');
        $b[] = ['t' => 'list', 'items' => array_map(fn($k) => $this->t("werkstatt.report.next.$k"), $qs)];
        $b[] = ['t' => 'box', 'blocks' => [['t' => 'p', 'text' => $this->t('werkstatt.report.what')]]];
        return $this->chapter('next', $b);
    }

    /** Anhang: Monatstabellen der Stufen, Begriffe aus dem Glossar. */
    private function chAppendix(): array
    {
        $this->ch = 10;
        $r = $this->r;
        $months = array_map('trim', explode(',', $this->t('format.monthsShort')));
        $b = [];
        foreach (['today', 'saved', 'reference', 'invested'] as $k) {
            $st = $r['stages'][$k] ?? null;
            if (!is_array($st) || ($st['months'] ?? []) === [] || ($st['eur_year'] ?? null) === null) continue;
            if ($k === 'saved' && ($r['inputs']['basis'] ?? 'saved') === 'today') continue;
            if ($k === 'reference' && ($r['ev'] ?? null) === null) continue;
            $keys = array_map(fn($c) => (string)$c['key'], $st['by_carrier'] ?? []);
            $title = $k === 'reference' ? $this->t('werkstatt.stage.reference') : self::STAGE_NO[$k] . ' ' . $this->t('werkstatt.stage.' . self::STAGE_NO[$k]);
            $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.appendix.months', ['stage' => $title])];
            $rows = [];
            foreach ($st['months'] as $mo) {
                $i = (int)($mo['m'] ?? 0) - 1;
                $row = [count($months) === 12 && isset($months[$i]) ? $months[$i] : (string)($mo['m'] ?? '')];
                foreach ($keys as $ck) $row[] = is_numeric($mo['by_carrier'][$ck]['eur'] ?? null) ? $this->money((float)$mo['by_carrier'][$ck]['eur'], 2) : '–';
                $row[] = $this->money((float)($mo['eur'] ?? 0), 2);
                $rows[] = $row;
            }
            $n = count($keys) + 1;
            $b[] = ['t' => 'table', 'head' => array_merge([$this->t('werkstatt.report.appendix.month')], array_map(fn($ck) => $this->carrierName($ck), $keys), [$this->t('werkstatt.saving.sum')]),
                    'rows' => $rows, 'total' => array_merge([$this->t('werkstatt.report.col.year')], array_map(fn($c) => $this->money((float)($c['eur_year'] ?? 0), 2), $st['by_carrier'] ?? []),
                        [$this->money((float)$st['eur_year'], 2)]), 'widths' => array_merge([0.16], array_fill(0, $n, 0.84 / $n)), 'size' => 8.5];
        }
        $ids = self::GLOSSARY_ALWAYS;
        if (is_array($r['heating'] ?? null)) $ids[] = 'jaz';
        if (($r['solar'] ?? null) !== null) array_push($ids, 'selfConsumption', 'autarky', 'feedIn');
        if (in_array('interpolated', array_column($r['warnings'] ?? [], 'code'), true)) $ids[] = 'estimated';
        $g = [];
        foreach ($ids as $id) if ($this->has("glossary.$id.term")) $g[] = ['term' => $this->t("glossary.$id.term"), 'text' => $this->t("glossary.$id.text")];
        usort($g, fn($a, $b) => strcmp($a['term'], $b['term']));
        $b[] = ['t' => 'h2', 'text' => $this->t('werkstatt.report.appendix.glossary')];
        $b[] = ['t' => 'glossary', 'items' => $g];
        return $this->chapter('appendix', $b);
    }

    // ══ Ansichten der Seite (lib/werkstatt.js), dieselben Regeln ═════════════

    /** Ganze Euro wie gezeigt (kaufmännisch, ohne −0); lib/werkstatt.js shownInt. */
    public static function shownInt(mixed $v): ?int
    {
        if ((!is_int($v) && !is_float($v)) || !is_finite((float)$v)) return null;
        $x = (int)round(abs((float)$v));
        return $x === 0 ? 0 : ($v < 0 ? -$x : $x);
    }

    /** Gerundet wie Math.round der Seite (halbe nach oben, auch bei negativen Zahlen): die Tabelle der Durststrecke. */
    public static function halfUp(mixed $v): ?int
    {
        if ((!is_int($v) && !is_float($v)) || !is_finite((float)$v)) return null;
        $x = (int)floor((float)$v + 0.5);
        return $x === 0 ? 0 : $x;
    }

    /**
     * Die Treppe: je Stufe der Betrag im Monat, dazu der Unterschied zur Stufe davor als Differenz der gezeigten Beträge
     * (lib/werkstatt.js stairsView).
     *
     * @return array<string,array{key:string,stage:?int,eur_month:int,eur_year:float,prev:?int,less:?int,net:?int,rate:?int,skip:bool}>
     */
    public static function stairsView(array $r, string $basis): array
    {
        $rate = self::shownInt($r['money']['rate_eur_month'] ?? null) ?: 0;
        $out = []; $prev = null; $prevYear = 0.0;
        foreach ($r['stairs'] ?? [] as $l) {
            if (($l['kind'] ?? '') !== 'level' || (!is_int($l['eur_month'] ?? null) && !is_float($l['eur_month'] ?? null))) continue;
            $k = (string)$l['key']; $mo = (int)$l['eur_month']; $year = (float)($l['eur_year'] ?? 0);
            $skip = $k === 'saved' && $basis === 'today';
            // v3.15.0 (skw, L-SK5) — „… € weniger“ aus den Jahresbeträgen (ScenarioStages::monthDelta), wie die Seite
            $out[$k] = ['key' => $k, 'stage' => self::STAGE_NO[$k] ?? null, 'eur_month' => $mo, 'eur_year' => $year, 'prev' => $prev,
                        'less' => $prev === null ? null : -ScenarioStages::monthDelta($prevYear, $year), 'net' => $k === 'invested' ? self::shownInt($r['money']['net_eur'] ?? null) : null,
                        'rate' => $k === 'invested' && $rate > 0 ? $rate : null, 'skip' => $skip];
            if (!$skip) { $prev = $mo; $prevYear = $year; }
        }
        return $out;
    }

    /** Jahre und Monate bis „bezahlt“ oder ein Zustand (lib/werkstatt.js paidView). @return array{state:string,years?:int,months?:int,horizon?:int} */
    public static function paidView(?array $m): array
    {
        if ($m === null) return ['state' => 'none'];
        if (($m['paid_month'] ?? null) === 1 || ($m['paid_month'] ?? null) === 0) return ['state' => 'now'];
        if (($m['paid_years'] ?? null) !== null) return ['state' => 'years', 'years' => (int)$m['paid_years'], 'months' => (int)($m['paid_rest_months'] ?? 0)];
        if (!empty($m['never'])) return ['state' => 'never'];
        if (!empty($m['beyond_horizon'])) return ['state' => 'beyond', 'horizon' => (int)($m['horizon_years'] ?? 20)];
        return ['state' => 'none'];
    }

    /** Das Ergebnis und „Unser Monat“ (lib/werkstatt.js resultView). @return array<string,mixed> */
    public static function resultView(array $r): array
    {
        $m = is_array($r['money'] ?? null) ? $r['money'] : null;
        $lv = []; $ly = [];
        foreach ($r['stairs'] ?? [] as $s) if (($s['kind'] ?? '') === 'level') { $lv[(string)$s['key']] = $s['eur_month']; $ly[(string)$s['key']] = (float)($s['eur_year'] ?? 0); }
        $refKey = array_values(array_filter(['reference', 'saved', 'today'], fn($k) => ($lv[$k] ?? null) !== null))[0] ?? null;
        $ref = $refKey !== null ? $lv[$refKey] : null;
        $after = $lv['invested'] ?? null; $today = $lv['today'] ?? null;
        $base = ['today' => $today, 'ref' => $ref, 'after' => $after, 'loan' => false, 'paid' => ['state' => 'none'], 'plus' => null, 'horizon' => (int)($m['horizon_years'] ?? 20),
                 'saved' => $lv['saved'] ?? null];
        if ($m === null || ($m['reason_code'] ?? null) !== null || $after === null || $ref === null) {
            return ['state' => $m['reason_code'] ?? ($m !== null ? 'none' : 'nothing'), 'reason' => $m['reason_code'] ?? null] + $base;
        }
        $net = (float)($m['net_eur'] ?? 0);
        if (!($net > 0)) return ['state' => 'nothing', 'reason' => null, 'net' => self::shownInt($net)] + $base;
        $rate = self::shownInt($m['rate_eur_month'] ?? null) ?: 0;
        $loan = (float)($m['loan_eur'] ?? 0) > 0;
        // v3.15.0 (skw, L-SK5) — aus den Jahresbeträgen (ScenarioStages::monthDelta), wie die Treppe und lib/werkstatt.js resultView
        $less = -ScenarioStages::monthDelta($ly[$refKey], $ly['invested']);
        $back = !$loan && $less > 0 ? $less : 0;
        return ['state' => $less <= 0 && !$loan ? 'dearer' : ($loan ? 'loan' : 'own'), 'reason' => null, 'today' => $today, 'ref' => (int)$ref, 'after' => (int)$after,
                'net' => self::shownInt($net), 'rate' => $rate, 'loan' => $loan, 'less' => $less, 'during' => (int)$after + ($loan ? $rate : $back), 'back' => $back,
                'own' => self::shownInt((float)($m['own_eur'] ?? 0)), 'loanYears' => ($m['loan_months'] ?? 0) ? (int)round((int)$m['loan_months'] / 12) : 0,
                'paid' => self::paidView($m), 'plus' => self::shownInt($m['plus_eur'] ?? null), 'horizon' => (int)($m['horizon_years'] ?? 20),
                'rest' => self::shownInt($m['rest_debt_eur'] ?? null) ?? 0];   // v3.15.1 (#144) — Restschuld nach dem Verlauf
    }

    /** v3.15.0 (K3b) — „Nach dem Sparen“ in „Unser Monat“, wenn nichts investiert ist und Stufe 2 etwas ändert (lib/werkstatt.js savedRow). */
    public static function savedRow(array $v): ?int
    {
        if (($v['state'] ?? null) !== 'nothing' || ($v['reason'] ?? null) !== null || !is_numeric($v['saved'] ?? null) || !is_numeric($v['today'] ?? null)) return null;
        return (int)$v['saved'] !== (int)$v['today'] ? (int)$v['saved'] : null;
    }

    /** Die Vorschläge (lib/werkstatt.js proposalsView): `during` ist der Betrag samt Rate. @return list<array<string,mixed>> */
    public static function proposalsView(array $s): array
    {
        $out = [];
        foreach ($s['proposals'] ?? [] as $p) {
            $rate = self::shownInt($p['rate_eur_month'] ?? null) ?: 0;
            $tags = array_values(array_filter(self::TAGS, fn($t) => in_array($t, $p['tags'] ?? [], true)));
            $out[] = ['tags' => $tags !== [] ? $tags : ['fastest'], 'choice' => $p['choice'] ?? [], 'month' => (int)($p['eur_month'] ?? 0), 'rate' => $rate,
                      'during' => (int)($p['eur_month'] ?? 0) + $rate, 'net' => self::shownInt($p['net_eur'] ?? null), 'paid' => self::paidView($p),
                      'plus' => self::shownInt($p['plus_eur'] ?? null), 'co2' => $p['co2_kg'] ?? null, 'saving_eur_year' => $p['saving_eur_year'] ?? null, 'why' => $p['why'] ?? []];
        }
        return $out;
    }

    /** Durststrecke: Summe gegen „ohne Investition“ am Ende jedes Jahres (lib/werkstatt.js dryPoints). @return list<array{x:int,y:float}> */
    public static function dryPoints(array $r): array
    {
        $out = [];
        foreach ($r['money']['years'] ?? [] as $y) if (is_int($y['sum_eur'] ?? null) || is_float($y['sum_eur'] ?? null)) $out[] = ['x' => (int)$y['year'], 'y' => (float)$y['sum_eur']];
        return $out;
    }

    /** Die Wahl in der Form der Vorschläge (`choice`) aus `inputs.invest`. @return array{heating:string,hybrid_mode:?string,surface_new:?string,roof:bool,pv_kwp:float,battery_kwh:float,plug:bool} */
    public static function choiceOf(array $i): array
    {
        $h = (string)($i['heating'] ?? 'stay');
        return ['heating' => $h, 'hybrid_mode' => $h === 'hybrid' ? (string)($i['hybrid_mode'] ?? 'cheapest') : null, 'surface_new' => ($i['surface_new'] ?? null) ?: null,
                'roof' => (float)($i['roof_heat_pct'] ?? 0) > 0 || ($i['roof'] ?? null) === true, 'pv_kwp' => (float)($i['pv_kwp'] ?? 0), 'battery_kwh' => (float)($i['battery_kwh'] ?? 0),
                'plug' => (float)($i['plug_kwp'] ?? 0) > 0 || ($i['plug'] ?? null) === true];
    }

    /** Dieselbe Wahl (lib/werkstatt.js sameChoice). */
    public static function sameChoice(array $a, array $b): bool
    {
        $n = fn(array $c) => ['h' => (string)($c['heating'] ?? 'stay'), 'm' => ($c['heating'] ?? 'stay') === 'hybrid' ? (string)($c['hybrid_mode'] ?? 'cheapest') : null,
            's' => ($c['surface_new'] ?? null) ?: null, 'r' => !empty($c['roof']), 'pv' => (float)($c['pv_kwp'] ?? 0), 'b' => (float)($c['battery_kwh'] ?? 0), 'p' => !empty($c['plug'])];
        return $n($a) === $n($b);
    }

    // ══ Bausteine ══════════════════════════════════════════════════════════

    /** @param list<array<string,mixed>> $blocks */
    private function chapter(string $key, array $blocks): array
    {
        $title = $key === 'appendix' ? $this->t('werkstatt.report.ch.appendix') : $this->ch . ' ' . $this->t("werkstatt.report.ch.$key");
        return ['no' => $this->ch, 'key' => $key, 'title' => $title,
                'blocks' => array_values(array_filter($blocks, fn($b) => !(in_array($b['t'], ['list', 'kv', 'bars'], true) && ($b['items'] ?? $b['rows'] ?? []) === [])))];
    }

    /** Der Satz zum Ergebnis wie auf der Seite (views/werkstatt.js paintResult). @return list<array<string,mixed>> */
    private function answerBlocks(): array
    {
        $v = self::resultView($this->r);
        if (($v['reason'] ?? null) !== null) return [['t' => 'p', 'text' => $this->code((string)$v['reason'])]];
        if ($v['state'] === 'nothing') return [['t' => 'p', 'text' => $this->t('werkstatt.result.nothing')]];
        if (!in_array($v['state'], ['dearer', 'loan', 'own'], true)) return [];
        // v3.15.0 (co2w, Lead F7 A) — mit CO₂-Preis ab einem Jahr: „zu Preisen von heute“, dann der Monat ab dem Szenariojahr (wie die Seite)
        $cm = self::co2MonthView($this->r);
        // ohne Kredit der Monat ab dem Szenariojahr (F7 A); beim Kredit der Unterschied unten (F8 A)
        $amt = $cm !== null && $v['state'] !== 'loan' && $cm['less'] !== 0 ? $this->eurFig('result.co2Less', $cm['less'], abs: true) : '';
        $co2 = $cm === null || $v['state'] === 'loan' ? '' : $this->t($cm['less'] > 0 ? 'werkstatt.result.co2Less' : ($cm['less'] < 0 ? 'werkstatt.result.co2More' : 'werkstatt.result.co2Same'),
            ['year' => $cm['year'], 'price' => $this->co2Price((float)$cm['eurT']), 'less' => $amt, 'more' => $amt]);
        if ($v['state'] === 'dearer') {
            if ($cm === null) return [['t' => 'p', 'text' => $this->t('werkstatt.result.dearer', ['net' => $this->eurFig('result.net', $v['net']), 'more' => $this->eurFig('result.less', $v['less'], abs: true)])]];
            return [['t' => 'p', 'text' => implode(' ', [$this->t('werkstatt.result.dearerToday', ['net' => $this->eurFig('result.net', $v['net']), 'more' => $this->eurFig('result.less', $v['less'], abs: true)]),
                $co2, $cm['less'] > 0 ? $this->paidSentence($v) : $this->t('werkstatt.result.noSaving')])]];
        }
        $paid = $this->paidSentence($v);
        if ($v['state'] === 'loan') {
            $d = $v['during'] - $v['ref'];
            // Lead F8 A — beim Kredit der Unterschied, der während und nach dem Kredit gilt (wie lib/werkstatt.js answerParts)
            $dl = $cm !== null ? $this->eurFig('result.co2Delta', $cm['delta'], abs: true) : '';
            $loanCo2 = $cm === null ? '' : $this->t($cm['delta'] > 0 ? 'werkstatt.result.co2LoanLess' : 'werkstatt.result.co2LoanMore',
                ['year' => $cm['year'], 'price' => $this->co2Price((float)$cm['eurT']), 'less' => $dl, 'more' => $dl]);
            $parts = [$v['own'] > 0 ? $this->t('werkstatt.result.loanOwn', ['own' => $this->eurFig('result.own', $v['own'])]) : '',
                $d > 0 ? $this->t('werkstatt.result.loanMore', ['more' => $this->eurFig('result.duringMinusRef', $d), 'years' => $v['loanYears']])
                    : ($d < 0 ? $this->t('werkstatt.result.loanLess', ['less' => $this->eurFig('result.duringMinusRef', $d, abs: true)]) : $this->t('werkstatt.result.loanSame')),
                $v['less'] > 0 ? $this->t($cm !== null ? 'werkstatt.result.afterToday' : 'werkstatt.result.after', ['less' => $this->eurFig('result.less', $v['less'])]) : '', $loanCo2, $paid,
                // v3.15.1 (#144, E125) — ein Kredit über den Verlauf hinaus: die Restschuld im selben Absatz (wie die Seite)
                $v['rest'] > 0 ? $this->t('werkstatt.result.restDebt', ['years' => $v['horizon'], 'rest' => $this->eurFig('result.rest', $v['rest'])]) : ''];
            return [['t' => 'p', 'text' => implode(' ', array_filter($parts))]];
        }
        return [['t' => 'p', 'text' => implode(' ', array_filter([$this->t($cm !== null ? 'werkstatt.result.ownToday' : 'werkstatt.result.own',
            ['net' => $this->eurFig('result.net', $v['net']), 'less' => $this->eurFig('result.less', $v['less'])]), $co2, $paid]))]];
    }

    /**
     * v3.15.0 (co2w, Lead F7 A) — der Monat ab dem Szenariojahr für den Satz oben (wie lib/werkstatt.js co2MonthView): der gezeigte
     * Unterschied im Monat zu Preisen von heute und der Unterschied der Aufschläge im Monat `delta` (ganze Euro). null ohne Szenario
     * oder wenn die Aufschläge im Monat weniger als 1 € auseinanderliegen (Lead F8 A: der Satz bleibt wie ohne Szenario; ungerundet
     * verglichen, sonst stünde 0,60 € als „1 €“ da).
     *
     * @return array{year:int,eurT:float,less:int,delta:int}|null
     */
    public static function co2MonthView(array $r): ?array
    {
        $c = is_array($r['money']['co2'] ?? null) ? $r['money']['co2'] : null;
        $v = self::resultView($r);
        if ($c === null || !in_array($v['state'], ['dearer', 'own', 'loan'], true) || !is_numeric($c['reference_eur_year'] ?? null) || !is_numeric($c['with_eur_year'] ?? null)) return null;
        $month = ((float)$c['reference_eur_year'] - (float)$c['with_eur_year']) / 12;
        $delta = (int)(self::shownInt($month) ?? 0);
        return !(abs($month) >= 1) ? null : ['year' => (int)$c['from'], 'eurT' => (float)$c['eur_t'], 'less' => (int)$v['less'] + $delta, 'delta' => $delta];
    }

    private function paidSentence(array $v): string
    {
        $p = $v['paid'] ?? ['state' => 'none'];
        return match ($p['state']) {
            'years' => $this->t('werkstatt.result.paidYears', ['time' => $this->paidText($p)]),
            'now' => $this->t('werkstatt.result.paidNow'),
            'never' => $this->t('werkstatt.result.paidNever'),
            default => $this->t('werkstatt.result.paidNot', ['years' => $v['horizon'] ?? 20]),
        };
    }

    /** „Warum ist keine Wärmepumpe dabei?“ aus `why[]` des ersten Vorschlags (Gruppe Heizung), wie die Seite. */
    private function whyNoHeat(array $card, bool $asked): ?string
    {
        if (!$asked || ($card['choice']['heating'] ?? 'stay') !== 'stay' || !is_array($this->r['heating'] ?? null)) return null;
        $w = array_filter($card['why'], fn($x) => ($x['group'] ?? '') === 'heating' && ($x['criterion'] ?? '') === $card['tags'][0]
            && in_array($x['other']['heating'] ?? '', ['heat_pump', 'hybrid'], true));
        if ($w === []) return null;
        // nur zwei Sätze nennen einen Betrag (die Anschaffung der besten anderen Wahl)
        $items = array_map(function (array $x, int $wi): string {
            $code = self::known((string)($x['reason_code'] ?? ''), self::WHY, 'other');
            $amount = in_array($code, ['costs_more', 'over_budget'], true) ? $this->eurFig("whyNoHeat.$wi", $x['net_eur'] ?? null, path: "search.proposals.0.why.$wi.net_eur") : '';
            return $this->t("werkstatt.why.$code", ['heating' => $this->techName((string)$x['other']['heating']), 'amount' => $amount]);
        }, $w, array_keys($w));
        return '**' . $this->t('werkstatt.why.title') . '** ' . implode(' ', $items);
    }

    /**
     * v3.15.0 (co2w, E90, Lead F1) — der CO₂-Preis ab einem Jahr im Geld: je Seite (ohne, mit Investition) Beschriftung und Betrag
     * eines vollen Jahres ab dem Szenario (`money.co2`), dieselben Zahlen und Worte wie die Seite (views/werkstatt.js co2Lines).
     *
     * @return list<array{0:string,1:string}>
     */
    private function co2Lines(?array $m): array
    {
        $c = is_array($m['co2'] ?? null) ? $m['co2'] : null;
        if ($c === null || !is_numeric($c['eur_t'] ?? null) || !is_numeric($c['reference_eur_year'] ?? null) || !is_numeric($c['with_eur_year'] ?? null)) return [];
        $out = [];
        foreach (['reference_eur_year' => 'werkstatt.report.money.colRef', 'with_eur_year' => 'werkstatt.report.money.colWith'] as $k => $side) {
            $x = self::shownInt($c[$k]);
            $out[] = [$this->t('werkstatt.result.co2Of', ['side' => $this->t($side), 'year' => (int)$c['from'], 'price' => $this->co2Price((float)$c['eur_t'])]),
                      $this->t('werkstatt.result.co2Amount', ['amount' => ($x > 0 ? '+' : '') . $this->eur($x)])];
        }
        return $out;
    }

    /**
     * v3.15.0 (co2w) — eine Zeile des Rechenwegs je Jahr: je Energieträger und Kalenderjahr Monate, Menge ohne und mit der
     * Investition und Aufschlag je kWh, dann der Betrag beider Seiten (`steps[key=co2].values.lines`).
     */
    private function co2YearLine(array $l): string
    {
        $minor = $this->i18n->currencyParams()['minor'];
        $parts = [];
        foreach ($l['parts'] ?? [] as $p) {
            $months = (int)($p['months'] ?? 0);
            $parts[] = $this->t('werkstatt.report.way.money.co2Part', ['carrier' => $this->carrierName((string)($p['carrier'] ?? '')), 'year' => (int)($p['cal_year'] ?? 0),
                'span' => $this->i18n->tp('werkstatt.report.way.money.co2Months', $months, ['count' => $months]),
                'ref' => $this->num((float)($p['kwh_ref'] ?? 0), 0), 'with' => $this->num((float)($p['kwh_with'] ?? 0), 0),
                'ct' => $this->num((float)($p['ct'] ?? 0), 3), 'minor' => $minor]);
        }
        return $this->t('werkstatt.report.way.money.co2Year', ['n' => (int)($l['year'] ?? 0), 'parts' => implode('; ', $parts),
            'ref' => $this->money((float)($l['reference_eur'] ?? 0), 2), 'with' => $this->money((float)($l['with_eur'] ?? 0), 2)]);
    }

    /** Preis je Tonne wie die Seite: ganze Euro ohne Nachkommastellen, sonst zwei; mit dem Währungszeichen des Lands. */
    private function co2Price(float $eur): string
    {
        return $this->num($eur, abs($eur - round($eur)) > 1e-9 ? 2 : 0) . "\u{00A0}" . $this->i18n->currencyParams()['cur'];
    }

    /** Eine Formel des Rechenwegs fürs Geld (`steps[].for = money`). */
    private function moneyStep(string $key, array $v, array $res): ?string
    {
        $m = fn($x) => $this->money((float)($x ?? 0), 2);
        return match ($key) {
            'net' => $this->t('werkstatt.report.way.money.net', ['items' => implode(' + ', array_map(fn($i) => $this->techName((string)($i['key'] ?? '')) . ' ' . $m($i['eur'] ?? 0), $v['items'] ?? [])) ?: $m(0),
                'subsidy' => $m($v['subsidy_eur'] ?? 0), 'avoided' => $m($v['avoided_eur'] ?? 0), 'net' => $m($res['net_eur'] ?? 0)]),
            'rate' => $this->t('werkstatt.report.way.money.rate', ['loan' => $m($v['loan_eur'] ?? 0), 'pct' => $this->num((float)($v['interest_pct'] ?? 0), 2),
                'duration' => $this->i18n->tp('werkstatt.paid.monthsN', (int)($v['months'] ?? 0), ['count' => (int)($v['months'] ?? 0)]), 'rate' => $m($res['rate_eur_month'] ?? 0)]),
            'paid' => $this->t(($res['paid_month'] ?? null) === null ? 'werkstatt.report.way.money.paidNever' : 'werkstatt.report.way.money.paid', ['own' => $m($v['own_eur'] ?? 0),
                'saving' => $m($v['saving_eur_year'] ?? 0), 'rate' => $m($v['rate_eur_month'] ?? 0), 'maint' => $m($v['maintenance_eur_year'] ?? 0), 'month' => (int)($res['paid_month'] ?? 0)]),
            default => null,
        };
    }

    /**
     * v3.15.1 (#144) — was „wann es sich trägt“ sonst noch bewegt (ScenarioStages::paidWay, wie views/werkstatt.js paidMore): Ersatz,
     * Preisentwicklung je Energie, Restschuld. Leer, wenn nichts davon zählt.
     */
    private function paidMore(array $v): string
    {
        $m = fn($x) => $this->money((float)($x ?? 0), 2);
        $out = '';
        if (($v['replacements'] ?? []) !== []) $out .= ' ' . $this->t('werkstatt.report.way.money.paidReplace', ['list' => implode('; ', array_map(fn($x) =>
            $this->t('werkstatt.report.money.replacement', ['what' => $this->techName((string)($x['key'] ?? '')), 'years' => (int)($x['after_years'] ?? 0)]) . ' ' . $m($x['eur'] ?? 0), $v['replacements']))]);
        if (($v['growth'] ?? []) !== []) $out .= ' ' . $this->t('werkstatt.report.way.money.paidGrowth', ['list' => implode('; ', array_map(fn($g) =>
            $this->t('werkstatt.value.' . $g['key'] . '_pct_year') . ' ' . $this->num((float)$g['pct_year'], abs($g['pct_year'] - round($g['pct_year'])) > 1e-9 ? 2 : 0) . ' %: ' . $m($g['saving_eur_year'] ?? 0), $v['growth']))]);
        if ((float)($v['rest_debt_eur'] ?? 0) > 0) $out .= ' ' . $this->t('werkstatt.result.restDebt', ['years' => (int)($v['horizon_years'] ?? 20), 'rest' => $m($v['rest_debt_eur'])]);
        return $out;
    }

    // ══ Texte ══════════════════════════════════════════════════════════════

    private function t(string $key, array $params = []): string
    {
        return $this->i18n->t($key, $params);
    }

    private function has(string $key): bool
    {
        return $this->i18n->t($key) !== $key;
    }

    private static function known(string $v, array $of, string $fallback): string
    {
        return in_array($v, $of, true) ? $v : $fallback;
    }

    private function basisLine(): string
    {
        $kind = (string)($this->r['weather']['kind'] ?? $this->r['inputs']['weather']['kind'] ?? 'normal');
        $year = $this->r['inputs']['weather']['year'] ?? null;
        $winter = $kind === 'year' && $year !== null ? $this->t('werkstatt.report.weatherYear', ['year' => (int)$year])
            : $this->t('werkstatt.winter.' . self::known($kind, ['normal', 'cold', 'mild'], 'normal'));
        return $this->t('werkstatt.report.basis', ['date' => $this->i18n->date((string)($this->r['as_of'] ?? date('Y-m-d'))), 'winter' => $winter]);
    }

    private function code(string $code): string
    {
        return $this->has("werkstatt.code.$code") ? $this->t("werkstatt.code.$code", ['carrier' => '', 'n' => '', 'lever' => '']) : $this->t('werkstatt.report.codeOther');
    }

    /**
     * v3.15.0 (wkf, L-WKF1) — Hinweise mit einer Anzahl (Monate, Tage) in der Mehrzahl der Sprache (`werkstatt.codeCount.*`, one/other),
     * wie die Seite (public/js/lib/werkstatt.js COUNTED_CODES, ein Test hält beide Listen gleich); vorher „1 Monate“.
     */
    private const COUNTED_CODES = ['interpolated', 'pv_interpolated', 'model_filled', 'heating_rod'];

    /** Ein Hinweis der Rechnung mit seinen Angaben (wie views/werkstatt.js warningText). */
    private function warning(array $w): string
    {
        $c = (string)($w['code'] ?? '');
        if (!$this->has("werkstatt.code.$c")) return $this->t('werkstatt.report.codeOther');
        $p = ['carrier' => isset($w['carrier']) ? $this->carrierName((string)$w['carrier']) : '', 'n' => (string)($w['count'] ?? $w['months'] ?? ''),
              'lever' => isset($w['lever']) ? $this->leverTitle((string)$w['lever']) : ''];
        $n = $w['count'] ?? $w['months'] ?? null;
        if (in_array($c, self::COUNTED_CODES, true) && is_numeric($n) && (float)$n === (float)(int)$n && (int)$n >= 0) {
            return $this->i18n->tp("werkstatt.codeCount.$c", (int)$n, $p + ['count' => (int)$n]);
        }
        return $this->t("werkstatt.code.$c", $p);
    }

    /**
     * v3.15.0 (W4) — Zeilen des Rechenwegs von § 14a für ein Gerät (ScenarioStages::p14aWay): Modul 1 mit Pauschale und
     * Arbeitspreis, schon am Hausanschluss gezählt, oder Modul 2 mit Netzbezug, Grundpreis und Messentgelt, Eigenverbrauch; dazu,
     * was Modul 2 mehr brächte, wenn es nicht zählt. Beim ersten Gerät eines Schritts vorweg, woher der Netz-Arbeitspreis kommt
     * (eingetragen oder aus dem Modul-1-Betrag eines Vertrags mit dessen Namen, Lead F6).
     *
     * @return list<string>
     */
    private function p14aWay(array $d, bool $first = false): array
    {
        $dev = $this->p14aDevice($d);
        $minor = $this->i18n->currencyParams()['minor'];
        $out = [];
        if ($first && ($d['ap_source'] ?? null) === 'module1' && ($d['ap_contract'] ?? null) !== null) {
            $out[] = $this->t(($d['ap_meter'] ?? null) !== null ? 'werkstatt.report.way.p14aApMeter' : 'werkstatt.report.way.p14aApContract',
                ['ap' => $this->num((float)$d['ap_ct'], 3), 'minor' => $minor, 'contract' => (string)$d['ap_contract'], 'meter' => (string)($d['ap_meter'] ?? '')]);
        } elseif ($first && ($d['ap_source'] ?? null) === 'input') {
            $out[] = $this->t('werkstatt.report.way.p14aApEntered', ['ap' => $this->num((float)$d['ap_ct'], 3), 'minor' => $minor]);
        }
        if ($d['module'] === 'module2') {
            $out[] = $this->t('werkstatt.report.way.p14aModule2', ['device' => $dev, 'd' => $this->num((float)$d['d_ct'], 3), 'u' => $this->num((float)$d['u_ct'], 3), 'minor' => $minor,
                'kwh' => $this->num((float)$d['kwh'], 1), 'k' => $this->money((float)$d['k_eur'], 2), 'l' => $this->money((float)($d['l_eur'] ?? 0.0), 2),
                'amount' => $this->money((float)$d['amount_eur'], 2)]);
        } elseif (!empty($d['module1_shared'])) {
            $out[] = $this->t('werkstatt.report.way.p14aShared', ['device' => $dev]);
        } else {
            $out[] = $this->t('werkstatt.report.way.p14aModule1', ['device' => $dev, 'flat' => $this->money((float)$d['flat_eur'], 2), 'kwh' => $this->num((float)$d['ap_kwh'], 0),
                'ap' => $this->num((float)$d['ap_ct'], 3), 'minor' => $minor, 'amount' => $this->money((float)$d['amount_eur'], 2)]);
        }
        if (($d['module2_more_eur'] ?? null) !== null) {
            $out[] = $this->t(($d['reason_code'] ?? null) === 'new_point_needed' ? 'werkstatt.report.way.p14aNewPoint' : 'werkstatt.report.way.p14aMore',
                ['device' => $dev, 'amount' => $this->money((float)$d['module2_more_eur'], 2)]);
        }
        // wie die Karte: Modul 1 senkt das Netzentgelt eines eigenen Zählpunkts nicht unter 0 (Tenor 1.c)
        if ($d['module'] === 'module1' && in_array('module1_floor_possible', (array)($d['flags'] ?? []), true)) {
            $out[] = $this->t('tariff.para14a.flag.module1_floor_possible', $this->i18n->currencyParams());
        }
        return $out;
    }

    /** v3.15.0 (W4) — Name eines Geräts bei § 14a: der Zähler, sonst die Art (neu: „neue Wärmepumpe“, „neue Wallbox“). */
    private function p14aDevice(array $d): string
    {
        if (trim((string)($d['name'] ?? '')) !== '') return trim((string)$d['name']);
        return match (true) {
            $d['kind'] === 'heat_pump' => $this->t('werkstatt.p14a.device.newHeatPump'),
            $d['kind'] === 'ev' => $this->t('werkstatt.p14a.device.newWallbox'),
            ($d['role'] ?? '') === 'ev_charger' => $this->t('werkstatt.p14a.device.wallbox'),
            default => $this->t('werkstatt.p14a.device.heatPump'),
        };
    }

    private function carrierName(string $key): string
    {
        if ($key === 'district') return $this->i18n->utilityLabel('fernwaerme');
        if ($key === ScenarioStages::P14A_KEY) return $this->t('werkstatt.p14a.carrier');   // v3.15.0 (W4)
        foreach ($this->r['carriers'] ?? [] as $c) if (($c['key'] ?? null) === $key && isset($c['utility'])) return $this->i18n->utilityLabel((string)$c['utility']) . $this->carrierExtra($c);
        if (\Energietracker\Config\Utilities::exists($key)) return $this->i18n->utilityLabel($key);
        $u = (string)preg_replace('/_.*$/', '', $key);
        return \Energietracker\Config\Utilities::exists($u) ? $this->i18n->utilityLabel($u) : $this->t('werkstatt.report.otherCarrier');
    }

    /**
     * v3.15.0 (K3b) — gibt es eine Verbrauchsart zweimal (Subzähler mit eigenem Vertrag, K1-2 F4), steht hinter dem zweiten in
     * Klammern die Rolle (Wärmepumpe) oder der Name des Zählers: „Strom (Wärmepumpe)“. Dieselbe Regel wie lib/werkstatt.js carrierLabel.
     */
    private function carrierExtra(array $c): string
    {
        $u = (string)($c['utility'] ?? '');
        if (($c['key'] ?? null) === $u) return '';
        $twice = false;
        foreach ($this->r['carriers'] ?? [] as $o) if (($o['utility'] ?? null) === $u && ($o['key'] ?? null) !== ($c['key'] ?? null)) $twice = true;
        if (!$twice) return '';
        $extra = ($c['role'] ?? null) === 'heat_pump' ? $this->t('report.page.role.heat_pump') : trim((string)($c['name'] ?? ''));
        return $extra !== '' ? " ($extra)" : '';
    }

    private function stageName(string $for): string
    {
        return match ($for) {
            'saved' => '2 ' . $this->t('werkstatt.stage.2'),
            'invested' => '3 ' . $this->t('werkstatt.stage.3'),
            'reference' => $this->t('werkstatt.stage.reference'),
            default => '1 ' . $this->t('werkstatt.stage.1'),
        };
    }

    private function leverTitle(string $key): string
    {
        return match (true) {
            $key === 'measures' => $this->t('werkstatt.x.measures'),
            $key === 'p14a_new' => $this->t('werkstatt.p14a.stepNew'),   // v3.15.0 (W4) — § 14a der neuen Wärmepumpe
            $this->has("werkstatt.lever.$key.title") => $this->t("werkstatt.lever.$key.title"),
            default => $this->techName($key),   // v3.15.1 (#148) — auch der Schritt der neuen Heizung
        };
    }

    /** Die Einstellung eines Hebels, so wie sie gerechnet ist. */
    private function leverSetting(string $key, array $s): string
    {
        $count = fn(float $v) => $this->num($v, abs($v - round($v)) > 1e-9 ? 1 : 0);
        $tp = fn(string $k, float $v) => $this->i18n->tp("werkstatt.lever.$k.value", $v, ['count' => $count($v)]);
        return match ($key) {
            'room' => $tp('room', abs((float)($s['room_delta'] ?? 0))),
            'hot_water' => $tp('hot_water', (float)($s['hot_water_pct'] ?? 0)),
            'standby' => $tp('standby', (float)($s['standby_watt'] ?? 0)),
            'dryer' => $tp('dryer', (float)($s['dryer_loads_week'] ?? 0)),
            'water' => $tp('water', (float)($s['water_pct'] ?? 0)),
            'contract' => implode(', ', array_map(fn($u, $x) => $this->i18n->utilityLabel((string)$u) . ': ' . (($x['kind'] ?? '') === 'custom'
                ? $this->num((float)($x['working_price_ct'] ?? 0), 2) . ' ' . $this->i18n->currencyParams()['minor'] . '/kWh'
                : $this->t('werkstatt.lever.contract.on')), array_keys($s['tariffs'] ?? []), array_values($s['tariffs'] ?? []))) ?: $this->t('werkstatt.lever.contract.on'),
            'measures' => implode(', ', array_map(fn($m) => trim((string)($m['label'] ?? '')) !== '' ? trim((string)$m['label']) : $this->t('werkstatt.x.measures'),
                array_values(array_filter($s['measures'] ?? [], fn($m) => !empty($m['active']))))),
            // v3.15.0 (W4) — „§ 14a anmelden“: je Gerät das gerechnete Modul
            'p14a' => implode(', ', array_map(fn($d) => $this->p14aDevice($d) . ': ' . ($d['module'] === 'module2' ? $this->t('werkstatt.p14a.module2') : $this->t('werkstatt.p14a.module1')),
                array_values(array_filter($this->r['p14a']['saved']['devices'] ?? [], fn($d) => $d['kind'] === 'lever' && $d['module'] !== null)))),
            default => '',
        };
    }

    /**
     * v3.15.1 (#148) — Schritte der Stufe 3 und Posten der Anschaffung ohne eigene Kachel heißen wie ihr Schritt bzw. ihr Feld. Seite
     * gleich (lib/werkstatt.js TECH_NAMES).
     */
    private const TECH_NAMES = ['heating' => 'werkstatt.x.way3.heating', 'p14a_new' => 'werkstatt.p14a.stepNew', 'disconnect' => 'werkstatt.value.disconnect_eur', 'p14a' => 'werkstatt.value.p14a_install_eur'];

    private function techName(string $key): string
    {
        $name = self::TECH_NAMES[$key] ?? "werkstatt.tech.$key";
        return $this->has($name) ? $this->t($name) : $this->t('werkstatt.report.stepOther');
    }

    /** Eine Wahl als Liste ihrer Technik (lib/werkstatt.js techList). @return list<array<string,mixed>> */
    private function techList(array $c): array
    {
        $out = [];
        $h = (string)($c['heating'] ?? 'stay');
        if ($h !== 'stay') $out[] = ['key' => $h, 'mode' => $h === 'hybrid' ? (string)($c['hybrid_mode'] ?? 'cheapest') : null];
        if (!empty($c['surface_new'])) $out[] = ['key' => 'surface', 'value' => (string)$c['surface_new']];
        if (!empty($c['roof'])) $out[] = ['key' => 'roof'];
        if ((float)($c['pv_kwp'] ?? 0) > 0) $out[] = ['key' => 'pv', 'value' => (float)$c['pv_kwp']];
        if ((float)($c['battery_kwh'] ?? 0) > 0) $out[] = ['key' => 'battery', 'value' => (float)$c['battery_kwh']];
        if (!empty($c['plug'])) $out[] = ['key' => 'plug'];
        return $out;
    }

    /** @param list<array<string,mixed>> $tech */
    private function techJoin(array $tech): string
    {
        return implode(', ', array_map(fn($x) => $this->techText($x), $tech));
    }

    /** Name einer Technik wie auf der Seite (views/werkstatt.js techText). */
    private function techText(array $x): string
    {
        $n = fn(float $v) => $this->num($v, abs($v - round($v)) > 1e-9 ? 1 : 0);
        return match ($x['key']) {
            'pv' => $this->t('werkstatt.techValue.pv', ['kwp' => $n((float)$x['value'])]),
            'battery' => $this->t('werkstatt.techValue.battery', ['kwh' => $n((float)$x['value'])]),
            'surface' => $this->t('werkstatt.techValue.surface.' . (($x['value'] ?? '') === 'floor' ? 'floor' : 'large')),
            'hybrid' => $this->t('werkstatt.techValue.hybrid.' . (($x['mode'] ?? '') === 'max' ? 'max' : 'cheapest')),
            default => $this->has("werkstatt.techValue.{$x['key']}") ? $this->t("werkstatt.techValue.{$x['key']}") : $this->techName((string)$x['key']),
        };
    }

    private function paidText(array $p): string
    {
        if ($p['state'] === 'years') {
            $y = $this->i18n->tp('werkstatt.paid.years', $p['years'], ['count' => $p['years']]);
            return ($p['months'] ?? 0) ? $this->t('werkstatt.paid.yearsMonths', ['a' => $y, 'b' => $this->i18n->tp('werkstatt.paid.months', $p['months'], ['count' => $p['months']])]) : $y;
        }
        return $this->t('werkstatt.paid.' . self::known($p['state'], ['now', 'never', 'beyond', 'none'], 'none'), ['years' => $p['horizon'] ?? 20]);
    }

    /**
     * v3.15.0 (K3b) — der Wert unter „Bezahlt“ (Tabellen): „nach 13 Jahren“; ab dem ersten Monat bezahlt nie „sofort“, sondern
     * „ab dem ersten Monat günstiger“ (Kredit ohne Erspartes). Dieselbe Regel wie die Seite (views/werkstatt.js paidValue).
     */
    private function paidValue(array $p): string
    {
        if ($p['state'] === 'years') return $this->t('werkstatt.paid.after', ['time' => $this->paidText($p)]);
        if ($p['state'] === 'now') return $this->t('werkstatt.paid.nowCheaper');
        return $this->paidText($p);
    }

    private function durationText(array $p): string
    {
        $y = $this->i18n->tp('werkstatt.paid.yearsN', $p['years'], ['count' => $p['years']]);
        return ($p['months'] ?? 0) ? $this->t('werkstatt.paid.yearsMonths', ['a' => $y, 'b' => $this->i18n->tp('werkstatt.paid.monthsN', $p['months'], ['count' => $p['months']])]) : $y;
    }

    /**
     * „Bezahlt“ aus der Verteilung der Jahre (K4: p50 null, wenn mehr als die Hälfte nicht im Zeitraum bezahlt ist); v3.15.0 (K3b)
     * „nach 8 Jahren“, im ersten Jahr nicht „nach 0 Jahren“ (wie „Bezahlt nach“ auf der Seite, werkstatt.sure.x.firstYear).
     */
    private function paidYear(array $py, int $years): string
    {
        if (is_numeric($py['p50'] ?? null)) return (int)$py['p50'] <= 0 ? $this->t('werkstatt.sure.x.firstYear')
            : $this->t('werkstatt.paid.after', ['time' => $this->i18n->tp('werkstatt.paid.years', (int)$py['p50'], ['count' => (int)$py['p50']])]);
        return (float)($py['hist']['beyond'] ?? 0) > 0 ? $this->t('werkstatt.paid.beyond', ['years' => $years]) : '–';
    }

    /** @return array<string,mixed>|null der Eintrag aus `values` */
    private function valueOf(string $key): ?array
    {
        foreach ($this->r['values'] ?? [] as $v) if (($v['key'] ?? null) === $key) return $v;
        return null;
    }

    private function valueLabel(string $key): string
    {
        return $this->has("werkstatt.value.$key") ? $this->t("werkstatt.value.$key") : $this->t('werkstatt.report.valueOther');
    }

    /**
     * v3.15.0 (wkf, L-WKF1) — Name eines Werts in der Tabelle; ein Wert je Energie („1 Grad weniger spart“, `detail.carrier`) nennt seine
     * Energie wie die Seite (`werkstatt.value.<key>Of`), sonst stand derselbe Name mehrmals da.
     */
    private function valueName(array $v): string
    {
        $key = (string)($v['key'] ?? '');
        $carrier = $v['detail']['carrier'] ?? null;
        return is_string($carrier) && $carrier !== '' && $this->has("werkstatt.value.{$key}Of")
            ? $this->t("werkstatt.value.{$key}Of", ['carrier' => $this->carrierName($carrier)]) : $this->valueLabel($key);
    }

    private function valueText(string $v): string
    {
        return $this->has("werkstatt.valueText.$v") ? $this->t("werkstatt.valueText.$v") : $this->t('werkstatt.report.valueOther');
    }

    private function origin(array $v): string
    {
        $o = (string)($v['origin'] ?? 'assumption');
        if ($o === 'default') return $this->t('werkstatt.report.originDefault');
        // wahlfreie Werte (lib/werkstatt.js OPTIONAL_VALUES) fehlen nicht, sie bleiben leer
        if ($o === 'open' && in_array($v['key'] ?? '', self::OPTIONAL, true)) return $this->t('werkstatt.origin.optional');
        if ($o === 'source' && ($v['as_of'] ?? null) !== null) return $this->t('werkstatt.origin.sourceAsOf', ['date' => (string)$v['as_of']]);
        return $this->has("werkstatt.origin.$o") ? $this->t("werkstatt.origin.$o") : $this->t('werkstatt.origin.assumption');
    }

    /** Einheit eines Werts zum Lesen; die Währung aus dem Länderprofil (wie views/werkstatt.js unitText). */
    private function unitText(string $u): string
    {
        $c = $this->i18n->currencyParams();
        return match ($u) {
            'EUR' => $c['cur'], 'EUR/kWp' => $c['cur'] . '/kWp', 'EUR/kWh' => $c['cur'] . '/kWh', 'ct/kWh' => $c['minor'] . '/kWh',
            // v3.15.0 (K3b) — Preis von Heizöl und Pellets (K1-2): die Währung des Länderprofils, nie „EUR“
            'EUR/l' => $c['cur'] . '/l', 'EUR/kg' => $c['cur'] . '/kg',
            'EUR/Monat' => $this->t('werkstatt.unit.eurMonth'), 'EUR/year' => $this->t('werkstatt.report.unitEurYear'), 'years' => $this->t('werkstatt.unit.years'),
            '%/year' => $this->t('werkstatt.report.unitPctYear'), 'km/year' => $this->t('werkstatt.report.unitKmYear'), 'factor' => '',
            // v3.15.0 (co2w) — CO₂-Preis je Tonne, ein Jahr ohne Einheit (wie views/werkstatt.js unitText)
            'EUR/t' => $c['cur'] . '/t', 'year' => '', default => $u,
        };
    }

    private function dimLabel(string $key): string
    {
        // v3.15.0 (K3b, Befund Lead) — der Brennstoff nennt den Energieträger seiner Preisreihe (lib/werkstatt-sure.js dimText)
        if ($key === 'fuel_growth' && $this->fuelCarrier !== null && \Energietracker\Config\Utilities::exists($this->fuelCarrier)) {
            return $this->t('werkstatt.sure.dim.fuelOf', ['carrier' => $this->i18n->utilityLabel($this->fuelCarrier)]);
        }
        return $this->has("werkstatt.report.dim.$key") ? $this->t("werkstatt.report.dim.$key") : $this->t('werkstatt.report.dim.other');
    }

    /**
     * Ein Wert einer Größe aus K4 in ihrer Einheit: `pct_year` und `pct` mit einer Stelle, `factor` als Vielfaches („× 0,85“,
     * Mitte 1), `kwh_per_kwp` ganz.
     */
    private function dimValue(mixed $v, string $unit): string
    {
        if (!is_int($v) && !is_float($v)) return '–';
        $x = (float)$v;
        return match ($unit) {
            'pct_year' => $this->num($x, 1) . ' ' . $this->t('werkstatt.report.unitPctYear'),
            'pct' => $this->num($x, 1) . ' %',
            'factor' => '× ' . $this->num($x, 2),
            'kwh_per_kwp' => $this->num($x, 0) . ' kWh/kWp',
            'EUR', 'eur' => $this->money($x, 0),
            default => trim($this->num($x, abs($x - round($x)) > 1e-9 ? 1 : 0) . ' ' . $unit),
        };
    }

    /** Streuung einer Größe: ± Standardabweichung; beim Vielfachen (lognormal) als Anteil in Prozent; ohne sie die Wetterjahre. */
    private function dimSpread(array $d): string
    {
        $sd = $d['sd'] ?? null;
        if (!is_int($sd) && !is_float($sd)) return $this->t('werkstatt.report.unc.discrete');
        return '± ' . (($d['unit'] ?? '') === 'factor' ? $this->num(100 * (float)$sd, 0) . ' %' : $this->dimValue($sd, (string)($d['unit'] ?? '')));
    }

    /** Herkunft einer Größe (K4: `origin` wie die Werte der Stufen): Quelle und Stand, sonst die Herkunft in Worten. */
    private function dimSource(mixed $o): string
    {
        if (!is_array($o)) return '–';
        if (is_string($o['source_name'] ?? null) && $o['source_name'] !== '') {
            return $o['source_name'] . (is_string($o['as_of'] ?? null) ? ', ' . $this->t('werkstatt.report.values.asOf', ['date' => $o['as_of']]) : '');
        }
        return $this->origin($o);
    }

    /** Erster Buchstabe klein (Bezeichnung mitten im Satz, etwa in einer Klammer); die Bezeichnungen der Wahl beginnen nie mit einem Namen. */
    public static function lcFirst(string $s): string
    {
        return $s === '' ? $s : mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    // ══ Zahlen ═════════════════════════════════════════════════════════════

    private function num(float $v, int $dec): string
    {
        return $this->i18n->number($v, $dec);
    }

    /** Betrag in der Schreibweise der Sprache; Zahl und Währung bleiben in einer Zeile (geschütztes Leerzeichen). */
    private function money(float $v, int $dec): string
    {
        return str_replace(' ', "\u{00A0}", $this->i18n->money($v, $dec));
    }

    /** Ganze Euro (wie auf der Seite); ohne Wert ein Strich. */
    private function eur(mixed $v): string
    {
        $x = self::shownInt(is_numeric($v) && !is_string($v) ? $v : null);
        return $x === null ? '–' : $this->money((float)$x, 0);
    }

    /**
     * Ein Betrag der Kapitel 1, 4 und 5, festgehalten in `figures` (Beleg „dieselben Zahlen“). `path` zeigt in die Antwort,
     * sonst ist `key` der Name der Ansicht der Seite. `abs` druckt den Betrag ohne Vorzeichen (Satz „… mehr“).
     */
    private function eurFig(string $key, mixed $v, ?string $path = null, bool $abs = false): string
    {
        $x = self::shownInt($v);
        if ($x === null) return '–';
        $text = $this->money((float)($abs ? abs($x) : $x), 0);
        $this->figures[] = ['ch' => $this->ch, 'key' => $key, 'value' => $x, 'path' => $path, 'text' => $text];
        return $text;
    }

    private function qty(mixed $v, string $unit): string
    {
        if (!is_int($v) && !is_float($v)) return '–';
        return $this->num((float)$v, $unit === 'm3' || $unit === 'm³' ? 1 : 0) . ' ' . ($unit === 'm3' ? 'm³' : $unit);
    }

    private function kg(mixed $v): string
    {
        if (!is_int($v) && !is_float($v)) return '–';
        return (float)$v >= 1000 ? $this->num((float)$v / 1000, 1) . ' t' : $this->num((float)$v, 0) . ' kg';
    }
}
