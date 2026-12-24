<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\BackupService;
use Energietracker\Services\DemoService;
use Energietracker\Services\HouseholdService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Onboarding O6, D22) — householdState: eine Regel für den Zustand des Hauses (HouseholdService::state),
 * je Zustand ein Test, dazu der Vorrang und die Grundlagen gegen dieselben Fälle wie die Liste „Erste Schritte“
 * (tests/fixtures/onboarding-basics.json, JS-Seite in tests/onboarding.test.mjs).
 */
#[CoversClass(HouseholdService::class)]
final class HouseholdStateTest extends ServiceTestCase
{
    private HouseholdService $household;
    /** @var list<array<string,mixed>> */
    private array $accounts = [];
    private bool $haToken = false;

    protected function setUp(): void
    {
        parent::setUp();
        // ein leeres Haus wie nach dem Erststart (die Service-Tests säen sonst je Art einen Zähler)
        foreach (Utilities::keys() as $u) $this->store->write("$u/meters.json", []);
        $this->settings->set(['setup_pending' => true]);
        $backups = new BackupService($this->store, $this->i18n);
        $demo = new DemoService($this->store, $backups, $this->i18n);
        $demo->attachAccounts(fn(): array => $this->accounts);
        $this->household = new HouseholdService($this->store, $backups, $this->meters, $this->settings, $this->i18n);
        $this->household->attachAccounts(fn(): array => $this->accounts);
        $this->household->attachStateSources(fn(): bool => $demo->isEmpty(), fn(): array => ['enabled' => $this->haToken]);
    }

    /** @param array<string,mixed> $patch roh in settings.json (wie ein Backup oder O6b es schreibt) */
    private function rawSettings(array $patch): void
    {
        $s = $this->store->read('settings.json', []);
        $this->store->write('settings.json', array_merge(is_array($s) ? $s : [], $patch));
    }

    public function testTheBasicsCountLikeTheListOnTheSharedFixture(): void
    {
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/onboarding-basics.json'), true);
        self::assertGreaterThanOrEqual(8, count($fx['cases']));
        foreach ($fx['cases'] as $c) {
            $got = HouseholdService::basicsFrom(['utilities' => $fx['utilities']] + $c);
            self::assertSame($c['expect'], $got, $c['name']);
        }
    }

    /**
     * v3.14.0 — ein einziger Stand in der Zukunft (etwa aus einer Sicherung wie gesichert): „Zu tun“ meldet die Ablesung erst,
     * wenn mehr als `alert_days_since_reading` Tage seit diesem Tag vergangen sind; die Liste „Erste Schritte“ wartet bis zu
     * genau diesem Tag (lib/onboarding-steps.js readingDueOn, tests/onboarding.test.mjs mit demselben Fall der Fixture).
     * Bewusst so: Beide Seiten sagen dasselbe, und ein Stand in der Zukunft ist eine Angabe der Person, keine, die die App
     * still umdeutet.
     */
    public function testAFutureReadingWaitsLikeToDo(): void
    {
        self::assertSame([false, false], [\Energietracker\Services\AgendaService::readingDue('2026-12-20', '2026-12-03', 45)[1],
            \Energietracker\Services\AgendaService::readingDue('2026-12-20', '2027-02-03', 45)[1]], 'bis Stand + 45 nicht fällig');
        self::assertTrue(\Energietracker\Services\AgendaService::readingDue('2026-12-20', '2027-02-04', 45)[1], 'ab Stand + 46 fällig');
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/onboarding-basics.json'), true);
        $future = array_values(array_filter($fx['cases'], fn(array $c): bool => ($c['today'] ?? '9999') < (string)($c['readings']['s1']['last'] ?? '')));
        self::assertCount(1, $future, 'gemeinsamer Fall mit einem Stand in der Zukunft');
        self::assertTrue(HouseholdService::basicsFrom(['utilities' => $fx['utilities']] + $future[0])['complete'], 'Grundlagen fertig: der zweite Stand wartet');
    }

    public function testANewHouseIsNewUntilSomethingIsThere(): void
    {
        $s = $this->household->state();
        self::assertSame('new', $s['state']);
        self::assertSame([], $s['set_up']);
        self::assertSame([], $s['connections']);
    }

    public function testFinishedOrSkippedAssistantMakesItSetUp(): void
    {
        $this->settings->set(['setup_pending' => false, 'active_utilities' => ['strom']]);
        $s = $this->household->state();
        self::assertSame('setup', $s['state'], 'eingerichtet, Grundlagen offen');
        self::assertSame(['wizard'], $s['set_up']);
        self::assertSame(['done' => 0, 'total' => 4], ['done' => $s['basics_done'], 'total' => $s['basics_total']]);
    }

    public function testDataWithoutTheAssistantMakesItSetUp(): void
    {
        $this->meters->create('strom', ['name' => 'Haus']);
        self::assertSame(['data'], $this->household->state()['set_up'], 'ein Zähler ist Daten (DemoService::isEmpty)');
        self::assertSame('setup', $this->household->state()['state']);
    }

    /**
     * v3.14.0 — Zugänge machen ein leeres Haus nicht „eingerichtet“: In der App für Home Assistant (Anmeldung über den
     * Proxy) entsteht ein Zugang schon, wenn eine zweite Person die App öffnet, und „Ganz leer“ behält die Zugänge. `set_up`
     * nennt sie weiter (die Liste „Erste Schritte“ hakt damit „Personen“ ab), der Zustand bleibt `new`, bis der Assistent
     * fertig ist oder Werte da sind.
     */
    public function testASecondAccountDoesNotMakeAnEmptyHouseSetUp(): void
    {
        $this->accounts = [['id' => 'u_1', 'name' => 'Erste', 'role' => 'admin']];
        self::assertSame(['new', []], [$this->household->state()['state'], $this->household->state()['set_up']],
            'der erste Zugang entsteht mit der ersten Anmeldung (zählt auch in `set_up` nicht)');
        $this->accounts[] = ['id' => 'u_2', 'name' => 'Zweite', 'role' => 'member'];
        $s = $this->household->state();
        self::assertSame(['accounts'], $s['set_up']);
        self::assertSame('new', $s['state'], 'eine zweite Person richtet nichts ein');
        // mit fertigem Assistenten oder Werten ist es eingerichtet, wie ohne zweite Person
        $this->settings->set(['setup_pending' => false]);
        self::assertSame('setup', $this->household->state()['state']);
    }

    /** v3.14.0 — ebenso eine Verbindung: „Ganz leer“ behält sie, das leere Haus bleibt neu (der Assistent kommt). */
    public function testConnectionsDoNotMakeAnEmptyHouseSetUp(): void
    {
        $this->haToken = true;
        $s = $this->household->state();
        self::assertSame(['homeassistant'], $s['connections']);
        self::assertSame(['connections'], $s['set_up']);
        self::assertSame('new', $s['state'], 'ein Token allein richtet nichts ein');
        $this->haToken = false;
        $this->settings->set(['evcc_endpoint' => 'http://192.168.1.20:7070']);
        self::assertSame(['evcc'], $this->household->state()['connections']);
        $this->settings->set(['evcc_endpoint' => '', 'ocr_endpoint' => 'http://192.168.1.30:11434']);
        self::assertSame(['reader'], $this->household->state()['connections']);
        // v3.14.0 (Merge O6+O6b) — Benachrichtigungen an Home Assistant sind eine Verbindung wie der Punkt der Liste (O6b)
        $this->settings->set(['ocr_endpoint' => '', 'ha_notify_enabled' => true]);
        $s = $this->household->state();
        self::assertSame(['notifications'], $s['connections']);
        self::assertSame(['connections'], $s['set_up']);
    }

    public function testReadyWhenTheBasicsAreDone(): void
    {
        $this->settings->set(['setup_pending' => false, 'active_utilities' => ['strom']]);
        $id = (string)$this->meters->create('strom', ['name' => 'Haus'])['id'];
        foreach (['2026-01-01' => 1000, '2026-02-01' => 1250] as $d => $c) $this->readings->create('strom', ['meter_id' => $id, 'date' => $d, 'counter' => $c]);
        self::assertSame('setup', $this->household->state()['state'], 'ohne Vertrag');
        $this->contracts->create('strom', ['meter_id' => $id, 'provider' => 'Versorger A', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 10]]]);
        $s = $this->household->state();
        self::assertSame('ready', $s['state']);
        self::assertSame([4, 4], [$s['basics_done'], $s['basics_total']]);
    }

    /**
     * v3.14.0 (Tor) — „Zweiter Stand“ wartet bis zu dem Tag, an dem „Zu tun“ „Ablesung fällig“ meldet (dieselbe Regel,
     * AgendaService::readingDue mit `alert_days_since_reading`): Ein Haus mit nur einem Stand von vorgestern bleibt
     * „eingerichtet“ (kein Rückfall am Tag danach).
     * v3.15.0 (#117, E74 F5) — umbenannt (vorher …UntilTheReadingIsDue, Lektion 51) und umgedreht: Auch wenn die Ablesung
     * fällig ist (hier „Warnung nach“ 1 Tag), bleibt das Haus eingerichtet; die übrigen Grundlagen stehen. An die Ablesung
     * erinnert „Zu tun“ (readingDue). Bis v3.14 fiel es auf „Einrichtung 3 von 4“ zurück. Ohne Vertrag zählt der fällige
     * zweite Stand nicht: Dann fehlt eine Grundlage, und die Einrichtung ist nicht fertig.
     */
    public function testTheHouseStaysReadyWhenTheSecondReadingIsDue(): void
    {
        $this->settings->set(['setup_pending' => false, 'active_utilities' => ['strom']]);
        $id = (string)$this->meters->create('strom', ['name' => 'Haus'])['id'];
        $day = date('Y-m-d', strtotime('-2 days'));
        $this->readings->create('strom', ['meter_id' => $id, 'date' => $day, 'counter' => 1000]);
        $this->settings->set(['alert_days_since_reading' => 1]);
        self::assertTrue(\Energietracker\Services\AgendaService::readingDue($day, date('Y-m-d'), 1)[1], 'Vorbedingung: „Zu tun“ meldet die Ablesung');
        $s = $this->household->state();
        self::assertSame(['setup', 2, 4], [$s['state'], $s['basics_done'], $s['basics_total']], 'ohne Vertrag: der fällige zweite Stand zählt nicht');

        $this->contracts->create('strom', ['meter_id' => $id, 'provider' => 'Versorger A', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 10]]]);
        $s = $this->household->state();
        self::assertSame(['ready', 4, 4], [$s['state'], $s['basics_done'], $s['basics_total']], 'mit Vertrag: eingerichtet, obwohl die Ablesung fällig ist');
        $this->settings->set(['alert_days_since_reading' => 45]);
        $s = $this->household->state();
        self::assertSame(['ready', 4, 4], [$s['state'], $s['basics_done'], $s['basics_total']], 'zwei Tage nach dem ersten Stand (Vorgabe 45): eingerichtet, der Stand wartet');
    }

    /**
     * v3.15.0 (#117) — „wartet“ entscheidet weiter, solange eine andere Grundlage fehlt (hier der Vertrag): Der Zustand
     * liest den Tag des letzten Stands und „Warnung nach“ aus den Daten (basicsFacts), ein Stand von gestern wartet und
     * zählt (3 von 4), ein fälliger nicht (2 von 4). Ohne diesen Fall prüfte nach der Regel „eingerichtet bleibt
     * eingerichtet“ kein Test mehr, dass der Server wartet.
     */
    public function testTheStateWaitsForTheSecondReadingWhileAnotherBasicIsMissing(): void
    {
        $this->settings->set(['setup_pending' => false, 'active_utilities' => ['strom']]);
        $id = (string)$this->meters->create('strom', ['name' => 'Haus'])['id'];
        $this->readings->create('strom', ['meter_id' => $id, 'date' => date('Y-m-d', strtotime('-1 day')), 'counter' => 1000]);
        $s = $this->household->state();
        self::assertSame(['setup', 3, 4], [$s['state'], $s['basics_done'], $s['basics_total']], 'Stand von gestern: wartet und zählt');
        $this->settings->set(['alert_days_since_reading' => 1]);
        self::assertSame(3, $this->household->state()['basics_done'], '„Warnung nach“ 1 Tag: gestern noch nicht fällig');
        $this->settings->set(['alert_days_since_reading' => 45]);
        // statt des Stands von gestern ein einziger vor 50 Tagen (fällig)
        foreach ($this->store->read('strom/readings.json', []) as $r) $this->readings->delete('strom', (string)$r['id']);
        $this->readings->create('strom', ['meter_id' => $id, 'date' => date('Y-m-d', strtotime('-50 days')), 'counter' => 900]);
        self::assertSame(['setup', 2, 4], [$this->household->state()['state'], $this->household->state()['basics_done'], $this->household->state()['basics_total']],
            'ein einziger Stand vor 50 Tagen: fällig, offen, zählt nicht (der Vertrag fehlt)');
    }

    public function testRestoredWhileTheMarkerOfO6bStands(): void
    {
        // v3.14.0 (Merge O6+O6b) — der Merker, wie BackupService ihn schreibt (RestoreFollowup::stamp: Quelle file|snapshot);
        // bis dahin las der Test `source: import`, das RestoreFollowup::of und die Liste nicht als Merker gelten lassen
        $this->rawSettings(['setup_pending' => false, HouseholdService::RESTORE_KEY => ['at' => '2026-11-29T10:00:00+01:00', 'source' => 'file', 'done' => []]]);
        self::assertSame('restored', $this->household->state()['state']);
        foreach ([null, false, [], ['at' => '2026-11-29T10:00:00+01:00', 'source' => 'import'], ['at' => 'gestern', 'source' => 'file']] as $gone) {
            $this->rawSettings([HouseholdService::RESTORE_KEY => $gone]);
            self::assertSame('setup', $this->household->state()['state'], 'kein gültiger Merker: ' . json_encode($gone));
        }
    }

    /**
     * v3.14.0 (Merge O6+O6b) — „wieder in Betrieb“ urteilen Zustand und Liste gleich: dieselben Fälle mit Merker wie
     * deriveSteps `restore.active` (tests/onboarding.test.mjs), hier über state() mit den Einstellungen des Falls.
     */
    public function testRestoredLikeTheListOnTheSharedFixture(): void
    {
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/onboarding-basics.json'), true);
        $cases = array_values(array_filter($fx['cases'], fn(array $c): bool => array_key_exists('restored', $c)));
        self::assertGreaterThanOrEqual(6, count($cases));
        foreach ($cases as $c) {
            $s = (array)($c['settings'] ?? []);
            $this->rawSettings(['setup_pending' => false, HouseholdService::RESTORE_KEY => $s['restore_followup'] ?? null,
                DemoService::MARKER => $s['demo_household'] ?? null]);
            self::assertSame($c['restored'], $this->household->state()['state'] === 'restored', $c['name']);
        }
    }

    /**
     * v3.14.0 (Tor) — „Verbindungen prüfen“ nach dem Einspielen nennt nur Verbindungen mit eigener Seite unter
     * „Verbindungen“, dieselben, die der Server in `connections` nennt (ohne Home Assistant, der seinen eigenen Punkt hat;
     * das Auslesen heißt hier `reader`). Der Wetter-Ort allein ist keine davon. Dieselben Fälle prüft die Liste
     * (tests/onboarding.test.mjs, `restoreConnections`).
     */
    public function testTheConnectionsToCheckAfterARestoreAreTheServersOnTheSharedFixture(): void
    {
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/onboarding-basics.json'), true);
        $cases = array_values(array_filter($fx['cases'], fn(array $c): bool => array_key_exists('restoreConnections', $c)));
        self::assertGreaterThanOrEqual(3, count($cases));
        $keys = ['evcc_endpoint' => '', 'ocr_endpoint' => '', 'inbox_cloud_enabled' => false, 'ha_notify_enabled' => false];
        foreach ($cases as $c) {
            $s = (array)($c['settings'] ?? []);
            $this->settings->set(array_intersect_key($s, $keys) + $keys);
            $this->rawSettings(array_diff_key($s, $keys));
            $server = array_values(array_map(fn(string $k): string => $k === 'reader' ? 'reading' : $k,
                array_diff($this->household->state()['connections'], ['homeassistant'])));
            self::assertSame($c['restoreConnections'], $server, $c['name']);
        }
    }

    public function testTheExampleHouseholdComesFirst(): void
    {
        $this->meters->create('strom', ['name' => 'Haus']);
        $this->rawSettings([DemoService::MARKER => ['persona' => 'mieterin', 'loaded_at' => '2026-11-29T10:00:00+01:00', 'snapshot' => null],
            HouseholdService::RESTORE_KEY => ['at' => '2026-11-29T11:00:00+01:00', 'source' => 'snapshot']]);
        self::assertSame('demo', $this->household->state()['state'], 'Beispiel vor Wiederhergestellt: Zugänge und Token betreffen kein Beispiel');
        $this->rawSettings([DemoService::MARKER => ['persona' => 'gibt-es-nicht']]);
        self::assertSame('restored', $this->household->state()['state'], 'eine unbrauchbare Markierung ist keine (DemoService::markerOf)');
    }

    public function testEveryStateIsOneOfTheList(): void
    {
        self::assertSame(['new', 'demo', 'setup', 'ready', 'restored'], HouseholdService::STATES);
        self::assertContains($this->household->state()['state'], HouseholdService::STATES);
    }
}
