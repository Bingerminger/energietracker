<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\DeliveryConsumptionService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Tor) — Was die Doku über „Bestand an einem früheren Tag“ und das Warten eines Tanks sagt, hält dieser Test gegen
 * Code und Katalog, je DE und EN: API-Referenz (`household/setup`, Abschnitt `doc-claim: tank-earlier`: Feld, Prüfungen mit
 * ihren Schlüsseln, die der Server wirft und die der Katalog kennt, Rechenbeispiel), Erste Schritte (Absatz „Heizöl und
 * Pellets“), Tutorial U1 (Schritte 2 und 5), Einrichtung und „Heizöl verstehen“. Die 14 Tage sind
 * DeliveryConsumptionService::MIN_CALIBRATION_DAYS; der Name des Felds kommt aus dem Katalog.
 */
#[CoversNothing]
final class TankEarlierDocsTest extends TestCase
{
    /** @return array<string, array{0:string, 1:string}> Sprache → [Sprache, Doku-Präfix] */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs'], 'en' => ['en', 'docs/en']];
    }

    private const ERRORS = ['errors.household.earlierIncomplete', 'errors.household.earlierNotBeforeToday', 'errors.household.earlierAboveCapacity'];
    private const PARAGRAPH = ['de' => '**Heizöl und Pellets:**', 'en' => '**Heating oil and pellets:**'];
    private const TODAY_READING = ['de' => 'Peilstand von heute', 'en' => 'today’s tank reading'];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function value(string $lang, string $key): string
    {
        $n = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach (explode('.', $key) as $k) $n = is_array($n) ? ($n[$k] ?? null) : null;
        self::assertIsString($n, "$lang: $key im Katalog");
        return $n;
    }

    private static function flat(string $s): string
    {
        return (string)preg_replace('/\s+/u', ' ', $s);
    }

    private static function doc(string $rel): string
    {
        return self::flat((string)file_get_contents(self::root() . "/$rel"));
    }

    /** Name des Felds aus dem Katalog, ohne Einheit („Bestand an einem früheren Tag“) */
    private static function fieldName(string $lang): string
    {
        return trim((string)preg_replace('/\s*\(\{unit\}\)\s*$/u', '', self::value($lang, 'setup.tank.earlierStock')));
    }

    private static function minDays(): int
    {
        return (int)(new \ReflectionClassConstant(DeliveryConsumptionService::class, 'MIN_CALIBRATION_DAYS'))->getValue();
    }

    #[DataProvider('langs')]
    public function testTheApiReferenceNamesTheFieldTheChecksAndTheExample(string $lang, string $prefix): void
    {
        $d = self::doc("$prefix/referenz/api.md");
        self::assertSame(1, preg_match('/<!-- doc-claim: tank-earlier -->(.*?)<!-- \/doc-claim -->/su', $d, $m), "$lang: Abschnitt tank-earlier");
        $claim = $m[1];
        self::assertStringContainsString('`tanks.<', $claim);
        self::assertStringContainsString('.earlier {date, stock}`', $claim);
        foreach (['`devices[0].installed_on`', '`initial_stock`', '`tank_levels`', '2000 + 500 − 1500 = 1000 L', '`detail.earlier`'] as $s) {
            self::assertStringContainsString($s, $claim, "$lang: $s");
        }
        $php = (string)file_get_contents(self::root() . '/src/Services/HouseholdService.php');
        foreach (self::ERRORS as $key) {
            self::assertMatchesRegularExpression('/`422` `' . preg_quote($key, '/') . '`/u', $claim, "$lang: $key mit 422");
            self::assertStringContainsString("'$key'", $php, "$key wirft der Server");
            foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $l) self::assertStringContainsString('{label}', self::value($l, $key), "$l: $key nennt die Art");
        }
        foreach (['earlierDate', 'earlierStock', 'earlier_not_before', 'earlier_above'] as $field) {
            self::assertStringContainsString("`$field`", $claim);
            self::assertStringContainsString("'$field'", $php, "Feld $field kommt vom Server");
        }
        // das Rechenbeispiel ist die Handrechnung, kein Wert aus der App
        self::assertSame(1000, 2000 + 500 - 1500);
    }

    #[DataProvider('langs')]
    public function testGettingStartedSaysWhenATankWaitsAndHowToGetConsumptionAtOnce(string $lang, string $prefix): void
    {
        $raw = (string)file_get_contents(self::root() . "/$prefix/einstieg/erste-schritte.md");
        $at = mb_strpos($raw, self::PARAGRAPH[$lang]);
        self::assertNotFalse($at, "$lang: Absatz „Heizöl und Pellets“");
        $p = self::flat(mb_substr($raw, $at, (mb_strpos($raw, "\n\n", $at) ?: mb_strlen($raw)) - $at));
        $days = (string)self::minDays();
        self::assertSame('14', $days);
        foreach ([self::fieldName($lang), self::value($lang, 'onboarding.status.waiting'), self::value($lang, 'meters.modal.titleNew'),
            self::TODAY_READING[$lang], "$days " . ($lang === 'de' ? 'Tage' : 'days')] as $s) {
            self::assertStringContainsString($s, $p, "$lang: „{$s}“");
        }
        self::assertStringNotContainsString($lang === 'de' ? 'warten nicht' : 'do not wait', $p, "$lang: alte Aussage");
    }

    #[DataProvider('langs')]
    public function testTutorialSetupAndUnderstandingNameTheField(string $lang, string $prefix): void
    {
        $name = self::fieldName($lang);
        $tutorial = self::doc("$prefix/einstieg/tutorial-haus-einrichten.md");
        self::assertGreaterThanOrEqual(2, substr_count($tutorial, $name), "$lang: Tutorial U1 nennt das Feld in Schritt 2 und 5");
        // v3.14.0 — geschärft: das Feld mit seinem Namen (fett, in Anführungszeichen) im Assistenten (Abschnitt 2) und in
        // „Tank und erste Lieferung“ (Abschnitt 5); bis hier zählte auch „den Bestand an einem früheren Tag“ im Fließtext mit
        [$o, $c] = $lang === 'de' ? ['„', '“'] : ['“', '”'];
        $field = '**' . $o . $name . $c . '**';
        $sections = preg_split('/ (?=### \d+\. )/u', $tutorial) ?: [];
        $in = fn(string $n): string => (string)(array_values(array_filter($sections, fn(string $s): bool => str_starts_with($s, "### $n. ")))[0] ?? '');
        self::assertStringContainsString($field, $in('2'), "$lang: Tutorial U1, Abschnitt 2 nennt das Feld $field");
        self::assertStringContainsString($field, $in('5'), "$lang: Tutorial U1, Abschnitt 5 nennt das Feld $field");
        self::assertStringContainsString(self::minDays() . ($lang === 'de' ? ' Tage nach dem Start' : ' days after the start'), $tutorial);
        self::assertStringContainsString(self::value($lang, 'onboarding.status.waiting'), $tutorial);
        self::assertStringContainsString($name, self::doc("$prefix/einstieg/einrichtung.md"), "$lang: Einrichtung");
        $oil = self::doc("$prefix/verstehen/05-heizoel.md");
        foreach ([$name, self::TODAY_READING[$lang], '2000 + 500 − 1500 = **1000 L**'] as $s) self::assertStringContainsString($s, $oil, "$lang: Heizöl verstehen: $s");
    }

    public function testTheItemTextsSayWhatCountsAndWhenTheTankWaits(): void
    {
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $w = self::value($lang, 'onboarding.item.delivery.textWaiting');
            self::assertStringContainsString('{date}', $w, "$lang: der Tag");
            self::assertStringContainsString('{date}, ' . self::minDays() . ' ', $w, "$lang: die Tage wie MIN_CALIBRATION_DAYS");
            self::assertStringContainsString('**', self::value($lang, 'onboarding.item.delivery.textDelivery'), "$lang: die Bedingung fett");
        }
        self::assertStringContainsString('nach dem Start des Tanks', self::value('de', 'onboarding.item.delivery.textDelivery'));
        self::assertStringContainsString('after the tank’s start', self::value('en', 'onboarding.item.delivery.textDelivery'));
        $js = (string)file_get_contents(self::root() . '/public/js/lib/onboarding-steps.js');
        self::assertStringContainsString('export const TANK_RATE_DAYS = ' . self::minDays() . ';', $js, 'die Liste rechnet mit denselben Tagen');
    }
}
