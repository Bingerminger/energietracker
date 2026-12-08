<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;

/**
 * Tagestemperaturen (`data/temperatures.json` als Map
 * `YYYY-MM-DD → {avg, min, max, source?}`).
 *
 * Liefert die Lookup-Datenbasis für die HGT-Berechnung im
 * `ConsumptionService` und für die Forecast-Saisonalität.
 *
 * Quellen:
 *   - CSV-Import im Format `DD.MM.YYYY"avg"min"max` (double-quote-getrennt)
 *   - Open-Meteo-Sync via `WeatherService` (Archive + Forecast)
 *   - manuelles `POST /api/temperatures` Upsert pro Tag
 *
 * v2.8.0 (Review CALC-08, DOC-08) — der Sync war für Nutzer mit Historie
 * wirkungslos:
 *   - Er begann beim letzten gespeicherten Tag, ohne Bestand bei heute − 30.
 *     Wer zwei Jahre Ablesungen nacherfasste, bekam einen Monat Temperaturen
 *     — keine Heizgradtage, keine Regression, keine Bereinigung, still.
 *   - Er speicherte 14 Tage Vorhersage als normale Tageswerte. Danach lag der
 *     „letzte Tag" in der Zukunft, und das Archiv wurde nie mehr abgerufen;
 *     Vorhersagen blieben als Messwerte stehen.
 * Jetzt trägt jeder neue Eintrag seine Quelle (`archive`, `forecast`, `csv`,
 * `manual`). Der Sync füllt jede Lücke ab der ersten Ablesung oder Lieferung
 * und ersetzt Vorhersagen, sobald das Archiv den Tag kennt. CSV- und
 * Handwerte überschreibt er nie; Einträge aus der Zeit vor v2.8.0 (ohne
 * Quelle) nur auf ausdrücklichen Wunsch (`reload`) — ein Update soll keine
 * Werte ändern, die niemand angefasst hat (Lektion 36).
 *
 * v3.13.0 (Paket sonne) — je Tag optional `rad`: die Einstrahlung
 * (Globalstrahlung, Open-Meteo `shortwave_radiation_sum`) in kWh/m² am Tag, im
 * selben Abruf wie die Temperatur (Archiv, Abgleich, Vorhersage). Tage ohne
 * `rad` bleiben gültig. Gemessene Tage ohne Einstrahlung (Bestand, CSV, Hand)
 * bekommen sie beim nächsten Archivabruf nachgetragen, ihre Temperaturen
 * bleiben; welcher Zeitraum schon danach gefragt wurde, merkt sich
 * `weather_sync.json` (`radiation_checked`), damit kein Abgleich dieselben
 * Jahre wieder holt.
 */
final class TemperatureService
{
    /** Das Archiv hinkt einige Tage hinterher; jüngere Tage liefert die Vorhersage. */
    public const ARCHIVE_LAG_DAYS = 6;
    /** Zustand des letzten Syncs (Zeitpunkt, Fehler) — Cache, kein Nutzdatum. */
    public const META_FILE = 'weather_sync.json';

    /**
     * v3.14.0 (Paket C4b) — höchstens so viele Abrufe in Stücken je Abgleich, zuerst das Archiv, dann der Nachtrag
     * des Klimanormals. Ein Jahresstück kostet bei Open-Meteo rund 26 gewichtete Abrufe (365 Tage ÷ 14); 20 Stücke
     * bleiben mit rund 520 unter der Grenze von 600 je Minute. Der Rest folgt im nächsten Abgleich. Ein ausdrückliches
     * „neu laden“ (`reload`) holt den ganzen Zeitraum, ohne Grenze.
     */
    public const CHUNKS_PER_SYNC = 20;

    /**
     * v3.14.0 (Paket C4b) — Tage, die das Archiv braucht, kommen in einen Abruf, solange zwischen ihnen höchstens so
     * viele Tage liegen (Open-Meteo zählt je angefangene 14 Tage einen Abruf); sonst in getrennte.
     */
    public const MERGE_GAP_DAYS = 14;

    /**
     * v3.14.0 (Paket C4) — Wartezeit des automatischen Abgleichs nach einem anderen Fehler als 429 (Netz, HTTP 5xx,
     * unerwartetes Format), in Sekunden: eine Stunde, nach jedem weiteren Fehler in Folge doppelt so lang, höchstens
     * ein Tag. Der Knopf fragt trotzdem.
     */
    public const BACKOFF_FIRST = 3600;
    public const BACKOFF_MAX = 86400;

    public function __construct(
        private JsonStore $store,
        private SettingsService $settings,
        private WeatherSource $weather,
        private ?ClimateNormalService $climate = null,
        private ?I18nService $i18n = null,
        // v3.14.0 (Paket C4) — nur für Tests: die Uhr (Unix-Zeit); ohne die Systemuhr
        private ?\Closure $clock = null,
    ) {}

    private function now(): int
    {
        return $this->clock !== null ? (int)($this->clock)() : time();
    }

    /**
     * v3.1.0 (Review I18N-14) — Fehler des Wetterabgleichs in der Sprache der
     * Anfrage. Ohne Code (Testdoubles) oder ohne Übersetzung bleibt der Rohtext.
     */
    private function weatherError(array $res): ?string
    {
        if (($res['error'] ?? null) === null) return null;
        $code = $res['error_code'] ?? null;
        if ($code === null || $this->i18n === null) return (string)$res['error'];
        return $this->i18n->t("errors.weather.$code", [
            'detail' => (string)($res['detail'] ?? ''), 'status' => (string)($res['http_code'] ?? ''),
        ]);
    }

    /** @return array<string,array{avg:float,min:float,max:float}> */
    public function all(): array
    {
        $t = $this->store->read('temperatures.json', []);
        return is_array($t) ? $t : [];
    }

    public function upsert(string $date, float $avg, float $min, float $max, string $source = 'manual'): void
    {
        $all = $this->all();
        $row = ['avg' => $avg, 'min' => $min, 'max' => $max, 'source' => $source];
        // v3.13.0 (Paket sonne) — die gemessene Einstrahlung des Tags bleibt (eine Handeingabe ändert die Temperatur)
        $rad = self::keptRadiation($all[$date] ?? null);
        if ($rad !== null) $row['rad'] = $rad;
        $all[$date] = $row;
        ksort($all);
        $this->store->write('temperatures.json', $all);
    }

    /**
     * v3.13.0 (Paket sonne) — Einstrahlung eines Eintrags (kWh/m² am Tag), null ohne verwertbaren Wert. Gültig sind
     * endliche Zahlen von 0 bis RAD_MAX (über 12 kWh/m² am Tag kommt auf der Erde nicht an).
     */
    public static function radValue(mixed $v): ?float
    {
        if ($v === null || is_bool($v) || !is_numeric($v) || !is_finite((float)$v) || (float)$v < 0 || (float)$v > self::RAD_MAX) return null;
        return (float)$v;
    }

    /** v3.13.0 — größte gültige Einstrahlung eines Tags in kWh/m² (Schreibweg, Backup-Import). */
    public const RAD_MAX = 15.0;

    /** Einstrahlung eines bestehenden Eintrags, die ein neuer Wert ohne `rad` behält: nur gemessene, keine Vorhersage. */
    private static function keptRadiation(mixed $prev): ?float
    {
        if (!is_array($prev) || ($prev['source'] ?? null) === 'forecast') return null;
        return self::radValue($prev['rad'] ?? null);
    }

    /**
     * @param array<string,array<string,mixed>> $entries
     * @param string|null $source  Quelle für alle Einträge (`null` = unverändert lassen)
     * @param callable(string,?array):bool|null $mayWrite  darf der Tag überschrieben werden?
     */
    public function bulkUpsert(array $entries, ?string $source = null, ?callable $mayWrite = null): int
    {
        $all = $this->all();
        $count = 0;
        foreach ($entries as $date => $vals) {
            if (!is_string($date)) continue;
            if (!is_array($vals)) continue;
            if (!isset($vals['avg'], $vals['min'], $vals['max'])) continue;
            if ($mayWrite !== null && !$mayWrite($date, $all[$date] ?? null)) continue;
            $row = [
                'avg' => (float)$vals['avg'],
                'min' => (float)$vals['min'],
                'max' => (float)$vals['max'],
            ];
            // v3.13.0 (Paket sonne) — Einstrahlung, optional; bringt der neue Wert keine mit (CSV), bleibt die
            // gemessene des Tags stehen
            $rad = self::radValue($vals['rad'] ?? null) ?? self::keptRadiation($all[$date] ?? null);
            if ($rad !== null) $row['rad'] = $rad;
            if ($source !== null) $row['source'] = $source;
            $all[$date] = $row;
            $count++;
        }
        ksort($all);
        $this->store->write('temperatures.json', $all);
        return $count;
    }

    /**
     * @return bool ob es den Tag gab. v3.12.0 — ohne Wert (oder kein Datum) wird nichts geschrieben,
     *              der Aufruf meldet 404; bisher 200 `deleted: true` und die Datei neu geschrieben
     */
    public function delete(string $date): bool
    {
        $all = $this->all();
        if (!array_key_exists($date, $all)) return false;
        unset($all[$date]);
        $this->store->write('temperatures.json', $all);
        return true;
    }

    /**
     * Parse the legacy CSV format: DD.MM.YYYY"avg"min"max (double-quote-delimited).
     * Returns count of imported rows.
     */
    /**
     * v2.12.0 — Ortssuche für den Wetterstandort (Review UI-30).
     *
     * @return array{data:list<array<string,mixed>>,error:?string}
     */
    public function geocode(string $query, string $language = 'de'): array
    {
        return $this->weather->geocode(trim($query), $language);
    }

    public function importCsv(string $csv): array
    {
        // v2.6.0 — BOM und Windows-1252 wie beim Ablesungs-Import; sonst
        // scheiterte die erste Datenzeile einer Datei ohne Kopfzeile am BOM.
        [$csv] = \Energietracker\Support\Encoding::normalizeCsv($csv);
        $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
        $imported = 0; $skipped = 0; $errors = [];
        $entries = [];
        $first = true;
        foreach ($lines as $lineNo => $line) {
            $line = trim($line);
            if ($line === '') continue;
            // Kopfzeile — v3.1.0 (Review I18N-11) in jeder Sprache: die erste Zeile,
            // die nicht mit einem Datum beginnt („Date;Moyenne;Min;Max", „Fecha;…").
            if ($first) {
                $first = false;
                $cell = (string)(preg_split('/[;,\t"]/', $line)[0] ?? '');
                if (preg_match('/\p{L}/u', $line) && Dates::parseUserDate($cell) === null) continue;
            }
            // Split on double-quote (allow ; , or tab as fallback).
            // v2.12.0 (Review UI-30) — das übliche Format ist jetzt
            // `TT.MM.JJJJ;Mittel;Min;Max`; das alte mit Anführungszeichen als
            // Trenner bleibt lesbar, Tabulator kommt dazu.
            // Ein Trenner je Zeile: Bis v2.11 trennte `[;,]` auch am
            // Dezimalkomma — aus „01.01.2024;4,2;-1,0;7,1" (Excel deutsch)
            // wurden Mittel 4, Min 2, Max −1.
            $parts = preg_split('/"+/', $line);
            if (count($parts) < 4) {
                $sep = str_contains($line, ';') ? ';' : (str_contains($line, "\t") ? "\t" : ',');
                $parts = explode($sep, $line);
            }
            if (count($parts) < 4) { $skipped++; continue; }
            // TT.MM.JJJJ, TT/MM/JJJJ, TT-MM-JJJJ (v3.1.0) oder ISO — kalendergültig
            // (v2.5.3), sonst bricht der Schlüssel die HGT-Rechnung
            $iso = Dates::parseUserDate((string)$parts[0]);
            if ($iso === null) { $skipped++; continue; }
            $avg = $this->parseNum((string)$parts[1]);
            $min = $this->parseNum((string)$parts[2]);
            $max = $this->parseNum((string)$parts[3]);
            if ($avg === null || $min === null || $max === null) {
                $skipped++; continue;
            }
            $entries[$iso] = ['avg' => $avg, 'min' => $min, 'max' => $max];
        }
        $imported = $this->bulkUpsert($entries, 'csv');
        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * Sync mit Open-Meteo.
     *
     * @param string|null $start  erster Tag; ohne Angabe die erste Ablesung
     *                            oder Lieferung (sonst heute − 30)
     * @param string|null $end    letzter Archivtag; ohne Angabe heute − 6
     * @param bool $reload  auch Einträge ohne Quelle (vor v2.8.0) im Zeitraum
     *                      durch Archivwerte ersetzen
     * @param bool $auto    automatischer Aufruf beim App-Start: höchstens
     *                      einmal am Tag, sonst sofort zurück
     *
     * v3.14.0 (Paket C4) — Nach HTTP 429 fragt der Abgleich bis `retry_at` nicht, weder automatisch noch auf Knopfdruck
     * (Entscheidung W2-1); nach einem anderen Fehler wartet nur der automatische (BACKOFF_FIRST, verdoppelt). Das
     * Archiv kommt in Stücken je Kalenderjahr, nur für die Tage, die es braucht; nach einem Fehler macht der nächste
     * Abgleich beim nächsten Stück weiter. `last_sync_date` steht nur nach einem Abgleich ohne Fehler.
     */
    public function syncOpenMeteo(?string $start = null, ?string $end = null, bool $reload = false, bool $auto = false): array
    {
        $now   = $this->now();
        $today = date('Y-m-d', $now);
        $meta  = $this->meta();
        if ($auto && ($meta['last_sync_date'] ?? null) === $today) {
            return ['skipped' => true, 'reason' => 'already_today', 'last_sync_at' => $meta['last_sync_at'] ?? null];
        }
        // v3.14.0 (Paket C4a) — vor `retry_at` keine Anfrage: nach 429 weder automatisch noch von Hand (W2-1), nach
        // einem anderen Fehler nur automatisch nicht
        $retryAt = self::pendingRetry($meta, $now);
        if ($retryAt !== null && !empty($meta['rate_limited'])) {
            return ['skipped' => true, 'reason' => WeatherService::RATE_LIMITED, 'retry_at' => $retryAt, 'rate_limited' => true];
        }
        if ($retryAt !== null && $auto) return ['skipped' => true, 'reason' => 'after_error', 'retry_at' => $retryAt];

        $lat = (float)$this->settings->get('latitude', 51.3397);
        $lon = (float)$this->settings->get('longitude', 12.3731);
        $horizon = date('Y-m-d', strtotime("-" . self::ARCHIVE_LAG_DAYS . " days", $now));
        $end   = $end ?? $horizon;
        $from  = $start ?? $this->earliestDataDate() ?? date('Y-m-d', strtotime('-30 days'));
        if ($from < '1940-01-01') $from = '1940-01-01';

        $all = $this->all();
        $measured = fn(string $date, ?array $e): bool => self::isMeasured($date, $e, $horizon);
        // v3.13.0 (Paket sonne) — gemessene Tage ohne Einstrahlung (Bestand von vor v3.13.0, CSV, Hand) holt derselbe
        // Archivabruf nach, aber nur außerhalb des Zeitraums, für den das Archiv schon gefragt wurde: Liefert es für
        // einen Tag keine, fragt nicht jeder Abgleich wieder alle Jahre ab
        // v3.14.0 (Paket C4b) — „schon gefragt“ ist nur ein Tag, für den das Archiv keine Einstrahlung hatte
        // (`radiation_missing`, innerhalb von `radiation_checked`). Ein Tag, der erst danach ohne Einstrahlung kam (CSV,
        // Hand, Sicherung), bekommt sie beim nächsten Abgleich, mit einem Abruf nur für ihn.
        $radChecked = is_array($meta['radiation_checked'] ?? null) ? $meta['radiation_checked'] : null;
        $radMissing = self::runs($meta['radiation_missing'] ?? null);
        $radAsked = fn(string $d): bool => $radChecked !== null
            && $d >= (string)($radChecked['from'] ?? '9999') && $d <= (string)($radChecked['to'] ?? '0000')
            && self::inRuns($d, $radMissing);
        $needsRad = fn(string $d, ?array $e): bool => is_array($e) && self::radValue($e['rad'] ?? null) === null && !$radAsked($d);

        // v3.14.0 (Paket C4b) — jeder Tag ab $from, den das Archiv braucht (bis v3.13 nur der erste, ab dem es alles bis
        // zum Ende holte), in Stücken je Kalenderjahr (archiveChunks)
        $needed = [];
        if ($from <= $end) {
            for ($d = $from; $d <= $end; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
                $e = is_array($all[$d] ?? null) ? $all[$d] : null;
                if ($reload || !$measured($d, $e) || $needsRad($d, $e)) $needed[] = $d;
            }
        }
        $chunks = self::archiveChunks($needed);
        if (!$reload) $chunks = array_slice($chunks, 0, self::CHUNKS_PER_SYNC);
        $archiveFrom = $chunks[0][0] ?? null;

        // v3.4.0 (N1020) — erst alles abrufen (Archiv, Vorhersage, Klimanormal),
        // dann sperren und schreiben: Bis v3.3 hielt der Abgleich die
        // Schreibsperre für die ganze Wartezeit auf Open-Meteo (bis zu 120 s).
        // v3.14.0 (Paket C4b) — auch über alle Stücke: Die Sperre hält bis zum Ende der Anfrage, darum schreibt der
        // Abgleich erst nach dem letzten Abruf, dann alles Gelungene samt Fortschritt. Nach dem ersten Fehler fragt er
        // kein weiteres Stück.
        $archiveRows = 0; $archiveError = null; $archiveCode = null;
        $res = null; $asked = []; $archiveRequests = 0; $noDays = null;
        foreach ($chunks as [$cFrom, $cTo]) {
            $part = $this->weather->fetchArchive($lat, $lon, $cFrom, $cTo);
            $archiveRequests++;
            $res ??= ['data' => []];
            if (!empty($part['skipped'])) { $res = $part; break; }   // ET_WEATHER=off: die Vorhersage meldet es unten (C5)
            // ein Stück ohne Tage hält die übrigen nicht auf: Im Abruf am Stück fehlten solche Tage einfach
            if (($part['error_code'] ?? null) === 'noDays') { $noDays = $part; $asked[] = [$cFrom, $cTo]; continue; }
            if (($part['error'] ?? null) !== null) { $res = ['data' => $res['data']] + $part; break; }
            $res['data'] += is_array($part['data'] ?? null) ? $part['data'] : [];
            $asked[] = [$cFrom, $cTo];
        }
        // ein Fehler `noDays` wie bisher erst, wenn kein Stück einen Tag brachte
        if ($noDays !== null && $res['data'] === [] && ($res['error'] ?? null) === null) $res = ['data' => []] + $noDays;
        // Vorhersage (und die jüngsten Tage): nur wo kein Messwert steht.
        $forecast = $this->weather->fetchForecast($lat, $lon, 14, 7);
        // v3.14.0 (Paket C4a) — nach 429 vom Archiv fragt der Abgleich das Klimanormal nicht (derselbe Dienst)
        $archiveLimited = ($res['error_code'] ?? null) === WeatherService::RATE_LIMITED ? $res : null;
        $climateFetch = $this->fetchClimateNormal($lat, $lon, $meta, $archiveRequests, $archiveLimited);
        // v3.14.0 (Paket C5) — die Quelle ist gesperrt (ET_WEATHER=off, WeatherService::off): kein Fehler, nichts
        // geschrieben, auch kein `last_sync_date` (sonst wartete der Auto-Abgleich nach dem Entsperren bis morgen)
        if (!empty($forecast['skipped'])) return ['skipped' => true, 'reason' => (string)($forecast['reason'] ?? '')];

        $this->store->lock();
        $radiationRows = 0;
        if ($res !== null) {
            $archiveError = $this->weatherError($res);
            $archiveCode = $res['error_code'] ?? null;
            $archiveRows = $this->bulkUpsert($res['data'] ?? [], 'archive',
                fn(string $d, ?array $e): bool => $reload
                    ? !in_array($e['source'] ?? null, ['csv', 'manual'], true)
                    : !$measured($d, $e));
            // v3.13.0 (Paket sonne) — Einstrahlung an gemessenen Tagen nachtragen, Temperaturen unverändert
            $radiationRows = $this->addRadiation($res['data'] ?? []);
            // v3.14.0 (Paket C4b) — gefragt bis zum Ende des letzten gelungenen Stücks
            if (($res['data'] ?? []) !== []) $radChecked = self::radiationRange($radChecked, (string)$archiveFrom, $asked[count($asked) - 1][1], $res['data']);
            $radMissing = self::missingRuns($radMissing, $radChecked, $asked, $this->all(), $measured);
        }
        $forecastRows = $this->bulkUpsert($forecast['data'] ?? [], 'forecast',
            fn(string $d, ?array $e): bool => !$measured($d, $e) || ($e['source'] ?? null) === 'forecast');

        $climate = $this->saveClimateNormal($climateFetch, $lat, $lon);

        $all = $this->all();
        $measuredUntil = null; $forecastUntil = null;
        foreach ($all as $d => $e) {
            if ($measured((string)$d, $e)) $measuredUntil = max($measuredUntil ?? '', (string)$d);
            elseif (($e['source'] ?? null) === 'forecast' || !isset($e['source'])) $forecastUntil = max($forecastUntil ?? '', (string)$d);
        }

        // v3.14.0 (Paket C4) — Erfolg heißt: kein Fehler in Archiv, Vorhersage und Klimanormal. Nach 429 wartet der
        // Abgleich bis `retry_at` der Quelle (der späteste), nach einem anderen Fehler BACKOFF_FIRST, je weiterem Fehler in
        // Folge doppelt so lang, höchstens BACKOFF_MAX.
        $failures = array_filter([$res, $forecast, $climateFetch['res'] ?? null], fn($r) => is_array($r) && ($r['error'] ?? null) !== null);
        $limitedUntil = null;
        foreach ($failures as $r) {
            $at = ($r['error_code'] ?? null) === WeatherService::RATE_LIMITED && is_string($r['retry_at'] ?? null) ? strtotime($r['retry_at']) : false;
            if ($at !== false && ($limitedUntil === null || $at > (int)strtotime($limitedUntil))) $limitedUntil = $r['retry_at'];
        }
        $failedSyncs = $failures === [] ? 0 : (int)($meta['failed_syncs'] ?? 0) + 1;
        $retry = $limitedUntil;
        if ($retry === null && $failedSyncs > 0) {
            $wait = min(self::BACKOFF_MAX, self::BACKOFF_FIRST * 2 ** min(10, $failedSyncs - 1));
            $retry = date('c', (int)(ceil(($now + $wait) / 60) * 60));
        }

        $prev = $meta;
        $meta = [
            'last_sync_at'    => date('c', $now),
            // v3.14.0 (Paket C4) — nur nach Erfolg (bis v3.13 auch nach einem Fehler: Der automatische Abgleich wartete
            // dann bis zum nächsten Tag, und ein Fehler wiederholte am Tag danach alle Abrufe)
            'last_sync_date'  => $failures === [] ? $today : ($prev['last_sync_date'] ?? null),
            'measured_until'  => $measuredUntil,
            'forecast_until'  => $forecastUntil,
            'archive_error'   => $archiveError,
            'archive_error_code'  => $archiveCode,
            'forecast_error'  => $this->weatherError($forecast),
            'forecast_error_code' => $forecast['error_code'] ?? null,
            'climate_normal'  => $climate,
        ];
        if ($radChecked !== null) $meta['radiation_checked'] = $radChecked;   // v3.13.0 (Paket sonne)
        // v3.14.0 (Paket C4, additiv) — Tage ohne Einstrahlung im Archiv, Rückzug, Fortschritt des Klimanormals
        if ($radMissing !== []) $meta['radiation_missing'] = $radMissing;
        $meta['rate_limited'] = $limitedUntil !== null;
        $meta['retry_at'] = $retry;
        if ($failedSyncs > 0) $meta['failed_syncs'] = $failedSyncs;
        $progress = $climateFetch['progress'] ?? null;
        if (is_array($progress) && count($progress['years']) < (int)($climateFetch['years_total'] ?? 0)) $meta['climate_normal_progress'] = $progress;
        $this->store->write(self::META_FILE, $meta);

        return [
            'imported'        => $archiveRows + $forecastRows,
            'archive_rows'    => $archiveRows,
            'forecast_rows'   => $forecastRows,
            'archive_range'   => $archiveFrom !== null ? "$archiveFrom.." . $chunks[count($chunks) - 1][1] : null,
            'archive_error'   => $archiveError,
            'archive_error_code'  => $archiveCode,
            'forecast_error'  => $this->weatherError($forecast),
            'forecast_error_code' => $forecast['error_code'] ?? null,
            'measured_until'  => $measuredUntil,
            'forecast_until'  => $forecastUntil,
            'climate_normal'  => $climate,
            // v3.13.0 (Paket sonne, additiv) — gemessene Tage, die ihre Einstrahlung nachgetragen bekamen
            'radiation_rows'  => $radiationRows,
            // v3.14.0 (Paket C4a, additiv) — zu viele Anfragen (429) und ab wann wieder gefragt wird
            'rate_limited'    => $limitedUntil !== null,
            'retry_at'        => $retry,
        ];
    }

    /**
     * v3.14.0 (Paket C4) — Stand für die Seite Wetterdaten: Wartet der Abgleich nach 429 (`rate_limited`), und bis wann
     * (`retry_at`, nur solange es in der Zukunft liegt).
     *
     * @return array{last_sync_at:?string,last_sync_date:?string,rate_limited:bool,retry_at:?string}
     */
    public function syncStatus(): array
    {
        $m = $this->meta();
        $retry = self::pendingRetry($m, $this->now());
        return [
            'last_sync_at'   => is_string($m['last_sync_at'] ?? null) ? $m['last_sync_at'] : null,
            'last_sync_date' => is_string($m['last_sync_date'] ?? null) ? $m['last_sync_date'] : null,
            'rate_limited'   => $retry !== null && !empty($m['rate_limited']),
            'retry_at'       => $retry,
        ];
    }

    /** v3.14.0 (Paket C4) — `retry_at` des Stands, solange es in der Zukunft liegt; sonst null. */
    private static function pendingRetry(array $meta, int $now): ?string
    {
        $r = $meta['retry_at'] ?? null;
        if (!is_string($r) || ($ts = strtotime($r)) === false || $ts <= $now) return null;
        return $r;
    }

    /**
     * v3.14.0 (Paket C4b) — Abrufe des Archivs für die Tage, die es braucht: Tage mit höchstens MERGE_GAP_DAYS Abstand
     * in einem Abruf, jeder Abruf höchstens ein Kalenderjahr. So holt ein Bestand ohne Einstrahlung seine Jahre einzeln,
     * und ein einzelner Tag mitten in schon gefragten Jahren kostet einen Abruf nur für sich.
     *
     * @param list<string> $days aufsteigend
     * @return list<array{0:string,1:string}>
     */
    public static function archiveChunks(array $days): array
    {
        $runs = [];
        foreach ($days as $d) {
            $n = count($runs);
            $gap = $n > 0 ? (int)round((strtotime($d . ' 12:00') - strtotime($runs[$n - 1][1] . ' 12:00')) / 86400) : null;
            if ($gap !== null && $gap <= self::MERGE_GAP_DAYS) $runs[$n - 1][1] = $d;
            else $runs[] = [$d, $d];
        }
        $chunks = [];
        foreach ($runs as [$a, $b]) {
            for ($y = (int)substr($a, 0, 4); $y <= (int)substr($b, 0, 4); $y++) {
                $chunks[] = [max($a, sprintf('%04d-01-01', $y)), min($b, sprintf('%04d-12-31', $y))];
            }
        }
        return $chunks;
    }

    /**
     * v3.14.0 (Paket C4b) — Zeiträume `[[von, bis], …]` aus dem Stand, ungültige verworfen.
     *
     * @return list<array{0:string,1:string}>
     */
    private static function runs(mixed $raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $r) {
            if (is_array($r) && Dates::isIsoDate($r[0] ?? null) && Dates::isIsoDate($r[1] ?? null) && $r[0] <= $r[1]) {
                $out[] = [(string)$r[0], (string)$r[1]];
            }
        }
        return $out;
    }

    /** @param list<array{0:string,1:string}> $runs */
    private static function inRuns(string $d, array $runs): bool
    {
        foreach ($runs as [$a, $b]) if ($d >= $a && $d <= $b) return true;
        return false;
    }

    /**
     * v3.14.0 (Paket C4b) — Tage, für die das Archiv gefragt wurde und keine Einstrahlung hatte: gemessen und nach dem
     * Abruf weiter ohne `rad`, innerhalb von `radiation_checked`. Nur sie fragt der nächste Abgleich nicht wieder; ein
     * Tag, der später ohne Einstrahlung dazukommt, steht nicht darin.
     *
     * @param list<array{0:string,1:string}> $prev
     * @param list<array{0:string,1:string}> $asked gelungene Abrufe dieses Abgleichs
     * @param array<string,mixed> $all Temperaturen nach dem Schreiben
     * @return list<array{0:string,1:string}>
     */
    private static function missingRuns(array $prev, ?array $checked, array $asked, array $all, \Closure $measured): array
    {
        if ($checked === null || !isset($checked['from'], $checked['to'])) return [];
        $next = fn(string $d): string => date('Y-m-d', (int)strtotime($d . ' +1 day'));
        $days = [];
        foreach ($prev as [$a, $b]) for ($d = $a; $d <= $b; $d = $next($d)) $days[$d] = true;
        foreach ($asked as [$a, $b]) {
            for ($d = $a; $d <= $b; $d = $next($d)) {
                $e = is_array($all[$d] ?? null) ? $all[$d] : null;
                if ($e !== null && $measured($d, $e) && self::radValue($e['rad'] ?? null) === null) $days[$d] = true;
                else unset($days[$d]);
            }
        }
        ksort($days);
        $out = [];
        foreach (array_keys($days) as $d) {
            $d = (string)$d;
            if ($d < (string)$checked['from'] || $d > (string)$checked['to']) continue;
            $n = count($out);
            if ($n > 0 && $next($out[$n - 1][1]) === $d) $out[$n - 1][1] = $d;
            else $out[] = [$d, $d];
        }
        return $out;
    }

    /**
     * v3.13.0 (Paket sonne) — trägt die Einstrahlung an gemessenen Tagen nach, die noch keine haben (Bestand von
     * vor v3.13.0, CSV, Hand). Temperaturen und Quelle bleiben, wie sie sind (Lektion 36).
     *
     * @param array<string,mixed> $entries Archivwerte je Tag
     */
    private function addRadiation(array $entries): int
    {
        $all = $this->all();
        $n = 0;
        foreach ($entries as $date => $vals) {
            if (!is_string($date) || !is_array($vals) || !is_array($all[$date] ?? null)) continue;
            if (($all[$date]['source'] ?? null) === 'forecast' || self::radValue($all[$date]['rad'] ?? null) !== null) continue;
            $rad = self::radValue($vals['rad'] ?? null);
            if ($rad === null) continue;
            $all[$date]['rad'] = $rad;
            $n++;
        }
        if ($n > 0) $this->store->write('temperatures.json', $all);
        return $n;
    }

    /**
     * v3.13.0 (Paket sonne) — Zeitraum, für den das Archiv schon nach der Einstrahlung gefragt wurde. Er reicht bis
     * zum letzten Tag, für den es eine lieferte (ein jüngerer Tag ohne kommt beim nächsten Abgleich wieder dran);
     * liefert es gar keine, bis zum Ende des Abrufs. Ein Abruf, der an den alten Zeitraum anschließt, verlängert ihn.
     *
     * @param array{from?:string,to?:string}|null $prev
     * @param array<string,mixed> $data
     * @return array{from:string,to:string}
     */
    private static function radiationRange(?array $prev, string $from, string $end, array $data): array
    {
        $last = null;
        foreach ($data as $d => $v) {
            if (is_array($v) && self::radValue($v['rad'] ?? null) !== null && ($last === null || (string)$d > $last)) $last = (string)$d;
        }
        $to = $last ?? $end;
        if ($prev !== null && isset($prev['from'], $prev['to'])
            && $from <= date('Y-m-d', (int)strtotime((string)$prev['to'] . ' +1 day')) && $to >= (string)$prev['from']) {
            return ['from' => min($from, (string)$prev['from']), 'to' => max($to, (string)$prev['to'])];
        }
        return ['from' => $from, 'to' => $to];
    }

    /** @return array<string,mixed> Zustand des letzten Syncs */
    public function meta(): array
    {
        $m = $this->store->read(self::META_FILE, []);
        return is_array($m) ? $m : [];
    }

    /**
     * Ist der Eintrag ein Messwert (Archiv, CSV, Hand)? Einträge ohne Quelle
     * stammen aus der Zeit vor v2.8.0: jenseits des Archivhorizonts können
     * sie nur Vorhersagen sein, davor gelten sie als gemessen.
     */
    public static function isMeasured(string $date, ?array $entry, string $horizon): bool
    {
        if ($entry === null) return false;
        $source = $entry['source'] ?? null;
        if ($source === null) return $date <= $horizon;
        return $source !== 'forecast';
    }

    /** Frühestes Datum einer Ablesung oder Lieferung über alle Verbrauchsarten. */
    public function earliestDataDate(): ?string
    {
        $min = null;
        foreach (Utilities::keys() as $u) {
            foreach (['readings.json', 'deliveries.json'] as $file) {
                $rows = $this->store->read("$u/$file", []);
                if (!is_array($rows)) continue;
                foreach ($rows as $r) {
                    $d = $r['date'] ?? null;
                    if (!Dates::isIsoDate($d) || !empty($r['is_future'])) continue;
                    if ($min === null || $d < $min) $min = $d;
                }
            }
        }
        return $min;
    }

    /**
     * Holt das Klimanormal, wenn es fehlt oder veraltet ist (ohne zu schreiben).
     *
     * v3.14.0 (Paket C4b) — Ein neues Normal bleibt ein Abruf über dreißig Jahre (`compute` braucht alle Tagesmittel).
     * Der Nachtrag zu einem gespeicherten (`lacksOnlyRadiation`) kommt in Jahresstücken: je Jahr die Summen, die die
     * Rechnung braucht (ClimateNormalService::yearSums), gesammelt in `weather_sync.json` über mehrere Abgleiche, je
     * Abgleich so viele Jahre, wie nach dem Archiv von CHUNKS_PER_SYNC übrig sind. Nach 429 vom Archiv (`$blocked`)
     * fragt es nicht.
     *
     * @param int $used Abrufe des Archivs in diesem Abgleich
     * @return array{res:array<string,mixed>, period:array<string,string>, radiation_only:bool, progress?:array<string,mixed>, years_total?:int}|null
     *         null: vorhanden oder ohne Normaldienst
     */
    private function fetchClimateNormal(float $lat, float $lon, array $meta = [], int $used = 0, ?array $blocked = null): ?array
    {
        if ($this->climate === null || !$this->climate->isStale(round($lat, 2), round($lon, 2))) return null;
        $period = ClimateNormalService::period();
        // v3.13.0 (Paket sonne) — fehlt nur die Einstrahlung, ergänzt derselbe Abruf sie für die dreißig Jahre des
        // gespeicherten Normals; seine Heizgradtage bleiben (saveClimateNormal)
        $radOnly = $this->climate->lacksOnlyRadiation(round($lat, 2), round($lon, 2));
        $stored = $radOnly ? ($this->climate->get()['period'] ?? null) : null;
        if (is_array($stored) && is_string($stored['from'] ?? null) && is_string($stored['to'] ?? null)) {
            $period = ['from' => $stored['from'], 'to' => $stored['to']];
        }
        $progress = $radOnly ? self::normalProgress($meta['climate_normal_progress'] ?? null, $lat, $lon, $period) : null;
        $years = range((int)substr($period['from'], 0, 4), (int)substr($period['to'], 0, 4));
        $chunked = $radOnly ? ['progress' => $progress, 'years_total' => count($years)] : [];
        if ($blocked !== null) {
            $res = ['data' => [], 'error' => $blocked['error'] ?? null, 'error_code' => $blocked['error_code'] ?? null,
                    'http_code' => $blocked['http_code'] ?? null, 'retry_at' => $blocked['retry_at'] ?? null];
            return ['res' => $res, 'period' => $period, 'radiation_only' => $radOnly] + $chunked;
        }
        if (!$radOnly) {
            return ['res' => $this->weather->fetchArchiveMeans($lat, $lon, $period['from'], $period['to']), 'period' => $period, 'radiation_only' => $radOnly];
        }
        $res = ['data' => [], 'rad' => [], 'error' => null];
        $todo = array_values(array_filter($years, fn(int $y): bool => !isset($progress['years'][$y])));
        foreach (array_slice($todo, 0, max(0, self::CHUNKS_PER_SYNC - $used)) as $y) {
            $part = $this->weather->fetchArchiveMeans($lat, $lon, max($period['from'], sprintf('%04d-01-01', $y)), min($period['to'], sprintf('%04d-12-31', $y)));
            if (!empty($part['skipped'])) { $res = $part; break; }   // ET_WEATHER=off (C5)
            // ein Jahr ohne Tage zählt wie im Abruf am Stück: es trägt nichts bei
            if (($part['data'] ?? []) === [] && ($part['error_code'] ?? null) !== 'noDays') { $res = ['data' => $res['data'], 'rad' => $res['rad']] + $part; break; }
            $means = is_array($part['data'] ?? null) ? $part['data'] : [];
            $rad = is_array($part['rad'] ?? null) ? $part['rad'] : [];
            $progress['years'][$y] = ClimateNormalService::yearSums($means, $rad)[$y] ?? ClimateNormalService::EMPTY_YEAR;
            $res['data'] += $means;
            $res['rad'] += $rad;
        }
        // Alle Jahre ohne einen Tag: wie der Abruf am Stück ein Fehler, und das Sammeln beginnt von vorn
        if (count($progress['years']) === count($years) && ClimateNormalService::yearSumsEmpty($progress['years'])) {
            $res = ['data' => [], 'error' => 'no usable days', 'error_code' => 'noDays'];
            $progress['years'] = [];
        }
        return ['res' => $res, 'period' => $period, 'radiation_only' => true, 'progress' => $progress, 'years_total' => count($years)];
    }

    /**
     * v3.14.0 (Paket C4b) — Fortschritt des Nachtrags aus dem Stand; gilt nur für denselben Ort (gerundet) und dieselbe
     * Referenzperiode, sonst beginnt er von vorn.
     *
     * @param array{from:string,to:string} $period
     * @return array{latitude:float,longitude:float,period:array{from:string,to:string},years:array<int,array<string,mixed>>}
     */
    private static function normalProgress(mixed $raw, float $lat, float $lon, array $period): array
    {
        $fresh = ['latitude' => round($lat, 2), 'longitude' => round($lon, 2), 'period' => $period, 'years' => []];
        if (!is_array($raw) || !is_array($raw['years'] ?? null) || !is_array($raw['period'] ?? null)
            || ($raw['period']['from'] ?? null) !== $period['from'] || ($raw['period']['to'] ?? null) !== $period['to']
            || abs((float)($raw['latitude'] ?? 999) - round($lat, 2)) > 1e-6 || abs((float)($raw['longitude'] ?? 999) - round($lon, 2)) > 1e-6) {
            return $fresh;
        }
        foreach ($raw['years'] as $y => $v) {
            if (is_array($v) && preg_match('/^\d{4}$/', (string)$y)) $fresh['years'][(int)$y] = $v;
        }
        return $fresh;
    }

    /**
     * Speichert ein abgerufenes Klimanormal.
     * @param array{res:array<string,mixed>, period:array<string,string>}|null $fetched aus fetchClimateNormal()
     * @return array<string,mixed>|null Zusammenfassung oder null ohne Normaldienst
     */
    private function saveClimateNormal(?array $fetched, float $lat, float $lon): ?array
    {
        if ($this->climate === null) return null;
        if ($fetched === null) return ['status' => 'present'] + ($this->climate->summary() ?? []);
        $res = $fetched['res'];
        // v3.14.0 (Paket C4b) — Nachtrag in Jahresstücken: gescheitert ist er nur, wenn in diesem Abgleich ein Stück
        // scheiterte; vor dem letzten Jahr ist er `in_progress`, das Normal bleibt bis dahin ohne `rad_month` nutzbar
        $progress = is_array($fetched['progress'] ?? null) ? $fetched['progress'] : null;
        $partial = $progress !== null ? ['years_done' => count($progress['years']), 'years_total' => (int)$fetched['years_total']] : [];
        if ($progress !== null ? ($res['error'] ?? null) !== null : ($res['data'] ?? []) === []) {
            return ['status' => 'failed', 'error' => $this->weatherError($res), 'error_code' => $res['error_code'] ?? null] + $partial + ($this->climate->summary() ?? []);
        }
        if ($progress !== null && $partial['years_done'] < $partial['years_total']) {
            return ['status' => 'in_progress', 'radiation_only' => true] + $partial + ($this->climate->summary() ?? []);
        }
        $rad = is_array($res['rad'] ?? null) ? $res['rad'] : [];
        $stored = !empty($fetched['radiation_only']) ? $this->climate->get() : null;
        if ($stored !== null) {
            // v3.13.0 (Paket sonne) — nur die Einstrahlung ergänzen (die Heizgradtage bleiben, Lektion 36)
            // v3.13.0 (Paket waermepumpe, E2) — und den Trend der Temperatur aus denselben Tagesmitteln
            // v3.14.0 (Paket C4b) — aus den Jahressummen aller Stücke, byte-gleich zum Abruf am Stück
            $this->climate->save(ClimateNormalService::withYearSums($stored, $progress['years'] ?? ClimateNormalService::yearSums(is_array($res['data'] ?? null) ? $res['data'] : [], $rad)));
            return ['status' => 'fetched', 'radiation_only' => true] + ($this->climate->summary() ?? []);
        }
        $this->climate->save(ClimateNormalService::compute($res['data'], $lat, $lon, $fetched['period'], $rad));
        return ['status' => 'fetched'] + ($this->climate->summary() ?? []);
    }

    private function parseNum(string $s): ?float
    {
        $s = trim($s);
        if ($s === '') return null;
        $s = str_replace(',', '.', $s);
        return is_numeric($s) ? (float)$s : null;
    }
}
