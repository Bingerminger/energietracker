<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket N) — Einstellungen, die eine ältere Version oder der Backup-Import bis 3.13 als Text gespeichert hat
 * („15,5“), liest SettingsService::all() als die Zahl, die PATCH /api/settings speichern würde (numbersAsStored, dieselbe
 * Regel wie der Import). Streng beim Speichern, tolerant beim Lesen (Lektion 36). Die Datei bleibt, wie sie ist.
 *
 * Handrechnung (Heizgrenze „15,5“, Oktober 2025 mit 5 °C an jedem Tag): Gradtage 31 × (15,5 − 5) = 325,5. Bis v3.13 las
 * der Leser `(float)"15,5"`, also 15: 31 × 10 = 310.
 */
#[CoversClass(SettingsService::class)]
final class SettingsStoredAsTextTest extends ServiceTestCase
{
    private function storeSettings(array $values): void
    {
        $this->store->write('settings.json', array_merge((array)$this->store->read('settings.json', []), $values));
    }

    public function testANumberStoredAsTextIsReadAsTheNumberTheWriteRouteStores(): void
    {
        $this->storeSettings(['hdd_base_temp' => '15,5', 'latitude' => '51,34', 'co2_gas' => '201,5', 'forecast_months' => '18',
            'advance_due_day' => '15', 'location_name' => '123', 'weather_auto_fill' => false]);
        $raw = (string)json_encode($this->store->read('settings.json', []));
        $all = (new SettingsService($this->store))->all();
        self::assertSame([15.5, 51.34, 201.5, 18, 15], [$all['hdd_base_temp'], $all['latitude'], $all['co2_gas'], $all['forecast_months'], $all['advance_due_day']]);
        // eine Text-Einstellung bleibt Text, auch wenn sie wie eine Zahl aussieht
        self::assertSame('123', $all['location_name']);
        // dieselbe Zahl, die PATCH /api/settings speichert
        $patched = (new SettingsService($this->store))->numbersAsStored(['hdd_base_temp' => '15,5', 'forecast_months' => '18']);
        self::assertSame([$patched['hdd_base_temp'], $patched['forecast_months']], [$all['hdd_base_temp'], $all['forecast_months']]);
        // die Datei bleibt, wie sie ist
        self::assertSame($raw, (string)json_encode($this->store->read('settings.json', [])));
        // was die Prüfung abweist, gilt weiter mit der Vorgabe (storedProblems, unverändert)
        $this->storeSettings(['hdd_base_temp' => 'warm', 'co2_gas' => '9999999']);
        $all = (new SettingsService($this->store))->all();
        self::assertSame([SettingsService::defaultFor('hdd_base_temp'), SettingsService::defaultFor('co2_gas')], [$all['hdd_base_temp'], $all['co2_gas']]);
    }

    /** Die Rechnung liest die Zahl: Heizgrenze „15,5“ zählt 325,5 Gradtage im Oktober, nicht 310. */
    public function testTheCalculationUsesTheNumber(): void
    {
        $this->storeSettings(['hdd_base_temp' => '15,5', 'weather_auto_fill' => false]);
        $temps = [];
        for ($t = strtotime('2025-10-01 12:00'); $t <= strtotime('2025-11-30 12:00'); $t += 86400) {
            $temps[date('Y-m-d', $t)] = ['avg' => 5.0, 'min' => 1.0, 'max' => 9.0];
        }
        $this->store->write('temperatures.json', $temps);
        $m = $this->meters->create('gas', ['name' => 'Gas', 'installed_on' => '2025-10-01']);
        $dev = (string)$m['devices'][0]['id'];
        $this->store->write('gas/readings.json', [
            ['id' => 'r_n_1', 'meter_id' => $m['id'], 'date' => '2025-10-01', 'counter' => 1000.0, 'device_id' => $dev, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false],
            ['id' => 'r_n_2', 'meter_id' => $m['id'], 'date' => '2025-11-01', 'counter' => 1100.0, 'device_id' => $dev, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false],
        ]);
        $meter = $this->meters->get('gas', (string)$m['id']);
        $settings = new SettingsService($this->store);
        $consumption = new \Energietracker\Services\ConsumptionService($this->store, $this->meters, $this->readings, $this->contracts, $settings, $this->i18n,
            new \Energietracker\Services\RegressionService(), new \Energietracker\Services\DeliveryConsumptionService($this->store, $settings));
        self::assertSame(15.5, $consumption->hddBaseFor($meter));
        $oct = array_values(array_filter($consumption->forMeter('gas', $meter, null, '2025-12-02'), fn($r) => $r['ym'] === '2025-10'))[0];
        self::assertEqualsWithDelta(325.5, $oct['hdd'], 1e-9);
    }

    /**
     * Mit angehängter Übersetzung (wie in der App) läuft all() nicht in sich selbst: Der Fälligkeitstag „99“ bleibt im
     * Bestand stehen (TOLERANT_READ, geklemmt gelesen), die Prüfung in numbersAsStored() weist ihn ab, und ihre Meldung
     * bräuchte die Übersetzung, die selbst Einstellungen liest.
     */
    public function testReadingWithTheTranslatorAttachedDoesNotLoop(): void
    {
        $this->storeSettings(['hdd_base_temp' => '15,5', 'language' => 'de', 'advance_counting' => 'due_day', 'advance_due_day' => '99']);
        $s = new SettingsService($this->store);
        $s->attachI18n(new \Energietracker\Services\I18nService(dirname(__DIR__, 3) . '/public/locales', $s));
        self::assertSame(15.5, $s->all()['hdd_base_temp']);
        self::assertSame('99', $s->get('advance_due_day'), 'abgewiesen: bleibt, wie gespeichert');
        self::assertSame(31, $s->advanceDueDay(), 'geklemmt gelesen wie bisher');
    }
}
