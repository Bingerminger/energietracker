<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Config\Utilities;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Onboarding O1, Baustein 1) — Erststart ohne Standardzähler. Bis v3.13 legte der Erststart je kumulativer
 * Verbrauchsart einen „Hauptzähler“ an (Strom, Gas, Wasser, Fernwärme, Heizwärme), auch für Arten, die das Haus nicht
 * hat; der Maintainer kam damit nicht zu einem leeren Haus (Befund 28.11.2026). Jetzt:
 *  - nach dem ersten Aufruf hat jede Art einen leeren Zählertopf, und das Verzeichnis gilt als eingerichtet;
 *  - ein Schreibvorgang ohne `meter_id` (Skript, Home Assistant) legt wie bisher genau einen Zähler an, nur in seiner
 *    Art und mit dem Namen in der Sprache der Installation (MeterService::ensureDefault);
 *  - die Übersicht aller Zähler (`/api/meters-overview`) und die Erfassung (`/api/readings-overview`) sind leer.
 */
#[CoversNothing]
final class FirstStartWithoutMetersTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    public function testAFreshInstallationHasNoMetersUntilSomethingIsWritten(): void
    {
        $this->startServer(['language' => 'de']);
        self::assertFileExists($this->dataDir . '/meta.json', 'der erste Aufruf richtet das Verzeichnis ein');
        foreach (Utilities::keys() as $u) {
            self::assertFileExists($this->dataDir . "/$u/meters.json", "$u: Zählertopf fehlt");
            self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), "$u: kein ungefragter Zähler");
        }
        $overview = $this->json('GET', '/api/meters-overview');
        self::assertIsArray($overview);
        foreach ($overview['utilities'] ?? [] as $row) self::assertSame([], $row['meters'] ?? null, json_encode($row));
        self::assertCount(count(Utilities::keys()), $overview['utilities'] ?? []);
        self::assertSame([], $this->json('GET', '/api/readings-overview')['rows'] ?? null, 'nichts zu erfassen');

        // Ein Stand ohne Zähler (ein Skript, Home Assistant): genau ein Zähler dieser Art, die anderen bleiben leer
        $r = $this->request('POST', '/api/utility/strom/readings', ['Content-Type: application/json', "Origin: {$this->base}"],
            json_encode(['date' => '2026-01-05', 'counter' => 1234.5]));
        self::assertSame(201, $r['status'], $r['body']);
        $strom = $this->json('GET', '/api/utility/strom/meters');
        self::assertSame(['m_strom_default', 'Hauptzähler'], [$strom[0]['id'] ?? null, $strom[0]['name'] ?? null]);
        self::assertCount(1, $strom);
        foreach (array_diff(Utilities::keys(), ['strom']) as $u) self::assertSame([], $this->json('GET', "/api/utility/$u/meters"), $u);
    }

    /**
     * Lesewege ohne Abfrageparameter, die Übersicht, Verbrauchsansichten, Zu tun, Bericht und Einstellungen beim Öffnen
     * fragen (aus public/js/api.js), dazu die der Arten. Ohne Wege nach außen (Ortssuche, Modellliste, eigener Dienst der
     * Texterkennung, Hinweis auf neue Versionen) und ohne Wege, die eine Kennung brauchen.
     *
     * @return list<string>
     */
    private static function readPaths(): array
    {
        $paths = ['/api/activity', '/api/agenda', '/api/attachments', '/api/backup/snapshots', '/api/benchmarks/comparison', '/api/benchmarks/efficiency',
            '/api/co2-costs', '/api/co2-split', '/api/countries', '/api/demo/status', '/api/diagnostics', '/api/energy-flow/days', '/api/energy-flow/typical-day',
            '/api/ev-sessions', '/api/feed-in-payouts', '/api/flexibility', '/api/health', '/api/heat-pump', '/api/inbox', '/api/inbox/draft', '/api/inbox/review',
            '/api/intervals', '/api/market-prices', '/api/meters-overview', '/api/people', '/api/pv-summary', '/api/readings-overview', '/api/recommendations',
            '/api/reminders', '/api/reports/ev-charging', '/api/reports/yearly', '/api/rights', '/api/settings', '/api/settings/default-updates', '/api/strom-saldo',
            '/api/summary', '/api/temperatures', '/api/temperatures/sync-status', '/api/tenancies', '/api/todo', '/api/utilities', '/api/calendar.ics'];
        foreach (Utilities::keys() as $u) {
            foreach (['meters', 'meter-groups', 'readings', 'periods', 'bills', 'deliveries', 'contracts', 'consumption', 'billing-periods', 'dossier'] as $what) {
                $paths[] = "/api/utility/$u/$what";
            }
        }
        return $paths;
    }

    /** Keine Antwort 500 und kein Lesen, das einen Zähler anlegt (ensureDefault gehört nur zu Schreibwegen). */
    private function assertTheEmptyHouseReadsCleanly(string $when): void
    {
        foreach (self::readPaths() as $path) {
            $r = $this->request('GET', $path, ['X-ET-Language: de']);
            self::assertLessThan(500, $r['status'], "$when: $path " . substr($r['body'], 0, 300) . "\n" . $this->serverLogTail());
        }
        foreach (Utilities::keys() as $u) {
            self::assertSame([], json_decode((string)file_get_contents($this->dataDir . "/$u/meters.json"), true), "$when: $u: Lesen legt keinen Zähler an");
        }
    }

    public function testEveryViewReadsTheEmptyHouseWithoutCreatingAMeter(): void
    {
        $this->startServer(['language' => 'de']);
        self::assertSame(['gas', 'strom', 'wasser'], $this->json('GET', '/api/settings')['active_utilities'], 'die Vorgabe: drei Arten ohne Zähler');
        $this->assertTheEmptyHouseReadsCleanly('Erststart');

        // dasselbe nach „Neu anfangen → ganz leer“ aus einem Haushalt mit Werten
        $h = ['Content-Type: application/json', "Origin: {$this->base}", 'X-ET-Language: de'];
        $setup = json_decode($this->request('POST', '/api/household/setup', $h, json_encode(['utilities' => ['gas', 'strom', 'wasser', 'pellets'],
            'tanks' => ['pellets' => ['capacity' => 5000, 'initial' => 1000]]]))['body'], true)['data'];
        $strom = (string)$setup['created'][1]['id'];
        foreach (['2025-01-01' => 100, '2025-02-01' => 300] as $d => $c) {
            self::assertSame(201, $this->request('POST', '/api/utility/strom/readings', $h, json_encode(['meter_id' => $strom, 'date' => $d, 'counter' => $c]))['status']);
        }
        $reset = $this->request('POST', '/api/household/reset', $h, json_encode(['mode' => 'empty', 'confirm' => 'NEU']));
        self::assertSame(200, $reset['status'], $reset['body']);
        $this->assertTheEmptyHouseReadsCleanly('nach Neu anfangen');
    }
}
