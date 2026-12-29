<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (B-59, Entscheidung P5-F2: Server gleich Oberfläche, nur Verwaltung) — Ein Mitglied legt keinen Zähler an,
 * wählt keine Verbrauchsarten und startet den Abgleich mit Open-Meteo nicht von Hand (auch nicht bei abgeschaltetem
 * Auto-Abgleich). Bis v3.14 nahm der Server alle drei an. Was bleibt: der Abgleich beim Start der App (`auto=1`, der
 * Server prüft Schalter und Tag selbst), die Liste der Arten unverändert mitzuschicken, Zähler bearbeiten. Die
 * Verwaltung darf alles. Je Route ein Mitglied mit 403 `errors.auth.adminOnly` (die Tabelle in
 * `docs/anleitungen/benutzer.md` § 4 hält RoleTableDocsTest).
 */
#[CoversNothing]
final class MemberRightsLikeTheInterfaceTest extends HttpServerTestCase
{
    /** @return array{0:list<string>,1:list<string>} Kopfzeilen Verwaltung, Mitglied */
    private function people(): array
    {
        $r = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'Verwalter-Probe-7']));
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        $admin = ['Cookie: et_session=' . ($m[1] ?? '')];
        $this->json('POST', '/api/users', ['name' => 'Kim', 'password' => 'kims-passwort-4', 'role' => 'member'], $admin);
        $r = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Kim', 'password' => 'kims-passwort-4']));
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return [$admin, ['Cookie: et_session=' . ($m[1] ?? '')]];
    }

    /** @return array{status:int, code:?string, body:string, data:mixed} */
    private function call(array $who, string $method, string $path, mixed $payload = null): array
    {
        $body = $payload === null ? ($method === 'GET' ? null : '{}') : json_encode($payload);
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json', "Origin: {$this->base}"], $who), $body);
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'code' => $j['code'] ?? null, 'body' => substr($r['body'], 0, 300), 'data' => $j['data'] ?? null];
    }

    public function testAMemberGets403OnEachRouteTheInterfaceOffersOnlyToAdmins(): void
    {
        $this->startServer(['language' => 'de', 'weather_auto_fill' => false]);
        [$admin, $member] = $this->people();
        $locked = [
            ['POST', '/api/utility/strom/meters', ['name' => 'Zweiter Zähler']],
            ['POST', '/api/utility/gas/meters', ['name' => 'Warmwasser', 'role' => 'hot_water']],
            ['POST', '/api/temperatures/sync-open-meteo', null],
            ['POST', '/api/temperatures/sync-open-meteo?reload=1', null],
            ['POST', '/api/temperatures/sync-open-meteo?auto=1&reload=1', null],
            ['POST', '/api/temperatures/sync-open-meteo?auto=1&start=2024-01-01&end=2024-01-31', null],
            ['PATCH', '/api/settings', ['active_utilities' => ['strom', 'wasser', 'heizoel']]],
        ];
        $meters = count((array)$this->json('GET', '/api/utility/strom/meters', null, $admin));
        foreach ($locked as [$m, $p, $b]) {
            $r = $this->call($member, $m, $p, $b);
            self::assertSame([403, 'errors.auth.adminOnly'], [$r['status'], $r['code']], "$m $p als Mitglied: {$r['body']}");
        }
        self::assertCount($meters, (array)$this->json('GET', '/api/utility/strom/meters', null, $admin), 'kein Zähler angelegt');
        self::assertSame(['gas', 'strom', 'wasser'], $this->json('GET', '/api/settings', null, $admin)['active_utilities']);
    }

    public function testWhatStaysOpenForMembersAndAdminsMayEverything(): void
    {
        $this->startServer(['language' => 'de', 'weather_auto_fill' => false]);
        [$admin, $member] = $this->people();
        // der Abgleich beim Start der App: der Server prüft den Schalter selbst (hier aus, kein Abruf)
        $auto = $this->call($member, 'POST', '/api/temperatures/sync-open-meteo?auto=1');
        self::assertSame([200, true, 'auto_fill_off'], [$auto['status'], $auto['data']['skipped'] ?? null, $auto['data']['reason'] ?? null], $auto['body']);
        // die Liste der Arten unverändert mitschicken (die Seite schickt sie bei jedem Speichern), auch umgestellt
        $same = $this->call($member, 'PATCH', '/api/settings', ['active_utilities' => ['wasser', 'gas', 'strom'], 'wohnflaeche_m2' => 91]);
        self::assertSame(200, $same['status'], $same['body']);
        // einen Zähler bearbeiten bleibt
        $id = (string)$this->json('GET', '/api/utility/strom/meters', null, $admin)[0]['id'];
        $edit = $this->call($member, 'PUT', "/api/utility/strom/meters/$id", ['name' => 'Hauptzähler Flur']);
        self::assertNotSame(403, $edit['status'], $edit['body']);
        // die Verwaltung darf
        $new = $this->call($admin, 'POST', '/api/utility/strom/meters', ['name' => 'Zweiter Zähler']);
        self::assertSame(201, $new['status'], $new['body']);
        self::assertSame(200, $this->call($admin, 'PATCH', '/api/settings', ['active_utilities' => ['strom', 'wasser', 'heizoel']])['status']);
    }

    /**
     * v3.15.1 — Ein Mitglied erfasst an Zählern, die es gibt. Hat eine Verbrauchsart noch keinen, legt ihn die Verwaltung an
     * (oder ein Schlüssel „Verwalten“, etwa ein eigenes Skript ohne `meter_id`).
     */
    public function testMembersRecordAtMetersThatExist(): void
    {
        $this->defaultMeters = false;
        $this->startServer(['language' => 'de', 'weather_auto_fill' => false]);
        [$admin, $member] = $this->people();
        $contract = ['provider' => 'Musterwerk', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 9.0]]];
        $writes = [
            ['wasser', 'readings', ['date' => '2026-01-01', 'counter' => 12]],
            ['gas', 'contracts', $contract],
            ['gas', 'contracts', $contract + ['is_shadow' => true, 'shadow_label' => 'Angebot']],
            ['fernwaerme', 'bills', ['period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'invoice' => ['energy_kwh' => 5000, 'amount_eur' => 600]]],
            ['strom', 'periods', ['month' => '2026-01', 'value' => 100]],
        ];
        $meters = fn(string $u): array => array_column((array)$this->json('GET', "/api/utility/$u/meters", null, $admin), 'id');
        foreach ($writes as [$u, $what, $payload]) {
            foreach ([$payload, ['meter_id' => null] + $payload] as $body) {
                $r = $this->call($member, 'POST', "/api/utility/$u/$what", $body);
                self::assertSame([403, 'errors.auth.adminOnly'], [$r['status'], $r['code']], "$u/$what: {$r['body']}");
                self::assertSame([], $meters($u), "$u/$what");
            }
        }
        // die Verwaltung und ein Schlüssel „Verwalten“ wie bisher
        self::assertSame(201, $this->call($admin, 'POST', '/api/utility/gas/contracts', $contract)['status']);
        self::assertSame(['m_gas_default'], $meters('gas'));
        $key = $this->call($admin, 'POST', '/api/auth/keys', ['name' => 'Skript', 'scope' => 'admin'])['data']['key'];
        self::assertSame(201, $this->call(["Authorization: Bearer $key"], 'POST', '/api/utility/wasser/readings', ['date' => '2026-01-01', 'counter' => 12])['status']);
        self::assertSame(['m_wasser_default'], $meters('wasser'));
        // gibt es den Zähler, erfasst das Mitglied weiter, auch ohne `meter_id`
        self::assertSame(201, $this->call($member, 'POST', '/api/utility/wasser/readings', ['date' => '2026-02-01', 'counter' => 20])['status']);
        self::assertSame(201, $this->call($member, 'POST', '/api/utility/gas/contracts', $contract + ['is_shadow' => true, 'shadow_label' => 'Angebot'])['status']);
    }

    /**
     * v3.15.0 (E29) — die beiden Wege, die mehrere Zähler auf einmal anlegen, nur für die Verwaltung: das Messkonzept
     * übernehmen (`POST /api/metering-concept`) und den Haushalt aus Dokumenten übernehmen (`POST /api/inbox/draft/apply`).
     * Ihre Vorschau schreibt nichts und bleibt für Mitglieder offen.
     */
    public function testMeteringConceptAndHouseholdFromDocumentsOnlyForAdminsTheirPreviewStaysOpen(): void
    {
        $this->startServer(['language' => 'de', 'weather_auto_fill' => false]);
        [$admin, $member] = $this->people();
        $concept = ['concept' => 'single', 'tou' => 'none', 'pv' => true];
        $count = fn() => array_sum(array_map(fn($u) => count((array)$this->json('GET', "/api/utility/$u/meters", null, $admin)),
            ['strom', 'pv_einspeisung', 'pv_erzeugung']));
        $before = $count();
        foreach ([['POST', '/api/metering-concept', $concept], ['POST', '/api/inbox/draft/apply', ['items' => []]]] as [$m, $p, $b]) {
            $r = $this->call($member, $m, $p, $b);
            self::assertSame([403, 'errors.auth.adminOnly'], [$r['status'], $r['code']], "$m $p als Mitglied: {$r['body']}");
        }
        self::assertSame($before, $count(), 'kein Zähler angelegt');
        // die Vorschau: für Mitglieder wie für die Verwaltung
        $preview = $this->call($member, 'POST', '/api/metering-concept/preview', $concept);
        self::assertSame(200, $preview['status'], $preview['body']);
        self::assertSame($preview['data'], $this->call($admin, 'POST', '/api/metering-concept/preview', $concept)['data']);
        self::assertSame(200, $this->call($member, 'GET', '/api/inbox/draft')['status']);
        // die Verwaltung übernimmt das Messkonzept (mit PV: Zähler für Einspeisung und Erzeugung)
        $apply = $this->call($admin, 'POST', '/api/metering-concept', $concept);
        self::assertSame(201, $apply['status'], $apply['body']);
        self::assertGreaterThan($before, $count(), 'die Verwaltung legt die Zähler des Messkonzepts an');
        self::assertNotSame(403, $this->call($admin, 'POST', '/api/inbox/draft/apply', ['items' => []])['status']);
    }
}
