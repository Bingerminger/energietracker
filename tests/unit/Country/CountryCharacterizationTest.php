<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Countries;
use Energietracker\Config\Rights;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\EvChargingReportService;
use Energietracker\Services\Inbox\InboxSchema;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 (N1027, W0) — Charakterisierung vor dem Umzug der deutschen Regeln in den Länderkern: Was die App heute
 * außerhalb Deutschlands tut, auch wo es deutsches Recht ist. Die Tests halten das heutige Verhalten fest, damit der
 * Umzug es nicht still ändert; eine gewollte Änderung (etwa ein Leck schließen) ändert den Test mit Begründung.
 * Die Nummern sind die Zeilen des Inventars der Vorklärung (Nr. 1, 22, 33, 35, 41, 45, 47). Nr. 46 (Links nur in
 * DE), Nr. 48 (Empfehlung Sonderkündigung nur in DE) und Nr. 49 (Rechtssätze im Jahresbericht nur in DE) halten
 * SeriesImportAndReferenceTest, BillServiceTest und ReportAdviceServiceTest schon.
 */
#[CoversNothing]
final class CountryCharacterizationTest extends ServiceTestCase
{
    /** Nr. 1 — Ein unbekannter Code bekommt das deutsche Profil, aber keine Rechte-Regeln (uneinheitlich, bewusst so). */
    public function testAnUnknownCodeGetsTheGermanProfileButNoRules(): void
    {
        $de = Countries::get('DE');
        $xx = Countries::get('XX');
        self::assertSame('XX', $xx['code']);
        unset($de['code'], $xx['code']);
        self::assertSame($de, $xx, 'Profil wie DE');
        self::assertSame('behg', Countries::co2Scheme('XX'));
        self::assertSame('geg', Countries::efficiencyScale('XX'));
        self::assertSame(34.0, EvChargingReportService::flatRate('XX', 2026), 'Pauschale aus dem DE-Profil');
        self::assertFalse(Rights::supports('XX'), 'aber keine Rechte-Regeln');
        self::assertNull(Countries::billDeadlineDays('XX', 'strom'), 'und keine Rechnungsfrist');
        self::assertFalse(Countries::exists('XX'));
    }

    /**
     * Nr. 22 — Die Laufzeitwarnung nennt deutsches Recht (§ 309 Nr. 9 BGB, § 32 AVBFernwärmeV). Bis v3.14 kam sie auch in
     * Österreich; seit v3.15.0 nur in Deutschland (gewollte Änderung, Entscheidung P2-F1 b / E11): beim Anlegen und beim
     * Ändern eines Vertrags.
     */
    public function testTheTermWarningOnlyInGermany(): void
    {
        $this->settings->set(['country' => 'AT']);
        $input = ['meter_id' => (string)$this->meters->defaultId('strom'), 'provider' => 'A', 'tariff_name' => 'T', 'start' => '2025-01-01',
            'min_term_end' => '2027-03-31', 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]]];
        $c = $this->contracts->create('strom', $input);
        self::assertArrayNotHasKey('warnings', $c, 'Österreich: kein Hinweis mit deutschem Recht');
        self::assertArrayNotHasKey('warnings', $this->contracts->update('strom', (string)$c['id'], ['min_term_end' => '2027-06-30']));
        $this->settings->set(['country' => 'DE']);
        self::assertSame(['term_over_24_months'], $this->contracts->update('strom', (string)$c['id'], ['min_term_end' => '2027-03-31'])['warnings']);
        self::assertSame(['term_over_24_months'], $this->contracts->create('strom', ['start' => '2025-02-01'] + $input)['warnings']);
    }

    /**
     * Nr. 35 — Die Fristen der Nebenkostenabrechnung (§ 556 Abs. 3 BGB) standen bis v3.14 auch in Österreich unter
     * „Zu tun“ (Kalender, Home Assistant); seit v3.15.0 nur in Deutschland (gewollte Änderung, Entscheidung P2-F1 b / E11).
     */
    public function testTheTenancyDeadlinesOnlyInGermany(): void
    {
        $this->settings->set(['wohnverhaeltnis' => 'miete', 'country' => 'DE']);
        $ten = new TenancyService($this->store, $this->meters, $this->i18n);
        $t = $ten->create(['start' => '2020-01-01', 'billing_anchor' => '01-01', 'label' => 'Wohnung']);
        $agenda = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n),
            new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
                new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
                new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n),
            $this->i18n, $ten);
        $of = fn(string $kind, string $today) => array_column(array_values(array_filter($agenda->events(400, $today), fn($e) => $e['kind'] === $kind)), 'date');
        self::assertSame(['2026-12-31'], $of('tenancy_statement_due', '2026-03-01'), 'Deutschland: Ende des Zeitraums + 1 Jahr');
        $this->settings->set(['country' => 'AT']);
        self::assertSame([], $of('tenancy_statement_due', '2026-03-01'), 'Österreich: keine Frist nach deutschem Recht');
        $ten->createStatement($t['id'], ['period_from' => '2025-01-01', 'period_to' => '2025-12-31', 'received_on' => '2026-04-20',
            'total_cost_eur' => 1, 'prepaid_eur' => 1]);
        self::assertSame([], $of('objection_deadline', '2026-05-01'), 'Österreich: keine Einwendungsfrist');
        $this->settings->set(['country' => 'DE']);
        self::assertSame(['2027-04-20'], $of('objection_deadline', '2026-05-01'), 'Deutschland: Zugang + 1 Jahr');
    }

    /** Nr. 33 — Der Posteingang kennt als Steuerzeile nur die deutschen Wörter (Anweisung an die KI, Text unverändert). */
    public function testTheInboxKnowsOnlyGermanTaxLines(): void
    {
        $part = (new \ReflectionClassConstant(InboxSchema::class, 'PRICE_PART'))->getValue();
        self::assertSame(['energiesteuer', 'stromsteuer', 'erdgassteuer'], $part['hints']['energy_tax']);
    }

    /** Nr. 41 — Börsenpreise tragen 19 % Umsatzsteuer, auch außerhalb Deutschlands (ohne Satz am Angebot). */
    public function testMarketPricesAddTheGermanVatEverywhere(): void
    {
        self::assertSame(19.0, MarketPriceService::DEFAULT_VAT_PCT);
        $this->settings->set(['country' => 'AT']);
        self::assertSame(19.0, MarketPriceService::vatPctOf([]), 'kein Land im Spiel');
        self::assertSame(20.0, MarketPriceService::vatPctOf([['price_model' => 'dynamic', 'dynamic' => ['vat_pct' => 20]]]), 'der Satz am Angebot geht vor');
    }

    /** Nr. 45 — Die Warmwasserwärme nach HeizkostenV § 9 Abs. 2 rechnet auch in Österreich. */
    public function testWarmWaterHeatIgnoresTheCountry(): void
    {
        $id = (string)$this->meters->defaultId('wasser');
        $this->setReadings('wasser', $id, [['date' => '2025-01-01', 'counter' => 100], ['date' => '2025-02-01', 'counter' => 103.1]]);
        $this->meters->update('wasser', $id, ['role' => 'warm']);
        $this->settings->set(['warmwasser_temp_c' => 55, 'country' => 'AT']);
        $rows = $this->consumption->forMeter('wasser', $this->meters->get('wasser', $id));
        self::assertSame(ConsumptionService::dhwKwh($rows[0]['m3'], 55), $rows[0]['dhw_kwh']);
        self::assertSame(337.5, ConsumptionService::dhwKwh(3.0, 55), 'Q = 2,5 · V · (t − 10)');
    }

    /** Nr. 47 — Hinweis „negative Preise“ für Anlagen ab dem 25.02.2025 (§ 51 EEG), nur in Deutschland. */
    public function testTheNegativePriceHintStartsOnTheTwentyFifthOfFebruaryAndOnlyInGermany(): void
    {
        $hints = function (string $commissioned, string $country): array {
            // direkt in die Datei: Die Einstellungen nehmen einen unbekannten Code nicht an (ein Altbestand schon)
            $this->store->write('settings.json', ['country' => $country] + (array)$this->store->read('settings.json', []));
            foreach ($this->meters->list('pv_erzeugung') as $m) $this->meters->update('pv_erzeugung', (string)$m['id'], ['commissioned_on' => $commissioned]);
            return (new PvSummaryService($this->consumption, $this->settings))->compute()['hints'];
        };
        $gen = (string)$this->meters->defaultId('pv_erzeugung');
        $dev = $this->meters->get('pv_erzeugung', $gen)['devices'][0]['id'];
        $this->setReadings('pv_erzeugung', $gen, [['date' => '2025-01-01', 'counter' => 0, 'device_id' => $dev],
            ['date' => '2025-02-01', 'counter' => 100, 'device_id' => $dev], ['date' => '2025-03-01', 'counter' => 220, 'device_id' => $dev]]);
        self::assertSame([], $hints('2025-02-24', 'DE'), 'Tag vor der Grenze');
        self::assertSame(['negative_prices'], $hints('2025-02-25', 'DE'), 'am Tag der Grenze');
        self::assertSame([], $hints('2025-02-25', 'AT'), 'nur in Deutschland');
        self::assertSame(['negative_prices'], $hints('2025-02-25', 'XX'),
            'ein gespeicherter unbekannter Code liest sich als Vorgabe DE (die Einstellungen prüfen beim Lesen)');
        self::assertSame('DE', $this->settings->get('country'));
    }
}
