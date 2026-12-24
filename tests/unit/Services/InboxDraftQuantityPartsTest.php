<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BackupService;
use Energietracker\Services\BillService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\DraftApplier;
use Energietracker\Services\Inbox\HouseholdDraft;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxDraftService;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\DraftFixture;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (E43) — Der Entwurf „Haushalt aus Dokumenten“ übernimmt die Teilmengen der Rechnung: HouseholdDraft sammelt
 * sie nach derselben Regel wie der Vorschlag „Rechnung“ (Proposals::quantityParts, bei Wasser je Sparte), DraftApplier
 * gibt sie an BillService::create bzw. ::update. Zwei Fassungen mit verschiedenen Teilmengen sind eine Entscheidung, eine
 * erfasste Rechnung mit denselben Teilmengen ist vorhanden, eine ohne Teilmengen wird ergänzt.
 *
 * Erfundene Stromrechnung eines Mieters, 01.04.–31.12.2025, Preiswechsel zum 01.10.: 1.000 kWh × 31,20 ct = 312,00 € und
 * 800 kWh × 33,00 ct = 264,00 €.
 */
#[CoversClass(HouseholdDraft::class)]
#[CoversClass(DraftApplier::class)]
final class InboxDraftQuantityPartsTest extends ServiceTestCase
{
    private const TODAY = '2026-01-15';

    private InboxService $inbox;
    private InboxDraftService $draft;
    private BillService $bills;

    protected function setUp(): void
    {
        parent::setUp();
        $att = new AttachmentService($this->store, $this->settings, $this->i18n);
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $proposals = new Proposals($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings);
        $this->inbox = new InboxService($this->store, $this->i18n, $att, new ProviderRegistry($this->settings, InboxFixture::provider()),
            $proposals, new Applier($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings, $this->i18n));
        $this->draft = new InboxDraftService($this->inbox,
            new HouseholdDraft($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings, $this->i18n, $proposals),
            new DraftApplier($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings, $this->i18n));
        $this->draft->attach(new BackupService($this->store, $this->i18n), new ActivityService($this->store, $this->settings, $this->i18n));
    }

    private const PARTS = [
        ['from' => '2025-04-01', 'to' => '2025-09-30', 'kwh' => 1000.0, 'ct_per_kwh' => 31.2, 'amount_eur' => 312.0],
        ['from' => '2025-10-01', 'to' => '2025-12-31', 'kwh' => 800.0, 'ct_per_kwh' => 33.0, 'amount_eur' => 264.0],
    ];

    /** @param list<array<string,string>> $parts wie gedruckt */
    private function invoice(string $tag, array $parts, array $more = []): string
    {
        return DraftFixture::add($this->store, fn($b, $n) => $this->inbox->upload($b, $n), $tag, 'invoice', $more + [
            'utility' => 'strom', 'supplier' => 'Nordlicht Energie GmbH', 'kind' => 'annual',
            'period_from' => '01.04.2025', 'period_to' => '31.12.2025', 'consumption' => '1800',
            'reading_old' => '2000', 'reading_old_date' => '01.04.2025', 'reading_new' => '3800', 'reading_new_date' => '31.12.2025',
            'total_amount' => '640,00', 'advances_total' => '600,00', 'result_kind' => 'due', 'result_amount' => '40,00',
            'meter_number' => 'STR-1001', 'contract_number' => 'NL-4401', 'quantity_parts' => $parts,
        ]);
    }

    /** @return list<array<string,string>> */
    private static function printed(string $second = '33,00', string $amount = '264,00'): array
    {
        return [
            ['from' => '01.04.2025', 'to' => '30.09.2025', 'kwh' => '1000', 'ct' => '31,20', 'amount' => '312,00'],
            ['from' => '01.10.2025', 'to' => '31.12.2025', 'kwh' => '800', 'ct' => $second, 'amount' => $amount],
        ];
    }

    private function confirmation(): void
    {
        DraftFixture::add($this->store, fn($b, $n) => $this->inbox->upload($b, $n), 'c1', 'contract_confirmation', [
            'utility' => 'strom', 'supplier' => 'Nordlicht Energie GmbH', 'tariff_name' => 'Nordlicht Basis 12', 'supply_start' => '01.04.2025',
            'working_price' => '31,20', 'base_price' => '12,90', 'base_price_period' => 'month', 'contract_number' => 'NL-4401', 'meter_number' => 'STR-1001',
        ]);
    }

    /** @return array<string,mixed> der eine Eintrag „Rechnung“ */
    private static function billItem(array $d): array
    {
        $b = array_values(array_filter($d['items'], fn($i) => $i['kind'] === 'bill'));
        self::assertCount(1, $b);
        return $b[0];
    }

    private static function partsField(array $item): ?array
    {
        foreach ($item['fields'] as $f) if ($f['name'] === 'quantity_parts') return $f;
        return null;
    }

    private function applyChecked(array $d, array $confirm = [], array $choose = []): array
    {
        return $this->draft->apply(array_column(array_filter($d['items'], fn($i) => $i['checked']), 'id'), $confirm, $choose, null, self::TODAY);
    }

    public function testTheDraftTakesThePartsOverIntoTheBill(): void
    {
        $this->confirmation();
        $this->invoice('r1', self::printed());
        $d = $this->draft->draft(null, self::TODAY);
        $item = self::billItem($d);
        $f = self::partsField($item);
        self::assertNotNull($f, 'der Entwurf nennt die Teilmengen');
        self::assertSame(['parts', false, 'new'], [$f['kind'], $f['check'], $f['status']]);
        self::assertSame(self::PARTS, $f['value']);
        self::assertSame(['quantity_parts'], array_values(array_unique(array_column($f['sources'], 'field'))));
        self::assertTrue($item['checked'], 'sichere Teilmengen ändern nichts an der Vorbelegung');
        $res = $this->applyChecked($d);
        self::assertSame([], $res['failed'], json_encode($res['failed']));
        $saved = $this->bills->list('strom');
        self::assertCount(1, $saved);
        self::assertEquals(self::PARTS, $saved[0]['quantity_parts']);
        // „Rechnung prüfen“ rechnet mit ihnen
        self::assertContains('quantity_parts', $this->bills->compare('strom', (string)$saved[0]['id'])['reasons']);
    }

    public function testASecondDraftFindsThePartsInPlace(): void
    {
        $this->confirmation();
        $this->invoice('r1', self::printed());
        $this->applyChecked($this->draft->draft(null, self::TODAY));
        $all = $this->store->read('inbox.json', []);
        foreach ($all as $i => $e) $all[$i]['status'] = 'read';
        $this->store->write('inbox.json', $all);
        $item = self::billItem($this->draft->draft(null, self::TODAY));
        self::assertSame('exists', self::partsField($item)['status'], 'dieselben Teilmengen an der erfassten Rechnung: vorhanden (JSON liest 1000.0 als 1000)');
        self::assertSame(['exists', false], [$item['status'], $item['actionable']], 'nichts zu übernehmen');
    }

    public function testACapturedBillWithoutPartsGetsThemAddedOnlyWhenPicked(): void
    {
        $this->confirmation();
        $this->invoice('r1', self::printed());
        $this->applyChecked($this->draft->draft(null, self::TODAY));
        $id = (string)$this->bills->list('strom')[0]['id'];
        $this->bills->update('strom', $id, ['quantity_parts' => null]);
        $all = $this->store->read('inbox.json', []);
        foreach ($all as $i => $e) $all[$i]['status'] = 'read';
        $this->store->write('inbox.json', $all);
        $d = $this->draft->draft(null, self::TODAY);
        $item = self::billItem($d);
        self::assertSame(['update', 'new'], [$item['status'], self::partsField($item)['status']], 'ergänzen');
        self::assertFalse($item['checked'], 'was den Bestand berührt, ist eine Frage');
        $res = $this->draft->apply([$item['id']], [], [], null, self::TODAY);
        self::assertSame([], $res['failed'], json_encode($res['failed']));
        self::assertEquals(self::PARTS, $this->bills->get('strom', $id)['quantity_parts']);
    }

    public function testOtherPartsAtACapturedBillAreAConflict(): void
    {
        $this->confirmation();
        $this->invoice('r1', self::printed());
        $this->applyChecked($this->draft->draft(null, self::TODAY));
        $id = (string)$this->bills->list('strom')[0]['id'];
        $other = self::PARTS;
        $other[1]['ct_per_kwh'] = 34.0;
        $this->bills->update('strom', $id, ['quantity_parts' => $other]);
        $all = $this->store->read('inbox.json', []);
        foreach ($all as $i => $e) $all[$i]['status'] = 'read';
        $this->store->write('inbox.json', $all);
        $f = self::partsField(self::billItem($this->draft->draft(null, self::TODAY)));
        self::assertSame(['conflict', true], [$f['status'], $f['check']]);
        self::assertEquals($other, $f['existing']);
    }

    public function testTwoVersionsWithOtherPartsAreADecision(): void
    {
        // zwei Fassungen desselben Zeitraums ohne Kennzeichen einer Korrektur: die zweite Teilmenge zu 33,50 ct, Betrag
        // 644,00 € (mit gleichem Betrag wären es inhaltsgleiche Dokumente, InboxService::olderDuplicateOf)
        $this->confirmation();
        $this->invoice('r1', self::printed());
        $this->invoice('r2', self::printed('33,50', '268,00'), ['total_amount' => '644,00', 'result_amount' => '44,00']);
        $d = $this->draft->draft(null, self::TODAY);
        $f = self::partsField(self::billItem($d));
        self::assertTrue($f['check']);
        self::assertContains('differs', $f['reasons']);
        self::assertCount(2, $f['options'], 'zwei Listen sind nicht gleich, weil sie beide Listen sind');
        self::assertSame([33.0, 33.5], array_map(fn($o) => $o['value'][1]['ct_per_kwh'], $f['options']));
    }

    public function testAnUnsureLineKeepsThePartsOut(): void
    {
        $this->confirmation();
        DraftFixture::add($this->store, fn($b, $n) => $this->inbox->upload($b, $n), 'r1', 'invoice', [
            'utility' => 'strom', 'supplier' => 'Nordlicht Energie GmbH', 'kind' => 'annual', 'period_from' => '01.04.2025', 'period_to' => '31.12.2025',
            'consumption' => '1800', 'total_amount' => '640,00', 'meter_number' => 'STR-1001', 'contract_number' => 'NL-4401',
            'quantity_parts' => self::printed(),
        ], ['quantity_parts']);
        $d = $this->draft->draft(null, self::TODAY);
        self::assertNull(self::partsField(self::billItem($d)), 'markierte Zeilen: keine Teilmengen');
        $open = array_merge(...array_map(fn($m) => (array)($m['open'] ?? []), $d['missing']));
        self::assertContains(['field' => 'quantity_parts', 'reason' => 'unsure'], $open, 'der offene Punkt bleibt');
    }

    public function testAWaterBillBringsItsPartsPerSection(): void
    {
        $this->settings->set(['active_utilities' => ['gas', 'strom', 'wasser', 'fernwaerme']]);
        $line = fn(string $s, string $from, string $to, string $m3, string $eur, string $amount) => ['section' => $s, 'from' => $from, 'to' => $to,
            'm3' => $m3, 'eur_per_m3' => $eur, 'amount' => $amount];
        DraftFixture::add($this->store, fn($b, $n) => $this->inbox->upload($b, $n), 'w1', 'invoice', [
            'utility' => 'wasser', 'supplier' => 'Wasser Musterstadt', 'kind' => 'annual', 'period_from' => '01.01.2025', 'period_to' => '31.12.2025',
            'consumption' => '100', 'total_amount' => '527,50', 'meter_number' => 'WZ-2002',
            'quantity_parts' => [
                $line('trinkwasser', '01.01.2025', '30.06.2025', '45', '2,00', '90,00'), $line('trinkwasser', '01.07.2025', '31.12.2025', '55', '2,20', '121,00'),
                $line('schmutzwasser', '01.01.2025', '30.06.2025', '45', '3,00', '135,00'), $line('schmutzwasser', '01.07.2025', '31.12.2025', '55', '3,30', '181,50'),
            ],
        ]);
        $f = self::partsField(self::billItem($this->draft->draft(null, self::TODAY)));
        self::assertNotNull($f);
        self::assertSame(['trinkwasser', 'trinkwasser', 'schmutzwasser', 'schmutzwasser'], array_column($f['value'], 'section'));
        self::assertSame([200.0, 220.0, 300.0, 330.0], array_column($f['value'], 'ct_per_m3'), '€ je m³ wie gedruckt, an der Rechnung ct je m³');
        self::assertSame([45.0, 55.0, 45.0, 55.0], array_column($f['value'], 'm3'));
    }
}
