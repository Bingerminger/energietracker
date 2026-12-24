<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioPv;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (W1, E58/E59) — Haushaltsrechnung, der reine Kern von Hand gerechnet: ein Gas-Haus mit vorhandener PV (ohne
 * Viertelstunden, also mit Spanne) tauscht die Heizung gegen eine Wärmepumpe. Eingaben und Erwartungen sind getippt,
 * nicht aus den Bausteinen der App erzeugt; jeder Schritt steht im Kommentar.
 *
 * Das Haus (je Monat, Januar | Juli | die übrigen zehn):
 *   Gas        2.000 | 300 | 1.000 kWh, Vertrag 10 € fest + 10 ct/kWh, CO₂ 0,2 kg/kWh, Heizanteil 0,8
 *   Strom      300 kWh je Monat am Hausanschluss, 12 € fest + 30 ct/kWh, CO₂ 0,4 kg/kWh
 *   PV         Erzeugung 100 | 800 | 400, Einspeisung 20 | 500 | 200, Bezug laut PV-Jahr 300 | 150 | 250 kWh, 8 ct
 *   Tausch     Nutzungsgrad 0,9, JAZ 3,0 übers Jahr gleich (keine Form), Wärmepumpe 12.000 €, Zuschuss 9.000 €
 *
 * Wärme = Gas × 0,9: 1.800 | 270 | 900; Strom der Wärmepumpe = Wärme ÷ 3: 600 | 90 | 300 kWh (3.690 im Jahr).
 * PV-Spanne je Monat (monthEdge): unten deckt die PV nichts (Bezug + Last), oben höchstens die Einspeisung:
 *   Januar   oben 20 aus der PV → Bezug +580, Einspeisung −20; unten +600; Mitte +590, Einspeisung −10
 *   Juli     oben 90 aus der PV → Bezug +0, Einspeisung −90;  unten +90;  Mitte +45,  Einspeisung −45
 *   übrige   oben 200 aus der PV → Bezug +100, Einspeisung −200; unten +300; Mitte +200, Einspeisung −100
 * Kosten im Jahr (Mitte):
 *   Gas       heute 210 + 40 + 10 × 110 = 1.350 €; danach nur der feste Teil 12 × 10 = 120 €      → −1.230,00 €
 *   Strom     heute 12 × (12 + 90) = 1.224 €; dazu 0,30 × (590 + 45 + 10 × 200) = 790,50 €         → +790,50 €
 *   Erlös     heute −(20 + 500 + 10 × 200) × 0,08 = −201,60 €; danach −(10 + 455 + 10 × 100) × 0,08 = −117,20 € → +84,40 €
 *   zusammen  −355,10 € im Jahr; unten (PV deckt nichts) −1.230 + 0,30 × 3.690 = −123,00 €;
 *             oben −1.230 + 0,30 × (580 + 0 + 1.000) + 0,08 × (20 + 90 + 2.000) = −587,20 €
 * CO₂: heute 12.300 × 0,2 + 3.600 × 0,4 = 3.900 kg; danach (3.600 + 2.635) × 0,4 = 2.494 kg → −1.406 kg.
 * Bezahlt gemacht: 3.000 € ÷ 355,10 € = 8,4 → im 9. Jahr; oben 3.000 ÷ 587,20 = 5,1 → im 6.; unten 24,4 Jahre → nicht
 * in 20 Jahren.
 */
#[CoversClass(ScenarioHousehold::class)]
#[CoversClass(ScenarioPv::class)]
final class ScenarioHouseholdCoreTest extends TestCase
{
    /** @return array<int,float> Januar, Juli, sonst */
    private static function per(float $jan, float $jul, float $other): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) $out[$m] = $m === 1 ? $jan : ($m === 7 ? $jul : $other);
        return $out;
    }

    /** @return array<string,mixed> die Daten des Hauses aus dem Kopf der Klasse */
    private static function house(?array $pv = null, bool $powerPrice = true): array
    {
        $days = [];
        for ($m = 1; $m <= 12; $m++) $days[$m] = (int)date('t', mktime(12, 0, 0, $m, 1, 2027));
        $gas = self::per(2000.0, 300.0, 1000.0);
        $heat = ['utility' => 'gas', 'delivery' => false, 'has_heat' => true, 'co2' => 0.2, 'shape' => null, 'shape_source' => null,
                 'hdd_base' => 15.0, 'm' => []];
        $power = ['known' => true, 'm' => [], 'co2' => array_fill(1, 12, 0.4)];
        for ($m = 1; $m <= 12; $m++) {
            $ym = sprintf('2027-%02d', $m);
            $heat['m'][$m] = ['ym' => $ym, 'month' => $m, 'days' => $days[$m], 'qty' => $gas[$m], 'heat_share' => 0.8,
                              'fixed' => 10.0, 'unit' => 0.10, 'deduct' => 0.0, 'hdd_delta' => 0.0];
            $power['m'][$m] = ['ym' => $ym, 'days' => $days[$m], 'qty' => 300.0, 'fixed' => 12.0, 'unit' => $powerPrice ? 0.30 : null,
                               'deduct' => 0.0, 'origin' => $powerPrice ? 'contract' : null];
        }
        if ($pv === null) {
            $gen = self::per(100.0, 800.0, 400.0);
            $feed = self::per(20.0, 500.0, 200.0);
            $imp = self::per(300.0, 150.0, 250.0);
            $pv = ['source' => 'months', 'year' => null, 'series' => null, 'normal' => false, 'warnings' => [], 'hp_w' => null, 'ev_w' => null,
                   'hp_days' => 'even', 'months' => [], 'feed_ct' => array_fill(1, 12, 8.0)];
            for ($m = 1; $m <= 12; $m++) {
                $pv['months'][$m] = ['ym' => sprintf('2026-%02d', $m), 'days' => $days[$m],
                    'base' => ['gen' => $gen[$m], 'feed' => $feed[$m], 'import' => $imp[$m], 'charge' => 0.0, 'discharge' => 0.0]];
            }
        }
        return ['days' => $days, 'heat' => $heat, 'power' => $power, 'pv' => $pv];
    }

    private static function request(array $replace = []): array
    {
        return ScenarioHousehold::normalize([
            'heat' => ['utility' => 'gas', 'meter_id' => 'm_gas', 'replace' => $replace + ['to' => 'heat_pump', 'jaz' => 3.0, 'efficiency_old' => 0.9,
                'invest_eur' => 12000, 'subsidy_eur' => 9000]],
        ]);
    }

    public function testGasHouseWithPvByHand(): void
    {
        $s = self::request();
        $r = ScenarioHousehold::run(self::house(), ScenarioHousehold::variant($s));
        self::assertSame([], $r['missing']);
        self::assertTrue($r['range'], 'ohne Viertelstunden eine Spanne');
        self::assertEqualsWithDelta(-355.10, $r['delta']['mid'], 1e-6);
        self::assertEqualsWithDelta(-587.20, $r['delta']['low'], 1e-6, 'unten: die PV deckt, so viel sie kann');
        self::assertEqualsWithDelta(-123.00, $r['delta']['high'], 1e-6, 'oben: die PV deckt nichts von der neuen Last');
        $t = $r['totals'];
        self::assertEqualsWithDelta(['gas' => 1350.0, 'strom' => 1224.0, 'pv_einspeisung' => -201.6], $t['base']['eur'], 1e-6);
        self::assertEqualsWithDelta(['gas' => 120.0, 'strom' => 2014.5, 'pv_einspeisung' => -117.2], $t['scen']['eur'], 1e-6);
        self::assertEqualsWithDelta(['gas' => -1230.0, 'strom' => 790.5, 'pv_einspeisung' => 84.4], $t['delta_by_carrier'], 1e-6);
        self::assertEqualsWithDelta(['gas' => 12300.0, 'strom' => 3600.0, 'pv_einspeisung' => 2520.0], $t['base']['kwh'], 1e-6);
        self::assertEqualsWithDelta(['gas' => 0.0, 'strom' => 6235.0, 'pv_einspeisung' => 1465.0], $t['scen']['kwh'], 1e-6);
        self::assertEqualsWithDelta(3900.0, $t['base']['co2'], 1e-6);
        self::assertEqualsWithDelta(2494.0, $t['scen']['co2'], 1e-6);
        self::assertEqualsWithDelta(-1406.0, $r['co2']['mid'], 1e-6);

        // Januar einzeln: Gas 210 → 10, Strom 102 → 279, Erlös −1,60 → −0,80
        $jan = $r['months'][1];
        self::assertEqualsWithDelta(600.0, $jan['hp'], 1e-9);
        self::assertEqualsWithDelta(1800.0, $jan['heat'], 1e-9);
        self::assertEqualsWithDelta(['gas' => 10.0, 'strom' => 279.0, 'pv_einspeisung' => -0.8], $jan['mid']['scen']['eur'], 1e-6);
        self::assertEqualsWithDelta(10.0, $jan['from_pv'], 1e-9, 'Mitte: 20 kWh oben, 0 unten');
        self::assertEqualsWithDelta(20.0, $jan['from_pv_low'], 1e-9, 'die günstige Grenze: PV deckt 20 kWh');
        self::assertEqualsWithDelta(0.0, $jan['from_pv_high'], 1e-9);
        self::assertEqualsWithDelta(3.0, $jan['jaz'], 1e-12);
        // Jahr: 3.690 kWh Strom für 11.070 kWh Wärme, die PV deckt in der Mitte 10 + 45 + 10 × 100 = 1.055 kWh
        self::assertEqualsWithDelta(3690.0, array_sum(array_column($r['months'], 'hp')), 1e-6);
        self::assertEqualsWithDelta(1055.0, array_sum(array_column($r['months'], 'from_pv')), 1e-6);
        self::assertEqualsWithDelta(2110.0, array_sum(array_column($r['months'], 'from_pv_low')), 1e-6);

        $inv = ScenarioHousehold::invest($s);
        self::assertSame(3000.0, $inv['total_eur']);
        $p = ScenarioHousehold::payback($inv['total_eur'], $r['delta']['mid'], $r['delta']['low'], $r['delta']['high'], 0.0, 20);
        self::assertSame([9, 6, null], [$p['years'], $p['years_low'], $p['years_high']]);
        self::assertFalse($p['beyond_horizon']);
        self::assertSame(355.1, $p['saving_eur_year']);
        self::assertCount(21, $p['curve']);
        self::assertSame(['year' => 0, 'eur' => -3000.0, 'eur_low' => -3000.0, 'eur_high' => -3000.0,
                          'disc_eur' => -3000.0, 'disc_eur_low' => -3000.0, 'disc_eur_high' => -3000.0], $p['curve'][0]);
        self::assertSame(195.9, $p['curve'][9]['eur'], '9 × 355,10 − 3.000');
        // Stufe 3 — eine Regel für Grenzen auch im Verlauf: `eur_low` die kleinere Summe (aus der ungünstigeren Differenz)
        self::assertSame([9 * 123.0 - 3000, 9 * 587.2 - 3000], [$p['curve'][9]['eur_low'], $p['curve'][9]['eur_high']]);
    }

    /**
     * Das Rechenbeispiel der Anleitung (DE und EN, nach `<!-- doc-claim: werkstatt-household-example`): jede Zahl hinter
     * „=“ rechnet die App (Januar des Hauses oben: Wärme, Strom der Wärmepumpe, aus der PV, Gas danach, Strom mehr).
     */
    public function testTheGuideExampleIsTheAppsCalculation(): void
    {
        $r = ScenarioHousehold::run(self::house(), ScenarioHousehold::variant(self::request()));
        $jan = $r['months'][1];
        $want = [$jan['heat'], $jan['hp'], $jan['from_pv'], $jan['mid']['scen']['eur']['gas'], $jan['mid']['delta']['strom']];
        self::assertEqualsWithDelta([1800.0, 600.0, 10.0, 10.0, 177.0], $want, 1e-6, 'das Haus der Anleitung');
        foreach (['docs/anleitungen/was-waere-wenn.md' => 'de', 'docs/en/anleitungen/was-waere-wenn.md' => 'en'] as $rel => $lang) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            $pos = strpos($text, '<!-- doc-claim: werkstatt-household-example');
            self::assertNotFalse($pos, "$rel: Beispiel fehlt");
            preg_match('/```text\n(.*?)```/s', substr($text, (int)$pos), $mm);
            preg_match_all('/=\s*([\d.,]+)/u', $mm[1] ?? '', $all);
            $num = fn(string $s) => (float)($lang === 'de' ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s));
            self::assertEqualsWithDelta($want, array_map($num, $all[1]), 1e-9, $rel);
        }
    }

    /**
     * Stufe 2 von Hand: dasselbe Gas-Haus ohne PV, dazu eine neue PV aus dem Angebot: 6.000 kWh im Jahr, Anteil Januar
     * 2 %, Juli 15 %, übrige je 8,3 %; Eigenverbrauch laut Angebot 30 bis 50 %, Vergütung 7 ct, Kosten 12.000 €.
     *   Erzeugung    120 | 900 | 498 kWh; Bedarf = Strom 300 + Wärmepumpe: 900 | 390 | 600
     *   unten 30 %   selbst 36 | 270 | 149,4 (Jahr 1.800), eingespeist 84 | 630 | 348,6 (4.200)
     *   oben 50 %    selbst 60 | 390 (so viel Bedarf) | 249 (2.940), eingespeist 60 | 510 | 249 (3.060)
     *   Kosten       Gas −1.230; Strom 0,30 × (3.690 − 1.800) = +567 bzw. 0,30 × (3.690 − 2.940) = +225;
     *                Erlös −0,07 × 4.200 = −294 bzw. −0,07 × 3.060 = −214,20
     *   Differenz    oben −1.219,20 (eur_low), unten −957,00 (eur_high), Mitte −1.088,10
     *   Bezahlt      12.000 + 12.000 − 9.000 = 15.000 €: Mitte 13,8 → im 14. Jahr, oben 12,3 → 13., unten 15,7 → 16.
     */
    public function testNewPvFromAnOfferByHand(): void
    {
        $d = self::house();
        $d['pv'] = null;
        $d['pv_new_shape'] = [];
        for ($m = 1; $m <= 12; $m++) $d['pv_new_shape'][$m] = $m === 1 ? 0.02 : ($m === 7 ? 0.15 : 0.083);
        $s = ScenarioHousehold::normalize(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas', 'replace' => ['to' => 'heat_pump', 'jaz' => 3.0,
            'efficiency_old' => 0.9, 'invest_eur' => 12000, 'subsidy_eur' => 9000]],
            'pv' => ['new' => ['yield_kwh' => 6000, 'kwp' => 7.5, 'orientation' => 'south', 'self_use_pct_low' => 30, 'self_use_pct_high' => 50,
                               'feed_in_ct' => 7, 'invest_eur' => 12000]]]);
        $r = ScenarioHousehold::run($d, ScenarioHousehold::variant($s));
        self::assertSame([], $r['missing']);
        self::assertTrue($r['range']);
        self::assertEqualsWithDelta(-1088.10, $r['delta']['mid'], 1e-6);
        self::assertEqualsWithDelta(-1219.20, $r['delta']['low'], 1e-6, 'oben: 50 % selbst genutzt');
        self::assertEqualsWithDelta(-957.00, $r['delta']['high'], 1e-6, 'unten: 30 % selbst genutzt');
        self::assertEqualsWithDelta(['gas' => -1230.0, 'strom' => 396.0, 'pv_einspeisung' => -254.1], $r['totals']['delta_by_carrier'], 1e-6);
        $jul = $r['months'][7];
        self::assertEqualsWithDelta([900.0, 330.0, 390.0, 270.0], [$jul['pv_new'], $jul['pv_new_su'], $jul['pv_new_su_low'], $jul['pv_new_su_high']], 1e-9,
            'Juli: oben nur so viel, wie der Bedarf aufnimmt');
        self::assertEqualsWithDelta(6000.0, array_sum(array_column($r['months'], 'pv_new')), 1e-6);
        $inv = ScenarioHousehold::invest($s);
        self::assertSame(15000.0, $inv['total_eur']);
        self::assertSame(12000.0, $inv['items']['pv_new']);
        $p = ScenarioHousehold::payback($inv['total_eur'], $r['delta']['mid'], $r['delta']['low'], $r['delta']['high'], 0.0, 20);
        self::assertSame([14, 13, 16], [$p['years'], $p['years_low'], $p['years_high']]);
        // ein Speicher mit der neuen PV (ohne vorhandene PV): oben lädt er aus dem Rest und senkt den Netzbezug weiter;
        // Juli oben: Rest 900 − 390 = 510, Bedarf danach 0 → nichts zu entladen; Januar oben: Rest 60, Bedarf 840 → 5 × 31
        // = 155 begrenzt auf 60, entladen 0,9 × 60 = 54
        $sb = ScenarioHousehold::normalize(['pv' => $s['pv'], 'battery' => ['kwh' => 5]] + $s);
        $rb = ScenarioHousehold::run($d, ScenarioHousehold::variant($sb));
        self::assertLessThan($r['delta']['low'], $rb['delta']['low'], 'oben spart der Speicher');
        self::assertEqualsWithDelta($r['delta']['high'], $rb['delta']['high'], 1e-9, 'unten bleibt er leer');
        self::assertEqualsWithDelta(60.0 - 0.0, $rb['months'][1]['pv_new_su_low'], 1e-9, 'selbst genutzt ohne den Speicher gezählt');
        // Ertrag ± 10 % in der Empfindlichkeit
        $by = array_column(ScenarioHousehold::sensitivity($d, ScenarioHousehold::variant($s), 15000.0, 0.0, 20, null), null, 'key');
        self::assertArrayHasKey('pv_yield', $by);
        self::assertLessThan($by['pv_yield']['low']['delta_eur'], $by['pv_yield']['high']['delta_eur'], 'mehr Ertrag spart mehr');
        self::assertLessThan($r['delta']['mid'], $by['pv_yield']['high']['delta_eur'], '+10 %: günstiger als die Mitte');
        self::assertGreaterThan($r['delta']['mid'], $by['pv_yield']['low']['delta_eur'], '−10 %: teurer als die Mitte');
        // ohne Angabe zum Eigenverbrauch: die Grenzen 0 bis „so viel der Bedarf aufnimmt“, mit Warnung im Dienst
        $b = ScenarioHousehold::normalize(['pv' => ['new' => ['yield_kwh' => 6000, 'feed_in_ct' => 7]]]);
        $rb = ScenarioHousehold::run($d, ScenarioHousehold::variant($b));
        self::assertEqualsWithDelta(0.0, array_sum(array_column($rb['months'], 'pv_new_su_high')), 1e-9, 'unten nichts selbst genutzt');
        self::assertEqualsWithDelta(120.0 + 300.0 + 10 * 300.0, array_sum(array_column($rb['months'], 'pv_new_su_low')), 1e-6,
            'oben je Monat min(Erzeugung, Bedarf 300)');
        // ohne Vergütung kein Betrag
        $nf = ScenarioHousehold::normalize(['pv' => ['new' => ['yield_kwh' => 6000]]]);
        self::assertContains('no_feed_price_new', ScenarioHousehold::run($d, ScenarioHousehold::variant($nf))['missing']);
    }

    /**
     * E72 (EEG 2027) von Hand, „Schalter an“ mit **erfundenen** Werten (Anteil 0,4, immer ab 15 kW; nicht die des
     * Gesetzes, die kommen erst nach der Verkündung in den Länderkern). Das Haus und die neue PV wie oben (6.000 kWh,
     * 30 bis 50 % selbst genutzt, 7 ct):
     *   unten 30 %   eingespeist ohne Grenze 84 | 630 | 348,6 (4.200); mit Grenze höchstens 0,4 × davon:
     *                33,6 | 252 | 139,44 (1.680), abgeschnitten 50,4 | 378 | 209,16 (2.520)
     *                Erlös −0,07 × 1.680 = −117,60; Differenz −1.230 + 567 − 117,60 = −780,60 (vorher −957,00)
     *   oben 50 %    ohne Verlust (die günstige Grenze): −1.219,20 wie oben
     *   Mitte        selbst genutzt (1.800 + 2.940) ÷ 2 = 2.370, eingespeist (1.680 + 3.060) ÷ 2 = 2.370:
     *                −1.230 + 0,30 × (3.690 − 2.370) − 0,07 × 2.370 = −1.230 + 396 − 165,90 = −999,90
     * Ob die Grenze gilt: ohne Smart Meter oder ab 15 kW immer, mit Smart Meter darunter nie, offen oder ohne kWp als
     * Spanne; mit der Rechnung F1 A wirkt „immer“ und „Spanne“ gleich (unten gekappt, oben nicht).
     */
    public function testTheFeedInLimitOfEeg2027ByHand(): void
    {
        $d = self::house();
        $d['pv'] = null;
        $d['pv_new_shape'] = [];
        for ($m = 1; $m <= 12; $m++) $d['pv_new_shape'][$m] = $m === 1 ? 0.02 : ($m === 7 ? 0.15 : 0.083);
        $ask = fn(array $new): array => ScenarioHousehold::normalize(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas', 'replace' => ['to' => 'heat_pump',
            'jaz' => 3.0, 'efficiency_old' => 0.9, 'invest_eur' => 12000, 'subsidy_eur' => 9000]],
            'pv' => ['new' => $new + ['yield_kwh' => 6000, 'kwp' => 7.5, 'self_use_pct_low' => 30, 'self_use_pct_high' => 50, 'feed_in_ct' => 7]]]);
        $cap = ['share' => 0.4, 'always_from_kw' => 15.0, 'source' => 'de.eeg.2027'];

        // Schalter aus (keine Grenze aus dem Länderkern): jede Wahl rechnet wie bisher
        foreach (['yes', 'no', 'open'] as $sm) {
            $r = ScenarioHousehold::run($d, ScenarioHousehold::variant($ask(['smart_meter' => $sm])));
            self::assertEqualsWithDelta([-1088.10, -1219.20, -957.00], [$r['delta']['mid'], $r['delta']['low'], $r['delta']['high']], 1e-6, "aus, $sm");
            self::assertSame(0.0, array_sum(array_column($r['months'], 'pv_new_cut')), "aus, $sm: nichts abgeschnitten");
        }

        // Schalter an, ohne Smart Meter: unten gekappt, oben nicht
        $d['pv_new_cap'] = $cap;
        $r = ScenarioHousehold::run($d, ScenarioHousehold::variant($ask(['smart_meter' => 'no'])));
        self::assertSame([], $r['missing']);
        self::assertEqualsWithDelta(-999.90, $r['delta']['mid'], 1e-6);
        self::assertEqualsWithDelta(-1219.20, $r['delta']['low'], 1e-6, 'oben ohne Verlust');
        self::assertEqualsWithDelta(-780.60, $r['delta']['high'], 1e-6, 'unten höchstens 0,4 × die Einspeisung');
        self::assertEqualsWithDelta(['gas' => -1230.0, 'strom' => 396.0, 'pv_einspeisung' => -165.9], $r['totals']['delta_by_carrier'], 1e-6);
        self::assertEqualsWithDelta([50.4, 378.0, 209.16], [$r['months'][1]['pv_new_cut'], $r['months'][7]['pv_new_cut'], $r['months'][2]['pv_new_cut']],
            1e-9, 'abgeschnitten je Monat');
        self::assertEqualsWithDelta(2520.0, array_sum(array_column($r['months'], 'pv_new_cut')), 1e-6);
        // selbst genutzt bleibt (die Grenze gilt für die Einspeisung)
        self::assertEqualsWithDelta([330.0, 390.0, 270.0], [$r['months'][7]['pv_new_su'], $r['months'][7]['pv_new_su_low'], $r['months'][7]['pv_new_su_high']], 1e-9);

        // mit Smart Meter unter der Grenze: wie ohne Grenze; ab der Leistung, offen und ohne kWp: gekappt
        $plain = ScenarioHousehold::run($d, ScenarioHousehold::variant($ask(['smart_meter' => 'yes'])));
        self::assertEqualsWithDelta([-1088.10, -957.00], [$plain['delta']['mid'], $plain['delta']['high']], 1e-6, 'ja, 7,5 kW');
        foreach ([['smart_meter' => 'yes', 'kwp' => 15], ['smart_meter' => 'yes', 'kwp' => null], ['smart_meter' => 'open'], []] as $new) {
            $x = ScenarioHousehold::run($d, ScenarioHousehold::variant($ask($new)));
            self::assertEqualsWithDelta([-999.90, -780.60], [$x['delta']['mid'], $x['delta']['high']], 1e-6, json_encode($new));
        }

        // die Regel, ob sie gilt, und die Grenze der Einspeisung als reine Funktionen
        self::assertSame(['always', 'none', 'always', 'range', 'range', 'always'], [
            ScenarioHousehold::capApplies('no', 7.5, $cap), ScenarioHousehold::capApplies('yes', 7.5, $cap),
            ScenarioHousehold::capApplies('yes', 15.0, $cap), ScenarioHousehold::capApplies('yes', null, $cap),
            ScenarioHousehold::capApplies('open', 7.5, $cap), ScenarioHousehold::capApplies('open', 20.0, $cap)]);
        self::assertSame([50.0, 0.0, 100.0, 0.0], [ScenarioHousehold::cappedFeed(100.0, 0.5), ScenarioHousehold::cappedFeed(-5.0, 0.5),
            ScenarioHousehold::cappedFeed(100.0, 1.2), ScenarioHousehold::cappedFeed(100.0, -1.0)]);
    }

    /**
     * Stufe 3 — was die Anleitung (§ 6c, DE und EN) über Ladefenster, Tagesgang, Zins und Budget sagt, sind die Werte
     * der Rechnung (Lektion: Doku-Behauptungen brauchen Tests).
     */
    public function testTheGuideNamesTheStageThreeValues(): void
    {
        $h = fn(int $min): int => intdiv($min, 60);
        [$night, $day] = [ScenarioHousehold::EV_CHARGING['night'], ScenarioHousehold::EV_CHARGING['day'][0]];
        $pm = fn(int $hour): string => $hour === 12 ? '12 pm' : ($hour > 12 ? ($hour - 12) . ' pm' : "$hour am");
        $ten = [10 => ['zehn', 'ten']][ScenarioHousehold::BUDGET_MAX_CANDIDATES] ?? ['?', '?'];
        $claims = [
            'docs/anleitungen/was-waere-wenn.md' => [
                sprintf('abends und nachts (%d bis %d Uhr, Vorgabe)', $h($night[1][0]), $h($night[0][1])),
                sprintf('tagsüber (%d bis %d Uhr)', $h($day[0]), $h($day[1])),
                sprintf('am wärmsten um %d Uhr', ScenarioHousehold::WARMEST_HOUR),
                // v3.15.0 (K3b) — ohne Regler: die Haushaltsrechnung hat keine eigene Oberfläche mehr, die KI gibt den Zins mit
                sprintf('(Vorgabe %d %%, 0 bis %d %%)', ScenarioHousehold::INTEREST_PCT, ScenarioHousehold::INTEREST_MAX),
                sprintf('Kapitalwert nach %d Jahren', ScenarioHousehold::YEARS),
                "höchstens {$ten[0]} Posten",
            ],
            'docs/en/anleitungen/was-waere-wenn.md' => [
                sprintf('evening and night (%s to %s, default)', $pm($h($night[1][0])), $pm($h($night[0][1]))),
                sprintf('daytime (%s to %s)', $pm($h($day[0])), $pm($h($day[1]))),
                sprintf('warmest at %s', $pm(ScenarioHousehold::WARMEST_HOUR)),
                sprintf('(default %d %%, 0 to %d %%)', ScenarioHousehold::INTEREST_PCT, ScenarioHousehold::INTEREST_MAX),
                sprintf('net present value after %d years', ScenarioHousehold::YEARS),
                "at most {$ten[1]} items",
            ],
        ];
        foreach ($claims as $rel => $want) {
            $text = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . "/$rel"));
            foreach ($want as $w) self::assertStringContainsString($w, $text, $rel);
        }
    }

    /** Stufe 2 — Anteil der Monate nach der Einstrahlung des Normals: je Tag × Tage, geteilt durch die Summe. */
    public function testTheRadiationShapeOfTheMonths(): void
    {
        $days = [1 => 31, 2 => 28, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31];
        $shape = ScenarioHousehold::radiationShape(fn(int $m) => $m === 6 ? 2.0 : 1.0, $days);
        self::assertEqualsWithDelta(1.0, array_sum($shape), 1e-12);
        self::assertEqualsWithDelta(60.0 / (365.0 + 30.0), $shape[6], 1e-12, 'Juni: 2 × 30 von 365 + 30');
        self::assertNull(ScenarioHousehold::radiationShape(fn(int $m) => $m === 3 ? null : 1.0, $days), 'ein Monat fehlt: keine Form');
    }

    /** Preise steigen 2 % im Jahr: Summe nach 7 Jahren 355,10 × 7,4343 = 2.640 €, nach 8 Jahren × 8,5830 = 3.048 € → im 8. Jahr. */
    public function testPriceChangeShortensThePayback(): void
    {
        $p = ScenarioHousehold::payback(3000.0, -355.10, null, null, 2.0, 20);
        self::assertSame(8, $p['years']);
        self::assertEqualsWithDelta(-3000 + 355.10 * (1.02 ** 8 - 1) / 0.02, $p['curve'][8]['eur'], 0.006);
        // nichts gespart: nie bezahlt; nichts angeschafft: kein Jahr
        self::assertTrue(ScenarioHousehold::payback(3000.0, 10.0, null, null, 0.0, 20)['never']);
        self::assertNull(ScenarioHousehold::payback(null, -355.10, null, null, 0.0, 20)['years']);
        self::assertTrue(ScenarioHousehold::payback(30000.0, -355.10, null, null, 0.0, 20)['beyond_horizon']);
        // keine negative Null im JSON (Differenz 0: Ersparnis −0,0 würde als „-0.0“ geschrieben)
        self::assertStringNotContainsString('-0', (string)json_encode(ScenarioHousehold::payback(1000.0, 0.0, 0.0, 0.0, 0.0, 3), JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * Stufe 3 (E65, S3-F2) — Kapitalwert von Hand, das Gas-Haus oben (3.000 €, 355,10 € im Jahr, Spanne 587,20 bis
     * 123,00 €), Zins 3 %, 20 Jahre. Rentenbarwertfaktor a(n) = (1 − 1,03^−n) ÷ 0,03: a(20) = 14,877475, a(9) = 7,786109,
     * a(10) = 8,530203, a(5) = 4,579707, a(6) = 5,417191.
     *   Kapitalwert  −3.000 + 355,10 × 14,877475 = 2.282,99 €; unten −3.000 + 123,00 × a(20) = −1.170,07 €,
     *                oben −3.000 + 587,20 × a(20) = 5.736,05 €
     *   abgezinst    3.000 ÷ 355,10 = 8,448 → a(10) ist das erste darüber: im 10. Jahr (einfach im 9.);
     *                3.000 ÷ 587,20 = 5,109 → a(6): im 6. Jahr; 3.000 ÷ 123 = 24,4 → nie in 20 Jahren
     * Mit 0 % ist der abgezinste Verlauf der einfache.
     */
    public function testInterestDiscountsTheCourseByHand(): void
    {
        $p = ScenarioHousehold::payback(3000.0, -355.10, -587.20, -123.00, 0.0, 20, 3.0);
        self::assertSame(3.0, $p['interest_pct']);
        self::assertSame([2282.99, -1170.07, 5736.05], [$p['npv_eur'], $p['npv_eur_low'], $p['npv_eur_high']]);
        self::assertSame([10, 6, null], [$p['years_discounted'], $p['years_discounted_low'], $p['years_discounted_high']]);
        self::assertSame([9, 6, null], [$p['years'], $p['years_low'], $p['years_high']], 'die einfache Rechnung bleibt');
        $last = $p['curve'][20];
        self::assertSame([$p['npv_eur'], $p['npv_eur_low'], $p['npv_eur_high']], [$last['disc_eur'], $last['disc_eur_low'], $last['disc_eur_high']],
            'der Kapitalwert ist der letzte Punkt des abgezinsten Verlaufs');
        foreach ($p['curve'] as $c) {
            self::assertLessThanOrEqual($c['disc_eur_high'], $c['disc_eur_low'], 'Jahr ' . $c['year']);
            self::assertLessThanOrEqual($c['eur'] + 1e-9, $c['disc_eur'], 'abgezinst nie über einfach, Jahr ' . $c['year']);
        }
        // 0 %: abgezinst = einfach
        $z = ScenarioHousehold::payback(3000.0, -355.10, -587.20, -123.00, 2.0, 20, 0.0);
        self::assertSame([$z['years'], $z['years_low'], $z['years_high']], [$z['years_discounted'], $z['years_discounted_low'], $z['years_discounted_high']]);
        foreach ($z['curve'] as $c) self::assertSame([$c['eur'], $c['eur_low'], $c['eur_high']], [$c['disc_eur'], $c['disc_eur_low'], $c['disc_eur_high']]);
        self::assertSame($z['curve'][20]['eur'], $z['npv_eur']);
        // die Vorgabe 3 % aus der Anfrage, ein anderer Zins aus der Eingabe; außerhalb 0 bis 10 ungültig
        self::assertSame(3.0, ScenarioHousehold::normalize([])['prices']['interest_pct']);
        self::assertSame(5.5, ScenarioHousehold::normalize(['prices' => ['interest_pct' => 5.5]])['prices']['interest_pct']);
    }

    /**
     * Stufe 3 (offener Punkt aus Stufe 2) — vorhandene PV ohne Viertelstunden und neue PV zusammen, ohne neue Last. Das
     * Haus oben ohne Tausch; neue PV 6.000 kWh (Januar 2 %, Juli 15 %, übrige 8,3 %), Eigenverbrauch 30 bis 50 %, 7 ct.
     * Die vorhandene PV ändert ohne Stellschraube nichts (Bezug ± 0), der Bedarf bleibt 300 kWh je Monat:
     *   Erzeugung neu   120 | 900 | 498
     *   30 % (unten)    selbst 36 | 270 | 149,4 = 1.800, eingespeist 84 | 630 | 348,6 = 4.200
     *   50 % (oben)     selbst 60 | 300 (Bedarf) | 249 = 2.850, eingespeist 60 | 600 | 249 = 3.150
     *   Kosten          Strom −0,30 × 1.800 = −540 bzw. −0,30 × 2.850 = −855; Erlös −0,07 × 4.200 = −294 bzw. −220,50
     *   Differenz       oben −1.075,50, unten −834,00, Mitte −954,75; die vorhandene Einspeisung bleibt (Erlös ± 0)
     * Mit Speicher 5 kWh rechnet ihn das Modell der vorhandenen PV (oben lädt er im Januar die 20 kWh Einspeisung und
     * entlädt 18), die neue PV lädt ihn nicht noch einmal: Januar oben Bezug 300 − 18 − 60 = 222, eingespeist nur die neuen 60.
     */
    public function testExistingAndNewPvTogetherByHand(): void
    {
        $d = self::house();
        $d['pv_new_shape'] = [];
        for ($m = 1; $m <= 12; $m++) $d['pv_new_shape'][$m] = $m === 1 ? 0.02 : ($m === 7 ? 0.15 : 0.083);
        $new = ['yield_kwh' => 6000, 'self_use_pct_low' => 30, 'self_use_pct_high' => 50, 'feed_in_ct' => 7, 'invest_eur' => 12000];
        $s = ScenarioHousehold::normalize(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas'], 'pv' => ['new' => $new]]);
        $r = ScenarioHousehold::run($d, ScenarioHousehold::variant($s));
        self::assertSame([], $r['missing']);
        self::assertEqualsWithDelta([-954.75, -1075.50, -834.00], [$r['delta']['mid'], $r['delta']['low'], $r['delta']['high']], 1e-6);
        self::assertEqualsWithDelta(['gas' => 0.0, 'strom' => -697.5, 'pv_einspeisung' => -257.25], $r['totals']['delta_by_carrier'], 1e-6);
        self::assertEqualsWithDelta([285.0, 300.0, 270.0], [$r['months'][7]['pv_new_su'], $r['months'][7]['pv_new_su_low'], $r['months'][7]['pv_new_su_high']], 1e-9,
            'Juli: oben nur so viel, wie der Bedarf aufnimmt');
        self::assertEqualsWithDelta(1800.0, array_sum(array_column($r['months'], 'pv_new_su_high')), 1e-6);
        self::assertEqualsWithDelta(2850.0, array_sum(array_column($r['months'], 'pv_new_su_low')), 1e-6);
        $sb = ScenarioHousehold::normalize(['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas'], 'pv' => ['new' => $new], 'battery' => ['kwh' => 5]]);
        $jan = ScenarioHousehold::run($d, ScenarioHousehold::variant($sb))['months'][1]['low']['scen']['kwh'];
        self::assertEqualsWithDelta(['strom' => 222.0, 'pv_einspeisung' => 60.0], ['strom' => $jan['strom'], 'pv_einspeisung' => $jan['pv_einspeisung']], 1e-9);
    }

    /**
     * Stufe 3 (E65, S3-F3) — Budget von Hand: das Gas-Haus oben ohne PV (keine Spanne). Kandidaten: Wärmepumpe netto
     * 12.000 − 9.000 = 3.000 €, Dach (Heizung −10 %) 5.000 €; die Ersparnis zählt gegen die Anfrage ohne Kandidaten:
     *   Wärmepumpe   Gas −0,10 × 12.300 = −1.230; Strom +0,30 × 12.300 × 0,9 ÷ 3 = +1.107        → spart 123,00 €
     *   Dach         Gas −0,10 × 12.300 × 0,8 × 0,1 = −98,40                                     → spart  98,40 €
     *   beide        Gas −1.230; Strom +0,30 × 11.316 × 0,3 = +1.018,44                          → spart 211,56 €
     * Budget 10.000: am meisten spart „beide“ (8.000 €), am schnellsten bezahlt die Wärmepumpe allein (3.000 ÷ 123 = 24,4
     * gegen 8.000 ÷ 211,56 = 37,8 und 5.000 ÷ 98,40 = 50,8). Budget 4.000: nur die Wärmepumpe, beide Vorschläge gleich.
     * Ein E-Auto ändert nichts (es kostet in jeder Kombination gleich, ohne PV keine Wechselwirkung).
     */
    public function testBudgetProposalsByHand(): void
    {
        $d = self::house();
        $d['pv'] = null;
        $in = ['heat' => ['utility' => 'gas', 'meter_id' => 'm_gas', 'measures' => [['id' => 'dach', 'heat_pct' => 10, 'cost_eur' => 5000]],
            'replace' => ['to' => 'heat_pump', 'jaz' => 3.0, 'efficiency_old' => 0.9, 'invest_eur' => 12000, 'subsidy_eur' => 9000]], 'budget_eur' => 10000];
        $b = ScenarioHousehold::budget($d, ScenarioHousehold::normalize($in));
        self::assertNull($b['reason_code']);
        self::assertSame([['kind' => 'measure', 'id' => 'dach', 'cost_eur' => 5000.0, 'saving_eur_year' => 98.4],
                          ['kind' => 'heat_pump', 'id' => null, 'cost_eur' => 3000.0, 'saving_eur_year' => 123.0]], $b['candidates']);
        self::assertSame([['kind' => 'measure', 'id' => 'dach'], ['kind' => 'heat_pump', 'id' => null]], $b['max_saving']['chosen']);
        self::assertSame([8000.0, 211.56], [$b['max_saving']['cost_eur'], $b['max_saving']['saving_eur_year']]);
        self::assertSame([['kind' => 'heat_pump', 'id' => null]], $b['fastest_payback']['chosen']);
        self::assertSame([3000.0, 123.0, null], [$b['fastest_payback']['cost_eur'], $b['fastest_payback']['saving_eur_year'], $b['fastest_payback']['years']],
            '24,4 Jahre: nicht in 20');
        self::assertFalse($b['same']);
        self::assertSame(3, $b['evaluated']);
        // knapperes Budget: nur die Wärmepumpe, beide Vorschläge dieselbe Kombination → einer, mit `same`
        $small = ScenarioHousehold::budget($d, ScenarioHousehold::normalize(['budget_eur' => 4000] + $in));
        self::assertSame([['kind' => 'heat_pump', 'id' => null]], $small['max_saving']['chosen']);
        self::assertTrue($small['same']);
        self::assertNull($small['fastest_payback']);
        // nichts passt: kein Vorschlag
        $none = ScenarioHousehold::budget($d, ScenarioHousehold::normalize(['budget_eur' => 2000] + $in));
        self::assertSame([null, null, false], [$none['max_saving'], $none['fastest_payback'], $none['same']]);
        // mit E-Auto dieselben Vorschläge (gemessen gegen die Anfrage ohne Kandidaten, nicht gegen heute)
        $ev = ScenarioHousehold::budget($d, ScenarioHousehold::normalize(['power' => ['ev_km' => 10000, 'ev_kwh_per_100km' => 18]] + $in));
        self::assertSame([$b['max_saving'], $b['fastest_payback']], [$ev['max_saving'], $ev['fastest_payback']]);
        // ohne Kosten fest dabei; mehr als zehn Kandidaten: kein Vorschlag
        $free = $in;
        unset($free['heat']['replace']['invest_eur']);
        $f = ScenarioHousehold::budget($d, ScenarioHousehold::normalize($free));
        self::assertSame([['kind' => 'heat_pump', 'id' => null]], $f['fixed']);
        self::assertSame(['dach'], array_column($f['candidates'], 'id'));
        $many = $in;
        $many['heat']['measures'] = array_map(fn($i) => ['id' => "m$i", 'heat_pct' => 1, 'cost_eur' => 100], range(1, 10));
        self::assertSame('too_many_candidates', ScenarioHousehold::budget($d, ScenarioHousehold::normalize($many))['reason_code']);
        self::assertSame('no_candidates', ScenarioHousehold::budget($d, ScenarioHousehold::normalize(['budget_eur' => 100]))['reason_code']);
    }

    /**
     * Empfindlichkeit von Hand (Mitte):
     *   Strom +20 %: −1.230 + 790,50 × 1,2 + 84,40 = −197,00 €; −20 %: −513,20 €
     *   Gas +20 %: −0,12 × 12.300 − 120 + 120 … = −1.476 + 790,50 + 84,40 = −601,10 €; −20 %: −109,10 €
     *   JAZ 3,5: Strom 514,29 | 77,14 | 257,14; Bezug Mitte 504,29 | 38,57 | 157,14; Einspeisung −10 | −38,57 | −100
     *            → −1.230 + 0,30 × 2.114,29 + 0,08 × (10 + 38,57 + 1.000) = −511,83 €
     *   JAZ 2,5: Strom 720 | 108 | 360; Bezug Mitte 710 | 54 | 260; Einspeisung −10 | −54 | −100
     *            → −1.230 + 0,30 × 3.364 + 0,08 × (10 + 54 + 1.000) = −135,68 €
     *   Winter +10 % (Heizanteil 0,8): Gas × 1,08; Gas −1.328,40; Strom 648 | 97,2 | 324; Bezug Mitte 638 | 48,6 | 224
     *            → −1.328,40 + 0,30 × 2.926,6 + 0,08 × (10 + 48,6 + 1.000) = −365,73 €
     * Bezahlt (3.000 €): 16 | 6 · 5 | – · 6 | – · Winter: 9 und 9.
     */
    public function testSensitivityByHand(): void
    {
        $s = self::request();
        $sens = ScenarioHousehold::sensitivity(self::house(), ScenarioHousehold::variant($s), 3000.0, 0.0, 20, ['cold_pct' => 10.0, 'mild_pct' => -10.0]);
        $by = array_column($sens, null, 'key');
        self::assertSame(['power_price', 'fuel_price', 'jaz', 'winter'], array_keys($by));
        self::assertSame([-20.0, -513.2, 6], [$by['power_price']['low']['change'], $by['power_price']['low']['delta_eur'], $by['power_price']['low']['payback_years']]);
        self::assertSame([20.0, -197.0, 16], [$by['power_price']['high']['change'], $by['power_price']['high']['delta_eur'], $by['power_price']['high']['payback_years']]);
        self::assertSame([-109.1, null], [$by['fuel_price']['low']['delta_eur'], $by['fuel_price']['low']['payback_years']]);
        self::assertSame([-601.1, 5], [$by['fuel_price']['high']['delta_eur'], $by['fuel_price']['high']['payback_years']]);
        self::assertSame([-0.5, -135.68, null], [$by['jaz']['low']['change'], $by['jaz']['low']['delta_eur'], $by['jaz']['low']['payback_years']]);
        self::assertSame([0.5, -511.83, 6], [$by['jaz']['high']['change'], $by['jaz']['high']['delta_eur'], $by['jaz']['high']['payback_years']]);
        self::assertSame([10.0, -365.73], [$by['winter']['high']['change'], $by['winter']['high']['delta_eur']]);
    }

    /** Gas abgemeldet: auch der feste Teil fällt weg (−1.350 statt −1.230), die Abmeldung zählt zur Anschaffung. */
    public function testGasDisconnectDropsTheFixedPart(): void
    {
        $s = self::request(['gas_disconnect' => true, 'disconnect_eur' => 800]);
        $r = ScenarioHousehold::run(self::house(), ScenarioHousehold::variant($s));
        self::assertEqualsWithDelta(-1350.0, $r['totals']['delta_by_carrier']['gas'], 1e-6);
        self::assertEqualsWithDelta(-475.10, $r['delta']['mid'], 1e-6);
        self::assertSame(3800.0, ScenarioHousehold::invest($s)['total_eur']);
        // Maßnahmen mit Kosten zählen zur Anschaffung (ihre Ersparnis steckt im Szenario), abgeschaltete nicht
        $m = ScenarioHousehold::normalize(['heat' => ['utility' => 'gas', 'meter_id' => 'x', 'measures' => [
            ['id' => 'dach', 'heat_pct' => 10, 'cost_eur' => 12000], ['id' => 'fenster', 'heat_pct' => 5, 'cost_eur' => 9000, 'active' => false]],
            'replace' => ['to' => 'heat_pump', 'invest_eur' => 20000, 'subsidy_eur' => 10000]]]);
        $inv = ScenarioHousehold::invest($m);
        self::assertSame(12000.0, $inv['items']['measures']);
        self::assertSame(22000.0, $inv['total_eur']);
        self::assertNull(ScenarioHousehold::invest(self::request())['items']['measures']);
    }

    /** Ohne Strompreis wird nichts still zu null: Beträge des Stroms und die Differenz bleiben leer, die Mengen nicht. */
    public function testMissingPowerPriceLeavesTheMoneyEmpty(): void
    {
        $r = ScenarioHousehold::run(self::house(null, false), ScenarioHousehold::variant(self::request()));
        self::assertContains('no_power_price', $r['missing']);
        self::assertNull($r['delta']['mid']);
        self::assertNull($r['totals']['delta_by_carrier']['strom']);
        self::assertEqualsWithDelta(-1230.0, $r['totals']['delta_by_carrier']['gas'], 1e-6);
        self::assertEqualsWithDelta(6235.0, $r['totals']['scen']['kwh']['strom'], 1e-6);
        self::assertNull(ScenarioHousehold::payback(3000.0, $r['delta']['mid'], null, null, 0.0, 20)['years']);
    }

    /**
     * Mit Viertelstunden: je Monat ein Tag mit zwei Plätzen, tags Sonne (Erzeugung 10, Einspeisung 6, Bezug 0), nachts
     * Bezug 2. Gas 13,33 kWh × 0,9 = 12 kWh Wärme ÷ 3 = 4 kWh Strom je Monat, im Tag gleichmäßig: tags 2 aus der
     * Einspeisung, nachts 2 aus dem Netz. Also je Monat Bezug +2, Einspeisung −2, aus der PV 2; keine Spanne.
     */
    public function testQuarterHoursSplitTheLoadEvenlyInTheDay(): void
    {
        $d = self::house();
        $x = ['year' => 2026, 'gen' => [], 'feed' => [], 'import' => [], 'charge' => [], 'discharge' => [], 'month' => [], 'day' => []];
        for ($m = 1; $m <= 12; $m++) {
            foreach ([[10.0, 6.0, 0.0], [0.0, 0.0, 2.0]] as [$g, $f, $i]) {
                $x['gen'][] = $g; $x['feed'][] = $f; $x['import'][] = $i; $x['charge'][] = 0.0; $x['discharge'][] = 0.0;
                $x['month'][] = $m; $x['day'][] = $m - 1;
            }
        }
        $months = [];
        foreach (ScenarioPv::slotSums($x) as $i => $b) $months[$i + 1] = ['ym' => sprintf('2026-%02d', $i + 1), 'days' => 1, 'base' => $b];
        $d['pv'] = ['source' => 'intervals', 'year' => 2026, 'series' => $x, 'normal' => false, 'warnings' => [], 'hp_days' => 'even',
                    'months' => $months, 'feed_ct' => array_fill(1, 12, 8.0), 'hp_w' => array_fill(0, 24, 0.5), 'ev_w' => ['even' => array_fill(0, 24, 0.5)]];
        foreach ($d['heat']['m'] as $m => $_) $d['heat']['m'][$m]['qty'] = 12.0 / 0.9;
        $r = ScenarioHousehold::run($d, ScenarioHousehold::variant(self::request()));
        self::assertFalse($r['range']);
        foreach ($r['months'] as $mo) {
            self::assertEqualsWithDelta(4.0, $mo['hp'], 1e-9);
            self::assertEqualsWithDelta(2.0, $mo['from_pv'], 1e-9);
            self::assertEqualsWithDelta($mo['from_pv'], $mo['from_pv_low'], 1e-12, 'keine Spanne');
        }
        // Strom 300 + 2 je Monat, Einspeisung 6 − 2 = 4 je Monat
        self::assertEqualsWithDelta(12 * 302.0, $r['totals']['scen']['kwh']['strom'], 1e-6);
        self::assertEqualsWithDelta(12 * 4.0, $r['totals']['scen']['kwh']['pv_einspeisung'], 1e-6);
        self::assertEqualsWithDelta($r['delta']['mid'], $r['delta']['low'], 1e-12);
    }

    /**
     * Last je Viertelstunde von Hand: Januar mit zwei Tagen zu je zwei Plätzen, Heizgradtage 10 und 0, Heizanteil 0,8.
     * Wärmepumpe: Tag 1 = 0,8 × 10/10 + 0,2/2 = 0,9, Tag 2 = 0 + 0,1 = 0,1, je Platz die Hälfte; E-Auto je Platz 1/4.
     * Ohne Normal an einem Tag: alles gleichmäßig.
     */
    public function testTheLoadFollowsTheDegreeDaysAndIsEvenWithinTheDay(): void
    {
        $w = ScenarioHousehold::slotWeights([1, 1, 1, 1], [0, 0, 1, 1], [0 => 10.0, 1 => 0.0], [1 => 0.8]);
        self::assertTrue($w['by_hdd']);
        self::assertEqualsWithDelta([0.45, 0.45, 0.05, 0.05], $w['hp'], 1e-12);
        // ohne Minute je Platz lädt das E-Auto in jedem Fenster gleichmäßig
        foreach (['night', 'day', 'even'] as $win) self::assertEqualsWithDelta([0.25, 0.25, 0.25, 0.25], $w['ev'][$win], 1e-12, $win);
        self::assertSame(0, $w['curve_days']);
        $even = ScenarioHousehold::slotWeights([1, 1, 1, 1], [0, 0, 1, 1], [0 => 10.0, 1 => null], [1 => 0.8]);
        self::assertFalse($even['by_hdd']);
        self::assertEqualsWithDelta([0.25, 0.25, 0.25, 0.25], $even['hp'], 1e-12);
    }

    /**
     * Stufe 3 (E65, S3-F1 A) — Tagesgang von Hand: Januar mit einem Tag und zwei Plätzen, 2:45 Uhr (Mitte 2:52) und
     * 14:45 Uhr (Mitte 14:52). Tagesmittel des Normals 5 °C, gemessen Tiefst 0 und Höchst 10 °C, also halbe Spanne 5 °C:
     *   nachts  T ≈ 5 + 5 × cos(2π × (2,875 − 15) ÷ 24) = 5 − 5,00 ≈ 0 °C → Heizgrenze 15: 15 Gradstunden
     *   tags    T ≈ 5 + 5 × cos(2π × (14,875 − 15) ÷ 24) ≈ 10 °C       → 5 Gradstunden
     * Heizteil 3 : 1 → 0,75 und 0,25; Heizanteil 0,8, das Warmwasser (0,2) je Platz zur Hälfte:
     *   nachts 0,8 × 0,75 + 0,1 = 0,70, tags 0,8 × 0,25 + 0,1 = 0,30.
     * E-Auto: abends und nachts (18 bis 6 Uhr) alles in den Platz um 2:45, tagsüber (9 bis 16 Uhr) alles um 14:45.
     * Ohne gemessenen Tag: der Heizteil gleichmäßig (0,5 und 0,5).
     */
    public function testTheHeatPumpFollowsTheTemperatureOfTheDay(): void
    {
        $w = ScenarioHousehold::slotWeights([1, 1], [0, 0], [0 => 10.0], [1 => 0.8], [165, 885], [0 => ['avg' => 5.0, 'amp' => 5.0]], 15.0);
        self::assertTrue($w['by_hdd']);
        self::assertSame(1, $w['curve_days']);
        self::assertEqualsWithDelta([0.70, 0.30], $w['hp'], 1e-3);
        self::assertEqualsWithDelta(1.0, array_sum($w['hp']), 1e-12, 'je Monat zusammen 1');
        self::assertEqualsWithDelta([1.0, 0.0], $w['ev']['night'], 1e-12);
        self::assertEqualsWithDelta([0.0, 1.0], $w['ev']['day'], 1e-12);
        self::assertEqualsWithDelta([0.5, 0.5], $w['ev']['even'], 1e-12);
        $none = ScenarioHousehold::slotWeights([1, 1], [0, 0], [0 => 10.0], [1 => 0.8], [165, 885], [], 15.0);
        self::assertSame(0, $none['curve_days']);
        self::assertEqualsWithDelta([0.5, 0.5], $none['hp'], 1e-12, 'ohne gemessenen Tag gleichmäßig');
        // Sommerzeit: ein Tag mit drei Plätzen, einer im Ladefenster tagsüber → der eine bekommt alles
        $dst = ScenarioHousehold::slotWeights([3, 3, 3], [0, 0, 0], [0 => 0.0], [3 => 0.0], [120, 600, 1200], [], 15.0);
        self::assertEqualsWithDelta([0.0, 1.0, 0.0], $dst['ev']['day'], 1e-12);
        self::assertEqualsWithDelta([0.5, 0.0, 0.5], $dst['ev']['night'], 1e-12);
    }

    /**
     * Stufe 3 (S3-F1) — wann das E-Auto lädt, ändert, wie viel die vorhandene PV deckt: je Monat ein Tag mit einem Platz
     * nachts (ohne Sonne) und einem tags (Einspeisung 60 kWh). E-Auto 1.200 kWh im Jahr, im Januar 1.200 × 31 ÷ 365 =
     * 101,9 kWh: tagsüber deckt die PV 60 (so viel wird eingespeist), gleichmäßig die Hälfte 50,96, nachts nichts.
     */
    public function testTheChargingWindowDecidesWhatThePvCovers(): void
    {
        $d = self::house();
        $d['heat'] = null;
        $x = ['year' => 2026, 'gen' => [], 'feed' => [], 'import' => [], 'charge' => [], 'discharge' => [], 'month' => [], 'day' => []];
        for ($m = 1; $m <= 12; $m++) {
            foreach ([[0.0, 0.0, 2.0], [100.0, 60.0, 0.0]] as [$g, $f, $i]) {
                $x['gen'][] = $g; $x['feed'][] = $f; $x['import'][] = $i; $x['charge'][] = 0.0; $x['discharge'][] = 0.0;
                $x['month'][] = $m; $x['day'][] = $m - 1;
            }
        }
        $months = [];
        foreach (ScenarioPv::slotSums($x) as $i => $b) $months[$i + 1] = ['ym' => sprintf('2026-%02d', $i + 1), 'days' => 1, 'base' => $b];
        $mins = []; foreach ($x['month'] as $_) $mins[] = count($mins) % 2 === 0 ? 165 : 885;
        $w = ScenarioHousehold::slotWeights($x['month'], $x['day'], array_fill(0, 12, 0.0), array_fill(1, 12, 0.0), $mins, [], 15.0);
        $d['pv'] = ['source' => 'intervals', 'year' => 2026, 'series' => $x, 'normal' => false, 'warnings' => [], 'hp_days' => 'even',
                    'months' => $months, 'feed_ct' => array_fill(1, 12, 8.0), 'hp_w' => $w['hp'], 'ev_w' => $w['ev']];
        $jan = [];
        foreach (['night', 'even', 'day'] as $win) {
            $s = ScenarioHousehold::normalize(['power' => ['ev_km' => 10000, 'ev_kwh_per_100km' => 12, 'ev_charging' => $win]]);
            $jan[$win] = ScenarioHousehold::run($d, ScenarioHousehold::variant($s))['months'][1]['from_pv'];
        }
        self::assertEqualsWithDelta(['night' => 0.0, 'even' => 1200 * 31 / 365 / 2, 'day' => 60.0], $jan, 1e-9);
    }

    /** Ohne Last rechnet ScenarioPv wie bisher: der neue Zweig ändert nichts, solange keine Last kommt. */
    public function testPvBuildingBlocksWithoutLoadAreUnchanged(): void
    {
        $b = ['gen' => 400.0, 'feed' => 200.0, 'import' => 250.0, 'charge' => 0.0, 'discharge' => 0.0];
        $lv = ScenarioPv::levers(['pv_size_pct' => 20.0, 'self_use_pct' => 10.0, 'battery_kwh' => 5.0]);
        foreach ([false, true] as $hi) self::assertSame(ScenarioPv::monthEdge($b, 30, $lv, $hi), ScenarioPv::monthEdge($b, 30, $lv, $hi, 0.0));
        $x = ['year' => 2026, 'gen' => [10.0, 0.0], 'feed' => [6.0, 0.0], 'import' => [0.0, 2.0], 'charge' => [0.0, 0.0], 'discharge' => [0.0, 0.0],
              'month' => [1, 1], 'day' => [0, 0]];
        self::assertSame(ScenarioPv::simulateSlots($x, $lv), ScenarioPv::simulateSlots($x, $lv, null));
        // mit Last: oben höchstens die Einspeisung, unten nichts aus der PV
        $high = ScenarioPv::monthEdge($b, 30, ScenarioPv::levers([]), true, 300.0);
        $low = ScenarioPv::monthEdge($b, 30, ScenarioPv::levers([]), false, 300.0);
        self::assertEqualsWithDelta([350.0, 0.0], [$high['import'], $high['feed']], 1e-9);
        self::assertEqualsWithDelta([550.0, 200.0], [$low['import'], $low['feed']], 1e-9);
        // oben höchstens die Einspeisung, auch wenn danach Verbrauch aus der Sonne wandert (−20 %): 200 kWh aus der PV,
        // Netzbezug 250 + 100 = 350; dann wandern 20 % von 400 kWh selbst genutzt zurück ins Netz: 430 und Einspeisung 80
        $out = ScenarioPv::monthEdge($b, 30, ScenarioPv::levers(['self_use_pct' => -20.0]), true, 300.0);
        self::assertEqualsWithDelta([430.0, 80.0], [$out['import'], $out['feed']], 1e-9);
    }

    /** Die geprüfte Anfrage ist wieder eine gültige Anfrage und ändert sich beim zweiten Prüfen nicht (Form für Vorschläge). */
    public function testTheNormalizedRequestRoundTrips(): void
    {
        $s = ScenarioHousehold::normalize([
            'heat' => ['utility' => 'gas', 'meter_id' => 'm1', 'measures' => [['id' => 'roof', 'heat_pct' => 15]],
                       'replace' => ['to' => 'heat_pump', 'jaz' => 3.2, 'gas_disconnect' => true]],
            'power' => ['ev_km' => 12000, 'ev_kwh_per_100km' => 18], 'battery' => ['kwh' => 8, 'invest_eur' => 6000],
            'prices' => ['change_pct_year' => 2], 'years' => 15,
        ]);
        self::assertSame($s, ScenarioHousehold::normalize($s));
        self::assertSame($s, ScenarioHousehold::normalize(json_decode(json_encode($s, JSON_PRESERVE_ZERO_FRACTION), true)));
        self::assertSame(15, $s['years']);
        self::assertSame('household', $s['power']['supply']);
        // E72 — die Wahl „Smart Meter“ der neuen PV: Vorgabe offen (nichts eingegeben), sonst die Wahl, beides rund
        foreach ([[null, 'open'], ['yes', 'yes'], ['no', 'no'], ['open', 'open']] as [$in, $want]) {
            $new = ['yield_kwh' => 6000] + ($in === null ? [] : ['smart_meter' => $in]);
            $p = ScenarioHousehold::normalize(['pv' => ['new' => $new]]);
            self::assertSame($want, $p['pv']['new']['smart_meter'], (string)$in);
            self::assertSame($p, ScenarioHousehold::normalize($p));
            self::assertSame($p, ScenarioHousehold::normalize(json_decode(json_encode($p, JSON_PRESERVE_ZERO_FRACTION), true)));
        }
        self::assertSame(ScenarioHousehold::SMART_METER, ['yes', 'no', 'open']);
    }

    /** Ungültiges mit dem Pfad des Felds. */
    public function testInvalidInputNamesTheField(): void
    {
        $cases = [
            [['heat' => ['utility' => 'strom', 'meter_id' => 'x']], 'heat.utility'],
            [['heat' => ['utility' => 'gas', 'meter_id' => 'x', 'replace' => ['to' => 'pellets']]], 'heat.replace.to'],
            [['heat' => ['utility' => 'heizoel', 'meter_id' => 'x', 'replace' => ['to' => 'heat_pump', 'gas_disconnect' => true]]], 'heat.replace.gas_disconnect'],
            [['heat' => ['utility' => 'gas', 'meter_id' => 'x', 'measures' => [['id' => 'a', 'heat_pct' => 95]]]], 'heat.measures[0].heat_pct'],
            [['power' => ['supply' => 'grid']], 'power.supply'],
            [['power' => ['ev_km' => 1000]], 'power.ev_kwh_per_100km'],
            [['battery' => ['kwh' => 500]], 'battery.kwh'],
            [['years' => 2.5], 'years'],
            [['pv' => [1, 2]], 'pv'],
            // Stufe 2 — neue PV: Ertrag Pflicht, Eigenverbrauch beide Grenzen oder keine, unten ≤ oben, Ausrichtung aus der Liste
            [['pv' => ['new' => ['kwp' => 8]]], 'pv.new.yield_kwh'],
            [['pv' => ['new' => ['yield_kwh' => 6000, 'self_use_pct_low' => 30]]], 'pv.new.self_use_pct_high'],
            [['pv' => ['new' => ['yield_kwh' => 6000, 'self_use_pct_low' => 60, 'self_use_pct_high' => 40]]], 'pv.new.self_use_pct_low'],
            [['pv' => ['new' => ['yield_kwh' => 6000, 'orientation' => 'up']]], 'pv.new.orientation'],
            // E72 — Smart Meter ja, nein, offen
            [['pv' => ['new' => ['yield_kwh' => 6000, 'smart_meter' => 'maybe']]], 'pv.new.smart_meter'],
            [['pv' => ['new' => ['yield_kwh' => 6000, 'smart_meter' => true]]], 'pv.new.smart_meter'],
        ];
        foreach ($cases as [$in, $field]) {
            try {
                ScenarioHousehold::normalize($in);
                self::fail("$field: keine Meldung");
            } catch (\Energietracker\Support\LocalizedException $e) {
                self::assertSame('errors.forecast.paramInvalid', $e->key);
                self::assertSame($field, $e->params['param']);
            }
        }
    }
}
