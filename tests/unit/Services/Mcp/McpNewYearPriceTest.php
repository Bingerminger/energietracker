<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\NewYearPrice;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (C1, E11) — Die KI liest den Hinweis „neues Jahr ohne neuen Preis“ lesend über die Agenda (`get_deadlines`),
 * wie „Zu tun“ ihn zeigt; abhaken bleibt ein Schritt in der App (kein Werkzeug ruft `markDone`, PriceChangeReadingTest).
 * Erfundener Haushalt aus McpReadTestCase::household(): Gas, Vertrag ab 01.01.2026 mit einem Preis ab diesem Tag.
 */
#[CoversClass(NewYearPrice::class)]
final class McpNewYearPriceTest extends McpReadTestCase
{
    public function testGetDeadlinesReadsTheHintInTheWindowOnly(): void
    {
        $this->household();
        $hits = function (string $today): array {
            $r = $this->callTool('get_deadlines', ['days' => 30], $this->context('mcp', $today));
            return array_values(array_filter($r['events'], fn($e) => $e['kind'] === NewYearPrice::KIND));
        };
        $dec = $hits('2026-12-15');
        self::assertCount(1, $dec);
        self::assertSame(['2027-01-01', 'derived', 'due', true, 'gas'],
            [$dec[0]['date'], $dec[0]['date_source'], $dec[0]['severity'], $dec[0]['due_now'], $dec[0]['ref']['utility']]);
        self::assertArrayNotHasKey('can_mark_done', $dec[0], 'die KI hakt nicht ab');
        self::assertSame([], $hits('2026-11-30'), 'vor dem Fenster nichts');
    }

    /**
     * v3.15.0 (st27, E102, E11 lesend) — Die KI liest die Stromsteuer 2027 mit: Hinweis trotz Preisgarantie samt `tax_change`
     * und die Erinnerung an den Stand mit `trigger: tax`. Erfunden: Strom, Vertrag ab 01.01.2026, Garantie bis 30.06.2027.
     */
    public function testGetDeadlinesReadsTheTaxChange(): void
    {
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Strom Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0]], 'price_guarantee_until' => '2027-06-30']);
        $r = $this->callTool('get_deadlines', ['days' => 30], $this->context('mcp', '2026-12-30'));
        $strom = array_values(array_filter($r['events'], fn($e) => ($e['ref']['utility'] ?? '') === 'strom'
            && in_array($e['kind'], ['new_year_price', 'price_change_reading'], true)));
        $kinds = array_column($strom, 'kind');
        sort($kinds);
        self::assertSame(['new_year_price', 'price_change_reading'], $kinds);
        foreach ($strom as $e) {
            // eigenes Feld (Lektion 118): was „Zu tun“ als Satz zeigt, liest die KI als Zahl
            $tc = $e['tax_change'] ?? [];
            self::assertSame(['electricity_tax', '2027-01-01', 'down', true], [$tc['tax'] ?? null, $tc['on'] ?? null, $tc['direction'] ?? null, $tc['pass_on'] ?? null], $e['kind']);
            // Herkunft `law` (L-ST27-2 F11): aus dem Gesetz, kein Wert des Haushalts
            self::assertSame([[20.5, 'EUR/MWh', 'law'], [1.0, 'EUR/MWh', 'law'], [1.95, 'ct/kWh', 'law', true], [2.32, 'ct/kWh', 'law', true]],
                [[$tc['rate_before']['value'] ?? null, $tc['rate_before']['unit'] ?? null, $tc['rate_before']['basis'] ?? null],
                 [$tc['rate_after']['value'] ?? null, $tc['rate_after']['unit'] ?? null, $tc['rate_after']['basis'] ?? null],
                 [$tc['ct_per_kwh_net']['value'] ?? null, $tc['ct_per_kwh_net']['unit'] ?? null, $tc['ct_per_kwh_net']['basis'] ?? null, $tc['ct_per_kwh_net']['derived'] ?? null],
                 [$tc['ct_per_kwh_gross']['value'] ?? null, $tc['ct_per_kwh_gross']['unit'] ?? null, $tc['ct_per_kwh_gross']['basis'] ?? null, $tc['ct_per_kwh_gross']['derived'] ?? null]],
                'jede Zahl mit Einheit und Herkunft');
            self::assertArrayNotHasKey('can_mark_done', $e, 'die KI hakt nicht ab');
        }
        $pc = array_values(array_filter($strom, fn($e) => $e['kind'] === 'price_change_reading'))[0];
        self::assertSame('tax', $pc['ref']['trigger'] ?? null);
    }

    /**
     * v3.15.0 (C1, F9) — Im Schaufenster behält genau ein Vertrag den Hinweis (Gas); die anderen haben Preise ab 01.01.2027
     * (tools/build-personas.mjs NEW_YEAR_PRICES). Wie in der Demo: das Backup auf den Tag ausgerichtet (DemoDataAligner).
     */
    public function testTheShowcaseKeepsExactlyOneHint(): void
    {
        $file = dirname(__DIR__, 4) . '/demo-data/energietracker-demo-backup.json';
        foreach (['2026-12-15', '2027-01-15'] as $today) {
            $payload = \Energietracker\Services\DemoDataAligner::align(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR), $today);
            (new \Energietracker\Services\BackupService($this->store, $this->i18n))->import($payload);
            $r = $this->callTool('get_deadlines', ['days' => 30], $this->context('mcp', $today));
            $ids = array_values(array_map(fn($e) => $e['ref']['contract_id'] ?? '', array_filter($r['events'], fn($e) => $e['kind'] === NewYearPrice::KIND)));
            self::assertSame(['c_gas_004'], $ids, $today);
        }
    }
}
