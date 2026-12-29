<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeWorkshop;
use Energietracker\Country\Registry;
use Energietracker\Services\WorkshopValues;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (K2) — Die Doku „Woher die Vorschläge kommen“ (Was wäre wenn, Abschnitt 6d, DE und EN) nennt die Zahlen des
 * Länderkerns. Ändert sich ein Richtwert, wird dieser Test rot, bis die Doku nachgezogen ist (Lektion 31).
 */
#[CoversNothing]
final class DeWorkshopDocTest extends TestCase
{
    /** @return iterable<string,array{string,string,string,string}> */
    public static function docs(): iterable
    {
        yield 'de' => [__DIR__ . '/../../../docs/anleitungen/was-waere-wenn.md', '.', ',', 'de'];
        yield 'en' => [__DIR__ . '/../../../docs/en/anleitungen/was-waere-wenn.md', ',', '.', 'en'];
    }

    private static function section(string $file): string
    {
        $text = (string)file_get_contents($file);
        $at = strpos($text, '<!-- doc-claim: werkstatt-values-sources (DeWorkshopDocTest) -->');
        self::assertNotFalse($at, $file);
        $end = strpos($text, "\n## ", $at);
        return substr($text, $at, $end === false ? null : $end - $at);
    }

    #[DataProvider('docs')]
    public function testTheDocNamesTheNumbersOfTheCountryCore(string $file, string $thousands, string $decimal, string $lang): void
    {
        $s = self::section($file);
        $n = fn(float $x, int $d = 0): string => number_format($x, $d, $decimal, $thousands);
        // Zahlen als Wendung mit Einheit (Lektion 120): „26“ steckt sonst in „2026“
        $eur = fn(float $x): string => $lang === 'de' ? $n($x) . ' €' : '€' . $n($x);
        $years = fn(int $x): string => $lang === 'de' ? "$x Jahre" : "$x years";
        $pv = DeWorkshop::PV_EUR_PER_KWP[0]['value']['bands'];
        $b = DeWorkshop::BATTERY_EUR_PER_KWH[0]['value']['bands'];
        $hp = DeWorkshop::HEAT_PUMP_EUR[0]['value'];
        $plug = DeWorkshop::PLUG_IN_SOLAR[0]['value'];
        $lim = DeWorkshop::PLUG_IN_LIMITS[0]['value'];
        $loan = DeWorkshop::LOAN_INTEREST_PCT[0]['value'];
        $ev = DeWorkshop::EV_KWH_PER_100KM[0]['value'];
        $after = DeWorkshop::U_AFTER[0]['value'];
        $must = [
            $eur($pv[0][2]), $eur($pv[count($pv) - 1][2]), $eur($b[0][2]), $eur($b[count($b) - 1][2]),
            $eur((float)DeWorkshop::PV_OPERATION[0]['value']['eur_per_kwp_year']) . ($lang === 'de' ? ' je kWp' : ' per kWp'),
            $n(100 * DeWorkshop::BATTERY[0]['value']['efficiency']) . ' %', $years((int)DeWorkshop::BATTERY[0]['value']['life_years']),
            $n(100 * DeWorkshop::BATTERY[0]['value']['replacement_share']) . ' %',
            $eur($hp['eur']), $eur($hp['low']), $eur($hp['high']), $eur($plug['eur']), $eur($plug['low']), $eur($plug['high']),
            $n($lim['kwp']) . ' kW', $n($lim['inverter_va']) . ' VA',
            $n($loan['pct'], 2) . ' %', $n($loan['low'], 2) . ' %', $years(WorkshopValues::LOAN_YEARS_DEFAULT),
            $n((float)DeWorkshop::EV_KM_YEAR[0]['value']['km']) . ' km', $n($ev['low'], 1) . ($lang === 'de' ? ' bis ' : ' to ') . $n($ev['high'], 1),
            $n($after['top_floor'], 2), $n($after['cellar'], 2), $n(WorkshopValues::HEAT_PCT_MAX) . ' %',
            // v3.15.0 (K1-2) — Preis von Pellets (DEPI)
            $lang === 'de' ? $n(DeWorkshop::PELLET_PRICE[0]['value']['eur_per_kg'], 3) . ' € je kg' : '€' . $n(DeWorkshop::PELLET_PRICE[0]['value']['eur_per_kg'], 3) . ' per kg',
            $eur(DeWorkshop::PELLET_PRICE[0]['value']['eur_per_t']),
        ];
        foreach ($must as $x) self::assertStringContainsString($x, $s, "$file: $x");
        foreach (['Verbraucherzentrale NRW', 'Fraunhofer ISE', 'Verbraucherzentrale Rheinland-Pfalz', 'Deutsche Bundesbank', 'Kraftfahrt-Bundesamt',
                  'ADAC Ecotest', 'IWU', 'GModG', 'AVBFernwärmeV', 'EEG', 'Bundesanzeiger', 'Deutsches Pelletinstitut'] as $name) {
            self::assertStringContainsString($name, $s, "$file: $name");
        }
    }

    /**
     * v3.15.1 (#159) — die Zeile „Einspeisevergütung“ nennt den Satz, den die App für eine kleine Anlage vorschlägt, bis wann er gilt und
     * ab wann das Feld offen bleibt. Feste Tage der Inbetriebnahme, damit der Test nicht vom heutigen Tag abhängt.
     */
    #[DataProvider('docs')]
    public function testTheRowOfTheFeedInTariffSaysWhatTheAppSuggests(string $file, string $thousands, string $decimal, string $lang): void
    {
        self::assertSame(1, preg_match($lang === 'de' ? '/^\| Einspeisevergütung \|([^|]*)\|([^|]*)\|$/m' : '/^\| Feed-in tariff \|([^|]*)\|([^|]*)\|$/m', self::section($file), $m), $file);
        [, $suggestion, $source] = $m;
        $charges = Registry::for('DE')->charges();
        $at = fn(string $day, float $kwp): ?float => $charges->newPvFeedIn($day, $kwp)['ct'];
        $step = new \DateTimeImmutable(DeData::NEW_PV_DEGRESSION[0]['valid_from']);
        $lastDay = $step->modify('-1 day');
        $rate = $at('2027-01-01', 6.0);
        // der Satz gilt von 6 bis unter 20 kWp, bis zum Tag vor der ersten Absenkung; danach weniger, ab 20 kWp keiner
        self::assertSame([$rate, $rate], [$at('2027-01-01', 19.0), $at($lastDay->format('Y-m-d'), 6.0)]);
        self::assertLessThan($rate, $at($step->format('Y-m-d'), 6.0));
        $below = DeData::FEED_IN_TARIFF[0]['value']['kw_below'];
        $end = new \DateTimeImmutable(DeData::FEED_IN_TARIFF[0]['valid_to']);
        self::assertSame([null, null], [$at('2027-01-01', $below), $at($end->modify('+1 day')->format('Y-m-d'), 6.0)]);
        $kwp = number_format($below, 0) . ' kWp';
        $want = $lang === 'de'
            ? ["unter $kwp", number_format($rate, 2, ',', '') . ' ct je kWh', $lastDay->format('d.m.Y'), "ab $kwp", 'ab ' . $end->modify('+1 day')->format('Y') . ' **offen**']
            : ["below $kwp", number_format($rate, 2, '.', '') . ' ct per kWh', $lastDay->format('j F Y'), "from $kwp", 'from ' . $end->modify('+1 day')->format('Y') . ' **open**'];
        foreach ($want as $x) self::assertStringContainsString($x, $suggestion, "$file: $x");
        foreach (['§§ 21, 48, 49', '53 EEG 2027', 'Bundesnetzagentur'] as $x) self::assertStringContainsString($x, $source, "$file: $x");
    }

    /** v3.15.1 (#159) — „Zweimal 30 % weniger“: was bleibt und was gespart ist, nachgerechnet aus der Zahl im Satz. */
    #[DataProvider('docs')]
    public function testTwoMeasuresInARowAreCalculatedCorrectly(string $file, string $thousands, string $decimal, string $lang): void
    {
        $text = (string)preg_replace('/\s+/', ' ', (string)file_get_contents($file));
        $re = $lang === 'de' ? '/Zweimal (\d+) % weniger Heizwärme lässt ([\d,]+) × ([\d,]+) = (\d+) % übrig, spart also (\d+) %, nicht (\d+) %\./u'
            : '/Twice (\d+)% less heating energy leaves ([\d.]+) × ([\d.]+) = (\d+)%, so it saves (\d+)%, not (\d+)%\./u';
        self::assertSame(1, preg_match($re, $text, $m), $file);
        $factor = 1 - (int)$m[1] / 100;
        $n = fn(string $x): float => (float)str_replace(',', '.', $x);
        self::assertEqualsWithDelta($factor, $n($m[2]), 1e-9);
        self::assertEqualsWithDelta($factor, $n($m[3]), 1e-9);
        $left = (int)round(100 * $factor * $factor);
        self::assertSame([$left, 100 - $left, 2 * (int)$m[1]], [(int)$m[4], (int)$m[5], (int)$m[6]]);
    }
}
