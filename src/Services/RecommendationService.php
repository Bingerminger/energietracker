<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Storage\JsonStore;
use Energietracker\Config\Utilities;
use Energietracker\Country\Registry;
use Energietracker\Support\Dates;
use Energietracker\Support\FieldRules;
use Energietracker\Support\LocalizedException;

/**
 * v1.3.0 — Empfehlungs-Engine (rein statistisch, keine externen APIs).
 *
 * Sieben Regelfamilien, jede liefert 0..n Empfehlungen mit:
 *   id        stabil (Hash aus Regel+Kontext) → Dismiss bleibt haften
 *   severity  info | warning | urgent
 *   category  effizienz | vertrag | bestand | anomalie | trend | modell (v3.9.0)
 *             | recht (v3.11.0: Befunde von RightsService im Fenster)
 *   title     kurze Überschrift
 *   detail    erklärender Satz mit konkreten Zahlen
 *   evidence  {utility, meter_id, ym?} für UI-Verlinkung
 *
 * Dismiss-State liegt in data/recommendations_dismissed.json:
 *   { "<id>": "YYYY-MM-DD" }  (ausgeblendet bis Datum)
 */
final class RecommendationService
{
    public function __construct(
        private JsonStore $store,
        private MeterService $meters,
        private ConsumptionService $consumption,
        private SettingsService $settings,
        private BenchmarkService $benchmark,
        private DeliveryService $deliveries,
        private I18nService $i18n,
    ) {}

    /**
     * v3.4.0 (F1024) — Verlauf: Ausblenden wird protokolliert; ein von Hand
     * abgehakter Hinweis (Kündigung, Vertragsende, Preiserhöhung, Tank)
     * erscheint für dieses Vorkommen nicht mehr als Empfehlung.
     */
    private ?ActivityService $activity = null;

    public function attachActivity(ActivityService $activity): void
    {
        $this->activity = $activity;
    }

    /** v3.11.0 (F1035) — Rechte als Kunde (optional; ohne den Dienst keine Kategorie `recht`). */
    private ?RightsService $rights = null;

    public function attachRights(RightsService $rights): void
    {
        $this->rights = $rights;
    }

    /** v3.11.0 (D, #54) — widersprüchliche Verträge (optional; ohne den Dienst keine `r_contract_conflict`). */
    private ?ContractService $conflictContracts = null;
    private ?BillingPeriodService $conflictPeriods = null;

    public function attachContractConflicts(ContractService $contracts, ?BillingPeriodService $periods = null): void
    {
        $this->conflictContracts = $contracts;
        $this->conflictPeriods = $periods;
    }

    /** Für dieses Vorkommen von Hand (oder automatisch) erledigt? */
    private function doneFor(string $uid, string $anchor): bool
    {
        return $this->activity?->doneEntry(ActivityService::occurrence($uid, $anchor)) !== null;
    }

    /** Lokalisiertes Verbrauchsart-Label (zentraler Fallback seit v2.2.0). */
    private function utilLabel(string $utility): string
    {
        return $this->i18n->utilityLabel($utility);
    }

    /** @return array<int,array<string,mixed>> */
    public function all(bool $includeDismissed = false): array
    {
        // v3.12.0 — mit Stichtag (atDate) rechnen auch die Monatszeilen an ihm (bis v3.11 am echten Datum)
        return $this->consumption->atDate($this->today, fn() => $this->allOn($includeDismissed));
    }

    /** @return array<int,array<string,mixed>> */
    private function allOn(bool $includeDismissed): array
    {
        $recs = [];
        $activeUtilities = $this->activeUtilities();

        foreach ($activeUtilities as $utility) {
            // v3.9.0 (Skeptiker) — R4 je Zähler außerhalb einer Gruppe und je Gruppe; den Namen nennt der
            // Titel, wenn es davon mehr als einen gibt (HT und NT einer Wärmepumpe neben dem Hauszähler)
            $groups = array_values(array_filter(array_map(fn($g) => $this->meters->groupTarget($utility, (string)($g['id'] ?? '')),
                $this->meters->listGroups($utility)), fn($g) => $g !== null && $g['members'] !== []));
            $loose = array_values(array_filter($this->meters->list($utility), fn($m) => MeterService::inService($m) && empty($m['meter_group_id'])));
            $named = count($loose) + count($groups) > 1;
            foreach ($this->meters->list($utility) as $meter) {
                // v2.9.0 (CALC-15) — außer Betrieb: keine Empfehlungen
                if (!MeterService::inService($meter)) continue;
                $monthly = $this->consumption->forMeter($utility, $meter);
                if (!empty($monthly)) {
                    $recs = array_merge($recs, $this->ruleWeatherIndependent($utility, $meter, $monthly));
                    $recs = array_merge($recs, $this->ruleTrend($utility, $meter, $monthly));
                    $recs = array_merge($recs, $this->ruleSummerHeating($utility, $meter, $monthly));
                    if (empty($meter['meter_group_id'])) $recs = array_merge($recs, $this->ruleAnomaly($utility, $meter, $monthly, $named));
                }
                if (Utilities::isDelivery($utility)) {
                    $recs = array_merge($recs, $this->ruleTankLevel($utility, $meter));
                }
                $recs = array_merge($recs, $this->ruleContractEnd($utility, $meter));
                // v3.9.0 (#38) — Heizgrenze anpassen
                $recs = array_merge($recs, $this->ruleHeatLimit($utility, $meter));
            }
            // v3.9.0 (Skeptiker) — Anomalie einer Zählergruppe für ihre Summe, eine Empfehlung je Gruppe
            foreach ($groups as $g) {
                $monthly = $this->consumption->forMeter($utility, $g);
                if (!empty($monthly)) $recs = array_merge($recs, $this->ruleAnomaly($utility, $g, $monthly, $named));
            }
            // v3.1.0 (H6, #17) — Gruppenverträge: Fristen und Preiserhöhung wie beim Zähler
            foreach ($this->consumption->contractTargets($utility) as $target) {
                if (!empty($target['is_group'])) {
                    $recs = array_merge($recs, $this->ruleContractEnd($utility, $target));
                    $recs = array_merge($recs, $this->ruleHeatLimit($utility, $target));   // v3.9.0 (#38)
                }
            }
            $recs = array_merge($recs, $this->ruleContractConflicts($utility));   // v3.11.0 (D, #54)
        }
        $recs = array_merge($recs, $this->ruleEfficiencyClass());
        $recs = array_merge($recs, $this->ruleRights());   // v3.11.0 (F1035)

        // Dismiss-Filter
        if (!$includeDismissed) {
            $dismissed = $this->dismissedMap();
            $today = $this->today ?? date('Y-m-d');   // v3.15.0 (zr2) — am Stichtag wie dismissedIds() (bis v3.14 echte Uhr)
            $recs = array_values(array_filter($recs, function ($r) use ($dismissed, $today) {
                $until = $dismissed[$r['id']] ?? null;
                return $until === null || $until < $today;
            }));
        }

        return self::ordered($recs);
    }

    /**
     * Sortierung: severity-Rang; v3.12.0 — innerhalb derselben Stufe die Rechte-Hinweise zuerst, sonst
     * stehen sie (und der Knopf „Brief entwerfen“) unter den Vertragshinweisen. Innerhalb gleicher Reihenfolge
     * bleibt die der Regeln (usort ist stabil). Die Oberfläche sortiert genauso (recommendations.js `sortRecs`).
     *
     * @param array<int,array<string,mixed>> $recs
     * @return array<int,array<string,mixed>>
     */
    public static function ordered(array $recs): array
    {
        $rank = ['urgent' => 0, 'warning' => 1, 'info' => 2];
        $key = fn(array $r) => [$rank[$r['severity'] ?? ''] ?? 3, ($r['category'] ?? '') === 'recht' ? 0 : 1];
        usort($recs, fn($a, $b) => $key($a) <=> $key($b));
        return $recs;
    }

    /** v3.12.0 — Sprungmarke auf einen Hinweis: die Empfehlungen scrollen zur Karte und heben sie hervor. */
    public static function jumpHref(string $id): string
    {
        return '#/todo?art=rec&rec=' . rawurlencode($id);
    }

    /**
     * v3.4.0 (F1025) — IDs, die am Stichtag ausgeblendet sind. Der
     * Jahresbericht lässt dieselben Hinweise weg wie die Oberfläche.
     *
     * @return list<string>
     */
    public function dismissedIds(?string $today = null): array
    {
        $today ??= date('Y-m-d');
        return array_values(array_map('strval', array_keys(array_filter($this->dismissedMap(), fn($until) => (string)$until >= $today))));
    }

    /**
     * Ausblenden bis `$until`, Standard 30 Tage.
     *
     * v3.4.0 (F1024) — Eine Empfehlung mit Frist (Kündigung, Vertragsende,
     * Preiserhöhung: `evidence.deadline`) bleibt mindestens bis zu diesem Tag
     * ausgeblendet; bis v3.3 kam „Kündigung bis 30.11." am 11.11. zurück. Mit
     * Verlauf entsteht ein Eintrag `dismissed`.
     *
     * @return array{until:string, activity_id:?string}
     */
    public function dismiss(string $id, ?string $until = null): array
    {
        // v3.13.0 — „bis“ ist ein Tag im Eingabebereich (Support\FieldRules, wie jeder Tag), die Kennung frei von
        // gefährlichen Zeichen (wie im Backup); bisher stand „bis abc“ in der Datei und blendete für immer aus
        if ($until !== null && ($k = FieldRules::problem('date', $until)) !== null) throw FieldRules::error($k, 'until', $until, 'date');
        if ($id === '' || !BackupService::safeId($id)) throw new LocalizedException('errors.common.valueInvalid', ['field' => 'id', 'value' => mb_substr($id, 0, 40)], 'recommendation id');
        $rec = $this->activity !== null || !$until ? $this->find($id) : null;
        if (!$until) {
            $until = date('Y-m-d', strtotime('+30 days'));
            $deadline = (string)($rec['evidence']['deadline'] ?? '');
            if ($deadline > $until) $until = $deadline;
        }
        $map = $this->dismissedMap(false);
        $map[$id] = $until;
        $this->store->write('recommendations_dismissed.json', $map);
        $entry = $this->activity?->dismissed($rec ?? ['id' => $id, 'title' => $id], $until);
        return ['until' => $until, 'activity_id' => $entry['id'] ?? null];
    }

    /**
     * v2.12.0 (Review UI-22) — Ausblenden zurücknehmen („Rückgängig").
     * Eine nicht ausgeblendete ID ist kein Fehler: Das Ergebnis ist dasselbe.
     */
    public function restore(string $id): void
    {
        $map = $this->dismissedMap(false);   // v3.13.0 — geschrieben wird die Datei, wie sie ist (auch das Unlesbare entfernt „wieder einblenden“)
        if (array_key_exists($id, $map)) {
            unset($map[$id]);
            $this->store->write('recommendations_dismissed.json', $map);
        }
        $this->activity?->dismissalRestored($id);   // v3.4.0 (F1024)
    }

    /**
     * v3.4.0 (F1024) — Rückgängig im Verlauf: wieder einblenden, solange die
     * Empfehlung noch so ausgeblendet ist wie damals.
     */
    public function restoreIfUntil(string $id, string $until): bool
    {
        if (($this->dismissedMap()[$id] ?? null) !== $until) return false;
        $this->restore($id);
        return true;
    }

    /** Eine Empfehlung (auch ausgeblendet) über ihre ID. */
    private function find(string $id): ?array
    {
        foreach ($this->all(true) as $r) if ($r['id'] === $id) return $r;
        return null;
    }

    /**
     * v3.4.0 (F1024) — Ist der Bestand eines Tanks niedrig (wie R5)? Vor dem
     * Speichern einer Lieferung gefragt: Nur dann erledigt sie „Lieferung planen".
     */
    public function tankLow(string $utility, string $meterId): bool
    {
        $meter = Utilities::isDelivery($utility) ? $this->meters->get($utility, $meterId) : null;
        return $meter !== null && $this->tankStatus($utility, $meter) !== null;
    }

    /**
     * v3.7.0 (#37) — Empfehlungen aus Monaten (R1, R3, R4) nur aus den letzten
     * 24 Monaten. Eine Empfehlung soll zu einer Handlung führen; ein auffälliger
     * Monat vor drei Jahren beschreibt einen Zustand, den eine Prüfung heute
     * nicht mehr findet — bei echten Daten kamen so Empfehlungen aus fünf Jahre
     * alten Monaten. 24 Monate decken zwei Heizperioden ab, R3 (Juli gegen
     * Januar) hat damit auch das Vorjahr. Die Abweichungstabelle der Analyse
     * zeigt weiter die ganze Geschichte.
     */
    public const RECENT_MONTHS = 24;

    /** Liegt der Monat `YYYY-MM` in den letzten RECENT_MONTHS Monaten (ab heute)? */
    public static function isRecent(string $ym, ?string $today = null): bool
    {
        $first = (new \DateTimeImmutable(($today ?? date('Y-m-d')) . ' 12:00'))->modify('first day of this month')
            ->modify('-' . self::RECENT_MONTHS . ' months')->format('Y-m');
        return $ym >= $first;
    }

    /** Stichtag für das Fenster der Empfehlungen (Tests mit festen Daten); sonst heute. */
    private ?string $today = null;

    public function atDate(?string $today): static
    {
        $this->today = $today;
        return $this;
    }

    /**
     * v3.12.0 — all() am Stichtag eines Aufrufers (Jahresbericht, Agenda), ohne den Stichtag dieses
     * Dienstes für spätere Aufrufe zu verstellen. Bis v3.11 lasen beide die Empfehlungen am echten Tag:
     * Ein Bericht für ein früheres Jahr fand die auffälligen Monate nach 24 Monaten nicht mehr.
     *
     * @return array<int,array<string,mixed>>
     */
    public function allAt(?string $today, bool $includeDismissed = false): array
    {
        $outer = $this->today;
        $this->today = $today ?? $outer;
        try {
            return $this->all($includeDismissed);
        } finally {
            $this->today = $outer;
        }
    }

    private function recent(string $ym): bool
    {
        return self::isRecent($ym, $this->today);
    }

    // ─── Regelfamilien ───────────────────────────────────────────────────

    /**
     * R1 — Mehrverbrauch, den das Wetter nicht erklärt.
     *
     * v2.8.0 (Review CALC-05) — gemessen am Heizmodell desselben Monats
     * (`expected_heat`: so viel wäre bei diesem Wetter zu erwarten), nicht
     * mehr am Mittel aller wetterbereinigten Monate. Das alte Maß verglich
     * Januar mit Oktober und übersah einen echten +35-%-Februar. Streuung robust
     * (Median/MAD der Residuen), nur Monate mit genug Tagen.
     */
    private function ruleWeatherIndependent(string $utility, array $meter, array $monthly): array
    {
        // v3.15.0 (#102) — ein Gaszähler nur für Warmwasser hat kein Wetter, das etwas erklärt (dort R4)
        if (!Utilities::isHeatingMeter($utility, $meter) || Utilities::isDelivery($utility)) return [];
        // v3.7.0 (wirklichkeit-2, Schritt 3, N2) — besteht das Heizmodell die Gütesperre
        // nicht, misst „mehr als das Wetter erklärt“ vor allem den Fehler des Modells
        // (AnomalyService::quality); Analyse und Jahresbericht sagen das an seiner Stelle
        if (($this->anomalies()->quality($utility, $monthly)['model_quality'] ?? null) === 'poor') return [];
        $sigma = (float)$this->settings->get('recommendation_anomaly_sigma', 2.0);
        $valueField = $this->valueField($utility);
        // v1.4.0 — F1011: nur die aktuelle Epoche (`expected_heat` ist davor null)
        $res = [];
        foreach ($monthly as $i => $m) {
            if (($m['weather_delta_pct'] ?? null) === null) continue;
            // v3.7.0 (#37) — verteilte Monate sind nicht gemessen (wie AnomalyService::detect)
            if (!empty($m['interpolated'])) continue;
            $res[$i] = (float)($m[$valueField] ?? 0) - (float)$m['expected_heat'];
        }
        if (count($res) < 6) return [];
        [$center, $scale] = AnomalyService::robustScale(array_values($res));
        $typical = AnomalyService::typical(array_map(fn($i) => (float)$monthly[$i]['expected_heat'], array_keys($res)));
        if (max($scale, AnomalyService::noiseFloor(0.0, $typical)) <= 0) return [];

        // v3.9.0 (#38) — ein Monat, der jedes Jahr gleich danebenliegt, ist ein Muster des
        // Heizmodells, kein Mehrverbrauch (AnomalyService::markPatterns)
        $patterns = AnomalyService::patternMonths($this->anomalies()->detect($utility, $monthly));
        $out = [];
        foreach ($res as $i => $r) {
            $m = $monthly[$i];
            if (!$this->recent((string)$m['ym'])) continue;   // v3.7.0 — nur aus den letzten 24 Monaten
            if (isset($patterns[(string)$m['ym']])) continue;
            // gleiche Untergrenze wie die Anomalie-Erkennung: kleine Schwankungen sind Alltag
            $z = ($r - $center) / max($scale, AnomalyService::noiseFloor((float)$m['expected_heat'], $typical));
            if ($z >= $sigma) {
                $pct = round((float)$m['weather_delta_pct']);
                $out[] = $this->mk(
                    'r1', [$utility, $meter['id'], $m['ym']],
                    'warning', 'anomalie',
                    $this->i18n->t('recommendations.engine.r1.title', ['label' => $this->utilLabel($utility), 'ym' => $this->i18n->month($m['ym']), 'pct' => $this->signed($pct, 0)]),
                    $this->i18n->t('recommendations.engine.r1.detail', ['ym' => $this->i18n->month($m['ym']), 'pct' => $this->signed($pct, 0)]),
                    ['utility' => $utility, 'meter_id' => $meter['id'], 'ym' => $m['ym']]
                );
            }
        }
        return $out;
    }

    /**
     * R2 — Verbrauch steigt von Jahr zu Jahr.
     *
     * v2.8.0 (Review CALC-05) — Vorjahresvergleich derselben Kalendermonate
     * auf der witterungsbereinigten Reihe (`heat_adjusted`). Die alte
     * Regression über die letzten zwölf Punkte maß vor allem, in welchem Monat
     * die Daten enden: Auf trendfreien Daten meldete sie je nach Endmonat
     * +7,1 % oder +36 % „pro Jahr".
     */
    private function ruleTrend(string $utility, array $meter, array $monthly): array
    {
        if (!Utilities::isHgtRelevant($utility) || Utilities::isDelivery($utility)) return [];
        $minDays = (int)$this->settings->get('min_days_period', 20);
        $byYm = [];
        foreach ($monthly as $m) {
            // F1011: nur die aktuelle Epoche; Teilmonate verzerren den Vergleich
            if (!empty($m['pre_baseline']) || (int)($m['days'] ?? 0) < $minDays) continue;
            if (($m['heat_adjusted'] ?? null) === null) continue;
            // v3.7.0 (#37) — verteilte Monate bleiben drin: Verglichen werden Summen
            // über zwölf Monate, und innerhalb eines Ablesungsabstands ändert die
            // Verteilung die Summe nicht; die Bereinigung ist additiv
            // (a × (HGT_normal − HGT_ist) je Monat, Lektion 50).
            $byYm[(string)$m['ym']] = (float)$m['heat_adjusted'];
        }
        if (!$byYm) return [];
        $yms = array_keys($byYm);
        sort($yms);
        $lastYm = end($yms);
        $cur = $prev = 0.0; $pairs = 0;
        for ($k = 0; $k < 12; $k++) {
            $ym  = date('Y-m', strtotime($lastYm . '-01 -' . $k . ' months'));
            $pym = date('Y-m', strtotime($lastYm . '-01 -' . ($k + 12) . ' months'));
            if (!isset($byYm[$ym], $byYm[$pym])) continue;
            $cur += $byYm[$ym]; $prev += $byYm[$pym]; $pairs++;
        }
        if ($pairs < 9 || $prev <= 0) return [];
        $pctPerYear = ($cur / $prev - 1) * 100;
        $threshold = (float)$this->settings->get('recommendation_trend_pct_year', 3.0);
        if ($pctPerYear >= $threshold) {
            return [$this->mk(
                'r2', [$utility, $meter['id']],
                'warning', 'trend',
                $this->i18n->t('recommendations.engine.r2.title', ['label' => $this->utilLabel($utility), 'pct' => $this->signed($pctPerYear, 1)]),
                $this->i18n->t('recommendations.engine.r2.detail', ['pct' => $this->signed($pctPerYear, 1)]),
                ['utility' => $utility, 'meter_id' => $meter['id']]
            )];
        }
        return [];
    }

    /** R3 — Sommer-Heizverbrauch unplausibel hoch (Gas/Fernwärme). */
    private function ruleSummerHeating(string $utility, array $meter, array $monthly): array
    {
        // v2.8.0 — Lieferarten ausgenommen: Ihr Sommeranteil ist ein Produkt der
        // Verteilung nach Gradtagen, keine Messung. Und nur volle Monate — ein
        // 14-Tage-Juli halbiert den Anteil.
        // v3.15.0 (#102) — nur Warmwasser: Juli wie Januar ist dort richtig, keine Heizung im Sommer
        if (!Utilities::isHeatingMeter($utility, $meter) || Utilities::isDelivery($utility)) return [];
        $minDays = (int)$this->settings->get('min_days_period', 20);
        $valueField = $this->valueField($utility);
        // pro Jahr: Juli vs. Januar
        $byYear = [];
        foreach ($monthly as $m) {
            if ((int)($m['days'] ?? 0) < $minDays) continue;
            // v3.7.0 (#37) — ein verteilter Juli oder Januar hat die Tagesrate eines
            // längeren Abstands: Zwei Ablesungen im Jahr ergäben „Juli = Januar“
            if (!empty($m['interpolated'])) continue;
            $y = (int)($m['year'] ?? 0); $mn = (int)($m['month'] ?? 0);
            if ($mn === 1)  $byYear[$y]['jan'] = (float)($m[$valueField] ?? 0);
            if ($mn === 7)  $byYear[$y]['jul'] = (float)($m[$valueField] ?? 0);
        }
        $out = [];
        foreach ($byYear as $y => $v) {
            if (!isset($v['jan'], $v['jul']) || $v['jan'] <= 0) continue;
            if (!$this->recent(sprintf('%d-07', $y))) continue;   // v3.7.0 — nur aus den letzten 24 Monaten
            $ratio = $v['jul'] / $v['jan'];
            if ($ratio > 0.30) {
                $out[] = $this->mk(
                    'r3', [$utility, $meter['id'], (string)$y],
                    'info', 'effizienz',
                    $this->i18n->t('recommendations.engine.r3.title', ['label' => $this->utilLabel($utility), 'year' => $y]),
                    $this->i18n->t('recommendations.engine.r3.detail', ['year' => $y, 'pct' => (int)round($ratio * 100)]),
                    ['utility' => $utility, 'meter_id' => $meter['id'], 'ym' => sprintf('%d-07', $y)]
                );
            }
        }
        return $out;
    }

    /**
     * R4 — ungewöhnlich hoher Monat bei Arten ohne Wetterbezug.
     *
     * v2.8.0 (Review CALC-06) — aus der Anomalie-Erkennung statt eines eigenen,
     * rohen z-Scores: Der alte Weg kannte keine Jahreszeit und keinen
     * Teilmonat (ein 14-Tage-März galt als „3,9σ") und lief für Wasser nie,
     * weil er `kwh` las, wo Wasser `m3` führt. Heizarten deckt R1 ab.
     */
    /**
     * R4 — statistische Anomalie (Arten ohne Heizmodell, etwa Strom und Wasser).
     *
     * v3.9.0 (Skeptiker, Wärmepumpe im Schaufenster):
     *   - nur, wenn derselbe Kalendermonat in einem früheren Jahr gemessen ist
     *     (`prior_same_month`). Sonst vergleicht die Erwartung mit den Nachbarmonaten, und
     *     der erste Heizmonat einer Wärmepumpe (Oktober gegen September) war „Anomalie“.
     *     Zwölf Monate Vorgeschichte sind das Mindeste, damit dieselbe Jahreszeit vorliegt.
     *   - Mitglieder einer Zählergruppe (HT/NT einer Wärmepumpe) prüft die Regel als Gruppe,
     *     eine Empfehlung je Gruppe statt je Zählwerk mit gleichem Text (`all()`).
     *   - `$named`: Hat die Art mehrere Zähler bzw. Gruppen, nennt der Titel den Namen.
     *
     * v3.10.0 — ein Elternzähler mit seinem eigenen Verbrauch (Rest, ownMonths): Bis dahin prüfte die
     * Regel ihn mit seinen Subzählern, und ein Ausschlag eines Subzählers (etwa der Wallbox) erschien
     * auch am Elternzähler. Den Subzähler prüft die Regel an ihm selbst.
     */
    private function ruleAnomaly(string $utility, array $meter, array $monthly, bool $named = false): array
    {
        // v3.15.0 (#102) — ein Gaszähler nur für Warmwasser prüft wie eine Art ohne Wetterbezug
        if (Utilities::isHeatingMeter($utility, $meter) || Utilities::isDelivery($utility)) return [];
        // PV: ein ertragreicher Monat ist kein Warnsignal
        if (Utilities::isFeedIn($utility) || Utilities::isGenerationOnly($utility)) return [];
        [$monthly, $without] = $this->ownMonths($utility, $meter, $monthly);
        $label = $this->utilLabel($utility) . ($named && (string)($meter['name'] ?? '') !== '' ? ' · ' . $meter['name'] : '');
        $out = [];
        foreach ($this->anomalies()->detect($utility, $monthly) as $a) {
            if (($a['kind'] ?? '') !== 'high') continue;
            if (!empty($a['pattern'])) continue;   // v3.9.0 (#38) — jedes Jahr derselbe Monat: ein Muster, kein Ereignis
            if (empty($a['prior_same_month'])) continue;   // v3.9.0 — dieselbe Jahreszeit muss vorliegen (s. o.)
            if (!$this->recent((string)$a['ym'])) continue;   // v3.7.0 — nur aus den letzten 24 Monaten
            $out[] = $this->mk(
                'r4', [$utility, $meter['id'], $a['ym']],
                'info', 'anomalie',
                $this->i18n->t('recommendations.engine.r4.title', ['label' => $label, 'ym' => $this->i18n->month($a['ym'])]),
                $this->i18n->t('recommendations.engine.r4.detail', ['ym' => $this->i18n->month($a['ym']), 'sigma' => $this->i18n->number(abs((float)$a['z_score']), 1)])
                    // v3.10.0 — geprüft ist der eigene Verbrauch: welche Subzähler nicht mitzählen
                    . ($without !== [] ? ' ' . $this->i18n->t('recommendations.engine.r4.rest', ['names' => implode(', ', $without)]) : ''),
                ['utility' => $utility, 'meter_id' => $meter['id'], 'ym' => $a['ym'],
                 'meter' => (string)($meter['name'] ?? ''), 'is_group' => !empty($meter['is_group'])]
                 + ($without !== [] ? ['without_submeters' => $without] : [])   // v3.10.0, additiv
            );
        }
        return $out;
    }

    /**
     * v3.10.0 — Monatszeilen mit dem eigenen Verbrauch eines Elternzählers (Rest): gemessen minus
     * seine Subzähler (ohne messende Rollen, MeterService::ROLES_OUTSIDE_TOTALS); für eine Gruppe
     * die Subzähler ihrer Mitglieder, die nicht selbst Mitglied sind. Unabhängig davon, ob ein
     * Subzähler einen eigenen Vertrag hat: Für die Anomalie zählt, was der Zähler selbst verbraucht.
     *
     * Ein Monat fällt weg, wenn ein vorhandener Subzähler (eingebaut, nicht ausgebaut) in ihm nicht
     * oder nur an einem Teil der Tage des Elternzählers gemessen ist (Einbau mitten im Monat, Lücke):
     * Sein Rest wäre um den ungemessenen Teil zu hoch. Verteilte und Tauschmonate eines Subzählers
     * übertragen ihre Kennung (AnomalyService::validMonths lässt sie aus). Ohne Subzähler unverändert.
     *
     * @param list<array<string,mixed>> $monthly
     * @return array{0: list<array<string,mixed>>, 1: list<string>} Zeilen, Namen der abgezogenen Subzähler
     */
    private function ownMonths(string $utility, array $meter, array $monthly): array
    {
        $isGroup = !empty($meter['is_group']);
        $parents = $isGroup ? array_map(fn($m) => (string)($m['id'] ?? ''), $this->meters->groupSumMembers($utility, (string)$meter['id']))
            : [(string)($meter['id'] ?? '')];
        $members = $isGroup ? array_map('strval', (array)($meter['members'] ?? [])) : [];
        $subs = array_values(array_filter($this->meters->list($utility), fn($s) => in_array((string)($s['parent_meter_id'] ?? ''), $parents, true)
            && !in_array((string)($s['id'] ?? ''), $members, true) && !in_array($s['role'] ?? null, MeterService::ROLES_OUTSIDE_TOTALS, true)));
        if ($subs === []) return [$monthly, []];
        $vf = $this->valueField($utility);
        $series = [];
        foreach ($subs as $s) {
            $rows = array_column($this->consumption->forMeter($utility, $s), null, 'ym');
            $devs = array_values((array)($s['devices'] ?? []));
            $first = $devs !== [] ? substr(min(array_map(fn($d) => (string)($d['installed_on'] ?? '9999-12'), $devs)), 0, 7) : '9999-12';
            $removed = $devs !== [] ? substr((string)($devs[count($devs) - 1]['removed_on'] ?? ''), 0, 7) : '';
            // außer Betrieb ohne Ausbau: vorhanden bis zum letzten gemessenen Monat
            if ($removed === '' && !MeterService::inService($s)) $removed = $rows !== [] ? (string)max(array_keys($rows)) : $first;
            $series[] = ['rows' => $rows, 'from' => $first, 'until' => $removed];
        }
        $out = [];
        foreach ($monthly as $row) {
            $ym = (string)($row['ym'] ?? '');
            $take = 0.0;
            foreach ($series as $s) {
                $r = $s['rows'][$ym] ?? null;
                $present = $s['from'] <= $ym && ($s['until'] === '' || $s['until'] >= $ym);
                if ($r === null && !$present) continue;   // noch nicht eingebaut oder schon ausgebaut
                if ($r === null || (int)($r['days'] ?? 0) < (int)($row['days'] ?? 0)) continue 2;   // nicht ganz gemessen: Rest unbekannt
                $take += (float)($r[$vf] ?? 0.0);
                if (!empty($r['interpolated'])) $row['interpolated'] = true;
                if (!empty($r['device_swap'])) $row['device_swap'] = true;
            }
            $row[$vf] = round((float)($row[$vf] ?? 0.0) - $take, 3);
            $out[] = $row;
        }
        return [$out, array_map(fn($s) => (string)(($s['name'] ?? '') ?: ($s['id'] ?? '')), $subs)];
    }

    /**
     * v3.9.0 (#38) — Heizgrenze anpassen: Es gibt für diesen Zähler (oder diese Gruppe
     * mit eigenem Vertrag) eine Heizgrenze, mit der das Heizmodell deutlich besser passt
     * (ConsumptionService::heatLimitSuggestion). Prognose, Saldo und Abschlag hängen am
     * Heizmodell; der Vorschlag stand bis v3.7 nur in der Analyse, beim Maintainer zu weit
     * hinten. Jetzt auch in „Zu tun“ (AgendaService, `heat_limit`) mit Vorher/Nachher und
     * der Wirkung auf Saldo und Abschlag (`evidence.effect`).
     *
     * Die ID trägt den Datenstand (vorgeschlagene Grenze, Zahl der geprüften Monate):
     * „Nicht jetzt“ blendet genau diesen Stand aus; kommt ein gemessener Monat dazu oder
     * ändert sich der Vorschlag, erscheint er wieder.
     */
    private function ruleHeatLimit(string $utility, array $meter): array
    {
        if (!Utilities::isHgtRelevant($utility) || Utilities::isDelivery($utility)) return [];
        $h = $this->consumption->heatLimitSuggestion($utility, $meter);
        if (empty($h['suggest']) || $h['best'] === null) return [];
        $best = (float)$h['best'];
        $effect = $this->consumption->heatLimitEffect($utility, $meter, $best);
        $isGroup = !empty($meter['is_group']);
        $unit = (string)(Utilities::get($utility)['consumption_unit'] ?? 'kWh');
        $deg = fn(float $v) => $this->i18n->number($v, 1);
        $pct = fn(?float $v) => $v === null ? '–' : $this->i18n->number($v * 100, 0) . ' %';
        $detail = [$this->i18n->t('recommendations.engine.heatLimit.detail', [
            'best' => $deg($best), 'current' => $deg((float)$h['current']),
            'now' => $pct($h['before']['ratio'] ?? null), 'then' => $pct($h['after']['ratio'] ?? null)])];
        $bNow = $h['before']['base_per_day'] ?? null; $bThen = $h['after']['base_per_day'] ?? null; $meas = $h['before']['measured_per_day'] ?? null;
        if ($bNow !== null && $bThen !== null && $meas !== null) {
            $detail[] = $this->i18n->t('recommendations.engine.heatLimit.baseLoad', ['best' => $deg($best), 'unit' => $unit,
                'now' => $this->i18n->number((float)$bNow, 1), 'then' => $this->i18n->number((float)$bThen, 1), 'measured' => $this->i18n->number((float)$meas, 1)]);
        }
        $detail[] = $this->i18n->t($isGroup ? 'recommendations.engine.heatLimit.scopeGroup' : 'recommendations.engine.heatLimit.scope');
        return [$this->mk(
            'r_heat_limit', [$utility, (string)$meter['id'], sprintf('%.1f', $best), (string)(int)$h['months']],
            'warning', 'modell',
            $this->i18n->t('recommendations.engine.heatLimit.title', ['best' => $deg($best)]),
            implode(' ', $detail),
            ['utility' => $utility, 'meter_id' => (string)$meter['id'], 'meter' => (string)($meter['name'] ?? ''), 'is_group' => $isGroup,
             'best' => $best, 'current' => (float)$h['current'], 'own' => (bool)$h['own'], 'default' => (float)$h['default'],
             'range' => $h['range'], 'months' => (int)$h['months'],
             'before' => $h['before'], 'after' => $h['after'], 'effect' => $effect, 'unit' => $unit]
        )];
    }

    private function anomalies(): AnomalyService
    {
        return $this->anomalyService ??= new AnomalyService(new RegressionService(), $this->settings);
    }

    private ?AnomalyService $anomalyService = null;

    private function valueField(string $utility): string
    {
        return (Utilities::get($utility)['consumption_unit'] ?? '') === 'kWh' ? 'kwh' : 'm3';
    }

    /** R5 — Tank-/Lagerbestand kritisch (Heizöl/Pellets). */
    private function ruleTankLevel(string $utility, array $meter): array
    {
        $s = $this->tankStatus($utility, $meter);
        if ($s === null) return [];
        // v3.4.0 (F1024) — Vorkommen: seit der letzten Lieferung; von Hand
        // abgehakt („nachbestellt") ruht der Hinweis bis zur nächsten
        $anchor = DeliveryService::lastDelivered($this->deliveries->list($utility, (string)$meter['id'])) ?? 'none';
        if ($this->doneFor(AgendaService::uid('tank_reorder', $utility, (string)$meter['id']), $anchor)) return [];
        $warnPct = (float)$this->settings->get('tank_warn_pct', 15);
        return [$this->mk(
            'r5', [$utility, $meter['id']],
            $s['pct'] <= ($warnPct / 2) ? 'urgent' : 'warning', 'bestand',
            $this->i18n->t('recommendations.engine.r5.title', ['label' => $this->utilLabel($utility), 'pct' => (int)round($s['pct'])]),
            $this->i18n->t('recommendations.engine.r5.detail', [
                'name'  => (string)($meter['name'] ?? $meter['id']),
                'stock' => $this->i18n->number($s['stock'], 0),
                'unit'  => $s['unit'],
                'pct'   => (int)round($s['pct']),
            ]),
            ['utility' => $utility, 'meter_id' => $meter['id'], 'anchor' => $anchor]
        )];
    }

    /** Bestand unter `tank_warn_pct`: {pct, stock, unit}, sonst null. */
    private function tankStatus(string $utility, array $meter): ?array
    {
        $warnPct = (float)$this->settings->get('tank_warn_pct', 15);
        try {
            $hist = $this->deliveries->stockLatest($utility, (string)$meter['id'], $this->consumption);   // v3.13.0 — nur der Stand
        } catch (\Throwable) {
            return null;
        }
        $cap = $hist['capacity'] ?? null;
        $days = $hist['days'] ?? [];
        if (!$cap || $cap <= 0 || empty($days)) return null;
        $last = end($days);
        $stock = (float)($last['stock'] ?? 0);
        $pct = $stock / $cap * 100;
        return $pct <= $warnPct ? ['pct' => $pct, 'stock' => $stock, 'unit' => (string)($hist['capacity_unit'] ?? '')] : null;
    }

    /** R6 — Vertragsende naht. */
    private function ruleContractEnd(string $utility, array $meter): array
    {
        try {
            $status = $this->consumption->contractStatus($utility, $meter, $this->today);   // v3.9.0 (V1) — derselbe Stichtag
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        // v3.1.0 (H5, MKT-24) — angekündigte Preiserhöhung: Sonderkündigungsrecht
        // prüfen (§ 41 Abs. 5 EnWG; nur Deutschland, nur wenn sie noch kommt)
        // v3.11.0 (F1035, Paket vertrag, B1/B3/B4) — nur mit Sonderkündigungsrecht (`termination`: Strom und
        // Gas, keine reine Steueränderung; nicht Fernwärme). Läuft die Rechte-Prüfung A3, ersetzt ihr Befund
        // (Kategorie `recht`, Termin, Norm nach Versorgungsart, Brief) diese Empfehlung.
        $byRights = $this->rights !== null && $this->rights->enabled() && in_array('special_termination', $this->rights->registered(), true);
        // v3.15.0 (N1027) — nur in einem Land mit Rechte-Regeln (Länderkern)
        if (Registry::for((string)$this->settings->get('country', 'DE'))->has('rights') && !$byRights) {
            $today = $this->today ?? date('Y-m-d');   // v3.15.0 (zr2) — derselbe Stichtag wie der Vertragsstatus darüber
            foreach ($status['contracts'] ?? [] as $c) {
                $from = $c['price_increase']['from'] ?? null;
                if (empty($c['price_increase']['termination'])) continue;
                if (!is_string($from) || $from < $today || (empty($c['is_current']) && empty($c['is_future']))) continue;
                $cid = (string)($c['contract_id'] ?? $c['id'] ?? '');
                // v3.4.0 (F1024) — mit lückenlosem Folgevertrag oder von Hand
                // abgehakt ist die Frage „Sonderkündigung?" beantwortet
                if (self::gapless($c) || $this->doneFor(AgendaService::uid('price_increase', $cid, $from), ActivityService::contractAnchor($c))) continue;
                $out[] = $this->mk(
                    'r_price_increase', [$utility, $meter['id'], $cid, $from],
                    'warning', 'vertrag',
                    $this->i18n->t('recommendations.engine.rPriceIncrease.title', ['label' => $this->utilLabel($utility), 'date' => $this->i18n->date($from)]),
                    $this->i18n->t('recommendations.engine.rPriceIncrease.detail', [
                        'provider' => (string)($c['provider'] ?? $c['tariff_name'] ?? '—'), 'date' => $this->i18n->date($from),
                    ]),
                    ['utility' => $utility, 'meter_id' => $meter['id'], 'contract_id' => $cid, 'from' => $from, 'deadline' => $from]
                );
            }
        }
        foreach ($status['contracts'] ?? [] as $c) {
            if (!($c['should_remind'] ?? false)) continue;
            // v2.9.0 (Review CALC-11) — mit gepflegter Frist zählt der
            // Kündigungsstichtag; bisher kam die Erinnerung zum Vertragsende,
            // oft nach Ablauf der Frist
            $byCancel = ($c['remind_basis'] ?? null) === 'cancel_by';
            $days = $byCancel ? ($c['days_to_cancel'] ?? null) : ($c['days_until_end'] ?? null);
            if ($days === null || $days < 0) continue;
            $cid = (string)($c['contract_id'] ?? $c['id'] ?? '');
            // v3.4.0 (F1024) — von Hand abgehakt (gekündigt bzw. erledigt): ruht bis zum nächsten Vertragsende
            if ($this->doneFor(AgendaService::uid($byCancel ? 'cancel_by' : 'term_end', $cid), ActivityService::contractAnchor($c))) continue;
            $provider = (string)($c['provider'] ?? $c['tariff_name'] ?? '—');
            // v3.4.0 (F1025, Mangel 6) — Wasser lässt sich nicht wechseln: kein
            // „Tarifvergleich starten und ggf. wechseln“
            $switch = Utilities::isSwitchable($utility) ? '' : 'NoSwitch';
            // v3.13.0 — das Ende, zu dem gekündigt wird (`cancel_end`): in der Verlängerung nach § 32 AVBFernwärmeV deren
            // Ende, nicht das ursprüngliche
            $endsOn = (string)($c['cancel_end'] ?? $c['end'] ?? '');
            $detail = $byCancel
                ? $this->i18n->t('recommendations.engine.r6.detailCancel' . $switch, [
                    'provider' => $provider,
                    'date'     => $this->i18n->date((string)$c['cancel_by']),
                    'end'      => $this->i18n->date($endsOn),
                ])
                : $this->i18n->tp('recommendations.engine.r6.detail' . $switch, (int)$days, ['provider' => $provider, 'days' => $days]);
            // v3.4.0 (F1024) — Folgevertrag mit Lücke: die Erinnerung bleibt, der Text nennt die Lücke
            $succ = $c['successor'] ?? null;
            // v3.11.0 (Skeptiker N10) — verlängert sich der Vertrag ohne Kündigung, füllt das die Lücke: kein „… ohne
            // Vertrag“, sondern der Folgevertrag und dass dieser Vertrag bis dahin weiterläuft
            if (is_array($succ) && (int)$succ['gap_days'] > 0 && !empty($succ['gap_covered'])) {
                $detail .= ' ' . $this->i18n->t('recommendations.engine.r6.gapCovered', [
                    'provider' => (string)($succ['provider'] ?: '—'), 'date' => $this->i18n->date((string)$succ['start']),
                ]);
            } elseif (is_array($succ) && (int)$succ['gap_days'] > 0) {
                $detail .= ' ' . $this->i18n->tp('recommendations.engine.r6.gap', (int)$succ['gap_days'], [
                    'provider' => (string)($succ['provider'] ?: '—'), 'date' => $this->i18n->date((string)$succ['start']),
                ]);
            }
            $out[] = $this->mk(
                'r6', [$utility, $meter['id'], $cid],
                $days <= 14 ? 'urgent' : 'warning', 'vertrag',
                $byCancel
                    ? $this->i18n->tp('recommendations.engine.r6.titleCancel', (int)$days, ['label' => $this->utilLabel($utility), 'days' => $days, 'date' => $this->i18n->date((string)$c['cancel_by'])])
                    : $this->i18n->tp('recommendations.engine.r6.title', (int)$days, ['label' => $this->utilLabel($utility), 'days' => $days]),
                $detail,
                // v3.4.0 (F1024) — additiv: Vertrag und Frist (Ausblenden hält mindestens bis dahin)
                ['utility' => $utility, 'meter_id' => $meter['id'], 'contract_id' => $cid,
                 'deadline' => (string)($byCancel ? $c['cancel_by'] : ($c['end'] ?? ''))]
            );
        }
        return $out;
    }

    /**
     * v3.11.0 (D, GitHub #54) — Verträge widersprechen sich (ContractService::conflicts) und, im
     * Abrechnungsjahr, Abschläge ein Vielfaches der Kosten. Kategorie `vertrag`, damit „Zu tun“
     * (Agenda-Art `contract_conflict`); gerechnet wird unverändert (Entscheidung 11a), die App fragt
     * nur. `evidence.rule` = `r_contract_conflict` (keine Logik an der ID), `evidence.kind` die Art.
     * Gilt in jedem Land (Datenplausibilität, kein Rechtsbefund).
     */
    private function ruleContractConflicts(string $utility): array
    {
        if ($this->conflictContracts === null || !Utilities::hasContracts($utility)) return [];
        $byId = [];
        foreach ($this->conflictContracts->list($utility) as $c) $byId[(string)($c['id'] ?? '')] = $c;
        $label = $this->utilLabel($utility);
        $href = '#/utility/' . rawurlencode($utility) . '/contracts';
        $k = 'recommendations.engine.rContractConflict.';
        $out = [];
        $byContract = [];   // v3.11.0 (Skeptiker N13) — Vertrag → Index seines ersten Widerspruchs in $out
        foreach ($this->conflictContracts->conflictsFor($utility) as $r) {
            // derselbe Text wie an der Vertragskarte (ContractService::conflictText)
            ['title' => $title, 'detail' => $detail] = $this->conflictContracts->conflictText($utility, $r, $byId);
            foreach ([(string)$r['contract_id'], (string)($r['other_id'] ?? '')] as $cid) if ($cid !== '') $byContract[$cid] ??= count($out);
            $out[] = $this->mk('r_contract_conflict', [$utility, $r['kind'], $r['contract_id'], (string)($r['other_id'] ?? '')],
                'warning', 'vertrag', $title, $detail,
                ['rule' => 'r_contract_conflict', 'kind' => $r['kind'], 'utility' => $utility,
                 'meter_id' => $r['meter_group_id'] ?? $r['meter_id'], 'contract_id' => $r['contract_id'], 'other_id' => $r['other_id'],
                 'from' => $r['from'] ?? null, 'until' => $r['until'] ?? null, 'fix_end' => $r['fix_end'] ?? null, 'href' => $href]);
        }
        // Abschläge ein Vielfaches der Kosten (BillingPeriodService::advanceVsCost), die letzten RECENT_MONTHS
        if ($this->conflictPeriods !== null && Utilities::supportsBillCheck($utility)) {
            $today = $this->today ?? date('Y-m-d');
            $since = date('Y-m-d', (int)strtotime("$today -" . self::RECENT_MONTHS . ' months'));
            $targets = $this->consumption->contractTargets($utility);
            $groups = array_flip(array_map(fn($t) => (string)$t['id'], array_filter($targets, fn($t) => !empty($t['is_group']))));
            foreach ($targets as $t) {
                // ein Mitglied einer Gruppe mit Gruppenvertrag zählt in der Gruppe
                if (empty($t['is_group']) && (isset($groups[(string)($t['meter_group_id'] ?? '')]) || ($t['capture'] ?? null) === 'period')) continue;
                try {
                    // nur die jüngste abgeschlossene Periode, wenn sie in den letzten RECENT_MONTHS endet (die Agenda fragt bei jeder Anfrage)
                    $periods = $this->conflictPeriods->closedPeriods($utility, $t, $since, $today);
                } catch (\Throwable) {
                    continue;
                }
                foreach ($periods as $p) {
                    $f = $p['advance_vs_cost'] ?? null;
                    if ($f === null) continue;
                    $cid = isset($f['contract_id']) ? (string)$f['contract_id'] : null;
                    $pp = ['from' => $this->i18n->date((string)$p['from']), 'until' => $this->i18n->date((string)$p['until']),
                           'advances' => $this->i18n->money((float)$p['advances']), 'cost' => $this->i18n->money((float)$p['cost']),
                           'factor' => $this->i18n->number((float)$f['factor'], 1)];
                    // v3.11.0 (Skeptiker N13) — derselbe Vertrag widerspricht einem anderen: ein Eintrag in „Zu tun“
                    // für eine Ursache; der Faktor steht im Widerspruch mit, statt eines zweiten Eintrags
                    if ($cid !== null && isset($byContract[$cid])) {
                        $i = $byContract[$cid];
                        $out[$i]['detail'] .= ' ' . $this->i18n->t($k . 'advanceAlso', $pp);
                        $out[$i]['evidence']['advance_vs_cost'] = ['from' => (string)$p['from'], 'until' => (string)$p['until'], 'factor' => (float)$f['factor']];
                        continue;
                    }
                    $name = $cid !== null && isset($byId[$cid])
                        ? (implode(' · ', array_filter([(string)($byId[$cid]['provider'] ?? ''), (string)($byId[$cid]['tariff_name'] ?? '')], fn($s) => $s !== '')) ?: null) : null;
                    $out[] = $this->mk('r_contract_conflict', [$utility, 'advance_vs_cost', (string)$t['id'], (string)$p['from']],
                        'info', 'vertrag',
                        $this->i18n->t($k . 'advanceTitle', ['label' => $label, 'factor' => $pp['factor']]),
                        // v3.11.0 (Skeptiker N13) — mit dem Vertrag, der die Periode abrechnet
                        $this->i18n->t($k . ($name !== null ? 'advanceOf' : 'advance'), $pp + ['contract' => (string)$name]),
                        ['rule' => 'r_contract_conflict', 'kind' => 'advance_vs_cost', 'utility' => $utility, 'meter_id' => (string)$t['id'],
                         'is_group' => !empty($t['is_group']), 'contract_id' => null, 'other_id' => null, 'billed_by' => $cid,
                         'from' => (string)$p['from'], 'until' => (string)$p['until'], 'factor' => (float)$f['factor'],
                         'href' => '#/utility/' . rawurlencode($utility) . (empty($t['is_group']) ? '?meter=' . rawurlencode((string)$t['id']) : '')]);
                }
            }
        }
        return $out;
    }

    /**
     * v3.11.0 (F1035) — Befunde „Deine Rechte als Kunde“ als Empfehlung der Kategorie
     * `recht`: nur im Fenster (`todo`, Grundsatz 5) und nicht von Hand erledigt (Vorkommen
     * am Anlass `date`, wie AgendaService). ID = ID des Befunds, damit Ausblenden und
     * „Zu tun“ (Agenda-Art `rights`) dieselbe Empfehlung meinen; `evidence.deadline` hält
     * das Ausblenden mindestens bis zur Frist. Die Fußzeile steht in `evidence.footer`,
     * die Normen mit Quelle in `evidence.norms`.
     */
    private function ruleRights(): array
    {
        if ($this->rights === null) return [];
        $out = [];
        foreach ($this->rights->findings($this->today ?? date('Y-m-d')) as $f) {
            if (!$f['todo'] || $this->doneFor((string)$f['id'], (string)$f['date'])) continue;
            $out[] = [
                'id'       => $f['id'],
                'severity' => $f['severity'],
                'category' => 'recht',
                'title'    => $f['title'],
                'detail'   => $f['text'],
                'evidence' => array_intersect_key($f, array_flip(RightsService::REF_FIELDS)) + [
                    'check' => $f['check'], 'finding_id' => $f['id'], 'date' => $f['date'], 'deadline' => $f['deadline'],
                    'amount_eur' => $f['amount_eur'], 'letter' => $f['letter'], 'norms' => $f['norms'], 'footer' => $f['footer'],
                    'help' => $f['help'], 'href' => $f['href'],
                ],
            ];
        }
        return $out;
    }

    /** R7 — Effizienzklassen-Hinweis, PRO Heizquelle (v1.4.0). */
    private function ruleEfficiencyClass(): array
    {
        $eff = $this->benchmark->efficiency(null, $this->today);   // v3.15.0 (zr2) — Bezugsjahr und Regel am Stichtag
        $perSource = $eff['per_source'] ?? [];
        if (empty($perSource)) return [];

        $weak = ['E', 'F', 'G', 'H'];
        $out = [];
        foreach ($perSource as $s) {
            $class = $s['class'] ?? null;
            $kwhM2 = $s['kwh_per_m2'] ?? null;
            if ($class === null || $kwhM2 === null) continue;
            if (!in_array($class, $weak, true)) continue;
            // v3.9.0 (Skeptiker N6) — ohne eingetragene Wohnfläche rechnet die Klasse mit dem Default
            // (BenchmarkService::efficiency, `area_assumed`); die Empfehlung sagt es wie die Effizienzkarte
            $assumed = !empty($eff['area_assumed']);
            $detail = $this->i18n->t('recommendations.engine.r7.detail', [
                'year'  => $eff['year'],
                'label' => $this->utilLabel((string)$s['utility']),
                'class' => $class,
                'kwh'   => $this->i18n->number((float)$kwhM2, 0),
            ]);
            if ($assumed) {
                $detail .= ' ' . $this->i18n->t('recommendations.engine.r7.areaAssumed', ['area' => $this->i18n->number((float)$eff['wohnflaeche_m2'], 0)]);
            }
            $out[] = $this->mk(
                'r7', ['efficiency', (string)$s['utility'], (string)$eff['year']],
                ($class === 'H' || $class === 'G') ? 'warning' : 'info', 'effizienz',
                $this->i18n->t('recommendations.engine.r7.title', ['label' => $this->utilLabel((string)$s['utility']), 'class' => $class, 'kwh' => $this->i18n->number((float)$kwhM2, 0)]),
                $detail,
                ['utility' => (string)$s['utility'], 'meter_id' => null, 'area_assumed' => $assumed,
                 'area_m2' => (float)$eff['wohnflaeche_m2']]
            );
        }
        return $out;
    }

    // ─── Helfer ──────────────────────────────────────────────────────────

    /** v3.4.0 (F1024) — Vertragszeile mit lückenlosem Folgevertrag? */
    private static function gapless(array $statusRow): bool
    {
        $s = $statusRow['successor'] ?? null;
        return is_array($s) && (int)($s['gap_days'] ?? 1) === 0;
    }

    /**
     * v2.7.0 — Vorzeichenbehaftete Zahl in der Schreibweise von Sprache und
     * Land („+3,5" / „+3.5"). Vorher sprintf('%+.1f') — immer mit Punkt.
     */
    private function signed(float $v, int $decimals): string
    {
        return ($v < 0 ? '-' : '+') . $this->i18n->number(abs($v), $decimals);
    }

    /**
     * Stabile ID einer Empfehlung (Regel + Kontext). v3.1.0 — öffentlich für die
     * Agenda, die so erkennt, ob eine Vertragserinnerung ausgeblendet ist.
     *
     * @param list<string> $ctx
     */
    public static function ruleId(string $rule, array $ctx): string
    {
        return $rule . '_' . substr(md5($rule . '|' . implode('|', $ctx)), 0, 12);
    }

    private function mk(string $rule, array $ctx, string $severity, string $category, string $title, string $detail, array $evidence): array
    {
        $id = self::ruleId($rule, $ctx);
        return [
            'id'       => $id,
            'severity' => $severity,
            'category' => $category,
            'title'    => $title,
            'detail'   => $detail,
            'evidence' => $evidence,
        ];
    }

    /**
     * @param bool $usable v3.13.0 — nur Einträge mit einem Tag (die Sicht der Rechnung). Ein gespeichertes „bis abc“
     *        verglich sich bisher als Text größer als jedes Datum: Die Empfehlung blieb für immer ausgeblendet. Geschrieben
     *        wird die Datei, wie sie ist ($usable = false).
     */
    private function dismissedMap(bool $usable = true): array
    {
        $m = $this->store->read('recommendations_dismissed.json', []);
        if (!is_array($m)) return [];
        return $usable ? array_filter($m, fn($until) => is_string($until) && Dates::isIsoDate($until)) : $m;
    }

    private function activeUtilities(): array
    {
        return $this->settings->activeUtilities();   // v3.14.0 (O1) — eine Regel (SettingsService)
    }
}
