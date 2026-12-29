<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Http\NotFoundException;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;
use Energietracker\Support\LocalizedException;

/**
 * v3.1.0 (Paket H5, B3/UI-35) — Versorgerrechnungen erfassen und gegen die
 * eigene Rechnung halten.
 *
 * Topf `<art>/bills.json`, ein Eintrag:
 *   {id 'b_…', meter_id, contract_id?, kind annual|final|interim, period_from,
 *    period_to (inklusive), issued_on?, invoice {energy_kwh?, volume_m3?,
 *    amount_eur, advances_paid_eur?, result_eur? (positiv = Nachzahlung)},
 *    items [{label, amount_eur, kind levy|fee|credit|other|metering, basis?, vat_pct?}],
 *    co2? {emissions_kg, cost_eur?, stated_factor?}, attachment_ids [],
 *    special_payment_id?, note, created_at,
 *    v3.11.0: received_on?, reading_estimated? {start, end}, notice? (Wasser), invoice_number?,
 *    v3.15.0 (E15): quantity_parts? [{from, to, kwh, ct_per_kwh?, amount_eur?, basis?, vat_pct?}]}
 *
 * `compare()` rechnet den Zeitraum mit billBreakdown() nach (dieselben Bausteine
 * wie Monatssicht und Saldo) und nennt die Abweichung; `book()` legt das
 * Ergebnis als Sonderzahlung im Vertrag an (einmal — erneutes Buchen ändert
 * nichts). Freie Posten (Umlagen) bildet die App nicht nach; sie kommen zur
 * eigenen Summe dazu, damit der Vergleich aufgeht.
 */
final class BillService
{
    public const KINDS = ['annual', 'final', 'interim'];
    /** v3.11.0 (F1035) — `metering`: Entgelt für den Messstellenbetrieb (A6, mit `basis` und `vat_pct` je Posten). */
    public const ITEM_KINDS = ['levy', 'fee', 'credit', 'other', 'metering'];
    /** ok: |Δ Menge| ≤ 1 % und (|Δ €| ≤ 1 % oder ≤ 2 €) */
    private const OK_PCT = 1.0;
    private const OK_EUR = 2.0;

    public function __construct(
        private JsonStore $store,
        private MeterService $meters,
        private ContractService $contracts,
        private ConsumptionService $consumption,
        private I18nService $i18n,
    ) {}

    /** v3.5.0 (F1029) — Verlauf und erwartete Abrechnungen (nachträglich; beide kennen diesen Dienst). */
    private ?ActivityService $activity = null;
    private ?BillExpectedService $expected = null;

    public function attachActivity(ActivityService $activity): void
    {
        $this->activity = $activity;
    }

    public function attachExpectations(BillExpectedService $expected): void
    {
        $this->expected = $expected;
    }

    /**
     * v3.5.0 (F1029) — Erwartungen dieser Art, die vor dem Schreiben offen waren.
     *
     * @return list<array<string,mixed>>
     */
    private function openBefore(string $utility): array
    {
        if ($this->activity === null || $this->expected === null) return [];
        try {
            return array_values(array_filter($this->expected->open(), fn($x) => $x['utility'] === $utility));
        } catch (\Throwable) {
            return [];   // der Verlauf darf das Speichern einer Rechnung nie verhindern
        }
    }

    /**
     * v3.5.0 (F1029) — Nach dem Schreiben: Erledigungen durch diese Rechnung,
     * die sie nicht mehr abdeckt, durchstreichen; Erwartungen, die sie jetzt
     * abdeckt (und die vorher offen waren), im Verlauf erledigen.
     *
     * @param list<array<string,mixed>> $openBefore
     * @param array<string,mixed>|null  $bill die Rechnung nach dem Schreiben (null = gelöscht)
     */
    private function noteExpectations(string $utility, string $billId, array $openBefore, ?array $bill): void
    {
        if ($this->activity === null || $this->expected === null) return;
        try {
            $covered = [];
            foreach ($this->expected->expected() as $x) {
                if ($x['utility'] === $utility && $x['bill_id'] === $billId) $covered[(string)$x['uid']] = $x;
            }
            $this->activity->billRevoked($billId, function (string $occurrence) use ($covered): bool {
                foreach ($covered as $x) if (ActivityService::occurrence((string)$x['uid'], (string)$x['until']) === $occurrence) return true;
                return false;
            });
            if ($bill === null) return;
            foreach ($openBefore as $x) {
                if (isset($covered[(string)$x['uid']])) $this->activity->billRecorded($covered[(string)$x['uid']], $bill);
            }
        } catch (\Throwable) {
            // wie oben: nur der Verlauf fehlt, die Rechnung ist gespeichert
        }
    }

    /**
     * Rechnungen, wie die Rechnung der App sie sieht, neueste zuerst. v3.13.0 (K2d) — Bestand nach der gemeinsamen
     * Regel (Support\FieldRules::view): ohne brauchbaren Zeitraum aus der Rechnung, ein Abschnitt des Brennwerts
     * ohne brauchbaren Tag fällt weg, ein anderes unbrauchbares Feld gilt als nicht eingetragen. Schreibwege lesen die
     * Datei, wie sie ist.
     *
     * @return list<array<string,mixed>>
     */
    public function list(string $utility, ?string $meterId = null): array
    {
        $this->assertUtility($utility);
        $all = \Energietracker\Support\FieldRules::view($this->store, "$utility/bills.json", 'bills')[0];
        if ($meterId !== null) $all = array_values(array_filter($all, fn($b) => ($b['meter_id'] ?? null) === $meterId));
        usort($all, fn($a, $b) => strcmp((string)($b['period_to'] ?? ''), (string)($a['period_to'] ?? '')));
        // v3.5.0 (GitHub #34) — Bei Wasser kam die Buchung bis v3.4 nie an
        // (ContractService::update() verwarf das Feld still), die Rechnung hieß
        // trotzdem „gebucht“. Erkennbar daran, dass ihr Vertrag das Feld
        // `special_payments` gar nicht hat — jede Buchung legt es an. Solche
        // Rechnungen gelten als nicht gebucht (gelesen, nicht gespeichert) und
        // lassen sich jetzt buchen; book() überschreibt die ID. Bewusst nicht
        // „ID fehlt im Vertrag“: Der Vertragsdialog vergibt beim Speichern neue
        // IDs, gebuchte Gas- und Stromrechnungen sähen sonst ungebucht aus.
        $withoutField = [];
        foreach ($this->contracts->list($utility) as $c) {
            if (!array_key_exists('special_payments', $c)) $withoutField[(string)($c['id'] ?? '')] = true;
        }
        foreach ($all as &$b) {
            if (!empty($b['special_payment_id']) && isset($withoutField[(string)($b['contract_id'] ?? '')])) $b['special_payment_id'] = null;
        }
        unset($b);
        return $all;
    }

    /** @return array<string,mixed> */
    public function get(string $utility, string $id): array
    {
        foreach ($this->list($utility) as $b) if (($b['id'] ?? null) === $id) return $b;
        throw new NotFoundException($this->i18n->t('errors.bill.notFound'));
    }

    /**
     * v3.13.0 (K2d) — im Stapel (JsonStore::batch): Ein unbekannter Beleg neben einem vorhandenen ist 400, und der
     * vorhandene bleibt unverknüpft (bisher war er schon verknüpft, als der unbekannte abgewiesen wurde).
     *
     * @return array<string,mixed>
     */
    public function create(string $utility, array $input): array
    {
        return $this->store->batch(fn(): array => $this->createNow($utility, $input));
    }

    /** @return array<string,mixed> */
    private function createNow(string $utility, array $input): array
    {
        $this->assertUtility($utility);
        \Energietracker\Support\Input::assertTexts($input, ['meter_id']);   // v3.12.0
        $meterId = (string)($input['meter_id'] ?? $this->meters->defaultId($utility));
        if (!$this->meters->get($utility, $meterId)) {
            throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => $meterId]));
        }
        $b = ['id' => 'b_' . bin2hex(random_bytes(6)), 'meter_id' => $meterId]
            + $this->normalize($input, null, $utility) + ['attachment_ids' => [], 'created_at' => date('c')];
        $this->linkAttachments($utility, $b, [], $input['attachment_ids'] ?? []);
        $openBefore = $this->openBefore($utility);   // v3.5.0 (F1029)
        $all = $this->store->read("$utility/bills.json", []);
        if (!is_array($all)) $all = [];
        $all[] = $b;
        $this->store->write("$utility/bills.json", array_values($all));
        $this->noteExpectations($utility, (string)$b['id'], $openBefore, $b);
        return $b;
    }

    /** @return array<string,mixed> v3.13.0 (K2d) — im Stapel wie create() */
    public function update(string $utility, string $id, array $input): array
    {
        return $this->store->batch(fn(): array => $this->updateNow($utility, $id, $input));
    }

    /** @return array<string,mixed> */
    private function updateNow(string $utility, string $id, array $input): array
    {
        $this->assertUtility($utility);
        $all = $this->store->read("$utility/bills.json", []);
        if (!is_array($all)) $all = [];
        foreach ($all as $i => $b) {
            if (!is_array($b) || ($b['id'] ?? null) !== $id) continue;
            $next = array_merge($b, $this->normalize($input, $b, $utility));
            if (array_key_exists('attachment_ids', $input)) $this->linkAttachments($utility, $next, (array)($b['attachment_ids'] ?? []), $input['attachment_ids']);
            // v3.5.0 (F1029) — nur wenn Zeitraum, Zähler oder Vertrag sich ändern
            $moved = array_intersect_key($next, array_flip(['period_to', 'meter_id', 'contract_id'])) !== array_intersect_key($b, array_flip(['period_to', 'meter_id', 'contract_id']));
            $openBefore = $moved ? $this->openBefore($utility) : [];
            $all[$i] = $next;
            $this->store->write("$utility/bills.json", array_values($all));
            if ($moved) $this->noteExpectations($utility, $id, $openBefore, $next);
            return $next;
        }
        throw new NotFoundException($this->i18n->t('errors.bill.notFound'));
    }

    public function delete(string $utility, string $id): void
    {
        $this->assertUtility($utility);
        $all = $this->store->read("$utility/bills.json", []);
        if (!is_array($all)) $all = [];
        $kept = array_values(array_filter($all, fn($b) => is_array($b) && ($b['id'] ?? null) !== $id));
        if (count($kept) === count($all)) throw new NotFoundException($this->i18n->t('errors.bill.notFound'));
        $this->store->write("$utility/bills.json", $kept);
        AttachmentService::unlinkRef($this->store, 'bill', $id);
        $this->noteExpectations($utility, $id, [], null);   // v3.5.0 (F1029) — Hinweis wieder offen
    }

    /**
     * Eigene Rechnung gegen die Rechnung des Versorgers.
     *
     * @return array<string,mixed>
     */
    public function compare(string $utility, string $id): array
    {
        $b = $this->get($utility, $id);
        $meter = $this->meters->get($utility, (string)$b['meter_id'])
            ?? throw new NotFoundException($this->i18n->t('errors.common.meterNotFound', ['id' => (string)$b['meter_id']]));
        $toExcl = date('Y-m-d', (int)strtotime((string)$b['period_to'] . ' +1 day'));
        $meter = $this->billTarget($utility, $meter, (string)$b['period_from'], (string)$b['period_to']);
        $bd = $this->consumption->billBreakdown($utility, $meter, (string)$b['period_from'], $toExcl);
        $isWater = $utility === 'wasser';
        $qtyKey = $isWater ? 'm3' : 'kwh';
        $items = array_sum(array_map(fn($x) => (float)($x['amount_eur'] ?? 0), (array)($b['items'] ?? [])));
        // v3.11.0 (Paket rechnung) — eine Gutschrift der Rechnung (Posten `credit`, seit v3.11.0 auch aus dem
        // Posteingang), die die App schon als Bonus des Vertrags abzieht (`bonus`), zählt nicht doppelt: bis zur
        // Höhe des Bonus im Zeitraum fällt sie aus den Posten
        $credits = -array_sum(array_map(fn($x) => min(0.0, (float)($x['amount_eur'] ?? 0)),
            array_filter((array)($b['items'] ?? []), fn($x) => is_array($x) && ($x['kind'] ?? null) === 'credit')));
        $items += min($credits, (float)($bd['totals']['bonus'] ?? 0));
        // v3.9.0 — Endstand der Rechnung ist dein gemeldeter Stand eines früheren Tags (`end_reading_on`, aus dem
        // Posteingang): Menge und Arbeitspreis bis zu diesem Tag, feste Kosten über den ganzen Zeitraum — wie der
        // Versorger rechnet; der Rest folgt in seiner nächsten Rechnung
        $endOn = (string)($b['end_reading_on'] ?? '');
        $cut = $endOn !== '' && $endOn >= (string)$b['period_from'] && $endOn < (string)$b['period_to'];
        // (bis zur Ablesung selbst: ihr Stand ist der Endstand der Rechnung)
        $bdQty = $cut ? $this->consumption->billBreakdown($utility, $meter, (string)$b['period_from'], $endOn) : $bd;
        $ours = [
            $qtyKey        => $bdQty['totals'][$qtyKey] ?? null,
            'energy_cost'  => $bdQty['totals']['energy_cost'],
            'fixed_cost'   => $bd['totals']['fixed_cost'],
            'bonus'        => $bd['totals']['bonus'],
            'items_total'  => round($items, 2),
            'total'        => round($bd['totals']['total'] - $bd['totals']['energy_cost'] + $bdQty['totals']['energy_cost'] + $items, 2),
            'advances'     => $this->advancesBetween($utility, $meter, (string)$b['period_from'], (string)$b['period_to']),
        ] + ($cut ? ['quantity_until' => $endOn] : []);
        // v3.15.0 (E15) — Teilmengen der Rechnung (partsCheck): je Teil geprüft; decken sie den Zeitraum, rechnen ihre
        // Mengen den Arbeitspreis (die eigene Aufteilung bleibt als Schätzung daneben), die Menge bleibt deine Messung
        $parts = $this->partsCheck($utility, $b, $meter, $ours[$qtyKey] === null ? null : (float)$ours[$qtyKey], $bd['rows']);
        if ($parts !== null && $parts['used']) $ours = self::withParts($ours, (float)$parts['energy_cost']);
        $inv = (array)($b['invoice'] ?? []);
        $invQty = $isWater ? ($inv['volume_m3'] ?? null) : ($inv['energy_kwh'] ?? null);
        $invQty ??= $parts['out']['sum_kwh'] ?? null;   // v3.15.0 (E15) — ohne Gesamtmenge: die Summe der Teilmengen
        $invQty ??= $parts['out']['sum_m3'] ?? null;    // v3.15.0 (E41) — Wasser: die Summe der Teilmengen Trinkwasser
        $delta = [
            $qtyKey          => $invQty !== null && $ours[$qtyKey] !== null ? round((float)$invQty - (float)$ours[$qtyKey], 1) : null,
            $qtyKey . '_pct' => $invQty !== null && !empty($ours[$qtyKey]) ? round(((float)$invQty - (float)$ours[$qtyKey]) / (float)$ours[$qtyKey] * 100, 2) : null,
            'eur'            => isset($inv['amount_eur']) ? round((float)$inv['amount_eur'] - $ours['total'], 2) : null,
            'eur_pct'        => isset($inv['amount_eur']) && $ours['total'] != 0 ? round(((float)$inv['amount_eur'] - $ours['total']) / $ours['total'] * 100, 2) : null,
        ];
        $qtyOk = $delta[$qtyKey . '_pct'] === null || abs($delta[$qtyKey . '_pct']) <= self::OK_PCT;
        // v3.15.1 (#154) — Teilmengen rechnen auch ohne eigene Ablesung; ohne jede Messung ist die Menge aber ungeprüft
        if (!empty($parts['used']) && empty($ours[$qtyKey])) $qtyOk = false;
        $eurOk = $delta['eur'] === null || abs($delta['eur']) <= self::OK_EUR || ($delta['eur_pct'] !== null && abs($delta['eur_pct']) <= self::OK_PCT);
        $reasons = [];
        // v3.7.0 (treffsicher) — Einstufung, nicht Rechnung: Die Zeilen bleiben, wie
        // billBreakdown() sie liefert; geändert ist nur, was als Grund zählt.
        //  - Geschätzt ist ein Stand nur an den beiden Rändern des Zeitraums.
        //    Innen (Preis- und Brennwertstichtage) schätzt auch der Versorger,
        //    und die Summe hängt dort nicht am Stand. Bis v3.6 zählte jede Zeile.
        //  - Eine Ablesung am letzten Tag (bzw. am Tag vor dem ersten) ist ein
        //    Grenzstand wie auf der Rechnung, keine Schätzung; der eine Tag danach
        //    ohne Ablesung ist dann auch keine Lücke.
        $bounds = $this->boundaries($utility, $meter, (string)$b['period_from'], $cut ? date('Y-m-d', (int)strtotime("$endOn -1 day")) : (string)$b['period_to'], $bdQty['rows']);
        if ($bounds['estimated']) $reasons['estimated_reading_at_boundary'] = true;
        foreach ($bd['rows'] as $r) {
            if (str_contains((string)($r['reason'] ?? ''), 'price')) $reasons['price_change_inside'] = true;
        }
        // v3.15.0 (E15) — mit Teilmengen kommt die Aufteilung am Preiswechsel aus der Rechnung, nicht aus der Schätzung
        foreach ($parts['reasons'] ?? [] as $r) $reasons[$r] = true;
        if (!empty($parts['used'])) unset($reasons['price_change_inside']);
        //  - Gas: Ein Wechsel von Brennwert oder Zustandszahl ist kein Grund, wenn
        //    die Stichtag-Liste ihn genauso kennt wie die Rechnung (`factors`, aus
        //    dem Posteingang); sonst beide Werte. Ohne Angaben der Rechnung bleibt
        //    der Hinweis wie bisher.
        $factors = $utility === 'gas' ? $this->factorCheck($b, $bd['rows']) : ['inside' => false, 'known' => false, 'mismatches' => []];
        if ($factors['mismatches'] !== []) $reasons['factor_mismatch'] = true;
        elseif ($factors['inside'] && !$factors['known']) $reasons['factor_change_inside'] = true;
        if ($items != 0) $reasons['items_not_modelled'] = true;
        if (!empty($bd['totals']['price_missing'])) $reasons['price_missing'] = true;
        // v3.12.0 — ein Abschnitt mit fallendem Stand ist keine fehlende Ablesung: eigener Grund
        $falls = (int)($bdQty['totals']['decreases'] ?? 0);
        if ($falls > 0) $reasons['decrease'] = true;
        if ((int)($bdQty['totals']['gaps'] ?? 0) - $falls - $bounds['trailing_gap'] > 0) $reasons['gaps'] = true;
        //  - Ohne Preise ist der Betrag nicht nachzurechnen: eigenes Urteil
        //    `no_prices` mit den Abschnitten, in denen sie fehlen (Sprung zum
        //    Vertrag). Eine abweichende Menge bleibt „prüfen“.
        $verdict = null;
        if ($invQty !== null || isset($inv['amount_eur'])) {
            $verdict = !$qtyOk ? 'check' : (isset($inv['amount_eur']) && !empty($bd['totals']['price_missing']) ? 'no_prices' : ($eurOk ? 'ok' : 'check'));
        }
        // v3.15.0 (E42) — ein Preis oder eine Rechenprobe einer Teilmenge, die nicht passt, ist ein Grund
        // (`part_price_differs`, `part_amount_differs`), kein eigenes Urteil: Das Urteil folgt der Summe (1 % / 2 €)
        return [
            'bill_id' => $b['id'], 'utility' => $utility, 'meter_id' => $b['meter_id'],
            'group_id' => !empty($meter['is_group']) ? (string)$meter['id'] : null,   // v3.1.0 (H6) — verglichen mit der Gruppe
            'period_from' => $b['period_from'], 'period_to' => $b['period_to'],
            'ours' => $ours, 'invoice' => $inv, 'delta' => $delta,
            'verdict' => $verdict,
            'reasons' => array_keys($reasons),
            // v3.7.0 (treffsicher) — additiv: Ableseart an den Rändern, fehlende Preise, Brennwert laut Rechnung gegen die Liste
            'boundaries' => ['start' => $bounds['start'], 'end' => $bounds['end']],
            'price_missing_at' => $this->priceMissingAt($utility, $bd['rows']),
            'factor_mismatches' => $factors['mismatches'],
            'rows' => $bd['rows'],
        ] + ($parts !== null ? ['quantity_parts' => $parts['out']] : []);   // v3.15.0 (E15) — nur mit Teilmengen
    }

    /** v3.15.0 (E15) — Preis gleich: höchstens 0,01 ct je kWh Abstand (brutto aus netto mit Satz, Rundung des Vertrags). */
    private const PART_PRICE_TOL_CT = 0.01;
    /** v3.15.0 (E15) — Rechenprobe Menge × Preis = Betrag: 2 Cent, dazu ein halber Schritt der zweiten Stelle des Preises je kWh. */
    private const PART_AMOUNT_TOL_EUR = 0.02;
    private const PART_PRICE_STEP_CT = 0.005;

    /**
     * v3.15.0 (E15) — Teilmengen der Rechnung (`quantity_parts`) gegen die eigene Rechnung, je Teil:
     *   - Preis laut Rechnung (brutto; netto nur mit Steuersatz) gegen den Arbeitspreis des Vertrags in diesem Teil
     *     (`price_ok`); wechselt der Vertragspreis im Teil, das Mittel der eigenen Abschnitte und kein Vergleich
     *     (`contract_ct_mixed`, `price_ok` null); v3.15.1 (#154) ohne eine eigene Menge in diesem Teil der Preis aus dem
     *     Vertrag, wenn es über alle Tage derselbe ist (unmeasuredPrice),
     *   - Rechenprobe Menge × Preis = Betrag in der Basis der Zeile (`amount_ok`),
     *   - nachgerechnet: Menge der Rechnung × Preis des Vertrags (`ours_amount_eur`),
     *   - daneben die eigene Schätzung aus den Ablesungen über die Tage des Teils (`estimate_kwh`, billBreakdown: dieselbe
     *     Aufteilung wie Saldo und Abrechnungsjahr).
     * Decken die Teile den Zeitraum lückenlos und ohne Überschneidung (`covers`) und hat jeder einen Preis, rechnet ihre
     * Summe den Arbeitspreis (`used`). Eine Preisabweichung oder eine Rechenprobe, die nicht aufgeht, ist ein Grund
     * (E42: das Urteil folgt der Summe). Für Arten, die in kWh abrechnen, und Wasser je Sparte (E41, waterPartsCheck);
     * ohne Teilmengen null (die Ausgabe bleibt, wie sie war).
     *
     * @param array<string,mixed> $bill
     * @param array<string,mixed> $meter Zähler bzw. Gruppe, wie compare() ihn nachrechnet
     * @param float|null $oursQty eigene Menge über den Zeitraum (bis `end_reading_on`)
     * @param list<array<string,mixed>> $billRows Abschnitte der eigenen Rechnung über den Zeitraum (billBreakdown)
     * @return array{covers: bool, used: bool, energy_cost: ?float, reasons: list<string>, out: array<string,mixed>}|null
     */
    private function partsCheck(string $utility, array $bill, array $meter, ?float $oursQty, array $billRows = []): ?array
    {
        if ($utility === 'wasser') return $this->waterPartsCheck($bill, $meter, $oursQty, $billRows);
        if ((Utilities::get($utility)['consumption_unit'] ?? null) !== 'kWh') return null;
        $parts = array_values(array_filter((array)($bill['quantity_parts'] ?? []), fn($p) => is_array($p)
            && Dates::isIsoDate($p['from'] ?? null) && Dates::isIsoDate($p['to'] ?? null) && $p['from'] <= $p['to'] && is_numeric($p['kwh'] ?? null)));
        if ($parts === []) return null;
        usort($parts, fn($a, $b) => strcmp((string)$a['from'], (string)$b['from']));
        $next = fn(string $d): string => date('Y-m-d', (int)strtotime("$d +1 day"));
        $covers = (string)$parts[0]['from'] === (string)$bill['period_from'] && (string)$parts[count($parts) - 1]['to'] === (string)$bill['period_to'];
        for ($i = 1; $i < count($parts); $i++) $covers = $covers && (string)$parts[$i]['from'] === $next((string)$parts[$i - 1]['to']);
        $rows = []; $energy = 0.0; $priced = true; $sum = 0.0; $priceOff = false; $amountOff = false;
        foreach ($parts as $p) {
            $pf = (string)$p['from']; $pt = (string)$p['to'];
            $kwh = (float)$p['kwh'];
            $sum += $kwh;
            $own = $this->consumption->billBreakdown($utility, $meter, $pf, $next($pt));
            $cts = [];
            foreach ($own['rows'] as $r) if (($r['kwh'] ?? null) !== null && ($r['ct_per_kwh'] ?? null) !== null) $cts[(string)round((float)$r['ct_per_kwh'], 4)] = (float)$r['ct_per_kwh'];
            $measured = array_filter($own['rows'], fn($r) => ($r['kwh'] ?? null) !== null) !== [];
            if (!$measured) $cts = array_filter([self::unmeasuredPrice(array_map(fn($r) => $r['ct_per_kwh'] ?? null, $own['rows']))], fn($v) => $v !== null);
            $mixed = count($cts) > 1;
            $ownKwh = (float)($own['totals']['kwh'] ?? 0);
            $ownCost = !empty($own['totals']['price_missing']) ? null : ($own['totals']['energy_cost'] ?? null);
            $contractCt = $mixed ? ($ownCost !== null && $ownKwh > 0 ? $ownCost / $ownKwh * 100 : null) : ($cts === [] ? null : array_values($cts)[0]);
            if (!empty($own['totals']['price_missing']) && !$mixed) $contractCt = null;
            if ($contractCt !== null) $contractCt = round($contractCt, 4);   // der gezeigte Preis rechnet den Betrag
            // wie gedruckt; netto nur mit gelesenem Satz in brutto (die App führt Bruttopreise), ohne Basis brutto
            $ct = is_numeric($p['ct_per_kwh'] ?? null) ? (float)$p['ct_per_kwh'] : null;
            $amount = is_numeric($p['amount_eur'] ?? null) ? (float)$p['amount_eur'] : null;
            $basis = in_array($p['basis'] ?? null, self::PRICE_BASES, true) ? (string)$p['basis'] : null;
            $vat = is_numeric($p['vat_pct'] ?? null) ? (float)$p['vat_pct'] : null;
            $factor = $basis === 'net' ? ($vat !== null ? 1 + $vat / 100 : null) : 1.0;
            $grossCt = $ct !== null && $factor !== null ? round($ct * $factor, 4) : null;
            $priceOk = $grossCt !== null && $contractCt !== null && !$mixed ? abs($grossCt - $contractCt) <= self::PART_PRICE_TOL_CT : null;
            $amountOk = $ct !== null && $amount !== null
                ? abs($kwh * $ct / 100 - $amount) <= self::PART_AMOUNT_TOL_EUR + $kwh * self::PART_PRICE_STEP_CT / 100 : null;
            $oursAmount = $contractCt !== null ? round($kwh * $contractCt / 100, 2) : null;
            if ($oursAmount === null) $priced = false; else $energy += $oursAmount;
            $priceOff = $priceOff || $priceOk === false;
            $amountOff = $amountOff || $amountOk === false;
            $rows[] = [
                'from' => $pf, 'to' => $pt, 'days' => (int)round((strtotime("$pt 12:00") - strtotime("$pf 12:00")) / 86400) + 1,
                'kwh' => $kwh, 'ct_per_kwh' => $ct, 'amount_eur' => $amount, 'basis' => $basis, 'vat_pct' => $vat,
                'gross_ct' => $grossCt, 'gross_amount_eur' => $amount !== null && $factor !== null ? round($amount * $factor, 4) : null,
                'contract_ct' => $contractCt, 'contract_ct_mixed' => $mixed,
                'ours_amount_eur' => $oursAmount,
                'estimate_kwh' => $measured ? ($own['totals']['kwh'] ?? null) : null,   // v3.15.1 (#154) — ohne eigene Menge keine 0
                'price_ok' => $priceOk, 'amount_ok' => $amountOk,
            ];
        }
        $used = $covers && $priced;
        $inv = (array)($bill['invoice'] ?? []);
        $reasons = [];
        if ($used) $reasons[] = 'quantity_parts';
        if (!$covers) $reasons[] = 'parts_incomplete';
        if ($priceOff) $reasons[] = 'part_price_differs';
        if ($amountOff) $reasons[] = 'part_amount_differs';
        return ['covers' => $covers, 'used' => $used, 'energy_cost' => $used ? round($energy, 2) : null, 'reasons' => $reasons,
                'out' => ['covers' => $covers, 'used' => $used, 'sum_kwh' => round($sum, 4),
                          'invoice_kwh' => is_numeric($inv['energy_kwh'] ?? null) ? (float)$inv['energy_kwh'] : null,
                          'ours_kwh' => $oursQty, 'parts' => $rows]];
    }

    /**
     * v3.15.1 (#154) — Arbeitspreis des Vertrags für einen Teil der Rechnung, in dem kein Abschnitt eine eigene Menge hat (noch nicht
     * wieder abgelesen oder erst später begonnen): der Preis der Abschnitte, wenn jeder einen hat und es derselbe ist. Bei zwei
     * Preisen fehlt die Menge für das Mittel, null. Bis v3.15.0 galt der Preis dann als fehlend, obwohl er im Vertrag steht.
     *
     * @param list<?float> $prices Preis je Abschnitt (ct)
     */
    private static function unmeasuredPrice(array $prices): ?float
    {
        if ($prices === [] || in_array(null, $prices, true)) return null;
        return count(array_unique(array_map(fn($p) => (string)round((float)$p, 4), $prices))) === 1 ? (float)$prices[0] : null;
    }

    /**
     * v3.15.0 (E15) — die eigene Rechnung mit den Teilmengen: Arbeitspreis aus den Teilen, die eigene Aufteilung als
     * Schätzung daneben (`energy_cost_estimate`), die Summe entsprechend.
     *
     * @param array<string,mixed> $ours
     * @return array<string,mixed>
     */
    private static function withParts(array $ours, float $energy): array
    {
        $ours['total'] = round((float)$ours['total'] - (float)$ours['energy_cost'] + $energy, 2);
        $ours['energy_cost_estimate'] = $ours['energy_cost'];
        $ours['energy_cost'] = round($energy, 2);
        return $ours;
    }

    /**
     * v3.15.0 (E41) — Rechenprobe bei Wasser: Der Preis steht in € je m³ auf der Rechnung, oft mit zwei Stellen; ihr halber
     * Schritt ist 0,5 ct je m³ (bei Gas und Strom PART_PRICE_STEP_CT, Preis in ct je kWh).
     */
    private const PART_WATER_PRICE_STEP_CT = 0.5;

    /**
     * v3.15.0 (E41) — Teilmengen einer Wasserrechnung je Sparte gegen die eigene Rechnung, wie partsCheck():
     *   - Preis laut Rechnung (brutto; netto nur mit Satz, der je Sparte verschieden ist) gegen den Arbeitspreis der Sparte
     *     im Vertrag an den Tagen des Teils (`price_ok`, 0,01 ct je m³); wechselt er im Teil, das Mittel nach Menge und
     *     kein Vergleich (`contract_ct_mixed`),
     *   - Rechenprobe Menge × Preis = Betrag (`amount_ok`, 2 Cent plus PART_WATER_PRICE_STEP_CT je m³),
     *   - nachgerechnet: Menge der Rechnung × Preis des Vertrags (`ours_amount_eur`),
     *   - daneben, was die eigenen Stände über die Tage des Teils sagen (`estimate_m3`, billBreakdown: nach Tagen geteilt,
     *     „zeitanteilig“ wie § 24 Abs. 2 AVBWasserV; Schmutzwasser nach seiner Basis im Vertrag).
     * Gerechnet wird je Abschnitt von billBreakdown (er endet an jedem Preisstichtag des Vertrags, die Preise gelten ab
     * seinem ersten Tag, ContractService::priceDate), mit seinem Vertrag.
     * Mit den Teilmengen rechnet der Arbeitspreis nur, wenn jede Sparte, die die eigene Rechnung im Zeitraum bepreist, Teile
     * hat, jede Sparte den Zeitraum lückenlos deckt (`covers`) und jeder Teil einen Preis im Vertrag hat (`used`). Fehlt
     * eine Sparte, sagt es der Grund `parts_section_missing` (`missing_sections`), eine Lücke `parts_incomplete`.
     * `sum_m3` ist die Summe der Teile Trinkwasser (vergleichbar mit der Messung und `invoice.volume_m3`).
     *
     * @param array<string,mixed> $bill
     * @param array<string,mixed> $meter
     * @param list<array<string,mixed>> $billRows
     * @return array{covers: bool, used: bool, energy_cost: ?float, reasons: list<string>, out: array<string,mixed>}|null
     */
    private function waterPartsCheck(array $bill, array $meter, ?float $oursM3, array $billRows): ?array
    {
        $rank = array_flip(self::WATER_PART_SECTIONS);
        $parts = array_values(array_filter((array)($bill['quantity_parts'] ?? []), fn($p) => is_array($p) && isset($rank[(string)($p['section'] ?? '')])
            && Dates::isIsoDate($p['from'] ?? null) && Dates::isIsoDate($p['to'] ?? null) && $p['from'] <= $p['to'] && is_numeric($p['m3'] ?? null)));
        if ($parts === []) return null;
        usort($parts, fn($a, $b) => [$rank[$a['section']], $a['from']] <=> [$rank[$b['section']], $b['from']]);
        $dayAfter = fn(string $d): string => date('Y-m-d', (int)strtotime("$d +1 day"));
        $contracts = array_column(array_filter($this->contracts->list('wasser'), 'is_array'), null, 'id');
        $bySection = [];
        foreach ($parts as $p) $bySection[(string)$p['section']][] = $p;
        $gap = false;
        foreach ($bySection as $list) {
            $whole = (string)$list[0]['from'] === (string)$bill['period_from'] && (string)$list[count($list) - 1]['to'] === (string)$bill['period_to'];
            for ($i = 1, $n = count($list); $i < $n; $i++) $whole = $whole && (string)$list[$i]['from'] === $dayAfter((string)$list[$i - 1]['to']);
            $gap = $gap || !$whole;
        }
        $missing = array_values(array_filter(self::WATER_PART_SECTIONS, function (string $s) use ($bySection, $billRows, $contracts): bool {
            if (isset($bySection[$s])) return false;
            $sec = self::waterSectionCost($s, $billRows, $contracts, $this->contracts);
            if ($sec['m3'] === null && $sec['priced']) return true;   // v3.15.1 (#154) — nichts gemessen, aber im Vertrag bepreist
            // Trinkwasser rechnet die eigene Rechnung auch ohne Preis im Vertrag (Preis je Ablesung) oder meldet ihn als
            // fehlend: mit gemessener Menge braucht es immer seine Teilmengen; Schmutzwasser nur, wenn der Vertrag es bepreist
            return $sec['cost'] > 0 || ($s === 'trinkwasser' && ($sec['m3'] ?? 0.0) > 0);
        }));
        $covers = !$gap && $missing === [];
        $rows = []; $energy = 0.0; $priced = true; $twSum = null; $priceOff = false; $amountOff = false; $windows = [];
        foreach ($parts as $p) {
            $s = (string)$p['section'];
            $pf = (string)$p['from']; $pt = (string)$p['to'];
            $m3 = (float)$p['m3'];
            if ($s === 'trinkwasser') $twSum = ($twSum ?? 0.0) + $m3;
            $own = $windows["$pf|$pt"] ??= $this->consumption->billBreakdown('wasser', $meter, $pf, $dayAfter($pt));
            $sec = self::waterSectionCost($s, $own['rows'], $contracts, $this->contracts);
            $contract = $sec['ct'] !== null ? round($sec['ct'], 4) : null;   // der gezeigte Preis rechnet den Betrag
            $ct = is_numeric($p['ct_per_m3'] ?? null) ? (float)$p['ct_per_m3'] : null;
            $amount = is_numeric($p['amount_eur'] ?? null) ? (float)$p['amount_eur'] : null;
            $basis = in_array($p['basis'] ?? null, self::PRICE_BASES, true) ? (string)$p['basis'] : null;
            $vat = is_numeric($p['vat_pct'] ?? null) ? (float)$p['vat_pct'] : null;
            // wie gedruckt; netto nur mit Satz in brutto (der Vertrag führt Bruttopreise), ohne Basis brutto
            $toGross = $basis !== 'net' ? 1.0 : ($vat === null ? null : 1 + $vat / 100);
            $grossCt = $ct === null || $toGross === null ? null : round($ct * $toGross, 4);
            $priceOk = $grossCt === null || $contract === null || $sec['mixed'] ? null : abs($grossCt - $contract) <= self::PART_PRICE_TOL_CT;
            $amountOk = $ct === null || $amount === null ? null
                : abs($m3 * $ct / 100 - $amount) <= self::PART_AMOUNT_TOL_EUR + $m3 * self::PART_WATER_PRICE_STEP_CT / 100;
            $recalc = $contract === null ? null : round($m3 * $contract / 100, 2);
            $priced = $priced && $recalc !== null;
            $energy += $recalc ?? 0.0;
            $priceOff = $priceOff || $priceOk === false;
            $amountOff = $amountOff || $amountOk === false;
            $rows[] = [
                'section' => $s, 'from' => $pf, 'to' => $pt, 'days' => (int)round((strtotime("$pt 12:00") - strtotime("$pf 12:00")) / 86400) + 1,
                'm3' => $m3, 'ct_per_m3' => $ct, 'amount_eur' => $amount, 'basis' => $basis, 'vat_pct' => $vat,
                'gross_ct' => $grossCt, 'gross_amount_eur' => $amount === null || $toGross === null ? null : round($amount * $toGross, 4),
                'contract_ct' => $contract, 'contract_ct_mixed' => $sec['mixed'],
                'ours_amount_eur' => $recalc,
                // Trinkwasser: die Menge der eigenen Rechnung über die Tage des Teils, Schmutzwasser nach seiner Basis
                'estimate_m3' => $s === 'trinkwasser' && $sec['m3'] !== null ? ($own['totals']['m3'] ?? null) : $sec['m3'],
                'price_ok' => $priceOk, 'amount_ok' => $amountOk,
            ];
        }
        $used = $covers && $priced;
        $reasons = array_keys(array_filter(['quantity_parts' => $used, 'parts_incomplete' => $gap, 'parts_section_missing' => $missing !== [],
            'part_price_differs' => $priceOff, 'part_amount_differs' => $amountOff]));
        $inv = (array)($bill['invoice'] ?? []);
        return ['covers' => $covers, 'used' => $used, 'energy_cost' => $used ? round($energy, 2) : null, 'reasons' => $reasons,
                'out' => ['covers' => $covers, 'used' => $used, 'missing_sections' => $missing, 'sum_m3' => $twSum === null ? null : round($twSum, 4),
                          'invoice_m3' => is_numeric($inv['volume_m3'] ?? null) ? (float)$inv['volume_m3'] : null,
                          'ours_m3' => $oursM3, 'parts' => $rows]];
    }

    /**
     * v3.15.0 (E41) — Arbeitspreis einer Sparte über Abschnitte von billBreakdown (Wasser): je Abschnitt der Preis seines
     * Vertrags an seinem ersten Tag (`ct_per_m3` des Blocks `trinkwasser` bzw. `schmutzwasser`), gewichtet mit der Menge
     * der Sparte im Abschnitt (`tw_m3`, `sw_m3`). Zählen nur Abschnitte mit Menge, wie bei Gas und Strom. Ein Preis: `ct`;
     * mehrere: das Mittel nach Menge und `mixed`; fehlt einer: `ct` null. `cost` in ct (Menge × Preis), `m3` die Menge
     * der Sparte (null, wenn unbekannt). v3.15.1 (#154) — hat kein Abschnitt eine Menge, ist `ct` der eine Preis des Vertrags
     * (unmeasuredPrice); `cost` bleibt 0. `priced`: Der Vertrag nennt für die Sparte einen Preis.
     *
     * @param list<array<string,mixed>> $rows
     * @param array<string,array<string,mixed>> $contracts Wasserverträge nach ID
     * @return array{ct: ?float, mixed: bool, cost: float, m3: ?float, priced: bool}
     */
    private static function waterSectionCost(string $section, array $rows, array $contracts, ContractService $cs): array
    {
        $qtyKey = $section === 'trinkwasser' ? 'tw_m3' : 'sw_m3';
        $prices = []; $cost = 0.0; $m3 = null; $missing = false; $open = [];
        foreach ($rows as $r) {
            $q = $r[$qtyKey] ?? null;
            $c = $contracts[(string)($r['contract_id'] ?? '')] ?? null;
            $price = $c === null ? null : $cs->valueOnDate((array)($c[$section]['working_prices'] ?? []), 'ct_per_m3', (string)$r['from']);
            if ($q === null) { $open[] = $price; continue; }
            $m3 = ($m3 ?? 0.0) + (float)$q;
            if ($price === null) { $missing = true; continue; }
            $prices[(string)round($price, 4)] = $price;
            $cost += (float)$q * $price;
        }
        $mixed = count($prices) > 1;
        $ct = match (true) {
            $m3 === null => self::unmeasuredPrice($open),
            $missing, $prices === [] => null,
            $mixed => $m3 > 0 ? $cost / $m3 : null,
            default => array_values($prices)[0],
        };
        return ['ct' => $ct, 'mixed' => $mixed, 'cost' => $cost, 'm3' => $m3 === null ? null : round($m3, 2),
                'priced' => array_filter([...$prices, ...$open], fn($p) => (float)$p > 0) !== []];
    }

    /**
     * v3.7.0 (treffsicher) — Ableseart an den Rändern des Zeitraums: am ersten
     * Tag (Beginn) und am Tag nach dem letzten (Ende, `period_to` ist
     * einschließlich).
     *
     *   reading           Ablesung genau dort
     *   reading_adjacent  Ablesung am Tag davor (Beginn) bzw. am letzten Tag
     *                     (Ende) — der Grenzstand der Rechnung: Sie nennt den
     *                     Stand am letzten Tag ihres Zeitraums, die Prüfung
     *                     rechnet bis zum Folgetag
     *   reading_estimated als geschätzt erfasst
     *   interpolated      kein Stand in der Nähe, zwischen Ablesungen gerechnet
     *   null              keine Ablesung davor bzw. danach (Lücke)
     *
     * Bei einer Gruppe je Mitglied, gemeldet wird das schwächste.
     * `trailing_gap`: Abschnitte, die nur der eine Tag nach einem Grenzstand am
     * letzten Tag sind und deshalb keine Menge haben (keine echte Lücke).
     *
     * @param list<array<string,mixed>> $rows
     * @return array{start: ?string, end: ?string, estimated: bool, trailing_gap: int}
     */
    private function boundaries(string $utility, array $meter, string $from, string $to, array $rows): array
    {
        $group = !empty($meter['is_group']);
        $members = $group ? $this->meters->groupSumMembers($utility, (string)$meter['id']) : [$meter];
        $before = date('Y-m-d', (int)strtotime("$from -1 day"));
        $toExcl = date('Y-m-d', (int)strtotime("$to +1 day"));
        $qty = in_array($utility, ['gas', 'wasser'], true) ? 'm3' : 'kwh';
        $rank = fn(?string $k): int => ['reading' => 0, 'reading_adjacent' => 1, 'reading_estimated' => 3, 'interpolated' => 4][$k ?? ''] ?? 2;
        $out = ['start' => null, 'end' => null, 'estimated' => false, 'trailing_gap' => 0];
        $seen = false;
        foreach ($members as $m) {
            $mid = (string)($m['id'] ?? '');
            $mine = $group ? array_values(array_filter($rows, fn($r) => (string)($r['meter_id'] ?? '') === $mid)) : $rows;
            if ($mine === []) continue;
            $k = $this->consumption->readingKindsOn($utility, $m, [$before, $from, $to, $toExcl]);
            $first = $mine[0];
            $last = $mine[count($mine) - 1];
            $s = $k[$from] ?? (isset($k[$before]) ? ($k[$before] === 'reading' ? 'reading_adjacent' : $k[$before]) : ($first['counter_from_kind'] ?? null));
            $e = $k[$toExcl] ?? (isset($k[$to]) ? ($k[$to] === 'reading' ? 'reading_adjacent' : $k[$to]) : ($last['counter_to_kind'] ?? null));
            if ($e === 'reading_adjacent' && (string)($last['from'] ?? '') === $to && ($last[$qty] ?? null) === null) $out['trailing_gap']++;
            foreach (['start' => $s, 'end' => $e] as $side => $kind) {
                if (in_array($kind, ['reading_estimated', 'interpolated'], true)) $out['estimated'] = true;
                if (!$seen || $rank($kind) > $rank($out[$side])) $out[$side] = $kind;
            }
            $seen = true;
        }
        return $out;
    }

    /**
     * v3.7.0 (treffsicher) — Gas: Brennwert und Zustandszahl laut Rechnung
     * (`factors` an der Rechnung) gegen die Stichtag-Liste, an jedem Tag, an
     * dem eine der beiden wechselt. `inside`: Die Liste wechselt im Zeitraum.
     * `known`: Die Rechnung nennt ihre Werte.
     *
     * @param list<array<string,mixed>> $rows
     * @return array{inside: bool, known: bool, mismatches: list<array<string,mixed>>}
     */
    private function factorCheck(array $bill, array $rows): array
    {
        $from = (string)$bill['period_from'];
        $to = (string)$bill['period_to'];
        $inside = false;
        $dates = [$from => true];
        foreach ($rows as $r) {
            if (!str_contains((string)($r['reason'] ?? ''), 'factor')) continue;
            $inside = true;
            $dates[(string)$r['from']] = true;
        }
        $inv = array_values(array_filter((array)($bill['factors'] ?? []), fn($f) => is_array($f) && Dates::isIsoDate($f['from'] ?? null)
            && is_numeric($f['zustandszahl'] ?? null) && is_numeric($f['brennwert'] ?? null)));
        if ($inv === []) return ['inside' => $inside, 'known' => false, 'mismatches' => []];
        usort($inv, fn($a, $b) => strcmp((string)$a['from'], (string)$b['from']));
        foreach ($inv as $f) if ($f['from'] > $from && $f['from'] <= $to) $dates[(string)$f['from']] = true;
        ksort($dates);
        $mismatches = [];
        foreach (array_keys($dates) as $d) {
            $i = $inv[0];   // vor dem ersten Eintrag der Rechnung: dessen Werte
            foreach ($inv as $f) if ((string)$f['from'] <= $d) $i = $f;
            $row = null;
            foreach ($rows as $r) if ((string)$r['from'] <= $d && $d < (string)$r['to']) { $row = $r; break; }
            if ($row === null) continue;
            $z = (float)$i['zustandszahl']; $hs = (float)$i['brennwert'];
            $same = $row['zustandszahl'] !== null && $row['brennwert'] !== null
                ? abs((float)$row['zustandszahl'] - $z) < 0.00005 && abs((float)$row['brennwert'] - $hs) < 0.0005
                : abs((float)$row['kwh_per_m3'] - $z * $hs) < 0.0005 * max(1.0, $z * $hs);
            if ($same) continue;
            $mismatches[] = ['from' => (string)$d,
                'invoice' => ['zustandszahl' => $z, 'brennwert' => $hs, 'kwh_per_m3' => round($z * $hs, 4)],
                'list' => ['zustandszahl' => $row['zustandszahl'], 'brennwert' => $row['brennwert'], 'kwh_per_m3' => $row['kwh_per_m3']]];
        }
        return ['inside' => $inside, 'known' => true, 'mismatches' => $mismatches];
    }

    /**
     * v3.7.0 (treffsicher) — Wo fehlt ein Preis? Zusammenhängende Abschnitte mit
     * Menge, aber ohne Verbrauchskosten, je Vertrag (null: kein Vertrag) und
     * Zähler (Gruppe), `to` einschließlich.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function priceMissingAt(string $utility, array $rows): array
    {
        $qty = $utility === 'wasser' ? 'm3' : 'kwh';
        $out = [];
        foreach ($rows as $r) {
            if (($r[$qty] ?? null) === null || ($r['energy_cost'] ?? null) !== null) continue;
            $cid = isset($r['contract_id']) ? (string)$r['contract_id'] : null;
            $mid = isset($r['meter_id']) ? (string)$r['meter_id'] : null;
            $n = count($out) - 1;
            if ($n >= 0 && $out[$n]['contract_id'] === $cid && $out[$n]['meter_id'] === $mid && $out[$n]['to_excl'] === (string)$r['from']) {
                $out[$n]['to_excl'] = (string)$r['to'];
                continue;
            }
            $out[] = ['from' => (string)$r['from'], 'to_excl' => (string)$r['to'], 'contract_id' => $cid, 'meter_id' => $mid];
        }
        return array_map(function (array $x) use ($utility): array {
            $c = $x['contract_id'] !== null ? $this->contracts->get($utility, $x['contract_id']) : null;
            return array_filter(['from' => $x['from'], 'to' => date('Y-m-d', (int)strtotime($x['to_excl'] . ' -1 day')),
                'contract_id' => $x['contract_id'], 'provider' => $c !== null ? (string)($c['provider'] ?? '') : null,
                'meter_id' => $x['meter_id']], fn($v) => $v !== null) + ['contract_id' => null];
        }, $out);
    }

    /**
     * Ergebnis der Rechnung als Sonderzahlung im Vertrag (F1003): Nachzahlung
     * oder Rückzahlung „ohne Auswirkung" auf den Abschlag. Einmal je Rechnung —
     * für Gas, Strom, Wasser und Fernwärme (Utilities::hasSpecialPayments
     * deckt sich mit supportsBillCheck).
     *
     * @return array<string,mixed> die Rechnung mit special_payment_id
     */
    public function book(string $utility, string $id): array
    {
        $b = $this->get($utility, $id);
        if (!empty($b['special_payment_id'])) return $b;
        $result = $b['invoice']['result_eur'] ?? null;
        if (!is_numeric($result) || (float)$result == 0.0) {
            throw new LocalizedException('errors.bill.noResult', [], 'bill without result');
        }
        $date = (string)($b['issued_on'] ?? '') ?: date('Y-m-d', (int)strtotime((string)$b['period_to'] . ' +1 day'));
        $contract = !empty($b['contract_id']) ? $this->contracts->get($utility, (string)$b['contract_id']) : null;
        $contract ??= $this->contractFor($utility, (string)$b['meter_id'], (string)$b['period_from'], (string)$b['period_to']);
        if ($contract === null) {
            throw new LocalizedException('errors.bill.noContract',
                ['from' => $this->i18n->date((string)$b['period_from']), 'to' => $this->i18n->date((string)$b['period_to'])], 'bill without contract');
        }
        $spId = 'sp_' . bin2hex(random_bytes(5));
        $payments = (array)($contract['special_payments'] ?? []);
        $payments[] = ['id' => $spId, 'date' => $date, 'kind' => (float)$result > 0 ? 'nachzahlung_ohne' : 'rueckzahlung_ohne',
                       'amount_eur' => abs((float)$result), 'note' => $this->i18n->t('billCheck.bookNote', ['from' => $this->i18n->date((string)$b['period_from']), 'to' => $this->i18n->date((string)$b['period_to'])])];
        $saved = $this->contracts->update($utility, (string)$contract['id'], ['special_payments' => $payments]);
        // v3.5.0 (GitHub #34) — nie „gebucht“ melden, wenn der Vertrag die
        // Zahlung nicht übernommen hat (bis v3.4 bei jeder Wasserrechnung)
        if (!in_array($spId, array_column((array)($saved['special_payments'] ?? []), 'id'), true)) {
            throw new \LogicException("special payment not stored in contract ($utility)");
        }
        return $this->update($utility, $id, ['special_payment_id' => $spId, 'contract_id' => (string)$contract['id']]);
    }

    /**
     * v3.10.0 — Rechnungskorrektur: Die Buchung folgt dem neuen Ergebnis der Rechnung. Die bisherige
     * Sonderzahlung (`special_payment_id`) verschwindet aus ihrem Vertrag, danach bucht book() das
     * Ergebnis neu; ist es 0 €, bleibt die Rechnung ungebucht. Hat jemand die Sonderzahlung schon
     * entfernt, wird nur neu gebucht.
     *
     * @return array<string,mixed> die Rechnung
     */
    public function rebook(string $utility, string $id): array
    {
        $b = $this->get($utility, $id);
        $spId = (string)($b['special_payment_id'] ?? '');
        if ($spId !== '' && !empty($b['contract_id']) && ($c = $this->contracts->get($utility, (string)$b['contract_id'])) !== null) {
            $all = (array)($c['special_payments'] ?? []);
            $kept = array_values(array_filter($all, fn($sp) => (string)($sp['id'] ?? '') !== $spId));
            if (count($kept) !== count($all)) $this->contracts->update($utility, (string)$c['id'], ['special_payments' => $kept]);
        }
        $b = $this->update($utility, $id, ['special_payment_id' => null]);
        $result = $b['invoice']['result_eur'] ?? null;
        return is_numeric($result) && (float)$result != 0.0 ? $this->book($utility, $id) : $b;
    }

    /**
     * v3.7.0 (treffsicher) — Der Vertrag einer Rechnung, wenn sie keinen nennt:
     *   1. der Vertrag, der am letzten Tag des Zeitraums gilt
     *      (ContractService::resolveForDate, also auch ein weiterlaufender),
     *      wenn er mehr als die Hälfte der Tage abrechnet;
     *   2. sonst der, der mehr als die Hälfte der Tage abrechnet — etwa der
     *      alte Vertrag einer Schlussrechnung, die einen Tag über sein Ende
     *      reicht, während am letzten Tag schon der neue Versorger liefert;
     *   3. sonst der am letzten Tag (z. B. drei Tarife nacheinander);
     *   4. sonst keiner: Die Buchung wird abgelehnt.
     * Bis v3.6 nahm book() ohne Vertrag am Periodenende den jüngsten Vertrag
     * des Zählers — oft einen, der den Zeitraum gar nicht berührt.
     *
     * Abgerechnet wird je Tag wie im Saldo (ContractService::segmentsBetween);
     * Gruppenverträge (#17) zählen mit, Schattenverträge nicht. `$accept`
     * schränkt die Verträge ein (der Posteingang: nur desselben Versorgers).
     *
     * @param (callable(array<string,mixed>): bool)|null $accept
     * @return array<string,mixed>|null
     */
    public function contractFor(string $utility, string $meterId, string $from, string $to, ?callable $accept = null): ?array
    {
        $list = $this->contracts->list($utility, $meterId);
        // v3.1.0 (H6, #17) — ein Gruppenvertrag gilt auch für die Rechnung eines Mitglieds
        $gid = (string)(($this->meters->get($utility, $meterId) ?? [])['meter_group_id'] ?? '');
        if ($gid !== '') $list = [...$list, ...$this->contracts->list($utility, $gid)];
        $list = array_values(array_filter($list, fn($c) => empty($c['is_shadow']) && ($accept === null || $accept($c))));
        if ($list === [] || !Dates::isIsoDate($from) || !Dates::isIsoDate($to) || $to < $from) return null;
        $toExcl = date('Y-m-d', (int)strtotime("$to +1 day"));
        $days = []; $total = 0;
        foreach ($this->contracts->segmentsBetween($list, $from, $toExcl) as $seg) {
            $total += (int)$seg['days'];
            if ($seg['contract'] !== null) $days[(string)$seg['contract']['id']] = ($days[(string)$seg['contract']['id']] ?? 0) + (int)$seg['days'];
        }
        $most = fn(?array $c): bool => $c !== null && 2 * ($days[(string)($c['id'] ?? '')] ?? 0) > $total;
        $atEnd = $this->contracts->resolveForDate($list, $to)['contract'] ?? null;
        if ($most($atEnd)) return $atEnd;
        arsort($days);
        foreach ($list as $c) if ((string)($c['id'] ?? '') === (string)array_key_first($days) && $most($c)) return $c;
        return $atEnd;
    }

    // ── intern ───────────────────────────────────────────────────────────

    /** Abschläge im Zeitraum aus den Monatswerten, anteilig nach Tagen. */
    /**
     * v3.1.0 (H6, #17) — Wen rechnet der Versorger ab? Berührt ein Gruppenvertrag
     * den Zeitraum, kommt eine Rechnung für die ganze Gruppe (HT und NT auf
     * einer Rechnung), auch wenn sie an einem Mitglied erfasst ist.
     */
    private function billTarget(string $utility, array $meter, string $from, string $to): array
    {
        $gid = (string)($meter['meter_group_id'] ?? '');
        if ($gid === '') return $meter;
        foreach ($this->contracts->list($utility, $gid) as $c) {
            if (!empty($c['is_shadow']) || ($c['meter_group_id'] ?? null) !== $gid) continue;
            if ((string)($c['start'] ?? '') <= $to && $from <= ((string)($c['end'] ?? '') ?: '9999-12-31')) {
                return $this->meters->groupTarget($utility, $gid) ?? $meter;
            }
        }
        return $meter;
    }

    /**
     * Abschläge im Zeitraum [von, bis] (einschließlich) aus den Monatszeilen, anteilig nach Tagen.
     * v3.14.0 — ab Rechnungsbeginn, wie der Grundpreis (billBreakdown): Monate des Zeitraums ohne Monatszeile (vor der
     * ersten Ablesung, nach der letzten) zählen nach dem Plan der Verträge ({@see planAdvances()}). Die Rechnung verrechnet
     * die Abschläge ihres ganzen Zeitraums; bis v3.13 begann die Summe erst mit der ersten Ablesung, und die Nachzahlung
     * erschien zu hoch. Monate mit Zeile rechnen wie bisher. Ein Abschlag nach dem Ende des Zeitraums (auch vor dem
     * Rechnungsdatum) zählt nicht mit und ist kein Fehler: Die Rechnung nennt ihn oft schon.
     */
    private function advancesBetween(string $utility, array $meter, string $from, string $to): ?float
    {
        $sum = 0.0; $any = false;
        // v3.6.0 — ein Monat mit zwei Verträgen je Vertrag nach seinen Tagen (wie die Abrechnungsperioden)
        $starts = ConsumptionService::contractStarts($this->contracts->list($utility));
        $toExcl = date('Y-m-d', (int)strtotime("$to +1 day"));
        $covered = [];
        foreach ($this->consumption->forMeter($utility, $meter) as $m) {
            $covered[(string)($m['ym'] ?? '')] = true;
            if (!isset($m['advance_eur']) || $m['advance_eur'] === null) continue;
            $ms = (string)$m['ym'] . '-01';
            $me = date('Y-m-t', (int)strtotime($ms));
            if (max($ms, $from) > min($me, $to)) continue;
            $sum += ConsumptionService::advanceBetween($m, $from, $toExcl, $starts);
            $any = true;
        }
        $plan = $this->planAdvances($utility, $meter, $from, $toExcl, $covered);
        if ($plan !== null) {
            $sum += $plan;
            $any = true;
        }
        return $any ? round($sum, 2) : null;
    }

    /**
     * v3.14.0 — Abschläge aus dem Plan für die Tage von [von, bis) in Monaten ohne Monatszeile, je Vertrag wie die
     * Monatszeile sie rechnet (ConsumptionService::applyStandardContracts): der Betrag am ersten Vertragstag des Monats
     * nach Kalendertagen, Raten mit Rhythmus ganz an ihrem Tag (ContractService::advanceIn), ein Gruppenvertrag nur
     * einmal. Null, wenn dort kein Plan gilt.
     * v3.14.0 (Paket D2, Bau-5) — öffentlich: Das Abrechnungsjahr (BillingPeriodService::sums) zählt mit derselben Hilfe.
     *
     * @param array<string,true> $covered Monate (JJJJ-MM) mit Monatszeile
     */
    public function planAdvances(string $utility, array $meter, string $from, string $toExcl, array $covered): ?float
    {
        [$contracts, $ctx] = $this->consumption->contractScope($utility, $meter);
        if ($contracts === [] || !Dates::isIsoDate($from) || !Dates::isIsoDate($toExcl) || $from >= $toExcl) return null;
        $days = fn(string $a, string $b): int => (int)round(((new \DateTimeImmutable("$b 12:00"))->getTimestamp() - (new \DateTimeImmutable("$a 12:00"))->getTimestamp()) / 86400);
        $sum = 0.0; $any = false;
        for ($ms = substr($from, 0, 7) . '-01'; $ms < $toExcl; $ms = (new \DateTimeImmutable($ms))->modify('+1 month')->format('Y-m-d')) {
            if (isset($covered[substr($ms, 0, 7)])) continue;
            $me = (new \DateTimeImmutable($ms))->modify('+1 month')->format('Y-m-d');
            $dim = $days($ms, $me);
            $parts = [];
            foreach ($this->contracts->segmentsBetween($contracts, $ms, $me) as $seg) {
                $c = $seg['contract'];
                // Grundpreis, Abschlag und Boni eines Gruppenvertrags trägt nur das erste Mitglied (contractScope)
                if ($c === null || !(empty($c['meter_group_id']) || $ctx === null || $ctx['primary'])) continue;
                $id = (string)($c['id'] ?? '');
                $parts[$id] ??= ['contract' => $c, 'date' => ContractService::priceDate($seg), 'from' => null, 'to' => null, 'days' => 0];
                $a = max((string)$seg['from'], $from);
                $b = min((string)$seg['to'], $toExcl);
                if ($a >= $b) continue;
                $parts[$id]['from'] ??= $a;
                $parts[$id]['to'] = $b;
                $parts[$id]['days'] += $days($a, $b);
            }
            foreach ($parts as $p) {
                if ($p['days'] <= 0) continue;
                $ap = ContractService::advanceIn($this->contracts->effectiveAdvanceSchedule($p['contract']), $p['date'],
                    (string)$p['from'], (string)$p['to'], min(1.0, $p['days'] / $dim), $dim);
                if ($ap === null) continue;
                $sum += $ap;
                $any = true;
            }
        }
        return $any ? $sum : null;
    }

    /**
     * v3.15.0 (E33, B-07) — Abschläge aus dem Plan je Monat ohne Zeitraum, für die Kachel „Abschläge“ eines Zählers mit
     * Verbrauch je Zeitraum (`plan_advances` an GET …/meters/{id}/consumption). Monatszeilen gibt es dort nur für Monate mit
     * Zeitraum; ein Monat dazwischen ohne Zeitraum fehlte in der Summe der Abschläge, obwohl der Abschlag gezahlt ist. Es
     * zählen Monate ohne Zeile vom ersten Monat mit Zeile **bis heute**: Vor dem ersten Zeitraum zählt nichts, wie bei Ständen
     * vor der ersten Ablesung; danach ist der Abschlag gezahlt, ob ein Zeitraum erfasst ist oder nicht (bis heute, nicht
     * darüber hinaus: Spätere Raten sind noch nicht gezahlt). Der Monat von heute zählt bis einschließlich heute. Je Monat
     * dieselbe Regel wie „Rechnung prüfen“ und das Abrechnungsjahr ({@see planAdvances()}); ein Monat ohne Plan fehlt (etwa
     * nach dem Ende eines Vertrags ohne Verlängerung, vor seinem Beginn).
     * v3.15.0 (Nachtrag, E60) — bis dahin endete die Zählung am letzten Zeitraum; ein ganzes Jahr ohne Zeitraum danach fehlte.
     * Null für Zähler mit Ständen und Gruppen (dort verteilt die Rechnung jeden Abstand auf Monatszeilen).
     *
     * @param list<array<string,mixed>> $monthly Monatszeilen des Zählers (ConsumptionService::forMeter)
     * @param ?string $today Stichtag (JJJJ-MM-TT), sonst heute
     * @return list<array{ym:string, advance_eur:float}>|null
     */
    public function planAdvancesByMonth(string $utility, array $meter, array $monthly, ?string $today = null): ?array
    {
        $today = $today !== null && Dates::isIsoDate($today) ? $today : date('Y-m-d');
        if (!empty($meter['is_group']) || ($meter['capture'] ?? 'counter') !== 'period') return null;
        $covered = [];
        foreach ($monthly as $m) {
            $ym = (string)($m['ym'] ?? '');
            if (preg_match('/^\d{4}-\d{2}$/', $ym)) $covered[$ym] = true;
        }
        if ($covered === []) return [];
        ksort($covered);
        $first = (string)array_key_first($covered);
        $tomorrow = (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
        $out = [];
        for ($ms = "$first-01"; $ms <= $today; $ms = (new \DateTimeImmutable($ms))->modify('+1 month')->format('Y-m-d')) {
            $ym = substr($ms, 0, 7);
            if (isset($covered[$ym])) continue;
            $me = min((new \DateTimeImmutable($ms))->modify('+1 month')->format('Y-m-d'), $tomorrow);
            $a = $this->planAdvances($utility, $meter, $ms, $me, $covered);
            if ($a !== null) $out[] = ['ym' => $ym, 'advance_eur' => round($a, 2)];
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function normalize(array $in, ?array $old, string $utility): array
    {
        $isNew = $old === null;
        $out = [];
        // v3.12.0 — Liste oder Objekt statt Text: 400 statt 500 (Support\Input)
        \Energietracker\Support\Input::assertTexts($in, ['meter_id', 'period_from', 'period_to', 'issued_on', 'contract_id',
            'special_payment_id', 'end_reading_on', 'received_on', 'note']);
        // v3.13.0 (Paket F) — Notiz, Rechnungsnummer, Posten: Fehler mit Feld und Grenze statt still gekürzt
        \Energietracker\Support\TextLimits::assert($in, 'bills', $old ?? []);
        foreach (['period_from', 'period_to'] as $f) {
            if ($isNew || array_key_exists($f, $in)) {
                $v = (string)($in[$f] ?? '');
                if (!Dates::isIsoDate($v)) throw new LocalizedException('errors.bill.periodInvalid', ['from' => (string)($in['period_from'] ?? ''), 'to' => (string)($in['period_to'] ?? '')], 'bill date');
                \Energietracker\Support\Input::assertDateInRange($v, $f);   // v3.12.0 — 1900 bis 2100
                $out[$f] = $v;
            }
        }
        $from = $out['period_from'] ?? $old['period_from'];
        $to = $out['period_to'] ?? $old['period_to'];
        if ($from > $to) throw new LocalizedException('errors.bill.periodInvalid', ['from' => $from, 'to' => $to], 'bill order');
        if ($isNew || array_key_exists('issued_on', $in)) {
            $v = (string)($in['issued_on'] ?? '');
            if ($v !== '' && !Dates::isIsoDate($v)) throw new LocalizedException('errors.bill.periodInvalid', ['from' => $v, 'to' => ''], 'issued_on');
            if ($v !== '') \Energietracker\Support\Input::assertDateInRange($v, 'issued_on');   // v3.12.0 — 1900 bis 2100
            $out['issued_on'] = $v === '' ? null : $v;
        }
        // v3.12.0 — keine stillen Annahmen: eine unbekannte Art, ein unbekannter Vertrag, Rechnungsangaben, Posten
        // oder CO₂ in falscher Form sind 400. Bisher wurde „abc“ als Rechnung zu {}, Posten als Text zu [],
        // CO₂ als Text zu null und jede Vertrags-ID (auch „NaN“) gespeichert.
        if ($isNew || array_key_exists('kind', $in)) {
            $k = $in['kind'] ?? null;
            if ($k !== null && $k !== '' && !in_array($k, self::KINDS, true)) throw $this->invalid('kind', $k);
            $out['kind'] = $k === null || $k === '' ? 'annual' : $k;
        }
        if (array_key_exists('contract_id', $in)) {
            $cid = ($in['contract_id'] ?? '') === '' ? null : (string)$in['contract_id'];
            if ($cid !== null && !in_array($cid, array_map(fn($c) => (string)($c['id'] ?? ''), array_filter((array)$this->store->read("$utility/contracts.json", []), 'is_array')), true)) {
                throw new LocalizedException('errors.contract.notFound', [], "bill contract $cid");
            }
            $out['contract_id'] = $cid;
        }
        if (array_key_exists('special_payment_id', $in)) $out['special_payment_id'] = $in['special_payment_id'] === null ? null : (string)$in['special_payment_id'];
        foreach (['invoice', 'co2'] as $f) {
            if (isset($in[$f]) && $in[$f] !== '' && $in[$f] !== [] && (!is_array($in[$f]) || array_is_list($in[$f]))) {
                throw \Energietracker\Support\Input::objectExpected($f);
            }
        }
        foreach (['items', 'factors'] as $f) {
            if (!isset($in[$f]) || $in[$f] === '') continue;
            if (!is_array($in[$f]) || !array_is_list($in[$f])) throw new LocalizedException('errors.common.listExpected', ['field' => $f], "bill $f: list expected");
            foreach ($in[$f] as $x) if (!is_array($x)) throw new LocalizedException('errors.common.listExpected', ['field' => $f], "bill $f: entries");
        }
        if ($isNew || array_key_exists('invoice', $in)) {
            $inv = is_array($in['invoice'] ?? null) ? $in['invoice'] : [];
            $o = [];
            foreach (['energy_kwh' => [0, 1e8], 'volume_m3' => [0, 1e7], 'amount_eur' => [-1e7, 1e7],
                      'advances_paid_eur' => [0, 1e7], 'result_eur' => [-1e7, 1e7]] as $f => [$lo, $hi]) {
                if (isset($inv[$f]) && $inv[$f] !== '') $o[$f] = $this->num($inv[$f], $lo, $hi);
            }
            if (!isset($o['result_eur']) && isset($o['amount_eur'], $o['advances_paid_eur'])) {
                $o['result_eur'] = round($o['amount_eur'] - $o['advances_paid_eur'], 2);
            }
            if (array_key_exists('net', $inv)) $o['net'] = \Energietracker\Support\Input::bool($inv['net']) ?? throw $this->invalid('invoice.net', $inv['net']);   // v3.12.0
            $out['invoice'] = $o;
        }
        if ($isNew || array_key_exists('items', $in)) {
            $items = [];
            foreach ((array)($in['items'] ?? []) as $x) {
                if (!is_array($x) || (($x['label'] ?? '') === '' && ($x['amount_eur'] ?? '') === '')) continue;
                \Energietracker\Support\Input::assertTexts($x, ['label']);   // v3.13.0 — Liste im Posten: 400 statt 500
                $item = [
                    'label'      => trim((string)($x['label'] ?? '')),   // v3.13.0 — Länge: TextLimits (oben)
                    'amount_eur' => $this->num($x['amount_eur'] ?? 0, -1e6, 1e6),
                    'kind'       => in_array($x['kind'] ?? null, self::ITEM_KINDS, true) ? $x['kind'] : 'other',
                ];
                // v3.11.0 (F1035) — wie gedruckt: netto oder brutto und Steuersatz (A6 Messentgelt); nur wenn gesetzt
                if (($x['basis'] ?? null) !== null && $x['basis'] !== '') {
                    if (!in_array($x['basis'], self::PRICE_BASES, true)) throw $this->invalid('items.basis', $x['basis']);
                    $item['basis'] = $x['basis'];
                }
                if (($x['vat_pct'] ?? null) !== null && $x['vat_pct'] !== '') $item['vat_pct'] = $this->pct($x['vat_pct'], 'items.vat_pct');
                $items[] = $item;
            }
            $out['items'] = $items;
        }
        if ($isNew || array_key_exists('co2', $in)) {
            $c = $in['co2'] ?? null;
            $co2 = [];
            if (is_array($c)) {
                if (isset($c['emissions_kg']) && $c['emissions_kg'] !== '') $co2['emissions_kg'] = $this->num($c['emissions_kg'], 0, 1e7);
                if (isset($c['cost_eur']) && $c['cost_eur'] !== '') $co2['cost_eur'] = $this->num($c['cost_eur'], 0, 1e6);
                if (isset($c['stated_factor']) && $c['stated_factor'] !== '') $co2['stated_factor'] = $this->num($c['stated_factor'], 0, 10);
            }
            $out['co2'] = $co2 === [] ? null : $co2;
        }
        // v3.7.0 (treffsicher) — Gas: Zustandszahl und Brennwert laut Rechnung je
        // Abschnitt (aus dem Posteingang), für den Abgleich mit der Stichtag-Liste
        // in compare(). Optional; ohne Angabe fehlt das Feld.
        if (array_key_exists('factors', $in)) {
            $fs = [];
            foreach ((array)($in['factors'] ?? []) as $f) {
                if (!is_array($f)) continue;
                \Energietracker\Support\Input::assertTexts($f, ['from', 'to']);   // v3.13.0 — Liste im Abschnitt: 400 statt 500
                $ff = (string)($f['from'] ?? '');
                $ft = (string)($f['to'] ?? '');
                if (!Dates::isIsoDate($ff) || ($ft !== '' && !Dates::isIsoDate($ft))) {
                    throw new LocalizedException('errors.bill.periodInvalid', ['from' => $ff, 'to' => $ft], 'bill factor date');
                }
                // v3.13.0 — derselbe Jahresbereich wie die übrigen Tage der Rechnung (1900 bis 2100); bisher ging ein
                // Abschnitt ab dem Jahr 0003 durch
                \Energietracker\Support\Input::assertDateInRange($ff, 'factors.from');
                if ($ft !== '') \Energietracker\Support\Input::assertDateInRange($ft, 'factors.to');
                $fs[] = ['from' => $ff, 'to' => $ft === '' ? null : $ft,
                         'zustandszahl' => $this->num($f['zustandszahl'] ?? null, 0.5, 1.5), 'brennwert' => $this->num($f['brennwert'] ?? null, 5, 20)];
            }
            usort($fs, fn($a, $b) => strcmp($a['from'], $b['from']));
            $out['factors'] = $fs === [] ? null : $fs;
        }
        // v3.15.0 (E15) — Teilmengen der Rechnung (je Zeile „Arbeitspreis“ mit eigenem Zeitraum), optional; ohne Angabe
        // fehlt das Feld, leer entfernt es (null)
        if (array_key_exists('quantity_parts', $in)) $out['quantity_parts'] = $this->quantityParts($in['quantity_parts'], $utility,
            (string)($out['period_from'] ?? $old['period_from'] ?? ''), (string)($out['period_to'] ?? $old['period_to'] ?? ''));
        // v3.9.0 — der Endstand der Rechnung ist dein gemeldeter Stand dieses Tags (der Versorger datiert ihn auf
        // das Zeitraumende); compare() rechnet die Menge bis dahin. Optional, im Zeitraum.
        if (array_key_exists('end_reading_on', $in)) {
            $v = (string)($in['end_reading_on'] ?? '');
            if ($v !== '' && (!Dates::isIsoDate($v) || $v < (string)($out['period_from'] ?? $old['period_from'] ?? '') || $v > (string)($out['period_to'] ?? $old['period_to'] ?? ''))) {
                throw new LocalizedException('errors.bill.periodInvalid', ['from' => $v, 'to' => (string)($out['period_to'] ?? $old['period_to'] ?? '')], 'bill end reading date');
            }
            $out['end_reading_on'] = $v === '' ? null : $v;
        }
        // v3.11.0 (F1035, Paket basis) — Rechte als Kunde, alle optional; ohne Angabe fehlt das Feld,
        // leer (null, '') entfernt den Wert (null). Bestandsrechnungen bleiben unverändert.
        //   received_on        Zugang der Rechnung (A1: § 40c spricht von „zur Verfügung stellen“)
        //   reading_estimated  {start, end}: die Rechnung nennt den Anfangs- bzw. Endstand geschätzt (A5)
        //   notice             Wasser/Abwasser: Gebührenbescheid {public_law, dated_on, served_on,
        //                      remedy objection|action|null, file_number} (A7)
        if (array_key_exists('received_on', $in)) {
            $v = (string)($in['received_on'] ?? '');
            if ($v !== '' && !Dates::isIsoDate($v)) throw $this->invalid('received_on', $v);
            if ($v !== '') \Energietracker\Support\Input::assertDateInRange($v, 'received_on');   // v3.12.0
            $out['received_on'] = $v === '' ? null : $v;
        }
        if (array_key_exists('reading_estimated', $in)) {
            $re = $in['reading_estimated'];
            if ($re === null || $re === '' || $re === []) $out['reading_estimated'] = null;
            elseif (!is_array($re) || array_diff(array_keys($re), ['start', 'end']) !== []) throw $this->invalid('reading_estimated', $re);
            else $out['reading_estimated'] = ['start' => self::flag($re['start'] ?? false), 'end' => self::flag($re['end'] ?? false)];
        }
        // v3.11.0 (Skeptiker M5) — der Endstand, den die Rechnung als geschätzt nennt: {value, on}. Er ist
        // keine Ablesung und fließt nicht in den Verbrauch; A5 vergleicht ihn mit den eigenen Ablesungen.
        // `on` im Zeitraum oder am Tag danach (manche Rechnungen datieren den Endstand auf den Folgetag).
        if (array_key_exists('estimated_end_reading', $in)) $out['estimated_end_reading'] = $this->estimatedEnd($in['estimated_end_reading'],
            (string)($out['period_from'] ?? $old['period_from'] ?? ''), (string)($out['period_to'] ?? $old['period_to'] ?? ''));
        if (array_key_exists('notice', $in)) $out['notice'] = $this->notice($in['notice'], $utility);
        // v3.11.0 (integration) — Rechnungsnummer (Formular „Laut Rechnung“, Posteingang): Bezug in den Briefen.
        // Text bis 80 Zeichen wie das Aktenzeichen; leer entfernt (null), kein Text ist ein Fehler
        if (array_key_exists('invoice_number', $in)) {
            $v = $in['invoice_number'];
            if ($v !== null && !is_string($v) && !is_int($v)) throw $this->invalid('invoice_number', $v);
            $v = trim((string)$v);
            $out['invoice_number'] = $v === '' ? null : $v;   // v3.13.0 — Länge: TextLimits (Fehler statt Kürzen)
        }
        if ($isNew || array_key_exists('note', $in)) $out['note'] = (string)($in['note'] ?? '');
        return $out;
    }

    /** v3.11.0 (F1035) — netto/brutto eines Postens, wie im Posteingang (InboxSchema PRICE_BASIS). */
    public const PRICE_BASES = ['net', 'gross'];
    /** v3.11.0 (F1035) — Rechtsbehelf laut Rechtsbehelfsbelehrung des Bescheids (A7, Entscheidung 5b). */
    public const NOTICE_REMEDIES = ['objection', 'action'];

    /**
     * v3.15.0 (E15) — Teilmengen der Rechnung: je Zeile `from`/`to` (Tage im Zeitraum der Rechnung, `to` einschließlich),
     * `kwh` (Pflicht, 0 bis 10⁸), wie gedruckt `ct_per_kwh` (0 bis PRICE_MAX) und `amount_eur` (0 bis 10⁷), `basis`
     * (netto/brutto) und `vat_pct` (0–30) wie bei den Posten; nach `from` sortiert. Für Arten, die in kWh abrechnen;
     * Wasser hat je Sparte eigene Mengen und Preise (v3.15.0, E41: waterQuantityParts). Leer → null.
     *
     * @return list<array<string,mixed>>|null
     */
    private function quantityParts(mixed $v, string $utility, string $from, string $to): ?array
    {
        if ($v === null || $v === '') return null;
        if (!is_array($v) || !array_is_list($v)) throw new LocalizedException('errors.common.listExpected', ['field' => 'quantity_parts'], 'bill quantity_parts: list expected');
        if ($utility === 'wasser') return $this->waterQuantityParts($v, $from, $to);   // v3.15.0 (E41) — je Sparte
        if ((Utilities::get($utility)['consumption_unit'] ?? null) !== 'kWh') throw $this->invalid('quantity_parts', $utility);
        $out = [];
        foreach ($v as $p) {
            if (!is_array($p)) throw new LocalizedException('errors.common.listExpected', ['field' => 'quantity_parts'], 'bill quantity_parts: entries');
            \Energietracker\Support\Input::assertTexts($p, ['from', 'to', 'basis']);
            $pf = (string)($p['from'] ?? '');
            $pt = (string)($p['to'] ?? '');
            if (!Dates::isIsoDate($pf) || !Dates::isIsoDate($pt) || $pf > $pt || ($from !== '' && $pf < $from) || ($to !== '' && $pt > $to)) {
                throw new LocalizedException('errors.bill.periodInvalid', ['from' => $pf, 'to' => $pt], 'bill quantity part date');
            }
            $row = ['from' => $pf, 'to' => $pt, 'kwh' => $this->num($p['kwh'] ?? null, 0, 1e8)];
            if (($p['ct_per_kwh'] ?? null) !== null && $p['ct_per_kwh'] !== '') $row['ct_per_kwh'] = $this->num($p['ct_per_kwh'], 0, \Energietracker\Support\FieldRules::PRICE_MAX);
            if (($p['amount_eur'] ?? null) !== null && $p['amount_eur'] !== '') $row['amount_eur'] = $this->num($p['amount_eur'], 0, 1e7);
            if (($p['basis'] ?? null) !== null && $p['basis'] !== '') {
                if (!in_array($p['basis'], self::PRICE_BASES, true)) throw $this->invalid('quantity_parts.basis', $p['basis']);
                $row['basis'] = $p['basis'];
            }
            if (($p['vat_pct'] ?? null) !== null && $p['vat_pct'] !== '') $row['vat_pct'] = $this->pct($p['vat_pct'], 'quantity_parts.vat_pct');
            $out[] = $row;
        }
        usort($out, fn($a, $b) => strcmp($a['from'], $b['from']) ?: strcmp($a['to'], $b['to']));
        return $out === [] ? null : $out;
    }

    /**
     * v3.15.0 (E41) — Sparten einer Teilmenge bei Wasser, mit den Namen der Blöcke des Wasservertrags. Nicht das
     * Niederschlagswasser: Es rechnet nach Fläche, nicht nach Menge.
     */
    public const WATER_PART_SECTIONS = ['trinkwasser', 'schmutzwasser'];

    /**
     * v3.15.0 (E41) — Teilmengen einer Wasserrechnung, wie gedruckt: Die Rechnung weist bei einer Preisänderung je Sparte
     * (Trinkwasser, Schmutzwasser) mehrere Zeilen mit eigenem Zeitraum aus. Je Zeile `section` (Pflicht, WATER_PART_SECTIONS),
     * `from`/`to` (Tage im Zeitraum der Rechnung, `to` einschließlich), `m3` (Pflicht, 0 bis 10⁷ wie `invoice.volume_m3`),
     * `ct_per_m3` (0 bis PRICE_MAX, in ct je m³ wie die Arbeitspreise des Wasservertrags), `amount_eur` (0 bis 10⁷),
     * `basis` und `vat_pct` wie bei Gas und Strom (die Umsatzsteuer ist je Sparte verschieden). Nach Sparte und `from`
     * sortiert. Leer → null.
     *
     * @param list<mixed> $v
     * @return list<array<string,mixed>>|null
     */
    private function waterQuantityParts(array $v, string $from, string $to): ?array
    {
        $out = [];
        foreach ($v as $p) {
            if (!is_array($p)) throw new LocalizedException('errors.common.listExpected', ['field' => 'quantity_parts'], 'bill water quantity_parts: entries');
            \Energietracker\Support\Input::assertTexts($p, ['section', 'from', 'to', 'basis']);
            $section = (string)($p['section'] ?? '');
            if (!in_array($section, self::WATER_PART_SECTIONS, true)) throw $this->invalid('quantity_parts.section', $section);
            $pf = (string)($p['from'] ?? '');
            $pt = (string)($p['to'] ?? '');
            $inPeriod = Dates::isIsoDate($pf) && Dates::isIsoDate($pt) && $pf <= $pt && ($from === '' || $from <= $pf) && ($to === '' || $pt <= $to);
            if (!$inPeriod) throw new LocalizedException('errors.bill.periodInvalid', ['from' => $pf, 'to' => $pt], 'bill water quantity part date');
            $row = ['section' => $section, 'from' => $pf, 'to' => $pt, 'm3' => $this->num($p['m3'] ?? null, 0, 1e7)];
            foreach (['ct_per_m3' => \Energietracker\Support\FieldRules::PRICE_MAX, 'amount_eur' => 1e7] as $k => $max) {
                if (($p[$k] ?? null) !== null && $p[$k] !== '') $row[$k] = $this->num($p[$k], 0, $max);
            }
            $basis = $p['basis'] ?? null;
            if ($basis !== null && $basis !== '') $row['basis'] = in_array($basis, self::PRICE_BASES, true) ? $basis : throw $this->invalid('quantity_parts.basis', $basis);
            if (($p['vat_pct'] ?? null) !== null && $p['vat_pct'] !== '') $row['vat_pct'] = $this->pct($p['vat_pct'], 'quantity_parts.vat_pct');
            $out[] = $row;
        }
        $rank = array_flip(self::WATER_PART_SECTIONS);
        usort($out, fn($a, $b) => [$rank[$a['section']], $a['from'], $a['to']] <=> [$rank[$b['section']], $b['from'], $b['to']]);
        return $out !== [] ? $out : null;
    }

    /**
     * v3.11.0 (F1035) — Gebührenbescheid (A7): nur bei Wasser (öffentlich-rechtliche Wasser-
     * und Abwasserentgelte); `dated_on` ist Pflicht, sobald `public_law` gilt. null/leer entfernt.
     *
     * @return array{public_law:bool, dated_on:?string, served_on:?string, remedy:?string, file_number:?string}|null
     */
    private function notice(mixed $n, string $utility): ?array
    {
        if ($n === null || $n === '' || $n === []) return null;
        if ($utility !== 'wasser' || !is_array($n)) throw $this->invalid('notice', $n);
        $out = ['public_law' => self::flag($n['public_law'] ?? false), 'dated_on' => null, 'served_on' => null, 'remedy' => null, 'file_number' => null];
        foreach (['dated_on', 'served_on'] as $f) {
            if (isset($n[$f]) && !is_string($n[$f])) throw $this->invalid("notice.$f", $n[$f]);
            $v = (string)($n[$f] ?? '');
            if ($v !== '' && !Dates::isIsoDate($v)) throw $this->invalid("notice.$f", $v);
            if ($v !== '') \Energietracker\Support\Input::assertDateInRange($v, "notice.$f");   // v3.12.0
            $out[$f] = $v === '' ? null : $v;
        }
        if ($out['public_law'] && $out['dated_on'] === null) throw $this->invalid('notice.dated_on', '');
        $r = $n['remedy'] ?? null;
        if ($r !== null && $r !== '' && !in_array($r, self::NOTICE_REMEDIES, true)) throw $this->invalid('notice.remedy', $r);
        $out['remedy'] = $r === '' ? null : $r;
        $fn = trim((string)($n['file_number'] ?? ''));
        $out['file_number'] = $fn === '' ? null : $fn;   // v3.13.0 — Länge: TextLimits (Fehler statt Kürzen)
        return $out;
    }

    /**
     * v3.11.0 (Skeptiker M5) — geschätzter Endstand laut Rechnung: Stand (≥ 0) und Tag; ohne Tag das
     * Ende des Zeitraums. null/leer entfernt.
     *
     * @return array{value:float, on:string}|null
     */
    private function estimatedEnd(mixed $v, string $from, string $to): ?array
    {
        if ($v === null || $v === '' || $v === []) return null;
        if (!is_array($v) || !array_key_exists('value', $v) || $v['value'] === '' || $v['value'] === null) throw $this->invalid('estimated_end_reading', $v);
        $n = is_string($v['value']) ? ReadingImportService::parseNum($v['value']) : (is_int($v['value']) || is_float($v['value']) ? (float)$v['value'] : null);
        if ($n === null || !is_finite($n) || $n < 0 || $n > 1e12) throw $this->invalid('estimated_end_reading.value', $v['value']);
        $on = (string)($v['on'] ?? '');
        if ($on === '') $on = $to;
        $after = Dates::isIsoDate($to) ? date('Y-m-d', (int)strtotime("$to +1 day")) : '';
        if (!Dates::isIsoDate($on) || ($from !== '' && $on < $from) || ($after !== '' && $on > $after)) throw $this->invalid('estimated_end_reading.on', $on);
        return ['value' => round($n, 4), 'on' => $on];
    }

    /**
     * v3.11.0 (Skeptiker M5) — Warnung beim Speichern (nicht gespeichert): Der geschätzte Endstand
     * liegt über einer späteren eigenen Ablesung oder unter einer früheren desselben Geräts — der
     * Zähler liefe rückwärts. `estimated_reading_backwards` in `warnings`, mit dem Nachbarn in
     * `estimated_reading_neighbor` {date, counter}.
     *
     * @param array<string,mixed> $b gespeicherte Rechnung
     * @return array<string,mixed>
     */
    public function withEstimateWarnings(string $utility, array $b, ReadingService $readings): array
    {
        $n = self::backwardsNeighbor($utility, $b, $readings, $this->meters);
        if ($n === null) return $b;
        $b['warnings'] = array_values(array_unique([...(array)($b['warnings'] ?? []), 'estimated_reading_backwards']));
        $b['estimated_reading_neighbor'] = $n;
        return $b;
    }

    /**
     * Die eigene Ablesung (nicht geschätzt, dasselbe Gerät), zu der der geschätzte Endstand nicht passt:
     * später und niedriger oder früher und höher. Die nächste davon, sonst null. Ohne Überlauf: Ein Zähler
     * mit Zählwerk (digits) könnte überlaufen, dann prüft die Funktion nichts.
     *
     * @return array{date:string, counter:float}|null
     */
    public static function backwardsNeighbor(string $utility, array $b, ReadingService $readings, MeterService $meters): ?array
    {
        $e = $b['estimated_end_reading'] ?? null;
        if (!is_array($e) || !is_numeric($e['value'] ?? null) || !Dates::isIsoDate($e['on'] ?? null) || !Utilities::isCumulative($utility)) return null;
        $m = $meters->get($utility, (string)($b['meter_id'] ?? ''));
        if ($m === null || ($m['capture'] ?? 'counter') === 'period') return null;
        $dev = MeterService::deviceFor($m, (string)$e['on'], $e['value']);   // v3.15.0 (#111) — Tag und Stand
        if (!empty($dev['digits'])) return null;
        $best = null; $bestGap = PHP_INT_MAX;
        foreach ($readings->list($utility, (string)$m['id']) as $r) {
            if (!empty($r['is_estimated']) || !empty($r['is_future']) || !Dates::isIsoDate($r['date'] ?? null) || !is_numeric($r['counter'] ?? null)) continue;
            if (($r['device_id'] ?? null) !== ($dev['id'] ?? null) || $r['date'] === $e['on']) continue;
            $later = $r['date'] > $e['on'];
            if (!(($later && (float)$r['counter'] < (float)$e['value'] - 1e-9) || (!$later && (float)$r['counter'] > (float)$e['value'] + 1e-9))) continue;
            $gap = abs((int)round((strtotime((string)$r['date']) - strtotime((string)$e['on'])) / 86400));
            if ($gap < $bestGap) { $bestGap = $gap; $best = ['date' => (string)$r['date'], 'counter' => (float)$r['counter']]; }
        }
        return $best;
    }

    /**
     * Ja/Nein aus JSON oder Formular. v3.12.0 — eine Regel für alle Schreibwege (Support\Input::bool):
     * „ja“ ist ja, Unlesbares ein Fehler (bisher still nein).
     */
    private static function flag(mixed $v, string $field = 'flag'): bool
    {
        return \Energietracker\Support\Input::bool($v)
            ?? throw new LocalizedException('errors.common.boolExpected', ['field' => $field], "bill $field: bool expected");
    }

    /** Steuersatz in % (0 bis 30, wie der dynamische Tarif). */
    private function pct(mixed $v, string $field): float
    {
        $n = is_string($v) ? ReadingImportService::parseNum($v) : (is_int($v) || is_float($v) ? (float)$v : null);
        if ($n === null || !is_finite($n) || $n < 0 || $n > 30) throw $this->invalid($field, $v);
        return round($n, 2);
    }

    private function invalid(string $field, mixed $value): LocalizedException
    {
        return new LocalizedException('errors.bill.valueInvalid',
            ['field' => $field, 'value' => is_scalar($value) ? mb_substr((string)$value, 0, 40) : (is_array($value) ? 'array' : '')], "bill $field");
    }

    private function linkAttachments(string $utility, array &$b, array $old, mixed $new): void
    {
        $new = array_values(array_unique(array_filter(array_map('strval', is_array($new) ? $new : []), fn($x) => $x !== '')));
        if (array_diff($old, $new) !== []) AttachmentService::unlinkRef($this->store, 'bill', (string)$b['id']);
        foreach ($new as $id) {
            AttachmentService::link($this->store, $id, null, ['type' => 'bill', 'utility' => $utility, 'id' => (string)$b['id']]);
        }
        $b['attachment_ids'] = $new;
    }

    private function num(mixed $v, float $min, float $max): float
    {
        $n = is_string($v) ? ReadingImportService::parseNum($v) : (is_int($v) || is_float($v) ? (float)$v : null);
        if ($n === null || !is_finite($n) || $n < $min || $n > $max) {
            throw new LocalizedException('errors.bill.amountInvalid', ['value' => is_scalar($v) ? (string)$v : ''], 'bill number');
        }
        return round($n, 4);
    }

    private function assertUtility(string $utility): void
    {
        if (!Utilities::supportsBillCheck($utility)) {
            throw new LocalizedException('errors.billCheck.unsupportedUtility', ['utility' => $utility], "bills for $utility");
        }
    }
}
