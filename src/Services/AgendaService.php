<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Country\Registry;   // v3.15.0 (N1027) — Fristen der Nebenkostenabrechnung im Länderkern
use Energietracker\Http\HttpStatusException;
use Energietracker\Support\Dates;

/**
 * v3.1.0 (Paket H, B5) — Fristen und Termine aus einer Quelle.
 *
 * Bis v3.0 setzte das Dashboard „Zu tun" im Browser zusammen: Termine,
 * Empfehlungen der Kategorien Vertrag und Bestand, fällige Ablesungen. Den
 * Kalender (MKT-09) und Home Assistant (API-33) hätte das ein zweites und
 * drittes Mal gebraucht. Jetzt liefert dieser Dienst die Ereignisse einmal:
 *
 *   reminder             Termin (Wartung, Eichfrist …), Datum `next_due`
 *   reading_due          Ablesung fällig: letzte Ablesung + `alert_days_since_reading`
 *   cancel_by            Kündigungsstichtag eines laufenden Vertrags
 *   term_end             festes Vertragsende
 *   price_guarantee_end  Ende der Preisgarantie
 *   price_increase       gepflegte Preiserhöhung (Sonderkündigung)
 *   tank_reorder         Heizöl/Pellets: Bestand niedrig (Empfehlung R5)
 *   tenancy_statement_due  v3.1.0 (F1008) — Nebenkostenabrechnung des letzten
 *                        abgelaufenen Zeitraums ist spätestens 12 Monate nach
 *                        dessen Ende fällig (§ 556 Abs. 3 BGB)
 *   objection_deadline   v3.1.0 — Einwände gegen eine Abrechnung bis 12 Monate
 *                        nach Zugang
 *   co2_claim_deadline   v3.1.0 (H5) — Etagenheizung zur Miete: Vermieteranteil
 *                        der CO₂-Kosten bis 12 Monate nach Zugang der
 *                        Gasrechnung einfordern (CO2KostAufG § 6 Abs. 2)
 *   bill_expected        v3.5.0 (F1029) — Abrechnungszeitraum eines Vertrags
 *                        beendet, keine Versorgerrechnung erfasst
 *                        (BillExpectedService); nach der gesetzlichen Frist
 *                        „überfällig“ (EnWG § 40c Abs. 2, Strom/Gas in DE)
 *   heat_limit           v3.9.0 (#38) — Heizgrenze anpassen: Mit einer anderen
 *                        Grenze passt das Heizmodell deutlich besser (Empfehlung
 *                        der Kategorie `modell`, ref mit Vorher/Nachher und der
 *                        Wirkung auf Saldo und Abschlag; „Nicht jetzt“ blendet die
 *                        Empfehlung für diesen Datenstand aus)
 *   reading_check        v3.9.0 (ablesung-pruefen) — Ablesung prüfen: ein Stand
 *                        (oder Block) zwischen einem Abstand weit unter und einem
 *                        weit über der Erwartung (ReadingCheckService); erledigt
 *                        durch „Stand ist richtig“, „nur für die Abrechnung“ oder
 *                        Korrigieren, also aus den Daten. `ref.kind` mismatch: sehr
 *                        starke Gegenbewegung ohne gemeinsamen Versatz („Verbrauch vor
 *                        und nach dem … passt nicht zusammen“, ohne Vorschlag)
 *   reading_duplicate    v3.9.0 — derselbe Stand am selben Tag zweimal eingetragen
 *   level_shift          v3.9.0 — Verbrauch über mindestens ein Jahr gleichbleibend
 *                        anders als heute: Hinweis auf die Analyse-Zäsur (abhakbar,
 *                        oder Zäsur setzen)
 *   advance_plan_end     v3.14.0 — ein Abschlagsplan, dessen Termine kein ganzes Jahr
 *                        decken (etwa nach einem Einzug), endet: Datum = sein letzter
 *                        Termin, fällig danach; die App nimmt die Raten im Takt an, bis
 *                        der neue Plan aus der Rechnung eingetragen ist (aus den Daten)
 *   climate_normal_sample v3.15.0 (#112, E78) — das Klimanormal gleicht genau dem der
 *                        Beispielhaushalte, ohne geladenes Beispiel und am eingestellten
 *                        Ort in Gebrauch: Standort prüfen (heute, abhakbar)
 *   attachment_damaged   v3.15.1 (#142) — die Datei eines Belegs ist beschädigt (AttachmentCheck):
 *                        Er fehlt in jeder neuen Sicherung. Je Beleg, heute, fällig; erledigt aus
 *                        den Daten (gelöscht oder aus einer guten Sicherung geheilt), nicht abhakbar
 *   rights               v3.11.0 (F1035) — Befund „Deine Rechte als Kunde“
 *                        (RightsService, Prüfung in `ref.check`), nur im Fenster (`todo`).
 *                        Ohne Frist: heute, fällig, solange die Empfehlung (Kategorie
 *                        `recht`) steht. Mit Frist (A3, A7): Datum = Frist, fällig ab
 *                        `remind_on` (14 Tage vorher), ausgeblendet weiter als Termin.
 *                        Abhakbar; Zuständigkeit vom Vertrag, sonst vom Zähler.
 *   reading_stale        v3.14.0 (#69) — Stand aus Home Assistant steht: Der letzte echte
 *                        Stand eines Zählers kommt vom Ingest (`source: ingest`) und ist seit
 *                        `alert_days_unchanged_ingest` Tagen (Vorgabe 3, 0 = aus) unverändert,
 *                        gezählt ab der letzten Änderung (ReadingService::lastChangeIn). Datum
 *                        heute, fällig; abhakbar je Lücke (Vorkommen am Tag der letzten
 *                        Änderung). Von Hand, per CSV, aus dem Posteingang oder von der KI
 *                        eingetragene Stände bleiben außen vor. v3.15.0 (B-13): nur für Zähler,
 *                        die StandingReadingService::watches nennt (Schalter `stale_alert` am
 *                        Zähler, sonst Vorgabe der Rolle: nicht bei Einspeisung, Speicher,
 *                        Wallbox und Gartenwasser); dieselbe Regel für `reading_catchup`.
 *   reading_catchup      v3.14.0 (#69, E11) — Nachholverbrauch: Der Zähler zählt nach einer
 *                        Lücke mit stehenden Ständen aus dem Ingest wieder, und am Tag vor dem
 *                        Sprung war `reading_stale` fällig (StandingReadingService). Je Lücke,
 *                        solange der Sprung höchstens WINDOW_DAYS zurückliegt; nicht, wenn
 *                        `reading_stale` für diese Lücke abgehakt ist. Datum heute, fällig;
 *                        abhakbar je Lücke (Vorkommen am Tag der letzten Änderung), erledigt aus
 *                        den Daten mit „Stehende Stände entfernen“.
 *   new_year_price       v3.15.0 (C1) — neues Jahr ohne neuen Preis (NewYearPrice): Datum der 01.01., fällig vom 01.12.
 *                        bis 31.01.; abhakbar („Preis bleibt gleich“, gilt für das Jahr), erledigt aus den Daten mit
 *                        einem Preis ab dem 01.12.
 *
 * v3.5.0 (F1028) — Jedes Ereignis trägt `assignee`, `assignee_id` und
 * `assignee_former` (bei Terminen die Zuständigkeit, sonst null/false);
 * v3.6.0 dazu `assignee_deleted` (Person gelöscht, Name bleibt).
 *
 * v3.7.0 — Zuständigkeit geerbt (ResponsibilityService): eigene am Termin →
 * Vertrag → Zähler → niemand. Vertragsfristen (cancel_by, term_end,
 * price_guarantee_end, price_increase) und `bill_expected` vom Vertrag, sonst
 * vom Zähler; Ablesung und Bestand vom Zähler; ein Termin am Zähler (`utility`,
 * `meter_id`) vom Zähler. Dazu `assignee_source`: own, contract, meter oder
 * null. v3.11.0 (E): Nebenkosten- und CO₂-Fristen vom Mietverhältnis, sonst
 * von seinem ersten Wärmezähler (`assignee_source` `tenancy` bzw. `meter`;
 * bis v3.10 hatten sie keine). Beim Abhaken nennt der
 * Verlauf die Zuständige als Momentaufnahme.
 *
 * Jedes Ereignis: {uid, kind, date, title, title_key, params, severity,
 * due_now, href, ref, occurrence, can_mark_done, done}.
 * `uid` bleibt über Zeit stabil (der Kalender aktualisiert so dasselbe
 * Ereignis), `due_now` sind die Einträge, die das Dashboard unter „Zu tun"
 * zeigt — nach denselben Regeln wie bis v3.0 (Termin fällig/überfällig,
 * Ablesung länger her als eingestellt, Vertrags- und Bestandsempfehlung nicht
 * ausgeblendet). `severity`: overdue, urgent, due, upcoming.
 *
 * v3.4.0 (F1024) — Erledigt mit Verlauf:
 *   - `occurrence` (uid@anker) benennt das Vorkommen, für das ein Haken gilt
 *     (ActivityService); `can_mark_done` sagt, ob man es von Hand abhaken
 *     kann; `done` ist null oder {auto, on, by, activity_id, note, reason}.
 *     Erledigtes ist nie `due_now`.
 *   - Hat ein Vertrag einen lückenlosen Folgevertrag (contractStatus →
 *     `successor`), sind seine Ereignisse von selbst erledigt — aus den Daten,
 *     also auch nach einem Backup-Import, in der Demo oder nach dem Ingest.
 *   - Weiterlaufende und unbefristete Verträge sind jederzeit kündbar; ihr
 *     „letzter Tag für die Kündigung" war immer heute und wanderte täglich
 *     durch den Kalender. Sie haben kein datiertes `cancel_by` mehr.
 */
final class AgendaService
{
    public const KINDS = ['reminder', 'reading_due', 'cancel_by', 'term_end', 'price_guarantee_end',
                          'price_increase', 'tank_reorder', 'tenancy_statement_due', 'objection_deadline',
                          'co2_claim_deadline', 'bill_expected', 'heat_limit',
                          'reading_check', 'reading_duplicate', 'level_shift',
                          'reading_stale',       // v3.14.0 (#69) — Stand aus Home Assistant unverändert
                          'reading_catchup',     // v3.14.0 (#69, E11) — zählt wieder nach stehendem Stand
                          'rights',              // v3.11.0 (F1035) — Unterart in `ref.check`
                          'contract_conflict',   // v3.11.0 (D, #54) — Unterart in `ref.conflict`
                          'price_change_reading',   // v3.15.0 (F1045) — Stand am Preiswechsel ablesen
                          'new_year_price',      // v3.15.0 (C1) — neues Jahr ohne neuen Preis (NewYearPrice)
                          'climate_normal_sample',   // v3.15.0 (#112, E78) — Klimanormal der Beispiele: Standort prüfen
                          'attachment_damaged',  // v3.15.1 (#142) — Datei eines Belegs beschädigt
                          'advance_plan_end'];   // v3.14.0 — kurzer Abschlagsplan endet

    /**
     * v3.15.0 (F1045, E40; st27, E104) — Fenster der Erinnerung „Stand am Preiswechsel ablesen“ um den Tag D:
     * fällig von D − PRICE_CHANGE_READING_BEFORE bis D + PRICE_CHANGE_READING_DAYS, erledigt mit einem Stand von
     * D − PRICE_CHANGE_READING_NEAR bis D + PRICE_CHANGE_READING_NEAR (bei einer Gruppe an jedem Mitglied). Ein Stand in
     * diesem Abstand teilt alten und neuen Preis genauer, nicht genau: Die Tage zwischen Stand und D teilt die App weiter
     * nach Tagen bzw. Gradtagzahlen. Bis st27 (E40): fällig D bis D + 7, erledigt D − 1 bis D + 1.
     */
    public const PRICE_CHANGE_READING_DAYS = 3;
    public const PRICE_CHANGE_READING_BEFORE = 3;
    public const PRICE_CHANGE_READING_NEAR = 3;

    /**
     * v3.15.0 (B1, #83, E75) — Hinweise ohne eigenes Datum: Sie stehen immer auf „heute“ und wandern jeden Tag weiter
     * (Lektion 93). Der Kalender in Home Assistant (`GET /api/calendar`) zeigt sie nicht, sie stehen in „Zu tun“. Dazu
     * isDated(): die fällige Ablesung (dann ebenfalls heute) und Rechte ohne Frist. Jede Art aus KINDS steht entweder
     * hier oder hat ein Datum; AgendaDatedKindsTest hält das für neue Arten fest.
     */
    public const UNDATED_KINDS = ['reading_stale', 'reading_catchup', 'tank_reorder', 'contract_conflict', 'heat_limit',
                                  'reading_check', 'reading_duplicate', 'level_shift', 'climate_normal_sample', 'attachment_damaged'];

    /**
     * v3.15.0 (B1, E75) — Hat das Ereignis ein eigenes Datum (Termin, Frist, Stichtag)? Nicht die Arten aus
     * UNDATED_KINDS, nicht die fällige Ablesung (ihr Datum ist dann heute; vorher der Tag, an dem sie fällig wird) und
     * nicht ein Befund der Rechte ohne Frist (`ref.deadline` leer).
     *
     * @param array<string,mixed> $event aus events()
     */
    public static function isDated(array $event): bool
    {
        $kind = (string)($event['kind'] ?? '');
        if (in_array($kind, self::UNDATED_KINDS, true)) return false;
        if ($kind === 'reading_due') return empty($event['due_now']);
        if ($kind === 'rights') return is_string($event['ref']['deadline'] ?? null) && $event['ref']['deadline'] !== '';
        return true;
    }

    /** v3.11.0 (F1035) — Rechte als Kunde (optional; ohne den Dienst keine Art `rights`). */
    private ?RightsService $rights = null;

    /**
     * v3.14.0 (Tor) — „Ablesung fällig“, **eine** Regel für „Zu tun“ (events, `reading_due`) und die Liste „Erste
     * Schritte“: „Zweiter Stand“ wartet, bis sie greift (HouseholdService::basicsFrom; lib/onboarding-steps.js
     * readingDueOn rechnet dasselbe im Browser, tests/fixtures/onboarding-basics.json hält beide gleich). Die Tage aus
     * `alert_days_since_reading`, mindestens 1, ohne Wert die Vorgabe der Einstellungen.
     */
    public static function readingAlertDays(mixed $value): int
    {
        return max(1, (int)($value ?? SettingsService::defaultFor('alert_days_since_reading')));
    }

    /**
     * v3.14.0 (Tor) — Tage seit dem letzten Stand (ohne Stand null) und ob die Ablesung fällig ist: ohne Stand sofort,
     * sonst wenn mehr Tage vergangen sind als `$alertDays` (readingAlertDays), also ab Stand + Tage + 1.
     * @return array{0: int|null, 1: bool}
     */
    public static function readingDue(?string $last, string $today, int $alertDays): array
    {
        $since = $last !== null ? (int)round((strtotime($today) - strtotime($last)) / 86400) : null;
        $due = $since === null || $since > $alertDays;
        return [$since, $due];
    }

    public function attachRights(RightsService $rights): void
    {
        $this->rights = $rights;
    }

    /** v3.4.0 (F1024) — Verlauf (optional; ohne ihn gibt es nur die automatische Erledigung aus den Daten). */
    private ?ActivityService $activity = null;
    /** v3.5.0 (F1029) — erwartete Abrechnungen (optional; ohne ihn keine `bill_expected`). */
    private ?BillExpectedService $billsExpected = null;
    /** v3.9.0 (ablesung-pruefen) — Prüfung der Zwischenablesungen (optional; ohne sie keine `reading_*`/`level_shift`). */
    private ?ReadingCheckService $readingChecks = null;

    public function attachBillExpectations(BillExpectedService $billsExpected): void
    {
        $this->billsExpected = $billsExpected;
    }

    public function attachReadingChecks(ReadingCheckService $readingChecks): void
    {
        $this->readingChecks = $readingChecks;
    }

    /** @var (callable(): ?string)|null v3.15.0 (#112, E78) — Klimanormal der Beispiele ohne Beispiel (DemoService::sampleClimateNormal) */
    private $sampleNormal = null;

    /** v3.15.0 (#112, E78) — Hinweis `climate_normal_sample` (optional; ohne ihn keiner). */
    public function attachSampleNormal(callable $check): void
    {
        $this->sampleNormal = $check;
    }

    /** v3.15.1 (#142) — Hinweis `attachment_damaged` (optional; ohne ihn keiner). */
    private ?AttachmentCheck $attachmentCheck = null;

    public function attachAttachmentCheck(AttachmentCheck $check): void
    {
        $this->attachmentCheck = $check;
    }

    public function __construct(
        private SettingsService $settings,
        private MeterService $meters,
        private ReadingService $readings,
        private ContractService $contracts,
        private ConsumptionService $consumption,
        private ReminderService $reminders,
        private RecommendationService $recommendations,
        private I18nService $i18n,
        private ?TenancyService $tenancies = null,   // v3.1.0 (H3)
        private ?Co2SplitService $co2Split = null,   // v3.1.0 (H5)
    ) {}

    public function attachActivity(ActivityService $activity): void
    {
        $this->activity = $activity;
    }

    /** v3.7.0 — Zuständigkeit an Zählern und Verträgen (optional; ohne sie nur die eigene der Termine). */
    private ?ResponsibilityService $responsibility = null;

    public function attachResponsibility(ResponsibilityService $responsibility): void
    {
        $this->responsibility = $responsibility;
    }

    /** @var array<string,array<string,array<string,mixed>>> Zähler je Verbrauchsart, je Aufruf von events() */
    private array $meterIndex = [];

    /** v3.7.0 — gespeicherter Zähler (keine Gruppe) oder null. */
    private function meterOf(string $utility, string $id): ?array
    {
        if ($utility === '' || $id === '' || !Utilities::exists($utility)) return null;
        if (!isset($this->meterIndex[$utility])) {
            $this->meterIndex[$utility] = [];
            foreach ($this->meters->list($utility) as $m) $this->meterIndex[$utility][(string)($m['id'] ?? '')] = $m;
        }
        return $this->meterIndex[$utility][$id] ?? null;
    }

    /**
     * v3.7.0 — wer zuständig ist: eigene (Termin) → Vertrag → Zähler → niemand.
     *
     * @param array<string,mixed>|null $own
     * @param array<string,mixed>|null $contract
     * @param array<string,mixed>|null $meter
     * @return array<string,mixed>
     */
    private function who(?array $own, ?array $contract = null, ?array $meter = null): array
    {
        return ResponsibilityService::own($own)
            ?? ($this->responsibility?->inherit($contract, $meter) ?? ResponsibilityService::NOBODY);
    }

    /**
     * v3.11.0 (E) — wer für die Fristen eines Mietverhältnisses zuständig ist: das Mietverhältnis →
     * sein erster Wärmezähler (`meter_ids.heat[0]`) → niemand (ResponsibilityService::inheritTenancy).
     *
     * @param array<string,mixed>|null $tenancy
     * @return array<string,mixed>
     */
    private function whoTenancy(?array $tenancy): array
    {
        if ($tenancy === null || $this->responsibility === null) return ResponsibilityService::NOBODY;
        $heat = $tenancy['meter_ids']['heat'][0] ?? null;
        return $this->responsibility->inheritTenancy($tenancy, is_string($heat) && $heat !== '' ? $this->meterOf('waerme', $heat) : null);
    }

    /**
     * v3.4.0 (F1024) — UID eines Ereignisses `<art>-<teil>-<teil>` (Verträge,
     * Preiserhöhung, Tank). Eine Stelle für Agenda, Empfehlungen und Verlauf.
     */
    public static function uid(string $kind, string ...$parts): string
    {
        return $kind . '-' . implode('-', $parts);
    }

    /**
     * v3.15.0 (F1045) — Tage, an denen ein neuer Arbeitspreis des Vertrags gilt (nicht sein Beginn) und für die „Stand am
     * Preiswechsel ablesen“ gilt: angekündigt bis zum Ende des Fensters der Agenda, fällig ab dem Tag bis
     * PRICE_CHANGE_READING_DAYS danach. Erledigt aus den Daten: ein Stand am Vortag, am Tag oder am Tag danach (bei einer
     * Gruppe an jedem Mitglied).
     *
     * v3.15.0 (E40, Nachtrag) — ein Preis zählt nur, wenn der Vertrag an diesem Tag gilt, nach derselben Regel wie die
     * Vertragsauswahl (ContractService::resolveForDate): Ein weiterlaufender Vertrag (`auto_renews`) gilt nach seinem
     * gespeicherten Ende weiter, solange kein Folgevertrag beginnt; ein beendeter nicht, ein abgelöster nur bis zum Vortag des
     * Folgevertrags. Bis dahin endete die Erinnerung am gespeicherten `end`, beim weiterlaufenden Vertrag (dem Normalfall) kam
     * sie für einen neuen Preis in der Verlängerung nie.
     *
     * v3.15.0 (st27, E102, L-ST27-1 F2/F4) — drei Auslöser, eine Regel, ein Eintrag je Vertrag und Tag (`trigger`, Vorrang
     * in dieser Reihenfolge):
     *   price           eine eingetragene Arbeitspreis-Zeile ab D (wie bisher)
     *   tax             eine Steuer auf den Arbeitspreis der Art ändert sich an D (Länderkern, Charges::taxChanges; nicht
     *                   bei Monatspreis und dynamischem Tarif, wie NewYearPrice)
     *   new_year_price  der Hinweis „neues Jahr ohne neuen Preis“ ist offen (`$newYear`, D = 01.01.)
     * „Preis bleibt gleich“ (Haken des Jahres an NewYearPrice) beendet `tax` und `new_year_price`: ohne Preiswechsel nichts
     * zu teilen. Eine eingetragene Zeile bleibt ein Preiswechsel. Fenster: PRICE_CHANGE_READING_* (Klassenkopf).
     *
     * @param array<string,mixed> $meter Zähler oder Gruppe
     * @param array<string,mixed> $contract wie gespeichert
     * @param list<array<string,mixed>> $contracts alle Verträge dieses Zählers bzw. dieser Gruppe, wie gespeichert
     * @param array<string,mixed>|null $newYear Treffer von NewYearPrice::check für diesen Vertrag am Tag `$today`
     * @return list<array{date:string, trigger:string, tax_change:?array<string,mixed>}>
     */
    private function priceChangeReadings(string $utility, array $meter, array $contract, array $contracts, string $today, string $until,
                                         ?array $newYear = null, ?\Energietracker\Country\Charges $country = null): array
    {
        if (!Utilities::isCumulative($utility) || !empty($contract['is_shadow']) || ($meter['capture'] ?? 'counter') === 'period') return [];
        $start = (string)($contract['start'] ?? '');
        $why = [];   // Tag → Auslöser
        foreach ((array)($contract['working_prices'] ?? []) as $p) $why[(string)($p['from'] ?? '')]['price'] = true;
        foreach ((array)($contract['working_prices_by_meter'] ?? []) as $list) foreach ((array)$list as $p) $why[(string)($p['from'] ?? '')]['price'] = true;
        $from = date('Y-m-d', (int)strtotime("$today -" . self::PRICE_CHANGE_READING_DAYS . ' days'));
        $taxes = [];
        if ($country !== null && !in_array($contract['price_model'] ?? null, ['monthly', 'dynamic'], true) && $from <= $until) {
            foreach ($country->taxChanges($utility, $from, $until) as $tc) {
                $why[$tc['on']]['tax'] = true;
                $taxes[$tc['on']] = NewYearPrice::taxNotice($tc, $country->vatPct($utility, $tc['on']));
            }
        }
        // nur, wo die Regel Arbeitspreise liest (wie `price`): Wasser führt seine Preise je Sparte und bleibt draußen (F7 A)
        $working = !empty($contract['working_prices']) || !empty($contract['working_prices_by_meter']);
        if ($working && is_string($newYear['from'] ?? null)) $why[$newYear['from']]['new_year_price'] = true;
        $out = [];
        $real = array_values(array_filter($contracts, fn($c) => empty($c['is_shadow'])));   // Angebote rechnen nicht ab
        foreach ($why as $d => $w) {
            $d = (string)$d;
            if (!\Energietracker\Support\Dates::isIsoDate($d) || $d <= $start || $d < $from || $d > $until) continue;
            $applies = $this->contracts->resolveForDate($real, $d);
            if ((string)($applies['contract']['id'] ?? '') !== (string)($contract['id'] ?? '')) continue;
            if (!isset($w['price']) && $this->priceKept((string)($contract['id'] ?? ''), $d)) continue;
            $out[$d] = ['date' => $d, 'trigger' => isset($w['price']) ? 'price' : (isset($w['tax']) ? 'tax' : 'new_year_price'),
                        'tax_change' => $taxes[$d] ?? null];
        }
        if ($out === []) return [];
        $ids = !empty($meter['is_group'])
            ? array_map(fn($m) => (string)($m['id'] ?? ''), $this->meters->groupMembers($utility, (string)$meter['id']))
            : [(string)$meter['id']];
        $read = [];
        foreach ($ids as $id) {
            foreach ($this->readings->list($utility, $id) as $r) {
                if (empty($r['is_future'])) $read[$id][(string)($r['date'] ?? '')] = true;
            }
        }
        $near = function (string $d) use ($ids, $read): bool {
            foreach ($ids as $id) {
                $hit = false;
                foreach (range(-self::PRICE_CHANGE_READING_NEAR, self::PRICE_CHANGE_READING_NEAR) as $o) {
                    $hit = $hit || isset($read[$id][date('Y-m-d', (int)strtotime("$d $o days"))]);
                }
                if (!$hit) return false;
            }
            return true;
        };
        ksort($out);
        return array_values(array_filter($out, fn($p) => !$near($p['date'])));
    }

    /**
     * v3.15.0 (st27, L-ST27-1 F4.1) — Hat jemand für das Jahr von D (D = 01.01.) „Preis bleibt gleich“ abgehakt (Haken des
     * Hinweises NewYearPrice)? Ohne Verlauf nie.
     */
    private function priceKept(string $contractId, string $d): bool
    {
        if ($this->activity === null || substr($d, 5) !== '01-01') return false;
        $year = (int)substr($d, 0, 4);
        return $this->activity->doneEntry(ActivityService::occurrence(NewYearPrice::uid($contractId, $year), NewYearPrice::anchor($year))) !== null;
    }

    /**
     * Ereignisse von heute bis `$days` Tage voraus, dazu alles Überfällige.
     *
     * @return list<array<string,mixed>>
     */
    public function events(int $days = 90, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $days = max(0, min(730, $days));
        $until = date('Y-m-d', (int)strtotime("$today +$days days"));
        $recs = $this->recommendations->allAt($today);   // v3.12.0 — am Stichtag der Agenda (bis v3.11 heute)
        $recIds = array_flip(array_column($recs, 'id'));
        $events = [];
        $this->meterIndex = [];   // v3.7.0 — Zähler je Aufruf frisch

        // ── Termine ──
        foreach ($this->reminders->listWithStatus($today) as $r) {   // v3.15.0 (zr2) — Status am Stichtag der Agenda
            $date = (string)($r['next_due'] ?? '');
            if ($date === '' || $date > $until) continue;
            $status = (string)($r['status'] ?? 'ok');
            $due = in_array($status, ['due', 'overdue'], true);
            // v3.7.0 — Termin am Zähler: Verweis und, ohne eigene Zuständigkeit, die des Zählers
            $mu = is_string($r['utility'] ?? null) ? $r['utility'] : '';
            $mid = is_string($r['meter_id'] ?? null) ? $r['meter_id'] : '';
            $meter = $this->meterOf($mu, $mid);
            // v3.7.0 (Paket betrieb) — „Zählerstand melden“ führt direkt in die Erfassung des Zählers
            $href = $meter !== null && ($r['category'] ?? '') === ReminderService::CATEGORY_READING
                ? '#/zaehlerstaende?meter=' . rawurlencode($mid) : '#/todo/dates';
            $events[] = $this->event('reminder', 'reminder-' . $r['id'], $date, 'calendar.event.reminder',
                ['title' => (string)($r['title'] ?? '')],
                $status === 'overdue' ? 'overdue' : ($due ? 'due' : 'upcoming'), $due, $href,
                ['reminder_id' => (string)$r['id'], 'category' => (string)($r['category'] ?? ''),
                 'days_until' => $r['days_until'] ?? null] + ($meter !== null ? ['utility' => $mu, 'meter_id' => $mid] : []),
                $date, null, $this->who($r, null, $meter));
        }

        // ── fällige Ablesungen (kumulative Zähler in Betrieb) ──
        $alertDays = self::readingAlertDays($this->settings->get('alert_days_since_reading'));   // v3.14.0 (Tor) — eine Regel
        foreach ($this->readings->overview($this->activeUtilities()) as $row) {
            // v3.1.0 (H3) — Zähler mit Verbrauch je Zeitraum: Ende des letzten Zeitraums
            $last = ($row['capture'] ?? 'counter') === 'period'
                ? ($row['last_period']['to'] ?? null)
                : ($row['last_reading']['date'] ?? null);
            $date = $last !== null ? date('Y-m-d', (int)strtotime("$last +$alertDays days")) : $today;
            [$since, $due] = self::readingDue($last, $today, $alertDays);
            if (!$due && $date > $until) continue;
            $events[] = $this->event('reading_due', "reading-{$row['utility']}-{$row['meter_id']}", $due ? $today : $date,
                'calendar.event.readingDue', ['label' => $row['utility_label'], 'meter' => $row['meter_name']],
                $due ? 'due' : 'upcoming', $due, '#/zaehlerstaende?meter=' . rawurlencode((string)$row['meter_id']),
                ['utility' => $row['utility'], 'meter_id' => $row['meter_id'], 'last_reading' => $last,
                 'days_since_reading' => $since, 'icon' => (string)($row['utility_icon'] ?? '')], $last ?? 'none',
                null, $this->who(null, null, $this->meterOf((string)$row['utility'], (string)$row['meter_id'])));   // v3.7.0
        }

        // ── v3.14.0 (#69, E12) — Stand aus Home Assistant steht ──
        // Fällt ein Sensor aus, schickt Home Assistant weiter jeden Tag den letzten Stand; „Ablesung fällig“ schlägt dann
        // nie an. Nur Zähler, deren letzter echter Stand vom Ingest kommt; ein gleicher Stand von Hand (Urlaub, Gas im
        // Sommer) ist fast immer echt. Gezählt ab der letzten Änderung am Stichtag, das deckt auch einen ausbleibenden
        // Push ab. Vorkommen am Tag der letzten Änderung: abgehakt gilt es für diese Lücke, eine neue bringt den Hinweis
        // wieder; derselbe Anker hält die Benachrichtigung bei einer Nachricht je Lücke.
        $staleDays = (int)$this->settings->get('alert_days_unchanged_ingest', 3);
        foreach ($staleDays > 0 ? $this->activeUtilities() : [] as $u) {
            if (!Utilities::isCumulative($u)) continue;
            foreach ($this->meters->list($u) as $m) {
                if (!MeterService::inService($m) || ($m['capture'] ?? 'counter') === 'period') continue;
                // v3.15.0 (B-13) — nicht für Zähler, die zu Recht stehen (Einspeisung, Speicher, Wallbox, Garten), außer
                // der Schalter am Zähler sagt es
                if (!StandingReadingService::watches($u, $m)) continue;
                $mid = (string)$m['id'];
                $change = $this->readings->lastChange($u, $mid, $today);
                if ($change === null || $change['source'] !== 'ingest') continue;
                $days = (int)round((strtotime($today) - strtotime($change['changed_on'])) / 86400);
                if ($days < $staleDays) continue;
                $params = ['label' => $this->i18n->utilityLabel($u), 'meter' => (string)($m['name'] ?? $mid), 'date' => $change['changed_on']];
                $ev = $this->event('reading_stale', self::uid('reading_stale', $u, $mid), $today, 'calendar.event.readingStale', $params,
                    'due', true, '#/utility/' . rawurlencode($u) . '?meter=' . rawurlencode($mid),
                    ['utility' => $u, 'meter_id' => $mid, 'changed_on' => $change['changed_on'], 'last_reading' => $change['last_date'],
                     'days_unchanged' => $days, 'counter' => $change['counter'], 'unit' => (string)(Utilities::get($u)['unit'] ?? ''),
                     'icon' => (string)(Utilities::get($u)['icon'] ?? '')],
                    $change['changed_on'], null, $this->who(null, null, $m));
                // Tag im Titel in der Schreibweise der Sprache (params bleiben JJJJ-MM-TT)
                $ev['title'] = $this->i18n->t('calendar.event.readingStale', ['date' => $this->i18n->date($change['changed_on'])] + $params);
                $events[] = $ev;
            }
        }

        // ── v3.14.0 (#69, E11) — Nachholverbrauch: Der Zähler zählt nach stehenden Ständen aus Home Assistant wieder ──
        // Der erste neue Stand trägt den Verbrauch der ganzen Lücke; über ein Monatsende landet er im späteren Monat.
        // Je Lücke ein Hinweis mit dem Knopf „Stehende Stände entfernen“ (die App korrigiert nie selbst), dieselbe
        // Schwelle wie oben. Nicht, wenn „Stand steht“ für diese Lücke abgehakt ist (Urlaub, Gas im Sommer: echter
        // Stillstand); nicht rückwirkend für alte Jahre (Fenster nach dem Sprung).
        $catchUp = StandingReadingService::threshold($this->settings);
        $windowFrom = date('Y-m-d', (int)strtotime("$today -" . StandingReadingService::WINDOW_DAYS . ' days'));
        foreach ($catchUp > 0 ? $this->activeUtilities() : [] as $u) {
            if (!Utilities::isCumulative($u)) continue;
            foreach ($this->meters->list($u) as $m) {
                if (($m['capture'] ?? 'counter') === 'period' || !MeterService::inService($m)) continue;
                if (!StandingReadingService::watches($u, $m)) continue;   // v3.15.0 (B-13) — dieselbe Regel wie oben
                $mid = (string)$m['id'];
                foreach (StandingReadingService::gapsIn($this->readings->list($u, $mid), $catchUp, $today) as $gap) {
                    if ($gap['resumed_on'] < $windowFrom) continue;
                    if ($this->doneOf(StandingReadingService::staleOccurrence($u, $mid, $gap['changed_on'])) !== null) continue;
                    $params = ['label' => $this->i18n->utilityLabel($u), 'meter' => (string)($m['name'] ?? $mid),
                               'date' => $gap['changed_on'], 'until' => $gap['last_standing']];
                    $ev = $this->event(StandingReadingService::KIND, StandingReadingService::uid($u, $mid, $gap['changed_on']), $today,
                        'calendar.event.readingCatchUp', $params, 'due', true, '#/utility/' . rawurlencode($u) . '?meter=' . rawurlencode($mid),
                        ['utility' => $u, 'meter_id' => $mid, 'changed_on' => $gap['changed_on'], 'last_standing' => $gap['last_standing'],
                         'resumed_on' => $gap['resumed_on'], 'days_unchanged' => $gap['days_unchanged'], 'standing' => count($gap['readings']),
                         'counter' => $gap['counter'], 'unit' => (string)(Utilities::get($u)['unit'] ?? ''), 'icon' => (string)(Utilities::get($u)['icon'] ?? '')],
                        $gap['changed_on'], null, $this->who(null, null, $m));
                    // Tage im Titel in der Schreibweise der Sprache (params bleiben JJJJ-MM-TT)
                    $ev['title'] = $this->i18n->t('calendar.event.readingCatchUp',
                        ['date' => $this->i18n->date($gap['changed_on']), 'until' => $this->i18n->date($gap['last_standing'])] + $params);
                    $events[] = $ev;
                }
            }
        }

        // ── Verträge: Kündigungsstichtag, Vertragsende, Preisgarantie, Preiserhöhung ──
        // v3.15.0 (C1; st27) — mit dem Länderkern des eingestellten Lands (Steueränderung), dieselbe Regel wie die Vertragskarte
        $country = Registry::current($this->settings);
        $newYearPrice = new NewYearPrice($this->contracts, $this->meters, null, $country);
        foreach ($this->activeUtilities() as $u) {
            if (!Utilities::hasContracts($u)) continue;
            $label = $this->i18n->utilityLabel($u);
            // v3.1.0 (H6, #17) — Zähler in Betrieb und Gruppen mit Gruppenvertrag
            foreach ($this->contracts->targets($u) as $meter) {
                if (!MeterService::inService($meter)) continue;
                try {
                    $status = $this->consumption->contractStatus($u, $meter, $today);   // v3.9.0 (V1) — derselbe Tag
                } catch (\Throwable) {
                    continue;
                }
                $raw = [];
                foreach ($this->contracts->list($u, (string)$meter['id']) as $c) $raw[(string)($c['id'] ?? '')] = $c;
                foreach ($status['contracts'] ?? [] as $c) {
                    if (empty($c['is_current']) && empty($c['is_future'])) continue;
                    $cid = (string)($c['contract_id'] ?? '');
                    $provider = (string)(($c['provider'] ?? '') ?: ($c['tariff_name'] ?? '') ?: '—');
                    $params = ['label' => $label, 'provider' => $provider];
                    $ref = ['utility' => $u, 'meter_id' => (string)$meter['id'], 'contract_id' => $cid];
                    $href = '#/utility/' . rawurlencode($u) . '/contracts';
                    // „jetzt" wie Empfehlung R6 (gleiche Stufen, Ausblenden gilt)
                    $recId = RecommendationService::ruleId('r6', [$u, (string)$meter['id'], $cid]);
                    $remind = isset($recIds[$recId]);
                    if ($remind) $ref['recommendation_id'] = $recId;
                    $basis = (string)($c['remind_basis'] ?? '');
                    // v3.4.0 (F1024) — Anker des Vorkommens und Folgevertrag
                    $anchor = ActivityService::contractAnchor($c);
                    $successor = is_array($c['successor'] ?? null) ? $c['successor'] : null;
                    if ($successor !== null) $ref['successor'] = $successor;
                    $auto = $successor !== null && (int)$successor['gap_days'] === 0
                        ? $this->successorDone($successor, ActivityService::occurrence("contract-$cid", $anchor)) : null;
                    $renewed = !empty($c['renewed']);
                    // v3.7.0 — Fristen des Vertrags: seine Zuständige, sonst die des Zählers
                    $who = $this->who(null, $raw[$cid] ?? null, $meter);

                    // v3.4.0 (F1024) — nur ein datierter Stichtag (s. Klassenkommentar); v3.13.0 — auch der feste
                    // Kündigungstag der Verlängerung nach § 32 AVBFernwärmeV (`notice_basis: renewal_term`)
                    $cancel = ContractService::hasFixedCancelBy($raw[$cid] ?? [], $renewed, isset($c['notice_basis']) ? (string)$c['notice_basis'] : null)
                        ? ($c['cancel_by'] ?? null) : null;
                    if ($cancel !== null && $cancel >= $today && ($cancel <= $until || ($remind && $basis === 'cancel_by'))) {
                        $due = $remind && $basis === 'cancel_by';
                        // v3.9.0 (L14) — Folgevertrag bei einem anderen Versorger: Der Wechsel ist
                        // eingetragen; zu tun bleibt, die Bestätigung der Kündigung zu prüfen — fällig,
                        // aber nicht „eilt“ (bisher „Kündigen bis …“ wie ohne Folgevertrag)
                        $confirm = !empty($c['successor_switch']) && $successor !== null;
                        $events[] = $this->event('cancel_by', self::uid('cancel_by', $cid), (string)$cancel,
                            $confirm ? 'calendar.event.cancelConfirm' : 'calendar.event.cancelBy',
                            $confirm ? $params + ['next' => (string)($successor['provider'] ?: '—')] : $params,
                            $due ? ($confirm ? 'due' : ((int)($c['days_to_cancel'] ?? 99) <= 14 ? 'urgent' : 'due')) : 'upcoming', $due, $href,
                            $ref + ['days' => $c['days_to_cancel'] ?? null] + ($confirm ? ['confirm' => true] : []), $anchor, $auto, $who);
                    }
                    $end = $c['end'] ?? null;
                    // v3.11.0 (Nachprüfung NP3) — Fernwärme mit verpasstem Kündigungstag nach § 32 AVBFernwärmeV: Der
                    // Vertrag endet dann nicht, er verlängert sich (`renewal_term`); kein Termin „Vertragsende“
                    $renews = !empty($c['cancel_missed']) && is_array($c['renewal_term'] ?? null);
                    if ($end !== null && !$renewed && !$renews && $end >= $today && ($end <= $until || ($remind && $basis === 'end'))) {
                        $due = $remind && $basis === 'end';
                        $events[] = $this->event('term_end', self::uid('term_end', $cid), (string)$end, 'calendar.event.termEnd', $params,
                            $due ? ((int)($c['days_until_end'] ?? 99) <= 14 ? 'urgent' : 'due') : 'upcoming', $due, $href,
                            $ref + ['days' => $c['days_until_end'] ?? null], $anchor, $auto, $who);
                    }
                    $guarantee = $raw[$cid]['price_guarantee_until'] ?? null;
                    if (is_string($guarantee) && $guarantee >= $today && $guarantee <= $until) {
                        $events[] = $this->event('price_guarantee_end', self::uid('price_guarantee_end', $cid), $guarantee,
                            'calendar.event.priceGuaranteeEnd', $params, 'upcoming', false, $href, $ref, $anchor, $auto, $who);
                    }
                    $increase = $c['price_increase']['from'] ?? null;
                    if (is_string($increase) && $increase >= $today && $increase <= $until) {
                        // v3.1.0 (H5, MKT-24) — „jetzt", solange die Empfehlung (Sonderkündigung prüfen) steht
                        $incId = RecommendationService::ruleId('r_price_increase', [$u, (string)$meter['id'], $cid, $increase]);
                        $incDue = isset($recIds[$incId]);
                        $events[] = $this->event('price_increase', self::uid('price_increase', $cid, $increase), $increase,
                            'calendar.event.priceIncrease', $params, $incDue ? 'due' : 'upcoming', $incDue, $href,
                            $ref + ($incDue ? ['recommendation_id' => $incId] : []), $anchor, $auto, $who);
                    }
                    // v3.14.0 — ein kurzer Abschlagsplan endet (Vertragsstatus `advance_plan_end`): Datum = sein letzter
                    // Termin, fällig danach (ab dann nimmt die App die Raten im Takt an); erledigt aus den Daten, sobald
                    // der neue Plan aus der Rechnung eingetragen ist
                    $planEnd = is_string($c['advance_plan_end'] ?? null) ? (string)$c['advance_plan_end'] : null;
                    if ($planEnd !== null && ($planEnd < $today || $planEnd <= $until)) {
                        $endDue = $planEnd < $today;
                        $endParams = $params + ['date' => $planEnd];
                        $ev = $this->event('advance_plan_end', self::uid('advance_plan_end', $cid, $planEnd), $planEnd,
                            'calendar.event.advancePlanEnd', $endParams, $endDue ? 'due' : 'upcoming', $endDue, $href,
                            $ref + ['plan_end' => $planEnd, 'assumed_from' => (string)($c['advance_assumed_from'] ?? '')], $planEnd, null, $who);
                        $ev['title'] = $this->i18n->t('calendar.event.advancePlanEnd', ['date' => $this->i18n->date($planEnd)] + $params);
                        $events[] = $ev;
                    }
                    // v3.15.0 (C1) — neues Jahr ohne neuen Preis (unten); hier schon gefragt, weil eine offene Frage auch den
                    // Stand am Preiswechsel auslöst (st27)
                    $nyp = $newYearPrice->check($u, $raw[$cid] ?? [], array_values($raw), $today);
                    // v3.15.0 (F1045, P3-F9 b) — Stand am Preiswechsel ablesen: Ohne Stand an diesem Tag teilt die App die
                    // Menge des Ableseabstands (Heizgas nach Gradtagzahlen), der Versorger vielleicht anders. v3.15.0 (st27) —
                    // auch bei einer Steueränderung und bei offener Frage nach dem neuen Preis (`ref.trigger`); fällig ab
                    // D − PRICE_CHANGE_READING_BEFORE
                    foreach ($this->priceChangeReadings($u, $meter, $raw[$cid] ?? [], array_values($raw), $today, $until, $nyp, $country) as $pc) {
                        $pd = $pc['date'];
                        $pdue = $today >= date('Y-m-d', (int)strtotime("$pd -" . self::PRICE_CHANGE_READING_BEFORE . ' days'));
                        $ev = $this->event('price_change_reading', self::uid('price_change_reading', $cid, $pd), $pd,
                            'calendar.event.priceChangeReading', $params + ['date' => $pd], $pdue ? 'due' : 'upcoming', $pdue,
                            empty($meter['is_group']) ? '#/zaehlerstaende?meter=' . rawurlencode((string)$meter['id']) : $href,
                            $ref + ['price_from' => $pd, 'trigger' => $pc['trigger']]
                                + ['near_from' => date('Y-m-d', (int)strtotime("$pd -" . self::PRICE_CHANGE_READING_NEAR . ' days')),
                                   'near_until' => date('Y-m-d', (int)strtotime("$pd +" . self::PRICE_CHANGE_READING_NEAR . ' days'))]
                                + ($pc['tax_change'] !== null ? ['tax_change' => $pc['tax_change']] : []),
                            $pd, null, $who);
                        $ev['title'] = $this->i18n->t('calendar.event.priceChangeReading', ['date' => $this->i18n->date($pd)] + $params);
                        $events[] = $ev;
                    }
                    // v3.15.0 (C1) — neues Jahr ohne neuen Preis: eine Regel mit der Vertragskarte (NewYearPrice). Datum der
                    // 01.01., fällig im Fenster (01.12. bis 31.01.); „Preis bleibt gleich“ hakt das Jahr ab, ein eingetragener
                    // Preis erledigt es aus den Daten. v3.15.0 (st27) — mit Steueränderung `ref.tax_change`
                    if ($nyp !== null) {
                        $nyParams = $params + ['date' => $nyp['from'], 'year' => $nyp['year']];
                        $ev = $this->event(NewYearPrice::KIND, NewYearPrice::uid($cid, $nyp['year']), $nyp['from'], 'calendar.event.newYearPrice',
                            $nyParams, 'due', true, $href,
                            $ref + ['year' => $nyp['year'], 'price_from' => $nyp['from'], 'last_price_from' => $nyp['last_price_from'], 'until' => $nyp['until']]
                                + (isset($nyp['tax_change']) ? ['tax_change' => $nyp['tax_change']] : [])
                                + (isset($nyp['guarantee_until']) ? ['guarantee_until' => $nyp['guarantee_until']] : []),
                            NewYearPrice::anchor($nyp['year']), null, $who);
                        $ev['title'] = $this->i18n->t('calendar.event.newYearPrice', ['date' => $this->i18n->date($nyp['from'])] + $nyParams);
                        $events[] = $ev;
                    }
                }
            }
        }

        // ── Heizöl/Pellets: Bestand niedrig (Empfehlung R5, Ausblenden gilt) ──
        foreach ($recs as $r) {
            if (($r['category'] ?? '') !== 'bestand') continue;
            $u = (string)($r['evidence']['utility'] ?? '');
            $m = (string)($r['evidence']['meter_id'] ?? '');
            $meterName = $m;
            foreach ($u !== '' && Utilities::exists($u) ? $this->meters->list($u) : [] as $x) {
                if (($x['id'] ?? '') === $m) $meterName = (string)($x['name'] ?? $m);
            }
            $events[] = $this->event('tank_reorder', self::uid('tank_reorder', $u, $m), $today, 'calendar.event.tankReorder',
                ['label' => $u !== '' && Utilities::exists($u) ? $this->i18n->utilityLabel($u) : '', 'meter' => $meterName],
                $r['severity'] === 'urgent' ? 'urgent' : 'due', true,
                '#/utility/' . rawurlencode($u) . '?add=delivery',
                ['utility' => $u, 'meter_id' => $m, 'recommendation_id' => (string)$r['id']],
                // v3.4.0 (F1024) — Vorkommen: seit der letzten Lieferung
                (string)($r['evidence']['anchor'] ?? 'none'),
                null, $this->who(null, null, $this->meterOf($u, $m)));   // v3.7.0 — Zuständige des Tanks
        }

        // ── v3.11.0 (D, #54) — Verträge widersprechen sich: solange die Empfehlung steht (Ausblenden =
        // „Beides stimmt“), fällig ab heute; erledigt aus den Daten, sobald die Einträge passen ──
        foreach ($recs as $r) {
            $ev = (array)($r['evidence'] ?? []);
            if (($ev['rule'] ?? null) !== 'r_contract_conflict') continue;
            $u = (string)($ev['utility'] ?? '');
            if ($u === '' || !Utilities::exists($u)) continue;
            $cid = is_string($ev['contract_id'] ?? null) ? $ev['contract_id'] : '';
            $events[] = $this->event('contract_conflict', (string)$r['id'], $today, 'calendar.event.contractConflict',
                ['label' => $this->i18n->utilityLabel($u)], 'due', true, (string)($ev['href'] ?? ('#/utility/' . rawurlencode($u) . '/contracts')),
                ['utility' => $u, 'meter_id' => $ev['meter_id'] ?? null, 'contract_id' => $cid !== '' ? $cid : null,
                 'other_id' => $ev['other_id'] ?? null, 'conflict' => (string)($ev['kind'] ?? ''), 'recommendation_id' => (string)$r['id']],
                (string)$r['id'], null,
                // Zuständige des Vertrags, sonst des Zählers (eine Gruppe hat keine)
                $this->who(null, $cid !== '' ? $this->contracts->get($u, $cid) : null,
                    empty($ev['is_group']) && is_string($ev['meter_id'] ?? null) ? $this->meterOf($u, $ev['meter_id']) : null));
            $events[count($events) - 1]['title'] = (string)$r['title'];
        }

        // ── v3.15.0 (#112, E78) — das Klimanormal gleicht genau dem der Beispielhaushalte (kein Beispiel geladen, am
        // eingestellten Ort in Gebrauch; DemoService::sampleClimateNormal): Standort prüfen. Erledigt aus den Daten mit
        // einem anderen Normal oder Standort; abhakbar (wer wirklich am Ort der Beispiele wohnt), je Fassung der Beispiele
        // (Anker = Tag des Abrufs im Beispiel-Normal) ──
        $sample = $this->sampleNormal !== null ? ($this->sampleNormal)() : null;
        if (is_string($sample)) {
            $events[] = $this->event('climate_normal_sample', 'climate_normal_sample', $today, 'calendar.event.climateNormalSample', [],
                'due', true, '#/connections/weather', ['fetched_on' => $sample], $sample);
        }

        // ── v3.15.1 (#142) — Datei eines Belegs beschädigt: Er fehlt in jeder neuen Sicherung ──
        foreach ($this->attachmentCheck?->damaged() ?? [] as $a) {
            $name = AttachmentCheck::nameOf($a);
            $photo = ($a['kind'] ?? '') === 'reading_photo';
            $query = array_filter(['q' => is_string($a['original_name'] ?? null) ? $a['original_name'] : '', 'photos' => $photo ? '1' : '']);
            $events[] = $this->event('attachment_damaged', self::uid('attachment_damaged', (string)$a['id']), $today, 'calendar.event.attachmentDamaged',
                ['name' => $name], 'due', true, '#/documents' . ($query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : ''),
                ['attachment_id' => (string)$a['id']], (string)$a['id']);
        }

        // ── v3.9.0 (#38) — Heizgrenze anpassen (Empfehlung, „Nicht jetzt“ = Ausblenden für diesen Datenstand) ──
        foreach ($recs as $r) {
            if (($r['category'] ?? '') !== 'modell') continue;
            $ev = (array)($r['evidence'] ?? []);
            $u = (string)($ev['utility'] ?? '');
            $m = (string)($ev['meter_id'] ?? '');
            if ($u === '' || !Utilities::exists($u)) continue;
            // stabile Kennung je Zähler und vorgeschlagener Grenze (`heat_limit-gas-m_gas_main-10.5`): eine
            // Benachrichtigung (Home Assistant) kommt einmal je Vorschlag, nicht mit jedem neuen Monat
            $events[] = $this->event('heat_limit', self::uid('heat_limit', $u, $m, sprintf('%.1f', (float)($ev['best'] ?? 0))), $today, 'calendar.event.heatLimit',
                ['label' => $this->i18n->utilityLabel($u), 'meter' => (string)($ev['meter'] ?? $m), 'best' => $this->i18n->number((float)($ev['best'] ?? 0), 1)],
                // zur Verbrauchsart mit diesem Zähler (dort Saldo-Karte mit demselben Hinweis; die Analyse ist ab Erfahren)
                'due', true, '#/utility/' . rawurlencode($u) . (empty($ev['is_group']) ? '?meter=' . rawurlencode($m) : ''),
                ['utility' => $u, 'meter_id' => $m, 'recommendation_id' => (string)$r['id'], 'is_group' => !empty($ev['is_group']),
                 'best' => (float)($ev['best'] ?? 0), 'current' => (float)($ev['current'] ?? 0), 'own' => !empty($ev['own']),
                 'range' => $ev['range'] ?? null, 'unit' => (string)($ev['unit'] ?? ''),
                 'before' => $ev['before'] ?? null, 'after' => $ev['after'] ?? null, 'effect' => $ev['effect'] ?? null],
                // Vorkommen: der Datenstand der Empfehlung (ihre ID)
                (string)$r['id'], null, empty($ev['is_group']) ? $this->who(null, null, $this->meterOf($u, $m)) : null);
        }

        // ── v3.9.0 (ablesung-pruefen) — Ablesung prüfen, doppelt eingetragen, Hinweis auf die Zäsur ──
        // Fällig ab heute (wie der Heizgrenze-Vorschlag); erledigt aus den Daten: „Stand ist
        // richtig“, „nur für die Abrechnung“, Korrigieren oder Löschen lassen den Befund fallen.
        // Der Hinweis auf die Zäsur ist abhakbar (ActivityService::MANUAL_KINDS).
        foreach ($this->readingChecks?->all($today) ?? [] as $x) {
            $u = (string)$x['utility'];
            $m = $x['meter'];
            $mid = (string)$m['id'];
            $label = $this->i18n->utilityLabel($u);
            $meterName = (string)($m['name'] ?? $mid);
            $href = '#/utility/' . rawurlencode($u) . '?meter=' . rawurlencode($mid);
            $who = $this->who(null, null, $this->meterOf($u, $mid));
            $r = $x['result'];
            $dated = function (string $key, array $params): string {
                return $this->i18n->t($key, array_map(fn($v) => is_string($v) && Dates::isIsoDate($v) ? $this->i18n->date($v) : $v, $params));
            };
            foreach ($r['checks'] as $c) {
                // zweite Stufe (`mismatch`): „Verbrauch vor und nach dem … passt nicht zusammen“
                $key = 'calendar.event.' . (($c['kind'] ?? '') === 'mismatch' ? 'readingMismatch' : 'readingCheck') . ((int)$c['count'] > 1 ? 'Block' : '');
                $params = ['label' => $label, 'meter' => $meterName, 'date' => (string)$c['date'], 'until' => (string)$c['until']];
                $ev = $this->event('reading_check', (string)$c['uid'], $today, $key, $params, 'due', true, $href,
                    ['utility' => $u, 'meter_id' => $mid] + array_intersect_key($c, array_flip(['kind', 'reading_ids', 'date', 'until', 'count',
                        'direction', 'offset', 'unit', 'basis', 'before', 'after', 'suggested', 'notes'])),
                    (string)$c['date'], null, $who);
                $ev['title'] = $dated($key, $params);
                $events[] = $ev;
            }
            foreach ($r['duplicates'] as $d) {
                $params = ['label' => $label, 'meter' => $meterName, 'date' => (string)$d['date']];
                $ev = $this->event('reading_duplicate', (string)$d['uid'], $today, 'calendar.event.readingDuplicate', $params, 'due', true, $href,
                    ['utility' => $u, 'meter_id' => $mid, 'date' => (string)$d['date'], 'counter' => (float)$d['counter'],
                     'unit' => (string)$d['unit'], 'keep_id' => (string)$d['keep_id'], 'delete_ids' => $d['delete_ids']],
                    (string)$d['date'], null, $who);
                $ev['title'] = $dated('calendar.event.readingDuplicate', $params);
                $events[] = $ev;
            }
            if (($s = $r['level_shift']) !== null) {
                // „higher“: davor höher, heute also weniger
                $key = $s['direction'] === 'higher' ? 'calendar.event.levelShiftLess' : 'calendar.event.levelShiftMore';
                $params = ['label' => $label, 'meter' => $meterName, 'date' => (string)$s['date']];
                $ev = $this->event('level_shift', (string)$s['uid'], $today, $key, $params, 'due', true, $href,
                    ['utility' => $u, 'meter_id' => $mid] + array_intersect_key($s, array_flip(['date', 'from', 'direction', 'factor', 'days', 'months', 'basis'])),
                    (string)$s['date'], null, $who);
                $ev['title'] = $dated($key, $params);
                $events[] = $ev;
            }
        }

        // ── v3.5.0 (F1029) — Abrechnung erwartet: Zeitraum beendet, keine Versorgerrechnung ──
        // Fällig ab dem Ende des Zeitraums; nach der gesetzlichen Frist überfällig
        // (Datum = Frist), ohne Frist bleibt es bei „erwartet“ (Datum = Tag nach dem Ende).
        // Mit erfasster Rechnung entfällt das Ereignis (aus den Daten).
        foreach ($this->billsExpected?->open($today) ?? [] as $x) {
            $params = BillExpectedService::params($x, $this->i18n);
            $titleKey = BillExpectedService::titleKey($x);
            $ev = $this->event('bill_expected', (string)$x['uid'],
                (string)($x['deadline'] ?? date('Y-m-d', (int)strtotime($x['until'] . ' +1 day'))),
                $titleKey, $params, !empty($x['overdue']) ? 'overdue' : 'due', true, BillExpectedService::href($x),
                ['utility' => (string)$x['utility'], 'meter_id' => (string)$x['target_id'], 'contract_id' => (string)$x['contract_id'],
                 'period_from' => (string)$x['from'], 'period_until' => (string)$x['until'], 'final' => (bool)$x['final'],
                 'deadline' => $x['deadline'], 'overdue' => (bool)$x['overdue']],
                (string)$x['until'], null,
                // v3.7.0 — Zuständige des Vertrags, sonst des Zählers (eine Gruppe hat keine)
                $this->who(null, $this->contracts->get((string)$x['utility'], (string)$x['contract_id']),
                    empty($x['is_group']) ? $this->meterOf((string)$x['utility'], (string)$x['target_id']) : null));
            // Tage im Titel in der Schreibweise der Sprache (params bleiben JJJJ-MM-TT)
            $ev['title'] = $this->i18n->t($titleKey, array_map(fn($v) => is_string($v) && Dates::isIsoDate($v) ? $this->i18n->date($v) : $v, $params));
            $events[] = $ev;
        }

        // ── v3.11.0 (F1035) — Rechte als Kunde: Befunde im Fenster (Grundsatz 5) ──
        // UID = ID des Befunds = ID der Empfehlung (Kategorie `recht`); Vorkommen am Anlass `date`.
        foreach ($this->rights?->findings($today) ?? [] as $f) {
            if (empty($f['todo'])) continue;
            $shown = isset($recIds[$f['id']]);
            $deadline = $f['deadline'];
            if ($deadline === null) {
                // ohne Frist ein Hinweis: ausgeblendet oder erledigt ist er weg
                if (!$shown) continue;
                [$date, $due] = [$today, true];
            } else {
                // mit Frist ein Termin: fällig ab `remind_on`, sonst (auch ausgeblendet) im Kalender
                $due = $shown && (string)$f['remind_on'] <= $today;
                if (!$due && $deadline > $until) continue;
                $date = (string)$deadline;
            }
            $u = (string)$f['utility'];
            // v3.12.0 — steht der Hinweis in den Empfehlungen, führt der Eintrag direkt zu ihm (dort der Brief)
            $ev = $this->event('rights', (string)$f['id'], $date, (string)$f['title_key'], $f['params'],
                $due ? 'due' : 'upcoming', $due, $shown ? RecommendationService::jumpHref((string)$f['id']) : (string)$f['href'],
                array_intersect_key($f, array_flip(RightsService::REF_FIELDS)) + ['check' => $f['check'], 'deadline' => $deadline,
                    'letter' => $f['letter'], 'amount_eur' => $f['amount_eur']] + ($shown ? ['recommendation_id' => $f['id']] : []),
                (string)$f['date'], null,
                $this->who(null, $f['contract_id'] !== null ? $this->contracts->get($u, (string)$f['contract_id']) : null,
                    $f['meter_id'] !== null ? $this->meterOf($u, (string)$f['meter_id']) : null));
            $ev['title'] = (string)$f['title'];   // Tage und Beträge in der Schreibweise der Sprache
            $events[] = $ev;
        }

        // ── v3.1.0 (H3, F1008) — Fristen der Nebenkostenabrechnung ──
        // v3.15.0 (N1027) — die Fristen sagt der Länderkern (Deadlines::tenancyStatementDue, tenancyObjectionDue); null:
        // Das Land kennt sie nicht, dann kein Termin
        if ($this->tenancies !== null && $this->settings->get('wohnverhaeltnis', 'eigentum') === 'miete') {
            $tenancyDeadlines = Registry::current($this->settings)->deadlines();
            foreach ($this->tenancies->list() as $t) {
                $label = (string)(($t['label'] ?? '') !== '' ? $t['label'] : '—');
                $statements = $this->tenancies->statements((string)$t['id']);
                $lastEnd = self::openStatementPeriod($t, $statements, $today);
                if ($lastEnd !== null) {
                    $deadline = $tenancyDeadlines->tenancyStatementDue($lastEnd);
                    if ($deadline !== null && $deadline <= $until) {
                        $ev = $this->event('tenancy_statement_due', "tenancy_statement_due-{$t['id']}-$lastEnd", $deadline,
                            'calendar.event.tenancyStatementDue', ['label' => $label, 'period' => $this->i18n->date($lastEnd)],
                            $deadline < $today ? 'overdue' : 'upcoming', false, '#/tenancy',
                            ['tenancy_id' => (string)$t['id'], 'period_to' => $lastEnd], $lastEnd, null, $this->whoTenancy($t));   // v3.11.0 (E)
                        // v3.15.0 (N4-F5, E63) — Ende am Wochenende oder Feiertag: der Termin bleibt beim frühesten Ende, ein
                        // Satz sagt, dass die Verschiebung nicht abschließend geklärt ist (Länderkern; nur, wo er gilt)
                        if ($tenancyDeadlines->tenancyStatementDueMayMove($deadline)) {
                            $ev['hint_key'] = 'calendar.hint.statementDueMayMove';
                            $ev['hint'] = $this->i18n->t('calendar.hint.statementDueMayMove');
                        }
                        $events[] = $ev;
                    }
                }
                foreach ($statements as $s) {
                    $rec = $s['received_on'] ?? null;
                    if (!is_string($rec) || $rec === '') continue;
                    $deadline = $tenancyDeadlines->tenancyObjectionDue($rec);
                    if ($deadline === null || $deadline < $today || $deadline > $until) continue;
                    $days = (int)round((strtotime($deadline) - strtotime($today)) / 86400);
                    $events[] = $this->event('objection_deadline', "objection_deadline-{$s['id']}", $deadline,
                        'calendar.event.objectionDeadline', ['label' => $label],
                        $days <= 30 ? 'due' : 'upcoming', $days <= 30, '#/tenancy',
                        ['tenancy_id' => (string)$t['id'], 'statement_id' => (string)$s['id'], 'days' => $days], $deadline,
                        null, $this->whoTenancy($t));   // v3.11.0 (E) — vom Mietverhältnis der Abrechnung
                }
            }
        }

        // ── v3.1.0 (H5, MKT-15) — Etagenheizung: Erstattung der CO₂-Kosten einfordern ──
        if ($this->co2Split !== null && $this->settings->get('wohnverhaeltnis', 'eigentum') === 'miete') {
            $y = (int)substr($today, 0, 4);
            foreach ([$y - 2, $y - 1, $y] as $year) {
                // v3.15.1 (#151) — zwei Rechnungen im Jahr, zwei Fristen, ein Eintrag: die nächste offene, die nicht abgehakt ist; sind alle im
                // Fenster abgehakt, die letzte davon. Bis v3.15.0 galt nur die der letzten Rechnung
                $open = array_values(array_filter($this->co2Split->claimDeadlines($year), fn($d) => $d >= $today && $d <= $until));
                if ($open === []) continue;
                $deadline = $open[count($open) - 1];
                foreach ($open as $d) if ($this->doneOf(ActivityService::occurrence("co2_claim_deadline-$year", $d)) === null) { $deadline = $d; break; }
                $r = $this->co2Split->forYear($year);
                if (($r['case'] ?? null) !== 'self_supplied' || (float)($r['landlord_amount_eur'] ?? 0) <= 0) continue;
                $days = (int)round((strtotime($deadline) - strtotime($today)) / 86400);
                $events[] = $this->event('co2_claim_deadline', "co2_claim_deadline-$year", $deadline,
                    'calendar.event.co2ClaimDeadline', ['year' => $year, 'amount' => $this->i18n->money((float)$r['landlord_amount_eur'])],
                    $days <= 30 ? 'due' : 'upcoming', $days <= 30, '#/tenancy',
                    ['year' => $year, 'landlord_amount_eur' => (float)$r['landlord_amount_eur'], 'days' => $days], $deadline,
                    null, $this->whoTenancy($this->co2Split->tenancyIn($year)));   // v3.11.0 (E) — Mietverhältnis des Jahres
            }
        }

        usort($events, fn($a, $b) => [$a['date'], $a['kind'], $a['uid']] <=> [$b['date'], $b['kind'], $b['uid']]);
        return $events;
    }

    /**
     * v3.4.0 (F1024) — Hinweis von Hand abhaken (`POST /api/agenda/done`).
     * Nur Arten aus ActivityService::MANUAL_KINDS (sonst 422); ein Termin
     * läuft über ReminderService::markDone (nächster Termin, wie bisher). Bei
     * `cancel_by` setzt `cancelled: true` den Vertrag auf „verlängert sich
     * nicht" (`auto_renews: false`) — Rückgängig stellt das zurück.
     *
     * @param array<string,mixed> $in {uid, occurrence?, done_on?, note?, attachment_id?, cancelled?}
     * @return array{activity_id:?string, entry:?array, event:array, duplicate?:bool}
     */
    public function markDone(array $in): array
    {
        if ($this->activity === null) throw new \LogicException('activity log not attached');
        // v3.13.0 — Typen vorab: `occurrence` als Liste ergab 500, „gekündigt“ las `!empty()` („false“ war ja)
        \Energietracker\Support\Input::assertTexts($in, ['uid', 'occurrence']);
        $cancelled = \Energietracker\Support\Input::flag($in['cancelled'] ?? false, 'cancelled');
        $uid = is_scalar($in['uid'] ?? null) ? (string)$in['uid'] : '';
        $event = null;
        foreach ($uid === '' ? [] : $this->events(730) as $e) {
            if ($e['uid'] === $uid) { $event = $e; break; }
        }
        if ($event === null) throw new HttpStatusException(404, 'errors.activity.eventNotFound', ['uid' => mb_substr($uid, 0, 80)]);
        if (!in_array($event['kind'], ActivityService::MANUAL_KINDS, true)) {
            throw new HttpStatusException(422, 'errors.activity.notManual');
        }
        $occurrence = isset($in['occurrence']) && $in['occurrence'] !== '' ? (string)$in['occurrence'] : $event['occurrence'];
        if ($occurrence !== $event['occurrence']) throw new HttpStatusException(409, 'errors.activity.occurrenceChanged');
        if ($event['done'] !== null) {
            // schon erledigt (zweiter Klick, anderes Gerät): derselbe Stand, kein zweiter Eintrag
            $id = $event['done']['activity_id'] ?? null;
            return ['activity_id' => $id, 'entry' => $id !== null ? $this->activity->get($id) : null, 'event' => $event, 'duplicate' => true];
        }
        [$doneOn, $note, $attachment] = $this->activity->checkInput($in);

        if ($event['kind'] === 'reminder') {
            $r = $this->reminders->markDone((string)$event['ref']['reminder_id'], $doneOn, $note, $attachment);
            $entry = isset($r['activity_id']) ? $this->activity->get((string)$r['activity_id']) : null;
            return ['activity_id' => $entry['id'] ?? null, 'entry' => $entry, 'event' => self::markedDone($event, $entry)];
        }

        $revert = null;
        if ($event['kind'] === 'cancel_by' && $cancelled) {
            $u = (string)$event['ref']['utility'];
            $cid = (string)$event['ref']['contract_id'];
            $c = $this->contracts->get($u, $cid);
            if ($c !== null && ($c['auto_renews'] ?? null) !== false) {
                $this->contracts->update($u, $cid, ['auto_renews' => false]);
                $revert = ['type' => 'contract_auto_renews', 'utility' => $u, 'id' => $cid,
                           'before' => $c['auto_renews'] ?? null, 'after' => false];
            }
        }
        $ref = array_filter($event['ref'], fn($v, $k) => is_scalar($v) && !in_array($k, ['days', 'days_until', 'icon'], true), ARRAY_FILTER_USE_BOTH);
        $entry = $this->activity->record([
            'action'        => 'done',
            'subject'       => ['kind' => $event['kind'], 'uid' => $event['uid'], 'occurrence' => $event['occurrence']],
            'ref'           => $ref + ($revert !== null ? ['cancelled' => true] : []),
            'title_key'     => $event['title_key'],
            'params'        => $event['params'],
            'done_on'       => $doneOn,
            'note'          => $note,
            'attachment_id' => $attachment,
            'revert'        => $revert,
            // v3.5.0 (F1029) — von Hand abgehakt heißt: kam ohne Erfassung
            // v3.15.0 (E40) — beim Stand am Preiswechsel heißt es: „Ich lese nicht ab“ (nicht abgelesen)
            'reason'        => match ($event['kind']) {
                'bill_expected'        => ['key' => 'activity.reason.billWithout', 'params' => []],
                'price_change_reading' => ['key' => 'activity.reason.notRead', 'params' => []],
                // v3.15.0 (C1) — beim neuen Jahr ohne neuen Preis: „Preis bleibt gleich“ (für dieses Jahr)
                NewYearPrice::KIND     => ['key' => 'activity.reason.priceUnchanged', 'params' => []],
                default                => null,
            },
            // v3.7.0 — wer zuständig war (geerbt vom Vertrag oder Zähler), als Momentaufnahme
            'assignee'      => ResponsibilityService::snapshot($event),
        ]);
        return ['activity_id' => $entry['id'], 'entry' => $entry, 'event' => self::markedDone($event, $entry)];
    }

    /**
     * v3.1.0 (F1008) — Abrechnungszeitraum, dessen Nebenkostenabrechnung noch
     * aussteht: Ende des letzten abgelaufenen Zeitraums innerhalb des
     * Mietverhältnisses, wenn keine Abrechnung ihn abdeckt; sonst null.
     * v3.4.0 (F1024) — eine Stelle für Agenda und Verlauf.
     *
     * @param array<string,mixed>       $tenancy
     * @param list<array<string,mixed>> $statements
     */
    public static function openStatementPeriod(array $tenancy, array $statements, string $today): ?string
    {
        [$curFrom] = TenancyBudgetService::periodAround((string)($tenancy['billing_anchor'] ?? '01-01'), $today);
        $lastEnd = date('Y-m-d', (int)strtotime("$curFrom -1 day"));
        if ($lastEnd < (string)($tenancy['start'] ?? '9999') || (!empty($tenancy['end']) && (string)$tenancy['end'] < $lastEnd)) return null;
        $min = date('Y-m-d', (int)strtotime("$lastEnd -31 days"));
        foreach ($statements as $s) if ((string)($s['period_to'] ?? '') >= $min) return null;
        return $lastEnd;
    }

    /**
     * @param array<string,scalar> $params
     * @param array<string,mixed>  $ref
     * @param string               $anchor Anker des Vorkommens (s. ActivityService)
     * @param array<string,mixed>|null $autoDone aus den Daten erledigt (Folgevertrag)
     * @param array<string,mixed>|null $assignee v3.5.0 (F1028) — Termin mit Zuständigkeit (ReminderService::withAssignee);
     *        v3.7.0 aufgelöst über who() samt `assignee_source`
     * @return array<string,mixed>
     */
    private function event(string $kind, string $uid, string $date, string $titleKey, array $params,
                           string $severity, bool $dueNow, string $href, array $ref,
                           string $anchor = '', ?array $autoDone = null, ?array $assignee = null): array
    {
        $occurrence = ActivityService::occurrence($uid, $anchor !== '' ? $anchor : $date);
        $done = $autoDone ?? $this->doneOf($occurrence);
        return [
            'uid'       => $uid,
            'kind'      => $kind,
            'date'      => $date,
            'title'     => $this->i18n->t($titleKey, $params),
            'title_key' => $titleKey,
            'params'    => $params,
            // Erledigtes drängt nicht mehr
            'severity'  => $done !== null ? 'upcoming' : $severity,
            'due_now'   => $done === null && $dueNow,
            'href'      => $href,
            'ref'       => $ref,
            // v3.4.0 (F1024)
            'occurrence'    => $occurrence,
            'can_mark_done' => $done === null && in_array($kind, ActivityService::MANUAL_KINDS, true),
            'done'          => $done,
            // v3.5.0 (F1028) — Zuständigkeit (nur Termine haben eine)
            'assignee'        => is_string($assignee['assignee'] ?? null) ? $assignee['assignee'] : null,
            'assignee_id'     => is_string($assignee['assignee_id'] ?? null) ? $assignee['assignee_id'] : null,
            'assignee_former' => !empty($assignee['assignee_former']),
            // v3.6.0 — Person gelöscht, Name bleibt („(gelöscht)“)
            'assignee_deleted' => !empty($assignee['assignee_deleted']),
            // v3.7.0 — woher: own (Termin), contract, meter; null = niemand
            'assignee_source' => in_array($assignee['assignee_source'] ?? null, ResponsibilityService::SOURCES, true)
                ? $assignee['assignee_source'] : null,
        ];
    }

    /** Erledigt-Vermerk aus dem Verlauf (von Hand oder automatisch), sonst null. */
    private function doneOf(string $occurrence): ?array
    {
        $e = $this->activity?->doneEntry($occurrence);
        return $e === null ? null : self::doneFromEntry($e);
    }

    /** @param array<string,mixed> $e */
    private static function doneFromEntry(array $e): array
    {
        return array_filter([
            'auto'        => ($e['action'] ?? '') === 'auto_done',
            'on'          => $e['done_on'] ?? null,
            'by'          => $e['by'] ?? null,
            'activity_id' => $e['id'] ?? null,
            'note'        => ($e['note'] ?? '') !== '' ? $e['note'] : null,
            'reason'      => $e['reason'] ?? null,
        ], fn($v) => $v !== null);
    }

    /**
     * Lückenloser Folgevertrag: erledigt aus den Daten. Gibt es dazu einen
     * Eintrag im Verlauf (wann, von wem), kommt er dazu.
     *
     * @param array{contract_id:string, provider:string, start:string, gap_days:int} $successor
     */
    private function successorDone(array $successor, string $occurrence): array
    {
        $reason = ['key' => 'activity.reason.successor',
                   'params' => ['provider' => (string)$successor['provider'], 'date' => (string)$successor['start']]];
        $log = $this->activity?->doneEntry($occurrence);
        return ['auto' => true, 'reason' => $reason, 'successor_id' => (string)$successor['contract_id']]
            + ($log !== null ? array_intersect_key(self::doneFromEntry($log), array_flip(['on', 'by', 'activity_id'])) : []);
    }

    /** Ereignis nach dem Abhaken (ohne die Agenda neu zu rechnen). */
    private static function markedDone(array $event, ?array $entry): array
    {
        $event['due_now'] = false;
        $event['severity'] = 'upcoming';
        $event['can_mark_done'] = false;
        $event['done'] = $entry !== null ? self::doneFromEntry($entry) : ['auto' => false];
        return $event;
    }

    /** @return list<string> */
    private function activeUtilities(): array
    {
        return $this->settings->activeUtilities();   // v3.14.0 (O1) — eine Regel (SettingsService)
    }
}
