<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

/**
 * v3.14.0 — KI `get_contracts`: Die Herkunft des Saldos eines früheren Vertrags endet an seinem letzten Tag (das Ende ist
 * einschließlich, die Grenze also Ende + 1 Tag), wie sein Saldo (Abrechnungsjahr des Endes, `balance_from` bis zum Ende).
 * Bis dahin reichte das Fenster der Herkunft bis zur Ablesung nach dem Ende: Lag dort eine Ablesung, umfasste es ganze
 * Ablesungsabstände und hieß gemessen, obwohl der Vertrag mitten in einem langen Abstand endete (verteilt).
 *
 * Erfunden: Strom, Stichtag 01.01., heute 15.10.2026. Ein Zähler, 5 kWh je Tag. Vertrag A vom 01.01.2025 bis 17.03.2026
 * ohne Verlängerung, Vertrag B ab 18.03.2026. Ablesungen am Monatsersten bis 01.01.2026, dann am 31.03.2026 (zwei Wochen
 * nach dem Ende, Abstand 89 Tage, also verteilt) und wieder monatlich ab 01.05.2026.
 */
final class McpEarlierContractWindowTest extends McpHouseholdTestCase
{
    private const STAND = '2026-10-15';

    /** @param list<string> $afterEnd Ablesetage nach dem 01.01.2026 bis zum 01.05.2026 */
    private function home(array $afterEnd): void
    {
        $this->meters('strom', ['m1' => 'Wohnung']);
        $stand = fn(string $d) => [$d, 5.0 * (int)(new \DateTimeImmutable('2025-01-01'))->diff(new \DateTimeImmutable($d))->days];
        $rows = [];
        for ($d = new \DateTimeImmutable('2025-01-01'); $d->format('Y-m-d') <= '2026-01-01'; $d = $d->modify('first day of next month')) $rows[] = $stand($d->format('Y-m-d'));
        foreach ($afterEnd as $d) $rows[] = $stand($d);
        for ($d = new \DateTimeImmutable('2026-05-01'); $d->format('Y-m-d') <= '2026-10-01'; $d = $d->modify('first day of next month')) $rows[] = $stand($d->format('Y-m-d'));
        $this->counters('strom', ['m1' => $rows]);
        $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Stadtwerk Nord', 'start' => '2025-01-01', 'end' => '2026-03-17',
            'auto_renews' => false, 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 50.0]]]);
        $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Musterstrom', 'start' => '2026-03-18',
            'working_prices' => [['from' => '2026-03-18', 'ct_per_kwh' => 28.0]],
            'base_prices' => [['from' => '2026-03-18', 'eur_per_month' => 12.0]], 'advance_payments' => [['from' => '2026-03-18', 'amount_eur' => 45.0]]]);
    }

    /** @return array<string,mixed> Vertrag nach Beginn */
    private function contractFrom(string $start): array
    {
        $out = $this->tool('get_contracts', ['utility' => 'strom', 'include_past' => true], self::STAND);
        foreach ($out['targets'][0]['contracts'] as $c) if (($c['start'] ?? null) === $start) return $c;
        self::fail("Vertrag ab $start fehlt");
    }

    /**
     * Saldo seit 01.01.2026 bis zum Ende 17.03.: 76 Tage × 5 kWh × 0,30 € = 114,00 € Arbeit (verteilt zwischen 01.01. und
     * 31.03.), dazu Grundpreis und Abschläge (eingetragen). Das Fenster endet am 18.03., dort liegt keine Ablesung: Die
     * Arbeitskosten bleiben verteilt, der Saldo heißt verteilt. Bis dahin reichte es bis zum 01.10. (letzte Ablesung) und hieß
     * über ganze Abstände gemessen (Herkunft „eingetragen“ aus gemessen und eingetragen).
     */
    public function testTheBasisOfAnEarlierContractEndsAtItsLastDay(): void
    {
        $this->home(['2026-03-31']);
        $a = $this->contractFrom('2025-01-01');
        self::assertSame('past', $a['phase']);
        $today = $a['status']['balance_today'];
        self::assertSame(12.06, $today['value'], 'der Saldo selbst bleibt');
        self::assertSame('distributed', $today['basis'], json_encode($a['status']));
        self::assertGreaterThan(0.0, $today['parts']['distributed'] ?? 0.0);
        self::assertArrayNotHasKey('measured', $today['parts'], 'nichts gemessen: der Vertrag endet mitten im Abstand');
        self::assertSame('2026-10-01', $a['status']['measured_until'], 'das Feld bleibt, nur das Fenster der Herkunft endet am Vertragsende');
        self::assertSame('distributed', $a['status']['balance_measured']['basis'], 'wie der Saldo zur letzten Ablesung');
    }

    /** Gegenprobe: Liegt am Tag nach dem Ende eine Ablesung, umfasst das Fenster ganze Abstände und die Arbeit heißt gemessen. */
    public function testAReadingTheDayAfterTheEndKeepsTheWorkMeasured(): void
    {
        $this->home(['2026-03-18', '2026-03-31']);
        $today = $this->contractFrom('2025-01-01')['status']['balance_today'];
        self::assertSame('entered', $today['basis'], 'gemessen und eingetragen: die schwächere ist eingetragen');
        self::assertGreaterThan(0.0, $today['parts']['measured'] ?? 0.0);
        self::assertArrayNotHasKey('distributed', $today['parts']);
    }

    /**
     * Weitergelaufen, in einem früheren Abrechnungsjahr: Vertrag A mit gespeichertem Ende 31.01.2025 verlängert sich (ohne
     * Kündigung), der Folgevertrag B beginnt erst am 01.04.2025: A rechnet bis 31.03.2025 (Preis danach angenommen). Ablesungen am
     * Monatsersten von 01.01.2024 bis 01.02.2025, dann am 14.04.2025. Das Fenster endet am 01.04.2025 (Grenze des Saldos), nicht am
     * gespeicherten Ende (dann fehlten Februar und März mit dem angenommenen Preis) und nicht an der letzten Ablesung: Die
     * Herkunft von A hängt nicht daran, wie oft B danach abgelesen wird (nur am 01.05.2025 oder monatlich bis 01.10.2026). Bis
     * dahin reichte das Fenster bis zur letzten Ablesung und zählte die Monate von B mit.
     */
    public function testARanOnContractEndsWhereItsBalanceEnds(): void
    {
        $basis = function (string $lastAfter): array {
            $this->meters('strom', ['m1' => 'Wohnung']);
            $stand = fn(string $d) => [$d, 5.0 * (int)(new \DateTimeImmutable('2024-01-01'))->diff(new \DateTimeImmutable($d))->days];
            $rows = [];
            for ($d = new \DateTimeImmutable('2024-01-01'); $d->format('Y-m-d') <= '2025-02-01'; $d = $d->modify('first day of next month')) $rows[] = $stand($d->format('Y-m-d'));
            $rows[] = $stand('2025-04-14');
            for ($d = new \DateTimeImmutable('2025-05-01'); $d->format('Y-m-d') <= $lastAfter; $d = $d->modify('first day of next month')) $rows[] = $stand($d->format('Y-m-d'));
            $this->counters('strom', ['m1' => $rows]);
            $this->store->write('strom/contracts.json', []);
            $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Stadtwerk Nord', 'start' => '2024-01-01', 'end' => '2025-01-31',
                'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2024-01-01', 'eur_per_month' => 10.0]],
                'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 50.0]]]);
            $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Musterstrom', 'start' => '2025-04-01',
                'working_prices' => [['from' => '2025-04-01', 'ct_per_kwh' => 28.0]], 'base_prices' => [['from' => '2025-04-01', 'eur_per_month' => 12.0]],
                'advance_payments' => [['from' => '2025-04-01', 'amount_eur' => 45.0]]]);
            $a = $this->contractFrom('2024-01-01');
            self::assertSame(['past', '2025-04-01'], [$a['phase'], $a['status']['balance_today']['as_of'] ?? null], 'Voraussetzung: der Saldo zählt bis 31.03.2025');
            return $a['status']['balance_today'];
        };
        $few = $basis('2025-05-01');
        $many = $basis('2026-10-01');
        self::assertSame($few, $many, 'die Herkunft von A hängt nicht an den Ablesungen nach seinem Ende');
        self::assertArrayHasKey('assumed', $many['parts'], 'Februar und März zum angenommenen Preis');
    }

    /**
     * Abgelöst: Vertrag A ohne Ende, Vertrag B ab 18.03.2026 löst ihn ab (A endet am 17.03.). Ablesungen wie im ersten Fall:
     * Das Fenster endet am 18.03., die Arbeit bleibt verteilt.
     */
    public function testASupersededContractEndsOnTheDayBeforeItsSuccessor(): void
    {
        $this->meters('strom', ['m1' => 'Wohnung']);
        $stand = fn(string $d) => [$d, 5.0 * (int)(new \DateTimeImmutable('2025-01-01'))->diff(new \DateTimeImmutable($d))->days];
        $rows = [];
        for ($d = new \DateTimeImmutable('2025-01-01'); $d->format('Y-m-d') <= '2026-01-01'; $d = $d->modify('first day of next month')) $rows[] = $stand($d->format('Y-m-d'));
        $rows[] = $stand('2026-03-31');
        for ($d = new \DateTimeImmutable('2026-05-01'); $d->format('Y-m-d') <= '2026-10-01'; $d = $d->modify('first day of next month')) $rows[] = $stand($d->format('Y-m-d'));
        $this->counters('strom', ['m1' => $rows]);
        $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Stadtwerk Nord', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10.0]],
            'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 50.0]]]);
        $this->contracts->create('strom', ['meter_id' => 'm1', 'provider' => 'Musterstrom', 'start' => '2026-03-18',
            'working_prices' => [['from' => '2026-03-18', 'ct_per_kwh' => 28.0]], 'base_prices' => [['from' => '2026-03-18', 'eur_per_month' => 12.0]],
            'advance_payments' => [['from' => '2026-03-18', 'amount_eur' => 45.0]]]);
        $a = $this->contractFrom('2025-01-01');
        self::assertSame('past', $a['phase']);
        self::assertSame('2026-03-18', $a['status']['balance_today']['as_of'] ?? null, 'Voraussetzung: abgelöst am 17.03.');
        self::assertSame('distributed', $a['status']['balance_today']['basis'], json_encode($a['status']));
    }

    /** Ein laufender Vertrag bleibt, wie er ist: Sein Fenster reicht bis zur letzten Ablesung. */
    public function testARunningContractKeepsItsWindow(): void
    {
        $this->home(['2026-03-31']);
        $b = $this->contractFrom('2026-03-18');
        self::assertSame('current', $b['phase']);
        self::assertSame('2026-10-01', $b['status']['measured_until']);
        self::assertSame('estimated', $b['status']['balance_today']['basis'], 'bis heute hochgerechnet');
        self::assertGreaterThan(0.0, $b['status']['balance_today']['parts']['measured'] ?? 0.0, 'die Monate bis zur letzten Ablesung gemessen');
    }
}
