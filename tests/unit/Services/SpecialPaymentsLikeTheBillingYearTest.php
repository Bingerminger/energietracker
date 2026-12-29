<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (GitHub #114, E74) — Sonderzahlungen im Saldo eines Vertrags wie im Abrechnungsjahr: In der laufenden
 * Abrechnungsperiode und im Abrechnungsjahr seines Endes zählen nur zusätzliche Abschlagszahlungen bis zum Vertragsende.
 * Rück- und Nachzahlungen zählen nie, Zahlungen nach dem Ende nicht. Bis v3.14 galt das nur, wenn der Vertrag vor seiner
 * Periode begann („angeschnitten“). Ein Vertrag, der mit seiner Periode oder in ihr beginnt, zählte alle Sonderzahlungen:
 * Die Karte lag um sie neben dem Abrechnungsjahr derselben Seite, im Saldo heute, im Saldo am letzten Stand und im Verlauf.
 *
 * Erfunden, von Hand: Strom, Ablesung an jedem Monatsersten, 150 kWh je Monat, Abrechnungsjahr ab 01.01. Eine Ablesung am
 * Tag D zählt bis D − 1, eine Abschlagsrate am Tag D gehört zum Zeitraum ab D.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(BillingPeriodService::class)]
final class SpecialPaymentsLikeTheBillingYearTest extends McpHouseholdTestCase
{
    /** @param list<array<string,mixed>> $special */
    private function contract(string $provider, string $start, ?string $end, float $ct, float $base, float $advance, array $special = []): array
    {
        return $this->contracts->create('strom', ['meter_id' => 'm_w', 'provider' => $provider, 'start' => $start, 'end' => $end,
            'auto_renews' => $end === null ? null : false,
            'working_prices' => [['from' => $start, 'ct_per_kwh' => $ct]], 'base_prices' => [['from' => $start, 'eur_per_month' => $base]],
            'advance_payments' => [['from' => $start, 'amount_eur' => $advance]], 'special_payments' => $special]);
    }

    private function meter(string $until = '2027-03'): array
    {
        $this->meters('strom', ['m_w' => 'Wohnung']);
        $this->counters('strom', ['m_w' => self::monthly('2025-01', $until, 150.0)]);
        return $this->meters->get('strom', 'm_w');
    }

    /** Zeile des Vertrags mit diesem Beginn im Vertragsstatus am Stichtag. */
    private function statusOf(string $day, string $start): array
    {
        foreach ($this->consumption->contractStatus('strom', $this->meters->get('strom', 'm_w'), $day)['contracts'] as $c) {
            if (($c['start'] ?? '') === $start) return $c;
        }
        self::fail("Vertrag ab $start fehlt am $day");
    }

    /** Abrechnungsjahr mit diesem Beginn am Stichtag. */
    private function periodOf(string $day, string $from): array
    {
        $p = array_column($this->svc(BillingPeriodService::class)->forTarget('strom', $this->meters->get('strom', 'm_w'), false, $day)['periods'], null, 'from');
        self::assertArrayHasKey($from, $p, "Abrechnungsjahr ab $from am $day");
        return $p[$from];
    }

    /** Vertragszeile der KI („Verträge“) mit diesem Beginn. */
    private function aiOf(string $day, string $start): array
    {
        $ki = $this->tool('get_contracts', ['utility' => 'strom', 'include_past' => true], $day)['targets'][0]['contracts'];
        return array_values(array_filter($ki, fn($x) => ($x['start'] ?? '') === $start))[0];
    }

    /**
     * Beendet, begann im Abrechnungsjahr seines Endes, ohne gebuchte Schlussrechnung. Vertrag A (Stadtwerk Nord)
     * 01.03. bis 30.11.2026 zwischen zwei Lieferantenwechseln (davor Stadtwerk West, danach Stadtwerk Süd): Sein
     * Abrechnungsjahr ist 01.03. bis 30.11.2026. 30 ct/kWh, Grundpreis 10 €, Abschlag 50 € im Monat. Sonderzahlungen:
     * Rückzahlung 80 € am 10.04.2026 (Ausgleich einer früheren Rechnung), zusätzliche Abschlagszahlung 5 € am 15.06.2026.
     *   9 × 150 kWh × 0,30 € = 405,00 € + 9 × 10 € = 495,00 € − 9 × 50 € = 450,00 € → 45,00 € − 5,00 € = 40,00 € (Nachzahlung)
     *   bis v3.14 mit der Rückzahlung: 45,00 − 5,00 + 80,00 = 120,00 €
     */
    private function endedHome(array $special): void
    {
        $this->meter();
        $this->contract('Stadtwerk West', '2025-01-01', '2026-02-28', 28.0, 9.0, 45.0);
        $this->contract('Stadtwerk Nord', '2026-03-01', '2026-11-30', 30.0, 10.0, 50.0, $special);
        $this->contract('Stadtwerk Süd', '2026-12-01', null, 32.0, 12.0, 60.0);
    }

    public function testAnEndedContractThatBeganInItsLastBillingYearCountsNoRefund(): void
    {
        $this->endedHome([
            ['id' => 'sp_r', 'date' => '2026-04-10', 'kind' => 'rueckzahlung_ohne', 'amount_eur' => 80.0, 'note' => 'Ausgleich'],
            ['id' => 'sp_a', 'date' => '2026-06-15', 'kind' => 'abschlagszahlung', 'amount_eur' => 5.0],
        ]);
        // am letzten Tag (30.11., laufende Periode) erwartet, danach (Abrechnungsjahr seines Endes) der Saldo selbst
        foreach (['2026-11-30' => 'projected_end_balance', '2027-02-15' => 'current_balance'] as $d => $field) {
            $c = $this->statusOf($d, '2026-03-01');
            self::assertSame(['2026-03-01', 40.0, -5.0], [$c['balance_from'], (float)$c[$field], (float)$c['special_payment_net']],
                "$d, $field (bis v3.14: 120,00 €)");
            self::assertSame(['2026-06-15'], array_column($c['special_payments'], 'date'), "$d: nur die Abschlagszahlung");
            self::assertSame(-5.0, (float)$c['balance_measured']['special_net'], "$d: Saldo am letzten Stand");
        }
    }

    /**
     * Karte, Abrechnungsjahr und KI nennen dieselbe Zahl. Am 30.11.2026 reichen die Stände bis 01.11. (Saldo am letzten
     * Stand): 8 × 150 kWh × 0,30 € = 360,00 € + 80,00 € − 400,00 € − 5,00 € = 35,00 €. Danach bis zum Ende: 40,00 €.
     */
    public function testTheCardTheBillingYearAndTheAiAgreeForTheEndedContract(): void
    {
        $this->endedHome([
            ['id' => 'sp_r', 'date' => '2026-04-10', 'kind' => 'rueckzahlung_ohne', 'amount_eur' => 80.0],
            ['id' => 'sp_a', 'date' => '2026-06-15', 'kind' => 'abschlagszahlung', 'amount_eur' => 5.0],
        ]);
        foreach (['2026-11-30' => [35.0, 'balance_measured'], '2027-02-15' => [40.0, 'balance_today']] as $d => [$want, $ai]) {
            $p = $this->periodOf($d, '2026-03-01');
            self::assertSame(['2026-11-30', $want, 5.0], [$p['until'], (float)$p['balance'], (float)$p['special']['extra_advances']], "Abrechnungsjahr $d");
            $c = $this->statusOf($d, '2026-03-01');
            $card = $ai === 'balance_today' ? (float)$c['current_balance'] : (float)$c['balance_measured']['balance'];
            self::assertSame((float)$p['balance'], $card, "Karte = Abrechnungsjahr, $d");
            self::assertEqualsWithDelta($want, (float)$this->aiOf($d, '2026-03-01')['status'][$ai]['value'], 0.005, "KI = Karte, $d");
        }
    }

    /**
     * Zahlungen nach dem Ende zählen nicht: Nachzahlung 30 € und Abschlagszahlung 15 € am 20.12.2026 (bei Stadtwerk Nord
     * eingetragen). Es bleibt 40,00 €; bis v3.14 45,00 − 5,00 − 30,00 − 15,00 = −5,00 € (Guthaben statt Nachzahlung).
     */
    public function testPaymentsAfterTheEndDoNotCount(): void
    {
        $this->endedHome([
            ['id' => 'sp_a', 'date' => '2026-06-15', 'kind' => 'abschlagszahlung', 'amount_eur' => 5.0],
            ['id' => 'sp_n', 'date' => '2026-12-20', 'kind' => 'nachzahlung_ohne', 'amount_eur' => 30.0],
            ['id' => 'sp_s', 'date' => '2026-12-20', 'kind' => 'abschlagszahlung', 'amount_eur' => 15.0],
        ]);
        foreach (['2026-11-30' => 'projected_end_balance', '2027-02-15' => 'current_balance'] as $d => $field) {
            $c = $this->statusOf($d, '2026-03-01');
            self::assertSame([40.0, 'surcharge', -5.0], [(float)$c[$field], $c['verdict'], (float)$c['special_payment_net']], "$d, $field (bis v3.14: −5,00 €)");
        }
    }

    /**
     * Laufend, beginnt genau mit seiner Periode: Vertrag N (Stadtwerk Nord) ab 01.01.2026, unbefristet, 30 ct/kWh, 10 €,
     * 50 €; heute 13.11.2026, letzte Ablesung 01.11.2026. Sonderzahlungen: Rückzahlung 100 € am 10.02. und Nachzahlung 30 € am
     * 10.03. (Ausgleich früherer Rechnungen), zusätzliche Abschlagszahlung 20 € am 15.06.2026.
     *   Saldo am letzten Stand (01.01. bis 31.10.): 10 × 150 kWh × 0,30 € = 450,00 € + 10 × 10 € = 550,00 € − 10 × 50 € = 500,00 €
     *   − 20,00 € = 30,00 € (Nachzahlung); bis v3.14 + 100,00 − 30,00 − 20,00 = 100,00 €
     */
    private function runningHome(): void
    {
        $this->meter('2026-11');
        $this->contract('Stadtwerk Nord', '2026-01-01', null, 30.0, 10.0, 50.0, [
            ['id' => 'sp_r', 'date' => '2026-02-10', 'kind' => 'rueckzahlung_ohne', 'amount_eur' => 100.0],
            ['id' => 'sp_n', 'date' => '2026-03-10', 'kind' => 'nachzahlung_ohne', 'amount_eur' => 30.0],
            ['id' => 'sp_a', 'date' => '2026-06-15', 'kind' => 'abschlagszahlung', 'amount_eur' => 20.0],
        ]);
    }

    public function testARunningContractThatStartsWithItsPeriodCountsOnlyTheExtraPayment(): void
    {
        $this->runningHome();
        $c = $this->statusOf(self::DAY, '2026-01-01');
        self::assertSame(['2026-01-01', '2026-01-01'], [$c['balance_from'], $c['billing_period']['open_from']], 'beginnt genau mit der Periode');
        self::assertSame([-20.0, 0.0, 0.0, 1], [(float)$c['special_payment_net'], (float)$c['special_refund_total'],
            (float)$c['special_surcharge_total'], $c['special_payments_count']], 'Saldo heute: nur die Abschlagszahlung');
        $m = $c['balance_measured'];
        self::assertSame(['2026-11-01', 550.0, 500.0, -20.0, 30.0], [$m['until'], (float)$m['cost'], (float)$m['advance'], (float)$m['special_net'],
            (float)$m['balance']], 'Saldo am letzten Stand (bis v3.14: 100,00 €)');
        // die Werkstatt übernimmt Saldo und erwarteten Saldo aus der Karte (ScenarioService::billingFromStatus)
        $w = \Energietracker\Services\ScenarioService::billingFromStatus([$c], [], [], [], self::DAY);
        self::assertSame([(float)$c['current_balance'], (float)$c['projected_end_balance']], [(float)$w['balance_so_far'], (float)$w['base_end_balance']],
            'Werkstatt = Karte');
    }

    /** Der Verlauf rechnet wie die Karte: Sein letzter Punkt ist der erwartete Saldo, im Februar zählt nur der Abschlag. */
    public function testThePathOfTheRunningContractCountsTheSamePayments(): void
    {
        $this->runningHome();
        $c = $this->statusOf(self::DAY, '2026-01-01');
        $path = array_column($c['balance_path'], null, 'ym');
        self::assertEqualsWithDelta((float)$c['projected_end_balance'], (float)end($c['balance_path'])['balance'], 0.02, 'letzter Punkt = erwarteter Saldo');
        self::assertEqualsWithDelta(50.0, (float)$path['2026-02']['paid'] - (float)$path['2026-01']['paid'], 0.01, 'Februar: Abschlag, keine Rückzahlung');
        self::assertEqualsWithDelta(70.0, (float)$path['2026-06']['paid'] - (float)$path['2026-05']['paid'], 0.01, 'Juni: Abschlag und Abschlagszahlung');
    }

    /** Karte (am letzten Stand), Abrechnungsjahr und KI: 30,00 €. */
    public function testTheCardTheBillingYearAndTheAiAgreeForTheRunningContract(): void
    {
        $this->runningHome();
        $p = $this->periodOf(self::DAY, '2026-01-01');
        $c = $this->statusOf(self::DAY, '2026-01-01');
        self::assertSame([30.0, 20.0], [(float)$p['balance'], (float)$p['special']['extra_advances']], 'Abrechnungsjahr 2026 bis zur letzten Ablesung');
        self::assertSame((float)$p['balance'], (float)$c['balance_measured']['balance'], 'Karte = Abrechnungsjahr');
        $ai = $this->aiOf(self::DAY, '2026-01-01')['status'];
        self::assertEqualsWithDelta(30.0, (float)$ai['balance_measured']['value'], 0.005, 'KI: Saldo am letzten Stand');
        self::assertEqualsWithDelta((float)$c['current_balance'], (float)$ai['balance_today']['value'], 0.005, 'KI: Saldo heute wie die Karte');
    }

    /**
     * Laufend, beginnt in seiner Periode (neuer Tarif beim selben Versorger, die Periode läuft weiter): Vertrag W (Stadtwerk
     * Nord) 01.01.2025 bis 31.03.2026, 28 ct/kWh, 9 €, 45 €; Vertrag N (Stadtwerk Nord) ab 01.04.2026, 30 ct/kWh, 10 €, 50 €.
     * An N eingetragen: Nachzahlung 40 € am 10.05.2026 (die Rechnung für 2025), Abschlagszahlung 10 € am 01.07.2026.
     *   W 2026: 3 × 150 kWh × 0,28 € = 126,00 € + 27,00 € − 135,00 € = 18,00 €
     *   N bis zum letzten Stand: 7 × 150 kWh × 0,30 € = 315,00 € + 70,00 € − 350,00 € − 10,00 € = 25,00 € (bis v3.14 −15,00 €)
     *   Abrechnungsjahr 2026: 538,00 € − 485,00 € − 10,00 € = 43,00 € = 18,00 + 25,00
     */
    public function testARunningContractThatStartsInsideItsPeriodCountsNoSurcharge(): void
    {
        $this->meter('2026-11');
        $this->contract('Stadtwerk Nord', '2025-01-01', '2026-03-31', 28.0, 9.0, 45.0);
        $this->contract('Stadtwerk Nord', '2026-04-01', null, 30.0, 10.0, 50.0, [
            ['id' => 'sp_n', 'date' => '2026-05-10', 'kind' => 'nachzahlung_ohne', 'amount_eur' => 40.0],
            ['id' => 'sp_a', 'date' => '2026-07-01', 'kind' => 'abschlagszahlung', 'amount_eur' => 10.0],
        ]);
        $n = $this->statusOf(self::DAY, '2026-04-01');
        $w = $this->statusOf(self::DAY, '2025-01-01');
        self::assertSame(['2026-04-01', '2026-01-01'], [$n['balance_from'], $n['billing_period']['open_from']], 'beginnt in der Periode');
        self::assertSame([-10.0, ['2026-07-01']], [(float)$n['special_payment_net'], array_column($n['special_payments'], 'date')]);
        self::assertSame([-10.0, 25.0], [(float)$n['balance_measured']['special_net'], (float)$n['balance_measured']['balance']], 'N am letzten Stand');
        self::assertSame(18.0, (float)$w['current_balance'], 'W bis zu seinem Ende');
        $p = $this->periodOf(self::DAY, '2026-01-01');
        self::assertSame(43.0, (float)$p['balance'], 'Abrechnungsjahr 2026');
        self::assertSame((float)$p['balance'], round((float)$w['current_balance'] + (float)$n['balance_measured']['balance'], 2), 'Abrechnungsjahr = beide Karten');
    }

    /**
     * Der Hinweis unter „Verträge & Abschläge“ (`utility.contractsTable.hint`) nennt die Regel in allen sieben Sprachen, mit
     * dem Wort für das Abrechnungsjahr, das die App selbst führt (`dashboard.kpi.costPeriod`, Lektion 113). Bis v3.14 sagte
     * er nur „Beide gehen in den Saldo ein.“
     */
    public function testTheHintUnderTheContractsTableStatesTheRule(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $l) {
            $cat = json_decode((string)file_get_contents("$root/public/locales/$l.json"), true);
            $hint = (string)$cat['utility']['contractsTable']['hint'];
            self::assertSame(1, preg_match('/\(([^)]+)\)/u', (string)$cat['dashboard']['kpi']['costPeriod'], $m), "$l: Begriff");
            self::assertStringContainsString(mb_strtolower($m[1]), mb_strtolower($hint), "$l: Abrechnungsjahr im Hinweis");
        }
        $de = json_decode((string)file_get_contents("$root/public/locales/de.json"), true)['utility']['contractsTable']['hint'];
        $en = json_decode((string)file_get_contents("$root/public/locales/en.json"), true)['utility']['contractsTable']['hint'];
        self::assertStringContainsString('in einem Abrechnungsjahr nur Abschlagszahlungen; Rück- und Nachzahlungen gleichen eine frühere Abrechnung aus.', $de);
        self::assertStringContainsString('Within a billing year only extra advance payments count among the special payments', $en);
    }

    /**
     * v3.15.1 (#159) — Die Anleitung zur Jahresabrechnung sagt, was nach dem Buchen von Hand dasteht: Das Ergebnis des beendeten Vertrags
     * bleibt (40,00 € Nachzahlung), daneben der Vermerk; bei einem anderen Betrag „teilweise“. Bis v3.15.0 versprach sie „bei null“.
     */
    public function testTheAnnualBillGuideSaysThatTheResultStays(): void
    {
        foreach ([[40.0, true], [41.0, false]] as [$paid, $full]) {
            $this->endedHome([['id' => 'sp_a', 'date' => '2026-06-15', 'kind' => 'abschlagszahlung', 'amount_eur' => 5.0],
                ['id' => 'sp_n', 'date' => '2026-12-20', 'kind' => 'nachzahlung_ohne', 'amount_eur' => $paid]]);
            $c = $this->statusOf('2027-02-15', '2026-03-01');
            self::assertSame(40.0, (float)$c['current_balance'], 'das Ergebnis bleibt');
            self::assertSame([$full, $paid, 40.0], [$c['settled_by_hand']['full'], (float)$c['settled_by_hand']['amount'], (float)$c['settled_by_hand']['of']]);
            $this->store->write('strom/contracts.json', []);
        }
        $root = dirname(__DIR__, 3);
        $flat = fn(string $rel): string => (string)preg_replace('/\s+/', ' ', (string)file_get_contents("$root/$rel"));
        foreach (['de' => ['docs/anleitungen/jahresabrechnung.md', 'docs/verstehen/10-sonderzahlungen.md', '**Das Ergebnis des alten Vertrags bleibt stehen.**',
                      '**Den laufenden Saldo ändert die Rückzahlung nicht:**', ['steht danach bei null', 'Der Saldo verrechnet das Guthaben', 'Der Saldo verbucht das Guthaben']],
                  'en' => ['docs/en/anleitungen/jahresabrechnung.md', 'docs/en/verstehen/10-sonderzahlungen.md', '**The result of the old contract stays.**',
                      '**The refund does not change the current balance:**', ['balance is then at zero', 'The balance settles the credit', 'The balance books the credit']]]
                 as $l => [$guide, $basics, $stays, $running, $old]) {
            $text = $flat($guide);
            self::assertStringContainsString($stays, $text, $guide);
            self::assertStringContainsString($running, $text, $guide);
            foreach ($old as $o) self::assertStringNotContainsString($o, $text . $flat($basics), "$l: $o");
            // der Wortlaut der Vermerke kommt aus dem Katalog, Platzhalter als „…“
            $cat = json_decode((string)file_get_contents("$root/public/locales/$l.json"), true);
            foreach (['refund', 'partial'] as $k) {
                self::assertStringContainsString((string)preg_replace('/\{\w+\}/', '…', (string)$cat['contractsPast']['byHand'][$k]), $text, "$guide: Vermerk $k");
            }
        }
    }

    /** Lektion 31 — die Zusagen in API-Referenz, Grundlagen und Sonderzahlungen (DE und EN) halten die Regel fest. */
    public function testTheDocsStateTheRule(): void
    {
        $claim = function (string $rel, string $id): string {
            $doc = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
            $a = strpos($doc, "<!-- doc-claim: $id");
            self::assertNotFalse($a, "$rel: Markierung $id fehlt");
            return (string)preg_replace('/\s+/', ' ', substr($doc, $a, (int)strpos($doc, '<!-- /doc-claim -->', $a) - $a));
        };
        $flat = fn(string $rel): string => (string)preg_replace('/\s+/', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel));
        foreach (['docs/referenz/api.md' => ['**nur zusätzliche Abschlagszahlungen bis zu seinem Ende**', 'auch wenn er mit seiner Periode oder in ihr beginnt',
                      'Rück- und Nachzahlungen zählen dort nie', '`balance_measured.special_net` und `balance_path`'],
                  'docs/en/referenz/api.md' => ['**only additional advance payments up to its end**', 'also when it starts with its period or within it',
                      'Refunds and additional payments never count there', '`balance_measured.special_net` and `balance_path`']] as $rel => $want) {
            foreach ($want as $s) self::assertStringContainsString($s, $claim($rel, 'special-payments-billing-year'), "$rel: $s");
        }
        foreach (['docs/verstehen/10-sonderzahlungen.md' => ['**Rück- und Nachzahlungen zählen dort nie.**', '**Zahlungen nach dem Vertragsende zählen nicht.**',
                      'Eine von Hand eingetragene Rückzahlung allein gleicht ihn nicht aus.'],
                  'docs/en/verstehen/10-sonderzahlungen.md' => ['**Refunds and back-payments never count there.**',
                      '**Payments after the end of the contract do not count.**', 'A refund entered by hand does not settle it on its own.']] as $rel => $want) {
            foreach ($want as $s) self::assertStringContainsString($s, $claim($rel, 'special-payments-which-count'), "$rel: $s");
        }
        self::assertStringContainsString('auch für einen Vertrag, der mit seiner Periode oder in ihr beginnt', $flat('docs/verstehen/00-overview.md'));
        self::assertStringContainsString('also holds for a contract that starts with its period or within it', $flat('docs/en/verstehen/00-overview.md'));
    }
}
