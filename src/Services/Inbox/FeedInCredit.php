<?php
declare(strict_types=1);

namespace Energietracker\Services\Inbox;

use Energietracker\Services\FeedInPayoutService;

/**
 * v3.15.0 (#82) — Gutschrift des Netzbetreibers für eingespeisten Strom im Posteingang. Experimentell: gebaut nach
 * öffentlich zugänglichen Musterabrechnungen, an echten Dokumenten noch nicht geprüft. Jeder Vorschlag trägt deshalb
 * die Prüfmarke (`experimental`), ist nie vorab angehakt, und die KI-Schnittstelle kann ihn nur lesen.
 *
 * Richtung des Gelds: Viele Netzbetreiber drucken Geld **an** den Haushalt mit Minus („Guthaben -1.304,74 EUR“), weil
 * sie aus ihrer Sicht buchen; andere drucken es ohne. Das gedruckte Vorzeichen sagt also nichts. Beträge liest die
 * Auslesung ohne Vorzeichen, die Richtung steht in `result_kind` und gilt nur, wenn
 *   - die Rechnung sie ergibt (Gesamtbetrag gegen schon gezahlte Abschläge, und das Ergebnis passt dazu), oder
 *   - die Stelle im Dokument genau ein Wort dafür nennt („Guthaben“ oder „Forderung“, nicht beide, keine Korrektur).
 * Sonst bleibt sie offen (`direction_unclear`), und es entsteht kein Vorschlag, bis die Person sie bestätigt.
 *
 * Vorschläge, beide als Auszahlung der Einspeisung (FeedInPayoutService, wie von Hand an der Saldo-Karte):
 *   - der Rest laut Gutschrift: positiv an den Haushalt, negativ eine Rückforderung;
 *   - die schon gezahlten Abschläge nach derselben Regel wie bei der Rechnung (InvoicePrices::paidTotal): nur, wenn
 *     die Rechnung aufgeht. Was für den Zeitraum schon erfasst ist, geht ab.
 * Sind beide übernommen, zeigt die Saldo-Karte für den Zeitraum genau den Gesamtbetrag der Gutschrift als erhalten.
 */
final class FeedInCredit
{
    public const TYPE = 'feed_in_credit';
    public const UTILITY = FeedInPayoutService::UTILITY;
    /** Rundung, wie Evidence::resultAddsUp() */
    private const TOLERANCE = 0.05;
    /** So viele Tage neben dem Tag der Gutschrift gilt eine Auszahlung über denselben Betrag als dieselbe. */
    private const SAME_DAYS = 31;
    /** Eine Korrektur oder ein Storno nennt ihre Richtung nicht („Korrekturgutschrift -86,40“). */
    private const CORRECTION = '/korrektur|storno|storni|berichtig/u';

    public function __construct(private ?FeedInPayoutService $payouts) {}

    // ── Rechnung und Richtung ────────────────────────────────────────────

    /**
     * Gesamtbetrag, den das Ergebnis abrechnet. Manche Gutschriften stellen den Messstellenbetrieb als eigenen Block
     * daneben („Entgelt für Messung brutto“) und ziehen ihn erst im Ergebnis ab: Geht die Rechnung nur so auf, gilt
     * Gesamtbetrag minus Messung.
     */
    public static function total(mixed $total, mixed $fee, mixed $advances, mixed $result): ?float
    {
        if (!is_numeric($total)) return null;
        $t = abs((float)$total);
        $a = is_numeric($advances) ? abs((float)$advances) : 0.0;
        $f = is_numeric($fee) ? abs((float)$fee) : 0.0;
        if ($f > 0.0 && Evidence::resultAddsUp($t, $a, $result) !== true && Evidence::resultAddsUp($t - $f, $a, $result) === true) return round($t - $f, 2);
        return $t;
    }

    /**
     * Richtung aus der Rechnung: mehr verdient als an Abschlägen gezahlt heißt Auszahlung, weniger heißt
     * Rückforderung. Nur mit Abschlägen und nur, wenn das Ergebnis dazu passt.
     *
     * @param array<string,array<string,mixed>> $fields
     */
    public static function computedDirection(array $fields): ?string
    {
        $v = fn(string $n) => $fields[$n]['value'] ?? null;
        $advances = $v('advances_total') ?? ($fields['advances_paid']['sum'] ?? null);
        $total = self::total($v('total_amount'), $v('metering_fee'), $advances, $v('result_amount'));
        if ($total === null || !is_numeric($advances) || (float)$advances < 0.005) return null;
        if (Evidence::resultAddsUp($total, $advances, $v('result_amount')) !== true || abs($total - (float)$advances) < 0.005) return null;
        return $total > (float)$advances ? 'payout' : 'reclaim';
    }

    /** Richtung aus den Wörtern einer Stelle: genau eine der beiden, sonst null. */
    public static function wordDirection(?string $quote): ?string
    {
        $q = Evidence::normalizeText((string)$quote);
        $hits = [];
        foreach ((array)(InboxSchema::fields(self::TYPE)['result_kind']['hints'] ?? []) as $kind => $words) {
            foreach ((array)$words as $w) if (str_contains($q, (string)$w)) { $hits[] = (string)$kind; break; }
        }
        if (count($hits) !== 1) return null;
        return $hits[0] === 'payout' && preg_match(self::CORRECTION, $q) ? null : $hits[0];
    }

    /**
     * Was die Gutschrift sagt, aus Auslesung und Korrekturen; eine Stelle für Vorschläge und Kernaussage.
     * `kind` ist null, solange die Richtung nicht feststeht. `fee`: der Abzug für die Messung, nur wenn die Rechnung
     * genau mit ihm aufgeht (total()); steckt er schon im Gesamtbetrag, ist er nicht sicher zu erkennen und bleibt null.
     *
     * @param array<string,mixed> $entry Eintrag des Posteingangs (nach ItemEdits::apply)
     * @return array{from: ?string, to: ?string, kwh: ?float, total: ?float, advances: ?float, withheld: bool, result: ?float,
     *               result_field: string, fee: ?float, kind: ?string, date: ?string, date_field: string, vat: bool}
     */
    public static function read(array $entry): array
    {
        $num = fn(string $n): ?float => is_numeric(Proposals::value($entry, $n)) ? abs((float)Proposals::value($entry, $n)) : null;
        $day = fn(string $n): ?string => is_string(Proposals::value($entry, $n)) && Proposals::value($entry, $n) !== '' ? (string)Proposals::value($entry, $n) : null;
        $stated = $num('advances_total') ?? ($entry['extraction']['fields']['advances_paid']['sum'] ?? null);
        $total = self::total($num('total_amount'), $num('metering_fee'), $stated, $num('result_amount'));
        // dieselbe Regel wie bei der Rechnung (L-T4, L-T4b), mit dem Gesamtbetrag nach Abzug der Messung
        $x = $entry;
        if ($total !== null) { $x['extraction']['fields']['total_amount']['value'] = $total; unset($x['edits']['total_amount']); }
        $paid = InvoicePrices::paidTotal($x);
        $result = $num('result_amount');
        $field = 'result_amount';
        // ohne Abschläge ist der Gesamtbetrag das Ergebnis
        if ($result === null && $paid['total'] === null && !$paid['withheld']) { $result = $total; $field = 'total_amount'; }
        $kind = Proposals::value($entry, 'result_kind');
        $kind = in_array($kind, ['payout', 'reclaim'], true) && !Proposals::flagged($entry, 'result_kind') ? $kind : null;
        $vat = $num('vat_amount');
        $net = $num('amount_net');
        $dateField = $day('payout_date') !== null ? 'payout_date' : 'document_date';
        return ['from' => $day('period_from'), 'to' => $day('period_to'), 'kwh' => $num('feed_in_kwh'), 'total' => $total,
            'advances' => $paid['total'], 'withheld' => $paid['withheld'], 'result' => $result !== null && $result >= 0.005 ? $result : null,
            'result_field' => $field, 'fee' => $total !== null && $total < $num('total_amount') - 0.005 ? round($num('total_amount') - $total, 2) : null, 'kind' => $kind, 'date' => $day($dateField), 'date_field' => $dateField,
            'vat' => ($vat !== null && $vat >= 0.005) || ($net !== null && $num('total_amount') !== null && $num('total_amount') - $net >= 0.005)];
    }

    // ── Vorschläge ───────────────────────────────────────────────────────

    /**
     * @param array<string,mixed> $entry
     * @param array<string,mixed>|null $meter Zähler der PV-Einspeisung
     * @return list<array<string,mixed>> für Proposals::build()
     */
    public function proposals(array $entry, ?array $meter, string $today): array
    {
        $g = self::read($entry);
        $from = $g['from']; $to = $g['to'];
        if ($meter === null || $from === null || $to === null || $from > $to) return [];
        $mid = (string)$meter['id'];
        $hint = fn(string $field, string $reason): array => ['field' => $field, 'reason' => $reason];
        $period = ['period_from' => $from, 'period_until' => $to];
        $out = [];

        $own = null;
        if ($g['kind'] !== null && $g['result'] !== null && $g['date'] !== null) {
            $amount = $g['kind'] === 'payout' ? $g['result'] : -$g['result'];
            $own = $this->sameResult($mid, $amount, $g['date'], $from, $to);
            $received = $this->payouts?->receivedIn($mid, $from, $to, $today)['received'] ?? 0.0;
            // jemand hat die Auszahlungen des Zeitraums schon anders erfasst, zusammen der Gesamtbetrag
            $whole = $g['kind'] === 'payout' && $g['total'] !== null && abs($received - $g['total']) <= self::TOLERANCE;
            // v3.15.0 — ohne Abschläge in der Gutschrift ist das Ergebnis der Gesamtbetrag: Was für den Zeitraum schon erfasst ist
            // (eine Auszahlung mit anderem Betrag), geht ab wie bei den Abschlägen, der Vorschlag ist der Rest (`overlap`). Bis dahin
            // schlug der Posteingang den ganzen Betrag „neu“ vor, und übernommen stand der Zeitraum zweimal da.
            $rest = $own === null && !$whole && $g['kind'] === 'payout' && $g['advances'] === null && $received > self::TOLERANCE
                ? round($g['result'] - $received, 2) : null;
            if ($rest !== null && $rest > self::TOLERANCE) $amount = $rest;
            $hints = [$hint($g['result_field'], 'experimental')];
            if ($g['date_field'] === 'document_date') $hints[] = $hint('document_date', 'date_from_document');
            if ($g['vat']) $hints[] = $hint('vat_amount', 'vat_included');
            if ($g['fee'] !== null) $hints[] = $hint('metering_fee', 'metering_fee_deducted');
            if ($g['withheld']) $hints[] = $hint('advances_total', 'feed_in_advances_unclear');
            $sources = [$g['result_field'], 'result_kind', 'period_from', 'period_to', $g['date_field']];
            $out[] = self::row($g['kind'] === 'payout' ? 'feedInPayout' : 'feedInReclaim',
                ['amount' => $rest !== null && $rest > self::TOLERANCE ? $rest : $g['result'], 'date' => $g['date'], 'from' => $from, 'to' => $to]
                    + ($g['fee'] !== null ? ['metering_fee' => $g['fee']] : []),
                ['meter_id' => $mid, 'date' => $g['date'], 'amount' => $amount] + $period + ['part' => 'result'],
                $sources, $own !== null || $whole || ($rest !== null && $rest <= self::TOLERANCE) ? 'exists' : ($rest !== null ? 'overlap' : 'new'), $hints,
                $own !== null ? ['date' => (string)$own['date'], 'amount' => (float)$own['amount']] : ($whole || $rest !== null ? ['received' => $received] : null));
        }

        if ($g['advances'] !== null) {
            $received = max(0.0, $this->payouts?->receivedIn($mid, $from, $to, $today, $own['id'] ?? null)['received'] ?? 0.0);
            $rest = round($g['advances'] - $received, 2);
            $status = $rest <= self::TOLERANCE ? 'exists' : ($received > self::TOLERANCE ? 'overlap' : 'new');
            $amount = $status === 'exists' ? $g['advances'] : $rest;
            $sources = [Proposals::value($entry, 'advances_total') !== null ? 'advances_total' : 'advances_paid', 'period_from', 'period_to'];
            $out[] = self::row('feedInAdvances', ['amount' => $amount, 'from' => $from, 'to' => $to],
                ['meter_id' => $mid, 'date' => min($to, $g['date'] ?? $to, $today), 'amount' => $amount] + $period + ['part' => 'advances'],
                $sources, $status, [$hint($sources[0], 'experimental')], $received > self::TOLERANCE ? ['received' => $received] : null);
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private static function row(string $label, array $params, array $data, array $sources, string $status, array $hints, ?array $detail): array
    {
        return ['kind' => 'feed_in_payout', 'label_key' => 'inbox.proposal.' . $label, 'params' => $params, 'data' => $data, 'sources' => $sources,
            'status' => $status, 'detail' => $detail, 'hints' => $hints,
            // experimentell: immer mit Prüfmarke, nie vorab angehakt (und propose_document lehnt ab)
            'check' => true, 'reasons' => [['field' => $sources[0], 'reasons' => ['experimental']]]];
    }

    /**
     * Das Ergebnis schon erfasst? Gleicher Betrag (mit Vorzeichen) nahe am Tag der Gutschrift, oder für genau diesen
     * Zeitraum nach seinem Ende. Die Abschläge (derselbe Zeitraum, am letzten Tag) sind es nicht.
     *
     * @return array<string,mixed>|null
     */
    private function sameResult(string $meterId, float $amount, string $date, string $from, string $to): ?array
    {
        foreach ($this->payouts?->list($meterId) ?? [] as $p) {
            if (abs((float)($p['amount'] ?? 0) - $amount) >= 0.005) continue;
            $on = (string)($p['date'] ?? '');
            $samePeriod = ($p['period_from'] ?? null) === $from && ($p['period_until'] ?? null) === $to;
            if ($samePeriod ? $on > $to || $on === $date :abs((int)round((strtotime($on) - strtotime($date)) / 86400)) <= self::SAME_DAYS) return $p;
        }
        return null;
    }
}
