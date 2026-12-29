<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use Energietracker\Services\AttachmentService;
use Energietracker\Services\BillService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;

/**
 * v3.15.1 (#139, #140) — Posteingang mit vorgegebener Auslesung, ohne Modell: Textebene und Antwort sind erfunden, danach
 * läuft alles wie in der App (Belegprüfung, Vorschläge, Übernehmen, „Rechnung prüfen“).
 */
abstract class InboxReadCase extends ServiceTestCase
{
    protected const TODAY = '2026-12-29';
    protected BillService $bills;

    /** Ein Feld, wie ein Modell es nennt: Wert, Zitat, Seite. */
    protected static function f(mixed $value, ?string $quote): array
    {
        return ['value' => $value, 'quote' => $quote, 'page' => $quote === null ? null : 1];
    }

    protected function inbox(array $answer): InboxService
    {
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $proposals = new Proposals($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings);
        $proposals->setToday(self::TODAY);
        return new InboxService($this->store, $this->i18n, new AttachmentService($this->store, $this->settings, $this->i18n),
            new ProviderRegistry($this->settings, InboxFixture::provider('local', [], ['invoice' => $answer])), $proposals,
            new Applier($this->meters, $this->contracts, $this->readings, $this->bills, $reminders, $this->settings, $this->i18n));
    }

    /**
     * Rechnung ablegen, auslesen, Vorschau.
     *
     * @param list<string>        $lines  Zeilen der Textebene
     * @param array<string,mixed> $answer Antwort eines Modells
     * @return array{0: InboxService, 1: string, 2: array<string,mixed>} Dienst, Kennung, Vorschau
     */
    protected function read(string $tag, array $lines, array $answer): array
    {
        $s = $this->inbox($answer);
        $id = (string)$s->upload(InboxFixture::pdf($tag), "$tag.pdf")['id'];
        $s->update($id, ['type' => 'invoice']);
        $s->extract($id, [implode("\n", $lines)]);
        return [$s, $id, $s->preview($id)];
    }

    /** Zähler mit einem Gerät und diesen Ständen (Tag → Stand). */
    protected function meter(string $utility, array $counters): string
    {
        $m = $this->setMeterDevices($utility, [['id' => 'd_1', 'serial' => 'T-1', 'installed_on' => '2020-01-01', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]]);
        $rows = [];
        foreach ($counters as $d => $c) $rows[] = ['date' => $d, 'counter' => (float)$c, 'device_id' => 'd_1'];
        $this->setReadings($utility, $m, $rows);
        return $m;
    }

    /** @return list<array<string,mixed>> Vorschläge dieser Art */
    protected static function kind(array $preview, string $kind): array
    {
        return array_values(array_filter($preview['proposals'], fn($p) => $p['kind'] === $kind));
    }

    /** Übernehmen, was vorab angehakt ist (wie der Knopf ohne eigene Wahl). */
    protected function applyChecked(InboxService $s, string $id): void
    {
        $ids = array_column(array_filter($s->preview($id)['proposals'], fn($p) => $p['checked']), 'id');
        self::assertSame([], $s->apply($id, $ids)['failed']);
    }

    /** Kopf einer erfundenen Jahresrechnung: Textzeilen und Felder. @return array{0: list<string>, 1: array<string,mixed>} */
    protected static function head(string $utility, string $quantity, string $total, int $year = 2025): array
    {
        [$title, $unit, $supplier] = ['strom' => ['Jahresrechnung Strom', 'kWh', 'Testwerke Nordau'], 'gas' => ['Jahresrechnung Erdgas', 'kWh', 'Testwerke Nordau'],
            'fernwaerme' => ['Jahresrechnung Fernwärme', 'kWh', 'Testwerke Nordau'], 'wasser' => ['Jahresrechnung Wasser', 'm³', 'Zweckverband Seebach']][$utility];
        $period = "Zeitraum 01.01.$year bis 31.12.$year";
        $used = "Verbrauch $quantity $unit";
        $sum = "Rechnungsbetrag brutto $total €";
        return [[$supplier, $title, $period, $used, $sum], [
            'utility' => self::f($utility, $title), 'supplier' => self::f($supplier, $supplier), 'kind' => self::f('annual', $title),
            'period_from' => self::f("01.01.$year", $period), 'period_to' => self::f("31.12.$year", $period),
            'consumption' => self::f($quantity, $used), 'total_amount' => self::f($total, $sum)]];
    }
}
