<?php
declare(strict_types=1);

namespace Energietracker\Services\Inbox;

use Energietracker\Config\Utilities;
use Energietracker\Services\BillService;
use Energietracker\Services\ContractService;
use Energietracker\Services\ConversionFactorService;
use Energietracker\Services\FeedInPayoutService;
use Energietracker\Services\I18nService;
use Energietracker\Services\MeterService;
use Energietracker\Services\ReadingService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\SettingsService;
use Energietracker\Support\LocalizedException;

/**
 * v3.7.0 (Posteingang) — angehakte Vorschläge übernehmen, über dieselben
 * Dienste und Prüfungen wie die Handeingabe (ReadingService, ContractService,
 * BillService, MeterService, ReminderService, SettingsService). Nichts wird an
 * den Diensten vorbei in eine Datei geschrieben.
 *
 * Reihenfolge: Kennungen, Vertrag, Preise und Abschläge, Vertragsende,
 * Ablesungen, Zählertausch, Rechnung, Buchung, Gas-Umrechnung, Termine. Ein
 * Fehler hält die übrigen Vorschläge nicht auf; was schon übernommen ist,
 * bleibt, und ein zweiter Lauf erkennt es als vorhanden.
 *
 * Das Dokument hängt danach als Beleg am Haupteintrag: an der Rechnung
 * (Rechnungen), sonst am Vertrag.
 */
final class Applier
{
    // v3.7.0 (treffsicher, Nachbesserung 4) — der Zählertausch vor den Ablesungen: Die Stände
    // nach dem Tauschtag einer Rechnung gehören zum neuen Gerät (ReadingService nach Datum)
    // v3.9.0 (F1034) — der Vertrag aus der Rechnung vor Rechnung und Buchung (beide hängen an ihm);
    // Preiszeilen der Wasser-Bestandteile wie die übrigen Preise
    private const ORDER = ['meter_ids', 'contract_create', 'contract_start', 'contract_ids', 'contract_supply_kind', 'contract_price', 'contract_base_price',
        'contract_water_price',
        'contract_advance', 'contract_end', 'meter_change', 'reading', 'bill', 'bill_book', 'feed_in_payout', 'gas_factor', 'reminder'];

    /** v3.15.0 (#82) — Auszahlungen der Einspeisung aus der Gutschrift des Netzbetreibers. */
    private ?FeedInPayoutService $feedInPayouts = null;

    public function attachFeedInPayouts(FeedInPayoutService $payouts): void
    {
        $this->feedInPayouts = $payouts;
    }

    public function __construct(
        private MeterService $meters,
        private ContractService $contracts,
        private ReadingService $readings,
        private BillService $bills,
        private ReminderService $reminders,
        private SettingsService $settings,
        private I18nService $i18n,
    ) {}

    /**
     * @param list<array<string,mixed>> $proposals ausgewählte Vorschläge (aus Proposals::build)
     * @param array<string,mixed>       $entry     Eintrag im Posteingang
     * @return array{applied: list<array<string,mixed>>, skipped: list<array<string,mixed>>, failed: list<array<string,mixed>>}
     */
    public function apply(string $u, array $proposals, array $entry): array
    {
        usort($proposals, fn($a, $b) => array_search($a['kind'], self::ORDER, true) <=> array_search($b['kind'], self::ORDER, true));
        $res = ['applied' => [], 'skipped' => [], 'failed' => []];
        $att = (string)($entry['attachment_id'] ?? '');
        $type = (string)($entry['type'] ?? '');
        $note = $this->i18n->t('inbox.applied.note', ['name' => (string)($entry['name'] ?? '')]);
        $billId = null;
        $forBill = null;   // v3.9.0 (F1034) — der Vertrag aus dieser Rechnung, in diesem Durchgang angelegt
        $picked = array_flip(array_column($proposals, 'id'));
        foreach ($proposals as $p) {
            if ($p['status'] === 'exists') { $res['skipped'][] = ['id' => $p['id'], 'kind' => $p['kind'], 'reason' => 'exists']; continue; }
            // v3.9.0 (F1034) — was am neuen Vertrag hängt (`requires`), nur mit ihm; nie an einem anderen
            if (is_string($p['requires'] ?? null) && !isset($picked[$p['requires']])) {
                $res['failed'][] = ['id' => $p['id'], 'kind' => $p['kind'], 'error' => $this->i18n->t('errors.inboxDraft.needs.contract'),
                    'code' => 'errors.inboxDraft.needs.contract'];
                continue;
            }
            try {
                $d = $p['data'];
                $ref = match ($p['kind']) {
                    'reading' => $this->reading($u, $p, $note),
                    'bill' => $billId = $this->bill($u, $p, $forBill),
                    'bill_book' => $this->book($u, $p, $billId, $entry),
                    'contract_create' => ['type' => 'contract', 'utility' => $u, 'id' => (string)$this->contracts->create($u, array_diff_key($d, ['for_bill' => 1]))['id']],
                    'contract_end' => $this->contractPatch($u, (string)$d['contract_id'], ['end' => $d['end'], 'auto_renews' => false],
                        $type === 'cancellation' ? $att : ''),
                    'contract_start' => $this->contractPatch($u, (string)$d['contract_id'], ['start' => $d['start']], $type === 'supply_start' ? $att : ''),
                    'contract_ids' => $this->contractPatch($u, (string)$d['contract_id'],
                        array_intersect_key($d, array_flip(['contract_number', 'customer_number']))),
                    // v3.11.0 (integration) — Versorgungsart laut Rechnung (vorgeschlagen nur, wenn am Vertrag keine steht;
                    // steht inzwischen eine da, ist der Vorschlag überholt und InboxService::apply lehnt ab)
                    'contract_supply_kind' => $this->contractPatch($u, (string)$d['contract_id'], ['supply_kind' => (string)$d['supply_kind']]),
                    'contract_price', 'contract_base_price', 'contract_advance', 'contract_water_price' => $this->priceRow($u, $d,
                        in_array($type, ['price_change', 'advance_change'], true) ? $att : ''),
                    'meter_ids' => $this->meterPatch($u, (string)$d['meter_id'], ['malo_id' => $d['malo_id']]),
                    'meter_change' => $this->meterChange($u, $d),
                    'feed_in_payout' => $this->feedInPayout($d, $entry),
                    'gas_factor' => $this->gasFactor($d),
                    'reminder' => $this->reminder($d, $note),
                    // eine Art, die diese Version nicht kennt: Die Vorschau stammt von woanders
                    default => throw new LocalizedException('errors.inbox.proposalStale', [], 'proposal kind ' . $p['kind']),
                };
                $warn = [];
                if (is_array($ref) && isset($ref['bill_id'])) {
                    // v3.11.0 (Nachprüfung NP5, additiv) — Warnung zum geschätzten Endstand am angewandten Vorschlag
                    $warn = array_intersect_key($ref, ['warnings' => 1, 'estimated_reading_neighbor' => 1]);
                    $ref = ['type' => 'bill', 'utility' => $u, 'id' => $ref['bill_id']];
                }
                if ($p['kind'] === 'contract_create' && !empty($d['for_bill'])) $forBill = (string)$ref['id'];
                $res['applied'][] = ['id' => $p['id'], 'kind' => $p['kind'], 'ref' => $ref, 'key' => self::key($p)] + $warn;
            } catch (\Throwable $e) {
                $msg = $e instanceof LocalizedException ? $this->i18n->t($e->key, $e->params) : $e->getMessage();
                $res['failed'][] = ['id' => $p['id'], 'kind' => $p['kind'], 'error' => $msg,
                    'code' => $e instanceof LocalizedException ? $e->key : null];
            }
        }
        return $res;
    }

    /** Wiedererkennung über Läufe hinweg (Termine: Anlass und Tag). */
    private static function key(array $p): string
    {
        return $p['kind'] === 'reminder' ? $p['data']['label'] . '@' . $p['data']['next_due'] : (string)$p['id'];
    }

    private function reading(string $u, array $p, string $note): array
    {
        $d = $p['data'];
        // v3.9.0 (F1032) — Stand eines anderen Zählwerks derselben Nummer in einer anderen Art
        // (Einspeisung auf der Stromrechnung, Proposals::registerReadings)
        if (is_string($d['utility'] ?? null) && Utilities::exists($d['utility']) && Utilities::isCumulative($d['utility'])) $u = $d['utility'];
        // v3.7.0 (treffsicher, Nachbesserung 4) — geschätzt laut Rechnung: als geschätzt angelegt
        $est = !empty($d['is_estimated']) ? ['is_estimated' => true] : [];
        if ($p['status'] === 'conflict' && !empty($p['detail']['reading_id'])) {
            $r = $this->readings->update($u, (string)$p['detail']['reading_id'], ['counter' => $d['counter']] + $est);
        } else {
            $r = $this->readings->create($u, $est + ['meter_id' => $d['meter_id'], 'date' => $d['date'], 'counter' => $d['counter'],
                'note' => $note, 'source' => 'inbox']);
        }
        return ['type' => 'reading', 'utility' => $u, 'id' => (string)$r['id']];
    }

    /**
     * v3.9.0 (F1034) — `$forBill`: der Vertrag aus dieser Rechnung, eben angelegt; die Rechnung hängt
     * dann an ihm (und wird dort gebucht), ohne ihn wie bisher an dem, den die Vorschau nennt.
     *
     * @return array{bill_id: string}
     */
    private function bill(string $u, array $p, ?string $forBill = null): array
    {
        $d = $p['data'];
        $own = !empty($d['contract_new']) && empty($d['contract_id']) && $forBill !== null ? ['contract_id' => $forBill] : [];
        unset($d['contract_new']);
        if ($p['status'] === 'conflict' && !empty($p['detail']['bill_id'])) {
            $old = $this->bills->get($u, (string)$p['detail']['bill_id']);
            $ids = array_values(array_unique([...(array)($old['attachment_ids'] ?? []), ...(array)$d['attachment_ids']]));
            $b = $this->bills->update($u, (string)$old['id'], ['invoice' => $d['invoice'], 'kind' => $d['kind'], 'attachment_ids' => $ids]
                + (empty($old['contract_id']) ? $own : []) + (isset($d['end_reading_on']) ? ['end_reading_on' => $d['end_reading_on']] : [])   // v3.9.0
                + self::rightsPatch($old, $d, !empty($p['replaces'])));

        } else {
            $b = $this->bills->create($u, $own + $d);
        }
        // v3.11.0 (Nachprüfung NP5) — dieselbe Regel wie beim Speichern im Formular (BillController): Der geschätzte
        // Endstand liefe gegen eine eigene Ablesung rückwärts → `warnings` und der Nachbar (gespeichert wird trotzdem)
        $w = $this->bills->withEstimateWarnings($u, $b, $this->readings);
        return ['bill_id' => (string)$b['id']] + (isset($w['estimated_reading_neighbor'])
            ? ['warnings' => $w['warnings'], 'estimated_reading_neighbor' => $w['estimated_reading_neighbor']] : []);
    }

    /**
     * v3.11.0 (F1035, Paket rechnung) — eine neue Fassung der erfassten Rechnung (Widerspruch im
     * Bestand, etwa eine Rechnungskorrektur): Was sie zu den Rechten sagt, gilt jetzt —
     * geschätzte Ränder (eine Korrektur ohne Schätzung nimmt sie zurück), Gutschriften
     * und Messentgelt (ersetzen die Posten dieser Art, andere Posten bleiben) und ein neuer
     * Bescheid. Das Rechnungsdatum bleibt das der ersten Fassung, wenn es eine Korrektur ist
     * (`replaces`): Die Frist des § 40c EnWG betrifft die erste Fassung (A1). Sonst ergänzt es
     * ein fehlendes Datum.
     *
     * @param array<string,mixed> $old die erfasste Rechnung
     * @param array<string,mixed> $d   Daten des Vorschlags
     * @return array<string,mixed>
     */
    private static function rightsPatch(array $old, array $d, bool $correction): array
    {
        // ohne Angabe im Dokument nimmt nur eine Korrektur die Schätzung zurück
        $out = isset($d['reading_estimated']) || $correction ? ['reading_estimated' => $d['reading_estimated'] ?? null] : [];
        // v3.11.0 (Skeptiker M5) — der geschätzte Endstand laut Rechnung (eine Korrektur ohne ihn nimmt ihn zurück)
        if (isset($d['estimated_end_reading']) || $correction) $out['estimated_end_reading'] = $d['estimated_end_reading'] ?? null;
        if (isset($d['items']) && is_array($d['items'])) {
            $kinds = array_unique(array_column($d['items'], 'kind'));
            $kept = array_values(array_filter((array)($old['items'] ?? []), fn($x) => is_array($x) && !in_array($x['kind'] ?? 'other', $kinds, true)));
            $out['items'] = [...$kept, ...$d['items']];
        }
        if (isset($d['notice'])) $out['notice'] = $d['notice'];
        // v3.15.0 (E15) — Teilmengen laut Dokument ersetzen die erfassten (eine Korrektur ohne sie nimmt sie zurück)
        if (isset($d['quantity_parts']) || ($correction && !empty($old['quantity_parts']))) $out['quantity_parts'] = $d['quantity_parts'] ?? null;
        if (!$correction && empty($old['issued_on']) && isset($d['issued_on'])) $out['issued_on'] = $d['issued_on'];
        // v3.11.0 (integration) — Rechnungsnummer: die der geltenden Fassung (eine Korrektur trägt ihre eigene,
        // Briefe beziehen sich auf sie); sonst ergänzt sie eine fehlende
        if (isset($d['invoice_number']) && ($correction || empty($old['invoice_number']))) $out['invoice_number'] = $d['invoice_number'];
        return $out;
    }

    private function book(string $u, array $p, ?array $billRef, array $entry): array
    {
        $id = $billRef['bill_id'] ?? null;
        if ($id === null) {
            foreach ($this->bills->list($u) as $b) {
                if (($b['period_from'] ?? '') === $p['data']['period_from'] && ($b['period_to'] ?? '') === $p['data']['period_to']) { $id = (string)$b['id']; break; }
            }
        }
        if ($id === null) throw new LocalizedException('errors.inbox.billMissing', [], 'book without bill');
        // v3.10.0 — Rechnungskorrektur: die Buchung folgt dem neuen Ergebnis (alte Sonderzahlung weg, neue gebucht)
        if (!empty($p['data']['rebook'])) {
            $this->bills->rebook($u, $id);
            return ['type' => 'bill', 'utility' => $u, 'id' => $id];
        }
        // v3.7.0 (treffsicher) — ohne zugeordneten Vertrag nur an einen Vertrag des
        // Versorgers dieser Rechnung, der ihren Zeitraum abrechnet; sonst ablehnen,
        // nie still an den eines anderen Lieferanten
        $b = $this->bills->get($u, $id);
        $supplier = trim((string)(Proposals::value($entry, 'supplier') ?? ''));
        if (empty($b['special_payment_id']) && empty($b['contract_id']) && $supplier !== '') {
            $c = $this->bills->contractFor($u, (string)$b['meter_id'], (string)$b['period_from'], (string)$b['period_to'],
                fn($x) => Proposals::supplierMatch((string)(($x['provider'] ?? '') ?: ($x['tariff_name'] ?? '')), $supplier));
            if ($c === null) {
                throw new LocalizedException('errors.bill.noContract',
                    ['from' => $this->i18n->date((string)$b['period_from']), 'to' => $this->i18n->date((string)$b['period_to'])], 'book: no contract of the supplier');
            }
            $this->bills->update($u, $id, ['contract_id' => (string)$c['id']]);
        }
        $this->bills->book($u, $id);
        return ['type' => 'bill', 'utility' => $u, 'id' => $id];
    }

    /** Ein Feld am Vertrag ändern; mit `$att` hängt das Dokument danach als Beleg am Vertrag. */
    private function contractPatch(string $u, string $id, array $patch, string $att = ''): array
    {
        $c = $this->contracts->get($u, $id) ?? throw new LocalizedException('errors.inbox.contractMissing', [], "contract $id");
        if ($att !== '') $patch['attachment_ids'] = array_values(array_unique([...(array)($c['attachment_ids'] ?? []), $att]));
        $this->contracts->update($u, $id, $patch);
        return ['type' => 'contract', 'utility' => $u, 'id' => $id];
    }

    /**
     * Preiszeile, Grundpreis oder Abschlag: gleiche Zeile ersetzen, sonst anhängen.
     * v3.9.0 (F1034) — auch in der Liste eines Bestandteils („trinkwasser.base_prices“,
     * der Bestandteil geht ganz zurück an den Dienst) und mit weiteren Feldern der
     * Zeile (`row`: Fläche des Niederschlagswassers, Rhythmus des Abschlags).
     */
    private function priceRow(string $u, array $d, string $att): array
    {
        $c = $this->contracts->get($u, (string)$d['contract_id']) ?? throw new LocalizedException('errors.inbox.contractMissing', [], 'contract');
        [$top, $sub] = str_contains((string)$d['list'], '.') ? explode('.', (string)$d['list'], 2) : [(string)$d['list'], null];
        $holder = $sub !== null ? (array)($c[$top] ?? []) : $c;
        $key = $sub ?? $top;
        $rows = array_values(array_filter((array)($holder[$key] ?? []), fn($r) => (string)($r['from'] ?? '') !== $d['from']));
        $rows[] = ['from' => $d['from'], $d['key'] => $d['value']] + (array)($d['row'] ?? []);
        usort($rows, fn($a, $b) => strcmp((string)$a['from'], (string)$b['from']));
        return $this->contractPatch($u, (string)$c['id'], $sub !== null ? [$top => [$sub => $rows] + $holder] : [$top => $rows], $att);
    }

    private function meterPatch(string $u, string $id, array $patch): array
    {
        $this->meters->update($u, $id, $patch);
        return ['type' => 'meter', 'utility' => $u, 'id' => $id];
    }

    private function meterChange(string $u, array $d): array
    {
        $this->meters->replaceDevice($u, (string)$d['meter_id'], array_diff_key($d, ['meter_id' => 1]));
        return ['type' => 'meter', 'utility' => $u, 'id' => (string)$d['meter_id']];
    }

    /**
     * v3.15.0 (#82) — Auszahlung der Einspeisung, derselbe Weg wie „Auszahlung erfassen“ an der Saldo-Karte:
     * positiv Geld an den Haushalt, negativ eine Rückforderung. Die Notiz nennt das Dokument.
     */
    private function feedInPayout(array $d, array $entry): array
    {
        if ($this->feedInPayouts === null) throw new LocalizedException('errors.inbox.proposalStale', [], 'feed-in payouts not attached');
        $note = $this->i18n->t(($d['part'] ?? '') === 'advances' ? 'inbox.applied.feedInAdvances' : 'inbox.applied.note', ['name' => (string)($entry['name'] ?? '')]);
        $p = $this->feedInPayouts->create(array_intersect_key($d, array_flip(['meter_id', 'date', 'amount', 'period_from', 'period_until']))
            + ['note' => mb_substr($note, 0, FeedInPayoutService::NOTE_MAX), 'source' => 'inbox']);
        return ['type' => 'feed_in_payout', 'utility' => FeedInPayoutService::UTILITY, 'id' => (string)$p['id']];
    }

    /** Gas-Umrechnung als neuer Stichtag der Liste (dieselbe Prüfung wie die Einstellungen). */
    private function gasFactor(array $d): array
    {
        $list = ConversionFactorService::normalizeList($this->settings->get('gas_conversion_factors', []), null, false);
        $list = array_values(array_filter($list, fn($f) => ($f['from'] ?? null) !== $d['from']));
        $list[] = ['from' => $d['from'], 'zustandszahl' => $d['zustandszahl'], 'brennwert' => $d['brennwert']];
        $this->settings->set(['gas_conversion_factors' => $list]);
        return ['type' => 'setting', 'key' => 'gas_conversion_factors', 'id' => (string)$d['from']];
    }

    /**
     * Termin aus einem Dokument. v3.7.0 (Paket betrieb) — am Zähler (`utility`,
     * `meter_id`), mit Kategorie und eigener Zuständigkeit, wenn die Vorschau sie
     * mitgibt (Proposals::reminderTarget).
     */
    private function reminder(array $d, string $note): array
    {
        $input = [
            'title' => $this->i18n->t('inbox.reminder.' . $d['label'], array_map(fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $this->i18n->date($v) : $v, $d['params'])),
            'next_due' => $d['next_due'], 'category' => (string)($d['category'] ?? 'custom'), 'recurrence' => 'none', 'notes' => $note,
        ];
        if (!empty($d['utility']) && !empty($d['meter_id'])) $input += ['utility' => (string)$d['utility'], 'meter_id' => (string)$d['meter_id']];
        if (!empty($d['assignee_id'])) $input['assignee_id'] = (string)$d['assignee_id'];
        $r = $this->reminders->create($input);
        return ['type' => 'reminder', 'id' => (string)$r['id']];
    }

    /**
     * v3.7.0 (Paket betrieb) — Termin zu einem Dokument, das nur abgelegt wird
     * (Mahnung): derselbe Weg wie die Termine aus den Vorschlägen.
     *
     * @param array<string,mixed> $data {label, next_due, params, utility?, meter_id?, assignee_id?}
     * @return array{type: string, id: string}
     */
    public function documentReminder(array $data, array $entry): array
    {
        return $this->reminder($data, $this->i18n->t('inbox.applied.note', ['name' => (string)($entry['name'] ?? '')]));
    }
}
