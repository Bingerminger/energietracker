<?php
declare(strict_types=1);

namespace Energietracker\Tests\Docs;

use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRights;
use Energietracker\Services\DynamicTariffService;
use Energietracker\Services\FlexibilityService;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B4, #88, E56) — die Zusagen der Doku zur Karte „Lohnt sich ein dynamischer Tarif?“ (Lektion 31): Namen aus
 * den Katalogen, Zahlen aus Code und Länderkern (zwölf Monate, 90 %, Viertelstunden seit 01.10.2025, Obergrenze mME,
 * Einmalbetrag). Gerechnet wird in tests/unit/Services/DynamicTariffServiceTest.php, die Karte prüft
 * tests/dynamic-tariff.test.mjs.
 */
final class DynamicTariffDocsTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function catalog(string $lang, string $key): string
    {
        $node = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true);
        foreach (explode('.', $key) as $k) $node = is_array($node) ? ($node[$k] ?? null) : null;
        self::assertIsString($node, "$lang: $key");
        return $node;
    }

    private static function claim(string $rel, string $id): string
    {
        $md = (string)file_get_contents(self::root() . "/$rel");
        self::assertSame(1, preg_match('/<!-- doc-claim: ' . preg_quote($id, '/') . ' \(DynamicTariffDocsTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), "$rel: $id");
        return (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
    }

    public function testTheCardIsDescribedAsBuilt(): void
    {
        $qh = \DateTimeImmutable::createFromFormat('Y-m-d', (string)DeData::MARKET_PRICES[0]['value']['quarter_hour_from'])->format('d.m.Y');
        $mme = null;
        foreach (DeRights::METERING_CAPS[0]['cases'] as $c) if ($c['case'] === 'mme') $mme = (int)$c['cap_eur'];
        $oneOff = (int)DeData::METERING_ONE_OFF_EUR[0]['value'];
        self::assertSame(12, DynamicTariffService::MONTHS);
        $pct = (int)round(FlexibilityService::MIN_COVERAGE * 100) . ' %';
        foreach ([
            'de' => ['docs/verstehen/02-strom.md', '„', '“', 'letzten zwölf vollen Monate', "$mme €", "$oneOff €", 'Erfahren'],
            'en' => ['docs/en/verstehen/02-strom.md', '“', '”', 'last twelve full months', "€$mme", "€$oneOff", 'Experienced'],
        ] as $lang => [$rel, $open, $close, $months, $mmeText, $oneOffText, $level]) {
            $text = self::claim($rel, 'dynamic-tariff-card');
            self::assertStringContainsString($open . self::catalog($lang, 'tariff.dyn.title') . $close, $text, "$rel: Titel");
            self::assertStringContainsString($open . self::catalog($lang, 'tariff.dyn.add') . $close, $text, "$rel: Knopf");
            self::assertStringContainsString($open . self::catalog($lang, 'tariff.dynamic.toggle') . $close, $text, "$rel: Häkchen");
            self::assertStringContainsString($open . self::catalog($lang, 'tariff.dyn.load') . $close, $text, "$rel: Laden");
            self::assertStringContainsString($open . self::catalog($lang, 'tariff.dynamic.metering') . $close, $text, "$rel: Messsystem");
            self::assertStringContainsString($open . self::catalog($lang, 'tariff.dyn.perMonth') . $close, $text, "$rel: Tabelle");
            self::assertStringContainsString($open . self::catalog($lang, 'level.advanced') . $close, $text, "$rel: Stufe");
            self::assertStringContainsString($level, $text);
            self::assertStringContainsString($months, $text, "$rel: Zeitraum");
            self::assertStringContainsString($pct, $text, "$rel: Abdeckung");
            self::assertStringContainsString($qh, $text, "$rel: Viertelstunden seit");
            self::assertStringContainsString($mmeText, $text, "$rel: Obergrenze mME");
            self::assertStringContainsString($oneOffText, $text, "$rel: Einmalbetrag");
        }
        // E80 — die zwei Lastformen: Namen wie an der Karte, Zeitfenster und Gewicht wie im Code
        self::assertSame([17 * 60, 21 * 60, 2.0], [DynamicTariffService::EVENING_FROM_MINUTE, DynamicTariffService::EVENING_TO_MINUTE,
            DynamicTariffService::EVENING_WEIGHT]);
        foreach (['de' => ['docs/verstehen/02-strom.md', '„gleichmäßig“', '„abends doppelt“', 'von 17 bis 21 Uhr doppelt'],
                  'en' => ['docs/en/verstehen/02-strom.md', '“evenly”', '“double in the evening”', 'twice as much from 17:00 to 21:00']]
                 as $lang => [$rel, $flat, $evening, $window]) {
            $text = self::claim($rel, 'dynamic-tariff-card');
            foreach ([$flat, $evening, $window] as $s) self::assertStringContainsString($s, $text, "$rel: Lastformen");
            foreach ([$flat, $evening] as $s) self::assertStringContainsString($s, self::catalog($lang, 'tariff.dyn.shapes.text'), "$lang: ⓘ-Text");
            self::assertStringContainsString($window, self::catalog($lang, 'tariff.dyn.shapes.text'), "$lang: Zeitfenster im ⓘ-Text");
        }
        // Die Karte steht ab „Erfahren“ (advanced), das Häkchen auch
        $view = (string)file_get_contents(self::root() . '/public/js/views/tariff.js');
        self::assertStringContainsString('<section id="t-dyn" data-min-level="advanced"', $view);
    }

    /** v3.15.0 (#88, E86) — Monate ohne eigenen Preis: Die Doku zitiert die Texte der App, die Regel prüft MonthlyPriceContractTest. */
    public function testMonthsWithoutTheirOwnPriceQuoteTheApp(): void
    {
        foreach (['de' => ['docs/verstehen/02-strom.md', '„', '“', 'Mai 2025', 'desselben Monats aus dem jüngsten Jahr mit Preis'],
                  'en' => ['docs/en/verstehen/02-strom.md', '“', '”', 'May 2025', 'the same month in the latest year with a price']] as $lang => [$rel, $open, $close, $may, $rule]) {
            $text = self::claim($rel, 'monthly-prices');
            self::assertStringContainsString($open . str_replace('{month}', $may, self::catalog($lang, 'monthlyPrice.carried')) . $close, $text, $rel);
            foreach (['running', 'assumed'] as $k) {
                self::assertStringContainsString($open . str_replace('{month}', '…', self::catalog($lang, "monthlyPrice.$k")) . $close, $text, "$rel: $k");
            }
            self::assertStringContainsString($rule, $text, $rel);
        }
    }
}
