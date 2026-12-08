<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\LetterService;
use Energietracker\Services\RightsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket K1) — Saldo eines Zählers mit Verbrauch je Zeitraum und Vertrag. Das Gemessene endet am letzten Tag des
 * spätesten Zeitraums; `to` ist inklusive, die Grenze ist also `to` + 1 Tag, wie eine Ablesung am Tag D, die bis D − 1
 * zählt (ConsumptionService::periodBoundary). Saldo, erwarteter Saldo zur Abrechnung und Abschlagsvorschlag schätzen erst
 * ab dieser Grenze. Bis v3.13 begann die Schätzung am Vertragsbeginn: Jeder gemessene Monat zählte ein zweites Mal als
 * Schätzung, und der Brief zur Abschlagsanpassung beantragte einen zu hohen Abschlag.
 *
 * Alle Daten erfunden, alle Tage fest. Kein Wetter (keine Tagestemperaturen, kein Klimanormal): Die Schätzung nimmt je
 * Kalendermonat die gemessene Tagesrate, für einen nie gemessenen Monat ihr Mittel; der Faktor der jüngsten Monate ist 1.
 *
 * **Fall A, Fernwärme.** Abrechnung zum 01.01., Vertrag ab 01.01.2026: 10 ct/kWh, kein Grundpreis, Abschlag 30 € im Monat.
 * Januar bis Oktober 2026: 310, 280, 310, 300, 310, 300, 310, 310, 300, 310 kWh = 3.040 kWh in 304 Tagen, 10 kWh am Tag.
 * Heute 20.11.2026.
 *   gemessen      3.040 kWh × 0,10 €, bis einschließlich 31.10. (Grenze 01.11.)   = 304,00 €
 *   geschätzt     01.11. bis 19.11.: 19 Tage × 10 kWh × 0,10 €                    =  19,00 €
 *   Kosten bis heute                                                              = 323,00 €
 *   Abschläge     Januar bis November, der laufende Monat ganz: 11 × 30 €          = 330,00 €
 *   Saldo heute   323,00 − 330,00                                                 =  −7,00 €
 *   Rest          20.11. bis 31.12.: 42 Tage × 1,00 €; Abschlag Dezember 30,00 €
 *   erwartet      −7,00 + 42,00 − 30,00                                           =   5,00 € (ausgeglichen, Toleranz 5 €)
 *   gemessener Saldo bis 01.11.: 304,00 − 10 × 30,00 (Januar bis Oktober)          =   4,00 €
 *   Bis v3.13: geschätzt ab 01.01., 323 Tage × 1,00 € = 323,00 €; Saldo 297,00 €, erwartet 309,00 €, Nachzahlung.
 *
 * **Fall B, Strom (Brief).** Abrechnung zum 01.01., Vertrag ab 01.01.2026: 30 ct/kWh, Abschlag 40 €. Januar bis April je
 * 5 kWh am Tag: 155, 140, 155, 150 kWh = 600 kWh. Heute 20.05.2026.
 *   gemessen 600 × 0,30 = 180,00 €; geschätzt 01.05. bis 19.05.: 19 × 1,50 € = 28,50 €; Abschläge Januar bis Mai 200,00 €
 *   Saldo heute   180,00 + 28,50 − 200,00                                         =   8,50 €
 *   Rest          20.05. bis 31.12.: 12 + 214 = 226 Tage × 1,50 € = 339,00 €; Abschläge Juni bis Dezember 7 × 40 € = 280,00 €
 *   erwartet      8,50 + 339,00 − 280,00                                          =  67,50 €
 *   Vorschlag     40 + 67,50 ÷ 7 = 49,64, auf ganze Euro                          =  50 €
 *   Bis v3.13: geschätzt ab 01.01., 139 Tage × 1,50 € = 208,50 €; Saldo 188,50 €, erwartet 247,50 €,
 *   Vorschlag 40 + 247,50 ÷ 7 = 75,36 → 75 €.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(LetterService::class)]
final class PeriodMeterBalanceTest extends ServiceTestCase
{
    private const FW = [310, 280, 310, 300, 310, 300, 310, 310, 300, 310];
    private const STROM = [155, 140, 155, 150];

    /** Die Felder der Saldo-Karte, die Zeiträume und Stände gleich rechnen müssen. */
    private const CARD = ['actual_kwh', 'actual_cost', 'months_actual', 'measured_until', 'reading_until', 'cost_to_date', 'energy_cost_to_date',
        'base_to_date', 'estimated_cost_to_date', 'estimated_cost_remaining', 'advance_paid', 'advance_remaining', 'current_balance',
        'projected_end_balance', 'verdict', 'suggested_advance', 'months_left', 'advance_ongoing', 'suggestion_withheld', 'projection_method',
        'projection_factor', 'projection_uncertain', 'projection_band', 'balance_measured', 'balance_path'];

    /** Zähler mit Verbrauch je Zeitraum; Zeiträume als ganze Monate ab Januar 2026 (Werte in `$values`), direkt in den Topf. */
    private function periodMeter(string $u, array $values, array $estimated = [], array $order = []): array
    {
        $m = $this->meters->create($u, ['name' => 'Laut Portal', 'capture' => 'period', 'installed_on' => '2026-01-01']);
        $rows = [];
        foreach ($values as $i => $v) {
            $first = sprintf('2026-%02d-01', $i + 1);
            $rows[] = ['id' => sprintf('p_k1_%03d', $i + 1), 'meter_id' => $m['id'], 'from' => $first, 'to' => date('Y-m-t', (int)strtotime($first)),
                'value' => (float)$v, 'value_unit' => 'consumption', 'is_estimated' => in_array($i + 1, $estimated, true), 'source' => 'manual', 'note' => ''];
        }
        // Reihenfolge im Topf, wie eine ältere Version oder ein Import sie hinterlässt (die Rechnung sortiert nicht)
        if ($order !== []) $rows = array_map(fn(int $i) => $rows[$i], $order);
        $this->store->write("$u/periods.json", array_merge($this->store->read("$u/periods.json", []), $rows));
        return $this->meters->get($u, (string)$m['id']);
    }

    /** Derselbe Verbrauch als Stände am Monatsersten (01.01. 0, 01.02. …). */
    private function counterMeter(string $u, array $values): array
    {
        $m = $this->meters->create($u, ['name' => 'Stände', 'installed_on' => '2026-01-01']);
        $dev = (string)$m['devices'][0]['id'];
        $rows = []; $c = 0.0;
        foreach (array_merge([0], $values) as $i => $v) {
            $c += (float)$v;
            $rows[] = ['id' => sprintf('r_k1_%03d', $i), 'meter_id' => $m['id'], 'date' => sprintf('2026-%02d-01', $i + 1), 'counter' => $c,
                'device_id' => $dev, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write("$u/readings.json", array_merge($this->store->read("$u/readings.json", []), $rows));
        return $this->meters->get($u, (string)$m['id']);
    }

    private function contract(string $u, array $meter, float $ct, float $advance): string
    {
        return (string)$this->contracts->create($u, ['meter_id' => $meter['id'], 'provider' => 'Werk Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => $ct]], 'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => $advance]]])['id'];
    }

    private function card(string $u, array $meter, string $today): array
    {
        return $this->consumption->contractStatus($u, $meter, $today)['contracts'][0];
    }

    private function fernwaerme(): void
    {
        $this->settings->set(['active_utilities' => ['fernwaerme'], 'billing_cycle_anchor_fernwaerme' => '01-01', 'weather_auto_fill' => false]);
    }

    // ── Fall A ───────────────────────────────────────────────────────────

    public function testDistrictHeatAsPeriodsEstimatesFromTheDayAfterTheLastPeriod(): void
    {
        $this->fernwaerme();
        $p = $this->periodMeter('fernwaerme', self::FW);
        $this->contract('fernwaerme', $p, 10.0, 30.0);
        $c = $this->card('fernwaerme', $p, '2026-11-20');
        self::assertSame('2026-11-01', $c['measured_until'], 'Oktober bis einschließlich 31.10., die Grenze ist der Tag danach');
        self::assertSame('2026-11-01', $c['reading_until']);
        self::assertEqualsWithDelta(3040.0, $c['actual_kwh'], 1e-9);
        self::assertEqualsWithDelta(304.0, $c['actual_cost'], 1e-9);
        self::assertEqualsWithDelta(19.0 * 10 * 0.10, $c['estimated_cost_to_date'], 0.005, 'nur 01.11. bis 19.11. geschätzt');
        self::assertEqualsWithDelta(304.0 + 19.0, $c['cost_to_date'], 0.005);
        self::assertEqualsWithDelta(11 * 30.0, $c['advance_paid'], 0.005);
        self::assertEqualsWithDelta(323.0 - 330.0, $c['current_balance'], 0.005);
        self::assertEqualsWithDelta(42.0, $c['estimated_cost_remaining'], 0.005, '20.11. bis 31.12.: 42 Tage');
        self::assertEqualsWithDelta(-7.0 + 42.0 - 30.0, $c['projected_end_balance'], 0.005);
        self::assertSame('balanced', $c['verdict']);
        self::assertSame(['from' => '2026-01-01', 'until' => '2026-11-01', 'energy_cost' => 304.0, 'base' => 0.0, 'bonus' => 0.0, 'cost' => 304.0,
            'advance' => 300.0, 'special_net' => 0.0, 'balance' => 4.0], $c['balance_measured'], 'gemessen bis zur Grenze, ohne die Rate vom 01.11.');
        // ein Abschlag bis zur Abrechnung: kein Vorschlag
        self::assertNull($c['suggested_advance']);
        self::assertSame(1, $c['months_left']);
    }

    /** Derselbe Verbrauch als Stände: dieselbe Karte, Feld für Feld. */
    public function testTheSameConsumptionAsReadingsGivesTheSameCard(): void
    {
        $this->fernwaerme();
        $p = $this->periodMeter('fernwaerme', self::FW);
        $s = $this->counterMeter('fernwaerme', self::FW);
        $this->contract('fernwaerme', $p, 10.0, 30.0);
        $this->contract('fernwaerme', $s, 10.0, 30.0);
        $cp = $this->card('fernwaerme', $p, '2026-11-20');
        $cs = $this->card('fernwaerme', $s, '2026-11-20');
        // die Stände von Hand (dieselbe Rechnung wie oben; Zähler mit Ständen ändert K1 nicht)
        self::assertSame([19.0, -7.0, 5.0, 'balanced', '2026-11-01'],
            [$cs['estimated_cost_to_date'], $cs['current_balance'], $cs['projected_end_balance'], $cs['verdict'], $cs['measured_until']]);
        foreach (self::CARD as $k) self::assertSame($cs[$k], $cp[$k], $k);
        // aus der Erfassungsart: Zeiträume haben kein Abrechnungsjahr (BillingPeriodService), Stände schon
        self::assertNull($cp['billing_period']);
        self::assertSame('2026-01-01', $cs['billing_period']['from']);
    }

    /**
     * Die Grenze an beiden Seiten (Fall A, ein Tag genau): Am 30.10. läuft der Oktober noch (knownPeriods), gemessen bis 01.10.;
     * am 31.10. zählt er (sein letzter Tag), gemessen bis 01.11., nichts geschätzt; am 01.11. ebenso, mit der November-Rate.
     *   30.10.: gemessen Januar bis September 2.730 kWh = 273,00 €; geschätzt 01.10. bis 29.10. 29 × 1,00 €; Abschläge 10 × 30 €
     *           Saldo 273 + 29 − 300 = 2,00 €; Rest 30.10. bis 31.12. 63 Tage, Abschläge November und Dezember: 2 + 63 − 60 = 5,00 €
     *   31.10.: Saldo 304 − 300 = 4,00 €; Rest 01.11. bis 31.12. 61 Tage: 4 + 61 − 60 = 5,00 €
     *   01.11.: Saldo 304 − 330 = −26,00 €; Rest 61 Tage, Abschlag Dezember: −26 + 61 − 30 = 5,00 €
     * Mit `to` statt `to` + 1 als Grenze wäre am 01.11. ein Tag doppelt (−25,00 €), am 31.10. erwartet 6,00 €.
     */
    public function testTheBoundaryIsTheDayAfterTheLastPeriodOnBothSides(): void
    {
        $this->fernwaerme();
        $p = $this->periodMeter('fernwaerme', self::FW);
        $this->contract('fernwaerme', $p, 10.0, 30.0);
        $at = function (string $day) use ($p): array {
            $c = $this->card('fernwaerme', $p, $day);
            return ['measured_until' => $c['measured_until'], 'estimated_cost_to_date' => $c['estimated_cost_to_date'],
                'current_balance' => $c['current_balance'], 'projected_end_balance' => $c['projected_end_balance']];
        };
        self::assertSame(['measured_until' => '2026-10-01', 'estimated_cost_to_date' => 29.0, 'current_balance' => 2.0, 'projected_end_balance' => 5.0], $at('2026-10-30'));
        self::assertSame(['measured_until' => '2026-11-01', 'estimated_cost_to_date' => 0.0, 'current_balance' => 4.0, 'projected_end_balance' => 5.0], $at('2026-10-31'));
        self::assertSame(['measured_until' => '2026-11-01', 'estimated_cost_to_date' => 0.0, 'current_balance' => -26.0, 'projected_end_balance' => 5.0], $at('2026-11-01'));
    }

    /**
     * Ein als geschätzt erfasster Zeitraum (Oktober) reicht die Monatszeilen weiter, gemessen ist bis 01.10. (wie ein
     * geschätzter Stand, lastMeasuredDate): Der Saldo bleibt, der Oktober zählt als geschätzt (31,00 € + 19,00 €), der
     * gemessene Saldo endet am 01.10.: 273,00 − 9 × 30,00 = 3,00 €.
     */
    public function testAnEstimatedPeriodCountsAsEstimate(): void
    {
        $this->fernwaerme();
        $p = $this->periodMeter('fernwaerme', self::FW, [10]);
        $this->contract('fernwaerme', $p, 10.0, 30.0);
        $c = $this->card('fernwaerme', $p, '2026-11-20');
        self::assertSame(['2026-10-01', '2026-11-01'], [$c['measured_until'], $c['reading_until']]);
        self::assertEqualsWithDelta(31.0 + 19.0, $c['estimated_cost_to_date'], 0.005);
        self::assertEqualsWithDelta(-7.0, $c['current_balance'], 0.005, 'dieselbe Menge, nur anders benannt');
        self::assertSame([273.0, 270.0, 3.0, '2026-10-01'], [$c['balance_measured']['energy_cost'], $c['balance_measured']['advance'],
            $c['balance_measured']['balance'], $c['balance_measured']['until']]);
    }

    /**
     * Stichtag: Ein später eingetragener November (bis 30.11.) zählt am 20.11. nicht (knownPeriods); die Karte ist dieselbe
     * wie ohne ihn. Ohne Stichtag stünde die Grenze am 01.12., nichts wäre geschätzt (Saldo −26,00 € statt −7,00 €).
     */
    public function testAPeriodStillRunningAtTheStichtagDoesNotMoveTheBoundary(): void
    {
        $this->fernwaerme();
        $p = $this->periodMeter('fernwaerme', array_merge(self::FW, [300]));
        $this->contract('fernwaerme', $p, 10.0, 30.0);
        $c = $this->card('fernwaerme', $p, '2026-11-20');
        self::assertSame('2026-11-01', $c['measured_until']);
        self::assertSame([19.0, -7.0, 5.0], [$c['estimated_cost_to_date'], $c['current_balance'], $c['projected_end_balance']]);
    }

    /** Das späteste `to`, nicht der letzte Eintrag im Topf: Oktober steht dort vor Januar bis September. */
    public function testTheLatestPeriodCountsNotTheLastEntry(): void
    {
        $this->fernwaerme();
        $p = $this->periodMeter('fernwaerme', self::FW, [], [9, 0, 1, 2, 3, 4, 5, 6, 7, 8]);
        $this->contract('fernwaerme', $p, 10.0, 30.0);
        $c = $this->card('fernwaerme', $p, '2026-11-20');
        self::assertSame('2026-11-01', $c['measured_until']);
        self::assertSame([19.0, -7.0], [$c['estimated_cost_to_date'], $c['current_balance']]);
    }

    /**
     * Lieferungen (Heizöl) haben keinen Saldo nach Kalender: Die Karte rechnet über die Monate wie bisher, ohne Schätzung bis
     * heute und ohne „gemessen bis“ (K1 ändert sie nicht; der Vergleich alt gegen neu belegt es byte-gleich).
     */
    public function testDeliveriesKeepTheirCard(): void
    {
        $m = $this->meters->create('heizoel', ['name' => 'Tank', 'capacity' => 3000, 'initial_stock' => 1000, 'installed_on' => '2026-01-01']);
        $this->store->write('heizoel/deliveries.json', [['id' => 'dl_k1_001', 'meter_id' => $m['id'], 'date' => '2026-03-10', 'quantity' => 1500.0,
            'unit_price_cents' => 100.0, 'is_planned' => false]]);
        $this->contracts->create('heizoel', ['meter_id' => $m['id'], 'provider' => 'Öl Musterstadt', 'start' => '2026-01-01']);
        $c = $this->card('heizoel', $this->meters->get('heizoel', (string)$m['id']), '2026-11-20');
        self::assertSame('flat_average', $c['projection_method']);
        foreach (['measured_until', 'reading_until', 'estimated_cost_to_date', 'balance_measured'] as $k) self::assertArrayNotHasKey($k, $c, $k);
    }

    /**
     * Gruppe aus einem Zähler mit Ständen (HT, 5 kWh am Tag, abgelesen am Monatsersten bis 01.11.) und einem mit Zeiträumen
     * (NT, 2 kWh am Tag, Januar bis September), Gruppenvertrag 30 ct/kWh, Abschlag 50 €, heute 20.11.2026.
     * Die Karte folgt der Regel für Gruppen (das früheste Ende der Mitglieder, hier der 30.09. des NT): Monatszeilen bis
     * 01.10., danach für beide geschätzt.
     *   gemessen 273 Tage × 7 kWh × 0,30 € = 573,30 €; geschätzt 01.10. bis 19.11.: 50 × 2,10 € = 105,00 €; Abschläge 11 × 50 €
     *   Saldo 573,30 + 105,00 − 550,00 = 128,30 €; Rest 42 × 2,10 € = 88,20 €, Abschlag Dezember: erwartet 166,50 €
     *   gemessener Saldo bis 01.10.: 573,30 − 9 × 50,00 = 123,30 €
     * Das Abrechnungsjahr kennt keine Zeiträume (es zählt die Menge des NT nicht): Es endet wie bisher an der letzten
     * Ablesung des HT (01.11., gerechnet bis 31.10.).
     */
    public function testAGroupWithAPeriodMemberEstimatesFromItsEarliestEnd(): void
    {
        $this->settings->set(['billing_cycle_anchor_strom' => '01-01', 'weather_auto_fill' => false]);
        $ht = $this->counterMeter('strom', [155, 140, 155, 150, 155, 150, 155, 155, 150, 155]);
        $nt = $this->periodMeter('strom', [62, 56, 62, 60, 62, 60, 62, 62, 60]);
        $g = $this->meters->createGroup('strom', ['name' => 'HT/NT']);
        foreach ([$ht, $nt] as $m) $this->meters->update('strom', (string)$m['id'], ['meter_group_id' => $g['id']]);
        $this->contracts->create('strom', ['meter_group_id' => $g['id'], 'provider' => 'Werk Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0]], 'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 50.0]]]);
        $target = $this->meters->groupTarget('strom', (string)$g['id']);
        $c = $this->card('strom', $target, '2026-11-20');
        self::assertSame(['2026-10-01', '2026-10-01'], [$c['measured_until'], $c['reading_until']]);
        self::assertSame([678.3, 105.0, 128.3, 88.2, 166.5],
            [$c['cost_to_date'], $c['estimated_cost_to_date'], $c['current_balance'], $c['estimated_cost_remaining'], $c['projected_end_balance']]);
        self::assertSame([573.3, 450.0, 123.3], [$c['balance_measured']['energy_cost'], $c['balance_measured']['advance'], $c['balance_measured']['balance']]);

        $billing = new \Energietracker\Services\BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption,
            new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n));
        $year = $billing->forTarget('strom', $target, false, '2026-11-20');
        self::assertSame('2026-11-01', $year['measured_until'], 'Abrechnungsjahr wie bisher: letzte Ablesung des HT');
        self::assertSame('2026-10-31', $year['periods'][0]['as_of']);
        // dieselbe Grenze für Abrechnungsjahre (measuredUntil): ein Zähler mit Zeiträumen hat keine, einer mit Ständen seine Ablesung
        $this->consumption->atDate('2026-11-20', function () use ($ht, $nt): void {
            self::assertNull($this->consumption->measuredUntil('strom', $this->meters->get('strom', (string)$nt['id'])));
            self::assertSame('2026-11-01', $this->consumption->measuredUntil('strom', $this->meters->get('strom', (string)$ht['id'])));
        });
    }

    // ── Fall B: der Brief ────────────────────────────────────────────────

    public function testTheLetterAsksForTheAdvanceOfTheCard(): void
    {
        $this->settings->set(['country' => 'DE', 'billing_cycle_anchor_strom' => '01-01', 'weather_auto_fill' => false]);
        $p = $this->periodMeter('strom', self::STROM);
        $id = $this->contract('strom', $p, 30.0, 40.0);
        $c = $this->card('strom', $p, '2026-05-20');
        self::assertSame('2026-05-01', $c['measured_until']);
        self::assertSame([28.5, 8.5, 339.0, 67.5, 7, 50.0],
            [$c['estimated_cost_to_date'], $c['current_balance'], $c['estimated_cost_remaining'], $c['projected_end_balance'], $c['months_left'], $c['suggested_advance']]);
        self::assertSame(50.0, max(0.0, round(40.0 + 67.5 / 7)), 'Handrechnung des Vorschlags');

        $letters = new LetterService(new RightsService($this->settings, $this->i18n), $this->contracts, $this->meters,
            new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n), consumption: $this->consumption);
        $m = $letters->render(['utility' => 'strom', 'contract_id' => $id, 'kind' => 'advance_adjustment',
            'sender' => ['Erika Mustermann', 'Musterweg 1', '12345 Musterstadt'], 'place' => 'Musterstadt'], '2026-05-20')['model'];
        self::assertSame(50.0, $m['defaults']['extra']['amount_eur']);
        self::assertStringContainsString("auf 50,00\u{00A0}€ je Monat festzusetzen", $m['text']);
        self::assertStringNotContainsString('75,00', $m['text']);
    }

    // ── Wasser und Einspeisung ───────────────────────────────────────────

    /**
     * Wasser mit Abschlägen (Saldo nach Kalender): Januar bis April je 0,5 m³ am Tag (15,5 + 14 + 15,5 + 15 = 60 m³),
     * Trinkwasser 2,00 €/m³ und Schmutzwasser 3,00 €/m³ (nach Trinkwasser), Abschlag 75 €, heute 20.05.2026.
     *   gemessen 60 × 5,00 = 300,00 €; geschätzt 01.05. bis 19.05.: 19 × 2,50 € = 47,50 €; Abschläge Januar bis Mai 375,00 €
     *   Saldo −27,50 €; Rest 226 Tage × 2,50 € = 565,00 €, Abschläge 7 × 75 € = 525,00 €; erwartet 12,50 €
     *   Vorschlag 75 + 12,50 ÷ 7 = 76,79 → 77 €. Bis v3.13: Saldo 272,50 €, erwartet 312,50 €, Vorschlag 120 €.
     */
    public function testWaterWithAdvancesAsPeriods(): void
    {
        $this->settings->set(['billing_cycle_anchor_wasser' => '01-01', 'weather_auto_fill' => false]);
        $p = $this->periodMeter('wasser', [15.5, 14.0, 15.5, 15.0]);
        $this->contracts->create('wasser', ['meter_id' => $p['id'], 'provider' => 'Wasserwerk Musterstadt', 'start' => '2026-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2026-01-01', 'ct_per_m3' => 200]]],
            'schmutzwasser' => ['basis' => 'trinkwasser', 'working_prices' => [['from' => '2026-01-01', 'ct_per_m3' => 300]]],
            'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 75]]]);
        $c = $this->card('wasser', $p, '2026-05-20');
        self::assertSame('forecast', $c['projection_method'], 'Saldo nach Kalender');
        self::assertSame('2026-05-01', $c['measured_until']);
        self::assertSame([47.5, -27.5, 565.0, 12.5, 77.0],
            [$c['estimated_cost_to_date'], $c['current_balance'], $c['estimated_cost_remaining'], $c['projected_end_balance'], $c['suggested_advance']]);
    }

    /** Wetter 2023 bis 2025 mit Einstrahlung und ein Klimanormal mit 90 % davon (wie PvWeatherForecastTest). */
    private const RAD = [1 => 0.8, 2 => 1.5, 3 => 2.8, 4 => 4.3, 5 => 5.2, 6 => 5.6, 7 => 5.4, 8 => 4.6, 9 => 3.2, 10 => 1.9, 11 => 1.0, 12 => 0.6];

    private function sun(bool $withRad): void
    {
        $temps = [];
        for ($t = strtotime('2023-01-01 12:00'); $t <= strtotime('2025-12-31 12:00'); $t += 86400) {
            $d = date('Y-m-d', $t); $m = (int)date('n', $t);
            $rad = $d >= '2025-07-01' && $d <= '2025-07-31' ? 8.0 : self::RAD[$m];   // ein Juli mit doppelter Sonne
            $temps[$d] = ['avg' => 10.0, 'min' => 5.0, 'max' => 15.0, 'source' => 'archive'] + ($withRad && $d <= '2025-08-20' ? ['rad' => $rad] : []);
        }
        $this->store->write('temperatures.json', $temps);
        $n = ClimateNormalService::compute(array_fill_keys(array_keys($temps), 10.0), 51.34, 12.37, ['from' => '1996-01-01', 'to' => '2025-12-31']);
        $n['rad_month'] = array_map(fn($m) => self::normalSum($m), range(1, 12));
        $n['rad_sd'] = array_map(fn($m) => round(0.08 * self::normalSum($m), 2), range(1, 12));
        $n['rad_year_sd'] = 60.0;
        $this->store->write(ClimateNormalService::FILE, $n);
        $this->settings->set(['active_utilities' => ['strom', 'pv_einspeisung']]);
    }

    private static function normalSum(int $m): float
    {
        return self::RAD[$m] * ($m === 2 ? 28.25 : (int)date('t', mktime(0, 0, 0, $m, 1, 2001))) * 0.9;
    }

    /** Einspeisung je Monat Januar 2023 bis Mai 2025, je Tag 3 × Einstrahlung, Vergütung 10 ct/kWh. */
    private function feedIn(): array
    {
        $m = $this->meters->create('pv_einspeisung', ['name' => 'Laut Netzbetreiber', 'capture' => 'period', 'installed_on' => '2023-01-01']);
        $rows = [];
        for ($t = strtotime('2023-01-01 12:00'), $i = 1; date('Y-m', $t) <= '2025-05'; $t = strtotime('+1 month', $t), $i++) {
            $first = date('Y-m-01', $t); $last = date('Y-m-t', $t);
            $rows[] = ['id' => sprintf('p_k1_feed_%03d', $i), 'meter_id' => $m['id'], 'from' => $first, 'to' => $last,
                'value' => round(3.0 * self::RAD[(int)date('n', $t)] * (int)date('t', $t), 3), 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('pv_einspeisung/periods.json', $rows);
        $this->contracts->create('pv_einspeisung', ['meter_id' => $m['id'], 'provider' => 'Netz Musterstadt', 'tariff_name' => 'Vergütung',
            'start' => '2023-01-01', 'end' => null, 'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 10.0]]]);
        return $this->meters->get('pv_einspeisung', (string)$m['id']);
    }

    /**
     * Einspeisung mit Wettermodell (Saldo nach Kalender im Abrechnungsjahr 2025): gemessen bis 31.05. (Grenze 01.06.), dann je
     * Tag 3 × Einstrahlung, bis 20.08. aus dem Archiv (Juli mit 8 kWh/m²), danach aus dem Normal. Von Hand wie
     * PvWeatherForecastTest::testTheFeedInBalanceCountsTheGapAndTheRestOfTheYearByTheSun, dieselben Zahlen. Bis v3.13
     * schätzte die Karte ab 01.01. und zählte Januar bis Mai doppelt.
     */
    public function testFeedInWithTheWeatherModelAsPeriods(): void
    {
        $this->sun(true);
        $meter = $this->feedIn();
        $row = $this->card('pv_einspeisung', $meter, '2025-08-15');
        self::assertSame('forecast', $row['projection_method']);
        self::assertSame('2025-06-01', $row['measured_until']);
        $year = 0.0; $toDate = 0.0;
        for ($t = strtotime('2025-01-01 12:00'); $t <= strtotime('2025-12-31 12:00'); $t += 86400) {
            $d = date('Y-m-d', $t); $m = (int)date('n', $t);
            $rad = $d <= '2025-08-20' ? ($d >= '2025-07-01' && $d <= '2025-07-31' ? 8.0 : self::RAD[$m]) : self::normalSum($m) / ($m === 2 ? 28.25 : (int)date('t', $t));
            $year += 3.0 * $rad;
            if ($d < '2025-08-15') $toDate += 3.0 * $rad;
        }
        self::assertEqualsWithDelta($toDate * 0.10, $row['current_balance'], 0.5);
        self::assertEqualsWithDelta($year * 0.10, $row['projected_end_balance'], 0.5);
        self::assertSame('payout', $row['verdict']);
    }

    /** Die API-Doku sagt die Regel in beiden Sprachen, gleich nach der Marke (die Tests oben rechnen sie nach). */
    public function testTheApiDocsStateTheBoundary(): void
    {
        $want = ['docs/referenz/api.md' => ['Bei einem Zähler mit Verbrauch je Zeitraum der Tag nach dem Ende des spätesten Zeitraums',
                                            '(`to` + 1 Tag; ein als geschätzt erfasster Zeitraum zählt nicht)'],
                 'docs/en/referenz/api.md' => ['For a meter with consumption per period, the day after the end of the latest period',
                                               '(`to` + 1 day; a period entered as estimated does not count)']];
        foreach ($want as $file => $phrases) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);
            $pos = strpos($text, '<!-- doc-claim: period-measured-until -->');
            self::assertNotFalse($pos, "$file: Marke fehlt");
            $after = str_replace('**', '', substr($text, $pos, 600));
            foreach ($phrases as $p) self::assertStringContainsString($p, $after, $file);
        }
        // Abrechnungsjahr einer Gruppe: das Zeitraum-Mitglied zählt nicht (testAGroupWithAPeriodMemberEstimatesFromItsEarliestEnd)
        $group = ['docs/referenz/api.md' => 'Ausnahme: Ein Mitglied mit Verbrauch je Zeitraum zählt hier nicht',
                  'docs/en/referenz/api.md' => 'Exception: a member with consumption per period does not count here'];
        foreach ($group as $file => $phrase) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $file);
            $pos = strpos($text, '<!-- doc-claim: billing-group-period-member -->');
            self::assertNotFalse($pos, "$file: Marke fehlt");
            self::assertStringContainsString($phrase, str_replace('**', '', substr($text, $pos, 400)), $file);
        }
    }

    /** Einspeisung ohne Einstrahlung: das Mittel der Monate wie bisher, ohne Saldo nach Kalender (K1 ändert den Weg nicht). */
    public function testFeedInWithoutTheWeatherModelStaysTheFlatAverage(): void
    {
        $this->sun(false);
        $row = $this->card('pv_einspeisung', $this->feedIn(), '2025-08-15');
        self::assertSame('flat_average', $row['projection_method']);
        self::assertArrayNotHasKey('measured_until', $row);
    }
}
