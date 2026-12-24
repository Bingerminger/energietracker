<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BackupService;
use Energietracker\Services\BillService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 — Netto-Rechnung und „brutto“ des Modells ohne Belegstelle. Eine erfundene Gasrechnung mit Preistabelle
 * („Position Menge Preis netto USt % Betrag netto“, Satz 19 aus der Steuerspalte): Sagte das Modell ohne Beleg
 * „brutto“, gingen 10,00 ct/kWh und 10,50 € je Monat bis v3.14 unmarkiert als Bruttopreise in den Vertrag aus der
 * Rechnung (richtig: 11,90 ct und 12,495 €). Jetzt gilt der Widerspruch zum Kopf der Tabelle wie einer im Zitat: Die
 * Steuer ist nicht erkannt, der Preis bleibt markiert und geht nicht in den Vertrag. Ohne Angabe des Modells und mit
 * „netto“ bleibt alles wie bisher (Entscheidung L-T4 F4).
 */
#[CoversClass(Evidence::class)]
#[CoversClass(Proposals::class)]
final class InboxNetHeaderTest extends ServiceTestCase
{
    private const HEAD = 'Position        Menge        Preis netto        USt %        Betrag netto';
    private const WP = 'Arbeitspreis ab 01.01.2025        13.216 kWh        10,00 ct/kWh        19,00        1.321,60 €';
    private const BP = 'Grundpreis        12 Monate        10,50 €/Monat        19,00        126,00 €';

    /**
     * Vertrag aus der Rechnung (kein Vertrag am Zähler) und die Felder der Auslesung.
     *
     * @return array{0: array, 1: array}
     */
    private function read(?string $wpBasis, ?string $bpBasis, string $head, string $tag, string $wp = self::WP, string $bp = self::BP): array
    {
        $all = $this->store->read('gas/meters.json', []);
        $all[0]['devices'][0]['serial'] = InboxFixture::METER;
        $all[0]['devices'][0]['installed_on'] = '2020-01-01';
        $this->store->write('gas/meters.json', $all);
        $pages = InboxFixture::invoicePages();
        $pages[1] = str_replace("Arbeitspreis ab 01.01.2025: 11,90 ct/kWh\nGrundpreis: 12,50 € pro Monat", implode("\n", [$head, $wp, $bp]), $pages[1]);
        $wq = (string)preg_replace('/\s+/', ' ', $wp);
        $bq = (string)preg_replace('/\s+/', ' ', $bp);
        $a = InboxFixture::invoiceAnswer();
        $a['working_prices'] = ['value' => [['from' => '01.01.2025', 'ct' => '10,00', 'basis' => $wpBasis, 'quote' => $wq, 'page' => 2]]];
        $a['base_price'] = ['value' => '10,50', 'quote' => $bq, 'page' => 2];
        $a['base_price_basis'] = ['value' => $bpBasis, 'quote' => null, 'page' => null];
        $a['base_price_period'] = ['value' => 'month', 'quote' => $bq, 'page' => 2];
        $att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $proposals = new Proposals($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings);
        $proposals->setToday('2026-03-01');
        $s = new InboxService($this->store, $this->i18n, $att,
            new ProviderRegistry($this->settings, InboxFixture::provider('local', ['Jahresabrechnung' => 'invoice'], ['invoice' => $a])), $proposals,
            new Applier($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n));
        $s->attachActivity(new ActivityService($this->store, $this->settings, $this->i18n));
        $e = $s->upload(InboxFixture::pdf($tag), "$tag.pdf");
        $s->extract($e['id'], $pages);
        $this->last = [$s, (string)$e['id']];
        return self::contractOf($s->preview($e['id']));
    }

    /** Dienst und Kennung des zuletzt gelesenen Dokuments (für Korrekturen danach). @var array{0: InboxService, 1: string}|null */
    private ?array $last = null;

    /** @return array{0: array, 1: array} Vertrag aus der Rechnung und Felder der Auslesung */
    private static function contractOf(array $pv): array
    {
        $c = array_values(array_filter($pv['proposals'], fn($p) => $p['kind'] === 'contract_create'))[0];
        return [$c, $pv['entry']['extraction']['fields']];
    }

    /** @return array{0: mixed, 1: mixed, 2: list<string>} Arbeitspreis, Grundpreis im Vertrag, zurückgehaltene Felder */
    private static function prices(array $c): array
    {
        return [$c['data']['working_prices'][0]['ct_per_kwh'] ?? null, $c['data']['base_prices'][0]['eur_per_month'] ?? null,
            array_column(array_filter($c['open'], fn($o) => $o['reason'] === 'unsure'), 'field')];
    }

    public function testANetInvoiceIsNotTakenAsGrossWhenTheModelSaysGross(): void
    {
        [$c, $f] = $this->read('gross', 'gross', self::HEAD, 'g');
        self::assertSame('net', $f['working_prices']['items'][0]['basis_read'] ?? null, 'Kopf „Preis netto“ gelesen');
        self::assertSame('net', $f['base_price']['basis_read'] ?? null);
        self::assertSame([null, null, ['working_prices', 'base_price']], self::prices($c), 'nicht als brutto übernommen, sondern zurückgehalten');
        self::assertSame(['check', 'check'], [$f['working_prices']['items'][0]['status'], $f['base_price']['status']], 'die Marke bleibt');
        self::assertNotContains('net_price', $f['working_prices']['items'][0]['reasons'], 'nichts umgerechnet');
        // `basis_read` reist mit dem Topf `inbox` durch Sicherung und Wiederherstellung (ganzer Topf, keine Feldliste)
        [$s, $id] = $this->last;
        $backup = new BackupService($this->store, $this->i18n);
        $dump = json_decode((string)json_encode($backup->export(false)), true);
        $this->store->write('inbox.json', []);
        $backup->import($dump, false, true);
        $raw = array_values(array_filter($s->rawEntries(), fn($e) => $e['id'] === $id))[0];
        self::assertSame(['net', 'net'], [$raw['extraction']['fields']['working_prices']['items'][0]['basis_read'] ?? null,
            $raw['extraction']['fields']['base_price']['basis_read'] ?? null]);
        [$c] = self::contractOf($s->preview($id));
        self::assertSame([null, null, ['working_prices', 'base_price']], self::prices($c), 'nach der Wiederherstellung wie vorher');
    }

    public function testWorkingAndStandingChargeAreJudgedEachOnItsOwn(): void
    {
        // Arbeitspreis netto laut Modell (wie der Kopf): umgerechnet; Grundpreis „brutto“ laut Modell: zurückgehalten
        [$c] = $this->read('net', 'gross', self::HEAD, 'wb');
        self::assertSame([11.9, null, ['base_price']], self::prices($c));
        [$c] = $this->read('gross', 'net', self::HEAD, 'bw');
        self::assertSame([null, 12.495, ['working_prices']], self::prices($c));
    }

    public function testNetFromTheModelAndNoStatementStayAsBefore(): void
    {
        [$c, $f] = $this->read('net', 'net', self::HEAD, 'n');
        self::assertSame([11.9, 12.495, []], self::prices($c), '10,00 + 19 % = 11,90; 10,50 + 19 % = 12,495');
        self::assertContains('net_price', $f['working_prices']['items'][0]['reasons']);
        // ohne Angabe des Modells rechnet der Kopf allein nicht um: zurückgehalten wie bisher
        [$c] = $this->read(null, null, self::HEAD, 'o');
        self::assertSame([null, null, ['working_prices', 'base_price']], self::prices($c));
    }

    public function testAHeadWithoutNetOrGrossChangesNothing(): void
    {
        // Gegenvariante: der Kopf nennt weder netto noch brutto — die Angabe des Modells gilt wie bisher
        [$c, $f] = $this->read('gross', 'gross', 'Position        Menge        Preis        USt %        Betrag', 'h');
        self::assertArrayNotHasKey('basis_read', $f['working_prices']['items'][0]);
        self::assertSame([10.0, 10.5, []], self::prices($c), 'brutto laut Modell, nichts widerspricht');
        // ein Kopf mit netto und brutto entscheidet nichts
        [$c] = $this->read('gross', 'gross', 'Position        Menge        Preis netto        Preis brutto        USt %', 'nb');
        self::assertSame([10.0, 10.5, []], self::prices($c));
    }

    public function testAGrossHeadAgainstNetFromTheModelIsHeldBackToo(): void
    {
        [$c, $f] = $this->read('net', 'net', 'Position        Menge        Preis brutto        USt %        Betrag brutto', 'gb');
        self::assertSame('gross', $f['working_prices']['items'][0]['basis_read'] ?? null);
        self::assertSame([null, null, ['working_prices', 'base_price']], self::prices($c));
        // korrigiert der Nutzer den Eintrag auf „netto“, gilt seine Angabe vor dem Kopf
        [$s, $id] = $this->last;
        $s->update($id, ['item_edits' => ['working_prices' => ['0' => ['action' => 'correct', 'value' => ['basis' => 'net']]]]]);
        [$c] = self::contractOf($s->preview($id));
        self::assertSame([11.9, null, ['base_price']], self::prices($c));
    }

    public function testWhatTheQuoteSaysComesBeforeTheHead(): void
    {
        // die Zeile selbst sagt „netto“ (wie das Modell), der Kopf „brutto“: das Zitat entscheidet, umgerechnet wie bisher
        $wp = 'Arbeitspreis ab 01.01.2025        13.216 kWh        10,00 ct/kWh netto        19,00        1.321,60 €';
        $bp = 'Grundpreis        12 Monate        10,50 €/Monat netto        19,00        126,00 €';
        [$c, $f] = $this->read('net', 'net', 'Position        Menge        Preis brutto        USt %        Betrag brutto', 'qh', $wp, $bp);
        self::assertSame('gross', $f['working_prices']['items'][0]['basis_read'] ?? null);
        self::assertSame([11.9, 12.495, []], self::prices($c));
    }

    public function testOnlyTheHeadOfItsOwnTableCounts(): void
    {
        // zwischen Kopf und Zeile eine Überschrift ohne Ziffer: Sie ist der nächste Kopf und nennt nichts
        [$c, $f] = $this->read('gross', 'gross', self::HEAD . "\nErdgas Musterstadt Basis", 'own');
        self::assertArrayNotHasKey('basis_read', $f['working_prices']['items'][0]);
        self::assertSame([10.0, 10.5, []], self::prices($c));
    }

    public function testTheDocsNameTheFieldAndTheDistanceAsTheCodeDoes(): void
    {
        $lines = (new \ReflectionClassConstant(Evidence::class, 'HEADER_LINES'))->getValue();
        $root = dirname(__DIR__, 3);
        foreach (['docs/referenz/api.md' => "höchstens $lines Zeilen", 'docs/en/referenz/api.md' => "at most $lines lines"] as $f => $k) {
            $doc = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$f"));
            self::assertStringContainsString('`basis_read: net|gross`', $doc, $f);
            self::assertStringContainsString($k, $doc, "$f: Abstand wie im Code");
        }
    }
}
