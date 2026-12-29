<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\DynamicTariffService;
use Energietracker\Services\FlexibilityService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Services\Para14aService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (b3b, #89) — „§ 14a vollständig“, von Hand nachgerechnet:
 *   1. Modul 3 per Schattenvertrag, getrennt vom echten Wert (b3b-F5);
 *   2. Netzbezug mit PV aus den Viertelstunden, Kaskade und daneben (b3b-F1 bis F4);
 *   3. Naht für die Wärmepumpe ohne eigenen Zähler (b3b-F7);
 *   4. dynamischer Tarif nur für das Gerät (b3b-F6).
 *
 * Erfundener Haushalt wie Para14aServiceTest: Haushaltszähler (Tarif „Basis“ 30 ct, 12 €/Monat, Modul 1 151,40 € ab
 * 01.01.2026, also AP = (151,40 − 80) ÷ 750 = 9,52 ct, d = 0,6 × 9,52 = 5,712 ct). Stichtag 15.12.2026: gerechnet wird 2027,
 * Umlagen 2027 brutto (0,451 + 1,143) × 1,19 = 1,89686 ct. Viertelstunden im Jahr 2025 (35.040 Plätze).
 */
#[CoversClass(Para14aService::class)]
#[CoversClass(FlexibilityService::class)]
final class Para14aCompleteTest extends ServiceTestCase
{
    private const TODAY = '2026-12-15';
    private const Y = 2025;
    /** Zeitfenster eines Preisblatts: Standard 8 ct, nachts 2 ct, abends 12 ct, ganzjährig */
    private const TOU = ['standard_ct' => 8, 'windows' => [
        ['quarters' => [1, 2, 3, 4], 'from' => '00:00', 'to' => '06:00', 'ct' => 2],
        ['quarters' => [1, 2, 3, 4], 'from' => '17:00', 'to' => '20:00', 'ct' => 12],
    ]];

    private IntervalService $iv;
    private FlexibilityService $flex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->iv = new IntervalService($this->store, $this->settings);
        $this->flex = new FlexibilityService($this->iv, $this->meters, $this->contracts, $this->consumption);
    }

    private function service(?DynamicTariffService $dyn = null, ?\Closure $estimate = null): Para14aService
    {
        return new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, $this->flex, $this->iv, $dyn, $estimate);
    }

    private static function meter(string $id, ?string $role, array $more = []): array
    {
        return $more + ['id' => $id, 'name' => $id, 'icon' => '', 'created_at' => '2024-01-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => "d_$id", 'serial' => "S-$id", 'installed_on' => '2024-01-01', 'initial_counter' => 1000.0,
                           'removed_on' => null, 'final_counter' => null, 'reason' => null]]] + ($role !== null ? ['role' => $role] : []);
    }

    /**
     * @param list<array<string,mixed>> $meters
     * @param array<string,float> $kwh2025 Zähler → Menge 2025 (Ablesungen am 01.01.2025 und 01.01.2026)
     */
    private function house(array $meters, array $kwh2025, bool $wpContract = false, array $wpExtra = []): void
    {
        $this->store->write('strom/meters.json', $meters);
        $rows = [];
        foreach ($kwh2025 as $id => $kwh) {
            $rows[] = ['id' => "r_{$id}_1", 'meter_id' => $id, 'date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => "d_$id"];
            $rows[] = ['id' => "r_{$id}_2", 'meter_id' => $id, 'date' => '2026-01-01', 'counter' => 1000.0 + $kwh, 'device_id' => "d_$id"];
        }
        $this->store->write('strom/readings.json', $rows);
        $this->contracts->create('strom', ['meter_id' => 'm_haus', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]],
            'grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 151.4]]]);
        if ($wpContract) {
            $this->contracts->create('strom', $wpExtra + ['meter_id' => 'm_wp', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Wärmepumpe', 'start' => '2025-01-01',
                'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 24.0]]]);
        }
    }

    /** PV im Haus: Einspeisezähler mit Vergütung 8,2 ct. */
    private function withPv(): void
    {
        $this->settings->set(['active_utilities' => ['strom', 'pv_einspeisung']]);
        $this->store->write('pv_einspeisung/meters.json', [self::meter('m_feed', null)]);
        $this->contracts->create('pv_einspeisung', ['meter_id' => 'm_feed', 'provider' => 'Netzbetrieb Musterstadt', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 8.2]]]);
    }

    /** Viertelstunden 2025 eines Stromzählers: kWh je Platz aus der Minute des Tages (Ortszeit). */
    private function qh(string $meterId, \Closure $kwhAtMinute): void
    {
        $clock = $this->iv->localClock(self::Y);
        $start = $this->iv->yearStart(self::Y);
        $e = [];
        foreach ($clock['minute'] as $i => $min) {
            $v = $kwhAtMinute($min, $clock['month'][$i]);
            if ($v !== null) $e[$start + $i * IntervalService::STEP] = $v;
        }
        $this->iv->mergeEnergy('strom', $meterId, $e, 'test');
    }

    private function shadowTou(string $meterId, string $start, string $label, array $tou = self::TOU): string
    {
        return (string)$this->contracts->create('strom', ['meter_id' => $meterId, 'provider' => 'Netzbetrieb Musterstadt', 'start' => $start,
            'is_shadow' => true, 'shadow_label' => $label, 'working_prices' => [['from' => $start, 'ct_per_kwh' => 30.0]],
            'grid_tou' => $tou])['id'];
    }

    /**
     * Punkt 1 — Modul 3 per Schattenvertrag. Wärmepumpe mit eigenem Zählpunkt, 0,1 kWh je Viertelstunde 2025. Fenster des
     * Schattens (Beginn 2027, nach dem Jahr der Viertelstunden: gilt trotzdem fürs ganze Jahr):
     *   je Tag nachts 24 Plätze × 0,1 kWh × (8 − 2) ct = 14,4 ct, abends 12 × 0,1 × (8 − 12) = −4,8 ct → 9,6 ct
     *   (Zeitumstellung: im März 4 Nachtplätze weniger, im Oktober 4 mehr) → 365 × 9,6 ct = 35,04 €
     * Hauptergebnis ohne Schatten: 0,05712 × 4.500 − 151,40 = 105,64 €. Angenommen: Modul 1 und 3 = 151,40 + 35,04 = 186,44 €,
     * Vorteil 257,04 − 186,44 = 70,60 €, lohnt ab 186,44 ÷ 0,05712 = 3.264,006 → 3.265 kWh.
     */
    public function testShadowModule3IsASecondResultBesideTheRealOne(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0], true);
        $this->qh('m_wp', fn() => 0.1);
        $old = $this->shadowTou('m_wp', '2026-01-01', 'Preisblatt 2026', ['standard_ct' => 8, 'windows' => [['quarters' => [1], 'from' => '00:00', 'to' => '01:00', 'ct' => 7]]]);
        $id = $this->shadowTou('m_wp', '2027-01-01', 'Preisblatt 2027');
        $this->shadowTou('m_haus', '2028-01-01', 'Haushalt');   // anderer Zählpunkt: zählt für die Wärmepumpe nicht
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame(['value' => 35.04, 'year' => 2025, 'contract_id' => $id, 'label' => 'Preisblatt 2027'], $r['module3_assumed'],
            'der Schatten mit dem spätesten Beginn am eigenen Zählpunkt');
        self::assertNotSame($old, $r['module3_assumed']['contract_id']);
        self::assertSame([null, 151.4, 105.64], [$r['prefill']['module3_eur'], $r['result']['module1_total_eur'], $r['result']['advantage_eur']],
            'das Hauptergebnis bleibt ohne Schatten');
        self::assertSame([35.04, 186.44, 70.6, 3265], [$r['result_assumed']['module3_eur'], $r['result_assumed']['module1_total_eur'],
            $r['result_assumed']['advantage_eur'], $r['result_assumed']['break_even_kwh']]);
        // kein Leck: Flexibilität, Hebel, Bericht und Übersicht lesen weiter nur echte Verträge
        self::assertSame([], $this->flex->analyze(self::Y)['module3']);
        self::assertSame([], $this->flex->gridTouByMonth('m_wp', self::Y));
        // 2027 gilt der Schatten „Preisblatt 2027“ (spätester Beginn); die Fenster für Ampel und Hebel kommen trotzdem nur
        // aus dem echten Vertrag (ohne Zeitfenster)
        self::assertSame([], $this->flex->gridTouByMonth('m_wp', 2027));
    }

    /**
     * Echtes Modul 3 am Vertrag (nachts 6 statt 8 ct: 24 × 0,1 × 2 ct = 4,8 ct je Tag → 17,52 €) und ein Schatten: Das
     * angenommene ersetzt das echte, es wird nie addiert (151,40 + 35,04 = 186,44, nicht 203,96).
     */
    public function testTheAssumedModule3ReplacesTheRealOneNeverAdds(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0], true,
            ['grid_tou' => ['standard_ct' => 8, 'windows' => [['quarters' => [1, 2, 3, 4], 'from' => '00:00', 'to' => '06:00', 'ct' => 6]]]]);
        $this->qh('m_wp', fn() => 0.1);
        $this->shadowTou('m_wp', '2027-01-01', 'Preisblatt 2027');
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame([17.52, 168.92], [$r['prefill']['module3_eur']['value'], $r['result']['module1_total_eur']]);
        self::assertSame([35.04, 186.44], [$r['result_assumed']['module3_eur'], $r['result_assumed']['module1_total_eur']]);
        // auch eine eigene Eingabe für Modul 3 ersetzt das angenommene nicht im Hauptergebnis, und umgekehrt
        $r = $this->service()->evaluate(['module3_eur' => '50'], self::TODAY);
        self::assertSame([201.4, 186.44], [$r['result']['module1_total_eur'], $r['result_assumed']['module1_total_eur']]);
    }

    /**
     * Fenster netto am Schatten (`net`): wie am echten Vertrag mit der Umsatzsteuer der App (19 %) auf brutto, je Fenster
     * auf 4 Stellen: 8 → 9,52, 2 → 2,38, 12 → 14,28 ct; je Tag 24 × 0,1 × 7,14 − 12 × 0,1 × 4,76 = 17,136 − 5,712 = 11,424 ct
     * → 365 × 11,424 ct = 41,70 €.
     */
    public function testANetShadowIsGrossedUpLikeARealContract(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0], true);
        $this->qh('m_wp', fn() => 0.1);
        $this->shadowTou('m_wp', '2027-01-01', 'Preisblatt 2027 netto', self::TOU + ['net' => true]);
        self::assertSame(41.7, $this->service()->evaluate([], self::TODAY)['module3_assumed']['value']);
    }

    /**
     * Modul 3 gibt es nur mit Modul 1 (BK8-22/010-A Rn. 120): Hat der Zählpunkt der Wärmepumpe heute Modul 2 (Kennung am
     * Vertrag) und ein Schatten Zeitfenster, ändert die Annahme nur die Seite von Modul 1 (151,40 + 35,04 = 186,44 €); die
     * Seite von Modul 2 bleibt, wie sie ohne Schatten ist.
     */
    public function testAnAssumedModule3OnlyEverChangesTheModule1Side(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0], true, ['grid_module2' => true]);
        $this->qh('m_wp', fn() => 0.1);
        $this->shadowTou('m_wp', '2027-01-01', 'Preisblatt 2027');
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame(2, $r['devices'][0]['module']);
        self::assertSame([151.4, 186.44], [$r['result']['module1_total_eur'], $r['result_assumed']['module1_total_eur']]);
        self::assertSame($r['result']['module2_total_eur'], $r['result_assumed']['module2_total_eur']);
        self::assertSame(round($r['result']['advantage_eur'] - 35.04, 2), $r['result_assumed']['advantage_eur']);
    }

    /**
     * Nach dem Jahreswechsel (15.01.2027) fehlen Viertelstunden für 2026: Die Karte nimmt das jüngste Jahr mit
     * Viertelstunden (2025) für das echte Modul 3 (17,52 €), das angenommene (35,04 €) und den Börsenanteil, und nennt
     * es; höchstens QH_YEARS Jahre zurück (am 15.01.2029: 2028, 2027, 2026, also nichts mehr).
     */
    public function testAfterNewYearTheMostRecentYearWithQuarterHoursCounts(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0], true,
            ['grid_tou' => ['standard_ct' => 8, 'windows' => [['quarters' => [1, 2, 3, 4], 'from' => '00:00', 'to' => '06:00', 'ct' => 6]]]]);
        $this->qh('m_wp', fn() => 0.1);
        $clock = $this->iv->localClock(self::Y);
        $start = $this->iv->yearStart(self::Y);
        $p = [];
        foreach ($clock['minute'] as $i => $min) $p[$start + $i * IntervalService::STEP] = $min < 360 ? 10.0 : 20.0;
        $this->iv->mergePrices($p, 'test');
        $this->shadowTou('m_wp', '2027-01-01', 'Preisblatt 2027');
        $r = $this->service()->evaluate([], '2027-01-15');
        self::assertSame([['value' => 17.52, 'year' => 2025], 35.04, 2025, 'profile', 2025],
            [$r['prefill']['module3_eur'], $r['module3_assumed']['value'], $r['module3_assumed']['year'], $r['dynamic']['basis'], $r['dynamic']['year']]);
        $late = $this->service()->evaluate([], '2029-01-15');
        self::assertSame([null, null, null], [$late['prefill']['module3_eur'], $late['module3_assumed']['value'], $late['dynamic']['basis']]);
    }

    /** Ohne Viertelstunden am Zählpunkt: der Schatten wird genannt, ein Betrag fehlt, keine zweite Rechnung. */
    public function testShadowWithoutQuarterHoursSaysWhatIsMissing(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0], true);
        $id = $this->shadowTou('m_wp', '2027-01-01', 'Preisblatt 2027');
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame(['value' => null, 'year' => 2025, 'contract_id' => $id, 'label' => 'Preisblatt 2027', 'reason' => 'no_intervals'], $r['module3_assumed']);
        self::assertNull($r['result_assumed']);
        // ohne Schatten mit Zeitfenstern: nichts
        $this->contracts->delete('strom', $id);
        self::assertNull($this->service()->evaluate([], self::TODAY)['module3_assumed']);
    }

    /**
     * Punkt 2 — Wärmepumpe hinter dem Haushaltszähler mit PV, Viertelstunden 2025: Gerät 0,2 kWh je Viertelstunde; am
     * Haushaltszähler 0,1 kWh von 10 bis 16 Uhr (die Sonne deckt den Rest), sonst 0,5 kWh.
     *   Netzbezug je Viertelstunde min(Gerät, Haushalt): 8.760 Plätze × 0,1 + 26.280 × 0,2 = 6.132 kWh von 35.040 × 0,2 = 7.008
     *   → Anteil 0,875; Jahresmenge aus den Ablesungen 4.000 kWh → Netzbezug 3.500, Sonnenstrom 500 kWh.
     * Neuer Zählpunkt in Kaskade (Vorgabe): E = 3.500; Zusatzkosten 12 × 12 + 50 = 194 €;
     *   Modul 2 = (0,05712 + 0,0189686) × 3.500 − 194 = 266,3101 − 194 = 72,31 €; Vorteil 72,3101 − 151,40 = −79,09 €.
     * Daneben: E = 4.000, verlorener Eigenverbrauch L = 500 × (30 − 8,2) ct = 109,00 €;
     *   Modul 2 = 0,0760886 × 4.000 − 194 − 109 = 304,3544 − 303 = 1,35 €; Vorteil −150,05 €;
     *   lohnt ab (151,40 + 194 + 109) ÷ 0,0760886 = 5.971,98 → 5.972 kWh.
     */
    public function testGridDrawWithPvFromQuarterHoursCascadeAndParallel(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump', ['parent_meter_id' => 'm_haus'])], ['m_haus' => 6000.0, 'm_wp' => 4000.0]);
        $this->withPv();
        $this->qh('m_wp', fn() => 0.2);
        $this->qh('m_haus', fn(int $min) => $min >= 600 && $min < 960 ? 0.1 : 0.5);
        $svc = $this->service();
        $r = $svc->evaluate([], self::TODAY);
        self::assertSame(['value' => 3500.0, 'year' => 2025, 'basis' => 'intervals', 'consumption_kwh' => 4000.0, 'grid_kwh' => 3500.0,
            'solar_kwh' => 500.0, 'coverage' => 1.0], $r['prefill']['kwh']);
        self::assertSame(['cascade', true, 30.0, 8.2, 500.0], [$r['inputs']['new_point'], $r['pv'], $r['prefill']['household_ct']['value'],
            $r['prefill']['feed_in_ct']['value'], $r['prefill']['solar_kwh']['value']]);
        self::assertSame(['cascade', 72.31, -79.09, null, []], [$r['result']['new_point'], $r['result']['module2_total_eur'], $r['result']['advantage_eur'],
            $r['result']['self_use_loss_eur'], $r['result']['flags']]);

        $p = $svc->evaluate(['new_point' => 'parallel'], self::TODAY);
        self::assertSame([4000.0, 'parallel', 500.0, 109.0, 1.35, -150.05, 5972], [$p['inputs']['kwh'], $p['result']['new_point'], $p['result']['solar_kwh'],
            $p['result']['self_use_loss_eur'], $p['result']['module2_total_eur'], $p['result']['advantage_eur'], $p['result']['break_even_kwh']]);
        // eigener Zählpunkt hinter dem Haushaltszähler: verglichen wird dort, der Netzbezug zählt, der Aufbau ist egal
        $o = $svc->evaluate(['own_point' => '1', 'new_point' => 'parallel'], self::TODAY);
        self::assertSame([3500.0, null, null], [$o['inputs']['kwh'], $o['result']['new_point'], $o['result']['self_use_loss_eur']]);
        // ein ungültiger Aufbau ist ein Fehler
        try { $svc->evaluate(['new_point' => 'daneben'], self::TODAY); self::fail('400 erwartet'); }
        catch (LocalizedException $e) { self::assertSame('errors.para14a.valueInvalid', $e->key); }
    }

    /**
     * Zu wenige Viertelstunden (am Haushaltszähler nur Januar bis Juni, unter 90 % des Jahres) → wie ohne: nicht vorbelegt,
     * nur „lohnt ab“. Daneben ohne Sonnenstrom: Hinweis self_use_unknown; mit Sonnenstrom, aber ohne Arbeitspreis des
     * Haushalts: kein Betrag (self_use_price_missing), „lohnt ab“ ohne L.
     */
    public function testWithoutEnoughQuarterHoursOnlyBreakEven(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump', ['parent_meter_id' => 'm_haus'])], ['m_haus' => 6000.0, 'm_wp' => 4000.0]);
        $this->withPv();
        $this->qh('m_wp', fn() => 0.2);
        $this->qh('m_haus', fn(int $min, int $month) => $month <= 6 ? 0.5 : null);
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame(['value' => null, 'reason' => 'pv_behind'], $r['prefill']['kwh']);
        $p = $this->service()->evaluate(['new_point' => 'parallel', 'kwh' => '4000'], self::TODAY);
        self::assertSame(['self_use_unknown'], $p['result']['flags']);
        // ohne Haushaltsvertrag fehlen Arbeitspreis und Grundpreis; Betrag von Modul 1 als Eingabe
        $this->contracts->delete('strom', (string)$this->contracts->list('strom', 'm_haus')[0]['id']);
        $q = $this->service()->evaluate(['new_point' => 'parallel', 'kwh' => '4000', 'solar_kwh' => '500', 'module1_eur' => '151,40'], self::TODAY);
        self::assertSame([['self_use_price_missing'], null, null], [$q['result']['flags'], $q['result']['advantage_eur'], $q['result']['self_use_loss_eur']]);
        // lohnt ab ohne L, Zusatzkosten nur 50 € Messentgelt: (151,40 + 50) ÷ 0,0760886 = 2.646,92 → 2.647 kWh
        self::assertSame(2647, $q['result']['break_even_kwh']);
    }

    /**
     * Punkt 2, vorhandene Kaskade (b3b-F4): vorn der Zähler mit der Rolle (8.000 kWh 2025), dahinter der Haushalt
     * (3.000 kWh) → Netzbezug des Geräts 5.000 kWh, aus den Ablesungen, ohne Viertelstunden.
     */
    public function testExistingCascadeIsTheFrontMinusTheMetersBehind(): void
    {
        $this->house([self::meter('m_wp', 'heat_pump'), self::meter('m_haus', null, ['parent_meter_id' => 'm_wp'])], ['m_wp' => 8000.0, 'm_haus' => 3000.0]);
        self::assertSame(['value' => 5000.0, 'year' => 2025, 'basis' => 'cascade'], $this->service()->evaluate([], self::TODAY)['prefill']['kwh']);
        // fehlt ein volles Jahr an einem der beiden: wie bisher nicht vorbelegt
        $this->house([self::meter('m_wp', 'heat_pump'), self::meter('m_haus', null, ['parent_meter_id' => 'm_wp'])], ['m_wp' => 8000.0]);
        self::assertSame(['value' => null, 'reason' => 'cascade'], $this->service()->evaluate([], self::TODAY)['prefill']['kwh']);
    }

    /**
     * Unordentlicher Haushalt (tests/fixtures/messy-household) als vorhandene Kaskade: vorn sein Stromzähler (einmal im Jahr
     * abgelesen, nie am 01.01.) mit der Rolle Wärmepumpe, dahinter ein Haushaltszähler mit zwei Ablesungen über den
     * Jahreswechsel (20.12.2024: 1.000, 10.01.2026: 2.600).
     *   vorn 2025 (wie Para14aServiceTest): 2.490,2 ÷ 368 × 9 + 2.464,7 ÷ 367 × 356 = 60,9016 + 2.390,8381 = 2.451,7397 kWh
     *   dahinter: 1.600 kWh in 386 Tagen, davon 365 in 2025 → 1.600 ÷ 386 × 365 = 1.512,9534 kWh
     *   Netzbezug des Geräts 2.451,7397 − 1.512,9534 = 938,79 → 938,8 kWh
     */
    public function testTheMessyHouseholdAsAnExistingCascade(): void
    {
        $h = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $s = $h['utilities']['strom'];
        $s['meters'][0]['role'] = 'heat_pump';
        $s['meters'][] = self::meter('m_haus', null, ['parent_meter_id' => 'm_strom_messy']);
        $s['readings'][] = ['id' => 'r_haus_1', 'meter_id' => 'm_haus', 'date' => '2024-12-20', 'counter' => 1000.0, 'device_id' => 'd_m_haus'];
        $s['readings'][] = ['id' => 'r_haus_2', 'meter_id' => 'm_haus', 'date' => '2026-01-10', 'counter' => 2600.0, 'device_id' => 'd_m_haus'];
        foreach (['meters', 'readings', 'contracts'] as $p) $this->store->write("strom/$p.json", $s[$p]);
        $r = $this->service()->evaluate(['ap_ct' => '9.52'], self::TODAY);
        self::assertSame(['value' => 938.8, 'year' => 2025, 'basis' => 'cascade'], $r['prefill']['kwh']);
        // eigener Zählpunkt (Vertrag vorn): 0,05712 × 938,8 − 151,40 = 53,62 − 151,40 = −97,78 €
        self::assertSame([true, -97.78], [$r['inputs']['own_point'], $r['result']['advantage_eur']]);
    }

    /**
     * Punkt 4 — Börsenanteil des Netzbezugs (b3b-F6 b): Gerät ohne Elternzähler, ganzes Jahr 2025. Börse nachts (0–6 Uhr)
     * 10 ct, sonst 20 ct; das Gerät bezieht nachts 0,4 kWh, sonst 0,1 kWh je Viertelstunde.
     *   normaler Tag: 24 × 0,4 + 72 × 0,1 = 16,8 kWh, 9,6 × 10 + 7,2 × 20 = 240 ct; Mittel (24 × 10 + 72 × 20) ÷ 96 = 17,5 ct
     *     → Vorteil je Tag (17,5 × 16,8 − 240) ÷ 100 = 0,54 €, 303 Tage = 163,62 €
     *   März (30.03.: 20 Nachtplätze): 519,2 kWh, 7.424 ct, Mittel 52.040 ÷ 2.972 = 17,510094 → (9.091,2410 − 7.424) ÷ 100 = 16,6724 €
     *   Oktober (26.10.: 28 Nachtplätze): 522,4 kWh, 7.456 ct, Mittel 52.120 ÷ 2.980 = 17,489933 → (9.136,7409 − 7.456) ÷ 100 = 16,8074 €
     *   zusammen 197,10 €; eigener Preis 87.600 ÷ 6.132 kWh = 14,286 ct (wie die Flexibilität für denselben Zähler)
     */
    public function testDynamicTariffHintFromTheExchangeShareOfTheGridDraw(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0]);
        $clock = $this->iv->localClock(self::Y);
        $start = $this->iv->yearStart(self::Y);
        $p = [];
        foreach ($clock['minute'] as $i => $min) $p[$start + $i * IntervalService::STEP] = $min < 360 ? 10.0 : 20.0;
        $this->iv->mergePrices($p, 'test');
        $this->qh('m_wp', fn(int $min) => $min < 360 ? 0.4 : 0.1);
        $d = $this->service()->evaluate([], self::TODAY)['dynamic'];
        self::assertSame(['profile', 2025, 6132.0, 14.286, 197.1, 1.0, false], [$d['basis'], $d['year'], $d['priced_kwh'], $d['own_ct'], $d['advantage_eur'],
            $d['coverage'], $d['energy_charts']]);
        $row = array_values(array_filter($this->flex->analyze(self::Y)['meters'], fn($m) => $m['meter_id'] === 'm_wp'))[0]['total'];
        self::assertSame([$row['own_ct'], $row['market_ct'], $row['advantage_eur']], [$d['own_ct'], $d['market_ct'], $d['advantage_eur']], 'eine Rechnung mit der Flexibilität');
        // Herkunft (b4c): ein Tag aus der Ausweichquelle Energy-Charts → die Karte nennt beide Quellen
        $this->iv->delete(IntervalService::priceId(self::Y));
        $main = []; $ec = [];
        foreach ($clock['minute'] as $i => $min) {
            $ts = $start + $i * IntervalService::STEP;
            if ($clock['day'][$i] === 0) $ec[$ts] = $min < 360 ? 10.0 : 20.0; else $main[$ts] = $min < 360 ? 10.0 : 20.0;
        }
        $this->iv->mergePrices($main, 'smard');
        $this->iv->fillPrices($ec, \Energietracker\Services\MarketPriceService::SOURCE_ENERGY_CHARTS);
        self::assertTrue($this->service()->evaluate([], self::TODAY)['dynamic']['energy_charts']);
        // Börsenpreise nur für das erste Halbjahr: unter 90 % der Viertelstunden mit Verbrauch, kein Betrag für das Jahr
        $this->iv->delete(IntervalService::priceId(self::Y));
        $half = [];
        foreach ($clock['month'] as $i => $mo) if ($mo <= 6) $half[$start + $i * IntervalService::STEP] = 10.0;
        $this->iv->mergePrices($half, 'test');
        self::assertSame(['basis' => null], $this->service()->evaluate([], self::TODAY)['dynamic']);
        // ohne Viertelstunden: nur der Satz
        $this->iv->delete(IntervalService::energyId('strom', 'm_wp', self::Y));
        self::assertSame(['basis' => null], $this->service()->evaluate([], self::TODAY)['dynamic']);
    }

    /**
     * Punkt 4 (b3b-F6 a): eigener Vertrag, dynamisches Angebot am Zählpunkt und Viertelstunden → der Unterschied aus
     * DynamicTariffService (dieselbe Zahl wie die Karte „Lohnt sich ein dynamischer Tarif?“ für diesen Zähler).
     */
    public function testDynamicTariffHintFromAnOfferAtTheOwnPoint(): void
    {
        $this->house([self::meter('m_haus', null), self::meter('m_wp', 'heat_pump')], ['m_haus' => 3000.0, 'm_wp' => 4500.0], true);
        $this->contracts->create('strom', ['meter_id' => 'm_wp', 'provider' => 'Beispiel-Energie', 'start' => '2025-01-01', 'is_shadow' => true,
            'shadow_label' => 'Dynamisch', 'price_model' => 'dynamic', 'dynamic' => ['markup_ct_per_kwh' => '15', 'base_eur_month' => 10, 'vat_pct' => 19]]);
        $this->qh('m_wp', fn() => 4500 / 35040);
        $market = new MarketPriceService($this->store, $this->i18n, null, $this->iv);
        $market->importCsv(implode("\n", array_map(fn($m) => sprintf('2025-%02d;100', $m), range(1, 12))));
        $dyn = new DynamicTariffService($this->consumption, $this->contracts, $this->meters, $market, $this->flex, $this->settings);
        $d = $this->service($dyn)->evaluate([], '2026-01-15')['dynamic'];
        $o = $dyn->check('m_wp', '2026-01-15')['offers'][0];
        self::assertNotNull($o['totals']);
        self::assertSame(['offer', 'Dynamisch', $o['totals']['months'], $o['totals']['delta_eur'], $o['totals']['delta_eur_low'], $o['totals']['delta_eur_high']],
            [$d['basis'], $d['label'], $d['months'], $d['delta_eur'], $d['delta_eur_low'], $d['delta_eur_high']]);
        // ohne Viertelstunden des Geräts kein Betrag aus dem Angebot (b3b-F6 a), nur der Satz
        $this->iv->delete(IntervalService::energyId('strom', 'm_wp', self::Y));
        self::assertSame(['basis' => null], $this->service($dyn)->evaluate([], '2026-01-15')['dynamic']);
    }

    /**
     * Beispielhaushalt „Eigenheim modern“: Die Wärmepumpe hat einen eigenen Zählpunkt, die Wallbox hängt hinter dem
     * Haushaltszähler (PV mit Speicher, Viertelstunden 2025). Ein Schatten mit Zeitfenstern am Zählpunkt der Wärmepumpe
     * zählt nur für die Wärmepumpe (Regel aus b3: Modul 3 nur dort, wo für das Gerät Modul 1 gilt). Die Wallbox bekommt
     * jetzt ihren Netzbezug aus den Viertelstunden: weniger als ihr Verbrauch, der Rest ist Sonnenstrom.
     */
    public function testEigenheimModernShadowAtTheRightPointAndTheWallboxGridDraw(): void
    {
        $file = dirname(__DIR__, 3) . '/demo-data/personas/eigenheim-modern.json';
        (new \Energietracker\Services\BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $id = $this->shadowTou('m_strom_waermepumpe', '2027-01-01', 'Preisblatt 2027');
        $svc = $this->service();
        $wp = $svc->evaluate(['device_id' => 'm_strom_waermepumpe'], self::TODAY);
        self::assertSame([$id, 2025], [$wp['module3_assumed']['contract_id'], $wp['module3_assumed']['year']]);
        self::assertGreaterThan(0.0, $wp['module3_assumed']['value']);
        self::assertSame(round($wp['result']['module1_eur'] + $wp['module3_assumed']['value'], 2), $wp['result_assumed']['module1_total_eur']);
        $wb = $svc->evaluate(['device_id' => 'm_strom_wallbox'], self::TODAY);
        self::assertNull($wb['module3_assumed'], 'der Schatten am Zählpunkt der Wärmepumpe gilt nicht für die Wallbox am Haushalt');
        $k = $wb['prefill']['kwh'];
        $wbMeter = array_values(array_filter($this->meters->list('strom'), fn($m) => $m['id'] === 'm_strom_wallbox'))[0];
        $measured = round($this->consumption->amountBetween('strom', $wbMeter, '2025-01-01', '2026-01-01', self::TODAY)['kwh'], 1);
        self::assertSame(['intervals', 2025, $measured, 1.0], [$k['basis'], $k['year'], $k['consumption_kwh'], $k['coverage']]);
        self::assertSame($k['grid_kwh'], $k['value'], 'Vorgabe Kaskade: der Netzbezug');
        self::assertGreaterThan(0.0, $k['solar_kwh']);
        self::assertEqualsWithDelta($k['consumption_kwh'], $k['grid_kwh'] + $k['solar_kwh'], 0.05);
        self::assertSame('profile', $wb['dynamic']['basis']);
        // der Börsenanteil gilt dem Netzbezug des Zählpunkts: in der Kaskade weniger Viertelstunden-kWh als daneben (ganzer
        // Verbrauch, ohne Sonne)
        $par = $svc->evaluate(['device_id' => 'm_strom_wallbox', 'new_point' => 'parallel'], self::TODAY);
        self::assertLessThan($par['dynamic']['priced_kwh'] - 100, $wb['dynamic']['priced_kwh']);
    }

    /**
     * Punkt 3 (b3b-F7, Naht bis K1-2): Wärmepumpe in der Einrichtung, aber kein Zähler mit der Rolle. Mit Schätzer ein
     * geschätztes Gerät am Hausanschluss (nie ein eigener Zählpunkt), sonst wie bisher keine Karte.
     */
    public function testTheSeamForAHeatPumpWithoutItsOwnMeter(): void
    {
        $this->house([self::meter('m_haus', null)], ['m_haus' => 6000.0]);
        $this->settings->set(['setup_equipment' => ['heat_pump']]);
        self::assertSame('no_device', $this->service()->evaluate([], self::TODAY)['reason'], 'ohne Schätzer (heute): keine Karte');
        self::assertSame('no_device', $this->service(null, fn() => null)->evaluate([], self::TODAY)['reason'], 'ohne Wert: keine Karte');
        $seen = [];
        $est = function (array $m, int $year, string $today) use (&$seen): array {
            $seen = [$m['id'], $year, $today];
            return ['value' => 3000.0, 'low' => 2500.0, 'high' => 3600.0];
        };
        $r = $this->service(null, $est)->evaluate([], self::TODAY);
        self::assertSame(['m_haus', 2025, self::TODAY], $seen);
        $d = $r['devices'][0];
        self::assertSame(['estimate:m_haus', 'heat_pump', false, true, 'm_haus'], [$d['id'], $d['role'], $d['own_point'], $d['estimated'], $d['parent_meter_id']]);
        self::assertSame(['value' => 3000.0, 'low' => 2500.0, 'high' => 3600.0, 'year' => 2025, 'basis' => 'estimate'], $r['prefill']['kwh']);
        // neuer Zählpunkt: 0,0760886 × 3.000 − 194 − 151,40 = 228,27 − 345,40 = −117,13 €
        self::assertSame([3000.0, -117.13], [$r['inputs']['kwh'], $r['result']['advantage_eur']]);
        // ohne Wärmepumpe in der Einrichtung: keine Schätzung
        $this->settings->set(['setup_equipment' => []]);
        self::assertSame('no_device', $this->service(null, $est)->evaluate([], self::TODAY)['reason']);
    }
}
