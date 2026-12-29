<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\ContractService;
use Energietracker\Services\LetterService;
use Energietracker\Services\Para14aService;
use Energietracker\Services\Rights\BillChecks;
use Energietracker\Services\RightsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#149) — § 14a Modul 1 gilt ab seinem Eintrag und solange er einen Betrag hat, nicht schon, weil am Vertrag
 * irgendwann einer steht. Beginnt oder endet es im Zeitraum einer Rechnung, teilt die Prüfung des Messentgelts die Grenze nach
 * Tagen. Erfunden: Strom, intelligentes Messsystem, 4.000 kWh laut Rechnung 2026, Messentgelt 46 €; Grenze 30 €, mit einer
 * Vereinbarung nach § 14a 50 € (§ 30 MsbG).
 */
#[CoversClass(ContractService::class)]
#[CoversClass(BillChecks::class)]
#[CoversClass(Para14aService::class)]
final class Module1FromItsDayTest extends ServiceTestCase
{
    private const TODAY = '2027-02-01';

    private RightsService $rights;
    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->i18n->setLocale('de');
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $this->rights = new RightsService($this->settings, $this->i18n);
        $checks = new BillChecks($bills, $this->contracts, $this->meters, $this->readings, $this->consumption);
        $this->rights->register('metering_cap', fn(string $t, string $c): array => $checks->metering($t, $c));
        $this->meterId = $this->setMeterDevices('strom', [['id' => 'd1', 'serial' => 'S-1', 'installed_on' => '2024-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->meters->update('strom', $this->meterId, ['metering_device' => 'imsys', 'msb_basic' => true, 'role' => 'heat_pump']);
    }

    /** @param list<array{0:string,1:float}> $module1 ab wann, € im Jahr */
    private function contract(array $module1, array $more = []): string
    {
        return (string)$this->contracts->create('strom', $more + ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]],
            'grid_reduction' => array_map(fn($e) => ['from' => $e[0], 'eur_per_year' => $e[1]], $module1)])['id'];
    }

    private function bill(float $eur, float $kwh = 4000.0): void
    {
        (new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n))->create('strom', ['meter_id' => $this->meterId,
            'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'issued_on' => '2027-01-20', 'invoice' => ['energy_kwh' => $kwh],
            'items' => [['label' => 'Messstellenbetrieb', 'amount_eur' => $eur, 'kind' => 'metering']]]);
    }

    public function testTheModuleOnADay(): void
    {
        $c = ['grid_reduction' => [['from' => '2026-07-01', 'eur_per_year' => 110.0], ['from' => '2027-01-01', 'eur_per_year' => 0.0]]];
        self::assertNull(ContractService::gridModuleOf($c, '2026-06-30'), 'noch nicht');
        self::assertSame(1, ContractService::gridModuleOf($c, '2026-07-01'));
        self::assertSame(1, ContractService::gridModuleOf($c, '2026-12-31'));
        self::assertNull(ContractService::gridModuleOf($c, '2027-01-01'), 'mit 0 € beendet');
        self::assertNull(ContractService::gridModuleOf([], '2026-07-01'));
        self::assertSame(2, ContractService::gridModuleOf(['grid_module2' => true], '2020-01-01'), 'die Kennung hat kein Datum');
    }

    /**
     * Von Hand, 365 Tage: ab 01.10. 92 Tage mit 50 €, 273 mit 30 € → (4.600 + 8.190) ÷ 365 = 35,04 €; bis 30.06. 181 Tage
     * mit 50 €, 184 mit 30 € → (9.050 + 5.520) ÷ 365 = 39,92 €.
     *
     * @return array<string, array{0: list<array{0:string,1:float}>, 1: ?float, 2: ?float, 3: ?int}> Modul 1, Grenze, zu viel, Tage mit Modul 1
     */
    public static function modules(): array
    {
        return [
            'nie'                       => [[], 30.0, 16.0, null],
            'erst im nächsten Jahr'     => [[['2027-01-01', 110.0]], 30.0, 16.0, null],
            'seit 2026 mit 0 € beendet' => [[['2025-01-01', 110.0], ['2026-01-01', 0.0]], 30.0, 16.0, null],
            'das ganze Jahr'            => [[['2025-01-01', 110.0]], null, null, null],
            'ab dem ersten Tag'         => [[['2026-01-01', 110.0]], null, null, null],
            'ab 01.10.'                 => [[['2026-10-01', 110.0]], 35.04, 10.96, 92],
            'bis 30.06.'                => [[['2025-01-01', 110.0], ['2026-07-01', 0.0]], 39.92, 6.08, 181],
            'neuer Betrag im Jahr'      => [[['2025-01-01', 110.0], ['2026-07-01', 120.0]], null, null, null],
        ];
    }

    #[DataProvider('modules')]
    public function testTheCapOfTheMeteringChargeFollowsTheDays(array $module1, ?float $cap, ?float $over, ?int $days): void
    {
        $this->contract($module1);
        $this->bill(46.0);
        $f = $this->rights->run('metering_cap', self::TODAY);
        if ($cap === null) { self::assertSame([], $f); return; }
        self::assertCount(1, $f);
        self::assertSame([46.0, $cap, $over, $days !== null, 365], [$f[0]['facts']['annual_eur'], $f[0]['facts']['cap_eur'], $f[0]['amount_eur'], $f[0]['facts']['para_14a'], $f[0]['facts']['checked_days']]);
        self::assertSame($days, $f[0]['facts']['module_days'] ?? null);
        self::assertSame('de.msbg.30', $f[0]['facts']['cap_rule']);
        self::assertSame($days !== null, in_array('de.msbg.30.1.4', $f[0]['rules'], true), 'beide Fallgruppen nennen, wenn beide galten');
        self::assertSame($days !== null, str_contains($f[0]['text'], "an $days von 365 Tagen"), $f[0]['text']);
        self::assertStringContainsString($this->i18n->money($cap), $f[0]['text']);
        self::assertStringNotContainsString('{', $f[0]['text']);
    }

    /** Über 10.000 kWh gilt ohnehin die Grenze von 50 €: Der Beginn von Modul 1 ändert nichts und wird nicht erwähnt. */
    public function testWithoutADifferenceBetweenTheCapsNothingIsSplit(): void
    {
        $this->contract([['2026-10-01', 110.0]]);
        $this->bill(60.0, 12000.0);
        $f = $this->rights->run('metering_cap', self::TODAY)[0];
        self::assertSame([50.0, 10.0], [$f['facts']['cap_eur'], $f['amount_eur']]);
        self::assertArrayNotHasKey('module_days', $f['facts']);
        self::assertSame('rights.metering.textImsys', $f['text_key']);
    }

    /** Karte: Modul am Gerät heute; Vorbelegung und Werkstatt am Stichtag ihrer Rechnung (das nächste Jahr). */
    public function testCardAndWorkshopAskOnTheirOwnDay(): void
    {
        $id = $this->contract([['2027-01-01', 151.4]]);
        $p14 = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings);
        $card = $p14->evaluate([], '2026-12-15');
        self::assertSame([null, 2027, 151.4], [$card['devices'][0]['module'], $card['year'], $card['prefill']['module1_eur']['value']]);
        self::assertSame(1, $p14->evaluate([], '2027-01-01')['devices'][0]['module']);
        $w = $p14->workshopBasis('2026-12-15', $this->meterId);
        self::assertSame(['2027-01-01', 1, 1], [$w['on'], $w['household']['module'], $w['devices'][0]['module']]);
        // beendet: nicht mehr da, auch nicht mit 0 € vorbelegt
        $this->contracts->update('strom', $id, ['grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 151.4], ['from' => '2026-07-01', 'eur_per_year' => 0.0]]]);
        $w = $p14->workshopBasis('2026-12-15', $this->meterId);
        self::assertSame([null, null, null], [$w['household']['module'], $w['devices'][0]['module'], $w['module1']]);
        $card = $p14->evaluate([], '2026-12-15');
        self::assertSame([null, null], [$card['devices'][0]['module'], $card['prefill']['module1_eur']]);
    }

    /** Hängt das Gerät hinter dem Haushaltszähler, zählt dessen Vertrag am Stichtag. */
    public function testTheModuleOfTheParentMeter(): void
    {
        $all = $this->store->read('strom/meters.json', []);
        $all[0]['role'] = 'household';
        $all[] = ['id' => 'm_wb', 'name' => 'Wallbox', 'role' => 'ev_charger', 'parent_meter_id' => $this->meterId, 'created_at' => '2025-01-01', 'active' => true, 'devices' => $all[0]['devices']];
        $this->store->write('strom/meters.json', $all);
        $id = $this->contract([['2027-01-01', 151.4]]);
        $p14 = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings);
        self::assertSame(1, $p14->workshopBasis('2026-12-15', $this->meterId)['devices'][0]['parent_module']);
        $this->contracts->update('strom', $id, ['grid_reduction' => [['from' => '2028-01-01', 'eur_per_year' => 151.4]]]);
        self::assertNull($p14->workshopBasis('2026-12-15', $this->meterId)['devices'][0]['parent_module']);
    }

    /** Der Brief zum Befund nennt bei geteilter Grenze, wie sie zustande kommt; sonst bleibt er, wie er ist. */
    public function testTheLetterExplainsASplitCap(): void
    {
        $this->settings->set(['country' => 'DE']);
        $id = $this->contract([['2026-10-01', 110.0]]);
        $this->bill(46.0);
        $letters = new LetterService($this->rights, $this->contracts, $this->meters, new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n));
        $body = function () use ($letters): array {
            $f = $this->rights->run('metering_cap', self::TODAY)[0];
            return $letters->render(['finding_id' => $f['id'], 'sender' => ['Erika Mustermann', 'Musterweg 1', '12345 Musterstadt'], 'place' => 'Musterstadt'], self::TODAY)['model']['paragraphs'];
        };
        $split = $body();
        $text = str_replace("\u{00A0}", ' ', implode("\n", $split));
        self::assertStringContainsString('eine Obergrenze von 35,04 € im Jahr.', $text);
        self::assertStringContainsString('galt an 92 von 365 Tagen', $text);
        self::assertStringNotContainsString('[…]', $text);
        $this->contracts->update('strom', $id, ['grid_reduction' => []]);
        $plain = $body();
        $text = str_replace("\u{00A0}", ' ', implode("\n", $plain));
        self::assertCount(count($split) - 1, $plain);
        self::assertStringContainsString('eine Obergrenze von 30,00 € im Jahr.', $text);
        self::assertStringNotContainsString('von 365 Tagen', $text);
        self::assertStringNotContainsString('[…]', $text);
    }
}
