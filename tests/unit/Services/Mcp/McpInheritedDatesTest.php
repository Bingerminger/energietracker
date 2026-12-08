<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ContractService;
use Energietracker\Services\ForecastService;

/**
 * v3.14.0 — Die Zeile einer Sonderzahlung „mit Auswirkung“, die die Termine eines Jahresplans erbt, trägt im effektiven
 * Abschlagsplan einen Merker (ContractService::INHERITED_DATES): Im Folgejahr gilt ihr Betrag an allen Terminen des Plans.
 * Der Merker bleibt intern: kein Feld in einer Antwort der App, im Backup, in der gespeicherten Datei oder in einem
 * Werkzeug der KI. Erfundener Gas-Haushalt aus McpReadTestCase::household(), dazu elf Termine und eine Sonderzahlung.
 */
final class McpInheritedDatesTest extends McpReadTestCase
{
    public function testTheMarkerOfTheInheritedDatesStaysInside(): void
    {
        $this->household();
        $id = (string)$this->contracts->list('gas')[0]['id'];
        $eleven = array_map(fn($m) => sprintf('2026-%02d-15', $m), range(2, 12));
        $c = $this->contracts->update('gas', $id, [
            'advance_payments' => [['from' => '2026-01-01', 'amount_eur' => 100.0, 'due_dates' => $eleven]],
            'special_payments' => [['date' => '2026-04-20', 'kind' => 'nachzahlung_mit', 'amount_eur' => 80.0, 'new_advance_eur' => 120.0, 'advance_from' => '2026-05-01']],
        ]);
        $key = ContractService::INHERITED_DATES;
        // ohne Merker im Plan prüfte der Rest nichts
        $plan = $this->contracts->effectiveAdvanceSchedule($c);
        self::assertSame([false, true], array_map(fn($r) => !empty($r[$key]), $plan));

        $meter = $this->meters->get('gas', 'm_gas_default');
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $today = '2027-03-01';
        $answers = [
            'Vertragsliste' => $this->contracts->withConflicts('gas', $this->contracts->withPhase($this->contracts->list('gas'), $this->contracts->list('gas'), $today)),
            'Vertragsstatus' => $this->consumption->contractStatus('gas', $meter, $today),
            'Monatszeilen' => $this->consumption->atDate($today, fn() => $this->consumption->forMeter('gas', $meter)),
            'Prognose' => $this->consumption->atDate($today, fn() => $forecast->forMeter('gas', $meter, [])),
            'Abrechnungsjahre' => $billing->forTarget('gas', $meter, true, $today),
            'Rechnung prüfen' => $this->consumption->atDate($today, fn() => $bills->compare('gas', 'b_test01')),
            'Backup' => (new BackupService($this->store, $this->i18n))->export(false),
            'gespeichert' => $this->store->read('gas/contracts.json', []),
        ];
        // die Raten der Monatszeilen kommen aus dem Plan mit Merker (sonst prüfte die Suche dort nichts)
        self::assertNotSame([], array_filter(array_column($answers['Monatszeilen'], 'advance_dates')), 'Monatszeilen mit Terminen');
        $ctx = $this->context('mcp', $today);
        foreach ($this->callsFor() as $tool => $list) {
            foreach ($list as $args) $answers["KI $tool " . json_encode($args)] = $this->callTool($tool, $args, $ctx);
        }
        $leaks = [];
        foreach ($answers as $where => $data) {
            if (str_contains((string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), $key)) $leaks[] = $where;
        }
        self::assertSame([], $leaks);
    }
}
