<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Http\HttpStatusException;
use Energietracker\Services\ActivityService;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BillService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\DossierService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\Gist;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (#123) — Ablegen behält die gezeigte Zuordnung, und Löschen nimmt nichts Zugeordnetes ohne Rückfrage mit. Geprüft
 * wird an der Akte des Vertrags bzw. Zählers (DossierService), nicht am Feld: Dort fehlte das Dokument.
 */
#[CoversClass(InboxService::class)]
#[CoversClass(AttachmentService::class)]
final class InboxFilingTest extends ServiceTestCase
{
    private AttachmentService $att;
    private BillService $bills;
    private InboxService $inbox;
    private DossierService $dossier;
    private string $contractId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $provider = InboxFixture::provider('local', ['Jahresabrechnung' => 'invoice', 'Vertragsbestätigung' => 'contract_confirmation', 'Mahnung' => 'dunning'],
            ['invoice' => InboxFixture::invoiceAnswer(), 'contract_confirmation' => InboxFixture::confirmationAnswer()]);
        $proposals = new Proposals($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings);
        $proposals->setToday('2026-03-01');
        $this->inbox = new InboxService($this->store, $this->i18n, $this->att, new ProviderRegistry($this->settings, $provider), $proposals,
            new Applier($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings, $this->i18n));
        $this->inbox->attachGist(new Gist($this->meters, $this->contracts, $this->consumption, $this->bills, $this->readings));
        $this->dossier = new DossierService($this->inbox, $this->att, $this->bills, $this->contracts, $this->meters, $this->readings, $this->i18n);
        $all = $this->store->read('gas/meters.json', []);
        $all[0]['devices'][0]['serial'] = InboxFixture::METER;
        $all[0]['devices'][0]['installed_on'] = '2020-01-01';
        $this->store->write('gas/meters.json', $all);
        $this->contractId = (string)$this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Stadtwerke Musterstadt',
            'start' => '2024-01-01', 'contract_number' => 'VK-778899',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 11.0]], 'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 140.0]]])['id'];
    }

    /** @return array<string,mixed> Vorschau eines ausgelesenen Dokuments */
    private function read(string $tag, array $pages): array
    {
        $e = $this->inbox->upload(InboxFixture::pdf($tag), "$tag.pdf");
        $this->inbox->classify($e['id'], $pages);
        $this->inbox->extract($e['id'], $pages);
        return $this->inbox->preview($e['id']);
    }

    /** @return list<string> Dokumente des Posteingangs in der Akte des Vertrags */
    private function inContractFile(string $u, string $contractId): array
    {
        return array_values(array_filter(array_column($this->dossier->forContract($u, $contractId), 'inbox_id')));
    }

    /** @return array<string,mixed> die Antwort 409 mit der Liste */
    private function refused(callable $delete): array
    {
        try {
            $delete();
        } catch (HttpStatusException $e) {
            self::assertSame(409, $e->status);
            self::assertSame('errors.inbox.linked', $e->key);
            return (array)$e->detail['links'];
        }
        self::fail('ohne Rückfrage gelöscht');
    }

    // ── Ablegen ──────────────────────────────────────────────────────────

    /** Der gemeldete Fall: Der Vertrag ist vorbelegt, nichts wird übernommen, danach steht das Dokument in seiner Akte. */
    public function testFilingKeepsTheContractTheAppShows(): void
    {
        $p = $this->read('inv', InboxFixture::invoicePages());
        self::assertSame($this->contractId, $p['assignment']['contract_id'], 'vorbelegt');
        self::assertFalse($p['assignment_saved']);
        $e = $this->inbox->update($p['entry']['id'], ['status' => 'filed']);
        self::assertSame(['utility' => 'gas', 'meter_id' => 'm_gas_default', 'contract_id' => $this->contractId, 'auto' => true], $e['assignment']);
        self::assertSame([$p['entry']['id']], $this->inContractFile('gas', $this->contractId));
        self::assertContains($p['entry']['id'], array_column($this->dossier->forMeter('gas', 'm_gas_default'), 'inbox_id'));
    }

    /** Was eine Person gewählt hat, gilt: „kein Vertrag“ bleibt beim Ablegen kein Vertrag. */
    public function testFilingNeverReplacesAChoiceOfThePerson(): void
    {
        $p = $this->read('inv', InboxFixture::invoicePages());
        $mine = ['utility' => 'gas', 'meter_id' => 'm_gas_default', 'contract_id' => null];
        $this->inbox->update($p['entry']['id'], ['assignment' => $mine]);
        $e = $this->inbox->update($p['entry']['id'], ['status' => 'filed']);
        self::assertSame($mine, $e['assignment']);
        self::assertSame([], $this->inContractFile('gas', $this->contractId));
    }

    /** Ein Termin legt das Dokument ab: Auch dann hängt es am Vertrag. */
    public function testAReminderFilesTheDocumentWithItsContract(): void
    {
        $p = $this->read('inv', InboxFixture::invoicePages());
        $this->inbox->remind($p['entry']['id'], '2026-04-01');
        self::assertSame([$p['entry']['id']], $this->inContractFile('gas', $this->contractId));
    }

    /** Art von Hand auf „nur erkannt“: Die Auslesung geht, der gezeigte Bezug bleibt. */
    public function testChangingToARecognisedTypeKeepsTheContract(): void
    {
        $p = $this->read('inv', InboxFixture::invoicePages());
        $e = $this->inbox->update($p['entry']['id'], ['type' => 'dunning']);
        self::assertSame('filed', $e['status']);
        self::assertSame([$p['entry']['id']], $this->inContractFile('gas', $this->contractId));
    }

    /** Ohne Anhaltspunkt entsteht kein leerer Bezug, der eine spätere Vorbelegung verdeckte. */
    public function testWithoutAnyHintNothingIsInvented(): void
    {
        $e = $this->inbox->upload(InboxFixture::pdf('x'), 'x.pdf');
        self::assertNull($this->inbox->update($e['id'], ['status' => 'filed'])['assignment']);
        $d = $this->inbox->upload(InboxFixture::pdf('d'), 'd.pdf');
        $d = $this->inbox->classify($d['id'], ['Musterenergie Nord AG · Mahnung zu Ihrem Konto · Bitte überweisen Sie den offenen Betrag innerhalb von sieben Tagen, damit keine weiteren Kosten entstehen.']);
        self::assertSame(['filed', null], [$d['status'], $d['assignment']]);
    }

    /** Mit der KI-Schnittstelle ausgelesen: dieselbe Vorbelegung, dieselbe Akte. */
    public function testADocumentReadByAnAiClientKeepsTheContractWhenFiled(): void
    {
        $e = $this->inbox->upload(InboxFixture::pdf('ai'), 'ai.pdf', 'mcp');
        $this->inbox->extractFromClient($e['id'], 'invoice', InboxFixture::invoicePages(), InboxFixture::invoiceAnswer(), 'test-client');
        $this->inbox->update($e['id'], ['status' => 'filed']);
        self::assertSame([$e['id']], $this->inContractFile('gas', $this->contractId));
    }

    // ── „Alles steht schon im Vertrag“ ───────────────────────────────────

    public function testNothingNewOffersToFileWithTheContract(): void
    {
        $all = $this->store->read('strom/meters.json', []);
        $all[0]['devices'][0]['serial'] = 'TEST-STROM-9';
        $this->store->write('strom/meters.json', $all);
        $p = $this->read('conf', InboxFixture::confirmationPages());
        self::assertSame('apply', $p['gist']['action']['kind'] ?? null, 'der Vertrag fehlt noch');
        $create = array_values(array_filter($p['proposals'], fn($x) => $x['kind'] === 'contract_create'))[0];
        $this->inbox->apply($p['entry']['id'], [$create['id']]);
        $contract = array_values(array_filter($this->contracts->list('strom'), fn($x) => $x['start'] === '2026-03-01'))[0];

        // dieselbe Bestätigung noch einmal (andere Datei), der Vertrag steht schon da
        $this->inbox->delete($p['entry']['id'], true);
        $again = $this->read('conf2', InboxFixture::confirmationPages());
        self::assertSame($contract['id'], $again['assignment']['contract_id'], 'über die Vertragsnummer');
        self::assertSame([], array_filter($again['proposals'], fn($x) => $x['status'] !== 'exists'));
        self::assertSame(['kind' => 'file', 'key' => 'inbox.gist.action.fileContract'], $again['gist']['action']);
        self::assertTrue($again['gist']['known'], '„Alles steht schon im Vertrag“');
        self::assertArrayNotHasKey('known', $p['gist']);
        $filed = $this->inbox->update($again['entry']['id'], ['status' => 'filed']);
        self::assertNull($filed['gist']['action'], 'abgelegt: nichts mehr zu tun');
        self::assertSame([$again['entry']['id']], $this->inContractFile('strom', $contract['id']));
    }

    // ── Löschen ──────────────────────────────────────────────────────────

    public function testDeletingWithoutALinkNeedsNoConfirmation(): void
    {
        $e = $this->inbox->upload(InboxFixture::pdf('free'), 'frei.pdf');
        self::assertSame([], $this->inbox->links($e['id']));
        $this->inbox->delete($e['id']);
        self::assertNull($this->att->get($e['attachment_id']));
    }

    /** Der zweite gemeldete Fehler: Das PDF steht in der Akte und war nach dem Löschen weg. */
    public function testAnAssignedDocumentIsNeverDeletedWithoutAsking(): void
    {
        $p = $this->read('inv', InboxFixture::invoicePages());
        $id = $p['entry']['id'];
        $att = $p['entry']['attachment_id'];
        $this->inbox->update($id, ['status' => 'filed']);
        $links = $this->refused(fn() => $this->inbox->delete($id));
        self::assertSame(['contract', 'meter'], array_column($links, 'type'));
        self::assertSame([$this->contractId, 'Stadtwerke Musterstadt', '2024-01-01'], [$links[0]['id'], $links[0]['provider'], $links[0]['start']]);
        self::assertSame(['m_gas_default', false], [$links[1]['id'], $links[1]['keeps_file']]);
        self::assertFileExists($this->att->path($att), 'das PDF ist noch da');
        self::assertSame([$id], $this->inContractFile('gas', $this->contractId));

        $this->inbox->delete($id, true);
        self::assertSame([], $this->inContractFile('gas', $this->contractId));
        self::assertNull($this->att->get($att));
    }

    /** Rechnung und Ablesung aus dem Dokument stehen in der Liste; als Beleg an der Rechnung bleibt das PDF auch danach. */
    public function testAReceiptOnABillSurvivesTheConfirmedDeletion(): void
    {
        $this->readings->create('gas', ['meter_id' => 'm_gas_default', 'date' => '2024-12-31', 'counter' => 12345]);
        $p = $this->read('inv', InboxFixture::invoicePages());
        $ids = array_column(array_filter($p['proposals'], fn($x) => in_array($x['kind'], ['bill', 'reading'], true) && $x['status'] === 'new'), 'id');
        $this->inbox->apply($p['entry']['id'], array_values($ids));
        $links = array_column($this->refused(fn() => $this->inbox->delete($p['entry']['id'])), null, 'type');
        self::assertSame(['contract', 'meter', 'bill', 'reading'], array_keys($links));
        self::assertTrue($links['bill']['keeps_file']);
        self::assertSame(['2025-01-01', '2025-12-31'], [$links['bill']['period_from'], $links['bill']['period_to']]);
        self::assertSame('2025-12-31', $links['reading']['date']);
        $this->inbox->delete($p['entry']['id'], true);
        self::assertFileExists($this->att->path($p['entry']['attachment_id']));
        self::assertSame([$p['entry']['attachment_id']], $this->bills->list('gas', 'm_gas_default')[0]['attachment_ids']);
    }

    /** Ein Bezug auf etwas, das es nicht mehr gibt, hält niemanden auf. */
    public function testALinkToSomethingDeletedDoesNotCount(): void
    {
        $p = $this->read('inv', InboxFixture::invoicePages());
        $this->inbox->update($p['entry']['id'], ['assignment' => ['utility' => 'gas', 'meter_id' => null, 'contract_id' => $this->contractId], 'status' => 'filed']);
        $this->contracts->delete('gas', $this->contractId);
        self::assertSame([], $this->inbox->links($p['entry']['id']));
        self::assertFileExists($this->att->path($p['entry']['attachment_id']), 'der Vertrag geht, das Dokument bleibt');
        self::assertSame(0, AttachmentService::sweep($this->store, time() + 2 * 86400), 'auch nach dem Aufräumen');
        self::assertFileExists($this->att->path($p['entry']['attachment_id']));
    }

    // ── Aufräumen nach 24 Stunden und Löschen eines Belegs ──────────────

    /** Ein PDF an zwei Stellen: Geht die Rechnung, hält es die andere Stelle fest, welche es auch ist. */
    public function testTheCleanupKeepsAFileThatAnyRecordStillNames(): void
    {
        $now = time() + 2 * 86400;
        foreach (['tenancy_statements.json' => ['attachment_ids', true], 'gas/readings.json' => ['attachment_id', false],
                  'gas/periods.json' => ['attachment_id', false], ActivityService::FILE => ['attachment_id', false],
                  'gas/contracts.json' => ['attachment_ids', true], 'gas/bills.json' => ['attachment_ids', true]] as $file => [$field, $list]) {
            $a = $this->att->store(InboxFixture::pdf($file), 'other', 'beleg.pdf');
            $before = $this->store->read($file, []);
            $this->store->write($file, [...$before, ['id' => 'x_' . md5($file), $field => $list ? [$a['id']] : $a['id']]]);
            self::assertSame(0, AttachmentService::sweep($this->store, $now), "$file nennt den Beleg noch");
            $this->store->write($file, $before);
            self::assertSame(1, AttachmentService::sweep($this->store, $now), "$file nennt ihn nicht mehr");
        }
    }

    /** `DELETE /api/attachments/{id}` nimmt ein PDF, das an mehreren Stellen hängt, nicht still überall weg. */
    public function testDeletingAReceiptAsksWhenItHangsInMoreThanOnePlace(): void
    {
        $a = $this->att->store(InboxFixture::pdf('two'), 'other', 'beleg.pdf');
        $b = $this->bills->create('gas', ['meter_id' => 'm_gas_default', 'kind' => 'annual', 'period_from' => '2024-01-01', 'period_to' => '2024-12-31',
            'invoice' => ['amount_eur' => 1500.0], 'attachment_ids' => [$a['id']]]);
        $this->contracts->update('gas', $this->contractId, ['attachment_ids' => [$a['id']]]);
        $links = $this->refused(fn() => $this->att->delete($a['id']));
        self::assertSame(['contract', 'bill'], array_column($links, 'type'));
        self::assertFileExists($this->att->path($a['id']));
        $this->att->delete($a['id'], true);
        self::assertSame([], $this->contracts->get('gas', $this->contractId)['attachment_ids'] ?? []);
        self::assertSame([], $this->bills->get('gas', $b['id'])['attachment_ids'], 'kein Verweis ins Leere');

        // an genau einer Stelle wie bisher: der Verweis geht mit
        $one = $this->att->store("\xFF\xD8\xFF\xE0 foto", 'reading_photo', 'zaehler.jpg');
        $r = $this->readings->create('gas', ['meter_id' => 'm_gas_default', 'date' => '2025-06-30', 'counter' => 12900, 'attachment_id' => $one['id']]);
        $this->att->delete($one['id']);
        self::assertArrayNotHasKey('attachment_id', array_column($this->readings->list('gas', 'm_gas_default'), null, 'id')[$r['id']]);
    }
}
