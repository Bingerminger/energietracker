<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\ReportModelService;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 — Ansicht gegen Ansicht: Saldo-Karte (Vertragsstatus `verdict`, ± 5 €), Jahresbericht Seite 1 (Empfehlungen) und
 * Kapitel „Geld“ urteilen gleich (ConsumptionService::verdictOf). Testhaushalt edge am 01.11.2026, Wasser Haus B (Abschlag
 * alle drei Monate): Karte „rund 39 € fehlen“, Kapitel „Geld“ „Abschlag reicht voraussichtlich nicht, ca. 39 € fehlen“. Seite 1
 * sagte bis dahin „Abschlag passt“ (eigene Schwelle max(50 €, ein Abschlag), ReportAdviceService::advanceOff). Jetzt steht dort
 * ein Hinweis mit den Worten der Karte; die Aufgabe „Abschlag anpassen“ bleibt bei ihrer Schwelle.
 *
 * Der Tag kommt bis zum Zusammenführen mit dem Paket, das ihn im Bericht durchreicht, aus der Uhr: Die Zeitreise (libfaketime)
 * stellt sie auf den 01.11.2026; an anderen Tagen prüft der Test nur die Regel selbst.
 */
#[CoversClass(ReportModelService::class)]
final class ReportAdvanceVerdictTest extends ServiceTestCase
{
    use ReportFixture;

    private const TODAY = '2026-11-01';

    /** Eine Regel: über 5 € Nachzahlung bzw. Guthaben, sonst ausgeglichen; bei der Einspeisung umgedreht. */
    public function testOneVerdictRule(): void
    {
        self::assertSame(['surcharge', 'balanced', 'balanced', 'refund', 'balanced'],
            array_map(fn($v) => ConsumptionService::verdictOf($v, false), [5.01, 5.0, -5.0, -5.01, 0.0]));
        self::assertSame(['payout', 'balanced', 'reclaim'], array_map(fn($v) => ConsumptionService::verdictOf($v, true), [39.0, 4.99, -39.0]));
    }

    /**
     * Die Regel der Seite 1 ohne Uhr, mit den Fakten des Berichts (Wasser, Abschlag 147 € alle drei Monate): erwartet 39 € zu wenig
     * → Hinweis mit den Worten der Karte („reicht voraussichtlich nicht, ca. 39 € fehlen“), keine Erfolgsmeldung und keine Aufgabe;
     * 4 € → „Abschlag passt“; 200 € → die Aufgabe „Abschlag anpassen“ wie bisher (ab max(50 €, ein Abschlag)).
     */
    public function testPageOneSpeaksLikeTheCardBetweenFiveEurosAndTheTaskThreshold(): void
    {
        $advice = new \Energietracker\Services\ReportAdviceService($this->i18n);
        $facts = fn(float $bal) => ['today' => self::TODAY, 'year' => 2026, 'totals' => [], 'contracts' => [[
            'key' => 'wasser|k1', 'utility' => 'wasser', 'label' => 'Wasser Haus B', 'provider' => 'Wasserwerk', 'has_advance' => true, 'is_current' => true,
            'projected_end_balance' => $bal, 'current_advance' => 147.0, 'advance_every_months' => 3, 'settle_date' => '2026-12-31',
            'suggested_advance' => null, 'projection_uncertain' => null]]];
        $rules = fn(array $r) => array_map(fn($i) => $i['kind'] . ':' . $i['rule'], array_merge($r['tasks'], $r['successes'], $r['infos']));
        $r = $advice->evaluate($facts(39.0));
        self::assertContains('info:advanceSlight', $rules($r));
        self::assertNotContains('success:advanceOk', $rules($r));
        self::assertNotContains('task:advance', $rules($r));
        $slight = array_values(array_filter($r['infos'], fn($i) => $i['rule'] === 'advanceSlight'))[0];
        self::assertStringContainsString('reicht voraussichtlich nicht', json_encode($slight, JSON_UNESCAPED_UNICODE) ?: '');
        self::assertStringContainsString('reicht voraussichtlich, ', json_encode(array_values(array_filter($advice->evaluate($facts(-39.0))['infos'],
            fn($i) => $i['rule'] === 'advanceSlight'))[0] ?? [], JSON_UNESCAPED_UNICODE) ?: '', 'Guthaben: die Worte der Karte');
        self::assertContains('success:advanceOk', $rules($advice->evaluate($facts(4.0))), 'bis 5 €: passt');
        self::assertContains('task:advance', $rules($advice->evaluate($facts(200.0))), 'ab der Schwelle: Aufgabe wie bisher');
    }

    public function testThePageOneVerdictIsTheVerdictOfTheCard(): void
    {
        if (date('Y-m-d') !== self::TODAY) self::markTestSkipped('läuft unter der Uhr des 01.11.2026 (Zeitreise)');
        $h = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/edge-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->store->write('settings.json', $h['settings']);
        $this->store->write('temperatures.json', $h['temperatures']);
        foreach (['gas', 'strom', 'wasser'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
        $this->store->write('tenancies.json', $h['tenancies']);

        $meter = $this->meters->get('wasser', 'm_wasser_b');
        self::assertNotNull($meter);
        $card = array_values(array_filter($this->consumption->contractStatus('wasser', $meter, self::TODAY)['contracts'] ?? [],
            fn($c) => !empty($c['is_current'])))[0];
        self::assertSame('surcharge', $card['verdict']);

        $m = $this->reportServices()['model']->build(2026, ['today' => self::TODAY]);
        $money = array_values(array_filter($m['money']['balances'] ?? [], fn($b) => $b['utility'] === 'wasser' && str_contains((string)$b['label'], 'Haus B')))[0];
        self::assertStringContainsString('reicht voraussichtlich nicht', (string)$money['text']);
        $haus = fn(array $list, string $rule) => array_values(array_filter($list, fn($s) => ($s['rule'] ?? '') === $rule && ($s['utility'] ?? '') === 'wasser'
            && str_contains(json_encode($s, JSON_UNESCAPED_UNICODE) ?: '', 'Haus B')));
        self::assertSame([], $haus($m['successes'], 'advanceOk'), 'Seite 1 sagt nicht „Abschlag passt“, solange die Karte „fehlen“ sagt');
        $all = array_merge($m['successes'] ?? [], $m['infos'] ?? [], $m['tasks'] ?? [], $m['advice'] ?? []);
        $slight = $haus($all, 'advanceSlight');
        self::assertCount(1, $slight, 'ein Hinweis mit den Worten der Karte');
        self::assertStringContainsString('reicht voraussichtlich nicht', json_encode($slight[0], JSON_UNESCAPED_UNICODE) ?: '');
        self::assertSame([], $haus($all, 'advance'), 'keine Aufgabe: die Schwelle der Aufgabe bleibt');
    }
}
