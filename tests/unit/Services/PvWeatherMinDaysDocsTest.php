<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\PvWeatherModel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket A3) — Das PV-Modell nach dem Wetter braucht PvWeatherModel::MIN_DAYS Tage in verwertbaren
 * Abständen. Doku und Hinweis sagten „sechs Monate“; das sind je nach Monaten 181 bis 184 Tage, der Code verlangt
 * genau MIN_DAYS. Jetzt nennen beide die Zahl der Konstante (Lektion 31: was die Doku behauptet, hält ein Test).
 */
#[CoversNothing]
final class PvWeatherMinDaysDocsTest extends TestCase
{
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** Abschnitt „Sonne nach dem Wetter“ ab der Marke, Leerraum zusammengezogen. */
    private static function section(string $file): string
    {
        $text = (string)file_get_contents(self::root() . "/$file");
        $pos = strpos($text, '<!-- doc-claim: pv-weather -->');
        self::assertNotFalse($pos, "$file: Abschnitt fehlt");
        $end = strpos($text, "\n## ", $pos);
        return (string)preg_replace('/\s+/u', ' ', substr($text, $pos, $end === false ? null : $end - $pos));
    }

    public function testTheDocsNameTheDaysTheModelNeeds(): void
    {
        $d = PvWeatherModel::MIN_DAYS;
        $de = self::section('docs/verstehen/12-pv.md');
        self::assertStringContainsString("sofern sie mindestens $d Tage tragen", $de, 'jüngste zwölf Monate (FEED_RECENT_DAYS)');
        self::assertStringContainsString("zwei Ablesungen mindestens $d Tage (gut sechs Monate) auseinander", $de, 'Wann nicht');
        $en = self::section('docs/en/verstehen/12-pv.md');
        self::assertStringContainsString("if they cover at least $d days", $en);
        self::assertStringContainsString("two readings at least $d days (just over six months) apart", $en);
        foreach (['de' => $de, 'en' => $en] as $l => $s) {
            self::assertDoesNotMatchRegularExpression('/(sechs Monate|six months) (tragen|auseinander|apart)|cover six months/u', $s, "$l: die alte Angabe ohne Tage");
        }
    }

    public function testTheHintNamesTheDaysInEveryLanguage(): void
    {
        $d = (string)PvWeatherModel::MIN_DAYS;
        foreach (self::LANGS as $l) {
            $cat = json_decode((string)file_get_contents(self::root() . "/public/locales/$l.json"), true, 512, JSON_THROW_ON_ERROR);
            $text = (string)($cat['forecast']['warn']['pvNoWeather']['fewMeasured'] ?? '');
            self::assertNotSame('', $text, "$l: Hinweis fehlt");
            self::assertStringContainsString($d, $text, "$l: Hinweis nennt die Tage des Modells");
        }
    }

    /** „gut sechs Monate“ bleibt nur wahr, solange MIN_DAYS sechs Monate bis höchstens eine Woche mehr ist. */
    public function testTheWordsStayTrueForTheConstant(): void
    {
        self::assertGreaterThanOrEqual(181, PvWeatherModel::MIN_DAYS, 'kürzeste sechs Kalendermonate: 181 Tage');
        self::assertLessThanOrEqual(190, PvWeatherModel::MIN_DAYS);
    }
}
