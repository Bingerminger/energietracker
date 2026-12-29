<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;

/**
 * v3.1.0 (Paket H, API-33) — Kennzahlen für Home Assistant und Skripte in einer
 * flachen, stabilen Antwort: `GET /api/summary`.
 *
 * Wer bisher Saldo, Prognose oder „Tage seit Ablesung" in Home Assistant sehen
 * wollte, musste je Zähler `consumption` (rund 86 KB), `contract-status` und
 * `forecast` abrufen und auswerten. Stabilitätsklasse A: Jeder Schlüssel ist
 * immer da (Wert oder null), neue kommen nur dazu, `summary_version` steigt nur
 * bei einem Bruch. SummaryServiceTest hält den Schlüsselsatz fest.
 *
 * Werte: Verbrauch in `consumption_unit`, Beträge in der Währung der
 * Einstellung (`currency`). Saldo wie contract-status: positiv = Nachzahlung
 * (bei der Einspeisung: Auszahlung), negativ = Guthaben.
 */
final class SummaryService
{
    public const VERSION = 1;

    public function __construct(
        private SettingsService $settings,
        private MeterService $meters,
        private ReadingService $readings,
        private ConsumptionService $consumption,
        private ForecastService $forecasts,
        private DeliveryService $deliveries,
        private PvSummaryService $pv,
        private StromSaldoService $stromSaldo,
        private AgendaService $agenda,
        private InstanceService $instance,
        private ?I18nService $i18n = null,   // v3.9.0 (F1033) — `utility_label` in der Sprache der Anfrage
        private ?EnergyPriceService $prices = null,   // v3.15.0 (F1048) — Preise für das Energie-Dashboard
    ) {}

    /** v3.15.0 (F1048) — ohne übergebenen Dienst aus denselben Quellen wie die Monatszeilen. */
    private function prices(): EnergyPriceService
    {
        return $this->prices ??= new EnergyPriceService($this->consumption, $this->consumption->contractService(),
            new ConversionFactorService($this->settings), (string)$this->settings->get('timezone', 'Europe/Berlin'));
    }

    /**
     * @param string|null $utility nur diese Verbrauchsart
     * @param string|null $meterRef nur dieser Zähler (ID oder Alias/external_id)
     * @return array<string,mixed>
     */
    public function build(?string $utility = null, ?string $meterRef = null, ?string $today = null): array
    {
        // v3.12.0 — mit Stichtag rechnen Verbrauch, Prognose und Tank an ihm (bis v3.11 am echten Datum)
        return $this->consumption->atDate($today, fn() => $this->buildOn($utility, $meterRef, $today ?? date('Y-m-d')));
    }

    /** @return array<string,mixed> */
    private function buildOn(?string $utility, ?string $meterRef, string $today): array
    {
        $alertDays = max(1, (int)$this->settings->get('alert_days_since_reading', 45));
        $overview = [];
        foreach ($this->readings->overview($this->activeUtilities()) as $row) {
            $overview[$row['utility'] . '.' . $row['meter_id']] = $row;
        }

        $meters = [];
        $warnings = 0;
        foreach ($this->activeUtilities() as $u) {
            if ($utility !== null && $u !== $utility) continue;
            $def = Utilities::get($u);
            foreach ($this->meters->list($u) as $m) {
                if (!MeterService::inService($m)) continue;
                $mid = (string)$m['id'];
                $alias = (string)($m['external_id'] ?? '');
                if ($meterRef !== null && $meterRef !== $mid && ($alias === '' || $meterRef !== $alias)) continue;
                $row = $overview["$u.$mid"] ?? null;
                $warnings += (int)($row['suspect_count'] ?? 0);
                $meters[] = $this->meter($u, $def, $m, $row, $alertDays, $today);
            }
        }

        $events = $this->agenda->events(365, $today);
        $due = array_values(array_filter($events, fn($e) => $e['due_now']));
        $next = null;
        foreach ($events as $e) {
            // v3.4.0 (F1024) — Erledigtes ist nicht „als Nächstes" (due zählt ohnehin nur due_now)
            if (!empty($e['done'])) continue;
            // v3.5.0 (F1029) — die Frist einer erwarteten Abrechnung zählt wie die übrigen Fristen
            if ($e['date'] >= $today && in_array($e['kind'], ['cancel_by', 'term_end', 'reminder', 'price_increase', 'price_guarantee_end', 'bill_expected'], true)) {
                $next = ['kind' => $e['kind'], 'date' => $e['date'], 'title' => $e['title']];
                break;
            }
        }

        return [
            'summary_version' => self::VERSION,
            'instance_id'     => $this->instance->id(),
            'generated_at'    => date('c'),
            'app_version'     => trim((string)@file_get_contents(dirname(__DIR__, 2) . '/VERSION')),
            'currency'        => (string)$this->settings->get('currency', 'EUR'),
            'meters'          => $meters,
            'pv'              => $this->pvBlock((int)substr($today, 0, 4)),
            'agenda'          => [
                'due'     => count($due),
                'overdue' => count(array_filter($due, fn($e) => in_array($e['severity'], ['overdue', 'urgent'], true))),
                'next'    => $next,
            ],
            'warnings'        => $warnings,
        ];
    }

    /** @return array<string,mixed> */
    private function meter(string $u, array $def, array $m, ?array $row, int $alertDays, string $today): array
    {
        $isKwh = ($def['consumption_unit'] ?? 'kWh') === 'kWh';
        $vf = $isKwh ? 'kwh' : 'm3';
        $last = $row['last_reading'] ?? null;
        // Zähler mit Verbrauch je Zeitraum (H3): Stand = Ende des letzten Zeitraums, kein Zählerstand
        $isPeriod = (($row['capture'] ?? $m['capture'] ?? 'counter')) === 'period';
        $lastDate = $isPeriod ? ($row['last_period']['to'] ?? null) : ($last['date'] ?? null);
        $since = $lastDate !== null ? (int)round((strtotime($today) - strtotime((string)$lastDate)) / 86400) : null;
        $change = !$isPeriod && Utilities::isCumulative($u) ? $this->readings->lastChange($u, (string)$m['id'], $today) : null;   // v3.14.0 (#69)

        $monthly = [];
        try { $monthly = $this->consumption->forMeter($u, $m); } catch (\Throwable) { /* ohne Verbrauch */ }
        $ym = substr($today, 0, 7);
        $year = (int)substr($today, 0, 4);
        $mtd = null; $ytd = 0.0; $ytdEst = false; $hasYear = false;
        foreach ($monthly as $r) {
            if ((int)($r['year'] ?? 0) !== $year) continue;
            $hasYear = true;
            $ytd += (float)($r[$vf] ?? 0);
            $est = (int)($r['estimated_days'] ?? 0) > 0;
            $ytdEst = $ytdEst || $est;
            if (($r['ym'] ?? '') === $ym) $mtd = ['value' => round((float)($r[$vf] ?? 0), 3), 'estimated' => $est];
        }
        // v3.13.0 — die Jahressumme aus den ungerundeten Tagesabschnitten (ConsumptionService::amountBetween, wie das
        // Messentgelt nach dem Jahresverbrauch), erst am Ende gerundet. Bis dahin summierte sie die je Monat auf 0,1
        // gerundeten Zeilen und wich um bis zu 0,1 je Monat von der Messung ab. Nur, wenn die Abschnitte die
        // Zeilen bis auf deren Rundung tragen (sonst bleibt die Summe der Zeilen).
        // v3.15.1 (#150) — oder der Vertrag dieses Jahr nach Gradtagzahlen teilt: Dann ist sie die Menge des Abrechnungsjahrs und der
        // CO₂-Aufteilung. Bis v3.15.0 verwarf die Schranke sie gerade dann, und die Monatswerte zählten.
        if ($hasYear && !$isPeriod) {
            try {
                $exact = (float)$this->consumption->amountBetween($u, $m, sprintf('%04d-01-01', $year), sprintf('%04d-01-01', $year + 1))['kwh'];
                $inYear = array_filter($monthly, fn($r) => (int)($r['year'] ?? 0) === $year);
                if (abs($exact - $ytd) <= 0.05 * count($inYear) + 1e-6 || BillingSplit::appliedIn($inYear)) $ytd = $exact;
            } catch (\Throwable) { /* Summe der Zeilen */ }
        }

        return [
            'key'                => "$u.{$m['id']}",
            'utility'            => $u,
            'meter_id'           => (string)$m['id'],
            'external_id'        => ($m['external_id'] ?? '') !== '' ? (string)$m['external_id'] : null,
            'name'               => (string)($m['name'] ?? $m['id']),
            'unit'               => (string)($def['unit'] ?? ''),
            'consumption_unit'   => (string)($def['consumption_unit'] ?? ''),
            'role'               => Utilities::roleOf($u, $m),
            'is_sub_meter'       => !empty($m['parent_meter_id']),
            'last_reading_date'  => $lastDate,
            'last_counter'       => !$isPeriod && $last !== null ? (float)$last['counter'] : null,
            'days_since_reading' => $since,
            'reading_due'        => Utilities::isCumulative($u) ? ($since === null || $since > $alertDays) : false,
            'month_to_date'      => $mtd ?? ($hasYear ? ['value' => 0.0, 'estimated' => false] : null),
            'year_to_date'       => $hasYear ? ['value' => round($ytd, 3), 'estimated' => $ytdEst] : null,
            'contract'           => Utilities::hasContracts($u) ? $this->contract($u, $m, $today) : null,
            'forecast_12m'       => $this->forecast($u, $m, $vf),
            'tank'               => Utilities::isDelivery($u) ? $this->tank($u, $m) : null,
            'capture'            => $isPeriod ? 'period' : 'counter',   // H3: Verbrauch je Zeitraum
            // v3.9.0 (F1033) — Name der Verbrauchsart (HACS-Integration: „Strom Hauptzähler“ statt dreimal „Hauptzähler“)
            'utility_label'      => $this->i18n?->utilityLabel($u) ?? (string)($def['label'] ?? $u),
            // v3.9.0 (Gruppenverträge) — additiv: rechnet der Zähler über einen Gruppenvertrag, Gruppe und Vertrag
            'group_contract'     => $gc = (Utilities::hasContracts($u) ? $this->groupContract($u, $m, $today) : null),
            // v3.13.0 (Paket vertrag, #40) — additiv: die Prognose der Gruppe mit Grundpreis und Abschlag
            // (`forecast_12m` des Zählwerks bleibt ohne beides)
            'group_forecast_12m' => $gc !== null ? $this->groupForecast($u, (string)$gc['group_id'], $vf, $today) : null,
            // v3.14.0 (#69) — additiv: Tag der letzten Änderung des Stands und die Tage seitdem (ReadingService::lastChange,
            // Stand am Stichtag), wie der Hinweis „Stand aus Home Assistant steht“ sie zählt; null ohne Zählerstände
            'last_change_date'   => $change['changed_on'] ?? null,
            'days_since_change'  => isset($change['changed_on']) ? (int)round((strtotime($today) - strtotime($change['changed_on'])) / 86400) : null,
            // v3.15.0 (F1048, #84) — additiv: Preise für das Energie-Dashboard von Home Assistant (Arbeitspreis in der Währung je
            // `consumption_unit`, Gas auch je m³, Grundpreis je Tag) und der nächste Wechsel (`next`, Mitternacht mit Offset);
            // null bei Arten ohne Verträge und bei Tanks (EnergyPriceService)
            'price'              => $this->prices()->forMeter($u, $m, $today),
        ];
    }

    /** @var array<string,array<string,mixed>|null> v3.13.0 — Prognose je Art und Gruppe (eine Anfrage) */
    private array $groupForecastMemo = [];

    /**
     * v3.13.0 (Paket vertrag, #40) — Prognose der zwölf Monate einer Gruppe mit laufendem Gruppenvertrag
     * (HT/NT), in derselben Form wie `forecast_12m` und mit `group_id`. Sie steht an jedem Mitglied; wer über
     * Zähler summiert, zählt sie je `group_id` einmal (wie `group_contract`) und statt der Zählwerke.
     *
     * @return array{group_id:string,value:?float,cost:?float,low:?float,high:?float}|null
     */
    private function groupForecast(string $u, string $gid, string $vf, string $today): ?array
    {
        $key = "$u|$gid|$today";
        if (!array_key_exists($key, $this->groupForecastMemo)) {
            $target = $this->meters->groupTarget($u, $gid);
            $f = $target !== null ? $this->forecast($u, $target, $vf) : null;
            $this->groupForecastMemo[$key] = $f !== null ? ['group_id' => $gid] + $f : null;
        }
        return $this->groupForecastMemo[$key];
    }

    /** @var array<string,array<string,mixed>|null> Gruppenvertrag je Art, Gruppe und Tag (eine Anfrage) */
    private array $groupMemo = [];

    /**
     * v3.9.0 (Gruppenverträge) — Mitglied einer Gruppe mit laufendem
     * Gruppenvertrag: die Gruppe und ihr Vertrag in derselben Form wie
     * `contract` (dieselbe Bedingung wie `group_contract` in contract-status).
     * Saldo und Abschläge gehören der Gruppe: Wer über Zähler summiert, zählt
     * sie je `group_id` einmal. Bis dahin stand an den Mitgliedern `contract:
     * null`, und „Bekomme ich Geld zurück?“ ließ den Gruppenvertrag aus.
     *
     * @return array{group_id:string,name:string,contract:array<string,mixed>}|null
     */
    private function groupContract(string $u, array $m, ?string $today): ?array
    {
        $gid = (string)($m['meter_group_id'] ?? '');
        if ($gid === '' || !empty($m['is_group'])) return null;
        $key = "$u|$gid|" . ($today ?? '');
        if (!array_key_exists($key, $this->groupMemo)) {
            $target = $this->consumption->contractScope($u, $m)[1] !== null ? $this->meters->groupTarget($u, $gid) : null;
            $c = $target !== null ? $this->contract($u, $target, $today) : null;
            // v3.15.0 (F1048) — additiv: der Grundpreis je Tag der Gruppe (einmal, am Gerät der Gruppe) und sein nächster Wechsel
            $this->groupMemo[$key] = $c === null ? null : ['group_id' => $gid, 'name' => (string)$target['name'], 'contract' => $c,
                'price' => $this->prices()->forGroup($u, $target, $today ?? date('Y-m-d'))];
        }
        return $this->groupMemo[$key];
    }

    /** @return array<string,mixed>|null laufender Vertrag (ohne Schattenverträge) */
    private function contract(string $u, array $m, ?string $today = null): ?array
    {
        try {
            $status = $this->consumption->contractStatus($u, $m, $today);   // v3.9.0 (V1) — derselbe Tag wie die Übersicht
        } catch (\Throwable) {
            return null;
        }
        foreach ($status['contracts'] ?? [] as $c) {
            if (empty($c['is_current'])) continue;
            // v3.4.0 (F1024) — nur ein datierter Stichtag (sonst wanderte der Sensor
            // jeden Tag auf „heute"), und keiner mehr, wenn ein Folgevertrag lückenlos anschließt
            $dated = ($c['remind_basis'] ?? null) === 'cancel_by' && (int)($c['successor']['gap_days'] ?? 1) !== 0;
            return [
                'contract_id'               => (string)($c['contract_id'] ?? ''),
                'provider'                  => (string)($c['provider'] ?? ''),
                'tariff_name'               => (string)($c['tariff_name'] ?? ''),
                'working_price_ct'          => $c['current_working_price_ct'] ?? null,
                'base_price_month'          => $c['current_base_price_eur'] ?? null,
                'advance_month'             => $c['current_advance_amount'] ?? null,
                'suggested_advance'         => $c['suggested_advance'] ?? null,
                // v3.9.0 (L12, additiv) — kurz vor der Abrechnung kein Nachholbetrag, dafür der laufende Bedarf
                'advance_ongoing'           => $c['advance_ongoing'] ?? null,
                'suggestion_withheld'       => $c['suggestion_withheld'] ?? null,
                // v3.7.0 (wirklichkeit-2) — Spanne statt Vorschlag, wenn die Schätzung unsicher ist
                'projection_uncertain'      => $c['projection_uncertain'] ?? null,
                // v3.13.0 — noch zu wenig Ablesungen (`projection_missing`): kein Saldo, wie die Karte. Der Stand wäre Grundpreis
                // minus Abschläge gegen einen Verbrauch von null seit dem Anfangsstand, ein Guthaben, das es nicht gibt. Die
                // Integration macht aus null „unbekannt“.
                'balance'                   => is_string($c['projection_missing'] ?? null) ? null : ($c['current_balance'] ?? null),
                'projected_end_balance'     => $c['projected_end_balance'] ?? null,
                // v3.10.0 (additiv) — Breite der sicheren Schätzung (eine Quelle mit der Saldo-Karte),
                // Saldo bis zur letzten Ablesung (#49) und die Summe einer Abrechnung über mehrere Verträge
                'projection_band'           => $c['projection_band'] ?? null,
                'balance_measured'          => $c['balance_measured'] ?? null,
                'settle_balance'            => $c['settle_balance'] ?? null,
                'settle_range'              => $c['settle_range'] ?? null,
                // v3.10.0 (Nachtrag, additiv) — für Home Assistant immer gefüllt: die Summe einer Abrechnung
                // über mehrere Verträge (wie die Saldo-Karte), sonst derselbe Wert wie `projected_end_balance`
                'projected_end_balance_total' => $c['settle_balance'] ?? $c['projected_end_balance'] ?? null,
                // v3.10.0 (Skeptiker N9, additiv) — ist die Schätzung unsicher, zeigt die Karte nur die Spanne:
                // [von, bis] des erwarteten Saldos (Summe der Abrechnung), sonst null
                'projected_end_range_total'   => ($c['settle_balance'] ?? null) !== null
                    ? ($c['settle_uncertain']['projected_range'] ?? null) : ($c['projection_uncertain']['projected_range'] ?? null),
                // v3.10.0 (Skeptiker M3, additiv) — `balance` bleibt der Stand heute (mit Schätzung); daneben der
                // gemessene Saldo zur letzten Ablesung wie „Saldo am …“ der Karte (Summe der Abrechnung)
                'measured_balance'            => ($c['settle_measured'] ?? $c['balance_measured'] ?? null)['balance'] ?? null,
                'measured_until'              => ($c['settle_measured'] ?? $c['balance_measured'] ?? null)['until'] ?? null,
                // v3.15.0 (E79, #122) — ohne Abschlag (`advance_missing`) kein Urteil wie an der Karte und in der KI: Die Zahlen
                // sind Kosten, weder Guthaben noch Nachzahlung. Bis dahin stand hier `surcharge` in Höhe der Kosten.
                'verdict'                   => !empty($c['advance_missing']) ? null : ($c['verdict'] ?? null),
                'balance_as_of'             => $c['balance_as_of'] ?? null,
                // Bei offenen Verträgen der Stichtag (erster Tag der nächsten Periode) —
                // so bleibt es für Home Assistant; v3.7.0 (#33) daneben der letzte Tag
                'period_end'                => $c['effective_end'] ?? null,
                'period_last_day'           => ConsumptionService::periodLastDay($c),
                'cancel_by'                 => $dated ? ($c['cancel_by'] ?? null) : null,
                'days_to_cancel'            => $dated ? ($c['days_to_cancel'] ?? null) : null,
                'price_increase_from'       => $c['price_increase']['from'] ?? null,
                // v3.13.0 (Paket vertrag, additiv) — Einspeisung: im Abrechnungsjahr erhaltene Auszahlungen und was
                // offen ist (bis heute, zur Abrechnung); `balance` bleibt der Anspruch ohne Auszahlungen. Sonst null.
                'payouts_received'          => $c['payouts']['received'] ?? null,
                'payouts_open'              => $c['payouts']['open'] ?? null,
                'payouts_open_at_settle'    => $c['payouts']['open_at_settle'] ?? null,
            ] + (!empty($c['price_missing']) ? [
                // v3.13.0 (additiv, nur wenn wahr) — der Vertrag hat keinen Arbeitspreis: `balance` und die Salden sind nur
                // Grundpreis und Abschläge, keine Verbrauchskosten. Die Übersicht sagt dann „Preis fehlt“ statt „zurück“.
                'price_missing'             => true,
            ] : []) + (empty($c['price_missing']) && (int)($c['settle_price_missing_days'] ?? $c['price_missing_days'] ?? 0) > 0 ? [
                // v3.14.0 (Paket D4b, W2-31, additiv, nur wenn größer 0) — Tage ohne Arbeitspreis in Teilmonaten dieses Saldos (bei
                // einer Abrechnung über mehrere Verträge aller ihrer Teile, wie `projected_end_balance_total`): Die Salden zählen
                // diese Tage ohne Verbrauchskosten, sind also zu günstig
                'price_missing_days'        => (int)($c['settle_price_missing_days'] ?? $c['price_missing_days']),
            ] : []) + (is_string($c['projection_missing'] ?? null) ? [
                // v3.13.0 (additiv, nur wenn gesetzt) — zu wenig Ablesungen für eine Erwartung (`too_few_readings`):
                // `projected_end_balance`, `verdict` und `suggested_advance` sind dann null
                'projection_missing'        => (string)$c['projection_missing'],
            ] : []) + (!empty($c['advance_missing']) ? [
                // v3.15.0 (E79, #122, additiv, nur wenn wahr) — für den laufenden Zeitraum ist kein Abschlag eingetragen: Die
                // Salden sind die Kosten, kein Guthaben und keine Nachzahlung. Die Übersicht sagt „Kein Abschlag eingetragen“.
                'advance_missing'           => true,
            ] : []) + (!empty($c['feed_in_outlook_missing']) ? [
                // v3.15.1 (#136, additiv, nur wenn wahr) — Einspeisung mit Abschlagsplan ohne Wettermodell, im Abrechnungsjahr noch
                // weniger Tage gemessen als offen: `projected_end_balance`, `verdict` und `payouts_open_at_settle` sind null
                // (Home Assistant: unbekannt), `balance` bleibt der Stand
                'feed_in_outlook_missing'   => true,
            ] : []) + (isset($c['payouts']['paid_to_date']) ? [
                // v3.15.0 (#128, additiv, nur mit Abschlagsplan der Einspeisung) — „Bereits ausgezahlt“ wie die Saldo-Karte: die
                // Abschläge für die Monate bis heute und die Auszahlungen außerhalb des Plans (`payouts_received` zählt nur diese)
                'payouts_paid_to_date'      => $c['payouts']['paid_to_date'],
            ] : []) + (!empty($c['price_months']) ? [
                // v3.15.0 (b4c, #88, E86, additiv, nur wenn gesetzt) — Preise je Monat: die Monate dieses Saldos ohne eigenen
                // Monatspreis wie am Vertragsstatus ({carried: bis heute, assumed: bis zur Abrechnung})
                'price_months'              => $c['price_months'],
            ] : []);
        }
        return null;
    }

    /** @return array{value:?float,cost:?float,low:?float,high:?float}|null */
    private function forecast(string $u, array $m, string $vf): ?array
    {
        if (Utilities::isDelivery($u)) return null;
        try {
            $f = $this->forecasts->forMeter($u, $m);
        } catch (\Throwable) {
            return null;
        }
        if (empty($f['valid']) || empty($f['forecast'])) return null;
        $months = array_slice($f['forecast'], 0, 12);
        $value = array_sum(array_map(fn($r) => (float)($r[$vf] ?? 0), $months));
        $cost = array_sum(array_map(fn($r) => (float)($r['cost_estimated'] ?? 0), $months));
        return [
            'value' => round($value, 1),
            'cost'  => Utilities::isGenerationOnly($u) ? null : round($cost, 2),
            'low'   => $f['annual']['low'] ?? null,
            'high'  => $f['annual']['high'] ?? null,
        // v3.13.0 (additiv, nur wenn wahr) — in einem der zwölf Monate rechnet ein Vertrag ohne Arbeitspreis: `cost` sind
        // dann keine Verbrauchskosten
        ] + (!Utilities::isGenerationOnly($u) && $this->consumption->priceMissingIn($u, $m, $months) !== [] ? ['price_missing' => true] : [])
        // v3.14.0 (Paket D4b, W2-31, additiv, nur wenn größer 0) — Teilmonate ohne Arbeitspreis in den zwölf Monaten: ihre Tage
          + (!Utilities::isGenerationOnly($u) && ($pmd = (int)array_sum($this->consumption->priceMissingDaysIn($u, $m, $months))) > 0 ? ['price_missing_days' => $pmd] : [])
        // v3.15.0 (b4c, #88, E86, additiv, nur wenn größer 0) — Preise je Monat: Monate der zwölf mit angenommenem Monatspreis
          + (($pa = count(array_filter($months, fn($r) => isset($r['price_assumed'])))) > 0 ? ['price_assumed' => $pa] : []);
    }

    /** @return array<string,mixed>|null */
    private function tank(string $u, array $m): ?array
    {
        try {
            $h = $this->deliveries->stockLatest($u, (string)$m['id'], $this->consumption);   // v3.13.0 — nur der Stand
        } catch (\Throwable) {
            return null;
        }
        $days = $h['days'] ?? [];
        $cap = (float)($h['capacity'] ?? 0);
        if (empty($days)) return null;
        $last = end($days);
        $stock = (float)($last['stock'] ?? 0);
        return [
            'stock'          => round($stock, 1),
            'capacity'       => $cap > 0 ? $cap : null,
            'unit'           => (string)($h['capacity_unit'] ?? ''),
            'percent'        => $cap > 0 ? round($stock / $cap * 100, 1) : null,
            'estimated_from' => $h['estimated_from'] ?? null,
        ];
    }

    /** @return array{autarky_pct_ytd:?float,self_consumption_pct_ytd:?float,strom_saldo_ytd:?float} */
    private function pvBlock(int $year): array
    {
        $out = ['autarky_pct_ytd' => null, 'self_consumption_pct_ytd' => null, 'strom_saldo_ytd' => null];
        try {
            foreach ($this->pv->compute()['yearly'] ?? [] as $y) {
                if ((int)($y['year'] ?? 0) !== $year) continue;
                $out['autarky_pct_ytd'] = isset($y['autarkiequote']) ? round((float)$y['autarkiequote'] * 100, 1) : null;
                $out['self_consumption_pct_ytd'] = isset($y['eigenverbrauchsquote']) ? round((float)$y['eigenverbrauchsquote'] * 100, 1) : null;
            }
            foreach ($this->stromSaldo->compute()['yearly'] ?? [] as $y) {
                if ((int)($y['year'] ?? 0) === $year) $out['strom_saldo_ytd'] = round((float)($y['saldo_netto'] ?? 0), 2);
            }
        } catch (\Throwable) {
            // PV/Saldo fehlen → null
        }
        return $out;
    }

    /** @return list<string> */
    private function activeUtilities(): array
    {
        return $this->settings->activeUtilities();   // v3.14.0 (O1) — eine Regel (SettingsService)
    }
}
