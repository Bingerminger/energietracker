<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (B-64, Discussion #99) — `GET /api/dashboard`: die Startseite in einer Anfrage. Jeder Teil liefert genau, was
 * seine Einzelroute liefert (dieselben Bytes im JSON), auch an einem Beispielhaushalt mit PV und Verträgen und einem Tank; ein
 * Fehler bleibt bei seinem Teil; eine unbekannte Art ist 400; Mitglieder und Schlüssel nur zum Lesen dürfen; die
 * Einzelrouten bleiben.
 */
#[CoversNothing]
final class DashboardBundleTest extends HttpServerTestCase
{
    /** @return array<string,array{0:string,1:array<string,string>}> Teil → [Einzelroute, Abfrage] */
    private static function single(array $utils, bool $billing): array
    {
        $out = [];
        foreach ($utils as $u) {
            $out["consumption.$u"] = ["/api/utility/$u/consumption", []];
            if ($billing && \Energietracker\Config\Utilities::supportsBillCheck($u)) $out["billing_periods.$u"] = ["/api/utility/$u/billing-periods", []];
        }
        return $out + ['efficiency' => ['/api/benchmarks/efficiency', []], 'strom_saldo' => ['/api/strom-saldo', []],
            'pv_summary' => ['/api/pv-summary', []], 'summary' => ['/api/summary', []], 'comparison' => ['/api/benchmarks/comparison', []],
            'agenda' => ['/api/agenda', ['days' => '90']], 'recommendations' => ['/api/recommendations', []], 'inbox' => ['/api/inbox', []],
            'rights' => ['/api/rights', []], 'reminders' => ['/api/reminders', []]];   // v3.15.0 (C2) — reminders für die Seitenleiste
    }

    private static function enc(mixed $v): string
    {
        return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function testEveryPartIsWhatItsOwnRouteSays(): void
    {
        $this->startServer(['language' => 'de']);
        $r = $this->request('POST', '/api/demo/import', ['Content-Type: application/json', "Origin: {$this->base}"], json_encode(['force' => true, 'persona' => 'eigenheim-klassisch']));
        self::assertSame(200, $r['status'], substr($r['body'], 0, 300));
        // ein Tank (die Beispielhaushalte haben keinen): Zähler und Bestandskurve gehören zu den Teilen
        $tank = $this->request('POST', '/api/utility/heizoel/meters', ['Content-Type: application/json', "Origin: {$this->base}"], json_encode(['name' => 'Tank', 'capacity' => 3000, 'initial_stock' => 1200]));
        self::assertContains($tank['status'], [200, 201], $tank['body']);
        $utils = array_values((array)$this->json('GET', '/api/settings')['active_utilities']);
        self::assertContains('heizoel', array_merge($utils, ['heizoel']));
        $utils = array_values(array_unique(array_merge($utils, ['heizoel', 'pv_einspeisung'])));
        foreach ([false, true] as $billing) {
            $b = $this->request('GET', '/api/dashboard?utilities=' . implode(',', $utils) . ($billing ? '&billing=1' : ''));
            self::assertSame(200, $b['status'], substr($b['body'], 0, 300));
            $parts = json_decode($b['body'], true)['data']['parts'];
            $want = self::single($utils, $billing);
            foreach ($want as $key => [$path, $q]) {
                self::assertArrayHasKey($key, $parts);
                $one = $this->request('GET', $path . ($q ? '?' . http_build_query($q) : ''));
                $single = json_decode($one['body'], true);
                self::assertSame($one['status'], $parts[$key]['status'], $key);
                // die Zusammenfassung trägt ihren Zeitpunkt (Sekunde der Anfrage)
                if ($key === 'summary') unset($single['data']['generated_at'], $parts[$key]['data']['generated_at']);
                self::assertSame(self::enc($single['data'] ?? null), self::enc($parts[$key]['data'] ?? null), "$key wie $path");
            }
            // Tanks: Zähler und Bestandskurve je aktivem Zähler
            $meters = (array)$this->json('GET', '/api/utility/heizoel/meters');
            self::assertNotEmpty($meters, 'Vorbedingung: ein Tank');
            self::assertSame(self::enc($meters), self::enc($parts['meters.heizoel']['data']));
            foreach ($meters as $m) {
                if (($m['active'] ?? true) === false) continue;
                $sh = $this->json('GET', "/api/utility/heizoel/meters/{$m['id']}/stock-history");
                self::assertSame(self::enc($sh), self::enc($parts["stock_history.heizoel.{$m['id']}"]['data'] ?? null), "Tank {$m['id']}");
            }
            $extra = array_diff(array_keys($parts), array_keys($want), ['meters.heizoel'], preg_grep('/^stock_history\./', array_keys($parts)));
            self::assertSame([], array_values($extra), 'keine weiteren Teile');
        }
    }

    public function testErrorsStayWithTheirPartAndUnknownUtilitiesAre400(): void
    {
        $this->startServer(['language' => 'de']);
        $bad = $this->request('GET', '/api/dashboard?utilities=gas,erdbeeren');
        self::assertSame([400, 'errors.common.unknownUtility'], [$bad['status'], json_decode($bad['body'], true)['code'] ?? null]);
        // ohne Arten: nur die übrigen Teile
        $none = json_decode($this->request('GET', '/api/dashboard')['body'], true)['data']['parts'];
        self::assertSame([], preg_grep('/^consumption\./', array_keys($none)));
        self::assertSame(200, $none['summary']['status']);
        // die Abbildung eines Fehlers je Teil (Status, Meldung, Code) prüft ResponseCaptureTest
    }

    /**
     * v3.15.0 (C2) — `parts` wählt Teile nach dem Namen vor dem Punkt: die Seitenleiste fragt auf jeder Seite nur Agenda,
     * Empfehlungen, Post, Rechte und Termine (eine Anfrage statt sechs bis acht). Genau diese Teile, jeder wie seine
     * Einzelroute; Tanks auch nur mit Bestandskurve; ein unbekannter Name ist 400; die Doku nennt jeden Namen.
     */
    public function testPartsSelectsByNameAndTheDocsNameEveryPart(): void
    {
        $this->startServer(['language' => 'de']);
        $r = $this->request('POST', '/api/demo/import', ['Content-Type: application/json', "Origin: {$this->base}"], json_encode(['force' => true, 'persona' => 'eigenheim-klassisch']));
        self::assertSame(200, $r['status'], substr($r['body'], 0, 300));
        $sidebar = ['agenda', 'recommendations', 'inbox', 'rights', 'reminders'];
        $b = $this->request('GET', '/api/dashboard?utilities=gas,strom&parts=' . implode(',', $sidebar));
        self::assertSame(200, $b['status'], substr($b['body'], 0, 300));
        $parts = json_decode($b['body'], true)['data']['parts'];
        self::assertSame($sidebar, array_keys($parts), 'genau die gewählten Teile, keine Verbrauchswerte');
        foreach (self::single([], false) as $key => [$path, $q]) {
            if (!in_array($key, $sidebar, true)) continue;
            $one = $this->request('GET', $path . ($q ? '?' . http_build_query($q) : ''));
            self::assertSame($one['status'], $parts[$key]['status'], $key);
            self::assertSame(self::enc(json_decode($one['body'], true)['data'] ?? null), self::enc($parts[$key]['data'] ?? null), "$key wie $path");
        }
        // Verbrauch je Art nur, wenn gewählt
        $c = json_decode($this->request('GET', '/api/dashboard?utilities=gas,strom&parts=consumption')['body'], true)['data']['parts'];
        self::assertSame(['consumption.gas', 'consumption.strom'], array_keys($c));
        // Tank: Bestandskurve ohne die Zählerliste
        $tank = $this->request('POST', '/api/utility/heizoel/meters', ['Content-Type: application/json', "Origin: {$this->base}"], json_encode(['name' => 'Tank', 'capacity' => 3000, 'initial_stock' => 1200]));
        self::assertContains($tank['status'], [200, 201], $tank['body']);
        $s = json_decode($this->request('GET', '/api/dashboard?utilities=heizoel&parts=stock_history')['body'], true)['data']['parts'];
        self::assertNotSame([], $s);
        self::assertSame([], array_values(array_filter(array_keys($s), fn($k) => !str_starts_with($k, 'stock_history.heizoel.'))), implode(',', array_keys($s)));
        // unbekannter Name
        $bad = $this->request('GET', '/api/dashboard?parts=agenda,erdbeeren');
        self::assertSame([400, 'errors.common.valueInvalid'], [$bad['status'], json_decode($bad['body'], true)['code'] ?? null]);
        // ohne `parts`: alle (der erste Test prüft sie einzeln), mit leerem `parts` ebenso
        $all = json_decode($this->request('GET', '/api/dashboard?utilities=strom&parts=')['body'], true)['data']['parts'];
        self::assertArrayHasKey('summary', $all);
        self::assertArrayHasKey('reminders', $all);
        // Doku (de, en): die Zeile der Route nennt `parts` und jeden Namen
        $root = dirname(__DIR__, 3);
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $f) {
            $rows = (array)preg_grep('/^\| GET \| `\/api\/dashboard` \|/', (array)file("$root/$f"));
            self::assertCount(1, $rows, "$f: eine Zeile für die Route");
            $row = (string)reset($rows);
            self::assertStringContainsString('parts=', $row, "$f: Zeile mit `parts`");
            foreach (\Energietracker\App::DASHBOARD_PARTS as $name) {
                self::assertMatchesRegularExpression('/`' . preg_quote($name, '/') . '[`.]/', $row, "$f nennt den Teil $name");
            }
        }
    }

    public function testMembersAndReadOnlyKeysMayReadIt(): void
    {
        $this->startServer(['language' => 'de']);
        $r = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'Verwalter-Probe-7']));
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        $admin = ['Cookie: et_session=' . ($m[1] ?? '')];
        $this->json('POST', '/api/users', ['name' => 'Kim', 'password' => 'kims-passwort-4', 'role' => 'member'], $admin);
        $r = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Kim', 'password' => 'kims-passwort-4']));
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        self::assertSame(200, $this->request('GET', '/api/dashboard?utilities=strom', ['Cookie: et_session=' . ($m[1] ?? '')])['status'], 'Mitglied');
        $key = $this->json('POST', '/api/auth/keys', ['name' => 'Lesen', 'scope' => 'read'], $admin);
        self::assertSame(200, $this->request('GET', '/api/dashboard?utilities=strom', ['Authorization: Bearer ' . ($key['key'] ?? '')])['status'], 'Schlüssel nur zum Lesen');
        self::assertSame(401, $this->request('GET', '/api/dashboard?utilities=strom')['status'], 'ohne Anmeldung nicht');
    }
}
