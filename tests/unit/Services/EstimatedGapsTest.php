<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket Z, W2-12) — Die Lücken zwischen Zeiträumen, die der Saldo seit Paket N schätzt (PeriodGapBalanceTest), stehen
 * einzeln am Vertragsstatus: `estimated_gaps` = [{from, until, days, energy_cost}], `until` einschließlich, dieselben Tage wie im
 * Saldo (gekappt auf seinen Beginn), nur wenn es eine Lücke gibt. Die Saldo-Karte nennt sie in einem eigenen Satz und rechnet die
 * Zeile „Seit …“ ohne sie: gemessener Saldo + Zeile „Seit …“ + Lücken = Saldo heute. Die Rechnung bleibt, wie sie ist.
 *
 * Alle Daten erfunden, alle Tage fest, kein Wetter, wie PeriodGapBalanceTest: Fernwärme, Abrechnung zum 01.01., 10 ct/kWh, kein
 * Grundpreis, Abschlag 30 € im Monat, Vertrag ab 01.01.2026, Zeiträume als ganze Monate 2026. Die Schätzung nimmt für einen nie
 * gemessenen Monat das Mittel der Tagesraten der gemessenen Monate, der Faktor ist 1.
 *
 * **April fehlt** (20, 20, 15, –, 10, 5, 5, 5, 8, 11 kWh am Tag, Mittel 11), heute 20.11.2026:
 *   Lücke       01.04. bis 30.04.: 30 Tage × 11 kWh × 0,10 €                      = 33,00 €
 *   gemessener Saldo bis 01.11.: 299,60 − 10 × 30                                   = −0,40 €
 *   Zeile „Seit …“: Verbrauch 01.11. bis 19.11. 19 × 1,10 € = 20,90 €, Grundpreis 0,00 €, Abschläge (330 − 300) = 30,00 €
 *   −0,40 + 20,90 + 0,00 − 30,00 + 33,00                                            = 23,50 € = Saldo heute
 * **April und Juni fehlen** (Mittel der acht Monate 94 ÷ 8 = 11,75 kWh), heute 21.11.2026:
 *   Lücken      April 30 × 1,175 € = 35,25 €, Juni 30 × 1,175 € = 35,25 €
 *   gemessener Saldo bis 01.11.: (2.996 − 150) × 0,10 − 300                         = −15,40 €
 *   Zeile „Seit …“: Verbrauch 20 × 1,175 € = 23,50 €, Abschläge 30,00 €
 *   −15,40 + 23,50 − 30,00 + 70,50                                                  = 48,60 € = Saldo heute
 * **Vertrag ab 16.04.** (Lücke vor dem Beginn des Saldos gekappt): 16.04. bis 30.04. = 15 Tage × 1,10 € = 16,50 €.
 */
#[CoversClass(ConsumptionService::class)]
final class EstimatedGapsTest extends ServiceTestCase
{
    private const APRIL = [620, 560, 465, null, 310, 150, 155, 155, 240, 341];
    private const TWO = [620, 560, 465, null, 310, null, 155, 155, 240, 341];
    private const NONE = [620, 560, 465, 360, 310, 150, 155, 155, 240, 341];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->set(['active_utilities' => ['fernwaerme'], 'billing_cycle_anchor_fernwaerme' => '01-01', 'weather_auto_fill' => false]);
    }

    /** Zähler mit Zeiträumen (ganze Monate 2026, null = fehlt) und Vertrag; die Zeilen des Vertragsstatus am Tag. */
    private function contractRows(array $months, string $today, string $start = '2026-01-01', ?string $end = null): array
    {
        $this->store->write('fernwaerme/periods.json', []);
        $this->store->write('fernwaerme/contracts.json', []);
        $m = $this->meters->create('fernwaerme', ['name' => 'Laut Portal', 'capture' => 'period', 'installed_on' => '2025-01-01']);
        $rows = [];
        foreach ($months as $i => $v) {
            if ($v === null) continue;
            $first = sprintf('2026-%02d-01', $i + 1);
            $rows[] = ['id' => sprintf('p_z_%03d', $i + 1), 'meter_id' => $m['id'], 'from' => $first, 'to' => date('Y-m-t', (int)strtotime($first)),
                'value' => (float)$v, 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('fernwaerme/periods.json', $rows);
        $this->contracts->create('fernwaerme', ['meter_id' => $m['id'], 'provider' => 'Werk Musterstadt', 'start' => $start, 'end' => $end,
            'auto_renews' => $end === null, 'working_prices' => [['from' => $start, 'ct_per_kwh' => 10.0]],
            'advance_payments' => [['from' => $start, 'amount_eur' => 30.0]]]);
        return $this->consumption->contractStatus('fernwaerme', $this->meters->get('fernwaerme', (string)$m['id']), $today)['contracts'];
    }

    /** Die drei Teile der Karte: gemessener Saldo, Zeile „Seit …“ (ohne die Lücken), Lücken. */
    private static function cardParts(array $c): array
    {
        $meas = $c['balance_measured'];
        $gaps = array_sum(array_column($c['estimated_gaps'] ?? [], 'energy_cost'));
        $since = ($c['estimated_cost_to_date'] - $gaps) + ($c['base_to_date'] - $c['bonus_to_date'] - ($meas['base'] - $meas['bonus']))
            - ($c['advance_paid'] - $meas['advance']) + ($c['special_payment_net'] - $meas['special_net']);
        return [$meas['balance'], round($since, 2), round($gaps, 2)];
    }

    public function testTheFieldNamesTheGapOfApril(): void
    {
        $c = $this->contractRows(self::APRIL, '2026-11-20')[0];
        self::assertSame([['from' => '2026-04-01', 'until' => '2026-04-30', 'days' => 30, 'energy_cost' => 33.0]], $c['estimated_gaps'], 'Handrechnung');
        // die Rechnung bleibt: die Lücke steckt weiter in der Schätzung bis heute und im Saldo
        self::assertSame([53.9, 23.5, 39.7, -0.4], [$c['estimated_cost_to_date'], $c['current_balance'], $c['projected_end_balance'], $c['balance_measured']['balance']]);
        // gemessener Saldo + Zeile „Seit …“ + Lücke = Saldo heute
        self::assertSame([-0.4, -9.1, 33.0], self::cardParts($c), 'Teile der Karte (Seit: 20,90 − 30,00)');
        self::assertEqualsWithDelta($c['current_balance'], array_sum(self::cardParts($c)), 0.005);
    }

    public function testTwoGapsEachWithItsDaysAndCost(): void
    {
        $c = $this->contractRows(self::TWO, '2026-11-21')[0];
        self::assertSame([
            ['from' => '2026-04-01', 'until' => '2026-04-30', 'days' => 30, 'energy_cost' => 35.25],
            ['from' => '2026-06-01', 'until' => '2026-06-30', 'days' => 30, 'energy_cost' => 35.25],
        ], $c['estimated_gaps'], 'Handrechnung, in der Reihenfolge der Tage');
        self::assertSame([94.0, 48.6], [$c['estimated_cost_to_date'], $c['current_balance']]);
        self::assertSame([-15.4, -6.5, 70.5], self::cardParts($c), 'Teile der Karte (Seit: 23,50 − 30,00)');
        self::assertEqualsWithDelta($c['current_balance'], array_sum(self::cardParts($c)), 0.005);
    }

    /** Eine Lücke über den Beginn des Saldos zählt ab dem Beginn; eine ganz davor fehlt (wie im Saldo, PeriodGapBalanceTest). */
    public function testAGapBeforeTheBalanceIsCappedAtItsStart(): void
    {
        $c = $this->contractRows(self::APRIL, '2026-11-20', '2026-04-16')[0];
        self::assertSame('2026-04-16', $c['balance_from']);
        self::assertSame([['from' => '2026-04-16', 'until' => '2026-04-30', 'days' => 15, 'energy_cost' => 16.5]], $c['estimated_gaps'], 'Handrechnung');
        self::assertEqualsWithDelta($c['current_balance'], array_sum(self::cardParts($c)), 0.005);
        $may = $this->contractRows(self::APRIL, '2026-11-20', '2026-05-01')[0];
        self::assertArrayNotHasKey('estimated_gaps', $may, 'Lücke ganz vor dem Beginn');
        self::assertSame(20.9, $may['estimated_cost_to_date']);
    }

    /**
     * W2-39 (Grundlage) — Eine Abrechnung über mehrere Verträge (`settle_today`, ConsumptionService::withSettleTotals) gibt es an
     * einem Zähler mit Verbrauch je Zeitraum nicht: Er hat kein Abrechnungsjahr (BillingPeriodService::runningPeriodFor, K1-F5),
     * also kein `billing_period`, und ein beendeter Vertrag rechnet zu seinem eigenen Ende ab. Lücken gibt es nur an solchen
     * Zählern. Darum nennt jede Zeile ihre eigenen Lücken, und die Saldo-Karte zeigt nie eine Summe mit Lücken eines anderen
     * Vertrags. Bekommen Zeiträume einmal ein Abrechnungsjahr, wird dieser Test rot: dann braucht die Summe die Lücken aller
     * Teile (`settle_gaps`, Frage Z-F3).
     * Tarifwechsel beim selben Versorger zum 01.07., April fehlt, heute 20.11.2026:
     *   A (01.01. bis 30.06., 10 ct, 30 €): 2.105 kWh = 210,50 € + Lücke April 30 × 1,10 € = 33,00 € − 6 × 30 € = 63,50 €
     *   B (ab 01.07., 12 ct, 40 €): 891 kWh = 106,92 € + 19 × 11 kWh × 0,12 € = 25,08 € − 5 × 40 € = −68,00 €
     */
    public function testTwoContractsOnAPeriodMeterFormNoBillAndKeepTheirOwnGaps(): void
    {
        $this->store->write('fernwaerme/contracts.json', []);
        $m = $this->meters->create('fernwaerme', ['name' => 'Laut Portal', 'capture' => 'period', 'installed_on' => '2025-01-01']);
        $rows = [];
        foreach (self::APRIL as $i => $v) {
            if ($v === null) continue;
            $first = sprintf('2026-%02d-01', $i + 1);
            $rows[] = ['id' => sprintf('p_z_%03d', $i + 1), 'meter_id' => $m['id'], 'from' => $first, 'to' => date('Y-m-t', (int)strtotime($first)),
                'value' => (float)$v, 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('fernwaerme/periods.json', $rows);
        $this->contracts->create('fernwaerme', ['meter_id' => $m['id'], 'provider' => 'Werk Musterstadt', 'start' => '2026-01-01', 'end' => '2026-06-30',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 30.0]]]);
        $this->contracts->create('fernwaerme', ['meter_id' => $m['id'], 'provider' => 'Werk Musterstadt', 'start' => '2026-07-01',
            'working_prices' => [['from' => '2026-07-01', 'ct_per_kwh' => 12.0]], 'advance_payments' => [['from' => '2026-07-01', 'amount_eur' => 40.0]]]);
        [$a, $b] = $this->consumption->contractStatus('fernwaerme', $this->meters->get('fernwaerme', (string)$m['id']), '2026-11-20')['contracts'];
        self::assertSame(['2026-01-01', '2026-07-01'], [$a['start'], $b['start']]);
        foreach ([$a, $b] as $r) {
            self::assertNull($r['billing_period'], 'kein Abrechnungsjahr für Zeiträume');
            foreach (['settle_today', 'settle_measured', 'settle_balance', 'settle_parts'] as $k) self::assertArrayNotHasKey($k, $r, $k);
        }
        self::assertSame(['2026-06-30', '2026-12-31'], [$a['settle_on'], $b['settle_on']], 'A rechnet zu seinem Ende ab');
        self::assertSame([63.5, -68.0], [$a['current_balance'], $b['current_balance']], 'Handrechnung');
        self::assertSame([['from' => '2026-04-01', 'until' => '2026-04-30', 'days' => 30, 'energy_cost' => 33.0]], $a['estimated_gaps'], 'A nennt seine Lücke');
        self::assertArrayNotHasKey('estimated_gaps', $b, 'B hat keine');
        // die Karte von B zeigt seine Teile: gemessen + „Seit …“ + (keine) Lücken = Saldo heute
        self::assertEqualsWithDelta($b['current_balance'], array_sum(self::cardParts($b)), 0.005);
    }

    /** Ein beendeter Vertrag (Paket N a) nennt die Lücke ebenso; die Liste „Frühere Verträge“ zeigt `current_balance` mit ihr. */
    public function testAnEndedContractNamesItsGap(): void
    {
        $c = $this->contractRows(self::APRIL, '2026-11-20', '2026-01-01', '2026-09-30')[0];
        self::assertTrue($c['is_past']);
        self::assertSame([['from' => '2026-04-01', 'until' => '2026-04-30', 'days' => 30, 'energy_cost' => 33.0]], $c['estimated_gaps']);
        self::assertSame([33.0, 28.5], [$c['estimated_cost_to_date'], $c['current_balance']]);
    }

    /**
     * Endet der letzte Zeitraum am Tag vor heute, reicht das Gemessene bis heute (01.11.): Die Lücke steht trotzdem da, und
     * die Teile gehen auf (Abschlag November 30,00 € in „Seit …“, gemessen −0,40 €, Saldo heute 2,60 €).
     */
    public function testTheGapStandsWhenTheMeasuredBalanceReachesToday(): void
    {
        $c = $this->contractRows(self::APRIL, '2026-11-01')[0];
        self::assertSame(['2026-11-01', '2026-11-01'], [$c['balance_measured']['until'], $c['balance_as_of']]);
        self::assertSame([['from' => '2026-04-01', 'until' => '2026-04-30', 'days' => 30, 'energy_cost' => 33.0]], $c['estimated_gaps']);
        self::assertSame([-0.4, -30.0, 33.0], self::cardParts($c));
        self::assertSame(2.6, $c['current_balance']);
    }

    /**
     * Ohne Schätzung kein Feld: Liegen alle Zeiträume vor einer Zäsur (Sanierung am 01.11.), gibt es keine verwertbaren Monate
     * und nichts, womit die Lücke zu schätzen wäre (`flat_average`, zu wenig gemessen). Ein Satz „Darin geschätzt: 0,00 €“ wäre
     * falsch.
     */
    public function testWithoutAnEstimateThereIsNoField(): void
    {
        $this->contractRows(self::APRIL, '2026-11-20');
        $m = $this->meters->list('fernwaerme');
        $m = end($m);
        $this->meters->update('fernwaerme', (string)$m['id'], ['baseline_events' => [['date' => '2026-11-01', 'label' => 'Dämmung']]]);
        $c = $this->consumption->contractStatus('fernwaerme', $this->meters->get('fernwaerme', (string)$m['id']), '2026-11-20')['contracts'][0];
        self::assertSame('flat_average', $c['projection_method']);
        self::assertArrayNotHasKey('estimated_gaps', $c);
    }

    /** Ohne Lücke fehlt das Feld: lückenlose Zeiträume, Stände (auch mit langem Abstand), der unordentliche Testhaushalt. */
    public function testWithoutAGapThereIsNoField(): void
    {
        $c = $this->contractRows(self::NONE, '2026-11-20')[0];
        self::assertArrayNotHasKey('estimated_gaps', $c);

        $m = $this->meters->create('fernwaerme', ['name' => 'Stände', 'installed_on' => '2025-01-01']);
        foreach (['2026-01-01' => 1000.0, '2026-02-01' => 1620.0, '2026-06-01' => 3000.0, '2026-07-01' => 3150.0] as $d => $v) {
            $this->readings->create('fernwaerme', ['meter_id' => (string)$m['id'], 'date' => $d, 'counter' => $v]);
        }
        $this->contracts->create('fernwaerme', ['meter_id' => $m['id'], 'provider' => 'Werk Musterstadt', 'start' => '2026-01-01', 'auto_renews' => true,
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 30.0]]]);
        $rows = $this->consumption->contractStatus('fernwaerme', $this->meters->get('fernwaerme', (string)$m['id']), '2026-11-20')['contracts'];
        self::assertNotSame([], $rows);
        foreach ($rows as $r) self::assertArrayNotHasKey('estimated_gaps', $r, 'Stände: die Rechnung verteilt jeden Abstand');

        $h = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $list) $this->store->write("$u/$pot.json", $list);
        $seen = 0;
        foreach (array_keys($h['utilities']) as $u) {
            if (!Utilities::hasContracts($u)) continue;
            foreach ($this->meters->list($u) as $meter) {
                foreach ($this->consumption->contractStatus($u, $meter, '2026-02-10')['contracts'] as $r) {
                    $seen++;
                    self::assertArrayNotHasKey('estimated_gaps', $r, "unordentlicher Haushalt: $u");
                }
            }
        }
        self::assertGreaterThan(0, $seen);
    }

    /**
     * Die Zeilen, die tests/saldo-luecke.test.mjs als Saldo-Karte zeigt, rechnet der Server so (Lektion 92: eine Rechnung, eine
     * gemeinsame Probe). Fehlt ein Feld hier, ist die Datei nicht mehr der Stand des Servers.
     */
    public function testTheCardFixtureIsWhatTheServerComputes(): void
    {
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/period-gap-card.json'), true, 512, JSON_THROW_ON_ERROR);
        $u = Utilities::get('fernwaerme');
        self::assertSame(['key' => 'fernwaerme', 'accounting_kind' => $u['accounting_kind'] ?? null, 'consumption_unit' => $u['consumption_unit']], $fx['utility']);
        self::assertSame(['april', 'two', 'today', 'none'], array_keys($fx['cases']));
        foreach ($fx['cases'] as $name => $case) {
            $live = $this->contractRows($case['months'], $case['today'])[0];
            self::assertSame($case['row'], array_intersect_key($live, $case['row']), "Fall $name");
            self::assertSame(array_keys($case['row']), array_keys(array_intersect_key($case['row'], $live)), "Fall $name: jedes Feld der Datei liefert der Server");
            self::assertSame($name !== 'none', array_key_exists('estimated_gaps', $case['row']), "Fall $name");
        }
    }

    /** Die Doku nennt das Feld in beiden Sprachen an ihrer Marke, mit der Regel der drei Teile. */
    public function testTheDocsStateTheField(): void
    {
        $want = [
            'docs/referenz/api.md' => ['`estimated_gaps`, je Lücke `{from, until, days, energy_cost}`', 'beide einschließlich',
                'gekappt auf seinen Beginn (`balance_from`)', 'Ohne Lücke oder ohne Schätzung fehlt das Feld',
                'gemessener Saldo + Zeile „Seit …“ + Lücken = Saldo heute.', '`status.estimated_gaps`', '`basis: estimated`'],
            'docs/en/referenz/api.md' => ['`estimated_gaps`, per gap `{from, until, days, energy_cost}`', 'both inclusive',
                'capped at its start (`balance_from`)', 'Without a gap or without an estimate the field is missing',
                'measured balance + line “Since …” + gaps = balance today.', '`status.estimated_gaps`', '`basis: estimated`'],
        ];
        foreach ($want as $rel => $phrases) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: estimated-gaps \(EstimatedGapsTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $rel);
            $text = (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
            foreach ($phrases as $p) self::assertStringContainsString($p, $text, $rel);
        }
    }
}
