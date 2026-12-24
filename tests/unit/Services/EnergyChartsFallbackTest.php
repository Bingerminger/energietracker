<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Controllers\MarketPriceController;
use Energietracker\Http\Response;
use Energietracker\Services\BackupService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\MarketPriceService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (b4c, GitHub #88) — Ausweichquelle Energy-Charts: SMARD bleibt die erste Quelle; Energy-Charts füllt in einer Anfrage nur
 * Lücken (vergangene Tage bzw. Monate), merkt sich die Herkunft je Tag bzw. Monat, beachtet nach 429 `Retry-After` (auch bei SMARD),
 * und `ET_MARKET_PRICES=off` sperrt jeden Abruf. Alle Antworten sind erfunden; kein Test ruft ins Netz.
 */
#[CoversClass(MarketPriceService::class)]
#[CoversClass(IntervalService::class)]
final class EnergyChartsFallbackTest extends ServiceTestCase
{
    use \Energietracker\Tests\Support\ReportFixture;

    private const LICENSE = 'CC BY 4.0 (creativecommons.org/licenses/by/4.0) from Bundesnetzagentur | SMARD.de';

    private IntervalService $iv;
    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->iv = new IntervalService($this->store, $this->settings);
        $this->now = $this->at('2025-03-10 12:00');
    }

    private function at(string $local): int
    {
        return (new \DateTimeImmutable($local, new \DateTimeZone('Europe/Berlin')))->getTimestamp();
    }

    private function slotOf(string $local): int
    {
        return intdiv($this->at($local) - $this->iv->yearStart((int)substr($local, 0, 4)), 900);
    }

    private function market(\Closure $fetch): MarketPriceService
    {
        return new MarketPriceService($this->store, $this->i18n, $fetch, $this->iv, fn() => $this->now);
    }

    /** Antwort von Energy-Charts `/price`: je Schritt ein Zeitpunkt, Preis in €/MWh. */
    private static function ec(int $from, int $to, int $step, \Closure|float $price, string $license = self::LICENSE): string
    {
        $ts = []; $p = [];
        for ($t = $from; $t < $to; $t += $step) { $ts[] = $t; $p[] = $price instanceof \Closure ? $price($t) : $price; }
        return (string)json_encode(['license_info' => $license, 'unix_seconds' => $ts, 'price' => $p, 'unit' => 'EUR / MWh', 'deprecated' => false]);
    }

    private static function isEc(string $url): bool
    {
        return str_starts_with($url, 'https://api.energy-charts.info/price?');
    }

    /** Antwort für genau den Zeitraum der Anfrage (`start`, `end` in Unix-Sekunden). */
    private static function ecFor(string $url, int $step, float $price): string
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        return self::ec((int)$q['start'], (int)$q['end'], $step, $price);
    }

    /**
     * SMARD liefert im Februar 2025 nur die erste Viertelstunde, gespeichert ist schon ein Wert am 10.02. Energy-Charts (Stundenwerte
     * wie vor dem 01.10.2025) füllt in einer Anfrage alle übrigen Plätze; SMARD und der gespeicherte Wert bleiben.
     */
    public function testQuarterHoursFillOnlyTheGapsInOneRequest(): void
    {
        $this->iv->mergePrices([$this->at('2025-02-10 12:00') => 7.7], 'smard');
        $week = $this->at('2025-01-27 00:00') * 1000;
        $feb = $this->at('2025-02-01 00:00'); $mar = $this->at('2025-03-01 00:00');
        $urls = [];
        $r = $this->market(function (string $url) use (&$urls, $week, $feb, $mar): string {
            $urls[] = $url;
            if (str_ends_with($url, 'index_quarterhour.json')) return (string)json_encode(['timestamps' => [$week]]);
            if (self::isEc($url)) return self::ec($feb, $mar, 3600, 50.0);
            return (string)json_encode(['series' => [[$feb * 1000, 100.0]]]);
        })->syncSmardIntervals(2025, 2);

        $ec = array_values(array_filter($urls, [self::class, 'isEc']));
        self::assertSame(['https://api.energy-charts.info/price?bzn=DE-LU&start=' . $feb . '&end=' . $mar], $ec,
            'eine Anfrage über alle Lücken, nur Zone und Zeitraum');
        $p = $this->iv->prices(2025);
        self::assertSame(10.0, $p[$this->slotOf('2025-02-01 00:00')], 'SMARD bleibt');
        self::assertSame(5.0, $p[$this->slotOf('2025-02-01 00:15')], 'der Stundenwert gilt für alle vier Viertelstunden');
        self::assertSame(5.0, $p[$this->slotOf('2025-02-28 23:45')]);
        self::assertSame(7.7, $p[$this->slotOf('2025-02-10 12:00')], 'Vorhandenes wird nie überschrieben');
        self::assertNull($p[$this->slotOf('2025-03-01 00:00')], 'nur der Monat');
        self::assertSame(28 * 96 - 2, $r['energy_charts_slots']);
        self::assertSame(28 * 96 - 1, $r['slots']);
        $entry = array_values(array_filter($this->iv->list(), fn($s) => $s['id'] === IntervalService::priceId(2025)))[0];
        self::assertSame('smard', $entry['source'], 'die Reihe bleibt eine SMARD-Reihe');
        self::assertCount(28, $entry['source_days']['energy_charts']);
        self::assertSame(['2025-02-01', '2025-02-28'], [$entry['source_days']['energy_charts'][0], $entry['source_days']['energy_charts'][27]]);
        self::assertTrue($this->market(fn() => null)->fromEnergyCharts('2025-02'));
        self::assertFalse($this->market(fn() => null)->fromEnergyCharts('2025-01'));
    }

    /** Der laufende und künftige Tage sind keine Lücke; ein vollständiger Monat fragt Energy-Charts nicht, auch wenn SMARD schweigt. */
    public function testNoFallbackWithoutPastGaps(): void
    {
        $urls = [];
        $smardDown = function (string $url) use (&$urls): ?string { $urls[] = $url; return null; };
        $this->now = $this->at('2025-03-01 10:00');
        try { $this->market($smardDown)->syncSmardIntervals(2025, 3); self::fail('kein vergangener Tag, keine Werte: Fehler wie bisher'); }
        catch (LocalizedException $e) { self::assertSame(MarketPriceService::QH_FAILED, $e->key); }
        self::assertSame([], array_values(array_filter($urls, [self::class, 'isEc'])), 'der laufende Tag fragt nicht');

        $slots = [];
        for ($t = $this->at('2025-01-01 00:00'); $t < $this->at('2025-02-01 00:00'); $t += 900) $slots[$t] = 9.0;
        $this->iv->mergePrices($slots, 'smard');
        $urls = [];
        $r = $this->market($smardDown)->syncSmardIntervals(2025, 1);
        self::assertSame(0, $r['slots'], 'nichts Neues, kein Fehler');
        self::assertSame([], array_values(array_filter($urls, [self::class, 'isEc'])));
    }

    /** Ersetzt SMARD später alle Plätze eines gefüllten Tages, fällt er aus der Liste; ein halber Tag bleibt (auch am Tag mit 92 Plätzen). */
    public function testSmardReplacingAFilledDayDropsItsMark(): void
    {
        $fill = [];
        foreach (['2025-03-29', '2025-03-30', '2025-03-31'] as $d) {
            for ($t = $this->at("$d 00:00"); $t < $this->at("$d 00:00 +1 day"); $t += 900) $fill[$t] = 4.0;
        }
        self::assertSame(96 + 92 + 96, $this->iv->fillPrices($fill, 'energy_charts')['slots']);
        self::assertSame('energy_charts', $this->iv->list()[0]['source'], 'eine neue Reihe trägt die Quelle, die sie anlegt');
        $this->iv->fillPrices([$this->at('2025-03-31 00:00') => 1.0], 'energy_charts');
        self::assertSame(4.0, $this->iv->prices(2025)[$this->slotOf('2025-03-31 00:00')], 'zweites Füllen ändert nichts');
        $smard = [];
        for ($t = $this->at('2025-03-30 00:00'); $t < $this->at('2025-03-31 00:00'); $t += 900) $smard[$t] = 6.0;   // 92 Plätze
        $smard[$this->at('2025-03-31 10:00')] = 6.0;
        $this->iv->mergePrices($smard, 'smard');
        self::assertSame(['energy_charts' => ['2025-03-29', '2025-03-31']], $this->iv->priceSourceDays(2025));
        self::assertSame(6.0, $this->iv->prices(2025)[$this->slotOf('2025-03-30 12:00')], 'SMARD ersetzt wie bisher');
    }

    /** 429 bei SMARD: Energy-Charts springt ein, SMARD wird bis `retry_at` nicht gefragt; 429 bei Energy-Charts: Meldung, Pause, kein zweiter Versuch. */
    public function testRetryAfterIsKeptAndRespectedForBothSources(): void
    {
        $urls = []; $ecAnswer = 'ok';
        $fetch = function (string $url) use (&$urls, &$ecAnswer): string|array {
            $urls[] = $url;
            if (self::isEc($url)) {
                return $ecAnswer === 'ok' ? self::ecFor($url, 900, 80.0) : ['http_code' => 429, 'headers' => ['HTTP/1.1 429 Too Many Requests', 'Retry-After: 60']];
            }
            return ['http_code' => 429, 'headers' => ['HTTP/2 429', 'retry-after: 120']];
        };
        $r = $this->market($fetch)->syncSmardIntervals(2025, 2);
        self::assertSame(28 * 96, $r['slots'], 'Energy-Charts füllt den ganzen Monat');
        self::assertCount(1, array_filter($urls, fn($u) => str_contains($u, 'smard.de')), 'SMARD einmal, kein zweiter Versuch');
        $smardAt = $this->market($fetch)->retryAt('smard');
        self::assertSame(date('c', (int)(ceil(($this->now + 120) / 60) * 60)), $smardAt, 'Retry-After in Sekunden, auf die Minute');

        // im nächsten Abruf: SMARD in der Pause wird nicht gefragt
        $urls = [];
        $this->market($fetch)->syncSmardIntervals(2025, 1);
        self::assertSame([], array_values(array_filter($urls, fn($u) => str_contains($u, 'smard.de'))));
        self::assertCount(1, $urls, 'gleich zu Energy-Charts');

        // Energy-Charts antwortet 429 (März: 1. bis 9. sind vergangen): Meldung mit Uhrzeit, keine weitere Anfrage bis dahin
        $ecAnswer = '429';
        $urls = [];
        try { $this->market($fetch)->syncSmardIntervals(2025, 3); self::fail('429 gemeldet'); }
        catch (LocalizedException $e) {
            self::assertSame(MarketPriceService::RATE_LIMITED, $e->key);
            self::assertSame('Energy-Charts', $e->params['source']);
            self::assertSame(date('c', (int)(ceil(($this->now + 60) / 60) * 60)), $e->params['retry_at']);
        }
        self::assertCount(1, $urls, 'Energy-Charts einmal, SMARD gar nicht');
        $urls = [];
        try { $this->market($fetch)->syncSmardIntervals(2025, 3); self::fail('in der Pause'); }
        catch (LocalizedException $e) { self::assertSame(MarketPriceService::RATE_LIMITED, $e->key); }
        self::assertSame([], $urls, 'in der Pause keine Anfrage');

        // nach der Pause: wieder gefragt, SMARD zuerst
        $this->now += 3600;
        $ecAnswer = 'ok';
        $urls = [];
        $r = $this->market($fetch)->syncSmardIntervals(2025, 3);
        self::assertTrue(str_contains($urls[0], 'smard.de'), 'SMARD nach der Pause wieder zuerst');
        self::assertSame(9 * 96, $r['slots'], '1. bis 9. März, der laufende Tag nicht');

        // Antwort an die Oberfläche: 429 mit `retry_at`
        $resp = Response::capture(fn() => MarketPriceController::fail($this->i18n,
            new LocalizedException(MarketPriceService::RATE_LIMITED, ['source' => 'Energy-Charts', 'time' => '12:01', 'retry_at' => '2025-03-10T12:01:00+01:00'], '429'),
            MarketPriceService::QH_FAILED));
        self::assertSame([429, MarketPriceService::RATE_LIMITED, '2025-03-10T12:01:00+01:00'],
            [$resp['status'], $resp['body']['code'], $resp['body']['detail']['retry_at']]);
        self::assertStringContainsString('12:01', $resp['body']['error']);
    }

    /**
     * Monatsmittel: SMARD antwortet nicht; es fehlen Juni 2025 und Februar 2026. Eine Anfrage von Juni bis Februar; nur die zwei
     * Monate werden eingetragen (mit Herkunft), Juli 2025 behält seinen Wert. Handrechnung: Juni 40 €/MWh je Stunde → 4,0 ct;
     * Februar 2026 je Viertelstunde 60 und 100 im Wechsel → 8,0 ct.
     */
    public function testMonthlyMeansFillMissingMonthsOnce(): void
    {
        $this->now = $this->at('2026-03-15 12:00');
        $csv = '';
        for ($m = new \DateTimeImmutable('2024-01-01'); $m->format('Y-m') <= '2026-01'; $m = $m->modify('+1 month')) {
            if ($m->format('Y-m') !== '2025-06') $csv .= $m->format('Y-m') . ";90\n";
        }
        $this->market(fn() => null)->importCsv($csv);
        $jun = $this->at('2025-06-01 00:00'); $mar = $this->at('2026-03-01 00:00');
        $urls = [];
        $fetch = function (string $url) use (&$urls, $jun, $mar): ?string {
            $urls[] = $url;
            if (!self::isEc($url)) return null;
            return self::ec($jun, $mar, 900, fn(int $t) => $t < $this->at('2025-07-01 00:00') ? 40.0
                : ($t >= $this->at('2026-02-01 00:00') ? (intdiv($t, 900) % 2 ? 60.0 : 100.0) : 99.0));
        };
        $r = $this->market($fetch)->syncSmard();
        self::assertSame(['months' => 2, 'from' => '2025-06', 'to' => '2026-02', 'energy_charts_months' => 2], $r);
        self::assertSame(['https://api.energy-charts.info/price?bzn=DE-LU&start=' . $jun . '&end=' . $mar],
            array_values(array_filter($urls, [self::class, 'isEc'])));
        $g = $this->market(fn() => null)->get();
        // JSON macht aus 4.0 eine 4: Zahlen mit assertEquals, Schlüssel genau
        self::assertEquals(['avg_ct' => 4.0, 'source' => 'energy_charts'], $g['months']['2025-06']);
        self::assertEquals(['avg_ct' => 8.0, 'source' => 'energy_charts'], $g['months']['2026-02']);
        self::assertEquals(['avg_ct' => 9.0], $g['months']['2025-07'], 'vorhandener Monat bleibt');
        self::assertSame(['2025-06', '2026-02'], $g['energy_charts_months']);
        self::assertStringContainsString('Energy-Charts', $g['attribution']);
        self::assertSame('csv', $g['source'], 'die Quelle der Datei bleibt');

        // nichts fehlt mehr: SMARD schweigt, kein Fehler, keine Anfrage an Energy-Charts
        $urls = [];
        self::assertSame(['months' => 0, 'from' => null, 'to' => null, 'unchanged' => true], $this->market($fetch)->syncSmard());
        self::assertSame([], array_values(array_filter($urls, [self::class, 'isEc'])));

        // SMARD liefert den Juni später: Wert und Herkunft von SMARD
        $this->market(fn() => null)->importCsv("2025-06;45\n");
        $g = $this->market(fn() => null)->get();
        self::assertEquals(['avg_ct' => 4.5], $g['months']['2025-06']);
        self::assertSame(['2026-02'], $g['energy_charts_months']);
    }

    /** Ein Monat, für den Energy-Charts weniger als 90 % der Viertelstunden liefert, wird kein Monatsmittel. */
    public function testAHalfMonthIsNoMonthlyMean(): void
    {
        $this->now = $this->at('2026-03-15 12:00');
        $csv = '';
        for ($m = new \DateTimeImmutable('2024-03-01'); $m->format('Y-m') <= '2026-01'; $m = $m->modify('+1 month')) $csv .= $m->format('Y-m') . ";90\n";
        $this->market(fn() => null)->importCsv($csv);
        $feb = $this->at('2026-02-01 00:00');
        $fetch = fn(string $url) => self::isEc($url) ? self::ec($feb, $this->at('2026-02-15 00:00'), 900, 70.0) : null;
        try { $this->market($fetch)->syncSmard(); self::fail('halber Monat übernommen'); }
        catch (LocalizedException $e) { self::assertSame('errors.marketPrices.syncFailed', $e->key); }
        self::assertArrayNotHasKey('2026-02', $this->market(fn() => null)->get()['months']);
    }

    /**
     * An der Karte „Lohnt sich ein dynamischer Tarif?“: Monate mit Preisen aus Energy-Charts (Monatsmittel bzw. eigene Viertelstunden)
     * tragen `spot_source`, die Karte `energy_charts`; die Seite Flexibilität zählt die Tage des Jahres.
     */
    public function testTheCardFlexibilityAndReportNameTheFallback(): void
    {
        $meterId = $this->setMeterDevices('strom', [['id' => 'd1', 'serial' => null, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        for ($m = 0; $m <= 12; $m++) $rows[] = ['date' => date('Y-m-d', (int)strtotime("2025-01-01 +$m months")), 'counter' => 250.0 * $m, 'device_id' => 'd1'];
        $this->setReadings('strom', $meterId, $rows);
        $this->contracts->create('strom', ['meter_id' => $meterId, 'provider' => 'A', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]]]);
        $this->contracts->create('strom', ['meter_id' => $meterId, 'provider' => 'B', 'start' => '2025-01-01', 'is_shadow' => true,
            'shadow_label' => 'Dynamisch', 'price_model' => 'dynamic', 'dynamic' => ['markup_ct_per_kwh' => 15, 'base_eur_month' => 10, 'vat_pct' => 19]]);
        $months = [];
        for ($m = 1; $m <= 12; $m++) $months[sprintf('2025-%02d', $m)] = ['avg_ct' => 10.0] + ($m === 3 ? ['source' => 'energy_charts'] : []);
        $this->store->write(MarketPriceService::FILE, ['source' => 'smard', 'area' => 'DE-LU', 'unit' => 'ct/kWh', 'months' => $months, 'imported_at' => '2026-01-02T10:00:00+01:00']);
        // November mit eigenen Viertelstunden; ein Tag der Preise aus Energy-Charts
        $e = []; $p = [];
        for ($t = $this->at('2025-11-01 00:00'); $t < $this->at('2025-12-01 00:00'); $t += 900) { $e[$t] = 250 / 2880; $p[$t] = 10.0; }
        $this->iv->mergeEnergy('strom', $meterId, $e, 'test');
        $day = $this->at('2025-11-20 00:00');
        $this->iv->mergePrices(array_filter($p, fn($t) => $t < $day || $t >= $day + 86400, ARRAY_FILTER_USE_KEY), 'smard');
        $this->iv->fillPrices(array_filter($p, fn($t) => $t >= $day && $t < $day + 86400, ARRAY_FILTER_USE_KEY), 'energy_charts');

        $market = $this->market(fn() => null);
        $flex = new \Energietracker\Services\FlexibilityService($this->iv, $this->meters, $this->contracts);
        $r = (new \Energietracker\Services\DynamicTariffService($this->consumption, $this->contracts, $this->meters, $market, $flex, $this->settings))
            ->check($meterId, '2026-01-15');
        $by = array_column($r['offers'][0]['months'], null, 'ym');
        self::assertSame('energy_charts', $by['2025-03']['spot_source'] ?? null, 'Monatsmittel aus Energy-Charts');
        self::assertSame(['own', 'energy_charts'], [$by['2025-11']['basis'], $by['2025-11']['spot_source'] ?? null], 'eigene Viertelstunden, ein Tag aus Energy-Charts');
        self::assertArrayNotHasKey('spot_source', $by['2025-05'], 'SMARD: ohne Angabe');
        self::assertTrue($r['energy_charts'] ?? false);
        self::assertStringContainsString('Energy-Charts', $r['attribution']);
        self::assertSame(1, $flex->analyze(2025)['prices']['energy_charts_days']);
        self::assertArrayNotHasKey('energy_charts_days', $flex->analyze(2024)['prices']);
        // Quellen des Jahresberichts (PDF und Druck): beide, sobald die Preise des Jahres zum Teil aus Energy-Charts stammen
        $sources = (array)$this->reportServices()['model']->build(2025, ['today' => '2026-01-15'])['sources'];
        self::assertContains('Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0).', $sources);
        self::assertContains('Lücken der Börsenstrompreise: Energy-Charts.info (Fraunhofer ISE), dieselben Daten der Bundesnetzagentur | SMARD.de (CC BY 4.0).', $sources);
    }

    /** Ohne freie Lizenz im Feld oder in einer anderen Einheit nimmt die App nichts. */
    public function testOnlyFreelyLicensedValuesInEurPerMwh(): void
    {
        $feb = $this->at('2025-02-01 00:00'); $mar = $this->at('2025-03-01 00:00');
        foreach ([self::ec($feb, $mar, 900, 50.0, 'private and internal use only'),
                  (string)json_encode(['unit' => 'EUR / kWh'] + (array)json_decode(self::ec($feb, $mar, 900, 50.0), true)),
                  '{"unix_seconds":[1],"price":[]}'] as $answer) {
            try {
                $this->market(fn(string $url) => self::isEc($url) ? $answer : null)->syncSmardIntervals(2025, 2);
                self::fail('angenommen');
            } catch (LocalizedException $e) {
                self::assertSame(MarketPriceService::QH_FAILED, $e->key);
            }
        }
        self::assertNull($this->iv->prices(2025), 'nichts gespeichert');
    }

    /** `ET_MARKET_PRICES=off`: kein Abruf, weder SMARD noch Energy-Charts; eigene Meldung (403 wie ET_WEATHER). */
    public function testTheSwitchBlocksEveryRequest(): void
    {
        $urls = [];
        $fetch = function (string $url) use (&$urls): ?string { $urls[] = $url; return null; };
        putenv(MarketPriceService::ENV . '=off');
        try {
            foreach ([fn() => $this->market($fetch)->syncSmard(), fn() => $this->market($fetch)->syncSmardIntervals(2025, 2)] as $call) {
                try { $call(); self::fail('gesperrt'); } catch (LocalizedException $e) { self::assertSame(MarketPriceService::OFF, $e->key); }
            }
            $resp = Response::capture(fn() => MarketPriceController::fail($this->i18n, new LocalizedException(MarketPriceService::OFF, [], 'off'), 'errors.marketPrices.syncFailed'));
            self::assertSame([403, MarketPriceService::OFF], [$resp['status'], $resp['body']['code']], 'wie errors.weather.off');
        } finally {
            putenv(MarketPriceService::ENV);
        }
        self::assertSame([], $urls);
        self::assertFalse(MarketPriceService::off());
    }

    /**
     * Tests und Demo rufen nie ins Netz: Die zentralen Testserver (PHPUnit, Anwendungsfälle) und der Server, der die Pages-Demo baut,
     * laufen mit `ET_MARKET_PRICES=off`; die Demo selbst antwortet aus dem Abzug ohne PHP.
     */
    public function testTheCentralTestServersRunWithoutMarketPriceRequests(): void
    {
        $root = dirname(__DIR__, 3);
        self::assertStringContainsString("'ET_MARKET_PRICES' => 'off'", (string)file_get_contents("$root/tests/unit/Support/HttpServerTestCase.php"));
        foreach (['tests/usecase-app.mjs', 'tools/build-demo.mjs'] as $rel) {
            self::assertStringContainsString("ET_MARKET_PRICES: 'off'", (string)file_get_contents("$root/$rel"), $rel);
        }
        foreach (['docs/betrieb/docker.md', 'docs/en/betrieb/docker.md'] as $rel) {
            self::assertStringContainsString('| `' . MarketPriceService::ENV . '` |', (string)file_get_contents("$root/$rel"), "$rel nennt den Schalter");
        }
    }

    /** Die Herkunft je Monat und je Tag reist mit der Sicherung. */
    public function testTheOriginSurvivesABackup(): void
    {
        $this->store->write(MarketPriceService::FILE, ['source' => 'smard', 'area' => 'DE-LU', 'unit' => 'ct/kWh',
            'months' => ['2025-01' => ['avg_ct' => 11.0], '2025-02' => ['avg_ct' => 8.0, 'source' => 'energy_charts']], 'imported_at' => '2025-03-01T10:00:00+01:00']);
        $this->iv->mergePrices([$this->at('2025-02-01 00:00') => 1.0], 'smard');
        $this->iv->fillPrices([$this->at('2025-02-02 00:00') => 2.0], 'energy_charts');
        $backups = new BackupService($this->store, $this->i18n);
        $backup = $backups->export(false);
        $this->store->delete(MarketPriceService::FILE);
        $this->iv->delete(IntervalService::priceId(2025));
        $backups->import($backup);
        $g = $this->market(fn() => null)->get();
        self::assertSame(['2025-02'], $g['energy_charts_months']);
        self::assertSame(1, $g['energy_charts_days']);
        self::assertSame(['energy_charts' => ['2025-02-02']], $this->iv->priceSourceDays(2025));
    }
}
