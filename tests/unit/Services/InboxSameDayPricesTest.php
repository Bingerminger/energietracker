<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Inbox\InvoicePrices;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\InboxService;
use Energietracker\Tests\Support\InboxReadCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#140) — Nennt die Rechnung für einen Tag mehrere Arbeitspreise, die sich nicht zusammenzählen lassen, bleibt der
 * Preis offen, der Vorschlag nennt ihn, und der Vertrag ist nicht vorab angehakt. Bis 3.15.0 kam still die letzte Zeile in
 * den Vertrag.
 *
 * Handrechnung (erfunden), 3.000 kWh:
 *   Tag- und Nachttarif: 1.200 kWh × 34 ct + 1.800 kWh × 26 ct = 408 € + 468 € = 876 €. Mit einem Preis für alles wären es
 *   780 € oder 1.020 €, je nach Reihenfolge der Zeilen.
 *   Stromsteuer als eigene Zeile: (24,00 + 2,05) ct × 1,19 = 30,9995 ct, zusammen 929,99 €. Fehlte beim Arbeitspreis die Angabe
 *   „Bestandteil“, standen 2,05 × 1,19 = 2,4395 ct im Vertrag, 73,19 €.
 */
#[CoversClass(InvoicePrices::class)]
#[CoversClass(Proposals::class)]
final class InboxSameDayPricesTest extends InboxReadCase
{
    private static function price(string $ct, string $quote, ?string $part = 'energy', string $basis = 'gross', string $from = '01.01.2025'): array
    {
        return ['from' => $from, 'ct' => $ct, 'basis' => $basis, 'vat_pct' => '19', 'part' => $part, 'quote' => $quote, 'page' => 1];
    }

    /** @return array{0: InboxService, 1: string, 2: array<string,mixed>} */
    private function bill(string $tag, string $total, array $prices): array
    {
        [$text, $answer] = self::head('strom', '3.000', $total);
        return $this->read($tag, [...$text, ...array_column($prices, 'quote')], $answer + ['working_prices' => ['value' => $prices]]);
    }

    private static function dayAndNight(): array
    {
        return [self::price('34,00', 'Arbeitspreis HT 01.01.2025 - 31.12.2025 1.200 kWh 34,00 ct/kWh inkl. 19 % MwSt 408,00 €'),
                self::price('26,00', 'Arbeitspreis NT 01.01.2025 - 31.12.2025 1.800 kWh 26,00 ct/kWh inkl. 19 % MwSt 468,00 €')];
    }

    private static function withTax(?string $part): array
    {
        return [self::price('24,00', 'Arbeitspreis 01.01.2025 - 31.12.2025 3.000 kWh 24,00 ct/kWh netto zzgl. 19 % MwSt', $part, 'net'),
                self::price('2,05', 'Stromsteuer 01.01.2025 - 31.12.2025 3.000 kWh 2,05 ct/kWh netto zzgl. 19 % MwSt', 'energy_tax', 'net')];
    }

    public static function unclear(): array
    {
        return [
            'Tag- und Nachttarif' => ['876,00', self::dayAndNight()],
            'Nachttarif zuerst gelesen' => ['876,00', array_reverse(self::dayAndNight())],
            'Stromsteuer daneben, Bestandteil nicht gelesen' => ['929,99', self::withTax(null)],
        ];
    }

    #[DataProvider('unclear')]
    public function testNoPriceIsChosenSilently(string $total, array $prices): void
    {
        $this->meter('strom', ['2025-01-01' => 1000, '2026-01-01' => 4000]);
        [$s, $id, $pv] = $this->bill('tag', $total, $prices);
        $open = function (array $p): void {
            self::assertArrayNotHasKey('working_prices', $p['data'], 'kein Arbeitspreis im Vertrag');
            self::assertContains(['field' => 'working_prices', 'reason' => 'unsure'], $p['open']);
            self::assertSame([true, false], [$p['check'], $p['checked']], 'nicht vorab angehakt');
        };
        $open(self::kind($pv, 'contract_create')[0]);
        // „Stimmt“ an beiden: Sie sind gelesen, wie sie dastehen, aber ein Tag trägt nur einen Preis
        $s->update($id, ['item_edits' => ['working_prices' => ['0' => ['action' => 'confirm'], '1' => ['action' => 'confirm']]]]);
        $open(self::kind($s->preview($id), 'contract_create')[0]);
        // die Rechnung selbst bleibt angehakt; das Vorbelegte lässt sich übernehmen, ohne dass etwas scheitert
        self::assertTrue(self::kind($pv, 'bill')[0]['checked']);
        $this->applyChecked($s, $id);
        self::assertSame([], $this->contracts->list('strom'), 'kein Vertrag ohne die Entscheidung der Person');
    }

    /** 876 € minus 840 € Abschläge = 36 € Nachzahlung: Das Buchen hängt am Vertrag und ist wie er nicht vorab angehakt. */
    public function testBookingWaitsForTheContract(): void
    {
        [$text, $answer] = self::head('strom', '3.000', '876,00');
        $paid = 'Geleistete Abschläge 840,00 €'; $due = 'Nachzahlung 36,00 €';
        $prices = self::dayAndNight();
        [$s, $id, $pv] = $this->read('buchen', [...$text, ...array_column($prices, 'quote'), $paid, $due], $answer + ['working_prices' => ['value' => $prices],
            'advances_total' => self::f('840,00', $paid), 'result_amount' => self::f('36,00', $due), 'result_kind' => self::f('due', $due)]);
        $book = self::kind($pv, 'bill_book')[0];
        self::assertSame([self::kind($pv, 'contract_create')[0]['id'], false, true], [$book['requires'], $book['checked'], $book['checked_with']]);
        $this->applyChecked($s, $id);
        self::assertCount(1, $this->bills->list('strom'), 'die Rechnung ist erfasst, nichts scheitert');
    }

    /** Verwirft die Person eine der beiden Zeilen, ist der Preis eindeutig. */
    public function testDiscardingOneLineDecides(): void
    {
        [$s, $id] = $this->bill('eine', '876,00', self::dayAndNight());
        $s->update($id, ['item_edits' => ['working_prices' => ['1' => ['action' => 'discard']]]]);
        $p = self::kind($s->preview($id), 'contract_create')[0];
        self::assertEquals([['from' => '2025-01-01', 'ct_per_kwh' => 34.0]], $p['data']['working_prices']);
        self::assertTrue($p['checked']);
    }

    public function testPartsOfOnePriceAreStillAddedUp(): void
    {
        $this->meter('strom', ['2025-01-01' => 1000, '2026-01-01' => 4000]);
        [$s, $id, $pv] = $this->bill('teile', '929,99', self::withTax('energy'));
        self::assertTrue(self::kind($pv, 'contract_create')[0]['checked']);
        $this->applyChecked($s, $id);
        $check = $this->bills->compare('strom', (string)$this->bills->list('strom')[0]['id']);
        self::assertEqualsWithDelta(929.99, $check['ours']['total'], 0.01);
    }

    /** „Korrigieren“ mit dem Bestandteil der ersten Zeile macht aus beiden einen Preis. */
    public function testCorrectingThePartDecides(): void
    {
        [$s, $id] = $this->bill('teil', '929,99', self::withTax(null));
        $s->update($id, ['item_edits' => ['working_prices' => ['0' => ['action' => 'correct', 'value' => ['part' => 'energy']]]]]);
        $p = self::kind($s->preview($id), 'contract_create')[0];
        self::assertEqualsWithDelta(30.9995, $p['data']['working_prices'][0]['ct_per_kwh'], 0.00005);
        self::assertTrue($p['checked']);
    }

    /** Ein Preiswechsel (zwei Tage) sind zwei Preiszeilen; derselbe Preis netto und brutto gedruckt ist einer. */
    public function testAPriceChangeAndARepeatedPriceStay(): void
    {
        [, , $pv] = $this->bill('wechsel', '900,00', [self::price('30,00', 'Arbeitspreis 01.01.2025 - 30.06.2025 30,00 ct/kWh inkl. 19 % MwSt'),
            self::price('32,00', 'Arbeitspreis 01.07.2025 - 31.12.2025 32,00 ct/kWh inkl. 19 % MwSt', 'energy', 'gross', '01.07.2025')]);
        $p = self::kind($pv, 'contract_create')[0];
        self::assertEquals([['from' => '2025-01-01', 'ct_per_kwh' => 30.0], ['from' => '2025-07-01', 'ct_per_kwh' => 32.0]], $p['data']['working_prices']);
        self::assertTrue($p['checked']);
        // 25,21 ct netto × 1,19 = 29,9999 ct: dieselbe Zahl wie 30,00 ct brutto
        [, , $twice] = $this->bill('doppelt', '900,00', [self::price('30,00', 'Arbeitspreis 01.01.2025 - 31.12.2025 30,00 ct/kWh brutto inkl. 19 % MwSt'),
            self::price('25,21', 'Arbeitspreis 01.01.2025 - 31.12.2025 25,21 ct/kWh netto zzgl. 19 % MwSt', 'energy', 'net')]);
        $q = self::kind($twice, 'contract_create')[0];
        self::assertEquals([['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], $q['data']['working_prices']);
        self::assertSame([], array_values(array_filter($q['open'], fn($o) => $o['field'] === 'working_prices')));
    }

    /** Ein eindeutiger älterer Preis gilt nicht still weiter, wenn der Preis am Vertragsbeginn offen ist. */
    public function testAnOlderPriceDoesNotStandInForTheOpenOne(): void
    {
        [, , $pv] = $this->bill('aelter', '876,00', [self::price('29,00', 'Arbeitspreis 01.10.2024 - 31.12.2024 29,00 ct/kWh inkl. 19 % MwSt', 'energy', 'gross', '01.10.2024'),
            ...self::dayAndNight()]);
        $p = self::kind($pv, 'contract_create')[0];
        self::assertArrayNotHasKey('working_prices', $p['data']);
        self::assertFalse($p['checked']);
    }

    /** Am bestehenden Vertrag steht jeder Preis als eigener Vorschlag da; keiner ist vorab angehakt, auch nach „Stimmt“. */
    public function testAtAnExistingContractNothingIsTickedInAdvance(): void
    {
        $c = $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Testwerke Nordau', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 34.0]]]);
        [$s, $id] = $this->bill('bestand', '876,00', self::dayAndNight());
        $s->update($id, ['item_edits' => ['working_prices' => ['0' => ['action' => 'confirm'], '1' => ['action' => 'confirm']]]]);
        $rows = array_map(fn($p) => [$p['data']['value'], $p['status'], $p['check'], $p['checked']], self::kind($s->preview($id), 'contract_price'));
        self::assertEquals([[34.0, 'exists', false, false], [26.0, 'new', true, false]], $rows);
        $this->contracts->update('strom', (string)$c['id'], ['working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 31.0]]]);
        self::assertSame([false, false], array_column(self::kind($s->preview($id), 'contract_price'), 'checked'));
    }

    public function testTheGroupsNameWhatIsUnclear(): void
    {
        $fields = fn(array $rows) => ['working_prices' => ['status' => 'ok', 'items' => array_map(fn($v) => ['value' => $v + ['from' => '2025-01-01'], 'quote' => null,
            'status' => 'ok', 'reasons' => []], $rows)]];
        $g = InvoicePrices::workingGroups($fields([['ct' => 34.0, 'part' => 'energy'], ['ct' => 26.0, 'part' => 'energy']]));
        self::assertSame([[[0], true], [[1], true]], array_map(fn($x) => [$x['items'], $x['ambiguous'] ?? false], $g));
        $same = InvoicePrices::workingGroups($fields([['ct' => 34.0, 'part' => 'energy'], ['ct' => 34.0, 'part' => 'energy']]));
        self::assertSame([[[0, 1], 34.0, false]], array_map(fn($x) => [$x['items'], $x['value'], $x['ambiguous'] ?? false], $same));
    }
}
