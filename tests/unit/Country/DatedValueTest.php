<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\DatedValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/** v3.15.0 (N1027) — Werte mit Gültigkeit: die Zeile am Tag, Grenzen einschließlich, Prüfung der Liste. */
#[CoversClass(DatedValue::class)]
final class DatedValueTest extends TestCase
{
    private const CHANGE = [
        ['valid_from' => null, 'valid_to' => '2026-12-31', 'utilities' => ['strom', 'gas'], 'value' => 42, 'source' => 'a'],
        ['valid_from' => '2027-01-01', 'valid_to' => null, 'utilities' => ['strom', 'gas'], 'value' => 21, 'source' => 'a'],
    ];

    public function testTheRowOfTheDayWithInclusiveBorders(): void
    {
        self::assertSame(42, DatedValue::at(self::CHANGE, '2000-01-01', 'strom'));
        self::assertSame(42, DatedValue::at(self::CHANGE, '2026-12-31', 'strom'), 'valid_to gilt noch');
        self::assertSame(21, DatedValue::at(self::CHANGE, '2027-01-01', 'gas'), 'valid_from gilt schon');
        self::assertNull(DatedValue::at(self::CHANGE, '2027-01-01', 'wasser'), 'nicht für diese Art');
        self::assertSame(42, DatedValue::at(self::CHANGE, '2026-06-01'), 'ohne Art: die Zeile des Tags');
        self::assertNull(DatedValue::at([['valid_from' => '2025-02-25', 'valid_to' => null, 'value' => true, 'source' => 'a']], '2025-02-24'));
        self::assertTrue(DatedValue::at([['valid_from' => '2025-02-25', 'valid_to' => null, 'value' => true, 'source' => 'a']], '2025-02-25'));
    }

    public function testProblemsOfAList(): void
    {
        $known = fn(string $k): bool => $k === 'a';
        self::assertSame([], DatedValue::problems(self::CHANGE, $known));
        self::assertSame(['keine Zeilen'], DatedValue::problems([], $known));
        $overlap = self::CHANGE;
        $overlap[1]['valid_from'] = '2026-12-31';
        self::assertSame(['strom: Zeilen überlappen', 'gas: Zeilen überlappen'], DatedValue::problems($overlap, $known));
        $gap = self::CHANGE;
        $gap[1]['valid_from'] = '2027-01-02';
        self::assertSame(['strom: Lücke zwischen 2026-12-31 und 2027-01-02', 'gas: Lücke zwischen 2026-12-31 und 2027-01-02'],
            DatedValue::problems($gap, $known));
        $open = self::CHANGE;
        $open[0]['valid_to'] = null;
        self::assertSame(['strom: Zeilen überlappen', 'gas: Zeilen überlappen'], DatedValue::problems($open, $known), 'zwei offene Zeilen');
        self::assertSame(['Zeile 0: Quelle unbekannt'], DatedValue::problems([['valid_from' => null, 'valid_to' => null, 'value' => 1, 'source' => 'b']], $known));
        self::assertSame(['Zeile 0: valid_to kein Datum'], DatedValue::problems([['valid_from' => null, 'valid_to' => '31.12.2026', 'value' => 1, 'source' => 'a']], $known));
        self::assertSame(['Zeile 0: valid_from nach valid_to'],
            DatedValue::problems([['valid_from' => '2027-01-01', 'valid_to' => '2026-01-01', 'value' => 1, 'source' => 'a']], $known));
        self::assertSame(['Zeile 0: source fehlt', 'Zeile 0: Quelle unbekannt'], DatedValue::problems([['valid_from' => null, 'valid_to' => null, 'value' => 1]], $known));
    }
}
