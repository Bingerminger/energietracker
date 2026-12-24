<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#112) — Ein Klimanormal rechnet nur am eingestellten Standort (ClimateNormalService::get): dieselbe Regel wie
 * isStale (Ort auf zwei Stellen gerundet, höchstens 0,05° daneben, rund 5 km). Bis v3.14 rechnete ein Haus mit jedem
 * Normal, das im Datenordner lag, auch mit dem des Beispielhaushalts nach dem Verlassen. isStale und lacksOnlyRadiation
 * fragen mit einem Ort und bleiben, wie sie waren (der Abgleich entscheidet damit, ob er holt).
 *
 * Orte erfunden (Musterstadt), das Normal ist das der Beispieldaten (Leipzig, 51,34/12,37). Jahre fest.
 */
#[CoversClass(ClimateNormalService::class)]
final class ClimateNormalPlaceTest extends TestCase
{
    private string $dir;
    private JsonStore $store;
    private SettingsService $settings;
    private ClimateNormalService $climate;

    protected function setUp(): void
    {
        $this->dir = (realpath(sys_get_temp_dir()) ?: sys_get_temp_dir()) . '/et_normal_place_' . uniqid();
        mkdir($this->dir, 0777, true);
        $this->store = new JsonStore($this->dir);
        $this->settings = new SettingsService($this->store);
        $this->climate = new ClimateNormalService($this->store, $this->settings);
        $this->store->write(ClimateNormalService::FILE, self::sample());
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** @return array<string,mixed> */
    private static function sample(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheNormalCountsAtTheDefaultPlaceOfTheSample(): void
    {
        self::assertSame(51.3397, $this->settings->get('latitude'), 'Vorbedingung: die Vorgabe ist der Ort der Beispieldaten');
        self::assertSame(self::sample(), $this->climate->get());
        self::assertNotNull($this->climate->hddForMonth(1, 15.0));
        self::assertNotNull($this->climate->radPerDay(6));
    }

    public function testANormalOfAnotherPlaceDoesNotCount(): void
    {
        $this->settings->set(['location_name' => 'Musterstadt', 'latitude' => 50.1, 'longitude' => 8.6]);
        self::assertNull($this->climate->get(), 'anderer Ort: kein Normal');
        self::assertNull($this->climate->hddForMonth(1, 15.0), 'Heizgradtage');
        self::assertNull($this->climate->radPerDay(6), 'Einstrahlung (neue PV der Werkstatt)');
        self::assertNull($this->climate->dayAvg('2026-01-15'), 'Tagesmittel (Tankbuch)');
        self::assertNull($this->climate->tempTrend(), 'Trend der Temperatur');
        self::assertNull($this->climate->summary(), 'Anzeige');
        self::assertFalse($this->climate->hasRadiation());
        // der Abgleich fragt mit dem Ort und holt am neuen Ort; am alten wäre das Normal aktuell
        self::assertTrue($this->climate->isStale(50.1, 8.6, 2026), 'am eingestellten Ort: holen');
        self::assertFalse($this->climate->isStale(51.34, 12.37, 2026), 'isStale vergleicht selbst (unverändert)');
        self::assertFalse($this->climate->lacksOnlyRadiation(50.1, 8.6, 2026), 'kein Nachtrag an einem anderen Ort');
        // zurück an den Ort des Normals: es zählt wieder (derselbe Dienst, neuer Stand der Einstellungen)
        $this->settings->set(['latitude' => 51.34, 'longitude' => 12.37]);
        self::assertSame(self::sample(), $this->climate->get());
    }

    /** Dieselbe Grenze wie isStale: 0,05° je Richtung, nach dem Runden auf zwei Stellen. */
    public function testTheBorderIsTheOneOfIsStale(): void
    {
        // 51,3949 zählt nur mit dem Runden (51,39), ungerundet läge es 0,0549° daneben
        foreach ([[51.38, 12.37, true], [51.40, 12.37, false], [51.34, 12.41, true], [51.34, 12.43, false],
                  [51.3849, 12.4149, true], [51.3951, 12.37, false], [51.30, 12.33, true], [51.28, 12.37, false],
                  [51.3949, 12.37, true]] as [$lat, $lon, $counts]) {
            $this->settings->set(['latitude' => $lat, 'longitude' => $lon]);
            self::assertSame($counts, $this->climate->get() !== null, "$lat/$lon");
            self::assertSame(!$counts, $this->climate->isStale(round($lat, 2), round($lon, 2), 2026), "$lat/$lon wie isStale");
        }
    }

    public function testANormalWithoutAPlaceCountsNowhere(): void
    {
        $n = self::sample();
        unset($n['latitude'], $n['longitude']);
        $this->store->write(ClimateNormalService::FILE, $n);
        self::assertNull($this->climate->get());
        self::assertTrue($this->climate->isStale(51.34, 12.37, 2026), 'wie bisher: der Abgleich holt eins');
    }
}
