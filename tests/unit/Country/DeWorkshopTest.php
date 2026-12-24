<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\DatedValue;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\De\DeWorkshop;
use Energietracker\Country\Registry;
use Energietracker\Services\ScenarioPv;
use Energietracker\Support\Dates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (K2) — Richtwerte der Werkstatt: kein Wert ohne Quelle, jede Quelle mit Namen, Adresse, Stand und Abruf, jede
 * Tabelle mit Prüftermin; Spannen umschließen den Vorschlag; die Förderung steht nirgends.
 */
#[CoversClass(DeWorkshop::class)]
#[CoversClass(DeRules::class)]
final class DeWorkshopTest extends TestCase
{
    /** @return array<string,mixed> */
    private static function tables(): array
    {
        $all = (new \ReflectionClass(DeWorkshop::class))->getConstants();
        unset($all['SOURCES'], $all['META']);
        return $all;
    }

    public function testEveryTableHasMetaAndValidDatedRowsWithAKnownSource(): void
    {
        self::assertSame(array_keys(self::tables()), array_keys(DeWorkshop::META), 'jede Tabelle in META, keine zusätzliche');
        $known = fn(string $k): bool => isset(DeWorkshop::SOURCES[$k]);
        foreach (self::tables() as $name => $rows) {
            self::assertSame([], DatedValue::problems($rows, \Closure::fromCallable($known)), $name);
            foreach ($rows as $row) {
                self::assertIsArray($row['value'], $name);
                if (isset($row['range_source'])) self::assertTrue($known($row['range_source']), "$name range_source");
            }
            $m = DeWorkshop::META[$name];
            self::assertSame($rows[0]['source'], $m['source'], "$name: META nennt die Quelle der Zeile");
            self::assertTrue(Dates::isIsoDate($m['checked_on']), $name);
            self::assertTrue($m['next_review'] === null || Dates::isIsoDate($m['next_review']), $name);
        }
    }

    /** Preise und Statistiken erscheinen neu: Sie haben einen Prüftermin (faellige-werte.php), Gesetz und Bekanntmachung nicht. */
    public function testPricesHaveAReviewDate(): void
    {
        foreach (['PV_EUR_PER_KWP', 'BATTERY_EUR_PER_KWH', 'BATTERY', 'PV_OPERATION', 'PLUG_IN_SOLAR', 'HEAT_PUMP_EUR', 'INSULATION_COSTS', 'PRICE_INDEX',
                  'LOAN_INTEREST_PCT', 'EV_KM_YEAR', 'EV_KWH_PER_100KM'] as $t) {
            self::assertNotNull(DeWorkshop::META[$t]['next_review'], $t);
            self::assertGreaterThan('2026-12-21', DeWorkshop::META[$t]['next_review'], "$t: nicht schon fällig");
        }
    }

    public function testEverySourceNamesItselfWithAddressStandAndRetrieval(): void
    {
        foreach (DeWorkshop::SOURCES as $k => $s) {
            self::assertMatchesRegularExpression('/^de\./', $k);
            foreach (['name', 'norm', 'url'] as $f) self::assertNotSame('', trim((string)($s[$f] ?? '')), "$k $f");
            self::assertStringStartsWith('https://', $s['url'], $k);
            self::assertTrue(Dates::isIsoDate($s['checked_on']), "$k checked_on");
            self::assertTrue($s['as_of'] === null || preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $s['as_of']) === 1, "$k as_of");
            self::assertContains($s['status'], ['W', 'S'], $k);
            self::assertLessThanOrEqual(40, mb_strlen($s['name']), "$k: kurzer Name für die Marke am Feld");
        }
        self::assertSame('S', DeWorkshop::SOURCES['de.adac.ecotest']['status'], 'ein Testinstitut ist keine Primärstelle');
    }

    public function testRangesEncloseTheSuggestion(): void
    {
        $d = (new DeRules())->workshopData('2026-12-21');
        foreach (['PV_EUR_PER_KWP', 'BATTERY_EUR_PER_KWH'] as $t) {
            $prev = null;
            foreach ($d[$t]['bands'] as [$from, $to, $price]) {
                self::assertLessThan($to, $from, $t);
                if ($prev !== null) self::assertSame($prev, $from, "$t: Klassen lückenlos");
                self::assertGreaterThanOrEqual($d[$t]['low'], $price, $t);
                self::assertLessThanOrEqual($d[$t]['high'], $price, $t);
                $prev = $to;
            }
        }
        foreach (['HEAT_PUMP_EUR' => 'eur', 'PLUG_IN_SOLAR' => 'eur', 'LOAN_INTEREST_PCT' => 'pct'] as $t => $f) {
            self::assertGreaterThanOrEqual($d[$t]['low'], $d[$t][$f], $t);
            self::assertLessThanOrEqual($d[$t]['high'], $d[$t][$f], $t);
        }
        self::assertTrue($d['BATTERY']['replacement_low'] <= $d['BATTERY']['replacement_share'] && $d['BATTERY']['replacement_share'] <= $d['BATTERY']['replacement_high']);
        foreach (['top_floor', 'wall', 'cellar'] as $p) {
            self::assertGreaterThan(0.0, $d['U_AFTER'][$p]);
            foreach ($d['U_BEFORE'][$p] as $row) self::assertCount(count($d['U_BEFORE']['age_classes']), $row, $p);
            foreach ($d['INSULATION_COSTS'][$p] as [$fix, $cm]) self::assertTrue($fix > 0 && $cm > 0, $p);
        }
    }

    /** Der Wirkungsgrad, mit dem die Werkstatt rechnet, ist der belegte (sonst stünde am Feld eine Quelle für eine andere Zahl). */
    public function testTheBatteryEfficiencyOfTheCalculationIsTheSourcedOne(): void
    {
        self::assertSame(ScenarioPv::BATTERY_EFFICIENCY, DeWorkshop::BATTERY[0]['value']['efficiency']);
    }

    /** E83 K-3: Die Förderung wird nie vorbelegt. */
    public function testNoSubsidyAnywhere(): void
    {
        $text = json_encode([self::tables(), DeWorkshop::META], JSON_UNESCAPED_UNICODE);
        foreach (['subsidy', 'förder', 'foerder', 'zuschuss', 'bafa', 'kfw'] as $w) self::assertStringNotContainsStringIgnoringCase($w, (string)$text, $w);
    }

    public function testOnlyGermanyHasValues(): void
    {
        $d = Registry::for('DE')->workshopData('2026-12-21');
        self::assertSame([...array_keys(DeWorkshop::META), 'sources'], array_keys($d));
        self::assertSame('de.vz_nrw.pv_offers', $d['PV_EUR_PER_KWP']['source']);
        self::assertSame('de.ise.lcoe_2024', $d['PV_EUR_PER_KWP']['range_source']);
        foreach (['AT', 'CH'] as $c) self::assertSame([], Registry::for($c)->workshopData('2026-12-21'), $c);
    }
}
