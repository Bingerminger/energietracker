<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Http\NotFoundException;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (W1, E58/E59) — Haushaltsrechnung an erfundenen Häusern: Gas mit PV, Heizöl, ohne Stromvertrag, und der
 * unordentliche Testhaushalt. Geprüft werden Beziehungen, die von keinem Datum abhängen, und eine Quelle für den
 * Ausgangsfall: Heute ist je Energieträger dasselbe wie in der Werkstatt je Zähler.
 */
#[CoversClass(ScenarioHousehold::class)]
final class ScenarioHouseholdTest extends ServiceTestCase
{
    private const TODAY = '2026-11-09';
    private const AVG = [1 => -1.0, 2 => 0.5, 3 => 4.0, 4 => 9.0, 5 => 14.0, 6 => 17.0, 7 => 19.0, 8 => 18.5, 9 => 14.5, 10 => 9.5, 11 => 4.5, 12 => 1.0];
    /** Erfundene Sonne je Monat (kWh). */
    private const SUN = [1 => 120, 2 => 210, 3 => 420, 4 => 610, 5 => 760, 6 => 820, 7 => 800, 8 => 700, 9 => 500, 10 => 300, 11 => 140, 12 => 90];

    private ScenarioService $svc;
    private ScenarioHousehold $hh;

    protected function setUp(): void
    {
        parent::setUp();
        $first = new \DateTimeImmutable(substr(self::TODAY, 0, 7) . '-01 -36 months');
        $temps = [];
        for ($d = $first; $d <= new \DateTimeImmutable(self::TODAY . ' +1 year'); $d = $d->modify('+1 day')) {
            $avg = self::AVG[(int)$d->format('n')];
            $temps[$d->format('Y-m-d')] = ['avg' => $avg, 'min' => $avg - 3, 'max' => $avg + 3];
        }
        $this->store->write('temperatures.json', $temps);
        $this->store->write('settings.json', ['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 1.0]],
            'active_utilities' => ['gas', 'strom', 'heizoel', 'pv_einspeisung', 'pv_erzeugung']]);
        foreach (['gas', 'strom', 'heizoel', 'pv_einspeisung', 'pv_erzeugung'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $this->svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv);
        $this->hh = new ScenarioHousehold($this->svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv);
    }

    private function start(): string
    {
        return (new \DateTimeImmutable(substr(self::TODAY, 0, 7) . '-01 -36 months'))->format('Y-m-d');
    }

    private function meter(string $u, string $id): void
    {
        $dev = [['id' => 'd1', 'serial' => null, 'installed_on' => $this->start(), 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $list = $this->store->read("$u/meters.json", []);
        $list[] = ['id' => $id, 'name' => 'Test', 'icon' => '', 'created_at' => '2023-01-01', 'active' => true, 'notes' => '', 'devices' => $dev];
        $this->store->write("$u/meters.json", $list);
    }

    /** Monatliche Ablesung am Ersten, Menge je Monat aus $perMonth. */
    private function cumulative(string $u, string $id, callable $perMonth): void
    {
        $start = $this->start();
        $rows = [['id' => 'r_000', 'meter_id' => $id, 'date' => $start, 'counter' => 0.0, 'device_id' => 'd1', 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false]];
        $c = 0.0; $i = 0;
        for ($cur = new \DateTimeImmutable($start); $cur < new \DateTimeImmutable(substr(self::TODAY, 0, 7) . '-01'); ) {
            $c += $perMonth($cur, $i);
            $cur = $cur->modify('first day of next month');
            $i++;
            $rows[] = ['id' => sprintf('r_%03d', $i), 'meter_id' => $id, 'date' => $cur->format('Y-m-d'), 'counter' => round($c, 3), 'device_id' => 'd1',
                       'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write("$u/readings.json", array_merge($this->store->read("$u/readings.json", []), $rows));
    }

    private function contract(string $u, string $id, float $ct, float $base): void
    {
        $s = $this->start();
        $this->contracts->create($u, ['meter_id' => $id, 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => $s, 'end' => null,
            'advance_payments' => [['from' => $s, 'amount_eur' => 100.0]], 'working_prices' => [['from' => $s, 'ct_per_kwh' => $ct]],
            'base_prices' => [['from' => $s, 'eur_per_month' => $base]]]);
    }

    /** Gas-Haus: Gas nach Heizgradtagen, Strom am Hausanschluss, wahlweise PV ohne Viertelstunden. */
    private function gasHouse(bool $pv = true, bool $powerContract = true): void
    {
        $this->meter('gas', 'm_gas');
        $this->cumulative('gas', 'm_gas', fn($cur, $i) => 4.0 * (int)$cur->format('t') * max(0.0, 15.0 - self::AVG[(int)$cur->format('n')])
            + 20.0 * (int)$cur->format('t') + (($i * 7) % 11) * 3 - 15);
        $this->contract('gas', 'm_gas', 10.0, 10.0);
        $this->meter('strom', 'm_strom');
        $this->cumulative('strom', 'm_strom', fn($cur, $i) => ($pv ? 380.0 - 0.18 * self::SUN[(int)$cur->format('n')] : 300.0) + (($i * 7) % 11));
        if ($powerContract) $this->contract('strom', 'm_strom', 30.0, 12.0);
        if ($pv) {
            $this->meter('pv_erzeugung', 'm_pv_gen');
            $this->meter('pv_einspeisung', 'm_pv_feed');
            $this->cumulative('pv_erzeugung', 'm_pv_gen', fn($cur, $i) => self::SUN[(int)$cur->format('n')] + ($i % 5));
            $this->cumulative('pv_einspeisung', 'm_pv_feed', fn($cur, $i) => 0.62 * self::SUN[(int)$cur->format('n')]);
            $s = $this->start();
            $this->contracts->create('pv_einspeisung', ['meter_id' => 'm_pv_feed', 'provider' => 'Netz Musterstadt', 'tariff_name' => 'Vergütung',
                'start' => $s, 'end' => null, 'working_prices' => [['from' => $s, 'ct_per_kwh' => 8.0]]]);
        }
    }

    private static function replace(array $extra = []): array
    {
        return ['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas', 'replace' => ['to' => 'heat_pump', 'invest_eur' => 28000, 'subsidy_eur' => 9000] + $extra]];
    }

    public function testTodayIsTheWorkshopBaseOfEachMeter(): void
    {
        $this->gasHouse();
        $r = $this->hh->compute(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas']], self::TODAY);
        self::assertTrue($r['valid']);
        self::assertSame('normal_year', $r['basis']);
        self::assertSame(range(1, 12), array_column($r['months'], 'm'), 'Januar bis Dezember');
        foreach (['gas' => 'm_gas', 'strom' => 'm_strom'] as $u => $id) {
            $w = $this->svc->compute(['utility' => $u, 'meter_id' => $id], self::TODAY)['totals']['base'];
            self::assertEqualsWithDelta($w['cost'], $r['totals']['base']['eur_by_carrier'][$u], 0.011, "$u: Kosten wie die Werkstatt je Zähler");
            self::assertEqualsWithDelta($w['qty'], $r['totals']['base']['kwh_by_carrier'][$u], 0.11, "$u: Menge wie die Werkstatt je Zähler");
        }
        // ohne Stellschrauben ändert sich nichts
        self::assertSame(0.0, $r['totals']['delta']['eur']);
        self::assertSame(0.0, $r['totals']['delta']['co2_kg']);
        self::assertNull($r['payback']['years']);
    }

    public function testHeatPumpInTheGasHouseWithPv(): void
    {
        $this->gasHouse();
        $r = $this->hh->compute(self::replace(), self::TODAY);
        self::assertTrue($r['valid']);
        $t = $r['totals'];
        // Gas: danach nur der feste Teil, 12 × 10 €
        self::assertSame(120.0, $t['scen']['eur_by_carrier']['gas']);
        self::assertSame(0.0, $t['scen']['kwh_by_carrier']['gas']);
        // Strom der Wärmepumpe = Gas × 0,9 ÷ 3 (Beispielwerte, ohne Klimanormal übers Jahr gleich)
        self::assertEqualsWithDelta($t['base']['kwh_by_carrier']['gas'] * 0.9 / 3.0, $r['load']['hp_kwh'], 0.2);
        self::assertSame(3.0, $r['load']['jaz_year']);
        // die Teile ergeben das Ganze
        self::assertEqualsWithDelta(array_sum($t['delta']['eur_by_carrier']), $t['delta']['eur'], 0.02);
        self::assertEqualsWithDelta($t['scen']['eur'] - $t['base']['eur'], $t['delta']['eur'], 0.02);
        self::assertEqualsWithDelta(array_sum(array_column($r['months'], 'delta_eur')), $t['delta']['eur'], 0.1);
        // ohne Viertelstunden eine Spanne: unten die PV deckt am meisten
        self::assertLessThanOrEqual($t['delta']['eur'], $t['delta']['eur_low']);
        self::assertGreaterThanOrEqual($t['delta']['eur'], $t['delta']['eur_high']);
        self::assertLessThan($t['delta']['eur_high'], $t['delta']['eur_low'], 'die PV deckt einen Teil der Wärmepumpe');
        self::assertSame(['source' => 'months', 'year' => null], array_intersect_key($r['pv'], ['source' => 1, 'year' => 1]));
        self::assertContains('pv_range', array_column($r['warnings'], 'code'));
        // Woher der Strom kommt: im Winter fast alles aus dem Netz, im Sommer mehr aus der PV
        $jan = $r['months'][0]['scen']; $jul = $r['months'][6]['scen'];
        self::assertLessThan($jul['load_from_pv_kwh'] / max(0.1, $jul['load_kwh']), $jan['load_from_pv_kwh'] / max(0.1, $jan['load_kwh']));
        // Anschaffung und Jahre
        self::assertSame(19000.0, $r['invest']['total_eur']);
        self::assertSame(19000.0, $r['payback']['invest_eur']);
        self::assertCount(21, $r['payback']['curve']);
        // Annahmen mit Herkunft: Beispielwerte, Vergleich aus dem Länderkern
        $a = array_column($r['assumptions'], null, 'key');
        self::assertSame([3.0, 'example'], [$a['jaz']['value'], $a['jaz']['origin']]);
        self::assertSame([0.9, 'example'], [$a['efficiency_old']['value'], $a['efficiency_old']['origin']]);
        self::assertSame('country', $a['jaz_field_test']['origin']);
        self::assertSame(['kind' => 'air_water', 'systems' => 49, 'min' => 2.6, 'max' => 4.9, 'mean' => 3.4, 'period' => 2024], $a['jaz_field_test']['value']);
        self::assertSame('de.ise.wp_qs_bestand', $a['jaz_field_test']['source']);
        foreach ($r['assumptions'] as $x) self::assertContains($x['origin'], ScenarioHousehold::ORIGINS, $x['key']);
        // Vorgaben sind Beispielwerte, auch wenn die geprüfte Anfrage sie trägt (Rundreise ohne andere Herkunft)
        self::assertSame([20, 'example'], [$a['years']['value'], $a['years']['origin']]);
        self::assertSame([0.0, 'example'], [$a['price_change_pct_year']['value'], $a['price_change_pct_year']['origin']]);
        $again = $this->hh->compute($r['inputs'], self::TODAY);
        self::assertSame('example', array_column($again['assumptions'], null, 'key')['years']['origin']);
        // der Vergleich aus dem Feldtest steht nur in Deutschland dabei (Länderkern); in Österreich keiner
        $this->settings->set(['country' => 'AT']);
        $at = array_column($this->hh->compute(self::replace(), self::TODAY)['assumptions'], null, 'key');
        self::assertArrayNotHasKey('jaz_field_test', $at);
        self::assertSame([3.0, 'example'], [$at['jaz']['value'], $at['jaz']['origin']]);
        // Empfindlichkeit: teurer Strom spart weniger, eine bessere Arbeitszahl mehr
        $sens = array_column($r['sensitivity'], null, 'key');
        self::assertGreaterThan($t['delta']['eur'], $sens['power_price']['high']['delta_eur']);
        self::assertLessThan($t['delta']['eur'], $sens['jaz']['high']['delta_eur']);
        self::assertLessThan($t['delta']['eur'], $sens['fuel_price']['high']['delta_eur']);
        // CO₂ sinkt (Gas 0,2 kg gegen Strom aus dem Netz)
        self::assertLessThan(0.0, $t['delta']['co2_kg']);
    }

    /** Die Antwort trägt die geprüfte Anfrage; wieder gesendet ergibt sie dieselbe Antwort (Form für Vorschläge). */
    public function testTheInputsReproduceTheAnswer(): void
    {
        $this->gasHouse();
        $r = $this->hh->compute(self::replace(['jaz' => 3.4]) + ['power' => ['ev_km' => 10000, 'ev_kwh_per_100km' => 18], 'battery' => ['kwh' => 6]], self::TODAY);
        self::assertSame('household', $r['form']);
        $again = $this->hh->compute(json_decode(json_encode($r['inputs'], JSON_PRESERVE_ZERO_FRACTION), true), self::TODAY);
        self::assertSame(json_encode($r), json_encode($again));
        self::assertContains('car_fuel', $r['not_included']);
        self::assertDoesNotMatchRegularExpression('/:-0(\.0+)?[,}\]]/', (string)json_encode($r), 'keine negative Null');
    }

    /** Die Anfrage der Fixture für die Oberfläche (W2b): Gas-Haus mit PV ohne Viertelstunden, alle Eingaben der Stufe 1. */
    public const FIXTURE_REQUEST = [
        'heat' => ['utility' => 'gas', 'meter_id' => 'm_gas', 'measures' => [['id' => 'dach', 'kind' => 'roof', 'heat_pct' => 10]],
                   'replace' => ['to' => 'heat_pump', 'jaz' => 3.2, 'invest_eur' => 26000, 'subsidy_eur' => 18200, 'gas_disconnect' => true, 'disconnect_eur' => 800]],
        'pv' => ['self_use_pct' => 10],
        'battery' => ['kwh' => 6, 'invest_eur' => 5500],
        'prices' => ['change_pct_year' => 2],
    ];
    public const FIXTURE = __DIR__ . '/../../fixtures/scenario-household/answer.json';

    /** Form einer Antwort: Schlüssel und Typen, Listen nach ihrem ersten Element. */
    private static function shape(mixed $v): mixed
    {
        if (is_array($v)) {
            if (array_is_list($v)) return $v === [] ? [] : [self::shape($v[0])];
            $out = [];
            foreach ($v as $k => $x) $out[$k] = self::shape($x);
            return $out;
        }
        return match (true) { is_int($v), is_float($v) => 'number', is_string($v) => 'string', is_bool($v) => 'boolean', default => 'null' };
    }

    /**
     * Die Fixture `tests/fixtures/scenario-household/answer.json` (Anfrage und Antwort) hat die Form der echten Antwort;
     * gegen sie baut die Oberfläche, `tests/scenario-household.test.mjs` prüft sie in Node. Neu schreiben mit
     * `ET_WRITE_FIXTURE=1 vendor/bin/phpunit --filter testTheFixtureHasTheShapeOfTheAnswer`.
     */
    /** Stufe 2 — zweite Fixture: Gas-Haus ohne PV überlegt Wärmepumpe und neue PV aus einem Angebot (mit Klimanormal). */
    public const FIXTURE_PV_NEW_REQUEST = [
        'heat' => ['utility' => 'gas', 'meter_id' => 'm_gas', 'replace' => ['to' => 'heat_pump', 'jaz' => 3.2, 'invest_eur' => 26000, 'subsidy_eur' => 18200]],
        'pv' => ['new' => ['yield_kwh' => 8000, 'kwp' => 9, 'orientation' => 'south', 'self_use_pct_low' => 25, 'self_use_pct_high' => 40,
                           'feed_in_ct' => 7.5, 'invest_eur' => 15000]],
        'battery' => ['kwh' => 6, 'invest_eur' => 5500],
        // Stufe 3 — Zins und Budget über alle Zähler (Kandidaten: Wärmepumpe netto 7.800 €, neue PV 15.000 €, Speicher 5.500 €)
        'prices' => ['interest_pct' => 4],
        'budget_eur' => 21000,
    ];

    /** @return iterable<string,array{string,array<string,mixed>,bool}> Fixture, Anfrage, Haus mit vorhandener PV */
    public static function fixtures(): iterable
    {
        yield 'answer' => ['answer', self::FIXTURE_REQUEST, true];
        yield 'answer-pv-new' => ['answer-pv-new', self::FIXTURE_PV_NEW_REQUEST, false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fixtures')]
    public function testTheFixtureHasTheShapeOfTheAnswer(string $name, array $request, bool $pv): void
    {
        $this->gasHouse($pv);
        if (!$pv) {
            $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
                json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        }
        $file = dirname(self::FIXTURE) . "/$name.json";
        $r = $this->hh->compute($request, self::TODAY);
        self::assertTrue($r['valid']);
        $doc = ['request' => $request, 'as_of' => self::TODAY, 'response' => $r];
        if (getenv('ET_WRITE_FIXTURE') === '1') {
            if (!is_dir(dirname($file))) mkdir(dirname($file), 0755, true);
            file_put_contents($file, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
        }
        $f = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($request, $f['request']);
        self::assertSame(self::shape($r), self::shape($f['response']), 'Fixture neu schreiben (ET_WRITE_FIXTURE=1)');
        // dieselbe Anfrage geht an den Endpunkt wie an die KI: die Form der Werkstatt
        self::assertSame(ScenarioHousehold::normalize($request), $f['response']['inputs']);
    }

    /**
     * Mit Klimanormal (das der Beispieldaten) und gemessener Einstrahlung: Die Arbeitszahl verteilt sich nach dem
     * Wetter (im Jahr die Eingabe), die Empfindlichkeit kennt milden und kalten Winter, und die PV steht auf normaler
     * Sonne, dasselbe Grundjahr wie in der PV-Werkstatt (ein sonnigeres Jahr: 15 % mehr Einstrahlung als normal).
     */
    public function testWithAClimateNormalShapeWinterAndNormalSun(): void
    {
        $this->gasHouse();
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $climate = $this->consumption->climate();
        $temps = $this->store->read('temperatures.json', []);
        foreach ($temps as $d => $t) $temps[$d]['rad'] = round((float)$climate->radPerDay((int)substr($d, 5, 2)) * 1.15, 3);
        $this->store->write('temperatures.json', $temps);
        // die normale Sonne ist eingebaut ausgeschaltet (PvWeatherModel::GEN_ENABLED); eingeschaltet nimmt die
        // Haushaltsrechnung denselben Weg wie die PV-Werkstatt
        $this->consumption->setPvWeather(true, null);

        $r = $this->hh->compute(self::replace(['jaz' => 3.0]), self::TODAY);
        self::assertTrue($r['valid']);
        $a = array_column($r['assumptions'], null, 'key');
        self::assertSame(['carnot', 'example'], [$a['jaz_months']['value'], $a['jaz_months']['origin']]);
        self::assertLessThan($r['months'][6]['scen']['jaz'], $r['months'][0]['scen']['jaz'], 'Januar schlechter als Juli');
        self::assertEqualsWithDelta(3.0, $r['load']['jaz_year'], 0.01, 'im Jahr die eingegebene JAZ');
        self::assertContains('winter', array_column($r['sensitivity'], 'key'));
        $winter = array_column($r['sensitivity'], null, 'key')['winter'];
        self::assertLessThan(0.0, $winter['low']['change']);
        self::assertGreaterThan(0.0, $winter['high']['change']);

        self::assertTrue($r['pv']['normal_sun']);
        $pvs = new \Energietracker\Services\ScenarioPv(new PvSummaryService($this->consumption, $this->settings), null, $this->meters, $this->settings, $this->consumption);
        $feed = $this->meters->get('pv_einspeisung', 'm_pv_feed');
        $w = $this->consumption->atDate(self::TODAY, fn() => $pvs->compute(ScenarioService::normalize(['utility' => 'pv_einspeisung', 'meter_id' => 'm_pv_feed']),
            'pv_einspeisung', $feed, self::TODAY));
        self::assertLessThan(0.995, $w['pv']['normal']['gen_factor'], 'die PV-Werkstatt rechnet das sonnige Jahr herunter');
        self::assertEqualsWithDelta($w['pv']['base']['feed_in'], $r['totals']['base']['kwh_by_carrier']['pv_einspeisung'], 0.2, 'dasselbe Grundjahr');
    }

    /**
     * v3.15.0 (#112) — Die neue PV liest die Einstrahlung aus dem Klimanormal, und das zählt nur am eingestellten Standort
     * (ClimateNormalService::get). Liegt das Normal eines anderen Orts da (etwa das des Beispielhaushalts), kommt die
     * vorhandene Warnung `pv_new_no_radiation`, nicht die Sonne des fremden Orts. Am Ort des Normals rechnet es.
     */
    public function testNewPvUsesNoSunOfANormalElsewhere(): void
    {
        $this->gasHouse(false);
        $ask = self::replace() + ['pv' => ['new' => ['yield_kwh' => 7000, 'kwp' => 8, 'orientation' => 'south', 'feed_in_ct' => 7.5, 'invest_eur' => 14000]]];
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->settings->set(['location_name' => 'Musterstadt', 'latitude' => 50.1, 'longitude' => 8.6]);
        $r = $this->hh->compute($ask, self::TODAY);
        self::assertSame([false, 'pv_new_no_radiation'], [$r['valid'], $r['reason_code']], 'Normal eines anderen Orts');
        $this->settings->set(['location_name' => 'Leipzig', 'latitude' => 51.34, 'longitude' => 12.37]);
        self::assertTrue($this->hh->compute($ask, self::TODAY)['valid'], 'am Ort des Normals');
    }

    /**
     * Stufe 2 (H3): Gas-Haus ohne PV überlegt Wärmepumpe und PV. Ohne Einstrahlung im Normal keine Rechnung (nichts
     * erfunden); mit dem Normal der Beispieldaten verteilt sich der Ertrag des Angebots auf die Monate, im Winter bleibt
     * fast alles Netzstrom, § 51 EEG steht als Hinweis dabei.
     */
    public function testGasHouseConsidersHeatPumpAndNewPv(): void
    {
        $this->gasHouse(false);
        $ask = self::replace() + ['pv' => ['new' => ['yield_kwh' => 7000, 'kwp' => 8, 'orientation' => 'south', 'feed_in_ct' => 7.5, 'invest_eur' => 14000]]];
        $r = $this->hh->compute($ask, self::TODAY);
        self::assertSame([false, 'pv_new_no_radiation'], [$r['valid'], $r['reason_code']]);

        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $r = $this->hh->compute($ask, self::TODAY);
        self::assertTrue($r['valid']);
        self::assertNull($r['pv'], 'keine vorhandene PV');
        self::assertSame(['utility' => 'pv_einspeisung', 'unit' => 'kWh'], $r['carriers']['feed_in']);
        self::assertEqualsWithDelta(1.0, array_sum($r['pv_new']['month_share']), 0.001);
        self::assertGreaterThan($r['pv_new']['month_share'][0] * 3, $r['pv_new']['month_share'][6], 'Juli viel mehr Sonne als Januar');
        self::assertEqualsWithDelta(7000.0, $r['load']['pv_new_kwh'], 0.5);
        $codes = array_column($r['warnings'], 'code');
        self::assertContains('pv_new_self_use_bounds', $codes, 'kein Eigenverbrauch laut Angebot: die Grenzen');
        self::assertContains('pv_new_negative_prices', $codes);
        self::assertNotContains('pv_new_demand_unknown', $codes, 'der Hausanschluss ist bekannt');
        self::assertContains('negative_price_hours', $r['not_included']);
        $jan = $r['months'][0]['scen']; $jul = $r['months'][6]['scen'];
        self::assertLessThan($jul['load_from_pv_kwh'] / max(0.1, $jul['load_kwh']), $jan['load_from_pv_kwh'] / max(0.1, $jan['load_kwh']),
            'im Winter fast alles Netzstrom');
        self::assertSame(33000.0, $r['invest']['total_eur'], 'Wärmepumpe 28.000 + PV 14.000 − Zuschuss 9.000');
        self::assertContains('pv_yield', array_column($r['sensitivity'], 'key'));
        $a = array_column($r['assumptions'], null, 'key');
        self::assertSame(['example', ['low' => 0.0, 'high' => 100.0]], [$a['pv_new_self_use_pct']['origin'], $a['pv_new_self_use_pct']['value']]);
        self::assertSame('entered', $a['pv_new_yield_kwh']['origin']);
        // mit Spanne laut Angebot: enger, ohne Warnung; die Rundreise bleibt
        $ask['pv']['new'] += ['self_use_pct_low' => 25, 'self_use_pct_high' => 40];
        $r2 = $this->hh->compute($ask, self::TODAY);
        self::assertNotContains('pv_new_self_use_bounds', array_column($r2['warnings'], 'code'));
        self::assertLessThan($r['totals']['delta']['eur_high'] - $r['totals']['delta']['eur_low'],
            $r2['totals']['delta']['eur_high'] - $r2['totals']['delta']['eur_low'], 'die Spanne laut Angebot ist enger');
        self::assertSame(json_encode($r2), json_encode($this->hh->compute($r2['inputs'], self::TODAY)));
    }

    /**
     * v3.15.0 (K1) — Kostenloses Sparen zahlt keine Anschaffung zurück. Eine neue PV für 15.000 € ist mit und ohne „1 Grad
     * weniger“ (eine Maßnahme ohne Kosten an der Gasheizung) im selben Jahr bezahlt: Gas und Sonne haben nichts miteinander
     * zu tun. Bis dahin zählte alles gegen heute, also auch die Ersparnis beim Gas, und die PV war zwei Jahre früher bezahlt.
     * Dasselbe gilt je Fall der Empfindlichkeit, für die Grenzen und für ein E-Auto, das auf beiden Seiten gleich kostet.
     */
    public function testFreeSavingDoesNotPayForAnInvestment(): void
    {
        $this->gasHouse(false);
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $pv = ['new' => ['yield_kwh' => 9000, 'self_use_pct_low' => 25, 'self_use_pct_high' => 35, 'feed_in_ct' => 7.5, 'invest_eur' => 15000]];
        $free = [['id' => 'room', 'kind' => 'room', 'heat_pct' => 7, 'cost_eur' => null]];
        $heat = ['utility' => 'gas', 'meter_id' => 'm_gas'];
        $only = $this->hh->compute(['heat' => $heat, 'pv' => $pv], self::TODAY);
        $both = $this->hh->compute(['heat' => $heat + ['measures' => $free], 'pv' => $pv], self::TODAY);
        self::assertNotNull($only['payback']['years']);
        self::assertSame($only['payback'], $both['payback'], 'die PV ist im selben Jahr bezahlt, mit denselben Beträgen');
        // die Ersparnis des Hauses gegen heute bleibt, was sie ist: dort zählt das Sparen mit
        $saved = $this->hh->compute(['heat' => $heat + ['measures' => $free]], self::TODAY)['totals']['delta']['eur'];
        self::assertLessThan(-20.0, $saved);
        self::assertEqualsWithDelta($only['totals']['delta']['eur'] + $saved, $both['totals']['delta']['eur'], 0.02);
        foreach (['power_price', 'fuel_price', 'pv_yield', 'winter'] as $k) {
            $a = array_column($only['sensitivity'], null, 'key')[$k]; $b = array_column($both['sensitivity'], null, 'key')[$k];
            self::assertSame([$a['low']['payback_years'], $a['high']['payback_years']], [$b['low']['payback_years'], $b['high']['payback_years']], "Empfindlichkeit $k");
        }
        // Ersparnis der PV × Jahre ≥ 15.000 €, im Jahr davor noch nicht
        $s = $both['payback']['saving_eur_year'];
        self::assertSame((int)ceil(15000 / $s), $both['payback']['years']);

        // Mit der Wärmepumpe: Wer vorher spart, braucht weniger Wärme, also spart der Tausch etwas weniger, nie mehr
        $hp = $this->hh->compute(self::replace(), self::TODAY)['payback'];
        $ask = self::replace(); $ask['heat']['measures'] = $free;
        $less = $this->hh->compute($ask, self::TODAY)['payback'];
        self::assertLessThan($hp['saving_eur_year'], $less['saving_eur_year']);

        // ein E-Auto kostet Strom, ob mit oder ohne PV: Es zählt nicht gegen die PV (die deckt dann sogar mehr)
        $car = $this->hh->compute(['heat' => $heat, 'pv' => $pv, 'power' => ['ev_km' => 10000, 'ev_kwh_per_100km' => 18]], self::TODAY);
        self::assertGreaterThan(0.0, $car['payback']['saving_eur_year']);
        self::assertGreaterThanOrEqual($only['payback']['saving_eur_year'] - 0.01, $car['payback']['saving_eur_year']);

        // eine Maßnahme mit Kosten ist eine Anschaffung und zählt weiter mit
        $paid = $this->hh->compute(['heat' => $heat + ['measures' => [['cost_eur' => 500] + $free[0]]], 'pv' => $pv], self::TODAY);
        self::assertSame(15500.0, $paid['payback']['invest_eur']);
        self::assertEqualsWithDelta(-$paid['totals']['delta']['eur'], $paid['payback']['saving_eur_year'], 0.011);
    }

    /**
     * E72 (EEG 2027, verkündet; eeg2) — Die neue PV geht am ersten Tag des Folgemonats in Betrieb (newPvCommissioning). Vor
     * 2027 (Rechnung am 09.11.2026: 01.12.2026) gilt das alte Recht: keine Grenze, kein Hinweis, jede Wahl dieselben Zahlen.
     * Ab Inbetriebnahme 2027 (Rechnung am 15.12.2026: 01.01.2027) die Grenze des § 9 mit den Werten des Gesetzes (50 %, ab
     * 20 kW immer, ab 100 kW nicht) und der Hinweis `eeg2027_state_aid` (§ 104); die Vergütung bleibt laut Angebot (L-EEG2-1
     * F5 A). Ohne neue PV und in einem anderen Land nichts davon.
     */
    public function testEeg2027AppliesFromCommissioningIn2027(): void
    {
        $this->gasHouse(false);
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $ask = fn(?string $sm, float $kwp = 8.0, ?float $ct = 7.5): array => self::replace() + ['pv' => ['new' => ['yield_kwh' => 7000, 'kwp' => $kwp, 'self_use_pct_low' => 25,
            'self_use_pct_high' => 40] + ($ct === null ? [] : ['feed_in_ct' => $ct]) + ($sm === null ? [] : ['smart_meter' => $sm])]];
        self::assertSame(['2026-12-01', '2027-01-01', '2028-01-01'], [ScenarioHousehold::newPvCommissioning(self::TODAY),
            ScenarioHousehold::newPvCommissioning('2026-12-15'), ScenarioHousehold::newPvCommissioning('2027-12-31')]);
        $base = $this->hh->compute($ask(null), self::TODAY);
        self::assertTrue($base['valid']);
        self::assertSame('open', $base['inputs']['pv']['new']['smart_meter'], 'Vorgabe offen');
        self::assertNull($base['pv_new']['feed_in_cap'], 'Inbetriebnahme 2026: altes Recht, keine Grenze');
        self::assertSame([], array_intersect(['eeg2027_pending', 'eeg2027_state_aid'], array_column($base['warnings'], 'code')));
        $strip = function (array $r): string { unset($r['inputs']); return (string)json_encode($r); };
        foreach (['yes', 'no', 'open'] as $sm) {
            $r = $this->hh->compute($ask($sm), self::TODAY);
            self::assertSame($sm, $r['inputs']['pv']['new']['smart_meter']);
            self::assertSame($strip($base), $strip($r), "$sm: vor 2027 ändert die Wahl keine Zahl");
        }
        // Inbetriebnahme 01.01.2027
        $dec = '2026-12-15';
        $no = $this->hh->compute($ask('no'), $dec);
        $yes = $this->hh->compute($ask('yes'), $dec);
        self::assertTrue($no['valid'] && $yes['valid']);
        self::assertSame(['always', 0.5, 20.0, 100.0, 'de.eeg.9.2'], [$no['pv_new']['feed_in_cap']['applies'], $no['pv_new']['feed_in_cap']['share'],
            $no['pv_new']['feed_in_cap']['always_from_kw'], $no['pv_new']['feed_in_cap']['always_below_kw'], $no['pv_new']['feed_in_cap']['source']]);
        self::assertSame('none', $yes['pv_new']['feed_in_cap']['applies']);
        self::assertGreaterThan(0.0, $no['pv_new']['feed_in_cap']['curtailed_kwh_max']);
        self::assertSame('always', $this->hh->compute($ask('yes', 20.0), $dec)['pv_new']['feed_in_cap']['applies'], 'ab 20 kW dauerhaft');
        self::assertSame('none', $this->hh->compute($ask('no', 100.0), $dec)['pv_new']['feed_in_cap']['applies'], 'ab 100 kW keine Grenze als Anteil');
        $w = array_values(array_filter($no['warnings'], fn($x) => $x['code'] === 'eeg2027_state_aid'));
        self::assertSame([['code' => 'eeg2027_state_aid', 'source' => 'de.eeg.104', 'commissioned_on' => '2027-01-01']], $w);
        self::assertNotContains('eeg2027_pending', array_column($no['warnings'], 'code'));
        // L-EEG2-1 F5 A: keine Vorbelegung der Vergütung, ohne Angebot fehlt der Preis wie bisher
        self::assertContains('no_feed_price_new', array_column($this->hh->compute($ask('yes', 8.0, null), $dec)['warnings'], 'code'));
        // ohne neue PV nichts; in Österreich nichts (Länderkern ohne Modul)
        self::assertNotContains('eeg2027_state_aid', array_column($this->hh->compute(self::replace(), $dec)['warnings'], 'code'));
        $this->settings->set(['country' => 'AT']);
        $at = $this->hh->compute($ask('no'), $dec);
        self::assertSame([], array_intersect(['eeg2027_pending', 'eeg2027_state_aid'], array_column($at['warnings'], 'code')));
        self::assertNull($at['pv_new']['feed_in_cap']);
    }

    /**
     * E72 (Paket eeg) — der Stand „angekündigt“ bleibt im Code (DeRules::feedInCapOf ohne Tag der Verkündung, auch für ein
     * künftiges Gesetz): Meldet der Länderkern `pending` (hier über die Naht im Konstruktor), steht die Warnung
     * `eeg2027_pending` mit Quelle und den angekündigten Änderungen, die Grenze bleibt leer, und die Wahl „Smart Meter“ ändert
     * keine Zahl.
     */
    public function testWithAnAnnouncedLawOnlyTheNote(): void
    {
        $this->gasHouse(false);
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $pending = new ScenarioHousehold($this->svc, $forecast, $this->consumption, $this->meters, $this->settings,
            new PvSummaryService($this->consumption, $this->settings), null,
            fn(string $day): array => ['status' => 'pending', 'source' => 'de.eeg.2027', 'changes' => ['feed_in_cap', 'feed_in_rate', 'negative_prices_intraday']]);
        $ask = fn(string $sm): array => self::replace() + ['pv' => ['new' => ['yield_kwh' => 7000, 'kwp' => 8, 'self_use_pct_low' => 25,
            'self_use_pct_high' => 40, 'feed_in_ct' => 7.5, 'smart_meter' => $sm]]];
        $base = $pending->compute($ask('open'), self::TODAY);
        self::assertTrue($base['valid']);
        self::assertNull($base['pv_new']['feed_in_cap'], 'angekündigt: keine Grenze');
        $w = array_values(array_filter($base['warnings'], fn($x) => $x['code'] === 'eeg2027_pending'));
        self::assertSame([['code' => 'eeg2027_pending', 'source' => 'de.eeg.2027', 'changes' => ['feed_in_cap', 'feed_in_rate', 'negative_prices_intraday']]], $w);
        $strip = function (array $r): string { unset($r['inputs']); return (string)json_encode($r); };
        foreach (['yes', 'no'] as $sm) self::assertSame($strip($base), $strip($pending->compute($ask($sm), self::TODAY)), "$sm: keine Zahl ändert sich");
    }

    /**
     * E72 — „Schalter an“ durch die ganze Rechnung, mit **erfundenen** Werten (Anteil 0,4, immer ab 15 kW; die echten
     * kommen erst nach der Verkündung in den Länderkern): Die Warnung entfällt, die Antwort nennt die Grenze (ob sie gilt,
     * Anteil, Quelle, im schlimmsten Fall abgeschnitten), die Annahme steht mit Herkunft Länderkern dabei. Ohne Smart Meter
     * speist die ungünstige Grenze 0,4 × so viel ein, die günstige bleibt; mit Smart Meter unter 15 kW rechnet alles wie aus.
     */
    public function testWithTheSwitchOnTheLimitRunsThroughTheWholeCalculation(): void
    {
        $this->gasHouse(false);
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $on = new ScenarioHousehold($this->svc, $forecast, $this->consumption, $this->meters, $this->settings,
            new PvSummaryService($this->consumption, $this->settings), null,
            fn(string $day): array => ['status' => 'in_force', 'share' => 0.4, 'always_from_kw' => 15.0, 'source' => 'de.eeg.2027']);
        $ask = fn(string $sm): array => self::replace() + ['pv' => ['new' => ['yield_kwh' => 7000, 'kwp' => 8, 'self_use_pct_low' => 25,
            'self_use_pct_high' => 40, 'feed_in_ct' => 7.5, 'smart_meter' => $sm]]];
        $off = $this->hh->compute($ask('no'), self::TODAY);
        $no = $on->compute($ask('no'), self::TODAY);
        self::assertTrue($no['valid']);
        self::assertNotContains('eeg2027_pending', array_column($no['warnings'], 'code'), 'verkündet: kein Hinweis „angekündigt“');
        $cap = $no['pv_new']['feed_in_cap'];
        self::assertSame(['applies' => 'always', 'share' => 0.4, 'always_from_kw' => 15.0, 'always_below_kw' => null, 'source' => 'de.eeg.2027'],
            array_diff_key($cap, ['curtailed_kwh_max' => 1]));
        // die ungünstige Grenze (scen_high) speist 0,4 × so viel ein; abgeschnitten ist der Rest; die günstige bleibt
        $feed = fn(array $r): float => array_sum(array_map(fn($m) => $m['scen_high']['kwh_by_carrier']['pv_einspeisung'], $r['months']));
        self::assertGreaterThan(1000.0, $feed($off));
        self::assertEqualsWithDelta(0.4 * $feed($off), $feed($no), 1.0);
        self::assertEqualsWithDelta($feed($off) - $feed($no), $cap['curtailed_kwh_max'], 1.0);
        self::assertGreaterThan($off['totals']['delta']['eur_high'], $no['totals']['delta']['eur_high'], 'unten weniger Erlös');
        self::assertSame($off['totals']['delta']['eur_low'], $no['totals']['delta']['eur_low'], 'oben ohne Verlust');
        $a = array_column($no['assumptions'], null, 'key');
        self::assertSame([0.4, 'country', 'de.eeg.2027', 'always'],
            [$a['pv_new_feed_in_cap']['value'], $a['pv_new_feed_in_cap']['origin'], $a['pv_new_feed_in_cap']['source'], $a['pv_new_feed_in_cap']['applies']]);
        self::assertSame(json_encode($no), json_encode($on->compute($no['inputs'], self::TODAY)), 'Rundreise');
        // mit Smart Meter unter 15 kW: die Grenze gilt nicht, die Zahlen sind die ohne Schalter
        $yes = $on->compute($ask('yes'), self::TODAY);
        self::assertSame(['none', 0.0], [$yes['pv_new']['feed_in_cap']['applies'], $yes['pv_new']['feed_in_cap']['curtailed_kwh_max']]);
        self::assertSame($off['totals'], $yes['totals']);
        self::assertSame($off['months'], $yes['months']);
        // offen: als Spanne gekappt wie ohne Smart Meter
        self::assertSame('range', $on->compute($ask('open'), self::TODAY)['pv_new']['feed_in_cap']['applies']);
    }

    public function testSupplyOtherThanHouseholdIsPreparedButNotComputed(): void
    {
        $this->gasHouse();
        foreach (['p14a_m1', 'p14a_m2'] as $supply) {
            $r = $this->hh->compute(self::replace() + ['power' => ['supply' => $supply]], self::TODAY);
            self::assertSame([false, 'supply_pending'], [$r['valid'], $r['reason_code']]);
            self::assertSame($supply, $r['inputs']['power']['supply']);
        }
    }

    public function testWithoutAPowerContractTheMoneyStaysOpen(): void
    {
        $this->gasHouse(false, false);
        $r = $this->hh->compute(self::replace(), self::TODAY);
        self::assertTrue($r['valid']);
        self::assertContains('no_power_price', array_column($r['warnings'], 'code'));
        self::assertNull($r['totals']['delta']['eur'], 'kein Strompreis: keine Ersparnis erfunden');
        self::assertNull($r['payback']['years']);
        self::assertNull($r['totals']['delta']['eur_by_carrier']['strom']);
        self::assertGreaterThan(0.0, $r['load']['hp_kwh'], 'die Mengen bleiben');
        // mit eingetragenem Preis rechnet sie: Strom der Wärmepumpe × 30 ct
        $r2 = $this->hh->compute(self::replace() + ['power' => ['working_price_ct' => 30]], self::TODAY);
        self::assertEqualsWithDelta($r2['load']['hp_kwh'] * 0.30, $r2['totals']['delta']['eur_by_carrier']['strom'], 0.05);
        $a = array_column($r2['assumptions'], null, 'key');
        self::assertSame(['entered'], $a['power_price_ct']['from']);
    }

    /**
     * Stufe 3 (offener Punkt aus Stufe 2) — der Arbeitspreis beginnt mitten im Monat. Heute 09.11.2026, die Prognose
     * reicht von Dezember 2026 bis November 2027; März 2027 hat 31 Tage.
     *   A  ein Vertrag mit 30 ct endet am 10.03.2027 (verlängert sich nicht), der nächste beginnt am 15.03.2027 mit 40 ct;
     *      die Tage dazwischen tragen den letzten bekannten Preis (E17): März (14 × 30 + 17 × 40) ÷ 31 = 35,48 ct je kWh,
     *      nicht verdünnt, keine Warnung (der Preis der Vertragstage, 36,30 ct, liegt darüber, aber vorher war ein Preis)
     *   B  vorher kein Preis, der Vertrag beginnt erst am 15.03.2027 mit 40 ct: März trägt 40 ct an 17 von 31 Tagen,
     *      21,94 ct im Mittel (wie die Werkstatt je Zähler und die Saldo-Karte); die Rechnung sagt es (`price_partial`)
     */
    public function testAWorkingPriceFromMidMonth(): void
    {
        $this->gasHouse(false, false);
        $s = $this->start();
        $this->contracts->create('strom', ['meter_id' => 'm_strom', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => $s,
            'end' => '2027-03-10', 'auto_renews' => false, 'working_prices' => [['from' => $s, 'ct_per_kwh' => 30.0]],
            'base_prices' => [['from' => $s, 'eur_per_month' => 12.4]]]);
        $this->contracts->create('strom', ['meter_id' => 'm_strom', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Neu', 'start' => '2027-03-15',
            'end' => null, 'working_prices' => [['from' => '2027-03-15', 'ct_per_kwh' => 40.0]], 'base_prices' => [['from' => '2027-03-15', 'eur_per_month' => 12.4]]]);
        // fester Teil im März: 12,40 € an 10 + 17 = 27 von 31 Tagen
        $unit = fn(array $r, int $m, float $fixed): float => ($r['months'][$m - 1]['base']['eur_by_carrier']['strom'] - $fixed) / $r['months'][$m - 1]['base']['kwh_by_carrier']['strom'];
        $a = $this->hh->compute(self::replace(), self::TODAY);
        self::assertEqualsWithDelta(11.0 / 31.0, $unit($a, 3, 12.4 * 27 / 31), 1e-4, 'A: März aus beiden Preisen nach Tagen, die Lücke zum letzten Preis');
        self::assertEqualsWithDelta(0.40, $unit($a, 4, 12.4), 1e-4);
        self::assertNotContains('price_partial', array_column($a['warnings'], 'code'));

        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => 'm_strom', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => '2027-03-15',
            'end' => null, 'working_prices' => [['from' => '2027-03-15', 'ct_per_kwh' => 40.0]], 'base_prices' => [['from' => '2027-03-15', 'eur_per_month' => 12.0]]]);
        $b = $this->hh->compute(self::replace() + ['power' => ['working_price_ct' => 30]], self::TODAY);
        self::assertContains(['code' => 'price_partial', 'carrier' => 'strom', 'months' => [3]], $b['warnings']);
        $mar = $b['months'][2]['base'];
        self::assertEqualsWithDelta(12.0 * 17 / 31 + 0.40 * 17 / 31 * $mar['kwh_by_carrier']['strom'], $mar['eur_by_carrier']['strom'], 0.02,
            'B: März wie die Prognose, 40 ct an 17 von 31 Tagen');
        self::assertEqualsWithDelta(0.30, ($b['months'][0]['base']['eur_by_carrier']['strom']) / $b['months'][0]['base']['kwh_by_carrier']['strom'], 1e-4,
            'Januar ohne Vertrag: die Eingabe');
    }

    /** Stufe 3 (offener Punkt) — neue PV ohne Prognose des Hausanschlusses: Bedarf nur die neue Last, und so gesagt. */
    public function testNewPvWithoutAForecastOfTheHouseConnectionSaysSo(): void
    {
        $this->gasHouse(false);
        foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("strom/$pot.json", []);
        $this->store->write(\Energietracker\Services\ClimateNormalService::FILE,
            json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $r = $this->hh->compute(self::replace() + ['power' => ['working_price_ct' => 30], 'pv' => ['new' => ['yield_kwh' => 6000, 'feed_in_ct' => 7]]], self::TODAY);
        self::assertTrue($r['valid']);
        $codes = array_column($r['warnings'], 'code');
        self::assertContains('pv_new_demand_unknown', $codes);
        self::assertContains('power_meter_missing', $codes);
        self::assertLessThanOrEqual($r['load']['load_kwh'] + 0.1, $r['load']['pv_new_self_use_kwh_high'], 'selbst genutzt höchstens die neue Last');
    }

    public function testUnknownMeterIsNotFound(): void
    {
        $this->gasHouse();
        $this->expectException(NotFoundException::class);
        $this->hh->compute(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gibtsnicht']], self::TODAY);
    }

    public function testOilHouseUsesTheTankAndTheWorkshopBase(): void
    {
        $this->meter('strom', 'm_strom');
        $this->cumulative('strom', 'm_strom', fn($cur, $i) => 300.0 + (($i * 7) % 11));
        $this->contract('strom', 'm_strom', 30.0, 12.0);
        $list = [['id' => 'm_oil', 'name' => 'Tank', 'icon' => '', 'created_at' => '2023-01-01', 'active' => true, 'notes' => '', 'capacity' => 3000.0,
                  'capacity_unit' => 'L', 'initial_stock' => 2000.0, 'devices' => []]];
        $this->store->write('heizoel/meters.json', $list);
        $first = new \DateTimeImmutable($this->start());
        $dl = [];
        foreach ([[8, 1500.0, 98.0], [20, 1400.0, 104.0], [31, 1600.0, 92.0]] as $k => [$mo, $q, $p]) {
            $dl[] = ['id' => "dl_$k", 'meter_id' => 'm_oil', 'date' => $first->modify("+$mo months")->format('Y-m-d'), 'quantity' => $q,
                     'unit_price_cents' => $p, 'total_eur' => null, 'fill_to_full' => false, 'is_planned' => false, 'note' => ''];
        }
        $this->store->write('heizoel/deliveries.json', $dl);
        $w = $this->svc->compute(['utility' => 'heizoel', 'meter_id' => 'm_oil'], self::TODAY);
        self::assertTrue($w['valid'], 'die Werkstatt je Zähler rechnet den Tank');
        $r = $this->hh->compute(['heat' => ['utility' => 'heizoel', 'meter_id' => 'm_oil', 'replace' => ['to' => 'heat_pump']]], self::TODAY);
        self::assertTrue($r['valid']);
        self::assertEqualsWithDelta($w['totals']['base']['cost'], $r['totals']['base']['eur_by_carrier']['heizoel'], 0.011);
        self::assertSame(0.0, $r['totals']['scen']['eur_by_carrier']['heizoel'], 'nach dem Tausch kein Heizöl');
        self::assertNull($r['pv']);
        // ohne PV kommt die ganze Last aus dem Netz
        self::assertSame(0.0, $r['load']['from_pv_kwh']);
        self::assertEqualsWithDelta($r['load']['hp_kwh'] * 0.30, $r['totals']['delta']['eur_by_carrier']['strom'], 0.05);
    }

    /**
     * Unordentlicher Haushalt (Lücken, Zählertausch, geschätzte Ablesung, Strom einmal im Jahr, PV mit zwei Ablesungen):
     * Die Rechnung bleibt gültig oder sagt, warum nicht, nennt ihre Unsicherheit und erfindet keinen Betrag ohne Preis.
     */
    public function testTheMessyHouseholdStaysHonest(): void
    {
        $h = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $gas = $this->meters->list('gas')[0]['id'];
        $today = '2025-11-15';
        $ask = ['heat' => ['utility' => 'gas', 'meter_id' => $gas, 'replace' => ['to' => 'heat_pump', 'invest_eur' => 25000]]];
        $r = $this->hh->compute($ask, $today);
        self::assertTrue($r['valid'], (string)($r['reason_code'] ?? ''));
        $codes = array_column($r['warnings'], 'code');
        self::assertContains('interpolated', $codes, 'Lücken im Gas');
        self::assertContains('poor_fit', $codes, 'die konvexe Heizkurve passt schlecht');
        self::assertContains('pv_range', $codes, 'PV ohne Viertelstunden: Spanne');
        // die PV hat keinen Erlös: ohne Vergütung kein Betrag (nichts erfunden), die Mengen bleiben
        self::assertContains('no_feed_price', $codes);
        self::assertNull($r['totals']['delta']['eur']);
        self::assertGreaterThan(0.0, $r['load']['hp_kwh']);
        foreach ($r['months'] as $m) foreach (['base', 'scen'] as $side) foreach ($m[$side]['kwh_by_carrier'] as $k => $v) {
            self::assertTrue($v === null || (is_float($v) && is_finite($v) && $v >= 0.0), "$side $k");
        }
        // mit eingetragener Vergütung rechnet sie, mit Spanne
        $r1 = $this->hh->compute($ask + ['pv' => ['feed_in_ct' => 8]], $today);
        self::assertNotNull($r1['totals']['delta']['eur']);
        self::assertLessThanOrEqual($r1['totals']['delta']['eur'], $r1['totals']['delta']['eur_low']);
        self::assertGreaterThanOrEqual($r1['totals']['delta']['eur'], $r1['totals']['delta']['eur_high']);
        self::assertNotContains('no_power_price', array_column($r1['warnings'], 'code'));
        // ohne Stromvertrag: kein Betrag erfunden
        $this->store->write('strom/contracts.json', []);
        $r2 = $this->hh->compute($ask + ['pv' => ['feed_in_ct' => 8]], $today);
        self::assertTrue($r2['valid']);
        self::assertNull($r2['totals']['delta']['eur']);
        self::assertContains('no_power_price', array_column($r2['warnings'], 'code'));
    }
}
