<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\IngestService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1052, #100; L6, L8, L11) — zwei unordentliche Fälle des Balkonkraftwerks als Testfixtures (nicht im
 * Beispielhaushalt), gegen eine Wahrheit außerhalb der App:
 *
 *  - Die Messsteckdose setzt ihren Zähler nach einem Stromausfall auf 0 (`plug-in-cases/reset.json`). Der Stand kommt
 *    an, ist aber verdächtig, und die Rechnung übergeht ihn (keine neue Rechenregel in 3.15). Wer den Tag als
 *    Gerätewechsel einträgt (Anleitung Home Assistant), bekommt die Erzeugung zurück, bis auf das, was die Steckdose vor
 *    dem Neustart nicht mehr geschickt hat.
 *  - Ein alter Zähler ohne Rücklaufsperre läuft rückwärts (`plug-in-cases/backwards.json`). Mit „Eigenverbrauch
 *    angenommen“ 100 % stimmt die Ersparnis (jede erzeugte kWh spart den Arbeitspreis); mit dem wahren Anteil zeigte die
 *    App zu wenig; die Autarkie ist mit 100 % zu hoch (der Bezug ist netto). So steht es in der Doku §8.
 */
#[CoversClass(IngestService::class)]
#[CoversClass(PvSummaryService::class)]
final class PlugInFixturesTest extends ServiceTestCase
{
    private static function fixture(string $name): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/tests/fixtures/plug-in-cases/$name.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    /** kWh der Erzeugung je Zähler zwischen zwei Tagen [from, to) aus den Tageswerten der App. */
    private function generated(string $meterId, string $from, string $to): float
    {
        $sum = 0.0;
        foreach ($this->consumption->forMeter('pv_erzeugung', $this->meters->get('pv_erzeugung', $meterId)) as $m) {
            if ($m['ym'] >= substr($from, 0, 7) && $m['ym'] <= substr($to, 0, 7)) $sum += (float)$m['kwh'];
        }
        return round($sum, 2);
    }

    public function testAResettingPlugIsSuspectUntilTheDayIsEnteredAsDeviceSwap(): void
    {
        $fx = self::fixture('reset');
        $this->store->write('pv_einspeisung/meters.json', []);
        $gen = $this->meters->create('pv_erzeugung', ['name' => 'Balkon', 'installed_on' => '2025-05-01', 'plug_in' => true,
            'external_id' => $fx['meter']]);
        $id = (string)$gen['id'];
        $ingest = new IngestService($this->meters, $this->readings, $this->i18n);
        $res = [];
        foreach ($fx['readings'] as $r) {
            $res[$r['date']] = $ingest->ingest(['utility' => 'pv_erzeugung', 'meter' => $fx['meter'], 'value' => $r['counter'], 'date' => $r['date']]);
        }
        // angenommen, aber verdächtig: jeder Stand ab dem Neustart liegt unter dem letzten vor dem Ausfall
        $suspect = array_values(array_map(fn($r) => $r['date'],
            array_filter($this->readings->list('pv_erzeugung', $id), fn($r) => !empty($r['is_suspect']))));
        sort($suspect);
        self::assertSame(array_values(array_filter(array_column($fx['readings'], 'date'), fn($d) => $d >= $fx['reset_on'])), $suspect);
        self::assertTrue($res[$fx['reset_on']]['suspect'] ?? false);

        $byDate = array_column($fx['readings'], 'counter', 'date');
        $before = round($byDate['2025-06-10'] - $byDate['2025-06-01'], 2);
        $after = round($byDate['2025-06-15'] - $byDate[$fx['reset_on']], 2);
        // ohne Eintrag: keine negative Erzeugung, nichts erfunden (die Rechnung übergeht den Stand)
        self::assertGreaterThanOrEqual(0.0, $this->generated($id, '2025-06-01', '2025-06-15'));
        self::assertLessThanOrEqual($before + $after + 2.6, $this->generated($id, '2025-06-01', '2025-06-15'));

        self::assertEqualsWithDelta($before, $this->generated($id, '2025-06-01', '2025-06-15'), 0.06, 'nur bis zum Ausfall');

        // Gerätewechsel am Tag des Neustarts: alter Endstand = letzter Stand davor, neuer Anfangsstand 0. Die Markierungen
        // bleiben, bis jemand die Stände bestätigt (so sagt es die Anleitung: erst der Wechsel, dann „Stand bestätigen“)
        $this->meters->replaceDevice('pv_erzeugung', $id, ['date' => $fx['reset_on'], 'old_final_counter' => $byDate['2025-06-10'],
            'new_initial_counter' => 0, 'reason' => 'Neustart der Messsteckdose']);
        self::assertEqualsWithDelta($before, $this->generated($id, '2025-06-01', '2025-06-15'), 0.06, 'der Wechsel allein bestätigt nichts');
        foreach ($this->readings->list('pv_erzeugung', $id) as $r) {
            if (!empty($r['is_suspect'])) $this->readings->update('pv_erzeugung', (string)$r['id'], ['is_suspect' => false]);
        }
        $truth = $before + $after + ($byDate[$fx['reset_on']] + $fx['lost_kwh']);   // der Tag des Ausfalls mit dem verlorenen Rest
        self::assertEqualsWithDelta($truth - $fx['lost_kwh'], $this->generated($id, '2025-06-01', '2025-06-15'), 0.06,
            'alles außer dem, was die Steckdose vor dem Neustart nicht mehr geschickt hat');
    }

    /** @return array{0: array<string,mixed>, 1: float} Haushalt mit Netto-Zähler und die wahre Ersparnis */
    private function backwardsHousehold(): array
    {
        $fx = self::fixture('backwards');
        $this->store->write('pv_einspeisung/meters.json', []);
        $gen = $this->meters->create('pv_erzeugung', ['name' => 'Balkon', 'installed_on' => '2025-01-01', 'plug_in' => true]);
        $strom = (string)$this->meters->defaultId('strom');
        $gDev = $this->meters->get('pv_erzeugung', (string)$gen['id'])['devices'][0]['id'];
        $sDev = $this->meters->get('strom', $strom)['devices'][0]['id'];
        $g = 0.0; $s = 5000.0; $gr = []; $sr = [];
        foreach ($fx['months'] as $i => $m) {
            $d = $m['ym'] . '-01';
            $gr[] = ['id' => "rg$i", 'meter_id' => (string)$gen['id'], 'device_id' => $gDev, 'date' => $d, 'counter' => $g];
            $sr[] = ['id' => "rs$i", 'meter_id' => $strom, 'device_id' => $sDev, 'date' => $d, 'counter' => $s];
            $g += $m['generation_kwh'];
            $s += $m['load_kwh'] - $m['generation_kwh'];   // ohne Rücklaufsperre: der Zähler zeigt den Saldo
        }
        $end = date('Y-m-d', strtotime(end($fx['months'])['ym'] . '-01 +1 month'));
        $gr[] = ['id' => 'rg_end', 'meter_id' => (string)$gen['id'], 'device_id' => $gDev, 'date' => $end, 'counter' => $g];
        $sr[] = ['id' => 'rs_end', 'meter_id' => $strom, 'device_id' => $sDev, 'date' => $end, 'counter' => $s];
        $this->store->write('pv_erzeugung/readings.json', $gr);
        $this->store->write('strom/readings.json', $sr);
        $this->contracts->create('strom', ['meter_id' => $strom, 'provider' => 'Netz', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => $fx['price_ct']]]]);
        // wahre Ersparnis am Netto-Zähler: ohne Gerät zählte er den ganzen Verbrauch, mit Gerät Verbrauch − Erzeugung
        $true = round(array_sum(array_column($fx['months'], 'generation_kwh')) * $fx['price_ct'] / 100, 2);
        return [$fx, $true];
    }

    public function testABackwardsMeterSavesTheWholeGenerationWithHundredPercent(): void
    {
        [$fx, $true] = $this->backwardsHousehold();
        $this->settings->set(['pv_assumed_self_consumption_pct' => 100]);
        $pv = (new PvSummaryService($this->consumption, $this->settings))->compute();
        $y = array_column($pv['yearly'], null, 'year')[2025];
        self::assertSame(count($fx['months']), $y['months_covered']);
        self::assertEqualsWithDelta($true, (float)$y['savings_eur'], 0.01, 'Ersparnis mit 100 % = ganze Erzeugung × Arbeitspreis');
        // die Autarkie zu hoch: wahr ist selbst genutzt / Verbrauch
        $trueAutarky = array_sum(array_column($fx['months'], 'self_kwh')) / array_sum(array_column($fx['months'], 'load_kwh'));
        self::assertGreaterThan($trueAutarky + 0.05, (float)$y['autarkiequote']);
    }

    public function testABackwardsMeterWithTheTrueShareShowsTooLittle(): void
    {
        [$fx, $true] = $this->backwardsHousehold();
        $share = array_sum(array_column($fx['months'], 'self_kwh')) / array_sum(array_column($fx['months'], 'generation_kwh'));
        $this->settings->set(['pv_assumed_self_consumption_pct' => round($share * 100)]);
        $y = array_column((new PvSummaryService($this->consumption, $this->settings))->compute()['yearly'], null, 'year')[2025];
        self::assertLessThan($true * 0.8, (float)$y['savings_eur'], 'mit dem wahren Anteil zu wenig');
    }

    /** Doku §8 sagt es (DE/EN): 100 % eintragen, Autarkie dann zu hoch; Fundstelle wie im Gesetz. */
    public function testTheDocsSayIt(): void
    {
        $root = dirname(__DIR__, 3);
        $de = (string)file_get_contents("$root/docs/verstehen/12-pv.md");
        $en = (string)file_get_contents("$root/docs/en/verstehen/12-pv.md");
        foreach (['**100 %**', '§ 10a Absatz 3 EEG', '§ 100 Absatz 23 EEG', 'Autarkie'] as $s) self::assertStringContainsString($s, $de, $s);
        foreach (['**100 %**', 'section 10a (3) EEG', 'section 100 (23) EEG', 'self-sufficiency'] as $s) self::assertStringContainsString($s, $en, $s);
    }
}
