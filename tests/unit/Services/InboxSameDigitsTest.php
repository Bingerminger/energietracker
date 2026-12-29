<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Inbox\Evidence;
use Energietracker\Tests\Support\InboxReadCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#140) — Menge und Preis mit denselben Ziffern in einer Zeile („7.600 kWh x 7,60 ct/kWh“): Jeder Wert gehört zu
 * der Zahl, die wie er zu lesen ist. Bis 3.15.0 gewann die erste Zahl des Zitats, zu der irgendeine Lesart passte: Aus
 * 7,60 ct wurden 7.600 ct, und stand der Preis vorn, wurden aus 7.600 kWh 7,6 kWh.
 */
#[CoversClass(Evidence::class)]
final class InboxSameDigitsTest extends InboxReadCase
{
    /** @return array{0: array{0: mixed, 1: bool}, 1: array{0: mixed, 1: bool}} Menge und Preis, je mit „nicht eindeutig belegt“ */
    private static function values(string $quote, mixed $quantity, mixed $price): array
    {
        $r = Evidence::check('invoice', ['consumption' => self::f($quantity, $quote),
            'working_prices' => ['value' => [['from' => '01.01.2025', 'ct' => $price, 'quote' => $quote, 'page' => 1]]]], [$quote]);
        $it = $r['working_prices']['items'][0];
        return [[$r['consumption']['value'], in_array('value_not_in_quote', $r['consumption']['reasons'], true)],
                [$it['value']['ct'], in_array('value_not_in_quote', $it['reasons'], true)]];
    }

    public static function lines(): array
    {
        return ['Menge vorn' => ['Arbeitspreis ab 01.01.2025 7.600 kWh x 7,60 ct/kWh'], 'Preis vorn' => ['Arbeitspreis ab 01.01.2025 7,60 ct/kWh x 7.600 kWh']];
    }

    #[DataProvider('lines')]
    public function testEachValueTakesTheNumberThatReadsLikeIt(string $line): void
    {
        self::assertSame([[7600.0, false], [7.6, false]], self::values($line, '7.600', '7,60'), 'wie gedruckt');
        self::assertSame([[7600.0, false], [7.6, false]], self::values($line, 7600, '7,60'), 'Menge als ganze Zahl');
    }

    /** Eine JSON-Zahl 7.6 kann „7,60“ und „7.600“ sein: Beide Felder bleiben offen, keines wird still falsch. */
    #[DataProvider('lines')]
    public function testANumberWithoutTheNotationOfTheBillStaysOpen(string $line): void
    {
        [$quantity, $price] = self::values($line, 7.6, 7.6);
        self::assertSame([true, true], [$quantity[1], $price[1]], 'markiert: Wert nicht eindeutig');
        // eine Zahl in der Zeile: wie bisher, auch der Tausenderpunkt, den das Modell als Komma las
        self::assertSame([[7600.0, false], [7.6, false]], [self::values('Verbrauch ab 01.01.2025 7.600 kWh', 7.6, 7.6)[0],
            self::values('Arbeitspreis ab 01.01.2025 7,60 ct/kWh', 7.6, 7.6)[1]]);
    }

    public function testABasePriceBehindTheSameDigitsStaysTheBasePrice(): void
    {
        $q = 'Grundpreis bei 13.000 kWh 13,00 EUR/Monat';
        $r = Evidence::check('invoice', ['base_price' => self::f('13,00', $q), 'consumption' => self::f('13.000', $q)], [$q]);
        self::assertSame([13.0, 13000.0], [$r['base_price']['value'], $r['consumption']['value']]);
    }

    /**
     * Die ganze Strecke: 7.600 kWh × 7,60 ct = 577,60 €. Bis 3.15.0 standen 7.600 ct im Vertrag, „Rechnung prüfen“ kam auf
     * 577.600 €.
     */
    #[DataProvider('lines')]
    public function testTheContractAndTheBillCheckUseThePrintedPrice(string $line): void
    {
        $m = $this->meter('fernwaerme', ['2025-01-01' => 1000, '2026-01-01' => 8600]);
        [$text, $answer] = self::head('fernwaerme', '7.600', '577,60');
        $line .= ' inkl. 19 % MwSt 577,60 €';
        [$s, $id] = $this->read('ziffern', [...$text, $line], $answer + ['working_prices' => ['value' => [
            ['from' => '01.01.2025', 'ct' => '7,60', 'basis' => 'gross', 'vat_pct' => '19', 'part' => 'energy', 'quote' => $line, 'page' => 1]]]]);
        $this->applyChecked($s, $id);
        self::assertEquals([['from' => '2025-01-01', 'ct_per_kwh' => 7.6]], $this->contracts->list('fernwaerme', $m)[0]['working_prices']);
        $check = $this->bills->compare('fernwaerme', (string)$this->bills->list('fernwaerme', $m)[0]['id']);
        self::assertEqualsWithDelta(577.60, $check['ours']['total'], 0.005);
        self::assertSame('ok', $check['verdict']);
    }
}
