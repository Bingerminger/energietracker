<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\ContractService;
use Energietracker\Tests\Support\InboxFixture;

/**
 * v3.15.1 (#139, #140) — Die KI-Schnittstelle schlägt vor, was der Posteingang vorschlägt: Zweifelhafte Preise bleiben auch dort
 * offen und genannt, ein Vertrag ohne eindeutigen Arbeitspreis geht nur in der App, und ein einzelner Fälligkeitstag ist der
 * Beginn des Abschlags. Erfundene Rechnung: 3.000 kWh, Tagtarif 34,00 ct, Nachttarif 26,00 ct, neuer Abschlag 88,00 €.
 */
final class McpOpenPointsTest extends McpInboxTestCase
{
    private const DAY = 'Arbeitspreis HT ab 01.01.2025 34,00 ct/kWh inkl. 19 % MwSt';
    private const NIGHT = 'Arbeitspreis NT ab 01.01.2025 26,00 ct/kWh inkl. 19 % MwSt';
    private const ADVANCE = 'Neuer Abschlag 88,00 € monatlich, erstmals fällig am 01.02.2026';

    /** @param list<string> $prices @return array<string,mixed> Antwort von read_document */
    private function readBill(string $tag, array $prices): array
    {
        $f = fn(mixed $v, string $q) => ['value' => $v, 'quote' => $q, 'page' => 1];
        $period = 'Zeitraum 01.01.2025 bis 31.12.2025';
        $id = (string)$this->inbox->upload(InboxFixture::pdf($tag), "$tag.pdf")['id'];
        return ['document_id' => $id] + $this->callTool('read_document', ['document_id' => $id, 'type' => 'invoice',
            'pages' => [implode("\n", ['Testwerke Nordau', 'Jahresrechnung Strom', $period, 'Verbrauch 3.000 kWh', 'Rechnungsbetrag brutto 1.020,00 €', ...$prices, self::ADVANCE])],
            'fields' => ['utility' => $f('strom', 'Jahresrechnung Strom'), 'supplier' => $f('Testwerke Nordau', 'Testwerke Nordau'), 'kind' => $f('annual', 'Jahresrechnung Strom'),
                'period_from' => $f('01.01.2025', $period), 'period_to' => $f('31.12.2025', $period), 'consumption' => $f('3.000', 'Verbrauch 3.000 kWh'),
                'total_amount' => $f('1.020,00', 'Rechnungsbetrag brutto 1.020,00 €'), 'advance_new' => $f('88,00', self::ADVANCE), 'advance_new_every' => $f('monthly', self::ADVANCE),
                'advance_new_dates' => ['value' => [['date' => '01.02.2026', 'quote' => self::ADVANCE, 'page' => 1]]],
                'working_prices' => ['value' => array_map(fn($q) => ['from' => '01.01.2025', 'ct' => str_contains($q, 'HT') ? '34,00' : '26,00', 'basis' => 'gross', 'vat_pct' => '19',
                    'part' => 'energy', 'quote' => $q, 'page' => 1], $prices)]]], $this->writer());
    }

    private static function contract(array $doc): array
    {
        return array_values(array_filter($doc['proposals'], fn($p) => $p['kind'] === 'contract_create'))[0];
    }

    public function testAContractWithoutAClearPriceIsLeftToThePerson(): void
    {
        $doc = $this->readBill('zwei', [self::DAY, self::NIGHT]);
        $c = self::contract($doc);
        self::assertSame([false, true], [$c['checked'], $c['check']]);
        self::assertContains(['field' => 'working_prices', 'reason' => 'unsure'], $c['open'], 'die KI sieht den offenen Punkt');
        $err = $this->callToolError('propose_document', ['document_id' => $doc['document_id'], 'proposals' => [$c['id']]], $this->writer());
        self::assertSame('errors.mcp.document.needsReview', $err['code']);
        // ohne Auswahl: nur, was vorab angehakt ist, also die Rechnung ohne Vertrag
        $prop = $this->callTool('propose_document', ['document_id' => $doc['document_id']], $this->writer());
        $r = $this->callTool('apply_proposal', ['proposal_id' => $prop['proposal_id'], 'summary' => $prop['summary']], $this->writer());
        self::assertSame([], $r['failed']);
        self::assertSame([], $this->contracts->list('strom'));
    }

    public function testASingleDueDateIsTheStartHereToo(): void
    {
        $doc = $this->readBill('eins', [self::DAY]);
        $c = self::contract($doc);
        self::assertTrue($c['checked']);
        $prop = $this->callTool('propose_document', ['document_id' => $doc['document_id'], 'proposals' => [$c['id']]], $this->writer());
        $r = $this->callTool('apply_proposal', ['proposal_id' => $prop['proposal_id'], 'summary' => $prop['summary']], $this->writer());
        self::assertSame([], $r['failed']);
        $saved = $this->contracts->list('strom')[0];
        self::assertEquals([['from' => '2026-02-01', 'amount_eur' => 88.0]], $saved['advance_payments']);
        self::assertFalse(ContractService::hasRhythm($saved['advance_payments'][0]), 'monatlich, nicht einmal im Jahr');
        self::assertEquals([['from' => '2025-01-01', 'ct_per_kwh' => 34.0]], $saved['working_prices']);
    }
}
