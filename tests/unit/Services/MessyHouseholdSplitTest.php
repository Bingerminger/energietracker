<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingSplit;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1045) — Die Mengenaufteilung am unordentlichen Testhaushalt (tests/fixtures/messy-household/: Lücken, eine
 * geschätzte Ablesung, ein Zählertausch mitten im Monat), geprüft mit einem Orakel, das nichts von der App benutzt: Es
 * rechnet die modifizierte Gradtagzahl aus der Temperaturreihe der Datei (Gt = 20 − T unter 15 °C, sonst 0, + 2 je Tag;
 * ein fehlender Tag bekommt das Mittel der bekannten des Abstands) und teilt die Menge jedes Ableseabstands danach. Die
 * App liefert nur die Menge des ganzen Abstands (ungeteilt) und die Grenzen ihrer Ablesungen.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(BillingSplit::class)]
final class MessyHouseholdSplitTest extends ServiceTestCase
{
    private const DIR = __DIR__ . '/../../fixtures/messy-household/';

    private array $h = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->h = json_decode((string)file_get_contents(self::DIR . 'household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $this->h['settings']);
        $this->store->write('temperatures.json', $this->h['temperatures']);
        foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        foreach ($this->h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
    }

    /** Orakel: Gt,m je Tag in [$s, $e) aus der Temperaturreihe der Datei */
    private function gtm(string $s, string $e): array
    {
        $w = []; $known = [];
        for ($d = new \DateTimeImmutable("$s 12:00"); ($day = $d->format('Y-m-d')) < $e; $d = $d->modify('+1 day')) {
            $t = $this->h['temperatures'][$day]['avg'] ?? null;
            if ($t === null) { $w[$day] = null; continue; }
            $t = (float)$t;
            $w[$day] = ($t < 15.0 ? 20.0 - $t : 0.0) + 2.0;
            $known[] = $w[$day];
        }
        $fill = array_sum($known) / max(1, count($known));
        return array_map(fn($x) => $x ?? $fill, $w);
    }

    public function testEveryRowOfAYearIsTheOracleShareOfItsInterval(): void
    {
        $meter = $this->meters->list('gas')[0];
        $all = array_column($this->h['utilities']['gas']['readings'], 'date');
        $dates = array_keys($this->consumption->readingKindsOn('gas', $meter, $all));   // die Ablesungen, die die App nimmt
        sort($dates);
        $rows = $this->consumption->billBreakdown('gas', $meter, '2024-01-01', '2025-01-01')['rows'];
        $checked = 0;
        foreach ($rows as $r) {
            if (($r['split'] ?? null) !== 'degree_days') continue;
            $s = max(array_filter($dates, fn($d) => $d <= $r['from']));
            $e = min(array_filter($dates, fn($d) => $d >= $r['to']));
            $q = (float)$this->consumption->billBreakdown('gas', $meter, $s, $e)['totals']['m3'];   // ganzer Abstand, ungeteilt
            $w = $this->gtm($s, $e);
            $part = array_sum(array_filter($w, fn($d) => $d >= $r['from'] && $d < $r['to'], ARRAY_FILTER_USE_KEY));
            self::assertEqualsWithDelta($q * $part / array_sum($w), (float)$r['m3'], 0.11, "{$r['from']}–{$r['to']} in {$s}–{$e}");
            $checked++;
        }
        self::assertGreaterThanOrEqual(2, $checked, 'der Haushalt hat Abstände über die Jahresgrenzen');
    }

    public function testTheMonthRowsBillWhatTheRowsOfTheYearBill(): void
    {
        $meter = $this->meters->list('gas')[0];
        $year = $this->consumption->billBreakdown('gas', $meter, '2024-01-01', '2025-01-01')['totals']['kwh'];
        $sum = 0.0; $n = 0;
        foreach ($this->consumption->forMeter('gas', $meter) as $m) {
            if (!str_starts_with((string)$m['ym'], '2024-')) continue;
            $sum += (float)($m['billed_kwh'] ?? $m['kwh']);
            $n++;
        }
        self::assertSame(12, $n);
        self::assertEqualsWithDelta($year, $sum, 0.05 * 13, 'zwölf gerundete Monate gegen die Zeilen des Jahres');
        self::assertEqualsWithDelta($year, $this->consumption->amountBetween('gas', $meter, '2024-01-01', '2025-01-01')['kwh'], 0.06);
    }
}
