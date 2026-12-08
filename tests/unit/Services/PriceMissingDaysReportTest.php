<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ReportModelService;
use Energietracker\Tests\Services\Mcp\McpHouseholdTestCase;

/**
 * v3.14.0 (Paket D4b, Nachtrag W2-50) — Der Jahresbericht urteilt bei Tagen ohne Arbeitspreis nicht mehr, wie die Saldo-Karte:
 * Satz je Vertrag ohne „Guthaben“/„Nachzahlung“, ohne Spanne und ohne Rat zum Abschlag, sondern der vorläufige Betrag und die
 * Tage; „Wohin geht mein Geld?“ entfällt dort. Der Anhang „Abrechnungsjahre“ nennt die Tage an der Periode.
 *
 * Erfunden wie PriceMissingDaysBalanceTest: Gas, 900 kWh je Monat (Ablesung am Monatsersten Januar bis September 2026),
 * Grundpreis 12 €, Abschlag 75 €, Arbeitspreis 11 ct ab 15.01.2026; heute 13.11.2026. Erwarteter Saldo zur Abrechnung am
 * 31.12.2026 laut Vertragsstatus 389,36 € (Datei der Karte), im Bericht gerundet „ca. 389 €“.
 */
final class PriceMissingDaysReportTest extends McpHouseholdTestCase
{
    /** @param list<array<string,mixed>> $contracts */
    private function gas(array $contracts): void
    {
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]], 'active_utilities' => ['gas'], 'country' => 'DE']);
        $this->meters('gas', ['m_gas' => 'Heizraum']);
        $this->counters('gas', ['m_gas' => self::monthly('2026-01', '2026-09', 90)]);
        foreach ($contracts as $c) {
            $this->contracts->create('gas', $c + ['meter_id' => 'm_gas', 'provider' => 'Gaswerk Musterstadt', 'tariff_name' => 'Basis',
                'base_prices' => [['from' => (string)$c['start'], 'eur_per_month' => 12.0]], 'advance_payments' => [['from' => (string)$c['start'], 'amount_eur' => 75.0]]]);
        }
    }

    /**
     * Strom ohne Heizmodell, 250 kWh je Monat (Ablesung am Monatsersten ab 01.01.2025 bis `$readUntil`), A 2025 mit 30 ct und
     * 75 € Abschlag, B ab 2026 mit 30 ct ab `$priceFrom` und 150 € Abschlag (Guthaben) oder weniger.
     */
    private function strom(string $priceFrom, float $advanceB = 150.0, string $readUntil = '2026-11'): void
    {
        $this->settings->set(['active_utilities' => ['strom'], 'country' => 'DE']);
        $this->meters('strom', ['m_strom' => 'Wohnung']);
        $this->counters('strom', ['m_strom' => self::monthly('2025-01', $readUntil, 250)]);
        foreach ([['2025-01-01', '2025-12-31', '2025-01-01', 75.0, 'Stadtwerke Musterstadt'], ['2026-01-01', null, $priceFrom, $advanceB, 'Strom Nord']] as [$s, $e, $p, $adv, $prov]) {
            $this->contracts->create('strom', ['meter_id' => 'm_strom', 'provider' => $prov, 'start' => $s, 'end' => $e, 'auto_renews' => $e === null,
                'working_prices' => [['from' => $p, 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => $s, 'eur_per_month' => 12.0]],
                'advance_payments' => [['from' => $s, 'amount_eur' => $adv]]]);
        }
    }

    /** @return array<string,mixed> */
    private function report(string $today = self::DAY): array
    {
        return $this->svc(ReportModelService::class)->build(2026, ['today' => $today, 'billing' => true]);
    }

    private const WORDS = '/Guthaben|Nachzahlung|zurück|sinken|steigen|Passender Abschlag/u';

    /** Regeln zum Abschlag in Aufgaben, Hinweisen, Erfolgen und „Auf einen Blick“ des Berichts (ReportAdviceService). */
    private static function advanceRules(array $m): array
    {
        $all = array_merge($m['tasks'], $m['infos'], $m['successes'], $m['headline']['top_tasks']);
        return array_values(array_unique(array_filter(array_map(fn($r) => $r['rule'] ?? null, $all),
            fn($r) => in_array($r, ['advance', 'advanceUncertain', 'advanceFinal', 'advanceOk'], true))));
    }

    /** Nachzahlung mit 14 Tagen ohne Preis: der vorläufige Betrag, kein Rat, keine Spanne, kein Bild „Wohin geht mein Geld?“. */
    public function testABackPaymentWithDaysWithoutAPriceGetsNoVerdict(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]]]);
        $m = $this->report();
        $b = $m['money']['balances'][0];
        self::assertSame('Zur Abrechnung am 31.12.2026: ca. 389 € (vorläufig). Preis fehlt für 14 Tage, darum kein Urteil und kein Rat zum Abschlag.', $b['text']);
        self::assertSame([null, null, null, null, null, 14, 389.36], [$b['advance_text'], $b['suggested_advance'], $b['uncertain'], $b['band'], $b['explainer'],
            $b['price_missing_days'] ?? null, $b['projected_end_balance']]);
        self::assertDoesNotMatchRegularExpression(self::WORDS, $b['text']);
        // auch kein Hinweis „unsichere Schätzung“ mit der Spanne in Worten und dem passenden Abschlag (Gegenstück: Preis ab 01.01.)
        self::assertSame([], self::advanceRules($m));
        $this->store->write('gas/contracts.json', []);
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 11.0]]]]);
        self::assertSame(['advanceUncertain'], self::advanceRules($this->report()));
    }

    /**
     * Guthaben mit 14 Tagen ohne Preis (Strom, Abschlag 150 €): bis dahin „voraussichtlich ca. 790 € Guthaben“ und „Der Abschlag
     * kann sinken“. Jetzt der Betrag ohne Wort und ohne Rat. Handrechnung 2026: Arbeitspreis ab 15.01. für 17/31 × 250 kWh im
     * Januar, Februar bis Oktober gemessen 9 × 250, November und Dezember 2 × 250 geschätzt = 2.887,10 kWh × 0,30 = 866,13 €,
     * Grundpreis 12 × 12 = 144 €, Abschläge 12 × 150 = 1.800 € → 866,13 + 144 − 1.800 = −789,87 €. Gegenstück mit Preis ab 01.01.:
     * wie bisher.
     */
    public function testACreditWithDaysWithoutAPriceGetsNoAdvice(): void
    {
        $this->strom('2026-01-15');
        $m = $this->report();
        $b = $m['money']['balances'][0];
        self::assertSame([], self::advanceRules($m), 'kein Hinweis „die Abrechnung gleicht … Guthaben aus“');
        self::assertSame('Zur Abrechnung am 31.12.2026: ca. 790 € (vorläufig). Preis fehlt für 14 Tage, darum kein Urteil und kein Rat zum Abschlag.', $b['text']);
        self::assertEqualsWithDelta((17 / 31 * 250 + 9 * 250 + 2 * 250) * 0.30 + 144 - 1800, $b['projected_end_balance'], 0.006, 'ein Guthaben');
        self::assertSame([null, null], [$b['advance_text'], $b['explainer']]);
        $this->store->write('strom/contracts.json', []);
        $this->strom('2026-01-01');
        $pm = $this->report();
        self::assertSame(['advanceFinal'], self::advanceRules($pm), 'Gegenstück: der Hinweis vor der Abrechnung');
        $plain = $pm['money']['balances'][0];
        self::assertStringContainsString('Guthaben', $plain['text']);
        self::assertNotNull($plain['advance_text'], 'Gegenstück: Rat zum Abschlag');
        self::assertNotNull($plain['explainer']);
        self::assertArrayNotHasKey('price_missing_days', $plain);
    }

    /**
     * Nachzahlung bei sicherer Schätzung (Strom, Abschlag 50 €, Stand 14.08.2026, damit noch genug Abschläge bis zur Abrechnung
     * bleiben und die App einen Betrag vorschlägt): bis dahin „voraussichtlich ca. … € Nachzahlung“ und der Rat, den Abschlag zu
     * erhöhen, mit Betrag (`suggested_advance`). Jetzt weder Wort noch Rat noch Betrag. Handrechnung: Januar ab 15.01. 17/31 × 250,
     * Februar bis Juli gemessen 6 × 250, August bis Dezember geschätzt 5 × 250 = 2.887,10 kWh × 0,30 = 866,13 €, Grundpreis 144 €,
     * Abschläge 12 × 50 = 600 € → 410,13 €. Gegenstück mit Preis ab 01.01.: 3.000 kWh × 0,30 + 144 − 600 = 444,00 €, mit Wort,
     * Betrag des Vorschlags und Rat.
     */
    public function testABackPaymentWithAConfidentEstimateGetsNoAdvanceAmount(): void
    {
        $this->strom('2026-01-15', 50.0, '2026-08');
        $m = $this->report('2026-08-14');
        $b = $m['money']['balances'][0];
        self::assertEqualsWithDelta((17 / 31 * 250 + 6 * 250 + 5 * 250) * 0.30 + 144 - 600, $b['projected_end_balance'], 0.006);
        self::assertSame('Zur Abrechnung am 31.12.2026: ca. 410 € (vorläufig). Preis fehlt für 14 Tage, darum kein Urteil und kein Rat zum Abschlag.', $b['text']);
        self::assertSame([null, null, null, null], [$b['suggested_advance'], $b['advance_text'], $b['uncertain'], $b['explainer']]);
        // auch keine Aufgabe „Abschlag anpassen“ mit „vermeidet ca. … € Nachzahlung“ und dem neuen Betrag
        self::assertSame([], self::advanceRules($m));
        $this->store->write('strom/contracts.json', []);
        $this->strom('2026-01-01', 50.0, '2026-08');
        $pm = $this->report('2026-08-14');
        self::assertSame(['advance'], self::advanceRules($pm), 'Gegenstück: die Aufgabe');
        $plain = $pm['money']['balances'][0];
        self::assertEqualsWithDelta(3000 * 0.30 + 144 - 600, $plain['projected_end_balance'], 0.006);
        self::assertStringContainsString('Nachzahlung', $plain['text']);
        self::assertGreaterThan(50.0, (float)$plain['suggested_advance'], 'Gegenstück: ein Vorschlag mit Betrag');
        self::assertStringContainsString('Abschlag', (string)$plain['advance_text']);
    }

    /** Füllfarben des Saldo-Verlaufs im PDF (PdfWriter schreibt `r g b rg` mit drei Nachkommastellen, unkomprimiert). */
    private const PDF_RED = '0.996 0.886 0.886 rg', PDF_GREEN = '0.863 0.988 0.906 rg', PDF_NEUTRAL = '0.886 0.910 0.941 rg';

    /**
     * Das PDF des Jahresberichts setzt den vorläufigen Eintrag (ohne Rat, ohne „Wohin geht mein Geld?“) ohne Fehler, und
     * *(W2-54)* die Fläche des Saldo-Verlaufs ohne Rot (über null) und Grün (unter null), neutral; der Satz darunter nennt die
     * Tage. Gegenstück mit Preis ab 01.01.: Rot und Grün wie bisher.
     */
    public function testThePdfRendersAProvisionalBalance(): void
    {
        $this->strom('2026-01-15', 50.0);
        $pdf = $this->svc(\Energietracker\Services\PdfReportService::class)->build(2026, ['today' => self::DAY, 'billing' => true]);
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertGreaterThan(5000, strlen($pdf));
        self::assertSame([false, false, true], [str_contains($pdf, self::PDF_RED), str_contains($pdf, self::PDF_GREEN), str_contains($pdf, self::PDF_NEUTRAL)]);
        $this->store->write('strom/contracts.json', []);
        $this->strom('2026-01-01', 50.0);
        $plain = $this->svc(\Energietracker\Services\PdfReportService::class)->build(2026, ['today' => self::DAY, 'billing' => true]);
        self::assertSame([true, true, false], [str_contains($plain, self::PDF_RED), str_contains($plain, self::PDF_GREEN), str_contains($plain, self::PDF_NEUTRAL)]);
    }

    /**
     * Zwei Verträge einer Abrechnung (A Preis ab 15.01., B ab 01.07. mit demselben Preis ab 10.07.; 14 + 9 Tage). Handrechnung
     * gegen den Einzelvertrag: gleiche Grundpreise, Abschläge und Mengen, es fehlen nur die Kosten vom 01. bis 09.07. (Juli
     * gemessen, 900 kWh in 31 Tagen): 389,36 − 9 × 900 / 31 × 0,11 = 389,36 − 28,74 = 360,62 €, „ca. 361 €“, und 23 Tage.
     */
    public function testTwoContractsOfOneBillNameTheSumAndAllDays(): void
    {
        $this->gas([
            ['start' => '2026-01-01', 'end' => '2026-06-30', 'auto_renews' => false, 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]],
            ['start' => '2026-07-01', 'tariff_name' => 'Neu', 'working_prices' => [['from' => '2026-07-10', 'ct_per_kwh' => 11.0]]],
        ]);
        $rows = $this->consumption->contractStatus('gas', (array)$this->meters->get('gas', 'm_gas'), self::DAY)['contracts'];
        self::assertSame([23, 9], [$rows[1]['settle_price_missing_days'], $rows[1]['price_missing_days']]);
        $b = $this->report()['money']['balances'][0];
        self::assertEqualsWithDelta(389.36 - 9 * 900 / 31 * 0.11, $b['projected_end_balance'], 0.006, 'die Summe der Abrechnung, nicht der Teil von B');
        self::assertSame('Zur Abrechnung am 31.12.2026: ca. 361 € (vorläufig). Preis fehlt für 23 Tage, darum kein Urteil und kein Rat zum Abschlag.', $b['text']);
        self::assertSame(23, $b['price_missing_days'] ?? null);
    }

    /** Der Satz in allen sieben Sprachen: Englisch wortgenau, sonst mit Betrag und Tagen und ohne offenen Platzhalter. */
    public function testTheSentenceExistsInAllSevenLanguages(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]]]);
        $texts = [];
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $this->i18n->setLocale($lang);
            $texts[$lang] = (string)$this->report()['money']['balances'][0]['text'];
        }
        $this->i18n->setLocale('de');
        self::assertSame('Bill on 31/12/2026: about €389 (provisional). Price missing for 14 days, so there is no verdict and no advice on the advance payment.', $texts['en']);
        foreach ($texts as $lang => $s) {
            self::assertStringNotContainsString('{', $s, $lang);
            self::assertMatchesRegularExpression('/389/u', $s, $lang);
            self::assertMatchesRegularExpression('/\b14\b/u', $s, $lang);
        }
        self::assertCount(7, array_unique($texts));
    }

    /** Anhang „Abrechnungsjahre“: ein Satz zur Periode mit Tagen ohne Preis; ohne Tage keiner. */
    public function testTheAppendixNamesTheDaysOfThePeriod(): void
    {
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-15', 'ct_per_kwh' => 11.0]]]]);
        $notes = $this->report()['billing'][0]['notes'];
        $days = array_values(array_filter($notes, fn($n) => str_contains((string)$n, 'Preis fehlt für 14 Tage')));
        self::assertCount(1, $days, implode(' | ', $notes));
        self::assertMatchesRegularExpression('/^Gas .+: Preis fehlt für 14 Tage\. Die Kosten zählen nur die Tage mit Preis\.$/u', $days[0]);
        $this->store->write('gas/contracts.json', []);
        $this->gas([['start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 11.0]]]]);
        $plain = $this->report();
        self::assertSame([], array_values(array_filter($plain['billing'][0]['notes'], fn($n) => str_contains((string)$n, 'Preis fehlt'))));
        // Gegenstück: wie bisher (hier die unsichere Schätzung mit ihrer Spanne in Worten)
        self::assertStringContainsString('Nachzahlung', $plain['money']['balances'][0]['text']);
        self::assertArrayNotHasKey('price_missing_days', $plain['money']['balances'][0]);
    }
}
