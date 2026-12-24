<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BillService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\InvoicePrices;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (E74 F6, #115) — die laut Rechnung gezahlten Abschläge im Vertrag aus der Rechnung. Weichen die
 * Einzelbeträge von der genannten Summe ab, gilt die Summe nur, wenn die Rechnung mit ihr aufgeht (Gesamtbetrag
 * minus Summe = Ergebnis); sonst trägt der Vorschlag keine Abschlagszeile ein und sagt warum. Bis v3.14 nahm er die
 * Liste: Aus einem einzeln gelesenen Abschlag („140“ aus „12 × 140,00 €“) wurde die Jahressumme, der Vertrag nannte
 * 11,67 € statt 140 € im Monat. Erfundene Rechnung (InboxFixture): Gesamtbetrag 1.722,70 €, Abschläge 1.680,00 €,
 * Nachzahlung 42,70 €, Zeitraum 01.01. bis 31.12.2025 (zwölf Monate).
 */
#[CoversClass(InvoicePrices::class)]
#[CoversClass(Evidence::class)]
#[CoversClass(Proposals::class)]
final class InboxPaidAdvancesTest extends ServiceTestCase
{
    /** Die Abschläge der Fixture auf Seite 2, wie gedruckt. */
    private const ADVANCES = "Abschläge Januar bis Juni 2025: 6 × 140,00 € = 840,00 €\nAbschläge Juli bis Dezember 2025: 6 × 140,00 € = 840,00 €\n"
        . "Summe der Abschläge: 1.680,00 €";

    private function gasMeter(): void
    {
        $all = $this->store->read('gas/meters.json', []);
        $all[0]['devices'][0]['serial'] = InboxFixture::METER;
        $all[0]['devices'][0]['installed_on'] = '2020-01-01';
        $this->store->write('gas/meters.json', $all);
    }

    /** @return array{0: InboxService, 1: array} Dienst und Vorschau einer frisch ausgelesenen Rechnung */
    private function read(array $pages, array $answer, string $tag): array
    {
        $att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $proposals = new Proposals($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings);
        $proposals->setToday('2026-03-01');
        $s = new InboxService($this->store, $this->i18n, $att,
            new ProviderRegistry($this->settings, InboxFixture::provider('local', ['Jahresabrechnung' => 'invoice'], ['invoice' => $answer])), $proposals,
            new Applier($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n));
        $s->attachActivity(new ActivityService($this->store, $this->settings, $this->i18n));
        $e = $s->upload(InboxFixture::pdf($tag), "$tag.pdf");
        $s->extract($e['id'], $pages);
        return [$s, $s->preview($e['id'])];
    }

    /** Rechnung mit anderem Abschlagsblock und anderer Nachzahlung (Seite und Antwort passend). */
    private function bill(string $advances, ?array $paid, ?string $stated, string $result = '42,70', string $tag = 'a'): array
    {
        $pages = InboxFixture::invoicePages();
        $pages[1] = str_replace([self::ADVANCES, 'Nachzahlung: 42,70 €'], [$advances, "Nachzahlung: $result €"], $pages[1]);
        $a = InboxFixture::invoiceAnswer();
        $f = fn($v, string $q) => ['value' => $v, 'quote' => $q, 'page' => 2];
        $a['advances_paid'] = ['value' => array_map(fn($x) => ['amount' => $x[0], 'date' => null, 'quote' => $x[1], 'page' => 2], $paid ?? []), 'quote' => null, 'page' => null];
        if ($stated === null) unset($a['advances_total']);
        else $a['advances_total'] = $f($stated, "Summe der Abschläge: $stated €");
        $a['result_kind'] = $f('due', "Nachzahlung: $result €");
        $a['result_amount'] = $f($result, "Nachzahlung: $result €");
        $this->gasMeter();
        return $this->read($pages, $a, $tag);
    }

    /** @return array{0: array, 1: array} Vertragsvorschlag aus der Rechnung und Vorschlag „Rechnung erfassen“ */
    private static function proposals(array $pv): array
    {
        $by = fn(string $k) => array_values(array_filter($pv['proposals'], fn($p) => $p['kind'] === $k))[0] ?? null;
        return [$by('contract_create'), $by('bill')];
    }

    private static function paidLine(array $c): ?array
    {
        return array_values(array_filter($c['params']['lines'], fn($l) => $l['kind'] === 'paid'))[0] ?? null;
    }

    private static function unclear(array $c): bool
    {
        return in_array(['field' => 'advances_total', 'reason' => 'advances_unclear'], $c['hints'], true);
    }

    // ── Die fünf Fälle ───────────────────────────────────────────────────

    public function testAContradictingListLosesToTheTotalWhenTheBillAddsUp(): void
    {
        // „12 × 140,00 €“ als ein Eintrag 140, Summe 1.680: 1.722,70 − 1.680,00 = 42,70 — die Summe gilt
        [, $pv] = $this->bill("Abschläge 2025: 12 × 140,00 €\nSumme der Abschläge: 1.680,00 €", [['140,00', 'Abschläge 2025: 12 × 140,00 €']], '1.680,00');
        self::assertContains('sum_mismatch', $pv['entry']['extraction']['fields']['advances_total']['reasons'], 'die Gegenrechnung beim Auslesen bleibt, wie sie war');
        [$c, $bill] = self::proposals($pv);
        self::assertSame(['from' => '2025-01-01', 'amount_eur' => 140.0], $c['data']['advance_payments'][0], '140 € im Monat, nicht 11,67 €');
        self::assertSame([140.0, 1680.0], [self::paidLine($c)['value'], self::paidLine($c)['total']]);
        self::assertFalse(self::unclear($c));
        self::assertSame(1680.0, (float)$bill['data']['invoice']['advances_paid_eur'], 'Rechnung und Vertrag nennen dieselbe Summe (gespeichert als JSON-Zahl)');
    }

    public function testASingleEntryWithoutTotalThatDoesNotAddUpGivesNoRowAndSaysWhy(): void
    {
        [, $pv] = $this->bill('Abschläge 2025: 12 × 140,00 €', [['140,00', 'Abschläge 2025: 12 × 140,00 €']], null, '42,70', 'single');
        [$c] = self::proposals($pv);
        self::assertNull(self::paidLine($c), '1.722,70 − 140,00 ≠ 42,70: keine Zeile');
        self::assertSame([], array_values(array_filter((array)($c['data']['advance_payments'] ?? []), fn($r) => $r['from'] <= '2025-12-31')),
            'im Vertrag keine Zeile für den Zeitraum, nur der neue Abschlag');
        self::assertTrue(self::unclear($c), 'der Vorschlag sagt es');
        self::assertFalse($c['check'], 'keine Marke: vorbelegt ist nichts Zweifelhaftes');
        self::assertSame([], array_values(array_filter($c['params']['lines'], fn($l) => $l['kind'] === 'gap')), 'ohne gezahlte Abschläge auch keine 0-€-Zeile danach');
    }

    public function testListAndTotalThatAgreeStayAsBefore(): void
    {
        [, $pv] = $this->bill(self::ADVANCES, [['840,00', 'Abschläge Januar bis Juni 2025: 6 × 140,00 € = 840,00 €'], ['840,00', 'Abschläge Juli bis Dezember 2025: 6 × 140,00 € = 840,00 €']], '1.680,00', '42,70', 'agree');
        [$c] = self::proposals($pv);
        self::assertSame(['from' => '2025-01-01', 'amount_eur' => 140.0], $c['data']['advance_payments'][0]);
        self::assertFalse(self::unclear($c));
    }

    public function testWhenTheBillDoesNotAddUpThereIsNoRow(): void
    {
        // Liste und Summe stimmen überein, aber 1.722,70 − 1.680,00 ≠ 52,70 (bis v3.14: Zeile aus der Liste)
        [, $pv] = $this->bill(self::ADVANCES, [['840,00', 'Abschläge Januar bis Juni 2025: 6 × 140,00 € = 840,00 €'], ['840,00', 'Abschläge Juli bis Dezember 2025: 6 × 140,00 € = 840,00 €']], '1.680,00', '52,70', 'nofit');
        [$c] = self::proposals($pv);
        self::assertNull(self::paidLine($c));
        self::assertTrue(self::unclear($c));
        // die Liste ginge auf (1.680), die genannte Summe 1.600 nicht: keine Zeile, auch nicht aus der Liste (E74 F6)
        [, $pv] = $this->bill(str_replace('1.680,00 €', '1.600,00 €', self::ADVANCES), [['840,00', 'Abschläge Januar bis Juni 2025: 6 × 140,00 € = 840,00 €'],
            ['840,00', 'Abschläge Juli bis Dezember 2025: 6 × 140,00 € = 840,00 €']], '1.600,00', '42,70', 'listfits');
        [$c] = self::proposals($pv);
        self::assertNull(self::paidLine($c), 'die genannte Summe geht nicht auf: keine Zeile');
        self::assertTrue(self::unclear($c));
    }

    // ── Regel aus den Werten: gespeicherte Auslesungen, Bestätigung, Zweifel ──

    /** Eintrag, wie ihn eine ältere Auslesung gespeichert hat (Marken der Gegenrechnung nach der alten Regel). */
    private static function stored(array $total, array $items, ?float $amount = 1722.7, ?float $result = 42.7, array $edits = []): array
    {
        $num = fn(?float $v) => $v === null ? ['value' => null, 'status' => 'empty', 'reasons' => ['missing']] : ['value' => $v, 'status' => 'ok', 'reasons' => []];
        return ['edits' => $edits, 'extraction' => ['fields' => [
            'total_amount' => $num($amount), 'result_amount' => $num($result), 'advances_total' => $total,
            'advances_paid' => ['status' => 'ok', 'items' => array_map(fn($a) => ['value' => ['amount' => $a, 'date' => null], 'status' => 'ok', 'reasons' => []], $items)],
        ]]];
    }

    public function testAnOlderReadingWithTheOldMarksFollowsTheNewRule(): void
    {
        $e = self::stored(['value' => 1680.0, 'status' => 'check', 'reasons' => ['sum_mismatch']], [140.0]);
        self::assertSame(['from' => '2025-01-01', 'amount_eur' => 140.0, 'total' => 1680.0], InvoicePrices::paidPlan($e, '2025-01-01', '2025-12-31'));
        // ohne Gesamtbetrag nicht prüfbar: Widerspruch ohne Beleg → keine Zeile
        $e = self::stored(['value' => 1680.0, 'status' => 'check', 'reasons' => ['sum_mismatch']], [140.0], null);
        self::assertSame([null, true], [InvoicePrices::paidPlan($e, '2025-01-01', '2025-12-31'), InvoicePrices::paidTotal($e)['withheld']]);
        // eine Summe, die nur die alte Gegenrechnung markiert hat (inconsistent), zählt als genannt
        $e = self::stored(['value' => 1680.0, 'status' => 'check', 'reasons' => ['inconsistent']], [], 1722.7, 42.7);
        self::assertSame(1680.0, InvoicePrices::paidTotal($e)['total']);
    }

    public function testADoubtfulTotalDoesNotCountAndAConfirmedOneAlwaysDoes(): void
    {
        // Zitat nicht gefunden: vielleicht vom Modell als Gesamtbetrag minus Ergebnis gerechnet — zählt nicht als genannt
        $doubt = ['value' => 1680.0, 'status' => 'check', 'reasons' => ['quote_not_found']];
        self::assertSame(['total' => null, 'withheld' => true], array_intersect_key(InvoicePrices::paidTotal(self::stored($doubt, [140.0])), ['total' => 1, 'withheld' => 1]),
            'die Liste allein geht nicht auf');
        self::assertSame(1680.0, InvoicePrices::paidTotal(self::stored($doubt, [840.0, 840.0]))['total'], 'die Liste geht auf: sie gilt');
        // vom Nutzer bestätigt: gilt, auch gegen Liste und Ergebnisrechnung
        $e = self::stored($doubt, [140.0], 1722.7, 99.0, ['advances_total' => 1680.0]);
        self::assertSame(['from' => '2025-01-01', 'amount_eur' => 140.0, 'total' => 1680.0], InvoicePrices::paidPlan($e, '2025-01-01', '2025-12-31'));
    }

    public function testAListTheUserConfirmedEntryByEntryCountsEvenIfTheBillDoesNotAddUp(): void
    {
        // Entscheidung L-T4b (F5): „Stimmt“ an jedem Abschlag ist die Angabe der Person, wie eine bestätigte Summe
        [$s, $pv] = $this->bill('Abschläge 2025: 12 × 140,00 €', [['140,00', 'Abschläge 2025: 12 × 140,00 €']], null, '42,70', 'confirmed');
        $id = (string)$pv['entry']['id'];
        self::assertTrue(self::unclear(self::proposals($pv)[0]), 'vorher: keine Zeile, Hinweis');
        $s->update($id, ['item_edits' => ['advances_paid' => ['0' => ['action' => 'confirm']]]]);
        [$c] = self::proposals($s->preview($id));
        self::assertSame(['from' => '2025-01-01', 'amount_eur' => 11.6667], $c['data']['advance_payments'][0], 'die bestätigte Liste gilt (140 € im Jahr)');
        self::assertFalse(self::unclear($c));
        // ein korrigierter Eintrag zählt als entschieden; ein offener Eintrag daneben nicht
        $item = fn(float $a, array $extra) => $extra + ['value' => ['amount' => $a, 'date' => null], 'status' => 'ok', 'reasons' => []];
        $e = self::stored(['value' => null, 'status' => 'empty', 'reasons' => ['missing']], []);
        $e['extraction']['fields']['advances_paid']['items'] = [$item(700.0, ['confirmed' => true]), $item(700.0, ['origin' => 'corrected'])];
        self::assertSame(1400.0, InvoicePrices::paidTotal($e)['total'], 'alle entschieden: gilt, obwohl 1.722,70 − 1.400 ≠ 42,70');
        $e['extraction']['fields']['advances_paid']['items'][0] = $item(700.0, ['origin' => 'read', 'confirmed' => false]);
        self::assertSame(['total' => null, 'withheld' => true], array_intersect_key(InvoicePrices::paidTotal($e), ['total' => 1, 'withheld' => 1]),
            'ein Eintrag offen: die Regel von L-T4');
    }

    public function testWithoutTotalAndResultTheListCountsAsBefore(): void
    {
        // Entscheidung L-T4 F1: ohne genannte Summe und ohne Ergebnis widerspricht nichts — die Liste gilt wie bisher
        $e = self::stored(['value' => null, 'status' => 'empty', 'reasons' => ['missing']], [140.0], 1722.7, null);
        self::assertSame(['from' => '2025-01-01', 'amount_eur' => 11.6667, 'total' => 140.0], InvoicePrices::paidPlan($e, '2025-01-01', '2025-12-31'));
    }

    public function testNothingPaidOrNothingReadGivesNoRowAndNoNote(): void
    {
        foreach ([[['value' => 0.0, 'status' => 'ok', 'reasons' => []], [], 1722.7, 1722.7], [['value' => null, 'status' => 'empty', 'reasons' => ['missing']], [], 1722.7, 42.7]] as [$t, $i, $a, $r]) {
            self::assertSame(['total' => null, 'withheld' => false], array_intersect_key(InvoicePrices::paidTotal(self::stored($t, $i, $a, $r)), ['total' => 1, 'withheld' => 1]));
        }
    }

    public function testTheResultCheckIsOneFormulaWithItsLimitOfFiveCents(): void
    {
        self::assertTrue(Evidence::resultAddsUp(1722.7, 1680.0, 42.7));
        self::assertTrue(Evidence::resultAddsUp(1722.7, 1680.0, 42.66), '4 Cent daneben: geht auf');
        self::assertFalse(Evidence::resultAddsUp(1722.7, 1680.0, 42.64), '6 Cent daneben: geht nicht auf');
        self::assertTrue(Evidence::resultAddsUp(1600.0, 1680.0, 80.0), 'Guthaben: ohne Vorzeichen');
        self::assertTrue(Evidence::resultAddsUp(1600.0, 1680.0, -80.0));
        self::assertNull(Evidence::resultAddsUp(null, 1680.0, 42.7), 'nicht prüfbar');
        self::assertNull(Evidence::resultAddsUp(1722.7, 1680.0, ''));
    }

    // ── Doku hält Schritt (Lektion 31) ───────────────────────────────────

    public function testTheDocsNameTheRuleAndTheNote(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['docs/referenz/api.md' => 'gilt die Summe nur, wenn Gesamtbetrag − Summe = Ergebnis', 'docs/en/referenz/api.md' => 'the total only counts when total amount − total = result'] as $f => $rule) {
            $doc = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$f"));
            self::assertStringContainsString('`advances_unclear`', $doc, "$f: Hinweis");
            self::assertStringContainsString($rule, $doc, "$f: Regel");
            self::assertStringContainsString(str_contains($f, '/en/') ? '(to 5 cents)' : '(auf 5 Cent)', $doc, "$f: Grenze wie resultAddsUp");
        }
        foreach (['docs/anleitungen/posteingang.md' => 'Welche Summe gilt', 'docs/en/anleitungen/posteingang.md' => 'Which total counts'] as $f => $k) {
            self::assertStringContainsString($k, (string)file_get_contents("$root/$f"), $f);
        }
        // L-T4b — die vom Nutzer Eintrag für Eintrag bestätigte Liste
        foreach (['docs/referenz/api.md' => 'ebenso die Einzelbeträge, wenn er jeden davon bestätigt oder korrigiert hat',
                  'docs/en/referenz/api.md' => 'and so do the single amounts if the user confirmed or corrected every one of them',
                  'docs/anleitungen/posteingang.md' => 'Abschlag mit „Stimmt“ bestätigt oder korrigiert, gilt deine Liste',
                  'docs/en/anleitungen/posteingang.md' => 'or corrected **every** advance payment, your list counts'] as $f => $k) {
            self::assertStringContainsString($k, (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$f")), "$f: bestätigte Liste");
        }
    }
}
