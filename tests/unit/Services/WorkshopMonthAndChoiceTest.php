<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopReportModel;
use Energietracker\Services\WorkshopReportService;
use Energietracker\Tests\Support\ServiceTestCase;
use Energietracker\Tests\Support\StagesInvariants;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (skw, L-SK5) — zwei Stellen der Werkstatt, an denen Seite und Bericht anders sprachen, als gerechnet war:
 * - „… € weniger im Monat“ ist der Unterschied der Jahresbeträge ÷ 12, gerundet (85,82 € im Jahr sind 7 € im Monat), nicht der
 *   Unterschied zweier gerundeter Monatsbeträge (349 − 341 = 8). Dieselbe Zahl in der Treppe, in der Summe der Hebel, im Satz
 *   unter „Unser Monat“ und im Bericht.
 * - „Eure Wahl“ zählt die Technik auf: dort heißt die Wärmepumpe „Wärmepumpe“, nicht „Nur Wärmepumpe“ (das bleibt die Kachel).
 */
#[CoversClass(ScenarioStages::class)]
#[CoversClass(WorkshopReportModel::class)]
final class WorkshopMonthAndChoiceTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';

    private ScenarioStages $st;

    private function load(string $persona): void
    {
        $file = __DIR__ . "/../../../demo-data/personas/$persona.json";
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        $this->st = new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals);
    }

    private function lang(string $l): void
    {
        $this->settings->set(['language' => $l]);
        $this->i18n->setLocale($l);
    }

    /** Halb weg von null wie PHPs round(), in ganzen Cent: 85,82 € im Jahr sind 7 € im Monat, 6,00 € genau 0,50 € → 1 €. */
    private static function byHand(float $from, float $to): int
    {
        $d = (int)round($to * 100) - (int)round($from * 100);
        $m = abs($d) / 1200;
        return (int)(($d <=> 0) * floor($m + 0.5));
    }

    public function testMonthDeltaByHand(): void
    {
        self::assertSame(-7, ScenarioStages::monthDelta(4182.31, 4096.49), '85,82 € im Jahr');
        self::assertSame(7, ScenarioStages::monthDelta(4096.49, 4182.31));
        self::assertSame(-1, ScenarioStages::monthDelta(100.0, 94.0), 'genau 0,50 € im Monat: weg von null');
        self::assertSame(0, ScenarioStages::monthDelta(100.0, 94.01));
        self::assertSame(0, ScenarioStages::monthDelta(5.0, 5.0));
        foreach ([[4392.79, 4221.18], [0.0, -12.0], [1234.56, 1240.55]] as [$a, $b]) self::assertSame(self::byHand($a, $b), ScenarioStages::monthDelta($a, $b));
    }

    /**
     * Gas-Haus mit Hybrid aus dem Ersparten: Unter verschiedenen Hebeln gibt es Fälle, in denen der Unterschied der gerundeten
     * Monate und der gerundete Unterschied auseinanderliegen. In jedem Fall sagen Treppe (Schritte), Seite und Bericht den
     * gerundeten Unterschied der Jahresbeträge.
     */
    public function testTheMonthlyDifferenceComesFromTheYears(): void
    {
        $this->load('eigenheim-klassisch');
        $this->lang('de');
        $apart = 0; $apart2 = 0;
        foreach ([0, 5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 60, 70, 80] as $w) {
            $in = ['saving' => ['room_delta' => -1, 'standby_watt' => $w], 'invest' => ['heating' => 'hybrid', 'hybrid_mode' => 'cheapest'], 'costs' => ['hybrid_eur' => 16000], 'money' => ['mode' => 'own']];
            $r = $this->st->compute($in, self::TODAY);
            StagesInvariants::check($r, "Bereitschaft $w W");
            $lv = array_column(array_filter($r['stairs'], fn($x) => $x['kind'] === 'level'), null, 'key');
            $want = -self::byHand((float)$lv['saved']['eur_year'], (float)$lv['invested']['eur_year']);
            if ($want !== $lv['saved']['eur_month'] - $lv['invested']['eur_month']) $apart++;
            // Treppe: die Schritte von Stufe 3 ergeben den gerundeten Unterschied
            $steps = array_sum(array_map(fn($x) => $x['eur_month'], array_filter($r['stairs'], fn($x) => $x['kind'] === 'step' && $x['stage'] === 'invested')));
            self::assertSame(-$want, $steps, "$w W: Schritte von Stufe 3");
            // Seite und Bericht: dieselbe Rechnung (lib/werkstatt.js stairsView, resultView)
            self::assertSame($want, WorkshopReportModel::stairsView($r, 'saved')['invested']['less'], "$w W: Treppe");
            self::assertSame($want, WorkshopReportModel::resultView($r)['less'], "$w W: Unser Monat");
            $model = (new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts, null))->modelOf($r, null, 'short');
            $text = (string)json_encode($model['chapters'], JSON_UNESCAPED_UNICODE);
            // Kapitel 3: die Summe der Hebel im Monat = Unterschied der Jahre heute → nach dem Sparen
            $want2 = -self::byHand((float)$lv['today']['eur_year'], (float)$lv['saved']['eur_year']);
            if ($want2 !== $lv['today']['eur_month'] - $lv['saved']['eur_month']) $apart2++;
            $saving = array_values(array_filter($model['chapters'], fn($c) => $c['key'] === 'saving'))[0];
            $total = array_values(array_filter($saving['blocks'], fn($x) => $x['t'] === 'table'))[0]['total'];
            self::assertSame((string)$want2, preg_replace('/\D/u', '', (string)$total[2]), "$w W: Summe der Hebel im Bericht");
            if ($want > 0) {
                self::assertGreaterThan(0, preg_match_all('/Dafür zahlt ihr \*\*(\d+)[\s\x{00A0}\x{202F}]€ weniger\*\*/u', $text, $m), "$w W: Satz im Bericht");
                self::assertSame([(string)$want], array_values(array_unique($m[1])), "$w W: Satz im Bericht");
            }
        }
        self::assertGreaterThan(0, $apart, 'mindestens ein Fall, in dem die gerundeten Monate einen anderen Unterschied ergeben');
        self::assertGreaterThan(0, $apart2, 'ebenso für Stufe 2');
    }

    /** „Eure Wahl“ im Bericht: „Wärmepumpe, PV 8 kWp, Speicher 5 kWh“ (vorher „Nur Wärmepumpe, …“), in sieben Sprachen ohne „nur“. */
    public function testTheChoiceNamesTheHeatPumpPlainly(): void
    {
        $this->load('eigenheim-klassisch');
        $r = $this->st->compute(['invest' => ['heating' => 'heat_pump', 'pv_kwp' => 8, 'battery_kwh' => 5, 'feed_in_ct' => 7.5]], self::TODAY);
        $only = ['de' => '/\bnur\b/iu', 'en' => '/\bonly\b/iu', 'fr' => '/\bseule?s?\b/iu', 'it' => '/\bsolo\b/iu', 'es' => '/\bsolo\b/iu', 'pt' => '/\bs[óo]\b/iu', 'nl' => '/\balleen\b/iu'];
        foreach ($only as $l => $re) {
            $this->lang($l);
            $glance = (new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts, null))->modelOf($r, null, 'short')['chapters'][0];
            $choice = '';
            foreach ($glance['blocks'] as $i => $bl) if ($bl['t'] === 'h2' && $bl['text'] === $this->i18n->t('werkstatt.report.choice')) $choice = (string)$glance['blocks'][$i + 1]['text'];
            self::assertStringStartsWith('**' . $this->i18n->t('werkstatt.techValue.heat_pump') . ', ', $choice, $l);
            self::assertDoesNotMatchRegularExpression($re, $choice, "$l: $choice");
            // die Kachel „Was kommt infrage?“ stellt die Wärmepumpe allein dem Hybrid gegenüber und darf „nur“ sagen
            self::assertNotSame($this->i18n->t('werkstatt.tech.heat_pump'), $this->i18n->t('werkstatt.techValue.heat_pump'), $l);
        }
        $this->lang('de');
    }
}
