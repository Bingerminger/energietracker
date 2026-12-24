<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Tests\Support\InboxFixture;

/**
 * v3.15.0 (E15) — Teilmengen über die Dokument-Werkzeuge der KI (wie bisher nur über den Posteingang vorgeschlagen,
 * Entscheidung E11): `read_document` nimmt das Feld `quantity_parts` an und nennt die Zeilen mit ihren Werten; der
 * Vorschlag „Rechnung“ trägt sie, und der Satz, den die Person vor dem Übernehmen bestätigt, **nennt jede Teilmenge**
 * (Zeitraum, Menge × Preis = Betrag): Sie legen fest, womit „Rechnung prüfen“ rechnet. Erfundene Rechnung
 * (InboxFixture::invoicePartsPages): 4.800 kWh × 10,00 ct = 480,00 € und 7.200 kWh × 12,00 ct = 864,00 €.
 */
final class McpQuantityPartsDocumentTest extends McpInboxTestCase
{
    private static function field(array $doc, string $name): ?array
    {
        foreach ($doc['fields'] as $f) if ($f['name'] === $name) return $f;
        return null;
    }

    public function testTheAiReadsProposesAndAppliesTheParts(): void
    {
        $this->gasHousehold();
        $id = (string)$this->inbox->upload(InboxFixture::pdf('mcp-teile'), 'Jahresabrechnung.pdf')['id'];
        $doc = $this->callTool('read_document', ['document_id' => $id, 'type' => 'invoice', 'pages' => InboxFixture::invoicePartsPages(),
            'fields' => InboxFixture::invoicePartsAnswer()], $this->writer());
        $f = self::field($doc, 'quantity_parts');
        self::assertNotNull($f, 'das Feld steht im Dokument');
        self::assertCount(2, $f['items']);
        self::assertSame('ok', $f['items'][1]['status']);
        $values = array_column($f['items'][1]['values'], 'value', 'name');
        self::assertSame(['2026-01-01', '2026-06-30', 7200.0, 12.0, 864.0],
            [$values['from'], $values['to'], (float)$values['kwh'], (float)$values['ct'], (float)$values['amount']]);

        $bill = array_values(array_filter($doc['proposals'], fn($p) => $p['kind'] === 'bill'))[0];
        $prop = $this->callTool('propose_document', ['document_id' => $id, 'proposals' => [$bill['id']]], $this->writer());
        self::assertStringContainsString('Teilmenge 01.07.2025 bis 31.12.2025: 4.800 kWh × 10 ct/kWh = 480,00', $prop['summary']);
        self::assertStringContainsString('Teilmenge 01.01.2026 bis 30.06.2026: 7.200 kWh × 12 ct/kWh = 864,00', $prop['summary']);
        $r = $this->callTool('apply_proposal', ['proposal_id' => $prop['proposal_id'], 'summary' => $prop['summary']], $this->writer());
        self::assertSame([], $r['failed']);
        $saved = $this->bills->list('gas', 'm_gas_default');
        self::assertCount(1, $saved);
        self::assertEquals([4800.0, 7200.0], array_column($saved[0]['quantity_parts'], 'kwh'));
    }

    public function testTheReferenceSaysTheSummaryNamesTheParts(): void
    {
        $flat = fn(string $f) => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 4) . "/$f"));
        self::assertStringContainsString('nennt die Zusammenfassung jede davon („Teilmenge {von} bis {bis}: {Menge} × {Preis} = {Betrag}“)', $flat('docs/referenz/api.md'));
        self::assertStringContainsString('the summary names each of them (“partial quantity {from} to {to}: {quantity} × {price} = {amount}”)', $flat('docs/en/referenz/api.md'));
        self::assertSame('Teilmenge {from} bis {to}: {kwh} × {price} = {amount}', json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/public/locales/de.json'), true)['mcp']['summary']['part']['quantityPart']);
    }

    public function testABillWithoutPartsKeepsItsSentence(): void
    {
        $this->gasHousehold();
        $id = (string)$this->inbox->upload(InboxFixture::pdf('mcp-ohne'), 'Jahresabrechnung.pdf')['id'];
        $a = InboxFixture::invoicePartsAnswer();
        unset($a['quantity_parts']);
        $doc = $this->callTool('read_document', ['document_id' => $id, 'type' => 'invoice', 'pages' => InboxFixture::invoicePartsPages(), 'fields' => $a], $this->writer());
        $bill = array_values(array_filter($doc['proposals'], fn($p) => $p['kind'] === 'bill'))[0];
        $prop = $this->callTool('propose_document', ['document_id' => $id, 'proposals' => [$bill['id']]], $this->writer());
        self::assertStringNotContainsString('Teilmenge', $prop['summary']);
        self::assertStringContainsString('Rechnung (01.07.2025 – 30.06.2026, 12.000 kWh, Betrag 1.524,00 €)', $prop['summary']);
    }
}
