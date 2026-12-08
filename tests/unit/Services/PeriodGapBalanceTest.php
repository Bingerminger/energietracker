<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket N, K1-F2) — Lücken zwischen zwei Zeiträumen eines Zählers mit Verbrauch je Zeitraum schätzt die Saldo-Karte
 * wie die Zeit nach dem letzten Zeitraum: Tagesrate des Modells, gezählt als geschätzt (`estimated_cost_to_date`), und so in
 * Saldo, erwartetem Saldo, Saldo-Verlauf und Breite der Schätzung (ConsumptionService::periodHoles, balanceProjection). Bis
 * dahin zählte eine Lücke weder als gemessen noch als geschätzt; Grundpreis und Abschläge ihrer Tage zählten aber mit.
 * Keine Lücke: ein Zeitraum bis D und der nächste ab D + 1 (`to` ist inklusive), überlappende Zeiträume. Der gemessene Saldo
 * (`balance_measured`) bleibt nur Gemessenes, die Monatszeilen bleiben, wie sie sind (Frage N-F2).
 *
 * Alle Daten erfunden, alle Tage fest, kein Wetter: Die Schätzung nimmt je Kalendermonat die gemessene Tagesrate, für einen nie
 * gemessenen Monat das Mittel der Monate; der Faktor der jüngsten Monate ist 1. Fernwärme, Abrechnung zum 01.01., 10 ct/kWh,
 * kein Grundpreis, Abschlag 30 € im Monat, Vertrag ab 01.01.2026.
 * Zeiträume als ganze Monate 2026 mit ungleichen Tagesraten 20, 20, 15, **April fehlt**, 10, 5, 5, 5, 8, 11 kWh am Tag
 * (620, 560, 465, –, 310, 150, 155, 155, 240, 341 kWh). Mittel der neun Monate: 99 ÷ 9 = 11 kWh am Tag.
 *
 * **Heute 20.11.2026:**
 *   gemessen    2.996 kWh × 0,10 €                                   = 299,60 €
 *   Lücke       April: 30 Tage × 11 kWh × 0,10 €                     =  33,00 €  (neu)
 *   geschätzt   01.11. bis 19.11.: 19 × 11 kWh × 0,10 €              =  20,90 €
 *   Kosten bis heute                                                 = 353,50 €  (bis dahin 320,50 €)
 *   Abschläge   Januar bis November 11 × 30 €                        = 330,00 €
 *   Saldo heute                                                      =  23,50 €  (bis dahin −9,50 €)
 *   Rest        20.11. bis 31.12.: 42 × 1,10 € = 46,20 €, Abschlag Dezember 30 €
 *   erwartet    23,50 + 46,20 − 30,00                                =  39,70 €  (bis dahin 6,70 €)
 *   gemessener Saldo bis 01.11.: 299,60 − 10 × 30 = −0,40 € (unverändert)
 * **Am 31.05.2026** (Mai bekannt, Oktober noch nicht): Mittel von 20, 20, 15, 10 = 16,25 kWh; Lücke 30 × 1,625 € = 48,75 €;
 *   Saldo 195,50 + 48,75 − 150,00 = 94,25 € (bis dahin 45,50 €).
 * **Am 20.04.2026** gibt es noch keine Lücke: Die Tage ab 01.04. schätzt die Karte wie bisher (19 × 18,33 × 0,10 = 34,83 €).
 * **Vertrag bis 30.09.2026** (beendet, Paket N a): gemessen 2.655 kWh = 265,50 €, Lücke 33,00 €, Abschläge 270,00 €,
 *   Saldo 28,50 €.
 * Andere Schätzregeln gäben andere Zahlen: die Rate des Monats davor (März, 15 kWh) 45,00 €, des Monats danach (Mai, 10 kWh)
 * 30,00 €, das Mittel der beiden Nachbarmonate (12,5 kWh) 37,50 €.
 */
#[CoversClass(ConsumptionService::class)]
final class PeriodGapBalanceTest extends ServiceTestCase
{
    private const GAP = [620, 560, 465, null, 310, 150, 155, 155, 240, 341];

    /** Verbrauchsart der Helfer (das Band rechnet mit Strom: Fernwärme ohne Wetter ist „zu wenig gemessen“, ohne Band). */
    private string $u = 'fernwaerme';

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['active_utilities' => ['fernwaerme'], 'billing_cycle_anchor_fernwaerme' => '01-01', 'weather_auto_fill' => false]);
    }

    /** Zähler mit Zeiträumen [von, bis, Wert] direkt im Topf. */
    private function periods(array $spans): array
    {
        $m = $this->meters->create($this->u, ['name' => 'Laut Portal', 'capture' => 'period', 'installed_on' => '2025-01-01']);
        $rows = [];
        foreach ($spans as $i => [$from, $to, $v]) {
            $rows[] = ['id' => sprintf('p_n_%03d', $i + 1), 'meter_id' => $m['id'], 'from' => $from, 'to' => $to, 'value' => (float)$v,
                'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write("{$this->u}/periods.json", $rows);
        return $this->meters->get($this->u, (string)$m['id']);
    }

    /** Ganze Monate eines Jahres (null: der Monat fehlt). */
    private static function months(array $values, int $year = 2026): array
    {
        $out = [];
        foreach ($values as $i => $v) {
            if ($v === null) continue;
            $first = sprintf('%04d-%02d-01', $year, $i + 1);
            $out[] = [$first, date('Y-m-t', (int)strtotime($first)), $v];
        }
        return $out;
    }

    private function contract(array $meter, ?string $end = null, string $start = '2026-01-01'): void
    {
        $this->contracts->create($this->u, ['meter_id' => $meter['id'], 'provider' => 'Werk Musterstadt', 'start' => $start, 'end' => $end,
            'auto_renews' => $end === null, 'working_prices' => [['from' => $start, 'ct_per_kwh' => 10.0]],
            'advance_payments' => [['from' => $start, 'amount_eur' => 30.0]]]);
    }

    private function card(array $meter, string $today): array
    {
        return $this->consumption->contractStatus($this->u, $meter, $today)['contracts'][0];
    }

    public function testAGapBetweenPeriodsIsEstimatedLikeTheTimeAfterTheLastPeriod(): void
    {
        $p = $this->periods(self::months(self::GAP));
        $this->contract($p);
        $c = $this->card($p, '2026-11-20');
        self::assertSame(['2026-11-01', 2996.0, 299.6], [$c['measured_until'], $c['actual_kwh'], $c['actual_cost']]);
        // die Lücke zählt auch in der unkalibrierten Schätzung (Spanne, Faktor): ohne Wetter bleibt der Faktor 1
        self::assertSame(1.0, $c['projection_factor']);
        self::assertSame([53.9, 353.5, 330.0, 23.5, 46.2, 39.7, 'surcharge'], [$c['estimated_cost_to_date'], $c['cost_to_date'], $c['advance_paid'],
            $c['current_balance'], $c['estimated_cost_remaining'], $c['projected_end_balance'], $c['verdict']], 'Handrechnung');
        // gemessen bleibt nur Gemessenes
        self::assertSame([299.6, 300.0, -0.4, '2026-11-01'], [$c['balance_measured']['energy_cost'], $c['balance_measured']['advance'],
            $c['balance_measured']['balance'], $c['balance_measured']['until']]);
        // Saldo-Verlauf: der April ist geschätzt und trägt die Lücke, der letzte Punkt ist der erwartete Saldo
        $path = array_column($c['balance_path'], null, 'ym');
        self::assertTrue($path['2026-04']['estimated']);
        self::assertFalse($path['2026-03']['estimated']);
        self::assertFalse($path['2026-05']['estimated']);
        self::assertEqualsWithDelta(33.0, $path['2026-04']['cost'] - $path['2026-03']['cost'], 0.005);
        self::assertSame($c['projected_end_balance'], end($c['balance_path'])['balance']);
    }

    public function testTheGapCountsFromTheStichtagOnWhichTheLaterPeriodIsKnown(): void
    {
        $p = $this->periods(self::months(self::GAP));
        $this->contract($p);
        $may = $this->card($p, '2026-05-31');
        self::assertSame([48.75, 244.25, 94.25], [$may['estimated_cost_to_date'], $may['cost_to_date'], $may['current_balance']], 'Handrechnung 31.05.');
        $apr = $this->card($p, '2026-04-20');
        self::assertSame(['2026-04-01', 34.83], [$apr['measured_until'], $apr['estimated_cost_to_date']], 'noch keine Lücke, nur das Stück danach');
    }

    /** Mit Paket N (a): ein beendeter Vertrag mit einer Lücke. */
    public function testAnEndedContractCountsItsGap(): void
    {
        $p = $this->periods(self::months(self::GAP));
        $this->contract($p, '2026-09-30');
        $c = $this->card($p, '2026-11-20');
        self::assertSame([265.5, 33.0, 270.0, 28.5], [$c['actual_cost'], $c['estimated_cost_to_date'], $c['advance_paid'], $c['current_balance']]);
    }

    /**
     * Keine Lücke: Ende D und Beginn D + 1, überlappende Zeiträume. Ein Tag ohne Zeitraum ist eine Lücke von einem Tag.
     * Stichtag ist das Ende des letzten Zeitraums, danach ist nichts geschätzt; geschätzt ist also nur eine Lücke.
     * Ein Tag Lücke am 16.03.: Der März hat 30 gemessene Tage (15 × 20 + 15 × 10 = 450 kWh), 15 kWh am Tag, 1,50 €.
     */
    public function testOnlyDaysWithoutAnyPeriodAreAGap(): void
    {
        $at = function (array $spans): float {
            $p = $this->periods($spans);
            $this->store->write("{$this->u}/contracts.json", []);
            $this->contract($p);
            return $this->card($p, '2026-04-30')['estimated_cost_to_date'];
        };
        self::assertSame(0.0, $at([['2026-01-01', '2026-03-15', 1480], ['2026-03-16', '2026-04-30', 460]]), 'Ende D, Beginn D + 1');
        self::assertSame(0.0, $at([['2026-01-01', '2026-03-20', 1580], ['2026-03-16', '2026-04-30', 460]]), 'überlappend');
        self::assertSame(1.5, $at([['2026-01-01', '2026-03-15', 1480], ['2026-03-17', '2026-04-30', 450]]), 'ein Tag ohne Zeitraum');
        // ein Zeitraum ganz in einem anderen (aus einer Sicherung): Das späteste Ende zählt, nicht das letzte
        self::assertSame(0.0, $at([['2026-01-01', '2026-03-31', 1800], ['2026-02-01', '2026-02-10', 100], ['2026-04-01', '2026-04-30', 300]]), 'verschachtelt');
    }

    /** Eine Lücke vor dem Beginn dieses Saldos (Vertrag ab 01.05.) zählt nicht: geschätzt ist nur 01.11. bis 19.11. (20,90 €). */
    public function testAGapBeforeTheContractDoesNotCount(): void
    {
        $p = $this->periods(self::months(self::GAP));
        $this->contract($p, null, '2026-05-01');
        self::assertSame(20.9, $this->card($p, '2026-11-20')['estimated_cost_to_date']);
    }

    /**
     * Die Breite der Schätzung zählt die Tage der Lücke mit: Strom (ohne Heizmodell, Streuung je Kalendermonat), zwei Jahre,
     * damit die Streuung trägt. Geschätzt sind 01.11. bis 31.12. (61 Tage) und mit Lücke dazu der April (30 Tage).
     */
    public function testTheBandCountsTheDaysOfTheGap(): void
    {
        $this->u = 'strom';
        $this->settings->set(['active_utilities' => ['strom'], 'billing_cycle_anchor_strom' => '01-01']);
        $y2025 = [620, 560, 465, 360, 310, 150, 155, 155, 240, 341, 450, 620];
        $band = function (array $y2026) use ($y2025): ?array {
            $p = $this->periods(array_merge(self::months($y2025, 2025), self::months($y2026)));
            $this->store->write("{$this->u}/contracts.json", []);
            $this->contract($p);
            return $this->card($p, '2026-11-20')['projection_band'];
        };
        $full = $band([651, 532, 496, 390, 279, 180, 155, 186, 210, 372]);
        $gap = $band([651, 532, 496, null, 279, 180, 155, 186, 210, 372]);
        self::assertIsArray($full);
        self::assertIsArray($gap);
        self::assertSame([61, 91], [$full['estimated_days'], $gap['estimated_days']], 'April 2026: 30 geschätzte Tage mehr');
        self::assertGreaterThan($full['model'], $gap['model']);
        // die Lücke verbreitert nur um ihre eigene Streuung (Wurzel der Summe), der Preis je Einheit bleibt 10 ct: gemessen
        // 9,92 → 10,96 €. Zählte die Menge der Schätzung die Lücke nicht mit, stiege der Preis je Einheit um rund ein Drittel.
        self::assertLessThan(1.2 * $full['model'], $gap['model']);
    }

    /** Die Doku sagt die Regel in beiden Sprachen, je an ihrer Marke (die Tests oben rechnen sie nach). */
    public function testTheDocsStateTheGapRule(): void
    {
        $want = [
            ['docs/referenz/api.md', 'period-gaps', ['schätzt der Saldo wie die Zeit nach dem letzten Zeitraum', '`estimated_cost_to_date`',
                'Keine Lücke ist ein Zeitraum bis D und der nächste ab D + 1', '(`balance_measured`) bleiben ohne die Lücke', 'Ein beendeter Vertrag,',
                'Ebenso ein laufender Vertrag: Beginnt er vor dem frühesten Zeitraum, beginnt sein Saldo (`balance_from`) an diesem']],
            ['docs/en/referenz/api.md', 'period-gaps', ['are estimated by the balance like the time after the last period', '`estimated_cost_to_date`',
                'A period up to D and the next one from D + 1 is no gap', '(`balance_measured`) stay without the gap', 'An ended contract',
                'So does a running contract: if it began before the earliest period, its balance (`balance_from`) starts there']],
            ['docs/verstehen/15-waerme.md', 'period-gaps-saldo', ['Im Saldo heute und im erwarteten Saldo schätzt die App eine Lücke',
                'Der gemessene Saldo („Saldo am …“) enthält sie nicht', 'ist das keine Lücke']],
            ['docs/en/verstehen/15-waerme.md', 'period-gaps-saldo', ['In the balance today and the expected balance the app estimates a gap',
                'The measured balance (“Balance on …”) does not contain it', 'is no gap']],
        ];
        foreach ($want as [$rel, $claim, $phrases]) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: ' . $claim . ' \(PeriodGapBalanceTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), "$rel: $claim");
            $text = (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
            foreach ($phrases as $p) self::assertStringContainsString($p, $text, $rel);
        }
    }
}
