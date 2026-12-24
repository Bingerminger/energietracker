<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Http\NotFoundException;
use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\HeatingPhysics;
use Energietracker\Services\IntervalService;
use Energietracker\Services\Para14aService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopPara14a;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (K1, E83) — Werkstatt in drei Stufen an drei Beispielhäusern (Gas-Haus, Wärmepumpe mit PV und Viertelstunden,
 * Mietwohnung) und am unordentlichen Haushalt. Jede Stufe wird auf einem zweiten Weg nachgerechnet: „heute“ und das Sparen
 * gegen die Werkstatt je Zähler, die Technik aus Menge × Preis von Hand, der Speicher gegen das Modell der Viertelstunden.
 * Kosten der Anschaffung sind erfunden.
 */
#[CoversClass(ScenarioStages::class)]
final class ScenarioStagesTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    public const COSTS = ['heat_pump_eur' => 28000, 'hybrid_eur' => 12000, 'district_eur' => 15000, 'surface_eur' => 6000, 'roof_eur' => 20000, 'pv_eur_per_kwp' => 1500,
        'battery_eur_per_kwh' => 600, 'plug_eur' => 600, 'boiler_new_eur' => 11000];
    private const SAVING = ['room_delta' => -1, 'hot_water_pct' => 10, 'standby_watt' => 30, 'dryer_loads_week' => 2, 'dryer_kwh_per_load' => 2, 'water_pct' => 10];
    private const GAS = ['heat' => ['surface' => 'old']];

    private ScenarioService $svc;
    private ScenarioHousehold $hh;
    private ScenarioStages $st;

    private function load(string $persona): void
    {
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents(__DIR__ . "/../../../demo-data/personas/$persona.json"), true, 512, JSON_THROW_ON_ERROR));
        // das Klimanormal der Beispieldaten: Einstrahlung, kalte und milde Winter
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->services();
    }

    private function services(): void
    {
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $this->svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $this->hh = new ScenarioHousehold($this->svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        // v3.15.0 (W4) — mit § 14a wie bootstrap.php (Vorbelegung der Karte, Schätzung der Wärmepumpe ohne Zähler)
        $w = new WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $p14 = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, new FlexibilityService($intervals, $this->meters, $this->contracts),
            $intervals, null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
        $this->st = new ScenarioStages($this->hh, $this->svc, $this->consumption, $this->meters, $this->settings, $intervals, null, $p14);
    }

    /** @return array<string,mixed> */
    private function ask(array $in): array
    {
        $r = $this->st->compute($in, self::TODAY);
        if ($r['valid']) StagesInvariants::check($r, (string)json_encode(array_keys($in)));
        return $r;
    }

    private static function carrier(array $stage, string $key): array
    {
        return array_column($stage['by_carrier'], null, 'key')[$key];
    }

    private static function steps(array $r): array
    {
        return array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'step'), 'eur_year', 'key');
    }

    // ── Stufe 1 und 2 ───────────────────────────────────────────────────

    /** Heute ist je Energieträger dasselbe wie in der Werkstatt je Zähler; ohne Änderung sind alle Stufen gleich. */
    public function testTodayAndNothingChanged(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask([]);
        foreach (['gas' => 'm_gas_haus', 'strom' => 'm_strom_haus', 'wasser' => 'm_wasser_haupt'] as $u => $id) {
            $w = $this->svc->compute(['utility' => $u, 'meter_id' => $id], self::TODAY)['totals']['base'];
            self::assertEqualsWithDelta([$w['cost'], $w['qty']], [self::carrier($r['stages']['today'], $u)['eur_year'], self::carrier($r['stages']['today'], $u)['qty']], 0.11, $u);
        }
        foreach (['saved', 'reference', 'invested'] as $k) self::assertSame(['key' => $k] + $r['stages']['today'], ['key' => $k] + $r['stages'][$k], $k);
        self::assertSame(['today', 'saved', 'invested'], array_column($r['stairs'], 'key'));
        self::assertNull($r['money']);
        // weitere Haushaltszähler (Einliegerwohnung) sind genannt, nicht still weggelassen
        self::assertSame(['other_household_meter'], array_values(array_unique(array_column($r['uncounted'], 'reason_code'))));
        // v3.15.0 (wkf, L-WKF2) — mit dem Namen des Zählers wie in `carriers` (die Seite zeigte die Kennung)
        foreach ($r['uncounted'] as $u) {
            $m = $this->meters->target((string)$u['utility'], (string)$u['meter_id']);
            self::assertNotSame('', trim((string)($m['name'] ?? '')), 'Beispielhaushalt: Zähler mit Namen');
            self::assertSame(trim((string)$m['name']), $u['name'], (string)$u['meter_id']);
        }
        // die geprüfte Anfrage ergibt dieselbe Antwort
        self::assertSame(json_encode($r), json_encode($this->ask(json_decode((string)json_encode($r['inputs'], JSON_PRESERVE_ZERO_FRACTION), true))));
    }

    /**
     * Sparen im Gas-Haus, jeder Schritt auf zweitem Weg:
     *   Gas         1 Grad weniger und 10 % Warmwasser wie in der Werkstatt je Zähler, zusammen gerechnet
     *   Strom       30 W × 24 h × Tage ÷ 1.000 und 2 Ladungen × 2 kWh ÷ 7 × Tage, je Monat × Preis des Monats
     *   Wasser      10 % der Menge × Preis je m³
     */
    public function testSavingByHand(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['saving' => self::SAVING]);
        $gas = $this->svc->compute(['utility' => 'gas', 'meter_id' => 'm_gas_haus', 'room_temp_delta' => -1, 'baseload_pct' => -10], self::TODAY)['totals']['scenario'];
        self::assertEqualsWithDelta([$gas['cost'], $gas['qty']], [self::carrier($r['stages']['saved'], 'gas')['eur_year'], self::carrier($r['stages']['saved'], 'gas')['qty']], 0.11);
        $w = [];
        $power = $this->hh->powerData($this->hh->powerMeter(null, $w), null, self::TODAY, $w)['m'];
        $watt = 0.0; $dryer = 0.0;
        foreach ($power as $m) { $watt += 30 * 24 * $m['days'] / 1000 * $m['unit']; $dryer += 2 * 2 / 7 * $m['days'] * $m['unit']; }
        $s = self::steps($r);
        self::assertEqualsWithDelta([-$watt, -$dryer], [$s['standby'], $s['dryer']], 0.011);
        $water = $this->svc->compute(['utility' => 'wasser', 'meter_id' => 'm_wasser_haupt', 'saving_pct' => 10], self::TODAY)['totals'];
        self::assertEqualsWithDelta($water['delta']['cost'], $s['water'], 0.011);
        self::assertSame(['room', 'hot_water', 'standby', 'dryer', 'water'], array_keys($s), 'feste Reihenfolge');
        // zusammen gerechnet, nicht addiert: Nach „1 Grad weniger“ spart ein günstigerer Preis weniger als allein
        $t = ['tariffs' => ['gas' => ['kind' => 'custom', 'working_price_ct' => 7.5, 'base_eur_month' => 12]]];
        $alone = self::steps($this->ask(['saving' => $t]))['contract'];
        $both = self::steps($this->ask(['saving' => ['room_delta' => -1] + $t]));
        self::assertGreaterThan($alone + 1, $both['contract']);
        // der Trockner ohne Wert je Ladung bleibt aus und wird genannt
        $open = $this->ask(['saving' => ['dryer_loads_week' => 2]]);
        self::assertSame([], self::steps($open));
        self::assertSame([['key' => 'dryer_kwh_per_load', 'for' => 'dryer']], $open['missing']);
    }

    /** Ein Vertrag aus „Wechsel prüfen“ rechnet mit denselben Monatspreisen wie die Werkstatt je Zähler; ohne Angebot bleibt der Hebel aus. */
    public function testContractLikeThePerMeterWorkshop(): void
    {
        $this->load('eigenheim-modern');
        $shadow = array_values(array_filter($this->contracts->list('strom', 'm_strom_haushalt'), fn($c) => !empty($c['is_shadow']) && ($c['price_model'] ?? null) !== 'dynamic'));
        foreach ($shadow as $c) {
            $t = ['kind' => 'contract', 'contract_id' => $c['id']];
            $w = $this->svc->compute(['utility' => 'strom', 'meter_id' => 'm_strom_haushalt', 'tariff' => $t], self::TODAY)['totals']['scenario'];
            self::assertEqualsWithDelta($w['cost'], self::carrier($this->ask(['saving' => ['tariffs' => ['strom' => $t]]])['stages']['saved'], 'strom')['eur_year'], 0.02);
        }
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['saving' => ['tariffs' => ['gas' => ['kind' => 'cheapest']]]]);
        self::assertContains('no_offers', array_column($r['warnings'], 'code'));
        self::assertSame([], self::steps($r));
    }

    // ── Stufe 3: Heizung ────────────────────────────────────────────────

    /**
     * Nur Wärmepumpe an alten Heizkörpern: Gas samt Grundpreis fällt weg, der Strom ist Wärme ÷ Arbeitszahl. Die
     * Arbeitszahl liegt unter der geeichten 3,0, größere Heizkörper erreichen sie genau. Der Hybrid steht dazwischen.
     */
    public function testHeatPumpAndHybridByHand(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(self::GAS + ['invest' => ['heating' => 'heat_pump'], 'costs' => self::COSTS]);
        $ref = $r['stages']['reference']; $inv = $r['stages']['invested'];
        $o = []; foreach ($r['heating']['options'] as $x) $o[$x['key'] . ' ' . $x['surface']] = $x;
        $heat = self::carrier($ref, 'gas')['qty'] * 0.9;
        $power = self::carrier($inv, 'strom')['qty'] - self::carrier($ref, 'strom')['qty'];
        self::assertEqualsWithDelta($heat / $power, $o['heat_pump old']['jaz'], 0.006);
        self::assertSame([0.0, 0.0], [self::carrier($inv, 'gas')['eur_year'], self::carrier($inv, 'gas')['qty']]);
        self::assertSame(3.0, $o['heat_pump large']['jaz']);
        self::assertGreaterThan(2.2, $o['heat_pump old']['jaz']); self::assertLessThan(2.7, $o['heat_pump old']['jaz']);
        // derselbe Strom wie die Haushaltsrechnung mit dieser Arbeitszahl, Monate nach Carnot statt nach Tagen
        $h = $this->hh->compute(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas_haus', 'replace' => ['to' => 'heat_pump', 'jaz' => $heat / $power, 'gas_disconnect' => true]]], self::TODAY);
        self::assertEqualsWithDelta($h['totals']['delta']['eur'], $inv['eur_year'] - $ref['eur_year'], 1.0);

        // Hybrid: gespartes Gas × 0,9 = Wärme der Wärmepumpe = Strom × Arbeitszahl; der Grundpreis bleibt
        $y = $this->ask(self::GAS + ['invest' => ['heating' => 'hybrid', 'hybrid_mode' => 'cheapest'], 'costs' => self::COSTS]);
        $i = $y['stages']['invested'];
        $saved = self::carrier($ref, 'gas')['qty'] - self::carrier($i, 'gas')['qty']; $p = self::carrier($i, 'strom')['qty'] - self::carrier($ref, 'strom')['qty'];
        self::assertEqualsWithDelta($saved * 0.9 / $p, $o['hybrid_cheapest old']['jaz'], 0.006);
        // „immer das Günstigere“ ist die billigste Betriebsweise und nie teurer als der Kessel allein
        self::assertLessThanOrEqual(0.0, $o['hybrid_cheapest old']['delta_eur_year']);
        self::assertLessThanOrEqual($o['hybrid_max old']['delta_eur_year'], $o['hybrid_cheapest old']['delta_eur_year']);
        self::assertGreaterThan($o['hybrid_cheapest old']['fuel_saved_pct'], $o['hybrid_max old']['fuel_saved_pct']);
    }

    /**
     * „So oft wie möglich“: Schaltet der Kessel über 55 °C ganz ein, deckt die Wärmepumpe knapp die Hälfte der Wärme. Wärmt
     * sie an diesen Tagen vor, sind es rund zwei Drittel. Beides steckt in denselben gemessenen Tagen.
     */
    public function testPreheatingExplainsTheShareOfTheHybrid(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(self::GAS);
        $max = array_values(array_filter($r['heating']['options'], fn($x) => $x['key'] === 'hybrid_max'))[0];
        $days = [];
        foreach ($this->consumption->dayTemperatures() as $d => $t) if (in_array((int)substr((string)$d, 0, 4), $r['heating']['days']['years'], true)) $days[] = ['date' => $d, 't' => $t['avg']];
        $d = HeatingPhysics::days($days, 15.0);
        $w = []; $s = ScenarioService::normalize(['utility' => 'gas', 'meter_id' => 'm_gas_haus']);
        $rows = $this->consumption->atDate(self::TODAY, fn() => $this->hh->meterMonths('gas', $this->meters->get('gas', 'm_gas_haus'), $w))['m'];
        $warm = 0.0; $all = 0.0;
        foreach ($d['t'] as $i => $t) {
            $m = $rows[$d['m'][$i]]; $room = $m['qty'] * $m['heat_share'] * $d['heat'][$i]; $water = $m['qty'] * (1 - $m['heat_share']) * $d['even'][$i];
            $all += $room + $water; $warm += $water + (HeatingPhysics::flow('old', $t)['flow'] <= 55.0 ? $room : 0.0);
        }
        self::assertEqualsWithDelta(0.47, $warm / $all, 0.05, 'ohne Vorwärmung');
        self::assertEqualsWithDelta(0.66, $max['hp_share'], 0.05, 'mit Vorwärmung');
        self::assertGreaterThan($warm / $all + 0.12, $max['hp_share']);
    }

    /** Eine eingegebene Arbeitszahl gilt für die gewählte Heizfläche; Fernwärme braucht ihren Preis. */
    public function testEnteredValuesOfTheHeating(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(self::GAS + ['invest' => ['heating' => 'heat_pump', 'jaz' => 3.4], 'costs' => self::COSTS]);
        self::assertEqualsWithDelta(3.4, $r['heating']['options'][1]['jaz'], 0.011);
        $d = $this->ask(self::GAS + ['invest' => ['heating' => 'district'], 'costs' => self::COSTS]);
        self::assertSame([null, 'district_price_open'], [$d['stages']['invested']['eur_year'], $d['stages']['invested']['reason_code']], 'ohne Preis nicht rechenbar, nicht 0');
        self::assertContains(['key' => 'district_ct', 'for' => 'district'], $d['missing']);
        self::assertSame('district_price_open', $d['money']['reason_code']);
        self::assertNull($d['money']['paid_month']);
        $ok = $this->ask(self::GAS + ['invest' => ['heating' => 'district', 'district_ct' => 12, 'district_base_eur_month' => 20], 'costs' => self::COSTS]);
        $c = self::carrier($ok['stages']['invested'], 'district');
        self::assertEqualsWithDelta(self::carrier($ok['stages']['reference'], 'gas')['qty'] * 0.9, $c['qty'], 0.1);
        self::assertEqualsWithDelta($c['qty'] * 0.12 + 240, $c['eur_year'], 0.02);
    }

    // ── Stufe 3: Sonne ──────────────────────────────────────────────────

    /** Neue PV ohne eigene Viertelstunden: weniger Bezug × Preis + Einspeisung × Vergütung; als Spanne zweier Tagesgänge. */
    public function testNewPvByHand(): void
    {
        $this->load('eigenheim-klassisch');
        $in = self::GAS + ['invest' => ['pv_kwp' => 8, 'pv_yield_per_kwp' => 950, 'feed_in_ct' => 7.5], 'costs' => self::COSTS];
        $r = $this->ask($in);
        $s = $r['solar'];
        self::assertSame([7600.0, 'shapes'], [$s['yield_kwh'], $s['profile']]);
        self::assertEqualsWithDelta(7600.0, $s['self_kwh'] + $s['feed_kwh'], 0.2, 'selbst genutzt und eingespeist ergeben den Ertrag');
        self::assertLessThan($s['self_kwh_high'], $s['self_kwh_low'], 'ohne Viertelstunden eine Spanne');
        // v3.15.0 (tf) — die Spanne kommt schon aus den beiden Tagesgängen der Mitte (HomeSolar::SHAPES): abends mehr Last,
        // also weniger Sonne selbst genutzt. Seit K1-2 hielt die Kante „away“ (EDGE_SHAPES) low < high auch dann, wenn
        // beide Tagesgänge gleich rechneten.
        $by = $s['self_kwh_by_profile'];
        self::assertLessThan($by['even'], $by['evening'], 'abends mehr Last: weniger selbst genutzt als gleichmäßig — ' . json_encode($by));
        $now = self::carrier($r['stages']['reference'], 'strom'); $new = self::carrier($r['stages']['invested'], 'strom');
        self::assertEqualsWithDelta($s['self_kwh'], $now['qty'] - $new['qty'], 0.2);
        $price = ($now['eur_year'] - $new['eur_year']) / ($now['qty'] - $new['qty']);
        self::assertEqualsWithDelta($s['self_kwh'] * $price + $s['feed_kwh'] * 0.075, $r['money']['saving_eur_year'], 0.1);
        self::assertEqualsWithDelta(8 * 1500, $r['money']['net_eur'], 1e-9);
        // v3.15.0 (K2, L-K2 F3) — ohne Eingabe zählt die Wartung der PV mit: 26 € je kWp im Jahr (Fraunhofer ISE 2024)
        self::assertSame(8 * 26.0, $r['money']['maintenance_eur_year']);
        self::assertSame((int)ceil(12000 / (($r['money']['saving_eur_year'] - 8 * 26.0) / 12)), $r['money']['paid_month']);
        // der Speicher dazu spart etwas, ohne dass jemand den Eigenverbrauch eintragen muss
        $b = $in; $b['invest']['battery_kwh'] = 5;
        $b = self::steps($this->ask($b));
        self::assertLessThan(-50.0, $b['battery']);
        self::assertGreaterThan(-5 * 365 * 0.9 * 0.35, $b['battery'], 'höchstens eine Ladung am Tag');
        // ohne Vergütung nicht rechenbar, nicht 0
        unset($in['invest']['feed_in_ct']);
        $o = $this->ask($in);
        self::assertSame('feed_in_open', $o['stages']['invested']['reason_code']);
        self::assertContains(['key' => 'feed_in_ct', 'for' => 'solar'], $o['missing']);
    }

    /** Ein Speicher ohne Sonne bringt nichts, und das Geld sagt „nie“. */
    public function testBatteryWithoutSun(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(['invest' => ['battery_kwh' => 5], 'costs' => self::COSTS]);
        self::assertSame(0.0, self::steps($r)['battery']);
        self::assertSame([true, null], [$r['money']['never'], $r['money']['paid_month']]);
    }

    /**
     * Haus mit Wärmepumpe, PV und Viertelstunden: Die Wärmepumpe mit eigenem Zähler zählt in „heute“ mit. Ein Speicher auf den
     * eigenen Viertelstunden spart wie im Modell je Viertelstunde (Haushaltsrechnung), hier in Stundenschritten.
     */
    public function testHouseWithHeatPumpAndQuarterHours(): void
    {
        $this->load('eigenheim-modern');
        $r = $this->ask(['invest' => ['battery_kwh' => 5], 'costs' => self::COSTS]);
        $t = $r['stages']['today'];
        $hp = $this->svc->compute(['utility' => 'strom', 'meter_id' => 'm_strom_waermepumpe'], self::TODAY)['totals']['base'];
        self::assertEqualsWithDelta($hp['cost'], self::carrier($t, 'strom_heat_pump')['eur_year'], 0.02);
        self::assertSame('heat_pump', self::carrier($t, 'strom_heat_pump')['role']);
        $h = $this->hh->compute(['battery' => ['kwh' => 5]], self::TODAY)['totals'];
        self::assertEqualsWithDelta($h['base']['eur'], $t['eur_year'] - self::carrier($t, 'strom_heat_pump')['eur_year'], 0.03, 'heute wie die Haushaltsrechnung, dazu die Wärmepumpe');
        self::assertSame('measured', $r['solar']['profile']);
        self::assertEqualsWithDelta($h['delta']['eur'], self::steps($r)['battery'], abs($h['delta']['eur']) * 0.05, 'Stunden gegen Viertelstunden');
        self::assertSame($r['stages']['invested']['eur_year_low'], $r['stages']['invested']['eur_year_high'], 'gemessen: keine Spanne');
        self::assertNull($r['heating'], 'keine Heizung mit Brennstoff');
        // Sparen im Haus mit PV: weniger Dauerverbrauch senkt den Bezug nur zum Teil, der Rest wird eingespeist
        $s = $this->ask(['saving' => ['standby_watt' => 100]]);
        $dq = self::carrier($s['stages']['today'], 'strom')['qty'] - self::carrier($s['stages']['saved'], 'strom')['qty'];
        $df = self::carrier($s['stages']['saved'], 'pv_einspeisung')['qty'] - self::carrier($s['stages']['today'], 'pv_einspeisung')['qty'];
        self::assertEqualsWithDelta(876.0, $dq + $df, 5.0, '100 W × 8.760 h');
        self::assertGreaterThan(50.0, $df);
    }

    /** Mietwohnung: kein Brennstoff, nur ein Balkonkraftwerk; Einspeisung bringt dort nichts. */
    public function testTenantWithBalcony(): void
    {
        $this->load('mieterin');
        $r = $this->ask(['saving' => ['standby_watt' => 20], 'invest' => ['plug_kwp' => 0.8, 'pv_yield_per_kwp' => 1000], 'costs' => self::COSTS,
            'search' => ['budget_eur' => 1000, 'tenant' => true, 'allow' => ['plug' => true, 'pv' => true, 'heat_pump' => true]]]);
        self::assertSame(560.0, $r['solar']['yield_kwh'], '0,8 kWp × 1.000 × 0,7');
        self::assertSame(0.0, self::carrier($r['stages']['invested'], 'pv_einspeisung')['eur_year']);
        self::assertGreaterThan(0.0, $r['money']['saving_eur_year']);
        self::assertContains('no_price', array_column($r['uncounted'], 'reason_code'), 'Wasser ohne Preis ist genannt');
        self::assertSame(2, $r['search']['evaluated']);
        self::assertContains(['key' => 'pv', 'reason_code' => 'tenant'], $r['search']['excluded']);
        self::assertTrue($r['search']['proposals'][0]['choice']['plug']);
    }

    // ── Geld und Suche ──────────────────────────────────────────────────

    /** Die Investition zählt gegen die Stufe nach dem Sparen: Kostenloses Sparen macht die PV nicht schneller bezahlt. */
    public function testFreeSavingDoesNotPayForThePv(): void
    {
        $this->load('eigenheim-klassisch');
        $pv = ['invest' => ['pv_kwp' => 5, 'feed_in_ct' => 7.5], 'costs' => self::COSTS];
        $a = $this->ask($pv)['money']; $b = $this->ask($pv + ['saving' => ['room_delta' => -1]])['money'];
        self::assertNotNull($a['paid_month']);
        self::assertSame([$a['paid_month'], $a['saving_eur_year'], $a['plus_eur']], [$b['paid_month'], $b['saving_eur_year'], $b['plus_eur']]);
        // ein E-Auto steht auf beiden Seiten; ohne Kraftstoff bleibt es offen und sagt warum
        $car = ['ev' => ['km' => 10000, 'kwh_per_100km' => 18, 'invest_eur' => 1500]];
        $c = $this->ask($pv + $car);
        self::assertSame(['car_fuel_open', null], [$c['ev']['reason_code'], $c['ev']['paid_month']]);
        self::assertGreaterThanOrEqual($a['saving_eur_year'], $c['money']['saving_eur_year'], 'die PV deckt mit dem Auto eher mehr');
        $car['ev']['fuel_saved_eur_year'] = 1200;
        $c = $this->ask($pv + $car)['ev'];
        self::assertSame((int)ceil(1500 / ((1200 - $c['eur_year']) / 12)), $c['paid_month']);
    }

    /** Fehlt ein Preis der Anschaffung, ist das Geld offen mit Grund; „ohnehin fällig“ zieht den neuen Kessel ab; Kredit braucht Zins und Laufzeit. */
    public function testMoneyInputs(): void
    {
        $this->load('eigenheim-klassisch');
        $hp = self::GAS + ['invest' => ['heating' => 'heat_pump', 'surface_new' => 'large']];
        $open = $this->ask($hp);
        self::assertSame(['costs_open', null], [$open['money']['reason_code'], $open['money']['paid_month']]);
        // v3.15.0 (K2) — die Wärmepumpe hat einen Richtwert (Verbraucherzentrale RLP), größere Heizkörper nicht
        // v3.15.0 (W4, Lead F1 A) — dazu offen der Netz-Arbeitspreis für § 14a (kein Vertrag mit Modul-1-Betrag im Gas-Haus)
        self::assertSame(['p14a_ap_ct', 'surface_eur'], array_column($open['missing'], 'key'));
        self::assertSame([['key' => 'heat_pump', 'eur' => 34898.0]], $open['money']['items']);
        self::assertNotNull($open['stages']['invested']['eur_year'], 'die Energiekosten stehen trotzdem da');
        $m = $this->ask($hp + ['costs' => self::COSTS + ['subsidy_eur' => 9000], 'boiler_due' => true])['money'];
        self::assertSame([34000.0, 9000.0, 11000.0, 14000.0], [$m['cost_eur'], $m['subsidy_eur'], $m['avoided_eur'], $m['net_eur']]);
        // v3.15.0 (K2, L-K2) — Kredit: Zins aus dem Länderkern (Bundesbank), Laufzeit als Vorgabe der App; ohne Länderwerte offen
        $k = $this->ask($hp + ['costs' => self::COSTS, 'money' => ['mode' => 'loan']])['money'];
        self::assertSame([null, 4.3, 120], [$k['reason_code'], $k['loan_interest_pct'], $k['loan_months']]);
        $this->settings->set(['country' => 'AT']);
        self::assertSame('loan_open', $this->ask($hp + ['costs' => self::COSTS, 'money' => ['mode' => 'loan']])['money']['reason_code']);
        $this->settings->set(['country' => 'DE']);
        $l = $this->ask($hp + ['costs' => self::COSTS, 'money' => ['mode' => 'mix', 'own_eur' => 4000, 'loan_interest_pct' => 0, 'loan_years' => 10]])['money'];
        self::assertSame([4000.0, 30000.0, 250.0], [$l['own_eur'], $l['loan_eur'], $l['rate_eur_month']]);
    }

    /**
     * Die Suche rechnet alles und findet, was die einzelne Rechnung bestätigt: Jeder Vorschlag ergibt als Auswahl gesendet
     * dieselben Beträge. Mehr Budget macht keinen Vorschlag schlechter, und kein anderer Punkt liegt über der Linie.
     */
    public function testSearchIsCompleteAndConsistent(): void
    {
        $this->load('eigenheim-klassisch');
        $base = self::GAS + ['invest' => ['roof_heat_pct' => 15, 'feed_in_ct' => 7.5], 'costs' => self::COSTS];
        $ask = fn(float $b) => $this->ask($base + ['search' => ['budget_eur' => $b, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'surface' => true, 'pv' => true, 'pv_max_kwp' => 6, 'battery' => true, 'roof' => true]]])['search'];
        $big = $ask(40000);
        // Heizung bleibt, Wärmepumpe und Hybrid je mit zwei Heizflächen = 5; PV aus oder 3 bis 6 kWp × 3 Speicher = 13; Dach 2
        self::assertSame(5 * 13 * 2, $big['evaluated']);
        self::assertContains(['key' => 'district', 'reason_code' => 'not_allowed'], $big['excluded']);
        $tags = array_merge(...array_column($big['proposals'], 'tags'));
        self::assertEqualsCanonicalizing(['smallest', 'fastest', 'most'], $tags);
        foreach ($big['proposals'] as $p) {
            $c = $p['choice'];
            $one = $this->ask(self::GAS + ['costs' => self::COSTS, 'invest' => ['heating' => $c['heating'], 'hybrid_mode' => $c['hybrid_mode'] ?? 'cheapest', 'surface_new' => $c['surface_new'],
                'roof_heat_pct' => $c['roof'] ? 15 : 0, 'pv_kwp' => $c['pv_kwp'], 'battery_kwh' => $c['battery_kwh'], 'feed_in_ct' => 7.5]]);
            self::assertSame([$p['eur_year'], $p['net_eur'], $p['paid_month'], $p['plus_eur']], [$one['stages']['invested']['eur_year'], $one['money']['net_eur'], $one['money']['paid_month'], $one['money']['plus_eur']]);
            self::assertNotSame([], $p['why']);
            foreach ($p['why'] as $w) self::assertContains($w['reason_code'], ['costs_more', 'dearer_month', 'pays_later', 'less_plus', 'over_budget', 'never_pays']);
        }
        $of = function (array $s, string $tag): ?array { foreach ($s['proposals'] as $p) if (in_array($tag, $p['tags'], true)) return $p; return null; };
        $last = null;
        foreach ([5000, 10000, 20000, 40000] as $b) {
            $s = $ask($b);
            foreach ($s['proposals'] as $p) self::assertLessThanOrEqual($b, $p['net_eur']);
            if ($last !== null) {
                self::assertGreaterThanOrEqual($of($last, 'most')['plus_eur'], $of($s, 'most')['plus_eur'], "Budget $b");
                self::assertLessThanOrEqual($of($last, 'fastest')['paid_month'], $of($s, 'fastest')['paid_month']);
            }
            $last = $s;
        }
        foreach ($big['points'] as [$net, $saving]) {
            $at = array_filter($big['frontier'], fn($f) => $f['net_eur'] <= $net + 0.005);
            self::assertGreaterThanOrEqual($saving - 0.006, end($at)['saving_eur_year'], 'kein Punkt über der Linie');
        }
        // v3.15.0 (K3b, Lead F6 A) — je Punkt die Wahl und „bezahlt“ (sortierbare Liste im Experten): gleiche Reihenfolge, jede
        // Kombination genau einmal, jeder Vorschlag mit seiner Wahl und seinem Monat darunter
        self::assertSame(ScenarioStages::COMBO_KEYS, $big['combo_keys']);
        self::assertCount(count($big['points']), $big['combos']);
        $rows = array_map(fn($c) => array_combine($big['combo_keys'], $c), $big['combos']);
        self::assertCount(count($rows), array_unique(array_map(fn($c) => json_encode(array_slice($c, 0, 7)), $big['combos'])), 'jede Kombination einmal');
        foreach ($big['proposals'] as $p) {
            $i = array_search(['heating' => $p['choice']['heating'], 'hybrid_mode' => $p['choice']['hybrid_mode'], 'surface_new' => $p['choice']['surface_new'], 'roof' => $p['choice']['roof'],
                'pv_kwp' => $p['choice']['pv_kwp'], 'battery_kwh' => $p['choice']['battery_kwh'], 'plug' => $p['choice']['plug']], array_map(fn($r) => array_slice($r, 0, 7, true), $rows), true);
            self::assertIsInt($i, 'Vorschlag in der Liste: ' . json_encode($p['choice']));
            self::assertSame([$p['net_eur'], $p['saving_eur_year'], $p['plus_eur'], $p['paid_month']], [$big['points'][$i][0], $big['points'][$i][1], $big['points'][$i][2], $rows[$i]['paid_month']]);
        }
        self::assertSame(['smallest'], array_values(array_intersect($of($ask(1000), 'smallest')['tags'] ?? ['smallest'], ['smallest'])));
        self::assertSame('nothing_pays', $ask(1000)['reason_code'], 'unter 4.500 € gibt es hier nichts');
    }

    // ── Wetter, Grenzen, unordentlicher Haushalt ────────────────────────

    /** Kälter heißt teurer, milder billiger, in jeder Stufe; ein Wetterjahr rechnet mit seinen Heizgradtagen. */
    public function testWeatherOverAllStages(): void
    {
        $this->load('eigenheim-klassisch');
        $in = self::GAS + ['saving' => ['room_delta' => -1], 'invest' => ['heating' => 'hybrid'], 'costs' => self::COSTS];
        $n = $this->ask($in)['stages']; $c = $this->ask($in + ['weather' => ['kind' => 'cold']]); $m = $this->ask($in + ['weather' => ['kind' => 'mild']])['stages'];
        foreach (['today', 'saved', 'invested'] as $k) {
            self::assertGreaterThan($n[$k]['eur_year'] + 20, $c['stages'][$k]['eur_year'], $k);
            self::assertLessThan($n[$k]['eur_year'] - 20, $m[$k]['eur_year'], $k);
        }
        self::assertSame($c['weather']['options']['cold_pct'], $c['weather']['heat_pct']);
        $w = $this->svc->compute(['utility' => 'gas', 'meter_id' => 'm_gas_haus', 'winter_pct' => $c['weather']['heat_pct']], self::TODAY)['totals']['scenario']['cost'];
        self::assertEqualsWithDelta($w, self::carrier($c['stages']['today'], 'gas')['eur_year'], 0.02);
        $y = $this->ask(['weather' => ['kind' => 'year', 'year' => 2024]])['weather']['heat_pct'];
        self::assertNotSame(0.0, $y); self::assertLessThan(40.0, abs($y));
        self::assertContains('weather_unavailable', array_column($this->ask(['weather' => ['kind' => 'year', 'year' => 1951]])['warnings'], 'code'));
    }

    /** Die Investition kann gegen heute statt gegen das Sparen gerechnet werden; die Treppe überspringt dann Stufe 2. */
    public function testBasisToday(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->ask(self::GAS + ['basis' => 'today', 'saving' => ['room_delta' => -1], 'invest' => ['heating' => 'hybrid'], 'costs' => self::COSTS]);
        self::assertSame($r['stages']['today']['eur_year'], $r['stages']['reference']['eur_year']);
        self::assertLessThan($r['stages']['today']['eur_year'], $r['stages']['saved']['eur_year']);
        self::assertSame(['today', 'heating', 'invested'], array_column($r['stairs'], 'key'));
    }

    public function testUnknownMeterAndBadInput(): void
    {
        $this->load('eigenheim-klassisch');
        foreach ([['weather' => ['kind' => 'warm']], ['saving' => ['room_delta' => 9]], ['invest' => ['pv_kwp' => -1]], ['invest' => ['pv_kwp' => 3, 'plug_kwp' => 0.8]], ['ev' => ['km' => 5000]],
                  ['search' => ['allow' => ['pv' => true]]], ['costs' => ['roof_eur' => 'teuer']], ['saving' => ['tariffs' => ['wasser' => ['kind' => 'current']]]]] as $in) {
            try { ScenarioStages::normalize($in); self::fail('nicht abgelehnt: ' . json_encode($in)); } catch (LocalizedException $e) { self::assertSame('errors.forecast.paramInvalid', $e->key); }
        }
        $this->expectException(NotFoundException::class);
        $this->ask(['heat' => ['utility' => 'gas', 'meter_id' => 'gibt_es_nicht']]);
    }

    /** Der unordentliche Haushalt (Lücken, Zählertausch, geschätzte Ablesung, eigene Physik): rechnet oder sagt, warum nicht. */
    public function testTheMessyHouseholdStaysHonest(): void
    {
        $h = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $this->services();
        $in = ['saving' => ['room_delta' => -1, 'hot_water_pct' => 10, 'standby_watt' => 50], 'invest' => ['heating' => 'hybrid'], 'costs' => self::COSTS];
        $r = $this->st->compute($in, '2025-11-15');
        self::assertTrue($r['valid'], (string)$r['reason_code']);
        StagesInvariants::check($r, 'unordentlich');
        $codes = array_column($r['warnings'], 'code');
        self::assertContains('interpolated', $codes, 'Lücken im Gas');
        self::assertContains('poor_fit', $codes, 'die Heizkurve passt schlecht');
        // die vorhandene PV hat keinen Erlös: genannt, nicht mit 0 € gerechnet
        self::assertContains(['key' => 'pv_einspeisung', 'utility' => 'pv_einspeisung', 'meter_id' => null, 'name' => null, 'reason_code' => 'no_price'], $r['uncounted']);
        self::assertNotContains('pv_einspeisung', array_column($r['stages']['today']['by_carrier'], 'key'));
        // heute wie die Haushaltsrechnung desselben Hauses
        $hh = $this->hh->compute(['heat' => ['utility' => 'gas', 'meter_id' => $this->meters->list('gas')[0]['id']]], '2025-11-15')['totals']['base']['eur_by_carrier'];
        foreach (['gas', 'strom'] as $k) self::assertEqualsWithDelta($hh[$k], self::carrier($r['stages']['today'], $k)['eur_year'], 0.02, $k);
        self::assertGreaterThan(0.0, $r['stages']['today']['eur_year']);
        self::assertLessThan($r['stages']['today']['eur_year'], $r['stages']['saved']['eur_year']);
        foreach (['today', 'saved', 'invested'] as $k) self::assertTrue($r['stages'][$k]['eur_year'] !== null || $r['stages'][$k]['reason_code'] !== null);
        // v3.15.0 (K3) — dieselbe Antwort als Fixture für die Oberfläche (tests/werkstatt-stages.test.mjs): Summen und Codes der Seite
        // auch am unordentlichen Haushalt. Neu schreiben wie die übrigen Fixtures (ET_WRITE_FIXTURE=1).
        $file = __DIR__ . '/../../fixtures/scenario-stages/answer-messy.json';
        if (getenv('ET_WRITE_FIXTURE') === '1') {
            file_put_contents($file, json_encode(['persona' => 'messy-household', 'request' => $in, 'as_of' => '2025-11-15', 'response' => $r], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
        }
        $f = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(StagesInvariants::shape($r), StagesInvariants::shape($f['response']), 'Fixture neu schreiben (ET_WRITE_FIXTURE=1)');
    }

    // ── Fixtures für Oberfläche und Bericht ─────────────────────────────

    /** @return iterable<string,array{string,string,array<string,mixed>}> */
    public static function fixtures(): iterable
    {
        yield 'answer' => ['answer', 'eigenheim-klassisch', self::GAS + ['saving' => self::SAVING + ['tariffs' => ['gas' => ['kind' => 'custom', 'working_price_ct' => 8.5, 'base_eur_month' => 12]]],
            'invest' => ['pv_kwp' => 5, 'battery_kwh' => 5, 'feed_in_ct' => 7.5], 'costs' => self::COSTS,
            'search' => ['budget_eur' => 25000, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'surface' => true, 'pv' => true, 'battery' => true]]]];
        yield 'answer-heat-pump' => ['answer-heat-pump', 'eigenheim-klassisch', self::GAS + ['saving' => ['room_delta' => -1], 'ev' => ['km' => 10000, 'kwh_per_100km' => 18, 'fuel_saved_eur_year' => 1200, 'invest_eur' => 1500],
            'invest' => ['heating' => 'heat_pump', 'surface_new' => 'large', 'pv_kwp' => 8, 'battery_kwh' => 5, 'feed_in_ct' => 7.5], 'costs' => self::COSTS + ['subsidy_eur' => 9000], 'boiler_due' => true,
            'money' => ['mode' => 'mix', 'own_eur' => 5000, 'loan_interest_pct' => 4, 'loan_years' => 15, 'power_pct_year' => 2, 'fuel_pct_year' => 3, 'discount_pct' => 3, 'maintenance_eur_year' => 60,
                        'replacements' => [['key' => 'battery', 'after_years' => 15, 'eur' => 3000]]]]];
        yield 'answer-tenant' => ['answer-tenant', 'mieterin', ['saving' => ['standby_watt' => 20], 'invest' => ['plug_kwp' => 0.8], 'costs' => ['plug_eur' => 600],
            'search' => ['budget_eur' => 1000, 'tenant' => true, 'allow' => ['plug' => true]]]];
        yield 'answer-modern' => ['answer-modern', 'eigenheim-modern', ['saving' => ['standby_watt' => 30], 'invest' => ['battery_kwh' => 5], 'costs' => self::COSTS,
            'search' => ['budget_eur' => 15000, 'allow' => ['pv' => true, 'pv_max_kwp' => 5, 'battery' => true]]]];
        // v3.15.0 (W4) — § 14a: neue Wärmepumpe mit E-Auto und Arbeitspreis von Hand (Gas-Haus), „§ 14a anmelden“ für die Wallbox
        yield 'answer-p14a' => ['answer-p14a', 'eigenheim-klassisch', self::GAS + ['p14a' => ['ap_ct' => 9.52, 'install_eur' => 900], 'ev' => ['km' => 12000, 'kwh_per_100km' => 18],
            'invest' => ['heating' => 'heat_pump', 'surface_new' => 'large', 'pv_kwp' => 8, 'feed_in_ct' => 7.5], 'costs' => self::COSTS,
            'search' => ['budget_eur' => 30000, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'pv' => true, 'pv_max_kwp' => 6]]]];
        yield 'answer-p14a-lever' => ['answer-p14a-lever', 'eigenheim-modern', ['saving' => ['standby_watt' => 30, 'p14a' => true], 'invest' => ['battery_kwh' => 5], 'costs' => self::COSTS]];
        // v3.15.0 (co2w, E90) — CO₂-Preis 150 €/t ab 2028 (eigener Wert): Gas-Haus, Wärmepumpe, Kessel ohnehin fällig, Suche mit Hybrid
        yield 'answer-co2' => ['answer-co2', 'eigenheim-klassisch', self::GAS + ['invest' => ['heating' => 'heat_pump', 'surface_new' => 'large'],
            'costs' => self::COSTS + ['subsidy_eur' => 9000], 'boiler_due' => true, 'money' => ['co2_scenario_eur_t' => 150, 'co2_scenario_from' => 2028],
            'search' => ['budget_eur' => 30000, 'allow' => ['heat_pump' => true, 'hybrid' => true]]]];
        // v3.15.0 (co2w, Lead F7 A) — Wärmepumpe zum Richtwert, heute teurer im Monat, ab 2028 mit 150 €/t günstiger (Satz oben)
        yield 'answer-co2-dearer' => ['answer-co2-dearer', 'eigenheim-klassisch', self::GAS + ['invest' => ['heating' => 'heat_pump'], 'money' => ['co2_scenario_eur_t' => 150, 'co2_scenario_from' => 2028]]];
        // v3.15.0 (co2w, Lead F8 A) — Satz oben mit Kredit (wie answer-heat-pump, Kredit 15 Jahre) und mit PV und Speicher (Gas bleibt,
        // gleicher Aufschlag auf beiden Seiten: kein Zusatz)
        yield 'answer-co2-loan' => ['answer-co2-loan', 'eigenheim-klassisch', self::GAS + ['saving' => ['room_delta' => -1],
            'invest' => ['heating' => 'heat_pump', 'surface_new' => 'large', 'pv_kwp' => 8, 'battery_kwh' => 5, 'feed_in_ct' => 7.5], 'costs' => self::COSTS + ['subsidy_eur' => 9000], 'boiler_due' => true,
            'money' => ['mode' => 'mix', 'own_eur' => 5000, 'loan_interest_pct' => 4, 'loan_years' => 15, 'co2_scenario_eur_t' => 150, 'co2_scenario_from' => 2028]]];
        yield 'answer-co2-pv' => ['answer-co2-pv', 'eigenheim-klassisch', self::GAS + ['saving' => self::SAVING, 'invest' => ['pv_kwp' => 5, 'battery_kwh' => 5, 'feed_in_ct' => 7.5],
            'costs' => self::COSTS, 'money' => ['co2_scenario_eur_t' => 150, 'co2_scenario_from' => 2028]]];
    }

    /**
     * Die Fixtures haben die Form der echten Antwort. Neu schreiben:
     * `ET_WRITE_FIXTURE=1 vendor/bin/phpunit --filter 'testTheStagesFixtures|testTheMessyHouseholdStaysHonest'` (v3.15.0, K3: dazu der unordentliche Haushalt).
     */
    #[DataProvider('fixtures')]
    public function testTheStagesFixtures(string $name, string $persona, array $request): void
    {
        $this->load($persona);
        $file = __DIR__ . "/../../fixtures/scenario-stages/$name.json";
        $r = $this->ask($request);
        self::assertTrue($r['valid']);
        if (getenv('ET_WRITE_FIXTURE') === '1') {
            file_put_contents($file, json_encode(['persona' => $persona, 'request' => $request, 'as_of' => self::TODAY, 'response' => $r], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n");
        }
        $f = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(StagesInvariants::shape($r), StagesInvariants::shape($f['response']), 'Fixture neu schreiben (ET_WRITE_FIXTURE=1)');
    }
}
