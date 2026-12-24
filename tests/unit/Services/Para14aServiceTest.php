<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Para14aService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B3, E54) — „§ 14a: Modul 1 oder 2?“: Vorbelegung aus den eigenen Daten je Messaufbau und die Rechnung damit.
 * Wann der Netzbezug des Geräts vorbelegt wird (Vorklärung B3 § 4): eigener Zähler neben dem Haushaltszähler ja; Subzähler
 * hinter dem Haushaltszähler nur ohne PV (sonst zählt er Sonnenstrom mit, BK8-22/010-A Rn. 117); Kaskade nie (das Gerät
 * ist der Rest). HT/NT als ein Gerät.
 *
 * Erfundener Haushalt: Haushaltszähler (Tarif „Basis“ 30 ct, 12 €/Monat, Modul 1 151,40 € ab 01.01.2026), Wärmepumpe mit
 * 4.500 kWh im Jahr 2025. Stichtag 15.12.2026: gerechnet wird 2027 (Umlagen 2027 veröffentlicht).
 */
#[CoversClass(Para14aService::class)]
final class Para14aServiceTest extends ServiceTestCase
{
    private const TODAY = '2026-12-15';

    private function service(): Para14aService
    {
        return new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings);
    }

    private static function meter(string $id, ?string $role, array $more = []): array
    {
        return $more + ['id' => $id, 'name' => $id, 'icon' => '', 'created_at' => '2024-01-01', 'active' => true, 'notes' => '',
            'devices' => [['id' => "d_$id", 'serial' => "S-$id", 'installed_on' => '2024-01-01', 'initial_counter' => 1000.0,
                           'removed_on' => null, 'final_counter' => null, 'reason' => null]]] + ($role !== null ? ['role' => $role] : []);
    }

    /** @param list<array<string,mixed>> $meters */
    private function house(array $meters, bool $wpContract = false): void
    {
        $this->store->write('strom/meters.json', [self::meter('m_haus', null), ...$meters]);
        $rows = [];
        foreach (['m_haus' => [1000.0, 4000.0], 'm_wp' => [1000.0, 5500.0]] as $id => [$a, $b]) {
            $rows[] = ['id' => "r_{$id}_1", 'meter_id' => $id, 'date' => '2025-01-01', 'counter' => $a, 'device_id' => "d_$id"];
            $rows[] = ['id' => "r_{$id}_2", 'meter_id' => $id, 'date' => '2026-01-01', 'counter' => $b, 'device_id' => "d_$id"];
        }
        $this->store->write('strom/readings.json', $rows);
        $this->contracts->create('strom', ['meter_id' => 'm_haus', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Basis', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]],
            'grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 151.4]]]);
        if ($wpContract) {
            $this->contracts->create('strom', ['meter_id' => 'm_wp', 'provider' => 'Stadtwerke Musterstadt', 'tariff_name' => 'Wärmepumpe', 'start' => '2025-01-01',
                'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 24.0]]]);
        }
    }

    private function withPv(): void
    {
        $this->settings->set(['active_utilities' => ['strom', 'pv_einspeisung']]);
        $this->store->write('pv_einspeisung/meters.json', [self::meter('m_feed', null)]);
    }

    public function testOwnMeterBesideTheHouseholdComparesAtTheOwnPoint(): void
    {
        $this->house([self::meter('m_wp', 'heat_pump')], true);
        $this->withPv();   // neben dem Haushaltszähler misst der Zähler den Netzbezug, auch mit PV
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame([true, 2027, [2026, 2027], 'm_wp'], [$r['supported'], $r['year'], $r['years'], $r['device_id']]);
        self::assertSame(['heat_pump', true, null, null, false], [$r['devices'][0]['role'], $r['devices'][0]['own_point'], $r['devices'][0]['module'],
            $r['devices'][0]['parent_meter_id'], $r['devices'][0]['cascade']]);
        self::assertSame(['value' => 4500.0, 'year' => 2025], $r['prefill']['kwh']);
        self::assertSame(151.4, $r['prefill']['module1_eur']['value']);
        self::assertNull($r['prefill']['metering_eur'], 'eigener Zählpunkt: keine Zusatzkosten');
        // Handrechnung Beispiel 2: 0,6 × 9,52 ct × 4.500 − 151,40 = 105,64 €
        self::assertSame([9.52, 'module1', 105.64, 2651, ['without_grid_base_price']],
            [$r['result']['ap_ct'], $r['result']['ap_source'], $r['result']['advantage_eur'], $r['result']['break_even_kwh'], $r['result']['flags']]);
        self::assertSame(['prefill', 'prefill', null], [$r['input_source']['kwh'], $r['input_source']['module1_eur'], $r['input_source']['ap_ct']]);
        self::assertSame(['de.bnetza.bk8_22_010a'], array_column($r['sources'], 'key'), 'eigener Zählpunkt: Umlagen heben sich auf');
        self::assertSame('2024-01-01', $r['sources'][0]['valid_from']);
    }

    public function testSubmeterWithoutPvPrefillsAndAddsThePoint(): void
    {
        $this->house([self::meter('m_wp', 'heat_pump', ['parent_meter_id' => 'm_haus'])]);
        $r = $this->service()->evaluate([], self::TODAY);
        $d = $r['devices'][0];
        self::assertSame([false, 'm_haus'], [$d['own_point'], $d['parent_meter_id']]);
        self::assertSame(4500.0, $r['prefill']['kwh']['value']);
        self::assertSame([12.0, 50.0, 'de.msbg.30.1.4'], [$r['prefill']['supplier_base_eur_month']['value'], $r['prefill']['metering_eur']['value'],
            $r['prefill']['metering_eur']['rule']]);
        // Zusatzkosten 12 × 12 + 50 = 194; Umlagen 2027 brutto 1,897 ct:
        // Vorteil (0,05712 + 0,0189686) × 4.500 − 194 − 151,40 = 342,40 − 345,40 = −3,00; lohnt ab 345,40 / 0,0760886 = 4.539,46 → 4.540
        self::assertSame([194.0, -3.0, 4540, true], [$r['result']['extra_cost_eur'], $r['result']['advantage_eur'], $r['result']['break_even_kwh'],
            $r['result']['levy_applies']]);
        self::assertSame(['de.bnetza.bk8_22_010a', 'de.enfg.22', 'de.uenb.kwkg_levy', 'de.uenb.offshore_levy'], array_column($r['sources'], 'key'));
        // eigene Eingaben überschreiben die Vorbelegung (Beispiel 1 der Handrechnung)
        $r = $this->service()->evaluate(['kwh' => '4500', 'ap_ct' => '8,00', 'ap_net' => '1', 'supplier_base_eur_month' => '8', 'metering_eur' => '30',
            'install_eur' => '900'], self::TODAY);
        self::assertSame([65.0, 13.8, 'input', 'input'], [$r['result']['advantage_eur'], $r['result']['payback_years'], $r['input_source']['ap_ct'],
            $r['input_source']['metering_eur']]);
        self::assertNotContains('module1_mismatch', $r['result']['flags'], '8 ct netto = 9,52 ct brutto passt zum Betrag 151,40 €');
        $r = $this->service()->evaluate(['ap_ct' => '8'], self::TODAY);
        self::assertContains('module1_mismatch', $r['result']['flags'], '8 ct als brutto: 80 + 750 × 0,08 = 140 € statt 151,40 €');
    }

    public function testSubmeterBehindThePvGetsNoConsumptionOnlyBreakEven(): void
    {
        $this->house([self::meter('m_wp', 'heat_pump', ['parent_meter_id' => 'm_haus'])]);
        $this->withPv();
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame(['value' => null, 'reason' => 'pv_behind'], $r['prefill']['kwh']);
        self::assertSame([true, null, null, 4540], [$r['pv'], $r['result']['kwh'], $r['result']['advantage_eur'], $r['result']['break_even_kwh']]);
    }

    public function testCascadeAndGroupsAndWallbox(): void
    {
        // Kaskade: der Zähler mit der Rolle misst alles, der Haushalt hängt dahinter; das Gerät ist der Rest
        $this->store->write('strom/meters.json', [self::meter('m_wp', 'heat_pump'), self::meter('m_haus', null, ['parent_meter_id' => 'm_wp'])]);
        self::assertSame(['value' => null, 'reason' => 'cascade'], $this->service()->evaluate([], self::TODAY)['prefill']['kwh']);
        // HT/NT: zwei Zählwerke derselben Rolle in einer Gruppe sind ein Gerät, der Netzbezug die Summe
        $this->store->write('strom/meter_groups.json', [['id' => 'g_wp', 'name' => 'Wärmepumpe HT/NT']]);
        $this->store->write('strom/meters.json', [self::meter('m_haus', null), self::meter('m_ht', 'heat_pump', ['meter_group_id' => 'g_wp']),
            self::meter('m_nt', 'heat_pump', ['meter_group_id' => 'g_wp']), self::meter('m_wb', 'ev_charger', ['parent_meter_id' => 'm_haus'])]);
        $rows = [];
        foreach (['m_ht' => 2500.0, 'm_nt' => 3000.0, 'm_wb' => 3500.0] as $id => $b) {
            $rows[] = ['id' => "r_{$id}_1", 'meter_id' => $id, 'date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => "d_$id"];
            $rows[] = ['id' => "r_{$id}_2", 'meter_id' => $id, 'date' => '2026-01-01', 'counter' => $b, 'device_id' => "d_$id"];
        }
        $this->store->write('strom/readings.json', $rows);
        $r = $this->service()->evaluate(['device_id' => 'g_wp'], self::TODAY);
        self::assertSame([['m_wb', 'ev_charger', false], ['g_wp', 'heat_pump', true]],
            array_map(fn($d) => [$d['id'], $d['role'], $d['is_group']], $r['devices']));
        self::assertSame([3500.0, 'Wärmepumpe HT/NT'], [$r['prefill']['kwh']['value'], $r['devices'][1]['name']]);
        // Wallbox: keine Umlagenbefreiung (§ 22 EnFG nur für Wärmepumpen)
        $wb = $this->service()->evaluate(['device_id' => 'm_wb', 'ap_ct' => '9.52'], self::TODAY);
        self::assertSame(['ev_charger', false, 2500.0], [$wb['inputs']['device'], $wb['result']['levy_applies'], $wb['prefill']['kwh']['value']]);
    }

    /**
     * Unordentlicher Haushalt (tests/fixtures/messy-household): Strom nur einmal im Jahr abgelesen, nie am 01.01. Als
     * Wärmepumpenzähler mit eigenem Vertrag rechnet die Karte den Netzbezug 2025 aus den Tagesraten der beiden Abstände:
     *   08.01.2024–10.01.2025: 2.490,2 kWh / 368 Tage × 9 Tage (01.–09.01.2025)      =    60,90 kWh
     *   10.01.2025–12.01.2026: 2.464,7 kWh / 367 Tage × 356 Tage (10.01.–31.12.2025) = 2.390,83 kWh
     *   zusammen 2.451,7 kWh; mit 9,52 ct: 0,6 × 0,0952 × 2.451,7 − 151,40 = 140,04 − 151,40 = −11,36 € (Modul 1 besser)
     */
    public function testTheMessyHouseholdReadOnceAYear(): void
    {
        $h = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $s = $h['utilities']['strom'];
        $s['meters'][0]['role'] = 'heat_pump';
        foreach (['meters', 'readings', 'contracts'] as $p) $this->store->write("strom/$p.json", $s[$p]);
        $r = $this->service()->evaluate(['ap_ct' => '9.52'], self::TODAY);
        self::assertSame([true, true, ['value' => 2451.7, 'year' => 2025]], [$r['supported'], $r['devices'][0]['own_point'], $r['prefill']['kwh']]);
        self::assertSame([-11.36, 2651, ['without_grid_base_price']], [$r['result']['advantage_eur'], $r['result']['break_even_kwh'], $r['result']['flags']]);
    }

    /** Ohne volles Kalenderjahr (erste Ablesung im März 2025) kein Netzbezug: lieber nur „lohnt ab“ als ein Teiljahr. */
    public function testNoConsumptionWithoutAFullCalendarYear(): void
    {
        $this->house([self::meter('m_wp', 'heat_pump')], true);
        $this->store->write('strom/readings.json', [
            ['id' => 'r1', 'meter_id' => 'm_wp', 'date' => '2025-03-01', 'counter' => 1000.0, 'device_id' => 'd_m_wp'],
            ['id' => 'r2', 'meter_id' => 'm_wp', 'date' => '2026-03-01', 'counter' => 4000.0, 'device_id' => 'd_m_wp'],
        ]);
        $r = $this->service()->evaluate([], self::TODAY);
        self::assertSame(['value' => null, 'reason' => 'no_full_year'], $r['prefill']['kwh']);
        self::assertNull($r['result']['advantage_eur']);
    }

    /**
     * Beispielhaushalt „Eigenheim modern“: Die Wärmepumpe hat einen eigenen Zählpunkt mit Modul 1 und 3 (Zeitfenster am
     * Vertrag), die Wallbox hängt hinter dem Haushaltszähler (PV im Haus). Modul 3 zählt nur am Zählpunkt, an dem für das
     * Gerät Modul 1 gilt: für die Wärmepumpe ihre eigene Ersparnis, für die Wallbox keine (der Haushaltsvertrag hat keine
     * Zeitfenster; die Ersparnis am Zählpunkt der Wärmepumpe gehört nicht dazu).
     */
    public function testModule3CountsOnlyAtThePointWhereModule1AppliesForTheDevice(): void
    {
        $file = dirname(__DIR__, 3) . '/demo-data/personas/eigenheim-modern.json';
        (new \Energietracker\Services\BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $flex = new \Energietracker\Services\FlexibilityService(new \Energietracker\Services\IntervalService($this->store, $this->settings), $this->meters, $this->contracts);
        $svc = new Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings, $flex);
        $wp = $svc->evaluate(['device_id' => 'm_strom_waermepumpe'], self::TODAY);
        $saving = $flex->analyze(2025)['module3'] ?? [];
        $own = array_sum(array_map(fn($r) => (float)$r['total']['saving_eur'], array_filter($saving, fn($r) => $r['meter_id'] === 'm_strom_waermepumpe')));
        self::assertGreaterThan(0.0, $own, 'Vorbedingung: Modul 3 am Zählpunkt der Wärmepumpe');
        self::assertSame(['value' => round($own, 2), 'year' => 2025], $wp['prefill']['module3_eur']);
        $wb = $svc->evaluate(['device_id' => 'm_strom_wallbox'], self::TODAY);
        self::assertSame([false, 'm_strom_haushalt', null], [$wb['devices'][1]['own_point'], $wb['devices'][1]['parent_meter_id'], $wb['prefill']['module3_eur']]);
    }

    public function testNoCardWithoutDeviceOrOutsideGermanyAndOnlyValidInputs(): void
    {
        $this->house([]);
        self::assertSame(['supported' => false, 'reason' => 'no_device', 'devices' => []], $this->service()->evaluate([], self::TODAY));
        $this->house([self::meter('m_wp', 'heat_pump')], true);
        $this->settings->set(['country' => 'AT']);
        self::assertSame('country', $this->service()->evaluate([], self::TODAY)['reason']);
        $this->settings->set(['country' => 'DE']);
        // Jahr: das laufende oder das nächste (Vorgabe: das nächste, sobald seine Umlagen veröffentlicht sind)
        self::assertSame([2026, [2026, 2027]], array_values(array_intersect_key($this->service()->evaluate(['year' => '2026'], self::TODAY), ['year' => 1, 'years' => 1])));
        foreach ([['year' => '2030'], ['kwh' => '-5'], ['ap_ct' => 'acht'], ['ap_ct' => '150'], ['own_point' => 'vielleicht'], ['device_id' => 'm_haus']] as $q) {
            try {
                $this->service()->evaluate($q, self::TODAY);
                self::fail('400 erwartet: ' . json_encode($q));
            } catch (LocalizedException $e) {
                self::assertSame('errors.para14a.valueInvalid', $e->key, json_encode($q));
            }
        }
        // Eingaben werden nicht gespeichert: Die Datenordner bleiben, wie sie waren
        $before = $this->store->read('strom/contracts.json', []);
        $this->service()->evaluate(['kwh' => '3000', 'own_point' => '0'], self::TODAY);
        self::assertSame($before, $this->store->read('strom/contracts.json', []));
    }
}
