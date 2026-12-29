<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;
use Energietracker\Support\LocalizedException;

/**
 * F1009 — Push-Ingest für externe Datenlieferanten (Home Assistant).
 *
 * Ein dedizierter, idempotenter Eingang für Zählerstände. Im Gegensatz zur
 * UI-Route `POST /api/utility/{utility}/readings` (legt immer eine neue
 * Ablesung an) macht der Ingest ein **Upsert pro (Zähler, Datum)**: ein
 * erneuter Push am selben Tag (typisch: HA-Automation um 23:55, plus manueller
 * Test) aktualisiert den vorhandenen Wert, statt Duplikate zu erzeugen.
 *
 * Zählerzuordnung: das Feld `meter` wird zuerst als `external_id` (HA-Alias)
 * aufgelöst, danach als interne Meter-ID. So funktionieren beide Schreibweisen.
 *
 * Delivery-Utilities (Heizöl/Pellets) arbeiten mit Lieferungen statt
 * Ablesungen und werden hier bewusst abgelehnt.
 */
final class IngestService
{
    public function __construct(
        private MeterService $meters,
        private ReadingService $readings,
        private I18nService $i18n,
        private ?JsonStore $store = null,   // v3.1.0 — Stapel schreiben einmal je Datei
        private ?IntervalService $intervals = null,   // v3.3.0 (F1021) — Stände mit Zeitstempel
    ) {}

    /** v3.14.0 — Stände, solange ein Beispielhaushalt geladen ist (IngestHold); ohne ihn wie bisher. */
    private ?IngestHold $hold = null;

    public function attachHold(IngestHold $hold): void
    {
        $this->hold = $hold;
    }

    /**
     * v3.9.0 (F1032) — Zähler über Zählernummer und Zählwerk: `meter` ist dann die
     * Nummer auf dem Gerät (Seriennummer des eingebauten Geräts), `obis` die
     * Kennzahl (etwa 1.8.1). Für Lesekopf-Sensoren, die je Zählwerk einen Wert
     * liefern. Eindeutig oder gar nicht: Passt mehr als ein Zähler, keiner.
     */
    private function byRegister(string $utility, string $serial, mixed $obis): ?array
    {
        $key = MeterService::obisKey(is_string($obis) ? $obis : null);
        if ($key === null || $serial === '') return null;
        $norm = fn(string $s): string => strtolower(preg_replace('/[\s.\-\/]/', '', $s) ?? '');
        $hits = [];
        foreach ($this->meters->list($utility) as $m) {
            if (MeterService::obisKey($m['obis'] ?? null) !== $key) continue;
            foreach ($m['devices'] ?? [] as $d) {
                if (empty($d['removed_on']) && $norm((string)($d['serial'] ?? '')) !== '' && $norm((string)$d['serial']) === $norm($serial)) { $hits[] = $m; break; }
            }
        }
        return count($hits) === 1 ? $hits[0] : null;
    }

    /**
     * @param array{utility?:string, meter?:string, meter_id?:string,
     *              value?:mixed, counter?:mixed, date?:string} $input
     * @return array{status:string, utility:string, meter_id:string,
     *               date:string, counter:float, reading_id:string}
     */
    public function ingest(array $input): array
    {
        // v3.12.0 — eine Liste statt Text (utility, meter, date, timestamp) ergab bisher 500
        \Energietracker\Support\Input::assertTexts($input, ['utility', 'meter', 'meter_id', 'date', 'timestamp', 'obis']);
        \Energietracker\Support\Input::assertTexts($input, ['day']);   // v3.15.0 (B-12)
        // v3.15.0 (B-12, E22) — `"day": "midnight"`: Der Wert ist der Stand zu Beginn des Tags, dessen Mitternacht ihm am
        // nächsten liegt, nur im Fenster [22:00, 02:00) Ortszeit; `date` gewinnt dann nicht. Ohne das Feld wie bisher.
        $dayRaw = trim((string)($input['day'] ?? ''));
        if ($dayRaw !== '' && $dayRaw !== self::DAY_MIDNIGHT) {
            throw new LocalizedException('errors.common.valueInvalid', ['field' => 'day', 'value' => mb_substr($dayRaw, 0, 40)], 'ingest day');
        }
        $midnight = $dayRaw === self::DAY_MIDNIGHT;
        if ($midnight && trim((string)($input['timestamp'] ?? '')) === '') {
            throw new LocalizedException('errors.ingest.dayNeedsTimestamp', [], 'ingest day without timestamp');
        }
        $utility = (string)($input['utility'] ?? '');
        if ($utility === '' || !Utilities::exists($utility)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.ingest.unknownUtility', ['utility' => $utility]));
        }
        if (Utilities::isDelivery($utility)) {
            throw new \InvalidArgumentException(
                $this->i18n->t('errors.ingest.deliveryNotSupported', ['utility' => $utility])
            );
        }

        // Zählerwert: `value` (HA-freundlich) oder `counter` (interne Bezeichnung).
        $rawValue = $input['value'] ?? $input['counter'] ?? null;
        if ($rawValue === null || $rawValue === '') {
            throw new \InvalidArgumentException($this->i18n->t('errors.ingest.valueMissing'));
        }
        // v3.12.0 — ein Wert, der da ist, aber keine Zahl (etwa „31002,5“ mit Komma), meldet die Ursache
        // (errors.reading.counterInvalid) statt „Wert fehlt“; Skripte in Home Assistant werten den Code aus
        if (is_bool($rawValue) || !is_numeric($rawValue)) {
            throw new \Energietracker\Support\LocalizedException('errors.reading.counterInvalid',
                ['value' => is_scalar($rawValue) ? mb_substr((string)$rawValue, 0, 40) : gettype($rawValue)], 'ingest value not numeric');
        }
        $value = (float)$rawValue;

        // v3.3.0 (F1021) — `timestamp` (ISO 8601 mit Zone): der Stand zu genau
        // diesem Zeitpunkt; daraus Verbrauch je Viertelstunde. Ohne `date` gilt
        // der Tag des Zeitstempels in der Zeitzone der Installation.
        $at = null;
        $tsRaw = trim((string)($input['timestamp'] ?? ''));
        if ($tsRaw !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $tsRaw)) {
                throw new \Energietracker\Support\LocalizedException('errors.ingest.timestampFormat', ['timestamp' => mb_substr($tsRaw, 0, 40)], 'ingest timestamp');
            }
            try { $at = new \DateTimeImmutable($tsRaw); } catch (\Exception) {
                throw new \Energietracker\Support\LocalizedException('errors.ingest.timestampFormat', ['timestamp' => mb_substr($tsRaw, 0, 40)], 'ingest timestamp');
            }
            if (trim((string)($input['date'] ?? '')) === '' && $this->intervals !== null) {
                $input['date'] = $at->setTimezone($this->intervals->tz())->format('Y-m-d');
            }
        }
        // v3.15.0 (B-12) — mit `day: midnight` bestimmt der Zeitstempel den Tag (oder keinen: außerhalb des Fensters)
        $window = $midnight && $at !== null ? self::midnightWindow($at, $this->tz()) : null;
        if ($midnight) $input['date'] = $window['date'] ?? $at->setTimezone($this->tz())->format('Y-m-d');

        // Datum: optional, Default heute. Akzeptiert YYYY-MM-DD; ein voller
        // ISO-Zeitstempel (HA `now().isoformat()`) wird auf das Datum gekürzt.
        $date = trim((string)($input['date'] ?? ''));
        if ($at !== null && $date === '') $date = $at->format('Y-m-d');
        if ($date === '') {
            $date = date('Y-m-d');
        } else {
            if (strlen($date) > 10) $date = substr($date, 0, 10);
            // v2.5.3 — kalendergültig statt nur das Muster: `2025-13-01` wurde
            // bisher angenommen und legte danach jede Auswertung lahm.
            if (!Dates::isIsoDate($date)) {
                throw new \InvalidArgumentException($this->i18n->t('errors.ingest.dateFormat', ['date' => $date]));
            }
        }

        // Zähler auflösen: erst Alias (external_id), dann interne ID.
        $meterRef = trim((string)($input['meter'] ?? $input['meter_id'] ?? ''));
        if ($meterRef === '') {
            throw new \InvalidArgumentException($this->i18n->t('errors.ingest.meterMissing'));
        }
        // v3.14.0 — ein Beispielhaushalt ist geladen: Der Zähler gehört zum eigenen Haus, das gerade im Stand davor liegt.
        // Geprüft ist alles außer dem Zähler; der Stand wartet dort (IngestHold) und kommt mit „Zum Stand davor“ ins eigene
        // Haus. Antwort `status: held` (202), damit Home Assistant keinen Fehler meldet und nichts verloren geht.
        if ($this->hold !== null && $this->hold->active()) {
            $this->hold->hold($input, $date);
            return ['status' => 'held', 'utility' => $utility, 'meter' => $meterRef, 'date' => $date, 'counter' => $value, 'held' => true];
        }
        $meter = $this->meters->getByExternalId($utility, $meterRef)
            ?? $this->meters->get($utility, $meterRef)
            ?? $this->byRegister($utility, $meterRef, $input['obis'] ?? null);
        if (!$meter) {
            throw new \InvalidArgumentException(
                $this->i18n->t('errors.ingest.meterNotFound', ['meter' => $meterRef, 'utility' => $utility])
            );
        }
        // v3.1.0 (H3, B2) — ein Zähler mit Verbrauch je Zeitraum nimmt keine Stände an
        if (($meter['capture'] ?? 'counter') === 'period') {
            throw new \Energietracker\Support\LocalizedException('errors.ingest.periodMeter', ['meter' => $meterRef], 'ingest to period meter');
        }
        $meterId = (string)$meter['id'];
        // v3.15.0 (B-12) — ein Stand eines Pushs vor Mitternacht, dessen Tag inzwischen begonnen hat, zählt jetzt
        $this->readings->settleMidnight($utility, $meterId);

        // Upsert-by-date: existiert schon eine Ablesung dieses Zählers am
        // selben Tag, wird sie aktualisiert; sonst neu angelegt.
        // v3.13.0 (K2d) — gesucht unter allem Gespeicherten: Ein Stand desselben Tags, den die Rechnung auslässt
        // (etwa 10³⁰⁰ aus einer älteren Version), wird ersetzt statt verdoppelt
        $existing = ReadingService::onDay($this->readings->stored($utility, $meterId), $date);
        $readings = $this->readings->list($utility, $meterId);
        // v3.15.0 (B-12) — mit `day: midnight` schreibt nur ein Push im Fenster, und nur, wenn er näher an Mitternacht liegt
        // als der gespeicherte Stand des Tags (bei Gleichstand der spätere); sonst füttert er nur die Viertelstunden
        $touch = !$midnight || ($window !== null && ($existing === null || self::pushWins($window['offset'], self::storedOffset($existing))));

        // v2.6.0 — Ein Stand unter dem letzten desselben Geräts wird
        // angenommen, aber als verdächtig markiert: Die Antwort bleibt 201 bzw.
        // 200 (keine Home-Assistant-Automation bricht), die Rechnung übergeht
        // ihn und zeigt eine Warnung, bis er bestätigt oder gelöscht ist.
        // Typischer Auslöser: ein nicht verfügbarer Sensor, den eine alte
        // Vorlage mit `float(0)` zur 0 machte.
        // v3.15.0 (#111) — das Gerät nach Tag und Stand wie beim Speichern (MeterService::deviceFor): Ein Wert am Tauschtag
        // nahe dem Endstand ist ein Stand des alten Zählers und wird mit dessen letztem verglichen
        $device = MeterService::deviceFor($meter, $date, $value);
        $deviceId = is_scalar($device['id'] ?? null) ? (string)$device['id'] : null;
        // v3.15.0 (B-12) — mit `day: midnight` ist der Stand des Tags der zu Beginn des Tags: verglichen wird mit dem Stand davor
        // (Vortag und früher), nicht mit dem Stand desselben Tags, den der Push ersetzen kann. Der ist vielleicht später gemessen
        // (01:30 angekommen vor 23:58), ein früher gemessener, niedrigerer Wert ist kein fallender Zähler. Bis dahin hing so das
        // Ergebnis an der Reihenfolge der Ankunft: 23:58 galt als Verdacht, und jeder weitere Push im Fenster ersetzte ihn.
        $previous = $this->previousOnSameDevice($readings, $deviceId, $midnight ? (new \DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d') : $date);
        // v3.14.0 — mit Zeitstempel zählt auch der Stützwert der Viertelstunden als voriger Stand (withSample)
        if ($at !== null) $previous = $this->withSample($previous, $utility, $meterId, $deviceId, $date, $at->getTimestamp());
        // Ein Überlauf des Zählwerks (99.998 → 12) mit gepflegter Stellenzahl
        // ist kein Verdacht — die Verbrauchsrechnung zählt ihn richtig.
        $suspect  = $previous !== null && $value < (float)$previous['counter']
            && ConsumptionService::rolloverAmount((float)$previous['counter'], $value, $device) === null;

        // v3.13.0 — erst die Ablesung (sie prüft Stand und Tag), dann die Viertelstunden. Bisher setzte der Weg
        // den Stützwert und verteilte Viertelstunden, bevor die Prüfung des Stands warf: Ein abgewiesener Stand
        // (400, etwa negativ oder über 10¹²) hinterließ trotzdem einen Stützwert, und die Viertelstunde davor
        // bzw. danach bekam die Differenz zum Störwert.
        // v3.15.0 (B-12) — mit `day: midnight` und ohne Ablesung (verliert im Fenster, liegt außerhalb): nur die Viertelstunden
        if (!$touch) return $this->untouched($utility, $meterId, $date, $value, $existing, $window, $suspect, $previous, $at, $deviceId);
        // v3.15.0 (B-12) — mit `day: midnight` dazu die Uhrzeit des Werts (Ortszeit)
        $tod = $midnight ? ['time_of_day' => $window['time']] : [];
        if ($existing !== null) {
            $saved = $this->readings->update($utility, (string)$existing['id'], [
                'counter'    => $value,
                'is_suspect' => $suspect,
                'source'     => 'ingest',
            ] + $tod);
            $status = 'updated';
        } else {
            $saved = $this->readings->create($utility, [
                'meter_id'   => $meterId,
                'date'       => $date,
                'counter'    => $value,
                'note'       => 'Home Assistant',
                'source'     => 'ingest',
                'is_suspect' => $suspect,
            ] + $tod);
            $status = 'created';
        }

        // v3.3.0 (F1021) — mit Zeitstempel: Verbrauch je Viertelstunde (nicht bei Verdacht)
        $slots = ($at !== null && !$suspect && $this->intervals !== null)
            ? $this->intervals->addCounterSample($utility, $meterId, $at->getTimestamp(), $value, $deviceId) : null;
        return $this->result($status, $utility, $meterId, $date, $saved, $suspect, $previous) + ($slots !== null ? ['intervals' => $slots] : [])
            + ($midnight ? ['time_of_day' => (string)$window['time']] : []);
    }

    /**
     * v3.15.0 (B-12) — Push mit `day: midnight`, der keine Ablesung schreibt: im Fenster, aber ein Stand näher an
     * Mitternacht bleibt (`kept`, mit dem gespeicherten Stand), oder außerhalb des Fensters (`outside_window`, ohne Tag und
     * Ablesung). Verdachtsprüfung und Viertelstunden wie bei jedem Push.
     *
     * @param array<string,mixed>|null $existing gespeicherter Stand des Tags
     * @param array{date:string, offset:int, time:string}|null $window
     * @param array<string,mixed>|null $previous
     * @return array<string,mixed>
     */
    private function untouched(string $utility, string $meterId, string $date, float $value, ?array $existing, ?array $window, bool $suspect,
        ?array $previous, ?\DateTimeImmutable $at, ?string $deviceId): array
    {
        $sampled = $at !== null && !$suspect && $this->intervals !== null
            ? $this->intervals->addCounterSample($utility, $meterId, $at->getTimestamp(), $value, deviceId: $deviceId) : null;
        $more = $sampled !== null ? ['intervals' => $sampled] : [];
        if ($window === null || $existing === null) {
            return ['status' => 'outside_window', 'utility' => $utility, 'meter_id' => $meterId, 'date' => null, 'counter' => $value,
                    'reading_id' => null, 'suspect' => $suspect] + $more;
        }
        return $this->result('kept', $utility, $meterId, $date, $existing, $suspect, $previous) + $more
            + (is_string($existing['time_of_day'] ?? null) ? ['time_of_day' => $existing['time_of_day']] : []);
    }

    /** v3.15.0 (B-12, E22) — Wert des Ingest-Felds `day`: der Stand zu Beginn des Tags, dessen Mitternacht am nächsten liegt. */
    public const DAY_MIDNIGHT = 'midnight';

    /** Fenster um Mitternacht in Minuten der Ortszeit, halboffen [22:00, 02:00). */
    public const WINDOW_FROM = 22 * 60;
    public const WINDOW_TO = 2 * 60;

    /**
     * v3.15.0 (B-12) — Tag, Abstand und Uhrzeit eines Zeitstempels im Fenster um Mitternacht, in der Zeitzone der
     * Installation: ab 22:00 gehört er zum Folgetag (Abstand negativ, Minuten vor 0 Uhr), bis 01:59 zum eigenen Tag. Gerechnet
     * auf der Uhr (Ortszeit), nicht in Sekunden: Am Tag der Zeitumstellung zählt 01:30 als 90 Minuten nach Mitternacht, auch
     * wenn die Stunde doppelt vorkommt (Europe/London im Oktober); 02:00 bis 02:59 liegt in Mitteleuropa immer außerhalb.
     * Außerhalb des Fensters: null.
     *
     * @return array{date:string, offset:int, time:string}|null
     */
    public static function midnightWindow(\DateTimeImmutable $at, \DateTimeZone $tz): ?array
    {
        $l = $at->setTimezone($tz);
        $min = (int)$l->format('G') * 60 + (int)$l->format('i');
        $day = $l->format('Y-m-d');
        if ($min >= self::WINDOW_FROM) {
            return ['date' => (new \DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d'), 'offset' => $min - 1440, 'time' => $l->format('H:i')];
        }
        return $min < self::WINDOW_TO ? ['date' => $day, 'offset' => $min, 'time' => $l->format('H:i')] : null;
    }

    /**
     * v3.15.0 (B-12) — Abstand der gespeicherten Uhrzeit (`time_of_day`) zur Mitternacht ihres Tags; null ohne lesbare
     * Uhrzeit im Fenster und bei einem Stand unter Verdacht (dann gewinnt jeder Push wie bisher beim Upsert je Tag).
     */
    public static function storedOffset(array $reading): ?int
    {
        $t = $reading['time_of_day'] ?? null;
        if (!is_string($t) || !preg_match(\Energietracker\Support\FieldRules::TIME_PATTERN, $t) || !empty($reading['is_suspect'])) return null;
        $min = (int)substr($t, 0, 2) * 60 + (int)substr($t, 3, 2);
        if ($min >= self::WINDOW_FROM) return $min - 1440;
        return $min < self::WINDOW_TO ? $min : null;
    }

    /**
     * v3.15.0 (B-12) — Gewinnt ein Push mit dem Abstand `$new` gegen den gespeicherten Stand (Abstand `$stored`)? Näher an
     * Mitternacht gewinnt; gleich nah der spätere (00:05 gegen 23:55), in derselben Minute der neue. Unabhängig von der
     * Reihenfolge, in der die Pushes ankommen.
     */
    public static function pushWins(int $new, ?int $stored): bool
    {
        if ($stored === null) return true;
        return abs($new) < abs($stored) || (abs($new) === abs($stored) && $new >= $stored);
    }

    private function tz(): \DateTimeZone
    {
        return $this->intervals?->tz() ?? new \DateTimeZone(date_default_timezone_get());
    }

    /** Obergrenze eines Stapels (API-34). */
    public const BULK_MAX = 500;

    /**
     * v3.1.0 (Paket H1, API-34) — Stapel: mehrere Stände in einer Anfrage,
     * etwa zum Nachliefern nach einem Ausfall von Home Assistant oder aus
     * Node-RED. Jeder Eintrag wird wie ein Einzel-Ingest behandelt (gleiche
     * Prüfungen, gleiche Antwortfelder) und bekommt seinen `index`; ein
     * fehlerhafter Eintrag hält die anderen nicht auf. Verarbeitet wird nach
     * Verbrauchsart, Zähler und Datum (so sieht die Verdachtsprüfung frühere
     * Stände desselben Stapels), geantwortet in Eingabereihenfolge. Jede Datei
     * wird einmal geschrieben (JsonStore::batch).
     *
     * @param list<mixed> $items
     * @return array{results:list<array<string,mixed>>, created:int, updated:int, failed:int}
     */
    public function ingestMany(array $items): array
    {
        if (count($items) > self::BULK_MAX) {
            throw new \InvalidArgumentException($this->i18n->t('errors.ingest.tooMany', ['max' => self::BULK_MAX, 'count' => count($items)]));
        }
        // v3.3.0 — mit Zeitstempel auch nach der Uhrzeit (die Viertelstunden brauchen die Reihenfolge)
        // v3.12.0 — nur Text zum Sortieren: Eine Liste im Feld brach sonst schon hier mit 500 ab,
        // statt dass der Eintrag selbst seinen Fehler meldet
        $s = fn(mixed $v, string $d = ''): string => is_string($v) || is_int($v) || is_float($v) ? (string)$v : $d;
        $key = fn($x) => is_array($x)
            ? [$s($x['utility'] ?? ''), $s($x['meter'] ?? $x['meter_id'] ?? ''),
               $s($x['date'] ?? null, isset($x['timestamp']) ? substr($s($x['timestamp']), 0, 10) : '9999'),
               isset($x['timestamp']) ? (int)strtotime($s($x['timestamp'])) : 0]
            : ['', '', '', 0];
        $order = array_keys($items);
        usort($order, fn($a, $b) => [$key($items[$a]), $a] <=> [$key($items[$b]), $b]);

        $results = [];
        $work = function () use ($items, $order, &$results): void {
            foreach ($order as $i) {
                if (!is_array($items[$i])) {
                    $results[$i] = ['index' => $i, 'status' => 'error', 'code' => 'errors.ingest.bodyInvalid',
                                    'error' => $this->i18n->t('errors.ingest.bodyInvalid')];
                    continue;
                }
                try {
                    $results[$i] = ['index' => $i] + $this->ingest($items[$i]);
                } catch (\InvalidArgumentException $e) {
                    $code = $e instanceof LocalizedException ? $e->key : ($this->i18n->errorCodeFor($e->getMessage()) ?? 'errors.http.badRequest');
                    $msg = $e instanceof LocalizedException ? $this->i18n->t($e->key, $e->params) : $e->getMessage();
                    $results[$i] = ['index' => $i, 'status' => 'error', 'code' => $code, 'error' => $msg];
                }
            }
        };
        $this->store !== null ? $this->store->batch($work) : $work();
        ksort($results);
        $results = array_values($results);
        $count = fn(string $s) => count(array_filter($results, fn($r) => $r['status'] === $s));
        // v3.14.0 — `held`: zurückgestellt, solange ein Beispielhaushalt geladen ist (additiv)
        // v3.15.0 (B-12) — `kept` (ein Stand näher an Mitternacht bleibt), `outside_window` (nur Viertelstunden), additiv
        return ['results' => $results, 'created' => $count('created'), 'updated' => $count('updated'), 'failed' => $count('error'), 'held' => $count('held'),
                'kept' => $count('kept'), 'outside_window' => $count('outside_window')];
    }

    /** @return array<string,mixed> */
    private function result(string $status, string $utility, string $meterId, string $date, array $reading, bool $suspect, ?array $previous): array
    {
        $out = [
            'status'     => $status,
            'utility'    => $utility,
            'meter_id'   => $meterId,
            'date'       => $date,
            'counter'    => (float)$reading['counter'],
            'reading_id' => (string)$reading['id'],
            // v2.6.0 — additiv
            'suspect'    => $suspect,
        ];
        if ($suspect && $previous !== null) {
            $out['previous'] = ['date' => (string)$previous['date'], 'counter' => (float)$previous['counter']];
        }
        return $out;
    }

    /**
     * Letzte nicht verdächtige Ablesung bis einschließlich $date auf dem
     * Gerät, das an $date eingebaut ist. Über einen Zählertausch hinweg gibt
     * es keinen Vergleich — der neue Zähler beginnt meist bei null.
     *
     * v3.14.0 — auch die Ablesung desselben Tags, die ein zweiter Push
     * ersetzt: Ein fallender Stand am selben Tag gilt als Verdacht wie bei
     * einem Vortag. Bis v3.13 sah der Vergleich nur Vortage; mit Zeitstempel
     * wurde ein solcher Stand Stützwert der Viertelstunden, und der nächste
     * Stand verteilte die Differenz zu ihm.
     */
    private function previousOnSameDevice(array $readings, ?string $deviceId, string $date): ?array
    {
        // v3.15.0 (#111) — das Gerät kommt von ingest() (nach Tag und Stand), bis v3.14 hier nur nach dem Datum
        // v3.15.1 (#160) — vom Ende her: Die Liste ist nach dem Tag geordnet, gesucht ist die letzte, die passt
        for ($i = count($readings) - 1; $i >= 0; $i--) {
            $r = $readings[$i];
            if (($r['date'] ?? '') > $date) continue;   // derselbe Tag zählt mit
            if (!empty($r['is_suspect']) || !empty($r['is_future'])) continue;
            if ($deviceId !== null && ($r['device_id'] ?? null) !== $deviceId) continue;
            return $r;
        }
        return null;
    }

    /**
     * v3.14.0 — der Stützwert der Viertelstunden (IntervalService::sample) als voriger Stand, wenn er höher ist als
     * die vorige Ablesung. Ein Stand unter Verdacht wird nie Stützwert; ersetzt er den Tagesstand, bleibt der Stützwert
     * der Vergleich, und auch ein zweiter, weniger tiefer Rückgang am selben Tag ist Verdacht.
     *
     * Nur auf demselben Gerät, nur ein älterer Stützwert, und nur vom selben Tag oder höchstens MAX_SAMPLE_GAP alt:
     * Sonst hielte ein einzelner zu hoher Stand alle folgenden fest. Ohne Gerät am Stützwert (älter als v3.14) kein
     * Vergleich.
     *
     * @param array<string,mixed>|null $previous vorige Ablesung (previousOnSameDevice)
     * @return array<string,mixed>|null
     */
    private function withSample(?array $previous, string $utility, string $meterId, ?string $deviceId, string $date, int $ts): ?array
    {
        $s = $this->intervals?->sample($utility, $meterId);
        if ($s === null || $deviceId === null || ($s['device_id'] ?? null) !== $deviceId || $s['ts'] >= $ts) return $previous;
        $day = (new \DateTimeImmutable('@' . $s['ts']))->setTimezone($this->intervals->tz())->format('Y-m-d');
        if ($day !== $date && $ts - $s['ts'] > IntervalService::MAX_SAMPLE_GAP) return $previous;
        if ($previous !== null && (float)$previous['counter'] >= $s['counter']) return $previous;
        return ['date' => $day, 'counter' => $s['counter']];
    }
}
