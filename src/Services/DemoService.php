<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Storage\JsonStore;
use Energietracker\Config\Utilities;
use Energietracker\Http\HttpStatusException;
use Energietracker\Http\NotFoundException;
use Energietracker\Support\LocalizedException;

/**
 * F1007 (v1.7.4) — Demo-Daten-Komfort-Import.
 *
 * Spielt das mitgelieferte Demo-JSON-Backup
 * (demo-data/energietracker-demo-backup.json) über den bestehenden
 * BackupService-Restore-Pfad ein — inklusive Schema-Guard und automatischem
 * Pre-Restore-Snapshot aus N1004. Damit ist der Import auch bei bereits
 * vorhandenen Daten verlustfrei rückholbar.
 *
 * Im Docker-Image sind diese Demo-Datei, die Übersetzungen und seit v3.2.0
 * die Beispielhaushalte (demo-data/personas/) enthalten (per
 * .dockerignore-Ausnahme), nicht das ganze demo-data/-Verzeichnis.
 */
final class DemoService
{
    /**
     * v3.5.0 (N1022) — Einstellungen der Person bzw. des Landes, die ein
     * Beispielhaushalt nicht ersetzt: Sprache, Land, Währung, Zeitzone und die
     * Einheit, in der der Brennwert eingegeben wird. Ein Wert, der vorher nicht
     * festgeschrieben war, bleibt es auch danach nicht (Default).
     */
    public const KEEP_SETTINGS = ['language', 'country', 'currency', 'timezone', 'gas_cv_unit'];

    /**
     * v3.14.0 (Onboarding O1) — Markierung „Beispielhaushalt“ in settings.json: `{persona, loaded_at, snapshot}`.
     * Kein Schlüssel von SettingsService::DEFAULTS: PATCH /api/settings ändert ihn nicht (`ignored_keys`), GET
     * /api/settings und GET /api/demo/status zeigen ihn (lesend). Er steht in den Einstellungen, damit er mit dem
     * Haushalt wandert: Ein Snapshot oder Backup aus der Zeit vor dem Beispiel trägt keine Markierung, eines aus dem
     * Beispiel trägt sie. Bearbeiten des Beispielhaushalts lässt sie stehen; „Neu anfangen → ganz leer“ und
     * „verlassen“ nehmen sie weg. Dazu `before` (v3.14.0) und `climate_normal` (v3.15.0, #112; markerOf).
     */
    public const MARKER = 'demo_household';
    /** v3.14.0 (O1) — Snapshot vor dem Einspielen eines Beispielhaushalts (Anlass `demo`, eigene Aufbewahrung) */
    public const SNAPSHOT_PREFIX = 'pre-demo-';
    /** v3.14.0 (O1) — Ziele von POST /api/demo/leave */
    public const LEAVE_TO = ['before', 'empty'];

    /**
     * v3.15.0 (#112) — Ablage des Klimanormals, das vor dem (ersten) Beispiel da war. Das Normal ist kein Topf der Sicherung
     * (importClimateNormal), der Rückweg über den Snapshot brachte es deshalb nicht zurück. Ob vorher eins da war, sagt
     * die Markierung (`climate_normal`); welches, steht hier (rund 30 kB, darum nicht in settings.json). Wie das Normal
     * selbst kein Topf der Sicherung; „Verlassen“ und „Ganz leer“ nehmen die Ablage weg.
     * v3.15.0 (E78) — dazu der Zwischenstand des Wetterabgleichs (`weather_sync.json`, ebenso kein Topf): Ein Abgleich im
     * Beispiel schreibt ihn für dessen Ort. Aufbau `{climate_normal: ?object, weather_sync: ?object}`.
     */
    public const CLIMATE_BEFORE = 'climate_normal_before_demo.json';

    /** v3.14.0 (O1) — „verlassen → leer“ geht den Weg von „Neu anfangen → ganz leer“ (HouseholdService::emptyHousehold) */
    private ?HouseholdService $household = null;

    public function attachHousehold(HouseholdService $household): void
    {
        $this->household = $household;
    }

    /** v3.6.0 — rechnet gewanderte Versorgerrechnungen nach (optional; ohne ihn bleiben die Beträge). */
    private ?BillService $bills = null;

    public function __construct(
        private JsonStore $store,
        private BackupService $backups,
        private I18nService $i18n
    ) {}

    public function attachBills(BillService $bills): void
    {
        $this->bills = $bills;
    }

    /** v3.14.0 — Stände aus Home Assistant im Beispielhaushalt (IngestHold) und der gewohnte Weg, sie einzutragen. */
    private ?IngestHold $hold = null;
    /** @var (callable(list<array<string,mixed>>): array<string,mixed>)|null IngestService::ingestMany */
    private $replay = null;

    public function attachIngestHold(IngestHold $hold, callable $replay): void
    {
        $this->hold = $hold;
        $this->replay = $replay;
    }

    /**
     * Pfad zum mitgelieferten Demo-Backup (relativ zur App-Wurzel).
     * v3.2.0 (F1018) — je Persona ein eigener Beispielhaushalt
     * (demo-data/personas/<id>.json); ohne Persona oder „showcase" der
     * bisherige Haushalt mit allen Verbrauchsarten.
     */
    public function demoBackupPath(?string $persona = null): string
    {
        $root = dirname(__DIR__, 2) . '/demo-data';
        if ($persona === null || $persona === 'showcase') return $root . '/energietracker-demo-backup.json';
        if (!in_array($persona, SettingsService::PERSONAS, true)) {
            throw new \InvalidArgumentException($this->i18n->t('errors.demo.personaUnknown', ['persona' => $persona]));
        }
        return $root . '/personas/' . $persona . '.json';
    }

    public function isAvailable(?string $persona = null): bool
    {
        return is_file($this->demoBackupPath($persona));
    }

    /**
     * v3.14.0 (Onboarding O1) — Töpfe aus BackupService::TOP_POTS, die isEmpty() nicht als Daten zählt: was die App
     * selbst einstellt oder holt (Einstellungen, Temperaturen am Standort, Börsenpreise je Monat).
     */
    public const NOT_HOUSEHOLD_DATA = ['settings', 'temperatures', 'market_prices'];

    /** @var (callable(): list<array<string,mixed>>)|null v3.14.0 — Zugänge aus auth.json (AuthService::accounts) */
    private $accounts = null;

    /** v3.14.0 — Zugänge, deren Personen isEmpty() nicht als Daten zählt (App: AuthService::accounts). */
    public function attachAccounts(callable $accounts): void
    {
        $this->accounts = $accounts;
    }

    /**
     * „Leer" = nichts im Haushalt, das jemand angelegt oder erfasst hat.
     *
     * v3.14.0 (Onboarding O1, Bruchstelle 20) — jeder Topf aus BackupService::UTILITY_POTS und ::TOP_POTS zählt, auch
     * Zähler, Gruppen, Rechnungen, Personen, Termine, Belege und der Posteingang; ausgenommen NOT_HOUSEHOLD_DATA, die
     * Börsenpreise je Viertelstunde (Reihen ohne Zähler im Index der Viertelstunden) und Personen mit Zugang (das
     * Verzeichnis führt jede Anmeldung von selbst, PeopleService). Bis v3.13 zählten nur Ablesungen, Lieferungen,
     * Zeiträume und Verträge, weil jede Neuinstallation Standardzähler hatte (v3.2.0); ein Haushalt mit Zählern,
     * Rechnungen oder Personen galt so als leer, und der Beispielhaushalt ersetzte ihn ohne Rückfrage. Seit der
     * Erststart keine Zähler mehr anlegt, sind Zähler Daten. Eine Installation, die noch die unberührten
     * Standardzähler einer älteren Version trägt, fragt deshalb einmal mehr nach (mit Snapshot davor wie immer).
     */
    public function isEmpty(): bool
    {
        return $this->emptyBut([]);
    }

    /**
     * v3.14.0 — wie isEmpty(), nur die Zähler selbst zählen nicht: Ein Zähler von Hand ohne Stand ist noch kein Wert.
     * SettingsService::all() liest es für die Stufe ohne gespeicherte Wahl („Einsteiger“ nur in einem Haus ohne Werte).
     */
    public function isEmptyApartFromMeters(): bool
    {
        return $this->emptyBut(['meters']);
    }

    /** @param list<string> $skip Töpfe je Verbrauchsart (BackupService::UTILITY_POTS), die nicht als Daten zählen */
    private function emptyBut(array $skip): bool
    {
        foreach (Utilities::keys() as $key) {
            foreach (BackupService::UTILITY_POTS as $pot) {
                if (in_array($pot, $skip, true)) continue;
                $rows = $this->store->read("$key/$pot.json", []);
                if (is_array($rows) && $rows !== []) return false;
            }
        }
        foreach (BackupService::TOP_POTS as $pot => $file) {
            if (in_array($pot, self::NOT_HOUSEHOLD_DATA, true)) continue;
            $data = $this->store->read($file, []);
            if (!is_array($data) || $data === []) continue;
            if ($pot === 'intervals') {
                foreach ((array)($data['series'] ?? []) as $s) if (is_array($s) && ($s['kind'] ?? null) !== 'price') return false;
                if ((array)($data['samples'] ?? []) !== []) return false;
                continue;
            }
            if ($pot === 'people') {
                if ($this->peopleWithoutAccount((array)($data['people'] ?? [])) > 0) return false;
                continue;
            }
            return false;
        }
        return true;
    }

    /** Personen im Verzeichnis, die weder gelöscht sind noch einen Zugang haben (die zählen als Daten des Haushalts). */
    private function peopleWithoutAccount(array $people): int
    {
        $ids = [];
        foreach ($this->accounts === null ? [] : ($this->accounts)() as $a) if (is_array($a) && is_string($a['id'] ?? null)) $ids[$a['id']] = true;
        $n = 0;
        foreach ($people as $p) {
            if (is_array($p) && empty($p['deleted_at']) && !isset($ids[(string)($p['id'] ?? '')])) $n++;
        }
        return $n;
    }

    /** @return array{available:bool,is_empty:bool,personas:list<string>,household:?array<string,mixed>} */
    public function status(): array
    {
        $marker = $this->marker();
        return [
            'available' => $this->isAvailable(),
            'is_empty'  => $this->isEmpty(),
            // v3.2.0 (F1018) — vorhandene Beispielhaushalte je Persona
            'personas'  => array_values(array_filter(SettingsService::PERSONAS,
                fn($p) => $p === 'showcase' || is_file($this->demoBackupPath($p)))),
            // v3.14.0 (O1) — der geladene Beispielhaushalt, sonst null; `snapshot_available`: ob „verlassen → Stand davor“ geht;
            // `held`: Stände aus Home Assistant, die auf das eigene Haus warten (IngestHold)
            'household' => $marker === null ? null : $marker + ['snapshot_available' => $this->backups->hasSnapshot((string)$marker['snapshot']),
                // v3.14.0 — die Sicherung des Rückwegs, wie „Daten und Sicherung“ sie nennt (Anlass, Zeitpunkt), sonst null
                'backup' => $this->backups->snapshotInfo($marker['snapshot']),
                // v3.14.0 — liegt unter dem Beispiel ein eigenes Haus mit Daten, das „Leer anfangen“ hinter sich lässt (es
                // bleibt im Rückweg)? Nur mit vorhandenem Rückweg (ownHouseBefore, eine Regel für Dialog und Meldung)
                'own_house' => $this->backups->hasSnapshot((string)$marker['snapshot']) && self::ownHouseBefore($marker),
                'held' => $this->hold?->count() ?? 0],
        ];
    }

    /**
     * v3.14.0 (O1) — die Markierung, wie sie in settings.json steht, geprüft: Persona (bekannt), Zeitpunkt, Snapshot
     * (gültiger Name oder null). Eine kaputte Markierung (etwa aus einer von Hand geänderten Datei) gilt als keine.
     * v3.14.0 — `before`: der Stand vor dem (ersten) Beispiel, wie er im Rückweg liegt: Zustand des Hauses
     * (HouseholdService::STATES; `demo`, wenn der Rückweg selbst ein Beispiel ist) und ob Daten darin waren (isEmpty()).
     * Unbekannt (eine Markierung von vor dieser Angabe): null; jeder Teil ohne gültigen Wert ebenso.
     * v3.15.0 (#112) — `climate_normal`: ob vor dem (ersten) Beispiel ein Klimanormal da war (true: in der Ablage
     * CLIMATE_BEFORE, false: keins); null bei einer Markierung von vor v3.15 (dann bleibt das Normal beim Verlassen, wie es ist).
     *
     * @return array{persona:string, loaded_at:string, snapshot:?string, before:?array{state:?string, data:?bool}, climate_normal:?bool}|null
     */
    public static function markerOf(mixed $m): ?array
    {
        if (!is_array($m) || !is_string($m['persona'] ?? null) || !in_array($m['persona'], SettingsService::PERSONAS, true)) return null;
        $snap = $m['snapshot'] ?? null;
        $b = $m['before'] ?? null;
        return ['persona' => $m['persona'], 'loaded_at' => is_string($m['loaded_at'] ?? null) ? $m['loaded_at'] : '',
            'snapshot' => is_string($snap) && preg_match(BackupService::SNAPSHOT_NAME, $snap) ? $snap : null,
            'before' => is_array($b) ? ['state' => in_array($b['state'] ?? null, HouseholdService::STATES, true) ? $b['state'] : null,
                'data' => is_bool($b['data'] ?? null) ? $b['data'] : null] : null,
            'climate_normal' => is_bool($m['climate_normal'] ?? null) ? $m['climate_normal'] : null];
    }

    /** @return array{persona:string, loaded_at:string, snapshot:?string}|null die Markierung dieser Installation */
    public function marker(): ?array
    {
        $s = $this->store->read('settings.json', []);
        return self::markerOf(is_array($s) ? ($s[self::MARKER] ?? null) : null);
    }

    /**
     * v3.14.0 (Onboarding O1) — POST /api/demo/leave {to}: den Beispielhaushalt verlassen.
     *  - `before`: den Snapshot einspielen, der vor dem (ersten) Beispielhaushalt entstand (BackupService::restoreSnapshot,
     *    mit eigenem Snapshot `pre-restore-…` des Beispiels davor). Fehlt er (gelöscht, aus einem fremden Backup):
     *    409 `errors.demo.snapshotMissing` mit `detail.alternative: "empty"`, nichts geändert.
     *  - `empty`: wie „Neu anfangen → ganz leer“ (HouseholdService::emptyHousehold), ohne Bestätigungswort: Hier
     *    schützt die Markierung, dass nur ein Beispiel geleert wird. Snapshot `pre-reset-…` davor.
     * Ohne Markierung 409 `errors.demo.notLoaded`: Sonst wäre `empty` ein „Neu anfangen“ ohne Bestätigung. Die
     * Einstellungen der Person (KEEP_SETTINGS, Nutzungsstufe) bleiben wie beim Einspielen. Die Markierung kommt mit dem
     * Snapshot: Der Stand vor dem ersten Beispiel trägt keine. War er selbst ein Beispiel (dessen Rückweg fehlte, als das
     * nächste geladen wurde), ist der Haushalt danach wieder dieses Beispiel und trägt seine Markierung.
     *
     * @return array{left:true, to:string, snapshot:?string, restored:?string}
     */
    public function leave(mixed $to): array
    {
        if (!is_string($to) || !in_array($to, self::LEAVE_TO, true)) {
            throw new LocalizedException('errors.demo.leaveTargetInvalid', ['to' => is_scalar($to) ? (string)$to : gettype($to)], 'demo leave target');
        }
        $marker = $this->marker() ?? throw new HttpStatusException(409, 'errors.demo.notLoaded', [], [], 'demo leave without marker');
        // v3.14.0 — Stände aus Home Assistant, die während des Beispiels kamen (IngestHold)
        $held = $this->hold?->all() ?? [];
        // v3.15.0 (#112) — das Klimanormal von vor dem Beispiel, vor jeder Änderung gelesen („Leer anfangen“ leert über
        // HouseholdService::resetEmpty, das die Ablage wegnimmt)
        $climate = $this->climateBefore($marker);
        if ($to === 'empty') {
            if ($this->household === null) throw new \LogicException('demo leave: HouseholdService not attached');
            // „Leer anfangen“: dieselbe Regel wie für die übrigen eigenen Daten. Das leere Haus hat die Zähler nicht, zu denen
            // sie gehören; der Topf wird mit allen anderen leer, die Sicherung davor (`pre-reset-…`) hält ihn samt Beispiel
            // v3.14.0 — `backup`: die Sicherung, auf die die Meldung danach zeigt. Mit eigenem Haus unter dem Beispiel die, in
            // der es liegt (der Rückweg; `own_house`), sonst die Sicherung davor (das Beispiel). Vor dem Leeren gemessen
            $own = self::ownHouseBefore($marker) ? $this->backups->snapshotInfo($marker['snapshot']) : null;
            $left = ['left' => true, 'to' => 'empty', 'snapshot' => $this->household->emptyHousehold($this->ownSettings($marker)), 'restored' => null,
                'held' => ['total' => count($held), 'applied' => 0, 'failed' => 0]];
            // v3.15.0 (#112) — „Leer anfangen“ ist „Ganz leer“ für das eigene Haus unter dem Beispiel; „Ganz leer“ lässt das
            // Normal, wie es ist. Also das Normal des eigenen Hauses (oder keins), nicht das des Beispiels. Den Zwischenstand
            // des Wetterabgleichs nimmt „Ganz leer“ weg (resetEmpty); er bleibt weg
            $this->restoreClimateNormal($climate, false);
            // v3.15.0 (B-50) — der Rückweg mit dem eigenen Haus bleibt dauerhaft (BackupService::keepOwnHouse); erst nach
            // dem Leeren: Scheitert es, bleibt die Markierung mit ihrem Snapshot, wie sie war
            $kept = $this->backups->keepOwnHouse([self::MARKER => $marker]);
            if ($kept !== null) $own = $this->backups->snapshotInfo($kept);
            return $left + ['own_house' => $own !== null, 'backup' => $own ?? $this->backups->snapshotInfo($left['snapshot'])];
        }
        $name = $marker['snapshot'];
        if ($name === null || !$this->backups->hasSnapshot($name)) {
            throw new HttpStatusException(409, 'errors.demo.snapshotMissing', ['name' => $name ?? '–'], [], 'demo snapshot missing',
                ['alternative' => 'empty', 'snapshot' => $name]);
        }
        $before = $this->store->read('settings.json', []);
        $report = $this->backups->restoreSnapshot($name);
        $after = $this->store->read('settings.json', []);
        if (is_array($after)) {
            // wie beim Einspielen: die Einstellungen der Person von jetzt (gespeichert oder Vorgabe), die Nutzungsstufe, wenn gesetzt
            foreach (self::KEEP_SETTINGS as $k) {
                if (is_array($before) && array_key_exists($k, $before)) $after[$k] = $before[$k];
                else unset($after[$k]);
            }
            if (is_array($before) && isset($before['ui_level'])) $after['ui_level'] = $before['ui_level'];
            // v3.15.0 (#104) — „Technik und Anbindungen zeigen“ gehört zur Person wie die Stufe
            if (is_array($before) && isset($before['ui_tech'])) $after['ui_tech'] = $before['ui_tech'];
            $this->store->write('settings.json', $after);
        }
        // v3.15.0 (#112) — „Zum Stand davor“ auch beim Klimanormal (kein Topf des Snapshots): das eigene zurück oder keins;
        // (E78) ebenso der Zwischenstand des Wetterabgleichs
        $this->restoreClimateNormal($climate, true);
        $auto = $report['auto_snapshot_before_restore'] ?? null;
        // v3.14.0 (Onboarding O3) — offene Vorschläge der KI zeigen auf den Beispielhaushalt (beim Weg „leer“ verwirft sie
        // HouseholdService::emptyHousehold)
        $this->household?->discardProposals();
        // v3.14.0 — die zurückgestellten Stände ins eigene Haus, über den gewohnten Weg des Ingest (gleiche Prüfungen, Tag
        // für Tag, Viertelstunden mit Zeitstempel). Der Stand davor trägt keine; was nicht passt (etwa ein Zähler, den es
        // im eigenen Haus nicht gibt), zählt `failed` und bleibt in der Sicherung des Beispiels (`snapshot`)
        // In Stapeln zu höchstens IngestService::BULK_MAX (Viertelstunden erreichen 500 in rund zwei Tagen), in der Reihenfolge
        // des Eingangs; erst danach ist der Topf leer (scheitert ein Stapel, bleibt er und steht im Snapshot des Beispiels)
        $applied = $failed = 0;
        if ($held !== [] && $this->replay !== null) {
            $this->hold?->put($held);
            // v3.15.1 (#160) — alle Stapel in einem Schreibvorgang je Datei; die Reihenfolge der Stapel bleibt die des Eingangs
            $this->store->batch(function () use ($held, &$applied, &$failed): void {
                foreach (array_chunk(array_column($held, 'input'), IngestService::BULK_MAX) as $chunk) {
                    $r = ($this->replay)($chunk);
                    $applied += (int)($r['created'] ?? 0) + (int)($r['updated'] ?? 0);
                    $failed += (int)($r['failed'] ?? 0);
                }
            });
        }
        $this->hold?->clear();
        return ['left' => true, 'to' => 'before', 'snapshot' => is_string($auto) ? $auto : null, 'restored' => $name,
            'held' => ['total' => count($held), 'applied' => $applied, 'failed' => $failed],
            // v3.14.0 — die Sicherung, auf die die Meldung zeigt: die des Beispiels (Anlass, Zeitpunkt)
            'backup' => $this->backups->snapshotInfo(is_string($auto) ? $auto : null)];
    }

    /**
     * v3.14.0 — Lag unter dem Beispiel ein eigenes Haus mit Daten (Stand davor, `before` der Markierung)? Unbekannt (eine
     * Markierung von vor dieser Angabe) gilt als ja: Dann nennt der Dialog das Haus vorsichtshalber, und die Meldung zeigt
     * auf den Rückweg. Ein Rückweg, der selbst ein Beispiel ist (`demo`), ist kein eigenes Haus.
     *
     * @param array{before:?array{state:?string, data:?bool}} $marker
     */
    public static function ownHouseBefore(array $marker): bool
    {
        $b = $marker['before'] ?? null;
        return $b === null || ($b['data'] !== false && $b['state'] !== 'demo');
    }

    /**
     * v3.14.0 — die eigenen Einstellungen für „verlassen → leer“: Das Einspielen hat alle außer KEEP_SETTINGS und der
     * Nutzungsstufe durch die des Beispiels ersetzt, auch die Verbindungen (KI, evcc, Benachrichtigungen, Texterkennung).
     * Die eigenen stehen im Stand davor (Snapshot der Markierung); Sprache, Land, Region und Stufe gelten von jetzt (sie
     * blieben beim Einspielen und können im Beispiel geändert sein). Fehlt der Snapshot, null: dann bleibt, was jetzt gilt.
     *
     * @param array{snapshot:?string} $marker
     * @return array<string,mixed>|null
     */
    private function ownSettings(array $marker): ?array
    {
        $own = $marker['snapshot'] === null ? null : $this->backups->snapshotSettings($marker['snapshot']);
        if ($own === null) return null;
        $now = $this->store->read('settings.json', []);
        foreach ([...self::KEEP_SETTINGS, 'ui_level'] as $k) {
            if (is_array($now) && array_key_exists($k, $now)) $own[$k] = $now[$k];
            else unset($own[$k]);
        }
        // v3.15.0 (#104) — „Technik und Anbindungen zeigen“ von jetzt, wie die Stufe
        if (is_array($now) && array_key_exists('ui_tech', $now)) $own['ui_tech'] = $now['ui_tech'];
        else unset($own['ui_tech']);
        return $own;
    }

    /**
     * v3.2.0 (F1018) — Ein Beispielhaushalt ersetzt den ganzen Haushalt.
     * Töpfe, die ein Demo-Backup nicht kennt (die Haupt-Demo stammt aus der
     * Zeit vor Heizwärme, Zeiträumen, Rechnungen und Mietverhältnis), werden
     * leer eingespielt — sonst blieben nach einem Wechsel des Haushalts Reste
     * des vorigen stehen.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function completePayload(array $payload): array
    {
        // alle Töpfe aus der Liste des Backups (ein neuer Topf ist so von selbst dabei)
        foreach (array_keys(BackupService::TOP_POTS) as $k) {
            if (!array_key_exists($k, $payload) && !in_array($k, ['settings', 'temperatures'], true)) $payload[$k] = [];
        }
        foreach (Utilities::keys() as $u) {
            foreach (BackupService::UTILITY_POTS as $pot) {
                if (!isset($payload['utilities'][$u][$pot])) $payload['utilities'][$u][$pot] = [];
            }
        }
        return $payload;
    }

    /**
     * Importiert die Demo-Daten. Sind bereits Daten vorhanden, ist der Import
     * nur mit $force = true erlaubt — sonst wirft die Methode, und das
     * Frontend zeigt zuvor eine Warnung und ruft mit force erneut auf.
     *
     * v3.0.0 — Die Daten werden vorher bis heute fortgeschrieben
     * (`DemoDataAligner`); `$today` nur für Tests.
     */
    public function import(bool $force = false, ?string $today = null, ?string $persona = null): array
    {
        if (!$this->isAvailable($persona)) {
            throw new NotFoundException($this->i18n->t('errors.demo.backupNotFound'));
        }
        if (!$force && !$this->isEmpty()) {
            throw new \InvalidArgumentException(
                $this->i18n->t('errors.demo.dataExists')
            );
        }
        $raw = @file_get_contents($this->demoBackupPath($persona));
        $payload = json_decode((string)$raw, true);
        if (!is_array($payload)) {
            throw new \RuntimeException($this->i18n->t('errors.demo.backupInvalid'));
        }
        $payload = self::completePayload(DemoDataAligner::align($payload, $today ?? date('Y-m-d')));
        // v3.1.0 (I18N-24) — Namen, Notizen und Termine in der Sprache der Anfrage
        $payload = DemoDataTranslator::translate($payload, $this->i18n->locale(),
            DemoDataTranslator::load(dirname($this->demoBackupPath()) . '/translations.json'));
        // v3.6.0 — gewanderte Rechnungen (DemoDataAligner): Markierung nicht einspielen, Beträge danach
        $recalc = [];
        foreach (($payload['utilities'] ?? []) as $u => $data) {
            foreach ((array)($data['bills'] ?? []) as $i => $b) {
                if (!is_array($b) || empty($b['_demo_recalc'])) continue;
                $recalc[$u][] = (string)($b['id'] ?? '');
                unset($payload['utilities'][$u]['bills'][$i]['_demo_recalc']);
            }
        }
        // v3.2.0 (F1019) — die eigene Nutzungsstufe bleibt; das Backup bringt seine mit
        $before = $this->store->read('settings.json', []);
        // v3.14.0 (O1) — war schon ein Beispielhaushalt da, bleibt der Rückweg der Stand vor dem ersten
        $previous = self::markerOf(is_array($before) ? ($before[self::MARKER] ?? null) : null);
        // v3.14.0 — der Stand davor für den Dialog „Verlassen“: Zustand des Hauses und ob eigene Daten darin sind (vor dem
        // Einspielen gemessen; ein geladenes Beispiel heißt `demo`)
        $own = ['state' => $this->household?->state()['state'], 'data' => !$this->isEmpty()];
        // v3.14.0 — Stände aus Home Assistant, die im vorigen Beispiel warteten, warten weiter (das Einspielen leert den Topf)
        $held = $this->hold?->all() ?? [];
        $report = $this->backups->import($payload, false, false, self::SNAPSHOT_PREFIX);
        if ($held !== []) $this->hold?->put($held);
        $snapshot = is_string($report['auto_snapshot_before_restore'] ?? null) ? $report['auto_snapshot_before_restore'] : null;
        if ($previous !== null && $previous['snapshot'] !== null && $this->backups->hasSnapshot($previous['snapshot'])) $snapshot = $previous['snapshot'];
        // mit dem Rückweg bleibt auch die Angabe zum Stand davor (beim Wechsel des Beispiels die zum Stand vor dem ersten)
        $sameWayBack = $snapshot !== null && $previous !== null && $snapshot === $previous['snapshot'];
        if ($sameWayBack) $own = $previous['before'];
        // v3.15.0 (#112) — ebenso das Klimanormal davor: beim Wechsel des Beispiels bleibt das vor dem ersten (Markierung und
        // Ablage), sonst das jetzige in die Ablage (oder keins). Vor importClimateNormal, das es überschreiben kann
        $climate = $sameWayBack ? $previous['climate_normal'] : $this->keepClimateNormal();
        // v3.14.0 (Paket C5, E15) — nach dem Einspielen, vor dem Nachrechnen der Rechnungen: Sie rechnen dann mit
        // denselben Eingaben wie später jede Ansicht
        $this->importClimateNormal();
        if ($recalc !== []) $this->recalculateBills($recalc);
        $after = $this->store->read('settings.json', []);
        if (is_array($after)) {
            if (is_array($before) && isset($before['ui_tech'])) $after['ui_tech'] = $before['ui_tech'];   // v3.15.0 (#104)
            if (is_array($before) && isset($before['ui_level'])) $after['ui_level'] = $before['ui_level'];
            // v3.5.0 (N1022) — Sprache und Land aus Schritt 1 der Einrichtung
            // bleiben ebenso (vorher fiel die Sprache auf Deutsch zurück, weil der
            // Beispielhaushalt keine mitbringt). Standort, Heizgrenze und CO₂
            // gehören zum Beispielhaushalt (Leipzig) und kommen aus ihm.
            foreach (self::KEEP_SETTINGS as $k) {
                if (is_array($before) && array_key_exists($k, $before)) $after[$k] = $before[$k];
                else unset($after[$k]);
            }
            $after['setup_pending'] = false;
            $after['setup_persona'] = $persona ?? 'showcase';
            // v3.14.0 (O1) — Markierung: welcher Beispielhaushalt, seit wann, und der Rückweg
            $after[self::MARKER] = ['persona' => $persona ?? 'showcase', 'loaded_at' => date('c'), 'snapshot' => $snapshot];
            $after[self::MARKER]['before'] = $own;   // v3.14.0 — der Stand davor (Zustand, eigene Daten), mit dem Rückweg
            $after[self::MARKER]['climate_normal'] = $climate;   // v3.15.0 (#112) — ob ein Klimanormal davor da war (Ablage)
            $this->store->write('settings.json', $after);
        }
        // v3.14.0 (Onboarding O3) — der Haushalt ist ein anderer: offene Vorschläge der KI zeigen auf den alten
        $this->household?->discardProposals();
        $report['demo_import'] = true;
        $report['persona'] = $persona ?? 'showcase';
        $report['snapshot'] = $snapshot;   // v3.14.0 (O1) — der Rückweg (auto_snapshot_before_restore: der Snapshot dieses Einspielens)
        // v3.15.0 (#119) — die Sicherung dieses Einspielens, wie „Daten und Sicherung“ sie nennt (Anlass, Zeitpunkt): Die
        // Meldung nach dem Laden nennt sie so statt mit dem Dateinamen (wie `backup` beim Verlassen)
        $auto = $report['auto_snapshot_before_restore'] ?? null;
        $report['backup'] = $this->backups->snapshotInfo(is_string($auto) ? $auto : null);
        return $report;
    }

    /** v3.14.0 (Paket C5, E15) — Pfad zum Klimanormal der Beispieldaten (alle Beispielhaushalte liegen in Leipzig). */
    public function climateNormalPath(): string
    {
        return dirname($this->demoBackupPath()) . '/' . ClimateNormalService::FILE;
    }

    /**
     * v3.14.0 (Paket C5, E15) — Das Klimanormal der Beispieldaten kommt beim Einspielen mit: dreißig Jahre Tagesmittel
     * und Einstrahlung von Open-Meteo (CC BY 4.0), einmal von Hand geholt. Ohne es holte der erste Wetterabgleich jeder
     * frischen Demo-, Test- oder Farm-Instanz die dreißig Jahre selbst. Es ist kein Topf im Backup, sondern derselbe
     * Zwischenstand, den ein Abgleich schreibt. Ein vorhandenes Normal für den Ort, das mindestens so neu ist, bleibt;
     * ob es passt, entscheidet die eine Regel (ClimateNormalService::isStale). Veraltet das mitgelieferte Normal, erneuert
     * es der nächste Abgleich wie jedes andere.
     */
    private function importClimateNormal(): void
    {
        $file = $this->climateNormalPath();
        $demo = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!is_array($demo) || !is_numeric($demo['latitude'] ?? null) || !is_numeric($demo['longitude'] ?? null)
            || !is_string($demo['period']['to'] ?? null) || !is_array($demo['hdd'] ?? null)) return;
        $climate = new ClimateNormalService($this->store, new SettingsService($this->store));
        $year = (int)substr($demo['period']['to'], 0, 4) + 1;
        if (!$climate->isStale((float)$demo['latitude'], (float)$demo['longitude'], $year)) return;
        $climate->save($demo);
    }

    /**
     * v3.15.0 (#112) — das Klimanormal vor dem Beispiel festhalten: Es kommt unverändert in die Ablage (CLIMATE_BEFORE),
     * (E78) ebenso der Zwischenstand des Wetterabgleichs (`weather_sync.json`); was fehlt, steht dort als null. Beides
     * bleibt, wie es ist (importClimateNormal entscheidet danach). Eine unlesbare Datei gilt als keine.
     *
     * @return bool ob ein Normal da war (für die Markierung)
     */
    private function keepClimateNormal(): bool
    {
        $normal = self::normalOrNull($this->readQuietly(ClimateNormalService::FILE));
        $this->store->write(self::CLIMATE_BEFORE, ['climate_normal' => $normal, 'weather_sync' => $this->readQuietly(TemperatureService::META_FILE)]);
        return $normal !== null;
    }

    /**
     * v3.15.0 (#112) — was das Verlassen mit Klimanormal und Zwischenstand des Wetterabgleichs tut, gelesen vor jeder
     * Änderung: `had` aus der Markierung (null: Markierung von vor v3.15, dann bleibt das Normal), `normal` und `sync`
     * aus der Ablage. Fehlt die Ablage (etwa nach dem Einspielen einer Sicherung aus dem Beispiel auf einer anderen
     * Installation), bleibt der Zwischenstand, wie er ist, ebenso ein Normal, das die Markierung nennt: Rechnen tut es nur
     * am passenden Ort (ClimateNormalService::get). Nennt die Markierung keins, geht das des Beispiels wie bisher.
     *
     * @param array{climate_normal?:?bool} $marker
     * @return array{had:?bool, normal:?array<string,mixed>, sync_known:bool, sync:?array<string,mixed>}
     */
    private function climateBefore(array $marker): array
    {
        $had = $marker['climate_normal'] ?? null;
        $kept = $had === null ? null : $this->readQuietly(self::CLIMATE_BEFORE);
        $known = $kept !== null && array_key_exists('climate_normal', $kept);
        $normal = $known ? self::normalOrNull($kept['climate_normal']) : null;
        return ['had' => $had === true && $normal === null ? null : $had, 'normal' => $normal,
            'sync_known' => $known && array_key_exists('weather_sync', $kept),
            'sync' => $known && is_array($kept['weather_sync'] ?? null) ? $kept['weather_sync'] : null];
    }

    /**
     * v3.15.0 (#112) — das Klimanormal wie vor dem Beispiel: das aus der Ablage zurück oder (war keins da) keins; mit
     * `$sync` (E78, „Zum Stand davor“) ebenso der Zwischenstand des Wetterabgleichs. Danach geht die Ablage weg. Ohne
     * Angabe (`had` null) bleibt das Normal, wie es ist.
     *
     * @param array{had:?bool, normal:?array<string,mixed>, sync_known:bool, sync:?array<string,mixed>} $climate climateBefore()
     */
    private function restoreClimateNormal(array $climate, bool $sync): void
    {
        if ($climate['had'] === true && $climate['normal'] !== null) $this->store->write(ClimateNormalService::FILE, $climate['normal']);
        if ($climate['had'] === false && $this->store->exists(ClimateNormalService::FILE)) $this->store->delete(ClimateNormalService::FILE);
        if ($sync && $climate['sync_known']) {
            if ($climate['sync'] !== null) $this->store->write(TemperatureService::META_FILE, $climate['sync']);
            elseif ($this->store->exists(TemperatureService::META_FILE)) $this->store->delete(TemperatureService::META_FILE);
        }
        if ($this->store->exists(self::CLIMATE_BEFORE)) $this->store->delete(self::CLIMATE_BEFORE);
    }

    /** Ein Normal, wie ClimateNormalService es annimmt (Objekt mit `hdd`), sonst null. */
    private static function normalOrNull(mixed $n): ?array
    {
        return is_array($n) && isset($n['hdd']) && is_array($n['hdd']) ? $n : null;
    }

    /**
     * Eine JSON-Datei als Objekt lesen, sonst null; eine kaputte Datei zählt als keine (JsonStore legt sie als
     * `.corrupt-…` daneben).
     *
     * @return array<string,mixed>|null
     */
    private function readQuietly(string $file): ?array
    {
        try {
            $n = $this->store->read($file, null);
        } catch (\Throwable) {
            return null;
        }
        return is_array($n) ? $n : null;
    }

    /**
     * v3.15.0 (#112, E78) — Liegt noch das Klimanormal der Beispielhaushalte im Datenordner, ohne dass ein Beispiel
     * geladen ist? Ja, wenn das gespeicherte Normal **genau** dem mitgelieferten gleicht (alle Felder samt Zeitpunkt des
     * Abrufs, keine Ähnlichkeit; ClimateNormalService::isSample) und am eingestellten Standort rechnet (`get()`; an einem
     * anderen Ort rechnet es ohnehin nicht mit). Dann zeigt „Zu tun“ den Hinweis `climate_normal_sample` (Standort
     * prüfen). So bleibt das Normal nach dem Verlassen eines Beispiels vor v3.15 zurück, ebenso nach „Ganz leer“ im
     * Beispiel. Ein eigener Abruf trägt einen anderen Zeitpunkt (`fetched_at`) und gleicht ihm nie.
     *
     * @return string|null der Tag des Abrufs im Beispiel-Normal (Anker des Hinweises: eine neue Fassung der Beispiele
     *                     bringt ihn nach dem Abhaken wieder), sonst null
     */
    public function sampleClimateNormal(): ?string
    {
        if ($this->marker() !== null) return null;
        $climate = new ClimateNormalService($this->store, new SettingsService($this->store));
        $normal = $climate->get();
        if ($normal === null || !$climate->isSample($this->climateNormalPath())) return null;
        $day = substr((string)($normal['fetched_at'] ?? ''), 0, 10);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? $day : 'sample';
    }

    /**
     * v3.6.0 — Beträge gewanderter Versorgerrechnungen aus der eigenen
     * Rechnung (BillService::compare, recalculatedBill), die verknüpfte
     * Sonderzahlung zum Ergebnis (settledPayment). So bleibt „Rechnung
     * prüfen“ bei „passt“.
     *
     * @param array<string,list<string>> $ids Verbrauchsart → Rechnungs-IDs
     */
    private function recalculateBills(array $ids): void
    {
        if ($this->bills === null) return;
        foreach ($ids as $u => $list) {
            $bills = $this->store->read("$u/bills.json", []);
            $contracts = $this->store->read("$u/contracts.json", []);
            if (!is_array($bills) || !is_array($contracts)) continue;
            foreach ($bills as $bi => $b) {
                if (!is_array($b) || !in_array((string)($b['id'] ?? ''), $list, true)) continue;
                $b = $bills[$bi] = self::recalculatedBill($b, $this->bills->compare($u, (string)$b['id'])['ours'], $u);
                $sp = (string)($b['special_payment_id'] ?? '');
                if ($sp === '') continue;
                foreach ($contracts as $ci => $c) {
                    foreach ((array)($c['special_payments'] ?? []) as $si => $s) {
                        if (($s['id'] ?? null) !== $sp) continue;
                        $contracts[$ci]['special_payments'][$si] = self::settledPayment($s, (float)$b['invoice']['result_eur'], $b['issued_on'] ?? null);
                    }
                }
            }
            $this->store->write("$u/bills.json", $bills);
            $this->store->write("$u/contracts.json", $contracts);
        }
    }

    /**
     * Rechnung mit den eigenen Werten (`ours` aus BillService::compare):
     * Menge, Betrag, gezahlte Abschläge, Ergebnis = Betrag − Abschläge; CO₂
     * im Verhältnis der Menge.
     *
     * @param array<string,mixed> $b
     * @param array<string,mixed> $ours
     * @return array<string,mixed>
     */
    public static function recalculatedBill(array $b, array $ours, string $utility): array
    {
        $qtyKey = $utility === 'wasser' ? 'volume_m3' : 'energy_kwh';
        $inv = (array)($b['invoice'] ?? []);
        $oldQty = (float)($inv[$qtyKey] ?? 0);
        $qty = $ours[$utility === 'wasser' ? 'm3' : 'kwh'] ?? null;
        if ($qty !== null) $inv[$qtyKey] = round((float)$qty, 1);
        $inv['amount_eur'] = round((float)$ours['total'], 2);
        $inv['advances_paid_eur'] = round((float)($ours['advances'] ?? 0), 2);
        $inv['result_eur'] = round($inv['amount_eur'] - $inv['advances_paid_eur'], 2);
        $b['invoice'] = $inv;
        if (isset($b['co2']['emissions_kg']) && $oldQty > 0 && $qty !== null) {
            $b['co2']['emissions_kg'] = round((float)$b['co2']['emissions_kg'] * (float)$qty / $oldQty, 1);
        }
        return $b;
    }

    /**
     * Sonderzahlung zum Ergebnis einer Rechnung: Betrag und Richtung (Nach-
     * bzw. Rückzahlung; „mit“ oder „ohne“ Abschlagsänderung bleibt), Datum =
     * Rechnungsdatum.
     *
     * @param array<string,mixed> $sp
     * @return array<string,mixed>
     */
    public static function settledPayment(array $sp, float $result, ?string $issuedOn): array
    {
        $suffix = str_ends_with((string)($sp['kind'] ?? ''), '_mit') ? '_mit' : '_ohne';
        $sp['kind'] = ($result > 0 ? 'nachzahlung' : 'rueckzahlung') . $suffix;
        $sp['amount_eur'] = abs($result);
        if ($issuedOn !== null && $issuedOn !== '') $sp['date'] = $issuedOn;
        return $sp;
    }
}
