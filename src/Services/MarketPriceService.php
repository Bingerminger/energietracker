<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Country\De\DeData;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\LocalizedException;
use Energietracker\Support\Outbound;

/**
 * v3.1.0 (Paket H6, B7/MKT-12) — Großhandelspreise Strom (Day-Ahead DE-LU)
 * als Monatsmittel, Grundlage des Dynamik-Checks.
 *
 * Topf `market_prices.json`: {source smard|csv, area 'DE-LU', unit 'ct/kWh',
 * months {JJJJ-MM: {avg_ct}}, imported_at}. Gefüllt per Datei (SMARD-Download,
 * Stunden- oder Viertelstundenwerte, oder `JJJJ-MM;€/MWh`) oder auf
 * ausdrücklichen Knopfdruck von SMARD (Filter 4169, Monatswerte). Keine
 * Abfrage im Hintergrund. Namensnennung: „Bundesnetzagentur | SMARD.de"
 * (CC BY 4.0).
 *
 * Ein dynamischer Schattenvertrag (`price_model: 'dynamic'`) wird für Vergleich
 * und Wechsel in Monatspreise übersetzt ({@see expand()}): je Monat Spotmittel
 * × (1 + USt) + Aufschlag, dazu ein Grundpreis. Lastprofile (BDEW H25) sind
 * nicht dabei — sie sind ohne Lizenz veröffentlicht; gerechnet wird mit dem
 * Monatsmittel, also als verteile sich der Verbrauch gleichmäßig über den Tag.
 *
 * v3.15.0 (b4c, #88) — Ausweichquelle Energy-Charts (Fraunhofer ISE, nur Gebotszone DE-LU, CC BY 4.0, Daten von
 * Bundesnetzagentur | SMARD.de): SMARD bleibt die erste Quelle. Antwortet SMARD nicht (Fehler, 429, Pause nach 429) oder
 * bleiben vergangene Tage bzw. Monate leer, fragt derselbe Knopfdruck Energy-Charts, in einer Anfrage, und füllt nur die
 * Lücken. Dieselben Daten wie SMARD: Schutz gegen einen Ausfall des Abrufs, keine zweite Messung. Herkunft je Monat
 * (`months[JJJJ-MM].source`) und je Tag (Index der Viertelstundenreihe, `source_days`), nur wenn gesetzt. Nach 429 fragt die
 * App die Quelle bis `retry_at` nicht (`Retry-After`, gespeichert in `market_prices.json`). `ET_MARKET_PRICES=off` sperrt
 * jeden Abruf (wie `ET_WEATHER`). In der Anfrage stehen nur Zeitraum und Zone, keine Daten des Haushalts.
 */
final class MarketPriceService
{
    /** v3.15.0 (b4c, #88) — Umgebungsvariable der festen Sperre: jeder Abruf von Börsenpreisen, SMARD und Energy-Charts. */
    public const ENV = 'ET_MARKET_PRICES';
    /** v3.15.0 (b4c) — Fehlercodes: Abruf gesperrt bzw. die Quelle bittet nach 429 um eine Pause bis {time}. */
    public const OFF = 'errors.marketPrices.off';
    public const RATE_LIMITED = 'errors.marketPrices.rateLimited';
    /** v3.15.0 (b4c) — Namen der Quellen in der Ablage */
    public const SOURCE_SMARD = 'smard';
    public const SOURCE_ENERGY_CHARTS = 'energy_charts';
    /**
     * v3.15.0 (b4c) — Monatsmittel aus der Ausweichquelle nur für die letzten 24 vollen Monate (eine Anfrage; Energy-Charts
     * erlaubt 2 je Minute). Die Karte braucht zwölf, „Wechsel prüfen“ nimmt für künftige Monate das jüngste Jahr.
     */
    public const FALLBACK_MONTHS = 24;
    private const ENERGY_CHARTS = 'https://api.energy-charts.info/price?bzn=' . DeData::MARKET_PRICES[0]['value']['energy_charts_bzn'];
    /** Neutral: keine Angaben zum Haushalt, keine Kontaktadresse. */
    private const USER_AGENT = 'Energietracker (PHP)';
    private const ATTRIBUTION = 'Bundesnetzagentur | SMARD.de (CC BY 4.0)';
    private const ATTRIBUTION_BOTH = 'Bundesnetzagentur | SMARD.de (CC BY 4.0); Lücken aus Energy-Charts.info (Fraunhofer ISE), dieselben Daten';

    /** Erstes Jahr, aus dem ein Börsenpreis für DE/LU vorliegen kann (Gebotszone seit 01.10.2018, SMARD seit 2015). */
    private const FIRST_YEAR = 2015;

    public const FILE = 'market_prices.json';
    /**
     * v3.15.0 (N1027) — Gebotszone und Abruf aus dem Länderkern (De\DeData::MARKET_PRICES: Zone DE-LU, SMARD-Filter 4169,
     * Region DE). Gilt bis F1041/F1042 in jedem Land (Inventar der Vorklärung P2, Nr. 41).
     */
    public const AREA = DeData::MARKET_PRICES[0]['value']['area'];
    private const SMARD = 'https://www.smard.de/app/chart_data/' . DeData::MARKET_PRICES[0]['value']['smard_filter'] . '/'
        . DeData::MARKET_PRICES[0]['value']['smard_region'] . '/';
    private const SMARD_SERIES = DeData::MARKET_PRICES[0]['value']['smard_filter'] . '_' . DeData::MARKET_PRICES[0]['value']['smard_region'];
    /**
     * Umsatzsteuer auf den Börsenpreis, wenn das dynamische Angebot keinen
     * Satz nennt (Regelsatz, § 12 Abs. 1 UStG). v3.6.0 — auch für die Hebel
     * der Flexibilität (FlexibilityInsightService).
     * v3.15.0 (N1027) — Alias auf den Regelsatz im Länderkern (De\DeData::VAT_STANDARD_PCT); gilt bis F1042 in jedem Land.
     */
    public const DEFAULT_VAT_PCT = DeData::VAT_STANDARD_PCT[0]['value'];

    /**
     * v3.7.0 — der eine Umsatzsteuersatz für Strom (SSOT): der Satz eines
     * dynamischen Angebots (`dynamic.vat_pct`, so rechnet auch Wechsel prüfen),
     * sonst DEFAULT_VAT_PCT. Für die Börsen-Hebel der Flexibilität und für
     * Modul-3-Beträge, die am Vertrag netto stehen.
     *
     * @param list<array<string,mixed>> $contracts Stromverträge (auch Angebote)
     */
    public static function vatPctOf(array $contracts): float
    {
        foreach ($contracts as $c) {
            if (($c['price_model'] ?? null) === 'dynamic' && is_numeric($c['dynamic']['vat_pct'] ?? null)) return (float)$c['dynamic']['vat_pct'];
        }
        return self::DEFAULT_VAT_PCT;
    }

    /**
     * @param (\Closure(string):(string|array|null))|null $fetch Abruf einer URL (Tests): Text, null (keine Antwort) oder
     *        v3.15.0 {http_code, body?, headers?} (etwa 429 mit `Retry-After`)
     * @param (\Closure():int)|null $clock v3.15.0 (b4c) — nur für Tests: die Uhr (Lücken, Fenster, `retry_at`)
     */
    public function __construct(
        private JsonStore $store,
        private I18nService $i18n,
        private ?\Closure $fetch = null,
        private ?IntervalService $intervals = null,   // v3.3.0 (F1021)
        private ?\Closure $clock = null,
    ) {}

    /** v3.15.0 (b4c) — Sperrt ET_MARKET_PRICES jeden Abruf? Dieselben Werte wie ET_WEATHER. Die eine Stelle, die die Variable liest. */
    public static function off(): bool
    {
        return in_array(strtolower(trim((string)getenv(self::ENV))), WeatherService::ENV_OFF, true);
    }

    private function now(): int
    {
        return $this->clock !== null ? (int)($this->clock)() : time();
    }

    /**
     * v3.3.0 (F1021) — Börsenpreise je Viertelstunde eines Jahres von SMARD
     * (Day-Ahead DE-LU, €/MWh → ct/kWh). SMARD liefert Wochenpakete; vor dem
     * 1. Oktober 2025 (Stundenprodukte) steht derselbe Wert in allen vier
     * Viertelstunden einer Stunde. Nur auf Knopfdruck; nichts geht hinaus.
     *
     * v3.5.1 — optional nur ein Monat (`$month` 1–12): Die Oberfläche lädt ein
     * Jahr Monat für Monat und zeigt den Fortschritt; ohne Monat wie bisher das
     * ganze Jahr in einer Anfrage (rund 53 Wochenpakete).
     *
     * @return array{year:int, slots:int, from:?string, to:?string}
     */
    public function syncSmardIntervals(int $year, ?int $month = null): array
    {
        if ($this->intervals === null) throw new LocalizedException(self::QH_FAILED, [], 'no interval store');
        if (self::off()) throw new LocalizedException(self::OFF, [], 'market prices off');   // v3.15.0 (b4c)
        return $this->fetchQuarterHours($year, $month);
    }

    /** Fehlercode des Viertelstundenabrufs (v3.3.0) — der Monatsabruf behält `syncFailed`. */
    public const QH_FAILED = 'errors.marketPrices.syncQuarterHoursFailed';

    /**
     * Viertelstundenpreise eines Jahres oder Monats: SMARD, dann für vergangene Tage, an denen danach noch ein Platz leer wäre,
     * Energy-Charts in einer Anfrage (v3.15.0, b4c). Erst abrufen, dann sperren und schreiben (App::LOCK_LATE): SMARD ersetzt,
     * Energy-Charts füllt nur Lücken. Ohne neue Werte: kein Fehler, wenn kein vergangener Tag fehlt; sonst die Pause nach 429
     * oder QH_FAILED. Additiv im Ergebnis, nur wenn gesetzt: `energy_charts_slots`, `retry_at` (Lücken bleiben bis dahin).
     *
     * @return array{year:int, slots:int, from:?string, to:?string}
     */
    private function fetchQuarterHours(int $year, ?int $month): array
    {
        if ($month === null) {
            $start = $this->intervals->yearStart($year);
            $end = $this->intervals->yearStart($year + 1);
        } else {
            // Monatsgrenzen in der Zeitzone der Installation (wie yearStart)
            $first = new \DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month), $this->intervals->tz());
            $start = $first->getTimestamp();
            $end = $first->modify('+1 month')->getTimestamp();
        }
        $limits = [];
        $smard = [];
        if ($this->retryAt(self::SOURCE_SMARD) === null) {
            try { $smard = $this->smardQuarterHours($start, $end); }
            catch (LocalizedException $e) { $this->noteFailure($e, self::SOURCE_SMARD, $limits); }
        }
        [$gaps, $pastDays] = $this->missingDays($year, $start, $end, $smard);
        $ec = []; $ecPause = null;
        if ($gaps !== []) {
            $ecPause = $this->retryAt(self::SOURCE_ENERGY_CHARTS);
            if ($ecPause === null) {
                try {
                    $got = $this->energyChartsSlots($gaps[0][0], $gaps[count($gaps) - 1][1]);
                    foreach ($gaps as [$a, $b]) for ($t = $a; $t < $b; $t += IntervalService::STEP) if (isset($got[$t])) $ec[$t] = $got[$t];
                } catch (LocalizedException $e) {
                    $this->noteFailure($e, self::SOURCE_ENERGY_CHARTS, $limits);
                    $ecPause = $limits[self::SOURCE_ENERGY_CHARTS] ?? null;
                }
            }
        }
        if ($smard === [] && $ec === []) {
            $this->saveLimits($limits);
            if ($gaps === [] && $pastDays > 0) return ['year' => $year, 'slots' => 0, 'from' => null, 'to' => null];
            if ($ecPause !== null) throw $this->rateLimited(self::SOURCE_ENERGY_CHARTS, $ecPause);
            throw new LocalizedException(self::QH_FAILED, [], 'smard and energy-charts quarterhour empty');
        }
        $r = $smard !== [] ? $this->intervals->mergePrices($smard, self::SOURCE_SMARD) : ['slots' => 0];
        $f = $ec !== [] ? $this->intervals->fillPrices($ec, self::SOURCE_ENERGY_CHARTS) : ['slots' => 0];
        $this->saveLimits($limits);
        $all = $smard + $ec;
        ksort($all);
        $iso = fn(int $t) => (new \DateTimeImmutable('@' . $t))->setTimezone($this->intervals->tz())->format('Y-m-d');
        return ['year' => $year, 'slots' => $r['slots'] + $f['slots'], 'from' => $iso((int)array_key_first($all)), 'to' => $iso((int)array_key_last($all))]
            + ($f['slots'] > 0 ? ['energy_charts_slots' => $f['slots']] : [])
            + ($ecPause !== null ? ['retry_at' => $ecPause] : []);
    }

    /**
     * SMARD je Viertelstunde (Wochenpakete) im Zeitraum [start, end), ct/kWh. Leer, wenn SMARD nichts liefert.
     *
     * @return array<int,float>
     */
    private function smardQuarterHours(int $start, int $end): array
    {
        $index = json_decode($this->fetchFrom(self::SMARD . 'index_quarterhour.json', self::SOURCE_SMARD), true);
        $stamps = is_array($index['timestamps'] ?? null) ? $index['timestamps'] : [];
        // ein Wochenpaket beginnt bis zu sieben Tage vor dem Zeitraum
        $from = ($start - 7 * 86400) * 1000;
        $to = $end * 1000;
        $slots = [];
        foreach ($stamps as $ts) {
            if (!is_numeric($ts) || $ts < $from || $ts >= $to) continue;
            $chunk = json_decode($this->fetchFrom(self::SMARD . self::SMARD_SERIES . '_quarterhour_' . (int)$ts . '.json', self::SOURCE_SMARD), true);
            foreach ((array)($chunk['series'] ?? []) as $pt) {
                if (!is_array($pt) || !is_numeric($pt[0] ?? null) || !is_numeric($pt[1] ?? null)) continue;
                $t = intdiv((int)$pt[0], 1000);
                if ($t < $start || $t * 1000 >= $to) continue;
                $slots[$t] = round((float)$pt[1] / 10, 4);
            }
        }
        ksort($slots);
        return $slots;
    }

    /**
     * v3.15.0 (b4c) — Lücken nach SMARD: die vergangenen Tage (vor heute, Ortszeit der Installation) im Zeitraum, an denen weder
     * gespeichert noch von SMARD ein Platz einen Preis hätte. Der laufende und künftige Tage zählen nie (sonst fragte jeder Klick).
     *
     * @param array<int,float> $smard
     * @return array{0: list<array{0:int,1:int}>, 1: int} Tage als [Beginn, Ende) und die Zahl der vergangenen Tage im Zeitraum
     */
    private function missingDays(int $year, int $start, int $end, array $smard): array
    {
        $values = $this->intervals->prices($year) ?? [];
        $ys = $this->intervals->yearStart($year);
        $tz = $this->intervals->tz();
        $today = (new \DateTimeImmutable('@' . $this->now()))->setTimezone($tz)->setTime(0, 0)->getTimestamp();
        $stop = min($end, $today);
        $gaps = []; $past = 0;
        for ($d = $start; $d < $stop; $d = $next) {
            $next = (new \DateTimeImmutable('@' . $d))->setTimezone($tz)->modify('+1 day')->getTimestamp();
            $past++;
            for ($t = $d; $t < $next; $t += IntervalService::STEP) {
                if (isset($smard[$t]) || ($values[intdiv($t - $ys, IntervalService::STEP)] ?? null) !== null) continue;
                $gaps[] = [$d, $next];
                break;
            }
        }
        return [$gaps, $past];
    }

    /**
     * v3.15.0 (b4c) — Energy-Charts `/price` (Gebotszone DE-LU) für [from, to), ct/kWh je Viertelstunde. Ein Stundenwert (bis
     * 30.09.2025) gilt für alle vier Viertelstunden, wie in der SMARD-Reihe. Nur mit freier Lizenz im Feld `license_info` (für
     * DE-LU CC BY 4.0) und in €/MWh; sonst `syncFailed`.
     *
     * @return array<int,float>
     */
    private function energyChartsSlots(int $from, int $to): array
    {
        $j = json_decode($this->fetchFrom(self::ENERGY_CHARTS . '&start=' . $from . '&end=' . $to, self::SOURCE_ENERGY_CHARTS), true);
        $ts = is_array($j) && is_array($j['unix_seconds'] ?? null) ? array_values($j['unix_seconds']) : null;
        $p = is_array($j) && is_array($j['price'] ?? null) ? array_values($j['price']) : null;
        if ($ts === null || $p === null || count($ts) !== count($p)) throw new LocalizedException('errors.marketPrices.syncFailed', [], 'energy-charts format');
        if (!preg_match('/CC[\s-]*BY[\s-]*4\.0/i', (string)($j['license_info'] ?? ''))) throw new LocalizedException('errors.marketPrices.syncFailed', [], 'energy-charts license');
        if (stripos((string)($j['unit'] ?? ''), 'MWh') === false) throw new LocalizedException('errors.marketPrices.syncFailed', [], 'energy-charts unit');
        $step = IntervalService::STEP;
        $slots = []; $prev = $step; $n = count($ts);
        for ($i = 0; $i < $n; $i++) {
            if (!is_numeric($ts[$i])) continue;
            $t = (int)$ts[$i];
            $len = $i + 1 < $n && is_numeric($ts[$i + 1]) ? (int)$ts[$i + 1] - $t : $prev;
            if ($len <= 0) continue;
            $len = $len >= 3600 ? 3600 : $step;   // Stunde oder Viertelstunde; eine Lücke in der Reihe streckt keinen Wert
            $prev = $len;
            if (!is_numeric($p[$i]) || $t < $from || $t >= $to) continue;   // null: noch nicht veröffentlicht
            $ct = round((float)$p[$i] / 10, 4);
            for ($k = 0; $k < $len; $k += $step) $slots[intdiv($t + $k, $step) * $step] = $ct;
        }
        return $slots;
    }

    /**
     * v3.15.0 (b4c) — Monatsmittel (ct/kWh, Monate deutscher Zeit wie bei SMARD) aus Energy-Charts für die Monate `$firstYm` bis
     * `$lastYm`, eine Anfrage. Nur Monate mit Preisen für mindestens FlexibilityService::MIN_COVERAGE ihrer Viertelstunden.
     *
     * @return array<string,array{avg_ct:float}>
     */
    private function energyChartsMonths(string $firstYm, string $lastYm): array
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $bounds = [];
        for ($m = new \DateTimeImmutable("$firstYm-01 00:00:00", $tz); $m->format('Y-m') <= $lastYm; $m = $m->modify('+1 month')) {
            $bounds[$m->format('Y-m')] = [$m->getTimestamp(), $m->modify('+1 month')->getTimestamp()];
        }
        if ($bounds === []) return [];
        $slots = $this->energyChartsSlots(reset($bounds)[0], end($bounds)[1]);
        $out = [];
        foreach ($bounds as $ym => [$a, $b]) {
            $sum = 0.0; $n = 0;
            for ($t = $a; $t < $b; $t += IntervalService::STEP) if (isset($slots[$t])) { $sum += $slots[$t]; $n++; }
            if ($n > 0 && $n / (($b - $a) / IntervalService::STEP) >= FlexibilityService::MIN_COVERAGE) $out[$ym] = ['avg_ct' => round($sum / $n, 3)];
        }
        return $out;
    }

    /**
     * Die Börsenpreise mit Herkunft. v3.15.0 (b4c, additiv, nur wenn gesetzt): `energy_charts_months` (Monatsmittel aus der
     * Ausweichquelle), `energy_charts_days` (Tage mit Viertelstundenpreisen aus ihr); dann nennt `attribution` beide Quellen.
     *
     * @return array{source:?string, area:string, unit:string, months:array<string,array{avg_ct:float}>, imported_at:?string}
     */
    public function get(): array
    {
        $d = $this->raw();
        $months = $this->storedMonths();
        $ecMonths = array_keys(array_filter($months, fn($v) => is_array($v) && ($v['source'] ?? null) === self::SOURCE_ENERGY_CHARTS));
        $ecDays = 0;
        foreach ($this->intervals?->list() ?? [] as $s) {
            if (($s['kind'] ?? null) === 'price') $ecDays += count((array)($s['source_days'][self::SOURCE_ENERGY_CHARTS] ?? []));
        }
        return ['source' => $d['source'] ?? null, 'area' => self::AREA, 'unit' => 'ct/kWh', 'months' => $months,
                'imported_at' => $d['imported_at'] ?? null,
                'attribution' => $ecMonths !== [] || $ecDays > 0 ? self::ATTRIBUTION_BOTH : self::ATTRIBUTION]
            + ($ecMonths !== [] ? ['energy_charts_months' => $ecMonths] : [])
            + ($ecDays > 0 ? ['energy_charts_days' => $ecDays] : []);
    }

    /** @return array<string,mixed> Inhalt von market_prices.json */
    private function raw(): array
    {
        $d = $this->store->read(self::FILE, []);
        return is_array($d) ? $d : [];
    }

    /** @return array<string,array<string,mixed>> gespeicherte Monatsmittel, sortiert */
    private function storedMonths(): array
    {
        $d = $this->raw();
        $months = is_array($d['months'] ?? null) ? $d['months'] : [];
        ksort($months);
        return $months;
    }

    /**
     * v3.15.0 (b4c) — Stammt der Preis eines Monats (auch nur zum Teil) von Energy-Charts? Monatsmittel mit `source`, sonst Tage
     * der Viertelstundenreihe in diesem Monat (`source_days`).
     */
    public function fromEnergyCharts(string $ym): bool
    {
        if ((($this->storedMonths()[$ym] ?? [])['source'] ?? null) === self::SOURCE_ENERGY_CHARTS) return true;
        if ($this->intervals === null || !preg_match('/^(\d{4})-\d{2}$/', $ym, $m)) return false;
        foreach ((array)($this->intervals->priceSourceDays((int)$m[1])[self::SOURCE_ENERGY_CHARTS] ?? []) as $day) {
            if (str_starts_with((string)$day, $ym . '-')) return true;
        }
        return false;
    }

    /**
     * Monatsmittel in ct/kWh (netto, Großhandel). Fehlt der Monat, gilt derselbe Monat eines Vorjahres als Annahme: für
     * einen vergangenen Monat bis drei Jahre zurück, für einen künftigen (nach `$today`) das jüngste Jahr mit Preis, so weit
     * es auch zurückliegt (v3.15.0, b4-F7). Sonst fehlte einem Wechsel nach langer Bindung das zweite Jahr, und „Börsenpreise
     * laden“ half nicht.
     *
     * @return array{ct: float, assumed: bool, from: string}|null
     */
    public function monthCt(string $ym, ?string $today = null): ?array
    {
        $months = $this->storedMonths();
        $limit = $ym > substr($today ?? date('Y-m-d'), 0, 7) ? max(3, (int)substr($ym, 0, 4) - self::FIRST_YEAR) : 3;
        for ($back = 0; $back <= $limit; $back++) {
            $key = sprintf('%04d-%s', (int)substr($ym, 0, 4) - $back, substr($ym, 5, 2));
            if (isset($months[$key]['avg_ct']) && is_numeric($months[$key]['avg_ct'])) {
                return ['ct' => (float)$months[$key]['avg_ct'], 'assumed' => $back > 0, 'from' => $key];
            }
            // v3.15.0 (B4, E56) — beide Speicher: ohne Monatsmittel das Mittel der geladenen Viertelstundenpreise des
            // Monats (Seite Flexibilität), bevor der Vorjahresmonat gilt. Bis v3.14 galt der Monat dann als ohne Preis.
            $q = $this->intervalMonthCt($key);
            if ($q !== null) return ['ct' => round($q, 3), 'assumed' => $back > 0, 'from' => $key];
        }
        return null;
    }

    /** @var array<int, array<int, array{sum: float, n: int, slots: int}>> Jahr → Monat → Summe, Anzahl mit Preis, Slots */
    private array $qhMonths = [];

    /**
     * v3.15.0 (B4, E56) — einfaches Mittel der gespeicherten Börsenpreise je Viertelstunde eines Monats (ct/kWh netto,
     * Monat in der Zeitzone der Installation), nur ab der Abdeckung, ab der ein Monat gilt (FlexibilityService::MIN_COVERAGE);
     * sonst null. Vor dem 01.10.2025 steht in den vier Viertelstunden einer Stunde der Stundenpreis (Quelle SMARD).
     */
    public function intervalMonthCt(string $ym): ?float
    {
        if ($this->intervals === null || !preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) return null;
        $y = (int)$m[1];
        if (!isset($this->qhMonths[$y])) {
            $this->qhMonths[$y] = [];
            $p = $this->intervals->prices($y);
            if ($p !== null) {
                foreach ($this->intervals->localClock($y)['month'] as $i => $mo) {
                    $a = &$this->qhMonths[$y][$mo];
                    $a ??= ['sum' => 0.0, 'n' => 0, 'slots' => 0];
                    $a['slots']++;
                    if (isset($p[$i]) && $p[$i] !== null) { $a['sum'] += (float)$p[$i]; $a['n']++; }
                    unset($a);
                }
            }
        }
        $a = $this->qhMonths[$y][(int)$m[2]] ?? null;
        if ($a === null || $a['slots'] === 0 || $a['n'] / $a['slots'] < FlexibilityService::MIN_COVERAGE) return null;
        return $a['sum'] / $a['n'];
    }

    /**
     * Datei-Import. Erkennt den SMARD-Download (Kopf mit „Datum von" und einer
     * Spalte „Deutschland/Luxemburg [€/MWh]", Werte je Stunde oder Viertelstunde,
     * deutsches Dezimalkomma, „-" für fehlend) und das einfache Format
     * `JJJJ-MM;€/MWh`. Mittelt je Monat (Tage mit 23 oder 25 Stunden zählen mit
     * ihren Werten) und ersetzt diese Monate.
     *
     * @return array<string,mixed>
     */
    public function importCsv(string $text, bool $dryRun = false): array
    {
        $text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $lines = preg_split('/\r\n|\n|\r/', trim($text)) ?: [];
        $col = null; $sum = []; $n = []; $rows = 0; $skipped = 0;
        foreach ($lines as $line) {
            if (trim($line) === '') continue;
            $cells = str_getcsv($line, ';', '"', '');
            if ($col === null && preg_match('/datum|date/i', (string)($cells[0] ?? ''))) {
                foreach ($cells as $i => $h) {
                    if (preg_match('/(Deutschland\/Luxemburg|DE-LU|Germany\/Luxembourg).*(€|EUR)\/MWh/iu', (string)$h)) { $col = $i; break; }
                }
                $col ??= count($cells) > 2 ? 2 : 1;
                continue;
            }
            [$ym, $value] = $this->parseRow($cells, $col);
            if ($ym === null) { $skipped++; continue; }
            if ($value === null) continue;   // „-": fehlender Wert
            $sum[$ym] = ($sum[$ym] ?? 0.0) + $value;
            $n[$ym] = ($n[$ym] ?? 0) + 1;
            $rows++;
        }
        if ($sum === []) throw new LocalizedException('errors.marketPrices.noRows', [], 'market csv empty');
        $months = [];
        foreach ($sum as $ym => $s) $months[$ym] = ['avg_ct' => round($s / $n[$ym] / 10, 3)];
        ksort($months);
        $result = ['months' => count($months), 'from' => array_key_first($months), 'to' => array_key_last($months),
                   'rows' => $rows, 'skipped' => $skipped];
        if ($dryRun) return $result + ['would_import' => count($months), 'preview' => $months];
        $this->merge($months, 'csv');
        return $result;
    }

    /**
     * Auf Knopfdruck: Monatswerte von SMARD (Filter 4169 Großhandelspreis
     * DE/LU, €/MWh) holen und eintragen. Nur dieser Abruf geht nach außen.
     *
     * @return array<string,mixed>
     */
    public function syncSmard(): array
    {
        if (self::off()) throw new LocalizedException(self::OFF, [], 'market prices off');   // v3.15.0 (b4c)
        $limits = [];
        $smard = [];
        if ($this->retryAt(self::SOURCE_SMARD) === null) {
            try { $smard = $this->smardMonths(); }
            catch (LocalizedException $e) { $this->noteFailure($e, self::SOURCE_SMARD, $limits); }
        }
        // v3.15.0 (b4c) — Ausweichquelle: Monate der letzten FALLBACK_MONTHS vollen Monate, die weder gespeichert noch von SMARD
        // gekommen sind, in einer Anfrage. Der laufende Monat kommt nur von SMARD.
        $stored = $this->storedMonths();
        $missing = array_values(array_filter($this->fallbackWindow(),
            fn(string $ym) => !isset($smard[$ym]) && !is_numeric($stored[$ym]['avg_ct'] ?? null)));
        $ec = []; $ecPause = null;
        if ($missing !== []) {
            $ecPause = $this->retryAt(self::SOURCE_ENERGY_CHARTS);
            if ($ecPause === null) {
                try { $ec = array_intersect_key($this->energyChartsMonths($missing[0], $missing[count($missing) - 1]), array_flip($missing)); }
                catch (LocalizedException $e) {
                    $this->noteFailure($e, self::SOURCE_ENERGY_CHARTS, $limits);
                    $ecPause = $limits[self::SOURCE_ENERGY_CHARTS] ?? null;
                }
            }
        }
        if ($smard === [] && $ec === []) {
            $this->saveLimits($limits);
            // v3.15.0 (b4c, additiv) — SMARD antwortet nicht, aber es fehlt kein Monat: kein Fehler, nichts Neues
            if ($missing === []) return ['months' => 0, 'from' => null, 'to' => null, 'unchanged' => true];
            if ($ecPause !== null) throw $this->rateLimited(self::SOURCE_ENERGY_CHARTS, $ecPause);
            throw new LocalizedException('errors.marketPrices.syncFailed', [], 'smard and energy-charts series');
        }
        $this->merge($smard, self::SOURCE_SMARD, $ec, $limits);
        $all = $smard + $ec;
        ksort($all);
        return ['months' => count($all), 'from' => array_key_first($all), 'to' => array_key_last($all)]
            + ($ec !== [] ? ['energy_charts_months' => count($ec)] : []);
    }

    /**
     * Monatsmittel von SMARD (Filter 4169), die letzten vier Jahrespakete; Zeitstempel = Monatsbeginn deutscher Zeit.
     *
     * @return array<string,array{avg_ct:float}>
     */
    private function smardMonths(): array
    {
        $index = json_decode($this->fetchFrom(self::SMARD . 'index_month.json', self::SOURCE_SMARD), true);
        $stamps = is_array($index['timestamps'] ?? null) ? $index['timestamps'] : [];
        if ($stamps === []) throw new LocalizedException('errors.marketPrices.syncFailed', [], 'smard index');
        $months = [];
        foreach (array_slice($stamps, -4) as $ts) {   // die letzten vier Jahre reichen für Vergleich und Annahme
            $chunk = json_decode($this->fetchFrom(self::SMARD . self::SMARD_SERIES . '_month_' . (int)$ts . '.json', self::SOURCE_SMARD), true);
            foreach ((array)($chunk['series'] ?? []) as $pt) {
                if (!is_array($pt) || !is_numeric($pt[0] ?? null) || !is_numeric($pt[1] ?? null)) continue;
                // Zeitstempel = Monatsbeginn deutscher Zeit (UTC 22:00/23:00 am Vortag)
                $ym = (new \DateTimeImmutable('@' . intdiv((int)$pt[0], 1000)))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m');
                $months[$ym] = ['avg_ct' => round((float)$pt[1] / 10, 3)];
            }
        }
        if ($months === []) throw new LocalizedException('errors.marketPrices.syncFailed', [], 'smard series');
        ksort($months);
        return $months;
    }

    /** v3.15.0 (b4c) — die letzten FALLBACK_MONTHS vollen Monate (deutsche Zeit) vor dem laufenden, aufsteigend. @return list<string> */
    private function fallbackWindow(): array
    {
        $cur = (new \DateTimeImmutable('@' . $this->now()))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m');
        $out = [];
        for ($i = self::FALLBACK_MONTHS; $i >= 1; $i--) $out[] = substr(ContractService::addMonthsClamped("$cur-01", -$i), 0, 7);
        return $out;
    }

    /**
     * Ein dynamischer Schattenvertrag als Monatspreise für Vergleich und
     * Wechsel: Arbeitspreis je Monat = Spotmittel × (1 + USt) + Aufschlag,
     * Grundpreis fest. Monate ohne Marktwert nehmen den Vorjahresmonat
     * (`dynamic_assumed`). Andere Verträge bleiben, wie sie sind.
     *
     * v3.3.0 (F1021) — `$weighted` (JJJJ-MM → ct, FlexibilityService::weightedSpot):
     * Monate mit eigenem Lastgang rechnen mit dem nach Verbrauch gewichteten
     * Börsenpreis statt dem Monatsmittel (`dynamic_profile`).
     *
     * @param array<string,float> $weighted
     * @return array<string,mixed>
     */
    public function expand(array $c, string $fromYm, string $toYm, array $weighted = [], ?string $today = null): array
    {
        if (($c['price_model'] ?? 'fixed') !== 'dynamic' || !is_array($c['dynamic'] ?? null)) return $c;
        $d = $c['dynamic'];
        $vat = (float)($d['vat_pct'] ?? self::DEFAULT_VAT_PCT) / 100;
        $markup = (float)($d['markup_ct_per_kwh'] ?? 0);
        // v3.2.0 — dynamisch gibt es nur als Schattenvertrag, und der ist ein
        // Preisblatt für den ganzen Zeitraum (CALC-21): Ein Angebot, das erst
        // nächstes Jahr beginnen würde, rechnet trotzdem mit den Preisen jedes
        // Monats. Bis v3.1 begann die Reihe beim Vertragsbeginn — ein künftiges
        // Angebot meldete „keine Marktdaten“.
        $prices = []; $assumed = []; $missing = []; $profile = [];
        for ($t = strtotime($fromYm . '-01'); $t !== false && date('Y-m', $t) <= $toYm; $t = strtotime('+1 month', $t)) {
            $ym = date('Y-m', $t);
            if (isset($weighted[$ym])) {
                $profile[] = $ym;
                $prices[] = ['from' => $ym . '-01', 'ct_per_kwh' => round((float)$weighted[$ym] * (1 + $vat) + $markup, 4)];
                continue;
            }
            $spot = $this->monthCt($ym, $today);
            if ($spot === null) { $missing[] = $ym; continue; }
            if ($spot['assumed']) $assumed[] = $ym;
            $prices[] = ['from' => $ym . '-01', 'ct_per_kwh' => round($spot['ct'] * (1 + $vat) + $markup, 4)];
        }
        $c['working_prices'] = $prices;
        $c['base_prices'] = isset($d['base_eur_month']) && is_numeric($d['base_eur_month'])
            ? [['from' => $fromYm . '-01', 'eur_per_month' => (float)$d['base_eur_month']]] : [];
        $c['dynamic_assumed'] = $assumed;
        $c['dynamic_missing'] = $missing;
        $c['dynamic_profile'] = $profile;
        return $c;
    }

    // ── intern ───────────────────────────────────────────────────────────

    /**
     * @param array<string,array{avg_ct:float}> $months ersetzen diese Monate
     * @param array<string,array{avg_ct:float}> $fill v3.15.0 (b4c) — Monate der Ausweichquelle: nur, wo noch kein Wert steht, mit
     *        `source: energy_charts`. Ein späteres Ersetzen (SMARD, Datei) nimmt die Angabe mit dem Wert weg.
     * @param array<string,string> $limits v3.15.0 (b4c) — `retry_at` je Quelle nach 429
     */
    private function merge(array $months, string $source, array $fill = [], array $limits = []): void
    {
        // v3.4.0 (N1020) — die Schreibsperre erst nach dem Abruf (s. App::LOCK_LATE)
        $this->store->lock();
        $raw = $this->raw();
        $cur = $this->storedMonths();
        foreach ($months as $ym => $v) $cur[$ym] = $v;
        foreach ($fill as $ym => $v) if (!is_numeric($cur[$ym]['avg_ct'] ?? null)) $cur[$ym] = $v + ['source' => self::SOURCE_ENERGY_CHARTS];
        ksort($cur);
        $data = ['source' => $months !== [] ? $source : ($raw['source'] ?? self::SOURCE_ENERGY_CHARTS), 'area' => self::AREA, 'unit' => 'ct/kWh',
                 'months' => $cur, 'imported_at' => date('c')];
        $retry = $this->limitsAfter($raw, $limits);
        $this->store->write(self::FILE, $data + ($retry !== [] ? ['retry_at' => $retry] : []));
    }

    /**
     * v3.15.0 (b4c) — Ab wann eine Quelle nach 429 wieder gefragt werden darf (ISO-Zeit), solange das in der Zukunft liegt; sonst
     * null. Vorher fragt die App sie nicht, weder für Monate noch für Viertelstunden.
     */
    public function retryAt(string $source): ?string
    {
        $at = $this->raw()['retry_at'][$source] ?? null;
        return is_string($at) && ($ts = strtotime($at)) !== false && $ts > $this->now() ? $at : null;
    }

    /** v3.15.0 (b4c) — `retry_at` nach diesem Abruf: die neuen Pausen, dazu die alten, die noch laufen. @return array<string,string> */
    private function limitsAfter(array $raw, array $limits): array
    {
        $out = [];
        foreach ((array)($raw['retry_at'] ?? []) as $src => $at) {
            if (is_string($at) && ($ts = strtotime($at)) !== false && $ts > $this->now()) $out[(string)$src] = $at;
        }
        foreach ($limits as $src => $at) $out[$src] = $at;
        ksort($out);
        return $out;
    }

    /** v3.15.0 (b4c) — nur die Pausen nach 429 festhalten (kein neuer Wert); ohne neue Pause bleibt die Datei, wie sie ist. */
    private function saveLimits(array $limits): void
    {
        if ($limits === []) return;
        $this->store->lock();
        $raw = $this->raw();
        $raw['retry_at'] = $this->limitsAfter($raw, $limits);
        $this->store->write(self::FILE, $raw);
    }

    /**
     * v3.15.0 (b4c) — eine gescheiterte Quelle: 429 merkt sich die Pause, andere Fehler des Abrufs gehen in den nächsten Schritt
     * (Ausweichquelle bzw. Meldung); alles andere wirft weiter.
     *
     * @param array<string,string> $limits
     */
    private function noteFailure(LocalizedException $e, string $source, array &$limits): void
    {
        if ($e->key === self::RATE_LIMITED) { $limits[$source] = (string)$e->params['retry_at']; return; }
        if ($e->key !== 'errors.marketPrices.syncFailed') throw $e;
    }

    /** v3.15.0 (b4c) — Meldung nach 429: die Quelle und ab wann (Uhrzeit, Zeitzone der Installation); `retry_at` als ISO-Zeit. */
    private function rateLimited(string $source, string $retryAt): LocalizedException
    {
        $ts = strtotime($retryAt);
        return new LocalizedException(self::RATE_LIMITED, [
            'source' => $source === self::SOURCE_ENERGY_CHARTS ? 'Energy-Charts' : 'SMARD',
            'time' => $ts !== false ? date(date('Y-m-d', $ts) === date('Y-m-d', $this->now()) ? 'H:i' : 'd.m. H:i', $ts) : $retryAt,
            'retry_at' => $retryAt,
        ], "$source 429");
    }

    /** @return array{0: ?string, 1: ?float} Monat und Wert in €/MWh */
    private function parseRow(array $cells, ?int $col): array
    {
        $first = trim((string)($cells[0] ?? ''));
        if (preg_match('/^(\d{4})-(\d{2})$/', $first, $m)) {
            $ym = "$m[1]-$m[2]";
            $raw = (string)($cells[1] ?? '');
        } elseif (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})/', $first, $m)) {
            $ym = "$m[3]-$m[2]";
            $raw = (string)($cells[$col ?? 2] ?? '');
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $first, $m)) {
            $ym = "$m[1]-$m[2]";
            $raw = (string)($cells[$col ?? 2] ?? '');
        } else {
            return [null, null];
        }
        $raw = trim($raw);
        if ($raw === '' || $raw === '-') return [$ym, null];
        $v = ReadingImportService::parseNum($raw);
        return [$ym, $v];
    }

    /**
     * Abruf einer URL einer Quelle: der Text bei 200; bei 429 die Pause aus `Retry-After` (Sekunden oder HTTP-Datum, höchstens
     * 24 Stunden, sonst die nächste volle Stunde: WeatherService::retryAt) als RATE_LIMITED, ohne Wiederholung; sonst `syncFailed`.
     */
    private function fetchFrom(string $url, string $source): string
    {
        $r = $this->request($url);
        if ($r['code'] === 429) throw $this->rateLimited($source, WeatherService::retryAt($r['headers'], $this->now()));
        if ($r['code'] !== 200 || $r['body'] === null) throw new LocalizedException('errors.marketPrices.syncFailed', [], "$source http {$r['code']}");
        return $r['body'];
    }

    /**
     * Eine Anfrage nach außen: {code, body, headers}. Tests ersetzen sie (`$fetch`): Text (200), null (keine Antwort) oder
     * {http_code, body?, headers?}.
     *
     * @return array{code:int, body:?string, headers:list<string>}
     */
    private function request(string $url): array
    {
        if ($this->fetch !== null) {
            $r = ($this->fetch)($url);
            if (is_array($r)) {
                return ['code' => (int)($r['http_code'] ?? 0), 'body' => isset($r['body']) ? (string)$r['body'] : null,
                        'headers' => array_values(array_map('strval', (array)($r['headers'] ?? [])))];
            }
            return ['code' => $r === null ? 0 : 200, 'body' => $r === null ? null : (string)$r, 'headers' => []];
        }
        if (!function_exists('curl_init')) throw new LocalizedException('errors.marketPrices.syncFailed', [], 'no curl');
        $ch = curl_init($url);
        // v3.4.0 (N1020) — nur HTTPS, höchstens zwei Weiterleitungen, Antwort höchstens 20 MB
        $body = '';
        $headers = [];   // v3.15.0 (b4c) — für Retry-After
        curl_setopt_array($ch, [CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => self::USER_AGENT,
                                CURLOPT_HEADERFUNCTION => WeatherService::headerCollector($headers)] + Outbound::curlOptions(true, true, $body));
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($ok === false) throw new LocalizedException('errors.marketPrices.syncFailed', [], "http $code errno " . curl_errno($ch));
        return ['code' => $code, 'body' => $body, 'headers' => $headers];
    }
}
