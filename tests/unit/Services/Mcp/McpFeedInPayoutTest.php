<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\FeedInPayoutService;

/**
 * v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung in der KI (lesend): Mit erfassten Auszahlungen nennt der
 * Stand der Einspeisung in `get_overview` erhalten (`entered`) und offen; ohne Auszahlung bleibt die Antwort, wie
 * sie war. Der Saldo bis heute bleibt der Anspruch.
 */
final class McpFeedInPayoutTest extends McpReadTestCase
{
    /** v3.15.0 (#128) — das Schaufenster ohne seinen Abschlagsplan: Auszahlungen zählen dann wie seit 3.13 gegen den Anspruch. */
    private function showcaseWithoutPlan(): void
    {
        $this->persona('demo');
        $this->svc(\Energietracker\Services\ContractService::class)->update('pv_einspeisung', 'c_pv_eeg_2023', ['advance_payments' => []]);
    }

    public function testOverviewNamesReceivedAndOpenOnlyWithPayouts(): void
    {
        $this->showcaseWithoutPlan();
        $this->store->write('feed_in_payouts.json', []);   // ohne die zwei Auszahlungen des Schaufensters
        $ctx = $this->context('mcp', self::DEMO_TODAY);
        $before = $this->callTool('get_overview', ['utility' => 'pv_einspeisung'], $ctx)['meters'][0]['contract']['status'];
        self::assertArrayNotHasKey('payouts_received', $before, 'ohne Auszahlung wie bisher');

        $svc = $this->svc(FeedInPayoutService::class);
        $svc->create(['meter_id' => 'm_pv_einspeisung_main', 'date' => '2026-05-15', 'amount' => 100]);
        $after = $this->callTool('get_overview', ['utility' => 'pv_einspeisung'], $ctx)['meters'][0]['contract']['status'];
        self::assertSame($before['balance_today'], $after['balance_today'], 'Anspruch unverändert');
        self::assertSame([100.0, 'entered'], [$after['payouts_received']['value'], $after['payouts_received']['basis']]);
        self::assertEqualsWithDelta($before['balance_today']['value'] - 100.0, $after['payouts_open']['value'], 0.005);
        self::assertEqualsWithDelta($before['expected_balance']['value'] - 100.0, $after['payouts_open_at_settle']['value'], 0.005);
    }

    /**
     * v3.15.0 (#128, E99, E11: lesend) — Abschlagsplan der Einspeisung: Die KI liest denselben Saldo wie die Karte (Vergütung
     * minus Abschläge), den laufenden Abschlag im Tarif, keinen Abschlagsvorschlag, und wie viele Auszahlungen in den Monaten des
     * Plans nicht noch einmal zählen (`payouts_in_plan`). Die Wörter sprechen über die Abschläge der Vergütung.
     */
    public function testThePlanIsReadLikeTheCard(): void
    {
        $this->showcaseWithoutPlan();
        $this->store->write('feed_in_payouts.json', []);
        $ctx = $this->context('mcp', self::DEMO_TODAY);
        $before = $this->callTool('get_overview', ['utility' => 'pv_einspeisung'], $ctx)['meters'][0]['contract'];
        $this->svc(\Energietracker\Services\ContractService::class)->update('pv_einspeisung', 'c_pv_eeg_2023',
            ['advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 40]]]);
        $this->svc(FeedInPayoutService::class)->create(['meter_id' => 'm_pv_einspeisung_main', 'date' => '2026-04-15', 'amount' => 40]);
        $after = $this->callTool('get_overview', ['utility' => 'pv_einspeisung'], $ctx)['meters'][0]['contract'];
        $s = $after['status'];
        $row = array_values(array_filter($this->svc(\Energietracker\Services\ConsumptionService::class)->contractStatus('pv_einspeisung',
            $this->svc(\Energietracker\Services\MeterService::class)->get('pv_einspeisung', 'm_pv_einspeisung_main'), self::DEMO_TODAY)['contracts'],
            fn($r) => !empty($r['is_current'])))[0];
        self::assertEqualsWithDelta((float)$row['current_balance'], $s['balance_today']['value'], 0.005, 'dieselbe Zahl wie die Karte');
        self::assertEqualsWithDelta((float)$row['projected_end_balance'], $s['expected_balance']['value'], 0.005);
        self::assertLessThan($before['status']['expected_balance']['value'], $s['expected_balance']['value'], 'die Abschläge gehen ab');
        self::assertSame(1, $s['payouts_in_plan'] ?? null, 'die Auszahlung vom 15.04. liegt im Plan');
        self::assertEqualsWithDelta((float)$row['payouts']['paid_to_date'], $s['payouts_paid_to_date']['value'] ?? null, 0.005, '„Bereits ausgezahlt“ wie die Karte');
        self::assertEqualsWithDelta((float)$row['advance_paid'], $s['payouts_paid_to_date']['value'], 0.005);
        self::assertArrayNotHasKey('payouts_received', $s, 'nichts außerhalb des Plans ausgezahlt');
        self::assertArrayNotHasKey('suggested_advance', $s, 'den Abschlag setzt der Netzbetreiber');
        self::assertEqualsWithDelta(40.0, (float)($after['prices']['advance']['value'] ?? 0), 0.005, 'der laufende Abschlag');
        self::assertArrayNotHasKey('advance', $before['prices'] ?? [], 'ohne Plan kein Abschlag');
        $v = (float)$s['expected_balance']['value'];
        self::assertSame($v > 0 ? 'payout' : ($v < 0 ? 'reclaim' : 'balanced'), $s['expected_balance']['meaning']);
        self::assertStringContainsString('Abschläge der Vergütung', $s['expected_balance']['text']);
    }

    /**
     * v3.14.0 — Offen heißt in Worten wie jeder Betrag des Saldos (`meaning`, `text` in der Sprache der Anfrage): Positiv
     * steht dem Haushalt noch eine Auszahlung zu. Zahl, Herkunft und Vorzeichen bleiben.
     */
    public function testOpenPayoutsCarryTheirMeaningInTheLanguageOfTheRequest(): void
    {
        $this->showcaseWithoutPlan();
        $this->store->write('feed_in_payouts.json', []);
        $this->svc(FeedInPayoutService::class)->create(['meter_id' => 'm_pv_einspeisung_main', 'date' => '2026-05-15', 'amount' => 100]);
        foreach (['de' => 'Geschätzt: ', 'en' => 'Estimated: '] as $loc => $start) {
            $s = $this->callTool('get_overview', ['utility' => 'pv_einspeisung'], $this->context('mcp', self::DEMO_TODAY, $loc))['meters'][0]['contract']['status'];
            foreach (['payouts_open', 'payouts_open_at_settle'] as $k) {
                self::assertSame(['estimated', 'positive_is_payout', true], [$s[$k]['basis'], $s[$k]['sign'], $s[$k]['derived']], "$loc $k");
                self::assertSame($s[$k]['value'] > 0 ? 'payout' : ($s[$k]['value'] < 0 ? 'reclaim' : 'balanced'), $s[$k]['meaning'], "$loc $k");
                self::assertStringStartsWith($start, $s[$k]['text'], "$loc $k");
            }
        }
    }
}
