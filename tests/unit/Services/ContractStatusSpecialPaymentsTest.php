<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Services\ConsumptionService;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v2.5.1 — Sonderzahlungen in der Tabelle „Verträge & Abschläge".
 *
 * Der Vertragsstatus trägt je Vertrag die Einzelposten (`special_payments`)
 * und das Netto aus Kundensicht (`special_payment_net`: erhalten positiv,
 * gezahlt negativ). Die Liste gibt es nur für Verbrauchsarten mit
 * Sonderzahlungen (seit v3.5.0 auch Wasser) — ihr Fehlen ist für die UI das
 * Signal, die Spalte nicht zu zeigen.
 */
#[CoversClass(ConsumptionService::class)]
final class ContractStatusSpecialPaymentsTest extends ServiceTestCase
{
    /**
     * v3.9.0 (V1) — Stand während des Vertragsjahres 2024: Der Saldo rechnet über
     * die laufende Abrechnungsperiode; danach (der Vertrag liefe als Verlängerung
     * weiter) gälte die Periode des neuen Jahres ohne diese Zahlungen.
     */
    private const TODAY = '2024-12-20';

    private function seedGasContract(array $specialPayments): array
    {
        $meter = $this->meters->create('gas', [
            'name' => 'Hauptzähler', 'installed_on' => '2024-01-01', 'initial_counter' => 1000.0,
        ]);
        $devId = $meter['devices'][0]['id'];
        $this->contracts->create('gas', [
            'meter_id' => $meter['id'], 'provider' => 'Werk', 'tariff_name' => 'Basis',
            'start' => '2024-01-01', 'end' => '2024-12-31',
            'working_prices'   => [['from' => '2024-01-01', 'ct_per_kwh' => 10.0]],
            'base_prices'      => [['from' => '2024-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 100.0]],
            'special_payments' => $specialPayments,
        ]);
        $readings = [];
        for ($m = 1; $m <= 13; $m++) {
            $date = $m <= 12 ? sprintf('2024-%02d-01', $m) : '2025-01-01';
            $readings[] = ['date' => $date, 'counter' => 1000.0 + ($m - 1) * 50.0, 'device_id' => $devId];
        }
        $this->setReadings('gas', $meter['id'], $readings);
        return $meter;
    }

    /**
     * v3.15.0 (#114, E74) — Der Vertrag beginnt mit seiner Abrechnungsperiode (2024): Wie im Abrechnungsjahr zählen und
     * stehen in der Liste nur die zusätzlichen Abschlagszahlungen. Bis v3.14 zählten hier auch die Rück- und die
     * Nachzahlung (Netto +65 €), in einem Vertrag, der vor der Periode begann, schon seit v3.9 nicht.
     */
    public function testStatusCarriesTheIndividualSpecialPaymentsAndTheNet(): void
    {
        $meter = $this->seedGasContract([
            ['date' => '2024-03-15', 'kind' => 'rueckzahlung_ohne', 'amount_eur' => 120.0, 'note' => 'Jahresabrechnung'],
            ['date' => '2024-11-01', 'kind' => 'abschlagszahlung',  'amount_eur' => 25.0, 'note' => 'freiwillig'],
            ['date' => '2024-09-01', 'kind' => 'nachzahlung_ohne',  'amount_eur' => 30.0],
            ['date' => '2024-05-02', 'kind' => 'abschlagszahlung',  'amount_eur' => 15.0],
        ]);
        $c = $this->consumption->contractStatus('gas', $meter, self::TODAY)['contracts'][0];

        self::assertArrayHasKey('special_payments', $c);
        self::assertCount(2, $c['special_payments'], 'nur die Abschlagszahlungen');
        self::assertSame(['date', 'kind', 'amount_eur', 'note'], array_keys($c['special_payments'][0]),
            'Einzelposten tragen genau die vier Felder für den Tooltip');
        self::assertSame(['2024-05-02', '2024-11-01'], array_column($c['special_payments'], 'date'), 'nach Datum sortiert');
        self::assertSame('abschlagszahlung', $c['special_payments'][1]['kind']);
        self::assertSame('freiwillig', $c['special_payments'][1]['note']);
        self::assertEqualsWithDelta(25.0, $c['special_payments'][1]['amount_eur'], 1e-9);

        // Netto aus Kundensicht: 15 + 25 gezahlt = −40; die Rück- und die Nachzahlung zählen nicht
        self::assertEqualsWithDelta(-40.0, $c['special_payment_net'], 1e-9);
        self::assertSame([2, 0.0, 0.0], [$c['special_payments_count'], (float)$c['special_refund_total'], (float)$c['special_surcharge_total']]);
    }

    public function testAmountsAreAlwaysPositiveInTheList(): void
    {
        // Die Richtung steckt in `kind`; ein negativ erfasster Betrag darf die
        // Tooltip-Zeile nicht mit doppeltem Vorzeichen versehen.
        // v3.15.0 (#114) — eine Abschlagszahlung (eine Nachzahlung zählt in der Periode nicht)
        $meter = $this->seedGasContract([
            ['date' => '2024-06-01', 'kind' => 'abschlagszahlung', 'amount_eur' => -40.0],
        ]);
        $c = $this->consumption->contractStatus('gas', $meter, self::TODAY)['contracts'][0];
        self::assertEqualsWithDelta(40.0, $c['special_payments'][0]['amount_eur'], 1e-9);
        self::assertEqualsWithDelta(-40.0, $c['special_payment_net'], 1e-9, 'gezahlt zählt negativ');
    }

    public function testContractWithoutSpecialPaymentsHasAnEmptyList(): void
    {
        $meter = $this->seedGasContract([]);
        $c = $this->consumption->contractStatus('gas', $meter, self::TODAY)['contracts'][0];
        self::assertSame([], $c['special_payments']);
        self::assertEqualsWithDelta(0.0, $c['special_payment_net'], 1e-9);
    }

    public function testWaterStatusCarriesTheSpecialPaymentsLikeGas(): void
    {
        // v3.5.0 (GitHub #34) — bis v3.4 hieß dieser Test
        // testWaterStatusHasNoSpecialPaymentsField und hielt genau den Fehler
        // fest: Wasser kannte keine Sonderzahlungen, das Feld fehlte, die
        // Spalte entfiel. Die Wasserabrechnung endet aber wie jede andere mit
        // einer Nach- oder Rückzahlung.
        $meter = $this->meters->create('wasser', [
            'name' => 'Wasserzähler', 'installed_on' => '2024-01-01', 'initial_counter' => 0.0,
        ]);
        $this->contracts->create('wasser', [
            'meter_id' => $meter['id'], 'provider' => 'Stadt', 'tariff_name' => 'Wasser',
            'start' => '2024-01-01', 'end' => null,
            'special_payments' => [['date' => '2024-03-15', 'kind' => 'nachzahlung_ohne', 'amount_eur' => 35.0, 'note' => 'Abrechnung']],
        ]);
        $c = $this->consumption->contractStatus('wasser', $meter)['contracts'][0];
        self::assertArrayHasKey('special_payments', $c);
        self::assertSame(['date', 'kind', 'amount_eur', 'note'], array_keys($c['special_payments'][0]));
        self::assertEqualsWithDelta(-35.0, $c['special_payment_net'], 1e-9, 'gezahlt zählt negativ');
    }

    public function testFeedInStatusHasNoSpecialPaymentsField(): void
    {
        // Die Einspeisung kennt keine Sonderzahlungen — das Feld fehlt, die
        // Spalte entfällt.
        $meter = $this->meters->create('pv_einspeisung', [
            'name' => 'Einspeisung', 'installed_on' => '2024-01-01', 'initial_counter' => 0.0,
        ]);
        $this->contracts->create('pv_einspeisung', [
            'meter_id' => $meter['id'], 'provider' => 'Netz', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 8.0]],
        ]);
        $c = $this->consumption->contractStatus('pv_einspeisung', $meter)['contracts'][0];
        self::assertArrayNotHasKey('special_payments', $c);
    }
}
