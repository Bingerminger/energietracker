<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (B1, #83, E75) — Kalender und Aufgabenlisten für Home Assistant über HTTP:
 *
 * - Schlüssel `read_todo` („Lesen und abhaken“): liest wie `read` und darf genau eine schreibende Route,
 *   `POST /api/todo/done`. Jede andere schreibende Route antwortet 403 `errors.auth.readOnlyKey`, auch
 *   `POST /api/agenda/done` (Klasse C der Oberfläche) und Rückgängig. Ein `read`-Schlüssel darf nicht abhaken.
 * - Abhaken über `POST /api/todo/done` wirkt wie in der App: Eintrag im Verlauf mit dem Schlüssel als Handelndem,
 *   Rückgängig in der App (mit Schreibrecht) stellt den Termin zurück.
 * - `GET /api/todo` nennt je Punkt `occurrence`, `can_mark_done`, `done_means`, `done_hint`;
 *   `GET /api/calendar` hat jeden Schlüssel immer (Klasse A).
 * Feste Tage: ein Termin am 01.03.2020 ist an jedem Tag überfällig.
 */
final class HomeAssistantTodoCalendarTest extends HttpServerTestCase
{
    private const READ  = 'etk_readreadreadreadreadreadreadreadreadreadread0';
    private const TODO  = 'etk_todotodotodotodotodotodotodotodotodotodotodo0';
    private const ADMIN = 'etk_adminadminadminadminadminadminadminadminadmi0';
    private const CAL   = 'etk_calcalcalcalcalcalcalcalcalcalcalcalcalcal01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->startServer(['language' => 'de'], ['ET_AUTH' => 'password']);
        $keys = [];
        foreach (['read' => self::READ, 'read_todo' => self::TODO, 'admin' => self::ADMIN, 'calendar' => self::CAL] as $scope => $key) {
            $keys[] = ['id' => "k_$scope", 'name' => $scope === 'read_todo' ? 'Home Assistant' : $scope, 'scope' => $scope,
                       'hash' => hash('sha256', $key), 'created_at' => date('c'), 'last_used_at' => null];
        }
        file_put_contents($this->dataDir . '/auth.json', json_encode(['mode' => 'password', 'api_keys' => $keys]));
    }

    /** @return array{status:int, json:mixed} */
    private function send(string $method, string $path, string $key, ?array $payload = null): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
            $payload === null ? null : json_encode($payload));
        return ['status' => $r['status'], 'json' => json_decode($r['body'], true)];
    }

    /** Ein überfälliger Termin (01.03.2020), angelegt mit dem Verwalter-Schlüssel; seine UID. */
    private function overdueReminder(): string
    {
        $r = $this->send('POST', '/api/reminders', self::ADMIN,
            ['title' => 'Rauchmelder prüfen', 'category' => 'custom', 'next_due' => '2020-03-01', 'recurrence' => 'yearly']);
        self::assertSame(201, $r['status'], json_encode($r['json']));
        return 'reminder-' . $r['json']['data']['id'];
    }

    public function testTodoKeyReadsLikeAReadKeyAndTicksOffOnly(): void
    {
        $uid = $this->overdueReminder();
        foreach (['/api/summary', '/api/todo', '/api/calendar', '/api/agenda'] as $path) {
            self::assertSame(200, $this->send('GET', $path, self::TODO)['status'], $path);
        }
        $item = array_values(array_filter($this->send('GET', '/api/todo', self::TODO)['json']['data']['items'], fn($i) => $i['uid'] === $uid))[0];
        self::assertSame("$uid@2020-03-01", $item['occurrence']);
        self::assertSame([true, 'done', 'Abhaken heißt: erledigt.'], [$item['can_mark_done'], $item['done_means'], $item['done_hint']]);

        // alle anderen Schreibwege bleiben zu, auch das Abhaken der Oberfläche und Rückgängig
        $blocked = [
            ['POST', '/api/agenda/done', ['uid' => $uid]],
            ['POST', '/api/reminders', ['title' => 'x', 'next_due' => '2030-01-01']],
            ['PATCH', '/api/settings', ['alert_days_since_reading' => 30]],
            ['DELETE', '/api/activity', null],
            ['POST', '/api/activity/act_000000000000/undo', null],
            ['POST', '/api/backup/import', ['schema_version' => '1.8.0']],
            ['POST', '/api/auth/keys', ['name' => 'x', 'scope' => 'admin']],
        ];
        foreach ($blocked as [$method, $path, $body]) {
            $r = $this->send($method, $path, self::TODO, $body);
            self::assertSame([403, 'errors.auth.readOnlyKey'], [$r['status'], $r['json']['code'] ?? null], "$method $path");
        }

        $done = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $uid, 'occurrence' => $item['occurrence']]);
        self::assertSame(201, $done['status'], json_encode($done['json']));
        $data = $done['json']['data'];
        self::assertSame([1, $uid, $item['occurrence'], false], [$data['todo_version'], $data['uid'], $data['occurrence'], $data['duplicate']]);
        self::assertMatchesRegularExpression('/^act_[0-9a-f]{12}$/', (string)$data['activity_id']);

        // im Verlauf mit dem Schlüssel als Handelndem, heute erledigt; der Termin rückt weiter (ein Jahr ab dem Erledigen)
        $entry = $this->send('GET', '/api/activity', self::READ)['json']['data'][0];
        self::assertSame(['key', 'Home Assistant'], [$entry['by']['type'], $entry['by']['name']]);
        self::assertSame(['done', 'reminder', $entry['recorded_at'] !== '' ? substr((string)$entry['recorded_at'], 0, 10) : ''],
            [$entry['action'], $entry['subject']['kind'], $entry['done_on']]);
        $rem = $this->send('GET', '/api/reminders', self::READ)['json']['data'][0];
        self::assertGreaterThan($entry['done_on'], $rem['next_due']);

        // Rückgängig in der App (Schreibrecht): der Termin steht wieder am alten Tag
        $undo = $this->send('POST', '/api/activity/' . $data['activity_id'] . '/undo', self::ADMIN);
        self::assertSame(200, $undo['status'], json_encode($undo['json']));
        self::assertSame('2020-03-01', $this->send('GET', '/api/reminders', self::READ)['json']['data'][0]['next_due']);
    }

    public function testReadKeyMayNotTickOffAndCalendarKeyNotReadTheJson(): void
    {
        $uid = $this->overdueReminder();
        $body = ['uid' => $uid, 'occurrence' => "$uid@2020-03-01"];
        $r = $this->send('POST', '/api/todo/done', self::READ, $body);
        self::assertSame([403, 'errors.auth.readOnlyKey'], [$r['status'], $r['json']['code'] ?? null]);
        self::assertSame(401, $this->send('GET', '/api/calendar', self::CAL)['status'], 'der Kalender-Schlüssel gilt nur im Abo-Link');
        self::assertSame(401, $this->request('GET', '/api/calendar?token=' . self::CAL)['status']);
        self::assertSame(401, $this->request('POST', '/api/todo/done', ['Content-Type: application/json'], json_encode($body))['status']);
        // KI- und Posteingang-Schlüssel gelten an beiden Routen nicht (E11: die KI liest über ihre eigene Schnittstelle)
        $extra = ['mcp' => 'etk_mcpmcpmcpmcpmcpmcpmcpmcpmcpmcpmcpmcpmcpmcpmcp0', 'mcp_write' => 'etk_mcpwmcpwmcpwmcpwmcpwmcpwmcpwmcpwmcpwmcpw00',
                  'inbox' => 'etk_inboxinboxinboxinboxinboxinboxinboxinboxin0'];
        $auth = json_decode((string)file_get_contents($this->dataDir . '/auth.json'), true);
        foreach ($extra as $scope => $key) {
            $auth['api_keys'][] = ['id' => "k_$scope", 'name' => $scope, 'scope' => $scope, 'hash' => hash('sha256', $key),
                                   'created_at' => date('c'), 'last_used_at' => null];
        }
        file_put_contents($this->dataDir . '/auth.json', json_encode($auth));
        foreach ($extra as $scope => $key) {
            self::assertSame(401, $this->send('GET', '/api/calendar', $key)['status'], "$scope: Kalender");
            self::assertSame(401, $this->send('POST', '/api/todo/done', $key, $body)['status'], "$scope: Abhaken");
        }
        // der Verwalter-Schlüssel darf es auch (wie jeder Schreibweg)
        self::assertSame(201, $this->send('POST', '/api/todo/done', self::ADMIN, $body)['status']);
    }

    public function testTheOccurrenceIsRequiredAndASecondTickIsNoNewEntry(): void
    {
        $uid = $this->overdueReminder();
        $r = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $uid]);
        self::assertSame([400, 'errors.todo.occurrenceMissing'], [$r['status'], $r['json']['code'] ?? null], 'ohne Vorkommen');
        self::assertSame(400, $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $uid, 'occurrence' => ''])['status']);
        self::assertSame([], $this->send('GET', '/api/activity', self::READ)['json']['data'], 'nichts abgehakt');
        // ein Vertragsende (rückt nicht weiter): der zweite Haken auf dasselbe Vorkommen ist derselbe Eintrag
        $end = $this->appToday(60);
        $c = $this->send('POST', '/api/utility/gas/contracts', self::ADMIN, ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt',
            'start' => '2020-01-01', 'end' => $end, 'auto_renews' => false, 'working_prices' => [['from' => '2020-01-01', 'ct_per_kwh' => 10]]]);
        self::assertSame(201, $c['status'], json_encode($c['json']));
        $ev = array_values(array_filter($this->send('GET', '/api/agenda?days=90', self::READ)['json']['data']['events'], fn($e) => $e['kind'] === 'term_end'))[0];
        $first = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $ev['uid'], 'occurrence' => $ev['occurrence']]);
        $second = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $ev['uid'], 'occurrence' => $ev['occurrence']]);
        self::assertSame([201, false], [$first['status'], $first['json']['data']['duplicate']]);
        self::assertSame([200, true], [$second['status'], $second['json']['data']['duplicate']]);
        self::assertSame($first['json']['data']['activity_id'], $second['json']['data']['activity_id']);
        self::assertCount(1, $this->send('GET', '/api/activity', self::READ)['json']['data']);
    }

    public function testTheScopeCanBeCreatedAndListed(): void
    {
        $r = $this->send('POST', '/api/auth/keys', self::ADMIN, ['name' => 'Home Assistant 2', 'scope' => 'read_todo']);
        self::assertSame(201, $r['status'], json_encode($r['json']));
        $key = (string)($r['json']['data']['key'] ?? '');
        self::assertStringStartsWith('etk_', $key);
        $listed = array_values(array_filter($this->send('GET', '/api/auth/keys', self::ADMIN)['json']['data'], fn($k) => $k['name'] === 'Home Assistant 2'));
        self::assertSame('read_todo', $listed[0]['scope'] ?? null);
        self::assertSame(200, $this->send('GET', '/api/calendar', $key)['status']);
        self::assertSame(403, $this->send('PATCH', '/api/settings', $key, ['alert_days_since_reading' => 30])['status']);
    }

    /**
     * v3.15.0 — Ein unbekannter Bereich: Die Meldung nennt jeden Bereich, den die App annimmt, aus derselben Liste wie die
     * Prüfung (AuthService::scopes). Bis dahin nannte sie nur read, admin und calendar, obwohl auch mcp, mcp_write, inbox und
     * read_todo gingen.
     */
    public function testAnUnknownScopeNamesEveryScopeTheAppAccepts(): void
    {
        $r = $this->send('POST', '/api/auth/keys', self::ADMIN, ['name' => 'x', 'scope' => 'bogus']);
        self::assertSame(400, $r['status']);
        $msg = (string)($r['json']['error'] ?? json_encode($r['json'], JSON_UNESCAPED_UNICODE));
        foreach (\Energietracker\Services\AuthService::scopes() as $scope) {
            self::assertMatchesRegularExpression('/(^|[\s,:])' . preg_quote($scope, '/') . '([\s,.]|$)/', $msg, "Bereich $scope in: $msg");
            self::assertSame(201, $this->send('POST', '/api/auth/keys', self::ADMIN, ['name' => "k $scope", 'scope' => $scope])['status'], "$scope wird angenommen");
        }
    }

    /** v3.15.0 — Die Tabelle der Endpunkte (DE und EN) nennt bei `POST /api/auth/keys` jeden Bereich, den die App annimmt. */
    public function testTheApiTableNamesEveryScope(): void
    {
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $doc) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $doc);
            self::assertSame(1, preg_match('/^\| POST \| `\/api\/auth\/keys` \|.*$/m', $md, $m), $doc);
            foreach (\Energietracker\Services\AuthService::scopes() as $scope) {
                // in der Tabelle stehen die Bereiche als `{name, scope: read\|admin\|…}`
                self::assertMatchesRegularExpression('/(: |\\\\\|)' . preg_quote($scope, '/') . '(\\\\\||\})/', $m[0], "$doc: $scope");
            }
        }
    }

    public function testTickOffAnswersLikeTheApp(): void
    {
        $uid = $this->overdueReminder();
        $events = $this->send('GET', '/api/agenda?days=30', self::READ)['json']['data']['events'];
        $due = array_values(array_filter($events, fn($e) => $e['kind'] === 'reading_due' && $e['due_now']));
        self::assertNotSame([], $due, 'fällige Ablesung im Haushalt ohne Stände');
        $r = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $due[0]['uid'], 'occurrence' => $due[0]['occurrence']]);
        self::assertSame([422, 'errors.activity.notManual'], [$r['status'], $r['json']['code'] ?? null], 'erledigt sich aus den Daten');
        $r = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => 'reminder-gibt-es-nicht', 'occurrence' => 'reminder-gibt-es-nicht@2020-01-01']);
        self::assertSame([404, 'errors.activity.eventNotFound'], [$r['status'], $r['json']['code'] ?? null]);
        $r = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $uid, 'occurrence' => "$uid@2019-01-01"]);
        self::assertSame([409, 'errors.activity.occurrenceChanged'], [$r['status'], $r['json']['code'] ?? null]);
        $r = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $uid, 'occurrence' => ['2020-03-01']]);
        self::assertSame(400, $r['status'], 'eine Liste statt eines Texts');
        // „gekündigt“, Notiz und Tag kommen aus Home Assistant nicht an: heute erledigt, ohne Notiz
        $r = $this->send('POST', '/api/todo/done', self::TODO, ['uid' => $uid, 'occurrence' => "$uid@2020-03-01",
            'note' => 'aus HA', 'done_on' => '2020-03-02', 'cancelled' => true]);
        self::assertSame(201, $r['status']);
        $entry = $this->send('GET', '/api/activity', self::READ)['json']['data'][0];
        // „heute“ der App (Zeitzone der Installation), nicht die Uhr des Tests: der Tag des Eintrags selbst
        self::assertSame(['', substr((string)$entry['recorded_at'], 0, 10)], [$entry['note'] ?? '', $entry['done_on']]);
        self::assertNotSame('2020-03-02', $entry['done_on']);
        self::assertArrayNotHasKey('cancelled', (array)($entry['ref'] ?? []));
    }

    public function testCalendarJsonHasEveryKeyAndOnlyDatedEvents(): void
    {
        $uid = $this->overdueReminder();
        $cal = $this->send('GET', '/api/calendar', self::READ)['json']['data'];
        self::assertSame(['calendar_version', 'instance_id', 'generated_at', 'days', 'name', 'events', 'payments_name', 'payments'], array_keys($cal));
        self::assertSame([1, 365], [$cal['calendar_version'], $cal['days']]);
        self::assertSame('Energietracker: Fristen und Termine', $cal['name']);
        self::assertSame('Energietracker: Abschläge', $cal['payments_name']);
        $ev = array_values(array_filter($cal['events'], fn($e) => str_starts_with($e['uid'], "$uid@")))[0];
        self::assertSame(['uid', 'kind', 'date', 'end', 'title', 'done', 'description', 'href'], array_keys($ev));
        self::assertSame(['reminder', '2020-03-01', '2020-03-02', 'Rauchmelder prüfen', false], [$ev['kind'], $ev['date'], $ev['end'], $ev['title'], $ev['done']]);
        self::assertSame("$uid@" . $cal['instance_id'], $ev['uid'], 'dieselbe UID wie im Abo');
        // Hinweise ohne eigenes Datum (hier die fällige Ablesung im Haushalt ohne Stände, auf „heute“ der App) stehen
        // nicht im Kalender, aber in „Zu tun“. Verglichen über die Agenda derselben App, nicht über die Uhr des Tests.
        $agenda = $this->send('GET', '/api/agenda?days=365', self::READ)['json']['data']['events'];
        $undated = array_values(array_filter($agenda, fn($e) => !\Energietracker\Services\AgendaService::isDated($e)));
        self::assertNotSame([], array_filter($undated, fn($e) => $e['kind'] === 'reading_due'), 'fällige Ablesung vorhanden');
        $calUids = array_column($cal['events'], 'uid');
        foreach ($undated as $e) self::assertNotContains($e['uid'] . '@' . $cal['instance_id'], $calUids, $e['kind']);
        $todoKinds = array_column($this->send('GET', '/api/todo', self::READ)['json']['data']['items'], 'kind');
        self::assertContains('reading_due', $todoKinds);
        // ?days= wie bei der Agenda, geklemmt
        self::assertSame(730, $this->send('GET', '/api/calendar?days=9999', self::READ)['json']['data']['days']);
        self::assertSame(0, $this->send('GET', '/api/calendar?days=-5', self::READ)['json']['data']['days']);
    }
}
