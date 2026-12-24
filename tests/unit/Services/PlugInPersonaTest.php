<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1052, #100) — Der Beispielhaushalt „Wohnung mit Balkonkraftwerk“ (tools/build-personas.mjs).
 *
 * Gegen den Zirkelschluss (Lektion 85): Der wahre Eigenverbrauch kommt aus dem Stundenmodell des Generators
 * (tests/fixtures/plug-in-truth/wohnung-balkonkraftwerk.json), nicht aus der App; die Annahme in den Einstellungen und
 * der Eigenverbrauch, den die App daraus rechnet, liegen nahe daran. Die Amortisation rechnet der Test von Hand aus den
 * Tagesständen der Erzeugung und dem Arbeitspreis des Vertrags nach (eingespielt ohne Fortschreibung bis heute).
 */
#[CoversClass(PvSummaryService::class)]
final class PlugInPersonaTest extends ServiceTestCase
{
    private const PERSONA = 'wohnung-balkonkraftwerk';

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,mixed> */
    private static function persona(): array
    {
        return json_decode((string)file_get_contents(self::root() . '/demo-data/personas/' . self::PERSONA . '.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed> */
    private static function truth(): array
    {
        return json_decode((string)file_get_contents(self::root() . '/tests/fixtures/plug-in-truth/' . self::PERSONA . '.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Der Haushalt, wie die Datei ihn bringt (ohne Fortschreibung bis heute: feste Zahlen). */
    private function importPersona(): array
    {
        $p = self::persona();
        (new BackupService($this->store, $this->i18n))->import($p);
        return $p;
    }

    public function testTheAssumedShareIsCloseToTheTrueSelfConsumption(): void
    {
        $truth = self::truth();
        $p = self::persona();
        $pct = (float)$p['settings']['pv_assumed_self_consumption_pct'];
        self::assertSame((float)$truth['assumed_pct'], $pct, 'die Einstellung ist die Annahme des Generators');
        // gerundet auf 5 %: höchstens 2,5 Punkte neben dem wahren Anteil
        self::assertEqualsWithDelta((float)$truth['share_pct'], $pct, 2.5);
        self::assertGreaterThan(20.0, (float)$truth['share_pct'], 'ein Anteil, den es wirklich gibt');
        self::assertLessThan(95.0, (float)$truth['share_pct'], 'nicht alles selbst genutzt');

        $this->importPersona();
        $pv = (new PvSummaryService($this->consumption, $this->settings))->compute();
        $rows = array_column($pv['monthly'], null, 'ym');
        $gen = 0.0; $own = 0.0;
        foreach ($truth['months'] as $ym => $m) {
            self::assertArrayHasKey($ym, $rows, "Monat $ym");
            // die Erzeugung misst die App aus den Tagesständen genau (zwei Stellen je Stand)
            self::assertEqualsWithDelta((float)$m['generation_kwh'], (float)$rows[$ym]['erzeugung_kwh'], 0.1, "Erzeugung $ym");
            $gen += (float)$rows[$ym]['erzeugung_kwh'];
            $own += (float)$rows[$ym]['eigenverbrauch_kwh'];
        }
        self::assertEqualsWithDelta((float)$truth['generation_kwh'], $gen, 1.0);
        // der angenommene Eigenverbrauch über den ganzen Zeitraum: höchstens 5 % neben dem wahren
        self::assertEqualsWithDelta(1.0, $own / (float)$truth['self_consumption_kwh'], 0.05,
            sprintf('App %.1f kWh, wahr %.1f kWh', $own, (float)$truth['self_consumption_kwh']));
    }

    /**
     * Handrechnung der Amortisation: Erzeugung je Monat aus den Tagesständen (Stand am Ersten des Folgemonats minus
     * Stand am Ersten, auf 0,1 kWh), Eigenverbrauch = Erzeugung × Anteil (auf 0,1 kWh), Ersparnis = Eigenverbrauch × Arbeitspreis.
     * Nutzen seit Inbetriebnahme = Summe; je Jahr = die letzten zwölf Monate; noch nicht zurück: Monate bis zur Investition
     * mit dem Nutzen je Monat, ab dem letzten Monat mit Daten.
     */
    public function testPaybackByHand(): void
    {
        $p = $this->importPersona();
        $meter = $p['utilities']['pv_erzeugung']['meters'][0];
        $counter = [];
        foreach ($p['utilities']['pv_erzeugung']['readings'] as $r) $counter[$r['date']] = (float)$r['counter'];
        $last = max(array_keys($counter));
        $pct = (float)$p['settings']['pv_assumed_self_consumption_pct'];
        $c = array_column($p['utilities']['strom']['contracts'], null, 'id')['c_strom_online'];
        self::assertCount(1, $c['working_prices'], 'ein Arbeitspreis im ganzen Zeitraum der Erzeugung');
        self::assertTrue($c['auto_renews'], 'läuft nach dem Ende weiter (mit demselben Preis)');
        $price = (float)$c['working_prices'][0]['ct_per_kwh'];

        $savings = [];
        for ($ym = substr((string)$meter['commissioned_on'], 0, 7); $ym <= substr($last, 0, 7); $ym = date('Y-m', strtotime("$ym-01 +1 month"))) {
            $next = date('Y-m-d', strtotime("$ym-01 +1 month"));
            $gen = $counter[min($next, $last)] - $counter["$ym-01"];
            // Erzeugung wie angezeigt (0,1 kWh), daraus der Eigenverbrauch (0,1 kWh), daraus die Ersparnis (Cent)
            $savings[$ym] = round(round(round($gen, 1) * $pct / 100, 1) * $price / 100, 2);
        }
        $benefit = round(array_sum($savings), 2);
        $perYear = array_sum(array_slice($savings, -12)) * 12 / count(array_slice($savings, -12));
        $inv = (float)$meter['investment_eur'];
        self::assertLessThan($inv, $benefit, 'im Zeitraum der Datei noch nicht zurück');
        $left = (int)ceil(($inv - $benefit) / ($perYear / 12));
        $breakEven = date('Y-m', strtotime(array_key_last($savings) . "-01 +$left months"));

        $pv = (new PvSummaryService($this->consumption, $this->settings))->compute();
        // Monat für Monat dieselbe Ersparnis wie die Zeilen der App
        $rows = array_column($pv['monthly'], null, 'ym');
        foreach ($savings as $ym => $s) self::assertSame($s, $rows[$ym]['savings_eur'], "Ersparnis $ym");
        $pb = $pv['payback'];
        self::assertSame($inv, $pb['investment_eur']);
        self::assertSame($meter['commissioned_on'], $pb['commissioned_on']);
        self::assertSame($benefit, $pb['benefit_to_date_eur']);
        self::assertEqualsWithDelta($perYear, (float)$pb['avg_benefit_12m_eur'], 0.005);
        self::assertSame(round($inv / $perYear, 1), $pb['years_to_break_even']);
        self::assertSame($breakEven, $pb['break_even_ym']);
        self::assertTrue($pb['break_even_projected']);
    }

    /**
     * Wie die App ihn lädt (DemoService, bis „heute“ fortgeschrieben, auch die Tagesstände aus Home Assistant): der Fall
     * bleibt genannt, kein Monat ist verteilt oder halb, kein Hinweis. Fester Tag, nicht der heutige.
     */
    /** @return array<string,array{0:string}> „heute“ für die Fortschreibung: wie PersonaUseCasesTest, Schalttag, Jahresbeginn */
    public static function todays(): array
    {
        $out = [];
        foreach (['2026-12-10', '2027-01-03', '2027-03-01', '2027-11-20', '2028-02-29'] as $d) $out[$d] = [$d];
        return $out;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('todays')]
    public function testTheLoadedSampleCarriedToTodayShowsTheCaseWithoutNotice(string $today): void
    {
        $demo = new \Energietracker\Services\DemoService($this->store, new BackupService($this->store, $this->i18n), $this->i18n);
        $demo->import(true, $today, self::PERSONA);
        // dieselbe stehende Uhr für die Rechnung (ConsumptionService::atDate), nicht der heutige Tag des Rechners
        $pv = $this->consumption->atDate($today, fn() => (new PvSummaryService($this->consumption, $this->settings))->compute());
        self::assertSame('m_pv_balkon', $pv['plug_in']['meter_id'] ?? null);
        self::assertSame([], $pv['hints']);
        self::assertNull($pv['interpolation']);
        // der Stand von heute zählt bis gestern: der letzte Monat mit Daten ist der von gestern
        $current = substr(date('Y-m-d', (int)strtotime("$today -1 day")), 0, 7);
        $months = array_values(array_filter($pv['monthly'], fn($r) => $r['ym'] >= '2025-04'));
        self::assertSame($current, end($months)['ym'] ?? null, "bis $today fortgeschrieben");
        foreach ($months as $row) {
            // der laufende Monat: Der Stromzähler ist um den Monatsersten abgelesen, die Erzeugung täglich. Er hat noch keinen
            // oder nur einen Teil der Tage (dann ohne Ersparnis bzw. als „zum Teil erfasst“ markiert, wie in jedem Haushalt mit
            // monatlicher Ablesung); jeder Monat davor ist ganz erfasst und hat eine Ersparnis
            if ($row['ym'] === $current) continue;
            self::assertSame([], $row['partial_series'], "$today, Monat {$row['ym']}");
            self::assertNotNull($row['savings_eur'], "$today, Monat {$row['ym']}");
        }
        self::assertTrue($pv['payback']['break_even_projected'] || $pv['payback']['break_even_ym'] !== null);
    }

    /** Die Demo zeigt keinen Hinweis: kein verteilter oder halber Monat, kein Hinweis auf die Einspeisevergütung (L11). */
    public function testTheSampleShowsNoNoticeAndNamesItsCase(): void
    {
        $p = $this->importPersona();
        $pv = (new PvSummaryService($this->consumption, $this->settings))->compute();
        self::assertSame([], $pv['hints']);
        self::assertNull($pv['interpolation']);
        foreach ($pv['monthly'] as $row) {
            if ($row['ym'] < substr((string)$p['utilities']['pv_erzeugung']['meters'][0]['commissioned_on'], 0, 7)) continue;
            self::assertSame([], $row['partial_series'], "Monat {$row['ym']}");
            self::assertTrue($row['covered'], "Monat {$row['ym']}");
            self::assertNotNull($row['savings_eur'], "Monat {$row['ym']}");
        }
        self::assertSame(['meter_id' => 'm_pv_balkon', 'investment_missing' => false], $pv['plug_in']);
        self::assertSame((float)$p['settings']['pv_assumed_self_consumption_pct'], $pv['self_consumption_assumed_pct']);
        // die Zäsur am Stromzähler (Doku §8: was das Gerät am Bezug ändert)
        $strom = $p['utilities']['strom']['meters'][0];
        self::assertSame([['date' => '2025-04-01', 'label' => 'Balkonkraftwerk in Betrieb']], $strom['baseline_events']);
    }
}
