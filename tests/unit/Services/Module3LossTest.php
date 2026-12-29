<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\De\DeRules;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\Para14aService;
use Energietracker\Services\ReportAdviceService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#149) — Kostet Modul 3 mehr, als es spart (viel Verbrauch im Hochtarif), zählt der Verlust: in der Karte „Modul 1
 * oder 2?“, bei der Eingabe von Hand, im angenommenen Modul 3 und im Jahresbericht. Daneben steht das Ergebnis ohne Modul 3.
 *
 * Von Hand (erfunden): Wärmepumpe mit eigenem Zählpunkt, 2025 je Viertelstunde von 17 bis 20 Uhr 0,4 kWh; Standard 8 ct,
 * Hochtarif 12 ct: 365 × 12 × 0,4 × (8 − 12) ct = −70,08 €. Netzbezug 4.500 kWh, Modul 1 151,40 € (Arbeitspreis 9,52 ct):
 *   Modul 2 0,6 × 9,52 ct × 4.500 = 257,04 €
 *   mit Modul 3   151,40 − 70,08 = 81,32 €, Vorteil 175,72 €, lohnt ab 81,32 ÷ 0,05712 = 1.423,67 → 1.424 kWh
 *   ohne Modul 3  151,40 €, Vorteil 105,64 €, lohnt ab 2.651 kWh
 */
#[CoversClass(Para14aService::class)]
#[CoversClass(DeRules::class)]
#[CoversClass(ReportAdviceService::class)]
final class Module3LossTest extends ServiceTestCase
{
    use ReportFixture;

    private const TODAY = '2026-12-15';
    private const TOU = ['standard_ct' => 8, 'windows' => [['quarters' => [1, 2, 3, 4], 'from' => '17:00', 'to' => '20:00', 'ct' => 12]]];
    private const WITHOUT = ['module1_total_eur' => 151.4, 'advantage_eur' => 105.64, 'break_even_kwh' => 2651];

    private IntervalService $iv;
    private FlexibilityService $flex;

    private function heatPump(bool $real = true): void
    {
        $this->iv = new IntervalService($this->store, $this->settings);
        $this->flex = new FlexibilityService($this->iv, $this->meters, $this->contracts, $this->consumption);
        $this->store->write('strom/meters.json', [['id' => 'm_wp', 'name' => 'Wärmepumpe', 'role' => 'heat_pump', 'created_at' => '2024-01-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => 'd1', 'serial' => null, 'installed_on' => '2024-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]]]);
        $this->store->write('strom/readings.json', [['id' => 'r1', 'meter_id' => 'm_wp', 'date' => '2025-01-01', 'counter' => 0.0, 'device_id' => 'd1'],
            ['id' => 'r2', 'meter_id' => 'm_wp', 'date' => '2026-01-01', 'counter' => 4500.0, 'device_id' => 'd1']]);
        $contract = ['meter_id' => 'm_wp', 'provider' => 'Netzbetrieb Musterstadt', 'start' => '2025-01-01', 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 24.0]]];
        $this->contracts->create('strom', $contract + ['grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 151.4]]] + ($real ? ['grid_tou' => self::TOU] : []));
        if (!$real) $this->contracts->create('strom', $contract + ['is_shadow' => true, 'shadow_label' => 'Preisblatt', 'grid_tou' => self::TOU]);
        $start = $this->iv->yearStart(2025); $e = [];
        foreach ($this->iv->localClock(2025)['minute'] as $i => $min) $e[$start + $i * IntervalService::STEP] = $min >= 1020 && $min < 1200 ? 0.4 : 0.0;
        $this->iv->mergeEnergy('strom', 'm_wp', $e, 'test');
    }

    private function card(array $query = []): array
    {
        return (new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, $this->flex, $this->iv))->evaluate($query, self::TODAY);
    }

    public function testTheCardShowsTheLossAndTheResultWithoutModule3(): void
    {
        $this->heatPump();
        self::assertSame(-70.08, $this->flex->analyze(2025)['module3'][0]['total']['saving_eur']);
        $r = $this->card();
        self::assertSame(['value' => -70.08, 'year' => 2025], $r['prefill']['module3_eur'], 'derselbe Betrag wie auf der Seite Flexibilität');
        self::assertSame([-70.08, 81.32, 175.72, 1424], [$r['result']['module3_eur'], $r['result']['module1_total_eur'], $r['result']['advantage_eur'], $r['result']['break_even_kwh']]);
        self::assertSame(self::WITHOUT, $r['result']['without_module3']);
    }

    /** Von Hand eingetragen geht ein Verlust auch; die übrigen Felder bleiben ab 0, und die Grenze gilt in beide Richtungen. */
    public function testALossCanBeEntered(): void
    {
        $this->heatPump();
        self::assertSame([-20.5, 130.9], array_values(array_intersect_key($this->card(['module3_eur' => '-20,5'])['result'], ['module3_eur' => 1, 'module1_total_eur' => 1])));
        foreach ([['module3_eur' => '-5001'], ['kwh' => '-1'], ['module1_eur' => '-1'], ['ap_ct' => '-1']] as $q) {
            try {
                $this->card($q);
                self::fail(json_encode($q));
            } catch (LocalizedException $e) {
                self::assertSame(['errors.para14a.valueInvalid', array_key_first($q)], [$e->key, $e->params['field']]);
            }
        }
    }

    /** Angenommen per Schattenvertrag: dieselbe Regel in der zweiten Rechnung. */
    public function testTheAssumedModule3CanBeALossToo(): void
    {
        $this->heatPump(false);
        $r = $this->card();
        self::assertNull($r['prefill']['module3_eur']);
        self::assertArrayNotHasKey('without_module3', $r['result'], 'ohne Verlust nichts daneben');
        self::assertSame(-70.08, $r['module3_assumed']['value']);
        self::assertSame([81.32, 175.72], [$r['result_assumed']['module1_total_eur'], $r['result_assumed']['advantage_eur']]);
    }

    /** Ein Gewinn rechnet wie bisher; „lohnt ab“ fällt nie unter 0, auch wenn der Verlust größer ist als Modul 1. */
    public function testBreakEvenNeverFallsBelowZero(): void
    {
        $rule = fn(float $m3) => (new DeRules())->gridModules(['year' => 2027, 'device' => 'heat_pump', 'own_point' => true, 'ap_ct' => 9.52, 'kwh' => 4500.0, 'module3_eur' => $m3]);
        $r = $rule(-300.0);
        self::assertSame([-148.6, 405.64, 0], [$r['module1_total_eur'], $r['advantage_eur'], $r['break_even_kwh']]);
        self::assertSame(self::WITHOUT, $r['without_module3']);
        foreach ([40.0, 0.0, -0.001] as $m3) self::assertArrayNotHasKey('without_module3', $rule($m3), (string)$m3);
        // ohne Netzbezug nur „lohnt ab“
        $open = (new DeRules())->gridModules(['year' => 2027, 'device' => 'heat_pump', 'own_point' => true, 'ap_ct' => 9.52, 'module3_eur' => -70.08]);
        self::assertSame(['module1_total_eur' => 151.4, 'advantage_eur' => null, 'break_even_kwh' => 2651], $open['without_module3']);
    }

    /** Der Jahresbericht nennt den Verlust im Abschnitt Flexibilität und als Hinweis, nicht als Erfolg. */
    public function testTheAnnualReportNamesTheLoss(): void
    {
        $this->i18n->setLocale('de');
        $facts = ['year' => 2025, 'today' => self::TODAY, 'country' => 'DE', 'contracts' => [], 'heating' => [], 'anomalies' => [], 'efficiency' => [], 'heat_pumps' => [],
            'pv' => null, 'flex' => [], 'tenancy' => null, 'co2_claim' => null, 'agenda' => [], 'bills' => [], 'baselines' => [], 'ev' => null, 'totals' => [], 'dismissed' => []];
        $advice = new ReportAdviceService($this->i18n);
        $rules = fn(array $list) => array_values(array_filter($list, fn($i) => $i['rule'] === 'module3'));
        $loss = $advice->evaluate(['module3_eur' => -70.08] + $facts);
        self::assertSame([], $rules($loss['successes']));
        self::assertCount(1, $rules($loss['infos']));
        self::assertStringContainsString($advice->approx(70.08), $rules($loss['infos'])[0]['reason']);
        $gain = $advice->evaluate(['module3_eur' => 70.08] + $facts);
        self::assertCount(1, $rules($gain['successes']));
        self::assertSame([], $rules($gain['infos']));
        self::assertSame([], $rules($advice->evaluate(['module3_eur' => 0.2] + $facts)['infos']));
        self::assertSame([], $rules($advice->evaluate(['module3_eur' => -0.2] + $facts)['infos']), 'unter 1 € nichts zu sagen');

        $this->heatPump();
        $this->iv->mergePrices(array_fill_keys(array_map(fn($i) => $this->iv->yearStart(2025) + $i * 900, range(0, $this->iv->slots(2025) - 1)), 10.0), 'smard');
        $m = $this->reportServices()['model']->build(2025, ['today' => self::TODAY]);
        self::assertSame(-70.08, $m['topics']['flexibility']['module3_eur']);
        self::assertStringContainsString($advice->approx(70.08), (string)$m['topics']['flexibility']['module3_text']);
        self::assertStringNotContainsString('brachte', (string)$m['topics']['flexibility']['module3_text']);
    }
}
