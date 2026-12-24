<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Inbox\FeedInCredit;
use Energietracker\Tests\Support\FeedInCreditFixture as F;
use Energietracker\Tests\Support\InboxFixture;

/**
 * v3.15.0 (#82) — Gutschrift des Netzbetreibers über die KI-Schnittstelle: nur lesen. Die KI sieht Art, Felder und
 * Vorschläge mit dem Grund „experimental“; vorschlagen oder übernehmen kann sie die Auszahlung nicht, das geht nur in
 * der App (dieselbe Grenze wie bei jedem markierten Vorschlag).
 */
final class McpFeedInCreditTest extends McpInboxTestCase
{
    public function testTheAiReadsTheStatementButCannotProposeThePayout(): void
    {
        $meter = $this->meters->create('pv_einspeisung', ['name' => 'Einspeisung', 'serial' => F::METER, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0]);
        $this->inbox->providers()->register(InboxFixture::provider('local', ['Gutschrift' => FeedInCredit::TYPE], [FeedInCredit::TYPE => F::signedTableAnswer()]));
        $id = (string)$this->inbox->upload(InboxFixture::pdf('fic'), 'fic.pdf')['id'];
        $this->inbox->extract($id, F::signedTablePages());

        $doc = $this->callTool('get_document', ['document_id' => $id], $this->writer());
        self::assertCount(2, $doc['proposals']);
        foreach ($doc['proposals'] as $p) {
            self::assertSame(['feed_in_payout', 'Abrechnung der Einspeisung', false, true], [$p['kind'], $p['label'], $p['checked'], $p['check']]);
            self::assertContains('experimental', array_merge(...array_column($p['reasons'], 'reasons')));
        }
        $before = $this->snapshot();
        foreach ([['proposals' => array_column($doc['proposals'], 'id')], ['proposals' => [$doc['proposals'][0]['id']]]] as $args) {
            $err = $this->callToolError('propose_document', ['document_id' => $id] + $args, $this->writer());
            self::assertSame('errors.mcp.document.needsReview', $err['code'], 'nur in der App');
        }
        self::assertSame([], self::changed($before, $this->snapshot()), 'nichts geschrieben');
        self::assertSame([], $this->store->read('feed_in_payouts.json', []), 'keine Auszahlung an ' . $meter['id']);
    }
}
