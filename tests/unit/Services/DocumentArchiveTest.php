<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Http\NotFoundException;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BackupService;
use Energietracker\Services\DocumentArchive;
use Energietracker\Services\DocumentLinks;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\InboxFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#124) — alle Dokumente an einer Stelle: jedes einmal, mit lesbarem Namen und allen Stellen; an weitere hängen,
 * lösen, umbenennen; nichts verschwindet von selbst; Sicherung und Einspielen bringen alles zurück.
 */
#[CoversClass(DocumentArchive::class)]
#[CoversClass(DocumentLinks::class)]
#[CoversClass(AttachmentService::class)]
#[RunClassInSeparateProcess]
final class DocumentArchiveTest extends TestCase
{
    private string $dir;
    private App $app;
    /** @var array<string,string|false> */
    private array $env = [];
    private string $meter;
    private string $contract;

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE=off');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-dms-archiv-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
        $level = ob_get_level();
        try {
            $this->app = new App($this->dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        $this->app->i18n->setLocale('de');
        $this->meter = (string)$this->app->meters->create('gas', ['name' => 'Gas Keller', 'installed_on' => '2023-01-01', 'initial_counter' => 0, 'serial' => InboxFixture::METER])['id'];
        $this->contract = (string)$this->app->contracts->create('gas', ['meter_id' => $this->meter, 'provider' => 'Stadtwerke Musterstadt', 'start' => '2024-01-01', 'end' => '2025-12-31',
            'contract_number' => 'VK-778899', 'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 11.0]]])['id'];
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(App::class, 'writeLock'))->getValue($this->app)->release();
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** Ausgelesene Jahresabrechnung im Posteingang. @return array<string,mixed> Eintrag */
    private function invoice(string $tag = 'inv', string $name = 'Scan_2026-02-11_08-15_0000471199.pdf'): array
    {
        $e = $this->app->inbox->upload(InboxFixture::pdf($tag), $name);
        return $this->app->inbox->extractFromClient($e['id'], 'invoice', InboxFixture::invoicePages(), InboxFixture::invoiceAnswer(), 'test');
    }

    private function bill(array $attachments, string $from = '2024-01-01', string $to = '2024-12-31'): string
    {
        return (string)$this->app->bills->create('gas', ['meter_id' => $this->meter, 'kind' => 'annual', 'period_from' => $from, 'period_to' => $to,
            'invoice' => ['amount_eur' => 1500.0], 'attachment_ids' => $attachments])['id'];
    }

    // ── Namen ────────────────────────────────────────────────────────────

    public function testEveryDocumentHasAReadableNameInTheLanguageOfTheApp(): void
    {
        $e = $this->invoice();
        $raw = $this->app->inbox->upload(InboxFixture::pdf('raw'), 'IMG_99887766554433221100.pdf');
        $today = $this->app->i18n->date(date('Y-m-d'));
        $d = $this->app->documents->get($e['attachment_id']);
        self::assertSame('Rechnung · Stadtwerke Musterstadt GmbH · 31.12.2025', $d['title']);
        self::assertSame('Scan_2026-02-11_08-15_0000471199.pdf', $d['file_name'], 'der Dateiname bleibt in den Einzelheiten');
        self::assertSame("Dokument · $today", $this->app->documents->get($raw['attachment_id'])['title'], 'ohne Auslese: Art und Eingang, nie der Dateiname');
        // zugeordnet, aber nicht ausgelesen: auch dann überall derselbe Name
        $this->app->inbox->update($raw['id'], ['type' => 'dunning', 'assignment' => ['utility' => 'gas', 'meter_id' => $this->meter, 'contract_id' => $this->contract]]);
        self::assertSame("Mahnung · $today", $this->app->documents->get($raw['attachment_id'])['title']);
        self::assertSame("Mahnung · $today", $this->app->inbox->preview($raw['id'])['entry']['title']);
        // dieselben Namen in Liste, Vorschau und Akte
        self::assertSame([$d['title']], array_column(array_filter($this->app->inbox->list(), fn($x) => $x['id'] === $e['id']), 'title'));
        self::assertSame($d['title'], $this->app->inbox->preview($e['id'])['entry']['title']);
        $this->app->inbox->update($e['id'], ['status' => 'filed']);
        self::assertContains($d['title'], array_column($this->app->dossier->forContract('gas', $this->contract), 'title'));
        $this->app->i18n->setLocale('en');
        self::assertStringStartsWith('Bill · Stadtwerke Musterstadt GmbH · ', $this->app->documents->get($e['attachment_id'])['title']);
    }

    public function testANameGivenByHandGoesFirstAndCanBeTakenBack(): void
    {
        $e = $this->invoice();
        self::assertSame('Abrechnung Keller', $this->app->documents->rename($e['attachment_id'], '  Abrechnung Keller ')['title']);
        self::assertSame('Abrechnung Keller', $this->app->inbox->preview($e['id'])['entry']['title']);
        $back = $this->app->documents->rename($e['attachment_id'], '');
        self::assertSame([null, 'Rechnung · Stadtwerke Musterstadt GmbH · 31.12.2025'], [$back['label'], $back['title']]);
        self::assertArrayNotHasKey('label', $this->app->attachments->get($e['attachment_id']), 'gespeichert wird nur ein Name von Hand');
        $this->expectException(LocalizedException::class);
        $this->app->documents->rename($e['attachment_id'], str_repeat('x', 121));
    }

    // ── Bestand ──────────────────────────────────────────────────────────

    /** Ein PDF an Vertrag, Zähler und Rechnung steht einmal da und nennt alle drei; jede Quelle kommt vor. */
    public function testADocumentAppearsOnceWithAllItsPlaces(): void
    {
        $e = $this->invoice();
        $this->app->inbox->update($e['id'], ['status' => 'filed']);
        $this->bill([$e['attachment_id']], '2025-01-01', '2025-12-31');
        $own = $this->app->attachments->store(InboxFixture::pdf('own'), 'bill_pdf', 'rechnung.pdf');
        $this->bill([$own['id']]);
        $photo = $this->app->attachments->store("\xFF\xD8\xFF\xE0 foto", 'reading_photo', 'zaehler.jpg');
        $this->app->readings->create('gas', ['meter_id' => $this->meter, 'date' => '2025-06-30', 'counter' => 129, 'attachment_id' => $photo['id']]);
        $docs = array_column($this->app->documents->list(), null, 'id');
        self::assertCount(3, $docs);
        $d = $docs[$e['attachment_id']];
        self::assertSame(['contract', 'meter', 'bill'], array_column($d['links'], 'type'));
        self::assertSame(['filed', ['gas'], '2025-12-31', null], [$d['status'], $d['utilities'], $d['date'], $d['unlinked_reason']]);
        self::assertSame(['invoice', 'Rechnung · 31.12.2024', null], [$docs[$own['id']]['type'], $docs[$own['id']]['title'], $docs[$own['id']]['status']]);
        self::assertSame([true, 'Foto · 30.06.2025', $this->meter], [$docs[$photo['id']]['photo'], $docs[$photo['id']]['title'], $docs[$photo['id']]['links'][0]['meter_id']]);
        self::assertSame(3, $this->app->documents->count());
        $targets = $this->app->documents->targets();
        self::assertSame([$this->contract], array_column(array_filter($targets, fn($t) => $t['type'] === 'contract'), 'id'), 'auch ein beendeter Vertrag');
    }

    // ── Stellen ──────────────────────────────────────────────────────────

    public function testADocumentCanBeLinkedInSeveralPlacesAndUnlinkedAgain(): void
    {
        $e = $this->app->inbox->upload(InboxFixture::pdf('brief'), 'brief.pdf');
        $id = $e['attachment_id'];
        $bill = $this->bill([]);
        $d = $this->app->documents->attach($id, 'bill', 'gas', $bill);
        $d = $this->app->documents->attach($id, 'contract', 'gas', $this->contract);
        try {
            $this->app->documents->attach($id, 'meter', 'gas', 'm_gibtsnicht');
            self::fail('ein Zähler, den es nicht gibt');
        } catch (NotFoundException) {
            self::assertNull($this->app->inbox->get($e['id'])['assignment'], 'nichts gespeichert');
        }
        $d = $this->app->documents->attach($id, 'meter', 'gas', $this->meter);
        self::assertSame(['contract', 'meter', 'bill'], array_column($d['links'], 'type'));
        $again = $this->app->documents->attach($id, 'contract', 'gas', $this->contract);
        self::assertSame([$id], $this->app->contracts->get('gas', $this->contract)['attachment_ids'], 'zweimal hängen ist einmal');
        self::assertSame($d['links'], $again['links']);

        $d = $this->app->documents->detach($id, 'bill', 'gas', $bill);
        $d = $this->app->documents->detach($id, 'contract', 'gas', $this->contract);
        self::assertSame(['meter'], array_column($d['links'], 'type'));
        self::assertFileExists($this->app->attachments->path($id), 'lösen löscht nichts');
        try {
            $this->app->documents->attach($id, 'meter', 'gas', $this->meter);
            self::fail('ein zweiter Zähler passt nicht in die Zuordnung');
        } catch (LocalizedException $x) {
            self::assertSame('errors.document.notLinkable', $x->key);
        }
        $this->expectException(NotFoundException::class);
        $this->app->documents->attach($id, 'contract', 'gas', 'c_gibtsnicht');
    }

    /**
     * v3.15.1 (#143) — Ein Schreiben für Gas und Strom: am Gasvertrag abgelegt, dann „Auch hier ablegen“ am Stromzähler. Beide
     * Stellen stehen da. Bis v3.15.0 verschwand der Vertrag, ohne dass die App es sagte.
     */
    public function testFilingAtAMeterOfAnotherUtilityKeepsTheContract(): void
    {
        $power = (string)$this->app->meters->create('strom', ['name' => 'Strom Keller', 'installed_on' => '2023-01-01', 'initial_counter' => 0])['id'];
        $e = $this->invoice();
        $id = $e['attachment_id'];
        $this->app->inbox->update($e['id'], ['assignment' => ['utility' => 'gas', 'meter_id' => null, 'contract_id' => $this->contract]]);
        $places = fn(array $d): array => array_map(fn($l) => $l['type'] . '/' . $l['utility'] . '/' . $l['id'], $d['links']);
        self::assertSame(["contract/gas/{$this->contract}"], $places($this->app->documents->get($id)), 'Vorbedingung: nur über die Zuordnung am Vertrag');

        $d = $this->app->documents->attach($id, 'meter', 'strom', $power);
        self::assertSame(["contract/gas/{$this->contract}", "meter/strom/$power"], $places($d));
        self::assertSame(['gas', 'strom'], $d['utilities']);
        self::assertSame([$id], $this->app->contracts->get('gas', $this->contract)['attachment_ids'], 'wie „Auch hier ablegen“ am Vertrag');
        self::assertContains($id, array_column($this->app->dossier->forContract('gas', $this->contract), 'attachment_id'), 'auch in der Akte des Vertrags');

        // jede Stelle für sich lösen
        self::assertSame(["contract/gas/{$this->contract}"], $places($this->app->documents->detach($id, 'meter', 'strom', $power)));
        $this->app->documents->attach($id, 'meter', 'strom', $power);
        self::assertSame(["meter/strom/$power"], $places($this->app->documents->detach($id, 'contract', 'gas', $this->contract)));
    }

    /** v3.15.1 (#143) — ist der zugeordnete Vertrag inzwischen gelöscht, geht das Ablegen am anderen Zähler trotzdem. */
    public function testFilingAtAnotherUtilityWorksAfterTheContractIsGone(): void
    {
        $power = (string)$this->app->meters->create('strom', ['name' => 'Strom Keller', 'installed_on' => '2023-01-01', 'initial_counter' => 0])['id'];
        $e = $this->invoice();
        $this->app->inbox->update($e['id'], ['assignment' => ['utility' => 'gas', 'meter_id' => null, 'contract_id' => $this->contract]]);
        $this->app->contracts->delete('gas', $this->contract);
        $d = $this->app->documents->attach($e['attachment_id'], 'meter', 'strom', $power);
        self::assertSame([['meter', 'strom', $power]], array_map(fn($l) => [$l['type'], $l['utility'], $l['id']], $d['links']));
    }

    /** Gelöst ist eine Wahl: Die Vorbelegung bringt den Vertrag beim nächsten Ablegen nicht wieder. */
    public function testAnUnlinkedContractStaysUnlinked(): void
    {
        $e = $this->invoice();
        $this->app->inbox->update($e['id'], ['status' => 'filed']);
        $d = $this->app->documents->detach($e['attachment_id'], 'contract', 'gas', $this->contract);
        self::assertSame(['meter'], array_column($d['links'], 'type'));
        $this->app->inbox->update($e['id'], ['status' => 'new']);
        $this->app->inbox->update($e['id'], ['status' => 'filed']);
        self::assertSame(['utility' => 'gas', 'meter_id' => $this->meter, 'contract_id' => null], $this->app->inbox->get($e['id'])['assignment']);
    }

    /** Was aus dem Dokument entstanden ist, lässt sich nicht lösen: Die Stelle bliebe stehen, die Meldung wäre falsch. */
    public function testAPlaceTakenOverFromTheDocumentCannotBeUnlinked(): void
    {
        $e = $this->invoice();
        $p = array_values(array_filter($this->app->inbox->preview($e['id'])['proposals'], fn($x) => $x['kind'] === 'bill'));
        $this->app->inbox->apply($e['id'], [$p[0]['id']]);
        $links = array_column($this->app->documents->get($e['attachment_id'])['links'], null, 'type');
        self::assertSame([true, true], [$links['bill']['taken_over'], $links['bill']['keeps_file']]);
        self::assertArrayNotHasKey('taken_over', $links['meter']);
        try {
            $this->app->documents->detach($e['attachment_id'], 'bill', 'gas', $links['bill']['id']);
            self::fail('gelöst, obwohl die Stelle bleibt');
        } catch (LocalizedException $x) {
            self::assertSame('errors.document.takenOver', $x->key);
        }
        self::assertSame([$e['attachment_id']], $this->app->bills->get('gas', $links['bill']['id'])['attachment_ids']);
    }

    // ── Nichts verschwindet von selbst ───────────────────────────────────

    public function testAPdfOfADeletedBillStaysWithItsReason(): void
    {
        $a = $this->app->attachments->store(InboxFixture::pdf('own'), 'bill_pdf', 'rechnung.pdf');
        $bill = $this->bill([$a['id']]);
        $never = $this->app->attachments->store(InboxFixture::pdf('never'), 'bill_pdf', 'abgebrochen.pdf');
        $this->app->bills->delete('gas', $bill);
        self::assertSame(1, AttachmentService::sweep($this->app->store, time() + 400 * 86400), 'nur der nie gespeicherte Upload geht');
        self::assertNull($this->app->attachments->get($never['id']));
        $d = $this->app->documents->get($a['id']);
        self::assertSame([[], 'bill'], [$d['links'], $d['unlinked_reason']]);
        self::assertFileExists($this->app->attachments->path($a['id']));
        // wieder angehängt: der Grund ist weg; nur gelöst: kein gelöschter Vertrag
        $d = $this->app->documents->attach($a['id'], 'contract', 'gas', $this->contract);
        self::assertNull($d['unlinked_reason']);
        self::assertSame([], array_intersect_key($this->app->attachments->get($a['id']), ['unlinked_at' => 1, 'unlinked_from' => 1, 'unlinked_id' => 1]));
        self::assertSame('detached', $this->app->documents->detach($a['id'], 'contract', 'gas', $this->contract)['unlinked_reason']);
    }

    /**
     * „Werte löschen“ und „Zähler samt Daten löschen“: Unterlagen bleiben, Fotos gelöschter Stände gehen mit den Werten.
     * v3.15.1 (#143) — zu den Unterlagen gehört auch das Foto einer Rechnung oder eines Vertrags; bis v3.15.0 war es nach
     * 24 Stunden weg, das PDF derselben Rechnung blieb.
     */
    public function testDeletingValuesKeepsDocumentsAlsoAsPhotosButNotPhotosOfReadings(): void
    {
        foreach (['values', 'meter'] as $way) {
            $store = fn(string $bytes, string $kind, string $name): string => (string)$this->app->attachments->store($bytes, $kind, $name)['id'];
            $meter = (string)$this->app->meters->create('gas', ['name' => "Gas $way", 'installed_on' => '2023-01-01', 'initial_counter' => 0])['id'];
            $pdf = $store(InboxFixture::pdf("own $way"), 'bill_pdf', 'rechnung.pdf');
            $billPhoto = $store("\xFF\xD8\xFF\xE0 rechnung $way", 'other', 'rechnung.jpg');
            $contractPhoto = $store("\xFF\xD8\xFF\xE0 vertrag $way", 'other', 'vertrag.jpg');
            $readingPhoto = $store("\xFF\xD8\xFF\xE0 stand $way", 'reading_photo', 'zaehler.jpg');
            $this->app->bills->create('gas', ['meter_id' => $meter, 'kind' => 'annual', 'period_from' => '2024-01-01', 'period_to' => '2024-12-31',
                'invoice' => ['amount_eur' => 600.0], 'attachment_ids' => [$pdf, $billPhoto]]);
            $this->app->contracts->create('gas', ['meter_id' => $meter, 'provider' => 'Musterenergie', 'start' => '2024-01-01',
                'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 11.0]], 'attachment_ids' => [$contractPhoto]]);
            $this->app->readings->create('gas', ['meter_id' => $meter, 'date' => '2025-06-30', 'counter' => 129, 'attachment_id' => $readingPhoto]);
            if ($way === 'values') $this->app->household->reset('keep_structure', $this->app->household->confirmWord());
            else $this->app->household->deleteMeter('gas', $meter);
            AttachmentService::sweep($this->app->store, time() + 2 * 86400);
            $docs = array_column($this->app->documents->list(), null, 'id');
            self::assertArrayNotHasKey($readingPhoto, $docs, "$way: das Foto des Stands geht mit dem Stand");
            foreach ([$pdf, $billPhoto, $contractPhoto] as $id) self::assertFileExists($this->app->attachments->path($id), $way);
            self::assertSame(['bill', 'bill', $way === 'meter' ? 'contract' : null],
                [$docs[$pdf]['unlinked_reason'], $docs[$billPhoto]['unlinked_reason'], $docs[$contractPhoto]['unlinked_reason']], "$way: mit dem Grund unter „Ohne Bezug“");
        }
    }

    // ── Haus aus Dokumenten ──────────────────────────────────────────────

    /** Danach ist jedes Dokument zugeordnet oder ohne Bezug mit Grund; ein Doppel hängt am Vertrag des Originals. */
    public function testAfterSettingUpFromDocumentsEveryDocumentHasAPlaceOrAReason(): void
    {
        $a = $this->invoice('a', 'a.pdf');
        $b = $this->invoice('b', 'b.pdf');
        $c = $this->app->inbox->upload(InboxFixture::pdf('c'), 'c.pdf');
        $this->app->inbox->extractFromClient($c['id'], 'contract_confirmation', ['Musterenergie Nord AG: Vielen Dank für Ihre Bestellung.'],
            ['supplier' => ['value' => 'Musterenergie Nord AG', 'quote' => 'Musterenergie Nord AG', 'page' => 1]], 'test');
        // ohne Lieferbeginn: nichts zu übernehmen, aber es gibt nur einen Gaszähler
        $d = $this->app->inbox->upload(InboxFixture::pdf('d'), 'd.pdf');
        $this->app->inbox->extractFromClient($d['id'], 'contract_confirmation', ['Nordgas Muster GmbH bestätigt Ihren Auftrag für Erdgas.'],
            ['supplier' => ['value' => 'Nordgas Muster GmbH', 'quote' => 'Nordgas Muster GmbH', 'page' => 1], 'utility' => ['value' => 'gas', 'quote' => 'Erdgas', 'page' => 1]], 'test');
        $draft = $this->app->inboxDraft->draft();
        self::assertSame(['used', 'duplicate', 'no_utility', 'no_start'], array_map(fn($id) => array_column($draft['documents'], 'state', 'id')[$id], [$a['id'], $b['id'], $c['id'], $d['id']]));
        $res = $this->app->inboxDraft->apply(array_column(array_filter($draft['items'], fn($i) => !empty($i['checked'])), 'id'));
        self::assertSame([], $res['failed']);
        $docs = array_column($this->app->documents->list(), null, 'inbox_id');
        self::assertSame([$this->contract], array_values(array_unique(array_column(array_filter([...$docs[$a['id']]['links'], ...$docs[$b['id']]['links']], fn($l) => $l['type'] === 'contract'), 'id'))));
        self::assertNotSame([], $docs[$b['id']]['links'], 'das Doppel hängt am Original');
        self::assertSame([[], 'no_utility', 'open'], [$docs[$c['id']]['links'], $docs[$c['id']]['unlinked_reason'], $docs[$c['id']]['status']]);
        self::assertSame(['meter'], array_column($docs[$d['id']]['links'], 'type'), 'am einzigen Gaszähler, wie die Vorschau es zeigt');
        self::assertSame('open', $docs[$d['id']]['status'], 'ansehen kann es nur eine Person');
        self::assertSame([3, 1], [$res['documents']['linked'], $res['documents']['unlinked']], 'die Schlussseite nennt die Zahlen');
    }

    // ── Sicherung ────────────────────────────────────────────────────────

    /** Rundreise über alle Arten von Dokumenten und Verknüpfungen: Export, automatische Sicherung, leeres Haus. */
    public function testEveryKindOfDocumentComesBackFromABackup(): void
    {
        $e = $this->invoice();
        $this->app->inbox->update($e['id'], ['status' => 'filed']);
        $this->app->documents->rename($e['attachment_id'], 'Meine Abrechnung');
        $bill = $this->bill([$e['attachment_id']], '2025-01-01', '2025-12-31');
        $own = $this->app->attachments->store(InboxFixture::pdf('own'), 'bill_pdf', 'rechnung.pdf');
        $this->bill([$own['id']]);
        $receipt = $this->app->attachments->store(InboxFixture::pdf('receipt'), 'other', 'beleg.pdf');
        $this->app->contracts->update('gas', $this->contract, ['attachment_ids' => [$receipt['id'], $e['attachment_id']]]);
        $photo = $this->app->attachments->store("\xFF\xD8\xFF\xE0 foto", 'reading_photo', 'zaehler.jpg');
        $this->app->readings->create('gas', ['meter_id' => $this->meter, 'date' => '2025-06-30', 'counter' => 129, 'attachment_id' => $photo['id']]);
        $tenancy = $this->app->tenancies->create(['start' => '2024-01-01', 'billing_anchor' => '01-01', 'label' => 'Wohnung']);
        $nka = $this->app->attachments->store(InboxFixture::pdf('nka'), 'statement_pdf', 'nka.pdf');
        $this->app->tenancies->createStatement((string)$tenancy['id'], ['period_from' => '2024-01-01', 'period_to' => '2024-12-31', 'attachment_ids' => [$nka['id']]]);
        $done = $this->app->attachments->store(InboxFixture::pdf('done'), 'other', 'erledigt.pdf');
        $this->app->activity->record(['action' => 'done', 'subject' => ['kind' => 'reminder', 'uid' => 'x', 'occurrence' => 'x@1'], 'title' => 'Erledigt', 'attachment_id' => $done['id']]);
        $loose = $this->app->attachments->store(InboxFixture::pdf('loose'), 'bill_pdf', 'lose.pdf');
        $this->app->bills->delete('gas', $this->bill([$loose['id']], '2023-01-01', '2023-12-31'));
        $open = $this->app->inbox->upload(InboxFixture::pdf('open'), 'offen.pdf');

        $want = $this->app->documents->list();
        self::assertCount(8, $want);
        $kinds = array_unique(array_merge(...array_map(fn($d) => array_column($d['links'], 'type'), $want)));
        sort($kinds);
        self::assertSame(['activity', 'bill', 'contract', 'meter', 'reading', 'tenancy_statement'], $kinds, 'jede Art von Stelle kommt vor');
        $bytes = fn(): array => array_map('sha1_file', array_combine(array_column($want, 'id'), array_map(fn($d) => $this->app->attachments->path($d['id']), $want)));
        $files = $bytes();

        $export = json_decode((string)json_encode($this->app->backups->export()), true);
        $snapshot = $this->app->household->reset('empty', $this->app->household->confirmWord())['snapshot'];
        foreach (['Export' => fn() => $this->app->backups->import($export, false, true), 'automatische Sicherung' => fn() => $this->app->backups->restoreSnapshot($snapshot)] as $way => $restore) {
            AttachmentService::sweep($this->app->store, time() + 2 * 86400);
            $restore();
            self::assertSame($want, $this->app->documents->list(), "$way: Dokumente, Namen und Stellen");
            self::assertSame($files, $bytes(), "$way: Dateien");
            $this->app->household->reset('empty', $this->app->household->confirmWord());
        }
        self::assertNotSame('', $open['id'] . $bill);
    }
}
