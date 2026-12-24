<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\DemoDataAligner;
use Energietracker\Services\ReadingCheckService;
use Energietracker\Services\ReportModelService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;

/**
 * v3.15.0 (#111) — Der Tippfehler am Tauschtag im Schaufenster (Hauptwasserzähler mit Vertrag, ausgerichtet auf den
 * 23.12.2026): Am 20.12. steht 935,468 m³, 7 m³ über dem Endstand; danach der Tausch am 20.12. (Endstand 928,468, das neue
 * Gerät beginnt bei 0), am 22.12. 0,8 m³ am neuen Zähler. Der Stand vom 20.12. passt zu keinem Gerät (über dem Endstand des
 * alten, über dem nächsten Stand des neuen) und zählt nicht. Jede Ansicht rechnet so, als stünde er nicht da: Monat, Karte,
 * Abrechnungsjahr, Jahresbericht und KI; die Prüfung der Zählerstände nennt ihn bei den unplausiblen (`skipped`). Bis dahin
 * zählte er als Verbrauch des neuen Geräts: Dezember 941,1 m³, Saldo 5.471,90 € statt 6,4 m³ und 50,78 €.
 */
final class SwapDayShowcaseTest extends McpHouseholdTestCase
{
    private const STAND = '2026-12-23';
    private const M = 'm_wasser_haupt';

    private function showcase(bool $withTypo): void
    {
        $file = dirname(__DIR__, 3) . '/demo-data/energietracker-demo-backup.json';
        $payload = DemoDataAligner::align(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR), self::STAND);
        (new BackupService($this->store, $this->i18n))->import($payload);
        if ($withTypo) $this->readings->create('wasser', ['meter_id' => self::M, 'date' => '2026-12-20', 'counter' => 935.468]);
        $this->meters->replaceDevice('wasser', self::M, ['date' => '2026-12-20', 'old_final_counter' => 928.468, 'new_initial_counter' => 0]);
        $this->readings->create('wasser', ['meter_id' => self::M, 'date' => '2026-12-22', 'counter' => 0.8]);
    }

    /** @return array<string,mixed> alle Ansichten des Hauptwasserzählers */
    private function views(): array
    {
        $meter = $this->meters->get('wasser', self::M);
        $dec = null;
        foreach ($this->consumption->forMeter('wasser', $meter) as $row) if ($row['ym'] === '2026-12') $dec = round((float)($row['m3'] ?? 0), 1);
        $card = array_values(array_filter($this->consumption->contractStatus('wasser', $meter, self::STAND)['contracts'], fn($r) => !empty($r['is_current'])))[0];
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $periods = (new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills))->forTarget('wasser', $meter, false, self::STAND)['periods'];
        $year = array_values(array_filter($periods, fn($p) => !empty($p['running'])))[0] ?? null;
        $report = $this->svc(ReportModelService::class)->build(2026, ['today' => self::STAND]);
        $rb = array_values(array_filter((array)($report['money']['balances'] ?? []), fn($b) => ($b['utility'] ?? null) === 'wasser'))[0] ?? null;
        $ki = null;
        foreach ($this->tool('get_contracts', ['utility' => 'wasser'], self::STAND)['targets'] as $t) {
            foreach ($t['contracts'] as $x) if (!empty($x['status']['balance_today'])) $ki = $x['status']['balance_today']['value'] ?? null;
        }
        return [
            'dezember_m3' => $dec,
            'karte_saldo' => $card['current_balance'], 'karte_erwartet' => $card['projected_end_balance'],
            'jahr_m3' => $year !== null ? round((float)($year['m3'] ?? 0), 2) : null, 'jahr_saldo' => $year['balance'] ?? null,
            'bericht' => $rb['projected_end_balance'] ?? null,
            'ki' => $ki,
        ];
    }

    public function testTheTypoOnTheSwapDayCountsNowhere(): void
    {
        // die Ablesungen des Falls liegen im Dezember 2026: unter einer Uhr davor wären sie vorgemerkt (Zeitreise in die Vergangenheit)
        if (date('Y-m-d') < '2026-12-22') self::markTestSkipped('braucht eine Uhr ab dem 22.12.2026');
        $this->showcase(false);
        $without = $this->views();
        $this->showcase(true);
        $with = $this->views();
        self::assertSame($without, $with, 'jede Ansicht wie ohne den Stand vom 20.12.');
        self::assertLessThan(20.0, (float)$with['dezember_m3'], 'Dezember: kein Sprung um den Endstand');
        // die Zahlen des Nachstellens (ohne den Stand vom 20.12.): 6,4 m³ im Dezember, Saldo 50,78 €
        self::assertEqualsWithDelta(6.4, (float)$with['dezember_m3'], 0.051);
        self::assertEqualsWithDelta(50.78, (float)$with['karte_saldo'], 0.005);
        $checks = (new ReadingCheckService($this->store, $this->meters, $this->readings, $this->consumption, $this->settings))
            ->forMeter('wasser', $this->meters->get('wasser', self::M), self::STAND);
        self::assertSame(['outlier:spike@2026-12-20'], array_map(fn($w) => $w['type'] . ':' . ($w['kind'] ?? '') . '@' . $w['date'],
            array_values(array_filter($checks['skipped'], fn($w) => $w['date'] >= '2026-12-01'))), 'bei den unplausiblen Ständen');
        $warn = array_values(array_filter($this->consumption->readingWarnings('wasser', $this->meters->get('wasser', self::M)), fn($w) => $w['date'] >= '2026-12-01'));
        self::assertSame(['outlier@2026-12-20'], array_map(fn($w) => $w['type'] . '@' . $w['date'], $warn), 'Ansicht: der Stand vom 20.12., nicht der richtige vom 22.12.');
    }
}
