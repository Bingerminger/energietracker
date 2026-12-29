<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\PriceChange;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Tests\Support\InboxReadCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#140) — „Grundversorgung“ oder „Sondervertrag“ kommt nur in den Vertrag, wenn es auf der Rechnung steht. Bis
 * 3.15.0 genügte ein „nein“ des Modells ohne Belegstelle: Der Vertrag hieß „Sondervertrag“, die Vorschau zeigte es nicht,
 * und eine spätere Rechnung mit dem Satz zur Grundversorgung änderte nichts mehr.
 */
#[CoversClass(Evidence::class)]
#[CoversClass(Proposals::class)]
#[CoversClass(PriceChange::class)]
final class InboxSupplyKindEvidenceTest extends InboxReadCase
{
    private const BASIC = 'Sie werden im Rahmen der Grundversorgung beliefert.';
    private const SPECIAL = 'Ihr Vertrag ist ein Sondervertrag außerhalb der Grundversorgung.';

    private function bill(string $tag, ?bool $value, ?string $quote, ?string $printed = null, int $year = 2025): array
    {
        [$text, $answer] = self::head('strom', '3.000', '960,00', $year);
        $wp = "Arbeitspreis 01.01.$year - 31.12.$year 32,00 ct/kWh inkl. 19 % MwSt";
        return $this->read($tag, [...$text, $wp, ...($printed !== null ? [$printed] : [])], $answer + ['basic_supply' => self::f($value, $quote),
            'working_prices' => ['value' => [['from' => "01.01.$year", 'ct' => '32,00', 'basis' => 'gross', 'vat_pct' => '19', 'part' => 'energy', 'quote' => $wp, 'page' => 1]]]]);
    }

    /** Wert des Modells, Zitat, was gedruckt steht, erwartete Versorgungsart */
    public static function readings(): array
    {
        return [
            'nein ohne Belegstelle' => [false, null, null, null],
            'ja ohne Belegstelle' => [true, null, null, null],
            'Belegstelle steht nicht im Dokument' => [false, self::SPECIAL, null, null],
            'Belegstelle sagt nichts dazu' => [false, 'Jahresrechnung Strom', null, null],
            'ja, Belegstelle sagt nichts dazu' => [true, 'Jahresrechnung Strom', null, null],
            'Grundversorgung belegt' => [true, self::BASIC, self::BASIC, 'basic'],
            'Sondervertrag belegt' => [false, self::SPECIAL, self::SPECIAL, 'special'],
        ];
    }

    #[DataProvider('readings')]
    public function testTheContractTakesItOnlyWithEvidence(?bool $value, ?string $quote, ?string $printed, ?string $expected): void
    {
        [, , $pv] = $this->bill('neu', $value, $quote, $printed);
        self::assertSame($expected, self::kind($pv, 'contract_create')[0]['data']['supply_kind'] ?? null);
        // derselbe Maßstab am bestehenden Vertrag
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Testwerke Nordau', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 32.0]]]);
        [, , $at] = $this->bill('da', $value, $quote, $printed);
        self::assertSame($expected === null ? [] : [$expected], array_map(fn($p) => $p['data']['supply_kind'], self::kind($at, 'contract_supply_kind')));
    }

    /** Die erste Rechnung sagt nichts dazu, die zweite nennt die Grundversorgung: Sie wird vorgeschlagen und übernommen. */
    public function testALaterBillWithEvidenceStillSetsIt(): void
    {
        $this->meter('strom', ['2024-01-01' => 1000, '2025-01-01' => 4000, '2026-01-01' => 7000]);
        [$s, $id] = $this->bill('erst', false, null, null, 2024);
        $this->applyChecked($s, $id);
        self::assertArrayNotHasKey('supply_kind', $this->contracts->list('strom')[0]);
        [$s, $id] = $this->bill('dann', true, self::BASIC, self::BASIC, 2025);
        $this->applyChecked($s, $id);
        self::assertSame('basic', $this->contracts->list('strom')[0]['supply_kind']);
    }

    /** Eine Preisänderung ohne belegte Art nennt keine; daran hängen Frist und Termin. Eine Angabe der Person gilt ohne Zitat. */
    public function testAPriceChangeAndThePersonFollowTheSameRule(): void
    {
        $letter = fn(array $basic, array $edits = []) => ['type' => 'price_change', 'edits' => $edits, 'extraction' => ['fields' => [
            'valid_from' => ['value' => '2027-03-01', 'status' => 'ok'], 'working_price_new' => ['value' => 34.0, 'status' => 'ok'], 'basic_supply' => $basic + ['status' => 'ok']]]];
        $kind = fn(array $entry) => PriceChange::assess($entry, 'strom', ['start' => '2024-01-01', 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 32.0]]],
            null, 'DE', $this->contracts, self::TODAY)['kind'];
        self::assertNull($kind($letter(['value' => false, 'quote' => null])));
        self::assertNull($kind($letter(['value' => true, 'quote' => self::BASIC, 'quote_found' => false])));
        self::assertSame('basic', $kind($letter(['value' => true, 'quote' => self::BASIC, 'quote_found' => true])));
        self::assertSame('special', $kind($letter(['value' => null, 'quote' => null], ['basic_supply' => false])));
    }
}
