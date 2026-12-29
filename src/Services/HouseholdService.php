<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Countries;
use Energietracker\Config\Utilities;
use Energietracker\Http\HttpStatusException;
use Energietracker\Http\NotFoundException;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;
use Energietracker\Support\Input;
use Energietracker\Support\LocalizedException;

/**
 * v3.14.0 (Onboarding O1) — der Haushalt als Ganzes.
 *
 * Bis v3.13 gab es keinen Weg zu einem leeren Haus: Der Erststart legte Zähler für Arten an, die das Haus nicht hat,
 * und die Einrichtung setzte nur die Verbrauchsarten, Zähler legte sie keine an. Leitsatz: **nichts ungefragt,
 * nichts geht verloren ohne Sicherung.**
 *
 *   - setup(): je gewählter Art ohne Zähler genau einen Zähler (Lieferart: einen Tank), setzt `active_utilities`.
 *   - reset(): `empty` (ganz leer, wie eine neue Installation) oder `keep_structure` (Stammdaten bleiben, Werte gehen),
 *     bestätigt mit einem Wort je Sprache (`household.reset.confirmWord`). Kein Werkzeug der KI (Mcp\ToolRegistry).
 *   - dependents() / deleteMeter(): was an einem Zähler hängt, und der Zähler samt diesen Daten.
 *
 * Jeder Weg, der löscht, legt vorher einen Snapshot an und bricht ohne ihn ab (409); seinen Namen nennt die Antwort.
 * Welche Töpfe es gibt, steht in BackupService::TOP_POTS und ::UTILITY_POTS (eine Liste für alle Leser, Lektion 89).
 * „Ganz leer“ leert jeden davon; was `keep_structure` mit jedem Topf tut, steht in STRUCTURE_TOP/STRUCTURE_UTILITY, und
 * HouseholdResetTest verlangt für jeden Topf der Liste einen Eintrag (ein neuer Topf fällt nicht still durch).
 */
final class HouseholdService
{
    /** Snapshot vor „Neu anfangen“ (Anlass `reset`, BackupService::reasonOf) */
    public const RESET_PREFIX = 'pre-reset-';
    /** Snapshot vor „Zähler samt Daten löschen“ (Anlass `delete`) */
    public const DELETE_PREFIX = 'pre-delete-';
    /** Was ein Löschen ohne Daten heute abweist (MeterService::delete); `sub_meters` sperrt auch mit Daten */
    public const BLOCKING = ['readings', 'deliveries', 'contracts', 'periods', 'bills', 'sub_meters'];
    public const MODES = ['empty', 'keep_structure'];
    /** Katalogschlüssel des Worts, das „Neu anfangen“ bestätigt (je Sprache eins; die Oberfläche zeigt es an) */
    public const CONFIRM_KEY = 'household.reset.confirmWord';

    /**
     * „Ganz leer“: Einstellungen, die bleiben. Sprache und Land samt Region (Währung, Zeitzone, Einheit des Brennwerts),
     * der Hinweis auf neue Versionen, die eigene Nutzungsstufe, das Abzeichen der Installation und alles, was Zugänge
     * und Verbindungen regelt (Sicherheit, Texterkennung und Auslesen, evcc, Home Assistant, Heimnetz-Zertifikate, KI,
     * Wetterabruf ja/nein, Aufbewahrung des Verlaufs, Speicher für Belege, Rechte an den Briefen): die Einstellungen der
     * Verwalter (App::ADMIN_SETTINGS) ohne den Standort und (v3.14.0) ohne die Antworten der Einrichtung (`setup_*`): Die
     * Einrichtung beginnt neu (`setup_pending: true`, emptyHousehold). Alles andere beschreibt den Haushalt (Standort, Gebäude,
     * Personenzahl, Abrechnungsstichtage, Faktoren, Vergleichswerte, Angaben für Briefe …) oder wie er gerechnet wird
     * und gilt danach wieder mit der Vorgabe des Landes (Countries::settingsFor), wie nach dem Erststart. Der Snapshot
     * davor hält alles.
     */
    public const KEEP_SETTINGS = [
        // Sprache, Land, Region (wie DemoService::KEEP_SETTINGS) und der Hinweis auf neue Versionen
        'language', 'country', 'currency', 'timezone', 'gas_cv_unit', 'update_check',
        // die Person und die Installation (v3.15.0 (#104): dazu „Technik und Anbindungen zeigen“, wie die Stufe)
        'ui_level', 'ui_tech', 'env_name', 'support_hint',
        // v3.15.0 (#104) — Posteingang ausgeblendet: eine Einstellung der Verwalter wie die übrigen dieser Liste
        'inbox_hidden',
        // Zugänge, Verbindungen, Sicherheit (die Verwalter-Einstellungen ohne den Standort)
        'frame_ancestors', 'allowed_hosts', 'attachments_max_mb', 'activity_keep_months', 'letters_admin_only', 'weather_auto_fill',
        'ocr_endpoint', 'ocr_api', 'ocr_model', 'ocr_timeout_s',
        'inbox_provider', 'inbox_model', 'inbox_timeout_s', 'inbox_cloud_enabled', 'inbox_cloud_provider', 'inbox_cloud_endpoint',
        'inbox_cloud_model', 'inbox_cloud_timeout_s',
        'evcc_endpoint', 'ha_notify_enabled', 'ha_notify_target', 'ha_notify_url', 'ha_notify_service', 'ha_notify_events', 'ha_notify_hour',
        'home_ca_pem', 'home_tls_insecure',
        'mcp_enabled', 'mcp_share_identifiers', 'mcp_share_documents', 'mcp_apply_in_app',
    ];

    /**
     * `keep_structure` — was mit jedem Topf auf oberster Ebene geschieht (Schlüssel und Reihenfolge wie
     * BackupService::TOP_POTS): `keep` bleibt, `clear` wird leer, `values` bleibt ohne die Werte darin.
     *
     * | Topf | | warum |
     * |---|---|---|
     * | temperatures | keep | Wetter am Standort, kein Wert des Haushalts; der Standort bleibt |
     * | settings | keep | Stammdaten des Haushalts (Standort, Gebäude, Stichtage, Faktoren) |
     * | reminders | keep | Termine und Wartung gehören zum Haus (Schornsteinfeger, Eichfrist) |
     * | recommendations_dismissed | clear | ausgeblendete Hinweise zu den alten Werten |
     * | attachments | values | Belege an Verträgen und im Posteingang bleiben; die an gelöschten Werten (Ablesung, Zeitraum, Rechnung, Abrechnung, Verlauf) verlieren ihren Verweis und gehen nach 24 h wie jeder verwaiste Beleg (AttachmentService::sweep) |
     * | tenancies | keep | Mietverhältnis ist Stammdatum |
     * | tenancy_statements | clear | Nebenkostenabrechnungen sind Werte |
     * | market_prices | keep | Börsenpreise je Monat, kein Wert des Haushalts |
     * | ev_sessions | clear | Ladevorgänge sind Werte |
     * | intervals | values | Reihen der Zähler und ihre Stützwerte gehen, Börsenpreise je Viertelstunde bleiben |
     * | activity | clear | Verlauf erledigter Hinweise zu den alten Werten |
     * | people | keep | Personen im Haushalt |
     * | inbox | keep | Dokumente sind die Unterlagen des Haushalts (oft das einzige Exemplar) und bleiben, wie sie sind |
     * | feed_in_payouts | clear | Auszahlungen der Einspeisung sind Werte |
     * | ingest_held | clear | zurückgestellte Stände aus Home Assistant sind Werte (v3.14.0; im Beispielhaushalt, wo der Weg nicht geht) |
     */
    public const STRUCTURE_TOP = [
        'temperatures' => 'keep', 'settings' => 'keep', 'reminders' => 'keep', 'recommendations_dismissed' => 'clear',
        'attachments' => 'values', 'tenancies' => 'keep', 'tenancy_statements' => 'clear', 'market_prices' => 'keep',
        'ev_sessions' => 'clear', 'intervals' => 'values', 'activity' => 'clear', 'people' => 'keep', 'inbox' => 'keep',
        'feed_in_payouts' => 'clear', 'ingest_held' => 'clear',
    ];

    /**
     * `keep_structure` — Töpfe je Verbrauchsart (BackupService::UTILITY_POTS):
     *
     * | Topf | | warum |
     * |---|---|---|
     * | meters | values | Zähler samt Geräten, Gruppenzugehörigkeit, Tank (Größe, Anfangsbestand), Zäsuren; ohne Peilstände (`tank_levels`, Werte) |
     * | readings | clear | Ablesungen |
     * | contracts | keep | Verträge vollständig, mit Preisen, Abschlägen, Boni und Sonderzahlungen |
     * | deliveries | clear | Lieferungen |
     * | meter_groups | keep | Gruppen |
     * | periods | clear | Verbrauch je Zeitraum |
     * | bills | clear | Versorgerrechnungen (das Dokument bleibt im Posteingang) |
     */
    public const STRUCTURE_UTILITY = ['meters' => 'values', 'readings' => 'clear', 'contracts' => 'keep', 'deliveries' => 'clear',
        'meter_groups' => 'keep', 'periods' => 'clear', 'bills' => 'clear'];

    /** Verweisarten von Belegen, deren Datensatz `keep_structure` löscht (DocumentLinks) */
    private const VALUE_REFS = ['reading', 'period', 'bill', 'tenancy_statement', 'activity'];

    /**
     * v3.14.0 (Onboarding O6, D22) — Zustände des Hauses (state()): neu, Beispielhaushalt, eingerichtet mit offenen
     * Grundlagen, eingerichtet und fertig, wieder in Betrieb nach einer Sicherung.
     */
    public const STATES = ['new', 'demo', 'setup', 'ready', 'restored'];
    /**
     * v3.14.0 — die Gründe aus `set_up`, die ein Haus „eingerichtet“ machen: der Assistent und Daten. Zugänge und
     * Verbindungen stehen in `set_up`, entscheiden aber nicht (state()).
     */
    public const SET_UP_BY = ['wizard', 'data'];
    /**
     * v3.14.0 — Merker in settings.json (`{at}`, wie RESTORE_KEY kein Schlüssel von SettingsService::DEFAULTS; PATCH ändert
     * ihn nicht): Das Haus war eingerichtet (`ready`), als „Neu einrichten“ eine neue Art dazunahm. Es bleibt dann
     * „Eingerichtet“ (Karte: „Eingerichtet → Eingerichtet“), die neue Art steht unter „Zu tun“ (Ablesung fällig) und in der
     * Liste „Erste Schritte“. „Ganz leer“ und „Werte löschen“ nehmen ihn weg (danach wieder Einrichtung).
     */
    public const READY_KEY = 'household_ready';
    /**
     * v3.14.0 (O6b) — Merker nach dem Einspielen einer Sicherung ({at, source, done}, RestoreFollowup::KEY); BackupService
     * setzt ihn, er bleibt, bis die Punkte „Wieder in Betrieb“ erledigt oder ausgeblendet sind. state() liest ihn aus
     * settings.json und prüft ihn wie GET /api/settings (restoreOpen).
     */
    public const RESTORE_KEY = 'restore_followup';

    /** @var (callable(): list<array<string,mixed>>)|null Zugänge aus auth.json (AuthService::accounts) */
    private $accounts = null;
    /** @var (callable(): bool)|null v3.14.0 (O6) — „nichts im Haushalt“ (DemoService::isEmpty, eine Regel) */
    private $isEmpty = null;
    /** @var (callable(): array<string,mixed>)|null v3.14.0 (O6) — Token für Home Assistant (AuthService::status) */
    private $ingest = null;
    /** @var (callable(): Mcp\PendingChanges)|null v3.14.0 (O3) — offene Vorschläge der KI (lazy, App::registerRoutes) */
    private $proposals = null;

    public function __construct(
        private JsonStore $store,
        private BackupService $backups,
        private MeterService $meters,
        private SettingsService $settings,
        private I18nService $i18n,
    ) {}

    /** Zugänge, deren Personen „ganz leer“ behält (App: AuthService::accounts). */
    public function attachAccounts(callable $accounts): void
    {
        $this->accounts = $accounts;
    }

    /** v3.14.0 (O6) — was state() außer den Dateien braucht: „leer“ (DemoService::isEmpty), Token für Home Assistant. */
    public function attachStateSources(callable $isEmpty, callable $ingestStatus): void
    {
        $this->isEmpty = $isEmpty;
        $this->ingest = $ingestStatus;
    }

    // ── Zustand des Hauses ───────────────────────────────────────────────

    /**
     * v3.14.0 (Onboarding O6, D22) — householdState: **eine** Regel, in welchem Zustand das Haus ist. GET /api/settings
     * liefert sie als `household_state` (SettingsController); Startbildschirm und Einrichtungsassistent lesen sie.
     *
     *   | Zustand    | Erkennung                                                                 | von selbst       |
     *   |------------|---------------------------------------------------------------------------|------------------|
     *   | `demo`     | Markierung Beispielhaushalt (DemoService::MARKER)                          | Banner           |
     *   | `restored` | Merker `restore_followup` (O6b), solange die Punkte „Wieder in Betrieb“ offen sind | Liste    |
     *   | `setup`    | eingerichtet, Grundlagen offen                                             | Liste            |
     *   | `ready`    | eingerichtet, Grundlagen fertig                                            | nichts           |
     *   | `new`      | nichts davon                                                               | Startbildschirm  |
     *
     * **Eingerichtet**: der Assistent ist abgeschlossen oder übersprungen (`setup_pending` nicht wahr; Bestand vor v3.2
     * trägt nie `true`) **oder** Daten sind da (DemoService::isEmpty: Zähler, Werte, Termine, Personen ohne Zugang,
     * Dokumente …). `set_up` nennt dazu weitere Zugänge (mehr als einer: der erste entsteht mit der ersten Anmeldung) und
     * Verbindungen (Token für Home Assistant, evcc, Auslesen der Dokumente, Benachrichtigungen); v3.14.0 — sie allein
     * machen ein leeres Haus nicht mehr „eingerichtet“ (SET_UP_BY): In der App für Home Assistant legt die Anmeldung einen
     * Zugang an, sobald eine zweite Person die App öffnet, und „Ganz leer“ behält Zugänge und Verbindungen; danach soll der
     * Assistent wie beim ersten Start kommen.
     * Vorrang: Beispiel vor Wiederhergestellt (die Punkte „Wieder in Betrieb“ — Zugänge, Token — betreffen kein Beispiel)
     * vor eingerichtet.
     * Die Grundlagen zählt basicsFrom() nach denselben Regeln wie die Liste „Erste Schritte“ (lib/onboarding-steps.js
     * deriveSteps); tests/fixtures/onboarding-basics.json hält beide gleich. Liest nur Dateien, rechnet keinen Verbrauch.
     *
     * @return array{state:string, basics_done:int, basics_total:int, set_up:list<string>, connections:list<string>, held:int, today:string}
     */
    public function state(): array
    {
        $raw = $this->store->read('settings.json', []);
        if (!is_array($raw)) $raw = [];
        $connections = $this->connections();
        $setUp = [];
        if ($this->settings->get('setup_pending') !== true) $setUp[] = 'wizard';
        if ($this->isEmpty !== null && !($this->isEmpty)()) $setUp[] = 'data';
        if (count($this->accounts === null ? [] : ($this->accounts)()) > 1) $setUp[] = 'accounts';
        if ($connections !== []) $setUp[] = 'connections';
        $facts = $this->basicsFacts();
        $basics = self::basicsFrom($facts);
        $state = DemoService::markerOf($raw[DemoService::MARKER] ?? null) !== null ? 'demo'
            : (self::restoreOpen($raw[self::RESTORE_KEY] ?? null) ? 'restored'
            : (array_intersect($setUp, self::SET_UP_BY) === [] ? 'new'
            : ($basics['complete'] || self::readyKept($raw[self::READY_KEY] ?? null) ? 'ready' : 'setup')));
        // v3.14.0 — `held`: Stände aus Home Assistant, die im Beispielhaushalt auf das eigene Haus warten (IngestHold)
        $held = $this->store->read(IngestHold::FILE, []);
        // v3.14.0 (Tor) — `today`: der Tag, mit dem der Server zählt (Zeitzone der Installation); die Liste „Erste Schritte“
        // zählt „wartet“ mit demselben Tag (lib/onboarding.js loadFacts), sonst wichen Liste und Hauszustand um Mitternacht ab
        $out = ['state' => $state, 'basics_done' => $basics['done'], 'basics_total' => $basics['total'],
            'set_up' => $setUp, 'connections' => $connections, 'held' => is_array($held) ? count($held) : 0];
        $out['today'] = $facts['today'];
        return $out;
    }

    /**
     * Merker „Wieder in Betrieb“ steht. v3.14.0 (Merge O6+O6b) — geprüft wie GET /api/settings `restore_followup` und die
     * Liste (RestoreFollowup::of, lib/onboarding-steps.js restoreMarker): ein kaputter (Zeit, Quelle) gilt als keiner, wie
     * null, leer oder `false` (erledigt). Bis dahin zählte jedes nicht leere Objekt, auch eines, das die Liste nicht zeigt.
     * Den Vorrang des Beispielhaushalts halten state() und die Liste gleich (tests/fixtures/onboarding-basics.json).
     */
    public static function restoreOpen(mixed $marker): bool
    {
        return RestoreFollowup::of($marker) !== null;
    }

    /** v3.14.0 — Merker READY_KEY gesetzt (ein Objekt mit Zeitpunkt; alles andere gilt als keiner). */
    public static function readyKept(mixed $marker): bool
    {
        return is_array($marker) && is_string($marker['at'] ?? null) && $marker['at'] !== '';
    }

    /**
     * @return list<string> Verbindungen, die eingerichtet sind: `homeassistant` (Token oder in den letzten 7 Tagen gelesen,
     * v3.14.0), `evcc`, `reader` (Auslesen),
     * `notifications` (Benachrichtigungen an Home Assistant). v3.14.0 (Merge O6+O6b) — dieselben Bedingungen, unter denen
     * die Punkte der Liste (lib/onboarding-steps.js connectionSteps, `inboxSetup`) geschafft sind; tests/usecase-u10.test.mjs
     * liest je Punkt beide Seiten.
     */
    private function connections(): array
    {
        $out = [];
        $ha = $this->ingest === null ? [] : ($this->ingest)();
        // v3.14.0 — Home Assistant: dieselbe Regel wie „Verbindungen“ und die Liste (Services\HomeAssistant\ReadMarker:
        // Token angelegt oder in den letzten 7 Tagen gelesen); ohne `connected` (Aufrufer ohne Merker) der Token wie bisher
        if (!empty($ha['connected'] ?? $ha['enabled'] ?? false)) $out[] = 'homeassistant';
        if (trim((string)$this->settings->get('evcc_endpoint')) !== '') $out[] = 'evcc';
        if (trim((string)$this->settings->get('ocr_endpoint')) !== '' || $this->settings->get('inbox_cloud_enabled') === true) $out[] = 'reader';
        if ($this->settings->get('ha_notify_enabled') === true) $out[] = 'notifications';
        return $out;
    }

    /**
     * Stand des Haushalts für basicsFrom(), in der Form von lib/onboarding.js loadFacts: aktive Arten, Zähler in Betrieb
     * je Art, echte Stände je Zähler (ohne geplante und verdächtige, wie GET /api/readings-overview `reading_count`),
     * ob ein Zeitraum da ist, Lieferungen je Lieferart, echte Verträge (keine Angebote) je Art.
     *
     * @return array<string,mixed>
     */
    private function basicsFacts(): array
    {
        $active = $this->settings->activeUtilities();
        $view = fn(string $file, string $pot): array => \Energietracker\Support\FieldRules::view($this->store, $file, $pot)[0];
        $meters = $readings = $deliveries = $contracts = [];
        $utilities = [];
        foreach (Utilities::keys() as $u) {
            $utilities[] = ['key' => $u, 'reading_kind' => Utilities::isDelivery($u) ? 'delivery' : 'cumulative',
                'has_contracts' => Utilities::hasContracts($u), 'accounting_kind' => Utilities::accountingKind($u)];
            if (!in_array($u, $active, true)) continue;
            $list = array_values(array_filter($view("$u/meters.json", 'meters'), fn($m): bool => is_array($m) && MeterService::inService($m)));
            if ($list === []) continue;
            $meters[$u] = array_map(fn(array $m): array => ['id' => (string)($m['id'] ?? '')], $list);
            if (Utilities::isDelivery($u)) {
                $deliveries[$u] = count($view("$u/deliveries.json", 'deliveries'));
                continue;
            }
            $ids = array_flip(array_column($meters[$u], 'id'));
            // Ablesungen roh gelesen, gezählt nur mit Datum und Zahl: Die volle Prüfung (FieldRules::view) kostete mit zehn
            // Jahren Tageswerten an drei Zählern 46 statt 12 ms je Abruf der Einstellungen (gemessen 29.11.2026); für eine
            // Zählung reicht, was eine Ablesung ausmacht
            foreach ((array)$this->store->read("$u/readings.json", []) as $r) {
                if (!is_array($r) || !is_string($r['date'] ?? null) || !is_numeric($r['counter'] ?? null)) continue;
                $id = (string)($r['meter_id'] ?? '');
                if (!isset($ids[$id]) || !empty($r['is_future']) || !empty($r['is_suspect'])) continue;
                $readings[$id]['count'] = ($readings[$id]['count'] ?? 0) + 1;
                // v3.14.0 — Tag des letzten Stands, für „wartet“ (basicsFrom)
                if ($r['date'] > ($readings[$id]['last'] ?? '')) $readings[$id]['last'] = $r['date'];
            }
            foreach ($view("$u/periods.json", 'periods') as $p) {
                $id = (string)($p['meter_id'] ?? '');
                if (isset($ids[$id])) $readings[$id]['period'] = true;
            }
            if (Utilities::hasContracts($u)) {
                $contracts[$u] = ['count' => count(array_filter($view("$u/contracts.json", 'contracts'), fn($c): bool => empty($c['is_shadow'])))];
            }
        }
        return ['utilities' => $utilities, 'active' => $active, 'meters' => $meters, 'readings' => $readings,
            'deliveries' => $deliveries, 'contracts' => $contracts, 'today' => date('Y-m-d'),
            'settings' => ['wohnverhaeltnis' => $this->settings->get('wohnverhaeltnis'), 'default_keys' => $this->settings->defaultKeys(),
                'alert_days_since_reading' => $this->settings->get('alert_days_since_reading')]];   // v3.14.0 (Tor) — bis wann „wartet“
    }

    /**
     * Die Grundlagen der Liste „Erste Schritte“ — dieselben Regeln wie deriveSteps() in lib/onboarding-steps.js (Gruppe
     * `basics`), rein auf dem Stand (Form wie loadFacts); tests/fixtures/onboarding-basics.json prüft PHP und JS gegen
     * dieselben Fälle (Lektion 92). Punkte: Arten und Zähler (eine Lieferart ohne Tank zählt beim eigenen Punkt), erster
     * Stand je kumulativer Art, Tank und erste Lieferung je Lieferart, zweiter Stand, Preis oder Vertrag je Art mit
     * Verträgen (ohne Erzeugung; zur Miete Wasser und Fernwärme freiwillig). Freiwillige Punkte zählen nicht.
     * v3.14.0 (Tor) — „wartet“ (`waiting`) zählt wie geschafft: Der zweite Stand wartet, solange jede Art ohne zweiten
     * Stand genau einen hat (kein Zeitraum) und dessen Ablesung noch nicht fällig ist (`today`, `readings.<id>.last`,
     * `settings.alert_days_since_reading`; dieselbe Regel wie „Ablesung fällig“ in „Zu tun“, AgendaService::readingDue).
     * Dann fehlt nur noch Zeit: Die Grundlagen stehen ab dem ersten Tag, ohne Rückfall am Tag danach, bis „Zu tun“ an die
     * Ablesung erinnert (im Browser dieselbe Regel: waitsForTime in lib/onboarding-steps.js).
     * v3.15.0 (#117, E74 F5) — und danach: Stehen die übrigen Grundlagen, zählt der zweite Stand auch nach der
     * Fälligkeit (`settled`); eingerichtet bleibt eingerichtet.
     *
     * @param array<string,mixed> $f
     * @return array{done:int, total:int, complete:bool}
     */
    public static function basicsFrom(array $f): array
    {
        $U = [];
        foreach ((array)($f['utilities'] ?? []) as $u) if (is_array($u) && is_string($u['key'] ?? null)) $U[$u['key']] = $u;
        $act = array_values(array_filter((array)($f['active'] ?? []), fn($k): bool => is_string($k) && isset($U[$k])));
        $meters = fn(string $k): array => (array)($f['meters'][$k] ?? []);
        $isDelivery = fn(string $k): bool => ($U[$k]['reading_kind'] ?? null) === 'delivery';
        $stand = fn(array $m): array => (array)($f['readings'][(string)($m['id'] ?? '')] ?? []);
        $hasN = fn(string $k, int $n): bool => array_filter($meters($k), fn($m): bool => (int)($stand((array)$m)['count'] ?? 0) >= $n
            || !empty($stand((array)$m)['period'])) !== [];
        $settings = (array)($f['settings'] ?? []);
        $rent = ($settings['wohnverhaeltnis'] ?? null) === 'miete';
        $cum = array_values(array_filter($act, fn($k) => !$isDelivery($k)));
        $del = array_values(array_filter($act, $isDelivery));
        $status = [];
        $second = null;   // v3.15.0 (#117) — Stelle des Punkts „zweiter Stand“ in $status
        // Arten und Zähler: keine Art gewählt (leer angefangen) oder nur die Vorgabe ohne Zähler → erst die Wahl
        $unchosen = $act === [] || (in_array('active_utilities', (array)($settings['default_keys'] ?? []), true)
            && array_filter($act, fn($k) => $meters($k) !== []) === []);
        $missing = array_filter($cum, fn($k) => $meters($k) === []);
        $status[] = $unchosen || $missing !== [] ? 'open' : 'done';
        foreach ($cum as $k) $status[] = $hasN($k, 1) ? 'done' : ($meters($k) !== [] ? 'open' : 'blocked');
        foreach ($del as $k) $status[] = $meters($k) !== [] && (int)($f['deliveries'][$k] ?? 0) > 0 ? 'done' : 'open';
        if ($cum !== []) {
            $withMeter = array_values(array_filter($cum, fn($k) => $meters($k) !== []));
            $lack = array_filter($withMeter, fn($k) => !$hasN($k, 2));
            $anyFirst = array_filter($withMeter, fn($k) => $hasN($k, 1)) !== [];
            $today = is_string($f['today'] ?? null) ? $f['today'] : null;
            $alertDays = AgendaService::readingAlertDays($settings['alert_days_since_reading'] ?? null);
            $waits = function (string $k) use ($meters, $stand, $today, $alertDays): bool {
                if ($today === null) return false;
                $one = false;
                foreach ($meters($k) as $m) {
                    $s = $stand((array)$m);
                    $n = (int)($s['count'] ?? 0);
                    if ($n === 0 && empty($s['period'])) continue;
                    if ($n !== 1 || !empty($s['period']) || !is_string($s['last'] ?? null)) return false;
                    if (AgendaService::readingDue($s['last'], $today, $alertDays)[1]) return false;   // „Zu tun“ meldet sie
                    $one = true;
                }
                return $one;
            };
            $second = count($status);
            $status[] = $withMeter !== [] && $lack === [] ? 'done'
                : (!$anyFirst ? 'blocked' : (array_filter($lack, fn($k) => !$waits($k)) === [] ? 'waiting' : 'open'));
        }
        foreach ($cum as $k) {
            if (($U[$k]['has_contracts'] ?? true) === false || ($U[$k]['accounting_kind'] ?? null) === 'generation') continue;
            $status[] = (int)($f['contracts'][$k]['count'] ?? 0) > 0 ? 'done'
                : ($rent && in_array($k, ['wasser', 'fernwaerme'], true) ? 'optional' : ($meters($k) !== [] ? 'open' : 'blocked'));
        }
        // v3.15.0 (#117, E74 F5) — einmal eingerichtet bleibt eingerichtet: Stehen alle übrigen Grundlagen, zählt der zweite
        // Stand als geschafft (`settled`), auch wenn seine Ablesung schon fällig ist. Das Haus fällt so nie mehr auf
        // „Einrichtung n von m“ zurück; an die Ablesung erinnern „Zu tun“ (Ablesung fällig) und die Liste, wo der Punkt
        // offen bleibt (lib/onboarding-steps.js, `settled` am Punkt). Bis v3.14 war er ab dem Tag der Fälligkeit wieder offen.
        if ($second !== null && $status[$second] === 'open'
            && array_filter($status, fn($s, $i) => $i !== $second && !in_array($s, ['done', 'waiting', 'optional'], true), ARRAY_FILTER_USE_BOTH) === []) {
            $status[$second] = 'settled';
        }
        $counted = array_values(array_filter($status, fn($s) => $s !== 'optional'));
        $done = count(array_filter($counted, fn($s) => $s === 'done' || $s === 'waiting' || $s === 'settled'));
        return ['done' => $done, 'total' => count($counted), 'complete' => $done === count($counted)];
    }

    /** v3.14.0 (Onboarding O3, Nachtrag O1) — offene Vorschläge der KI, die ein löschender Weg verwirft. */
    public function attachProposals(callable $pending): void
    {
        $this->proposals = $pending;
    }

    /**
     * Offene Vorschläge der KI verwerfen (alle oder die, auf die `$match` zutrifft): Sie zeigen auf Daten, die es nicht
     * mehr gibt. Das Protokoll der KI und das der Benachrichtigungen bleiben. Scheitert das (Datei gesperrt, nicht
     * beschreibbar), bleibt der Haushalt trotzdem neu: Ein Vorschlag auf einen gelöschten Zähler scheitert beim
     * Übernehmen ohnehin an seiner Prüfung.
     *
     * @param (callable(array<string,mixed>): bool)|null $match
     */
    public function discardProposals(?callable $match = null): int
    {
        if ($this->proposals === null) return 0;
        try {
            return ($this->proposals)()->discardOpen($match);
        } catch (\Throwable) {
            return 0;
        }
    }

    // ── Haushalt einrichten ──────────────────────────────────────────────

    /**
     * POST /api/household/setup — je gewählter Verbrauchsart ohne Zähler genau einen Zähler mit dem übersetzten
     * Standardnamen in der Sprache der Anfrage (I18nService::defaultMeterName), je gewählter Lieferart (Heizöl,
     * Holzpellets) einen Tank, und `active_utilities` = die Wahl in der Reihenfolge der Verbrauchsarten.
     *
     * Idempotent: Eine Art mit Zähler (auch einem abgeschalteten) bleibt, wie sie ist; derselbe Aufruf noch einmal legt
     * nichts an. Ein Tank braucht Größe und Anfangsbestand (`tanks.<art>.capacity`, `.initial`), dieselbe Regel wie
     * der Dialog „Neuer Zähler“ (MeterService::create): Ein Tank ohne Größe hat keinen Füllstand und keine Warnung und
     * gälte im Bestand als Hinweis (DataIssues::TANK_CAPACITY), ein Anfangsbestand als stille 0 wäre eine Annahme, die
     * niemand gemacht hat (Lektion 4). v3.14.0 (O6, E1): Fehlen beide Angaben, entsteht kein Tank (`tank_later`), die
     * Art ist trotzdem eingeschaltet und die Liste „Erste Schritte“ führt zum Tank. Fehlt nur eine, antwortet die App
     * mit 400 `errors.household.tankDetails` und `detail.missing` ({art: [feld, …]}). Alles oder nichts: Erst wird jede
     * Angabe geprüft, dann schreibt ein Stapel alle Zähler und die Verbrauchsarten (JsonStore::batch).
     *
     * v3.14.0 (O6, Ergänzen) — `active_utilities` = die Wahl **und** die eingeschalteten Arten mit Zählern (`kept`):
     * Der Weg fügt nur hinzu, eine Art mit Daten schaltet er nie ab.
     *
     * v3.14.0 — `plug_in: true` (Balkonkraftwerk aus dem Assistenten): der neue Zähler der PV-Erzeugung trägt den Haken
     * „Balkonkraftwerk“; nur mit gewählter PV-Erzeugung (400 `errors.household.plugInNotChosen`), ein vorhandener bleibt.
     *
     * @param array<string,mixed> $in {utilities: list<string>, tanks?: {<art>: {capacity?, initial?}}, plug_in?: bool}
     * @return array{created: list<array<string,mixed>>, existing: list<array{utility:string, meters:int}>, active_utilities: list<string>,
     *               kept: list<string>, tank_later: list<string>}
     */
    public function setup(array $in): array
    {
        $chosen = $this->chosenUtilities($in['utilities'] ?? null);
        $tanks = $in['tanks'] ?? [];
        if ($tanks === null) $tanks = [];
        if (!is_array($tanks) || ($tanks !== [] && array_is_list($tanks))) throw Input::objectExpected('tanks');
        foreach ($tanks as $u => $tank) {
            if (!is_string($u) || !in_array($u, $chosen, true) || !Utilities::isDelivery($u)) {
                throw new LocalizedException('errors.household.tankNotChosen', ['utility' => (string)$u], 'setup tank utility');
            }
            if (!is_array($tank) || ($tank !== [] && array_is_list($tank))) throw Input::objectExpected("tanks.$u");
        }
        // v3.14.0 — Balkonkraftwerk: `plug_in` setzt am neuen Zähler der PV-Erzeugung den Haken „Balkonkraftwerk
        // (Steckersolargerät, ohne Einspeisezähler)“, dasselbe Feld wie der Dialog „Neuer Zähler“ (MeterService). Nur mit
        // gewählter PV-Erzeugung (sonst 400 statt still nichts); ein vorhandener Zähler bleibt, wie er ist.
        $plugIn = Input::flag($in['plug_in'] ?? false, 'plug_in');
        if ($plugIn && !in_array('pv_erzeugung', $chosen, true)) {
            throw new LocalizedException('errors.household.plugInNotChosen', ['utility' => $this->i18n->utilityLabel('pv_erzeugung')], 'setup plug_in without pv_erzeugung');
        }

        // v3.14.0 (O6, Ergänzen) — eine eingeschaltete Art mit Zählern bleibt eingeschaltet, auch wenn die Antworten sie
        // nicht nennen: „Neu einrichten“ in einem eingerichteten Haus fügt nur hinzu und schaltet nichts mit Daten ab.
        // Hier statt nur im Dialog, damit kein Aufruf es still tut (die Antwort nennt die Arten unter `kept`).
        $kept = array_values(array_filter($this->settings->activeUtilities(),
            fn(string $u): bool => !in_array($u, $chosen, true) && $this->storedMeters($u) !== []));
        $active = array_values(array_filter(Utilities::keys(), fn(string $k): bool => in_array($k, $chosen, true) || in_array($k, $kept, true)));

        $todo = [];
        $existing = [];
        $missing = [];
        $above = [];
        $later = [];
        $today = date('Y-m-d');   // v3.14.0 (Tor) — Tag des Servers: Grenze des früheren Bestands, Tag des Peilstands
        foreach ($chosen as $u) {
            $count = count($this->storedMeters($u));
            if ($count > 0) {
                $existing[] = ['utility' => $u, 'meters' => $count];
                continue;
            }
            $input = ['name' => $this->i18n->defaultMeterName($u)];
            if (Utilities::isDelivery($u)) {
                $t = (array)($tanks[$u] ?? []);
                // v3.14.0 (O6, E1) — Größe und Bestand sind im Assistenten freiwillig: ohne beide entsteht kein Tank, die
                // Art ist eingeschaltet, und die Liste „Erste Schritte“ führt zum Tank (Punkt „Tank und erste Lieferung“).
                // Ein Tank ohne Größe hätte keinen Füllstand (DataIssues::TANK_CAPACITY), ohne Bestand rechnete das
                // Tankmodell mit einer stillen 0 (Lektion 4); beides wäre ein Tank, der nur halb stimmt.
                $blank = fn(mixed $v): bool => $v === null || (is_string($v) && trim($v) === '');
                $early = is_array($t['earlier'] ?? null) ? (array)$t['earlier'] : [];
                if ($blank($t['capacity'] ?? null) && $blank($t['initial'] ?? null)) {
                    // v3.14.0 (Tor) — ein früherer Bestand gehört zum Tank: mit ihm ist er nicht „für später“, es fehlen
                    // Größe und heutiger Bestand
                    if (!$blank($early['date'] ?? null) || !$blank($early['stock'] ?? null)) {
                        $missing[$u] = ['capacity', 'initial'];
                        continue;
                    }
                    $later[] = $u;
                    continue;
                }
                $cap = Input::decimal($t['capacity'] ?? null);
                $init = Input::decimal($t['initial'] ?? null);
                $lack = [];
                if ($cap === null || $cap <= 0) $lack[] = 'capacity';
                if ($init === null || $init < 0) $lack[] = 'initial';
                if ($lack !== []) {
                    $missing[$u] = $lack;
                    continue;
                }
                // v3.14.0 — mehr Bestand als Tank (vertauschte Felder): dieselbe Regel wie der Zähler (MeterService)
                if (MeterService::stockAboveCapacity($init, $cap)) {
                    $above[] = $u;
                    continue;
                }
                // v3.14.0 (Tor) — Bestand an einem früheren Tag (über die vorhandenen Felder): Start des Tanks an diesem Tag
                // mit diesem Anfangsbestand, der heutige Bestand als Peilstand von heute; Lieferungen dazwischen zählen
                $earlier = self::earlierOf($t['earlier'] ?? null, $cap, $today, $u, $this->i18n->utilityLabel($u));
                if ($earlier !== null) {
                    $input += ['installed_on' => $earlier['date'], 'tank_levels' => [['date' => $today, 'level' => $init]]];
                    $init = $earlier['stock'];
                }
                $input += ['capacity' => $cap, 'initial_stock' => $init];
            }
            if ($plugIn && $u === 'pv_erzeugung') $input['plug_in'] = true;
            $todo[$u] = $input;
        }
        if ($missing !== []) {
            throw new HttpStatusException(400, 'errors.household.tankDetails', [
                'labels' => implode(', ', array_map(fn(string $u): string => $this->i18n->utilityLabel($u), array_keys($missing))),
            ], [], 'setup tank details missing', ['missing' => $missing]);
        }
        // v3.14.0 — 400 mit den Arten unter `detail.above_capacity`; der Assistent zeigt den Satz am Feld „Bestand“
        if ($above !== []) {
            throw new HttpStatusException(400, 'errors.household.tankAboveCapacity', [
                'labels' => implode(', ', array_map(fn(string $u): string => $this->i18n->utilityLabel($u), $above)),
            ], [], 'setup tank stock above capacity', ['above_capacity' => $above]);
        }

        // v3.14.0 — „Neu einrichten“ in einem eingerichteten Haus nimmt eine neue Art dazu: Das Haus bleibt „Eingerichtet“
        // (READY_KEY), die neue Art steht unter „Zu tun“ und in der Liste
        $adds = $todo !== [] || $later !== [];
        $keepReady = $adds && $this->state()['state'] === 'ready';
        // alles oder nichts: scheitert ein Zähler an einer Regel von MeterService::create, schreibt der Stapel nichts
        $created = $this->store->batch(function () use ($todo, $active, $keepReady): array {
            $out = [];
            foreach ($todo as $u => $input) $out[] = ['utility' => $u] + $this->meters->create($u, $input);
            $this->settings->set(['active_utilities' => $active]);
            if ($keepReady) {
                $raw = $this->store->read('settings.json', []);
                if (is_array($raw) && !self::readyKept($raw[self::READY_KEY] ?? null)) {
                    $raw[self::READY_KEY] = ['at' => date('c')];
                    $this->store->write('settings.json', $raw);
                }
            }
            return $out;
        });
        return ['created' => $created, 'existing' => $existing, 'active_utilities' => $active, 'kept' => $kept, 'tank_later' => $later];
    }

    /**
     * v3.14.0 (Tor) — „Bestand an einem früheren Tag“ eines Tanks aus dem Assistenten (`tanks.<art>.earlier {date, stock}`),
     * geprüft; null ohne Angabe (fehlt oder beide leer). setup() legt den Tank damit über die vorhandenen Felder an: Start
     * (Einbau) an diesem Tag, Anfangsbestand = dieser Bestand, der heutige Bestand als Peilstand von heute. Lieferungen
     * zwischen beiden Tagen zählen dann als Lieferung (DeliveryConsumptionService::tankSeries), und es gibt am ersten Tag
     * einen Verbrauch. Der Dialog „Neuer Zähler“ speichert dasselbe (views/meters.js, lib/tank.js earlierTank).
     *
     * Prüfungen: beide Angaben (422 `errors.household.earlierIncomplete`); der Tag lesbar und ab 1900 wie jedes Datum (400
     * `errors.common.dateInvalid` / `dateOutOfRange`, wie bei Ständen) und vor heute (422
     * `errors.household.earlierNotBeforeToday`); der Bestand ab 0 und nicht über der Tankgröße (2 % Ablesegenauigkeit wie
     * beim Anfangsbestand, MeterService::stockAboveCapacity; 422 `errors.household.earlierAboveCapacity`). `detail.earlier`
     * nennt je Art das Feld für den Assistenten: `earlierDate`, `earlierStock`, `earlier_not_before`, `earlier_above`.
     *
     * @return array{date:string, stock:float}|null
     */
    public static function earlierOf(mixed $raw, float $capacity, string $today, string $utility, string $label): ?array
    {
        if ($raw === null) return null;
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw))) throw Input::objectExpected("tanks.$utility.earlier");
        $blank = fn(mixed $v): bool => $v === null || (is_string($v) && trim($v) === '');
        $date = $raw['date'] ?? null;
        if ($blank($date) && $blank($raw['stock'] ?? null)) return null;
        $fail = fn(string $key, string $field): HttpStatusException => new HttpStatusException(422, $key, ['label' => $label, 'today' => $today],
            [], "setup tank earlier: $field", ['earlier' => [$utility => $field]]);
        if ($blank($date)) throw $fail('errors.household.earlierIncomplete', 'earlierDate');
        $stock = Input::decimal($raw['stock'] ?? null);
        if ($stock === null || $stock < 0) throw $fail('errors.household.earlierIncomplete', 'earlierStock');
        if (!is_string($date) || !Dates::isIsoDate(trim($date))) {
            throw new LocalizedException('errors.common.dateInvalid', ['date' => is_scalar($date) ? (string)$date : gettype($date)], 'setup tank earlier date');
        }
        $date = trim($date);
        Input::assertDateInRange($date, "tanks.$utility.earlier.date");
        if ($date >= $today) throw $fail('errors.household.earlierNotBeforeToday', 'earlier_not_before');
        if (MeterService::stockAboveCapacity($stock, $capacity)) throw $fail('errors.household.earlierAboveCapacity', 'earlier_above');
        return ['date' => $date, 'stock' => $stock];
    }

    /** @return list<string> die gewählten Arten in der Reihenfolge der SSOT (Config\Utilities) */
    private function chosenUtilities(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw) || $raw === []) {
            throw new LocalizedException('errors.household.utilitiesRequired', [], 'setup utilities');
        }
        foreach ($raw as $u) {
            if (!is_string($u) || !Utilities::exists($u)) {
                throw new LocalizedException('errors.common.unknownUtility', ['utility' => is_scalar($u) ? (string)$u : gettype($u)], 'setup utility');
            }
        }
        return array_values(array_filter(Utilities::keys(), fn(string $k): bool => in_array($k, $raw, true)));
    }

    /** @return list<array<string,mixed>> Zähler einer Art, wie sie in der Datei stehen (auch die, die die Rechnung auslässt) */
    private function storedMeters(string $utility): array
    {
        $m = $this->store->read("$utility/meters.json", []);
        return is_array($m) ? array_values(array_filter($m, 'is_array')) : [];
    }

    // ── Neu anfangen ─────────────────────────────────────────────────────

    /** Das Wort, das „Neu anfangen“ in der Sprache der Anfrage bestätigt. */
    public function confirmWord(): string
    {
        return $this->i18n->t(self::CONFIRM_KEY);
    }

    /**
     * POST /api/household/reset — erst die Art (400 `errors.household.modeInvalid`), dann die Bestätigung: das Wort
     * der Sprache der Anfrage, ohne Leerraum am Rand und gleich in Groß- und Kleinschreibung (422
     * `errors.household.confirmWrong`, `detail.word`), dann der Snapshot (Anlass `reset`; ohne ihn 409
     * `errors.household.snapshotFailed`, nichts geändert), dann in einem Stapel die Töpfe.
     *
     * @return array{mode:string, snapshot:string, setup_pending:bool}
     */
    public function reset(mixed $mode, mixed $confirm): array
    {
        if (!is_string($mode) || !in_array($mode, self::MODES, true)) {
            throw new LocalizedException('errors.household.modeInvalid', ['mode' => is_scalar($mode) ? (string)$mode : gettype($mode)], 'reset mode');
        }
        // v3.14.0 — „Werte löschen“ nicht im Beispielhaushalt: Das Haus bliebe ein Beispiel (die Markierung gehört zu den
        // Einstellungen, die der Weg behält), und danach erfasste eigene Stände gingen beim „Verlassen → Zum Stand davor“
        // verloren. Der Weg zum eigenen Haus ist „Verlassen“ (DemoService::leave); „Ganz leer“ geht weiter.
        if ($mode === 'keep_structure') {
            $raw = $this->store->read('settings.json', []);
            if (is_array($raw) && DemoService::markerOf($raw[DemoService::MARKER] ?? null) !== null) {
                throw new HttpStatusException(409, 'errors.household.sampleKeep', [], [], 'keep_structure while a sample is loaded', ['alternative' => 'leave']);
            }
        }
        $word = $this->confirmWord();
        if (!is_string($confirm) || mb_strtoupper(trim($confirm)) !== mb_strtoupper(trim($word))) {
            throw new HttpStatusException(422, 'errors.household.confirmWrong', ['word' => $word], [], 'reset confirm word', ['word' => $word]);
        }
        // v3.15.0 (B-50) — „Ganz leer“ im Beispielhaushalt: das eigene Haus darunter bleibt dauerhaft (wie beim Verlassen)
        $before = $mode === 'empty' ? $this->store->read('settings.json', []) : null;
        $snapshot = $this->snapshot(self::RESET_PREFIX);
        $mode === 'empty' ? $this->resetEmpty() : $this->resetKeepStructure();
        if (is_array($before)) $this->backups->keepOwnHouse($before);
        return ['mode' => $mode, 'snapshot' => $snapshot, 'setup_pending' => $mode === 'empty'];
    }

    /**
     * „Ganz leer“ ohne Bestätigungswort: der gemeinsame Weg mit „Beispielhaushalt verlassen → leer“ (DemoService::leave,
     * dort schützt die Markierung des Beispielhaushalts). Legt den Snapshot an und gibt seinen Namen zurück.
     * v3.14.0 — `$keepFrom`: Einstellungen, aus denen KEEP_SETTINGS kommen (beim Verlassen die eigenen aus dem Stand
     * davor, DemoService::ownSettings); ohne sie die jetzigen.
     *
     * @param array<string,mixed>|null $keepFrom
     */
    public function emptyHousehold(?array $keepFrom = null): string
    {
        $snapshot = $this->snapshot(self::RESET_PREFIX);
        $this->resetEmpty($keepFrom);
        return $snapshot;
    }

    /** Snapshot vor einem löschenden Weg; ohne ihn ändert die App nichts (409). */
    private function snapshot(string $prefix): string
    {
        try {
            return $this->backups->saveSnapshot($prefix);
        } catch (\Throwable $e) {
            throw new HttpStatusException(409, 'errors.household.snapshotFailed', [], [], 'snapshot before ' . $prefix . ' failed: ' . $e->getMessage());
        }
    }

    /**
     * Jeder Topf aus BackupService leer, wie nach dem Erststart: Die Einstellungen beginnen mit dem Profil des Landes
     * (Countries::settingsFor, nur Abweichungen von der Vorgabe wie beim Erststart), darüber die gespeicherten Werte aus
     * KEEP_SETTINGS; `setup_pending: true` startet den Einrichtungsassistenten. Personen mit Zugang bleiben (die
     * Nummern laufen weiter, `last_no`), Personen ohne Zugang gehören zum Haushalt. Die Viertelstundenreihen gehen samt
     * Dateien; die Dateien der Belege räumt das Aufräumen wie jeden Beleg ohne Eintrag nach 24 Stunden
     * (AttachmentService::sweep). Der Zwischenstand des Wetterabgleichs zum alten Standort geht, damit der nächste
     * Abgleich neu beginnt. Nicht angefasst: auth.json (Zugänge, Schlüssel, Token), die Kennung der Installation,
     * Geheimnisse, Snapshots, Protokolle, das Klimanormal (gilt je Ort, ClimateNormalService::isStale).
     *
     * @param array<string,mixed>|null $keepFrom  v3.14.0 — woher KEEP_SETTINGS kommen (emptyHousehold); sonst die jetzigen
     */
    private function resetEmpty(?array $keepFrom = null): void
    {
        $settings = $keepFrom ?? $this->store->read('settings.json', []);
        if (!is_array($settings)) $settings = [];
        $country = is_string($settings['country'] ?? null) && Countries::exists($settings['country']) ? $settings['country'] : Countries::DEFAULT;
        $next = [];
        foreach (Countries::settingsFor($country) as $k => $v) if (!SettingsService::isDefault($k, $v)) $next[$k] = $v;
        foreach (self::KEEP_SETTINGS as $k) if (array_key_exists($k, $settings)) $next[$k] = $settings[$k];
        $next['setup_pending'] = true;
        $people = $this->peopleWithAccounts();
        $this->store->batch(function () use ($next, $people): void {
            foreach (BackupService::TOP_POTS as $key => $file) {
                $this->store->write($file, match ($key) {
                    'settings'  => $next,
                    'people'    => $people,
                    'intervals' => ['series' => [], 'samples' => (object)[]],
                    default     => [],
                });
            }
            foreach (Utilities::keys() as $u) {
                foreach (BackupService::UTILITY_POTS as $pot) $this->store->write("$u/$pot.json", []);
            }
        });
        $this->dropIntervalFilesWithoutEntry();
        if ($this->store->exists(TemperatureService::META_FILE)) $this->store->delete(TemperatureService::META_FILE);
        // v3.15.0 (#112) — die Ablage des Klimanormals von vor einem Beispiel geht mit der Markierung (das Normal selbst
        // bleibt wie bisher; „Leer anfangen“ hat sie vorher gelesen, DemoService::leave)
        if ($this->store->exists(DemoService::CLIMATE_BEFORE)) $this->store->delete(DemoService::CLIMATE_BEFORE);
        // v3.14.0 (Onboarding O3, Nachtrag O1) — nach dem Stapel: offene Vorschläge der KI zeigen auf den alten Haushalt
        $this->discardProposals();
    }

    /** @return array{last_no:int, people:list<array<string,mixed>>} Verzeichnis nur mit den Personen, die einen Zugang haben */
    private function peopleWithAccounts(): array
    {
        $reg = $this->store->read(PeopleService::FILE, []);
        $last = is_array($reg) && is_int($reg['last_no'] ?? null) ? $reg['last_no'] : 0;
        $ids = [];
        foreach ($this->accounts === null ? [] : ($this->accounts)() as $a) if (is_array($a) && is_string($a['id'] ?? null)) $ids[$a['id']] = true;
        $keep = [];
        foreach (is_array($reg) && is_array($reg['people'] ?? null) ? $reg['people'] : [] as $person) {
            if (is_array($person) && is_string($person['id'] ?? null) && isset($ids[$person['id']])) $keep[] = $person;
        }
        return ['last_no' => $last, 'people' => $keep];
    }

    /**
     * Stammdaten bleiben, Werte gehen (STRUCTURE_TOP, STRUCTURE_UTILITY). v3.14.0 — der Merker READY_KEY geht mit den
     * Werten: Danach beginnt die Einrichtung der Werte neu („Einrichtung n von m“).
     * v3.15.0 (#117) — offene Vorschläge der KI gehen auch hier: Sie sind Werte zum alten Stand (eine Ablesung, eine
     * Rechnung) und schrieben beim Übernehmen in den geleerten Zähler. Bis v3.14 blieben sie gültig.
     */
    private function resetKeepStructure(): void
    {
        $this->store->batch(function (): void {
            $raw = $this->store->read('settings.json', []);
            if (is_array($raw) && array_key_exists(self::READY_KEY, $raw)) {
                unset($raw[self::READY_KEY]);
                $this->store->write('settings.json', $raw);
            }
            foreach (BackupService::TOP_POTS as $key => $file) {
                $how = self::STRUCTURE_TOP[$key] ?? 'keep';
                if ($how === 'clear') $this->store->write($file, []);
                if ($how !== 'values') continue;
                if ($key === 'intervals') $this->dropEnergySeries(fn(array $s): bool => true, fn(string $k): bool => true);
                if ($key === 'attachments') $this->unlinkAttachments(fn(array $ref): bool => in_array((string)($ref['type'] ?? ''), self::VALUE_REFS, true));
            }
            foreach (Utilities::keys() as $u) {
                foreach (BackupService::UTILITY_POTS as $pot) {
                    $how = self::STRUCTURE_UTILITY[$pot] ?? 'keep';
                    if ($how === 'clear') $this->store->write("$u/$pot.json", []);
                    if ($how !== 'values' || $pot !== 'meters') continue;
                    $meters = $this->storedMeters($u);
                    $changed = false;
                    foreach ($meters as $i => $m) {
                        if (!array_key_exists('tank_levels', $m)) continue;
                        unset($meters[$i]['tank_levels']);
                        $changed = true;
                    }
                    if ($changed) $this->store->write("$u/meters.json", array_values($meters));
                }
            }
        });
        $this->dropIntervalFilesWithoutEntry();
        // v3.15.0 (#117) — nach dem Stapel, wie bei „Ganz leer“ (resetEmpty)
        $this->discardProposals();
    }

    // ── Zähler samt Daten löschen ───────────────────────────────────────

    /**
     * GET /api/utility/{u}/meters/{id}/dependents — was am Zähler hängt, als Anzahl je Art: Ablesungen, Lieferungen,
     * Verträge, Zeiträume, Rechnungen, Unterzähler, dazu Viertelstundenreihen, Ladevorgänge (Strom) und Auszahlungen der
     * Einspeisung. `blocked`: ob `DELETE …/meters/{id}` ohne `with_data` abgewiesen würde (BLOCKING);
     * `deletable_with_data`: ob es mit `with_data=1` geht (nicht bei Unterzählern). `total`: alles, was mitginge.
     *
     * @return array{utility:string, meter_id:string, counts:array<string,int>, total:int, blocked:bool, deletable_with_data:bool}
     */
    public function dependents(string $utility, string $meterId): array
    {
        $this->assertMeter($utility, $meterId);
        $own = fn(array $r): bool => ($r['meter_id'] ?? null) === $meterId;
        $count = fn(string $file, callable $match): int => count(array_filter($this->rows($file), $match));
        $counts = [
            'readings'        => $count("$utility/readings.json", $own),
            'deliveries'      => $count("$utility/deliveries.json", $own),
            'contracts'       => $count("$utility/contracts.json", $own),
            'periods'         => $count("$utility/periods.json", $own),
            'bills'           => $count("$utility/bills.json", $own),
            'sub_meters'      => $count("$utility/meters.json", fn(array $m): bool => ($m['parent_meter_id'] ?? null) === $meterId),
            'interval_series' => count($this->energySeriesOf($utility, $meterId)),
            'ev_sessions'     => $utility === 'strom' ? $count('ev_sessions.json', $own) : 0,
            'feed_in_payouts' => $utility === FeedInPayoutService::UTILITY ? $count(FeedInPayoutService::FILE, $own) : 0,
        ];
        return ['utility' => $utility, 'meter_id' => $meterId, 'counts' => $counts,
            'total' => array_sum($counts) - $counts['sub_meters'],
            'blocked' => array_sum(array_intersect_key($counts, array_flip(self::BLOCKING))) > 0,
            'deletable_with_data' => $counts['sub_meters'] === 0,
            // v3.14.0 — Verweise anderer Datensätze (Vertrag, Gruppe, Wärmepumpe, Kaskade, Mietverhältnis): Sie gehen mit dem
            // Zähler, auf beiden Wegen (MeterService::references); der Dialog nennt jede Stelle mit ihrer Folge
            'references' => $this->meters->references($utility, $meterId)];
    }

    /**
     * DELETE /api/utility/{u}/meters/{id}?with_data=1 — der Zähler samt allem, was an ihm hängt (dependents()). Ein
     * Elternzähler mit Unterzählern bleibt gesperrt (400 `errors.meter.isParent`, dieselbe Meldung wie ohne
     * `with_data`): Die Unterzähler verlören ihren Bezug, und ihr Verbrauch zählte danach doppelt. Vorher ein Snapshot
     * (Anlass `delete`; ohne ihn 409, nichts gelöscht). Belege an gelöschten Ablesungen, Zeiträumen, Rechnungen und
     * Verträgen verlieren ihren Verweis und bleiben unter „Dokumente“; nur Fotos von Ablesungen und Zeiträumen gehen
     * nach 24 h (unlinkAttachments). Termine am Zähler bleiben, wie beim Löschen ohne Daten.
     *
     * @return array{deleted:true, snapshot:string, removed:array<string,int>}
     */
    public function deleteMeter(string $utility, string $meterId): array
    {
        $deps = $this->dependents($utility, $meterId);
        if ($deps['counts']['sub_meters'] > 0) throw new \InvalidArgumentException($this->i18n->t('errors.meter.isParent'));
        $snapshot = $this->snapshot(self::DELETE_PREFIX);
        $own = fn(array $r): bool => ($r['meter_id'] ?? null) === $meterId;
        $this->store->batch(function () use ($utility, $meterId, $own): void {
            $gone = [];
            foreach (['readings' => 'reading', 'deliveries' => null, 'contracts' => 'contract', 'periods' => 'period', 'bills' => 'bill'] as $pot => $ref) {
                $rows = $this->rows("$utility/$pot.json");
                $drop = array_filter($rows, $own);
                if ($drop === []) continue;
                $this->store->write("$utility/$pot.json", array_values(array_filter($rows, fn(array $r): bool => !$own($r))));
                if ($ref !== null) foreach ($drop as $r) $gone[$ref][(string)($r['id'] ?? '')] = true;
            }
            if ($utility === 'strom') $this->dropRows('ev_sessions.json', $own);
            if ($utility === FeedInPayoutService::UTILITY) $this->dropRows(FeedInPayoutService::FILE, $own);
            $this->dropEnergySeries(fn(array $x): bool => ($x['utility'] ?? null) === $utility && ($x['meter_id'] ?? null) === $meterId,
                fn(string $k): bool => $k === "$utility/$meterId");
            $this->unlinkAttachments(fn(array $ref): bool => isset($gone[(string)($ref['type'] ?? '')][(string)($ref['id'] ?? '')])
                && (string)($ref['utility'] ?? $utility) === $utility);
            // zuletzt der Zähler selbst, über den gewohnten Weg (seine Prüfungen sehen die schon geleerten Töpfe)
            $this->meters->delete($utility, $meterId);
        });
        $this->dropIntervalFilesWithoutEntry();
        // v3.14.0 (Onboarding O3, Nachtrag O1) — offene Vorschläge der KI, die auf diesen Zähler zeigen
        $this->discardProposals(fn(array $payload): bool => Mcp\PendingChanges::pointsToMeter($payload, $utility, $meterId));
        return ['deleted' => true, 'snapshot' => $snapshot, 'removed' => array_diff_key($deps['counts'], ['sub_meters' => 0])];
    }

    /** Unbekannte Art: 400 wie bei den anderen Zählerwegen; unbekannter Zähler (auch einer, den die Rechnung auslässt): 404. */
    private function assertMeter(string $utility, string $meterId): void
    {
        $this->meters->list($utility);
        foreach ($this->storedMeters($utility) as $m) if (($m['id'] ?? null) === $meterId) return;
        throw new NotFoundException($this->i18n->t('errors.meter.notFound'));
    }

    // ── Hilfen ───────────────────────────────────────────────────────────

    /** @return list<array<string,mixed>> Einträge einer Liste, wie sie in der Datei stehen */
    private function rows(string $file): array
    {
        $rows = $this->store->read($file, []);
        return is_array($rows) && array_is_list($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    private function dropRows(string $file, callable $match): void
    {
        $rows = $this->rows($file);
        $keep = array_values(array_filter($rows, fn(array $r): bool => !$match($r)));
        if (count($keep) !== count($rows)) $this->store->write($file, $keep);
    }

    /** @return list<array<string,mixed>> Reihen (Verbrauch je Viertelstunde) eines Zählers laut Index */
    private function energySeriesOf(string $utility, string $meterId): array
    {
        $idx = $this->store->read(IntervalService::INDEX, []);
        return array_values(array_filter(is_array($idx) && is_array($idx['series'] ?? null) ? $idx['series'] : [], fn($x): bool => is_array($x)
            && ($x['kind'] ?? null) === 'energy' && ($x['utility'] ?? null) === $utility && ($x['meter_id'] ?? null) === $meterId));
    }

    /**
     * Reihen der Zähler (`kind: energy`) aus dem Index nehmen, auf die `$series` zutrifft, und die Stützwerte
     * (`samples`, Schlüssel `<art>/<zähler>`), auf die `$sample` zutrifft. Börsenpreise je Viertelstunde bleiben. Die
     * Dateien löscht dropIntervalFilesWithoutEntry() nach dem Stapel (Löschen puffert der Stapel nicht).
     */
    private function dropEnergySeries(callable $series, callable $sample): void
    {
        if (!$this->store->exists(IntervalService::INDEX)) return;
        $idx = $this->store->read(IntervalService::INDEX, []);
        if (!is_array($idx)) return;
        $list = is_array($idx['series'] ?? null) ? $idx['series'] : [];
        $samples = is_array($idx['samples'] ?? null) ? $idx['samples'] : [];
        $keep = array_values(array_filter($list, fn($s): bool => !is_array($s) || ($s['kind'] ?? null) !== 'energy' || !$series($s)));
        $keepSamples = array_filter($samples, fn($k): bool => !$sample((string)$k), ARRAY_FILTER_USE_KEY);
        if (count($keep) === count($list) && count($keepSamples) === count($samples)) return;
        $this->store->write(IntervalService::INDEX, ['series' => $keep, 'samples' => $keepSamples === [] ? (object)[] : $keepSamples] + $idx);
    }

    /** Dateien unter intervals/ ohne Eintrag im Index löschen (wie nach einem Backup-Import, BackupService::import). */
    private function dropIntervalFilesWithoutEntry(): void
    {
        $idx = $this->store->read(IntervalService::INDEX, []);
        $known = [];
        foreach (is_array($idx) && is_array($idx['series'] ?? null) ? $idx['series'] : [] as $s) if (is_array($s)) $known[(string)($s['id'] ?? '')] = true;
        foreach ($this->store->glob(IntervalService::DIR . '/*.json') as $base) {
            if (!isset($known[substr($base, 0, -5)])) $this->store->delete(IntervalService::DIR . '/' . $base);
        }
    }

    /** Belege lösen, deren Verweis `$match` trifft (wie AttachmentService::unlinkRef). */
    private function unlinkAttachments(callable $match): void
    {
        $all = $this->store->read(AttachmentService::INDEX, []);
        if (!is_array($all)) return;
        $changed = false;
        foreach ($all as $i => $a) {
            if (!is_array($a) || !is_array($a['ref'] ?? null) || !$match($a['ref'])) continue;
            $all[$i]['ref'] = null;
            $all[$i]['unlinked_at'] = date('c');
            // v3.15.0 (#124) — Unterlagen (PDF) bleiben unter „Dokumente“ ohne Bezug; Fotos von Ständen gehen mit den Werten
            // (nach 24 h, die Sicherung davor hat sie). v3.15.1 (#143) — auch ein Foto ist eine Unterlage, wenn es an einer
            // Rechnung oder einem Vertrag hing: Nur Fotos von Ablesungen und Zeiträumen gehen
            $from = (string)($a['ref']['type'] ?? '');
            if (($a['mime'] ?? '') === 'application/pdf' || !in_array($from, ['reading', 'period'], true)) $all[$i]['unlinked_from'] = $from;
            $changed = true;
        }
        if ($changed) $this->store->write(AttachmentService::INDEX, array_values($all));
    }
}
