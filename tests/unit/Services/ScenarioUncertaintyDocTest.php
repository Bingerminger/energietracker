<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeWorkshop;
use Energietracker\Services\ScenarioUncertainty;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (K4) — Die Doku „Wie sicher ist das?“ (Was wäre wenn, Abschnitt 6e, DE und EN) nennt die Zahlen der Rechnung:
 * Durchläufe, Streuungen der Preisgeschichte, Korrelation, Spanne des Feldtests, Annahme zur Wartung. Ändert sich eine,
 * wird dieser Test rot, bis die Doku nachgezogen ist (Lektion 31, Zahlen als Wendung mit Einheit, Lektion 120).
 */
#[CoversNothing]
final class ScenarioUncertaintyDocTest extends TestCase
{
    /** @return iterable<string,array{string,string,string,string}> */
    public static function docs(): iterable
    {
        yield 'de' => [__DIR__ . '/../../../docs/anleitungen/was-waere-wenn.md', '.', ',', 'de'];
        yield 'en' => [__DIR__ . '/../../../docs/en/anleitungen/was-waere-wenn.md', ',', '.', 'en'];
    }

    #[DataProvider('docs')]
    public function testTheDocNamesTheNumbersOfTheCalculation(string $file, string $thousands, string $decimal, string $lang): void
    {
        $text = (string)file_get_contents($file);
        $at = strpos($text, '<!-- doc-claim: werkstatt-uncertainty (ScenarioUncertaintyDocTest) -->');
        self::assertNotFalse($at, $file);
        $end = strpos($text, "\n## ", $at);
        $s = substr($text, $at, $end === false ? null : $end - $at);
        $n = fn(float $x, int $d = 0): string => number_format($x, $d, $decimal, $thousands);
        $pct = fn(float $x, int $d = 1): string => $n($x, $d) . ($lang === 'de' ? ' %' : '%');
        $ph = DeWorkshop::PRICE_HISTORY[0]['value'];
        $jaz = DeData::HEAT_PUMP_FIELD_JAZ[0]['value'];
        $must = [
            $n(ScenarioUncertainty::R * ScenarioUncertainty::N) . ($lang === 'de' ? '-mal' : ' times'),
            $n(ScenarioUncertainty::R) . ' × ' . $n(ScenarioUncertainty::N),
            $pct($ph['sigma_year_pct']['strom']), $pct($ph['sigma_year_pct']['gas']), $pct($ph['sigma_year_pct']['heizoel']),
            $pct($ph['sigma_year_pct']['fernwaerme']), $pct($ph['sigma_year_pct']['pellets']), $n($ph['rho_power']['gas'], 2) . ')',
            $ph['years']['strom'][0] . ($lang === 'de' ? ' bis ' : ' to ') . $ph['years']['strom'][1],
            $n($jaz['min'], 1) . ($lang === 'de' ? ' bis ' : ' to ') . $n($jaz['max'], 1),
            '± ' . $pct(100 * log($jaz['max'] / $jaz['min']) / 4, 0),
            '± ' . $pct(100 * ScenarioUncertainty::MAINTENANCE_SIGMA, 0),
        ];
        foreach ($must as $x) self::assertStringContainsString($x, $s, "$file: $x");
        foreach (['Destatis', 'Fraunhofer ISE', 'Bundesbank', 'Sobol', 'Owen'] as $name) self::assertStringContainsString($name, $s, "$file: $name");
    }
}
