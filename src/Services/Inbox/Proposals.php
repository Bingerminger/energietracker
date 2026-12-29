<?php
declare(strict_types=1);

namespace Energietracker\Services\Inbox;

use Energietracker\Config\Utilities;
use Energietracker\Services\BillService;
use Energietracker\Services\ContractService;
use Energietracker\Services\ConversionFactorService;
use Energietracker\Services\FeedInPayoutService;
use Energietracker\Services\MeterService;
use Energietracker\Services\ReadingService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\ResponsibilityService;
use Energietracker\Services\SettingsService;
use Energietracker\Support\Dates;

/**
 * v3.7.0 (Posteingang) — aus der Auslesung die vorgeschlagenen Änderungen,
 * abgeglichen mit dem Bestand.
 *
 * Ein Vorschlag: {id, kind, label (Schlüssel + Parameter), data (was der
 * Dienst bekommt), sources (Felder, aus denen er stammt), check (eine Quelle ist
 * markiert und nicht bestätigt), status, detail, checked (Vorbelegung)}.
 *
 * status — Abgleich mit dem Bestand:
 *   new       noch nicht da
 *   exists    schon vorhanden (gleiche Ablesung, gleiche Preiszeile, gleiche
 *             Rechnungsperiode …) — wird beim Übernehmen übersprungen
 *   conflict  an derselben Stelle steht ein anderer Wert (überschreibt nur,
 *             wenn angehakt)
 *   overlap   neu, überschneidet sich aber (etwa ein Vertrag im Zeitraum eines
 *             anderen; es gilt dann der spätere Beginn)
 *
 * Vorbelegt angehakt ist nur, was neu ist und keine Markierung trägt. Die ID
 * hängt an Art und Inhalt: Ändert sich ein Wert, ist es ein anderer Vorschlag
 * (InboxService::apply lehnt veraltete IDs ab).
 *
 * v3.7.0 (treffsicher) — additiv je Vorschlag:
 *   core     die Felder, deren Zweifel ihn markieren (sonst alle `sources`);
 *            ein leeres Feld markiert nur, wenn ein Vorschlag es braucht
 *            (InboxSchema::NEEDS)
 *   reasons  [{field, reasons}] — warum er markiert ist
 *   hints    [{field, reason}] — sichtbar, ohne Marke („voraussichtlich“)
 *   open     [{field, reason: missing|unsure}] — was fehlt oder als unsicher
 *            nicht übernommen wird (der Vertrag entsteht ohne Abschlag, der
 *            Abschlag bleibt offen)
 * Die Marken selbst bestimmt marks() mit dem Bestand (Evidence::refine);
 * build() rechnet immer mit ihnen.
 */
final class Proposals
{
    /** Toleranz beim Abgleich eines Preises aus der Rechnung mit dem Vertrag: Rundung auf beiden Seiten (ct/kWh, € je Monat bzw. Jahr wie gedruckt). */
    public const PRICE_TOL = 0.011;

    /** v3.7.0 (Paket betrieb) — Tage vor dem Lieferende für den Termin „Anschlussvertrag abschließen“. */
    public const FOLLOW_UP_LEAD_DAYS = 14;

    public function __construct(
        private MeterService $meters,
        private ContractService $contracts,
        private ReadingService $readings,
        private BillService $bills,
        private ReminderService $reminders,
        private SettingsService $settings,
    ) {}

    /** v3.7.0 (Paket betrieb) — Zuständigkeit an Vertrag und Zähler für Termine aus Dokumenten. */
    private ?ResponsibilityService $responsibility = null;

    public function attachResponsibility(ResponsibilityService $responsibility): void
    {
        $this->responsibility = $responsibility;
    }

    /** v3.15.0 (#82) — schon erfasste Auszahlungen der Einspeisung, zum Abgleich der Gutschrift des Netzbetreibers. */
    private ?FeedInPayoutService $feedInPayouts = null;

    public function attachFeedInPayouts(FeedInPayoutService $payouts): void
    {
        $this->feedInPayouts = $payouts;
    }

    /**
     * Wert eines Felds: Korrektur des Nutzers vor der Auslesung.
     *
     * @param array<string,mixed> $entry
     */
    public static function value(array $entry, string $name): mixed
    {
        $edits = (array)($entry['edits'] ?? []);
        if (array_key_exists($name, $edits)) return $edits[$name];
        return $entry['extraction']['fields'][$name]['value'] ?? null;
    }

    /** Ist das Feld markiert (und nicht vom Nutzer bestätigt bzw. korrigiert)? */
    public static function flagged(array $entry, string $name): bool
    {
        if (array_key_exists($name, (array)($entry['edits'] ?? []))) return false;
        return ($entry['extraction']['fields'][$name]['status'] ?? '') === 'check';
    }

    // ── Zuordnung ────────────────────────────────────────────────────────

    /**
     * Vorbelegung von Verbrauchsart, Zähler und Vertrag: Zählernummer und
     * Marktlokation zuerst (eindeutig), dann Vertrags-/Kundennummer, dann
     * Verbrauchsart laut Dokument mit dem einzigen Zähler, zuletzt der Vertrag,
     * der am Stichtag des Dokuments gilt (Anbieter im Namen bevorzugt).
     *
     * @param array<string,mixed> $entry
     * @return array{utility: ?string, meter_id: ?string, contract_id: ?string, by: list<string>}
     */
    public function suggest(array $entry): array
    {
        $by = [];
        $utility = null; $meterId = null; $contractId = null;
        $u0 = self::value($entry, 'utility');
        $candidates = in_array($u0, InboxSchema::UTILITIES, true) ? [$u0] : [];
        foreach (InboxSchema::UTILITIES as $u) if (!in_array($u, $candidates, true)) $candidates[] = $u;
        // v3.15.0 (#82) — die Gutschrift des Netzbetreibers gehört immer zur Einspeisung, nie an den Stromzähler
        // (ein Zweirichtungszähler trägt an beiden dieselbe Nummer)
        $feedIn = ($entry['type'] ?? '') === FeedInCredit::TYPE;
        if ($feedIn) $candidates = [FeedInCredit::UTILITY];
        $serials = array_filter([self::value($entry, 'meter_number'), self::value($entry, 'old_meter_number')], 'is_string');
        $malo = is_string(self::value($entry, 'market_location')) ? preg_replace('/\D/', '', (string)self::value($entry, 'market_location')) : '';
        foreach ($candidates as $u) {
            foreach ($this->meters->list($u) as $m) {
                foreach ($m['devices'] ?? [] as $d) {
                    foreach ($serials as $s) {
                        if (self::sameId((string)($d['serial'] ?? ''), $s)) { $utility = $u; $meterId = (string)$m['id']; $by[] = 'meter_number'; break 4; }
                    }
                }
                if ($malo !== '' && ($m['malo_id'] ?? '') === $malo) { $utility = $u; $meterId = (string)$m['id']; $by[] = 'market_location'; break 2; }
            }
        }
        $numbers = array_filter([self::value($entry, 'contract_number'), self::value($entry, 'customer_number')], 'is_string');
        if ($numbers !== []) {
            foreach ($utility !== null ? [$utility] : $candidates as $u) {
                if (!Utilities::hasContracts($u)) continue;
                foreach ($this->contracts->list($u) as $c) {
                    if (!empty($c['is_shadow'])) continue;
                    foreach ($numbers as $n) {
                        if (self::sameId((string)($c['contract_number'] ?? ''), $n) || self::sameId((string)($c['customer_number'] ?? ''), $n)) {
                            $utility = $u; $contractId = (string)$c['id']; $by[] = 'contract_number';
                            $meterId ??= ($c['meter_id'] ?? null) !== null ? (string)$c['meter_id'] : null;
                            break 3;
                        }
                    }
                }
            }
        }
        if ($utility === null && in_array($u0, InboxSchema::UTILITIES, true)) { $utility = $u0; $by[] = 'utility'; }
        if ($utility === null && $feedIn) { $utility = FeedInCredit::UTILITY; $by[] = 'document_type'; }
        if ($utility !== null && $meterId === null) {
            $active = array_values(array_filter($this->meters->list($utility), fn($m) => ($m['active'] ?? true) !== false && empty($m['parent_meter_id'])));
            if (count($active) === 1) { $meterId = (string)$active[0]['id']; $by[] = 'single_meter'; }
        }
        if ($utility !== null && $meterId !== null && $contractId === null && Utilities::hasContracts($utility)
            && ($entry['type'] ?? '') !== 'contract_confirmation') {
            // v3.7.0 (treffsicher) — nach Datum nur beim selben Versorger. Bis dahin
            // nahm die Vorbelegung jeden Vertrag des Zählers an diesem Tag; im
            // Nutzentest war es jedes Mal der eines anderen Lieferanten
            // (Scheinwidersprüche, Werte am falschen Vertrag). Ohne passenden
            // Vertrag bleibt die Zuordnung leer und der Vorschlag „Vertrag aus
            // diesem Dokument anlegen“ steht bereit, wo das Dokument genug hergibt.
            $c = $this->contractForDocument($utility, $meterId, $entry);
            if ($c !== null) { $contractId = (string)$c['id']; $by[] = 'date'; }
        }
        return ['utility' => $utility, 'meter_id' => $meterId, 'contract_id' => $contractId, 'by' => $by];
    }

    /**
     * v3.7.0 (treffsicher) — Vertrag desselben Versorgers zum Dokument: bei
     * einer Rechnung der, der ihren Zeitraum abrechnet (wie BillService::book),
     * sonst der am Stichtag des Dokuments. Ohne Versorger im Dokument keiner.
     *
     * @param array<string,mixed> $entry
     */
    private function contractForDocument(string $u, string $meterId, array $entry): ?array
    {
        $supplier = trim((string)(self::value($entry, 'supplier') ?? ''));
        if ($supplier === '') return null;
        $from = self::value($entry, 'period_from');
        $to = self::value($entry, 'period_to');
        if (($entry['type'] ?? '') === 'invoice' && is_string($from) && is_string($to) && $from <= $to && Utilities::supportsBillCheck($u)) {
            return $this->bills->contractFor($u, $meterId, $from, $to, fn($c) => self::supplierMatch(self::providerOf($c), $supplier));
        }
        return $this->contractOn($u, $meterId, $this->referenceDate($entry), $supplier);
    }

    /**
     * v3.7.0 (treffsicher, Nachbesserung) — Löst der neue Vertrag den bestehenden ab?
     * Ja bei anderem Versorger (Wechsel) und bei demselben Versorger mit anderem
     * Tarif oder anderer Vertragsnummer (Tarifwechsel); fehlt eine Angabe auf einer
     * Seite, zählt sie nicht als Unterschied. Sonst ist es wohl derselbe Vertrag.
     *
     * @param array<string,mixed> $prev bestehender Vertrag
     * @param array<string,mixed> $next Daten des neuen Vertrags
     */
    public static function isContractChange(array $prev, array $next): bool
    {
        if (!self::supplierMatch(self::providerOf($prev), (string)($next['provider'] ?? ''))) return true;
        $t = fn(mixed $s) => mb_strtolower(trim((string)($s ?? '')), 'UTF-8');
        if ($t($prev['tariff_name'] ?? '') !== '' && $t($next['tariff_name'] ?? '') !== '' && $t($prev['tariff_name']) !== $t($next['tariff_name'])) return true;
        $a = (string)($prev['contract_number'] ?? ''); $b = (string)($next['contract_number'] ?? '');
        return $a !== '' && $b !== '' && !self::sameId($a, $b);
    }

    /** Name des Versorgers am Vertrag (sonst der Tarifname, wie ContractService::sameSupplier). */
    private static function providerOf(array $c): string
    {
        return (string)(($c['provider'] ?? '') ?: ($c['tariff_name'] ?? ''));
    }

    /** Rechtsformen und Bindewörter, die einen Versorgernamen nicht unterscheiden. */
    private const LEGAL_WORDS = ['gmbh', 'mbh', 'ag', 'kg', 'kgaa', 'ohg', 'gbr', 'eg', 'se', 'ug', 'co', 'und', 'haftungsbeschraenkt', 'ev'];

    /** Wörter, die allein keinen Versorger bezeichnen („Stadtwerke“ passt zu jedem Stadtwerk). */
    private const GENERIC_WORDS = ['stadtwerke', 'stadtwerk', 'gemeindewerke', 'werke', 'energie', 'energy', 'energieversorgung', 'versorgung',
        'gas', 'erdgas', 'strom', 'waerme', 'fernwaerme', 'wasser', 'vertrieb', 'service', 'kundenservice', 'netz', 'netze', 'die', 'der'];

    /** @return list<string> Wörter eines Versorgernamens, klein, ohne Rechtsform (ä → ae …) */
    public static function supplierTokens(string $name): array
    {
        $s = strtr(mb_strtolower($name, 'UTF-8'), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e']);
        $t = preg_split('/[^a-z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_filter($t, fn($w) => !in_array($w, self::LEGAL_WORDS, true)));
    }

    /**
     * v3.7.0 (treffsicher) — Derselbe Versorger, normalisiert: Groß/klein,
     * Umlaute, Satzzeichen und Rechtsform zählen nicht („Stadtwerke Musterstadt
     * GmbH“ = „Stadtwerke Musterstadt“, „E.ON“ = „EON“). Ein kürzerer Name
     * passt, wenn alle seine Wörter im längeren stehen oder er dessen Anfang
     * ist (mindestens sechs Zeichen) — nur allgemeine Wörter („Stadtwerke“,
     * „Energie“) genügen nie.
     */
    public static function supplierMatch(string $a, string $b): bool
    {
        $x = self::supplierTokens($a);
        $y = self::supplierTokens($b);
        if ($x === [] || $y === []) return false;
        if (implode('', $x) === implode('', $y)) return true;
        [$short, $long] = count($x) <= count($y) ? [$x, $y] : [$y, $x];
        if (array_diff($short, self::GENERIC_WORDS) === []) return false;
        if (array_diff($short, $long) === []) return true;
        $s = implode('', $short);
        return strlen($s) >= 6 && str_starts_with(implode('', $long), $s);
    }

    /**
     * v3.7.0 (treffsicher) — Vorzeichen des Ergebnisses einer Rechnung: +1
     * Nachzahlung, −1 Guthaben. Aus der Art laut Dokument, sonst aus Betrag
     * gegen Abschläge; sonst null — nie still „Nachzahlung“ (bis dahin der
     * Rückfall). Eine Regel für Vorschläge und Kernaussage (Gist).
     *
     * @param array<string,mixed> $entry
     */
    public static function resultSign(array $entry): ?int
    {
        $kind = self::value($entry, 'result_kind');
        if ($kind === 'credit') return -1;
        if ($kind === 'due') return 1;
        $total = self::value($entry, 'total_amount');
        $advances = self::value($entry, 'advances_total') ?? ($entry['extraction']['fields']['advances_paid']['sum'] ?? null);
        if (is_numeric($total) && is_numeric($advances) && abs((float)$total - (float)$advances) > 0.005) return (float)$total > (float)$advances ? 1 : -1;
        return null;
    }

    /** Zählernummer, Vertragsnummer: ohne Leerraum, Punkte, Striche, Groß/klein; führende Nullen egal. */
    public static function sameId(string $a, string $b): bool
    {
        // v3.7.0 (treffsicher, Nachbesserung 5) — auch ohne Sternchen („*“ vor oder in der Nummer)
        $n = fn(string $s) => ltrim(strtoupper(preg_replace('/[\s.\-\/_*]/', '', $s) ?? ''), '0');
        return $n($a) !== '' && $n($a) === $n($b);
    }

    /** Stichtag eines Dokuments für die Vertragswahl. */
    public function referenceDate(array $entry): string
    {
        foreach (['period_to', 'valid_from', 'supply_end', 'supply_start', 'change_date', 'requested_by'] as $f) {
            $v = self::value($entry, $f);
            if (is_string($v) && $v !== '') return $v;
        }
        return date('Y-m-d');
    }

    /**
     * Vertrag des Zählers (oder seiner Gruppe) an einem Tag — v3.7.0
     * (treffsicher) nur unter den Verträgen desselben Versorgers
     * (supplierMatch); ohne Versorger keiner. Bei Überlappung gewinnt der
     * spätere Beginn, ohne Vertrag an dem Tag der weiterlaufende
     * (ContractService::resolveForDate).
     */
    private function contractOn(string $u, string $meterId, string $date, string $supplier): ?array
    {
        if (trim($supplier) === '') return null;
        $list = array_values(array_filter($this->contractsOf($u, $meterId),
            fn($c) => empty($c['is_shadow']) && self::supplierMatch(self::providerOf($c), $supplier)));
        if ($list === []) return null;
        $r = $this->contracts->resolveForDate($list, $date);
        return is_array($r['contract'] ?? null) ? $r['contract'] : null;
    }

    /** @return list<array<string,mixed>> Verträge des Zählers und seiner Gruppe */
    private function contractsOf(string $u, string $meterId): array
    {
        $list = $this->contracts->list($u, $meterId);
        $gid = (string)(($this->meters->get($u, $meterId) ?? [])['meter_group_id'] ?? '');
        if ($gid !== '') $list = [...$list, ...$this->contracts->list($u, $gid)];
        return $list;
    }

    // ── Marken mit Bestand (v3.7.0, treffsicher) ─────────────────────────

    /**
     * Eintrag mit den Marken nach dem heutigen Bestand (Evidence::refine):
     * gestützte Auswahlfelder, Preise aus der Rechnung gegen den Vertrag,
     * leere Felder je Vorschlag. `extraction.flags` zählt, was noch zu prüfen
     * ist (ohne Bestätigte). Gilt genauso für Dokumente, die vor dieser
     * Version ausgelesen wurden.
     *
     * @param array<string,mixed> $entry
     * @param array{utility?: ?string, meter_id?: ?string, contract_id?: ?string} $as
     * @return array<string,mixed>
     */
    public function marks(array $entry, array $as): array
    {
        $type = (string)($entry['type'] ?? '');
        if (!InboxSchema::extracts($type) || !is_array($entry['extraction']['fields'] ?? null)) return $entry;
        $fields = Evidence::refine($type, $entry['extraction']['fields'], $this->markContext($entry, $as));
        $entry['extraction']['fields'] = $fields;
        // v3.13.0 (Paket F) — entschiedene Einträge einer Liste zählen nicht mehr als „zu prüfen“
        $entry['extraction']['flags'] = Evidence::flagCount($fields, (array)($entry['edits'] ?? []), (array)($entry['item_edits'] ?? []));
        return $entry;
    }

    /** @return array<string,mixed> Bestand für Evidence::refine() */
    private function markContext(array $entry, array $as): array
    {
        $u = $as['utility'] ?? null;
        $ctx = ['utility' => is_string($u) ? $u : null, 'utility_by_bestand' => false, 'prices' => []];
        if (!is_string($u) || !Utilities::exists($u)) return $ctx;
        $meter = !empty($as['meter_id']) ? $this->meters->get($u, (string)$as['meter_id']) : null;
        $contract = !empty($as['contract_id']) && Utilities::hasContracts($u) ? $this->contracts->get($u, (string)$as['contract_id']) : null;
        // Die Verbrauchsart steht fest: Zählernummer oder Marktlokation am zugeordneten
        // Zähler, Vertrags-/Kundennummer am Vertrag, oder der Nutzer hat zugeordnet
        $by = is_array($entry['assignment'] ?? null) && ($entry['assignment']['utility'] ?? null) === $u;
        if ($meter !== null) {
            foreach (['meter_number', 'old_meter_number'] as $f) {
                $s = self::value($entry, $f);
                foreach ($meter['devices'] ?? [] as $d) if (is_string($s) && self::sameId((string)($d['serial'] ?? ''), $s)) $by = true;
            }
            $malo = preg_replace('/\D/', '', (string)(self::value($entry, 'market_location') ?? '')) ?? '';
            if ($malo !== '' && (string)($meter['malo_id'] ?? '') === $malo) $by = true;
        }
        if ($contract !== null) {
            foreach (['contract_number', 'customer_number'] as $f) {
                $n = self::value($entry, $f);
                if (is_string($n) && (self::sameId((string)($contract['contract_number'] ?? ''), $n) || self::sameId((string)($contract['customer_number'] ?? ''), $n))) $by = true;
            }
        }
        $ctx['utility_by_bestand'] = $by;
        // Preise aus der Rechnung gegen die Preiszeile des Vertrags am selben Tag.
        // v3.7.0 (treffsicher, Nachbesserung 2) — brutto gegen brutto: Ein Nettopreis mit
        // gelesenem Steuersatz zählt umgerechnet. Passt er nicht, aber der Nettopreis ist
        // derselbe wie im Vertrag und nur der Satz ein anderer (der Satz des Vertrags
        // gelesen in seinen Dokumenten oder in derselben Rechnung), heißt das
        // 'vat_changed': keine Marke, eine neue Preiszeile ab dem Tag der Rechnung.
        if ($contract !== null && ($entry['type'] ?? '') === 'invoice') {
            $fields = (array)$entry['extraction']['fields'];
            $wp = ContractService::workingPricesFor($contract, $meter !== null ? (string)$meter['id'] : null);
            $taxed = null;
            foreach ((array)($fields['working_prices']['items'] ?? []) as $i => $it) {
                $v = $it['value'] ?? [];
                if (!is_numeric($v['ct'] ?? null) || !is_string($v['from'] ?? null)) continue;
                $known = $this->contracts->valueOnDate($wp, 'ct_per_kwh', (string)$v['from']);
                $tax = Evidence::itemTax($it);
                $gross = Evidence::grossOf((float)$v['ct'], $tax);
                $ok = $known !== null && abs($known - $gross) <= self::PRICE_TOL;
                if (!$ok && $known !== null && $tax !== null) {
                    $taxed ??= $this->taxedPrices($contract, $fields, 'working');
                    $ok = self::sameNetOtherRate([$known], Evidence::netOf((float)$v['ct'], $tax), $tax['vat_pct'], $taxed) ? 'vat_changed' : false;
                }
                $ctx['prices']['working_prices'][$i] = $ok;
            }
            $bp = self::value($entry, 'base_price');
            $from = self::value($entry, 'period_from');
            if (is_numeric($bp) && is_string($from)) {
                $known = $this->contracts->valueOnDate((array)($contract['base_prices'] ?? []), 'eur_per_month', $from);
                $per = self::value($entry, 'base_price_period');
                $tax = Evidence::fieldTax($fields, 'base_price');
                $gross = Evidence::grossOf((float)$bp, $tax);
                $ok = $known !== null
                    && (($per !== 'year' && abs($known - $gross) <= self::PRICE_TOL) || ($per !== 'month' && abs(12 * $known - $gross) <= 12 * self::PRICE_TOL));
                if (!$ok && $known !== null && $tax !== null) {
                    // je Monat; ohne Angabe der Periode beide Lesarten
                    $net = Evidence::netOf((float)$bp, $tax);
                    $monthly = array_merge($per !== 'year' ? [$net] : [], $per !== 'month' ? [$net / 12] : []);
                    $taxed = $this->taxedPrices($contract, $fields, 'base');
                    foreach ($monthly as $n) if (self::sameNetOtherRate([$known], $n, $tax['vat_pct'], $taxed)) $ok = 'vat_changed';
                }
                $ctx['prices']['base_price'] = $ok;
            }
            // v3.9.0 (F1034) — Bestandteile eines Arbeitspreises zählen zusammen gegen den Vertrag
            foreach (InvoicePrices::workingGroups($fields) as $g) {
                if (!$g['merged']) continue;
                $known = $this->contracts->valueOnDate($wp, 'ct_per_kwh', $g['from']);
                foreach ($g['items'] as $i) $ctx['prices']['working_prices'][$i] = $known !== null && abs($known - $g['value']) <= self::PRICE_TOL;
            }
            // v3.9.0 (F1034) — Wasser: je Sparte und Abschnitt gegen die Zeile des Vertrags an dem Tag
            if (is_array($contract['trinkwasser'] ?? null)) {
                $map = ['working' => ['working_prices', 'ct_per_m3'], 'base' => ['base_prices', 'eur_per_month'], 'rate' => ['rates', 'eur_per_m2_year']];
                foreach (InvoicePrices::water($fields) as $section => $kinds) {
                    foreach ($kinds as $kind => $rows) {
                        [$list, $key] = $map[$kind];
                        foreach ($rows as $row) {
                            $known = $this->contracts->valueOnDate((array)($contract[$section][$list] ?? []), $key, $row['from']);
                            $area = $kind === 'rate' ? $this->contracts->valueOnDate((array)($contract[$section][$list] ?? []), 'versiegelte_flaeche_m2', $row['from']) : null;
                            $ok = $known !== null && abs($known - (float)$row['value']) <= self::PRICE_TOL
                                && ($kind !== 'rate' || ($area !== null && $row['area'] !== null && abs($area - (float)$row['area']) < 0.0005));
                            foreach ($row['items'] as $i) $ctx['prices']['water_prices'][$i] = $ok;
                        }
                    }
                }
            }
        }
        return $ctx;
    }

    /** v3.7.0 (treffsicher, Nachbesserung 2) — Dokumente am Vertrag (Posteingang, nach Anhang), für den Steuersatz laut Bestätigung. */
    private ?\Closure $documents = null;

    /** @param \Closure(list<string>): list<array<string,mixed>> $byAttachment Einträge des Posteingangs zu diesen Anhängen */
    public function attachDocuments(\Closure $byAttachment): void
    {
        $this->documents = $byAttachment;
    }

    /**
     * v3.7.0 (treffsicher, Nachbesserung 2) — Bruttopreise mit gelesenem Steuersatz,
     * die zum Vertrag gehören können: aus den Dokumenten am Vertrag (Bestätigung,
     * Preisänderung; ihre Preise sind brutto, der Satz steht im Zitat oder im Feld
     * `vat_pct`) und aus der Rechnung selbst (jede Zeile mit gelesenem Satz).
     * Arbeitspreise in ct/kWh, Grundpreise je Monat.
     *
     * @param array<string,array<string,mixed>> $invoiceFields
     * @return list<array{gross: float, vat_pct: float}>
     */
    private function taxedPrices(array $contract, array $invoiceFields, string $what): array
    {
        $out = [];
        if ($what === 'working') {
            foreach ((array)($invoiceFields['working_prices']['items'] ?? []) as $it) {
                $tax = Evidence::itemTax($it);
                if ($tax !== null && is_numeric($it['value']['ct'] ?? null)) $out[] = ['gross' => Evidence::grossOf((float)$it['value']['ct'], $tax), 'vat_pct' => $tax['vat_pct']];
            }
        }
        $ids = array_values(array_filter(array_map('strval', (array)($contract['attachment_ids'] ?? []))));
        if ($ids === [] || $this->documents === null) return $out;
        foreach (($this->documents)($ids) as $doc) {
            $f = (array)($doc['extraction']['fields'] ?? []);
            $type = (string)($doc['type'] ?? '');
            $names = match ($type) {
                'contract_confirmation' => $what === 'working' ? ['working_price'] : ['base_price'],
                'price_change' => $what === 'working' ? ['working_price_new', 'working_price_old'] : ['base_price_new', 'base_price_old'],
                default => [],
            };
            foreach ($names as $n) {
                $v = self::value($doc, $n);
                if (!is_numeric($v)) continue;
                // brutto laut Schema; der Satz aus dem Zitat des Preises oder aus `vat_pct` (mit dessen Zitat)
                // Nachbesserung 5 — nur gefundene Zitate (Evidence::foundQuote)
                $quotes = implode(' | ', array_filter([Evidence::foundQuote((array)($f[$n] ?? [])), Evidence::foundQuote((array)($f['vat_pct'] ?? []))], 'is_string'));
                $tax = Evidence::taxOf($quotes, 'gross', $f['vat_pct']['value'] ?? null);
                if ($tax === null) continue;
                $value = (float)$v;
                if ($what === 'base') $value = self::value($doc, 'base_price_period') === 'year' ? $value / 12 : $value;
                $out[] = ['gross' => $value, 'vat_pct' => $tax['vat_pct']];
            }
        }
        return $out;
    }

    /**
     * Gleicher Nettopreis, anderer Steuersatz? Ein Vertragspreis (brutto) mit
     * gelesenem Satz, der vom Satz der Rechnung abweicht und herausgerechnet
     * denselben Nettopreis ergibt.
     *
     * @param list<float> $known Vertragspreise (brutto) am Tag
     * @param list<array{gross: float, vat_pct: float}> $taxed
     */
    private static function sameNetOtherRate(array $known, float $net, float $rate, array $taxed): bool
    {
        foreach ($known as $k) {
            foreach ($taxed as $t) {
                if (abs($t['gross'] - $k) > self::PRICE_TOL || abs($t['vat_pct'] - $rate) < 0.001) continue;
                if (abs($k / (1 + $t['vat_pct'] / 100) - $net) <= self::PRICE_TOL) return true;
            }
        }
        return false;
    }

    /**
     * Wert eines Felds, wenn er sicher ist (nicht markiert oder bestätigt); ein
     * markierter Wert kommt in `$withheld` und wird nicht übernommen.
     *
     * @param array<string,mixed> $entry
     * @param list<string> $withheld
     */
    private static function sure(array $entry, string $name, array &$withheld): mixed
    {
        $v = self::value($entry, $name);
        if ($v === null || $v === '') return null;
        if (self::flagged($entry, $name)) { $withheld[] = $name; return null; }
        return $v;
    }

    /**
     * Offene Punkte eines Vorschlags: Felder, die im Dokument fehlen, und
     * unsichere, die nicht übernommen werden.
     *
     * @param list<string> $fields
     * @param list<string> $withheld
     * @return list<array{field: string, reason: string}>
     */
    private static function openPoints(array $entry, array $fields, array $withheld = []): array
    {
        $out = [];
        foreach ($fields as $f) {
            $v = self::value($entry, $f);
            if (in_array($f, $withheld, true)) $out[] = ['field' => $f, 'reason' => 'unsure'];
            elseif ($v === null || $v === '' || $v === []) $out[] = ['field' => $f, 'reason' => 'missing'];
        }
        return $out;
    }

    // ── Vorschläge ───────────────────────────────────────────────────────

    /**
     * @param array<string,mixed> $entry
     * @param array{utility: ?string, meter_id: ?string, contract_id: ?string} $as
     * @return list<array<string,mixed>>
     */
    public function build(array $entry, array $as): array
    {
        $type = (string)($entry['type'] ?? '');
        if (!InboxSchema::extracts($type) || !is_array($entry['extraction']['fields'] ?? null)) return [];
        $u = $as['utility'] ?? null;
        if (!is_string($u) || !Utilities::exists($u)) return [];
        $entry = $this->marks($entry, $as);   // v3.7.0 (treffsicher) — Marken nach dem Bestand
        // v3.13.0 (Paket F) — Entscheidungen je Listeneintrag: bestätigt ohne Marke, korrigiert mit dem neuen Wert,
        // verworfen ohne Vorschlag (die gespeicherte Auslesung bleibt, wie sie gelesen wurde)
        $entry = ItemEdits::apply($entry);
        $meter = !empty($as['meter_id']) ? $this->meters->get($u, (string)$as['meter_id']) : null;
        $contract = !empty($as['contract_id']) && Utilities::hasContracts($u) ? $this->contracts->get($u, (string)$as['contract_id']) : null;
        $ctx = ['entry' => $entry, 'u' => $u, 'meter' => $meter, 'contract' => $contract,
                'att' => (string)($entry['attachment_id'] ?? ''), 'name' => (string)($entry['name'] ?? '')];
        $out = match ($type) {
            'invoice'               => $this->invoice($ctx),
            'contract_confirmation' => $this->confirmation($ctx),
            'price_change'          => $this->priceChange($ctx),
            'cancellation'          => $this->cancellation($ctx),
            'supply_start'          => $this->supplyStart($ctx),
            'meter_change'          => $this->meterChange($ctx),
            'reading_request'       => $this->readingRequest($ctx),
            'advance_change'        => $this->advanceChange($ctx),
            // v3.15.0 (#82) — nur an einem Zähler der Einspeisung, auch wenn von Hand anders zugeordnet
            FeedInCredit::TYPE      => $u === FeedInCredit::UTILITY ? (new FeedInCredit($this->feedInPayouts))->proposals($entry, $meter, $this->today()) : [],
            default                 => [],
        };
        $fields = $entry['extraction']['fields'];
        foreach ($out as &$p) {
            // v3.7.0 (treffsicher) — markiert nur ein Zweifel an einem Kernfeld des Vorschlags
            $why = (array)($p['reasons'] ?? []);
            foreach ((array)($p['core'] ?? $p['sources']) as $s) {
                if (self::flagged($entry, $s)) $why[] = ['field' => $s, 'reasons' => array_values((array)($fields[$s]['reasons'] ?? []))];
            }
            $p['reasons'] = $why;
            $p['check'] = (bool)($p['check'] ?? false) || $why !== [];
            $hints = array_values((array)($p['hints'] ?? []));   // Nachbesserung 2 — net_price, vat_changed am Preis
            foreach ($p['sources'] as $s) {
                if (!array_key_exists($s, (array)($entry['edits'] ?? [])) && in_array('estimated', (array)($fields[$s]['reasons'] ?? []), true)) $hints[] = ['field' => $s, 'reason' => 'estimated'];
            }
            $p['hints'] = $hints;
            $p['open'] = array_values((array)($p['open'] ?? []));
            // v3.10.0 — eine erkannte Rechnungskorrektur (`replaces`) ist vorab angehakt wie etwas Neues
            $p['checked'] = $p['status'] === 'new' || $p['status'] === 'overlap' || ($p['status'] === 'conflict' && !empty($p['replaces']))
                ? !$p['check'] && empty($p['optional']) : false;
            $p['id'] = 'p_' . substr(sha1($p['kind'] . '|' . json_encode($p['data'], JSON_UNESCAPED_UNICODE)), 0, 12);
        }
        unset($p);
        // v3.9.0 (F1034) — „Rechnung buchen“ am Vertrag aus dieser Rechnung geht nur mit ihm (`requires`,
        // wie der Entwurf): ohne seinen Haken gesperrt, mit ihm wieder wie vorbelegt (`checked_with`).
        // Seine Preise und sein Abschlagsplan stehen im Vorschlag selbst, nie ohne ihn.
        $forBill = array_values(array_filter($out, fn($x) => $x['kind'] === 'contract_create' && !empty($x['data']['for_bill'])))[0] ?? null;
        foreach ($out as &$p) {
            if ($p['kind'] === 'bill_book' && !empty($p['data']['contract_new']) && $forBill !== null) {
                $p['requires'] = $forBill['id'];
                $p['checked_with'] = $p['checked'];
                $p['checked'] = $p['checked'] && $forBill['checked'];   // v3.15.1 (#140) — ist der Vertrag nicht vorab angehakt, das Buchen auch nicht
            }
        }
        unset($p);
        return $out;
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $extra detail, check, optional — gehen vor
     */
    private static function p(string $kind, string $label, array $params, array $data, array $sources, string $status = 'new', array $extra = []): array
    {
        return $extra + ['kind' => $kind, 'label_key' => 'inbox.proposal.' . $label, 'params' => $params, 'data' => $data,
                'sources' => $sources, 'status' => $status, 'detail' => null];
    }

    /**
     * v3.11.0 (F1035, Paket rechnung) — Felder der Rechnung für „Deine Rechte als Kunde“ aus der
     * Auslesung (Auslese-Schema 7), nur was das Dokument sicher nennt (markierte Werte und
     * Listeneinträge bleiben draußen):
     *   issued_on          Rechnungsdatum = `document_date` (Befund B5: bis v3.10 nicht übernommen;
     *                      A1 und die Buchung hängen daran)
     *   reading_estimated  {start, end}: die Rechnung nennt den Anfangs- bzw. Endstand geschätzt
     *                      (`reading_old_estimated`/`reading_new_estimated`, je Zähler in
     *                      `meter_readings`); nur, wenn einer davon geschätzt ist (A5)
     *   items              Gutschriften (`credits`, Art `credit`, Betrag negativ wie im Formular)
     *                      und das Messentgelt (`metering_fee`, Art `metering` mit netto/brutto
     *                      und Steuersatz) — A4, A6
     *   notice             Wasser: Gebührenbescheid (`fee_notice`) mit Bescheiddatum
     *                      (`document_date`), Rechtsbehelf laut Belehrung und Aktenzeichen (A7)
     *   invoice_number     v3.11.0 (integration) — Rechnungsnummer (Auslese-Schema seit Version 6),
     *                      Bezug in den Briefen
     * Der Zugang (`received_on`) bleibt leer: Den Tag, an dem die Rechnung kam, kennt das
     * Dokument nicht.
     *
     * @param array<string,mixed> $e Eintrag des Posteingangs
     * @param array<string,mixed> $fields Felder der Auslesung
     * @return array<string,mixed>
     */
    public static function rightsFields(string $u, array $e, array $fields): array
    {
        $out = [];
        $date = self::value($e, 'document_date');
        $date = is_string($date) && Dates::isIsoDate($date) && !self::flagged($e, 'document_date') ? $date : null;
        if ($date !== null) $out['issued_on'] = $date;
        $num = self::value($e, 'invoice_number');
        if ((is_string($num) || is_int($num)) && trim((string)$num) !== '' && !self::flagged($e, 'invoice_number')) {
            $out['invoice_number'] = mb_substr(trim((string)$num), 0, 80);
        }
        $start = self::value($e, 'reading_old_estimated') === true;
        $end = self::value($e, 'reading_new_estimated') === true;
        foreach ((array)($fields['meter_readings']['items'] ?? []) as $it) {
            $v = (array)($it['value'] ?? []);
            $ends = (array)($it['estimated_ends'] ?? [!empty($v['estimated']), !empty($v['estimated'])]);
            $start = $start || !empty($ends[0]);
            $end = $end || !empty($ends[1]);
        }
        if ($start || $end) $out['reading_estimated'] = ['start' => $start, 'end' => $end];
        $items = [];
        foreach ((array)($fields['credits']['items'] ?? []) as $it) {
            $v = (array)($it['value'] ?? []);
            if (($it['status'] ?? '') === 'check' || !is_numeric($v['amount'] ?? null) || (float)$v['amount'] == 0.0) continue;
            $items[] = ['label' => mb_substr(trim((string)($v['label'] ?? '')), 0, 120), 'amount_eur' => -round(abs((float)$v['amount']), 2), 'kind' => 'credit'];
        }
        $fee = self::value($e, 'metering_fee');
        if (is_numeric($fee) && (float)$fee > 0 && !self::flagged($e, 'metering_fee')) {
            $item = ['label' => '', 'amount_eur' => round((float)$fee, 2), 'kind' => 'metering'];
            $basis = self::value($e, 'metering_fee_basis');
            if (in_array($basis, BillService::PRICE_BASES, true)) $item['basis'] = $basis;
            $vat = self::value($e, 'metering_fee_vat_pct');
            if (is_numeric($vat) && (float)$vat >= 0 && (float)$vat <= 30) $item['vat_pct'] = round((float)$vat, 2);
            $items[] = $item;
        }
        if ($items !== []) $out['items'] = $items;
        if ($u === 'wasser' && self::value($e, 'fee_notice') === true && $date !== null) {
            $remedy = self::value($e, 'remedy');
            $file = self::value($e, 'file_number');
            $out['notice'] = ['public_law' => true, 'dated_on' => $date,
                'remedy' => in_array($remedy, BillService::NOTICE_REMEDIES, true) && !self::flagged($e, 'remedy') ? $remedy : null,
                'file_number' => is_string($file) && trim($file) !== '' ? mb_substr(trim($file), 0, 80) : null];
        }
        return $out;
    }

    /**
     * v3.15.0 (E15) — Teilmengen der Rechnung aus der Auslesung (`quantity_parts`, Auslese-Schema 8), so wie
     * BillService::quantityParts sie speichert: nur bei Arten, die in kWh abrechnen, nur ab zwei Zeilen (eine Zeile ist
     * die ganze Menge) und nur, wenn keine Zeile markiert ist — eine fehlende Zeile deckte den Zeitraum nicht. Dann
     * bleiben alle draußen, und der Vorschlag nennt den offenen Punkt (`unsure`); bestätigt oder korrigiert der Nutzer
     * die Zeile (Inbox\ItemEdits), kommen sie mit. Netto/brutto mit Satz nur, wenn der Satz gelesen ist
     * (Evidence::itemTax); sonst die Basis allein, wie sie dasteht (dann vergleicht „Rechnung prüfen“ den Preis nicht).
     *
     * @param array<string,mixed> $fields Felder der Auslesung
     * @return array{0: list<array<string,mixed>>|null, 1: list<array{field: string, reason: string}>}
     */
    public static function quantityParts(string $u, array $fields, string $from, string $to): array
    {
        $items = array_values(array_filter((array)($fields['quantity_parts']['items'] ?? []), fn($it) => is_array($it) && ($it['status'] ?? '') !== 'discarded'));
        if ($u === 'wasser') return self::waterQuantityParts($items, $from, $to);   // v3.15.0 (E41) — je Sparte
        if (count($items) < 2 || (Utilities::get($u)['consumption_unit'] ?? null) !== 'kWh') return [null, []];
        $out = [];
        foreach ($items as $it) {
            $v = (array)($it['value'] ?? []);
            // markiert, unvollständig oder außerhalb des Zeitraums der Rechnung (das Speichern wiese sie ab): offen
            if (($it['status'] ?? '') === 'check' || !Dates::isIsoDate($v['from'] ?? null) || !Dates::isIsoDate($v['to'] ?? null) || !is_numeric($v['kwh'] ?? null)
                || $v['from'] > $v['to'] || $v['from'] < $from || $v['to'] > $to || (float)$v['kwh'] < 0 || (float)$v['kwh'] > 1e8) {
                return [null, [['field' => 'quantity_parts', 'reason' => 'unsure']]];
            }
            $row = ['from' => (string)$v['from'], 'to' => (string)$v['to'], 'kwh' => round((float)$v['kwh'], 4)];
            // in den Grenzen des Speicherns (BillService::quantityParts), sonst ohne den Wert
            if (is_numeric($v['ct'] ?? null) && (float)$v['ct'] >= 0 && (float)$v['ct'] <= \Energietracker\Support\FieldRules::PRICE_MAX) $row['ct_per_kwh'] = round((float)$v['ct'], 4);
            if (is_numeric($v['amount'] ?? null) && (float)$v['amount'] >= 0 && (float)$v['amount'] <= 1e7) $row['amount_eur'] = round((float)$v['amount'], 2);
            $tax = Evidence::itemTax($it);
            if ($tax !== null) $row += ['basis' => $tax['net'] ? 'net' : 'gross', 'vat_pct' => round((float)$tax['vat_pct'], 2)];
            elseif (in_array($v['basis'] ?? null, BillService::PRICE_BASES, true)) $row['basis'] = (string)$v['basis'];
            $out[] = $row;
        }
        usort($out, fn($a, $b) => strcmp($a['from'], $b['from']));
        return [$out, []];
    }

    /**
     * v3.15.0 (E41) — Teilmengen einer Wasserrechnung aus der Auslesung, so wie BillService::waterQuantityParts sie
     * speichert: nur wenn eine Sparte mindestens zwei Zeilen hat (eine Zeile je Sparte ist keine Aufteilung), dann alle
     * Zeilen beider Sparten. Eine markierte, unvollständige (ohne Sparte oder Menge in m³) oder außerhalb des Zeitraums
     * liegende Zeile hält alle zurück (`unsure`), wie bei Gas und Strom. Der Preis steht in € je m³ auf der Rechnung; an
     * der Rechnung steht er in ct je m³ wie im Wasservertrag. Netto/brutto mit Satz nur, wenn der Satz gelesen ist (der
     * Satz ist je Sparte verschieden; Evidence::itemTax).
     *
     * @param list<array<string,mixed>> $items Einträge der Auslesung (ohne verworfene)
     * @return array{0: list<array<string,mixed>>|null, 1: list<array{field: string, reason: string}>}
     */
    private static function waterQuantityParts(array $items, string $from, string $to): array
    {
        $lines = array_count_values(array_filter(array_map(fn($it) => $it['value']['section'] ?? null, $items),
            fn($s) => in_array($s, BillService::WATER_PART_SECTIONS, true)));
        if ($lines === [] || max($lines) < 2) return [null, []];
        $out = [];
        foreach ($items as $it) {
            $v = (array)($it['value'] ?? []);
            $usable = ($it['status'] ?? '') !== 'check' && in_array($v['section'] ?? null, BillService::WATER_PART_SECTIONS, true)
                && Dates::isIsoDate($v['from'] ?? null) && Dates::isIsoDate($v['to'] ?? null) && $from <= $v['from'] && $v['from'] <= $v['to'] && $v['to'] <= $to
                && is_numeric($v['m3'] ?? null) && (float)$v['m3'] >= 0 && (float)$v['m3'] <= 1e7;
            if (!$usable) return [null, [['field' => 'quantity_parts', 'reason' => 'unsure']]];
            $row = ['section' => (string)$v['section'], 'from' => (string)$v['from'], 'to' => (string)$v['to'], 'm3' => round((float)$v['m3'], 4)];
            // € je m³ wie gedruckt → ct je m³ (in den Grenzen des Speicherns, sonst ohne den Wert)
            $ct = is_numeric($v['eur_per_m3'] ?? null) ? round((float)$v['eur_per_m3'] * 100, 4) : null;
            if ($ct !== null && $ct >= 0 && $ct <= \Energietracker\Support\FieldRules::PRICE_MAX) $row['ct_per_m3'] = $ct;
            if (is_numeric($v['amount'] ?? null) && (float)$v['amount'] >= 0 && (float)$v['amount'] <= 1e7) $row['amount_eur'] = round((float)$v['amount'], 2);
            $tax = Evidence::itemTax($it);
            $row += $tax !== null ? ['basis' => $tax['net'] ? 'net' : 'gross', 'vat_pct' => round((float)$tax['vat_pct'], 2)]
                : (in_array($v['basis'] ?? null, BillService::PRICE_BASES, true) ? ['basis' => (string)$v['basis']] : []);
            $out[] = $row;
        }
        $rank = array_flip(BillService::WATER_PART_SECTIONS);
        usort($out, fn($a, $b) => [$rank[$a['section']], $a['from']] <=> [$rank[$b['section']], $b['from']]);
        return [$out, []];
    }

    /**
     * v3.11.0 (integration) — Versorgungsart laut Rechnung: Die Rechnung muss nennen, ob Grundversorgung
     * vorliegt (§ 40 Abs. 2 Satz 1 Nr. 13 EnWG, Prüfbericht 6; Hilfsfeld `basic_supply`). Nur Strom und
     * Gas in einem Land mit Regeln, nur sicher gelesen; sonst null.
     * v3.15.1 (#140) — nur mit Beleg (Evidence::basicSupply).
     */
    private function supplyKindOf(array $c): ?string
    {
        $basic = Evidence::basicSupply($c['entry']);
        if ($basic === null) return null;
        if (!\Energietracker\Config\Rights::isEnergy((string)$this->settings->get('country', 'DE'), (string)$c['u'])) return null;
        return $basic ? 'basic' : 'special';
    }

    private function invoice(array $c): array
    {
        $e = $c['entry']; $u = $c['u']; $m = $c['meter']; $out = [];
        if ($m !== null) {
            foreach ([['reading_new', 'reading_new_date'], ['reading_old', 'reading_old_date']] as $i => [$vf, $df]) {
                $p = $this->readingProposal($c, $df, $vf, $i === 1);
                if ($p !== null) $out[] = $p;
            }
            $out = $this->meterReadings($c, $out);   // v3.7.0 (treffsicher, Nachbesserung 4) — Stände je Zähler, Zählertausch
        }
        $from = self::value($e, 'period_from'); $to = self::value($e, 'period_to');
        $bill = null;
        $fields = $e['extraction']['fields'];
        // v3.9.0 (F1034) — Vertrag aus der Rechnung, für jede Art mit Verträgen (auch Wasser): vor der
        // Rechnung und ihrer Buchung bestimmt, denn beide beziehen sich auf ihn, auch im selben Durchgang
        $created = [];
        if ($m !== null && Utilities::hasContracts($u) && is_string($from) && is_string($to) && $from <= $to) {
            if ($c['contract'] === null) {
                $p = $this->contractFromInvoice($c, $from, $to);
                if ($p !== null) $created[] = $p;
            } else {
                // ein Vertrag des Versorgers rechnet den Zeitraum ab, deckt ihn aber nicht ganz: Vor- bzw.
                // Folgevertrag für die Tage ohne Vertrag, nur als Angebot (den Bestand ändert das nicht)
                foreach ($this->periodGaps($u, (string)$m['id'], $from, $to) as [$gFrom, $gTo, $open]) {
                    $p = $this->contractFromInvoice($c, $gFrom, $gTo, ['end' => $open ? null : $gTo, 'offer' => true]);
                    if ($p !== null) $created[] = $p;
                }
            }
        }
        // der neue Vertrag, an dem die Rechnung hängt und gebucht wird (vorbelegt, nicht nur angeboten)
        $forBill = array_values(array_filter($created, fn($p) => !empty($p['data']['for_bill']) && empty($p['optional'])))[0] ?? null;
        if ($m !== null && Utilities::supportsBillCheck($u) && is_string($from) && is_string($to) && $from <= $to) {
            $advances = self::value($e, 'advances_total') ?? ($fields['advances_paid']['sum'] ?? null);
            $result = self::value($e, 'result_amount');
            $sign = self::resultSign($e);
            $inv = array_filter([
                ($u === 'wasser' ? 'volume_m3' : 'energy_kwh') => self::value($e, 'consumption'),
                'amount_eur'        => self::value($e, 'total_amount'),
                'advances_paid_eur' => $advances,
                'result_eur'        => is_numeric($result) && $sign !== null ? round($sign * abs((float)$result), 2) : null,
            ], fn($v) => $v !== null);
            $withheld = [];
            $billKind = self::sure($e, 'kind', $withheld);
            $data = ['meter_id' => (string)$m['id'], 'contract_id' => $c['contract']['id'] ?? null,
                     'kind' => $billKind === 'final' ? 'final' : 'annual',
                     'period_from' => $from, 'period_to' => $to, 'invoice' => $inv,
                     'note' => '', 'attachment_ids' => $c['att'] !== '' ? [$c['att']] : []]
                // v3.9.0 (F1034) — an den Vertrag aus dieser Rechnung, wenn er im selben Durchgang entsteht (Applier)
                + ($c['contract'] === null && $created !== [] ? ['contract_new' => true] : []);
            // Gas: Zustandszahl und Brennwert laut Rechnung an der Rechnung, für „Rechnung prüfen“
            $factors = [];
            foreach ($u === 'gas' ? (array)($fields['gas_factors']['items'] ?? []) : [] as $item) {
                $v = $item['value'] ?? [];
                if (($item['status'] ?? '') === 'check' || !is_numeric($v['z'] ?? null) || !is_numeric($v['hs'] ?? null) || !is_string($v['from'] ?? null)) continue;
                $factors[] = ['from' => (string)$v['from'], 'to' => is_string($v['to'] ?? null) ? (string)$v['to'] : null,
                              'zustandszahl' => (float)$v['z'], 'brennwert' => (float)$v['hs']];
            }
            if ($factors !== []) $data['factors'] = $factors;
            // v3.15.0 (E15) — Teilmengen der Rechnung (je Zeile „Arbeitspreis“ mit eigenem Zeitraum) für „Rechnung prüfen“
            [$parts, $partsOpen] = self::quantityParts($u, $fields, $from, $to);
            if ($parts !== null) $data['quantity_parts'] = $parts;
            // v3.11.0 (F1035, Paket rechnung) — Rechnungsdatum (B5), geschätzte Ränder, Gutschriften,
            // Messentgelt, Gebührenbescheid: was „Deine Rechte als Kunde“ an der Rechnung prüft
            $data += self::rightsFields($u, $e, $fields);
            // v3.9.0 — der Endstand ist dein gemeldeter Stand eines früheren Tags (reportedEarlier): „Rechnung prüfen“
            // rechnet die Menge bis zu diesem Tag
            foreach ($out as $x) {
                if ($x['kind'] === 'reading' && ($x['data']['date'] ?? null) === $to && !empty($x['detail']['reported_on'])) $data['end_reading_on'] = (string)$x['detail']['reported_on'];
            }
            // v3.11.0 (Skeptiker M5) — den geschätzten Endstand der Rechnung trägt die Rechnung
            // (`estimated_end_reading`), keine Ablesung: Er flösse sonst in den eigenen Verbrauch (ein
            // Stand über deiner späteren Ablesung ließe den Zähler rückwärts laufen). A5 vergleicht ihn
            // mit deinen Ablesungen. Ein schon vorhandener Stand an dem Tag bleibt, wie er ist.
            $after = date('Y-m-d', (int)strtotime($to . ' +1 day'));
            foreach ($out as $i => $x) {
                if ($x['kind'] !== 'reading' || empty($x['data']['is_estimated']) || !in_array($x['data']['date'] ?? null, [$to, $after], true)
                    || ($x['data']['meter_id'] ?? null) !== (string)$m['id']) continue;
                $data['estimated_end_reading'] = ['value' => (float)$x['data']['counter'], 'on' => (string)$x['data']['date']];
                if ($x['status'] !== 'exists') unset($out[$i]);
            }
            $out = array_values($out);
            [$status, $detail] = $this->compareBill($u, (string)$m['id'], $from, $to, $inv);
            $core = ['period_from', 'period_to', 'consumption', 'total_amount', 'result_amount', 'result_kind', 'advances_total', 'advances_paid'];
            // v3.10.0 — Rechnungskorrektur: eine spätere Fassung der erfassten Rechnung desselben Zählers und
            // Zeitraums (correctionOf) ersetzt ihre Werte, vorab angehakt (`replaces`), und ihre Buchung
            $old = $status === 'conflict' && !empty($detail['bill_id']) ? $this->billOrNull($u, (string)$detail['bill_id']) : null;
            $correction = $old !== null ? $this->correctionOf($e, $old) : null;
            $before = $old !== null && isset($old['invoice']['result_eur']) ? (float)$old['invoice']['result_eur'] : null;
            $bill = self::p('bill', $correction !== null ? 'billCorrection' : 'bill',
                ['from' => $from, 'to' => $to, 'result' => $inv['result_eur'] ?? null] + ($correction !== null ? ['before' => $before] : []),
                $data, ['period_from', 'period_to', 'consumption', 'total_amount', 'result_amount', 'result_kind', 'advances_total', 'advances_paid', 'kind',
                    ...($parts !== null ? ['quantity_parts'] : [])], $status,   // v3.15.0 (E15) — Herkunft der Teilmengen
                ['core' => $core, 'open' => [...self::openPoints($e, ['consumption', 'total_amount'], $withheld), ...$partsOpen, ...self::unreadPrices($c, $created)]]
                + ($correction !== null ? ['replaces' => true, 'correction' => $correction] : []));
            $bill['detail'] = $detail;
            // v3.11.0 (Nachprüfung NP5, additiv) — schon in der Prüfansicht: Der geschätzte Endstand liefe gegen eine
            // eigene Ablesung rückwärts (dieselbe Regel wie beim Speichern im Formular, BillService::backwardsNeighbor)
            if (is_array($data['estimated_end_reading'] ?? null)) {
                $nb = BillService::backwardsNeighbor($u, $data + ['meter_id' => (string)$m['id']], $this->readings, $this->meters);
                if ($nb !== null) $bill['estimate_backwards'] = $nb;
            }
            $out[] = $bill;
            $booked = $detail !== null && !empty($detail['special_payment_id']);
            $newResult = isset($inv['result_eur']) ? (float)$inv['result_eur'] : null;
            if ($correction !== null && $booked && $newResult !== null && Utilities::hasSpecialPayments($u)) {
                // v3.10.0 — die gebuchte Rechnung bekommt ein anderes Ergebnis (auch 0 €): Buchung ersetzen;
                // dasselbe Ergebnis ist schon gebucht
                $same = $newResult !== null && $before !== null && abs($newResult - $before) < 0.005;
                $out[] = self::p('bill_book', $same ? 'billBook' : 'billRebook', ['result' => $newResult, 'before' => $before],
                    ['period_from' => $from, 'period_to' => $to] + ($same ? [] : ['rebook' => true]),
                    $bill['sources'], $same ? 'exists' : 'conflict',
                    ['core' => $core, 'detail' => ['bill_id' => (string)$detail['bill_id'], 'special_payment_id' => (string)$detail['special_payment_id'], 'before' => $before]]
                    + ($same ? [] : ['replaces' => true]));
            } elseif ($newResult !== null && $newResult != 0.0 && Utilities::hasSpecialPayments($u)) {
                // Buchen setzt die Rechnung voraus: dieselben Quellen, also dieselbe Marke
                // v3.7.0 (treffsicher) — ohne Vertrag dieses Versorgers nur als Angebot: Gebucht
                // wird dann am Vertrag aus dem Dokument (anhaken) oder gar nicht (Applier::book)
                // v3.9.0 (F1034) — mit dem vorbelegten Vertrag aus dieser Rechnung gebucht dort (nicht mehr nur Angebot)
                $out[] = self::p('bill_book', 'billBook', ['result' => $inv['result_eur']], ['period_from' => $from, 'period_to' => $to]
                    + ($forBill !== null && !$booked ? ['contract_new' => true] : []),
                    $bill['sources'], $booked ? 'exists' : 'new', ['core' => $core]
                    + ($c['contract'] === null && !$booked ? ($forBill !== null ? [] : ['optional' => true, 'open' => [['field' => 'contract', 'reason' => 'missing']]]) : []));
            }
        }
        $ct = $c['contract'];
        // v3.11.0 (integration) — Versorgungsart laut Rechnung an den Vertrag, wenn dort noch keine steht:
        // als Vorschlag, nicht still (eine vorhandene Angabe bleibt; der Vertrag aus der Rechnung trägt sie selbst)
        $kind = $this->supplyKindOf($c);
        if ($kind !== null && $ct !== null && !in_array($ct['supply_kind'] ?? null, ContractService::SUPPLY_KINDS, true)) {
            $out[] = self::p('contract_supply_kind', $kind === 'basic' ? 'supplyKindBasic' : 'supplyKindSpecial', ['provider' => (string)($ct['provider'] ?? '')],
                ['contract_id' => (string)$ct['id'], 'supply_kind' => $kind], ['basic_supply']);
        }
        $adv = self::value($e, 'advance_new');
        if ($ct !== null && is_numeric($adv)) {
            // v3.9.0 (F1034) — der neue Abschlagsplan mit Rhythmus: ab dem ersten genannten Termin, je Termin
            $plan = InvoicePrices::advancePlan($e);
            $advFrom = $plan['from'] ?? self::value($e, 'advance_new_from');
            $assumed = !is_string($advFrom) || $advFrom === '';
            if ($assumed && is_string($to)) $advFrom = InvoicePrices::assumedAdvanceFrom($to);   // v3.15.0 (N4, Lektion 26)
            if (is_string($advFrom) && $advFrom !== '') {
                // Der neue Abschlag gehört zum Vertrag, der dann läuft — oft schon der
                // Folgevertrag, v3.7.0 (treffsicher) aber nur beim selben Versorger
                $target = $this->advanceTarget($u, $m, $ct, $advFrom);
                if ($target !== null) {
                    $out[] = $this->withRhythm($this->priceEntry('contract_advance', 'advance', $target, 'advance_payments', 'amount_eur', $advFrom, (float)$adv,
                        ['advance_new', 'advance_new_from'], ($assumed ? ['check' => true, 'assumed' => 'date',
                            'reasons' => [['field' => 'advance_new_from', 'reasons' => ['assumed']]]] : [])
                            // v3.15.1 (#140) — ein unsicherer Fälligkeitstag zählt nicht und bleibt genannt
                            + (InvoicePrices::unsureDates($e) ? ['open' => [['field' => 'advance_new_dates', 'reason' => 'unsure']]] : [])), $target, $plan);
                } else {
                    // v3.15.1 (#140) — ab dann liefert ein anderer Versorger: kein Vorschlag, die Rechnung nennt den Abschlag
                    foreach ($out as &$x) if ($x['kind'] === 'bill') $x['open'][] = ['field' => 'advance_new', 'reason' => 'unsure'];
                    unset($x);
                }
            }
        }
        if ($u === 'gas') {
            foreach ($fields['gas_factors']['items'] ?? [] as $item) {
                $v = $item['value'] ?? [];
                if (!is_numeric($v['z'] ?? null) || !is_numeric($v['hs'] ?? null) || !is_string($v['from'] ?? null)) continue;
                $out[] = $this->gasFactor((string)$v['from'], (float)$v['z'], (float)$v['hs'], $item);
            }
        }
        if ($ct !== null && $u !== 'wasser' && !Utilities::isFeedIn($u)) {
            // v3.7.0 (treffsicher) — Preise aus der Rechnung: markiert nur, wenn sie von
            // der Preiszeile des Vertrags am selben Tag abweichen oder keine bekannt
            // ist; passt der Preis (Rundung), ist er vorhanden, ohne Marke
            // v3.7.0 (treffsicher, Nachbesserung 2) — ein Nettopreis mit gelesenem Satz geht
            // brutto in den Vertrag (Hinweis net_price); gleicher Nettopreis mit anderem Satz:
            // neue Preiszeile ab dem Tag der Rechnung, ohne Marke (Hinweis vat_changed)
            $taxHints = fn(array $reasons, string $field): array => array_values(array_map(fn($r) => ['field' => $field, 'reason' => $r],
                array_intersect(['net_price', 'vat_changed'], $reasons)));
            // v3.9.0 (F1034) — Bestandteile eines Arbeitspreises (Energiesteuer, CO₂-Preis) als ein Preis
            $all = InvoicePrices::workingGroups($fields);
            $groups = array_values(array_filter($all, fn($g) => $g['merged']));
            $inGroup = array_fill_keys(array_merge([], ...array_column($groups, 'items')), true);
            // v3.15.1 (#140) — mehrere Preise am selben Tag: jeder bleibt zu prüfen, auch wenn alle bestätigt sind
            $ambiguous = array_fill_keys(array_merge([], ...array_column(array_filter($all, fn($g) => !empty($g['ambiguous'])), 'items')), true);
            foreach ($fields['working_prices']['items'] ?? [] as $idx => $item) {
                $v = $item['value'] ?? [];
                if (!is_numeric($v['ct'] ?? null) || !is_string($v['from'] ?? null) || isset($inGroup[$idx])) continue;
                $open = isset($ambiguous[$idx]) && !in_array('price_matches', (array)($item['reasons'] ?? []), true);
                $p = $this->priceEntry('contract_price', 'workingPrice', $ct, 'working_prices', 'ct_per_kwh', (string)$v['from'],
                    Evidence::grossOf((float)$v['ct'], Evidence::itemTax($item)),
                    ['working_prices'], ['core' => [], 'check' => ($item['status'] ?? '') === 'check' || $open,
                        'reasons' => ($item['status'] ?? '') === 'check' ? [['field' => 'working_prices', 'reasons' => array_values((array)($item['reasons'] ?? []))]]
                            : ($open ? [['field' => 'working_prices', 'reasons' => ['price_from_invoice']]] : []),
                        'hints' => $taxHints((array)($item['reasons'] ?? []), 'working_prices')]);
                if (in_array('price_matches', (array)($item['reasons'] ?? []), true)) { $p['status'] = 'exists'; $p['detail'] = null; }
                $out[] = $p;
            }
            foreach ($groups as $g) {
                $items = array_map(fn($i) => (array)($fields['working_prices']['items'][$i] ?? []), $g['items']);
                $flagged = array_values(array_filter($items, fn($it) => ($it['status'] ?? '') === 'check'));
                $p = $this->priceEntry('contract_price', 'workingPrice', $ct, 'working_prices', 'ct_per_kwh', $g['from'], $g['value'],
                    ['working_prices'], ['core' => [], 'check' => $flagged !== [],
                        'reasons' => $flagged !== [] ? [['field' => 'working_prices', 'reasons' => array_values(array_unique(array_merge(...array_map(fn($it) => (array)($it['reasons'] ?? []), $flagged))))]] : [],
                        'hints' => $taxHints(array_merge(...array_map(fn($it) => (array)($it['reasons'] ?? []), $items)), 'working_prices')],
                    ['parts' => $g['parts']]);
                if (array_filter($items, fn($it) => !in_array('price_matches', (array)($it['reasons'] ?? []), true)) === []) { $p['status'] = 'exists'; $p['detail'] = null; }
                $out[] = $p;
            }
            $bp = self::value($e, 'base_price');
            if (is_numeric($bp) && is_string($from)) {
                $bp = Evidence::grossOf((float)$bp, Evidence::fieldTax($fields, 'base_price'));
                $monthly = self::value($e, 'base_price_period') === 'year' ? round($bp / 12, 4) : $bp;
                $p = $this->priceEntry('contract_base_price', 'basePrice', $ct, 'base_prices', 'eur_per_month', $from, $monthly,
                    ['base_price', 'base_price_period'], ['hints' => $taxHints((array)($fields['base_price']['reasons'] ?? []), 'base_price')]);
                if (in_array('price_matches', (array)($fields['base_price']['reasons'] ?? []), true)) { $p['status'] = 'exists'; $p['detail'] = null; }
                $out[] = $p;
            }
        }
        // v3.9.0 (F1034) — Wasser: Preise je Sparte und Abschnitt am Vertrag des Versorgers, brutto,
        // Bestandteile zusammengezählt; wie im Vertrag „schon vorhanden“, sonst zu prüfen
        if ($ct !== null && $u === 'wasser') array_push($out, ...$this->waterPriceEntries($ct, $fields, $e));
        // v3.7.0 (treffsicher) — kein Vertrag dieses Versorgers: aus der Rechnung anlegen; v3.9.0 (F1034)
        // für jede Art und vorbelegt, wenn am Zähler im Zeitraum kein Vertrag gilt (oben bestimmt)
        array_push($out, ...$created);
        array_push($out, ...$this->identifiers($c));
        return $out;
    }

    /**
     * v3.15.1 (#140) — Preise der Rechnung, aus denen kein Vorschlag wird, als offener Punkt an der Rechnung: am bestehenden
     * Vertrag die Zeilen ohne Einheit, Tag oder Sparte; ohne Vertrag und ohne Versorger, aus dem einer entstünde
     * (`$created` leer), alle Preise und der neue Abschlag. Sonst nennt sie der Vertrag aus der Rechnung selbst.
     *
     * @param list<array<string,mixed>> $created Verträge aus dieser Rechnung
     * @return list<array{field: string, reason: string}>
     */
    private static function unreadPrices(array $c, array $created): array
    {
        if (Utilities::isFeedIn($c['u']) || !Utilities::hasContracts($c['u'])) return [];
        $fields = (array)$c['entry']['extraction']['fields'];
        $water = $c['u'] === 'wasser';
        if ($c['contract'] !== null) $open = ($water ? InvoicePrices::waterOpen($fields) : InvoicePrices::workingOpen($fields)) !== [] ? [$water ? 'water_prices' : 'working_prices'] : [];
        elseif ($created !== []) return [];
        else $open = array_filter($water ? ['water_prices', 'advance_new'] : ['working_prices', 'base_price', 'advance_new'],
            fn(string $f): bool => !empty($fields[$f]['items']) || is_numeric(self::value($c['entry'], $f)));
        return [...($c['contract'] === null && $open !== [] ? [['field' => 'supplier', 'reason' => 'missing']] : []),
                ...array_map(fn(string $f): array => ['field' => $f, 'reason' => 'unsure'], array_values($open))];
    }

    /**
     * v3.9.0 (F1034) — Wasserpreise der Rechnung als Preiszeilen am Wasservertrag:
     * je Sparte Arbeitspreis (ct/m³), Grundpreis (€ je Monat) und
     * Niederschlagswasser (€ je m² und Jahr mit Fläche), ab dem Tag des
     * Abschnitts. Gleiche Zeile → vorhanden, gleicher Tag mit anderem Wert →
     * Widerspruch (nie still überschrieben), sonst neu und — wie jeder Preis aus
     * einer Rechnung — zu prüfen.
     *
     * @return list<array<string,mixed>>
     */
    private function waterPriceEntries(array $ct, array $fields, array $e): array
    {
        $out = [];
        $water = InvoicePrices::water($fields, array_key_exists('water_prices', (array)($e['edits'] ?? [])));
        $map = ['working' => ['working_prices', 'ct_per_m3', 'waterWorking'], 'base' => ['base_prices', 'eur_per_month', 'waterBase'],
                'rate' => ['rates', 'eur_per_m2_year', 'waterRate']];
        foreach ($water as $section => $kinds) {
            foreach ($kinds as $kind => $rows) {
                [$list, $key, $label] = $map[$kind];
                foreach ($rows as $row) {
                    $items = array_map(fn($i) => (array)($fields['water_prices']['items'][$i] ?? []), $row['items']);
                    $flagged = array_values(array_filter($items, fn($it) => ($it['status'] ?? '') === 'check'));
                    $extra = $kind === 'rate' ? ['versiegelte_flaeche_m2' => $row['area']] : [];
                    $p = $this->priceEntry('contract_water_price', $label, $ct, "$section.$list", $key, $row['from'], (float)$row['value'],
                        ['water_prices'], ['core' => [], 'check' => $flagged !== [] || ($kind === 'rate' && $row['area'] === null),
                            'reasons' => $flagged !== [] ? [['field' => 'water_prices', 'reasons' => array_values(array_unique(array_merge(...array_map(fn($it) => (array)($it['reasons'] ?? []), $flagged))))]] : []],
                        ['section' => $section, 'parts' => $row['parts']] + ($kind === 'rate' ? ['area' => $row['area']] : []));
                    // wie im Vertrag an dem Tag (auch aus einer älteren Zeile): schon vorhanden, keine neue Zeile
                    if (array_filter($items, fn($it) => !in_array('price_matches', (array)($it['reasons'] ?? []), true)) === []) { $p['status'] = 'exists'; $p['detail'] = null; }
                    if ($extra !== []) {
                        $p['data']['row'] = $extra;
                        // gleicher Preis, andere Fläche: ein Widerspruch, kein „vorhanden“
                        foreach ((array)($ct[$section][$list] ?? []) as $r) {
                            if ((string)($r['from'] ?? '') === $row['from'] && $p['status'] === 'exists'
                                && abs((float)($r['versiegelte_flaeche_m2'] ?? 0) - (float)$row['area']) > 0.0005) {
                                $p['status'] = 'conflict'; $p['detail'] = ['value' => (float)($r[$key] ?? 0), 'area' => (float)($r['versiegelte_flaeche_m2'] ?? 0)];
                            }
                        }
                    }
                    $out[] = $p;
                }
            }
        }
        return $out;
    }

    /**
     * v3.9.0 (F1034) — Tage eines Zeitraums [von, bis], an denen am Zähler (und
     * seiner Gruppe) kein Vertrag gilt — wie der Saldo es sieht
     * (ContractService::segmentsBetween, ein weiterlaufender Vertrag gilt).
     * Je Lücke [von, bis, offen]: offen, wenn danach im Zeitraum kein Vertrag
     * mehr beginnt (Folgevertrag ohne Ende), sonst endet sie am Tag vor dem
     * nächsten (Vorvertrag bzw. Zwischenvertrag).
     *
     * @return list<array{0: string, 1: string, 2: bool}>
     */
    private function periodGaps(string $u, string $meterId, string $from, string $to): array
    {
        $list = array_values(array_filter($this->contractsOf($u, $meterId), fn($c) => empty($c['is_shadow'])));
        $toExcl = date('Y-m-d', (int)strtotime("$to +1 day"));
        $gaps = []; $cur = null;
        foreach ($this->contracts->segmentsBetween($list, $from, $toExcl) as $seg) {
            if ($seg['contract'] === null) {
                if ($cur === null) $cur = [$seg['from'], $seg['to']]; else $cur[1] = $seg['to'];
                continue;
            }
            if ($cur !== null) { $gaps[] = [$cur[0], date('Y-m-d', (int)strtotime($cur[1] . ' -1 day')), false]; $cur = null; }
        }
        if ($cur !== null) $gaps[] = [$cur[0], date('Y-m-d', (int)strtotime($cur[1] . ' -1 day')), true];
        return $gaps;
    }

    /**
     * v3.9.0 (F1034) — Gilt am Zähler (oder seiner Gruppe) an irgendeinem Tag
     * des Zeitraums ein Vertrag, gleich welchen Versorgers? Dann ist ein neuer
     * Vertrag aus der Rechnung nur ein Angebot (er überschnitte sich).
     */
    private function contractTouches(string $u, string $meterId, string $from, string $to): bool
    {
        $list = array_values(array_filter($this->contractsOf($u, $meterId), fn($c) => empty($c['is_shadow'])));
        foreach ($this->contracts->segmentsBetween($list, $from, date('Y-m-d', (int)strtotime("$to +1 day"))) as $seg) {
            if ($seg['contract'] !== null) return true;
        }
        return false;
    }

    /**
     * v3.9.0 (F1034) — Rhythmus des neuen Abschlags an der Preiszeile
     * (every_months, due_dates): in `data.row` für den Applier und in den
     * Parametern für den Text. Ein anderer Rhythmus am selben Tag ist ein
     * Widerspruch, kein „vorhanden“.
     *
     * @param array<string,mixed>|null $plan InvoicePrices::advancePlan
     */
    private function withRhythm(array $p, array $ct, ?array $plan): array
    {
        $row = array_intersect_key((array)$plan, array_flip(['every_months', 'due_dates']));
        if (!empty($plan['rhythm_conflict'])) {
            $p['check'] = true;
            $p['reasons'] = [...(array)($p['reasons'] ?? []), ...self::RHYTHM_CONFLICT['reasons']];
            $p['hints'] = [...(array)($p['hints'] ?? []), ...self::RHYTHM_CONFLICT['hints']];
        }
        if ($row === []) return $p;
        $p['data']['row'] = $row;
        $p['params']['every'] = (int)($row['every_months'] ?? 1);
        if (!empty($row['due_dates'])) $p['params']['dates'] = $row['due_dates'];
        foreach ((array)($ct['advance_payments'] ?? []) as $r) {
            if ((string)($r['from'] ?? '') !== (string)$p['data']['from'] || $p['status'] !== 'exists') continue;
            $same = (int)($r['every_months'] ?? 1) === (int)($row['every_months'] ?? 1) && array_values((array)($r['due_dates'] ?? [])) === array_values((array)($row['due_dates'] ?? []));
            if (!$same) { $p['status'] = 'conflict'; $p['detail'] = ['value' => (float)($r['amount_eur'] ?? 0)]; }
        }
        return $p;
    }

    /**
     * Vertrag für den neuen Abschlag: der Vertrag desselben Versorgers, der ab
     * dann läuft (oft der Folgevertrag), sonst der zugeordnete, solange er dann
     * noch gilt. Liefert ab dann ein anderer Versorger, gibt es keinen.
     */
    private function advanceTarget(string $u, ?array $m, array $ct, string $from): ?array
    {
        $name = self::providerOf($ct);
        if ($m !== null && $name !== '') {
            $t = $this->contractOn($u, (string)$m['id'], $from, $name);
            if ($t !== null) return $t;
        }
        return $this->contracts->resolveForDate([$ct], $from) !== null ? $ct : null;
    }

    /**
     * v3.7.0 (treffsicher) — „Vertrag aus diesem Dokument anlegen“: eine Rechnung
     * mit Zeitraum und Versorger, zu der kein Vertrag dieses Versorgers passt.
     * Beginn = Beginn des Zeitraums (der Vertrag kann früher begonnen haben),
     * eine Schlussrechnung endet mit ihrem Zeitraum. Preise und Abschlag aus der
     * Rechnung nur, wenn sicher; sonst bleiben sie offene Punkte. Nur als
     * Angebot (nicht vorbelegt), das Dokument hängt an der Rechnung.
     */
    /**
     * v3.9.0 (F1034) — „Vertrag aus der Rechnung“ für jede Art mit Verträgen.
     * Daten: Versorger, Vertragskonto bzw. Kundennummer, Beginn (Beginn des
     * Zeitraums oder der Lücke), Ende (Schlussrechnung bzw. Tag vor dem
     * nächsten Vertrag), je Preisabschnitt die Preise brutto — Wasser je Sparte
     * (Arbeits- und Grundpreis, Niederschlagswasser mit Fläche), sonst
     * Arbeitspreis (Bestandteile zusammengezählt) und Grundpreis — und der neue
     * Abschlagsplan mit Rhythmus. Ein Rechnungspreis kommt ohne Rückfrage
     * hinein, wenn netto oder brutto belegt erkannt ist (InvoicePrices::sure,
     * wie im Entwurf des Haushalts); sonst bleibt er ein offener Punkt.
     * v3.15.1 (#140) — auch, wenn mehrere Arbeitspreise am selben Tag stehen, die sich nicht zusammenzählen lassen, oder einer
     * Zeile Einheit, Tag oder Sparte fehlt. Fehlt dem Vertrag deshalb ein Arbeitspreis, ist er nicht vorab angehakt.
     * Vorbelegt ist der Vertrag nur, wenn am Zähler im Zeitraum kein Vertrag
     * gilt (`$opt['offer']` erzwingt ein Angebot); `params.lines` schlüsselt die
     * Preise für die Oberfläche auf.
     *
     * @param array{end?: ?string, offer?: bool} $opt
     */
    private function contractFromInvoice(array $c, string $from, string $to, array $opt = []): ?array
    {
        $e = $c['entry']; $u = $c['u']; $m = $c['meter'];
        $supplier = trim((string)(self::value($e, 'supplier') ?? ''));
        if ($supplier === '') return null;
        $withheld = [];
        $final = self::sure($e, 'kind', $withheld) === 'final';
        $end = array_key_exists('end', $opt) ? $opt['end'] : ($final ? $to : null);
        $fields = (array)$e['extraction']['fields'];
        $edited = fn(string $f): bool => array_key_exists($f, (array)($e['edits'] ?? []));
        $lines = [];
        // die Abschnitte, die im Vertrag gelten: der am Beginn gültige ab dem Beginn, spätere ab ihrem Tag
        $clip = function (array $rows) use ($from, $end): array {
            usort($rows, fn($a, $b) => strcmp((string)$a['from'], (string)$b['from']));
            $out = [];
            foreach ($rows as $r) {
                if ($end !== null && (string)$r['from'] > $end) continue;
                if ((string)$r['from'] <= $from) $out = [];
                $out[] = ['from' => max($from, (string)$r['from'])] + $r;
            }
            return $out;
        };
        $data = ['meter_id' => (string)$m['id'], 'provider' => $supplier, 'start' => $from, 'end' => $end, 'auto_renews' => $final ? false : null];
        // v3.11.0 (integration) — die Versorgungsart, die die Rechnung nennt
        $kind = $this->supplyKindOf($c);
        if ($kind !== null) $data['supply_kind'] = $kind;
        // v3.15.1 (#140) — das Feld, dessen Arbeitspreis im Vertrag fehlt, weil die Rechnung ihn nicht eindeutig nennt
        $priceMissing = null;
        // Preiszeilen, die sich nicht zuordnen lassen (ohne Einheit, Tag oder Sparte), werden offene Punkte. true: Eine davon
        // kann ein Arbeitspreis sein, den der Vertrag an ihrem Tag sonst nicht hat
        $unread = function (array $rows, string $field, \Closure $taken) use ($from, $end, &$withheld): bool {
            $missing = false;
            foreach ($rows as $x) {
                if ($end !== null && $x['from'] !== null && $x['from'] > $end) continue;   // gilt erst nach diesem Vertrag
                $withheld[] = $field;
                $have = array_column($taken($x['section']), 'from');
                if ($x['working']) $missing = $missing || ($x['from'] === null ? $have === [] : !in_array(max($from, $x['from']), $have, true));
            }
            return $missing;
        };
        if ($u === 'wasser') {
            $water = InvoicePrices::water($fields, $edited('water_prices'));
            $comp = [];
            foreach ([['trinkwasser', 'working', 'working_prices', 'ct_per_m3'], ['trinkwasser', 'base', 'base_prices', 'eur_per_month'],
                      ['schmutzwasser', 'working', 'working_prices', 'ct_per_m3'], ['schmutzwasser', 'base', 'base_prices', 'eur_per_month'],
                      ['niederschlagswasser', 'rate', 'rates', 'eur_per_m2_year']] as [$section, $kind, $list, $key]) {
                $rows = $clip(array_values(array_filter($water[$section][$kind], function ($r) use (&$withheld) {
                    if (!$r['sure']) $withheld[] = 'water_prices';
                    return $r['sure'];
                })));
                foreach ($rows as $r) {
                    $comp[$section][$list][] = ['from' => $r['from'], $key => (float)$r['value']] + ($kind === 'rate' ? ['versiegelte_flaeche_m2' => (float)$r['area']] : []);
                    $lines[] = ['section' => $section, 'kind' => $kind, 'from' => $r['from'], 'value' => (float)$r['value'], 'parts' => $r['parts']]
                        + ($kind === 'rate' ? ['area' => $r['area']] : []);
                }
            }
            $data += ['trinkwasser' => $comp['trinkwasser'] ?? [], 'schmutzwasser' => ['basis' => 'trinkwasser'] + ($comp['schmutzwasser'] ?? []),
                      'niederschlagswasser' => $comp['niederschlagswasser'] ?? []];
            if ($unread(InvoicePrices::waterOpen($fields), 'water_prices', fn(?string $s): array => (array)($comp[(string)$s]['working_prices'] ?? []))) $priceMissing = 'water_prices';
        } else {
            $wp = [];
            foreach (InvoicePrices::workingGroups($fields) as $g) {
                $items = array_map(fn($i) => (array)($fields['working_prices']['items'][$i] ?? []), $g['items']);
                $unsure = array_filter($items, fn($it) => !InvoicePrices::sure($it, Evidence::itemTax($it)));
                // v3.15.1 (#140) — derselbe Preis mehrfach: eine sichere Zeile genügt; Bestandteile müssen alle sicher sein
                $sure = $edited('working_prices') || ($g['merged'] ? $unsure === [] : count($unsure) < count($items));
                $open = !empty($g['ambiguous']);   // auch nach „Stimmt“ an beiden: Ein Tag trägt nur einen Preis
                if (!$sure || $open) $withheld[] = 'working_prices';
                if ($sure || $open) $wp[] = ['from' => $g['from'], 'ct_per_kwh' => $g['value'], 'parts' => $g['parts'], 'open' => $open];
            }
            foreach ($clip($wp) as $r) {
                if ($r['open']) { $priceMissing = 'working_prices'; continue; }
                $data['working_prices'][] = ['from' => $r['from'], 'ct_per_kwh' => $r['ct_per_kwh']];
                $lines[] = ['section' => null, 'kind' => 'working', 'from' => $r['from'], 'value' => $r['ct_per_kwh'], 'parts' => $r['parts']];
            }
            if ($unread(InvoicePrices::workingOpen($fields), 'working_prices', fn(): array => (array)($data['working_prices'] ?? []))) $priceMissing = 'working_prices';
            // der Grundpreis gilt ab dem Beginn des Zeitraums; sicher wie die Arbeitspreise
            $bp = self::value($e, 'base_price');
            if (is_numeric($bp) && !$edited('base_price') && !InvoicePrices::sure((array)($fields['base_price'] ?? []), Evidence::fieldTax($fields, 'base_price'))) {
                $withheld[] = 'base_price';
                $bp = null;
            }
            $raw = $bp;
            if (is_numeric($bp)) $bp = Evidence::grossOf((float)$bp, Evidence::fieldTax((array)$e['extraction']['fields'], 'base_price'));   // Nachbesserung 2 — brutto
            $per = self::sure($e, 'base_price_period', $withheld);
            // v3.15.1 (#140) — ohne sichere Angabe „je Monat“ oder „je Jahr“ bleibt er offen: Als Monatspreis gelesen, zählte
            // ein Jahrespreis zwölffach
            if (is_numeric($bp) && $per === null) { $withheld[] = 'base_price'; $bp = null; }
            if (is_numeric($bp) && !Utilities::isFeedIn($u)) {
                $month = $per === 'year' ? round((float)$bp / 12, 4) : (float)$bp;
                $data['base_prices'] = [['from' => $from, 'eur_per_month' => $month]];
                $tax = Evidence::fieldTax($fields, 'base_price');
                $lines[] = ['section' => null, 'kind' => 'base', 'from' => $from, 'value' => $month, 'parts' => [['label' => '', 'price' => (float)$raw,
                    'unit' => $per === 'year' ? 'year' : 'month', 'net' => $tax !== null && $tax['net'], 'vat_pct' => $tax['vat_pct'] ?? null, 'gross' => (float)$bp]]];
            }
        }
        // der neue Abschlagsplan: am Vertrag, der nach der Rechnung weiterläuft (nicht am Vorvertrag)
        $adv = self::sure($e, 'advance_new', $withheld);
        $plan = is_numeric($adv) ? InvoicePrices::advancePlan($e) : null;
        // ohne (sichere) Termine: nur ein sicherer Beginn; die Termine selbst prüft advancePlan (v3.15.1: auch einen einzelnen)
        if ($plan !== null && !isset($plan['due_dates']) && empty($plan['start_from_date'])) $plan['from'] = self::sure($e, 'advance_new_from', $withheld);
        $advFrom = $plan['from'] ?? null;
        $rhythmConflict = false;
        $planRows = [];
        // v3.9.0 (Skeptiker H2) — die laut Rechnung im abgerechneten Zeitraum gezahlten Abschläge: am Vertrag,
        // der den ganzen Zeitraum trägt (nicht an einem Vor- oder Folgevertrag aus einer Lücke). Danach bis
        // zum neuen Plan kein Abschlag, den die Rechnung nicht nennt (Zeile mit 0 am Tag nach dem Zeitraum)
        $pFrom = self::value($e, 'period_from'); $pTo = self::value($e, 'period_to');
        $wholePeriod = $from === $pFrom && $to === $pTo && !Utilities::isFeedIn($u);
        $paid = $wholePeriod ? InvoicePrices::paidPlan($e, $from, $to) : null;
        // v3.15.0 (E74 F6, #115) — Abschläge im Dokument, aber keine sichere Summe: keine Zeile, der Vorschlag sagt warum
        $paidUnclear = $wholePeriod && $paid === null && InvoicePrices::paidTotal($e)['withheld'];
        $newPlan = !$final && $end === null && is_numeric($adv) && is_string($advFrom) && $advFrom >= $from && !Utilities::isFeedIn($u);
        if ($paid !== null) {
            $planRows[] = array_diff_key($paid, ['total' => 1]);
            $lines[] = ['section' => null, 'kind' => 'paid', 'from' => $from, 'to' => $to, 'value' => (float)$paid['amount_eur'], 'total' => $paid['total'],
                'every' => (int)($paid['every_months'] ?? 1), 'dates' => $paid['due_dates'] ?? []];
            $after = date('Y-m-d', (int)strtotime("$to +1 day"));
            if ($end === null && !(is_string($advFrom) && $advFrom <= $after && !$final && is_numeric($adv))) {
                $planRows[] = ['from' => $after, 'amount_eur' => 0.0];
                // Skeptiker R2-8 — die Lücke bis zum ersten neuen Termin (oder ohne neuen Plan ab dem Tag nach dem
                // Zeitraum) steht als Hinweis unter dem Vorschlag: die Rechnung nennt für diese Zeit keinen Abschlag,
                // die App führt den alten nicht geraten weiter
                $lines[] = ['section' => null, 'kind' => 'gap', 'from' => $after,
                    'to' => $newPlan && $advFrom > $after ? date('Y-m-d', (int)strtotime("$advFrom -1 day")) : null];
            }
        }
        if ($newPlan) {
            $row = ['from' => $advFrom, 'amount_eur' => (float)$adv] + array_intersect_key((array)$plan, array_flip(['every_months', 'due_dates']));
            // Rhythmus laut Rechnung gegen die Termine: die Termine gelten, der Vertrag ist dann nicht vorbelegt
            $rhythmConflict = !empty($plan['rhythm_conflict']);
            $planRows[] = $row;
            $lines[] = ['section' => null, 'kind' => 'advance', 'from' => $advFrom, 'value' => (float)$adv,
                'every' => (int)($row['every_months'] ?? 1), 'dates' => $row['due_dates'] ?? []];
        }
        if ($planRows !== []) {
            usort($planRows, fn($a, $b) => strcmp((string)$a['from'], (string)$b['from']));
            $data['advance_payments'] = $planRows;
        }
        $data += ['contract_number' => self::sure($e, 'contract_number', $withheld), 'customer_number' => self::sure($e, 'customer_number', $withheld)];
        // die Rechnung hängt an diesem Vertrag (nicht an einem Vor- oder Zwischenvertrag aus einer Lücke)
        if (empty($opt['offer'])) $data['for_bill'] = true;
        $data = array_filter($data, fn($v) => $v !== null && $v !== '' && $v !== []);
        [$status, $detail] = $this->compareContract($u, (string)$m['id'], $from, $supplier);
        $priceFields = $u === 'wasser' ? ['water_prices'] : ['working_prices', 'base_price'];
        // v3.15.1 (#140) — der neue Abschlag bleibt genannt, wenn der Vertrag ihn nicht übernimmt: kein sicherer Beginn, ein
        // Beginn vor dem Vertrag oder eine Schlussrechnung, die trotzdem einen nennt. Gibt es schon einen Vertrag, gehört er
        // dorthin (contract_advance)
        $advanceFields = $final || $end !== null ? [] : ['advance_new'];
        if ($c['contract'] === null && !$newPlan && is_numeric(self::value($e, 'advance_new')) && !Utilities::isFeedIn($u)) {
            $withheld[] = 'advance_new';
            $advanceFields = ['advance_new', ...($plan !== null && !is_string($advFrom) ? ['advance_new_from'] : [])];
        }
        if ($c['contract'] === null && InvoicePrices::unsureDates($e)) { $withheld[] = 'advance_new_dates'; $advanceFields[] = 'advance_new_dates'; }
        $open = self::openPoints($e, array_merge($priceFields, $advanceFields), array_values(array_unique($withheld)));
        $offer = !empty($opt['offer']) || $this->contractTouches($u, (string)$m['id'], $from, $to);
        $p = self::p('contract_create', $end !== null && !$final ? 'contractSpanFromInvoice' : 'contractFromInvoice',
            ['provider' => $supplier, 'from' => $from] + ($end !== null ? ['to' => $end] : []) + ['lines' => $lines], $data,
            ['supplier', 'period_from', 'period_to', 'kind', ...$priceFields, 'base_price_period', 'advance_new', 'advance_new_from', 'advance_new_dates', 'contract_number', 'customer_number'],
            $status, ['core' => ['supplier', 'period_from', 'period_to'], 'detail' => $detail, 'open' => $open] + ($offer ? ['optional' => true] : [])
            + ($rhythmConflict ? self::RHYTHM_CONFLICT : []));
        if ($paidUnclear) $p['hints'] = [...(array)($p['hints'] ?? []), self::PAID_UNCLEAR];
        if ($priceMissing !== null) {
            $p['check'] = true;
            $p['reasons'] = [...(array)($p['reasons'] ?? []), ['field' => $priceMissing, 'reasons' => ['price_from_invoice']]];
        }
        return $p;
    }

    /** v3.9.0 (F1034) — Rhythmus laut Rechnung passt nicht zu ihren Terminen: zu prüfen, mit Hinweis (nicht vorbelegt). */
    private const RHYTHM_CONFLICT = ['check' => true, 'reasons' => [['field' => 'advance_new_every', 'reasons' => ['rhythm_conflict']]],
        'hints' => [['field' => 'advance_new_every', 'reason' => 'rhythm_conflict']]];

    /**
     * v3.15.0 (E74 F6, #115) — die gezahlten Abschläge stehen im Dokument, aber Einzelbeträge, Summe und Ergebnis der
     * Rechnung passen nicht zusammen (InvoicePrices::paidTotal): keine Zeile, ein Hinweis sagt es; keine Marke, denn
     * vorbelegt ist nichts Zweifelhaftes.
     */
    private const PAID_UNCLEAR = ['field' => 'advances_total', 'reason' => 'advances_unclear'];

    private function confirmation(array $c): array
    {
        $e = $c['entry']; $u = $c['u']; $m = $c['meter']; $out = [];
        $start = self::value($e, 'supply_start');
        if ($m !== null && is_string($start) && self::standardContract($u)) {
            $wp = self::value($e, 'working_price');
            $bp = self::value($e, 'base_price');
            $monthly = is_numeric($bp) ? (self::value($e, 'base_price_period') === 'year' ? round((float)$bp / 12, 4) : (float)$bp) : null;
            // v3.7.0 (treffsicher) — Der Vertrag braucht Beginn, Versorger und Preise; alles
            // Weitere übernimmt er nur, wenn es sicher ist. Ein unsicherer oder fehlender
            // Abschlag (Tarif, Frist …) markiert den Vertrag nicht, er bleibt ein offener Punkt.
            $withheld = [];
            $adv = self::sure($e, 'advance', $withheld);
            $months = self::sure($e, 'min_term_months', $withheld);
            $notice = self::notice((string)(self::sure($e, 'notice_period', $withheld) ?? ''));
            $bonus = self::sure($e, 'bonus', $withheld);
            $data = array_filter([
                'meter_id' => (string)$m['id'],
                'provider' => (string)(self::value($e, 'supplier') ?? ''),
                'tariff_name' => (string)(self::sure($e, 'tariff_name', $withheld) ?? ''),
                'start' => $start,
                'working_prices' => is_numeric($wp) ? [['from' => $start, 'ct_per_kwh' => (float)$wp]] : [],
                'base_prices' => $monthly !== null && !Utilities::isFeedIn($u) ? [['from' => $start, 'eur_per_month' => $monthly]] : [],
                'advance_payments' => is_numeric($adv) && !Utilities::isFeedIn($u) ? [['from' => $start, 'amount_eur' => (float)$adv]] : [],
                'min_term_end' => is_numeric($months) && (int)$months > 0 ? self::termEnd($start, (int)$months) : null,
                'notice_period_months' => $notice['months'],
                'notice_period_days' => $notice['days'],
                'price_guarantee_until' => self::sure($e, 'price_guarantee_until', $withheld),
                'signup_bonus_eur' => is_numeric($bonus) ? (float)$bonus : null,
                'contract_number' => self::sure($e, 'contract_number', $withheld),
                'customer_number' => self::sure($e, 'customer_number', $withheld),
                'attachment_ids' => $c['att'] !== '' ? [$c['att']] : [],
            ], fn($v) => $v !== null && $v !== '');
            [$status, $detail] = $this->compareContract($u, (string)$m['id'], $start, (string)($data['provider'] ?? ''));
            $p = self::p('contract_create', 'contract', ['provider' => $data['provider'] ?? '', 'tariff' => $data['tariff_name'] ?? '', 'from' => $start],
                $data, ['supply_start', 'supplier', 'tariff_name', 'working_price', 'base_price', 'base_price_period', 'advance', 'min_term_months', 'notice_period', 'bonus', 'price_guarantee_until'], $status,
                ['core' => ['supply_start', 'supplier', 'working_price', 'base_price', 'base_price_period'],
                 'open' => self::openPoints($e, ['working_price', 'base_price', 'advance', 'notice_period', 'tariff_name', 'min_term_months', 'bonus', 'price_guarantee_until'], $withheld)]);
            $p['open'] = array_values(array_filter($p['open'], fn($o) => $o['reason'] === 'unsure' || in_array($o['field'], ['working_price', 'base_price', 'advance', 'notice_period'], true)));
            $p['detail'] = $detail;
            $out[] = $p;
            // Vorgänger ohne Ende (oder mit späterem): endet am Vortag. v3.7.0 (treffsicher,
            // Nachbesserung nach dem Nutzentest) — vorbelegt, wenn der jüngste Vorgänger am
            // selben Zähler läuft und es ein Wechsel ist (anderer Versorger) oder ein
            // Tarifwechsel (derselbe Versorger, anderer Tarif oder andere Vertragsnummer);
            // als Angebot bei Gruppenvertrag oder Subzähler (uneindeutig), bei offenbar
            // demselben Vertrag und bei älteren Vorgängern. Ein Ende, das eine Kündigung
            // belegt (`auto_renews: false`), ist ein Widerspruch. Bis dahin nur als Angebot —
            // im Nutzentest überschnitten sich so 6 von 7 Vertragsübergängen.
            $dayBefore = date('Y-m-d', (int)strtotime($start . ' -1 day'));
            $prevs = [];
            foreach ($this->contractsOf($u, (string)$m['id']) as $prev) {
                if (!empty($prev['is_shadow']) || (string)($prev['start'] ?? '') >= $start) continue;
                if (!empty($prev['end']) && (string)$prev['end'] <= $dayBefore) continue;
                $prevs[] = $prev;
            }
            usort($prevs, fn($a, $b) => strcmp((string)($b['start'] ?? ''), (string)($a['start'] ?? '')));
            foreach ($prevs as $i => $prev) {
                $backed = !empty($prev['end']) && ($prev['auto_renews'] ?? null) === false;
                // ein Gruppenvertrag trägt keine meter_id: nicht dasselbe Ziel
                $sameTarget = (string)($prev['meter_id'] ?? '') === (string)$m['id'] && empty($m['parent_meter_id']);
                // ein Widerspruch (belegtes Ende) ist ohnehin nie vorbelegt
                $pre = $i === 0 && $sameTarget && self::isContractChange($prev, $data);
                $p = self::p('contract_end', 'predecessorEnd', ['provider' => (string)($prev['provider'] ?? ''), 'date' => $dayBefore],
                    ['contract_id' => (string)$prev['id'], 'end' => $dayBefore, 'auto_renews' => false], ['supply_start'], $backed ? 'conflict' : 'new',
                    $pre ? [] : ['optional' => true]);
                if ($backed) $p['detail'] = ['end' => (string)$prev['end']];
                $out[] = $p;
            }
        }
        array_push($out, ...$this->identifiers($c));
        return $out;
    }

    private function priceChange(array $c): array
    {
        $e = $c['entry']; $u = $c['u']; $ct = $c['contract']; $out = [];
        $from = self::value($e, 'valid_from');
        if ($ct !== null && is_string($from) && self::standardContract($u)) {
            // v3.11.0 (F1035, C) — eine Bewertung für Herkunft am Preis, Termin und Kernaussage
            $a = PriceChange::assess($e, $u, $ct, isset($c['meter']['id']) ? (string)$c['meter']['id'] : null,
                (string)$this->settings->get('country', 'DE'), $this->contracts, $this->today());
            // Herkunft: Datum des Schreibens (einseitige Änderung, kein Stufenpreis) und Steuersatz
            // v3.11.0 (integration) — dazu „Kündigung bis …“ laut Schreiben (nur sicher gelesen): Daraus bildet
            // die Prüfung A3 den einen Termin mit beiden Tagen (Entscheidung 7c), der Posteingang keinen eigenen
            $letter = !self::flagged($e, 'special_termination_until') ? $a['letter_deadline'] ?? null : null;
            $row = array_filter(['announced_on' => $a['announced_on'] ?? null, 'vat_pct' => $a['vat_new'] ?? null,
                'special_termination_until' => $letter], fn($v) => $v !== null);
            $wp = self::value($e, 'working_price_new');
            // v3.11.0 (Skeptiker H1) — der Vertrag, wie er nach der Übernahme der Preise aussähe: Daran fragt
            // der Termin, ob die Prüfung A3 ihn anlegt
            $sim = $ct;
            if (is_numeric($wp)) {
                // v3.11.0 — Zweitarif (HT/NT, Gruppenvertrag mit Preisen je Zähler): ein Preis aus dem
                // Schreiben gehört in die Liste des zugeordneten Zählers, nie still in die gemeinsame;
                // welches Zählwerk er meint, sagt das Schreiben nicht sicher — zu prüfen
                $mid = (string)($c['meter']['id'] ?? '');
                $byMeter = (array)($ct['working_prices_by_meter'] ?? []);
                $list = $mid !== '' && !empty($byMeter[$mid]) ? "working_prices_by_meter.$mid" : 'working_prices';
                $p = $this->withProvenance($this->priceEntry('contract_price', 'workingPriceChange', $ct, $list, 'ct_per_kwh', $from, (float)$wp,
                    ['working_price_new', 'valid_from'], [], ['old' => self::value($e, 'working_price_old')]), $ct, $row);
                if ($list === 'working_prices') $sim['working_prices'] = self::withEntry((array)($ct['working_prices'] ?? []), ['from' => $from, 'ct_per_kwh' => (float)$wp] + (array)($p['data']['row'] ?? []));
                if ($byMeter !== []) {
                    $p['check'] = true;
                    $p['hints'] = [...(array)($p['hints'] ?? []), ['field' => 'working_price_new', 'reason' => 'per_meter']];
                }
                $out[] = $p;
            }
            $bp = self::value($e, 'base_price_new');
            if (is_numeric($bp) && !Utilities::isFeedIn($u)) {
                $yearly = self::value($e, 'base_price_period') === 'year';
                $monthly = $yearly ? round((float)$bp / 12, 4) : (float)$bp;
                // v3.12.0 — der bisherige Grundpreis in derselben Einheit wie der neue (je Monat), nicht roh als Jahreswert
                $old = self::value($e, 'base_price_old');
                $old = $yearly && is_numeric($old) ? round((float)$old / 12, 4) : $old;
                $out[] = $bpP = $this->withProvenance($this->priceEntry('contract_base_price', 'basePriceChange', $ct, 'base_prices', 'eur_per_month', $from, $monthly,
                    ['base_price_new', 'base_price_period', 'valid_from'], [], ['old' => $old]), $ct, $row);
                $sim['base_prices'] = self::withEntry((array)($ct['base_prices'] ?? []), ['from' => $from, 'eur_per_month' => $monthly] + (array)($bpP['data']['row'] ?? []));
            }
            array_push($out, ...$this->priceChangeAdvance($c, $from), ...$this->priceChangeTermin($c, $a, $sim, $from));
        }
        array_push($out, ...$this->identifiers($c));
        return $out;
    }

    // ── v3.11.0 (F1035, Paket posteingang) — Preisänderungsschreiben ──────

    /**
     * Legt die Prüfung A3 („Rechte als Kunde“) den Termin der Sonderkündigung für diesen Vertrag an?
     * v3.11.0 (Skeptiker H1) — bis dahin genügte „A3 ist angemeldet“; A3 sah aber einen verlängerten
     * Vertrag nicht, und der Termin fehlte ganz. null = keine Prüfung bekannt.
     */
    private ?\Closure $rightsChecks = null;

    /** Fester Tag für Tests (sonst heute). */
    private ?string $today = null;

    /**
     * @param \Closure(string $utility, array $contract, string $from, string $today): bool $covers
     *        Rights\ContractChecks::coversPriceChange (in src/bootstrap.php mit Land und Anmeldung)
     */
    public function attachRights(\Closure $covers): void
    {
        $this->rightsChecks = $covers;
    }

    /** Eine datierte Liste mit dem Eintrag `$row` (ein Eintrag mit demselben `from` wird ersetzt). */
    private static function withEntry(array $list, array $row): array
    {
        $out = array_values(array_filter($list, fn($e) => !is_array($e) || (string)($e['from'] ?? '') !== (string)$row['from']));
        $out[] = $row;
        usort($out, fn($a, $b) => strcmp((string)($a['from'] ?? ''), (string)($b['from'] ?? '')));
        return $out;
    }

    public function setToday(?string $today): void
    {
        $this->today = $today;
    }

    private function today(): string
    {
        return $this->today ?? date('Y-m-d');
    }

    /**
     * Bewertung eines Preisänderungsschreibens (PriceChange::assess) mit Zuordnung und Land;
     * dieselbe, mit der die Vorschläge entstehen — für die Kernaussage (Gist).
     *
     * @param array<string,mixed> $as Zuordnung {utility, meter_id, contract_id}
     * @return array<string,mixed>|null
     */
    public function priceChangeFacts(array $entry, array $as, ?string $today = null): ?array
    {
        $u = $as['utility'] ?? null;
        if (($entry['type'] ?? '') !== 'price_change' || !is_string($u) || !Utilities::exists($u)) return null;
        $ct = !empty($as['contract_id']) && Utilities::hasContracts($u) ? $this->contracts->get($u, (string)$as['contract_id']) : null;
        return PriceChange::assess($entry, $u, $ct, !empty($as['meter_id']) ? (string)$as['meter_id'] : null,
            (string)$this->settings->get('country', 'DE'), $this->contracts, $today ?? $this->today());
    }

    /**
     * Herkunft am Preis-Eintrag (`row`: announced_on, vat_pct). Steht der Preis schon da, aber
     * ohne diese Herkunft, ist der Vorschlag neu (er ergänzt sie) statt „vorhanden“; was die
     * Zeile schon trägt und das Schreiben nicht nennt, bleibt (Applier ersetzt die Zeile).
     */
    private function withProvenance(array $p, array $ct, array $row): array
    {
        $list = (string)$p['data']['list'];
        $rows = str_contains($list, '.') ? (($ct[explode('.', $list, 2)[0]] ?? [])[explode('.', $list, 2)[1]] ?? []) : ($ct[$list] ?? []);
        $keep = [];
        foreach ((array)$rows as $r) {
            if ((string)($r['from'] ?? '') === (string)$p['data']['from']) $keep = array_intersect_key((array)$r, ['announced_on' => 1, 'vat_pct' => 1, 'special_termination_until' => 1]);
        }
        $row += $keep;
        if ($row === []) return $p;
        $p['data']['row'] = $row;
        if ($p['status'] === 'exists' && $row != $keep) $p['status'] = 'new';
        return $p;
    }

    /**
     * Abschlag im Schreiben (`advance_new`, ab `advance_new_from`): wie eine Abschlagsänderung,
     * im Rhythmus des laufenden Abschlags. Nennt das Schreiben keinen Tag, gilt der Tag der
     * Preisänderung (Hinweis am Vorschlag).
     */
    private function priceChangeAdvance(array $c, string $from): array
    {
        $e = $c['entry']; $ct = $c['contract'];
        $adv = self::value($e, 'advance_new');
        if (!is_numeric($adv) || Utilities::isFeedIn($c['u'])) return [];
        $at = self::value($e, 'advance_new_from');
        $assumed = !is_string($at) || $at === '';
        $at = $assumed ? $from : (string)$at;
        $every = ContractService::everyMonths(ContractService::planRowOn($this->contracts->effectiveAdvanceSchedule($ct), $at));
        $p = $this->withRhythm($this->priceEntry('contract_advance', 'advance', $ct, 'advance_payments', 'amount_eur', $at, (float)$adv,
            ['advance_new', 'advance_new_from']), $ct, $every > 1 ? ['every_months' => $every] : null);
        if ($assumed) $p['hints'] = [...(array)($p['hints'] ?? []), ['field' => 'advance_new_from', 'reason' => 'from_price_change']];
        return [$p];
    }

    /**
     * Termin der Sonderkündigung. Strom und Gas in einem Land mit Regeln, Erhöhung: am
     * früheren Tag von Schreiben und Gesetz, solange er nicht vorbei ist (Entscheidung 7c).
     * v3.11.0 (integration) — legt die Prüfung A3 („Rechte als Kunde“) den Termin an (aus den
     * Preisen mit `announced_on` und `special_termination_until`, die der Vorschlag an den Preis
     * schreibt, mit beiden Tagen im Text), legt der Posteingang keinen eigenen an (sonst stünde er
     * doppelt unter „Zu tun“). v3.11.0 (Skeptiker H1) — gefragt wird A3 für diesen Vertrag, wie er
     * nach der Übernahme aussähe (`$sim`): Liefert A3 keinen Befund, legt der Posteingang den
     * Termin an. Sonst (anderes Land, Fernwärme, Senkung, reine Steueränderung) wie bisher das
     * Datum, das das Schreiben nennt.
     *
     * @param array<string,mixed>|null $a PriceChange::assess
     * @param array<string,mixed>|null $sim der Vertrag mit den Preisen aus dem Schreiben
     */
    private function priceChangeTermin(array $c, ?array $a, ?array $sim = null, ?string $from = null): array
    {
        $provider = (string)($c['contract']['provider'] ?? '');
        if ($a === null || $a['legal_deadline'] === null) {
            $until = self::value($c['entry'], 'special_termination_until');
            return is_string($until) && $until !== '' ? [$this->reminder($c, 'specialTermination', $until, ['provider' => $provider], ['special_termination_until'])] : [];
        }
        if ($a['termin_passed']) return [];
        [$legal, $letter] = [$a['legal_deadline'], $a['letter_deadline']];
        if ($this->rightsChecks !== null && $sim !== null && $from !== null && ($this->rightsChecks)($c['u'], $sim, $from, $this->today())) return [];
        $both = $letter !== null && $letter !== $legal;
        return [$this->reminder($c, $both ? 'specialTerminationLetter' : 'specialTerminationLegal', $a['termin'],
            ['provider' => $provider, 'legal' => $legal] + ($both ? ['letter' => $letter] : []),
            $letter !== null ? ['special_termination_until', 'valid_from'] : ['valid_from'])];
    }

    private function cancellation(array $c): array
    {
        $e = $c['entry']; $ct = $c['contract']; $out = [];
        $end = self::value($e, 'supply_end');
        if ($ct !== null && is_string($end)) {
            $cur = (string)($ct['end'] ?? '');
            $status = $cur === $end && ($ct['auto_renews'] ?? null) === false ? 'exists' : ($cur !== '' && $cur !== $end ? 'conflict' : 'new');
            $p = self::p('contract_end', 'contractEnd', ['provider' => (string)($ct['provider'] ?? ''), 'date' => $end],
                ['contract_id' => (string)$ct['id'], 'end' => $end, 'auto_renews' => false, 'attachment' => $c['att']], ['supply_end'], $status);
            if ($status === 'conflict') $p['detail'] = ['end' => $cur];
            $out[] = $p;
            // v3.7.0 (Paket betrieb) — ohne Anschlussvertrag ein Termin vor dem Lieferende
            $due = self::followUpDue($end, date('Y-m-d'));
            $target = (string)($c['meter']['id'] ?? (($ct['meter_group_id'] ?? '') ?: ($ct['meter_id'] ?? '')));
            $list = $target !== '' ? $this->contractsOf($c['u'], $target) : [];
            if ($due !== null && ContractService::successorOf($ct, $list) === null) {
                $out[] = $this->reminder($c, 'followUp', $due, ['provider' => (string)($ct['provider'] ?? ''), 'end' => $end], ['supply_end']);
            }
        }
        array_push($out, ...$this->identifiers($c));
        return $out;
    }

    /**
     * Fälligkeit des Termins „Anschlussvertrag abschließen“: FOLLOW_UP_LEAD_DAYS
     * vor dem Lieferende, frühestens heute; nach dem Lieferende keiner mehr.
     */
    public static function followUpDue(string $end, string $today): ?string
    {
        if ($end < $today) return null;
        return max($today, date('Y-m-d', (int)strtotime("$end -" . self::FOLLOW_UP_LEAD_DAYS . ' days')));
    }

    private function supplyStart(array $c): array
    {
        $e = $c['entry']; $ct = $c['contract']; $out = [];
        if ($c['meter'] !== null) {
            $p = $this->readingProposal($c, 'supply_start', 'reading_start', false);
            if ($p !== null) $out[] = $p;
        }
        $start = self::value($e, 'supply_start');
        if ($ct !== null && is_string($start) && (string)($ct['start'] ?? '') !== $start) {
            $out[] = self::p('contract_start', 'contractStart', ['provider' => (string)($ct['provider'] ?? ''), 'date' => $start, 'old' => (string)($ct['start'] ?? '')],
                ['contract_id' => (string)$ct['id'], 'start' => $start], ['supply_start'], 'conflict', ['detail' => ['start' => (string)($ct['start'] ?? '')]]);
        }
        // v3.7.0 (treffsicher) — Lieferbeginn ohne passenden Vertrag: „Vertrag anlegen“ statt nichts
        $supplier = trim((string)(self::value($e, 'supplier') ?? ''));
        if ($ct === null && $c['meter'] !== null && is_string($start) && $supplier !== '' && self::standardContract($c['u'])) {
            $withheld = [];
            $data = array_filter(['meter_id' => (string)$c['meter']['id'], 'provider' => $supplier, 'start' => $start,
                'contract_number' => self::sure($e, 'contract_number', $withheld), 'customer_number' => self::sure($e, 'customer_number', $withheld),
                'attachment_ids' => $c['att'] !== '' ? [$c['att']] : []], fn($v) => $v !== null && $v !== '');
            [$status, $detail] = $this->compareContract($c['u'], (string)$c['meter']['id'], $start, $supplier);
            $out[] = self::p('contract_create', 'contractFromSupplyStart', ['provider' => $supplier, 'from' => $start], $data,
                ['supply_start', 'supplier', 'contract_number', 'customer_number'], $status,
                ['core' => ['supply_start', 'supplier'], 'optional' => true, 'detail' => $detail,
                 'open' => [['field' => 'working_price', 'reason' => 'missing'], ['field' => 'base_price', 'reason' => 'missing']]]);
        }
        array_push($out, ...$this->identifiers($c));
        return $out;
    }

    private function meterChange(array $c): array
    {
        $e = $c['entry']; $m = $c['meter']; $out = [];
        $date = self::value($e, 'change_date');
        $old = self::value($e, 'old_reading');
        if ($m !== null && is_string($date) && is_numeric($old) && Utilities::isCumulative($c['u'])) {
            $newSerial = (string)(self::value($e, 'new_meter_number') ?? '');
            $exists = false;
            foreach ($m['devices'] ?? [] as $d) {
                if ((string)($d['installed_on'] ?? '') === $date && $d !== ($m['devices'][0] ?? null)) $exists = true;
                if ($newSerial !== '' && self::sameId((string)($d['serial'] ?? ''), $newSerial)) $exists = true;
            }
            $open = null;
            foreach ($m['devices'] ?? [] as $d) if (empty($d['removed_on'])) $open = $d;
            $oldSerial = (string)(self::value($e, 'old_meter_number') ?? '');
            $p = self::p('meter_change', 'meterChange', ['date' => $date, 'serial' => $newSerial],
                array_filter(['meter_id' => (string)$m['id'], 'date' => $date, 'old_final_counter' => (float)$old,
                    'new_initial_counter' => is_numeric(self::value($e, 'new_reading')) ? (float)self::value($e, 'new_reading') : null,
                    'serial' => $newSerial !== '' ? $newSerial : null, 'reason' => 'inbox'], fn($v) => $v !== null),
                ['change_date', 'old_reading', 'new_reading', 'new_meter_number', 'old_meter_number'], $exists ? 'exists' : 'new');
            if (!$exists && $oldSerial !== '' && $open !== null && (string)($open['serial'] ?? '') !== '' && !self::sameId((string)$open['serial'], $oldSerial)) {
                $p['status'] = 'conflict';
                $p['detail'] = ['serial' => (string)$open['serial']];
            }
            $out[] = $p;
        }
        return $out;
    }

    private function readingRequest(array $c): array
    {
        $by = self::value($c['entry'], 'requested_by');
        if (!is_string($by)) return [];
        $name = $c['meter']['name'] ?? (string)(self::value($c['entry'], 'meter_number') ?? '');
        return [$this->reminder($c, 'reading', $by, ['meter' => (string)$name], ['requested_by', 'meter_number'])];
    }

    private function advanceChange(array $c): array
    {
        $e = $c['entry']; $ct = $c['contract'];
        $adv = self::value($e, 'advance_new'); $from = self::value($e, 'valid_from');
        if ($ct === null || !is_numeric($adv) || !is_string($from)) return [];
        // v3.9.0 (F1034) — die Mitteilung nennt nur den Betrag: der Rhythmus des laufenden Abschlags bleibt
        // (alle 2 oder 3 Monate ab dem neuen Tag), statt still monatlich zu werden
        $cur = ContractService::planRowOn($this->contracts->effectiveAdvanceSchedule($ct), $from);
        $every = ContractService::everyMonths($cur);
        return [$this->withRhythm($this->priceEntry('contract_advance', 'advance', $ct, 'advance_payments', 'amount_eur', $from, (float)$adv, ['advance_new', 'valid_from']),
            $ct, $every > 1 ? ['every_months' => $every] : null)];
    }

    // ── Bausteine ────────────────────────────────────────────────────────

    /** Gas, Strom, Fernwärme, Einspeisung: Verträge mit Preiszeilen (Wasser hat drei Bestandteile, die erfasst man von Hand). */
    public static function standardContract(string $u): bool
    {
        return Utilities::hasContracts($u) && $u !== 'wasser';
    }

    private function readingProposal(array $c, string $dateField, string $valueField, bool $optional): ?array
    {
        $date = self::value($c['entry'], $dateField);
        $value = self::value($c['entry'], $valueField);
        if (!is_string($date) || !is_numeric($value)) return null;
        // v3.7.0 (treffsicher, Nachbesserung nach dem Nutzentest) — der Anfangsstand der
        // Rechnung ist vorbelegt, wenn an dem Tag noch kein Stand steht und er zwischen die
        // bekannten Stände passt (samt Endstand derselben Rechnung). Ohne ihn fehlte im
        // Nutzentest jede zweite Ablesung, und die Menge stimmte seltener.
        $extra = [];
        if ($optional && $valueField === 'reading_old') {
            $newDate = self::value($c['entry'], 'reading_new_date');
            $newValue = self::value($c['entry'], 'reading_new');
            $extra = is_string($newDate) && is_numeric($newValue) ? [['date' => $newDate, 'counter' => (float)$newValue]] : [];
        }
        // Nachbesserung 4 — ein geschätzter Stand (Evidence::readEstimates) wird als geschätzt angelegt
        return $this->readingAt($c, $date, (float)$value, [$valueField, $dateField], $optional, $extra, [],
            self::value($c['entry'], $valueField . '_estimated') === true);
    }

    /**
     * Ablesung am zugeordneten Zähler: vorhanden, Widerspruch (anderer Stand am Tag)
     * oder neu. Ein Anfangsstand (`$optional`) ist vorbelegt, wenn er zwischen die
     * bekannten Stände passt (fitsBetween, mit `$extra`).
     *
     * @param list<string> $sources
     * @param list<array{date: string, counter: float}> $extra
     * @param array<string,mixed> $more check, reasons, core
     * @param bool $estimated Nachbesserung 4 — die Rechnung weist den Stand als geschätzt aus:
     *        angelegt mit `is_estimated` (zählt in der Monatskennung nicht als Messung)
     */
    private function readingAt(array $c, string $date, float $value, array $sources, bool $optional, array $extra = [], array $more = [], bool $estimated = false): ?array
    {
        $m = $c['meter'];
        if ($m === null || !Utilities::isCumulative($c['u']) || ($m['capture'] ?? 'counter') === 'period') return null;
        $status = 'new'; $detail = null;
        $stock = $this->readings->list($c['u'], (string)$m['id']);
        foreach ($stock as $r) {
            if (($r['date'] ?? '') !== $date) continue;
            if (self::sameStand((float)$r['counter'], $value)) { $status = 'exists'; break; }   // v3.9.0 (Skeptiker M12) — auch gerundet gedruckt
            $status = 'conflict'; $detail = ['reading_id' => (string)$r['id'], 'counter' => (float)$r['counter']];
        }
        // v3.10.0 — der Anfangsstand (`$optional`) ist oft deine Ablesung kurz davor, etwa die Jahresablesung am
        // Vortag des Periodenbeginns: schon vorhanden (vom Tag deiner Ablesung), kein zweiter Stand mit 0 Verbrauch
        if ($optional && $status === 'new' && ($same = self::sameStandBefore($stock, $m, $date, $value)) !== null) {
            $status = 'exists';
            $detail = ['same_on' => $same, 'counter' => $value];
            $optional = false;
        }
        if ($optional && $status === 'new' && $this->fitsBetween($c['u'], $m, $date, $value, $extra)) $optional = false;
        // v3.9.0 — dein gemeldeter Stand, vom Versorger auf das Zeitraumende datiert: schon vorhanden (vom Tag
        // deiner Ablesung); sonst ein Stand, der nicht zwischen deine Stände passt: nicht vorbelegt, mit dem Nachbarn
        if ($status === 'new' && ($rep = $this->reportedEarlier($c, $date, $value)) !== null) {
            $status = 'exists';
            $detail = ['reported_on' => $rep, 'counter' => $value];
        } elseif ($status === 'new' && ($break = $this->monotonicBreak($c['u'], $m, $date, $value, $extra)) !== null) {
            $field = (string)($sources[0] ?? 'reading_new');
            $more['check'] = true;
            $more['reasons'] = [...(array)($more['reasons'] ?? []), ['field' => $field, 'reasons' => ['not_monotonic']]];
            $more['hints'] = [...(array)($more['hints'] ?? []), ['field' => $field, 'reason' => 'not_monotonic']];
            $detail = ['neighbor' => $break];
        }
        return self::p('reading', $estimated ? 'readingEstimated' : 'reading', ['date' => $date, 'counter' => $value, 'meter' => (string)($m['name'] ?? '')],
            ['meter_id' => (string)$m['id'], 'date' => $date, 'counter' => $value] + ($estimated ? ['is_estimated' => true] : []), $sources, $status,
            $more + ['detail' => $detail] + ($optional ? ['optional' => true] : []));
    }

    /**
     * v3.7.0 (treffsicher, Nachbesserung 4) — Stände je Zähler (`meter_readings`).
     * Zugeordnet nach Zählernummer (sameId gegen die Geräte des zugeordneten
     * Zählers): Ein Eintrag des Zählers ergibt Ablesungen wie die Einzelfelder (ohne
     * Doppel). Steht genau ein Eintrag mit fremder Nummer neben genau einem des
     * Zählers, ist das ein Zählertausch mit beiden Ständen (Endstand alt,
     * Anfangsstand neu): Vorschlag `meter_change`, vorbelegt, wenn Nummern und
     * Stände zusammenpassen (swapFromReadings). Die Stände am Tauschtag trägt dann
     * der Tausch, nicht eine Ablesung (am Tauschtag gehört eine Ablesung zum neuen
     * Gerät, `>= removed_on`). Ohne Paar bleibt ein fremder Eintrag ohne Vorschlag;
     * dieselbe Nummer zweimal (Zweitarifzähler) ebenso.
     * Nachbesserung 5: Einträge derselben Nummer kommen zusammengefasst
     * (Evidence::mergeReadings) — ihre Zwischenstände (`between`) werden Ablesungen
     * wie der Endstand. Die Stände des neuen Zählers sind nur vorbelegt, wenn der
     * Tausch es ist; stehen mehrere Nummern auf der Rechnung, ist ein Stand der
     * Einzelfelder nur vorbelegt, wenn ein vorbelegbarer Eintrag ihn trägt.
     *
     * @param list<array<string,mixed>> $out Vorschläge der Rechnung bisher
     * @return list<array<string,mixed>>
     */
    private function meterReadings(array $c, array $out): array
    {
        $m = $c['meter'];
        $items = array_values(array_filter((array)($c['entry']['extraction']['fields']['meter_readings']['items'] ?? []),
            fn($it) => is_string($it['value']['meter_number'] ?? null) && trim((string)$it['value']['meter_number']) !== ''));
        if ($m === null || $items === [] || !Utilities::isCumulative($c['u']) || ($m['capture'] ?? 'counter') === 'period') return $out;
        // v3.9.0 (F1032, #40) — dieselbe Nummer mit mehreren Zählwerken (HT/NT, Bezug/Einspeisung):
        // je Stand der Zähler mit diesem Zählwerk (OBIS-Kennzahl oder Bezeichnung). Ohne eindeutige
        // Zuordnung bleibt es wie bisher (kein Vorschlag aus den Ständen je Zähler).
        $targets = $this->registerTargets($c, $items);
        if ($targets !== null) return $this->registerReadings($c, $targets, $out);
        foreach ($items as $i => $a) {
            foreach (array_slice($items, $i + 1) as $b) if (self::sameId((string)$a['value']['meter_number'], (string)$b['value']['meter_number'])) return $out;
        }
        $serials = array_values(array_filter(array_map(fn($d) => (string)($d['serial'] ?? ''), (array)($m['devices'] ?? []))));
        $own = []; $foreign = [];
        foreach ($items as $it) {
            $n = (string)$it['value']['meter_number'];
            if (array_filter($serials, fn($s) => self::sameId($s, $n)) !== []) $own[] = $it; else $foreign[] = $it;
        }
        $swap = count($own) === 1 && count($foreign) === 1 ? $this->swapFromReadings($c, $own[0], $foreign[0]) : null;
        // Nachbesserung 5 — Stände des neuen Zählers gehören erst nach dem Tausch an sein Gerät:
        // vorbelegt nur, wenn der Tausch es ist (oder schon angelegt); sonst landeten sie am alten
        $foreignOk = $swap !== null && ($swap['status'] === 'exists' || empty($swap['optional']));
        $flag = fn(array $it): array => ($it['status'] ?? '') === 'check'
            ? ['check' => true, 'core' => [], 'reasons' => [['field' => 'meter_readings', 'reasons' => array_values((array)($it['reasons'] ?? []))]]]
            : ['core' => []];
        // Stände eines Eintrags: Anfang, Zwischenstände (zusammengefasste Zeiträume, Evidence::mergeReadings), Ende;
        // geschätzt je Stand, wo zusammengefasst (`estimated_ends`, `between`), sonst je Eintrag (Nachbesserung 4)
        $stands = function (array $it): array {
            $v = (array)$it['value'];
            $ends = (array)($it['estimated_ends'] ?? [!empty($v['estimated']), !empty($v['estimated'])]);
            $all = [['date' => $v['reading_old_date'] ?? null, 'counter' => $v['reading_old'] ?? null, 'estimated' => !empty($ends[0]), 'first' => true]];
            foreach ((array)($it['between'] ?? []) as $b) $all[] = ['date' => $b['date'] ?? null, 'counter' => $b['counter'] ?? null, 'estimated' => !empty($b['estimated'])];
            $all[] = ['date' => $v['reading_new_date'] ?? null, 'counter' => $v['reading_new'] ?? null, 'estimated' => !empty($ends[1]), 'last' => true];
            return array_values(array_filter($all, fn($s) => is_string($s['date']) && is_numeric($s['counter'])));
        };
        $wanted = [];   // [Eintrag, Stand, Anfangsstand?, nie vorbelegt?]
        foreach ($own as $it) foreach ($stands($it) as $s) {
            if (!empty($s['last']) && $swap !== null) continue;                                   // beim Tausch: Endstand am Gerät
            $wanted[] = [$it, $s, !empty($s['first']), false];
        }
        if ($swap !== null) {
            foreach ($stands($foreign[0]) as $s) if (empty($s['first'])) $wanted[] = [$foreign[0], $s, false, !$foreignOk];   // Anfangsstand am Gerät
            $day = (string)$swap['data']['date'];
            $out = array_values(array_filter($out, fn($p) => $p['kind'] !== 'reading' || $p['status'] === 'exists' || ($p['data']['date'] ?? '') !== $day));
        }
        $proposed = [];   // [Tag, Stand] aus den Ständen je Zähler, die vorbelegt sein dürfen
        foreach ($wanted as [$it, $s, $optional, $never]) {
            $v = (array)$it['value'];
            $day = (string)$s['date']; $value = (float)$s['counter'];
            if ($swap !== null && $day === $swap['data']['date']) continue;
            if (!$never) $proposed[] = [$day, $value];
            $known = array_filter($out, fn($p) => $p['kind'] === 'reading' && ($p['data']['date'] ?? '') === $day);
            $same = array_filter($known, fn($p) => abs((float)$p['data']['counter'] - $value) < 0.0005);
            $extra = $optional ? array_map(fn($x) => ['date' => (string)$x['date'], 'counter' => (float)$x['counter']], array_slice($stands($it), 1)) : [];
            $more = $flag($it);
            // ein anderer Stand am selben Tag aus den Einzelfeldern oder ein Gerät, das an dem Tag
            // eine andere Nummer trägt: Widerspruch, markiert (ein Stand am falschen Gerät verfälscht den Verbrauch)
            // v3.15.0 (#111) — das Gerät nach Tag und Stand (der Endstand des alten Zählers am Tauschtag gehört dem alten)
            $dev = in_array($it, $own, true) ? MeterService::deviceFor($m, $day, $value) : null;
            $otherDevice = $dev !== null && (string)($dev['serial'] ?? '') !== '' && !self::sameId((string)$dev['serial'], (string)$v['meter_number']);
            if (($known !== [] && $same === []) || $otherDevice) $more = ['check' => true, 'core' => [], 'reasons' => [['field' => 'meter_readings', 'reasons' => ['inconsistent']]]];
            // Nachbesserung 4 — „geschätzt“ am Eintrag gilt für seine Stände (das Zitat trennt sie nicht)
            $est = $s['estimated'];
            $p = $this->readingAt($c, $day, $value, ['meter_readings'], $optional, $extra, $more, $est);
            if ($p === null) continue;
            if ($never) $p['optional'] = true;
            if ($same !== []) {
                // derselbe Stand aus den Einzelfeldern: einmal. Passt er erst mit dem Endstand
                // desselben Zählers (beim Tausch nicht der Endstand der Rechnung), gilt dieser
                // Vorschlag; gehört er an dem Tag zu einem anderen Gerät, gilt die Marke
                $keep = !$otherDevice && array_filter($same, fn($q) => empty($q['optional']) || !empty($p['optional']) || !empty($p['check'])) !== [];
                if ($keep && $est) {
                    // geschätzt laut Stände je Zähler: auch der Vorschlag der Einzelfelder (lieber kein Messwert als ein falscher)
                    foreach ($out as $k => $q) if (in_array($q, $same, true) && empty($q['data']['is_estimated'])) {
                        $out[$k]['data']['is_estimated'] = true;
                        $out[$k]['label_key'] = 'inbox.proposal.readingEstimated';
                    }
                }
                if ($keep) continue;
                $out = array_values(array_filter($out, fn($q) => !in_array($q, $same, true)));
            }
            $out[] = $p;
        }
        // Nachbesserung 5 — mehrere Nummern auf der Rechnung: Ein Stand der Einzelfelder (ein Stand
        // je Rechnung, das Modell wählt) ist nur vorbelegt, wenn ein Eintrag ihn an diesem Gerät
        // trägt — sonst kann es der Endstand des neuen Zählers sein, am alten Gerät
        if (count($items) > 1) foreach ($out as $k => $q) {
            if ($q['kind'] !== 'reading' || in_array('meter_readings', (array)$q['sources'], true)) continue;
            $mine = array_filter($proposed, fn($x) => $x[0] === ($q['data']['date'] ?? '') && abs($x[1] - (float)$q['data']['counter']) < 0.0005);
            if ($mine === []) $out[$k]['optional'] = true;
        }
        if ($swap !== null) $out[] = $swap;
        return $out;
    }

    /**
     * v3.9.0 (F1032, #40) — Zählwerk eines Eintrags von `meter_readings`: die OBIS-Kennzahl
     * (`obis`) oder die Bezeichnung (`register`, etwa „HT“), aber nur, wenn sie im Zitat des
     * Eintrags steht (Hilfsfelder markieren nie; ohne Beleg zählt das Zählwerk nicht).
     */
    private static function itemRegister(array $it): ?string
    {
        $quote = mb_strtolower((string)preg_replace('/\s+/u', ' ', (string)($it['quote'] ?? '')));
        foreach (['obis' => fn($v) => MeterService::obisKey($v), 'register' => fn($v) => MeterService::registerKey($v)] as $f => $key) {
            $v = $it['value'][$f] ?? null;
            if (!is_string($v) || trim($v) === '') continue;
            $k = $key(trim($v));
            if ($k !== null && $quote !== '' && str_contains($quote, mb_strtolower(trim($v)))) return $k;
        }
        return null;
    }

    /**
     * v3.9.0 (F1032, #40) — Zähler je Eintrag, wenn dieselbe Nummer mehrfach auf der Rechnung
     * steht und jeder Eintrag ein Zählwerk trägt: der eine Zähler der Art (bei einem
     * Einspeise-Zählwerk auch der PV-Einspeisung), dessen Gerät diese Nummer trägt und dessen
     * Zählwerk passt (MeterService::meterRegister: OBIS-Kennzahl, sonst der Name). Null, wenn
     * nicht jeder Eintrag genau einen Zähler findet oder zwei Einträge denselben.
     *
     * @param list<array<string,mixed>> $items
     * @return list<array{0:array<string,mixed>,1:string,2:array<string,mixed>}>|null [Eintrag, Art, Zähler]
     */
    private function registerTargets(array $c, array $items): ?array
    {
        $dup = false;
        foreach ($items as $i => $a) foreach (array_slice($items, $i + 1) as $b) {
            if (self::sameId((string)$a['value']['meter_number'], (string)$b['value']['meter_number'])) $dup = true;
        }
        if (!$dup) return null;
        $out = []; $used = [];
        foreach ($items as $it) {
            $key = self::itemRegister($it);
            if ($key === null) return null;
            $utils = [$c['u']];
            if (str_starts_with($key, '2.8.') && $c['u'] === 'strom') $utils[] = 'pv_einspeisung';
            $hits = [];
            foreach ($utils as $u) {
                if (!Utilities::exists($u)) continue;
                foreach ($this->meters->list($u) as $m) {
                    if (MeterService::meterRegister($m) !== $key || ($m['capture'] ?? 'counter') === 'period') continue;
                    foreach ((array)($m['devices'] ?? []) as $d) {
                        if (self::sameId((string)($d['serial'] ?? ''), (string)$it['value']['meter_number'])) { $hits[] = [$u, $m]; break; }
                    }
                }
            }
            if (count($hits) !== 1) return null;
            $id = $hits[0][0] . '|' . $hits[0][1]['id'];
            if (isset($used[$id])) return null;
            $used[$id] = true;
            $out[] = [$it, $hits[0][0], $hits[0][1]];
        }
        return $out;
    }

    /**
     * v3.9.0 (F1032, #40) — Ablesungen je Zählwerk: jeder Stand am Zähler seines Zählwerks
     * (eine andere Art bekommt `utility` in den Daten, Applier legt die Ablesung dort an).
     * Die Einzelfelder (ein Stand je Rechnung, welcher, wählt das Modell) entfallen dann —
     * jeder ihrer Stände steht in einem Eintrag mit Zählwerk.
     *
     * @param list<array{0:array<string,mixed>,1:string,2:array<string,mixed>}> $targets
     * @param list<array<string,mixed>> $out
     * @return list<array<string,mixed>>
     */
    private function registerReadings(array $c, array $targets, array $out): array
    {
        $out = array_values(array_filter($out, fn($p) => $p['kind'] !== 'reading' || in_array('meter_readings', (array)$p['sources'], true)));
        foreach ($targets as [$it, $u, $m]) {
            $v = (array)$it['value'];
            $ends = (array)($it['estimated_ends'] ?? [!empty($v['estimated']), !empty($v['estimated'])]);
            $stands = [['date' => $v['reading_old_date'] ?? null, 'counter' => $v['reading_old'] ?? null, 'estimated' => !empty($ends[0]), 'first' => true]];
            foreach ((array)($it['between'] ?? []) as $b) $stands[] = ['date' => $b['date'] ?? null, 'counter' => $b['counter'] ?? null, 'estimated' => !empty($b['estimated'])];
            $stands[] = ['date' => $v['reading_new_date'] ?? null, 'counter' => $v['reading_new'] ?? null, 'estimated' => !empty($ends[1])];
            $stands = array_values(array_filter($stands, fn($s) => is_string($s['date']) && is_numeric($s['counter'])));
            $more = ($it['status'] ?? '') === 'check'
                ? ['check' => true, 'core' => [], 'reasons' => [['field' => 'meter_readings', 'reasons' => array_values((array)($it['reasons'] ?? []))]]]
                : ['core' => []];
            $cc = ['u' => $u, 'meter' => $m] + $c;
            foreach ($stands as $s) {
                $first = !empty($s['first']);
                $extra = $first ? array_map(fn($x) => ['date' => (string)$x['date'], 'counter' => (float)$x['counter']], array_slice($stands, 1)) : [];
                $p = $this->readingAt($cc, (string)$s['date'], (float)$s['counter'], ['meter_readings'], $first, $extra, $more, (bool)$s['estimated']);
                if ($p === null) continue;
                if ($u !== $c['u']) $p['data']['utility'] = $u;
                $p['params']['register'] = (string)($m['obis'] ?? '');
                $out[] = $p;
            }
        }
        return $out;
    }

    /**
     * Zählertausch aus zwei Einträgen von `meter_readings`: `$o` mit der Nummer
     * eines Geräts des Zählers (Endstand = `reading_new`), `$f` mit fremder Nummer
     * (Anfangsstand = `reading_old`, Tauschtag = sein `reading_old_date`). Beide
     * Stände sind Pflicht — ein fehlender Anfangsstand würde sonst still 0.
     * Vorbelegt nur, wenn alles zusammenpasst: `$o` trägt die Nummer des Geräts,
     * das bis zum Tauschtag lief; Ausbau am selben Tag oder am Vortag; der
     * Endstand nicht kleiner als der Anfangsstand des alten und als jeder bekannte
     * Stand des alten Geräts; der Endstand des neuen nicht kleiner als sein
     * Anfangsstand; noch kein Stand ab dem Tauschtag; nichts markiert.
     *
     * @param array<string,mixed> $o
     * @param array<string,mixed> $f
     */
    private function swapFromReadings(array $c, array $o, array $f): ?array
    {
        $m = $c['meter']; $ov = (array)$o['value']; $fv = (array)$f['value'];
        $final = $ov['reading_new'] ?? null; $initial = $fv['reading_old'] ?? null; $date = $fv['reading_old_date'] ?? null;
        if (!is_numeric($final) || !is_numeric($initial) || !is_string($date)) return null;
        $serial = (string)$fv['meter_number'];
        $exists = false;
        foreach (array_values((array)($m['devices'] ?? [])) as $i => $d) {
            if (self::sameId((string)($d['serial'] ?? ''), $serial) || ($i > 0 && (string)($d['installed_on'] ?? '') === $date)) $exists = true;
        }
        $before = $this->meters->deviceOnDate($m, date('Y-m-d', (int)strtotime($date . ' -1 day')));
        $removed = $ov['reading_new_date'] ?? null;
        $flagged = ($o['status'] ?? '') === 'check' || ($f['status'] ?? '') === 'check';
        $fits = !$exists && !$flagged && $before !== null
            && self::sameId((string)($before['serial'] ?? ''), (string)$ov['meter_number'])
            && is_string($removed) && ($removed === $date || date('Y-m-d', (int)strtotime($removed . ' +1 day')) === $date)
            && (!is_numeric($ov['reading_old'] ?? null) || (float)$final >= (float)$ov['reading_old'] - 0.0005)
            && (!is_numeric($fv['reading_new'] ?? null) || (float)$fv['reading_new'] >= (float)$initial - 0.0005)
            && $this->finalFits($c['u'], $m, $before, $date, (float)$final);
        $reasons = array_values(array_unique([...((array)($o['reasons'] ?? [])), ...((array)($f['reasons'] ?? []))]));
        return self::p('meter_change', 'meterSwapInvoice',
            ['date' => $date, 'serial' => $serial, 'old_serial' => (string)$ov['meter_number'], 'old_final' => (float)$final, 'new_initial' => (float)$initial],
            ['meter_id' => (string)$m['id'], 'date' => $date, 'old_final_counter' => (float)$final, 'new_initial_counter' => (float)$initial,
             'serial' => $serial, 'reason' => 'inbox'],
            ['meter_readings'], $exists ? 'exists' : 'new',
            ['core' => [], 'check' => $flagged, 'reasons' => $flagged ? [['field' => 'meter_readings', 'reasons' => $reasons]] : []]
            + ($fits || $exists ? [] : ['optional' => true]));
    }

    /** Passt der Endstand zum alten Gerät: kein bekannter Stand darüber, noch keiner ab dem Tauschtag? */
    private function finalFits(string $u, array $meter, array $device, string $date, float $final): bool
    {
        foreach ($this->readings->list($u, (string)$meter['id']) as $r) {
            if (!empty($r['is_future']) || !is_numeric($r['counter'] ?? null)) continue;
            $d = (string)($r['date'] ?? '');
            if ($d >= $date) return false;   // schon Stände ab dem Tauschtag: zu welchem Gerät, bliebe offen
            if ($d >= (string)($device['installed_on'] ?? '') && (float)$r['counter'] > $final + 0.0005) return false;
        }
        return true;
    }

    /**
     * v3.7.0 (treffsicher, Nachbesserung) — Passt ein Stand an einem Tag zwischen den
     * vorigen und den nächsten bekannten Stand des Zählers (monoton)? Liegt ein
     * Zählertausch zwischen den Nachbarn (Einbau eines weiteren Geräts oder Ausbau,
     * Stichtag-Konvention `>= removed_on`), ist das nicht zu entscheiden: nein.
     *
     * @param list<array{date: string, counter: float}> $extra weitere Stände (etwa der Endstand derselben Rechnung)
     */
    private function fitsBetween(string $u, array $meter, string $date, float $value, array $extra = []): bool
    {
        $prev = null; $next = null;
        foreach ([...$this->readings->list($u, (string)$meter['id']), ...$extra] as $r) {
            if (!empty($r['is_future']) || !is_numeric($r['counter'] ?? null)) continue;
            $d = (string)($r['date'] ?? '');
            if ($d < $date && ($prev === null || $d > $prev['date'])) $prev = ['date' => $d, 'counter' => (float)$r['counter']];
            if ($d > $date && ($next === null || $d < $next['date'])) $next = ['date' => $d, 'counter' => (float)$r['counter']];
        }
        $lo = $prev['date'] ?? $date;
        $hi = $next['date'] ?? $date;
        foreach (array_values((array)($meter['devices'] ?? [])) as $i => $dev) {
            foreach ([$i > 0 ? ($dev['installed_on'] ?? null) : null, $dev['removed_on'] ?? null] as $b) {
                if (is_string($b) && $b !== '' && $b > $lo && $b <= $hi) return false;
            }
        }
        if ($prev !== null && $value < $prev['counter'] - 0.0005) return false;
        return $next === null || $value <= $next['counter'] + 0.0005;
    }

    /**
     * v3.9.0 — Der Nachbarstand, zwischen den ein neuer Stand nicht monoton passt
     * (`side` prev: liegt darunter, next: liegt darüber), sonst null. Liegt ein
     * Zählertausch zwischen den Nachbarn, ist das nicht zu entscheiden: null (wie
     * fitsBetween, dort „nein“).
     *
     * @param list<array{date: string, counter: float}> $extra
     * @return array{side: string, date: string, counter: float}|null
     */
    private function monotonicBreak(string $u, array $meter, string $date, float $value, array $extra = []): ?array
    {
        $prev = null; $next = null;
        foreach ([...$this->readings->list($u, (string)$meter['id']), ...$extra] as $r) {
            if (!empty($r['is_future']) || !is_numeric($r['counter'] ?? null)) continue;
            $d = (string)($r['date'] ?? '');
            if ($d < $date && ($prev === null || $d > $prev['date'])) $prev = ['date' => $d, 'counter' => (float)$r['counter']];
            if ($d > $date && ($next === null || $d < $next['date'])) $next = ['date' => $d, 'counter' => (float)$r['counter']];
        }
        $lo = $prev['date'] ?? $date;
        $hi = $next['date'] ?? $date;
        foreach (array_values((array)($meter['devices'] ?? [])) as $i => $dev) {
            foreach ([$i > 0 ? ($dev['installed_on'] ?? null) : null, $dev['removed_on'] ?? null] as $b) {
                if (is_string($b) && $b !== '' && $b > $lo && $b <= $hi) return null;
            }
        }
        if ($prev !== null && $value < $prev['counter'] - 0.0005) return ['side' => 'prev'] + $prev;
        if ($next !== null && $value > $next['counter'] + 0.0005) return ['side' => 'next'] + $next;
        return null;
    }

    /**
     * v3.9.0 — Der Versorger datiert einen gemeldeten Stand auf das Ende des
     * Abrechnungszeitraums: Steht der Stand des Dokuments am letzten Tag des
     * Zeitraums und derselbe Wert schon an einem früheren Tag im Zeitraum am
     * Zähler, ist das dein Stand von damals (der jüngste solche Tag), sonst null.
     */
    private function reportedEarlier(array $c, string $date, float $value): ?string
    {
        $from = self::value($c['entry'], 'period_from');
        $to = self::value($c['entry'], 'period_to');
        if (!is_string($from) || !is_string($to) || $date !== $to) return null;
        $best = null;
        foreach ($this->readings->list($c['u'], (string)$c['meter']['id']) as $r) {
            $d = (string)($r['date'] ?? '');
            if ($d >= $from && $d < $date && is_numeric($r['counter'] ?? null) && self::sameStand((float)$r['counter'], $value) && ($best === null || $d > $best)) $best = $d;
        }
        return $best;
    }

    /**
     * v3.10.0 — so viele Tage vor dem Anfangsstand einer Rechnung darf derselbe Stand liegen, um als
     * vorhanden zu gelten. Drei Tage decken die Ablesung am Vortag und ein (langes) Wochenende ab; über
     * drei Tage derselbe Stand heißt 0 Verbrauch, im bewohnten Haushalt also dieselbe Ablesung, umdatiert.
     * Mehr nicht: Ohne Stand am Periodenbeginn verteilt die App die Tage dazwischen gleichmäßig, und
     * „Rechnung prüfen“ zählt für eine Jahresrechnung höchstens 3 von 365 Tagen weniger (unter 1 %,
     * BillService::OK_PCT). Mit einer Woche wären es fast 2 %, die Rechnung stünde auf „prüfen“.
     */
    public const START_READING_DAYS = 3;

    /**
     * v3.10.0 — Der Tag deines letzten Stands vor `$date`, wenn er höchstens START_READING_DAYS Tage
     * davor liegt, derselbe ist (sameStand) und kein Zählertausch dazwischen liegt (Einbau eines weiteren
     * Geräts oder Ausbau, `$bounds` weitere Tauschtage); sonst null. Für den Anfangsstand einer Rechnung im
     * Posteingang (readingAt) und im Entwurf des Haushalts (HouseholdDraft).
     *
     * @param iterable<array<string,mixed>> $stock Stände des Zählers im Bestand
     * @param list<?string> $bounds
     */
    public static function sameStandBefore(iterable $stock, array $meter, string $date, float $value, array $bounds = []): ?string
    {
        $prev = null;
        foreach ($stock as $r) {
            if (!empty($r['is_future']) || !is_numeric($r['counter'] ?? null)) continue;
            $d = (string)($r['date'] ?? '');
            if ($d < $date && ($prev === null || $d > $prev['date'])) $prev = ['date' => $d, 'counter' => (float)$r['counter']];
        }
        if ($prev === null || $prev['date'] < date('Y-m-d', (int)strtotime("$date -" . self::START_READING_DAYS . ' days'))) return null;
        foreach (array_values((array)($meter['devices'] ?? [])) as $i => $dev) {
            $bounds = [...$bounds, $i > 0 ? ($dev['installed_on'] ?? null) : null, $dev['removed_on'] ?? null];
        }
        foreach ($bounds as $b) if (is_string($b) && $b !== '' && $b > $prev['date'] && $b <= $date) return null;
        return self::sameStand($prev['counter'], $value) ? $prev['date'] : null;
    }

    /**
     * v3.9.0 (Skeptiker M12) — Ist dein Stand derselbe wie der des Dokuments? Auch, wenn das Dokument ihn auf
     * weniger Stellen gedruckt hat: 29.310 kWh im Dokument und 29.310,2 kWh bei dir sind derselbe Stand (dein
     * Stand auf die Stellen des Dokuments gerundet, höchstens drei).
     * Runde 2: auch abgeschnitten (26.845 im Dokument, 26.845,5 bei dir), aber nur in diese Richtung: gekürzt
     * wird dein Stand auf die Stellen des Dokuments, nie der des Dokuments auf deine (26.845,5 im Dokument und
     * 26.845 bei dir bleiben verschieden).
     */
    public static function sameStand(float $own, float $doc): bool
    {
        if (abs($own - $doc) < 0.0005) return true;
        for ($d = 0; $d < 3 && abs($doc - round($doc, $d)) > 1e-9; $d++);
        if (abs(round($own, $d) - $doc) < 1e-9) return true;   // gerundet
        $t = 10 ** $d;
        return $own >= 0 && abs(floor($own * $t + 1e-6) / $t - $doc) < 1e-9;   // abgeschnitten
    }

    /**
     * Eine datierte Zeile (Preis, Grundpreis, Abschlag) am Vertrag: gleiche
     * Zeile da → vorhanden, gleiches Datum mit anderem Wert → Widerspruch.
     */
    private function priceEntry(string $kind, string $label, array $ct, string $list, string $key, string $from, float $value, array $sources,
                                array $extra = [], array $params = []): array
    {
        $status = 'new'; $detail = null;
        // v3.9.0 (F1034) — auch eine Liste eines Bestandteils (Wasser: „trinkwasser.working_prices“)
        $rows = str_contains($list, '.') ? (($ct[explode('.', $list, 2)[0]] ?? [])[explode('.', $list, 2)[1]] ?? []) : ($ct[$list] ?? []);
        foreach ((array)$rows as $row) {
            if ((string)($row['from'] ?? '') !== $from) continue;
            if (abs((float)($row[$key] ?? 0) - $value) < 0.00005) { $status = 'exists'; break; }
            $status = 'conflict'; $detail = ['value' => (float)($row[$key] ?? 0)];
        }
        return self::p($kind, $label, ['from' => $from, 'value' => $value, 'provider' => (string)($ct['provider'] ?? '')] + $params,
            ['contract_id' => (string)$ct['id'], 'list' => $list, 'key' => $key, 'from' => $from, 'value' => $value], $sources, $status,
            ['detail' => $detail] + $extra);
    }

    /** @param array<string,mixed> $item Eintrag der Liste `gas_factors` (Marke je Eintrag) */
    private function gasFactor(string $from, float $z, float $hs, array $item): array
    {
        $flagged = ($item['status'] ?? '') === 'check';
        $status = 'new'; $detail = null;
        $list = ConversionFactorService::normalizeList($this->settings->get('gas_conversion_factors', []), null, false);
        foreach ($list as $f) {
            if (($f['from'] ?? null) !== $from) continue;
            if (abs((float)($f['zustandszahl'] ?? 0) - $z) < 0.00005 && abs((float)($f['brennwert'] ?? 0) - $hs) < 0.0005) { $status = 'exists'; break; }
            $status = 'conflict'; $detail = ['zustandszahl' => $f['zustandszahl'] ?? null, 'brennwert' => $f['brennwert'] ?? null, 'kwh_per_m3' => $f['kwh_per_m3'] ?? null];
        }
        return self::p('gas_factor', 'gasFactor', ['from' => $from, 'z' => $z, 'hs' => $hs, 'factor' => round($z * $hs, 4)],
            ['from' => $from, 'zustandszahl' => $z, 'brennwert' => $hs], ['gas_factors'], $status, ['detail' => $detail, 'check' => $flagged,
                'core' => [], 'reasons' => $flagged ? [['field' => 'gas_factors', 'reasons' => array_values((array)($item['reasons'] ?? []))]] : []]);
    }

    /**
     * Termin (Zählerstand melden, Sonderkündigungsrecht). Vorhanden ist er, wenn
     * dieses Dokument ihn schon angelegt hat und es ihn noch gibt — der Titel
     * hängt an der Sprache und taugt nicht zum Abgleich.
     */
    private function reminder(array $c, string $label, string $due, array $params, array $sources): array
    {
        $status = 'new';
        $ids = array_column($this->reminders->list(), 'id');
        // v3.7.0 (treffsicher) — auch ein inhaltsgleiches Dokument zählt (InboxService: `duplicates_applied`)
        foreach ([...(array)($c['entry']['applied'] ?? []), ...(array)($c['entry']['duplicates_applied'] ?? [])] as $a) {
            if (($a['kind'] ?? '') !== 'reminder' || !in_array($a['ref']['id'] ?? '', $ids, true)) continue;
            $key = (string)($a['key'] ?? '');
            // v3.7.0 (Paket betrieb) — der Termin zum Anschlussvertrag rückt mit „heute“
            // (followUpDue): einer je Dokument, auch wenn sein Tag sich verschoben hat
            if ($key === "$label@$due" || ($label === 'followUp' && str_starts_with($key, 'followUp@'))) { $status = 'exists'; break; }
        }
        $target = $this->reminderTarget($c, $label);
        // v3.11.0 (posteingang) — der Titel des Termins nennt seinen Tag ({date}); bis v3.10 blieb
        // „{date}“ im Titel stehen (Applier füllt nur `params`, der Entwurf setzte den Tag selbst)
        return self::p('reminder', 'reminder' . ucfirst($label), ['date' => $due] + $params + ['person' => $target['assignee'] ?? null],
            ['label' => $label, 'next_due' => $due, 'params' => $params + ['date' => $due]] + $target, $sources, $status);
    }

    /**
     * v3.7.0 (Paket betrieb) — Daten eines Termins zu einem Dokument ohne
     * Vorschläge (Mahnung): Zähler und Zuständigkeit wie bei den Vorschlägen.
     *
     * @param array<string,mixed> $as Zuordnung
     * @return array<string,mixed> für Applier::documentReminder
     */
    public function documentReminderData(array $entry, array $as, string $label, string $due, array $params): array
    {
        $u = is_string($as['utility'] ?? null) && Utilities::exists($as['utility']) ? $as['utility'] : null;
        $c = ['entry' => $entry, 'u' => $u,
              'meter' => $u !== null && !empty($as['meter_id']) ? $this->meters->get($u, (string)$as['meter_id']) : null,
              'contract' => $u !== null && !empty($as['contract_id']) && Utilities::hasContracts($u) ? $this->contracts->get($u, (string)$as['contract_id']) : null];
        return ['label' => $label, 'next_due' => $due, 'params' => $params] + $this->reminderTarget($c, $label);
    }

    /**
     * v3.7.0 (Paket betrieb) — Wo ein Termin aus einem Dokument hängt und wer ihn
     * hat: am zugeordneten Zähler (dann erbt er dessen Zuständige, wie jeder
     * Termin am Zähler), mit der Person des Vertrags als eigener Zuständigkeit
     * (die Kette eigene → Vertrag → Zähler kennt am Termin nur den Zähler).
     * `assignee` ist nur die Anzeige, übernommen wird `assignee_id`.
     *
     * @return array{utility?:string, meter_id?:string, category?:string, assignee_id?:string, assignee?:string}
     */
    private function reminderTarget(array $c, string $label): array
    {
        $out = [];
        $m = $c['meter'];
        if ($m !== null && empty($m['is_group'])) $out += ['utility' => (string)$c['u'], 'meter_id' => (string)$m['id']];
        if ($label === 'reading') $out['category'] = ReminderService::CATEGORY_READING;
        if ($this->responsibility === null) return $out;
        if ($c['contract'] !== null) {
            $v = $this->responsibility->view($c['contract']);
            if ($v['assignee_id'] !== null && !$v['assignee_deleted']) return $out + ['assignee_id' => $v['assignee_id'], 'assignee' => (string)$v['assignee']];
        }
        $who = $this->responsibility->inherit(null, $m);
        if (is_string($who['assignee']) && !$who['assignee_deleted']) $out['assignee'] = $who['assignee'];
        return $out;
    }

    /** Marktlokation am Zähler, Vertrags-/Kundennummer am Vertrag, wenn dort leer. */
    private function identifiers(array $c, bool $withMeter = true): array
    {
        $e = $c['entry']; $out = [];
        $m = $c['meter'];
        $malo = preg_replace('/\D/', '', (string)(self::value($e, 'market_location') ?? '')) ?? '';
        if ($withMeter && $m !== null && $malo !== '' && MeterService::isValidMalo($malo)) {
            $cur = (string)($m['malo_id'] ?? '');
            if ($cur !== $malo) {
                $out[] = self::p('meter_ids', 'malo', ['malo' => $malo, 'meter' => (string)($m['name'] ?? '')],
                    ['meter_id' => (string)$m['id'], 'malo_id' => $malo], ['market_location'], $cur === '' ? 'new' : 'conflict',
                    ['detail' => $cur !== '' ? ['malo_id' => $cur] : null]);
            }
        }
        $ct = $c['contract'];
        if ($ct !== null) {
            $data = [];
            foreach (['contract_number', 'customer_number'] as $f) {
                $v = self::value($e, $f);
                if (is_string($v) && trim($v) !== '' && !self::sameId((string)($ct[$f] ?? ''), $v)) $data[$f] = trim($v);
            }
            if ($data !== []) {
                $conflict = array_filter(array_keys($data), fn($f) => (string)($ct[$f] ?? '') !== '') !== [];
                $out[] = self::p('contract_ids', 'contractIds', ['provider' => (string)($ct['provider'] ?? '')] + $data,
                    ['contract_id' => (string)$ct['id']] + $data, array_keys($data), $conflict ? 'conflict' : 'new');
            }
        }
        return $out;
    }

    /** v3.10.0 — die erfasste Rechnung oder null (gelöscht zwischen Vorschau und Abgleich). */
    private function billOrNull(string $u, string $id): ?array
    {
        try { return $this->bills->get($u, $id); } catch (\Throwable) { return null; }
    }

    /**
     * v3.10.0 — Ist das Dokument eine spätere Fassung (Rechnungskorrektur) der erfassten Rechnung `$b`
     * desselben Zählers und Zeitraums mit anderen Werten (compareBill: `conflict`)? Im Entwurf ersetzt
     * eine Korrektur die Erstfassung seit v3.7.0 (HouseholdDraft::markCorrections); im laufenden
     * Posteingang blieb sie ein Widerspruch, und eine gebuchte Rechnung behielt ihr altes Ergebnis.
     * Erkannt an Feldern, nie an einem übersetzten Text. Gründe:
     *   reference  das Dokument nennt eine frühere Rechnung, die es korrigiert oder ersetzt (`corrects_invoice`);
     *   number     eine andere Rechnungsnummer (`invoice_number`) als das Dokument, aus dem die erfasste stammt;
     *   later      ausgestellt (`document_date`) nach der erfassten Fassung: ihr `issued_on`, sonst das Datum
     *              der Dokumente an ihr (`bill_origins`, je Beleg), sonst nach dem Tag, an dem sie erfasst wurde;
     *   marked     als Korrektur betitelt (`document_title` oder Dateiname: „Korrektur“, „korrigiert“,
     *              „berichtigt“, nicht „Korrekturfaktor“).
     * Ist das Dokument nachweislich älter als die erfasste Fassung, ist es die frühere: keine Korrektur.
     *
     * @param array<string,mixed> $e Eintrag, mit `bill_origins` (InboxService) je Beleg {document_date, invoice_number}
     * @param array<string,mixed> $b erfasste Rechnung
     * @return list<string>|null Gründe oder null
     */
    private function correctionOf(array $e, array $b): ?array
    {
        $origins = [];
        foreach ((array)($b['attachment_ids'] ?? []) as $att) {
            $o = $e['bill_origins'][(string)$att] ?? null;
            if (is_array($o) && (string)$att !== (string)($e['attachment_id'] ?? '')) $origins[] = $o;
        }
        $own = self::value($e, 'document_date');
        $own = is_string($own) && Dates::isIsoDate($own) ? $own : null;
        $issued = (string)($b['issued_on'] ?? '');
        if ($issued === '') {
            $dates = array_values(array_filter(array_column($origins, 'document_date'), fn($d) => is_string($d) && Dates::isIsoDate($d)));
            $issued = $dates !== [] ? (string)max($dates) : '';
        }
        if ($own !== null && $issued !== '' && $own < $issued) return null;
        $why = [];
        $ref = self::value($e, 'corrects_invoice');
        if (is_string($ref) && trim($ref) !== '') $why[] = 'reference';
        $num = self::value($e, 'invoice_number');
        $nums = array_values(array_filter(array_column($origins, 'invoice_number'), fn($n) => is_string($n) && trim($n) !== ''));
        if (is_string($num) && trim($num) !== '' && $nums !== [] && array_filter($nums, fn($n) => self::sameId((string)$n, $num)) === []) $why[] = 'number';
        $recorded = substr((string)($b['created_at'] ?? ''), 0, 10);
        if ($own !== null && ($issued !== '' ? $own > $issued : (Dates::isIsoDate($recorded) && $own > $recorded))) $why[] = 'later';
        $title = self::value($e, 'document_title');
        if (preg_match('/korrektur(?!faktor)|korrigiert|berichtig/iu', (is_string($title) ? $title : '') . ' ' . (string)($e['name'] ?? ''))) $why[] = 'marked';
        return $why === [] ? null : $why;
    }

    /** @return array{0: string, 1: ?array} */
    private function compareBill(string $u, string $meterId, string $from, string $to, array $inv): array
    {
        foreach ($this->bills->list($u, $meterId) as $b) {
            if (($b['period_from'] ?? '') === $from && ($b['period_to'] ?? '') === $to) {
                $same = true;
                foreach ($inv as $k => $v) if (isset($b['invoice'][$k]) && abs((float)$b['invoice'][$k] - (float)$v) > 0.005) $same = false;
                return [$same ? 'exists' : 'conflict', ['bill_id' => (string)$b['id'], 'special_payment_id' => $b['special_payment_id'] ?? null, 'invoice' => $b['invoice'] ?? []]];
            }
            if (($b['period_from'] ?? '') <= $to && $from <= ($b['period_to'] ?? '')) {
                return ['overlap', ['bill_id' => (string)$b['id'], 'period_from' => $b['period_from'], 'period_to' => $b['period_to']]];
            }
        }
        return ['new', null];
    }

    /** @return array{0: string, 1: ?array} */
    private function compareContract(string $u, string $meterId, string $start, string $provider): array
    {
        $over = null;
        foreach ($this->contractsOf($u, $meterId) as $c) {
            if (!empty($c['is_shadow'])) continue;
            if ((string)($c['start'] ?? '') === $start) {
                $same = $provider === '' || self::supplierMatch(self::providerOf($c), $provider);
                return [$same ? 'exists' : 'conflict', ['contract_id' => (string)$c['id'], 'provider' => (string)($c['provider'] ?? ''), 'start' => $c['start'], 'end' => $c['end'] ?? null]];
            }
            if ((string)$c['start'] <= $start && (empty($c['end']) || (string)$c['end'] >= $start)) {
                $over = ['contract_id' => (string)$c['id'], 'provider' => (string)($c['provider'] ?? ''), 'start' => $c['start'], 'end' => $c['end'] ?? null];
            }
        }
        return $over !== null ? ['overlap', $over] : ['new', null];
    }

    /** Ende der Mindestlaufzeit: Beginn + N Monate − 1 Tag (über den Monatsersten, Lektion 26). */
    public static function termEnd(string $start, int $months): string
    {
        $d = new \DateTimeImmutable($start);
        $target = $d->modify('first day of this month')->add(new \DateInterval("P{$months}M"));
        $day = min((int)$d->format('j'), (int)$target->format('t'));
        return $target->setDate((int)$target->format('Y'), (int)$target->format('n'), $day)->modify('-1 day')->format('Y-m-d');
    }

    /**
     * Kündigungsfrist aus dem Text: „1 Monat“, „3 Monate zum Laufzeitende“,
     * „6 Wochen“, „14 Tage“ — Wochen und Tage als Tage (wie das Vertragsformular).
     *
     * @return array{months: ?int, days: ?int}
     */
    public static function notice(string $text): array
    {
        $t = Evidence::normalizeText($text);
        $words = ['einen' => 1, 'einem' => 1, 'ein' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'sechs' => 6, 'zwölf' => 12];
        $t = preg_replace_callback('/\b(' . implode('|', array_keys($words)) . ')\b/u', fn($m) => (string)$words[$m[1]], $t) ?? $t;
        if (preg_match('/(\d+)\s*monat/u', $t, $m)) return ['months' => min(24, (int)$m[1]), 'days' => null];
        if (preg_match('/(\d+)\s*woche/u', $t, $m)) return ['months' => null, 'days' => min(730, 7 * (int)$m[1])];
        if (preg_match('/(\d+)\s*tag/u', $t, $m)) return ['months' => null, 'days' => min(730, (int)$m[1])];
        return ['months' => null, 'days' => null];
    }
}
