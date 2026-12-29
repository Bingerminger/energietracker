<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.10.0 (#49, Discussion #42) — „Aktueller Saldo“ der Saldo-Karte zählt nur, was bis zur letzten
 * Ablesung gemessen ist (`balance_measured`); die Schätzung bis heute bleibt `current_balance`.
 * Kachel „Abschläge … bis …“ und Karte enden am selben Tag.
 *
 * Erfundener Haushalt: Strom, genau 10 kWh am Tag seit 01.01.2025, Ablesung am Monatsersten bis
 * 01.10.2026 und am 07.10.2026; Vertrag ab 01.01.2026: 10 ct/kWh, Grundpreis 12 €/Monat, Abschlag
 * 100 €/Monat; heute 20.10.2026. Sonderzahlungen: zusätzliche Abschlagszahlung 50 € am 15.05.2026 (vor der
 * Ablesung), 30 € am 10.10.2026 (danach).
 * v3.15.0 (#114) — bis v3.14 eine Nachzahlung (50 €) und eine Rückzahlung (30 €). Der Vertrag beginnt mit seiner
 * Abrechnungsperiode; dort zählen wie im Abrechnungsjahr nur zusätzliche Abschlagszahlungen (E74). Die Fälle bleiben
 * dieselben: eine Zahlung vor der letzten Ablesung, eine danach.
 *
 * Handrechnung gemessen [01.01.2026, 07.10.2026): 279 Tage (273 bis Ende September + 6)
 *   Arbeitspreis  279 × 10 kWh × 0,10 €            = 279,00 €
 *   Grundpreis    9 × 12 € + 12 € × 6/31           = 110,32 €
 *   Abschläge     9 × 100 € + 100 € × 6/31         = 919,35 €
 *   Sonder        − 50 € (Abschlagszahlung)
 *   Saldo         279,00 + 110,32 − 919,35 − 50    = −580,03 € (Guthaben)
 * Bis heute (20.10.): 13 Tage geschätzt (Oktober-Rate 10 kWh/Tag) = 13,00 €, Grundpreis
 * 9 × 12 + 12 × 19/31 = 115,35 €, Abschläge 10 × 100 = 1.000 € (laufender Monat ganz),
 * Sonder − 50 − 30 → 279 + 13 + 115,35 − 1.000 − 80 = −672,65 €.
 */
#[CoversClass(ConsumptionService::class)]
final class BalanceMeasuredTest extends ServiceTestCase
{
    private const TODAY = '2026-10-20';
    private string $meterId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->meterId = $this->setMeterDevices('strom', [['id' => 'd_a', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        $at = fn(string $d): float => 10.0 * (int)round((strtotime($d . ' 12:00') - strtotime('2025-01-01 12:00')) / 86400);
        for ($t = strtotime('2025-01-01'); $t <= strtotime('2026-10-01'); $t = strtotime('+1 month', $t)) {
            $rows[] = ['date' => date('Y-m-d', $t), 'counter' => $at(date('Y-m-d', $t)), 'device_id' => 'd_a'];
        }
        $rows[] = ['date' => '2026-10-07', 'counter' => $at('2026-10-07'), 'device_id' => 'd_a'];
        $this->setReadings('strom', $this->meterId, $rows);
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Strom Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 100]],
            'special_payments' => [['date' => '2026-05-15', 'kind' => 'abschlagszahlung', 'amount_eur' => 50.0],
                                   ['date' => '2026-10-10', 'kind' => 'abschlagszahlung', 'amount_eur' => 30.0]]]);
    }

    private function card(): array
    {
        return $this->consumption->contractStatus('strom', $this->meters->get('strom', $this->meterId), self::TODAY)['contracts'][0];
    }

    public function testTheCurrentBalanceCountsOnlyWhatIsMeasured(): void
    {
        $m = $this->card()['balance_measured'];
        self::assertNotNull($m);
        self::assertSame('2026-01-01', $m['from']);
        self::assertSame('2026-10-07', $m['until'], 'endet an der letzten Ablesung');
        self::assertEqualsWithDelta(279.00, $m['energy_cost'], 0.005);
        self::assertEqualsWithDelta(110.32, $m['base'], 0.005);
        self::assertEqualsWithDelta(919.35, $m['advance'], 0.005);
        self::assertEqualsWithDelta(-50.0, $m['special_net'], 0.005, 'nur die Sonderzahlung vor der Ablesung');
        self::assertEqualsWithDelta(389.32, $m['cost'], 0.005);
        self::assertEqualsWithDelta(-580.03, $m['balance'], 0.005);
    }

    public function testTheEstimateToTodayStaysTheSecondLine(): void
    {
        $c = $this->card();
        self::assertSame('2026-10-07', $c['measured_until']);
        self::assertEqualsWithDelta(13.00, $c['estimated_cost_to_date'], 0.005);
        self::assertEqualsWithDelta(-672.65, $c['current_balance'], 0.005, 'Stand heute wie bisher (Schätzung, laufender Monat ganz)');
    }

    public function testTileAndCardEndOnTheSameDayAndAgree(): void
    {
        // Die Kachel summiert die Monatszeilen des Kalenderjahres (Kosten und Abschlag der gemessenen
        // Tage, public/js/views/utility.js); beginnt der Vertrag am 1. Januar, ist sie die Karte ohne Sonderzahlungen
        $monthly = $this->consumption->forMeter('strom', $this->meters->get('strom', $this->meterId));
        $tile = 0.0;
        foreach ($monthly as $row) {
            if ((int)$row['year'] !== 2026) continue;
            $tile += (float)($row['cost_measured'] ?? $row['cost']) - (float)($row['advance_measured_eur'] ?? $row['advance_eur']);
        }
        $m = $this->card()['balance_measured'];
        self::assertEqualsWithDelta(-530.03, $tile, 0.01, 'Handrechnung ohne Sonderzahlungen');
        self::assertEqualsWithDelta($m['balance'] - $m['special_net'], $tile, 0.01);
    }

    public function testBonusesCountInTheMonthsWithMeasuredDays(): void
    {
        // Gutschriften 50 € im März und 20 € am 20.10. (Oktober ist bis zum 07. gemessen, die Monatszeile trägt ihn),
        // 30 € im November (nach der Ablesung, noch nicht gemessen) → gemessen 70 €, wie die Kachel
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Strom Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.0]],
            'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 100]],
            'bonuses' => [['credit_date' => '2026-03-10', 'amount_eur' => 50.0, 'type' => 'sofort'], ['credit_date' => '2026-10-20', 'amount_eur' => 20.0, 'type' => 'sonstige'],
                          ['credit_date' => '2026-11-15', 'amount_eur' => 30.0, 'type' => 'neukunde']]]);
        $m = $this->card()['balance_measured'];
        self::assertEqualsWithDelta(70.0, $m['bonus'], 0.005);
        self::assertEqualsWithDelta(279.00 + 110.32 - 70.0 - 919.35, $m['balance'], 0.01);
        $tile = 0.0;
        foreach ($this->consumption->forMeter('strom', $this->meters->get('strom', $this->meterId)) as $row) {
            if ((int)$row['year'] === 2026) $tile += (float)($row['cost_measured'] ?? $row['cost']) - (float)($row['advance_measured_eur'] ?? $row['advance_eur']);
        }
        self::assertEqualsWithDelta($m['balance'], $tile, 0.01, 'Kachel und Karte gleich');
    }

    public function testTheElectricityBalanceTileCountsTheMeasuredDays(): void
    {
        // Skeptiker N5 — Oktober ist bis zum 07. gemessen: 6 × 10 kWh × 0,10 € + 12 € × 6/31 = 6,00 + 2,32 = 8,32 €
        // (bis dahin ein voller Monat Grundpreis: 18,00 €), wie die Kachel „Kosten“ (cost_measured)
        $s = new \Energietracker\Services\StromSaldoService($this->consumption);
        $oct = array_values(array_filter($s->compute()['monthly'], fn($r) => $r['ym'] === '2026-10'))[0];
        self::assertEqualsWithDelta(8.32, $oct['bezug_cost'], 0.005);
    }

    /** Lektion 99 — das Rechenbeispiel der Grundlagen (DE und EN) rechnet die App nach. */
    public function testTheDocsExampleIsWhatTheAppComputes(): void
    {
        $m = $this->card()['balance_measured'];
        $want = ['de' => [number_format($m['energy_cost'], 2, ',', '.') . ' €', number_format($m['base'], 2, ',', '.') . ' €',
                          number_format($m['advance'], 2, ',', '.') . ' €', '−' . number_format(-($m['balance'] - $m['special_net']), 2, ',', '.') . ' €'],
                 'en' => ['€' . number_format($m['energy_cost'], 2), '€' . number_format($m['base'], 2),
                          '€' . number_format($m['advance'], 2), '−€' . number_format(-($m['balance'] - $m['special_net']), 2)]];
        foreach (['de' => 'docs/verstehen/00-overview.md', 'en' => 'docs/en/verstehen/00-overview.md'] as $lang => $file) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);
            $pos = strpos($text, '<!-- doc-claim: balance-measured-example');
            self::assertNotFalse($pos, "$file: Beispiel fehlt");
            $block = substr($text, $pos, (int)strpos($text, "```\n", (int)strpos($text, '```text', $pos) + 7) - $pos);
            foreach ($want[$lang] as $v) self::assertStringContainsString($v, $block, "$file: $v");
        }
    }

    public function testWithoutAReadingInThePeriodThereIsNoMeasuredBalance(): void
    {
        // Vertrag beginnt nach der letzten Ablesung: nichts gemessen, die Karte zeigt die Schätzung wie bisher
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => $this->meterId, 'provider' => 'Strom Musterstadt', 'start' => '2026-10-10',
            'working_prices' => [['from' => '2026-10-10', 'ct_per_kwh' => 10.0]], 'advance_payments' => [['from' => '2026-10-10', 'amount_eur' => 100]]]);
        self::assertNull($this->card()['balance_measured']);
    }

    public function testAReadingTodayLeavesNothingToEstimate(): void
    {
        $readings = $this->store->read('strom/readings.json', []);
        $readings[] = ['id' => 'r_today', 'meter_id' => $this->meterId, 'device_id' => 'd_a', 'date' => self::TODAY, 'counter' => 10.0 * 657,
            'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        $this->store->write('strom/readings.json', $readings);
        $c = $this->card();
        self::assertSame(self::TODAY, $c['balance_measured']['until']);
        self::assertEqualsWithDelta(0.0, $c['estimated_cost_to_date'], 0.005);
        // gemessen bis heute: 292 Tage, Abschlag Oktober 19/31 (die Karte bis heute zählt ihn ganz),
        // jetzt auch die Abschlagszahlung vom 10.10. (− 50 − 30)
        self::assertEqualsWithDelta(292.0 + 108.0 + 12.0 * 19 / 31 - 900.0 - 100.0 * 19 / 31 - 80.0, $c['balance_measured']['balance'], 0.01);
        self::assertEqualsWithDelta(-633.94, $c['balance_measured']['balance'], 0.005);
    }

    // ── v3.15.1 — ein Vertrag, der mitten im Monat endet oder beginnt ──
    //
    // Die Monatszeile trägt je Vertrag nur die Kosten seiner Tage. Reicht das Gemessene nicht so weit wie die Zeilen (letzter Stand
    // geschätzt) oder ist der Zähler eine Gruppe (HT/NT), teilte die Karte diesen Anteil noch einmal nach den Tagen des ganzen
    // Monats. Bis v3.15.0 fehlten so Kosten, die „Rechnung prüfen“ mitzählt.
    //
    // Erfundenes Haus, 10 kWh am Tag (Gruppe: HT 10, NT 5), 30 ct, Vertragswechsel am 16.06.2025. Von Hand:
    //   Vertrag A 01.01. bis 15.06.: 166 Tage × 10 × 0,30 = 498,00 €, in der Gruppe × 15 = 747,00 €.

    private const CHANGE_DAYS = ['2025-01-01' => 0, '2025-06-01' => 151, '2025-07-01' => 181, '2025-08-01' => 212];

    /**
     * @param array<string,float> $perDay Zählername → kWh am Tag
     * @param array<string,int> $days Ablesetag → Tage seit dem 01.01.2025
     * @param list<string> $estimated geschätzte Stände
     * @return array<string,mixed> Zähler oder Gruppe
     */
    private function changeHouse(array $perDay, array $days = self::CHANGE_DAYS, array $estimated = []): array
    {
        foreach (['meters', 'readings', 'contracts', 'meter_groups'] as $pot) $this->store->write("strom/$pot.json", []);
        $group = count($perDay) > 1 ? (string)$this->meters->createGroup('strom', ['name' => 'HT/NT'])['id'] : null;
        $all = []; $id = '';
        foreach ($perDay as $name => $kwh) {
            $m = $this->meters->create('strom', ['name' => $name, 'installed_on' => '2025-01-01']);
            $id = (string)$m['id'];
            if ($group !== null) $this->meters->update('strom', $id, ['meter_group_id' => $group]);
            foreach ($days as $d => $n) {
                $all[] = ['id' => "r_{$id}_$d", 'meter_id' => $id, 'device_id' => $m['devices'][0]['id'], 'date' => $d, 'counter' => $n * $kwh,
                          'price_cents' => null, 'note' => '', 'is_estimated' => in_array($d, $estimated, true), 'is_future' => false];
            }
        }
        $this->store->write('strom/readings.json', $all);
        return $group !== null ? $this->meters->groupTarget('strom', $group) : $this->meters->get('strom', $id);
    }

    /** Verträge A bis 15.06. und B ab 16.06. (ohne B endet der Zähler ohne Nachfolger). */
    private function changeContracts(array $target, bool $successor = true): void
    {
        $of = !empty($target['is_group']) ? ['meter_group_id' => $target['id']] : ['meter_id' => $target['id']];
        $this->contracts->create('strom', $of + ['provider' => 'A', 'start' => '2025-01-01', 'end' => '2025-06-15', 'auto_renews' => false,
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]]]);
        if ($successor) $this->contracts->create('strom', $of + ['provider' => 'B', 'start' => '2025-06-16', 'working_prices' => [['from' => '2025-06-16', 'ct_per_kwh' => 30.0]]]);
    }

    /** @return array<string,array{0:string,1:string,2:float,3:float}> Versorger → [von, bis, Arbeitskosten der Karte, dieselben in „Rechnung prüfen“] */
    private function cards(array $target): array
    {
        $out = [];
        foreach ($this->consumption->contractStatus('strom', $target, '2025-08-10')['contracts'] as $c) {
            $b = $c['balance_measured'];
            $out[(string)$c['provider']] = [$b['from'], $b['until'], (float)$b['energy_cost'],
                (float)$this->consumption->billBreakdown('strom', $target, $b['from'], $b['until'])['totals']['energy_cost']];
        }
        return $out;
    }

    /** Mit echtem letztem Stand stimmte es schon; mit geschätztem zählten vom Juni 15 × 15 ÷ 30 statt 15 Tage (475,50 €). */
    public function testTheEndedContractWithAnEstimatedLastReading(): void
    {
        $m = $this->changeHouse(['Haus' => 10.0]);
        $this->changeContracts($m);
        self::assertSame(['2025-01-01', '2025-06-16', 498.0, 498.0], $this->cards($m)['A']);
        $m = $this->changeHouse(['Haus' => 10.0], self::CHANGE_DAYS, ['2025-08-01']);
        $this->changeContracts($m);
        self::assertSame(['A' => ['2025-01-01', '2025-06-16', 498.0, 498.0], 'B' => ['2025-06-16', '2025-07-01', 45.0, 45.0]], $this->cards($m));
    }

    /** Eine Gruppe rechnet immer je Mitglied bis zum letzten gemeinsamen Stand, auch mit echten Ständen (bis v3.15.0 713,25 €). */
    public function testTheEndedGroupContract(): void
    {
        $g = $this->changeHouse(['HT' => 10.0, 'NT' => 5.0]);
        $this->changeContracts($g);
        self::assertSame(['A' => ['2025-01-01', '2025-06-16', 747.0, 747.0], 'B' => ['2025-06-16', '2025-08-01', 207.0, 207.0]], $this->cards($g));
    }

    /** Ohne Nachfolger trägt die Zeile die Vertragstage selbst (`contract_from`, `contract_until`): dieselbe Rechnung. */
    public function testAContractEndingWithoutSuccessor(): void
    {
        $g = $this->changeHouse(['HT' => 10.0, 'NT' => 5.0]);
        $this->changeContracts($g, false);
        self::assertSame(['A' => ['2025-01-01', '2025-06-16', 747.0, 747.0]], $this->cards($g));
    }

    /** Endet das Gemessene im selben Monat (20.06.), zählen von B die vier Tage 16. bis 19.: 4 × 10 × 0,30 = 12,00 € (bis v3.15.0 28,50 €). */
    public function testTheNewContractUntilTheLastRealReadingOfTheSameMonth(): void
    {
        $m = $this->changeHouse(['Haus' => 10.0], ['2025-01-01' => 0, '2025-06-01' => 151, '2025-06-20' => 170, '2025-07-01' => 181], ['2025-07-01']);
        $this->changeContracts($m);
        self::assertSame(['A' => ['2025-01-01', '2025-06-16', 498.0, 498.0], 'B' => ['2025-06-16', '2025-06-20', 12.0, 12.0]], $this->cards($m));
    }

    /** Wechsel zum Monatsersten: kein geteilter Monat, wie bisher. 151 Tage × 15 × 0,30 = 679,50 €, danach 61 Tage = 274,50 €. */
    public function testAChangeOnTheFirstOfAMonth(): void
    {
        $g = $this->changeHouse(['HT' => 10.0, 'NT' => 5.0]);
        foreach ([['A', '2025-01-01', '2025-05-31'], ['B', '2025-06-01', null]] as [$p, $from, $to]) {
            $this->contracts->create('strom', ['meter_group_id' => $g['id'], 'provider' => $p, 'start' => $from, 'end' => $to, 'auto_renews' => false,
                'working_prices' => [['from' => $from, 'ct_per_kwh' => 30.0]]]);
        }
        self::assertSame(['A' => ['2025-01-01', '2025-06-01', 679.5, 679.5], 'B' => ['2025-06-01', '2025-08-01', 274.5, 274.5]], $this->cards($g));
    }
}
