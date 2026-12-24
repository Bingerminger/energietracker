<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\Rights\BillChecks;
use Energietracker\Services\RightsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (eeg2, L-EEG2-1 F7 A) — Prüfung „Messentgelt zu hoch“ mit der Tabelle ab 2027: Art. 4 Nr. 3 BGBl. 2026 I Nr. 426
 * ersetzt in § 30 Abs. 1 Nr. 4 MsbG „7 Kilowatt“ durch „2 Kilowatt“. Ein Haushalt mit intelligentem Messsystem, 3.000 kWh im
 * Jahr und PV mit 5 kW, 45 € brutto Messentgelt im Jahr (erfundene Zahlen). Von Hand:
 *   2026: 5 kW ist nicht „mehr als 7“ → keine Gruppe → optionaler Einbau 30 € → 15 € zu hoch
 *   2027: 5 kW ist „mehr als 2 bis 15“ → 50 € → passt
 *   01.07.2026–30.06.2027 (genau ein Jahr, 365 Tage): 184 Tage × 30 € + 181 Tage × 50 € = 14.570 → 14.570 ÷ 365 = 39,92 € im
 *   Jahr → 45 − 39,92 = 5,08 € zu hoch (über der Toleranz von 1 €); die Rechnung teilt am 01.01.2027.
 * Prüftag fest 01.02.2028.
 */
#[CoversClass(BillChecks::class)]
final class MeteringCap2027Test extends ServiceTestCase
{
    private const TODAY = '2028-02-01';

    private BillService $bills;
    private RightsService $rights;
    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['country' => 'DE']);
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $this->rights = new RightsService($this->settings, $this->i18n);
        $checks = new BillChecks($this->bills, $this->contracts, $this->meters, $this->readings, $this->consumption);
        $this->rights->register('metering_cap', fn(string $t, string $c): array => $checks->metering($t, $c));
        $this->meterId = $this->setMeterDevices('strom', [['id' => 'd1', 'serial' => 'S-1', 'installed_on' => '2020-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->meters->update('strom', $this->meterId, ['metering_device' => 'imsys', 'msb_basic' => true]);
        $this->meters->update('pv_einspeisung', $this->meters->defaultId('pv_einspeisung'), ['pv_kw' => 5]);
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Strom Musterstadt', 'start' => '2020-01-01',
            'working_prices' => [['from' => '2020-01-01', 'ct_per_kwh' => 30.0]]]);
    }

    /** @return list<array<string,mixed>> */
    private function findingsFor(string $from, string $to, float $eur): array
    {
        $this->store->write('strom/bills.json', []);
        $this->bills->create('strom', ['meter_id' => $this->meterId, 'kind' => 'annual', 'period_from' => $from, 'period_to' => $to,
            'issued_on' => date('Y-m-d', (int)strtotime("$to +20 days")), 'invoice' => ['energy_kwh' => 3000],
            'items' => [['label' => 'Messstellenbetrieb', 'amount_eur' => $eur, 'kind' => 'metering', 'basis' => 'gross']]]);
        return $this->rights->run('metering_cap', self::TODAY);
    }

    public function testFrom2027APvOfFiveKilowattIsInTheGroupAboveTwo(): void
    {
        $f = $this->findingsFor('2026-01-01', '2026-12-31', 45.0);
        self::assertCount(1, $f, '2026: optionaler Einbau, 30 €');
        self::assertSame(['imsys_optional', 30.0, 15.0, '2026-01-01'], [$f[0]['facts']['case'], $f[0]['facts']['cap_eur'], $f[0]['amount_eur'], $f[0]['facts']['table_from']]);
        self::assertSame([], $this->findingsFor('2027-01-01', '2027-12-31', 45.0), '2027: mehr als 2 bis 15 kW, 50 €');
        $f = $this->findingsFor('2027-01-01', '2027-12-31', 52.0);
        self::assertSame(['imsys_10000', 50.0, 2.0, 'de.msbg.30.1.4', '2027-01-01'],
            [$f[0]['facts']['case'], $f[0]['facts']['cap_eur'], $f[0]['amount_eur'], $f[0]['facts']['cap_rule'], $f[0]['facts']['table_from']]);
    }

    public function testABillAcrossTheTurnOfTheYearIsSplitOnTheFirstOfJanuary(): void
    {
        $f = $this->findingsFor('2026-07-01', '2027-06-30', 45.0);
        self::assertCount(1, $f);
        self::assertSame([365, 39.92, 45.0, 5.08, 'imsys_10000'], [$f[0]['facts']['checked_days'], $f[0]['facts']['cap_eur'], $f[0]['facts']['annual_eur'],
            $f[0]['amount_eur'], $f[0]['facts']['case']]);
    }
}
