<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * Wörterbuch des Jahresberichts: Reihenfolge der Begriffe (N1033).
 *
 * Bis 3.14 sortierte `strcoll()` die Begriffe. Ohne `setlocale()` gilt in PHP die
 * Locale „C“, `strcoll()` vergleicht dann Byte für Byte wie `strcmp()`. PHP 8.6
 * kündigt `strcoll()` ab. Die Reihenfolge bleibt dieselbe: Bytefolge der Begriffe
 * in der Sprache des Berichts, unabhängig von der Locale des Prozesses.
 */
final class ReportGlossaryOrderTest extends ServiceTestCase
{
    use ReportFixture;

    private const YEAR = 2025;

    /** Reihenfolge im deutschen Bericht des Beispielhaushalts „eigenheim-modern“ (Stand 3.14). */
    private const DE_MODERN = [
        'advance', 'workingPrice', 'autarky', 'efficiency', 'selfConsumption', 'feedIn', 'basePrice', 'jaz',
        'noticeDeadline', 'module14a', 'profileFactor', 'balance', 'subMeter',
    ];

    /** Dieselben Begriffe im englischen Bericht: andere Wörter, andere Reihenfolge. */
    private const EN_MODERN = [
        'advance', 'balance', 'efficiency', 'feedIn', 'module14a', 'noticeDeadline', 'profileFactor', 'jaz',
        'selfConsumption', 'autarky', 'basePrice', 'subMeter', 'workingPrice',
    ];

    /** @return list<array{id: string, term: string, text: string}> */
    private function glossary(string $lang): array
    {
        $this->i18n->setLocale($lang);
        return $this->reportServices()['model']->build(self::YEAR)['glossary'];
    }

    public function testTheOrderOfTheTermsIsFixed(): void
    {
        $this->importPersona('eigenheim-modern');
        self::assertSame(self::DE_MODERN, array_column($this->glossary('de'), 'id'));
        self::assertSame(self::EN_MODERN, array_column($this->glossary('en'), 'id'));
    }

    /** In jeder Sprache nach der Bytefolge der Begriffe; so sortierte `strcoll()` unter der Locale „C“. */
    public function testEveryLanguageSortsByTheBytesOfTheTerm(): void
    {
        $this->importPersona('eigenheim-modern');
        foreach ($this->i18n->supported() as $lang) {
            $terms = array_column($this->glossary($lang), 'term');
            self::assertGreaterThanOrEqual(10, count($terms), "$lang: Begriffe im Wörterbuch");
            $sorted = $terms;
            sort($sorted, SORT_STRING);
            self::assertSame($sorted, $terms, "$lang: Reihenfolge");
        }
    }

    /**
     * Eine Locale des Prozesses (etwa aus einer Erweiterung) ändert die Reihenfolge nicht. Aussagekräftig nur, wo
     * eine dieser Locales installiert ist (Linux mit glibc sortiert dort anders als nach Bytes); fehlen alle, wird
     * der Test sichtbar übersprungen.
     */
    public function testTheProcessLocaleDoesNotChangeTheOrder(): void
    {
        $this->importPersona('eigenheim-modern');
        $before = setlocale(LC_COLLATE, '0');
        $set = [];
        try {
            foreach (['de_DE.UTF-8', 'de_DE.utf8', 'en_US.UTF-8', 'en_US.utf8', 'fr_FR.UTF-8', 'fr_FR.utf8'] as $locale) {
                if (setlocale(LC_COLLATE, $locale) === false) continue;
                $set[] = $locale;
                self::assertSame(self::DE_MODERN, array_column($this->glossary('de'), 'id'), $locale);
            }
        } finally {
            setlocale(LC_COLLATE, $before === false ? 'C' : $before);
        }
        if ($set === []) self::markTestSkipped('keine der Locales de_DE, en_US, fr_FR installiert');
    }

    /** Der Bericht entsteht ohne Abkündigungs-Hinweis von PHP (8.6: `strcoll()`). */
    public function testBuildingTheReportTriggersNoDeprecation(): void
    {
        $this->importPersona('eigenheim-modern');
        $seen = [];
        set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$seen): bool {
            $seen[] = basename($file) . ":$line $msg";
            return true;
        }, E_DEPRECATED | E_USER_DEPRECATED);
        try {
            foreach ($this->i18n->supported() as $lang) $this->glossary($lang);
        } finally {
            restore_error_handler();
        }
        self::assertSame([], array_values(array_unique($seen)));
    }
}
