<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\De\DeWorkshop;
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
}
