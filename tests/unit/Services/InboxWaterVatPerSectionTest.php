<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Tests\Support\InboxReadCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#140) — Trinkwasser mit 7 % und Abwasser ohne Umsatzsteuer auf einem Bescheid. Der eine Satz der Rechnung gehört
 * nur zum Trinkwasser; bis 3.15.0 schlug die App ihn auch auf den Abwasserpreis auf. Jetzt bleibt ein Nettopreis offen, wenn
 * die Rechnung mehrere Sparten führt und den Satz nicht in seiner Zeile nennt.
 *
 * Handrechnung (erfunden): 70 m³ × 1,60 € + 70 m³ × 2,40 € = 112,00 € + 168,00 € = 280,00 €. Bis 3.15.0 standen
 * 2,40 € × 1,07 = 2,568 € im Vertrag, zusammen 291,76 €.
 */
#[CoversClass(Evidence::class)]
#[CoversClass(Proposals::class)]
final class InboxWaterVatPerSectionTest extends InboxReadCase
{
    private const DRINKING = 'Trinkwasser Menge 01.01.2025 - 31.12.2025 70 m³ 1,60 €/m³ 112,00 €';
    private const WASTE = 'Schmutzwasser Menge 01.01.2025 - 31.12.2025 70 m³ 2,40 €/m³ 168,00 €';
    private const HEAD = 'Leistung Zeitraum Menge Preis Summe';

    private static function price(string $section, string $price, ?string $basis, ?string $vat, string $quote): array
    {
        return ['section' => $section, 'label' => 'Menge', 'from' => '01.01.2025', 'to' => '31.12.2025', 'price' => $price, 'unit' => 'm3',
            'basis' => $basis, 'vat_pct' => $vat, 'quote' => $quote, 'page' => 1];
    }

    /** @param list<array<string,mixed>> $prices */
    private function bill(string $tag, array $lines, array $prices, string $total = '280,00'): array
    {
        [$text, $answer] = self::head('wasser', '70', $total);
        return $this->read($tag, [...$text, ...$lines], $answer + ['water_prices' => ['value' => $prices]]);
    }

    /** @return array{0: mixed, 1: mixed} Arbeitspreis Trinkwasser und Schmutzwasser im Vorschlag, ct je m³ */
    private static function proposed(array $preview): array
    {
        $d = self::kind($preview, 'contract_create')[0]['data'];
        return [$d['trinkwasser']['working_prices'][0]['ct_per_m3'] ?? null, $d['schmutzwasser']['working_prices'][0]['ct_per_m3'] ?? null];
    }

    /** Überschrift Trinkwasser, Überschrift Abwasser, eigene Steuerzeile, Satz des Trinkwassers, Basis und Satz des Abwassers, Ende der Abwasserzeile */
    public static function layouts(): array
    {
        $seven = 'Trinkwasser (Preise inkl. 7 % MwSt)';
        return [
            'Satz nur in der Überschrift Trinkwasser' => [$seven, 'Abwasser (ohne Umsatzsteuer)', '', '7', 'net', null, ''],
            'eigene Umsatzsteuerzeile'                => ['Trinkwasser (Preise brutto)', 'Abwasser (ohne Umsatzsteuer)', 'enthaltene MwSt 7 % aus Trinkwasser 7,33 €', null, 'net', null, ''],
            '0 % gedruckt, Satz nicht genannt'        => [$seven, 'Abwasser', '', '7', 'net', null, ' 0 %'],
            '0 % gedruckt, falscher Satz genannt'     => [$seven, 'Abwasser', '', '7', 'net', '7', ' 0 %'],
            '0 % genannt'                             => [$seven, 'Abwasser (ohne Umsatzsteuer)', '', '7', 'net', '0', ''],
            'weder netto noch brutto genannt'         => [$seven, 'Abwasser (ohne Umsatzsteuer)', '', '7', null, null, ''],
            'zwei Sätze im Dokument'                  => [$seven, 'Abwasser (ohne Umsatzsteuer)', 'Zählermiete zzgl. 19 % MwSt', '7', 'net', null, ''],
        ];
    }

    #[DataProvider('layouts')]
    public function testTheRateOfAnotherSectionIsNotAdded(string $dHead, string $wHead, string $vatLine, ?string $dVat, ?string $basis, ?string $vat, string $tail): void
    {
        $waste = self::WASTE . $tail;
        [, , $pv] = $this->bill('steuer', [$dHead, self::HEAD, self::DRINKING, $wHead, self::HEAD, $waste, $vatLine],
            [self::price('trinkwasser', '1,60', 'gross', $dVat, self::DRINKING), self::price('schmutzwasser', '2,40', $basis, $vat, $waste)]);
        self::assertNull(self::proposed($pv)[1], 'der Abwasserpreis bleibt offen');
        $p = self::kind($pv, 'contract_create')[0];
        self::assertContains(['field' => 'water_prices', 'reason' => 'unsure'], $p['open'], 'und der Vorschlag nennt ihn');
        $item = $pv['entry']['extraction']['fields']['water_prices']['items'][1];
        self::assertSame(['check', false], [$item['status'], isset($item['net'])], 'markiert, ohne Umrechnung');
    }

    /** Der Bruttopreis des Trinkwassers steht schon da, wie er gilt: Er bleibt übernommen, auch neben dem Abwasser. */
    public function testAGrossPriceNeedsNoConversionAndStays(): void
    {
        $this->meter('wasser', ['2025-01-01' => 300, '2026-01-01' => 370]);
        [$s, $id, $pv] = $this->bill('brutto',['Trinkwasser (Preise inkl. 7 % MwSt)', self::HEAD, self::DRINKING, 'Abwasser (ohne Umsatzsteuer)', self::HEAD, self::WASTE],
            [self::price('trinkwasser', '1,60', 'gross', '7', self::DRINKING), self::price('schmutzwasser', '2,40', 'net', null, self::WASTE)]);
        self::assertEquals([160.0, null], self::proposed($pv));
        // „Stimmt“ am Abwasser: der gedruckte Preis gilt, die Rechnung geht auf
        $s->update($id, ['item_edits' => ['water_prices' => ['1' => ['action' => 'confirm']]]]);
        self::assertEquals([160.0, 240.0], self::proposed($s->preview($id)));
        $this->applyChecked($s, $id);
        $check = $this->bills->compare('wasser', (string)$this->bills->list('wasser')[0]['id']);
        self::assertEqualsWithDelta(280.0, $check['ours']['total'], 0.005);
    }

    /** Eine Sparte, netto, ein Satz in der Steuerzeile: 1,50 € × 1,07 = 1,605 €, wie bisher. */
    public function testABillWithOneSectionIsStillConverted(): void
    {
        $line = 'Trinkwasser Menge 01.01.2025 - 31.12.2025 70 m³ 1,50 €/m³ 105,00 €';
        [, , $pv] = $this->bill('eine', [$line, 'zzgl. 7 % MwSt 7,35 €'], [self::price('trinkwasser', '1,50', 'net', null, $line)], '112,35');
        self::assertEqualsWithDelta(160.5, self::proposed($pv)[0], 0.0001);
        self::assertSame(['vat_pct', 'from'], array_keys($pv['entry']['extraction']['fields']['water_prices']['items'][0]['vat_read']));
    }

    /** Steht der Satz in der Zeile selbst, wird weiter umgerechnet: 2,00 € × 1,19 = 2,38 €. */
    public function testARateInTheLineOfTheSectionStillCounts(): void
    {
        $waste = 'Schmutzwasser Menge 01.01.2025 - 31.12.2025 70 m³ 2,00 €/m³ 140,00 € 19 %';
        [, , $pv] = $this->bill('zeile', ['Trinkwasser (Preise inkl. 7 % MwSt)', self::HEAD, self::DRINKING, 'Abwasser', self::HEAD, $waste],
            [self::price('trinkwasser', '1,60', 'gross', '7', self::DRINKING), self::price('schmutzwasser', '2,00', 'net', '19', $waste)]);
        self::assertEqualsWithDelta(238.0, self::proposed($pv)[1], 0.0001);
    }

    /** Die Person entscheidet: Korrigiert sie den Satz oder bestätigt sie eine Zeile mit genanntem Satz, gilt er. */
    public function testADecisionOfThePersonWithARateCounts(): void
    {
        $lines = ['Trinkwasser (Preise inkl. 7 % MwSt)', self::HEAD, self::DRINKING, 'Abwasser', self::HEAD, self::WASTE];
        [$s, $id, $pv] = $this->bill('person', $lines, [self::price('trinkwasser', '1,60', 'gross', '7', self::DRINKING), self::price('schmutzwasser', '2,40', 'net', '7', self::WASTE)]);
        self::assertNull(self::proposed($pv)[1], 'der Satz des Modells allein genügt nicht');
        $s->update($id, ['item_edits' => ['water_prices' => ['1' => ['action' => 'correct', 'value' => ['vat_pct' => 7]]]]]);
        self::assertEqualsWithDelta(256.8, self::proposed($s->preview($id))[1], 0.0001, '2,40 € × 1,07');
        $s->update($id, ['item_edits' => ['water_prices' => ['1' => ['action' => 'confirm']]]]);
        self::assertEqualsWithDelta(256.8, self::proposed($s->preview($id))[1], 0.0001);
    }

    /** Ein Dokument, das 3.15.0 ausgelesen hat (ohne das neue Kennzeichen), zeigt den offenen Punkt ohne neues Auslesen. */
    public function testADocumentReadBeforeFollowsTheRuleAtOnce(): void
    {
        [$s, $id] = $this->bill('alt', ['Trinkwasser (Preise inkl. 7 % MwSt)', self::HEAD, self::DRINKING, 'Abwasser (ohne Umsatzsteuer)', self::HEAD, self::WASTE],
            [self::price('trinkwasser', '1,60', 'gross', '7', self::DRINKING), self::price('schmutzwasser', '2,40', 'net', null, self::WASTE)]);
        $all = $this->store->read('inbox.json', []);
        $items = &$all[0]['extraction']['fields']['water_prices']['items'];
        self::assertTrue($items[1]['vat_read']['shared'] ?? null, 'gespeichert mit Kennzeichen, der gelesene Satz bleibt sichtbar');
        foreach ($items as &$it) unset($it['vat_read']['shared']);
        $items[1] = ['status' => 'ok', 'net' => ['vat_pct' => 7.0, 'gross' => 2.568]] + $items[1];
        unset($it, $items);
        $this->store->write('inbox.json', $all);
        self::assertNull(self::proposed($s->preview($id))[1]);
    }

    /** Teilmengen derselben Rechnung: ohne eigenen Satz nur „netto“, kein Satz an der gespeicherten Zeile. */
    public function testQuantityPartsFollowTheSameRule(): void
    {
        $l = fn(string $s, string $a, string $b, string $m3, string $p, string $sum) => "$s Menge $a - $b $m3 m³ $p €/m³ $sum €";
        $rows = [['trinkwasser', '01.01.2025', '30.06.2025', '30', '1,50', '45,00'], ['trinkwasser', '01.07.2025', '31.12.2025', '40', '1,60', '64,00'],
                 ['schmutzwasser', '01.01.2025', '31.12.2025', '70', '2,40', '168,00']];
        $lines = array_map(fn($r) => $l(ucfirst($r[0]), $r[1], $r[2], $r[3], $r[4], $r[5]), $rows);
        $parts = array_map(fn($r, $q) => ['from' => $r[1], 'to' => $r[2], 'section' => $r[0], 'm3' => $r[3], 'eur_per_m3' => $r[4], 'amount' => $r[5],
            'basis' => 'net', 'vat_pct' => null, 'quote' => $q, 'page' => 1], $rows, $lines);
        [$text, $answer] = self::head('wasser', '70', '284,63');
        [, , $pv] = $this->read('teile', [...$text, ...$lines, 'zzgl. MwSt 7 % auf Trinkwasser 7,63 €'], $answer + ['quantity_parts' => ['value' => $parts]]);
        $stored = self::kind($pv, 'bill')[0]['data']['quantity_parts'];
        self::assertSame([['net', null], ['net', null], ['net', null]], array_map(fn($p) => [$p['basis'], $p['vat_pct'] ?? null], $stored));
        // nur Trinkwasser: der eine Satz gehört dazu
        [, , $one] = $this->read('teile1', [...$text, $lines[0], $lines[1], 'zzgl. MwSt 7 % auf Trinkwasser 7,63 €'],
            $answer + ['quantity_parts' => ['value' => array_slice($parts, 0, 2)]]);
        self::assertEquals([7, 7], array_column(self::kind($one, 'bill')[0]['data']['quantity_parts'], 'vat_pct'));
    }

    /** Gas und Strom: eine „0 %“ in der Zeile schließt den Satz der Steuerzeile ebenso aus. */
    public function testAPrintedZeroPercentRulesOutTheRateOfTheVatLine(): void
    {
        self::assertNull(Evidence::taxOf('Arbeitspreis 10,00 ct/kWh 0 %', 'net', null, 19.0));
        self::assertNull(Evidence::taxOf('Arbeitspreis 10,00 ct/kWh 0,00 %', 'net', '19', 19.0));
        self::assertNull(Evidence::taxOf('Arbeitspreis 10,00 ct/kWh 0 % … zzgl. 19 % MwSt', 'net'), 'zwei Sätze, keiner genannt');
        self::assertSame(['vat_pct' => 19.0, 'net' => true], Evidence::taxOf('Rabatt 0 % Arbeitspreis 10,00 ct/kWh zzgl. 19 % MwSt', 'net', '19'));
        self::assertSame(['vat_pct' => 19.0, 'net' => true], Evidence::taxOf('Arbeitspreis 10,00 ct/kWh 100 %', 'net', null, 19.0), '„100 %“ ist keine 0');
    }
}
