<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\CsvExportService;
use Energietracker\Services\EvChargingReportService;
use Energietracker\Services\TemperatureService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.1.0 (Paket H6, MKT-14) — Ladestrom-Nachweis für den Dienstwagen
 * (BMF-Schreiben vom 11.11.2025).
 */
#[CoversClass(EvChargingReportService::class)]
final class EvChargingReportTest extends ServiceTestCase
{
    private string $house;
    private string $wallbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->house = (string)$this->meters->defaultId('strom');
        $this->wallbox = (string)$this->meters->create('strom', ['name' => 'Wallbox', 'installed_on' => '2024-12-01',
            'parent_meter_id' => $this->house, 'role' => 'ev_charger'])['id'];
        $dev = fn(string $m) => $this->meters->get('strom', $m)['devices'][0]['id'];
        $all = [];
        foreach ([[$this->house, 500.0], [$this->wallbox, 250.0]] as [$m, $perMonth]) {
            for ($i = 0; $i <= 12; $i++) {
                $all[] = ['id' => "r_{$m}_$i", 'meter_id' => $m, 'device_id' => $dev($m), 'date' => date('Y-m-d', (int)strtotime("2025-01-01 +$i months")),
                          'counter' => $perMonth * $i, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        $this->store->write('strom/readings.json', $all);
    }

    private function service(): EvChargingReportService
    {
        return new EvChargingReportService($this->meters, $this->readings, $this->consumption, $this->settings, $this->i18n);
    }

    private function contract(): void
    {
        $this->contracts->create('strom', ['meter_id' => $this->house, 'provider' => 'A', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0], ['from' => '2025-02-15', 'ct_per_kwh' => 40.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]]]);
    }

    /** Vertragspreis des Elternzählers, Grundpreis nach kWh-Anteil; Preiswechsel mitten im Monat tagesgenau. */
    public function testContractPriceWithProRataStandingCharge(): void
    {
        $this->contract();
        $r = $this->service()->report($this->wallbox, 2025, 'contract');
        self::assertSame($this->house, $r['payer_meter_id']);
        $rows = array_column($r['rows'], null, 'ym');
        self::assertEqualsWithDelta(250, $rows['2025-01']['kwh'], 0.01);
        self::assertEqualsWithDelta(30.0, $rows['2025-01']['price_ct'], 0.001);
        self::assertEqualsWithDelta(6.0, $rows['2025-01']['base_share_eur'], 0.01, '12 € × 250/500');
        self::assertEqualsWithDelta(81.0, $rows['2025-01']['amount_eur'], 0.01);
        // Februar: 14 Tage 30 ct, 14 Tage 40 ct → 35 ct
        self::assertEqualsWithDelta(35.0, $rows['2025-02']['price_ct'], 0.001);
        self::assertEqualsWithDelta(250 * 0.35 + 6, $rows['2025-02']['amount_eur'], 0.01);
        self::assertSame(['date' => '2025-01-01', 'counter' => 0.0], $rows['2025-01']['first_reading']);
    }

    /**
     * v3.15.0 (B-03) — Der erste Arbeitspreis gilt erst ab 15.01.: Die Kosten des Januars zählen nur die 17 Tage mit Preis
     * (E22). Der Preis je kWh für die Wallbox ist der dieser Tage (30 ct), nicht die Kosten durch alle 500 kWh (16,45 ct).
     */
    public function testAPartialMonthWithoutPriceTakesThePriceOfTheDaysWithPrice(): void
    {
        $this->contracts->create('strom', ['meter_id' => $this->house, 'provider' => 'A', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-15', 'ct_per_kwh' => 30.0]]]);
        $rows = array_column($this->service()->report($this->wallbox, 2025, 'contract')['rows'], null, 'ym');
        self::assertEqualsWithDelta(30.0, $rows['2025-01']['price_ct'], 0.001);
        self::assertEqualsWithDelta(30.0, $rows['2025-02']['price_ct'], 0.001, 'ganzer Monat mit Preis wie bisher');
    }

    /** v3.2.0 — PV lädt hinter dem Hauszähler: Die Wallbox misst mehr als der Netzbezug, der Grundpreis zählt höchstens ganz. */
    public function testPvBehindTheMeterNeverChargesMoreThanTheWholeStandingCharge(): void
    {
        $dev = fn(string $m) => $this->meters->get('strom', $m)['devices'][0]['id'];
        $all = [];
        foreach ([[$this->house, 300.0], [$this->wallbox, 400.0]] as [$m, $perMonth]) {
            for ($i = 0; $i <= 2; $i++) {
                $all[] = ['id' => "r_{$m}_$i", 'meter_id' => $m, 'device_id' => $dev($m), 'date' => date('Y-m-d', (int)strtotime("2025-06-01 +$i months")),
                          'counter' => $perMonth * $i, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        $this->store->write('strom/readings.json', $all);
        $this->contract();
        $rows = array_column($this->service()->report($this->wallbox, 2025, 'contract')['rows'], null, 'ym');
        self::assertEqualsWithDelta(12.0, $rows['2025-06']['base_share_eur'], 0.01, 'nicht 12 € × 400/300');
    }

    /**
     * Spezifikation: 3.000 kWh mit der Pauschale 2026 (34 ct) = 1.020 €.
     * v3.5.0 — 2027: 32 ct (Destatis 61243-0001, 1. Hj. 2026: 32,14 ct, abgerundet);
     * 2028 steht erst nach dem 1. Halbjahr 2027 fest und fehlt — kein Vorjahreswert.
     */
    public function testFlatRate(): void
    {
        self::assertSame(34.0, EvChargingReportService::flatRate('DE', 2026));
        self::assertSame(32.0, EvChargingReportService::flatRate('DE', 2027));
        self::assertNull(EvChargingReportService::flatRate('DE', 2028), 'der Vorjahreswert gilt nicht weiter');
        self::assertNull(EvChargingReportService::flatRate('DE', 2025), 'die Pauschale je kWh gibt es erst seit 2026');
        self::assertNull(EvChargingReportService::flatRate('AT', 2026));
        self::assertSame(32.0, $this->service()->report($this->wallbox, 2027, 'flat')['flat_ct'], 'ohne eigenen Wert: Länderprofil');
        try {
            $this->service()->report($this->wallbox, 2028, 'flat');
            self::fail('Pauschale 2028 ist noch nicht veröffentlicht');
        } catch (LocalizedException $e) {
            self::assertSame('errors.evReport.flatMissing', $e->key);
            self::assertSame(['year' => 2028], $e->params);
        }
        // Die Meldung sagt, woher der Wert kommt und ab wann es ihn gibt — in jeder Sprache
        foreach (glob(dirname(__DIR__, 3) . '/public/locales/[a-z][a-z].json') ?: [] as $file) {
            $msg = (string)(json_decode((string)file_get_contents($file), true)['errors']['evReport']['flatMissing'] ?? '');
            self::assertStringContainsString('Destatis', $msg, basename($file));
            self::assertStringContainsString('2026', $msg, basename($file));
        }
        $r = $this->service()->report($this->wallbox, 2025, 'flat', 34.0);
        self::assertSame(34.0, $r['flat_ct']);
        self::assertEqualsWithDelta(3000, $r['total']['kwh'], 0.01);
        self::assertEqualsWithDelta(1020.0, $r['total']['amount_eur'], 0.01);
        self::assertEqualsWithDelta(1200.0, $this->service()->report($this->wallbox, 2025, 'flat', 40.0)['total']['amount_eur'], 0.01, 'eigene Pauschale');
        try {
            $this->service()->report($this->wallbox, 2025, 'flat');
            self::fail('Pauschale für 2025 gibt es nicht (bis 2025 galten Monatspauschalen)');
        } catch (LocalizedException $e) {
            self::assertSame('errors.evReport.flatMissing', $e->key);
        }
    }

    /**
     * v3.5.0 — Doku-Behauptungen brauchen Tests: Die Anleitung (DE und EN) nennt
     * jeden Jahreswert aus Countries::EV_FLAT_RATE_DE in ihrer Tabelle, und keinen
     * anderen. Kommt das nächste Jahr dazu, fällt die Anleitung hier auf.
     */
    public function testTheGuideNamesEveryFlatRate(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/anleitungen/ladestrom-nachweis.md', 'docs/en/anleitungen/ladestrom-nachweis.md'] as $rel) {
            $doc = (string)file_get_contents("$root/$rel");
            preg_match_all('/^\|\s*(20\d\d)\s*\|\s*(\d+) ct\/kWh\s*\|/m', $doc, $m, PREG_SET_ORDER);
            $named = [];
            foreach ($m as [, $y, $ct]) $named[(int)$y] = (float)$ct;
            self::assertSame(\Energietracker\Config\Countries::EV_FLAT_RATE_DE, $named, "$rel: Tabelle der Pauschalen weicht vom Länderprofil ab");
        }
    }

    public function testWithoutAPayingContractThereIsNoReport(): void
    {
        $this->expectException(LocalizedException::class);
        $this->service()->report($this->wallbox, 2025, 'contract');
    }

    public function testCsvHeaderIsFrozenAndPdfIsWritten(): void
    {
        $this->contract();
        $r = $this->service()->report($this->wallbox, 2025, 'contract');
        $csv = (new CsvExportService($this->consumption, $this->readings, $this->meters,
            new TemperatureService($this->store, $this->settings, new \Energietracker\Services\WeatherService()),
            new \Energietracker\Services\DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n))->evCharging($r);
        $lines = explode("\r\n", substr($csv, 3));
        self::assertSame('Monat;Zaehler-ID;kWh;Preis ct/kWh;Grundpreis-Anteil;Betrag;Methode', $lines[0]);
        self::assertSame("2025-01;{$this->wallbox};250;30;6;81;contract", $lines[1]);
        self::assertStringStartsWith('%PDF', $this->service()->pdf($r));
    }

    /**
     * v3.4.0 (F1025, Mangel 9) — Spaltenköpfe stießen zusammen
     * („Cent/kWhGrundpreis-Anteil“). Jetzt feste Spalten, Köpfe umbrochen: In
     * keiner Sprache überdecken sich Texte, nichts läuft über den Rand.
     */
    public function testPdfColumnsDoNotCollideInAnyLanguage(): void
    {
        $this->contract();
        foreach ($this->i18n->supported() as $lang) {
            $this->i18n->setLocale($lang);
            $pdf = $this->service()->pdf($this->service()->report($this->wallbox, 2025, 'contract'));
            self::assertSame([], \Energietracker\Tests\Support\PdfInspector::structureIssues($pdf), $lang);
            self::assertSame([], \Energietracker\Tests\Support\PdfInspector::boxIssues(
                \Energietracker\Tests\Support\PdfInspector::textBoxes($pdf), 595.28, 841.89, 48.0), $lang);
        }
    }
}
