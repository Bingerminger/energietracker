<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.14.0 (Paket D2, E19) — Saldo am Vertragsende: Ein beendeter Vertrag ohne gebuchte Schlussrechnung rechnet seinen Saldo
 * seit der letzten Abrechnung bis zum Vertragsende, also im Abrechnungsjahr, in das sein Ende fällt (ab dessen Beginn bzw. ab
 * dem Tag nach seiner letzten gebuchten Rechnung). So hat er ihn in der laufenden Periode gerechnet, und so bleibt er stehen.
 * Bis v3.13 nahm er nach dem Ende der Periode die ganze Laufzeit ab der ersten Ablesung: Der Saldo sprang ohne neue Daten,
 * beim Wechsel zu einem anderen Versorger schon am Tag danach, beim selben Versorger zum Jahreswechsel.
 *
 * Grundlage: § 40b Abs. 1 EnWG (Abrechnung in Zeitabschnitten, die ein Jahr nicht überschreiten dürfen; Abschlussrechnung
 * bei Beendigung des Lieferverhältnisses), § 40c Abs. 2 EnWG (Abschlussrechnung binnen sechs Wochen nach dem Ende). Belegt an
 * echten Schlussrechnungen: Sie schließen am Tag nach dem Ende der letzten Jahresrechnung an (E19).
 *
 * Erfunden, von Hand: Strom, Ablesung an jedem Monatsersten von 01.01.2025 bis 01.03.2027, 150 kWh je Monat. Vertrag A
 * (Stadtwerk Nord) 01.01.2025 bis 30.11.2026 ohne Verlängerung, 30 ct/kWh, 10 € Grundpreis, 50 € Abschlag im Monat. Folgevertrag
 * ab 01.12.2026, Abrechnungsjahr ab 01.01. Tageskonvention: Eine Ablesung am Tag D zählt bis D − 1.
 *   Abrechnungsjahr 2026 (01.01. bis 30.11.): 11 × 150 = 1.650 kWh × 0,30 € = 495,00 € + 11 × 10 € = 605,00 €
 *                                             − 11 × 50 € = 550,00 €  →  Saldo 55,00 € (Nachzahlung)
 *   bis v3.13 nach dem Ende, ganze Laufzeit: 23 × 150 = 3.450 kWh × 0,30 € = 1.035,00 € + 230,00 € − 1.150,00 € = 115,00 €
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(BillingPeriodService::class)]
final class EndedContractBillingYearTest extends McpHouseholdTestCase
{
    /** Die Felder des Saldos, die nach dem Ende stehen bleiben. */
    private const SALDO = ['balance_from', 'current_balance', 'projected_end_balance', 'verdict', 'advance_paid', 'cost_to_date',
        'energy_cost_to_date', 'base_to_date', 'actual_kwh', 'actual_cost', 'months_actual', 'special_payment_net', 'balance_measured'];

    private function home(string $successor = 'Stadtwerk Süd', string $start = '2025-01-01'): array
    {
        $this->meters('strom', ['m_w' => 'Wohnung']);
        $this->counters('strom', ['m_w' => self::monthly('2025-01', '2027-03', 150.0)]);
        $this->contract('m_w', 'Stadtwerk Nord', $start, '2026-11-30', 30.0, 10.0, 50.0);
        $this->contract('m_w', $successor, '2026-12-01', null, 32.0, 12.0, 60.0);
        return $this->meters->get('strom', 'm_w');
    }

    private function contract(?string $meter, string $provider, string $start, ?string $end, float $ct, float $base, float $advance, ?string $group = null): array
    {
        return $this->contracts->create('strom', ['meter_id' => $meter, 'meter_group_id' => $group, 'provider' => $provider, 'start' => $start, 'end' => $end,
            'auto_renews' => $end === null ? null : false,
            'working_prices' => [['from' => $start, 'ct_per_kwh' => $ct]], 'base_prices' => [['from' => $start, 'eur_per_month' => $base]],
            'advance_payments' => [['from' => $start, 'amount_eur' => $advance]]]);
    }

    /** Zeile des Vertrags mit diesem Beginn im Vertragsstatus am Stichtag. */
    private function statusOf(array $target, string $day, string $start = '2025-01-01'): array
    {
        foreach ($this->consumption->contractStatus('strom', $target, $day)['contracts'] as $c) {
            if (($c['start'] ?? '') === $start) return $c;
        }
        self::fail("Vertrag ab $start fehlt am $day");
    }

    /** Stichtage nach dem Ende: jeder 1. und 15. von Dezember 2026 bis Februar 2028. @return list<string> */
    private static function laterDays(): array
    {
        $out = [];
        for ($d = new \DateTimeImmutable('2026-12-01'); $d->format('Y-m-d') <= '2028-02-15'; $d = $d->modify('first day of next month')) {
            $out[] = $d->format('Y-m-d');
            $out[] = $d->format('Y-m-15');
        }
        return $out;
    }

    /** @return array<string, array{string}> */
    public static function successors(): array
    {
        return ['Wechsel zu einem anderen Versorger' => ['Stadtwerk Süd'], 'neuer Tarif beim selben Versorger' => ['Stadtwerk Nord']];
    }

    /**
     * Am letzten Tag (30.11.2026) erwartet die Karte 55,00 €; danach steht der Saldo an jedem Stichtag bei 55,00 €, im
     * Dezember wie im Februar und noch ein Jahr später. Bis v3.13: 115,00 € (anderer Versorger ab 01.12., derselbe ab 01.01.).
     */
    #[DataProvider('successors')]
    public function testTheBalanceStaysAtTheEndOfItsBillingYear(string $successor): void
    {
        $m = $this->home($successor);
        $last = $this->statusOf($m, '2026-11-30');
        self::assertSame([false, 55.0], [$last['is_past'], (float)$last['projected_end_balance']], 'am letzten Tag erwartet');
        foreach (self::laterDays() as $d) {
            $c = $this->statusOf($m, $d);
            self::assertTrue($c['is_past'], $d);
            self::assertSame(['2026-01-01', 55.0, 55.0, 'surcharge', 550.0, 605.0],
                [$c['balance_from'], (float)$c['current_balance'], (float)$c['projected_end_balance'], $c['verdict'], (float)$c['advance_paid'],
                 (float)$c['cost_to_date']], "Stichtag $d (bis v3.13: 115,00 €)");
            self::assertSame(55.0, (float)$c['balance_measured']['balance'], "Saldo am letzten Stand, $d");
            self::assertArrayNotHasKey('settled_until', $c);
        }
    }

    /**
     * Ansicht gegen Ansicht: Beim selben Versorger rechnet der Vertrag im Dezember noch in der laufenden Periode (alter Weg,
     * unverändert), im Februar im Abrechnungsjahr seines Endes. Alle Felder des Saldos sind gleich; anders sind nur die Felder
     * der laufenden Periode, die er im Dezember mit dem Folgevertrag teilt, und was vom Stichtag abhängt.
     */
    public function testFieldByFieldLikeInTheRunningPeriod(): void
    {
        $m = $this->home('Stadtwerk Nord');
        $dec = $this->statusOf($m, '2026-12-15');
        $feb = $this->statusOf($m, '2027-02-15');
        self::assertNotNull($dec['billing_period'], 'im Dezember noch in der laufenden Periode');
        self::assertNull($feb['billing_period'], 'im Februar außerhalb');
        $allowed = ['billing_period', 'settle_on', 'effective_end', 'settle_balance', 'settle_verdict', 'settle_range', 'settle_parts',
            'settle_measured', 'settle_today',            // die gemeinsame Abrechnung mit dem Folgevertrag in der laufenden Periode
            'days_until_end', 'measured_until', 'reading_until'];   // am Stichtag: Tage seit dem Ende, letzte Ablesung des Zählers
        foreach (array_unique(array_merge(array_keys($dec), array_keys($feb))) as $k) {
            if (in_array($k, $allowed, true)) continue;
            self::assertSame($dec[$k] ?? null, $feb[$k] ?? null, $k);
        }
        foreach (self::SALDO as $k) self::assertSame($dec[$k] ?? null, $feb[$k] ?? null, "Saldo: $k");
    }

    /**
     * Sonderzahlungen zählen wie in der laufenden Periode: eine zusätzliche Abschlagszahlung (20,00 € am 15.03.2026) ja, die
     * Nachzahlung für 2025 (40,00 € am 10.02.2026, ohne erfasste Rechnung) nicht, sie gleicht eine frühere Abrechnung aus,
     * und eine Zahlung nach dem Ende (30,00 € am 20.12.2026) nicht. 55,00 − 20,00 = 35,00 €, am letzten Tag wie danach. Bis v3.13
     * danach ab Vertragsbeginn mit allen Zahlungen: 115,00 − 20,00 − 40,00 − 30,00 = 25,00 €.
     */
    #[DataProvider('successors')]
    public function testSpecialPaymentsCountLikeInTheRunningPeriod(string $successor): void
    {
        $m = $this->home($successor);
        $all = $this->store->read('strom/contracts.json', []);
        foreach ($all as &$c) {
            if (($c['start'] ?? '') !== '2025-01-01') continue;
            $c['special_payments'] = [
                ['id' => 'sp_extra', 'date' => '2026-03-15', 'kind' => 'abschlagszahlung', 'amount_eur' => 20.0],
                ['id' => 'sp_2025', 'date' => '2026-02-10', 'kind' => 'nachzahlung_ohne', 'amount_eur' => 40.0],
                ['id' => 'sp_spaet', 'date' => '2026-12-20', 'kind' => 'abschlagszahlung', 'amount_eur' => 30.0],
            ];
        }
        unset($c);
        $this->store->write('strom/contracts.json', $all);
        self::assertSame(35.0, (float)$this->statusOf($m, '2026-11-30')['projected_end_balance'], 'am letzten Tag erwartet');
        foreach (['2026-12-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($m, $d);
            self::assertSame([35.0, -20.0], [(float)$c['current_balance'], (float)$c['special_payment_net']], $d);
            self::assertSame(['2026-03-15'], array_column($c['special_payments'], 'date'), "$d: nur die Abschlagszahlung im Zeitraum");
        }
    }

    /** Eine gebuchte Schlussrechnung (01.01. bis 30.11.2026, Nachzahlung 55,00 €) gleicht ihn aus, wie bisher: 0,00 €. */
    public function testABookedFinalBillStillSettlesTheContract(): void
    {
        $m = $this->home();
        $bills = $this->svc(BillService::class);
        $b = $bills->create('strom', ['meter_id' => 'm_w', 'kind' => 'final', 'period_from' => '2026-01-01', 'period_to' => '2026-11-30',
            'issued_on' => '2026-12-20', 'invoice' => ['result_eur' => 55.0]]);
        $bills->book('strom', (string)$b['id']);
        foreach (['2027-01-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($m, $d);
            self::assertSame(['2026-11-30', 0.0, 0.0, 'balanced'], [$c['settled_until'] ?? null, (float)$c['current_balance'],
                (float)$c['projected_end_balance'], $c['verdict']], $d);
        }
    }

    /** Karte, Abrechnungsjahr und KI („Frühere Verträge“) nennen dieselbe Zahl: 55,00 €. */
    public function testTheCardTheBillingYearAndTheAiAgree(): void
    {
        $m = $this->home();
        $c = $this->statusOf($m, '2027-02-15');
        $p = array_column($this->svc(BillingPeriodService::class)->forTarget('strom', $m, false, '2027-02-15')['periods'], null, 'from')['2026-01-01'];
        self::assertSame(['2026-11-30', 55.0], [$p['until'], (float)$p['balance']], 'Abrechnungsjahr seines Endes');
        self::assertSame((float)$p['balance'], (float)$c['current_balance'], 'Karte = Abrechnungsjahr');
        self::assertSame((float)$p['advances'], (float)$c['advance_paid'], 'Abschläge = Abrechnungsjahr');
        $ki = $this->tool('get_contracts', ['utility' => 'strom', 'include_past' => true], '2027-02-15')['targets'][0]['contracts'];
        $kiA = array_values(array_filter($ki, fn($x) => ($x['start'] ?? '') === '2025-01-01'))[0];
        self::assertEqualsWithDelta(55.0, (float)$kiA['status']['balance_today']['value'], 0.005, 'KI = Karte');
    }

    /**
     * Gruppe: HT und NT je 75 kWh im Monat, Gruppenvertrag A und Folgevertrag wie oben: derselbe Saldo 55,00 € im Dezember und
     * im Februar (bis v3.13 115,00 €).
     */
    public function testAGroupContractStaysAtTheEndOfItsBillingYear(): void
    {
        $meter = fn(string $id, string $name, string $obis) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2024-01-01',
            'active' => true, 'notes' => '', 'obis' => $obis, 'meter_group_id' => 'g_dt',
            'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0, 'removed_on' => null,
                'final_counter' => null, 'reason' => null]]];
        $this->store->write('strom/meters.json', [$meter('m_ht', 'HT', '1.8.1'), $meter('m_nt', 'NT', '1.8.2')]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2024-01-01']]);
        $this->counters('strom', ['m_ht' => self::monthly('2025-01', '2027-03', 75.0), 'm_nt' => self::monthly('2025-01', '2027-03', 75.0)]);
        $this->contract(null, 'Stadtwerk Nord', '2025-01-01', '2026-11-30', 30.0, 10.0, 50.0, 'g_dt');
        $this->contract(null, 'Stadtwerk Süd', '2026-12-01', null, 32.0, 12.0, 60.0, 'g_dt');
        $g = $this->meters->groupTarget('strom', 'g_dt');
        self::assertSame(55.0, (float)$this->statusOf($g, '2026-11-30')['projected_end_balance']);
        foreach (['2026-12-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($g, $d);
            self::assertSame(['2026-01-01', 55.0, 550.0], [$c['balance_from'], (float)$c['current_balance'], (float)$c['advance_paid']], "Gruppe $d");
        }
    }

    /** Eine erfasste, nicht gebuchte Rechnung über einen Zeitraum, an einem Vertrag. */
    private function bill(string $contractId, string $from, string $to): void
    {
        $this->svc(BillService::class)->create('strom', ['meter_id' => 'm_w', 'contract_id' => $contractId, 'period_from' => $from, 'period_to' => $to,
            'issued_on' => date('Y-m-d', (int)strtotime("$to +20 days")), 'invoice' => ['energy_kwh' => 900.0, 'amount_eur' => 300.0]]);
    }

    /**
     * Passt eine erfasste Rechnung (01.01. bis 30.06.2025, nicht gebucht) nicht zum Stichtag, gehört die angeschnittene Periode
     * danach (01.07. bis 31.12.2025) zur nächsten Rechnung: Das Jahr seines Endes ist offen ab 01.07.2025, in der laufenden
     * Periode wie danach (`open_from`). 17 × 150 kWh × 0,30 € = 765,00 € + 170,00 € − 850,00 € = 85,00 €.
     */
    public function testAfterABillThatDoesNotFitTheAnchorTheYearIsOpenFromTheDayAfterIt(): void
    {
        $m = $this->home();
        $a = array_values(array_filter($this->contracts->list('strom', 'm_w'), fn($c) => $c['start'] === '2025-01-01'))[0];
        $this->bill((string)$a['id'], '2025-01-01', '2025-06-30');
        self::assertSame(85.0, (float)$this->statusOf($m, '2026-11-30')['projected_end_balance'], 'am letzten Tag erwartet');
        foreach (['2026-12-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($m, $d);
            self::assertSame(['2025-07-01', 85.0], [$c['balance_from'], (float)$c['current_balance']], $d);
        }
    }

    /**
     * Die Rechnung eines anderen Versorgers ist nicht sein Abrechnungsjahr: A (Stadtwerk Nord) bis 30.06.2026, Folgevertrag
     * Stadtwerk Süd ab 01.07.2026, dessen Rechnung 01.03.2026 bis 28.02.2027 über das Ende von A zurückragt (erfasst, nicht
     * gebucht). A rechnet im Jahr nach dem Stichtag, in das sein Ende fällt: 01.01. bis 30.06.2026, 6 × 150 kWh × 0,30 € =
     * 270,00 € + 60,00 € − 300,00 € = 30,00 € (ab dem Beginn der fremden Rechnung wären es 20,00 €). Ebenso, wenn die fremde
     * Rechnung am Stichtag beginnt (01.01. bis 31.12.2026): dieselben 30,00 € (ab der Periode davor, 2025, wären es 90,00 €).
     */
    public function testABillOfAnotherSupplierIsNotItsBillingYear(): void
    {
        foreach ([['2026-03-01', '2027-02-28'], ['2026-01-01', '2026-12-31']] as [$from, $to]) {
            $this->store->write('strom/contracts.json', []);
            $this->store->write('strom/bills.json', []);
            $this->meters('strom', ['m_w' => 'Wohnung']);
            $this->counters('strom', ['m_w' => self::monthly('2025-01', '2027-03', 150.0)]);
            $this->contract('m_w', 'Stadtwerk Nord', '2025-01-01', '2026-06-30', 30.0, 10.0, 50.0);
            $b = $this->contract('m_w', 'Stadtwerk Süd', '2026-07-01', null, 32.0, 12.0, 60.0);
            $this->bill((string)$b['id'], $from, $to);
            $c = $this->statusOf($this->meters->get('strom', 'm_w'), '2027-03-15');
            self::assertSame(['2026-01-01', 30.0], [$c['balance_from'], (float)$c['current_balance']], "fremde Rechnung ab $from");
            self::assertArrayNotHasKey('settled_until', $c);
        }
    }

    /**
     * Die Rechnung desselben Versorgers an einem anderen Vertrag ist sein Abrechnungsjahr (wie settledBy): A bis 30.06.2026,
     * Folgevertrag desselben Versorgers ab 01.07.2026, die Rechnung 01.07.2025 bis 30.06.2026 am Folgevertrag erfasst (nicht
     * gebucht). A rechnet ab ihrem Beginn: 12 × 150 kWh × 0,30 € = 540,00 € + 120,00 € − 600,00 € = 60,00 € (als fremde Rechnung
     * wären es 30,00 € ab 01.01.2026).
     */
    public function testABillOfTheSameSupplierIsItsBillingYear(): void
    {
        $this->meters('strom', ['m_w' => 'Wohnung']);
        $this->counters('strom', ['m_w' => self::monthly('2025-01', '2027-03', 150.0)]);
        $this->contract('m_w', 'Stadtwerk Nord', '2025-01-01', '2026-06-30', 30.0, 10.0, 50.0);
        $b = $this->contract('m_w', 'Stadtwerk Nord', '2026-07-01', null, 32.0, 12.0, 60.0);
        $this->bill((string)$b['id'], '2025-07-01', '2026-06-30');
        $c = $this->statusOf($this->meters->get('strom', 'm_w'), '2027-02-15');
        self::assertSame(['2025-07-01', 60.0], [$c['balance_from'], (float)$c['current_balance']]);
    }

    /**
     * Beginnt der Vertrag im Abrechnungsjahr seines Endes (01.03.2026), bleibt sein Beginn der Beginn, wie bisher:
     * 9 × 150 kWh × 0,30 € = 405,00 € + 90,00 € − 450,00 € = 45,00 €.
     */
    public function testAContractThatBeganInItsLastBillingYearKeepsItsStart(): void
    {
        $m = $this->home('Stadtwerk Süd', '2026-03-01');
        foreach (['2026-12-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($m, $d, '2026-03-01');
            self::assertSame(['2026-03-01', 45.0], [$c['balance_from'], (float)$c['current_balance']], $d);
        }
    }

    /**
     * Eine Belieferung zwischen zwei Lieferantenwechseln ist bis 400 Tage eine Periode (BillingPeriodService::
     * SWITCH_PERIOD_MAX_DAYS, wie die Schlussrechnung des Versorgers): Vertrag 15.11.2025 bis 30.11.2026, 381 Tage. Der Saldo
     * bleibt dort, wo er in der laufenden Periode stand (Frage D2-F1: kein Deckel bei einem Jahr, sonst spränge er am 01.12.):
     *   November 2025: 16/30 × 150 = 80 kWh, Dezember 2025 bis November 2026: 1.800 kWh; 1.880 kWh × 0,30 € = 564,00 €
     *   Grundpreis 10 € × (16/30 + 12) = 125,33 €, Abschläge 50 € × (16/30 + 12) = 626,67 €  →  62,66 €
     */
    public function testADeliveryBetweenTwoSwitchesKeepsItsWholePeriod(): void
    {
        $this->meters('strom', ['m_w' => 'Wohnung']);
        $this->counters('strom', ['m_w' => self::monthly('2025-01', '2027-03', 150.0)]);
        $this->contract('m_w', 'Stadtwerk West', '2024-01-01', '2025-11-14', 28.0, 9.0, 45.0);
        $this->contract('m_w', 'Stadtwerk Nord', '2025-11-15', '2026-11-30', 30.0, 10.0, 50.0);
        $this->contract('m_w', 'Stadtwerk Süd', '2026-12-01', null, 32.0, 12.0, 60.0);
        $m = $this->meters->get('strom', 'm_w');
        self::assertSame(62.66, (float)$this->statusOf($m, '2026-11-30', '2025-11-15')['projected_end_balance']);
        foreach (['2026-12-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($m, $d, '2025-11-15');
            self::assertSame(['2025-11-15', 62.66, 626.67], [$c['balance_from'], (float)$c['current_balance'], (float)$c['advance_paid']], $d);
        }
    }

    /**
     * Ein Zähler mit Verbrauch je Zeitraum hat kein Abrechnungsjahr: Dort rechnet ein früherer Vertrag weiter ab dem ersten
     * Zeitraum (Paket N) über die ganze Laufzeit, wie ein laufender Vertrag dort auch, und springt so am Ende nicht: 115,00 €
     * im Dezember wie im Februar (unverändert seit N).
     */
    public function testAPeriodMeterKeepsItsWay(): void
    {
        $this->meters('strom', ['m_p' => 'Laut Portal'], ['m_p' => ['capture' => 'period']]);
        $rows = [];
        for ($d = new \DateTimeImmutable('2025-01-01'), $i = 0; $d->format('Y-m-d') <= '2027-02-01'; $d = $d->modify('first day of next month'), $i++) {
            $rows[] = ['id' => sprintf('p_d2_%02d', $i), 'meter_id' => 'm_p', 'from' => $d->format('Y-m-d'), 'to' => $d->format('Y-m-t'),
                'value' => 150.0, 'value_unit' => 'consumption', 'is_estimated' => false, 'source' => 'manual', 'note' => ''];
        }
        $this->store->write('strom/periods.json', $rows);
        $this->counters('strom', []);
        $this->contract('m_p', 'Stadtwerk Nord', '2025-01-01', '2026-11-30', 30.0, 10.0, 50.0);
        $this->contract('m_p', 'Stadtwerk Süd', '2026-12-01', null, 32.0, 12.0, 60.0);
        $m = $this->meters->get('strom', 'm_p');
        foreach (['2026-12-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($m, $d);
            self::assertSame(['2025-01-01', 115.0], [$c['balance_from'], (float)$c['current_balance']], $d);
        }
    }

    /**
     * Rand-Haushalt (tests/fixtures/edge-household): Gas A und Strom A enden am 14.05.2026 ohne Folgevertrag und ohne gebuchte
     * Schlussrechnung. Am 01.11.2026 rechnen sie in der laufenden Periode 2026, am 01.01. und 15.02.2027 im Abrechnungsjahr
     * ihres Endes: dieselben Zahlen. Bis v3.13 sprangen sie zum Jahreswechsel auf die ganze Laufzeit seit dem Einzug 2023.
     */
    public function testTheEdgeHouseholdKeepsItsEndedContractsOverTheTurnOfTheYear(): void
    {
        $this->edge();
        foreach (['gas' => 'm_gas_a', 'strom' => 'm_strom_a'] as $u => $mid) {
            $m = $this->meters->get($u, $mid);
            $at = fn(string $d) => $this->consumption->contractStatus($u, $m, $d)['contracts'][0];
            $nov = $at(self::EDGE_TODAY);
            self::assertTrue($nov['is_past'] && $nov['billing_period'] !== null, "$u: im November in der laufenden Periode");
            foreach (['2027-01-01', '2027-02-15'] as $d) {
                $c = $at($d);
                self::assertNull($c['billing_period'], "$u $d");
                foreach (['balance_from', 'current_balance', 'projected_end_balance', 'advance_paid', 'cost_to_date', 'actual_kwh'] as $k) {
                    self::assertSame($nov[$k], $c[$k], "$u $d: $k");
                }
            }
        }
    }

    /** Eine Analyse-Zäsur am Zähler m_w. */
    private function cut(string $date): void
    {
        $all = $this->store->read('strom/meters.json', []);
        $all[0]['baseline_events'] = [['date' => $date, 'label' => 'Neue Geräte']];
        $this->store->write('strom/meters.json', $all);
    }

    /**
     * v3.14.0 (Paket D2, W2-19) — Eine Zäsur trennt die Auswertung, nicht das Geld, auch beim laufenden Vertrag: Vertrag seit
     * 01.01.2025, 150 kWh im Monat, Zäsur 01.05.2026, Stichtag 20.11.2026. Der Saldo zählt ab 01.01.2026 wie ohne Zäsur:
     * Abschläge 11 × 50 € = 550 €, gemessen bis 01.11. 1.500 kWh × 0,30 € + 100 € − 500 € = 50,00 €. Bis dahin ab der Zäsur:
     * 14,22 € heute statt 34,22 €. Die Schätzung der Tage danach und die Auswertung bleiben an der Zäsur.
     * v3.14.0 (Korrektur vor dem Release) — die Abrechnungsjahre ebenso: ab der ersten Ablesung 01.01.2025 (bis dahin ab der
     * Zäsur 01.05.2026), das laufende Jahr mit demselben gemessenen Saldo wie die Karte.
     */
    public function testACutInTheRunningYearDoesNotMoveTheBalanceOfARunningContract(): void
    {
        $this->meters('strom', ['m_w' => 'Wohnung']);
        $this->counters('strom', ['m_w' => self::monthly('2025-01', '2027-03', 150.0)]);
        $this->contract('m_w', 'Stadtwerk Nord', '2025-01-01', null, 30.0, 10.0, 50.0);
        $plain = $this->statusOf($this->meters->get('strom', 'm_w'), '2026-11-20');
        $this->cut('2026-05-01');
        $m = $this->meters->get('strom', 'm_w');
        $c = $this->statusOf($m, '2026-11-20');
        self::assertSame(['2026-01-01', '2026-01-01', 550.0], [$c['balance_from'], $c['billing_period']['from'], (float)$c['advance_paid']],
            'ab dem Beginn des Abrechnungsjahrs, nicht ab der Zäsur (bis dahin 01.05.2026)');
        self::assertSame(50.0, (float)$c['balance_measured']['balance'], 'gemessen bis 01.11.');
        self::assertSame($plain['balance_measured'], $c['balance_measured'], 'das Gemessene wie ohne Zäsur');
        self::assertSame(34.22, (float)$c['current_balance'], 'heute, mit der Schätzung nach der Zäsur (bis dahin 14,22 €)');
        $periods = $this->svc(BillingPeriodService::class)->forTarget('strom', $m, false, '2026-11-20')['periods'];
        self::assertSame(['2025-01-01', '2026-01-01'], array_column($periods, 'from'), 'die Abrechnungsjahre beginnen nicht an der Zäsur');
        self::assertSame(50.0, (float)$periods[1]['balance'], 'das laufende Jahr wie die Karte');
        // die Zusage der API-Referenz (DE und EN, `doc-claim: money-without-cut`)
        $claim = function (string $rel): string {
            $doc = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . "/$rel"));
            $a = strpos($doc, '<!-- doc-claim: money-without-cut -->');
            self::assertNotFalse($a, "$rel: Markierung fehlt");
            return substr($doc, $a, (int)strpos($doc, '<!-- /doc-claim -->', $a) - $a);
        };
        self::assertTrue(str_contains($claim('docs/referenz/api.md'), 'ebenso die Abrechnungsperioden'), 'DE');
        self::assertTrue(str_contains($claim('docs/en/referenz/api.md'), 'so do the billing periods'), 'EN');
    }

    /**
     * Restfall aus D2 entfällt (W2-19): Zäsur 01.05.2026 im letzten Abrechnungsjahr eines Vertrags, der am 30.11.2026 endet.
     * Am letzten Tag und danach zählt der Saldo ab 01.01.2026; nach dem Ende 55,00 € wie ohne Zäsur. Bis dahin rechnete der
     * laufende Vertrag ab der Zäsur und sprang nach dem Ende einmal auf den Beginn des Jahres.
     */
    public function testACutInTheLastYearDoesNotLetTheBalanceJumpAtTheEnd(): void
    {
        $m = $this->home();
        $this->cut('2026-05-01');
        $m = $this->meters->get('strom', 'm_w');
        $last = $this->statusOf($m, '2026-11-30');
        self::assertSame(['2026-01-01', 550.0], [$last['balance_from'], (float)$last['advance_paid']], 'am letzten Tag');
        foreach (['2026-12-15', '2027-02-15'] as $d) {
            $c = $this->statusOf($m, $d);
            self::assertSame(['2026-01-01', 550.0, 55.0], [$c['balance_from'], (float)$c['advance_paid'], (float)$c['current_balance']], $d);
        }
    }

    /** Die Zusage der API-Referenz (DE und EN, `doc-claim: ended-contract-window`) und die Legende der früheren Verträge. */
    public function testTheDocsAndTheLegendStateTheRule(): void
    {
        $root = dirname(__DIR__, 3);
        $flat = fn(string $rel) => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$rel"));
        $claim = function (string $doc): string {
            $a = strpos($doc, '<!-- doc-claim: ended-contract-window -->');
            self::assertNotFalse($a, 'Markierung fehlt');
            return substr($doc, $a, (int)strpos($doc, '<!-- /doc-claim -->', $a) - $a);
        };
        $de = $claim($flat('docs/referenz/api.md'));
        $en = $claim($flat('docs/en/referenz/api.md'));
        foreach (['im **Abrechnungsjahr, in das sein Ende fällt**', 'Die Jahre davor gelten als abgerechnet', 'Sonderzahlungen zählen wie in der laufenden Periode',
                  'Die Rechnung eines anderen Versorgers ist nicht sein Abrechnungsjahr', 'eine Analyse-Zäsur verschiebt den Beginn nicht',
                  'Ein Zähler mit Verbrauch je Zeitraum hat kein Abrechnungsjahr'] as $s) self::assertStringContainsString($s, $de, "DE: $s");
        foreach (['in the **billing year its end falls in**', 'The years before count as settled', 'Special payments count as in the running period',
                  'A bill of another supplier is not its billing year', 'a baseline cut does not move the start',
                  'A meter with consumption per period has no billing year'] as $s) self::assertStringContainsString($s, $en, "EN: $s");
        // die Anleitung zur Jahresabrechnung sagt dasselbe
        self::assertStringContainsString('**im Abrechnungsjahr, in das sein Ende fällt**', $flat('docs/anleitungen/jahresabrechnung.md'));
        self::assertStringContainsString('**in the billing year its end falls in**', $flat('docs/en/anleitungen/jahresabrechnung.md'));
        $legend = fn(string $lang) => (string)(json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true)['utility']['contractsTable']['pastLegend'] ?? '');
        self::assertStringContainsString('im Abrechnungsjahr seines Endes', $legend('de'));
        self::assertStringContainsString('in the billing year of its end', $legend('en'));
    }
}
