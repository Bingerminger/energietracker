<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;
use Energietracker\Config\Utilities;
use Energietracker\Http\NotFoundException;
use Energietracker\Http\ConflictException;
use Energietracker\Support\Dates;
use Energietracker\Support\LocalizedException;
use Energietracker\Support\FieldRules;
use Energietracker\Support\TemperatureRules;
use Energietracker\Support\TextLimits;

/**
 * Backup/Restore — v3.0 format (utility-aware, supports F2 device chains).
 *
 * Backwards-compatible reading:
 *   - v3.0+ → preferred
 *   - v2.x  → recognized, mapped to v3.0 on restore via Migrator path
 *   - v1.x  → recognized as raw v0.9.0 data → not supported here. Since
 *             v3.4.0 no version reads them (install v3.3.0, migrate there,
 *             then update).
 *
 * v2.6.0 — Das Format bleibt 3.0; neu sind nur zusätzliche Töpfe und Wege:
 *   - `recommendations_dismissed` wird mitgesichert (fehlte, Lektion 18).
 *   - Der Import prüft ALLE Töpfe, bevor er die erste Datei schreibt, kennt
 *     einen Trockenlauf, packt die Hülle `{success, data}` von
 *     `GET /api/backup/export` aus und rollt bei einem Schreibfehler zurück.
 *   - Ohne Sicherungs-Snapshot läuft er nur mit ausdrücklicher Zustimmung.
 *   - Snapshots werden gestreamt (Datei für Datei statt alles dekodieren und
 *     neu kodieren — ein 15-Jahres-Bestand sprengte sonst 128 MB), atomar
 *     geschrieben, rotiert und lassen sich auflisten, laden, einspielen und
 *     löschen.
 *
 * v3.1.0 (Paket H2, B1) — Belege: Der Index `attachments` ist ein Topf wie
 * jeder andere; die Dateien stehen base64-kodiert unter `attachment_files`
 * ({id: base64}). Das Format bleibt 3.0 — ältere Versionen ignorieren den
 * unbekannten Schlüssel. Der Import prüft jede Datei gegen `sha256` und
 * Inhaltstyp aus dem Index, bevor er schreibt. Export und Snapshot werden
 * gestreamt, Datei für Datei.
 */
final class BackupService
{
    public const BACKUP_VERSION = '3.0';

    /** v3.12.0 — Merker eines laufenden Einspielens (nicht im Backup): steht er nach dem Ende noch da, brach es ab. */
    public const RESTORE_MARKER = 'restore_pending.json';

    /** Töpfe auf oberster Ebene: Schlüssel im Backup → Datei. */
    public const TOP_POTS = [
        'temperatures'              => 'temperatures.json',
        'settings'                  => 'settings.json',
        // v2.1.2 — reminders sind top-level Nutzdaten (vorher still ausgelassen)
        'reminders'                 => 'reminders.json',
        // v2.6.0 — ausgeblendete Empfehlungen (vorher still ausgelassen)
        'recommendations_dismissed' => 'recommendations_dismissed.json',
        // v3.1.0 (H2) — Index der Belege; die Dateien selbst unter attachment_files
        'attachments'               => 'attachments.json',
        // v3.1.0 (H3, F1008) — Mietverhältnis und Nebenkostenabrechnungen
        'tenancies'                 => 'tenancies.json',
        'tenancy_statements'        => 'tenancy_statements.json',
        // v3.1.0 (H6, B7) — Großhandelspreise je Monat (SMARD bzw. Datei)
        'market_prices'             => 'market_prices.json',
        // v3.2.0 (F1022) — Ladevorgänge aus evcc
        'ev_sessions'               => 'ev_sessions.json',
        // v3.3.0 (F1021) — Index der Viertelstundenreihen; die Reihen unter interval_files
        'intervals'                 => 'intervals.json',
        // v3.4.0 (F1024) — Verlauf erledigter Hinweise (Namen als Momentaufnahme)
        'activity'                  => 'activity.json',
        // v3.6.0 — Personenverzeichnis: Nummer, Name, Rolle, Löschvermerk (ohne Passwörter, s. PeopleService)
        'people'                    => PeopleService::FILE,
        // v3.7.0 — Posteingang: Dokument, Prüfsumme, Status, Auslesung, Zuordnung (das PDF unter attachment_files)
        'inbox'                     => InboxService::FILE,
        // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung (entsteht mit der ersten Auszahlung)
        'feed_in_payouts'           => FeedInPayoutService::FILE,
        // v3.14.0 — Stände aus Home Assistant, die während eines Beispielhaushalts kamen, für das eigene Haus zurückgestellt
        // (IngestHold); wandern mit dem Beispiel in jeden Snapshot, „Zum Stand davor“ übernimmt sie
        'ingest_held'               => IngestHold::FILE,
    ];

    /**
     * Töpfe je Verbrauchsart. v2.1.2 — deliveries (Heizöl/Pellets) und
     * meter_groups (F1006) fehlten bis dahin. Neue Datentöpfe gehören HIER
     * ergänzt; BackupSafetyTest::testEveryFileAServiceWritesIsCoveredByTheBackup
     * prüft das gegen alle Schreibstellen.
     */
    public const UTILITY_POTS = ['meters', 'readings', 'contracts', 'deliveries', 'meter_groups',
        'periods',    // v3.1.0 (H3, B2) — Verbrauch je Zeitraum
        'bills'];     // v3.1.0 (H5, B3) — Versorgerrechnungen

    /**
     * v3.12.0 (m4b) — persönliche Angaben für Briefe: Topf → Felder. Sie stehen in der Sicherung (gehören zu den
     * eigenen Daten), der Import prüft ihre Form (Text), der Rundreise-Test liest diese Liste
     * (LetterDataPrivacyTest). Lesen tolerant: Was nicht in einen Brief passt, gilt dort als nicht angegeben.
     */
    public const PERSONAL_FIELDS = [
        'settings'  => SettingsService::LETTER_KEYS,
        'contracts' => ContractService::LETTER_FIELDS,
    ];

    /**
     * v3.14.0 — Arten eines Werts, die der Import wie gesichert übernimmt, wenn der Bestand an derselben Zeile und demselben
     * Feld einen Fund meldet (DataIssues::findingsOf): die Arten der gemeinsamen Regeln (FieldRules::KINDS) und ihre
     * Entsprechungen in den Prüfungen hier (`amount` in Preislisten, `devices` als Liste, `personal` an Angaben für Briefe),
     * dazu Höchstlänge, Einstellung und Temperatur. Nie: Fehler der Form (`not_an_object`, `not_a_list`, `missing`,
     * `duplicate_id`, `unsafe_id` …) und Werte, die der Bestand nicht prüft.
     */
    public const AS_SAVED_KINDS = [...FieldRules::KINDS, 'amount', 'devices', 'personal', 'too_long', 'setting', 'entry', 'value'];

    /** Aufbewahrung: manuelle Snapshots (Präfix `backup_`) … */
    private const KEEP_MANUAL = 10;
    /** … automatische (vor Restore, Migration, Demo, v0.9-Import) so lange … */
    private const KEEP_AUTO_DAYS = 30;
    /** … aber je Anlass mindestens die neuesten. */
    private const KEEP_AUTO_MIN = 3;

    /** Gültiger Snapshot-Name (auch als Schutz vor Pfad-Tricks in der API). */
    public const SNAPSHOT_NAME = '/^[a-z0-9][a-z0-9.-]*_?\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?\.json$/';
    /** v3.15.0 — Präfix des dauerhaft gehaltenen eigenen Hauses vor einem Beispielhaushalt (keepOwnHouse) */
    public const OWN_HOUSE_PREFIX = 'own-house-';

    public function __construct(private JsonStore $store, private I18nService $i18n) {}

    /** @var (callable(): mixed)|null v3.6.0 — vor jeder Sicherung: Personenverzeichnis mit den Zugängen abgleichen */
    private $beforeExport = null;

    /** v3.6.0 — App: PeopleService::all() (Zugänge ohne Nummer bekommen sie, bevor gesichert wird). */
    public function beforeExport(callable $fn): void
    {
        $this->beforeExport = $fn;
    }

    private function prepareExport(): void
    {
        if ($this->beforeExport === null) return;
        try { ($this->beforeExport)(); } catch (\Throwable) { /* Sicherung geht vor */ }
    }

    public function export(bool $withFiles = true): array
    {
        $this->prepareExport();
        $payload = [
            'backup_version' => self::BACKUP_VERSION,
            'app_version'    => $this->appVersion(),
            'exported_at'    => date('c'),
            'meta'           => $this->store->read('meta.json', []),
        ];
        foreach (self::TOP_POTS as $key => $file) {
            $payload[$key] = $this->store->read($file, []);
        }
        // v3.15.1 (#142) — wie writeBackup(): ein Verzeichnis, einmal gelesen; ein beschädigter Beleg bleibt samt Eintrag draußen
        $checked = $withFiles ? $this->checkFiles($payload['attachments']) : ['files' => [], 'damaged' => []];
        if ($checked['damaged'] !== []) $payload['attachments'] = self::withoutDamaged($payload['attachments'], $checked['damaged']);
        $payload['utilities'] = [];
        foreach (Utilities::keys() as $key) {
            foreach (self::UTILITY_POTS as $pot) {
                $payload['utilities'][$key][$pot] = $this->store->read("$key/$pot.json", []);
            }
        }
        if ($withFiles) {
            $payload['attachment_files'] = [];
            foreach ($checked['files'] as $id => $f) {
                $fp = self::openChecked($f);
                if ($fp === null) continue;
                $payload['attachment_files'][$id] = base64_encode((string)stream_get_contents($fp));
                fclose($fp);
            }
        }
        // v3.3.0 (F1021) — Viertelstundenreihen sind Daten, keine Belege: immer dabei
        $payload['interval_files'] = [];
        foreach ($this->intervalIds($payload['intervals']) as $id) {
            if (($raw = $this->rawSeries($id)) !== null) $payload['interval_files'][$id] = json_decode($raw, true);
        }
        if ($checked['damaged'] !== []) $payload[self::LEFT_OUT] = AttachmentCheck::listed($checked['damaged']);
        return $payload;
    }

    /**
     * Reihen laut Index mit vorhandener Datei. v3.15.1 (#142) — `$idx`: der Index, der auch in die Sicherung geht. Bis
     * dahin las die Sicherung ihn für die Dateien ein zweites Mal; eine Reihe, die inzwischen entstanden war, stand dann als
     * Datei ohne Eintrag darin, und der Import wies die ganze Sicherung ab.
     *
     * @return list<string>
     */
    private function intervalIds(mixed $idx): array
    {
        $ids = [];
        foreach (is_array($idx) && is_array($idx['series'] ?? null) ? $idx['series'] : [] as $s) {
            $id = is_array($s) && is_string($s['id'] ?? null) ? $s['id'] : '';
            if (preg_match(IntervalService::ID, $id) && $this->store->exists(IntervalService::DIR . "/$id.json")) $ids[] = $id;
        }
        return array_values(array_unique($ids));
    }

    /**
     * v3.15.1 (#142) — eine Reihe roh, wenn der Import sie nähme (Liste `values`), sonst null: Eine beschädigte oder eben
     * gelöschte Datei stand bisher als `{}` in der Sicherung und machte sie ganz unbrauchbar. Den Schaden an der Datei
     * meldet der Gesundheitscheck (`files`).
     */
    private function rawSeries(string $id): ?string
    {
        $raw = $this->rawPot(IntervalService::DIR . "/$id.json", '');
        return $raw !== '' && is_array(json_decode($raw, true)['values'] ?? null) ? $raw : null;
    }

    /** v3.15.1 (#142) — Schlüssel in der Sicherung und in der Antwort, die beschädigte Belege nennen ({id, name}); nur, wenn es welche gibt. */
    public const LEFT_OUT = 'attachments_damaged';

    /** @var list<array{id:string, name:string}> in der zuletzt geschriebenen Sicherung ausgelassene Belege */
    private array $leftOut = [];

    /**
     * v3.15.1 (#142) — Belege, die in der zuletzt geschriebenen Sicherung fehlen, weil ihre Datei beschädigt ist.
     *
     * @return list<array{id:string, name:string}>
     */
    public function leftOut(): array
    {
        return $this->leftOut;
    }

    /** @return array{files: array<string, array{path:string, sha256:string, stat:string}>, damaged: list<array<string,mixed>>} */
    private function checkFiles(mixed $index): array
    {
        $checked = (new AttachmentCheck($this->store))->forBackup($index);
        $this->leftOut = AttachmentCheck::listed($checked['damaged']);
        return $checked;
    }

    /** Index ohne die beschädigten Einträge. @param list<array<string,mixed>> $damaged @return list<mixed> */
    private static function withoutDamaged(array $index, array $damaged): array
    {
        $gone = array_flip(array_column($damaged, 'id'));
        return array_values(array_filter($index, fn($a): bool => !is_array($a) || !isset($gone[(string)(is_scalar($a['id'] ?? null) ? $a['id'] : '')])));
    }

    /**
     * v3.15.1 (#142) — einen geprüften Beleg zum Schreiben öffnen, oder null, wenn er inzwischen gelöscht ist oder nicht mehr
     * zu seiner Prüfsumme passt (dann steht er ohne Datei in der Sicherung, das nimmt der Import an). Geprüft wurde vor dem
     * Verzeichnis; hier fällt nur auf, was sich seitdem geändert hat. Gelesen wird aus der offenen Datei: Ein Ersetzen oder
     * Löschen daneben (rename, unlink) ändert sie nicht mehr.
     *
     * @param array{path:string, sha256:string, stat:string} $f
     * @return resource|null
     */
    private static function openChecked(array $f): mixed
    {
        $fp = @fopen($f['path'], 'rb');
        if ($fp === false) return null;
        if (AttachmentCheck::statKey($fp) === $f['stat'] || AttachmentCheck::handleIs($fp, $f['sha256'])) return $fp;
        fclose($fp);
        return null;
    }

    /**
     * v3.1.0 — Export gestreamt (für `GET /api/backup/export`): Mit Belegen
     * wäre das Backup sonst zweimal ganz im Speicher (base64 und JSON). Eine
     * beschädigte Datei bricht wie bisher mit 503 ab — geprüft wird vor dem
     * ersten Byte.
     *
     * @param callable(string): void $w
     */
    public function streamExport(callable $w, bool $withFiles = true): void
    {
        foreach ($this->potFiles() as $file) $this->store->read($file, []);   // wirft bei beschädigter Datei
        $this->writeBackup($w, $withFiles);
    }

    /** Alle Topf-Dateien (ohne meta.json). @return list<string> */
    private function potFiles(): array
    {
        $files = array_values(self::TOP_POTS);
        foreach (Utilities::keys() as $key) {
            foreach (self::UTILITY_POTS as $pot) $files[] = "$key/$pot.json";
        }
        return $files;
    }

    /**
     * Belege mit vorhandener Datei, laut Index.
     *
     * @return array<string,string> id → absoluter Pfad
     */
    private function attachmentFiles(): array
    {
        $out = [];
        $idx = $this->store->exists(AttachmentService::INDEX) ? $this->store->read(AttachmentService::INDEX, []) : [];
        foreach (is_array($idx) ? $idx : [] as $a) {
            $id = (string)($a['id'] ?? '');
            if (!preg_match(AttachmentService::ID, $id)) continue;
            $path = $this->store->path('attachments/' . $id . '.' . AttachmentService::extension((string)($a['mime'] ?? '')));
            if (is_file($path)) $out[$id] = $path;
        }
        return $out;
    }

    /**
     * Spielt ein Backup ein.
     *
     * @param bool $dryRun              nur prüfen und berichten, nichts schreiben
     * @param bool $allowWithoutSnapshot auch einspielen, wenn der
     *                                   Sicherungs-Snapshot scheitert
     * @param string|null $followup     v3.14.0 (O6b) — Merker „Wieder in Betrieb“ setzen (RestoreFollowup::SOURCES:
     *                                   `file`, `snapshot`); null (Beispielhaushalt, Tests) setzt keinen
     * @return array<string,mixed> Bericht
     */
    public function import(array $payload, bool $dryRun = false, bool $allowWithoutSnapshot = false, string $snapshotPrefix = 'pre-restore-',
        ?string $followup = null): array
    {
        return $this->importPayload($payload, $dryRun, $allowWithoutSnapshot, $snapshotPrefix, $followup, null, null);
    }

    /**
     * v3.15.0 (Paket res) — Spielt eine Sicherung aus einem Strom ein (Upload `POST /api/backup/import`), ohne sie ganz in
     * den Speicher zu holen: Durchgang 1 liest die Töpfe und misst jeden Beleg (Backup\StreamReader), dann prüft plan()
     * alles wie bisher, ohne zu schreiben; Durchgang 2 schreibt erst nach Snapshot und Merker jeden neuen Beleg von seiner
     * Stelle im Strom, erneut gemessen. Der Strom muss sich zurückspulen lassen (php://input seit PHP 5.6, Dateien).
     *
     * @param resource $in
     * @param int|null $maxBytes Grenze des Körpers (wirft `$tooLarge($maxBytes)` darüber)
     * @param \Closure(int): \Throwable|null $tooLarge
     * @throws Backup\SyntaxException kein gültiges JSON (wie `errors.http.bodyInvalid`)
     */
    public function importStream(mixed $in, bool $dryRun = false, bool $allowWithoutSnapshot = false, ?string $followup = null,
        ?int $maxBytes = null, ?\Closure $tooLarge = null): array
    {
        $payload = Backup\StreamReader::read($in, $maxBytes, $tooLarge);
        if ($payload !== null && !is_array($payload)) throw new Backup\SyntaxException('backup is not a JSON object');
        return $this->importPayload((array)$payload, $dryRun, $allowWithoutSnapshot, 'pre-restore-', $followup, $in, null);
    }

    /**
     * @param resource|null $source Strom, aus dem die Belege stammen (FileEntry::$offset), null bei einem Array
     * @param string|null $keep Snapshot, aus dem eingespielt wird: Die Rotation des Snapshots davor löscht ihn nicht
     */
    private function importPayload(array $payload, bool $dryRun, bool $allowWithoutSnapshot, string $snapshotPrefix,
        ?string $followup, mixed $source, ?string $keep): array
    {
        $payload = self::unwrap($payload);
        $ver = (string)($payload['backup_version'] ?? '');
        if ($ver === '') {
            throw new \InvalidArgumentException($this->i18n->t('errors.backup.noVersionField'));
        }
        if (version_compare($ver, '3.0', '<')) {
            throw new \InvalidArgumentException(
                $this->i18n->t('errors.backup.versionUnsupported', ['ver' => $ver])
            );
        }
        // v3.15.0 — eine Sicherung aus einer neueren Version (Format nach BACKUP_VERSION) kennt Töpfe und Felder, die
        // diese App nicht kennt; eingespielt gingen sie still verloren. Bis v3.14 nahm die App sie an.
        if (version_compare($ver, self::BACKUP_VERSION, '>')) {
            throw new LocalizedException('errors.backup.versionNewer', ['ver' => $ver, 'appVer' => self::BACKUP_VERSION], 'backup from a newer version');
        }
        // N1004 — Schema-Version aus dem Backup darf nicht NEUER sein als
        // die App. Ein 1.2.0-Backup in eine 1.1.0-App einzuspielen würde
        // Schreibvorgänge mit unbekannten Feldern bedeuten und beim
        // nächsten Lesen Inkonsistenzen produzieren.
        $backupSchema = (string)($payload['meta']['schema_version'] ?? '');
        if ($backupSchema !== '' && version_compare($backupSchema, Migrator::SCHEMA_VERSION, '>')) {
            throw new \InvalidArgumentException(
                $this->i18n->t('errors.backup.schemaNewer', [
                    'schema'    => $backupSchema,
                    'appSchema' => Migrator::SCHEMA_VERSION,
                ])
            );
        }

        // v2.6.0 — erst alles prüfen, dann schreiben. Vorher schrieb der
        // Import Topf für Topf ungeprüft; `{"meters":[1,2]}` legte danach
        // Übersicht, Empfehlungen und Effizienz mit HTTP 500 lahm.
        [$writes, $report, $binaries] = $this->plan($payload);
        if ($report['problems'] !== []) {
            throw new BackupInvalidException(
                $this->i18n->t('errors.backup.invalid', ['count' => count($report['problems'])]),
                $report['problems']
            );
        }
        if ($dryRun) {
            return $report + ['dry_run' => true];
        }
        $writes = $this->alignReadingDevices($writes);   // v3.15.0 (#111)
        $writes = $this->assignFiledDocuments($writes, $report);   // v3.15.0 (#123)
        // v3.14.0 (O6b, D18) — Merker „Wieder in Betrieb“: mit den übrigen Dateien geschrieben (derselbe Rückweg); bringt die
        // Sicherung keine Einstellungen mit, bekommen die vorhandenen ihn
        if ($followup !== null) {
            $base = $writes['settings.json'] ?? $this->store->read('settings.json', []);
            $writes['settings.json'] = RestoreFollowup::stamp(is_array($base) ? $base : [], $followup);
        }

        // N1004 — Automatischer Sicherungs-Snapshot vor dem Restore. v2.6.0:
        // Scheitert er, bricht der Import ab, außer der Nutzer stimmt
        // ausdrücklich zu (bis v2.5.3 lief er ohne Rückweg weiter).
        // v3.14.0 (O1) — `$snapshotPrefix`: der Beispielhaushalt sichert unter `pre-demo-` (eigener Anlass, eigene
        // Aufbewahrung; DemoService merkt ihn sich als Rückweg)
        $autoSnapshot = null;
        try {
            $autoSnapshot = $this->saveSnapshot($snapshotPrefix, $keep);
        } catch (\Throwable $e) {
            if (!$allowWithoutSnapshot) {
                throw new ConflictException($this->i18n->t('errors.backup.snapshotFailed'), 0, $e);
            }
            $autoSnapshot = ['error' => $e->getMessage()];
        }

        // Schreiben mit Rückweg: Scheitert eine Datei mittendrin (Platte voll),
        // werden die schon geschriebenen auf ihren alten Stand zurückgesetzt.
        // v3.12.0 — und ein Merker für den Fall, dass der Prozess selbst endet (Abbruch, Speicher- oder
        // Zeitlimit): Dann läuft kein catch, und es blieb ein Haushalt aus alten und neuen Dateien ohne
        // Hinweis. Steht der Merker beim nächsten Gesundheitscheck noch da, meldet er `degraded` mit der
        // Sicherung, die vor dem Einspielen entstand (HealthCheckService, Prüfung `restore`).
        $this->store->write(self::RESTORE_MARKER, [
            'started_at' => date('c'),
            'snapshot'   => is_string($autoSnapshot) ? $autoSnapshot : null,
        ]);
        $done = [];
        $newFiles = [];
        $aside = [];   // v3.15.1 (#142) — ersetzte Dateien, bis alles geschrieben ist: Datei → wohin gelegt
        try {
            // v3.1.0 — erst die Belege, dann der Index: Ein Index-Eintrag zeigt
            // nie auf eine Datei, die noch fehlt. Gleiche ID = gleicher Inhalt
            // (sha256 geprüft); vorhandene Dateien bleiben unberührt.
            // v3.15.0 (Paket res) — Datei für Datei (writeEntry), nie alle zugleich im Speicher
            // v3.15.1 (#142) — „vorhanden“ heißt: mit dem Inhalt aus der Sicherung. Eine beschädigte Datei wird ersetzt; bis
            // dahin blieb sie liegen, und auch eine gute Sicherung heilte sie nicht.
            foreach ($binaries as $rel => $entry) {
                $path = $this->store->path($rel);
                if (is_file($path)) {
                    if (@filesize($path) === $entry->size && AttachmentCheck::contentIs($path, $entry->sha256) !== null) continue;
                    $old = $path . '.tmp.' . bin2hex(random_bytes(4));   // Rest eines Abbruchs räumt der Gesundheitscheck ab
                    if (@rename($path, $old)) $aside[$path] = $old;
                }
                $this->writeEntry($rel, $entry, $source);
                $newFiles[] = $rel;
            }
            foreach ($writes as $file => $data) {
                $before = $this->store->exists($file) ? @file_get_contents($this->store->path($file)) : null;
                $this->store->write($file, $data);
                $done[$file] = $before;
            }
        } catch (\Throwable $e) {
            foreach ($done as $file => $before) {
                if ($before === null) { $this->store->delete($file); continue; }
                @file_put_contents($this->store->path($file), $before, LOCK_EX);
            }
            foreach ($newFiles as $rel) @unlink($this->store->path($rel));
            foreach ($aside as $path => $old) @rename($old, $path);
            $this->store->delete(self::RESTORE_MARKER);   // zurückgesetzt: wieder ein Stand aus einem Guss
            throw $e;
        }
        $this->store->delete(self::RESTORE_MARKER);
        foreach ($aside as $old) @unlink($old);

        // v3.3.0 (F1021) — kam ein neuer Index, fallen Reihen ohne Eintrag weg
        // (sonst lägen nach einem Haushaltswechsel Reihen des vorigen herum)
        if (array_key_exists(IntervalService::INDEX, $writes)) {
            $keep = [];
            foreach ((array)($writes[IntervalService::INDEX]['series'] ?? []) as $s) $keep[(string)($s['id'] ?? '')] = true;
            foreach ($this->store->glob(IntervalService::DIR . '/*.json') as $base) {
                if (!isset($keep[substr($base, 0, -5)])) $this->store->delete(IntervalService::DIR . '/' . $base);
            }
        }

        // v3.15.1 (#142) — die Sicherung davor ließ einen beschädigten Beleg aus: gesagt, nur wenn es ihn gibt
        return $report + ['auto_snapshot_before_restore' => $autoSnapshot] + (is_string($autoSnapshot) && $this->leftOut !== [] ? [self::LEFT_OUT => $this->leftOut] : []);
    }

    /**
     * Packt die Antwort-Hülle von `GET /api/backup/export` aus. Eine per
     * `curl …/backup/export > backup.json` gesicherte Datei ließ sich bisher
     * nicht zurückspielen („Kein backup_version-Feld").
     */
    public static function unwrap(array $payload): array
    {
        if (!isset($payload['backup_version']) && isset($payload['data']['backup_version']) && is_array($payload['data'])) {
            return $payload['data'];
        }
        return $payload;
    }

    /**
     * v3.15.0 (Paket res) — einen geprüften Beleg schreiben. Aus einem Array wie bisher; aus einem Strom liest Durchgang 2
     * ihn von seiner Stelle, schreibt ihn in eine Temp-Datei und benennt sie nur um, wenn er wieder genau so ankommt wie
     * in Durchgang 1 geprüft (Prüfsumme, Größe, Art). Sonst bleibt nichts liegen, und der Rückweg des Imports greift.
     *
     * @param resource|null $source
     */
    private function writeEntry(string $rel, Backup\FileEntry $entry, mixed $source): void
    {
        if ($entry->base64 !== null) {
            $this->store->writeBinary($rel, (string)base64_decode($entry->base64, true));
            return;
        }
        if ($source === null || $entry->offset === null) throw new \LogicException('backup source missing for ' . $rel);
        $this->store->writeBinaryStream($rel, function ($fp) use ($entry, $source, $rel): void {
            $again = Backup\StreamReader::entryAt($source, $entry->offset, function (string $bytes) use ($fp, $rel): void {
                if (fwrite($fp, $bytes) !== strlen($bytes)) throw new \RuntimeException('Could not write file: ' . $rel);
            });
            if (!$again->sameAs($entry) || AttachmentService::sniff($again->head) !== AttachmentService::sniff($entry->head)) {
                throw new \RuntimeException('Backup file changed between check and write: ' . $rel);
            }
        });
    }

    /**
     * Prüft den Inhalt und stellt die Schreibvorgänge zusammen.
     *
     * Teil-Restore (dokumentiert): Ein Topf, der im Backup fehlt, bleibt
     * unverändert. Der Bericht nennt ihn unter `untouched`.
     *
     * @return array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,Backup\FileEntry>}
     */
    private function plan(array $payload): array
    {
        $problems = [];
        $writes = [];
        // v3.14.0 — `unlinked`: Einträge ohne ihren Zähler, Elternzähler oder ihre Gruppe, je Verbrauchsart und Topf (s. unlinked());
        // `outdated`: Einträge mit Werten, die den heutigen Regeln nicht entsprechen, je Topf (s. u.)
        $report = ['utilities' => [], 'untouched' => [], 'problems' => [], 'unlinked' => [], 'outdated' => []];
        // v3.14.0 — „Was die App exportiert, spielt sie wieder ein“: Ein Wert, den der Bestand meldet (DataIssues::findingsOf,
        // etwa ein Stand im Jahr 0150 oder eine Notiz als Objekt), ist kein Problem. Der Import übernimmt ihn wie gesichert und
        // zählt die Zeile unter `outdated`; der Bestand liest ihn seit 3.13.0 ohne Fehler (FieldRules::view) und nennt ihn
        // danach in der Diagnose. Bis 3.13 wies der Import ihn ab, auch die eigene Sicherung und jeden Snapshot davon (und
        // damit „Beispielhaushalt verlassen → Zum Stand davor“). $tolerated: Topf → Zeile → Feld ('' bei Töpfen mit
        // Schlüsseln); $outdated: Topf → Zeile; $blocked: Töpfe mit einem echten Problem.
        $stock = new DataIssues($this->store);
        $tolerated = [];
        $outdated = [];
        $blocked = [];
        $tolerate = function (string $pot, mixed $data) use ($stock, &$tolerated): void {
            $keyed = in_array($pot, ['settings', 'temperatures', 'recommendations_dismissed'], true);
            foreach ($stock->findingsOf($pot, $data) as $row => $found) {
                // eine Kennung mit unzulässigen Zeichen bleibt ein Problem (die Prüfung meldet sie unter derselben Art)
                if ($pot === 'recommendations_dismissed' && !self::safeId((string)$row)) continue;
                foreach ($found as $f) {
                    [$kind, $field] = self::kindAndField($f);
                    if (in_array($kind, self::AS_SAVED_KINDS, true)) $tolerated[$pot][(string)$row][$keyed ? '' : $field] = true;
                }
            }
        };
        // v3.13.0 (Paket F) — `$extra` (Feld und Grenze bei too_long) entfällt seit v3.14.0: Einen zu langen Text meldet der
        // Bestand ebenso (DataIssues, dieselbe Funktion TextLimits::problems), der Import übernimmt ihn wie gesichert
        // v3.13.0 — je Topf laufen alle Prüfungen (bisher endete die Kette am ersten Fund: Ein Stand „abc“ verdeckte einen
        // Wahrheitswert „womöglich“ in derselben Datei). Ein Feld einer Zeile meldet nur der erste, der es findet
        // (`counter` und `counter:counter`, `date:date` und `date_range:date` sind derselbe Fund); ein Feld in den
        // Einträgen einer Liste entfällt nur, wenn die Liste selbst schon gemeldet ist (`amount:working_prices`).
        $seen = [];
        $problem = function (string $pot, ?int $index, string $what) use (&$problems, &$seen, &$tolerated, &$outdated, &$blocked): void {
            // v3.14.0 — ein Wert, den der Bestand an dieser Zeile und diesem Feld meldet: wie gesichert, als Hinweis gezählt
            [$kind, $at] = self::kindAndField($what);
            $rowKey = $index !== null ? (string)$index : self::keyOf($pot, $what);
            if (in_array($kind, self::AS_SAVED_KINDS, true) && isset($tolerated[$pot][$rowKey][$index !== null ? $at : ''])) {
                $outdated[$pot][$rowKey] = true;
                return;
            }
            $blocked[$pot] = true;
            $field = str_contains($what, ':') ? explode(':', $what, 2)[1] : $what;
            $row = $pot . '|' . ($index ?? ($pot === 'settings' ? explode('.', $field, 2)[0] : '')) . '|';
            if ($index === null && $pot !== 'settings') $field = $what;   // Fund am ganzen Topf: die Art zählt mit
            $top = explode('.', $field, 2)[0];
            if (isset($seen[$row . $field]) || ($top !== $field && isset($seen[$row . $top]))) return;
            $seen[$row . $field] = true;
            if (count($problems) < 50) $problems[] = ['pot' => $pot, 'index' => $index, 'problem' => $what];
        };

        foreach (self::TOP_POTS as $key => $file) {
            if (!array_key_exists($key, $payload)) { $report['untouched'][] = $key; continue; }
            if (!is_array($payload[$key])) { $problem($key, null, 'not_an_object'); continue; }
            $tolerate($key, $payload[$key]);   // v3.14.0 — was der Bestand an diesem Topf meldet, vor der ersten Prüfung
            self::checkLengths($key, $payload[$key], $key, $problem);   // v3.13.0 (Paket F) — Freitext über der Grenze
            if ($key === 'temperatures') {
                foreach ($payload[$key] as $date => $v) {
                    // v3.14.0 — ein Fund je Tag, danach geht die Prüfung weiter (bisher endete sie am ersten Tag; der Bestand
                    // nennt jeden Tag, DataIssues). Dieselbe Regel wie Bestand und Rechnung: Support\TemperatureRules.
                    if (!Dates::isIsoDate((string)$date) || !is_array($v)) { $problem($key, null, "entry:$date"); continue; }
                    // v3.12.0 — wie der Schreibweg: Tag 1900 bis 2100, Temperaturen endliche Zahlen in −90 … 60 °C
                    if (!Dates::inInputRange((string)$date)) { $problem($key, null, "date_range:$date"); continue; }
                    // v3.14.0 — gelesen wie am Schreibweg (Input::decimal: „12,5“ ist 12,5) und als Zahl geschrieben; bisher wies
                    // `is_numeric` „12,5“ ab, und „12.5“ blieb Text
                    foreach (TemperatureRules::FIELDS as $f) {
                        if (!isset($v[$f])) continue;
                        $n = TemperatureRules::value($v[$f]);
                        if ($n === null) { $problem($key, null, "value:$date.$f"); continue 2; }
                        if (is_string($v[$f])) $payload[$key][$date][$f] = $n;
                    }
                    // v3.13.0 (Paket sonne) — Einstrahlung optional, sonst eine Zahl von 0 bis 15 kWh/m² am Tag
                    // v3.14.0 — danach geht die Prüfung weiter wie bei den übrigen Funden (bis 3.13 endete sie hier; der Bestand nennt
                    // jeden Tag, und wie gesichert übernommen zählt jeder Tag unter `outdated`)
                    if (isset($v['rad']) && TemperatureService::radValue($v['rad']) === null) { $problem($key, null, "value:$date.rad"); continue; }
                    if (isset($v['rad']) && is_string($v['rad'])) $payload[$key][$date]['rad'] = TemperatureService::radValue($v['rad']);   // v3.14.0 — als Zahl
                }
            }
            if ($key === 'reminders' && $this->checkList($payload[$key], $key, ['id'], [], $problem)) self::checkValues('reminders', $payload[$key], $key, $problem);
            // v3.12.0 (m4b) — Angaben für Briefe: Text oder nichts. v3.15.0 — bleibt bewusst: Eine Zahl dort meldet der Bestand
            // nicht, nur diese Prüfung weist sie ab; Liste, Objekt und Wahrheitswert meldet er, der Import übernimmt sie wie
            // gesichert (BackupLetterSettingsFormTest)
            if ($key === 'settings') {
                foreach (self::PERSONAL_FIELDS['settings'] as $f) {
                    if (array_key_exists($f, $payload[$key]) && !is_string($payload[$key][$f]) && $payload[$key][$f] !== null) $problem($key, null, "personal:$f");
                }
                // v3.12.0 — jede Einstellung wie über PATCH /api/settings geprüft (SettingsService::problems):
                // `forecast_model: []` legte nach dem Einspielen bisher 34 Ansichten lahm, ohne Meldung
                $check = new SettingsService($this->store);
                $check->attachI18n($this->i18n);
                // v3.13.0 — null heißt „nicht eingetragen“ wie im Bestand (SettingsService::storedProblems): Eine ältere
                // Version schrieb geleerte Felder als null, der eigene Export davon spielte sich bisher nicht ein
                foreach ($check->problems(array_filter($payload[$key], fn($v) => $v !== null)) as $k) $problem($key, null, "setting:$k");
                // v3.14.0 — eine Zahl in Textform („182,5“) gespeichert wie über PATCH /api/settings, als Zahl. Bisher blieb der
                // Text stehen, und die Leser rechneten mit `(float)"182,5"` 182
                $payload[$key] = $check->numbersAsStored($payload[$key]);
            }
            if ($key === 'ev_sessions') $this->checkList($payload[$key], $key, ['id', 'meter_id', 'date', 'charged_kwh'], ['date'], $problem);
            // v3.13.0 (K2d) — ausgeblendete Empfehlungen: je Kennung ein Tag „bis“ (wie POST …/dismiss)
            if ($key === 'recommendations_dismissed') {
                foreach ($payload[$key] as $rid => $until) {
                    // v3.14.0 — jede Kennung (bis 3.13 endete die Prüfung an der ersten; ein Tag, den der Bestand meldet, zählt
                    // unter `outdated`)
                    if (!self::safeId((string)$rid) || FieldRules::problem('date', $until) !== null || !is_string($until)) { $problem($key, null, "date:$rid"); continue; }
                }
            }
            // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung: Kennung, Zähler, Tag, Betrag als Zahl, Zeitraum als Tage
            if ($key === 'feed_in_payouts' && $this->checkList($payload[$key], $key, ['id', 'meter_id', 'date', 'amount'], ['date', 'period_from', 'period_until'], $problem)) {
                foreach ($payload[$key] as $i => $p) {
                    // v3.13.0 — der Betrag gelesen wie am Schreibweg (Input::decimal, „12,5“ ist 12,5) und als Zahl geschrieben
                    $amt = \Energietracker\Support\Input::decimal($p['amount']);
                    if (!is_string($p['id']) || !preg_match(FeedInPayoutService::ID, $p['id'])) $problem($key, $i, 'id');
                    elseif ($amt === null || abs($amt) > FeedInPayoutService::AMOUNT_MAX) $problem($key, $i, 'amount');
                    elseif (is_string($p['amount'])) $payload[$key][$i]['amount'] = $amt;
                }
            }
            if ($key === 'tenancies') {
                $this->checkList($payload[$key], $key, ['id', 'start'], ['start'], $problem);
                // v3.11.0 (E) — Zuständigkeit am Mietverhältnis: dieselbe Form wie an Zählern und Verträgen
                if (array_is_list($payload[$key])) self::checkAssignees(array_filter($payload[$key], 'is_array'), $key, $problem);
            }
            // v3.4.0 (F1024) — Verlauf: Kennung, Aktion, Gegenstand, Tag
            if ($key === 'activity') {
                $this->checkList($payload[$key], $key, ['id', 'action', 'subject', 'done_on'], ['done_on'], $problem);
                foreach (array_is_list($payload[$key]) ? $payload[$key] : [] as $i => $e) {
                    if (!is_array($e)) continue;
                    if (array_key_exists('action', $e) && !in_array($e['action'], ActivityService::ACTIONS, true)) $problem($key, $i, 'action');
                    if (array_key_exists('subject', $e) && (!is_array($e['subject']) || !is_string($e['subject']['kind'] ?? null)
                        || !is_string($e['subject']['occurrence'] ?? null))) $problem($key, $i, 'subject');
                    // v3.15.0 (#121) — die Notiz nur als Text, wie an den Schreibwegen (ActivityService::cleanNote, Lektion 121)
                    if (isset($e['note']) && !is_string($e['note'])) $problem($key, $i, 'note');
                }
            }
            if ($key === 'tenancy_statements') {
                $this->checkList($payload[$key], $key, ['id', 'tenancy_id', 'period_from', 'period_to'], ['period_from', 'period_to'], $problem);
            }
            // v3.7.0 — Posteingang: Kennung, Prüfsumme, Status aus der Liste
            if ($key === 'inbox' && $this->checkList($payload[$key], $key, ['id', 'sha256', 'status'], [], $problem)) {
                foreach ($payload[$key] as $i => $e) {
                    if (!preg_match(InboxService::ID, (string)$e['id'])) $problem($key, $i, 'id');
                    elseif (!in_array($e['status'], InboxService::STATUSES, true)) $problem($key, $i, 'status');
                }
            }
            // v3.6.0 — Personenverzeichnis: {last_no, people: [{id, name, …}]} oder leer ([] aus completePayload)
            if ($key === 'people') {
                $list = $payload[$key] === [] ? [] : ($payload[$key]['people'] ?? null);
                if (!is_array($list) || !array_is_list($list)) { $problem($key, null, 'not_a_list'); continue; }
                foreach ($list as $i => $p) {
                    if (!is_array($p) || !is_string($p['id'] ?? null) || !preg_match(PeopleService::ID, $p['id'])) $problem($key, $i, 'id');
                    elseif (!is_string($p['name'] ?? null)) $problem($key, $i, 'missing:name');
                }
                // der Zähler geht durch ein älteres Backup nicht zurück
                try { $current = $this->store->read($file, []); } catch (\Throwable) { $current = []; }
                // v3.13.0 — ein leeres Verzeichnis bleibt leer (der eigene Export spielt sich unverändert ein)
                $empty = $payload[$key] === [] && PeopleService::normalize($current) === PeopleService::normalize([]);
                $writes[$file] = $empty ? [] : PeopleService::mergeForImport($payload[$key], $current);
                $report[$key] = count($list);
                continue;
            }
            if ($key === 'attachments' && $this->checkList($payload[$key], $key, ['id', 'kind', 'mime', 'size', 'sha256'], [], $problem)) {
                foreach ($payload[$key] as $i => $a) {
                    if (!preg_match(AttachmentService::ID, (string)$a['id'])) $problem($key, $i, 'id');
                    elseif (AttachmentService::extension((string)$a['mime']) === 'bin') $problem($key, $i, 'mime');
                }
            }
            // v3.13.0 (K2d) — Termine und Mietverhältnisse nach denselben Regeln wie die Töpfe je Verbrauchsart
            // (Support\FieldRules): Wahrheitswerte als true/false, Text statt Liste, Tage im Eingabebereich
            // v3.13.0 — auch nach einem Fund derselben Datei (keine zweite Meldung je Feld: $problem)
            // v3.14.0 — normalisiert auch mit Werten, die der Import wie gesichert übernimmt (ein echtes Problem verhindert das
            // Schreiben ohnehin: import() wirft vor dem ersten Schreiben)
            if (isset(FieldRules::FIELDS[$key]) && array_is_list($payload[$key])) {
                self::checkRules($key, $payload[$key], $key, $problem);
                $payload[$key] = self::normalized($key, $payload[$key]);
            }
            $writes[$file] = $payload[$key];
            // der Index der Viertelstundenreihen zählt seine Reihen, nicht seine zwei Schlüssel
            $report[$key] = $key === 'intervals' ? count((array)($payload[$key]['series'] ?? [])) : count($payload[$key]);
        }

        // v3.1.0 — Belege: jede Datei gegen sha256 und Inhaltstyp des Index
        $binaries = [];
        if (isset($payload['attachment_files'])) {
            $files = $payload['attachment_files'];
            $index = [];
            foreach (is_array($payload['attachments'] ?? null) ? $payload['attachments'] : [] as $a) {
                if (is_array($a) && isset($a['id'])) $index[(string)$a['id']] = $a;
            }
            if (!is_array($files)) {
                $problem('attachment_files', null, 'not_an_object');
                $files = [];
            }
            // v3.15.0 (Paket res) — ein Beleg ist ein Backup\FileEntry: aus einer Datei nur gemessen (Prüfsumme, Größe, erste
            // Bytes), aus einem Array wie bisher dekodiert, einer zur Zeit. Dieselben Prüfungen in derselben Reihenfolge;
            // die Kennung ist geprüft, bevor aus ihr ein Dateiname wird.
            foreach ($files as $id => $value) {
                $id = (string)$id;
                $a = $index[$id] ?? null;
                if ($a === null || !preg_match(AttachmentService::ID, $id)) { $problem('attachment_files', null, "unknown:$id"); continue; }
                $f = $value instanceof Backup\FileEntry ? $value : Backup\FileEntry::fromBase64($value);
                if (!$f->valid || !hash_equals((string)$a['sha256'], $f->sha256)) { $problem('attachment_files', null, "sha256:$id"); continue; }
                if (AttachmentService::sniff($f->head) !== $a['mime']) { $problem('attachment_files', null, "mime:$id"); continue; }
                // v3.15.0 (Paket res) — nie größer, als der einzige Schreibweg einen Beleg annimmt (AttachmentService::maxBytes,
                // die Grenzen gelten seit v3.1.0 unverändert): Eine eigene Sicherung erfüllt das immer
                if ($f->size > AttachmentService::maxBytes((string)$a['mime'])) { $problem('attachment_files', null, "size:$id"); continue; }
                $binaries['attachments/' . $id . '.' . AttachmentService::extension((string)$a['mime'])] = $f;
            }
            $report['attachment_files'] = count($binaries);
        }

        // v3.3.0 (F1021) — Viertelstundenreihen: nur solche aus dem Index des
        // Backups, mit gültiger ID und einer Werteliste
        if (isset($payload['interval_files'])) {
            $known = [];
            foreach ((array)($payload['intervals']['series'] ?? []) as $s) if (is_array($s)) $known[(string)($s['id'] ?? '')] = true;
            $files = is_array($payload['interval_files']) ? $payload['interval_files'] : null;
            if ($files === null) $problem('interval_files', null, 'not_an_object');
            $n = 0;
            foreach ($files ?? [] as $id => $content) {
                $id = (string)$id;
                if (!preg_match(IntervalService::ID, $id) || !isset($known[$id]) || !is_array($content['values'] ?? null)) {
                    $problem('interval_files', null, "invalid:$id");
                    continue;
                }
                $writes[IntervalService::DIR . "/$id.json"] = $content;
                $n++;
            }
            $report['interval_files'] = $n;
        }

        $utilities = $payload['utilities'] ?? null;
        if ($utilities !== null && !is_array($utilities)) {
            $problem('utilities', null, 'not_an_object');
            $utilities = [];
        }
        foreach ((array)$utilities as $key => $bucket) {
            if (!Utilities::exists((string)$key)) { $problem((string)$key, null, 'unknown_utility'); continue; }
            if (!is_array($bucket)) { $problem((string)$key, null, 'not_an_object'); continue; }
            $counts = [];
            $refs = $this->knownTargets((string)$key, $bucket);   // v3.13.0 (K2d) — Zähler und Gruppen nach dem Einspielen
            foreach (self::UTILITY_POTS as $pot) {
                if (!array_key_exists($pot, $bucket)) { $report['untouched'][] = "$key/$pot"; continue; }
                $list = $bucket[$pot];
                $tolerate("$key/$pot", $list);   // v3.14.0 — was der Bestand an diesem Topf meldet, vor der ersten Prüfung
                [$required, $dates] = match ($pot) {
                    'meters'       => [['id', 'devices'], []],
                    'readings'     => [['id', 'meter_id', 'date', 'counter'], ['date']],
                    'contracts'    => [['id', 'meter_id', 'start'], ['start']],
                    'deliveries'   => [['id', 'date'], ['date']],
                    'meter_groups' => [['id'], []],
                    'periods'      => [['id', 'meter_id', 'from', 'to'], ['from', 'to']],
                    'bills'        => [['id', 'meter_id', 'period_from', 'period_to'], ['period_from', 'period_to']],
                };
                // v3.13.0 (K2d) — checkRules: dieselben Regeln wie Schreibwege und Bestand (Support\FieldRules)
                // v3.13.0 — alle Prüfungen laufen, auch nach einem Fund (der Bericht nennt jeden Fund, wie der Bestand);
                // Zeilen, die keine Objekte sind, meldet checkList, die übrigen Prüfungen sehen nur die Objekte
                $ok = $this->checkList($list, "$key/$pot", $required, $dates, $problem);
                if (is_array($list) && array_is_list($list)) {
                    $rows = array_filter($list, 'is_array');
                    if (in_array($pot, ResponsibilityService::POTS, true)) $ok = self::checkAssignees($rows, "$key/$pot", $problem) && $ok;
                    $ok = self::checkPersonal($rows, $pot, "$key/$pot", $problem) && $ok;
                    $ok = self::checkValues($pot, $rows, "$key/$pot", $problem) && $ok;
                    $ok = self::checkRules($pot, $list, "$key/$pot", $problem) && $ok;
                    $ok = self::checkLengths($pot, $list, "$key/$pot", $problem) && $ok;   // v3.13.0 (Paket F)
                    // v3.14.0 — `$ok` ist auch falsch, wenn nur Werte gefunden sind, die der Import wie gesichert übernimmt;
                    // geschrieben wird, wenn der Topf kein echtes Problem hat
                    if ($ok || !isset($blocked["$key/$pot"])) $writes["$key/$pot.json"] = self::normalized($pot, $list);
                    // v3.14.0 — Einträge ohne ihr Ziel: ein Hinweis, kein Problem (s. unlinked())
                    if (($n = self::unlinked($pot, $rows, $refs)) > 0) $report['unlinked'][(string)$key][$pot] = $n;
                }
                $counts[$pot] = is_array($list) ? count($list) : 0;
            }
            $report['utilities'][$key] = $counts;
        }

        if (isset($payload['meta']) && is_array($payload['meta'])) {
            $writes['meta.json'] = $payload['meta'];
        }
        $report['problems'] = $problems;
        // leer als Objekt `{}` (JSON), damit die Form der Antwort nicht wechselt (wie `data_issues.kinds`)
        if ($report['unlinked'] === []) $report['unlinked'] = new \stdClass();
        $report['outdated'] = $outdated === [] ? new \stdClass() : array_map('count', $outdated);
        return [$writes, $report, $binaries];
    }

    /**
     * v3.15.0 (#111) — Einspielen ist ein Weg, der die Gerätekette ändert: Die Ablesungen bekommen das Gerät, das zu Tag
     * und Stand passt (MeterService::alignReadings), gegen die eingespielten Zähler, sonst die vorhandenen. So rechnet
     * auch eine Sicherung aus einer älteren Version, in der ein Zählertausch nach den Ablesungen erfasst wurde, richtig.
     * Die Reparatur beim Start (Migrator::repair) deckt dasselbe ab, wenn die Sicherung ihr `meta` mitbringt; ohne `meta`
     * sähe sie den Merker der vorhandenen Daten.
     *
     * @param array<string,mixed> $writes Datei → Inhalt (plan())
     * @return array<string,mixed>
     */
    private function alignReadingDevices(array $writes): array
    {
        foreach (Utilities::keys() as $key) {
            if (Utilities::isDelivery($key)) continue;
            $rf = "$key/readings.json";
            $mf = "$key/meters.json";
            if (!array_key_exists($rf, $writes) && !array_key_exists($mf, $writes)) continue;
            try {
                $meters = $writes[$mf] ?? $this->store->read($mf, []);
                $readings = $writes[$rf] ?? $this->store->read($rf, []);
            } catch (\Energietracker\Storage\StorageCorruptedException) {
                continue;   // eine beschädigte vorhandene Datei bleibt, wie sie ist (das Einspielen soll sie nicht verhindern)
            }
            if (!is_array($meters) || !is_array($readings)) continue;
            [$aligned, $n] = MeterService::alignReadings($meters, $readings);
            if ($n > 0) $writes[$rf] = $aligned;
        }
        // erledigt: Die Reparatur beim Start muss nach diesem Einspielen nicht noch einmal schreiben
        if (is_array($writes['meta.json'] ?? null)) {
            $writes['meta.json'] = Migrator::withRepairDone($writes['meta.json'], Migrator::REPAIR_READING_DEVICES);
        }
        return $writes;
    }

    /**
     * v3.15.0 (#123) — wie alignReadingDevices für die Reparatur `inbox_assignments`: Abgelegte Dokumente einer Sicherung
     * aus 3.14 bekommen gleich ihre Zuordnung (Inbox\AssignmentRepair), gegen die eingespielten Zähler und Verträge,
     * sonst die vorhandenen. Der Bericht nennt die Zahl (`documents_assigned`, nur wenn es welche gibt).
     *
     * @param array<string,mixed> $writes Datei → Inhalt (plan())
     * @param array<string,mixed> $report
     * @return array<string,mixed>
     */
    private function assignFiledDocuments(array $writes, array &$report): array
    {
        if (is_array($writes[InboxService::FILE] ?? null)) {
            try {
                $read = fn(string $file): array => array_values(array_filter((array)($writes[$file] ?? $this->store->read($file, [])), 'is_array'));
                $meters = $contracts = [];
                foreach (Utilities::keys() as $u) {
                    $meters[$u] = $read("$u/meters.json");
                    $contracts[$u] = $read("$u/contracts.json");
                }
                [$next, $n] = Inbox\AssignmentRepair::plan($writes[InboxService::FILE], $meters, $contracts);
                if ($n > 0) {
                    $writes[InboxService::FILE] = $next;
                    $report['documents_assigned'] = $n;
                }
            } catch (\Throwable) {
                // das Einspielen geht vor; die Dokumente bleiben ohne Zuordnung, wie sie gesichert wurden
            }
        }
        if (is_array($writes['meta.json'] ?? null)) {
            $writes['meta.json'] = Migrator::withRepairDone($writes['meta.json'], Migrator::REPAIR_INBOX_ASSIGNMENTS);
        }
        return $writes;
    }

    /**
     * Liste von Objekten mit Pflichtfeldern und kalendergültigen Daten.
     *
     * @param callable(string, ?int, string): void $problem
     */
    private function checkList(mixed $list, string $pot, array $required, array $dates, callable $problem): bool
    {
        if (!is_array($list) || !array_is_list($list)) { $problem($pot, null, 'not_a_list'); return false; }
        $ok = true;
        foreach ($list as $i => $row) {
            if (!is_array($row)) { $problem($pot, $i, 'not_an_object'); $ok = false; continue; }
            foreach ($required as $f) {
                if (!array_key_exists($f, $row)) { $problem($pot, $i, "missing:$f"); $ok = false; }
            }
            foreach ($dates as $f) {
                if (isset($row[$f]) && !Dates::isIsoDate($row[$f])) { $problem($pot, $i, "date:$f"); $ok = false; }
                // v3.12.0 — derselbe Bereich wie auf den Schreibwegen (1900 bis 2100); ein Backup mit Jahr 0001
                // ging bisher ohne Meldung durch
                elseif (isset($row[$f]) && !Dates::inInputRange((string)$row[$f])) { $problem($pot, $i, "date_range:$f"); $ok = false; }
            }
            // v3.12.0 — Zählerstand wie beim Erfassen: endlich, ab 0, höchstens ReadingService::MAX_COUNTER
            // v3.13.0 — dieselbe Funktion wie der Schreibweg (FieldRules::counter, „12,5“ ist 12,5)
            if (isset($row['counter']) && FieldRules::counter($row['counter']) === null) { $problem($pot, $i, 'counter'); $ok = false; }
            if (isset($row['devices']) && (!is_array($row['devices']) || !array_is_list($row['devices']))) {
                $problem($pot, $i, 'devices'); $ok = false;
            }
            // v3.4.0 (N1020) — Kennungen ohne offensichtlich gefährliche Zeichen
            foreach ($row as $f => $v) {
                if (!is_string($f) || ($f !== 'id' && !str_ends_with($f, '_id')) || $v === null || self::safeId($v)) continue;
                $problem($pot, $i, "unsafe_id:$f"); $ok = false;
            }
            foreach (is_array($row['devices'] ?? null) ? $row['devices'] : [] as $d) {
                if (!is_array($d) || !isset($d['id']) || self::safeId($d['id'])) continue;
                $problem($pot, $i, 'unsafe_id:devices.id'); $ok = false;
                break;
            }
        }
        return $ok;
    }

    /**
     * v3.7.0 — Zuständigkeit an Zählern und Verträgen: `assignee_id` ist eine
     * Personen-ID wie im Verzeichnis (oder fehlt), `assignee_former` ein
     * Wahrheitswert. Ob es die Person gibt, prüft der Import nicht — ein
     * Backup ohne Topf `people` behält das vorhandene Verzeichnis; eine
     * unbekannte ID zeigt niemanden.
     *
     * @param list<array<string,mixed>> $list
     * @param callable(string, ?int, string): void $problem
     */
    private static function checkAssignees(array $list, string $pot, callable $problem): bool
    {
        $ok = true;
        foreach ($list as $i => $row) {
            $id = $row['assignee_id'] ?? null;
            if ($id !== null && (!is_string($id) || !preg_match(PeopleService::ID, $id))) { $problem($pot, $i, 'assignee_id'); $ok = false; }
            if (array_key_exists('assignee_former', $row) && !is_bool($row['assignee_former'])) { $problem($pot, $i, 'assignee_former'); $ok = false; }
        }
        return $ok;
    }

    /**
     * v3.12.0 — Was die Schreibwege abweisen, meldet der Import als Problem, statt es einzuspielen. Bisher
     * ging ein Vertrag mit `end: []`, ein Wahrheitswert als Text, eine Preisliste als Text oder ein Betrag
     * von 10³⁰⁸ ohne Meldung durch und legte danach Übersicht, Zu tun und Jahresbericht mit 500 lahm. Geprüft
     * wird die Form, nicht jede fachliche Regel des Dienstes (das Backup einer älteren Version bleibt lesbar).
     *
     * @param list<array<string,mixed>> $list
     * @param callable(string, ?int, string): void $problem
     */
    private static function checkValues(string $pot, array $list, string $name, callable $problem): bool
    {
        $ok = true;
        $bad = function (int $i, string $what) use ($name, $problem, &$ok): void { $problem($name, $i, $what); $ok = false; };
        $isBool = static fn(mixed $v): bool => $v === null || \Energietracker\Support\Input::bool($v) !== null;
        $dateOrEmpty = static fn(mixed $v): bool => $v === null || $v === '' || (Dates::isIsoDate($v) && Dates::inInputRange((string)$v));
        // v3.13.0 — Zahlen gelesen wie auf den Schreibwegen (Input::decimal: „12,5“ ist 12,5), bisher `is_numeric`
        $num = static fn(mixed $v): ?float => \Energietracker\Support\Input::decimal($v);
        $amount = static fn(mixed $v, bool $nonNeg): bool => $v === null || $v === ''
            || (($n = $num($v)) !== null && abs($n) <= ContractService::AMOUNT_MAX && (!$nonNeg || $n >= 0));
        $flags = match ($pot) {
            'readings'  => ['is_estimated', 'is_suspect', 'is_billing_only', 'is_verified', 'is_future'],
            'contracts' => ['is_shadow', 'auto_renews'],
            'meters'    => ['active'],
            'deliveries' => ['is_planned', 'fill_to_full'],
            'periods'   => ['is_estimated'],
            'reminders' => ['active'],
            default     => [],
        };
        $optionalDates = match ($pot) {
            'contracts' => ['end', 'min_term_end', 'price_guarantee_until'],
            'bills'     => ['issued_on', 'received_on', 'end_reading_on'],
            'reminders' => ['next_due', 'last_done'],
            default     => [],
        };
        foreach ($list as $i => $row) {
            foreach ($flags as $f) if (array_key_exists($f, $row) && !$isBool($row[$f])) $bad($i, "bool:$f");
            foreach ($optionalDates as $f) if (array_key_exists($f, $row) && !$dateOrEmpty($row[$f])) $bad($i, "date:$f");
            if ($pot === 'contracts') {
                $lists = ['working_prices' => 'ct_per_kwh', 'base_prices' => 'eur_per_month', 'advance_payments' => 'amount_eur',
                          'bonuses' => 'amount_eur', 'special_payments' => 'amount_eur'];
                foreach ($lists as $f => $amt) {
                    if (!array_key_exists($f, $row) || $row[$f] === null) continue;
                    if (!is_array($row[$f]) || !array_is_list($row[$f])) { $bad($i, "list:$f"); continue; }
                    foreach ($row[$f] as $e) {
                        if (!is_array($e) || !$amount($e[$amt] ?? null, $f !== 'special_payments' && $f !== 'bonuses')) { $bad($i, "amount:$f"); break; }
                    }
                }
                foreach (['trinkwasser', 'schmutzwasser'] as $block) {
                    if (!isset($row[$block])) continue;
                    if (!is_array($row[$block])) { $bad($i, "object:$block"); continue; }
                    foreach (['working_prices' => 'ct_per_m3', 'base_prices' => 'eur_per_month'] as $f => $amt) {
                        if (!isset($row[$block][$f])) continue;
                        if (!is_array($row[$block][$f]) || !array_is_list($row[$block][$f])) { $bad($i, "list:$block.$f"); continue; }
                        foreach ($row[$block][$f] as $e) if (!is_array($e) || !$amount($e[$amt] ?? null, true)) { $bad($i, "amount:$block.$f"); break; }
                    }
                }
                foreach (['notice_period_months' => 24, 'notice_period_days' => 730] as $f => $max) {
                    $v = $row[$f] ?? null;
                    if ($v !== null && $v !== '' && (($n = $num($v)) === null || $n < 0 || $n > $max || floor($n) != $n)) $bad($i, "number:$f");
                }
                if (!$amount($row['signup_bonus_eur'] ?? null, true)) $bad($i, 'number:signup_bonus_eur');
                // v3.15.0 — Preismodell und dynamisches Angebot nach der Regel des Schreibwegs ($name: „strom/contracts“)
                foreach (ContractService::priceModelProblems(explode('/', $name, 2)[0], $row) as $what) $bad($i, $what);
            }
            if ($pot === 'deliveries') {
                foreach (DeliveryService::LIMITS as $f => $max) {
                    $v = $row[$f] ?? null;
                    if ($v !== null && $v !== '' && (($n = $num($v)) === null || $n > $max)) $bad($i, "number:$f");
                }
            }
            if ($pot === 'periods') {
                $v = $row['value'] ?? null;
                if ($v !== null && (($n = $num($v)) === null || $n < 0 || $n > ReadingService::MAX_COUNTER)) $bad($i, 'number:value');
            }
            if ($pot === 'reminders') {
                if (isset($row['recurrence']) && !in_array($row['recurrence'], ReminderService::RECURRENCES, true)) $bad($i, 'recurrence');
                $m = $row['recurrence_months'] ?? null;
                if ($m !== null && (($n = $num($m)) === null || $n < 0 || $n > 1200 || floor($n) != $n)) $bad($i, 'number:recurrence_months');
            }
            if ($pot === 'bills') {
                foreach (['invoice', 'co2'] as $f) if (isset($row[$f]) && !is_array($row[$f])) $bad($i, "object:$f");
                foreach (['items', 'factors'] as $f) if (isset($row[$f]) && (!is_array($row[$f]) || !array_is_list($row[$f]))) $bad($i, "list:$f");
            }
        }
        return $ok;
    }

    /**
     * v3.13.0 (K2d) — dieselben Regeln wie Schreibwege und Bestand (Support\FieldRules): Text statt Liste oder Objekt
     * (Name, Titel, Notiz), Zahlen mit Grenzen (Tank, Anfangsstand, Preis je Ablesung, Lieferung), Tage im
     * Eingabebereich auch in Listen (Peilstände, Zäsuren, Abschnitte des Brennwerts), Wahrheitswerte nach der einen
     * Regel. Dazu, was nur im Ganzen zu prüfen ist: jede Kennung einmal je Topf (`duplicate_id`). Bisher spielte der
     * Import zwei Ablesungen mit derselben Kennung ein, eine Notiz als Objekt, einen Zählernamen als Liste (danach 500)
     * und `is_shadow: "false"` als Text (die Leser fragen `empty()`: der laufende Vertrag fiel aus dem Saldo).
     *
     * v3.14.0 — Verweise ins Leere sind kein Problem mehr (unlinked()). 3.13.0 wies sie hier ab (`reference:<feld>`).
     *
     * @param array<array-key,mixed> $list
     * @param callable(string, ?int, string): void $problem
     */
    private static function checkRules(string $pot, array $list, string $name, callable $problem): bool
    {
        $ok = true;
        $seen = [];
        foreach ($list as $i => $row) {
            if (!is_array($row)) continue;
            // die Arten stehen in FieldRules::KINDS (BackupProblemCatalogTest)
            foreach (FieldRules::problems($row, $pot) as $fieldRule) { $problem($name, (int)$i, $fieldRule); $ok = false; }
            $id = $row['id'] ?? null;
            if (is_string($id) || is_int($id)) {
                if (isset($seen[(string)$id])) { $problem($name, (int)$i, 'duplicate_id'); $ok = false; }
                $seen[(string)$id] = true;
            }
        }
        return $ok;
    }

    /**
     * v3.14.0 — „Was die App exportiert, spielt sie wieder ein.“ Einträge, deren Zähler, Elternzähler oder Gruppe es nach
     * dem Einspielen nicht gibt (dieselbe Regel wie der Bestand: FieldRules::references), übernimmt der Import wie
     * gesichert: nichts gelöscht, nichts verändert. Der Bericht zählt sie je Verbrauchsart und Topf (`unlinked`), die
     * Vorschau nennt sie als Hinweis, danach nennt sie die Diagnose (DataIssues, Wirkung `notice`).
     *
     * Bis 3.13 wies der Import sie ab (`reference:<feld>`, seit 3.13.0 auch Elternzähler und Gruppe am Zähler). Ein
     * Bestand aus einer frühen Version mit Lieferungen an einem längst ersetzten Tank lief ohne Fehler, seine eigene
     * Sicherung, jeder Snapshot davon und damit „Beispielhaushalt verlassen → Zum Stand davor“ ließen sich aber nicht
     * einspielen. Die Schreibwege prüfen Verweise weiter (`errors.common.meterNotFound` …), und ein Zähler mit Werten
     * lässt sich nicht löschen: Neue Einträge dieser Art entstehen nicht.
     *
     * @param list<array<string,mixed>>|array<int,array<string,mixed>> $rows
     * @param array{meters: array<string,true>, groups: array<string,true>} $refs Zähler und Gruppen nach dem Einspielen
     */
    /**
     * v3.14.0 — Art und oberstes Feld eines Funds: `date_range:tank_levels.date` → [date_range, tank_levels]; ohne Angabe ist
     * die Art das Feld (`counter` → [counter, counter]).
     *
     * @return array{0:string, 1:string}
     */
    private static function kindAndField(string $what): array
    {
        [$kind, $arg] = explode(':', $what, 2) + [1 => ''];
        return [$kind, explode('.', $arg !== '' ? $arg : $kind, 2)[0]];
    }

    /**
     * v3.14.0 — Zeile eines Funds an einem Topf mit Schlüsseln statt Index: der Schlüssel der Einstellung
     * (`setting:advance_due_day`), der Tag der Temperatur (`value:2025-01-10.avg`, `entry:2025-13-01`), die Kennung der
     * ausgeblendeten Empfehlung (`date:<kennung>`, die Kennung darf Punkte enthalten).
     */
    private static function keyOf(string $pot, string $what): string
    {
        $arg = explode(':', $what, 2)[1] ?? '';
        return match ($pot) {
            'temperatures'              => str_starts_with($what, 'value:') && str_contains($arg, '.') ? substr($arg, 0, (int)strrpos($arg, '.')) : $arg,
            'recommendations_dismissed' => $arg,
            default                     => explode('.', $arg, 2)[0],
        };
    }

    private static function unlinked(string $pot, array $rows, array $refs): int
    {
        $n = 0;
        foreach ($rows as $row) if (FieldRules::references($pot, $row, $refs) !== []) $n++;
        return $n;
    }

    /**
     * v3.13.0 (K2d) — Zähler und Gruppen einer Verbrauchsart, wie sie nach dem Einspielen dastehen: aus dem Backup,
     * wenn es den Topf trägt, sonst die vorhandenen (Teil-Restore).
     *
     * @param array<string,mixed> $bucket
     * @return array{meters: array<string,true>, groups: array<string,true>}
     */
    private function knownTargets(string $utility, array $bucket): array
    {
        $ids = function (string $pot) use ($utility, $bucket): array {
            try {
                $rows = array_key_exists($pot, $bucket) ? $bucket[$pot] : $this->store->read("$utility/$pot.json", []);
            } catch (\Throwable) {
                $rows = [];
            }
            return FieldRules::ids($rows);
        };
        return ['meters' => $ids('meters'), 'groups' => $ids('meter_groups')];
    }

    /**
     * v3.13.0 (K2d) — so geschrieben, wie die Schreibwege speichern (Support\FieldRules::normalize): `"false"` als
     * false, `"12,5"` als 12.5. Ein Backup aus der App ändert sich dabei nicht.
     *
     * @param array<array-key,mixed> $list
     * @return array<array-key,mixed>
     */
    private static function normalized(string $pot, array $list): array
    {
        if (!isset(FieldRules::FIELDS[$pot])) return $list;
        foreach ($list as $i => $row) {
            if (!is_array($row)) continue;
            $list[$i] = FieldRules::normalize($row, $pot);
            // v3.13.0 — Preise der Wasserblöcke (checkValues prüft sie wie den Schreibweg): „1,95“ als Zahl
            if ($pot !== 'contracts') continue;
            // v3.15.0 — ebenso am dynamischen Angebot; Zahlen bleiben, wie sie sind
            foreach (is_array($row['dynamic'] ?? null) ? $row['dynamic'] : [] as $f => $v) {
                if (isset(ContractService::DYNAMIC_FIELDS[$f]) && is_string($v) && $v !== '') {
                    $list[$i]['dynamic'][$f] = ContractService::dynamicObject([$f => $v])[0][$f] ?? $v;
                }
            }
            foreach (['trinkwasser' => ['working_prices' => 'ct_per_m3', 'base_prices' => 'eur_per_month'],
                      'schmutzwasser' => ['working_prices' => 'ct_per_m3', 'base_prices' => 'eur_per_month']] as $block => $lists) {
                foreach ($lists as $f => $amt) {
                    foreach (is_array($row[$block][$f] ?? null) ? $row[$block][$f] : [] as $j => $e) {
                        if (is_array($e) && is_string($e[$amt] ?? null) && ($n = \Energietracker\Support\Input::decimal($e[$amt])) !== null) {
                            $list[$i][$block][$f][$j][$amt] = $n;
                        }
                    }
                }
            }
        }
        return $list;
    }

    /**
     * v3.13.0 (Paket F) — Freitext über der Grenze (Support\TextLimits, dieselbe Liste wie auf den Schreibwegen):
     * Fund `too_long:<feld>` je Datensatz. Nichts wird gekürzt. v3.14.0 — der Bestand meldet denselben Text (DataIssues,
     * dieselbe Funktion, jeder Topf mit Höchstlängen): Der Import übernimmt ihn wie gesichert und zählt ihn unter
     * `outdated` (bis 3.13 ein Problem mit `field` und `max`, die Sicherung wurde abgewiesen).
     * Topf `settings` ist ein Objekt (ein Datensatz), `people` steht unter `people`.
     *
     * @param callable(string, ?int, string): void $problem
     */
    private static function checkLengths(string $pot, mixed $data, string $name, callable $problem): bool
    {
        if (!isset(TextLimits::FIELDS[$pot]) || !is_array($data)) return true;
        $rows = match ($pot) {
            'settings' => [$data],
            'people'   => is_array($data['people'] ?? null) && array_is_list($data['people']) ? $data['people'] : [],
            default    => array_is_list($data) ? $data : [],
        };
        $ok = true;
        foreach ($rows as $i => $row) {
            if (!is_array($row)) continue;
            foreach (TextLimits::problems($row, $pot) as $p) {
                $problem($name, $pot === 'settings' ? null : (int)$i, 'too_long:' . $p['field']);
                $ok = false;
            }
        }
        return $ok;
    }

    /**
     * v3.12.0 (m4b) — Angaben für Briefe in einem Topf je Verbrauchsart (PERSONAL_FIELDS): Text, wenn vorhanden.
     *
     * @param list<array<string,mixed>> $list
     * @param callable(string, ?int, string): void $problem
     */
    private static function checkPersonal(array $list, string $pot, string $name, callable $problem): bool
    {
        $ok = true;
        foreach ($list as $i => $row) {
            foreach (self::PERSONAL_FIELDS[$pot] ?? [] as $f) {
                if (array_key_exists($f, $row) && !is_string($row[$f]) && $row[$f] !== null) { $problem($name, $i, "personal:$f"); $ok = false; }
            }
        }
        return $ok;
    }

    /**
     * v3.4.0 (N1020) — Kennung aus einem Backup: Text bis 200 Zeichen ohne
     * Steuerzeichen, Anführungszeichen, spitze Klammern und Backslash. Mehr
     * nicht: Bestehende Installationen mit ungewöhnlichen, aber harmlosen
     * Kennungen sollen ihr Backup weiter einspielen können. Neu angelegte
     * Kennungen prüft MeterService::ID enger.
     */
    public static function safeId(mixed $v): bool
    {
        return (is_string($v) || is_int($v)) && strlen((string)$v) <= 200
            && !preg_match('/[\x00-\x1F\x7F<>"\'`\\\\]/', (string)$v);
    }

    /**
     * Legt einen Snapshot unter data/backups/ an und gibt seinen Namen zurück.
     *
     * v2.6.0 — gestreamt: Jede Datei wird roh übernommen (nach einer
     * Gültigkeitsprüfung), statt den ganzen Bestand zu dekodieren und neu zu
     * kodieren. Atomar über eine Temp-Datei, eindeutiger Name, danach Rotation.
     */
    /** @param string|null $keep v3.15.0 (Paket res) — ein Snapshot, den die Rotation diesmal nicht löscht (der eingespielt wird) */
    public function saveSnapshot(string $prefix = 'backup_', ?string $keep = null): string
    {
        $dir = $this->store->path('backups');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Snapshot-Verzeichnis lässt sich nicht anlegen');
        }
        $name = self::nextSnapshotName($dir, $prefix . date('Y-m-d_His'));

        $tmp = "$dir/.$name.tmp";
        $fp = @fopen($tmp, 'wb');
        if ($fp === false) throw new \RuntimeException('Snapshot lässt sich nicht schreiben');
        try {
            $this->writeBackup(function (string $s) use ($fp): void {
                if (fwrite($fp, $s) !== strlen($s)) throw new \RuntimeException('Snapshot lässt sich nicht schreiben');
            }, true);
            fflush($fp);
            if (function_exists('fsync')) @fsync($fp);
        } catch (\Throwable $e) {
            fclose($fp);
            @unlink($tmp);
            throw $e;
        }
        fclose($fp);
        if (!@rename($tmp, "$dir/$name")) {
            @unlink($tmp);
            throw new \RuntimeException('Snapshot lässt sich nicht ablegen');
        }
        // v3.12.0 — Dateizeit ausdrücklich aus der Uhr, mit der rotate() vergleicht: Liefen Dateisystem-
        // und PHP-Uhr auseinander, verwarf die Rotation eben angelegte automatische Sicherungen als alt
        @touch("$dir/$name", time());
        $this->rotate($name, $keep);
        return $name;
    }

    /**
     * v3.13.0 (K2d) — Name eines neuen Snapshots: der Grundname der Sekunde, sonst die nächste Nummer ÜBER der höchsten
     * vorhandenen dieser Sekunde (Grundname = 1). Bisher suchte die Schleife den ersten freien Namen ab dem Grundnamen:
     * Hatte die Rotation den Grundnamen schon gelöscht, bekam die zwölfte Sicherung derselben Sekunde ihn wieder, galt
     * damit als älteste und wurde sofort gelöscht, die Antwort nannte sie trotzdem. Ein neuer Name sortiert jetzt nie
     * älter als ein vorhandener (snapshotOrder: Zeit, dann laufende Nummer).
     */
    public static function nextSnapshotName(string $dir, string $base): string
    {
        $highest = 0;
        foreach (glob($dir . '/' . $base . '*.json') ?: [] as $f) {
            $b = basename($f, '.json');
            if ($b === $base) $highest = max($highest, 1);
            elseif (preg_match('/^' . preg_quote($base, '/') . '-(\d+)$/D', $b, $m)) $highest = max($highest, (int)$m[1]);
        }
        return $highest === 0 ? "$base.json" : "$base-" . ($highest + 1) . '.json';
    }

    /**
     * Schreibt ein Backup als JSON über `$w`, Topf für Topf roh und Beleg für
     * Beleg (base64). Gemeinsamer Weg von Snapshot und Export.
     *
     * v3.15.1 (#142) — „Was die App exportiert, spielt sie wieder ein“, auch mit einer beschädigten Datei und mit Schreibern
     * daneben (das Herunterladen hält keine Schreibsperre): Die Verzeichnisse der Belege und der Viertelstundenreihen
     * liest die Sicherung einmal und schreibt nur Dateien, die darin stehen und in Ordnung sind. Ein beschädigter Beleg
     * fehlt samt Eintrag und steht unter LEFT_OUT.
     *
     * @param callable(string): void $w
     */
    private function writeBackup(callable $w, bool $withFiles): void
    {
        $this->prepareExport();
        $enc =fn(mixed $v): string => (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $w('{"backup_version":' . $enc(self::BACKUP_VERSION)
            . ',"app_version":' . $enc($this->appVersion())
            . ',"exported_at":' . $enc(date('c'))
            . ',"meta":' . $this->rawPot('meta.json', '{}'));
        $checked = ['files' => [], 'damaged' => []];
        $this->leftOut = [];
        $series = [];
        foreach (self::TOP_POTS as $key => $file) {
            $raw = $this->rawPot($file, '[]');
            if ($key === 'attachments' && $withFiles) {
                $index = json_decode($raw, true);
                $checked = $this->checkFiles($index);
                if ($checked['damaged'] !== []) $raw = $enc(self::withoutDamaged((array)$index, $checked['damaged']));
            }
            if ($key === 'intervals') $series = $this->intervalIds(json_decode($raw, true));
            $w(',' . $enc($key) . ':' . $raw);
        }
        $w(',"utilities":{');
        $firstU = true;
        foreach (Utilities::keys() as $key) {
            $w(($firstU ? '' : ',') . $enc($key) . ':{');
            $firstU = false;
            foreach (self::UTILITY_POTS as $i => $pot) {
                $w(($i ? ',' : '') . $enc($pot) . ':' . $this->rawPot("$key/$pot.json", '[]'));
            }
            $w('}');
        }
        $w('}');
        if ($withFiles) {
            $w(',"attachment_files":{');
            $first = true;
            foreach ($checked['files'] as $id => $f) {
                $fp = self::openChecked($f);
                if ($fp === null) continue;
                try {
                    $w(($first ? '' : ',') . $enc($id) . ':"');
                    self::base64File($fp, $w);
                    $w('"');
                } finally {
                    fclose($fp);
                }
                $first = false;
            }
            $w('}');
        }
        // v3.3.0 (F1021) — Viertelstundenreihen
        $w(',"interval_files":{');
        $first = true;
        foreach ($series as $id) {
            if (($raw = $this->rawSeries($id)) === null) continue;
            $w(($first ? '' : ',') . $enc($id) . ':' . $raw);
            $first = false;
        }
        $w('}');
        if ($this->leftOut !== []) $w(',' . $enc(self::LEFT_OUT) . ':' . $enc($this->leftOut));
        $w('}');
    }

    /**
     * v3.15.0 (Paket res) — eine Datei base64-kodiert in Stücken ausgeben: gelesen je 1 MiB, kodiert je ein Vielfaches von
     * 3 Bytes (der Rest wartet auf das nächste Stück), so ergeben die Stücke aneinandergehängt genau base64_encode der ganzen
     * Datei. Bis v3.14 stand ein PDF von 10 MB als Datei, als base64 und im zusammengesetzten Text gleichzeitig im Speicher
     * (rund 37 MB).
     *
     * @param resource $fp geöffnet (openChecked), ab dem Anfang
     * @param callable(string): void $w
     */
    private static function base64File(mixed $fp, callable $w): void
    {
        $rest = '';
        while (!feof($fp)) {
            $chunk = fread($fp, 1048576);
            if ($chunk === false || $chunk === '') break;
            $rest .= $chunk;
            $n = strlen($rest) - strlen($rest) % 3;
            if ($n >= 786432) {
                $w(base64_encode(substr($rest, 0, $n)));
                $rest = substr($rest, $n);
            }
        }
        if ($rest !== '') $w(base64_encode($rest));
    }

    /**
     * v3.15.0 (Paket res) — so groß wird eine Sicherung dieser Installation, geschätzt aus den Dateien: Töpfe und
     * Viertelstundenreihen roh, Belege base64 (vier Zeichen je drei Bytes). Für den Hinweis auf „Daten und Sicherung“, wenn
     * sie größer wird, als sich hier hochladen lässt.
     */
    public function estimatedSize(): int
    {
        $bytes = 1024;   // Kopf und Klammern
        foreach (['meta.json', ...$this->potFiles()] as $file) {
            if ($this->store->exists($file)) $bytes += (int)@filesize($this->store->path($file));
        }
        $index = $this->store->exists(IntervalService::INDEX) ? $this->store->read(IntervalService::INDEX, []) : [];
        foreach ($this->intervalIds($index) as $id) $bytes += (int)@filesize($this->store->path(IntervalService::DIR . "/$id.json"));
        foreach ($this->attachmentFiles() as $id => $path) $bytes += 4 * (int)ceil((int)@filesize($path) / 3) + strlen($id) + 6;
        return $bytes;
    }

    /**
     * Rohinhalt eines Topfs für den Snapshot. Nur gültiges JSON wird
     * übernommen — eine beschädigte Datei bleibt draußen (sie liegt ohnehin
     * als Quarantäne-Kopie daneben, s. JsonStore).
     */
    private function rawPot(string $file, string $empty): string
    {
        if (!$this->store->exists($file)) return $empty;
        $raw = (string)@file_get_contents($this->store->path($file));
        if (trim($raw) === '') return $empty;
        json_decode($raw);
        return json_last_error() === JSON_ERROR_NONE ? $raw : $empty;
    }

    /**
     * v2.6.0 — Snapshots unter data/backups/, neueste zuerst.
     *
     * @return list<array{name:string, size:int, created_at:string, reason:string}>
     */
    public function listSnapshots(): array
    {
        $dir = $this->store->path('backups');
        $out = [];
        foreach (glob($dir . '/*.json') ?: [] as $path) {
            $name = basename($path);
            if (!preg_match(self::SNAPSHOT_NAME, $name)) continue;
            $out[] = [
                'name'       => $name,
                'size'       => (int)@filesize($path),
                'created_at' => date('c', (int)@filemtime($path)),
                'reason'     => self::reasonOf($name),
            ];
        }
        // v3.12.0 — neueste zuerst nach Zeit, Zeitstempel im Namen und laufender Nummer: Entstanden
        // mehrere in derselben Sekunde, sortierte der Text „…-10“ vor „…-9“, und die Rotation löschte
        // ausgerechnet den gerade angelegten
        usort($out, fn($a, $b) => self::snapshotOrder($b) <=> self::snapshotOrder($a));
        return $out;
    }

    /** v3.12.0 — Sortierschlüssel eines Snapshots: [Zeit, Zeitstempel im Namen, Nummer (ohne = 1), Name]. */
    private static function snapshotOrder(array $s): array
    {
        preg_match('/(\d{4}-\d{2}-\d{2}_\d{6})(?:-(\d+))?\.json$/D', (string)$s['name'], $m);
        return [(string)$s['created_at'], $m[1] ?? '', isset($m[2]) ? (int)$m[2] : 1, (string)$s['name']];
    }

    /**
     * Anlass eines Snapshots aus seinem Namen.
     *
     * v3.12.0 — `manual` heißt jetzt nur noch, was jemand selbst angelegt hat (`backup_…`).
     * Bis v3.11 galt jedes unbekannte Präfix als eigener Snapshot: die automatischen vor dem
     * Messkonzept (`concept_…`) rotierten mit den eigenen, und nach zehn Läufen des Assistenten
     * war eine selbst angelegte Sicherung ohne Hinweis gelöscht. Unbekannte Präfixe sind
     * automatisch (`auto`) und verdrängen nie eine eigene.
     */
    public static function reasonOf(string $name): string
    {
        return match (true) {
            str_starts_with($name, 'backup_')        => 'manual',
            str_starts_with($name, 'pre-restore-')   => 'restore',
            str_starts_with($name, 'pre-migration-') => 'migration',
            str_starts_with($name, 'pre-demo-')      => 'demo',
            str_starts_with($name, 'pre-v09-')       => 'v09',
            str_starts_with($name, 'pre-inbox-')     => 'inbox',   // v3.7.0 — vor „Haushalt aus Dokumenten übernehmen“
            str_starts_with($name, 'concept_')       => 'concept', // v3.9.0 (F1032) — vor dem Messkonzept
            str_starts_with($name, 'pre-import-')    => 'import',  // v3.14.0 (Paket B3) — vor dem Umzug aus einer anderen App
            str_starts_with($name, 'pre-reset-')     => 'reset',   // v3.14.0 (Onboarding O1) — vor „Neu anfangen“
            str_starts_with($name, 'pre-delete-')    => 'delete',  // v3.14.0 (Onboarding O1) — vor „Zähler samt Daten löschen“
            // v3.15.0 — das eigene Haus vor einem Beispielhaushalt, nachdem es leer weiterging (keepOwnHouse): bleibt
            str_starts_with($name, self::OWN_HOUSE_PREFIX) => 'own_house',
            default                                  => 'auto',
        };
    }

    /** Absoluter Pfad eines Snapshots — nur für gültige, vorhandene Namen. */
    public function snapshotPath(string $name): string
    {
        $path = $this->store->path('backups') . '/' . $name;
        if (!preg_match(self::SNAPSHOT_NAME, $name) || !is_file($path)) {
            throw new NotFoundException($this->i18n->t('errors.backup.snapshotNotFound', ['name' => $name]));
        }
        return $path;
    }

    /**
     * Spielt einen Snapshot ein — über den normalen, prüfenden Import-Weg.
     * v3.14.0 (O6b) — `$followup` wie bei import(): `snapshot` von der Oberfläche, null beim Verlassen des Beispielhaushalts.
     */
    public function restoreSnapshot(string $name, bool $allowWithoutSnapshot = false, ?string $followup = null): array
    {
        // v3.15.0 (Paket res) — gestreamt wie der Upload (importStream), nie die ganze Datei im Speicher. Die Datei bleibt
        // offen, bis alles geschrieben ist, und die Rotation des Snapshots davor löscht sie nicht (sie wird gerade gelesen).
        $fp = $this->openSnapshot($name);
        try {
            try {
                $payload = Backup\StreamReader::read($fp);
            } catch (Backup\SyntaxException) {
                $payload = null;
            }
            if (!is_array($payload)) {
                throw new \InvalidArgumentException($this->i18n->t('errors.backup.snapshotUnreadable', ['name' => $name]));
            }
            return $this->importPayload($payload, false, $allowWithoutSnapshot, 'pre-restore-', $followup, $fp, $name);
        } finally {
            fclose($fp);
        }
    }

    /** @return resource */
    private function openSnapshot(string $name): mixed
    {
        $fp = @fopen($this->snapshotPath($name), 'rb');
        if ($fp === false) throw new \InvalidArgumentException($this->i18n->t('errors.backup.snapshotUnreadable', ['name' => $name]));
        return $fp;
    }

    /**
     * v3.14.0 — die Einstellungen eines Snapshots (gelesen, nichts eingespielt); null, wenn er fehlt oder keine trägt.
     * „Beispiel verlassen → leer“ nimmt daraus die eigenen Verbindungen (DemoService::leave).
     *
     * @return array<string,mixed>|null
     */
    public function snapshotSettings(string $name): ?array
    {
        if (!$this->hasSnapshot($name)) return null;
        // v3.15.0 (Paket res) — gestreamt, die Belege nur überlesen (eine Sicherung mit vielen PDFs passte sonst nicht in den Speicher)
        $fp = $this->openSnapshot($name);
        try {
            $payload = Backup\StreamReader::read($fp, digest: false);
        } catch (Backup\SyntaxException) {
            return null;
        } finally {
            fclose($fp);
        }
        return is_array($payload) && is_array($payload['settings'] ?? null) ? $payload['settings'] : null;
    }

    /** v3.14.0 (O6b) — der Merker „Wieder in Betrieb“ (POST/DELETE /api/backup/followup). */
    public function followup(): RestoreFollowup
    {
        return new RestoreFollowup($this->store);
    }

    /**
     * v3.15.0 — Der Stand des eigenen Hauses vor einem Beispielhaushalt (Snapshot `pre-demo-…`, Rückweg der Markierung)
     * bleibt dauerhaft, wenn es danach leer weitergeht („Beispielhaushalt verlassen → leer“, „Neu anfangen → ganz leer“
     * im Beispiel): Bis v3.14 fiel er mit der Markierung unter die gewohnte Aufbewahrung (drei je Anlass, ältere nach
     * 30 Tagen) und war danach weg. Die Kennzeichnung reist mit der Datei (Präfix OWN_HOUSE_PREFIX, Anlass `own_house`),
     * nicht in den Einstellungen, die das Leeren neu schreibt; rotate() lässt sie aus, Löschen von Hand geht weiter.
     * Umbenannt wird nur ein Snapshot des Beispielhaushalts; die Zeit der Datei bleibt (Zeitpunkt in der Liste).
     *
     * @param array<string,mixed> $settings Einstellungen mit der Markierung (DemoService::MARKER)
     * @return string|null der neue Name, null ohne eigenes Haus unter dem Beispiel oder ohne Snapshot
     */
    public function keepOwnHouse(array $settings): ?string
    {
        $marker = DemoService::markerOf($settings[DemoService::MARKER] ?? null);
        if ($marker === null || $marker['snapshot'] === null || !DemoService::ownHouseBefore($marker)) return null;
        $name = $marker['snapshot'];
        if (!$this->hasSnapshot($name) || self::reasonOf($name) !== 'demo') return null;
        $new = self::OWN_HOUSE_PREFIX . substr($name, strlen(DemoService::SNAPSHOT_PREFIX));
        $dir = $this->store->path('backups');
        if (!preg_match(self::SNAPSHOT_NAME, $new) || is_file("$dir/$new") || !@rename("$dir/$name", "$dir/$new")) return null;
        return $new;
    }

    /** v3.14.0 (O1) — gibt es einen Snapshot dieses (gültigen) Namens? */
    public function hasSnapshot(string $name): bool
    {
        return preg_match(self::SNAPSHOT_NAME, $name) === 1 && is_file($this->store->path('backups') . '/' . $name);
    }

    /**
     * v3.14.0 — ein Snapshot, wie ihn die Liste unter „Daten und Sicherung“ zeigt (dieselben Felder wie listSnapshots: Anlass
     * und Zeitpunkt statt des Dateinamens für Menschen), oder null, wenn es ihn nicht gibt. Für Meldungen, die auf eine
     * Sicherung zeigen (Beispielhaushalt verlassen).
     *
     * @return array{name:string, size:int, created_at:string, reason:string}|null
     */
    public function snapshotInfo(?string $name): ?array
    {
        if ($name === null || !$this->hasSnapshot($name)) return null;
        $path = $this->store->path('backups') . '/' . $name;
        return ['name' => $name, 'size' => (int)@filesize($path), 'created_at' => date('c', (int)@filemtime($path)), 'reason' => self::reasonOf($name)];
    }

    public function deleteSnapshot(string $name): void
    {
        @unlink($this->snapshotPath($name));
    }

    /**
     * Aufbewahrung: die neuesten KEEP_MANUAL manuellen Snapshots; automatische
     * KEEP_AUTO_DAYS Tage, je Anlass aber mindestens die neuesten KEEP_AUTO_MIN.
     * Bis v2.5.3 wuchs data/backups/ unbegrenzt.
     */
    /** @param string|null $keep v3.13.0 (K2d) — der eben angelegte Snapshot: nie löschen (die Antwort nennt ihn) */
    private function rotate(?string $keep = null, ?string $alsoKeep = null): void
    {
        $byReason = [];
        foreach ($this->listSnapshots() as $s) $byReason[$s['reason']][] = $s;
        $cutoff = time() - self::KEEP_AUTO_DAYS * 86400;
        // v3.14.0 (O1) — der Rückweg aus dem Beispielhaushalt (DemoService::MARKER) altert nicht: Solange der
        // Beispielhaushalt geladen ist, bleibt der Stand davor, auch nach 30 Tagen. Löschen von Hand geht weiter.
        try { $settings = $this->store->read('settings.json', []); } catch (\Throwable) { $settings = []; }   // Sicherung geht vor
        $demo = is_array($settings) ? (DemoService::markerOf($settings[DemoService::MARKER] ?? null)['snapshot'] ?? null) : null;
        foreach ($byReason as $reason => $list) {
            // v3.15.0 — das eigene Haus nach „Leer anfangen“ (keepOwnHouse) bleibt, bis jemand es löscht
            if ($reason === 'own_house') continue;
            foreach ($list as $i => $s) {
                if ($s['name'] === $keep || $s['name'] === $alsoKeep || $s['name'] === $demo) continue;
                $drop = $reason === 'manual'
                    ? $i >= self::KEEP_MANUAL
                    : ($i >= self::KEEP_AUTO_MIN && strtotime($s['created_at']) < $cutoff);
                if ($drop) @unlink($this->store->path('backups') . '/' . $s['name']);
            }
        }
        // v3.1.0 (H2) — verwaiste Belege (ohne Verweis, älter als 24 h)
        AttachmentService::sweep($this->store);
    }

    private function appVersion(): string
    {
        return trim(@file_get_contents(__DIR__ . '/../../VERSION') ?: '1.2.0');
    }
}
