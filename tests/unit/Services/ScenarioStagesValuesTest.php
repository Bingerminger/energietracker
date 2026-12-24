<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopValues;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (K2, E83) — Die Werkstatt mit vorgeschlagenen Werten: Herkunft an jedem Feld, Kosten aus dem Länderkern, Dämmung aus
 * der Physik, die Förderung nie. Haus A ist das Gas-Haus der Beispieldaten mit Baujahr 1965, Haus B das Haus mit Wärmepumpe.
 */
#[CoversClass(ScenarioStages::class)]
#[CoversClass(WorkshopValues::class)]
final class ScenarioStagesValuesTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    private ScenarioStages $st;

    private function load(string $persona, array $settings = []): void
    {
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents(__DIR__ . "/../../../demo-data/personas/$persona.json"), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        if ($settings !== []) $this->settings->set($settings);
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
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $this->st = new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals);
    }

    /** @return array<string,mixed> */
    private function ask(array $in): array
    {
        $r = $this->st->compute($in, self::TODAY);
        if ($r['valid']) StagesInvariants::check($r, (string)json_encode(array_keys($in)));
        return $r;
    }

    /** @return array<string,array<string,mixed>> */
    private static function values(array $r): array
    {
        return array_column($r['values'], null, 'key');
    }

    /** Kein Wert ohne Quelle: Was „Richtwert“ heißt, nennt Name, Adresse, Stand oder Abruf; ein offener Wert hat keinen Vorschlag. */
    public function testEverySourcedValueNamesItsSource(): void
    {
        $this->load('eigenheim-klassisch', ['baujahr' => 1965]);
        $r = $this->ask(['invest' => ['pv_kwp' => 8, 'battery_kwh' => 5, 'feed_in_ct' => 7.5]]);
        $keys = [];
        foreach ($r['values'] as $v) {
            self::assertContains($v['origin'], ScenarioStages::ORIGINS, $v['key']);
            if ($v['suggested_from'] === 'source') {
                $keys[] = $v['key'];
                foreach (['source', 'source_name', 'source_url', 'checked_on', 'source_status'] as $f) self::assertNotNull($v[$f], "{$v['key']} $f");
            }
            if ($v['value'] === null) self::assertNull($v['suggested_from'], $v['key']);
            if ($v['low'] !== null && $v['high'] !== null && is_float($v['value'])) {
                self::assertTrue($v['low'] <= $v['value'] && $v['value'] <= $v['high'], "{$v['key']}: Vorschlag in der Spanne");
            }
        }
        foreach (['pv_eur_per_kwp', 'battery_eur_per_kwh', 'heat_pump_eur', 'plug_eur', 'loan_interest_pct', 'battery_efficiency', 'maintenance_eur_year', 'ev_km'] as $k) {
            self::assertContains($k, $keys, $k);
        }
        $v = self::values($r);
        self::assertSame(['Verbraucherzentrale NRW', '2026-11-03'], [$v['pv_eur_per_kwp']['source_name'], $v['pv_eur_per_kwp']['as_of']]);
        self::assertSame(['Deutsche Bundesbank', 'Kraftfahrt-Bundesamt', 'Fraunhofer ISE'], [$v['loan_interest_pct']['source_name'], $v['ev_km']['source_name'], $v['battery_efficiency']['source_name']]);
        self::assertSame(['default', 10], [$v['loan_years']['origin'], $v['loan_years']['value']], 'die Laufzeit ist eine Vorgabe der App, kein Richtwert');
        self::assertNull($v['loan_years']['source']);
        // E-Auto: Vorschlag fürs Feld, gerechnet wird erst mit eingegebenen Kilometern; der Verbrauch hat nur eine Spanne
        self::assertSame([11312.0, null], [$v['ev_km']['value'], $v['ev_km']['used']]);
        self::assertSame([null, 'open', 13.4, 29.7, 'S'], [$v['ev_kwh_per_100km']['value'], $v['ev_kwh_per_100km']['origin'], $v['ev_kwh_per_100km']['low'], $v['ev_kwh_per_100km']['high'], $v['ev_kwh_per_100km']['source_status']]);
    }

    /** E83 K-3: Die Förderung bleibt leer, auch wenn alles andere vorgeschlagen ist. */
    public function testSubsidyIsNeverSuggested(): void
    {
        $this->load('eigenheim-klassisch', ['baujahr' => 1965]);
        $r = $this->ask(['heat' => ['surface' => 'large'], 'invest' => ['heating' => 'heat_pump']]);
        $s = self::values($r)['subsidy_eur'];
        self::assertSame([null, null, 'open', 'subsidy_by_application'], [$s['value'], $s['used'], $s['origin'], $s['hint']]);
        self::assertSame([0.0, 34898.0, 34898.0], [$r['money']['subsidy_eur'], $r['money']['cost_eur'], $r['money']['net_eur']]);
        self::assertNull($r['money']['loan_interest_pct'], 'mit Erspartem kein Zins: der Richtwert gilt nur, wenn geliehen wird');
    }

    /**
     * Haus A, „Dach dämmen“ (oberste Geschossdecke): Fläche aus 140 m², U-Werte der Klasse 1958 bis 1968, Kosten auf heute.
     * Die Zahlen ohne Wetter sind getippt (WorkshopValuesTest rechnet sie von Hand); die Ersparnis prüft den Rechenweg mit der
     * Gradtagzahl und der Heizwärme, die die Antwort nennt.
     */
    public function testRoofOfHouseAFromPhysics(): void
    {
        $this->load('eigenheim-klassisch', ['baujahr' => 1965]);
        $r = $this->ask([]);
        $v = self::values($r)['roof_heat_pct'];
        $d = $v['detail'];
        // Handrechnung mit getippten Zahlen (Klimanormal und Heizwärme der Beispieldaten, gerundet):
        // gemessen 13.501 kWh / (3.414 Kd · 24 h) = 164,78 W/K; Tabelle 221,85 W/K → Faktor 0,743; U vorher 0,70 · 0,743 = 0,520
        // Ersparnis 93,1 · (0,520 − 0,24) · 3.414 · 24 / 1000 = 2.135 kWh = 15,8 % der Heizwärme
        // Dämmstärke 4 · (1/0,24 − 1/0,520) = 9,0 cm; Kosten 93,1 · (46,72 + 2,97 · 8,97) · 145,6 / 126,925 = 7.836 €
        self::assertSame([3414.0, 13501.0, 0.743, [0.52, 0.52, 2.1], [9.0, 9.0, 14.8], [2135.0, 2135.0, 28374.0]],
            [$d['degree_days'], $d['heat_kwh'], $d['calibration'], $d['u_before'], $d['thickness_cm'], $d['saving_kwh']]);
        self::assertSame([15.8, 15.8, 80.0], [$v['value'], $v['low'], $v['high']]);
        self::assertSame(7836.0, self::values($r)['roof_eur']['value']);
        self::assertSame(['house', 'insulation_physics'], [$v['origin'], $v['basis']]);
        self::assertSame([93.1, 93.1, 186.2], $d['area_m2']);
        self::assertSame([0.70, 2.1], $d['u_table']);
        self::assertGreaterThan(2500.0, $d['degree_days'], 'Gradtagzahl G20/15 des Normals');
        self::assertLessThan(4500.0, $d['degree_days']);
        // Abgleich: gemessener Wärmeverlust gegen 221,85 W/K der Bauteile nach Tabelle (WorkshopValuesTest von Hand)
        self::assertEqualsWithDelta(min(1.0, $d['heat_kwh'] * 1000 / ($d['degree_days'] * 24) / 221.85), $d['calibration'], 0.002);
        self::assertLessThan(1.0, $d['calibration'], 'das Beispielhaus verliert weniger, als die Pauschalwerte sagen');
        self::assertEqualsWithDelta(0.70 * $d['calibration'], $d['u_before'][0], 0.002);
        self::assertSame(2.1, $d['u_before'][2]);
        self::assertEqualsWithDelta(93.1 * ($d['u_before'][0] - 0.24) * $d['degree_days'] * 24 / 1000, $d['saving_kwh'][0], 2.0);
        self::assertEqualsWithDelta(round(100 * $d['saving_kwh'][0] / $d['heat_kwh'], 1), $v['value'], 0.15);
        self::assertGreaterThan(0.0, $v['value']);
        self::assertLessThanOrEqual(WorkshopValues::HEAT_PCT_MAX, $v['high']);
        $e = self::values($r)['roof_eur'];
        $cm = 4.0 * (1 / 0.24 - 1 / $d['u_before'][0]);
        self::assertEqualsWithDelta(93.1 * (46.72 + 2.97 * $cm) * 145.6 / 126.925, $e['value'], 5.0, 'begehbar, Preisniveau 2023 auf heute');
        self::assertSame(19344.0, $e['high'], 'oben: ein Geschoss, Tabelle massiv 2,1 (WorkshopValuesTest)');
        // Wand und Kellerdecke stehen daneben, nicht in der Rechnung
        foreach (['wall_heat_pct', 'cellar_heat_pct', 'wall_eur', 'cellar_eur'] as $k) {
            self::assertSame(['comparison_only', null], [self::values($r)[$k]['basis'], self::values($r)[$k]['used']], $k);
            self::assertNotNull(self::values($r)[$k]['value'], $k);
        }
        self::assertNull($v['used'], 'nicht gewählt: das Dach wird nicht gerechnet');
        // gewählt mit `invest.roof` (F12): Anteil und Kosten aus dem Vorschlag, die Herkunft bleibt „aus eurem Haus“
        $c = $this->ask(['invest' => ['roof' => true]]);
        $cv = self::values($c)['roof_heat_pct'];
        self::assertSame(['house', 15.8], [$cv['origin'], $cv['used']]);
        self::assertSame(['roof'], array_column($c['money']['items'], 'key'));
        self::assertContains('roof', array_column($c['stairs'], 'key'));
        self::assertLessThan($c['stages']['reference']['eur_year'], $c['stages']['invested']['eur_year']);
        // gewählt mit eigenem Anteil: die Rechnung nimmt den Vorschlag für die Kosten, der Anteil kommt aus der Eingabe
        $m = $this->ask(['invest' => ['roof_heat_pct' => $v['value']]])['money'];
        self::assertSame(['roof'], array_column($m['items'], 'key'));
        self::assertEqualsWithDelta($e['value'], $m['items'][0]['eur'], 0.5, 'dieselbe Zahl wie am Feld');
    }

    /** Beheizter Keller (Einstellung): Er zählt als Geschoss, die Kellerdecke ist keine Grenze der Wärme mehr. */
    public function testHeatedBasementChangesTheEnvelope(): void
    {
        $this->load('eigenheim-klassisch', ['baujahr' => 1965, 'beheizter_keller' => true]);
        $v = self::values($this->ask([]));
        // 140 m² auf zwei Geschosse und den Keller: 1,33 · 140 / 3 = 62,07 m² oberste Geschossdecke
        self::assertSame(62.1, $v['roof_heat_pct']['detail']['area_m2'][0]);
        // Wand: drei Geschosse · (0,66 · 46,67 + 50) = 242,4, minus halbe Kellerfassade 40,4 und Fenster 28 = 174,0 m²
        self::assertSame(174.0, $v['wall_heat_pct']['detail']['area_m2'][0]);
        self::assertSame([null, 'heated_basement'], [$v['cellar_heat_pct']['value'], $v['cellar_heat_pct']['detail']['reason_code']]);
        // gewählt, aber ohne Schätzung (Hausangaben fehlen): offen mit Grund
        $this->settings->set(['baujahr' => null]);
        $r = $this->ask(['invest' => ['roof' => true]]);
        self::assertContains(['key' => 'roof_heat_pct', 'for' => 'roof'], $r['missing']);
        self::assertNull($r['money'], 'ohne Dach keine Anschaffung');
    }

    /** Die Preisentwicklung ist eine neutrale Vorgabe der App (E87 Abschnitt 11), kein Richtwert. */
    public function testPriceDevelopmentIsANeutralDefault(): void
    {
        $this->load('eigenheim-klassisch');
        $v = self::values($this->ask(['money' => ['fuel_pct_year' => 3]]));
        self::assertSame(['default', 0.0, 0.0, null], [$v['power_pct_year']['origin'], $v['power_pct_year']['value'], $v['power_pct_year']['used'], $v['power_pct_year']['source']]);
        self::assertSame(['entered', 3.0], [$v['fuel_pct_year']['origin'], $v['fuel_pct_year']['used']]);
    }

    /** Der unordentliche Haushalt (Lücken, Zählertausch, eigene Physik): Die Dämmung rechnet oder sagt, warum nicht, nie mehr als geheizt. */
    public function testTheMessyHouseholdGetsHonestInsulation(): void
    {
        $h = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', ['wohnflaeche_m2' => 120, 'gebaeudetyp' => 'rh', 'baujahr' => 1972] + $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $this->services();
        $r = $this->st->compute(['invest' => ['roof' => true]], '2025-11-15');
        self::assertTrue($r['valid'], (string)$r['reason_code']);
        StagesInvariants::check($r, 'unordentlich');
        $v = self::values($r)['roof_heat_pct'];
        $d = $v['detail'];
        // Reihenhaus mit zwei Nachbarn, 120 m², Klasse 1969–1978 (Decke massiv 0,60, Holzbalken 0,60); Gradtagzahl aus der eigenen
        // Temperaturgeschichte (kein Klimanormal), Heizwärme 12.811 kWh: Das Haus verliert mehr als die Tabelle, Faktor 1.
        // Von Hand: 79,8 · (0,60 − 0,24) · 3.631 · 24 / 1000 = 2.504 kWh = 19,5 % der Heizwärme
        self::assertSame([0.6, 0.6], $d['u_table']);
        self::assertSame(79.8, $d['area_m2'][0], '1,33 · 120 / 2');
        self::assertSame([1.0, 3631.0, 12811.0, 2504.0, 19.5, 19.5], [$d['calibration'], $d['degree_days'], $d['heat_kwh'], $d['saving_kwh'][0], $v['value'], $v['used']]);
        self::assertGreaterThanOrEqual(0.0, $v['value']);
        self::assertLessThanOrEqual(WorkshopValues::HEAT_PCT_MAX, $v['high']);
        self::assertLessThanOrEqual($d['heat_kwh'] + 1.0, $d['saving_kwh'][0], 'nie mehr gespart, als geheizt wird');
        self::assertEqualsWithDelta(min(WorkshopValues::HEAT_PCT_MAX, round(100 * $d['saving_kwh'][0] / $d['heat_kwh'], 1)), $v['value'], 0.15);
    }
    public function testAsksForHouseDataInsteadOfAssuming(): void
    {
        $this->load('eigenheim-klassisch');
        // v3.15.0 (K3b, F7): der Beispielhaushalt hat jetzt ein Baujahr; ohne es fragt die Werkstatt danach
        $this->settings->set(['baujahr' => null]);
        $v = self::values($this->ask([]))['roof_heat_pct'];
        self::assertSame([null, 'open', 'house_data_missing', ['baujahr']], [$v['value'], $v['origin'], $v['detail']['reason_code'], $v['detail']['ask']]);
        $this->settings->set(['wohnflaeche_m2' => null, 'baujahr' => 1965]);
        $v = self::values($this->ask([]))['roof_heat_pct'];
        self::assertSame(['wohnflaeche_m2'], $v['detail']['ask'], 'ohne gespeicherte Wohnfläche keine 100 m²');
        self::assertSame(100, $this->settings->get('wohnflaeche_m2'), 'die Vorgabe bleibt für andere Leser');
        $this->load('mieterin', ['baujahr' => 1965]);
        self::assertSame('not_estimated_for_type', self::values($this->ask([]))['roof_heat_pct']['detail']['reason_code']);
    }

    /**
     * v3.15.0 (K3b) — ein Dach, das schon so gut gedämmt ist wie das Ziel (`needed: false`), nennt die Suche mit eigenem Grund
     * („schon gut gedämmt“) statt „Wirkung offen“; ein altes Dach ist eine Wahl der Suche, ohne Baujahr bleibt die Wirkung offen.
     */
    public function testAWellInsulatedRoofHasItsOwnReasonInTheSearch(): void
    {
        $search = ['heat' => ['surface' => 'old'], 'search' => ['budget_eur' => 20000, 'allow' => ['roof' => true]]];
        $roofOut = fn(array $r) => array_values(array_filter($r['search']['excluded'], fn($x) => $x['key'] === 'roof'));
        $this->load('eigenheim-klassisch', ['baujahr' => 1965]);
        $old = $this->ask($search);
        self::assertTrue(self::values($old)['roof_heat_pct']['detail']['needed']);
        self::assertSame([], $roofOut($old), 'ein altes Dach ist eine Wahl der Suche');
        $this->load('eigenheim-klassisch', ['baujahr' => 2022]);
        $new = $this->ask($search);
        self::assertFalse(self::values($new)['roof_heat_pct']['detail']['needed']);
        self::assertSame([['key' => 'roof', 'reason_code' => 'roof_insulated']], $roofOut($new));
        // ein eigener Anteil (mit eigenen Kosten, für ein „fertiges“ Dach gibt es keinen Richtwert) gilt auch hier
        $own = $this->ask(['search' => ['roof_heat_pct' => 10] + $search['search'], 'costs' => ['roof_eur' => 5000]] + $search);
        self::assertSame([], $roofOut($own), 'ein eigener Anteil gilt auch für ein gut gedämmtes Dach');
        $this->settings->set(['baujahr' => null]);
        self::assertSame([['key' => 'roof', 'reason_code' => 'roof_effect_open']], $roofOut($this->ask($search)));
    }

    /** Haus B, von Hand: PV 8,5 kWp (Klasse über 8 bis 9: 1.520 €/kWp), Speicher 7 kWh (über 6 bis 8: 480 €/kWh), Wartung, Ersatz. */
    public function testPvAndBatteryOfHouseBByHand(): void
    {
        $this->load('eigenheim-modern');
        $m = $this->ask(['invest' => ['pv_kwp' => 8.5, 'battery_kwh' => 7, 'feed_in_ct' => 7.5]])['money'];
        self::assertSame([['key' => 'pv', 'eur' => 12920.0], ['key' => 'battery', 'eur' => 3360.0]], $m['items'], '8,5 · 1.520 und 7 · 480');
        self::assertSame(16280.0, $m['cost_eur']);
        self::assertSame(221.0, $m['maintenance_eur_year'], '8,5 · 26 € (Fraunhofer ISE)');
        self::assertSame([['key' => 'battery', 'after_years' => 15, 'eur' => 1512.0]], $m['replacements'], '0,45 · 3.360 nach 15 Jahren');
        // eingegeben geht vor: eigener Preis, keine Wartung, kein Ersatz
        $o = $this->ask(['invest' => ['pv_kwp' => 8.5, 'battery_kwh' => 7, 'feed_in_ct' => 7.5], 'costs' => ['pv_eur_per_kwp' => 1300],
                         'money' => ['maintenance_eur_year' => 0, 'replacements' => []]])['money'];
        self::assertSame([11050.0, 0.0, []], [$o['items'][0]['eur'], $o['maintenance_eur_year'], $o['replacements']]);
        self::assertSame('entered', self::values($this->ask(['costs' => ['pv_eur_per_kwp' => 1300]]))['pv_eur_per_kwp']['origin']);
    }

    /** Die Suche läuft mit Richtwerten allein; Größen ohne Richtwert (PV unter 4 kWp) fallen heraus, statt geschätzt zu werden. */
    public function testSearchWithSourcedValuesAlone(): void
    {
        $this->load('eigenheim-klassisch', ['baujahr' => 1965]);
        $r = $this->ask(['heat' => ['surface' => 'old'], 'invest' => ['feed_in_ct' => 7.5],
            'search' => ['budget_eur' => 40000, 'allow' => ['heat_pump' => true, 'pv' => true, 'battery' => true, 'roof' => true, 'pv_max_kwp' => 8]]]);
        $why = array_column($r['search']['excluded'], 'reason_code', 'key');
        foreach (['heat_pump', 'pv', 'battery', 'roof'] as $g) self::assertArrayNotHasKey($g, $why, $g);
        self::assertNotSame([], $r['search']['proposals']);
        foreach ($r['search']['proposals'] as $p) self::assertTrue($p['choice']['pv_kwp'] == 0 || $p['choice']['pv_kwp'] >= 4, 'keine PV unter 4 kWp');
    }

    /** Ohne Länderwerte (Österreich) bleibt alles offen wie bisher: kein deutscher Preis, kein deutscher Zins. */
    public function testOtherCountryStaysOpen(): void
    {
        $this->load('eigenheim-klassisch', ['baujahr' => 1965, 'country' => 'AT']);
        $r = $this->ask(['invest' => ['pv_kwp' => 8, 'feed_in_ct' => 7.5], 'money' => ['mode' => 'loan']]);
        $v = self::values($r);
        foreach (['pv_eur_per_kwp', 'heat_pump_eur', 'plug_eur', 'loan_interest_pct', 'roof_heat_pct', 'ev_km', 'maintenance_eur_year'] as $k) {
            self::assertSame([null, null], [$v[$k]['value'], $v[$k]['source_name']], $k);
        }
        self::assertSame('costs_open', $r['money']['reason_code']);
        self::assertSame([0.0, []], [$r['money']['maintenance_eur_year'], $r['money']['replacements']]);
    }
}
