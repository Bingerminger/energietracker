<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AttachmentService;
use Energietracker\Services\BillService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\InboxSchema;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (E41) — Der Posteingang erkennt in einer Wasserrechnung die Teilmengen je Sparte (Feld `quantity_parts` mit
 * `section`, `m3`, `eur_per_m3`) und schlägt sie mit der Rechnung vor. Erfundene Rechnung InboxFixture::invoiceWaterParts…:
 * die Sparte nur in der Überschrift, netto, der Satz nur in der Steuerspalte und je Sparte verschieden (7 %, 19 %), zwei
 * Umsatzsteuerzeilen. Der Vertrag rechnet dieselben Bruttopreise (Trinkwasser 200/220 ct je m³, Schmutzwasser 300/330 ct
 * je m³, Grundpreis Trinkwasser 5 €/Monat, Niederschlagswasser 100 m² × 0,60 €).
 */
#[CoversClass(Proposals::class)]
#[CoversClass(InboxSchema::class)]
#[CoversClass(Evidence::class)]
final class InboxWaterQuantityPartsTest extends ServiceTestCase
{
    private InboxService $inbox;
    private BillService $bills;
    private string $meterId;

    protected function setUp(): void
    {
        parent::setUp();
        $att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $proposals = new Proposals($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings);
        $this->inbox = new InboxService($this->store, $this->i18n, $att, new ProviderRegistry($this->settings, InboxFixture::provider()),
            $proposals, new Applier($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings, $this->i18n));
        $this->meterId = $this->setMeterDevices('wasser', [['id' => 'd_w', 'serial' => InboxFixture::METER, 'installed_on' => '2024-12-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('wasser', $this->meterId, [
            ['date' => '2025-01-01', 'counter' => 1000.0, 'device_id' => 'd_w'],
            ['date' => '2026-01-01', 'counter' => 1100.0, 'device_id' => 'd_w'],
        ]);
        $this->contracts->create('wasser', ['meter_id' => $this->meterId, 'provider' => 'Wasserversorgung Musterstadt GmbH', 'start' => '2025-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 200.0], ['from' => '2025-07-01', 'ct_per_m3' => 220.0]],
                              'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 5.0]]],
            'schmutzwasser' => ['basis' => 'trinkwasser', 'working_prices' => [['from' => '2025-01-01', 'ct_per_m3' => 300.0], ['from' => '2025-07-01', 'ct_per_m3' => 330.0]]],
            'niederschlagswasser' => ['rates' => [['from' => '2025-01-01', 'eur_per_m2_year' => 0.6, 'versiegelte_flaeche_m2' => 100]]]]);
    }

    /** @param array<string,mixed> $answer */
    private function add(array $answer, string $tag = 'wasser'): string
    {
        $e = $this->inbox->upload(InboxFixture::pdf($tag), "$tag.pdf");
        $fields = Evidence::check('invoice', $answer, InboxFixture::invoiceWaterPartsPages());
        $all = $this->store->read('inbox.json', []);
        foreach ($all as $i => $x) {
            if ($x['id'] !== $e['id']) continue;
            $all[$i]['type'] = 'invoice';
            $all[$i]['status'] = 'read';
            $all[$i]['pages'] = 1;
            $all[$i]['extraction'] = ['provider' => 'local', 'model' => 'fake-1', 'schema_version' => InboxSchema::VERSION, 'type' => 'invoice',
                'fields' => $fields, 'flags' => Evidence::flagCount($fields), 'seconds' => ['classify' => 1, 'extract' => 2], 'extracted_at' => date('c')];
        }
        $this->store->write('inbox.json', $all);
        return (string)$e['id'];
    }

    /** @return array<string,mixed> */
    private static function bill(array $pv): array
    {
        $b = array_values(array_filter($pv['proposals'], fn($p) => $p['kind'] === 'bill'));
        self::assertCount(1, $b);
        return $b[0];
    }

    private const PARTS = [
        ['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45.0, 'ct_per_m3' => 186.92, 'amount_eur' => 84.11, 'basis' => 'net', 'vat_pct' => 7.0],
        ['section' => 'trinkwasser', 'from' => '2025-07-01', 'to' => '2025-12-31', 'm3' => 55.0, 'ct_per_m3' => 205.61, 'amount_eur' => 113.09, 'basis' => 'net', 'vat_pct' => 7.0],
        ['section' => 'schmutzwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45.0, 'ct_per_m3' => 252.1, 'amount_eur' => 113.45, 'basis' => 'net', 'vat_pct' => 19.0],
        ['section' => 'schmutzwasser', 'from' => '2025-07-01', 'to' => '2025-12-31', 'm3' => 55.0, 'ct_per_m3' => 277.31, 'amount_eur' => 152.52, 'basis' => 'net', 'vat_pct' => 19.0],
    ];

    public function testTheSchemaAsksForSectionQuantityAndPriceOfWaterLines(): void
    {
        $items = InboxSchema::fields('invoice')['quantity_parts']['items'];
        self::assertSame(['trinkwasser', 'schmutzwasser'], $items['section']['options'], 'nicht Niederschlagswasser (nach Fläche)');
        self::assertTrue($items['section']['heading'], 'die Sparte steht oft nur in der Überschrift');
        self::assertSame('number', $items['m3']['kind']);
        self::assertSame('number', $items['eur_per_m3']['kind']);
        self::assertStringContainsString('Water bills', InboxSchema::fields('invoice')['quantity_parts']['desc']);
        self::assertSame(8, InboxSchema::VERSION, 'dieselbe Version im selben Release');
    }

    public function testEveryItemFieldHasALabelInEveryLanguage(): void
    {
        // Das Korrigieren eines Eintrags (views/inbox.js editItem) beschriftet jedes Unterfeld mit `inbox.sub.<feld>`; die
        // neuen Felder der Wasserrechnung (und die Menge in kWh) brauchen den Text in jeder Sprache
        $subs = [];
        foreach (InboxSchema::TYPES as $type) {
            foreach (InboxSchema::fields($type) as $f) foreach (array_keys((array)($f['items'] ?? [])) as $s) $subs[$s] = true;
        }
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $cat = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
            foreach (array_keys($subs) as $s) self::assertNotSame('', (string)($cat['inbox']['sub'][$s] ?? ''), "$lang: inbox.sub.$s");
        }
    }

    public function testTheLinesAreReadWithTheirSectionFromTheHeading(): void
    {
        $f = Evidence::check('invoice', InboxFixture::invoiceWaterPartsAnswer(), InboxFixture::invoiceWaterPartsPages())['quantity_parts'];
        self::assertSame('ok', $f['status'], json_encode($f['items']));
        self::assertCount(4, $f['items']);
        self::assertSame(['trinkwasser', 'trinkwasser', 'schmutzwasser', 'schmutzwasser'], array_map(fn($i) => $i['value']['section'], $f['items']));
        self::assertSame(['heading', 'heading', 'heading', 'heading'], array_column($f['items'], 'section_from'), 'die Zeilen nennen die Sparte nicht');
        self::assertSame([45.0, 1.8692, 84.11], [$f['items'][0]['value']['m3'], $f['items'][0]['value']['eur_per_m3'], $f['items'][0]['value']['amount']]);
    }

    public function testTheRateOfEachSectionComesFromItsTaxColumn(): void
    {
        // zwei Umsatzsteuerzeilen (7 % und 19 %): die Zeile allein sagt nichts, die Steuerspalte schon
        $fields = Evidence::check('invoice', InboxFixture::invoiceWaterPartsAnswer(), InboxFixture::invoiceWaterPartsPages());
        self::assertSame(['column', 'column', 'column', 'column'], array_map(fn($i) => $i['vat_read']['from'] ?? null, $fields['quantity_parts']['items']));
        [$parts, $open] = Proposals::quantityParts('wasser', $fields, '2025-01-01', '2025-12-31');
        self::assertSame([], $open);
        self::assertSame(self::PARTS, $parts, 'Preis in ct je m³ wie im Vertrag, Satz je Sparte');
        // ohne Spalte und ohne Satz im Zitat: nur die Basis, kein vermuteter Satz
        $a = InboxFixture::invoiceWaterPartsAnswer();
        foreach ($a['quantity_parts']['value'] as $i => $x) unset($a['quantity_parts']['value'][$i]['vat_pct']);
        $pages = [str_replace('USt %', 'Steuer', InboxFixture::invoiceWaterPartsPages()[0])];
        [$parts] = Proposals::quantityParts('wasser', Evidence::check('invoice', $a, $pages), '2025-01-01', '2025-12-31');
        self::assertSame(['net', 'net', 'net', 'net'], array_column((array)$parts, 'basis'));
        self::assertSame([], array_filter(array_column((array)$parts, 'vat_pct')));
    }

    public function testThePartsGoIntoTheBillProposalAndCarryTheCheck(): void
    {
        $id = $this->add(InboxFixture::invoiceWaterPartsAnswer());
        $b = self::bill($this->inbox->preview($id));
        self::assertSame(self::PARTS, $b['data']['quantity_parts']);
        self::assertContains('quantity_parts', $b['sources']);
        self::assertSame([], array_values(array_filter($b['open'], fn($o) => $o['field'] === 'quantity_parts')));
        $res = $this->inbox->apply($id, [$b['id']]);
        self::assertSame([], $res['failed'], json_encode($res['failed']));
        $saved = $this->bills->list('wasser', $this->meterId);
        self::assertCount(1, $saved);
        self::assertEquals(self::PARTS, $saved[0]['quantity_parts']);
        // „Rechnung prüfen“: brutto wie im Vertrag; von Hand 45 × 2,00 + 55 × 2,20 + 45 × 3,00 + 55 × 3,30 = 527,50 €,
        // Grundpreis 60,00 €, Niederschlagswasser 60,00 €, zusammen 647,50 € wie die Rechnung
        $c = $this->bills->compare('wasser', (string)$saved[0]['id']);
        self::assertSame([true, true, true, true], array_column($c['quantity_parts']['parts'], 'price_ok'));
        self::assertSame([true, true, true, true], array_column($c['quantity_parts']['parts'], 'amount_ok'));
        self::assertSame([527.5, 647.5, 'ok'], [$c['ours']['energy_cost'], $c['ours']['total'], $c['verdict']]);
    }

    public function testAKwhValueOnAWaterLineDoesNotHoldThePartsBack(): void
    {
        // die Unterfelder in kWh liest die Belegprüfung bei Wasser nicht (ein fremder Wert markierte sonst die Zeile)
        $a = InboxFixture::invoiceWaterPartsAnswer();
        $a['quantity_parts']['value'][1] += ['kwh' => '12.345', 'ct' => '9,99'];
        $f = Evidence::check('invoice', $a, InboxFixture::invoiceWaterPartsPages())['quantity_parts'];
        self::assertSame('ok', $f['items'][1]['status']);
        self::assertSame([null, null], [$f['items'][1]['value']['kwh'], $f['items'][1]['value']['ct']]);
        self::assertSame(self::PARTS, self::bill($this->inbox->preview($this->add($a)))['data']['quantity_parts']);
    }

    public function testOneLinePerSectionIsNoSplit(): void
    {
        $a = InboxFixture::invoiceWaterPartsAnswer();
        $a['quantity_parts']['value'] = [$a['quantity_parts']['value'][0], $a['quantity_parts']['value'][2]];
        $b = self::bill($this->inbox->preview($this->add($a)));
        self::assertArrayNotHasKey('quantity_parts', $b['data']);
        self::assertSame([], array_values(array_filter($b['open'], fn($o) => $o['field'] === 'quantity_parts')));
    }

    public function testAnUnsureLineKeepsAllPartsOut(): void
    {
        $a = InboxFixture::invoiceWaterPartsAnswer();
        $a['quantity_parts']['value'][3]['m3'] = '57,00';   // steht nicht im Zitat
        $b = self::bill($this->inbox->preview($this->add($a)));
        self::assertArrayNotHasKey('quantity_parts', $b['data']);
        self::assertContains(['field' => 'quantity_parts', 'reason' => 'unsure'], $b['open']);
    }

    /** @return iterable<string,array{0: array<string,mixed>}> */
    public static function unusableLines(): iterable
    {
        $ok = ['section' => 'trinkwasser', 'from' => '2025-07-01', 'to' => '2025-12-31', 'm3' => 55.0];
        yield 'ohne Sparte' => [['section' => null] + $ok];
        yield 'Niederschlagswasser' => [['section' => 'niederschlagswasser'] + $ok];
        yield 'Menge in kWh' => [['m3' => null, 'kwh' => 55.0] + $ok];
        yield 'außerhalb des Zeitraums' => [['to' => '2026-01-31'] + $ok];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusableLines')]
    public function testALineWithoutSectionOrCubicMetresIsUnsure(array $line): void
    {
        $items = [
            ['value' => ['section' => 'trinkwasser', 'from' => '2025-01-01', 'to' => '2025-06-30', 'm3' => 45.0], 'status' => 'ok', 'reasons' => []],
            ['value' => ['section' => 'trinkwasser', 'from' => '2025-07-01', 'to' => '2025-12-31', 'm3' => 55.0], 'status' => 'ok', 'reasons' => []],
            ['value' => $line, 'status' => 'ok', 'reasons' => []],
        ];
        self::assertSame([null, [['field' => 'quantity_parts', 'reason' => 'unsure']]],
            Proposals::quantityParts('wasser', ['quantity_parts' => ['items' => $items]], '2025-01-01', '2025-12-31'));
    }
}
