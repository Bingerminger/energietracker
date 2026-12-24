<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\HttpStatusException;
use Energietracker\Http\NotFoundException;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;
use Energietracker\Support\Input;

/**
 * v3.14.0 (#69, E11) — Nachholverbrauch nach einem stehenden Stand aus Home Assistant.
 *
 * Fällt ein Sensor aus, schickt Home Assistant weiter jeden Tag den letzten Stand. Zählt der Zähler wieder, trägt der
 * erste neue Stand (der Sprung) den Verbrauch der ganzen Lücke; die stehenden Stände davor bekommen nichts. Über ein
 * Monatsende landet der Verbrauch so im späteren Monat, und die Verteilung nach dem Wetter kann die Lücke nicht füllen,
 * solange die stehenden Stände als Ablesungen zählen.
 *
 * **Eine Lücke:** Der Zähler zählt auf demselben Gerät wieder, und am Tag vor dem Sprung war der Hinweis „Stand aus
 * Home Assistant steht“ (`reading_stale`) fällig: der letzte echte Stand vom Ingest, seit `alert_days_unchanged_ingest`
 * Tagen (Vorgabe 3, 0 = aus) unverändert. Die stehenden Stände liefert allein ReadingService::lastChangeIn am Tag vor
 * dem Sprung (`standing`). Entfernt werden davon nur die vom Ingest; der Stand am Tag der letzten Änderung und der
 * Sprung bleiben, von Hand, per CSV, aus dem Posteingang oder von der KI erfasste Stände nie. v3.15.0 (#113): ebenso
 * wenig Stände aus Home Assistant, die eine Person bearbeitet hat. Ein Gerätewechsel beendet die Lücke (wie bei der
 * letzten Änderung).
 *
 * **Die App korrigiert nie selbst:** ein Hinweis unter „Zu tun“ (Art `reading_catchup`, AgendaService) und ein Knopf am
 * Hinweis und bei den Ablesungen. Erst die Liste (gaps), dann auf Klick löschen (remove), mit einem Eintrag im Verlauf,
 * der die Stände zurückholt (ActivityService::capturing, attachRevert). Danach rechnet die App wie zwischen zwei
 * Ablesungen: gleichmäßig über die Lücke, bei Gas, Wärme und PV über ein Monatsende nach dem Wetter. Die Verteilung
 * selbst ändert sich nicht.
 */
final class StandingReadingService
{
    /** Art in Agenda und Verlauf. */
    public const KIND = 'reading_catchup';
    /**
     * Hinweise unter „Zu tun“ nur für Lücken, deren Sprung höchstens so viele Tage zurückliegt (Lektion 93: ein neuer
     * Hinweis wird gegen den Bestand gedacht). Bei den Ablesungen des Zählers stehen alle Lücken.
     */
    public const WINDOW_DAYS = 120;

    public function __construct(
        private JsonStore $store,
        private SettingsService $settings,
        private MeterService $meters,
        private ReadingService $readings,
        private I18nService $i18n,
        private ?ActivityService $activity = null,
    ) {}

    /** Ab wie vielen Tagen ohne Änderung ein stehender Stand zählt: dieselbe Einstellung wie „Stand steht“, 0 = aus. */
    public static function threshold(SettingsService $settings): int
    {
        return max(0, (int)$settings->get('alert_days_unchanged_ingest', 3));
    }

    /**
     * v3.15.0 (B-13) — Meldet die App für diesen Zähler „Stand aus Home Assistant steht“ (`reading_stale`) und den
     * Nachholverbrauch (`reading_catchup`)? Der Schalter am Zähler (`stale_alert`, MeterService::STALE_ALERT), sonst die
     * Vorgabe der Rolle (Utilities::staleAlertDefault: nicht bei Einspeisung, Speicher, Wallbox und Gartenwasser). Die
     * Liste „Stehende Stände entfernen“ (gaps) gilt für jeden Zähler; sie zeigt, sie meldet nicht.
     *
     * @param array<string,mixed> $meter
     */
    public static function watches(string $utility, array $meter): bool
    {
        $own = $meter[MeterService::STALE_ALERT] ?? null;
        return is_bool($own) ? $own : Utilities::staleAlertDefault($utility, Utilities::roleOf($utility, $meter));
    }

    /** UID des Hinweises je Lücke: `reading_catchup-<art>-<zähler>-<Tag der letzten Änderung>`. */
    public static function uid(string $utility, string $meterId, string $changedOn): string
    {
        return AgendaService::uid(self::KIND, $utility, $meterId, $changedOn);
    }

    /** Vorkommen des Hinweises „Stand steht“ für dieselbe Lücke (wie AgendaService::events ihn verankert). */
    public static function staleOccurrence(string $utility, string $meterId, string $changedOn): string
    {
        return ActivityService::occurrence(AgendaService::uid('reading_stale', $utility, $meterId), $changedOn);
    }

    /**
     * Lücken eines Zählers mit stehenden Ständen aus dem Ingest, älteste zuerst. Ein Durchlauf sucht nur die Tage, an
     * denen der Zähler nach mindestens einem gleichen Stand wieder zählt; was dort stand, sagt ReadingService::lastChangeIn
     * am Tag vor dem Sprung (eine Stelle für „letzte Änderung“). Nur Ablesungen bis `$asOf`.
     *
     * @param list<array<string,mixed>> $readings Ablesungen eines Zählers, nach Datum sortiert (ReadingService::list)
     * v3.15.0 (#113) — Ein Stand aus Home Assistant, den eine Person bearbeitet hat (Stand oder Notiz geändert, „Stand ist
     * richtig“; ReadingService::editedByPerson), zählt wie einer von Hand: Er bleibt stehen. Ist der letzte Stand vor dem
     * Sprung bestätigt, gibt es keine Lücke (bestätigter Stillstand). Die Regel liefert lastChangeIn (`source`).
     *
     * @return list<array{changed_on:string, last_standing:string, resumed_on:string, days_unchanged:int, counter:float,
     *               resumed_counter:float, device_id:?string,
     *               readings:list<array{id:string, date:string, counter:float, note:string, is_verified:bool}>}>
     */
    public static function gapsIn(array $readings, int $threshold, ?string $asOf = null): array
    {
        if ($threshold <= 0) return [];
        // nur Kandidaten: echte Ablesungen in der Reihenfolge der Liste (was zählt, entscheidet lastChangeIn)
        $real = [];
        foreach ($readings as $r) {
            if (!is_array($r) || !empty($r['is_future']) || !empty($r['is_suspect']) || !is_string($r['date'] ?? null)) continue;
            if ($asOf !== null && $r['date'] > $asOf) continue;
            $real[] = $r;
        }
        $device = fn(array $r): ?string => is_string($r['device_id'] ?? null) ? $r['device_id'] : null;
        $out = [];
        $run = 0;   // Anfang des laufenden Abschnitts mit derselben Zahl auf demselben Gerät
        for ($i = 1, $n = count($real); $i < $n; $i++) {
            $prev = $real[$i - 1];
            $cur = $real[$i];
            $sameDevice = $device($cur) === $device($prev);
            // derselbe Stand wie davor: dieselbe Zahl (wie lastChangeIn), der Abschnitt läuft weiter
            if ($sameDevice && abs((float)($cur['counter'] ?? 0) - (float)($prev['counter'] ?? 0)) <= 1e-9) continue;
            $start = $run;
            $run = $i;
            // ohne zweiten gleichen Stand gibt es nichts zu entfernen
            if ($i - 1 === $start) continue;
            $before = date('Y-m-d', (int)strtotime($cur['date'] . ' -1 day'));
            // nur der Abschnitt (dieselbe Regel „derselbe Stand“): sonst läse jeder Kandidat die ganze Geschichte
            $change = ReadingService::lastChangeIn(array_slice($real, $start, $i - $start), $before);
            if ($change === null || $change['source'] !== 'ingest') continue;
            // ein Gerätewechsel beendet die Lücke: Der alte Zähler stand bis zum Tausch, der neue zählt neu
            if ($change['device_id'] !== $device($cur)) continue;
            // wie „Stand steht“ am Tag vor dem Sprung: fällig ab der Schwelle
            $days = (int)round((strtotime($before) - strtotime($change['changed_on'])) / 86400);
            if ($days < $threshold) continue;
            $byId = [];
            foreach (array_slice($real, $start, $i - $start) as $r) $byId[(string)($r['id'] ?? '')] = $r;
            $list = [];
            foreach ($change['standing'] as $s) {
                if ($s['source'] !== 'ingest' || $s['date'] <= $change['changed_on'] || $s['id'] === '') continue;
                // v3.15.0 (#113) — der Dialog zeigt zu jedem Stand auch Notiz und „Stand ist richtig“
                $list[] = ['id' => $s['id'], 'date' => $s['date'], 'counter' => (float)($byId[$s['id']]['counter'] ?? $change['counter']),
                           'note' => is_string($byId[$s['id']]['note'] ?? null) ? $byId[$s['id']]['note'] : '',
                           'is_verified' => !empty($byId[$s['id']]['is_verified'])];
            }
            if ($list === []) continue;
            $out[] = [
                'changed_on'      => $change['changed_on'],
                'last_standing'   => $change['last_date'],
                'resumed_on'      => (string)$cur['date'],
                'days_unchanged'  => $days,
                'counter'         => $change['counter'],
                'resumed_counter' => (float)($cur['counter'] ?? 0),
                'device_id'       => $change['device_id'],
                'readings'        => $list,
            ];
        }
        return $out;
    }

    /**
     * `GET /api/utility/{u}/meters/{id}/standing-readings` — alle Lücken des Zählers mit der Liste der Stände, die
     * „Stehende Stände entfernen“ löschen würde (Tag, Stand; v3.15.0 auch Notiz und `is_verified`). `dismissed`: Der Hinweis „Stand steht“ oder der Hinweis
     * zum Nachholverbrauch ist für diese Lücke abgehakt (echter Stillstand).
     *
     * @return array{utility:string, meter_id:string, unit:string, threshold:int, gaps:list<array<string,mixed>>}
     */
    public function gaps(string $utility, string $meterId, ?string $today = null): array
    {
        $meter = $this->meter($utility, $meterId);
        $threshold = self::threshold($this->settings);
        $gaps = Utilities::isCumulative($utility)
            ? self::gapsIn($this->readings->list($utility, (string)$meter['id']), $threshold, $today ?? date('Y-m-d')) : [];
        foreach ($gaps as $k => $g) {
            $own = ActivityService::occurrence(self::uid($utility, $meterId, $g['changed_on']), $g['changed_on']);
            $gaps[$k]['dismissed'] = $this->activity !== null && ($this->activity->doneEntry(self::staleOccurrence($utility, $meterId, $g['changed_on'])) !== null
                || $this->activity->doneEntry($own) !== null);
            unset($gaps[$k]['device_id']);
        }
        return ['utility' => $utility, 'meter_id' => $meterId, 'unit' => (string)(Utilities::get($utility)['unit'] ?? ''),
                'threshold' => $threshold, 'gaps' => $gaps];
    }

    /**
     * `POST /api/utility/{u}/meters/{id}/standing-readings/remove` `{changed_on, ids?}` — die stehenden Stände einer
     * Lücke löschen. Welche, rechnet der Server aus dem Tag der letzten Änderung neu (wie gaps()); `ids` ist die Liste,
     * die der Dialog gezeigt hat: weicht sie ab, ändert sich nichts (`409`). Alles in einem Schreibvorgang, mit einem
     * Eintrag im Verlauf (`updated`, Art `reading_catchup`), dessen Rückgängig die Stände wieder anlegt.
     *
     * @param array<string,mixed> $in
     * @return array{removed:int, readings:list<array{id:string, date:string, counter:float, note:string, is_verified:bool}>, activity_id:string, entry:?array}
     */
    public function remove(string $utility, string $meterId, array $in): array
    {
        if ($this->activity === null) throw new \LogicException('activity log not attached');
        Input::assertTexts($in, ['changed_on']);
        $changedOn = is_string($in['changed_on'] ?? null) ? $in['changed_on'] : '';
        if (!Dates::isIsoDate($changedOn)) throw new HttpStatusException(400, 'errors.common.dateInvalid', ['date' => mb_substr($changedOn, 0, 40)]);
        $ids = $in['ids'] ?? null;
        if ($ids !== null && (!is_array($ids) || !array_is_list($ids) || array_filter($ids, fn($x) => !is_string($x)) !== [])) {
            throw new HttpStatusException(400, 'errors.common.listExpected', ['field' => 'ids']);
        }
        $meter = $this->meter($utility, $meterId);
        $gap = null;
        foreach ($this->gaps($utility, $meterId)['gaps'] as $g) if ($g['changed_on'] === $changedOn) $gap = $g;
        // v3.14.0 — der Tag in der Schreibweise der Sprache, wie in jeder anderen Meldung
        if ($gap === null) throw new HttpStatusException(404, 'errors.reading.standingNotFound', ['date' => $this->i18n->date($changedOn)]);
        $remove = array_column($gap['readings'], 'id');
        if ($ids !== null) {
            $shown = $ids;
            sort($shown);
            $now = $remove;
            sort($now);
            if ($shown !== $now) throw new HttpStatusException(409, 'errors.reading.standingChanged');
        }
        $dates = array_column($gap['readings'], 'date');
        $uid = self::uid($utility, $meterId, $changedOn);
        // der Rückweg: was das Löschen an den Töpfen ändert, steht am Verlaufseintrag (ActivityService::undo stellt es
        // zurück, solange es der jüngste Stand ist); außen um den Stapel, denn RecordChanges liest von der Platte
        [$entry, $changes, $created] = $this->activity->capturing(fn(): array => $this->store->batch(function () use ($utility, $remove, $uid, $changedOn, $gap, $meter, $dates): array {
            foreach ($remove as $id) $this->readings->delete($utility, $id);
            return $this->activity->record([
                'action'    => 'updated',
                'subject'   => ['kind' => self::KIND, 'uid' => $uid, 'occurrence' => ActivityService::occurrence($uid, $changedOn)],
                'ref'       => ['utility' => $utility, 'meter_id' => (string)$meter['id'], 'changed_on' => $changedOn,
                                'resumed_on' => $gap['resumed_on'], 'removed' => count($remove)],
                'title_key' => 'activity.standingRemoved',
                'params'    => ['label' => $this->i18n->utilityLabel($utility), 'meter' => (string)($meter['name'] ?? $meter['id']),
                                'from' => (string)min($dates), 'to' => (string)max($dates)],
            ]);
        }));
        $this->activity->attachRevert([(string)$entry['id']], $changes, $created);
        return ['removed' => count($remove), 'readings' => $gap['readings'], 'activity_id' => (string)$entry['id'],
                'entry' => $this->activity->get((string)$entry['id'])];
    }

    /**
     * Rückgängig für „Stehende Stände entfernen“ (ActivityService::undo, vor dem Zurückstellen): Steht an einem Tag
     * eines entfernten Stands inzwischen ein anderer Stand desselben Zählers (nachgeliefert, von Hand), legte das
     * Zurückstellen einen zweiten Stand an denselben Tag. Dann ändert sich nichts: `409 errors.reading.standingTaken`.
     * v3.14.0 — mit `$i18n` steht der Tag in der Schreibweise der Sprache in der Meldung (ActivityService::undo).
     *
     * @param array<string,mixed> $entry Eintrag im Verlauf
     */
    public static function assertRestorable(JsonStore $store, array $entry, ?I18nService $i18n = null): void
    {
        $taken = [];
        foreach ((array)($entry['revert']['changes'] ?? []) as $c) {
            if (!is_array($c) || !str_ends_with((string)($c['file'] ?? ''), '/readings.json')) continue;
            if (!is_array($c['before'] ?? null) || ($c['after'] ?? null) !== null) continue;
            $taken[(string)$c['file']][(string)($c['before']['meter_id'] ?? '') . '|' . (string)($c['before']['date'] ?? '')] = (string)($c['id'] ?? '');
        }
        foreach ($taken as $file => $keys) {
            $now = $store->exists($file) ? $store->read($file, []) : [];
            foreach (is_array($now) ? $now : [] as $r) {
                if (!is_array($r) || !is_string($r['date'] ?? null)) continue;
                $key = (string)($r['meter_id'] ?? '') . '|' . $r['date'];
                if (isset($keys[$key]) && (string)($r['id'] ?? '') !== $keys[$key]) {
                    throw new HttpStatusException(409, 'errors.reading.standingTaken', ['date' => $i18n?->date($r['date']) ?? $r['date']], [], 'activity: standing reading day taken');
                }
            }
        }
    }

    /** @return array<string,mixed> Zähler mit Ständen (sonst 404 bzw. 400) */
    private function meter(string $utility, string $meterId): array
    {
        if (!Utilities::exists($utility)) throw new \InvalidArgumentException($this->i18n->t('errors.common.unknownUtility', ['utility' => $utility]));
        $meter = $this->meters->get($utility, $meterId);
        if ($meter === null) throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => $meterId]));
        ReadingService::assertCounterMeter($meter);
        return $meter;
    }
}
