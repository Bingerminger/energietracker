<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\DynamicTariffService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\TariffComparisonService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B4, #88, E56) — „Lohnt sich ein dynamischer Tarif?“ mit Handrechnung.
 *
 * Haushalt (erfunden): 250 kWh je Monat 2025, Vertrag 30 ct und 12 €/Monat (87 € je Monat). Angebot: Aufschlag 15 ct
 * brutto, Grundpreis 10 €/Monat, USt 19 %. Monatsmittel der Börse 10 ct außer Juli (kein Preis). Eigene Viertelstunden:
 *  - Januar (Stundenpreise, vor dem 01.10.2025): 00–12 Uhr 5 ct, 12–24 Uhr 15 ct, Verbrauch nachmittags doppelt so hoch
 *    → gewichtet (5 + 2 × 15) ÷ 3 = 11,6667 ct, Profilfaktor 1,1667;
 *  - November (Viertelstundenpreise): 8 ct und 12 ct, Verbrauch gleich → 10 ct, Profilfaktor 1.
 * Je Monat: 250 kWh × (p × 1,19 + 15) ÷ 100 + 10 €.
 *  - Januar 11,6667 ct → 28,8833 ct → 82,2083 €; November 10 ct → 26,9 ct → 77,25 €;
 *  - neun Monate mit Monatsmittel → je 77,25 € (Band bis Faktor 1,1667: je 82,2083 €).
 * Summe elf Monate: 854,7083 € (Spanne 854,7083 bis 899,3333 €); tatsächlich 11 × 87 = 957 €.
 * Messsystem (Gerät unbekannt, 3 000 kWh/Jahr): Obergrenze 30 €/Jahr → 11/12 = 27,50 €, unteres Ende 0 €; Einbau auf
 * Wunsch einmalig bis 100 € im oberen Ende.
 * Unterschied (dynamisch − tatsächlich): 854,71 + 27,50 − 957 = −74,79 € (spart), Spanne −102,29 € bis +69,83 €.
 */
#[CoversClass(DynamicTariffService::class)]
#[CoversClass(FlexibilityService::class)]
final class DynamicTariffServiceTest extends ServiceTestCase
{
    private string $meterId;
    private string $dynId;
    private string $realId;
    private IntervalService $intervals;
    private MarketPriceService $market;
    private FlexibilityService $flex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('strom', [[
            'id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $rows = [];
        for ($m = 0; $m <= 12; $m++) {
            $rows[] = ['date' => date('Y-m-d', (int)strtotime("2025-01-01 +$m months")), 'counter' => 250.0 * $m, 'device_id' => 'd1'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
        $this->realId = (string)$this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'A', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]]])['id'];
        $this->dynId = (string)$this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'B', 'start' => '2025-01-01',
            'is_shadow' => true, 'shadow_label' => 'Dynamisch', 'price_model' => 'dynamic',
            'dynamic' => ['markup_ct_per_kwh' => '15', 'base_eur_month' => 10, 'vat_pct' => 19]])['id'];
        $this->intervals = new IntervalService($this->store, $this->settings);
        $this->market = new MarketPriceService($this->store, $this->i18n, null, $this->intervals);
        $this->flex = new FlexibilityService($this->intervals, $this->meters, $this->contracts);
        $this->market->importCsv(implode("\n", array_map(fn($m) => sprintf('2025-%02d;100', $m), [1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 12])));
    }

    /** Ein Monat Viertelstunden: Preis und Verbrauch je Tageshälfte (Ortszeit), Verbrauch auf 250 kWh normiert. */
    private function quarterHours(string $ym, float $pAm, float $pPm, float $eAm, float $ePm): void
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $start = new \DateTimeImmutable("$ym-01 00:00", $tz);
        $from = $start->getTimestamp();
        $to = $start->modify('+1 month')->getTimestamp();
        $e = []; $p = [];
        for ($t = $from; $t < $to; $t += 900) {
            $am = (int)(new \DateTimeImmutable('@' . $t))->setTimezone($tz)->format('G') < 12;
            $e[$t] = $am ? $eAm : $ePm;
            $p[$t] = $am ? $pAm : $pPm;
        }
        $scale = 250 / array_sum($e);
        $this->intervals->mergeEnergy('strom', $this->meterId, array_map(fn($v) => $v * $scale, $e), 'test');
        $this->intervals->mergePrices($p, 'smard');
    }

    private function service(): DynamicTariffService
    {
        return new DynamicTariffService($this->consumption, $this->contracts, $this->meters, $this->market, $this->flex, $this->settings);
    }

    public function testHandCalculationWithOwnQuarterHours(): void
    {
        $this->quarterHours('2025-01', 5.0, 15.0, 1.0, 2.0);
        $this->quarterHours('2025-11', 8.0, 12.0, 1.0, 1.0);
        $r = $this->service()->check($this->meterId, '2026-01-15');
        self::assertSame(['from' => '2025-01', 'to' => '2025-12', 'months' => 12], $r['period']);
        self::assertSame('2025-10-01', $r['quarter_hour_from']);
        self::assertSame('Bundesnetzagentur | SMARD.de (CC BY 4.0)', $r['attribution']);
        self::assertCount(1, $r['offers']);
        $o = $r['offers'][0];
        $by = array_column($o['months'], null, 'ym');
        self::assertSame('own', $by['2025-01']['basis']);
        self::assertSame(60, $by['2025-01']['resolution'], 'vor dem 01.10.2025: Stundenpreis');
        self::assertEqualsWithDelta(11.667, $by['2025-01']['spot_ct'], 0.001);
        self::assertEqualsWithDelta(1.167, $by['2025-01']['profile_factor'], 0.001);
        self::assertEqualsWithDelta(82.21, $by['2025-01']['dynamic_eur'], 0.005);
        self::assertSame(15, $by['2025-11']['resolution'], 'ab dem 01.10.2025: Viertelstundenpreis');
        self::assertEqualsWithDelta(77.25, $by['2025-11']['dynamic_eur'], 0.005);
        self::assertSame('month_mean', $by['2025-03']['basis']);
        self::assertEqualsWithDelta(77.25, $by['2025-03']['dynamic_eur_low'], 0.005);
        self::assertEqualsWithDelta(82.21, $by['2025-03']['dynamic_eur_high'], 0.005);
        self::assertSame('missing', $by['2025-07']['basis']);
        self::assertSame(['2025-07'], $o['missing_months']);
        self::assertSame(['own' => 2, 'month_mean' => 9, 'previous_year' => 0, 'missing' => 1, 'no_real' => 0], $o['counts']);
        self::assertSame('own_band', $o['profile']);
        self::assertEqualsWithDelta(1.1667, $o['profile_band']['high'], 0.0001);
        self::assertSame(1.0, $o['profile_band']['low']);

        $t = $o['totals'];
        self::assertSame(11, $t['months']);
        self::assertEqualsWithDelta(957.0, $t['real_eur'], 0.005);
        self::assertEqualsWithDelta(854.71, $t['dynamic_eur'], 0.005);
        self::assertEqualsWithDelta(854.71, $t['dynamic_eur_low'], 0.005);
        self::assertEqualsWithDelta(899.33, $t['dynamic_eur_high'], 0.005);
        self::assertSame('cap', $t['metering_basis']);
        self::assertEqualsWithDelta(27.5, $t['metering_eur'], 0.005);
        self::assertSame(0.0, $t['metering_eur_low']);
        self::assertSame(100.0, $t['one_off_eur']);
        self::assertEqualsWithDelta(-74.79, $t['delta_eur'], 0.005);
        self::assertEqualsWithDelta(-102.29, $t['delta_eur_low'], 0.005);
        self::assertEqualsWithDelta(69.83, $t['delta_eur_high'], 0.005);
        self::assertSame(['case' => 'imsys_optional', 'cap_eur' => 30.0, 'current_cap_eur' => 0.0, 'rule' => 'de.msbg.30',
            'extra_eur_year' => 30.0, 'one_off_eur' => 100.0, 'device' => null, 'kwh_year' => 3000.0], $r['metering']);
    }

    /** Lektion 128: dieselbe Summe wie die Zeile des Angebots im Rückblick (gleiche Monate, gleicher gewichteter Preis). */
    public function testSameSumAsTheRetrospective(): void
    {
        $this->quarterHours('2025-01', 5.0, 15.0, 1.0, 2.0);
        $card = $this->service()->check($this->meterId, '2026-01-15')['offers'][0]['totals'];
        $r = (new TariffComparisonService($this->consumption, $this->contracts, $this->meters, $this->i18n, $this->market, $this->flex))
            ->compare('strom', $this->meterId, 2025);
        $row = array_values(array_filter($r['rows'], fn($x) => $x['contract_id'] === $this->dynId))[0];
        self::assertSame($row['total_eur'], $card['dynamic_eur']);
        self::assertSame($row['months_covered'], $card['months']);
        self::assertSame(1, $row['dynamic_profile_months']);
        // nur ein eigener Monat (Faktor 1,1667): das Band schließt „gleichmäßig“ (1) trotzdem ein
        $band = $this->service()->check($this->meterId, '2026-01-15')['offers'][0]['profile_band'];
        self::assertSame(['low' => 1.0, 'high' => 1.1667, 'months' => 1], $band);
    }

    /** Monate ohne abgerechneten Betrag (Vertrag erst ab März): genannt, nicht gezählt. */
    public function testMonthsWithoutBillAreNamedAndNotCounted(): void
    {
        $this->contracts->update('strom', $this->realId, ['start' => '2025-03-01',
            'working_prices' => [['from' => '2025-03-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-03-01', 'eur_per_month' => 12.0]]]);
        $o = $this->service()->check($this->meterId, '2026-01-15')['offers'][0];
        self::assertSame(['2025-01', '2025-02'], $o['no_real_months']);
        self::assertSame(2, $o['counts']['no_real']);
        self::assertSame(9, $o['totals']['months'], '12 − Juli (kein Preis) − Januar, Februar (keine Rechnung)');
        self::assertEqualsWithDelta(9 * 87.0, $o['totals']['real_eur'], 0.005);
    }

    /** Über 6 000 kWh im Jahr: Pflichtfall mit Obergrenze 40 €, kein Einmalbetrag für den Einbau auf Wunsch. */
    public function testAboveSixThousandKwhNoOneOff(): void
    {
        $rows = [];
        for ($m = 0; $m <= 12; $m++) {
            $rows[] = ['date' => date('Y-m-d', (int)strtotime("2025-01-01 +$m months")), 'counter' => 600.0 * $m, 'device_id' => 'd1'];
        }
        $this->setReadings('strom', $this->meterId, $rows);
        $m = $this->service()->check($this->meterId, '2026-01-15')['metering'];
        self::assertSame('imsys_6000', $m['case']);
        self::assertSame(40.0, $m['extra_eur_year']);
        self::assertSame(0.0, $m['one_off_eur']);
    }

    /** Ohne eigene Viertelstunden: Monatsmittel, kein Band (Tagesverlauf unbekannt), Spanne nur aus dem Messsystem. */
    public function testWithoutQuarterHoursTheProfileIsUnknown(): void
    {
        $o = $this->service()->check($this->meterId, '2026-01-15')['offers'][0];
        self::assertSame('unknown', $o['profile']);
        self::assertNull($o['profile_band']);
        self::assertSame(11, $o['counts']['month_mean']);
        self::assertEqualsWithDelta(11 * 77.25, $o['totals']['dynamic_eur'], 0.005);
        self::assertSame($o['totals']['dynamic_eur'], $o['totals']['dynamic_eur_high']);
    }

    /** Nur Börsenpreise je Viertelstunde (ohne eigenen Verbrauch) für einen Monat: 8 ct, von 17 bis 21 Uhr 20 ct. */
    private function pricesOnly(string $ym, float $p, float $pEvening): void
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $start = new \DateTimeImmutable("$ym-01 00:00", $tz);
        $slots = [];
        for ($t = $start->getTimestamp(); $t < $start->modify('+1 month')->getTimestamp(); $t += 900) {
            $h = (int)(new \DateTimeImmutable('@' . $t))->setTimezone($tz)->format('G');
            $slots[$t] = $h >= 17 && $h < 21 ? $pEvening : $p;
        }
        $this->intervals->mergePrices($slots, 'smard');
    }

    /**
     * E80 — beide Lastformen an einem Monat von Hand (Februar 2025, 28 Tage, ohne Zeitumstellung): je Tag 80 Viertelstunden
     * zu 8 ct, 16 (17 bis 21 Uhr) zu 20 ct.
     *  - „gleichmäßig“: (80 × 8 + 16 × 20) ÷ 96 = 960 ÷ 96 = 10 ct (gleich dem Monatsmittel);
     *  - „abends doppelt“: (80 × 8 + 2 × 16 × 20) ÷ (80 + 32) = 1 280 ÷ 112 = 11,4286 ct.
     */
    public function testBothLoadShapesByHand(): void
    {
        $this->pricesOnly('2025-02', 8.0, 20.0);
        $s = $this->flex->shapePrices('2025-01', '2025-03', DynamicTariffService::EVENING_FROM_MINUTE, DynamicTariffService::EVENING_TO_MINUTE,
            DynamicTariffService::EVENING_WEIGHT);
        self::assertSame(['coverage' => 1.0, 'flat_ct' => 10.0, 'evening_ct' => 11.4286], $s['2025-02']);
        self::assertSame(['coverage' => 0.0, 'flat_ct' => null, 'evening_ct' => null], $s['2025-01'], 'ohne Preise keine Form');
        self::assertSame(['coverage' => 0.0, 'flat_ct' => null, 'evening_ct' => null], $s['2025-03']);
        // die Formen sind benannt und fest: 17 bis 21 Uhr, doppelt
        self::assertSame([1020, 1260, 2.0], [DynamicTariffService::EVENING_FROM_MINUTE, DynamicTariffService::EVENING_TO_MINUTE, DynamicTariffService::EVENING_WEIGHT]);
    }

    /**
     * E80 — ohne eigene Viertelstunden: der Februar (Viertelstundenpreise geladen) liegt zwischen „gleichmäßig“ (10 ct →
     * 77,25 €) und „abends doppelt“ (11,4286 ct → 250 × (11,4286 × 1,19 + 15) ÷ 100 + 10 = 81,50 €); die übrigen zehn Monate
     * mit Monatsmittel bleiben ohne Band. Summe 849,75 €, oberes Ende 10 × 77,25 + 81,50 = 854,00 €.
     */
    public function testWithoutOwnQuarterHoursTheTwoLoadShapesMakeTheBand(): void
    {
        $this->pricesOnly('2025-02', 8.0, 20.0);
        $r = $this->service()->check($this->meterId, '2026-01-15');
        $o = $r['offers'][0];
        self::assertSame('shapes', $o['profile']);
        self::assertSame(['low' => 1.0, 'high' => 1.1429, 'months' => 1], $o['profile_band']);
        $feb = array_column($o['months'], null, 'ym')['2025-02'];
        self::assertSame('month_mean', $feb['basis']);
        self::assertEqualsWithDelta(1.1429, $feb['shape_factor'], 0.0001);
        self::assertEqualsWithDelta(77.25, $feb['dynamic_eur_low'], 0.005);
        self::assertEqualsWithDelta(81.50, $feb['dynamic_eur_high'], 0.005);
        self::assertArrayNotHasKey('shape_factor', array_column($o['months'], null, 'ym')['2025-03']);
        self::assertEqualsWithDelta(849.75, $o['totals']['dynamic_eur'], 0.005);
        self::assertEqualsWithDelta(849.75, $o['totals']['dynamic_eur_low'], 0.005);
        self::assertEqualsWithDelta(854.00, $o['totals']['dynamic_eur_high'], 0.005);
        // Laden lohnt sich für die übrigen Monate des Zeitraums (auch den Juli ohne Monatsmittel)
        self::assertCount(11, $r['load_months']);
        self::assertSame('shapes', $r['load_for'], 'ohne eigene Viertelstunden');
        self::assertNotContains(['year' => 2025, 'month' => 2], $r['load_months']);
    }

    /** Messsystem: mME → 30 − 25 = 5 €/Jahr; iMSys → nichts; ein Betrag am Angebot gilt als Punktwert. */
    public function testMeteringByDeviceAndEnteredAmount(): void
    {
        $this->meters->update('strom', $this->meterId, ['metering_device' => 'mme']);
        $r = $this->service()->check($this->meterId, '2026-01-15');
        self::assertSame(5.0, $r['metering']['extra_eur_year']);
        self::assertEqualsWithDelta(5 * 11 / 12, $r['offers'][0]['totals']['metering_eur'], 0.005);

        $this->meters->update('strom', $this->meterId, ['metering_device' => 'imsys']);
        $r = $this->service()->check($this->meterId, '2026-01-15');
        self::assertSame(0.0, $r['metering']['extra_eur_year']);
        self::assertSame(0.0, $r['metering']['one_off_eur']);
        self::assertSame('none', $r['offers'][0]['totals']['metering_basis']);

        $this->contracts->update('strom', $this->dynId, ['dynamic' => ['markup_ct_per_kwh' => 15, 'base_eur_month' => 10, 'vat_pct' => 19, 'metering_eur_year' => '60']]);
        $t = $this->service()->check($this->meterId, '2026-01-15')['offers'][0]['totals'];
        self::assertSame('entered', $t['metering_basis']);
        self::assertSame(55.0, $t['metering_eur']);
        self::assertSame(55.0, $t['metering_eur_low']);
    }

    /** Monate mit eigenem Verbrauch, aber ohne Viertelstundenpreise: Kandidaten für den Knopf „Börsenpreise laden“. */
    public function testLoadMonthsListsOwnMonthsWithoutPrices(): void
    {
        $tz = new \DateTimeZone('Europe/Berlin');
        $from = (new \DateTimeImmutable('2025-02-01 00:00', $tz))->getTimestamp();
        $to = (new \DateTimeImmutable('2025-03-01 00:00', $tz))->getTimestamp();
        $e = [];
        for ($t = $from; $t < $to; $t += 900) $e[$t] = 0.1;
        $this->intervals->mergeEnergy('strom', $this->meterId, $e, 'test');
        $r = $this->service()->check($this->meterId, '2026-01-15');
        self::assertSame([['year' => 2025, 'month' => 2]], $r['load_months']);
        self::assertSame('own', $r['load_for']);
        self::assertSame('month_mean', array_column($r['offers'][0]['months'], null, 'ym')['2025-02']['basis']);
    }

    /** Nur Strom: eine andere Art antwortet `supported: false`, ohne Angebote und ohne Monate; Strom `supported: true`. */
    public function testOnlyElectricity(): void
    {
        $gas = $this->setMeterDevices('gas', [[
            'id' => 'g1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null,
        ]]);
        $r = $this->service()->check($gas, '2026-01-15', 'gas');
        self::assertFalse($r['supported']);
        self::assertSame([], $r['offers']);
        self::assertSame(0, $r['period']['months']);
        self::assertTrue($this->service()->check($this->meterId, '2026-01-15')['supported']);
    }

    /** Stichtag: nur volle Monate vor dem Stichtag, auch wenn spätere Ablesungen da sind. */
    public function testOnlyFullMonthsBeforeTheReferenceDay(): void
    {
        $r = $this->service()->check($this->meterId, '2025-07-10');
        self::assertSame(['from' => '2025-01', 'to' => '2025-06', 'months' => 6], $r['period']);
    }

    /** Ein Betrag für das Messsystem am Angebot wird geprüft und gespeichert; leer bleibt er weg (bisherige Angebote gleich). */
    public function testMeteringFieldIsStoredOnlyWhenGiven(): void
    {
        $c = $this->contracts->get('strom', $this->dynId);
        self::assertArrayNotHasKey('metering_eur_year', $c['dynamic']);
        $c = $this->contracts->update('strom', $this->dynId, ['dynamic' => ['markup_ct_per_kwh' => 15, 'metering_eur_year' => '12,5']]);
        self::assertSame(12.5, $c['dynamic']['metering_eur_year']);
        // Rundreise über die Sicherung: das Feld kommt unverändert zurück
        $backup = new \Energietracker\Services\BackupService($this->store, $this->i18n);
        $payload = $backup->export(false);
        $backup->import($payload, false, true);
        self::assertSame(12.5, $this->contracts->get('strom', $this->dynId)['dynamic']['metering_eur_year']);
        $this->expectException(\Energietracker\Support\LocalizedException::class);
        $this->contracts->update('strom', $this->dynId, ['dynamic' => ['metering_eur_year' => '-1']]);
    }

    /** @return list<string> Probleme, die der Import mit diesem Angebot meldet; leer: eingespielt */
    private function importWith(callable $change): array
    {
        $backup = new \Energietracker\Services\BackupService($this->store, $this->i18n);
        $payload = $backup->export(false);
        foreach ($payload['utilities']['strom']['contracts'] as &$c) if ($c['id'] === $this->dynId) $c = $change($c);
        unset($c);
        try {
            $backup->import($payload, false, true);
            return [];
        } catch (\Energietracker\Services\BackupInvalidException $e) {
            return array_column($e->problems, 'problem');
        }
    }

    /**
     * v3.15.0 — Eine Sicherung nimmt am dynamischen Angebot nur, was der Schreibweg nähme (ContractService::dynamicObject,
     * eine Regel für beide). Bis v3.14 spielte der Import einen Aufschlag von −5 ct oder ein dynamisches Modell an einem
     * echten Vertrag ohne Meldung ein.
     */
    public function testABackupTakesOnlyWhatTheWriteRouteWouldTake(): void
    {
        $set = fn(string $k, mixed $v) => fn(array $c) => ['dynamic' => [$k => $v] + $c['dynamic']] + $c;
        self::assertSame(['number:dynamic.markup_ct_per_kwh'], $this->importWith($set('markup_ct_per_kwh', -5)));
        self::assertSame(['number:dynamic.markup_ct_per_kwh'], $this->importWith($set('markup_ct_per_kwh', 'abc')));
        self::assertSame(['number:dynamic.base_eur_month'], $this->importWith($set('base_eur_month', 1000.01)));
        self::assertSame(['number:dynamic.vat_pct'], $this->importWith($set('vat_pct', 31)));
        self::assertSame(['number:dynamic.metering_eur_year'], $this->importWith($set('metering_eur_year', -5)));
        self::assertSame(['object:dynamic'], $this->importWith(fn(array $c) => ['dynamic' => 'viel'] + $c));
        self::assertSame(['value:price_model'], $this->importWith(fn(array $c) => ['price_model' => 'stündlich'] + $c));
        self::assertSame(['value:price_model'], $this->importWith(fn(array $c) => ['is_shadow' => false] + $c), 'dynamisch nur als Angebot');
        self::assertEqualsWithDelta(15.0, $this->contracts->get('strom', $this->dynId)['dynamic']['markup_ct_per_kwh'], 1e-9, 'nichts davon ist eingespielt');
    }

    /** Werte an den Grenzen und die Form älterer Versionen (ohne Messsystem, ohne Umsatzsteuer) gehen unverändert durch. */
    public function testOlderBackupsWithValidValuesComeBackUnchanged(): void
    {
        foreach ([['markup_ct_per_kwh' => 0, 'base_eur_month' => 0, 'vat_pct' => 0, 'weighting' => 'flat'],
                  ['markup_ct_per_kwh' => 100, 'base_eur_month' => 1000, 'vat_pct' => 30, 'weighting' => 'flat'],
                  ['markup_ct_per_kwh' => 19.4, 'base_eur_month' => 11.9, 'vat_pct' => 19, 'weighting' => 'flat'],
                  ['markup_ct_per_kwh' => 19.4, 'base_eur_month' => 11.9]] as $d) {
            self::assertSame([], $this->importWith(fn(array $c) => ['dynamic' => $d] + $c));
            self::assertSame(json_encode($d), json_encode($this->contracts->get('strom', $this->dynId)['dynamic']));
        }
        // Zahlen in Textform liest der Import wie der Schreibweg und speichert sie als Zahl
        self::assertSame([], $this->importWith(fn(array $c) => ['dynamic' => ['markup_ct_per_kwh' => '12,5', 'base_eur_month' => 10]] + $c));
        self::assertSame(12.5, $this->contracts->get('strom', $this->dynId)['dynamic']['markup_ct_per_kwh']);
    }
}
