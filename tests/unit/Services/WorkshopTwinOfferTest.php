<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\WorkshopReportService;
use Energietracker\Tests\Support\WorkshopHouseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#134) — der „Zwilling“: Ein Angebot mit genau den Preisen des heutigen Vertrags kostet genauso viel wie heute, in den drei
 * Stufen, im Bericht, in der Rechnung je Zähler (auch für die KI) und bei „günstigstes Angebot“. Mit Netzentgelt-Reduzierung
 * (§ 14a, Modul 1), Leistungs- und Messpreis der Fernwärme, einem Stichtag mitten im Monat und einem Gruppenvertrag. Bis dahin
 * trug nur „heute“ die festen Kosten neben dem Grundpreis, und die Richtung einer Empfehlung konnte kippen.
 *
 * v3.15.1 (#146) — ein leerer Grundpreis bleibt wie heute, eine eingetragene 0 ist 0 €.
 */
#[CoversClass(ScenarioService::class)]
#[CoversClass(ScenarioStages::class)]
final class WorkshopTwinOfferTest extends WorkshopHouseTestCase
{
    private const FROM_DAY = '2023-06-01';
    /** Strom 9 kWh am Tag. */
    private const KWH = 9 * 365;

    /**
     * Je Fall Art, Ziel, Arbeitspreis, Grundpreis, Felder nur am heutigen Vertrag, Felder an beiden.
     *
     * @return iterable<string,array{string,string,float,float,array<string,mixed>,array<string,mixed>}>
     */
    public static function houses(): iterable
    {
        $reduced = ['grid_reduction' => [['from' => self::FROM_DAY, 'eur_per_year' => 132.0]]];
        yield 'Strom' => ['strom', 'm_strom', 31.0, 12.0, [], []];
        yield 'Strom mit Modul 1' => ['strom', 'm_strom', 31.0, 12.0, $reduced, []];
        yield 'Modul 1 ab Monatsmitte' => ['strom', 'm_strom', 31.0, 12.0, ['grid_reduction' => [['from' => '2026-11-11', 'eur_per_year' => 132.0]]], []];
        $heat = ['capacity_kw' => 9.0, 'capacity_prices' => [['from' => self::FROM_DAY, 'eur_per_kw_year' => 42.0], ['from' => '2027-01-16', 'eur_per_kw_year' => 48.0]],
            'metering_prices' => [['from' => self::FROM_DAY, 'eur_per_year' => 72.0]]];
        yield 'Fernwärme, Angebot nennt Leistungs- und Messpreis' => ['fernwaerme', 'm_waerme', 11.5, 7.0, [], $heat];
        yield 'Fernwärme, Angebot nennt sie nicht' => ['fernwaerme', 'm_waerme', 11.5, 7.0, $heat, []];
        yield 'Gruppe mit Modul 1' => ['strom', 'g_strom', 31.0, 12.0, $reduced, []];
        yield 'Gruppe mit Preisen je Zählwerk' => ['strom', 'g_strom', 31.0, 12.0, $reduced, ['working_prices_by_meter' => ['m_ht' => [['from' => self::FROM_DAY, 'ct_per_kwh' => 33.0]], 'm_nt' => [['from' => self::FROM_DAY, 'ct_per_kwh' => 27.0]]]]];
    }

    /** Haus mit einem heutigen Vertrag und einem Angebot (`c_neu`), dessen Preise um `$less` ct und `$lessBase` € darunter liegen. */
    private function house(string $u, string $target, float $ct, float $base, array $now, array $both, float $less = 0.0, float $lessBase = 0.0): void
    {
        $this->rebuild();
        if ($target === 'g_strom') {
            $this->group('strom', 'g_strom');
            $this->meter('strom', 'm_ht', 9.0, 0.0, 0.7, ['meter_group_id' => 'g_strom']);
            $this->meter('strom', 'm_nt', 9.0, 0.0, 0.3, ['meter_group_id' => 'g_strom']);
        } else $this->meter($u, $target, $u === 'strom' ? 9.0 : 6.0, $u === 'strom' ? 0.0 : 4.0);
        if ($u !== 'strom') { $this->meter('strom', 'm_strom', 9.0); $this->contract('strom', 'm_strom', 30.0, 10.0); }
        $this->contract($u, $target, $ct, $base, $now + $both);
        $this->contract($u, $target, $ct - $less, $base - $lessBase, $both + ['id' => 'c_neu', 'is_shadow' => true, 'shadow_label' => 'Angebot']);
        $this->wire();
    }

    #[DataProvider('houses')]
    public function testTheSamePricesCostTheSame(string $u, string $target, float $ct, float $base, array $now, array $both): void
    {
        $this->house($u, $target, $ct, $base, $now, $both);
        $own = array_key_exists('working_prices_by_meter', $both) ? 0.7 * 33 + 0.3 * 27 : $ct;   // Preis von Hand: der mittlere
        $tariffs = ['Angebot' => ['kind' => 'contract', 'contract_id' => 'c_neu'], 'günstigstes Angebot' => ['kind' => 'cheapest'],
            'Preis von Hand' => ['kind' => 'custom', 'working_price_ct' => $own, 'base_eur_month' => $base]];
        foreach ($tariffs as $name => $t) {
            $in = ['saving' => ['tariffs' => [$u => $t]]];
            $r = $this->ask($in);
            self::assertEqualsWithDelta($r['stages']['today']['eur_year'], $r['stages']['saved']['eur_year'], 0.02, "$name: Stufen");
            // der Rechenweg: fester Betrag vorher und nachher gleich
            foreach ($r['steps'] as $s) foreach ($s['values']['lines'] ?? [] as $l) self::assertEqualsWithDelta($l['fixed_before'], $l['fixed_after'], 0.02, "$name: Rechenweg");
            $w = $this->svc->compute(['utility' => $u, 'meter_id' => $target, 'tariff' => $t], self::TODAY);
            self::assertSame([], array_values(array_intersect(array_column($w['warnings'], 'code'), ['tariff_no_price', 'no_offers'])));
            self::assertEqualsWithDelta(0.0, $w['totals']['delta']['cost'], 0.02, "$name: Rechnung je Zähler");
            foreach ($w['months'] as $m) self::assertEqualsWithDelta($m['base_cost'], $m['scen_cost'], 0.011, "$name: {$m['ym']}");
            // Bericht: dieselbe Rechnung, Stufe 2 so teuer wie heute
            $m = (new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts))->model($in, 'full', self::TODAY);
            $f = array_column($m['figures'], 'value', 'key');
            self::assertSame($f['stairs.today.month'], $f['stairs.saved.month'], "$name: Bericht");
        }
    }

    /** Ein billigeres Angebot spart genau seinen Preisunterschied: 2 ct und 1 € im Monat, auch mit Modul 1 und Leistungspreis. */
    #[DataProvider('houses')]
    public function testACheaperOfferSavesItsDifference(string $u, string $target, float $ct, float $base, array $now, array $both): void
    {
        if (isset($both['working_prices_by_meter'])) { $this->expectNotToPerformAssertions(); return; }
        $this->house($u, $target, $ct, $base, $now, $both, 2.0, 1.0);
        $r = $this->ask(['saving' => ['tariffs' => [$u => ['kind' => 'cheapest']]]]);
        $qty = self::carrier($r['stages']['today'], $u)['qty'];
        self::assertEqualsWithDelta(-$qty * 0.02 - 12, self::steps($r)['contract'], 0.05);
    }

    /** Hand: 9 kWh × 365 × 31 ct + 12 × 12 € − 132 € (Modul 1); ohne Grundpreis bleibt alles wie heute, mit 0 fehlen 144 €. */
    public function testAnEmptyBasePriceStaysAsTodayAndZeroIsZero(): void
    {
        $this->house('strom', 'm_strom', 31.0, 12.0, ['grid_reduction' => [['from' => self::FROM_DAY, 'eur_per_year' => 132.0]]], []);
        $today = self::KWH * 0.31 + 144 - 132;
        $of = function (mixed $base) : array { return $this->ask(['saving' => ['tariffs' => ['strom' => ['kind' => 'custom', 'working_price_ct' => 32.0] + ($base === false ? [] : ['base_eur_month' => $base])]]]); };
        foreach ([false, null, ''] as $empty) {
            $r = $of($empty);
            self::assertEqualsWithDelta($today, $r['stages']['today']['eur_year'], 0.5);
            self::assertEqualsWithDelta(self::KWH * 0.01, self::steps($r)['contract'], 0.05, 'nur 1 ct mehr: ein teurerer Vertrag ist keine Ersparnis');
            self::assertNull($r['inputs']['saving']['tariffs']['strom']['base_eur_month'], 'offen, nicht 0');
            self::assertSame(12.0, array_column($r['carriers'], null, 'key')['strom']['base_eur_month'], 'der Grundpreis von heute steht blass im Feld, ohne Modul 1');
            self::assertSame(json_encode($r), json_encode($this->ask(json_decode((string)json_encode($r['inputs'], JSON_PRESERVE_ZERO_FRACTION), true))), 'wieder gesendet dieselbe Antwort');
        }
        self::assertEqualsWithDelta(self::KWH * 0.01 - 144, self::steps($of(0))['contract'], 0.05);
        self::assertEqualsWithDelta(self::KWH * 0.01, self::steps($of(12))['contract'], 0.05);
        self::assertEqualsWithDelta(self::KWH * 0.01 + 36, self::steps($of(15))['contract'], 0.05);
    }
}
