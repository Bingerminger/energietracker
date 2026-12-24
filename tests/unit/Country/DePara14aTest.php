<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\BaseRules;
use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B3, E54) — § 14a EnWG, Modul 1 oder 2: die Rechnung des Länderkerns (DeRules::gridModules) an Handrechnungen
 * (Vorklärung B3 § 4, Bericht umsetzung-b3), die Werte der Festlegung BK8-22/010-A und die Umlagen nach dem EnFG.
 * Alle Preise erfunden; Umsatzsteuer 19 % (§ 12 Abs. 1 UStG).
 */
#[CoversClass(DeRules::class)]
final class DePara14aTest extends TestCase
{
    private DeRules $de;

    protected function setUp(): void
    {
        $this->de = new DeRules();
    }

    public function testTheValuesOfTheRulingAndTheLevies(): void
    {
        self::assertNull($this->de->para14aModules('2023-12-31'), 'vor dem 01.01.2024 keine Module');
        self::assertSame(['flat_eur' => 80.0, 'ref_kwh' => 3750.0, 'stability' => 0.2, 'module2_share' => 0.4,
            'valid_from' => '2024-01-01', 'source' => 'de.bnetza.bk8_22_010a'], $this->de->para14aModules('2027-01-01'));
        self::assertSame(['year' => 2027, 'kwkg_ct' => 0.451, 'offshore_ct' => 1.143, 'assumed' => false,
            'sources' => ['de.uenb.kwkg_levy', 'de.uenb.offshore_levy']], $this->de->enfgLevies(2027));
        self::assertSame([2026, 0.446, 0.941, false], array_values(array_slice($this->de->enfgLevies(2026) ?? [], 0, 4)));
        // noch nicht veröffentlicht: das letzte Jahr als Annahme; vor dem ersten Jahr nichts
        self::assertSame([2027, true], [$this->de->enfgLevies(2028)['year'] ?? null, $this->de->enfgLevies(2028)['assumed'] ?? null]);
        self::assertNull($this->de->enfgLevies(2025));
        // Tabellen: Fließkommazahlen, Jahre aufsteigend, je Jahr beide Umlagen, Termin der nächsten Prüfung
        foreach (['ENFG_KWKG_CT', 'ENFG_OFFSHORE_CT'] as $t) {
            $rows = constant(DeData::class . '::' . $t);
            $years = array_keys($rows);
            $sorted = $years;
            sort($sorted);
            self::assertSame($sorted, $years, $t);
            foreach ($rows as $v) self::assertIsFloat($v, $t);
            self::assertNotNull(DeData::META[$t]['next_review'], $t);
            self::assertNotNull(DeData::META[$t]['update'], $t);
        }
        self::assertSame(array_keys(DeData::ENFG_KWKG_CT), array_keys(DeData::ENFG_OFFSHORE_CT));
    }

    public function testOtherCountriesHaveNoCalculation(): void
    {
        $base = new BaseRules();
        self::assertNull($base->gridModules(['year' => 2027, 'ap_ct' => 8.0]));
        self::assertNull($base->para14aModules('2027-01-01'));
        self::assertNull($base->enfgLevies(2027));
        self::assertNull(Registry::for('AT')->charges()->gridModules(['year' => 2027, 'ap_ct' => 8.0]));
        self::assertNull($this->de->gridModules(['year' => 2023, 'ap_ct' => 8.0]), 'vor dem Beginn der Module');
    }

    /**
     * Beispiel 1 (Vorklärung B3 § 4): Wärmepumpe, 2027, Netz-Arbeitspreis 8,00 ct netto = 9,52 ct brutto, Netzbezug 4.500 kWh,
     * der Zählpunkt muss gebaut werden (Grundpreis 8 €/Monat, Messentgelt 30 €/Jahr, Umbau 900 €):
     *   Modul 1:           80 + 3.750 × 0,0952 × 0,2 = 80 + 71,40          = 151,40 €
     *   Netzentgelt M2:    0,6 × 0,0952 × 4.500                            = 257,04 €
     *   Umlagen:           (0,451 + 1,143) × 1,19 = 1,89686 ct × 4.500     =  85,36 €
     *   Zusatzkosten:      8 × 12 + 30                                     = 126,00 €
     *   Modul 2 gesamt:    257,04 + 85,36 − 126,00                         = 216,40 €
     *   Vorteil Modul 2:   216,40 − 151,40                                 =  65,00 €
     *   lohnt ab:          (151,40 + 126,00) / (0,05712 + 0,0189686) = 3.645,75 → 3.646 kWh
     *   Umbau zurück:      900 / 64,9987                                   =  13,8 Jahre
     * Beispiel 2: Zählpunkt schon da (Wärmepumpentarif). Umlagen und Zusatzkosten gleich in beiden Modulen:
     *   Vorteil 257,04 − 151,40 = 105,64 € (mindestens: ein Netz-Grundpreis entfiele zusätzlich), lohnt ab 151,40 / 0,05712
     *   = 2.650,56 → 2.651 kWh.
     *
     * @return array<string, array{0: array<string,mixed>, 1: array<string,mixed>}>
     */
    public static function handCalculations(): array
    {
        $ex1 = ['year' => 2027, 'device' => 'heat_pump', 'own_point' => false, 'ap_ct' => 8.0, 'ap_net' => true, 'kwh' => 4500.0,
                'supplier_base_eur_month' => 8.0, 'metering_eur' => 30.0, 'install_eur' => 900.0];
        return [
            'Beispiel 1: Zählpunkt bauen' => [$ex1, [
                'status' => 'ok', 'ap_ct' => 9.52, 'ap_source' => 'input', 'module1_eur' => 151.4, 'module1_source' => 'formula',
                'module2_saving_ct' => 5.712, 'levy_ct' => 1.897, 'extra_cost_eur' => 126.0, 'module2_grid_saving_eur' => 257.04,
                'levy_saving_eur' => 85.36, 'module2_total_eur' => 216.4, 'module1_total_eur' => 151.4, 'advantage_eur' => 65.0,
                'break_even_kwh' => 3646, 'payback_years' => 13.8, 'levy_applies' => true, 'levy_year' => 2027, 'flags' => []]],
            'Beispiel 2: Zählpunkt schon da' => [['own_point' => true] + $ex1, [
                'status' => 'ok', 'module1_eur' => 151.4, 'levy_ct' => 0.0, 'extra_cost_eur' => 0.0, 'module2_total_eur' => 257.04,
                'advantage_eur' => 105.64, 'break_even_kwh' => 2651, 'payback_years' => null, 'install_eur' => null, 'levy_applies' => false,
                'flags' => ['without_grid_base_price']]],
            // Wallbox wie Beispiel 1: keine Umlagenbefreiung (§ 22 EnFG nur Wärmepumpe); lohnt ab 277,40 / 0,05712 = 4.856,44
            'Wallbox: ohne Umlagen' => [['device' => 'ev_charger'] + $ex1, [
                'levy_ct' => 0.0, 'levy_saving_eur' => 0.0, 'module2_total_eur' => 131.04, 'advantage_eur' => -20.36,
                'break_even_kwh' => 4857, 'payback_years' => null, 'levy_applies' => false]],
            // Beispiel 3 (2026, Betrag des Moduls 1 vom Preisblatt 140 € brutto, Wallbox 3.000 kWh, neuer Zählpunkt):
            //   AP = (140 − 80) / 750 = 0,08 €/kWh; Netzentgelt M2 0,048 × 3.000 = 144; Zusatzkosten 10 × 12 + 50 = 170;
            //   Modul 2 gesamt 144 − 170 = −26; Vorteil −26 − 140 = −166; lohnt ab (140 + 170) / 0,048 = 6.458,33 → 6.459
            'Beispiel 3: Betrag vom Preisblatt' => [['year' => 2026, 'device' => 'ev_charger', 'own_point' => false, 'module1_eur' => 140.0,
                'kwh' => 3000.0, 'supplier_base_eur_month' => 10.0, 'metering_eur' => 50.0, 'install_eur' => 1200.0], [
                'ap_ct' => 8.0, 'ap_source' => 'module1', 'module1_eur' => 140.0, 'module1_source' => 'input', 'module2_grid_saving_eur' => 144.0,
                'extra_cost_eur' => 170.0, 'module2_total_eur' => -26.0, 'advantage_eur' => -166.0, 'break_even_kwh' => 6459, 'payback_years' => null]],
            // Beispiel 4 (2026, Wärmepumpe, 10 ct brutto, 6.000 kWh, neuer Zählpunkt ohne Zusatzkosten):
            //   Modul 1 80 + 75 = 155; Netzentgelt M2 0,06 × 6.000 = 360; Umlagen (0,446 + 0,941) × 1,19 = 1,65053 ct × 6.000
            //   = 99,03; Vorteil 360 + 99,03 − 155 = 304,03; lohnt ab 155 / 0,0765053 = 2.026,003 → 2.027 (aufgerundet)
            'Beispiel 4: Umlagen 2026' => [['year' => 2026, 'device' => 'heat_pump', 'own_point' => false, 'ap_ct' => 10.0, 'kwh' => 6000.0], [
                'module1_eur' => 155.0, 'levy_ct' => 1.651, 'levy_year' => 2026, 'levy_saving_eur' => 99.03, 'advantage_eur' => 304.03,
                'break_even_kwh' => 2027]],
        ];
    }

    #[DataProvider('handCalculations')]
    public function testHandCalculations(array $in, array $want): void
    {
        $r = $this->de->gridModules($in);
        self::assertNotNull($r);
        foreach ($want as $k => $v) self::assertSame($v, $r[$k] ?? null, $k);
    }

    /**
     * Doku-Zusage (Lektion 31, 99): Das Beispiel in docs/verstehen/02-strom.md (DE, EN) ist Beispiel 1 der Handrechnung,
     * Zeile für Zeile mit der Rechnung des Länderkerns; die Tabelle der Umlagen ist die aus DeData.
     */
    public function testTheDocsShowWhatTheCodeCalculates(): void
    {
        $r = $this->de->gridModules(self::handCalculations()['Beispiel 1: Zählpunkt bauen'][0]);
        $root = dirname(__DIR__, 3);
        foreach (['de' => 'docs/verstehen/02-strom.md', 'en' => 'docs/en/verstehen/02-strom.md'] as $lang => $file) {
            $md = (string)file_get_contents("$root/$file");
            $num = function (string $cell) use ($lang): float {
                $s = (string)preg_replace('/[^\d.,]/u', '', $cell);
                $s = $lang === 'de' ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
                return (float)$s;
            };
            preg_match_all('/^\| [^|]+<!-- doc-claim: para14a (\w+) --> \| [^|]+ \| ([^|]+) \|$/mu', $md, $m, PREG_SET_ORDER);
            self::assertCount(8, $m, "$file: acht Zeilen des Beispiels");
            foreach ($m as [, $field, $cell]) self::assertEqualsWithDelta((float)$r[$field], $num($cell), 0.001, "$file: $field");
            preg_match_all('/^\| (20\d\d) \| ([\d.,]+) \| ([\d.,]+) \|$/mu', $md, $l, PREG_SET_ORDER);
            self::assertStringContainsString('doc-claim: para14a-levy kwkg', $md);
            $years = [];
            foreach ($l as [, $y, $kwkg, $off]) {
                $years[] = (int)$y;
                self::assertSame([DeData::ENFG_KWKG_CT[(int)$y], DeData::ENFG_OFFSHORE_CT[(int)$y]], [$num($kwkg), $num($off)], "$file: $y");
            }
            self::assertSame(array_keys(DeData::ENFG_KWKG_CT), $years, "$file: jedes Jahr des Länderkerns");
        }
    }

    /**
     * Die Texte der Karte nennen die Werte der Festlegung (80 €, 3.750 kWh, 0,2, 750 kWh, 40 %) wie der Länderkern; ändert
     * eine neue Zeile in DeData::PARA14A_MODULES sie, wird dieser Test rot, statt dass die Texte still Alt-Werte nennen.
     */
    public function testTheCatalogsNameTheValuesOfTheCountryCore(): void
    {
        $p = $this->de->para14aModules('2027-01-01');
        $root = dirname(__DIR__, 3);
        $get = function (string $lang, string $key) use ($root): string {
            $node = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            foreach (explode('.', $key) as $k) $node = $node[$k] ?? null;
            return is_string($node) ? $node : '';
        };
        $num = fn(float $v, string $lang, int $d = 0): string => number_format($v, $d, $lang === 'de' ? ',' : '.', $lang === 'de' ? '.' : ',');
        $flat = $num($p['flat_eur'], 'de');
        $share = (int)round($p['module2_share'] * 100);
        foreach (['de', 'en'] as $lang) {
            $ref = $num($p['ref_kwh'], $lang);
            $stab = $num($p['stability'], $lang, 1);
            $per = $num($p['ref_kwh'] * $p['stability'], $lang);
            $eur = $lang === 'de' ? "$flat {cur}" : "{cur}$flat";
            self::assertStringContainsString("$eur + $ref kWh × {ap} × $stab", $get($lang, 'tariff.para14a.way.module1'), $lang);
            self::assertStringContainsString("$eur) ÷ $per kWh", $get($lang, 'tariff.para14a.from.ap'), $lang);
            self::assertStringContainsString($eur, $get($lang, 'tariff.para14a.flag.module1_too_low'), $lang);
            foreach (['tariff.para14a.way.module2', 'contracts.gridModule2.hint', 'glossary.module14a.text'] as $key) {
                self::assertStringContainsString($lang === 'de' ? "$share %" : "$share%", $get($lang, $key), "$lang $key");
            }
        }
    }

    public function testOnlyBreakEvenWithoutConsumptionAndThePriceChecks(): void
    {
        // ohne Netzbezug: nur „lohnt ab“
        $r = $this->de->gridModules(['year' => 2027, 'device' => 'heat_pump', 'own_point' => false, 'ap_ct' => 9.52]);
        self::assertSame(['ok', null, null, null], [$r['status'], $r['kwh'], $r['advantage_eur'], $r['module2_total_eur']]);
        self::assertSame(1990, $r['break_even_kwh'], 'ohne Zusatzkosten: 151,40 / 0,0760886 = 1.989,79');
        // ohne Preis: keine Rechnung
        self::assertSame('need_price', $this->de->gridModules(['year' => 2027, 'device' => 'heat_pump', 'kwh' => 4000.0])['status']);
        // Betrag bis 80 €: kein Arbeitspreis daraus
        $low = $this->de->gridModules(['year' => 2027, 'module1_eur' => 80.0]);
        self::assertSame(['need_price', ['module1_too_low']], [$low['status'], $low['flags']]);
        // netto eingetragener Betrag: 127,23 € netto = 151,40 € brutto (gerundet) → 9,52 ct
        $net = $this->de->gridModules(['year' => 2027, 'module1_eur' => 127.226890756, 'module1_net' => true]);
        self::assertSame([9.52, 151.4], [$net['ap_ct'], $net['module1_eur']]);
        // Arbeitspreis brutto, Betrag netto verwechselt: 9,52 ct ergäben 151,40 €, eingetragen 127,23 € → passt nicht
        $mix = $this->de->gridModules(['year' => 2027, 'ap_ct' => 9.52, 'module1_eur' => 127.23]);
        self::assertSame([127.23, 151.4, ['module1_mismatch']], [$mix['module1_eur'], $mix['module1_formula_eur'], $mix['flags']]);
        // Modul 3 zählt bei Modul 1 mit: 151,40 + 40 = 191,40
        $m3 = $this->de->gridModules(['year' => 2027, 'device' => 'heat_pump', 'own_point' => true, 'ap_ct' => 9.52, 'kwh' => 4500.0, 'module3_eur' => 40.0]);
        self::assertSame([191.4, 65.64], [$m3['module1_total_eur'], $m3['advantage_eur']]);
        // am eigenen Zählpunkt mit kleinem Netzbezug: 9,52 ct × 1.000 = 95,20 < 151,40 → Modul 1 kann gedeckelt sein (Tenor 1.c)
        $small = $this->de->gridModules(['year' => 2027, 'device' => 'heat_pump', 'own_point' => true, 'ap_ct' => 9.52, 'kwh' => 1000.0]);
        self::assertSame(['without_grid_base_price', 'module1_floor_possible'], $small['flags']);
        // 2028 noch ohne Umlagen: die von 2027 als Annahme
        $later = $this->de->gridModules(['year' => 2028, 'device' => 'heat_pump', 'own_point' => false, 'ap_ct' => 9.52, 'kwh' => 4500.0]);
        self::assertSame([2027, true, ['levy_assumed']], [$later['levy_year'], $later['levy_assumed'], $later['flags']]);
    }
}
