<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (B1, Entscheidung L-B1 G1) — Wer steht im Verlauf, wenn Home Assistant ohne Anmeldung abhakt? Ohne Person und
 * ohne Schlüssel als Handelnden (Anmeldung aus) und mit der Kennung von Home Assistant (`HomeAssistant/…`, wie
 * ReadMarker) steht der Haken als „Home Assistant“ im Verlauf, wie ein Push des Ingest; ohne diese Kennung wie bisher
 * „niemand“. Der Name ist der Produktname, in jeder der sieben Sprachen gleich.
 */
final class HomeAssistantTodoActorTest extends HttpServerTestCase
{
    private const UA = 'HomeAssistant/2026.12.1 aiohttp/3.12.15 Python/3.14';
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    /** @return array{status:int, json:mixed} */
    private function send(string $method, string $path, ?array $payload = null, array $headers = []): array
    {
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json'], $headers), $payload === null ? null : json_encode($payload));
        return ['status' => $r['status'], 'json' => json_decode($r['body'], true)];
    }

    /** Ein überfälliger Termin an einem festen Tag; UID und Vorkommen. @return array{0:string,1:string} */
    private function overdue(string $title, string $due): array
    {
        $r = $this->send('POST', '/api/reminders', ['title' => $title, 'category' => 'custom', 'next_due' => $due, 'recurrence' => 'yearly']);
        self::assertSame(201, $r['status']);
        $uid = 'reminder-' . $r['json']['data']['id'];
        return [$uid, "$uid@$due"];
    }

    /** @return array<string,mixed> der Eintrag des Verlaufs zu einer UID */
    private function entryOf(string $uid): array
    {
        foreach ($this->send('GET', '/api/activity')['json']['data'] as $e) if (($e['subject']['uid'] ?? null) === $uid) return $e;
        self::fail("kein Eintrag zu $uid");
    }

    public function testWithoutSignInTheTickFromHomeAssistantNamesHomeAssistant(): void
    {
        $this->startServer();
        [$ha, $haOcc] = $this->overdue('Rauchmelder prüfen', '2020-03-01');
        [$other, $otherOcc] = $this->overdue('Heizung entlüften', '2020-04-01');
        [$keyed, $keyedOcc] = $this->overdue('Filter wechseln', '2020-05-01');

        self::assertSame(201, $this->send('POST', '/api/todo/done', ['uid' => $ha, 'occurrence' => $haOcc], ['User-Agent: ' . self::UA])['status']);
        self::assertSame(['type' => 'integration', 'name' => 'home_assistant'], $this->entryOf($ha)['by']);

        // ein anderes Programm ohne Anmeldung: wie bisher niemand
        self::assertSame(201, $this->send('POST', '/api/todo/done', ['uid' => $other, 'occurrence' => $otherOcc], ['User-Agent: curl/8.7'])['status']);
        self::assertNull($this->entryOf($other)['by']);

        // die Integration mit Schlüssel, die Anmeldung aber aus: ebenfalls „Home Assistant“
        self::assertSame(201, $this->send('POST', '/api/todo/done', ['uid' => $keyed, 'occurrence' => $keyedOcc],
            ['User-Agent: ' . self::UA, 'Authorization: Bearer etk_irgendeinschluesselderintegration000000000000'])['status']);
        self::assertSame(['type' => 'integration', 'name' => 'home_assistant'], $this->entryOf($keyed)['by']);

        // das Abhaken in der App bleibt, wie es war (auch mit derselben Kennung)
        [$app, $appOcc] = $this->overdue('Wasserfilter', '2020-06-01');
        self::assertSame(201, $this->send('POST', '/api/agenda/done', ['uid' => $app, 'occurrence' => $appOcc], ['User-Agent: ' . self::UA])['status']);
        self::assertNull($this->entryOf($app)['by']);

        // der Name in jeder Sprache (Verlauf als CSV, Spalte „Wer“)
        foreach (self::LANGS as $lang) {
            $csv = $this->request('GET', "/api/activity.csv?format=local&lang=$lang");
            self::assertSame(200, $csv['status'], $lang);
            self::assertStringContainsString('Home Assistant', $csv['body'], $lang);
        }
    }

    public function testSignInOffWithTheRegisteredKeyOfTheIntegrationNamesHomeAssistant(): void
    {
        $key = 'etk_haoffhaoffhaoffhaoffhaoffhaoffhaoffhaoffhaof0';
        $this->startServer();
        file_put_contents($this->dataDir . '/auth.json', json_encode(['mode' => 'open', 'api_keys' => [
            ['id' => 'k_h', 'name' => 'Mein HA', 'scope' => 'read_todo', 'hash' => hash('sha256', $key), 'created_at' => date('c'), 'last_used_at' => null],
        ]]));
        [$uid, $occ] = $this->overdue('Rauchmelder prüfen', '2020-03-01');
        self::assertSame(201, $this->send('POST', '/api/todo/done', ['uid' => $uid, 'occurrence' => $occ],
            ['User-Agent: ' . self::UA, 'Authorization: Bearer ' . $key])['status']);
        self::assertSame(['type' => 'integration', 'name' => 'home_assistant'], $this->entryOf($uid)['by'],
            'Anmeldung aus, eingetragener Schlüssel der Integration: „Home Assistant“');
    }

    public function testWithSignInTheKeyStaysTheActor(): void
    {
        $key = 'etk_todotodotodotodotodotodotodotodotodotodotodo0';
        $this->startServer(['language' => 'de'], ['ET_AUTH' => 'password']);
        file_put_contents($this->dataDir . '/auth.json', json_encode(['mode' => 'password', 'api_keys' => [
            ['id' => 'k_t', 'name' => 'Mein HA', 'scope' => 'admin', 'hash' => hash('sha256', $key), 'created_at' => date('c'), 'last_used_at' => null],
        ]]));
        $auth = ['Authorization: Bearer ' . $key];
        $r = $this->send('POST', '/api/reminders', ['title' => 'Rauchmelder prüfen', 'category' => 'custom', 'next_due' => '2020-03-01', 'recurrence' => 'yearly'], $auth);
        $uid = 'reminder-' . $r['json']['data']['id'];
        self::assertSame(201, $this->send('POST', '/api/todo/done', ['uid' => $uid, 'occurrence' => "$uid@2020-03-01"],
            array_merge($auth, ['User-Agent: ' . self::UA]))['status']);
        $entry = $this->send('GET', '/api/activity', null, $auth)['json']['data'][0];
        self::assertSame(['type' => 'key', 'name' => 'Mein HA'], $entry['by'], 'mit Anmeldung nennt der Verlauf den Schlüssel');
    }
}
