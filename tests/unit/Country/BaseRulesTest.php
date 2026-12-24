<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\BaseRules;
use Energietracker\Country\Registry;
use Energietracker\Services\ContractService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1027) — Das Verhalten jedes Lands ohne eigenes Modul. Die Fristrechnung (§§ 187, 188 BGB) zog wörtlich
 * aus ContractService hierher; die Hashes unten hat der Ausgangsstand (ContractService vor dem Umzug, e1372eda) über
 * sechs Jahre Tage × Fristen gerechnet. Ändert sich eine einzige Zahl, wird der Test rot.
 */
#[CoversClass(BaseRules::class)]
final class BaseRulesTest extends TestCase
{
    /** sha1 der Ergebnisse am Ausgangsstand (Skript fristen-hash.php der Umsetzung P2a) */
    private const PINNED = [
        'lastNoticeDay' => '9f5c2930eb4c7850eb6be1f19b9dfb013550e625',
        'addNotice'     => '73a4224a434d04f4d4a0b976017c3d5d8db94aaf',
        'subNotice'     => 'e5d11b0e43b7f68765c700943e5d311b211cef5f',
    ];

    public function testTheNoticeArithmeticIsTheOneOfTheStartingPoint(): void
    {
        $b = Registry::base()->deadlines();
        $last = $a = $s = '';
        for ($d = new \DateTimeImmutable('2024-01-01'); $d <= new \DateTimeImmutable('2029-12-31'); $d = $d->modify('+1 day')) {
            $x = $d->format('Y-m-d');
            foreach ([0, 1, 2, 3, 6, 9, 12, 24] as $m) {
                $last .= $b->lastNoticeDay($x, $m) . ',';
                $a .= $b->addNotice($x, ['months' => $m, 'days' => null]) . ',';
                $s .= $b->subNotice($x, ['months' => $m, 'days' => null]) . ',';
            }
            foreach ([0, 14, 30, 42] as $n) {
                $a .= $b->addNotice($x, ['months' => null, 'days' => $n]) . ',';
                $s .= $b->subNotice($x, ['months' => null, 'days' => $n]) . ',';
            }
        }
        self::assertSame(self::PINNED, ['lastNoticeDay' => sha1($last), 'addNotice' => sha1($a), 'subNotice' => sha1($s)]);
    }

    public function testTheFacadeInContractServiceAndGermanyUseTheSameArithmetic(): void
    {
        foreach (['2028-02-29', '2029-09-30', '2028-05-15', '2026-03-31'] as $end) {
            foreach ([1, 6, 9] as $m) {
                $want = Registry::base()->lastNoticeDay($end, $m);
                self::assertSame($want, ContractService::lastNoticeDay($end, $m), "$end $m");
                self::assertSame($want, Registry::for('DE')->deadlines()->lastNoticeDay($end, $m), "DE $end $m");
            }
        }
        self::assertSame('2028-01-31', Registry::base()->lastNoticeDay('2028-02-29', 1), 'Ende am Monatsletzten');
        self::assertSame('2028-04-15', Registry::base()->lastNoticeDay('2028-05-15', 1));
    }

    public function testWithoutAModuleNothingIsRegulated(): void
    {
        $b = Registry::for('AT');
        self::assertNull($b->code());
        self::assertNull($b->deadlines()->billDeadlineDays('strom', '2026-12-31'));
        self::assertSame([], $b->charges()->co2PriceYears());
        self::assertSame([], $b->charges()->evFlatRateYears());
        self::assertSame([], $b->charges()->co2StromYears());
    }

    /** F1045 (P3a) ändert nur den Test der deutschen Regel (DeRulesTest); hier bleibt es tagesanteilig. */
    public function testTheBaseSplitsQuantitiesProRata(): void
    {
        $split = Registry::base()->quantitySplit();
        foreach (['gas', 'strom', 'fernwaerme', 'wasser'] as $u) {
            self::assertNull($split->billingDayWeights($u, ['id' => 'm1'], '2025-01-01', '2026-01-01', fn(string $d): ?float => 5.0), $u);
            self::assertNull($split->billingDayWeights($u, ['id' => 'm1'], '2025-01-01', '2026-01-01'), "$u ohne Wetter");
        }
    }
}
