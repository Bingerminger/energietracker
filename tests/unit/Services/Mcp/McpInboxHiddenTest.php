<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\HomeAssistant\NotifyConfig;
use Energietracker\Services\Mcp\Tools\DocumentTools;
use Energietracker\Tests\Support\InboxFixture;

/**
 * v3.15.0 (#104, W2-92, E75 F6) — Posteingang in der App ausgeblendet (`inbox_hidden`): Die KI-Schnittstelle meldet
 * „ausgeblendet“ statt eines Fehlers. Die Werkzeuge der Dokumente bleiben in der Liste und antworten mit `hidden: true`
 * und einem Satz (passend zum Ausgabeschema), lesen und schreiben nichts; das Original liefert denselben Satz als Text.
 * Eingeblendet ist alles wie vorher (die Daten bleiben). Die Benachrichtigung „Neues Dokument“ an Home Assistant ruht.
 */
final class McpInboxHiddenTest extends McpInboxTestCase
{
    private const TOOLS = ['list_documents', 'get_document', 'get_document_schema', 'read_document', 'propose_document'];

    public function testHiddenAnswersInsteadOfErrorsAndTheDataStays(): void
    {
        $this->gasHousehold();
        $id = (string)$this->inbox->upload(InboxFixture::pdf('hid'), 'Jahresabrechnung.pdf')['id'];
        $this->settings->set(['inbox_hidden' => true, 'mcp_share_documents' => true]);
        $msg = $this->i18n->t('mcp.document.hidden', [], 'de');
        self::assertNotSame('mcp.document.hidden', $msg, 'Satz im Katalog');

        $listed = array_column($this->rpc('tools/list', [], $this->writer())['body']['result']['tools'] ?? [], 'name');
        self::assertSame([], array_values(array_diff(self::TOOLS, $listed)), 'die Werkzeuge bleiben in der Liste');

        $before = $this->snapshot();
        $calls = [
            'list_documents'      => [[], $this->context('mcp', self::TODAY)],
            'get_document'        => [['document_id' => $id], $this->context('mcp', self::TODAY)],
            'get_document_schema' => [['type' => 'invoice'], $this->context('mcp', self::TODAY)],
            'read_document'       => [['document_id' => $id, 'type' => 'invoice', 'pages' => InboxFixture::invoicePages(), 'fields' => InboxFixture::invoiceAnswer()], $this->writer()],
            'propose_document'    => [['document_id' => $id], $this->writer()],
        ];
        foreach ($calls as $tool => [$args, $ctx]) {
            $r = $this->callTool($tool, $args, $ctx);   // prüft: kein Fehler, Ausgabeschema auf der Leitung
            self::assertSame(true, $r['hidden'] ?? null, $tool);
            self::assertSame($msg, $r['message'] ?? null, "$tool: Satz in der Sprache der Anfrage");
            self::assertArrayNotHasKey('fields', $r, "$tool: nichts aus dem Dokument");
        }
        self::assertSame([], $this->callTool('list_documents', [], $this->context('mcp', self::TODAY))['documents'], 'die Liste ist leer, nicht fehlend');
        self::assertSame([], self::changed($before, $this->snapshot()), 'nichts gelesen, nichts geschrieben, kein Verlaufseintrag');
        $en = $this->callTool('list_documents', [], $this->context('mcp', self::TODAY, 'en'));
        self::assertSame($this->i18n->t('mcp.document.hidden', [], 'en'), $en['message']);
        self::assertNotSame($msg, $en['message'], 'Englisch ist ein eigener Satz');

        $res = $this->rpc('resources/read', ['uri' => "energietracker://dokument/$id.pdf"], $this->context('mcp', self::TODAY));
        self::assertSame([['uri' => "energietracker://dokument/$id.pdf", 'mimeType' => 'text/plain', 'text' => $msg]], $res['body']['result']['contents'] ?? null,
            'das Original: derselbe Satz statt des PDF');

        // wieder eingeblendet: wie vorher, das Dokument ist da
        $this->settings->set(['inbox_hidden' => false]);
        $docs = $this->callTool('list_documents', [], $this->context('mcp', self::TODAY));
        self::assertArrayNotHasKey('hidden', $docs);
        self::assertSame([$id], array_column($docs['documents'], 'id'));
        self::assertSame($id, $this->callTool('get_document', ['document_id' => $id], $this->context('mcp', self::TODAY))['id']);
    }

    public function testTheOutputSchemasNameBothForms(): void
    {
        $schema = DocumentTools::orHidden(['type' => 'object', 'properties' => ['id' => ['type' => 'string']], 'required' => ['id'], 'additionalProperties' => false]);
        self::assertArrayNotHasKey('required', $schema);
        self::assertSame([['properties' => ['id' => ['type' => 'string']], 'required' => ['id']],
            ['properties' => DocumentTools::HIDDEN_PROPERTIES, 'required' => ['hidden', 'message']]], $schema['oneOf']);
        self::assertSame([], \Energietracker\Services\Mcp\Schema::check($schema));
        self::assertSame([], \Energietracker\Services\Mcp\Schema::validate(['hidden' => true, 'message' => 'x'], $schema));
        self::assertSame([], \Energietracker\Services\Mcp\Schema::validate(['id' => 'a'], $schema));
        self::assertNotSame([], \Energietracker\Services\Mcp\Schema::validate(['message' => 'x'], $schema), 'ohne `hidden` und ohne Pflichtfelder: keine Form');
        self::assertNotSame([], \Energietracker\Services\Mcp\Schema::validate(['hidden' => false, 'message' => 'x'], $schema), '`hidden` ist immer true');
    }

    public function testTheDocumentNotificationRestsWhileTheInboxIsHidden(): void
    {
        $cfg = new NotifyConfig($this->settings, $this->store);
        $this->settings->set(['ha_notify_events' => ['reminder', 'deadline', 'warning', 'document']]);
        self::assertTrue($cfg->wants('document'));
        $this->settings->set(['inbox_hidden' => true]);
        self::assertFalse($cfg->wants('document'), 'ruht');
        self::assertTrue($cfg->wants('reminder'), 'die übrigen Ereignisse bleiben');
        self::assertContains('document', $this->settings->get('ha_notify_events'), 'die Wahl bleibt gespeichert');
        $this->settings->set(['inbox_hidden' => false]);
        self::assertTrue($cfg->wants('document'), 'wieder eingeblendet: wie vorher');
    }
}
