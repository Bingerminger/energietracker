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
 * v3.15.1 (#140) — Ein Preis, dem die Auslesung Einheit, Tag oder Sparte nicht nennt, passt in keine Zeile des Vertrags. Der
 * Vorschlag nennt ihn als offenen Punkt; bis 3.15.0 fehlte er still, auch nach „Stimmt“. Fehlt dem Vertrag damit ein
 * Arbeitspreis, ist er nicht vorab angehakt.
 *
 * Handrechnung (erfunden): 50 m³ × 2,10 € + 50 m³ × 2,80 € = 105,00 € + 140,00 € = 245,00 €. Ohne das Abwasser waren es 105,00 €.
 */
#[CoversClass(InvoicePrices::class)]
#[CoversClass(Proposals::class)]
final class InboxPriceWithoutUnitTest extends InboxReadCase
{
    private const OPEN = ['field' => 'water_prices', 'reason' => 'unsure'];

    private static function line(string $section, string $price, ?string $unit, array $more = []): array
    {
        [$name, $label, $print] = ['m3' => ['Menge', 'Menge', '€/m³'], 'month' => ['Grundpreis', 'Grundpreis', '€/Monat']][$more['print'] ?? 'm3'];
        $quote = ucfirst($section) . " $name 01.01.2025 - 31.12.2025 $price $print inkl. 7 % MwSt";
        return array_diff_key($more, ['print' => 1]) + ['section' => $section, 'label' => $label, 'from' => '01.01.2025', 'to' => '31.12.2025', 'price' => $price,
            'unit' => $unit, 'basis' => 'gross', 'vat_pct' => '7', 'quote' => $quote, 'page' => 1];
    }

    /** @return array{0: InboxService, 1: string, 2: array<string,mixed>} */
    private function bill(string $tag, array $prices): array
    {
        $this->meter('wasser', ['2025-01-01' => 400, '2026-01-01' => 450]);
        [$text, $answer] = self::head('wasser', '50', '245,00');
        return $this->read($tag, [...$text, ...array_column($prices, 'quote')], $answer + ['water_prices' => ['value' => $prices]]);
    }

    public static function unread(): array
    {
        return [
            'Abwasser ohne Einheit' => [[self::line('trinkwasser', '2,10', 'm3'), self::line('schmutzwasser', '2,80', null)], false],
            'beide ohne Einheit' => [[self::line('trinkwasser', '2,10', null), self::line('schmutzwasser', '2,80', null)], false],
            'Abwasser ohne Tag' => [[self::line('trinkwasser', '2,10', 'm3'), self::line('schmutzwasser', '2,80', 'm3', ['from' => null])], false],
            'Sparte nicht erkannt' => [[self::line('trinkwasser', '2,10', 'm3'), ['section' => null] + self::line('schmutzwasser', '2,80', 'm3')], false],
            // die Preise je m³ stehen im Vertrag; offen ist nur der Grundpreis
            'nur der Grundpreis ohne Einheit' => [[self::line('trinkwasser', '2,10', 'm3'), self::line('schmutzwasser', '2,80', 'm3'),
                self::line('trinkwasser', '4,00', null, ['print' => 'month'])], true],
            'nur der Grundpreis ohne Tag' => [[self::line('trinkwasser', '2,10', 'm3'), self::line('schmutzwasser', '3,00', 'month', ['from' => null, 'print' => 'month'])], true],
            'Niederschlagswasser je m³' => [[self::line('trinkwasser', '2,10', 'm3'), self::line('schmutzwasser', '2,80', 'm3'), self::line('niederschlagswasser', '0,90', 'm3')], true],
        ];
    }

    #[DataProvider('unread')]
    public function testThePriceIsNamedAsOpen(array $prices, bool $checked): void
    {
        [$s, $id, $pv] = $this->bill('offen', $prices);
        $confirm = array_fill_keys(array_map('strval', array_keys($prices)), ['action' => 'confirm']);
        foreach ([$pv, $s->preview((string)$s->update($id, ['item_edits' => ['water_prices' => $confirm]])['id'])] as $when => $x) {
            $p = self::kind($x, 'contract_create')[0];
            self::assertContains(self::OPEN, $p['open'], $when === 0 ? 'wie gelesen' : 'nach „Stimmt“ an allen Zeilen');
            self::assertSame($checked, $p['checked']);
        }
    }

    /** Mit der Einheit ist nichts offen, und die Rechnung geht auf. */
    public function testWithTheUnitTheBillAddsUp(): void
    {
        [$s, $id] = $this->bill('einheit', self::unread()['Abwasser ohne Einheit'][0]);
        $s->update($id, ['item_edits' => ['water_prices' => ['1' => ['action' => 'correct', 'value' => ['unit' => 'm3']]]]]);
        $p = self::kind($s->preview($id), 'contract_create')[0];
        self::assertNotContains(self::OPEN, $p['open']);
        self::assertTrue($p['checked']);
        $this->applyChecked($s, $id);
        $check = $this->bills->compare('wasser', (string)$this->bills->list('wasser')[0]['id']);
        self::assertEqualsWithDelta(245.0, $check['ours']['total'], 0.005);
    }

    /** Gilt der Preis erst nach dem Vertrag (Schlussrechnung), ist er kein offener Punkt dieses Vertrags. */
    public function testAPriceAfterTheEndIsNotOpen(): void
    {
        [$text, $answer] = self::head('wasser', '50', '245,00');
        $answer['kind'] = self::f('final', 'Schlussrechnung');
        $prices = [self::line('trinkwasser', '2,10', 'm3'), self::line('schmutzwasser', '2,80', 'm3'), ['from' => '01.01.2026'] + self::line('schmutzwasser', '2,80', null)];
        [, , $pv] = $this->read('ende', [...$text, 'Schlussrechnung', ...array_column($prices, 'quote'), 'ab 01.01.2026'], $answer + ['water_prices' => ['value' => $prices]]);
        self::assertSame('2025-12-31', self::kind($pv, 'contract_create')[0]['data']['end']);
        self::assertNotContains(self::OPEN, self::kind($pv, 'contract_create')[0]['open']);
    }

    /** Am bestehenden Vertrag wird aus der Zeile kein Vorschlag; die Rechnung nennt den offenen Punkt. */
    public function testAtAnExistingContractTheBillNamesIt(): void
    {
        $this->contracts->create('wasser', ['meter_id' => 'm_wasser_default', 'provider' => 'Zweckverband Seebach', 'start' => '2024-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2024-01-01', 'ct_per_m3' => 200.0]]]]);
        [, , $pv] = $this->bill('bestand', self::unread()['Abwasser ohne Einheit'][0]);
        self::assertCount(1, self::kind($pv, 'contract_water_price'));
        self::assertContains(self::OPEN, self::kind($pv, 'bill')[0]['open']);
        [, , $full] = $this->bill('bestand2', [self::line('trinkwasser', '2,10', 'm3'), self::line('schmutzwasser', '2,80', 'm3')]);
        self::assertNotContains(self::OPEN, self::kind($full, 'bill')[0]['open']);
    }

    /** Strom: ein Arbeitspreis ohne Tag und ein Grundpreis, bei dem „je Monat“ oder „je Jahr“ fehlt. */
    public function testAWorkingPriceWithoutADayAndABasePriceWithoutItsPeriodStayOpen(): void
    {
        [$text, $answer] = self::head('strom', '3.000', '1.044,00');
        $wp = 'Arbeitspreis 30,00 ct/kWh inkl. 19 % MwSt'; $bp = 'Grundpreis 144,00 € inkl. 19 % MwSt';
        [$s, $id, $pv] = $this->read('strom', [...$text, $wp, $bp], $answer + [
            'working_prices' => ['value' => [['from' => null, 'ct' => '30,00', 'basis' => 'gross', 'vat_pct' => '19', 'part' => 'energy', 'quote' => $wp, 'page' => 1]]],
            'base_price' => self::f('144,00', $bp), 'base_price_basis' => self::f('gross', $bp), 'base_price_vat_pct' => self::f('19', $bp)]);
        $p = self::kind($pv, 'contract_create')[0];
        self::assertSame([['working_prices', 'unsure'], ['base_price', 'unsure']], array_map(fn($o) => [$o['field'], $o['reason']], array_slice($p['open'], 0, 2)));
        self::assertArrayNotHasKey('base_prices', $p['data'], 'bis 3.15.0 standen 144 € je Monat im Vertrag');
        self::assertFalse($p['checked'], 'ohne Arbeitspreis');
        // mit „je Jahr“ zählt er ein Zwölftel: 144 € ÷ 12 = 12 €
        $s->update($id, ['edits' => ['base_price_period' => 'year'], 'item_edits' => ['working_prices' => ['0' => ['action' => 'correct', 'value' => ['from' => '2025-01-01']]]]]);
        $q = self::kind($s->preview($id), 'contract_create')[0];
        self::assertEquals([['from' => '2025-01-01', 'eur_per_month' => 12.0]], $q['data']['base_prices']);
        self::assertEquals([['from' => '2025-01-01', 'ct_per_kwh' => 30.0]], $q['data']['working_prices']);
        self::assertTrue($q['checked']);
    }
}
