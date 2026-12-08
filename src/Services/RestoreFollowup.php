<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Storage\JsonStore;
use Energietracker\Support\LocalizedException;

/**
 * v3.14.0 (Onboarding O6b, D18) — Merker „Wieder in Betrieb“ nach dem Einspielen einer Sicherung.
 *
 * Eine Sicherung bringt bewusst nicht mit, was auf dem Gerät bleibt (JsonStore::SECRET_FILES): Zugänge, Passwörter,
 * Sitzungen und API-Schlüssel (auth.json), den Schlüssel fürs Auslesen in der Cloud und das Geheimnis der
 * Benachrichtigungen. Auf einer neuen Installation fehlen sie danach ohne Hinweis. Deshalb setzt BackupService beim
 * erfolgreichen Einspielen einer Datei oder eines Snapshots (nicht beim Beispielhaushalt, nicht beim Verlassen des
 * Beispielhaushalts, nicht im Trockenlauf) in settings.json:
 *
 *   restore_followup: { at: ISO-Zeitpunkt, source: file | snapshot, done: [Punkte, von Hand erledigt] }
 *
 * Die Liste „Erste Schritte“ (public/js/lib/onboarding-steps.js, Gruppe `restore`) leitet daraus die Punkte ab
 * (Zugänge neu vergeben, Token für Home Assistant, KI-Schlüssel, Verbindungen prüfen). Ist keiner mehr offen oder
 * blendet ein Verwalter die Gruppe aus, nimmt die Oberfläche den Merker weg (DELETE /api/backup/followup). Solange er
 * steht, ist das Haus „wieder in Betrieb“ (householdState, Zustand `restored`, liest nur, ob er da ist).
 *
 * Wie die Markierung des Beispielhaushalts (DemoService::MARKER) kein Schlüssel von SettingsService::DEFAULTS: PATCH
 * /api/settings ändert ihn nicht (`ignored_keys`), GET /api/settings zeigt ihn geprüft (lesend). „Neu anfangen“ und ein
 * Beispielhaushalt ersetzen die Einstellungen und nehmen ihn damit mit.
 */
final class RestoreFollowup
{
    public const KEY = 'restore_followup';
    /** Woher die Sicherung kam: eine Datei (POST /api/backup/import) oder ein Snapshot (…/snapshots/{name}/restore). */
    public const SOURCES = ['file', 'snapshot'];
    /** Punkte, die sich von Hand erledigen lassen (dieselben Kennungen wie in onboarding-steps.js RESTORE_ITEMS). */
    public const ITEMS = ['access', 'haToken', 'aiKey', 'connections'];

    public function __construct(private JsonStore $store) {}

    /**
     * Der Merker, wie er in settings.json steht, geprüft; ein kaputter (etwa von Hand geändert) gilt als keiner.
     *
     * @return array{at:string, source:string, done:list<string>}|null
     */
    public static function of(mixed $m): ?array
    {
        if (!is_array($m) || !is_string($m['at'] ?? null) || strtotime($m['at']) === false
            || !in_array($m['source'] ?? null, self::SOURCES, true)) return null;
        $done = array_values(array_intersect(self::ITEMS, is_array($m['done'] ?? null) ? $m['done'] : []));
        return ['at' => $m['at'], 'source' => $m['source'], 'done' => $done];
    }

    /**
     * Einstellungen mit frischem Merker (BackupService::import schreibt sie mit den übrigen Dateien, im selben Rückweg).
     * Ein Merker aus der Sicherung selbst (sie entstand, während einer stand) wird ersetzt.
     *
     * @param array<array-key,mixed> $settings
     * @return array<array-key,mixed>
     */
    public static function stamp(array $settings, string $source, ?string $at = null): array
    {
        if (!in_array($source, self::SOURCES, true)) throw new \LogicException("restore followup source: $source");   // Programmierfehler
        $settings[self::KEY] = ['at' => $at ?? date('c'), 'source' => $source, 'done' => []];
        return $settings;
    }

    /** @return array{at:string, source:string, done:list<string>}|null der Merker dieser Installation */
    public function current(): ?array
    {
        $s = $this->store->read('settings.json', []);
        return self::of(is_array($s) ? ($s[self::KEY] ?? null) : null);
    }

    /**
     * Einen Punkt von Hand erledigen (POST /api/backup/followup {done}). Ohne Merker ändert sich nichts.
     *
     * @return array{at:string, source:string, done:list<string>}|null der Merker danach
     */
    public function markDone(mixed $item): ?array
    {
        if (!is_string($item) || !in_array($item, self::ITEMS, true)) {
            throw new LocalizedException('errors.settings.valueInvalid', ['key' => 'done', 'value' => is_scalar($item) ? (string)$item : gettype($item)],
                'restore followup item');
        }
        $s = $this->store->read('settings.json', []);
        $m = self::of(is_array($s) ? ($s[self::KEY] ?? null) : null);
        if ($m === null) return null;
        if (!in_array($item, $m['done'], true)) {
            $m['done'] = array_values(array_intersect(self::ITEMS, [...$m['done'], $item]));
            $s[self::KEY] = $m;
            $this->store->write('settings.json', $s);
        }
        return $m;
    }

    /** Den Merker wegnehmen (alles erledigt oder ausgeblendet; DELETE /api/backup/followup). */
    public function clear(): void
    {
        $s = $this->store->read('settings.json', []);
        if (!is_array($s) || !array_key_exists(self::KEY, $s)) return;
        unset($s[self::KEY]);
        $this->store->write('settings.json', $s);
    }
}
