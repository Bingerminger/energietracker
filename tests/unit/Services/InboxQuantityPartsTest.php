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
 * v3.15.0 (E15) — Der Posteingang erkennt in einer Rechnung mehrere Zeilen „Arbeitspreis“ mit eigenem Zeitraum und
 * schlägt sie als Teilmengen der Rechnung vor (Feld `quantity_parts`, Auslese-Schema 8), mit Herkunft wie die übrigen
 * Felder. Erfundene Gasrechnung (InboxFixture::invoicePartsPages): 01.07.2025–30.06.2026, 4.800 kWh × 10,00 ct =
 * 480,00 € und 7.200 kWh × 12,00 ct = 864,00 €, Grundpreis 180,00 €, zusammen 1.524,00 €. Der Vertrag rechnet
 * dieselben Preise; die eigenen Ablesungen haben keinen Stand am Preiswechsel.
 */
#[CoversClass(Proposals::class)]
#[CoversClass(Applier::class)]
#[CoversClass(InboxSchema::class)]
#[CoversClass(Evidence::class)]
final class InboxQuantityPartsTest extends ServiceTestCase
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
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $this->meterId = $this->setMeterDevices('gas', [['id' => 'd_g', 'serial' => InboxFixture::METER, 'installed_on' => '2025-01-01',
            'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $this->setReadings('gas', $this->meterId, [
            ['date' => '2025-07-01', 'counter' => 5000.0, 'device_id' => 'd_g'],
            ['date' => '2026-07-01', 'counter' => 6200.0, 'device_id' => 'd_g'],
        ]);
        $this->contracts->create('gas', ['meter_id' => $this->meterId, 'provider' => 'Stadtwerke Musterstadt GmbH', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 10.0], ['from' => '2026-01-01', 'ct_per_kwh' => 12.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 15.0]]]);
    }

    /**
     * Die Rechnung in den Posteingang legen, wie nach dem Auslesen (echte Belegprüfung über die Textebene).
     *
     * @param array<string,mixed> $answer
     */
    private function add(array $answer, string $tag = 'teile'): string
    {
        $e = $this->inbox->upload(InboxFixture::pdf($tag), "$tag.pdf");
        $fields = Evidence::check('invoice', $answer, InboxFixture::invoicePartsPages());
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
        ['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 4800.0, 'ct_per_kwh' => 10.0, 'amount_eur' => 480.0],
        ['from' => '2026-01-01', 'to' => '2026-06-30', 'kwh' => 7200.0, 'ct_per_kwh' => 12.0, 'amount_eur' => 864.0],
    ];

    public function testTheSchemaAsksForThePartsWithoutMarkingThem(): void
    {
        self::assertSame(8, InboxSchema::VERSION, 'neues Feld: neue Version (der Zwischenspeicher der Version 7 trifft nicht mehr)');
        $def = InboxSchema::fields('invoice')['quantity_parts'];
        self::assertSame('list', $def['kind']);
        // v3.15.0 (E41) — vor Satz und Basis die Felder der Wasserrechnung (Sparte, m³, € je m³)
        self::assertSame(['from', 'to', 'kwh', 'ct', 'amount', 'section', 'm3', 'eur_per_m3', 'vat_pct', 'basis'], array_keys($def['items']));
        self::assertArrayNotHasKey('review', $def, 'die Zeilen prüft „Rechnung prüfen“, nicht die Pflichtprüfung');
        self::assertArrayNotHasKey('core', $def);
        self::assertArrayHasKey('quantity_parts', InboxSchema::forProvider('invoice')['fields']);
    }

    public function testTheLinesOfTheBillAreReadWithTheirQuote(): void
    {
        $f = Evidence::check('invoice', InboxFixture::invoicePartsAnswer(), InboxFixture::invoicePartsPages())['quantity_parts'];
        self::assertSame('ok', $f['status']);
        self::assertCount(2, $f['items']);
        self::assertSame(['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 4800.0, 'ct' => 10.0, 'amount' => 480.0,
            'section' => null, 'm3' => null, 'eur_per_m3' => null, 'vat_pct' => null, 'basis' => null], $f['items'][0]['value'], 'v3.15.0 (E41): die Felder der Wasserrechnung leer');
        self::assertSame([], $f['items'][1]['reasons']);
    }

    public function testThePartsGoIntoTheBillProposalWithTheirSource(): void
    {
        $id = $this->add(InboxFixture::invoicePartsAnswer());
        $b = self::bill($this->inbox->preview($id));
        self::assertSame(self::PARTS, $b['data']['quantity_parts']);
        self::assertContains('quantity_parts', $b['sources']);
        self::assertSame([], array_values(array_filter($b['open'], fn($o) => $o['field'] === 'quantity_parts')));
        self::assertTrue($b['checked']);
        $res = $this->inbox->apply($id, [$b['id']]);
        self::assertSame([], $res['failed'], json_encode($res['failed']));
        $saved = $this->bills->list('gas', $this->meterId);
        self::assertCount(1, $saved);
        self::assertEquals(self::PARTS, $saved[0]['quantity_parts']);
        // „Rechnung prüfen“ rechnet mit ihnen: wie von Hand 480,00 € + 864,00 € + 180,00 € = 1.524,00 €
        $c = $this->bills->compare('gas', (string)$saved[0]['id']);
        self::assertSame([1344.0, 1524.0, 'ok'], [$c['ours']['energy_cost'], $c['ours']['total'], $c['verdict']]);
    }

    public function testAnUnsureLineKeepsAllPartsOutAndSaysSo(): void
    {
        $a = InboxFixture::invoicePartsAnswer();
        $a['quantity_parts']['value'][1]['quote'] = 'Arbeitspreis 01.01.2026 – 30.06.2026 7.300 kWh';   // nicht im Dokument
        $b = self::bill($this->inbox->preview($this->add($a)));
        self::assertArrayNotHasKey('quantity_parts', $b['data'], 'eine fehlende Zeile deckte den Zeitraum nicht');
        self::assertNotContains('quantity_parts', $b['sources']);
        self::assertContains(['field' => 'quantity_parts', 'reason' => 'unsure'], $b['open']);
        self::assertTrue($b['checked'], 'die Rechnung selbst bleibt sicher');
    }

    public function testConfirmingTheUnsureLineBringsThePartsAlong(): void
    {
        // wie die Doku sagt: Bestätigt (item_edits) man die markierte Zeile, kommen die Teilmengen mit; korrigiert man
        // sie, mit dem neuen Wert
        $a = InboxFixture::invoicePartsAnswer();
        $a['quantity_parts']['value'][1]['quote'] = 'Arbeitspreis 01.01.2026 – 30.06.2026 7.300 kWh';   // nicht im Dokument
        $id = $this->add($a);
        self::assertArrayNotHasKey('quantity_parts', self::bill($this->inbox->preview($id))['data'], 'Vorbedingung');
        $this->inbox->update($id, ['item_edits' => ['quantity_parts' => ['1' => ['action' => 'confirm']]]]);
        $b = self::bill($this->inbox->preview($id));
        self::assertSame(self::PARTS, $b['data']['quantity_parts']);
        self::assertNotContains(['field' => 'quantity_parts', 'reason' => 'unsure'], $b['open']);
        $this->inbox->update($id, ['item_edits' => ['quantity_parts' => ['1' => ['action' => 'correct', 'value' => ['kwh' => '7.210']]]]]);
        self::assertEquals(7210.0, self::bill($this->inbox->preview($id))['data']['quantity_parts'][1]['kwh']);
    }

    public function testASingleLineIsNoSplit(): void
    {
        $a = InboxFixture::invoicePartsAnswer();
        array_pop($a['quantity_parts']['value']);
        $b = self::bill($this->inbox->preview($this->add($a)));
        self::assertArrayNotHasKey('quantity_parts', $b['data']);
        self::assertSame([], array_values(array_filter($b['open'], fn($o) => $o['field'] === 'quantity_parts')));
    }

    public function testABillWithoutPartsIsProposedAsBefore(): void
    {
        $a = InboxFixture::invoicePartsAnswer();
        unset($a['quantity_parts']);
        $b = self::bill($this->inbox->preview($this->add($a)));
        self::assertArrayNotHasKey('quantity_parts', $b['data']);
        self::assertSame(['period_from', 'period_to', 'consumption', 'total_amount', 'result_amount', 'result_kind', 'advances_total', 'advances_paid', 'kind'], $b['sources']);
    }

    public function testADifferentVersionOfACapturedBillBringsItsParts(): void
    {
        // erfasst von Hand ohne Teilmengen, mit anderem Betrag: Widerspruch; übernommen ersetzt er die Werte samt Teilmengen
        $old = $this->bills->create('gas', ['meter_id' => $this->meterId, 'period_from' => '2025-07-01', 'period_to' => '2026-06-30',
            'invoice' => ['energy_kwh' => 12000, 'amount_eur' => 1500.0]]);
        $id = $this->add(InboxFixture::invoicePartsAnswer());
        $b = self::bill($this->inbox->preview($id));
        self::assertSame('conflict', $b['status']);
        $res = $this->inbox->apply($id, [$b['id']]);
        self::assertSame([], $res['failed'], json_encode($res['failed']));
        $got = $this->bills->get('gas', (string)$old['id']);
        self::assertEquals(self::PARTS, $got['quantity_parts']);
        self::assertEquals(1524.0, $got['invoice']['amount_eur']);
    }

    public function testWaterLinesWithoutSectionAreNoParts(): void
    {
        // v3.15.0 (E41) — Wasser hat Teilmengen nur je Sparte (InboxWaterQuantityPartsTest); Zeilen in kWh ohne Sparte nicht
        self::assertSame([null, []], Proposals::quantityParts('wasser', ['quantity_parts' => ['items' => [
            ['value' => ['from' => '2025-07-01', 'to' => '2025-12-31', 'kwh' => 40], 'status' => 'ok', 'reasons' => []],
            ['value' => ['from' => '2026-01-01', 'to' => '2026-06-30', 'kwh' => 40], 'status' => 'ok', 'reasons' => []],
        ]]], '2025-07-01', '2026-06-30'));
    }

    public function testAWaterSubFieldOnAGasLineDoesNotHoldThePartsBack(): void
    {
        // v3.15.0 (E41) — die Unterfelder der Wasserrechnung liest die Belegprüfung bei Gas nicht: ein fremder Wert (etwa die
        // m³ einer anderen Zeile, die nicht im Zitat steht) markiert die Zeile nicht
        $a = InboxFixture::invoicePartsAnswer();
        $a['quantity_parts']['value'][0] += ['m3' => '999', 'section' => 'abwasser', 'eur_per_m3' => '1,99'];
        $f = Evidence::check('invoice', $a, InboxFixture::invoicePartsPages())['quantity_parts'];
        self::assertSame('ok', $f['items'][0]['status']);
        self::assertSame([null, null, null], [$f['items'][0]['value']['section'], $f['items'][0]['value']['m3'], $f['items'][0]['value']['eur_per_m3']]);
        self::assertSame(self::PARTS, self::bill($this->inbox->preview($this->add($a)))['data']['quantity_parts']);
    }

    public function testALineOutsideThePeriodIsUnsure(): void
    {
        $items = [
            ['value' => ['from' => '2025-06-01', 'to' => '2025-12-31', 'kwh' => 4800], 'status' => 'ok', 'reasons' => []],
            ['value' => ['from' => '2026-01-01', 'to' => '2026-06-30', 'kwh' => 7200], 'status' => 'ok', 'reasons' => []],
        ];
        self::assertSame([null, [['field' => 'quantity_parts', 'reason' => 'unsure']]],
            Proposals::quantityParts('gas', ['quantity_parts' => ['items' => $items]], '2025-07-01', '2026-06-30'),
            'das Speichern wiese sie ab (Zeitraum der Rechnung)');
    }

    public function testTheRateOfANetBillComesFromItsVatLine(): void
    {
        // netto gedruckt, der Satz steht nur in der Umsatzsteuerzeile (wie bei den Arbeitspreisen, Evidence::readRates)
        $l1 = 'Arbeitspreis netto 01.07.2025 – 31.12.2025 4.800 kWh 8,4034 ct/kWh 403,36 €';
        $l2 = 'Arbeitspreis netto 01.01.2026 – 30.06.2026 7.200 kWh 10,0840 ct/kWh 726,05 €';
        $pages = ["Jahresabrechnung Erdgas\nAbrechnungszeitraum: 01.07.2025 bis 30.06.2026\n$l1\n$l2\nUmsatzsteuer 19 % auf 1.309,41 €"];
        $item = fn(string $from, string $to, string $kwh, string $ct, string $amount, string $q) => ['from' => $from, 'to' => $to, 'kwh' => $kwh, 'ct' => $ct,
            'amount' => $amount, 'basis' => 'net', 'quote' => $q, 'page' => 1];
        $fields = Evidence::check('invoice', ['quantity_parts' => ['value' => [
            $item('01.07.2025', '31.12.2025', '4.800', '8,4034', '403,36', $l1), $item('01.01.2026', '30.06.2026', '7.200', '10,0840', '726,05', $l2),
        ], 'quote' => null, 'page' => null]], $pages);
        [$parts] = Proposals::quantityParts('gas', $fields, '2025-07-01', '2026-06-30');
        self::assertSame([['net', 19.0], ['net', 19.0]], array_map(fn($p) => [$p['basis'] ?? null, $p['vat_pct'] ?? null], (array)$parts));
    }

    public function testANetLineWithAReadRateCarriesBasisAndRate(): void
    {
        $item = fn(string $from, string $to, string $q) => ['value' => ['from' => $from, 'to' => $to, 'kwh' => 4800.0, 'ct' => 8.4034, 'amount' => 403.36,
            'basis' => 'net', 'vat_pct' => 19.0], 'quote' => $q, 'status' => 'ok', 'reasons' => []];
        [$parts] = Proposals::quantityParts('gas', ['quantity_parts' => ['items' => [
            $item('2025-07-01', '2025-12-31', 'Arbeitspreis 01.07.2025 – 31.12.2025 4.800 kWh 8,4034 ct/kWh netto zzgl. 19 % USt 403,36 €'),
            $item('2026-01-01', '2026-06-30', 'Arbeitspreis 01.01.2026 – 30.06.2026 4.800 kWh 8,4034 ct/kWh netto'),
        ]]], '2025-07-01', '2026-06-30');
        self::assertSame(['net', 19.0], [$parts[0]['basis'], $parts[0]['vat_pct']]);
        self::assertSame('net', $parts[1]['basis'], 'ohne gelesenen Satz nur die Basis');
        self::assertArrayNotHasKey('vat_pct', $parts[1]);
    }
}
