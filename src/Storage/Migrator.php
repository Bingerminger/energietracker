<?php
declare(strict_types=1);

namespace Energietracker\Storage;

use Energietracker\Config\Utilities;

/**
 * Migration zwischen den Daten-Schemaversionen.
 *
 * Schema-Geschichte:
 *   v0.9.0  — flache `data/gas.json`, `data/strom.json`, `data/contracts.json`
 *   v1.0.0  — utility-orientiert: `data/<utility>/{meters,readings,contracts}.json`
 *   v1.0.3  — Wasser-Verträge als 3-Komponentenmodell (Trink-, Schmutz-, Niederschlagswasser)
 *   v1.1.0  — drei neue Verbrauchsarten: Fernwärme (kumulativ) sowie Heizöl
 *             und Pellets (lieferungs-basiert mit `deliveries.json` statt
 *             `readings.json`); zentrale `data/reminders.json` für Termine.
 *   v1.2.0  — Meter-Topologie (F1006): jeder Zähler bekommt `parent_meter_id`
 *             (Subzähler/Reihenschaltung) und `meter_group_id`
 *             (Gruppen-Mitgliedschaft), beide Default null. Pro Utility eine
 *             neue `meter_groups.json` mit den Gruppen-Stammdaten; die
 *             Mitgliedschaft selbst bleibt single-source am Zähler.
 *   v1.3.0  — Zähler-Alias `external_id` (F1009, Home-Assistant-Ingest).
 *   v1.4.0  — Analyse-Zäsuren `baseline_events` am Zähler (F1011).
 *   v1.5.0  — Datierte Gas-Umrechnungsfaktoren (F1012): aus dem Skalar
 *             `gas_conversion_factor` in `settings.json` wird die Liste
 *             `gas_conversion_factors` (Zustandszahl × Brennwert je Stichtag);
 *             der Altwert bleibt als undatierter Eintrag erhalten.
 *
 * Die Migration ist additiv und idempotent: das wiederholte Aufrufen ist
 * unschädlich, bestehende Dateien werden nicht überschrieben.
 *
 * v0.9.0-Layout-Notiz für Historiker:
 *   data/gas.json          — array of readings
 *   data/strom.json        — array of readings
 *   data/contracts.json    — {gas: [...], strom: [...]}
 *   data/temperatures.json — keep as-is
 *   data/settings.json     — keep & extend
 *
 * Safety: die Migration schreibt neue Dateien nur, wenn sie noch nicht
 * existieren; eine v0.9.0 → v1.0.0-Migration benennt die alten Dateien
 * zu *.v0_9_0_backup um, damit sie inspizierbar/restorierbar bleiben.
 */
final class Migrator
{
    public const SCHEMA_VERSION = '1.8.0';

    /** v3.3.0 (F1021) — Index der Viertelstundenreihen (die Reihen selbst unter intervals/). */
    public const V180_INDEX = 'intervals.json';

    /**
     * v3.1.0 (Paket H, ein Schemaschritt für alle neuen Töpfe) — legt die
     * Stufe 1.7.0 leer an, ebenso der Erststart. Neue Töpfe von v3.1.0
     * gehören HIER ergänzt (und in den BackupService).
     */
    public const V170_TOP_POTS = ['attachments.json', 'tenancies.json', 'tenancy_statements.json', 'market_prices.json'];
    /** … und je Verbrauchsart. */
    public const V170_UTILITY_POTS = ['periods', 'bills'];

    // v2.2.0 — der I18nService ist optional: der Migrator wird im Bootstrap
    // sehr früh und in Tests ohne Container konstruiert. Fehlt er, greifen
    // die deutschen Default-Namen aus der Utilities-SSOT.
    // v3.14.0 (O1) — seit der Erststart keine Standardzähler mehr anlegt, braucht der Migrator keine Namen; der
    // Parameter bleibt für bestehende Aufrufer.
    public function __construct(
        private JsonStore $store,
        private ?\Energietracker\Services\I18nService $i18n = null,
    ) {}

    public function isAlreadyMigrated(): bool
    {
        $meta = $this->store->read('meta.json', []);
        return ($meta['schema_version'] ?? '') === self::SCHEMA_VERSION;
    }

    /**
     * v2.6.0 — Stammen die Daten von einer NEUEREN App-Version?
     *
     * Liefert deren Schemaversion oder null. Bis v2.5.3 fiel so ein
     * Datenverzeichnis in den Zweig `!isAlreadyMigrated() → initFresh()`:
     * meta.json wurde überschrieben, die Daten still auf das alte Schema
     * gestempelt, und alter Code rechnete auf neuen Daten weiter — typisch nach
     * dem Zurückdrehen eines Image-Tags. Jetzt schreibt die App dann gar nichts.
     */
    public function dataSchemaIsNewer(): ?string
    {
        $v = (string)($this->store->read('meta.json', [])['schema_version'] ?? '');
        if ($v === '' || !preg_match('/^\d+(\.\d+){1,3}$/', $v)) return null;
        return version_compare($v, self::SCHEMA_VERSION, '>') ? $v : null;
    }

    /** v2.6.0 — Zahl der ausstehenden Migrationsstufen (für /api/health). */
    public function pendingSteps(): int
    {
        if ($this->isAlreadyMigrated() || $this->dataSchemaIsNewer() !== null) return 0;
        $n = ($this->store->exists('gas.json') || $this->store->exists('strom.json')
            || $this->store->exists('contracts.json')) ? 1 : 0;
        foreach (self::UPGRADE_STEPS as [$check, $_]) {
            if ($this->{$check}()) $n++;
        }
        return $n;
    }

    /**
     * Ist das Datenverzeichnis komplett **leer/unberührt** (echter Erststart)?
     *
     * Wahr, wenn weder ein `meta.json`, noch eine v0.9.0-Altdatei
     * (`gas/strom/contracts.json`), noch irgendeine `<utility>/meters.json`
     * existiert. In diesem Fall soll `initFresh()` laufen (legt die
     * Grundtöpfe und meta.json an; bis v3.13 auch Standard-Zähler) — NICHT
     * `migrate()`, das ohne Altdaten weder Töpfe noch Schema anlegte und so
     * einen unfertigen Tracker hinterließe (z. B. im frisch gestarteten Docker-Container).
     */
    public function isPristine(): bool
    {
        if ($this->store->exists('meta.json')) return false;
        if ($this->store->exists('gas.json')
            || $this->store->exists('strom.json')
            || $this->store->exists('contracts.json')) {
            return false;
        }
        foreach (Utilities::keys() as $key) {
            if ($this->store->exists($key . '/meters.json')) return false;
        }
        return true;
    }

    /**
     * Die Migrationsstufen als **eine** Liste: Prüfmethode → Ausführmethode.
     *
     * `needsMigration()` und `migrate()` lesen beide von hier. Vorher standen
     * die Stufen in beiden Methoden getrennt, und bei v1.4.0 (F1011) wurde nur
     * `migrate()` erweitert — `needsMigration()` endete weiter bei v1.3.0.
     * Folge auf einer Bestandsinstallation: `needsMigration()` meldete false,
     * `migrate()` lief nie, und der Bootstrap fiel in den Zweig
     * `!isAlreadyMigrated() → initFresh()`, der `meta.json` mit der neuen
     * Version überschrieb, ohne die Zähler anzufassen. Danach galt die
     * Installation als migriert, obwohl sie es nicht war.
     *
     * Neue Stufe = ein Eintrag hier, sonst nichts.
     *
     * @return array<int,array{0:string,1:string}>
     */
    private const UPGRADE_STEPS = [
        ['needsWaterContractsUpgrade', 'upgradeWaterContracts'],
        ['needsV110Upgrade',           'upgradeToV110'],
        ['needsV120Upgrade',           'upgradeToV120'],
        ['needsV130Upgrade',           'upgradeToV130'],
        ['needsV140Upgrade',           'upgradeToV140'],
        ['needsV150Upgrade',           'upgradeToV150'],
        ['needsV160Upgrade',           'upgradeToV160'],
        ['needsV170Upgrade',           'upgradeToV170'],
        ['needsV180Upgrade',           'upgradeToV180'],
    ];

    /** Nur zum Prüfen von außen (Test hält die Liste vollständig). */
    public static function upgradeSteps(): array
    {
        return self::UPGRADE_STEPS;
    }

    /**
     * v3.15.0 (#111) — Reparaturen des Bestands **ohne Schemaschritt** (das Schema bleibt 1.8.0, der Datensatz behält
     * seine Form): Name → Methode, die [Datei → Inhalt, Zahl der Änderungen] plant und nichts schreibt. Erledigte
     * stehen in `meta.json` unter `repairs` (additiv). Der Merker fehlt nach einer Migration (`migrate()` schreibt
     * `meta.json` neu) und nach dem Einspielen einer Sicherung mit älterem `meta`; dann läuft die Reparatur dort erneut,
     * idempotent. Neue Reparatur = ein Eintrag hier.
     *
     * - `reading_devices`: Ablesungen, deren Gerät nicht zu Tag und Stand passt, bekommen das richtige
     *   (MeterService::alignReadings). Bis v3.14 ordnete ein Zählertausch, der nach den Ablesungen erfasst wurde, die
     *   Ablesungen ab dem Tauschtag nicht dem neuen Gerät zu (#111).
     * - `inbox_assignments`: Abgelegte Dokumente ohne gespeicherte Zuordnung bekommen sie, wenn eine Kennung im Dokument
     *   genau ein Ziel hat (Inbox\AssignmentRepair). Bis v3.14 ging sie beim Ablegen verloren (#123).
     */
    private const REPAIRS = [self::REPAIR_READING_DEVICES => 'planReadingDevices', self::REPAIR_INBOX_ASSIGNMENTS => 'planInboxAssignments'];

    /** v3.15.0 (#123) — Name der Reparatur der Zuordnungen; die App nennt ihre Zahl im Verlauf. */
    public const REPAIR_INBOX_ASSIGNMENTS = 'inbox_assignments';

    /** v3.15.0 (#111) — Name der Reparatur der Gerätezuordnung; BackupService::import erledigt sie beim Einspielen selbst. */
    public const REPAIR_READING_DEVICES = 'reading_devices';

    /**
     * v3.15.0 (#111) — `meta.json` mit einer erledigten Reparatur (für Wege, die sie selbst ausführen, etwa das
     * Einspielen einer Sicherung): Die nächste Anfrage muss dann nicht schreiben.
     *
     * @param array<string,mixed> $meta
     * @return array<string,mixed>
     */
    public static function withRepairDone(array $meta, string $name): array
    {
        $done = is_array($meta['repairs'] ?? null) ? array_values(array_filter($meta['repairs'], 'is_string')) : [];
        $meta['repairs'] = array_values(array_unique([...$done, $name]));
        return $meta;
    }

    /** @return list<string> Namen der Reparaturen, die für diese Daten noch ausstehen */
    private static function pendingRepairs(array $meta): array
    {
        $done = is_array($meta['repairs'] ?? null) ? array_filter($meta['repairs'], 'is_string') : [];
        return array_values(array_diff(array_keys(self::REPAIRS), $done));
    }

    /**
     * v3.15.0 (#111) — Steht eine Reparatur aus? Nur auf Daten im aktuellen Schema (ältere migriert runOnStartup zuerst,
     * neuere fasst die App nicht an) und nur, wenn das Datenverzeichnis beschreibbar ist (sonst rechnet die App wie
     * bisher, statt bei jeder Anfrage auf die Sperre zu warten). Liest nur `meta.json`.
     */
    public function needsRepair(): bool
    {
        $meta = $this->store->read('meta.json', []);
        if (!is_array($meta) || ($meta['schema_version'] ?? '') !== self::SCHEMA_VERSION) return false;
        return self::pendingRepairs($meta) !== [] && is_writable($this->store->rootDir());
    }

    /**
     * v3.15.0 (#111) — die ausstehenden Reparaturen ausführen. Ändert sich etwas, legt `$snapshot` vorher eine
     * Sicherung an, wie vor einer Migration; scheitert sie, läuft die Reparatur trotzdem (wie runOnStartup), der
     * Fehler steht im Ergebnis. Der Merker kommt auch ohne Änderung, damit der Start nicht bei jeder Anfrage prüft.
     * Alles in einem Stapel (JsonStore::batch).
     *
     * @param (callable(string):string)|null $snapshot bekommt die Schemaversion, liefert den Namen der Sicherung
     * @return array{repaired: array<string,int>, snapshot: ?string, snapshot_error: ?string}|null null = nichts geändert
     */
    public function repair(?callable $snapshot = null): ?array
    {
        $meta = $this->store->read('meta.json', []);
        if (!is_array($meta)) $meta = [];
        $pending = self::pendingRepairs($meta);
        if ($pending === []) return null;
        $writes = [];
        $counts = [];
        foreach ($pending as $name) {
            [$w, $n] = $this->{self::REPAIRS[$name]}();
            $writes = $w + $writes;
            if ($n > 0) $counts[$name] = $n;   // v3.15.0 (#123) — nur, was etwas geändert hat
        }
        $changed = array_sum($counts) > 0;
        $file = null;
        $error = null;
        if ($changed && $snapshot !== null) {
            try {
                $file = $snapshot((string)($meta['schema_version'] ?? self::SCHEMA_VERSION));
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $done = is_array($meta['repairs'] ?? null) ? array_values(array_filter($meta['repairs'], 'is_string')) : [];
        $meta['repairs'] = array_values(array_unique([...$done, ...$pending]));
        $this->store->batch(function () use ($writes, $meta): void {
            foreach ($writes as $f => $data) $this->store->write($f, $data);
            $this->store->write('meta.json', $meta);
        });
        return $changed ? ['repaired' => $counts, 'snapshot' => $file, 'snapshot_error' => $error] : null;
    }

    /**
     * v3.15.0 (#111) — Reparatur `reading_devices` planen: je Verbrauchsart mit Zählerständen die Ablesungen gegen die
     * Zähler zuordnen. Eine beschädigte Datei bleibt, wie sie ist (die Rechnung meldet sie selbst).
     *
     * @return array{0: array<string,mixed>, 1: int}
     */
    private function planReadingDevices(): array
    {
        $writes = [];
        $n = 0;
        foreach (Utilities::keys() as $key) {
            if (Utilities::isDelivery($key) || !$this->store->exists("$key/readings.json")) continue;
            try {
                $meters = $this->store->read("$key/meters.json", []);
                $readings = $this->store->read("$key/readings.json", []);
            } catch (StorageCorruptedException) {
                continue;
            }
            if (!is_array($meters) || !is_array($readings) || $readings === []) continue;
            [$aligned, $k] = \Energietracker\Services\MeterService::alignReadings($meters, $readings);
            if ($k > 0) {
                $writes["$key/readings.json"] = $aligned;
                $n += $k;
            }
        }
        return [$writes, $n];
    }

    /**
     * v3.15.0 (#123) — Reparatur `inbox_assignments` planen. Was auch schiefgeht (beschädigte Datei, unerwartete Form):
     * Dann bleibt der Posteingang, wie er ist, und der Start läuft weiter.
     *
     * @return array{0: array<string,mixed>, 1: int}
     */
    private function planInboxAssignments(): array
    {
        $file = \Energietracker\Services\InboxService::FILE;
        if (!$this->store->exists($file)) return [[], 0];
        try {
            $entries = $this->store->read($file, []);
            if (!is_array($entries) || $entries === []) return [[], 0];
            $meters = $contracts = [];
            foreach (Utilities::keys() as $u) {
                $meters[$u] = array_values(array_filter((array)$this->store->read("$u/meters.json", []), 'is_array'));
                $contracts[$u] = array_values(array_filter((array)$this->store->read("$u/contracts.json", []), 'is_array'));
            }
            [$next, $n] = \Energietracker\Services\Inbox\AssignmentRepair::plan(array_values($entries), $meters, $contracts);
        } catch (\Throwable) {
            return [[], 0];
        }
        return $n > 0 ? [[$file => $next], $n] : [[], 0];
    }

    /**
     * v1.4.0 → v1.5.0 — Datierte Gas-Umrechnungsfaktoren (F1012).
     * Trägt `settings.json` noch den alten Skalar `gas_conversion_factor`
     * oder fehlt die Liste `gas_conversion_factors`? Idempotent.
     */
    public function needsV150Upgrade(): bool
    {
        $s = $this->store->read('settings.json', []);
        if (!is_array($s)) return false;
        return array_key_exists('gas_conversion_factor', $s)
            || !array_key_exists('gas_conversion_factors', $s);
    }

    /**
     * v1.5.0 → v1.6.0 — korrigierte Defaults (CO₂, Wasser-Referenz; Review
     * CALC-19/24) dürfen Bestandsinstallationen nicht still verändern
     * (Lektion 36). Nötig, solange die Daten älter als 1.6.0 sind und der
     * Merker `co2_strom_years` fehlt — eine unter 1.6.0 angelegte
     * Installation darf bei einem späteren Schema-Schritt nie alte Werte
     * bekommen.
     */
    public function needsV160Upgrade(): bool
    {
        $v = (string)($this->store->read('meta.json', [])['schema_version'] ?? '');
        if ($v !== '' && version_compare($v, '1.6.0', '>=')) return false;
        $s = $this->store->read('settings.json', []);
        return is_array($s) && !array_key_exists('co2_strom_years', $s);
    }

    /**
     * Schreibt für jeden Schlüssel aus SettingsService::LEGACY_DEFAULTS, den
     * die Installation nie gespeichert hat, den bisherigen Default fest. Wer
     * einen Wert selbst gesetzt hat, behält ihn ohnehin. Idempotent.
     */
    public function upgradeToV160(): array
    {
        $s = $this->store->read('settings.json', []);
        if (!is_array($s)) $s = [];
        $frozen = [];
        foreach (\Energietracker\Services\SettingsService::LEGACY_DEFAULTS as $key => $legacy) {
            if (array_key_exists($key, $s)) continue;
            $s[$key] = $legacy;
            $frozen[] = $key;
        }
        $this->store->write('settings.json', $s);
        return [$frozen
            ? 'v1.6.0: bisherige Standardwerte festgeschrieben: ' . implode(', ', $frozen)
            : 'v1.6.0: alle betroffenen Einstellungen waren schon gesetzt'];
    }

    /**
     * v1.6.0 → v1.7.0 (v3.1.0, Paket H) — neue, leere Töpfe: Belege, und je
     * Verbrauchsart die Grundtöpfe (eine neue Art wie `waerme` bekommt sie so
     * auch in Bestandsinstallationen). Ändert keinen vorhandenen Datensatz.
     * Nötig, solange die Daten älter als 1.7.0 sind.
     */
    public function needsV170Upgrade(): bool
    {
        $v = (string)($this->store->read('meta.json', [])['schema_version'] ?? '');
        if ($v !== '' && version_compare($v, '1.7.0', '>=')) return false;
        return $this->missingV170Pots() !== [];
    }

    /** @return list<string> */
    private function missingV170Pots(): array
    {
        $missing = [];
        foreach (self::V170_TOP_POTS as $file) {
            if (!$this->store->exists($file)) $missing[] = $file;
        }
        foreach (Utilities::keys() as $key) {
            $base = ['meters', 'contracts', 'meter_groups', Utilities::isDelivery($key) ? 'deliveries' : 'readings'];
            foreach ([...$base, ...self::V170_UTILITY_POTS] as $pot) {
                if (!$this->store->exists("$key/$pot.json")) $missing[] = "$key/$pot.json";
            }
        }
        return $missing;
    }

    public function upgradeToV170(): array
    {
        $made = $this->missingV170Pots();
        foreach ($made as $file) $this->store->write($file, []);
        return [$made ? 'v1.7.0: angelegt: ' . implode(', ', $made) : 'v1.7.0: alle Töpfe waren schon da'];
    }

    /**
     * v1.7.0 → v1.8.0 (v3.3.0, F1021) — Werte je Viertelstunde: ein leerer
     * Index `intervals.json`. Die Reihen entstehen erst mit dem ersten Import.
     * Ändert keinen vorhandenen Datensatz.
     */
    public function needsV180Upgrade(): bool
    {
        $v = (string)($this->store->read('meta.json', [])['schema_version'] ?? '');
        if ($v !== '' && version_compare($v, '1.8.0', '>=')) return false;
        return !$this->store->exists(self::V180_INDEX);
    }

    public function upgradeToV180(): array
    {
        if ($this->store->exists(self::V180_INDEX)) return ['v1.8.0: intervals.json war schon da'];
        $this->store->write(self::V180_INDEX, ['series' => [], 'samples' => (object)[]]);
        return ['v1.8.0: angelegt: intervals.json'];
    }

    public function needsMigration(): bool
    {
        if ($this->isAlreadyMigrated()) return false;
        if ($this->dataSchemaIsNewer() !== null) return false;   // v2.6.0, s. dort
        // v0.9.0 signatures take precedence: they need the full migrate() path.
        if ($this->store->exists('gas.json')
            || $this->store->exists('strom.json')
            || $this->store->exists('contracts.json')) {
            return true;
        }
        foreach (self::UPGRADE_STEPS as [$check, $_]) {
            if ($this->{$check}()) return true;
        }
        return false;
    }

    /**
     * Detect water contracts in the pre-1.0.3 shape (flat working_prices
     * with ct_per_kwh). Returns true if at least one such contract is on disk.
     */
    public function needsWaterContractsUpgrade(): bool
    {
        if (!$this->store->exists('wasser/contracts.json')) return false;
        $list = $this->store->read('wasser/contracts.json', []);
        if (!is_array($list)) return false;
        foreach ($list as $c) {
            if (!is_array($c)) continue;
            // 1.0.3 contracts have a 'trinkwasser' block; older ones don't.
            if (isset($c['trinkwasser'])) continue;
            // pre-1.0.3 contracts have a flat working_prices array
            if (isset($c['working_prices'])) return true;
        }
        return false;
    }

    /**
     * v1.0.3 → v1.1.0 — fehlen die Verzeichnisse der neuen Utilities oder
     * die zentrale `reminders.json`? Idempotent: wenn alles schon da ist,
     * gibt das false zurück und der Aufruf von `upgradeToV110()` ist ein No-Op.
     */
    public function needsV110Upgrade(): bool
    {
        foreach (['fernwaerme', 'heizoel', 'pellets'] as $u) {
            if (!$this->store->exists($u . '/meters.json')) return true;
            if (!$this->store->exists($u . '/contracts.json')) return true;
        }
        if (!$this->store->exists('heizoel/deliveries.json')) return true;
        if (!$this->store->exists('pellets/deliveries.json')) return true;
        if (!$this->store->exists('fernwaerme/readings.json')) return true;
        if (!$this->store->exists('reminders.json')) return true;
        return false;
    }

    /**
     * v1.1.0 → v1.2.0 — Meter-Topologie (F1006). Fehlt für eine Utility die
     * `meter_groups.json` oder trägt ein Zähler noch nicht die beiden neuen
     * Felder `parent_meter_id` / `meter_group_id`? Idempotent: ist alles da,
     * gibt das false zurück und `upgradeToV120()` ist ein No-Op.
     */
    public function needsV120Upgrade(): bool
    {
        foreach (Utilities::keys() as $key) {
            if (!$this->store->exists($key . '/meter_groups.json')) return true;
            $meters = $this->store->read($key . '/meters.json', []);
            if (!is_array($meters)) continue;
            foreach ($meters as $m) {
                if (!is_array($m)) continue;
                if (!array_key_exists('parent_meter_id', $m)) return true;
                if (!array_key_exists('meter_group_id', $m)) return true;
            }
        }
        return false;
    }

    /**
     * v1.2.0 → v1.3.0 — Zähler-Alias `external_id` (F1009 — HA-Ingest).
     * Trägt ein Zähler das Feld `external_id` noch nicht? Idempotent.
     */
    public function needsV130Upgrade(): bool
    {
        foreach (Utilities::keys() as $key) {
            $meters = $this->store->read($key . '/meters.json', []);
            if (!is_array($meters)) continue;
            foreach ($meters as $m) {
                if (!is_array($m)) continue;
                if (!array_key_exists('external_id', $m)) return true;
            }
        }
        return false;
    }

    /**
     * v1.3.0 → v1.4.0 — Baseline-Zäsuren `baseline_events` (F1011).
     * Trägt ein Zähler das Feld noch nicht? Idempotent.
     */
    public function needsV140Upgrade(): bool
    {
        foreach (Utilities::keys() as $key) {
            $meters = $this->store->read($key . '/meters.json', []);
            if (!is_array($meters)) continue;
            foreach ($meters as $m) {
                if (!is_array($m)) continue;
                if (!array_key_exists('baseline_events', $m)) return true;
            }
        }
        return false;
    }

    /**
     * v2.5.3 — Die Start-Logik an einer Stelle (vorher im Bootstrap verteilt):
     * Erststart, Migration, Reparatur eines fehlenden Stempels.
     *
     * Vor einer Migration legt `$snapshot` eine Sicherung an. Die Update-Doku
     * versprach diesen Snapshot seit Langem, angelegt wurde er nie; eine
     * Migration ist nicht umkehrbar. Scheitert der Snapshot, läuft die
     * Migration trotzdem — sonst wäre die App nach dem Update unbenutzbar —,
     * der Fehler steht im Ergebnis.
     *
     * Die Reihenfolge ist Absicht: Ein komplett leeres Verzeichnis (echter
     * Erststart, z. B. frischer Docker-Container) wird per initFresh() angelegt
     * (seit v3.14.0 ohne Standard-Zähler) — NICHT per migrate(), das ohne Altdaten
     * keine Grundtöpfe anlegte (Lektion 14).
     *
     * v3.5.0 (N1024) — Ist das Datenverzeichnis nicht beschreibbar (etwa ein
     * Volume, das einer anderen UID gehört), wird nichts versucht:
     * `unwritable`. Bis v3.4 scheiterte der erste Schreibversuch, und jede
     * Anfrage — auch /api/health — endete mit 500.
     *
     * @param (callable(string):string)|null $snapshot bekommt die bisherige
     *        Schemaversion, liefert den Dateinamen der Sicherung
     * v3.15.0 (#111) — danach die Reparaturen ohne Schemaschritt (needsRepair/repair): `repaired` je Reparatur die
     * Zahl der Änderungen, Aktion `repaired`, wenn sonst nichts zu tun war.
     *
     * @return array{action:string, from?:string, snapshot?:?string, snapshot_error?:?string, repaired?:array<string,int>}|null
     *         null = nichts zu tun
     */
    public function runOnStartup(?callable $snapshot = null): ?array
    {
        if (!is_writable($this->store->rootDir()) && $this->dataSchemaIsNewer() === null) {
            return ['action' => 'unwritable'];
        }
        if ($this->isPristine()) {
            $this->initFresh();
            return ['action' => 'fresh'];
        }
        // v2.6.0 — Daten einer neueren Version: nichts anfassen.
        if (($newer = $this->dataSchemaIsNewer()) !== null) {
            return ['action' => 'too-new', 'schema' => $newer];
        }
        if ($this->needsMigration()) {
            $from = (string)($this->store->read('meta.json', [])['schema_version'] ?? 'unbekannt');
            $name = null;
            $error = null;
            if ($snapshot !== null) {
                try {
                    $name = $snapshot($from);
                } catch (\Throwable $e) {
                    $error = $e->getMessage();
                }
            }
            $this->migrate();
            // v3.15.0 (#111) — ausstehende Reparaturen gleich danach; die Sicherung vor der Migration deckt sie ab
            $repaired = $this->needsRepair() ? $this->repair() : null;
            return ['action' => 'migrated', 'from' => $from, 'snapshot' => $name, 'snapshot_error' => $error]
                + ($repaired !== null ? ['repaired' => $repaired['repaired']] : []);
        }
        if (!$this->isAlreadyMigrated()) {
            $this->initFresh();
            return ['action' => 'fresh'];
        }
        // v3.15.0 (#111) — Reparatur ohne Schemaschritt (REPAIRS), mit Sicherung, wenn sich etwas ändert
        if ($this->needsRepair()) {
            $repaired = $this->repair($snapshot);
            return $repaired === null ? null : ['action' => 'repaired'] + $repaired;
        }
        return null;
    }

    public function migrate(): array
    {
        $log = [];

        // ── v0.9.0 → v1.0.0 (full migration if old files exist) ────────────
        if ($this->store->exists('gas.json')
            || $this->store->exists('strom.json')
            || $this->store->exists('contracts.json')) {
            $log = array_merge($log, $this->migrateFromV09());
        }

        // ── Stufen der Reihe nach, aus der gemeinsamen Liste ──────────────
        //    1.0.x → 1.0.3 Wasserverträge · → 1.1.0 neue Utilities +
        //    reminders.json · → 1.2.0 Meter-Topologie (F1006) · → 1.3.0
        //    Zähler-Alias (F1009) · → 1.4.0 Analyse-Zäsuren (F1011)
        foreach (self::UPGRADE_STEPS as [$check, $apply]) {
            if ($this->{$check}()) {
                $log = array_merge($log, $this->{$apply}());
            }
        }

        // ── write meta marker ─────────────────────────────────────────────
        $this->store->write('meta.json', [
            'schema_version'  => self::SCHEMA_VERSION,
            'migrated_at'     => date('c'),
            'log'             => $log,
        ]);

        return $log;
    }

    /**
     * v1.0.x → v1.0.3 water-contracts upgrade.
     *
     * Converts a pre-1.0.3 water contract:
     *   { working_prices: [{from, ct_per_kwh}], base_prices, advance_payments, ... }
     * into the v1.0.3 component shape:
     *   {
     *     trinkwasser:   { working_prices: [{from, ct_per_m3}], base_prices: [...] },
     *     schmutzwasser: { basis: 'trinkwasser', working_prices: [] },
     *     niederschlagswasser: { rates: [] },
     *     advance_payments, bonuses, ...
     *   }
     *
     * The legacy contracts conflated trinkwasser + schmutzwasser into a
     * single ct_per_kwh — we move that value into trinkwasser.working_prices
     * as ct_per_m3 (the unit-rename happens silently because the legacy
     * field was already semantically ct/m³ for water; see the notes in the
     * old demo data).
     *
     * schmutzwasser and niederschlagswasser come out empty — the user has
     * to fill them in manually, since the legacy data didn't split them.
     */
    public function upgradeWaterContracts(): array
    {
        $log = [];
        if (!$this->store->exists('wasser/contracts.json')) return $log;
        $list = $this->store->read('wasser/contracts.json', []);
        if (!is_array($list)) return $log;
        $upgraded = 0;
        $skipped = 0;
        foreach ($list as &$c) {
            if (!is_array($c)) continue;
            if (isset($c['trinkwasser'])) { $skipped++; continue; }

            // Convert the legacy ct_per_kwh entries into ct_per_m3.
            $oldPrices = is_array($c['working_prices'] ?? null) ? $c['working_prices'] : [];
            $twPrices = [];
            foreach ($oldPrices as $p) {
                if (!is_array($p) || !isset($p['from'])) continue;
                $twPrices[] = [
                    'from'      => (string)$p['from'],
                    'ct_per_m3' => (float)($p['ct_per_kwh'] ?? $p['ct_per_m3'] ?? 0),
                ];
            }
            $c['trinkwasser'] = [
                'working_prices' => $twPrices,
                'base_prices'    => is_array($c['base_prices'] ?? null) ? $c['base_prices'] : [],
            ];
            $c['schmutzwasser'] = [
                'basis'                       => 'trinkwasser',
                'separater_zaehler_meter_id'  => null,
                'working_prices'              => [],
            ];
            $c['niederschlagswasser'] = [
                'rates' => [],
            ];
            // Append a hint to notes so the user knows
            $hint = '⚠ Aus v1.0.2 migriert — Schmutzwasser- und Niederschlagswasser-Tarife bitte manuell ergänzen.';
            $c['notes'] = trim(($c['notes'] ?? '') . ' ' . $hint);
            // Remove legacy flat fields
            unset($c['working_prices'], $c['base_prices']);
            $upgraded++;
        }
        unset($c);
        if ($upgraded > 0) {
            $this->store->write('wasser/contracts.json', $list);
        }
        $log[] = sprintf('wasser: %d Verträge auf v1.0.3-Komponentenmodell aufgewertet, %d bereits aktuell', $upgraded, $skipped);
        return $log;
    }

    /**
     * v1.0.3 → v1.1.0 — neue Verbrauchsarten und zentrale Termin-Datei.
     *
     * Legt für jede neue Utility (Fernwärme, Heizöl, Pellets) die
     * Standard-Dateistruktur an, sofern sie noch nicht existiert:
     *
     *   data/fernwaerme/meters.json     — leer
     *   data/fernwaerme/readings.json   — leer (cumulative)
     *   data/fernwaerme/contracts.json  — leer
     *   data/heizoel/meters.json        — leer
     *   data/heizoel/deliveries.json    — leer (delivery)
     *   data/heizoel/contracts.json     — leer
     *   data/pellets/...                — analog Heizöl
     *
     * Zusätzlich: data/reminders.json (zentrale Termin-Datei, leeres Array).
     *
     * Idempotent — bereits existierende Dateien werden nicht angetastet.
     *
     * Keine Default-Meter werden angelegt: die Auswahl „Tank vorhanden?"
     * trifft der User aktiv, sonst hätten alle Installationen einen leeren
     * Heizöltank-Eintrag, den sie nicht haben.
     */
    public function upgradeToV110(): array
    {
        $log = [];

        // Cumulative utility — Fernwärme
        $this->ensureFile('fernwaerme/meters.json',    []);
        $this->ensureFile('fernwaerme/readings.json',  []);
        $this->ensureFile('fernwaerme/contracts.json', []);

        // Delivery utilities — Heizöl, Pellets
        foreach (['heizoel', 'pellets'] as $u) {
            $this->ensureFile($u . '/meters.json',     []);
            $this->ensureFile($u . '/deliveries.json', []);
            $this->ensureFile($u . '/contracts.json',  []);
        }

        // Zentrale Termin-Datei
        $this->ensureFile('reminders.json', []);

        $log[] = 'v1.1.0: Verzeichnisstruktur für Fernwärme/Heizöl/Pellets angelegt';
        $log[] = 'v1.1.0: data/reminders.json initialisiert';
        return $log;
    }

    /**
     * v1.1.0 → v1.2.0 — Meter-Topologie (F1006).
     *
     * Rein additiv und idempotent:
     *   - legt je Utility eine leere `meter_groups.json` an (Gruppen-Stammdaten),
     *   - ergänzt an jedem Zähler die beiden neuen Felder `parent_meter_id`
     *     und `meter_group_id` mit Default `null`, falls sie fehlen.
     *
     * Bestehende Werte werden nicht angetastet; die Mitgliedschaft bleibt
     * single-source am Zähler (in `meter_groups.json` stehen nur die
     * Gruppen-Stammdaten, keine Mitgliederlisten).
     */
    public function upgradeToV120(): array
    {
        $log = [];
        $patchedMeters = 0;
        $createdGroupFiles = 0;

        foreach (Utilities::keys() as $key) {
            if (!$this->store->exists($key . '/meter_groups.json')) {
                $this->store->write($key . '/meter_groups.json', []);
                $createdGroupFiles++;
            }

            $meters = $this->store->read($key . '/meters.json', []);
            if (!is_array($meters)) continue;
            $changed = false;
            foreach ($meters as &$m) {
                if (!is_array($m)) continue;
                if (!array_key_exists('parent_meter_id', $m)) {
                    $m['parent_meter_id'] = null;
                    $changed = true;
                    $patchedMeters++;
                }
                if (!array_key_exists('meter_group_id', $m)) {
                    $m['meter_group_id'] = null;
                    $changed = true;
                }
            }
            unset($m);
            if ($changed) {
                $this->store->write($key . '/meters.json', $meters);
            }
        }

        $log[] = sprintf(
            'v1.2.0: Meter-Topologie initialisiert (%d meter_groups.json angelegt, %d Zähler um parent_meter_id/meter_group_id ergänzt)',
            $createdGroupFiles,
            $patchedMeters
        );
        return $log;
    }

    /**
     * v1.2.0 → v1.3.0 — Zähler-Alias `external_id` (F1009 — HA-Ingest).
     *
     * Rein additiv und idempotent: ergänzt an jedem Zähler das Feld
     * `external_id` mit Default `null`, falls es fehlt. Bestehende Werte
     * bleiben unangetastet.
     */
    public function upgradeToV130(): array
    {
        $log = [];
        $patched = 0;

        foreach (Utilities::keys() as $key) {
            $meters = $this->store->read($key . '/meters.json', []);
            if (!is_array($meters)) continue;
            $changed = false;
            foreach ($meters as &$m) {
                if (!is_array($m)) continue;
                if (!array_key_exists('external_id', $m)) {
                    $m['external_id'] = null;
                    $changed = true;
                    $patched++;
                }
            }
            unset($m);
            if ($changed) {
                $this->store->write($key . '/meters.json', $meters);
            }
        }

        $log[] = sprintf('v1.3.0: %d Zähler um external_id (HA-Alias) ergänzt', $patched);
        return $log;
    }

    /**
     * v1.3.0 → v1.4.0 — Baseline-Zäsuren `baseline_events` (F1011).
     *
     * Rein additiv und idempotent: ergänzt an jedem Zähler das Feld
     * `baseline_events` mit Default `[]`, falls es fehlt. Ein leeres Array
     * bedeutet „keine Zäsur" — alle Auswertungen rechnen dann exakt wie vor
     * v2.4.0. Bestehende Werte bleiben unangetastet.
     */
    public function upgradeToV140(): array
    {
        $log = [];
        $patched = 0;

        foreach (Utilities::keys() as $key) {
            $meters = $this->store->read($key . '/meters.json', []);
            if (!is_array($meters)) continue;
            $changed = false;
            foreach ($meters as &$m) {
                if (!is_array($m)) continue;
                if (!array_key_exists('baseline_events', $m)) {
                    $m['baseline_events'] = [];
                    $changed = true;
                    $patched++;
                }
            }
            unset($m);
            if ($changed) {
                $this->store->write($key . '/meters.json', $meters);
            }
        }

        $log[] = sprintf('v1.4.0: %d Zähler um baseline_events (Analyse-Zäsur) ergänzt', $patched);
        return $log;
    }

    /**
     * v1.4.0 → v1.5.0 — Datierte Gas-Umrechnungsfaktoren (F1012).
     *
     * Aus dem Skalar `gas_conversion_factor` wird der **undatierte** Eintrag
     * der neuen Liste `gas_conversion_factors` — er gilt für alles vor dem
     * ersten Stichtag, sodass die gesamte Historie exakt wie zuvor rechnet.
     * Nichts springt rückwirkend. Der alte Schlüssel wird entfernt; ein
     * Rest-Leser bekäme sonst still den Default 1,0 und rechnete m³ = kWh.
     *
     * Existiert die Liste bereits (z. B. Backup aus v2.5.0), bleibt sie
     * unangetastet; ein etwa daneben liegender Altskalar wird nur entfernt.
     */
    public function upgradeToV150(): array
    {
        $s = $this->store->read('settings.json', []);
        if (!is_array($s)) $s = [];

        $log = [];
        if (!array_key_exists('gas_conversion_factors', $s)) {
            $old = array_key_exists('gas_conversion_factor', $s)
                ? (float)$s['gas_conversion_factor']
                : null;
            $factor = ($old !== null && $old > 0) ? $old : 11.5;
            $s['gas_conversion_factors'] = [[
                'from'         => null,
                'zustandszahl' => null,
                'brennwert'    => null,
                'kwh_per_m3'   => round($factor, 5),
            ]];
            $log[] = sprintf(
                'v1.5.0: gas_conversion_factor %s → gas_conversion_factors (undatierter Eintrag)',
                $old !== null ? rtrim(rtrim(number_format($old, 3, '.', ''), '0'), '.') : 'Default'
            );
        } else {
            $log[] = 'v1.5.0: gas_conversion_factors bereits vorhanden';
        }
        unset($s['gas_conversion_factor']);

        $this->store->write('settings.json', $s);
        return $log;
    }

    /** Hilfsmethode: legt eine Datei nur an, wenn sie noch nicht existiert. */
    private function ensureFile(string $relative, mixed $default): void
    {
        if (!$this->store->exists($relative)) {
            $this->store->write($relative, $default);
        }
    }

    private function migrateFromV09(): array
    {
        $log = [];

        // ── readings + meters per utility ─────────────────────────────────
        foreach (['gas', 'strom'] as $utility) {
            $old = $this->store->read($utility . '.json', []);
            if (!is_array($old)) $old = [];

            $meterId = 'm_' . $utility . '_default';
            $meters = [[
                'id'         => $meterId,
                'name'       => 'Hauptzähler',
                'icon'       => Utilities::get($utility)['icon'],
                'created_at' => date('Y-m-d'),
                'active'     => true,
                'notes'      => 'Automatisch migriert aus v0.9.0',
                'devices'    => [[
                    'id'               => 'd_' . $utility . '_1',
                    'serial'           => null,
                    'installed_on'     => $this->earliestDate($old) ?? date('Y-m-d'),
                    'initial_counter'  => $this->earliestCounter($old),
                    'removed_on'       => null,
                    'final_counter'    => null,
                    'reason'           => null,
                ]],
            ]];

            $newReadings = [];
            foreach ($old as $r) {
                if (!is_array($r)) continue;
                $r['meter_id'] = $meterId;
                $r['device_id'] = 'd_' . $utility . '_1';
                $newReadings[] = $r;
            }

            $this->store->write($utility . '/meters.json', $meters);
            $this->store->write($utility . '/readings.json', $newReadings);
            $log[] = sprintf('%s: %d Ablesungen migriert, 1 Zähler angelegt', $utility, count($newReadings));

            // Backup old file
            $this->backupIfExists($utility . '.json');
        }

        // ── wasser: fresh defaults ────────────────────────────────────────
        $wasserMeterId = 'm_wasser_default';
        $this->store->write('wasser/meters.json', [[
            'id'         => $wasserMeterId,
            'name'       => 'Hauptzähler',
            'icon'       => '💧',
            'created_at' => date('Y-m-d'),
            'active'     => true,
            'notes'      => 'Standard-Wasserzähler (v1.0.0)',
            'devices'    => [[
                'id'              => 'd_wasser_1',
                'serial'          => null,
                'installed_on'    => date('Y-m-d'),
                'initial_counter' => 0.0,
                'removed_on'      => null,
                'final_counter'   => null,
                'reason'          => null,
            ]],
        ]]);
        $this->store->write('wasser/readings.json', []);
        $this->store->write('wasser/contracts.json', []);
        $log[] = 'wasser: leere Standardstruktur angelegt';

        // ── contracts ─────────────────────────────────────────────────────
        $oldContracts = $this->store->read('contracts.json', []);
        foreach (['gas', 'strom'] as $utility) {
            $list = $oldContracts[$utility] ?? [];
            $meterId = 'm_' . $utility . '_default';
            $migrated = [];
            foreach ($list as $c) {
                if (!is_array($c)) continue;
                $c['meter_id'] = $meterId;
                $migrated[] = $c;
            }
            $this->store->write($utility . '/contracts.json', $migrated);
            $log[] = sprintf('%s: %d Verträge migriert', $utility, count($migrated));
        }
        $this->backupIfExists('contracts.json');

        // ── settings: extend with wasser keys ─────────────────────────────
        $settings = $this->store->read('settings.json', []);
        $settings += [
            'co2_wasser'             => 350.0,  // g CO2 per m³ (Frisch+Abwasser kombiniert, Richtwert)
            'wasser_personen_anzahl' => 2,
            'wasser_personen_referenz' => 127.0, // L/Person/Tag
        ];
        $this->store->write('settings.json', $settings);
        $log[] = 'settings: Wasser-spezifische Defaults ergänzt';

        return $log;
    }

    /**
     * Used on a fresh install — sets schema version without legacy data.
     *
     * v3.14.0 (Onboarding O1) — ohne Standardzähler: Jede Verbrauchsart bekommt ein leeres `meters.json`. Bis v3.13
     * legte der Erststart je kumulativer Verbrauchsart einen „Hauptzähler“ `m_<art>_default` an (Strom, Gas, Wasser,
     * Fernwärme, Heizwärme), auch für Arten, die das Haus nicht hat. Zähler entstehen jetzt nur auf Wunsch: über
     * `POST /api/household/setup` (Einrichtung), von Hand, aus dem Messkonzept, dem Posteingang oder einem Umzug; ein
     * Schreibvorgang ohne `meter_id` (API, Home Assistant) legt wie bisher einen an (MeterService::ensureDefault).
     * Das leere `meters.json` bleibt nötig: Daran erkennt isPristine(), dass der Erststart gelaufen ist.
     */
    public function initFresh(): void
    {
        // v3.15.0 (#111) — ein leeres Verzeichnis hat nichts zu reparieren (REPAIRS gelten als erledigt); mit Daten
        // (Zweig „fehlender Stempel“ in runOnStartup) prüft die Reparatur beim nächsten Start
        $empty = $this->isPristine();
        foreach (Utilities::keys() as $key) {
            $u = Utilities::get($key);
            $isDelivery = ($u['reading_kind'] ?? 'cumulative') === 'delivery';

            if (!$this->store->exists($key . '/meters.json')) {
                $this->store->write($key . '/meters.json', []);
            }

            // Cumulative → readings.json. Delivery → deliveries.json.
            if ($isDelivery) {
                if (!$this->store->exists($key . '/deliveries.json')) {
                    $this->store->write($key . '/deliveries.json', []);
                }
            } else {
                if (!$this->store->exists($key . '/readings.json')) {
                    $this->store->write($key . '/readings.json', []);
                }
            }
            // pv_erzeugung hat keine Verträge — contracts.json wird trotzdem
            // angelegt (leer), damit Lese-Code nicht null-prüfen muss.
            if (!$this->store->exists($key . '/contracts.json')) {
                $this->store->write($key . '/contracts.json', []);
            }
            // v1.2.0 — F1006: Gruppen-Stammdaten je Utility (leer).
            if (!$this->store->exists($key . '/meter_groups.json')) {
                $this->store->write($key . '/meter_groups.json', []);
            }
        }
        if (!$this->store->exists('temperatures.json')) {
            $this->store->write('temperatures.json', []);
        }
        if (!$this->store->exists('settings.json')) {
            $this->store->write('settings.json', []);
        }
        if (!$this->store->exists('reminders.json')) {
            $this->store->write('reminders.json', []);
        }
        // v3.1.0 — Töpfe der Stufe 1.7.0
        foreach ($this->missingV170Pots() as $file) $this->store->write($file, []);
        // v3.3.0 — Index der Viertelstundenreihen (Stufe 1.8.0)
        if (!$this->store->exists(self::V180_INDEX)) $this->store->write(self::V180_INDEX, ['series' => [], 'samples' => (object)[]]);
        $this->store->write('meta.json', [
            'schema_version' => self::SCHEMA_VERSION,
            'created_at'     => date('c'),
        ] + ($empty ? ['repairs' => array_keys(self::REPAIRS)] : []));
    }

    private function earliestDate(array $readings): ?string
    {
        $dates = array_filter(array_map(fn($r) => is_array($r) ? ($r['date'] ?? null) : null, $readings));
        return $dates ? min($dates) : null;
    }

    private function earliestCounter(array $readings): float
    {
        $earliest = null;
        $earliestDate = null;
        foreach ($readings as $r) {
            if (!is_array($r) || !isset($r['date'], $r['counter'])) continue;
            if ($earliestDate === null || $r['date'] < $earliestDate) {
                $earliestDate = $r['date'];
                $earliest = (float)$r['counter'];
            }
        }
        return $earliest ?? 0.0;
    }

    private function backupIfExists(string $relative): void
    {
        $path = $this->store->path($relative);
        if (is_file($path)) {
            @rename($path, $path . '.v0_9_0_backup');
        }
    }
}
