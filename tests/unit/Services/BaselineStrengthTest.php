<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.14.0 (Nachtrag A2, W2-48) — Wie empfindlich ist der Vorher-nachher-Vergleich der Zäsur (F1011)? Das Gashaus
 * „Eigenheim klassisch“ mit verschiedener Stärke des Hydraulischen Abgleichs, sonst wie die Demo
 * (tests/fixtures/baseline-strength/cases.json, erzeugt von tools/build-personas.mjs), einmal regelmäßig abgelesen wie
 * das Beispiel und einmal unordentlich wie der unordentliche Haushalt (Lücken, ungleiche Abstände, eine geschätzte
 * Ablesung). Festgehalten wird, was die App aus einem milderen, typischen Abgleich macht, nicht nur aus dem Fall der Demo:
 *
 *   - demo (14,2 % weniger Heizgas), regelmäßig: belegt, Erfolg mit Euro im Jahresbericht (Kontrolle des Aufbaus);
 *   - mild (rund 10 %), regelmäßig: weniger je Heizgradtag, aber nicht belegt. Stand 3.14: Der Vergleich sieht nur die
 *     Steigung, nicht den Grundbetrag (Kandidat 3.15);
 *   - unordentlich (mild und demo): kein Vergleich, weil vor der Zäsur weniger gemessene Heizmonate liegen als
 *     ConsumptionService::MIN_POINTS_REGRESSION (zwei Monate sind aus einem langen Abstand verteilt).
 *
 * In keinem Fall darf die App etwas sagen, das nach „wirkt nicht“ oder „keine Einsparung“ klingt: gespart wurde immer.
 *
 * v3.14.0 (W2-51) — Dass der Vergleich unordentlich abgelesen fehlt, erklärt die Analyse jetzt: Grenze
 * `regression_before` in baselineInfo (gemessene Heizmonate vor der Zäsur, 7 von 8), geprüft gegen eine Handrechnung
 * aus den Ablesetagen; die Infobox dazu rendert tests/baseline-grenzen.test.mjs aus limits.json.
 */
final class BaselineStrengthTest extends ServiceTestCase
{
    use ReportFixture;

    private const TODAY = '2026-06-10';
    private const YEAR = 2025;
    /** Wörter, die nach „wirkt nicht“ klingen (Jahresbericht und Sätze der Analyse, DE und EN). */
    private const DENIAL = ['wirkt nicht', 'keine Einsparung', 'keine Wirkung', 'unwirksam', 'nichts gespart',
        'no effect', 'no saving', 'does not work', 'not effective', 'nothing saved'];

    /** @var array<string,mixed>|null */
    private static ?array $fixture = null;

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,mixed> */
    private static function fixture(): array
    {
        return self::$fixture ??= json_decode((string)file_get_contents(self::root() . '/tests/fixtures/baseline-strength/cases.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        gc_collect_cycles();
    }

    /**
     * Das Beispiel-Gashaus aus seiner Datei (ohne Fortschreibung) mit dem Klimanormal der Beispieldaten und den Gasständen
     * eines Falls. Liefert Vergleich, Monatszeilen, Jahresbericht 2025 und den Zähler.
     *
     * @return array{0:?array<string,mixed>,1:list<array<string,mixed>>,2:array<string,mixed>,3:array<string,mixed>}
     */
    private function load(string $case, string $pattern): array
    {
        $fx = self::fixture();
        $this->importPersona('eigenheim-klassisch');
        $this->store->write('climate_normal.json', json_decode((string)file_get_contents(self::root() . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write('gas/readings.json', array_map(fn(array $r) => [
            'id' => 'r_gas_haus_' . str_replace('-', '', $r['date']), 'meter_id' => $fx['meter_id'], 'device_id' => $fx['device_id'],
            'date' => $r['date'], 'counter' => $r['counter'], 'price_cents' => null, 'note' => $r['note'],
            'is_estimated' => $r['is_estimated'], 'is_future' => false,
        ], $fx['cases'][$case][$pattern]));
        $meter = $this->meters->target('gas', (string)$fx['meter_id']);
        self::assertNotNull($meter);
        $rows = $this->consumption->atDate(self::TODAY, fn() => $this->consumption->forMeter('gas', $meter));
        $cmp = $this->consumption->atDate(self::TODAY, fn() => $this->consumption->baselineComparison('gas', $meter, $rows));
        $model = $this->reportServices()['model']->build(self::YEAR, ['today' => self::TODAY]);
        return [$cmp, $rows, $model, $meter];
    }

    /** Erfolge des Jahresberichts zur Zäsur. @return list<array<string,mixed>> */
    private static function baselineSuccesses(array $model): array
    {
        return array_values(array_filter((array)($model['successes'] ?? []), fn($s) => ($s['rule'] ?? '') === 'baseline'));
    }

    /** Kein Text des Berichts klingt nach „wirkt nicht“. */
    private static function assertNoDenial(array $model, string $label): void
    {
        $text = mb_strtolower((string)json_encode($model, JSON_UNESCAPED_UNICODE));
        foreach (self::DENIAL as $w) self::assertStringNotContainsString($w, $text, "$label: Jahresbericht sagt „{$w}“");
    }

    public function testTheCasesAreTheSampleHouseWithADifferentStrength(): void
    {
        $fx = self::fixture();
        $persona = json_decode((string)file_get_contents(self::root() . '/demo-data/personas/eigenheim-klassisch.json'), true, 512, JSON_THROW_ON_ERROR);
        $demo = array_map(fn($r) => [$r['date'], (float)$r['counter'], (bool)$r['is_estimated'], (string)$r['note']],
            array_values(array_filter($persona['utilities']['gas']['readings'], fn($r) => $r['meter_id'] === $fx['meter_id'])));
        $case = array_map(fn($r) => [$r['date'], (float)$r['counter'], (bool)$r['is_estimated'], (string)$r['note']], $fx['cases']['demo']['regular']);
        self::assertSame($demo, $case, 'Fall „demo“ = Gasstände des Beispiel-Gashauses (Physik in beiden Teilen des Generators gleich)');
        self::assertSame($persona['utilities']['gas']['meters'][0]['baseline_events'][0]['date'] ?? null, $fx['balanced']);
        // Stärken: mild ist der typische Abgleich (W2-48), nicht der der Demo
        $saving = array_map(fn($c) => (float)$c['saving_pct'], $fx['cases']);
        self::assertEqualsWithDelta(10.0, $saving['mild'], 1.0, 'mild: rund 10 % weniger Heizgas');
        self::assertEqualsWithDelta(14.2, $saving['demo'], 0.05, 'demo: wie die Demo');
        $sorted = $saving;
        sort($sorted);
        self::assertSame($sorted, array_values($saving), 'Stärken aufsteigend');
        foreach ($fx['cases'] as $id => $c) {
            self::assertCount(1, array_filter($c['messy'], fn($r) => $r['is_estimated'] && $r['date'] === $fx['estimated']), "$id: eine geschätzte Ablesung");
            self::assertLessThan(count($c['regular']), count($c['messy']), "$id: unordentlich seltener abgelesen");
        }
    }

    /** Kontrolle des Aufbaus: Mit der Stärke der Demo ist die Wirkung belegt, der Jahresbericht nennt sie mit Euro. */
    public function testTheDemoStrengthIsProvedAndReported(): void
    {
        [$cmp, , $model] = $this->load('demo', 'regular');
        self::assertNotNull($cmp);
        self::assertLessThan(0, $cmp['delta_pct']);
        self::assertTrue($cmp['significant'], json_encode($cmp['delta_pct_ci95']));
        $s = self::baselineSuccesses($model);
        self::assertCount(1, $s, 'Erfolg im Jahresbericht');
        self::assertGreaterThan(0, (float)($s[0]['euro']['value'] ?? 0));
        self::assertNoDenial($model, 'demo');
    }

    /**
     * Stand 3.14: Ein typischer Abgleich (rund 10 %) senkt die Steigung, aber nicht genug für „belegt“. Die App sagt das
     * so (Spanne um null, Satz „noch nicht belegt“) und nicht „wirkt nicht“; der Jahresbericht schweigt.
     */
    public function testAMildBalancingIsNotYetProvedAndNotDenied(): void
    {
        [$cmp, , $model] = $this->load('mild', 'regular');
        self::assertNotNull($cmp, 'Vergleich vorhanden');
        self::assertLessThan(0, $cmp['delta_pct'], 'weniger je Heizgradtag');
        self::assertFalse($cmp['significant'], 'Stand 3.14: nicht belegt');
        [$lo, $hi] = $cmp['delta_pct_ci95'];
        self::assertLessThan(0, $lo);
        self::assertGreaterThan(0, $hi, 'Spanne schließt null ein');
        self::assertSame([], self::baselineSuccesses($model), 'kein Erfolg ohne Beleg');
        self::assertNoDenial($model, 'mild');
        // der Satz, den die Analyse dazu zeigt (views/analysis.js: significant ? …significant : …notSignificant)
        foreach (['de' => 'noch nicht', 'en' => 'not yet'] as $lang => $notYet) {
            $sentence = mb_strtolower($this->i18n->t('analysis.baseline.notSignificant', ['lo' => '-15', 'hi' => '2'], $lang));
            self::assertStringContainsString($notYet, $sentence, $lang);
            foreach (self::DENIAL as $w) self::assertStringNotContainsString($w, $sentence, "$lang: „{$w}“");
        }
    }

    /** @return array<string,array{0:string}> */
    public static function messyCases(): array
    {
        return ['mild' => ['mild'], 'demo' => ['demo']];
    }

    /**
     * Unordentlich abgelesen gibt es keinen Vergleich, auch bei der Stärke der Demo: Vor der Zäsur liegen zu wenige gemessene
     * Heizmonate (Januar und Februar 2024 sind aus dem Abstand bis zur geschätzten Ablesung verteilt). Keine falsche Aussage.
     */
    #[DataProvider('messyCases')]
    public function testMessyReadingsGiveNoComparisonAndNoFalseClaim(string $case): void
    {
        [$cmp, $rows, $model] = $this->load($case, 'messy');
        self::assertNull($cmp, "$case: kein Vergleich");
        $before = $this->consumption->regressionPoints($rows, 'gas', true)['n'];
        $after = $this->consumption->regressionPoints($rows, 'gas', false)['n'];
        self::assertLessThan(ConsumptionService::MIN_POINTS_REGRESSION, $before, "$case: zu wenige Punkte vor der Zäsur");
        self::assertGreaterThanOrEqual(ConsumptionService::MIN_POINTS_REGRESSION, $after, "$case: genug danach");
        self::assertSame([], self::baselineSuccesses($model));
        self::assertNoDenial($model, "$case/unordentlich");
    }

    /**
     * v3.14.0 (W2-51) — Gemessene Heizmonate vor der Zäsur, von Hand aus den Ablesetagen der Datei: Ein Monat zählt, wenn
     * mindestens die Hälfte seiner Tage und seines Verbrauchs aus Ableseabständen bis 45 Tage stammt (eine geschätzte Ablesung ist keine
     * Stütze), er mindestens 5 Heizgradtage hat und vor der Zäsur liegt (der Monat der Zäsur zählt dazu).
     *   regelmäßig: Abstände um 30 Tage; Juni bis August ohne Heizgradtage → September 2023 bis Mai 2024 und September
     *     2024 = 10;
     *   unordentlich: 30.12.2023 bis 02.03.2024 sind 63 Tage (die Ablesung vom 10.02. ist geschätzt) → Januar und Februar
     *     verteilt; September 2024 liegt im Abstand 07.09. bis 19.12. (103 Tage) → 7.
     *
     * @return array<string,array{0:string,1:list<string>}>
     */
    public static function monthsBefore(): array
    {
        return [
            'regelmäßig' => ['regular', ['2023-09', '2023-10', '2023-11', '2023-12', '2024-01', '2024-02', '2024-03', '2024-04', '2024-05', '2024-09']],
            'unordentlich' => ['messy', ['2023-09', '2023-10', '2023-11', '2023-12', '2024-03', '2024-04', '2024-05']],
        ];
    }

    #[DataProvider('monthsBefore')]
    public function testTheLimitBeforeTheBaselineCountsMeasuredHeatingMonths(string $pattern, array $months): void
    {
        [$cmp, $rows, , $meter] = $this->load('mild', $pattern);
        $measured = array_values(array_map(fn($r) => (string)$r['ym'], array_filter($rows, fn($r) => !empty($r['pre_baseline'])
            && empty($r['interpolated']) && (float)($r['hdd'] ?? 0) >= 5.0 && (int)($r['days'] ?? 0) >= 20 && (float)($r['kwh'] ?? 0) > 0)));
        self::assertSame($months, $measured, "$pattern: Monate wie von Hand");
        $limits = array_column($this->consumption->baselineInfo('gas', $meter, $rows)['limits'], null, 'key');
        self::assertArrayHasKey('regression_before', $limits);
        $ok = count($months) >= ConsumptionService::MIN_POINTS_REGRESSION;
        self::assertSame(['key' => 'regression_before', 'need' => ConsumptionService::MIN_POINTS_REGRESSION, 'have' => count($months), 'ok' => $ok],
            $limits['regression_before']);
        self::assertSame(8, ConsumptionService::MIN_POINTS_REGRESSION, 'die Mindestzahl bleibt 8 (W2-51)');
        // die Grenze sagt dasselbe wie der Vergleich: ohne sie kein Vergleich, mit ihr einer
        self::assertSame($ok, $cmp !== null, "$pattern: Grenze und Vergleich");
        self::assertSame($pattern === 'messy' ? [false, 7] : [true, 10], [$ok, count($months)]);
    }

    /** @return array<string,array{0:string}> */
    public static function patterns(): array
    {
        return ['regelmäßig' => ['regular'], 'unordentlich' => ['messy']];
    }

    /** Die Antwort des Servers ist die Datei, aus der tests/baseline-grenzen.test.mjs die Infobox rendert. */
    #[DataProvider('patterns')]
    public function testTheServerAnswersAsTheRenderFixtureSays(string $pattern): void
    {
        $fx = json_decode((string)file_get_contents(self::root() . '/tests/fixtures/baseline-strength/limits.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(self::TODAY, $fx['today']);
        [, $rows, , $meter] = $this->load('mild', $pattern);
        $info = json_decode((string)json_encode($this->consumption->baselineInfo('gas', $meter, $rows)), true);
        self::assertSame($fx['cases'][$pattern], $info, $pattern);
    }

    /** Ohne wirksame Zäsur gibt es keine Monate davor und deshalb keine Grenze dafür. */
    public function testWithoutABaselineThereIsNoLimitBefore(): void
    {
        [, , , $meter] = $this->load('mild', 'messy');
        $meters = $this->store->read('gas/meters.json', []);
        foreach ($meters as &$m) if ($m['id'] === self::fixture()['meter_id']) $m['baseline_events'] = [];
        unset($m);
        $this->store->write('gas/meters.json', $meters);
        $plain = $this->meters->target('gas', (string)self::fixture()['meter_id']);
        $rows = $this->consumption->atDate(self::TODAY, fn() => $this->consumption->forMeter('gas', $plain));
        $keys = array_column($this->consumption->baselineInfo('gas', $plain, $rows)['limits'], 'key');
        self::assertSame(['weather_adjustment', 'regression', 'anomalies'], $keys);
    }

    /** Doku-Behauptung: `api.md` (DE und EN) nennt die Grenze, ihre Mindestzahl und die Regel für verteilte Monate. */
    public function testTheApiReferenceNamesTheLimitBefore(): void
    {
        foreach (['de' => '/docs/referenz/api.md', 'en' => '/docs/en/referenz/api.md'] as $lang => $file) {
            $md = (string)file_get_contents(self::root() . $file);
            self::assertStringContainsString('"key": "regression_before"', $md, "$lang: Beispiel");
            self::assertStringContainsString('<!-- doc-claim: baseline-regression-before -->', $md, $lang);
            $part = explode('<!-- /doc-claim -->', explode('<!-- doc-claim: baseline-regression-before -->', $md, 2)[1], 2)[0];
            $c = trim((string)preg_replace('/\s+/u', ' ', $part));
            foreach (['`regression_before`', (string)ConsumptionService::MIN_POINTS_REGRESSION, (string)ConsumptionService::MEASURED_GAP_MAX_DAYS, '`baseline_comparison`'] as $w) {
                self::assertStringContainsString($w, $c, "$lang: „{$w}“");
            }
        }
    }

    /** Doku-Behauptung: `tests.md` (DE und EN) nennt die Fälle, mit denen die Zäsur geprüft wird. */
    public function testTheTestGuideNamesTheCases(): void
    {
        $saving = fn(string $case, string $dec) => number_format((float)self::fixture()['cases'][$case]['saving_pct'], 1, $dec, '');
        $all = array_map(fn($c) => (float)$c['saving_pct'], self::fixture()['cases']);
        [$min, $max] = [(int)round(min($all)), (int)round(max($all))];
        $range = ['de' => "rund $min bis $max %", 'en' => "about $min to $max %"];
        foreach (['de' => ['/docs/entwicklung/tests.md', ','], 'en' => ['/docs/en/entwicklung/tests.md', '.']] as $lang => [$file, $dec]) {
            $md = (string)file_get_contents(self::root() . $file);
            self::assertStringContainsString('<!-- doc-claim: baseline-strength -->', $md, $lang);
            $part = explode('<!-- /doc-claim -->', explode('<!-- doc-claim: baseline-strength -->', $md, 2)[1], 2)[0];
            $c = trim((string)preg_replace('/\s+/u', ' ', $part));
            $limit = $lang === 'de' ? '`regression_before`, 7 von 8' : '`regression_before`, 7 of 8';
            foreach (['BaselineStrengthTest', 'tests/fixtures/baseline-strength/', $saving('mild', $dec) . ' %', $saving('demo', $dec) . ' %', $range[$lang],
                $limit, 'tests/baseline-grenzen.test.mjs'] as $w) {
                self::assertStringContainsString($w, $c, "$lang: „{$w}“");
            }
        }
    }
}
