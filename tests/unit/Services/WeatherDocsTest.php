<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\PvWeatherModel;
use Energietracker\Services\WeatherDistribution;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (GitHub #121) — Fehlende Wetterdaten in der Rechnung nach dem Wetter. Die Doku nannte nur die PV („wenn der
 * PV die Einstrahlung fehlt, mehr als ein Zehntel der Tage“). Es gelten zwei Regeln, je Art eine:
 *   Gas und Wärme  gleichmäßig, wenn für mehr als 1 / ConsumptionService::WEATHER_GAP_PARTS der Tage eines Abstands
 *                  weder Temperatur noch Normal vorliegt (Klimanormal, sonst eigene Temperaturhistorie,
 *                  ConsumptionService::hddNormals); fehlt nur die Temperatur, zählt das Normal
 *                  (ConsumptionService::bridgeDayWeights, Monatswerte und Stand „nur für die Abrechnung“)
 *   PV             gleichmäßig, wenn weniger als RAD_COVERAGE der Tage eine gemessene Einstrahlung haben
 *                  (WeatherDistribution::sunWeights); der Saldo der Einspeisung zählt nur solche Abstände
 *                  (PvWeatherModel::points)
 * Die Doku (Grundlagen und PV, DE und EN) und der Hinweis der PV-Prognose (sieben Sprachen) nennen die Werte der
 * Konstanten; die Rechnung selbst prüft der Test an der Grenze (Lektion 120: Zahlen an Zahlgrenzen).
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(WeatherDistribution::class)]
final class WeatherDocsTest extends ServiceTestCase
{
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    /** Worte für den Anteil 1 / WEATHER_GAP_PARTS; ein anderer Wert der Konstante braucht neue Worte. */
    private const TENTH = ['de' => 'mehr als ein Zehntel der Tage', 'en' => 'more than a tenth of the days'];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** Text zwischen Marke und Ende der Marke (bzw. dem nächsten Abschnitt), Leerraum und Fettdruck zusammengezogen. */
    private static function claim(string $file, string $marker): string
    {
        $text = (string)file_get_contents(self::root() . "/$file");
        $pos = strpos($text, "<!-- doc-claim: $marker");
        self::assertNotFalse($pos, "$file: Marke $marker fehlt");
        $end = strpos($text, '<!-- /doc-claim -->', $pos);
        $next = strpos($text, "\n## ", $pos);
        $stop = $end === false ? $next : ($next === false ? $end : min($end, $next));
        return (string)preg_replace('/\s+/u', ' ', str_replace('**', '', substr($text, $pos, $stop === false ? null : $stop - $pos)));
    }

    private static function pct(): string
    {
        return (string)(int)round(PvWeatherModel::RAD_COVERAGE * 100);
    }

    public function testTheConstantsBelongTogether(): void
    {
        self::assertSame(10, ConsumptionService::WEATHER_GAP_PARTS, 'die Worte „ein Zehntel“ / „a tenth“ (TENTH)');
        self::assertSame(PvWeatherModel::RAD_COVERAGE, WeatherDistribution::RAD_COVERAGE, 'Saldo und Monatswerte: dieselbe Abdeckung');
        // die PV-Regel in Worten „mehr als ein Zehntel fehlt“ ist dieselbe Zahl wie „mindestens 90 % gemessen“
        self::assertEqualsWithDelta(1 / ConsumptionService::WEATHER_GAP_PARTS, 1 - PvWeatherModel::RAD_COVERAGE, 1e-9);
    }

    public function testTheOverviewNamesBothRules(): void
    {
        $pct = self::pct();
        foreach (['de' => 'docs/verstehen/00-overview.md', 'en' => 'docs/en/verstehen/00-overview.md'] as $l => $file) {
            $s = self::claim($file, 'weather-gaps');
            self::assertSame(2, substr_count($s, self::TENTH[$l]), "$file: Gas/Wärme und PV je mit dem Zehntel");
            self::assertMatchesRegularExpression("/(?<![\\d.,])$pct(?![\\d.,]) %/u", $s, "$file: PV mit {$pct} % gemessen");
            $want = $l === 'de'
                ? ['Gas, Fernwärme und Heizwärme', 'weder eine Temperatur noch ein Normal', 'das Klimanormal, sonst das Mittel aus der eigenen Temperaturhistorie',
                   'Fehlt nur die Temperatur', 'gemessene Einstrahlung']
                : ['gas, district heating and heat', 'neither a temperature nor a normal', 'the climate normal, otherwise the average from your own temperature history',
                   'If only the temperature is missing', 'measured solar radiation'];
            foreach ($want as $w) self::assertStringContainsString($w, $s, "$file: $w");
            $text = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(self::root() . "/$file"));
            self::assertStringNotContainsString($l === 'de' ? 'wenn der PV die Einstrahlung fehlt' : 'when PV lacks solar radiation', $text, "$file: die alte Zeile nur für die PV");
        }
    }

    public function testThePvPageNamesTheCoverage(): void
    {
        $pct = self::pct();
        $de = self::claim('docs/verstehen/12-pv.md', 'pv-weather');
        self::assertMatchesRegularExpression("/Ein Abstand zählt dabei nur, wenn an mindestens $pct % seiner Tage die Einstrahlung gemessen ist/u", $de);
        $en = self::claim('docs/en/verstehen/12-pv.md', 'pv-weather');
        self::assertMatchesRegularExpression("/An interval only counts if the radiation is measured on at least $pct % of its days/u", $en);
    }

    public function testThePvHintNamesTheCoverageInEveryLanguage(): void
    {
        $pct = self::pct();
        foreach (self::LANGS as $l) {
            $cat = json_decode((string)file_get_contents(self::root() . "/public/locales/$l.json"), true, 512, JSON_THROW_ON_ERROR);
            $text = (string)($cat['forecast']['warn']['pvNoWeather']['fewMeasured'] ?? '');
            self::assertMatchesRegularExpression("/(?<![\\d.,])$pct(?![\\d.,]) ?%/u", $text, "$l: Hinweis nennt die Abdeckung der Einstrahlung");
            self::assertMatchesRegularExpression('/(?<![\d.,])' . PvWeatherModel::MIN_DAYS . '(?![\d.,])/u', $text, "$l: und weiter die Tage");
        }
    }

    /** Gas: 30 Tage ohne Klimanormal; 3 Tage ohne Temperatur (ein Zehntel) verteilt noch, 4 nicht mehr. */
    public function testGasStaysEvenFromMoreThanATenthOfDaysWithoutWeather(): void
    {
        $weights = function (int $withTemp): ?array {
            $temps = [];
            for ($i = 0; $i < $withTemp; $i++) {
                $avg = (float)($i % 7) - 2.0;
                $temps[date('Y-m-d', strtotime("2025-01-02 +$i days"))] = ['avg' => $avg, 'min' => $avg - 3.0, 'max' => $avg + 3.0];
            }
            $this->store->write('temperatures.json', $temps);
            $model = ['a' => 3.5, 'c' => 7.0];
            $m = new \ReflectionMethod(ConsumptionService::class, 'bridgeDayWeights');
            return $m->invokeArgs($this->consumption, ['gas', (array)$this->meters->get('gas', 'm_gas_default'), '2025-01-02', '2025-02-01', 15.0, &$model, []]);
        };
        $n = 30;
        $gap = intdiv($n, ConsumptionService::WEATHER_GAP_PARTS);
        $w = $weights($n - $gap);
        self::assertIsArray($w, "$gap von $n Tagen ohne Temperatur und Normal: nach dem Wetter");
        self::assertCount($n, $w);
        self::assertEqualsWithDelta($n, array_sum($w), 1e-9, 'Mittel 1');
        self::assertNull($weights($n - $gap - 1), ($gap + 1) . " von $n Tagen: gleichmäßig");
    }

    /** PV: 30 Tage; 27 gemessen (90 %) verteilt nach der Sonne, 26 nicht; ein Tag ohne Messung und ohne Normal auch nicht. */
    public function testPvStaysEvenBelowTheCoverage(): void
    {
        $temps = function (int $withRad): array {
            $t = [];
            for ($i = 0; $i < 30; $i++) $t[date('Y-m-d', strtotime("2025-01-02 +$i days"))] = $i < $withRad ? ['rad' => 0.4 + 0.1 * ($i % 5)] : ['avg' => 1.0];
            return $t;
        };
        $need = (int)ceil(30 * WeatherDistribution::RAD_COVERAGE - 1e-9);
        $perDay = [1 => 0.6];
        self::assertIsArray(WeatherDistribution::sunWeights(null, '2025-01-02', '2025-02-01', $temps($need), $perDay), "$need von 30 Tagen gemessen");
        self::assertNull(WeatherDistribution::sunWeights(null, '2025-01-02', '2025-02-01', $temps($need - 1), $perDay), ($need - 1) . ' von 30 Tagen');
        self::assertNull(WeatherDistribution::sunWeights(null, '2025-01-02', '2025-02-01', $temps(29), []), 'ein Tag ohne Messung und ohne Normal');
    }
}
