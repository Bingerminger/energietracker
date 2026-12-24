<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ForecastService;
use Energietracker\Services\SummaryService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (L-C1b, L-B4c F6) — Ein Zählwerk, das über einen Gruppenvertrag rechnet (HT/NT), rechnet seine Prognose mit dem Preis,
 * den die Gruppe für dieses Zählwerk und diesen Tag hat: datierte Preise tagesgenau wie bei Verträgen, Preise je Monat mit
 * Herkunft (übernommen, angenommen) wie bei der Gruppe. Bis dahin sah die Prognose des Zählwerks den Gruppenvertrag nicht
 * (`ContractService::list` mit der Kennung des Zählwerks liefert ihn nie) und rechnete jeden Monat zum letzten bekannten Preis
 * seiner Monatszeilen; die Gruppe rechnete schon je Zählwerk nach dem Vertrag. Bei einem Preiswechsel lagen Zählwerke und Gruppe
 * auseinander (am Schaufenster 1,11 €).
 *
 * Regel für alle Fälle hier: je Prognosemonat Kosten der Gruppe = Summe der Zählwerke + feste Kosten der Gruppe (`fixed_eur`:
 * Grundpreis, Boni), auf den Cent. Grundpreis und Abschlag bleiben bei der Gruppe.
 *
 * Erfunden: HT/NT-Gruppe, Ablesung je Zählwerk am Monatsersten 01.01.2024 bis 01.12.2026 (HT 4 kWh, NT 2 kWh je Tag),
 * Gruppenvertrag ab 01.01.2024 mit Grundpreis 10 € und Abschlag 60 € im Monat. Heute 15.12.2026, die Prognose läuft von
 * Dezember 2026 bis November 2027.
 */
#[CoversClass(ForecastService::class)]
#[CoversClass(SummaryService::class)]
final class GroupRegisterPriceTest extends McpHouseholdTestCase
{
    private const STAND = '2026-12-15';

    /** @param array<string,mixed> $prices Arbeitspreise des Gruppenvertrags (`working_prices`, `working_prices_by_meter`, `price_model`) */
    private function doubleTariff(array $prices, bool $ntEmptyAugust = false): void
    {
        $dev = fn(string $id) => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]];
        $meter = fn(string $id, string $name, string $obis) => ['id' => $id, 'name' => $name, 'icon' => '', 'created_at' => '2020-01-01',
            'active' => true, 'notes' => '', 'obis' => $obis, 'meter_group_id' => 'g_dt', 'devices' => $dev($id)];
        $this->store->write('strom/meters.json', [$meter('m_ht', 'HT', '1.8.1'), $meter('m_nt', 'NT', '1.8.2')]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2020-01-01']]);
        $by = [];
        foreach (['m_ht' => 4.0, 'm_nt' => 2.0] as $id => $perDay) {
            $c = 0.0;
            for ($d = new \DateTimeImmutable('2024-01-01'); $d->format('Y-m-d') <= '2026-12-01'; $d = $d->modify('first day of next month')) {
                $by[$id][] = [$d->format('Y-m-d'), $c];
                // NT im August ohne Bezug (Urlaub, Speicher): eine Prognosezeile mit 0 kWh
                $c += $ntEmptyAugust && $id === 'm_nt' && $d->format('m') === '08' ? 0.0 : $perDay * (int)$d->format('t');
            }
        }
        $this->counters('strom', $by);
        $this->contracts->create('strom', $prices + ['meter_id' => null, 'meter_group_id' => 'g_dt', 'provider' => 'Musterwerk', 'start' => '2024-01-01',
            'base_prices' => [['from' => '2024-01-01', 'eur_per_month' => 10.0]], 'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 60.0]]]);
    }

    /** Preise wie im Fall „datiert“: HT 30 → 33 ct ab 11.01.2027, NT 20 → 22 ct ab 15.03.2027, allgemein 25 ct. */
    private const DATED = ['working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 25.0]], 'working_prices_by_meter' => [
        'm_ht' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0], ['from' => '2027-01-11', 'ct_per_kwh' => 33.0]],
        'm_nt' => [['from' => '2024-01-01', 'ct_per_kwh' => 20.0], ['from' => '2027-03-15', 'ct_per_kwh' => 22.0]],
    ]];

    /** HT im Fall „datiert“, von Hand (s. testRegistersFollowADatedGroupPriceDayByDay) */
    private const HT_DATED = ['2026-12' => 37.20, '2027-01' => 39.72, '2027-02' => 36.96, '2027-03' => 40.92, '2027-04' => 39.60, '2027-05' => 40.92,
        '2027-06' => 39.60, '2027-07' => 40.92, '2027-08' => 40.92, '2027-09' => 39.60, '2027-10' => 40.92, '2027-11' => 39.60];

    /** @return array<string,array<string,mixed>> ym → Prognosemonat eines Zählwerks oder der Gruppe */
    private function rows(string $id, string $stand = self::STAND): array
    {
        $target = $this->meters->target('strom', $id);
        self::assertNotNull($target, $id);
        $f = $this->consumption->atDate($stand, fn() => $this->svc(ForecastService::class)->forMeter('strom', (array)$target));
        self::assertTrue((bool)($f['valid'] ?? false), "$id: Prognose gültig");
        return array_column($f['forecast'], null, 'ym');
    }

    /**
     * Je Monat, den die Gruppe und alle Zählwerke prognostizieren: Menge der Gruppe = Summe der Zählwerke (± 0,1 kWh, je Zeile
     * gerundet), Kosten der Gruppe = Summe der Zählwerke + feste Kosten der Gruppe, auf den Cent.
     *
     * @param array<string,array<string,mixed>> $group
     * @param list<array<string,array<string,mixed>>> $registers
     * @return int Zahl der verglichenen Monate
     */
    private function assertGroupIsItsRegisters(array $group, array $registers, string $label): int
    {
        $n = 0;
        foreach ($group as $ym => $g) {
            if (array_filter($registers, fn($r) => !isset($r[$ym])) !== []) continue;
            $cost = 0.0; $kwh = 0.0;
            foreach ($registers as $r) { $cost += (float)$r[$ym]['cost_estimated']; $kwh += (float)$r[$ym]['kwh']; }
            self::assertEqualsWithDelta($kwh, (float)$g['kwh'], 0.11, "$label $ym: Menge der Gruppe = Zählwerke");
            self::assertEqualsWithDelta(round($cost + round((float)$g['fixed_eur'], 2), 2), (float)$g['cost_estimated'], 0.001,
                sprintf('%s %s: Gruppe %.2f = Zählwerke %.2f + feste Kosten %.2f', $label, $ym, $g['cost_estimated'], $cost, $g['fixed_eur']));
            foreach ($registers as $r) {
                self::assertSame(0.0, (float)$r[$ym]['fixed_eur'], "$label $ym: das Zählwerk ohne Grundpreis");
                self::assertNull($r[$ym]['advance_estimated'], "$label $ym: das Zählwerk ohne Abschlag");
            }
            $n++;
        }
        return $n;
    }

    /** @param array<string,array<string,mixed>> $rows @param array<string,float> $expected ym → € */
    private static function assertCosts(array $expected, array $rows, string $label): void
    {
        self::assertSame(array_keys($expected), array_slice(array_keys($rows), 0, count($expected)), "$label: Monate");
        foreach ($expected as $ym => $eur) self::assertEqualsWithDelta($eur, (float)$rows[$ym]['cost_estimated'], 0.001, "$label $ym");
    }

    /**
     * Datierte Preise, nicht am Monatsersten und je Zählwerk verschieden: HT 30 ct, ab 11.01.2027 33 ct; NT 20 ct, ab 15.03.2027
     * 22 ct; der allgemeine Arbeitspreis des Vertrags (25 ct) gilt für keines der beiden. NT ohne Bezug im August.
     *
     * Von Hand, HT 4 kWh am Tag: Dezember 124 × 0,30 = 37,20; Januar 10 Tage 40 × 0,30 + 21 Tage 84 × 0,33 = 12,00 + 27,72 = 39,72;
     * Februar bis November 303 Tage, 1.212 kWh × 0,33 = 399,96 (Februar 112 × 0,33 = 36,96, Monate mit 30 Tagen 39,60, mit 31
     * Tagen 40,92). HT 476,88 € für 1.460 kWh.
     * NT 2 kWh am Tag: Dezember und Januar je 62 × 0,20 = 12,40; Februar 56 × 0,20 = 11,20; März 14 Tage 28 × 0,20 + 17 Tage
     * 34 × 0,22 = 5,60 + 7,48 = 13,08; April bis November ohne August 426 kWh × 0,22 = 93,72 (je Monat 60 × 0,22 = 13,20 bzw.
     * 62 × 0,22 = 13,64); August 0 kWh = 0,00. NT 142,80 € für 668 kWh.
     * Gruppe 476,88 + 142,80 + 12 × 10 = 739,68 €. Bis dahin rechneten die Zählwerke 1.460 × 0,30 = 438,00 € und
     * 668 × 0,20 = 133,60 €, zusammen 51,08 € unter der Gruppe ohne Grundpreis.
     */
    public function testRegistersFollowADatedGroupPriceDayByDay(): void
    {
        $this->doubleTariff(['working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 25.0]], 'working_prices_by_meter' => [
            'm_ht' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0], ['from' => '2027-01-11', 'ct_per_kwh' => 33.0]],
            'm_nt' => [['from' => '2024-01-01', 'ct_per_kwh' => 20.0], ['from' => '2027-03-15', 'ct_per_kwh' => 22.0]],
        ]], true);
        $ht = $this->rows('m_ht');
        $nt = $this->rows('m_nt');
        $group = $this->rows('g_dt');
        $m30 = 39.60; $m31 = 40.92;
        self::assertCosts(['2026-12' => 37.20, '2027-01' => 39.72, '2027-02' => 36.96, '2027-03' => $m31, '2027-04' => $m30, '2027-05' => $m31,
            '2027-06' => $m30, '2027-07' => $m31, '2027-08' => $m31, '2027-09' => $m30, '2027-10' => $m31, '2027-11' => $m30], $ht, 'HT');
        $n30 = 13.20; $n31 = 13.64;
        self::assertCosts(['2026-12' => 12.40, '2027-01' => 12.40, '2027-02' => 11.20, '2027-03' => 13.08, '2027-04' => $n30, '2027-05' => $n31,
            '2027-06' => $n30, '2027-07' => $n31, '2027-08' => 0.0, '2027-09' => $n30, '2027-10' => $n31, '2027-11' => $n30], $nt, 'NT');
        $sum = fn(array $rows) => round(array_sum(array_column(array_slice($rows, 0, 12), 'cost_estimated')), 2);
        self::assertSame([476.88, 142.80, 739.68], [$sum($ht), $sum($nt), $sum($group)]);
        // der Preis des Monats passt zum Betrag, auch im Monat mit dem Wechsel und im Monat ohne Bezug (Werkstatt: unit_eur)
        self::assertEqualsWithDelta(39.72 / 124 * 100, (float)$ht['2027-01']['working_price_ct'], 0.0001);
        self::assertEqualsWithDelta(0.3203, (float)$ht['2027-01']['unit_eur'], 0.0001);
        self::assertEqualsWithDelta(13.08 / 62 * 100, (float)$nt['2027-03']['working_price_ct'], 0.0001);
        self::assertSame([0.0, 22.0, 0.22], [(float)$nt['2027-08']['kwh'], (float)$nt['2027-08']['working_price_ct'], (float)$nt['2027-08']['unit_eur']],
            'August ohne Bezug: der Preis des NT-Zählwerks nach dem Wechsel');
        self::assertSame(12, $this->assertGroupIsItsRegisters($group, [$ht, $nt], 'datiert'));
    }

    /**
     * Ein Preis für alle Zählwerke (kein `working_prices_by_meter`): 25 ct, ab 17.02.2027 28 ct. Das Zählwerk folgt dem datierten
     * Preis. Die Gruppe rechnet hier ihre eigene Menge (nicht die Summe der Zählwerke), deshalb gilt die Cent-Gleichheit nicht.
     * Von Hand, HT: Januar 124 × 0,25 = 31,00; Februar 16 Tage 64 × 0,25 + 12 Tage 48 × 0,28 = 16,00 + 13,44 = 29,44; März
     * 124 × 0,28 = 34,72.
     */
    public function testWithOnePriceForAllTheRegisterFollowsItsDate(): void
    {
        $this->doubleTariff(['working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 25.0], ['from' => '2027-02-17', 'ct_per_kwh' => 28.0]]]);
        $ht = $this->rows('m_ht');
        foreach (['2027-01' => 31.00, '2027-02' => 29.44, '2027-03' => 34.72] as $ym => $eur) {
            self::assertEqualsWithDelta($eur, (float)$ht[$ym]['cost_estimated'], 0.001, "HT $ym");
        }
    }

    /**
     * An Tagen ohne Preis für das Zählwerk (hier: nach dem Vertragsende ohne Verlängerung, 20.05.2027) bleibt jeder bei seinem
     * eigenen Ersatzpreis, dem letzten bekannten Preis (Lead, Frage F1 A): das Zählwerk 30 ct aus seinen Monatszeilen. Dort gilt
     * die Cent-Gleichheit nicht; in den Monaten mit Vertrag schon.
     * Von Hand, HT: Mai 20 Tage 80 × 0,33 + 11 Tage 44 × 0,30 = 26,40 + 13,20 = 39,60; Juni 120 × 0,30 = 36,00.
     */
    public function testDaysWithoutAContractKeepTheRegistersOwnLastPrice(): void
    {
        $this->doubleTariff(['end' => '2027-05-20', 'auto_renews' => false, 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 25.0]],
            'working_prices_by_meter' => [
                'm_ht' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0], ['from' => '2027-01-11', 'ct_per_kwh' => 33.0]],
                'm_nt' => [['from' => '2024-01-01', 'ct_per_kwh' => 20.0]]]]);
        $ht = $this->rows('m_ht');
        $nt = $this->rows('m_nt');
        self::assertEqualsWithDelta(39.60, (float)$ht['2027-05']['cost_estimated'], 0.001);
        self::assertEqualsWithDelta(36.00, (float)$ht['2027-06']['cost_estimated'], 0.001);
        $group = array_filter($this->rows('g_dt'), fn($r) => $r['ym'] <= '2027-04', ARRAY_FILTER_USE_BOTH);
        self::assertSame(5, $this->assertGroupIsItsRegisters($group, [$ht, $nt], 'mit Vertrag'));
    }

    /**
     * Das HT-Zählwerk hatte bis 31.12.2025 einen eigenen Vertrag (40 ct, Grundpreis 5 €, Abschlag 30 €, ohne Angabe zur
     * Verlängerung, also weiterlaufend), seit 01.01.2026 gilt der Gruppenvertrag (Preise wie „datiert“). Die Prognose folgt an
     * jedem Tag dem Vertrag, der gilt: dem der Gruppe, ohne Grundpreis und Abschlag des alten Vertrags. Bis dahin sah die
     * Prognose des Zählwerks nur den eigenen Vertrag und schrieb ihn fort: Januar 2027 124 × 0,40 + 5 = 54,60 € statt 39,72 €,
     * dazu 30 € Abschlag.
     */
    public function testAnEarlierOwnContractEndsWhereTheGroupContractBegins(): void
    {
        $this->doubleTariff(['start' => '2026-01-01'] + self::DATED);
        $this->contracts->create('strom', ['meter_id' => 'm_ht', 'provider' => 'Eigenwerk', 'start' => '2024-01-01', 'end' => '2025-12-31',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 40.0]], 'base_prices' => [['from' => '2024-01-01', 'eur_per_month' => 5.0]],
            'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 30.0]]]);
        $ht = $this->rows('m_ht');
        self::assertCosts(self::HT_DATED, $ht, 'HT');
        self::assertSame(12, $this->assertGroupIsItsRegisters($this->rows('g_dt'), [$ht, $this->rows('m_nt')], 'nach eigenem Vertrag'));
    }

    /**
     * Der Gruppenvertrag endete am 30.06.2026 und läuft ohne Kündigung weiter (Lektion 101); der Preiswechsel steht im
     * weiterlaufenden Vertrag. Dieselben Beträge wie „datiert“, die Gruppe bleibt die Summe ihrer Zählwerke.
     */
    public function testARenewedGroupContractKeepsItsDatedPrices(): void
    {
        $this->doubleTariff(['end' => '2026-06-30'] + self::DATED);
        $ht = $this->rows('m_ht');
        $group = $this->rows('g_dt');
        self::assertCosts(self::HT_DATED, $ht, 'HT');
        self::assertSame(12, $this->assertGroupIsItsRegisters($group, [$ht, $this->rows('m_nt')], 'weiterlaufend'));
        // fortgeschrieben wie die Gruppe (Stern in der Prognosetabelle); bis dahin am Zählwerk immer false
        $flag = fn(array $rows) => array_map(fn($r) => $r['contract_assumed'], array_slice($rows, 0, 12, true));
        self::assertSame($flag($group), $flag($ht));
        self::assertNotContains(false, $flag($ht), 'jeder Monat nach dem Ende läuft weiter');
    }

    /**
     * Ein Folgevertrag der Gruppe ab 15.02.2027 (HT 34 ct, NT 23 ct) löst den ersten (HT 30, NT 20 ct, bis 14.02.2027) ab.
     * Von Hand: Februar HT 14 Tage 56 × 0,30 + 14 Tage 56 × 0,34 = 16,80 + 19,04 = 35,84; NT 28 × 0,20 + 28 × 0,23 = 5,60 +
     * 6,44 = 12,04; März HT 124 × 0,34 = 42,16, NT 62 × 0,23 = 14,26.
     */
    public function testASuccessorGroupContractTakesOverOnItsDay(): void
    {
        $this->doubleTariff(['end' => '2027-02-14', 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 25.0]], 'working_prices_by_meter' => [
            'm_ht' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0]], 'm_nt' => [['from' => '2024-01-01', 'ct_per_kwh' => 20.0]]]]);
        $this->contracts->create('strom', ['meter_id' => null, 'meter_group_id' => 'g_dt', 'provider' => 'Folgewerk', 'start' => '2027-02-15',
            'working_prices' => [['from' => '2027-02-15', 'ct_per_kwh' => 28.0]], 'working_prices_by_meter' => [
                'm_ht' => [['from' => '2027-02-15', 'ct_per_kwh' => 34.0]], 'm_nt' => [['from' => '2027-02-15', 'ct_per_kwh' => 23.0]]],
            'base_prices' => [['from' => '2027-02-15', 'eur_per_month' => 12.0]], 'advance_payments' => [['from' => '2027-02-15', 'amount_eur' => 70.0]]]);
        $ht = $this->rows('m_ht');
        $nt = $this->rows('m_nt');
        foreach (['2027-01' => [37.20, 12.40], '2027-02' => [35.84, 12.04], '2027-03' => [42.16, 14.26]] as $ym => [$h, $n]) {
            self::assertEqualsWithDelta($h, (float)$ht[$ym]['cost_estimated'], 0.001, "HT $ym");
            self::assertEqualsWithDelta($n, (float)$nt[$ym]['cost_estimated'], 0.001, "NT $ym");
        }
        self::assertSame(12, $this->assertGroupIsItsRegisters($this->rows('g_dt'), [$ht, $nt], 'Folgevertrag'));
    }

    /**
     * Preise je Monat (`price_model: monthly`) je Zählwerk bis November 2026: HT vor 2026 28 ct, im Monat m von 2026 30 + m ct;
     * NT vor 2026 18 ct, 2026 20 + m/2 ct. Dezember 2026 läuft (übernommen: Preis von November), danach derselbe Monat von 2026
     * (angenommen).
     *
     * Von Hand, HT: Dezember 124 × 0,41 = 50,84; 2027 je Monat 4 kWh × Tage × (30 + m) ct: 38,44 + 35,84 + 40,92 + 40,80 + 43,40 +
     * 43,20 + 45,88 + 47,12 + 46,80 + 49,60 + 49,20 = 481,20; HT 532,04 €. NT: Dezember 62 × 0,255 = 15,81; 2027: 12,71 + 11,76 +
     * 13,33 + 13,20 + 13,95 + 13,80 + 14,57 + 14,88 + 14,70 + 15,50 + 15,30 = 153,70; NT 169,51 €. Gruppe 532,04 + 169,51 + 120 =
     * 821,55 €. Bis dahin rechneten die Zählwerke zum letzten Preis: 1.460 × 0,41 = 598,60 € und 730 × 0,255 = 186,15 €.
     */
    public function testRegistersFollowMonthlyPricesAndNameTheirOrigin(): void
    {
        $list = function (float $before, callable $in2026): array {
            $out = [];
            for ($d = new \DateTimeImmutable('2024-01-01'); $d->format('Y-m') <= '2026-11'; $d = $d->modify('first day of next month')) {
                $out[] = ['from' => $d->format('Y-m-d'), 'ct_per_kwh' => $d->format('Y') === '2026' ? $in2026((int)$d->format('n')) : $before];
            }
            return $out;
        };
        $this->doubleTariff(['price_model' => 'monthly', 'working_prices' => [], 'working_prices_by_meter' => [
            'm_ht' => $list(28.0, fn(int $m) => 30.0 + $m), 'm_nt' => $list(18.0, fn(int $m) => 20.0 + $m / 2)]]);
        $ht = $this->rows('m_ht');
        $nt = $this->rows('m_nt');
        $group = $this->rows('g_dt');
        self::assertCosts(['2026-12' => 50.84, '2027-01' => 38.44, '2027-02' => 35.84, '2027-03' => 40.92, '2027-04' => 40.80, '2027-05' => 43.40,
            '2027-06' => 43.20, '2027-07' => 45.88, '2027-08' => 47.12, '2027-09' => 46.80, '2027-10' => 49.60, '2027-11' => 49.20], $ht, 'HT');
        self::assertCosts(['2026-12' => 15.81, '2027-01' => 12.71, '2027-02' => 11.76, '2027-03' => 13.33, '2027-04' => 13.20, '2027-05' => 13.95,
            '2027-06' => 13.80, '2027-07' => 14.57, '2027-08' => 14.88, '2027-09' => 14.70, '2027-10' => 15.50, '2027-11' => 15.30], $nt, 'NT');
        $sum = fn(array $rows) => round(array_sum(array_column(array_slice($rows, 0, 12), 'cost_estimated')), 2);
        self::assertSame([532.04, 169.51, 821.55], [$sum($ht), $sum($nt), $sum($group)]);
        self::assertSame(12, $this->assertGroupIsItsRegisters($group, [$ht, $nt], 'je Monat'));

        // Herkunft in der Ansicht des Zählwerks: der laufende Monat übernommen, die künftigen angenommen
        self::assertSame(['from' => '2026-11', 'running' => true], $ht['2026-12']['price_carried'] ?? null);
        self::assertSame(['from' => '2026-01', 'same_month' => true], $ht['2027-01']['price_assumed'] ?? null);
        self::assertSame(['from' => '2026-11', 'same_month' => true], $nt['2027-11']['price_assumed'] ?? null);
        // Übersicht (Home Assistant) und KI lesen dieselben Zeilen
        $summary = array_column($this->svc(SummaryService::class)->build('strom', null, self::STAND)['meters'], null, 'meter_id');
        self::assertSame(['cost' => 532.04, 'price_assumed' => 11], ['cost' => $summary['m_ht']['forecast_12m']['cost'] ?? null,
            'price_assumed' => $summary['m_ht']['forecast_12m']['price_assumed'] ?? null], '/api/summary: forecast_12m am HT-Zählwerk');
        // die KI rechnet die Prognose am Tag der Uhr (in Betrieb derselbe wie der des Kontexts): hier der Stand des Haushalts,
        // sonst wäre der Januar 2027 ab dem 01.01.2027 der laufende Monat (Zeitreise)
        $ki = $this->consumption->atDate(self::STAND, fn() => $this->tool('get_forecast', ['utility' => 'strom', 'meter' => 'm_nt'], self::STAND));
        $jan = array_values(array_filter($ki['months'], fn($r) => $r['ym'] === '2027-01'))[0] ?? [];
        self::assertSame([12.71, '2026-01'], [$jan['cost'] ?? null, $jan['price_from'] ?? null], 'KI: Betrag und Herkunft am NT-Zählwerk');

        // Ein Monat später (20.01.2027): Der Januar läuft, er rechnet übernommen mit dem Preis von November 2026
        // (124 × 0,41 = 50,84 statt angenommen 38,44 €); Zählwerk und Gruppe bleiben zusammen
        $later = '2027-01-20';
        [$ht2, $nt2, $group2] = [$this->rows('m_ht', $later), $this->rows('m_nt', $later), $this->rows('g_dt', $later)];
        self::assertEqualsWithDelta(50.84, (float)$ht2['2027-01']['cost_estimated'], 0.001, 'HT Januar am 20.01.2027');
        self::assertSame(['from' => '2026-11', 'running' => true], $ht2['2027-01']['price_carried'] ?? null);
        self::assertSame(['from' => '2026-02', 'same_month' => true], $ht2['2027-02']['price_assumed'] ?? null);
        self::assertSame(12, $this->assertGroupIsItsRegisters($group2, [$ht2, $nt2], 'am 20.01.2027'));
    }

    /**
     * Schaufenster (Hybrid-Wärmepumpe mit Doppeltarifzähler, Gruppenvertrag `c_strom_wp`: HT über den allgemeinen Arbeitspreis
     * 27,4 ct, NT 21,6 ct je Zählwerk), wie c1 es zuerst gebaut hatte: ein neuer allgemeiner Arbeitspreis 26,8 ct ab 01.01.2027,
     * dazu NT 20,5 ct ab 10.02.2027. Die Mengen bleiben; je Monat ändert sich das HT-Zählwerk ab Januar um −0,6 ct je kWh, das
     * NT-Zählwerk im Februar an 19 von 28 Tagen und ab März ganz um −1,1 ct je kWh. Bis dahin blieben beide Zählwerke stehen,
     * und die Gruppe lag 1,11 € neben „Zählwerke + Grundpreis“.
     */
    public function testShowcaseRegistersFollowAPriceChangeOfTheGroup(): void
    {
        $this->persona('demo');
        $today = '2026-06-15';
        $ids = ['m_strom_wp_ht', 'm_strom_wp_nt', 'g_strom_wp'];
        $before = array_map(fn($id) => $this->rows($id, $today), $ids);        $all = $this->store->read('strom/contracts.json', []);
        foreach ($all as &$c) {
            if (($c['id'] ?? null) !== 'c_strom_wp') continue;
            $c['working_prices'][] = ['from' => '2027-01-01', 'ct_per_kwh' => 26.8];
            $c['working_prices_by_meter']['m_strom_wp_nt'][] = ['from' => '2027-02-10', 'ct_per_kwh' => 20.5];
        }
        unset($c);
        $this->store->write('strom/contracts.json', $all);
        [$ht, $nt, $group] = array_map(fn($id) => $this->rows($id, $today), $ids);

        $share = ['2027-02' => 19 / 28];
        foreach ([[$before[0], $ht, 0.6, 'HT'], [$before[1], $nt, 1.1, 'NT']] as [$old, $new, $deltaCt, $label]) {
            foreach ($new as $ym => $r) {
                self::assertSame($old[$ym]['kwh'], $r['kwh'], "$label $ym: dieselbe Menge");
                $part = $ym < '2027-01' || ($label === 'NT' && $ym < '2027-02') ? 0.0 : ($label === 'NT' ? ($share[$ym] ?? 1.0) : 1.0);
                // zwei auf den Cent gerundete Beträge und eine auf 0,1 kWh gerundete Menge: höchstens gut ein Cent Spiel
                self::assertEqualsWithDelta((float)$old[$ym]['cost_estimated'] - (float)$r['kwh'] * $part * $deltaCt / 100, (float)$r['cost_estimated'], 0.011,
                    "$label $ym: Betrag folgt dem Preis der Gruppe");
            }
        }
        self::assertGreaterThanOrEqual(12, $this->assertGroupIsItsRegisters($group, [$ht, $nt], 'Schaufenster'));
    }

    /**
     * Was `docs/referenz/api.md` (DE und EN) zur Prognose eines Zählwerks zusagt, halten die Tests dieser Klasse: die Felder der
     * Herkunft, die Gleichheit mit `fixed_eur` und die Ausnahme an Tagen ohne Preis.
     */
    public function testTheReferenceSaysWhatTheRegisterPays(): void
    {
        foreach (['de' => ['tagesgenau', 'auf den Cent', 'letzten bekannten Preis', 'einem Preis für alle', 'endet, wo der Gruppenvertrag beginnt'],
                  'en' => ['day by day', 'to the cent', 'last known price', 'one price for all', 'ends where the group contract begins']] as $lang => $words) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/' . ($lang === 'en' ? 'en/' : '') . 'referenz/api.md');
            self::assertStringContainsString('<!-- doc-claim: register-price -->', $md, $lang);
            $claim = (string)preg_replace('/\s+/u', ' ', explode('<!-- /doc-claim -->', explode('<!-- doc-claim: register-price -->', $md, 2)[1], 2)[0]);
            foreach (['*(v3.15.0)*', '`price_carried`', '`price_assumed`', '`fixed_eur`', ...$words] as $s) self::assertStringContainsString($s, $claim, "$lang: $s");
        }
    }

    /**
     * Unordentlicher Haushalt (tests/fixtures/messy-household/: Strom einmal im Jahr an wechselnden Tagen abgelesen) als
     * HT-Zählwerk, dazu ein NT-Zählwerk mit eigenen, unregelmäßigen Ablesungen, die früher enden: Die Prognosen beginnen in
     * verschiedenen Monaten. Gruppenvertrag mit Preiswechseln mitten im Monat (HT ab 17.04.2026, NT ab 03.09.2026).
     */
    public function testMessyHouseholdKeepsGroupAndRegistersTogether(): void
    {
        $this->messy();
        $this->store->write('strom/contracts.json', []);   // ein eigener Vertrag des Zählwerks rechnete an der Gruppe vorbei
        $ht = $this->meters->list('strom')[0];
        $nt = $this->meters->create('strom', ['name' => 'NT', 'installed_on' => '2023-01-01', 'initial_counter' => 0]);
        $all = $this->store->read('strom/readings.json', []);
        foreach (['2023-04-18' => 210.0, '2023-09-02' => 470.0, '2024-02-27' => 900.0, '2024-03-05' => 915.0, '2024-10-30' => 1350.0,
                  '2025-06-14' => 1790.0, '2025-12-05' => 2150.0] as $d => $c) {
            $all[] = ['id' => 'r_nt_' . $d, 'meter_id' => $nt['id'], 'device_id' => $nt['devices'][0]['id'], 'date' => $d, 'counter' => $c,
                'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write('strom/readings.json', $all);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_dt', 'name' => 'Doppeltarif', 'created_at' => '2023-01-01']]);
        foreach ([$ht['id'], $nt['id']] as $id) $this->meters->update('strom', (string)$id, ['meter_group_id' => 'g_dt']);
        $this->contracts->create('strom', ['meter_group_id' => 'g_dt', 'provider' => 'Musterwerk', 'start' => '2023-01-01',
            'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 34.0]],
            'working_prices_by_meter' => [
                (string)$ht['id'] => [['from' => '2023-01-01', 'ct_per_kwh' => 34.0], ['from' => '2026-04-17', 'ct_per_kwh' => 37.5]],
                (string)$nt['id'] => [['from' => '2023-01-01', 'ct_per_kwh' => 24.0], ['from' => '2026-09-03', 'ct_per_kwh' => 26.25]]],
            'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => 12.0]], 'advance_payments' => [['from' => '2023-01-01', 'amount_eur' => 80.0]]]);

        $stand = '2026-01-20';
        $rHt = $this->rows((string)$ht['id'], $stand);
        $rNt = $this->rows((string)$nt['id'], $stand);
        $group = $this->rows('g_dt', $stand);
        self::assertNotSame(array_key_first($rHt), array_key_first($rNt), 'die Zählwerke beginnen ihre Prognose in verschiedenen Monaten');
        self::assertGreaterThanOrEqual(10, $this->assertGroupIsItsRegisters($group, [$rHt, $rNt], 'unordentlich'));
        // Preis des Monats je Zählwerk, nach Tagen: April 16 Tage zu 34 und 14 Tage zu 37,5 ct; September 2 Tage zu 24 und 28 zu 26,25 ct
        self::assertEqualsWithDelta((16 * 34.0 + 14 * 37.5) / 30, (float)$rHt['2026-04']['working_price_ct'], 0.0001);
        self::assertEqualsWithDelta(37.5, (float)$rHt['2026-05']['working_price_ct'], 0.0001);
        self::assertEqualsWithDelta((2 * 24.0 + 28 * 26.25) / 30, (float)$rNt['2026-09']['working_price_ct'], 0.0001);
        self::assertEqualsWithDelta(26.25, (float)$rNt['2026-10']['working_price_ct'], 0.0001);
    }
}
