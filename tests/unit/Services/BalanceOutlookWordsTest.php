<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (E79) — „Nachzahlung“ und „Guthaben“ nur für Ergebnisse; Prognosen und der Stand im laufenden Zeitraum sprechen
 * über den Abschlag. Ohne eingetragenen Abschlag im laufenden Zeitraum gibt es keinen Saldo (`advance_missing`).
 *
 * Erfundener Haushalt wie SettledByHandNoteTest: Strom, 10 kWh am Tag, Ablesung am Monatsersten ab 01.01.2025, 30 ct/kWh,
 * Grundpreis 12 €/Monat; heute 15.10.2026. „Alt“ 2025 mit 130 € Abschlag (beendet: −321,00 €, ein Ergebnis), „Neu“ ab 2026.
 */
#[CoversClass(ConsumptionService::class)]
final class BalanceOutlookWordsTest extends McpHouseholdTestCase
{
    private const STAND = '2026-10-15';

    /** @param list<array{from:string, amount_eur:float}> $newAdvances  Abschlagsplan von „Neu“ (leer: keiner) */
    private function outlookHome(array $newAdvances): void
    {
        $this->meters('strom', ['m_hand' => 'Wohnung']);
        $rows = [];
        for ($d = '2025-01-01'; $d <= '2026-10-01'; $d = date('Y-m-d', (int)strtotime("$d +1 month"))) {
            $rows[] = [$d, 10.0 * (int)round((strtotime("$d 12:00") - strtotime('2025-01-01 12:00')) / 86400)];
        }
        $this->counters('strom', ['m_hand' => $rows]);
        $this->store->write('strom/contracts.json', []);
        foreach ([['Alt', '2025-01-01', '2025-12-31', [['from' => '2025-01-01', 'amount_eur' => 130.0]]], ['Neu', '2026-01-01', null, $newAdvances]] as [$p, $s, $e, $adv]) {
            $this->contracts->create('strom', ['meter_id' => 'm_hand', 'provider' => $p, 'start' => $s] + ($e ? ['end' => $e] : []) + [
                'working_prices' => [['from' => $s, 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => $s, 'eur_per_month' => 12.0]]]
                + ($adv ? ['advance_payments' => $adv] : []));
        }
    }

    /** @return array<string,mixed> */
    private function rowOf(string $provider): array
    {
        $rows = $this->consumption->contractStatus('strom', $this->meters->get('strom', 'm_hand'), self::STAND)['contracts'];
        return array_column($rows, null, 'provider')[$provider];
    }

    /** @return array<string,mixed> KI-Status des Vertrags ab `$start` */
    private function kiStatusOf(string $start): array
    {
        $out = $this->tool('get_contracts', ['utility' => 'strom', 'include_past' => true], self::STAND);
        foreach ($out['targets'] as $t) foreach ($t['contracts'] as $x) if (($x['start'] ?? '') === $start) return $x['status'];
        self::fail("KI kennt den Vertrag ab $start nicht");
    }

    public function testWithoutAnAdvanceThereIsNoBalance(): void
    {
        $this->outlookHome([]);
        $r = $this->rowOf('Neu');
        self::assertTrue($r['advance_missing'] ?? false, 'kein Abschlag im laufenden Zeitraum');
        self::assertGreaterThan(0.0, (float)$r['current_balance'], 'die Zahlen bleiben: Kosten ohne Abschläge');
        self::assertArrayNotHasKey('advance_missing', $this->rowOf('Alt'), 'beendet: kein Hinweis');
        $ki = $this->kiStatusOf('2026-01-01');
        self::assertSame(['no_advance', 'no_advance', true], [$ki['balance_today']['meaning'] ?? null, $ki['expected_balance']['meaning'] ?? null, $ki['advance_missing'] ?? null]);
        self::assertArrayNotHasKey('verdict', $ki, 'kein Urteil ohne Abschlag');
        self::assertStringContainsString('kein abschlag', mb_strtolower((string)$ki['balance_today']['text']));
    }

    /** Übersicht (/api/summary) und Jahresbericht tragen die Kennung weiter: kein „fehlen“ über die ganzen Kosten, kein Urteil. */
    public function testSummaryAndReportCarryTheFlag(): void
    {
        $this->outlookHome([]);
        $sum = $this->svc(\Energietracker\Services\SummaryService::class)->build('strom', null, self::STAND);
        $contract = array_values(array_filter(array_column($sum['meters'] ?? [], 'contract')))[0] ?? null;
        self::assertIsArray($contract);
        self::assertTrue($contract['advance_missing'] ?? false, '/api/summary: additiv, nur wenn wahr');
        // v3.15.0 — wie Karte und KI kein Urteil: Die Zahlen sind Kosten, weder Guthaben noch Nachzahlung (bis dahin `surcharge`)
        self::assertArrayHasKey('verdict', $contract);
        self::assertNull($contract['verdict'], '/api/summary: kein `verdict` ohne Abschlag');
        self::assertNotNull($contract['projected_end_balance'], 'die Zahl bleibt');
        $m = $this->svc(\Energietracker\Services\ReportModelService::class)->build(2026, ['today' => self::STAND]);
        $bal = $m['money']['balances'][0] ?? null;
        self::assertNotNull($bal);
        self::assertNull($bal['projected_end_balance'], 'kein erwarteter Saldo');
        self::assertStringContainsString('kein Abschlag eingetragen', $bal['text']);
        self::assertDoesNotMatchRegularExpression('/fehlen|zu viel|Guthaben|Nachzahlung/', $bal['text']);
        $light = array_values(array_filter($m['headline']['lights'] ?? [], fn($l) => $l['key'] === 'billing'))[0] ?? null;
        self::assertNotNull($light);
        self::assertSame('none', $light['level'], 'kein Urteil über Abschläge, die es nicht gibt');
        self::assertStringContainsString('kein Abschlag eingetragen', (string)$light['detail']);
        // mit Abschlag: der Satz der Prognose über den Abschlag, kein Hinweis
        $this->outlookHome([['from' => '2026-01-01', 'amount_eur' => 80.0]]);
        $sum = $this->svc(\Energietracker\Services\SummaryService::class)->build('strom', null, self::STAND);
        $contract = array_values(array_filter(array_column($sum['meters'] ?? [], 'contract')))[0] ?? null;
        self::assertArrayNotHasKey('advance_missing', (array)$contract);
        self::assertContains($contract['verdict'] ?? null, ['surcharge', 'refund', 'balanced'], 'mit Abschlag das Urteil wie bisher');
        $m = $this->svc(\Energietracker\Services\ReportModelService::class)->build(2026, ['today' => self::STAND]);
        self::assertMatchesRegularExpression('/Abschlag reicht voraussichtlich/', (string)($m['money']['balances'][0]['text'] ?? ''));
    }

    /** Doku-Behauptung: die Regel steht in der API-Referenz (DE und EN). */
    public function testTheApiReferenceStatesTheRule(): void
    {
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $doc) {
            $text = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $doc);
            self::assertSame(1, preg_match('/doc-claim: advance-missing \(BalanceOutlookWordsTest\)[\s\S]*?advance_missing[\s\S]*?no_advance[\s\S]*?\/doc-claim/', $text), $doc);
        }
    }

    public function testAnAdvanceFromMidPeriodCounts(): void
    {
        $this->outlookHome([['from' => '2026-04-01', 'amount_eur' => 120.0]]);
        self::assertArrayNotHasKey('advance_missing', $this->rowOf('Neu'));
        $this->outlookHome([['from' => '2026-01-01', 'amount_eur' => 0.0]]);
        self::assertTrue($this->rowOf('Neu')['advance_missing'] ?? false, 'ein Abschlag von 0 € ist keiner');
    }

    /** Prognose und Stand des laufenden Vertrags über den Abschlag, das Ergebnis des beendeten mit Guthaben. */
    public function testForecastAndStandSpeakAboutTheAdvanceResultsKeepTheirWords(): void
    {
        $this->outlookHome([['from' => '2026-01-01', 'amount_eur' => 200.0]]);
        $neu = $this->kiStatusOf('2026-01-01');
        $exp = (string)$neu['expected_balance']['text'];
        self::assertStringContainsString('Prognose bis zur Abrechnung: Abschlag reicht voraussichtlich', $exp);
        self::assertDoesNotMatchRegularExpression('/^(Guthaben|Nachzahlung) von/', $exp);
        self::assertStringContainsString('Stand im laufenden Zeitraum: bisher', (string)$neu['balance_today']['text']);
        self::assertContains($neu['expected_balance']['meaning'], ['credit', 'back_payment'], 'meaning wie bisher');
        $alt = $this->kiStatusOf('2025-01-01');
        self::assertSame('Guthaben von 321,00 €', str_replace("\u{00a0}", ' ', (string)$alt['balance_today']['text']), 'Ergebnis: beendeter Vertrag');
    }
}
