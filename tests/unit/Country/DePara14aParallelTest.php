<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\De\DeRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (b3b, #89, b3b-F2/F3) — DeRules::gridModules mit PV und neuem Zählpunkt: in der Kaskade bleibt die Sonne
 * nutzbar; neben dem Haushaltszähler (parallel) kostet der Zählpunkt Eigenverbrauch L = S × (Arbeitspreis − Vergütung).
 * Erfundene Preise wie die Handrechnung 1 (Vorklärung B3 § 4): AP 8,00 ct netto = 9,52 ct brutto, Wärmepumpe 2027, neuer
 * Zählpunkt mit 8 € Grundpreis und 30 € Messentgelt (K = 126 €), d + u = 0,05712 + 0,0189686 = 0,0760886 €/kWh.
 */
#[CoversClass(DeRules::class)]
final class DePara14aParallelTest extends TestCase
{
    private const BASE = ['year' => 2027, 'device' => 'heat_pump', 'own_point' => false, 'ap_ct' => 8.0, 'ap_net' => true,
        'supplier_base_eur_month' => 8.0, 'metering_eur' => 30.0, 'pv' => true];

    /**
     * Kaskade (Vorgabe): E = Netzbezug 3.500 kWh, kein Verlust.
     *   Modul 2 = 0,0760886 × 3.500 − 126 = 266,3101 − 126 = 140,31 €; Vorteil 140,3101 − 151,40 = −11,09 €.
     * Daneben: E = ganzer Verbrauch 4.000 kWh, S = 500 kWh, L = 500 × (30 − 8,2) ct = 109,00 €.
     *   Modul 2 = 0,0760886 × 4.000 − 126 − 109 = 304,3544 − 235 = 69,35 €; Vorteil 69,3544 − 151,40 = −82,05 €;
     *   lohnt ab (151,40 + 126 + 109) ÷ 0,0760886 = 386,40 ÷ 0,0760886 = 5.078,29 → 5.079 kWh.
     */
    public function testCascadeKeepsTheSunAndParallelCostsSelfConsumption(): void
    {
        $de = new DeRules();
        $c = $de->gridModules(self::BASE + ['kwh' => 3500.0, 'new_point' => 'cascade', 'solar_kwh' => 500.0, 'household_ct' => 30.0, 'feed_in_ct' => 8.2]);
        self::assertSame(['cascade', null, 140.31, -11.09, []], [$c['new_point'], $c['self_use_loss_eur'], $c['module2_total_eur'], $c['advantage_eur'], $c['flags']]);
        self::assertNull($c['solar_kwh'], 'in der Kaskade zählt der Sonnenstrom nicht');
        $p = $de->gridModules(self::BASE + ['kwh' => 4000.0, 'new_point' => 'parallel', 'solar_kwh' => 500.0, 'household_ct' => 30.0, 'feed_in_ct' => 8.2]);
        self::assertSame(['parallel', 500.0, 30.0, 8.2, 109.0, 69.35, -82.05, 5079], [$p['new_point'], $p['solar_kwh'], $p['household_ct'], $p['feed_in_ct'],
            $p['self_use_loss_eur'], $p['module2_total_eur'], $p['advantage_eur'], $p['break_even_kwh']]);
        // ohne Vergütung zählt der volle Arbeitspreis: 500 × 30 ct = 150 €
        self::assertSame(150.0, $de->gridModules(self::BASE + ['kwh' => 4000.0, 'new_point' => 'parallel', 'solar_kwh' => 500.0, 'household_ct' => 30.0])['self_use_loss_eur']);
        // Vergütung über dem Arbeitspreis: kein negativer Verlust
        self::assertSame(0.0, $de->gridModules(self::BASE + ['kwh' => 4000.0, 'new_point' => 'parallel', 'solar_kwh' => 500.0, 'household_ct' => 8.0, 'feed_in_ct' => 9.0])['self_use_loss_eur']);
    }

    /**
     * Doku-Zusage (Lektion 31, 99): Das Beispiel „Netzbezug mit PV“ in docs/verstehen/02-strom.md (DE, EN) ist die
     * Handrechnung oben, Zeile für Zeile mit der Rechnung des Länderkerns.
     */
    public function testTheDocsShowWhatTheCodeCalculates(): void
    {
        $de = new DeRules();
        $c = $de->gridModules(self::BASE + ['kwh' => 3500.0, 'new_point' => 'cascade']);
        $p = $de->gridModules(self::BASE + ['kwh' => 4000.0, 'new_point' => 'parallel', 'solar_kwh' => 500.0, 'household_ct' => 30.0, 'feed_in_ct' => 8.2]);
        $want = ['cascade_total' => $c['module2_total_eur'], 'parallel_loss' => $p['self_use_loss_eur'], 'parallel_total' => $p['module2_total_eur'],
                 'parallel_break_even' => $p['break_even_kwh']];
        $root = dirname(__DIR__, 3);
        foreach (['de' => 'docs/verstehen/02-strom.md', 'en' => 'docs/en/verstehen/02-strom.md'] as $lang => $file) {
            $md = (string)file_get_contents("$root/$file");
            preg_match_all('/^\| [^|]+<!-- doc-claim: para14a-pv (\w+) --> \| [^|]+ \| ([^|]+) \|$/mu', $md, $m, PREG_SET_ORDER);
            self::assertCount(4, $m, "$file: vier Zeilen des Beispiels");
            foreach ($m as [, $field, $cell]) {
                $s = (string)preg_replace('/[^\d.,]/u', '', $cell);
                $s = $lang === 'de' ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
                self::assertEqualsWithDelta((float)$want[$field], (float)$s, 0.001, "$file: $field");
            }
            // Vorteil gegen Modul 1 im Satz darunter
            foreach ([abs($c['advantage_eur']), abs($p['advantage_eur'])] as $v) {
                self::assertStringContainsString($lang === 'de' ? number_format($v, 2, ',', '.') : number_format($v, 2, '.', ','), $md, "$file: $v");
            }
        }
    }

    /** Was fehlt, sagt ein Hinweis: daneben ohne S, mit S ohne Arbeitspreis (dann kein Betrag, „lohnt ab“ ohne L). */
    public function testMissingPartsOfTheLossAreNamed(): void
    {
        $de = new DeRules();
        $u = $de->gridModules(self::BASE + ['kwh' => 4000.0, 'new_point' => 'parallel']);
        self::assertSame([['self_use_unknown'], 178.35], [$u['flags'], $u['module2_total_eur']], '0,0760886 × 4.000 − 126 = 178,35');
        $m = $de->gridModules(self::BASE + ['kwh' => 4000.0, 'new_point' => 'parallel', 'solar_kwh' => 500.0]);
        self::assertSame([['self_use_price_missing'], null, null, 3646], [$m['flags'], $m['module2_total_eur'], $m['advantage_eur'], $m['break_even_kwh']],
            'lohnt ab ohne L: (151,40 + 126) ÷ 0,0760886 = 3.645,75 → 3.646 kWh');
    }

    /**
     * Ohne PV oder mit eigenem Zählpunkt ändert sich nichts an der Rechnung aus b3 (Handrechnung 1: Vorteil 65,00 €, mit
     * vorhandenem Zählpunkt 105,64 €), auch wenn die neuen Eingaben mitkommen.
     */
    public function testWithoutPvOrWithOwnPointTheB3CalculationStays(): void
    {
        $de = new DeRules();
        $extra = ['new_point' => 'parallel', 'solar_kwh' => 500.0, 'household_ct' => 30.0, 'feed_in_ct' => 8.2];
        $noPv = $de->gridModules(['pv' => false] + self::BASE + ['kwh' => 4500.0] + $extra);
        self::assertSame([null, null, 65.0, 3646], [$noPv['new_point'], $noPv['self_use_loss_eur'], $noPv['advantage_eur'], $noPv['break_even_kwh']]);
        $own = $de->gridModules(['own_point' => true] + self::BASE + ['kwh' => 4500.0] + $extra);
        self::assertSame([null, null, 105.64], [$own['new_point'], $own['self_use_loss_eur'], $own['advantage_eur']]);
    }
}
