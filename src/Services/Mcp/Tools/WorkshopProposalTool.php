<?php
declare(strict_types=1);

namespace Energietracker\Services\Mcp\Tools;

use Energietracker\Services\HomeSolar;
use Energietracker\Services\I18nService;
use Energietracker\Services\Mcp\McpContext;
use Energietracker\Services\Mcp\Num;
use Energietracker\Services\Mcp\PendingChanges;
use Energietracker\Services\Mcp\Sanitize;
use Energietracker\Services\Mcp\Tool;
use Energietracker\Services\Mcp\ToolGroup;
use Energietracker\Services\ScenarioMoney;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\SettingsService;
use Energietracker\Services\WorkshopLimits;
use Energietracker\Services\WorkshopReportModel;
use Energietracker\Support\LocalizedException;

/**
 * v3.15.0 (W5, E61) — `propose_workshop_scenario`: Die KI schlägt der Werkstatt in drei Stufen eine Auswahl vor (Stufe 2: Hebel,
 * Stufe 3: Technik und Rahmen) und sagt in einem Satz, warum. Der Server prüft die Auswahl, rechnet sie einmal
 * (ScenarioStages::compute mit dem Körper, den die Seite nach „Übernehmen“ sendet, self::body) und legt einen Vorschlag an
 * (PendingChanges, Art `workshop`). Sonst ändert sich nichts.
 *
 * Bestätigt wird immer in der App (Lead F7): in der Werkstatt, Karte „Vorschlag der KI“. „Übernehmen“ setzt dort nur die
 * Eingaben der Seite, gespeichert wird nichts außer dem Eintrag im Verlauf (ProposalApplier). `apply_proposal` übernimmt einen
 * solchen Vorschlag nie selbst, auch nicht mit ausgeschaltetem „Übernahme nur in der App bestätigen“.
 *
 * Grenzen (Lead F5): dieselben wie die Regler der Seite (WorkshopLimits, `public/js/lib/werkstatt-limits.js`), Werte nur auf
 * dem Raster des Reglers, damit jede Zahl nach „Übernehmen“ auf der Seite stehen kann. Kosten, Preise, Zins, Arbeitszahl,
 * Wetter und Mieter schlägt die KI nicht vor; eine Förderung weist der Server mit eigenem Code ab (errors.mcp.workshop.subsidy).
 *
 * Die Auswahl (`selection`) steht in der Form der Seite: Hebel mit ihren Schlüsseln und positiven Werten wie die Regler,
 * die Wahl wie `proposals[].choice` aus `get_workshop_stages`. Die Seite setzt sie mit lib/werkstatt.js `withProposal`;
 * dieselbe Probe hält body() und stagesBody() zusammen (tests/fixtures/workshop-proposal).
 */
final class WorkshopProposalTool extends ToolGroup
{
    use ReadSupport;

    /** Art des Vorschlags in PendingChanges */
    public const KIND = PendingChanges::KIND_WORKSHOP;
    /** Hebel der Seite (WorkshopLimits `levers`) → Feld unter `saving` im Körper; „Räume kühler“ geht nach unten */
    public const LEVER_FIELDS = ['room' => 'room_delta', 'hot_water' => 'hot_water_pct', 'standby' => 'standby_watt', 'dryer' => 'dryer_loads_week', 'water' => 'water_pct'];
    /** Verträge, die der Hebel „günstigerer Vertrag“ tauscht, in der Reihenfolge der Seite (lib/werkstatt.js TARIFF_CARRIERS) */
    public const TARIFF_CARRIERS = ['gas', 'strom', 'fernwaerme'];
    /** Heizungen, zu denen neue Heizflächen passen (die Seite sperrt die Kachel bei „bleibt“ und Fernwärme) */
    private const SURFACE_HEATINGS = ['heat_pump', 'hybrid', 'pellets'];

    public function tools(): array
    {
        $lim = WorkshopLimits::all();   // einmal gelesen je Liste der Werkzeuge
        $range = fn(string $k, ?float $max = null): array => ['type' => 'number', 'minimum' => WorkshopLimits::of($k, $lim)['min'], 'maximum' => $max ?? WorkshopLimits::of($k, $lim)['max']];
        $room = WorkshopLimits::of('room', $lim);
        $saving = ['room_delta' => ['type' => 'number', 'minimum' => -$room['max'], 'maximum' => 0 - $room['min']]];
        foreach (self::LEVER_FIELDS as $k => $f) if ($k !== 'room') $saving[$f] = $range($k);
        // v3.15.0 (Merge W4+W5, Lead) — „§ 14a anmelden“ (W4) ist der zweite Schalter-Hebel der Seite; ohne Angabe an wie die Seite
        $saving += ['contract' => self::bool(), 'p14a' => self::bool(), 'hybrid' => self::str(ScenarioStages::HYBRID_SETTINGS)];
        return [new Tool('propose_workshop_scenario', Tool::WRITE, self::obj([
            'reason'     => ['type' => 'string', 'minLength' => 1, 'maxLength' => Sanitize::QUOTE_MAX],
            'saving'     => self::obj($saving),
            'choice'     => self::obj(['heating' => self::str(ScenarioStages::HEATINGS), 'hybrid_mode' => self::str(ScenarioStages::HYBRID_MODES),
                'surface_new' => self::str(['large', 'floor']), 'roof' => self::bool(), 'plug' => self::bool(),
                'pv_kwp' => $range('pv_kwp'), 'battery_kwh' => $range('battery_kwh')]),
            'budget_eur' => $range('budget_eur'),
            'money'      => self::obj(['mode' => self::str(ScenarioMoney::MODES), 'own_eur' => $range('own_eur', (float)WorkshopLimits::of('budget_eur', $lim)['max']),
                'loan_years' => $range('loan_years')]),
            // nur damit eine Förderung mit eigenem Satz abgewiesen wird (Lead F5), statt als unbekanntes Feld
            'costs'      => self::obj(['subsidy_eur' => ['type' => 'number']]),
        ], ['reason']), fn(array $a, McpContext $c): array => $this->propose($a, $c), self::outputSchema(),
            // schreibt nur den Vorschlag, nichts am Haushalt (wie propose_reading)
            ['readOnlyHint' => true, 'idempotentHint' => false])];
    }

    // ── Auswahl ──────────────────────────────────────────────────────────

    /**
     * Die Auswahl in der Form der Seite, geprüft gegen die Regler. Nicht genannte Hebel sind 0, der Vertrag und der Hybrid
     * aus; die Wahl ohne Angabe „Heizung bleibt“; Budget und Geld nur, wenn genannt (sonst bleibt die Seite, wie sie ist).
     *
     * @param array<string,mixed> $a Eingabe des Werkzeugs (Schema schon geprüft)
     * @return array{saving: array<string,mixed>, choice: array<string,mixed>, budget_eur: ?float, money: array{mode: ?string, own_eur: ?float, loan_years: ?int}}
     */
    public static function selection(array $a): array
    {
        if (isset($a['costs']['subsidy_eur'])) throw new LocalizedException('errors.mcp.workshop.subsidy', [], 'propose_workshop_scenario: subsidy');
        $s = (array)($a['saving'] ?? []);
        $saving = [];
        foreach (self::LEVER_FIELDS as $k => $f) {
            $v = isset($s[$f]) ? (float)$s[$f] : 0.0;
            // v3.15.0 — die Meldung nennt den Wert wie gesendet (−0,37), geprüft wird der Betrag auf dem Regler
            $saving[$k] = self::onStep("saving.$f", $k === 'room' ? abs($v) : $v, $k, $v) + 0.0;
        }
        $saving['contract'] = ($s['contract'] ?? false) === true;
        // v3.15.0 (Merge W4+W5, Lead) — ohne Angabe an, wie die Vorgabe der Seite (L-W4 F4); sonst änderte „Übernehmen“ ihn still
        $saving['p14a'] = ($s['p14a'] ?? true) === true;
        $saving['hybrid'] = ($s['hybrid'] ?? 'current') === 'cheapest';

        $c = (array)($a['choice'] ?? []);
        $heating = (string)($c['heating'] ?? 'stay');
        $surface = isset($c['surface_new']) ? (string)$c['surface_new'] : null;
        if ($surface !== null && !in_array($heating, self::SURFACE_HEATINGS, true)) {
            throw new LocalizedException('errors.mcp.workshop.combination', ['field' => 'choice.surface_new', 'with' => "choice.heating $heating"], 'propose_workshop_scenario: surface');
        }
        $pv = self::onStep('choice.pv_kwp', (float)($c['pv_kwp'] ?? 0), 'pv_kwp');
        $plug = ($c['plug'] ?? false) === true;
        if ($plug && $pv > 0) throw new LocalizedException('errors.mcp.workshop.combination', ['field' => 'choice.plug', 'with' => 'choice.pv_kwp > 0'], 'propose_workshop_scenario: plug');
        $choice = ['heating' => $heating, 'hybrid_mode' => $heating === 'hybrid' ? (string)($c['hybrid_mode'] ?? 'cheapest') : null,
            'surface_new' => $surface, 'roof' => ($c['roof'] ?? false) === true, 'plug' => $plug,
            'pv_kwp' => $pv + 0.0, 'battery_kwh' => self::onStep('choice.battery_kwh', (float)($c['battery_kwh'] ?? 0), 'battery_kwh') + 0.0];

        $budget = isset($a['budget_eur']) ? self::onStep('budget_eur', (float)$a['budget_eur'], 'budget_eur') + 0.0 : null;
        $m = (array)($a['money'] ?? []);
        $mode = isset($m['mode']) ? (string)$m['mode'] : null;
        $own = isset($m['own_eur']) ? self::onStep('money.own_eur', (float)$m['own_eur'], 'own_eur') + 0.0 : null;
        // der eigene Anteil gilt nur bei „beides“ und reicht höchstens bis zum Budget (Regler der Seite)
        if ($own !== null && $mode !== 'mix') throw new LocalizedException('errors.mcp.workshop.ownWithoutMix', [], 'propose_workshop_scenario: own without mix');
        if ($own !== null && $budget !== null && $own > max(1000.0, $budget)) {
            throw new LocalizedException('errors.mcp.workshop.ownOverBudget', ['own' => (string)$own, 'budget' => (string)$budget], 'propose_workshop_scenario: own over budget');
        }
        $years = isset($m['loan_years']) ? (int)self::onStep('money.loan_years', (float)$m['loan_years'], 'loan_years') : null;
        // ein Vorschlag, der an Hebeln und Technik nichts ändert, ist keiner (Budget und Geld allein ändern keinen Betrag)
        $levers = array_sum(array_intersect_key($saving, self::LEVER_FIELDS));
        if ($levers <= 0 && !$saving['contract'] && !$saving['hybrid'] && $heating === 'stay' && $surface === null && !$choice['roof'] && !$plug
            && $choice['pv_kwp'] <= 0 && $choice['battery_kwh'] <= 0) {
            throw new LocalizedException('errors.mcp.workshop.nothing', [], 'propose_workshop_scenario: nothing changes');
        }
        return ['saving' => $saving, 'choice' => $choice, 'budget_eur' => $budget, 'money' => ['mode' => $mode, 'own_eur' => $own, 'loan_years' => $years]];
    }

    /** Wert auf dem Raster des Reglers `$limit`, sonst Fehler mit Feld, dem gesendeten Wert (`$sent`, sonst `$v`) und Raster. */
    private static function onStep(string $field, float $v, string $limit, ?float $sent = null): float
    {
        $l = WorkshopLimits::of($limit);
        if (!WorkshopLimits::onStep($v, $l)) {
            throw new LocalizedException('errors.mcp.workshop.step', ['field' => $field, 'value' => (string)($sent ?? $v), 'step' => (string)$l['step']], "propose_workshop_scenario: $field off step");
        }
        return $v;
    }

    /**
     * Der Körper für ScenarioStages, genau wie die Seite ihn nach „Übernehmen“ am Anfangsstand sendet (lib/werkstatt.js
     * stagesBody mit withProposal): Winter normal, Grundlage „nach dem Sparen“, ohne eigene Werte, ohne Suche.
     *
     * @param array<string,mixed> $sel Auswahl (selection())
     * @param list<string> $carriers Verträge des Hebels (carriers())
     * @return array<string,mixed>
     */
    public static function body(array $sel, array $carriers): array
    {
        $s = $sel['saving'];
        $b = ['basis' => 'saved', 'weather' => ['kind' => 'normal'], 'saving' => []];
        foreach (self::LEVER_FIELDS as $k => $f) $b['saving'][$f] = $k === 'room' && $s[$k] > 0 ? -$s[$k] : $s[$k];
        $b['saving']['tariffs'] = $s['contract'] ? array_fill_keys($carriers, ['kind' => 'cheapest']) : [];
        if ($s['hybrid']) $b['saving']['hybrid'] = 'cheapest';
        if ($s['p14a'] ?? true) $b['saving']['p14a'] = true;   // wie lib/werkstatt.js stagesBody (`sv.p14a`)
        $c = $sel['choice'];
        $inv = ['heating' => $c['heating']];
        if ($c['heating'] === 'hybrid') $inv['hybrid_mode'] = $c['hybrid_mode'] ?? 'cheapest';
        if ($c['surface_new'] !== null) $inv['surface_new'] = $c['surface_new'];
        if ($c['roof']) $inv['roof'] = true;
        if ($c['pv_kwp'] > 0) $inv['pv_kwp'] = $c['pv_kwp'];
        if ($c['battery_kwh'] > 0) $inv['battery_kwh'] = $c['battery_kwh'];
        if ($c['plug']) $inv['plug_kwp'] = HomeSolar::PLUG_KWP;
        $b['invest'] = $inv;
        $b['costs'] = [];
        $m = $sel['money'];
        $b['money'] = ['mode' => $m['mode'] ?? 'own'];
        if (($m['mode'] ?? null) === 'mix' && $m['own_eur'] !== null) $b['money']['own_eur'] = $m['own_eur'];
        if ($m['loan_years'] !== null) $b['money']['loan_years'] = $m['loan_years'];
        return $b;
    }

    /**
     * Verträge, die der Hebel „günstigerer Vertrag“ tauscht: wie die Seite die eingeschalteten Verbrauchsarten
     * (SettingsService::activeUtilities, GET /api/settings) unter TARIFF_CARRIERS.
     *
     * @return list<string>
     */
    public static function carriersOf(SettingsService $settings): array
    {
        $active = $settings->activeUtilities();
        return array_values(array_filter(self::TARIFF_CARRIERS, fn(string $u) => in_array($u, $active, true)));
    }

    // ── Vorschlag ────────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function propose(array $a, McpContext $ctx): array
    {
        $sel = self::selection($a);
        $r = $this->services->get(ScenarioStages::class)->compute(self::body($sel, self::carriersOf($this->services->get(SettingsService::class))), $ctx->today);
        if (empty($r['valid'])) {
            throw new LocalizedException('errors.mcp.workshop.notComputable', ['reason' => (string)($r['reason_code'] ?? '')], 'propose_workshop_scenario: not computable');
        }
        $view = WorkshopReportModel::resultView($r);
        $figures = self::figures($view, $r);
        // v3.15.0 — „§ 14a anmelden“ ist ohne Angabe an (wie die Seite); steht im Haus ein Gerät für den Hebel, nennt die
        // Zusammenfassung ihn, damit kein Hebel mitrechnet, den die KI nicht genannt hat
        $summary = $this->summary($sel, $figures, $ctx, ($r['p14a']['lever_devices'] ?? []) !== []);
        $untrusted = Sanitize::untrusted(['reason' => (string)$a['reason']]);
        $p = $this->services->get(PendingChanges::class)->create($ctx, self::KIND,
            ['selection' => $sel, 'figures' => $figures, 'as_of' => $ctx->today], $summary, PendingChanges::TTL_APP_SECONDS, $untrusted);
        $cur = $this->currency();
        $eur = fn(?int $v, bool $derived = false): ?array => $v === null ? null : Num::money($v, $cur, 'estimated', ['decimals' => 0] + ($derived ? ['derived' => true] : []));
        return [
            'proposal_id' => $p['id'],
            'expires_at'  => $p['expires_at'],
            'summary'     => $summary,
            'as_of'       => $ctx->today,
            'currency'    => $cur,
            'figures'     => self::compact([
                'today_month'       => $eur($figures['today']),
                'month'             => $eur($figures['after']),
                'purchase'          => $figures['net'] > 0 ? $eur($figures['net']) : null,
                'rate_month'        => $figures['rate'] > 0 ? $eur($figures['rate']) : null,
                'paid_after_months' => $figures['paid_month'] !== null && $figures['net'] > 0 ? Num::of($figures['paid_month'], 'months', 'estimated', ['decimals' => 0, 'derived' => true]) : null,
                'never'             => $figures['paid']['state'] === 'never' ? true : null,
                'reason'            => $figures['reason'],
            ]),
            'missing'     => array_values(array_unique(array_map(fn($x) => (string)$x['key'], (array)$r['missing']))),
            'untrusted'   => $untrusted,
            'confirm_in'  => 'app',
            'message'     => $this->confirmation($p, $ctx),
        ];
    }

    /**
     * Was die Karte und die Liste zeigen: Beträge wie die Seite (WorkshopReportModel::resultView, ganze Euro), „bezahlt“
     * als Zustand der Seite (paidView). `after` ist der Monat nach allem (reine Kosten, Konzept 11.2), `rate` die Kreditrate.
     *
     * @param array<string,mixed> $view
     * @param array<string,mixed> $r
     * @return array{today: ?int, after: ?int, net: int, rate: int, paid: array<string,mixed>, paid_month: ?int, reason: ?string, co2_kg: ?float}
     */
    private static function figures(array $view, array $r): array
    {
        $int = fn(mixed $v): ?int => is_int($v) || is_float($v) ? (int)$v : null;
        return [
            'today' => $int($view['today'] ?? null), 'after' => $int($view['after'] ?? null),
            'net' => (int)($view['net'] ?? 0), 'rate' => (int)($view['rate'] ?? 0),
            'paid' => (array)($view['paid'] ?? ['state' => 'none']), 'paid_month' => $int($r['money']['paid_month'] ?? null),
            // Grund des Geldes, sonst der Stufe 3 (etwa eine neue PV ohne Vergütung: kein Betrag nach allem)
            'reason' => is_string($view['reason'] ?? null) ? $view['reason']
                : (is_string($r['stages']['invested']['reason_code'] ?? null) ? $r['stages']['invested']['reason_code'] : null),
            'co2_kg' => is_numeric($r['stages']['invested']['co2_kg'] ?? null) ? (float)$r['stages']['invested']['co2_kg'] : null,
        ];
    }

    /**
     * Der Satz, den die Person bestätigt: nur aus Katalog und Zahlen (nie der Satz der KI, der steht unter `untrusted`).
     * „Werkstatt: Räume kühler: 1 Grad kühler; Kessel und Wärmepumpe; PV 8 kWp. Im Monat 205 € statt heute 253 €. Anschaffung
     * 21.000 €, bezahlt nach 11 Jahren.“ Ohne Betrag sagt er warum, nie 0.
     *
     * @param array<string,mixed> $sel
     * @param array<string,mixed> $f
     */
    private function summary(array $sel, array $f, McpContext $ctx, bool $p14aLever = false): string
    {
        $i18n = $this->services->get(I18nService::class);
        $t = fn(string $k, array $p = []): string => $i18n->t($k, $p, $ctx->locale);
        $changes = [];
        foreach (self::LEVER_FIELDS as $k => $_) {
            $v = (float)$sel['saving'][$k];
            if ($v <= 0) continue;
            $changes[] = $t('mcp.summary.workshop.lever', ['title' => $t("werkstatt.lever.$k.title"),
                'value' => $i18n->tp("werkstatt.lever.$k.value", $v, ['count' => $i18n->number($v, fmod($v, 1.0) !== 0.0 ? 1 : 0)], $ctx->locale)]);
        }
        if ($sel['saving']['contract']) $changes[] = $t('mcp.summary.workshop.lever', ['title' => $t('werkstatt.lever.contract.title'), 'value' => $t('werkstatt.lever.contract.on')]);
        if ($sel['saving']['p14a'] && $p14aLever) $changes[] = $t('mcp.summary.workshop.lever', ['title' => $t('werkstatt.lever.p14a.title'), 'value' => $t('werkstatt.lever.p14a.on')]);
        if ($sel['saving']['hybrid']) $changes[] = $t('werkstatt.lever.hybrid.title');
        $c = $sel['choice'];
        if ($c['heating'] !== 'stay') $changes[] = $t($c['heating'] === 'hybrid' ? 'werkstatt.techValue.hybrid.' . ($c['hybrid_mode'] === 'max' ? 'max' : 'cheapest') : "werkstatt.techValue.{$c['heating']}");
        if ($c['surface_new'] !== null) $changes[] = $t("werkstatt.techValue.surface.{$c['surface_new']}");
        if ($c['roof']) $changes[] = $t('werkstatt.tech.roof');
        if ($c['pv_kwp'] > 0) $changes[] = $t('werkstatt.techValue.pv', ['kwp' => $i18n->number($c['pv_kwp'], 0)]);
        if ($c['battery_kwh'] > 0) $changes[] = $t('werkstatt.techValue.battery', ['kwh' => $i18n->number($c['battery_kwh'], 0)]);
        if ($c['plug']) $changes[] = $t('werkstatt.techValue.plug');
        if ($sel['budget_eur'] !== null) $changes[] = $t('mcp.summary.workshop.budget', ['amount' => $i18n->money($sel['budget_eur'], 0)]);
        $m = $sel['money'];
        if ($m['mode'] === 'own') $changes[] = $t('werkstatt.frame.own');
        if ($m['mode'] === 'loan') $changes[] = $m['loan_years'] !== null ? $t('werkstatt.kept.loan', ['years' => $m['loan_years']]) : $t('werkstatt.frame.loan');
        if ($m['mode'] === 'mix') $changes[] = $t('mcp.summary.workshop.mix', ['own' => $m['own_eur'] !== null ? $i18n->money($m['own_eur'], 0) : '–']);
        if ($m['mode'] !== 'loan' && $m['loan_years'] !== null) $changes[] = $t('werkstatt.kept.loan', ['years' => $m['loan_years']]);

        $s = $t('mcp.summary.workshop.changes', ['changes' => $changes === [] ? $t('mcp.summary.workshop.nothing') : implode('; ', $changes)]);
        // ein Grund in Worten wie auf der Seite (werkstatt.code.*), ein unbekannter mit seinem Code
        $why = function (?string $code) use ($t): string {
            if ($code === null) return $t('werkstatt.code.unknown', ['code' => '–']);
            $text = $t("werkstatt.code.$code");
            return $text !== "werkstatt.code.$code" ? $text : $t('werkstatt.code.unknown', ['code' => $code]);
        };
        if ($f['after'] === null || $f['today'] === null) return $s . ' ' . $t('mcp.summary.workshop.noAmount', ['reason' => $why($f['reason'])]);
        $s .= ' ' . $t('mcp.summary.workshop.month', ['month' => $i18n->money($f['after'], 0), 'today' => $i18n->money($f['today'], 0)]);
        if ($f['net'] > 0) $s .= ' ' . $t('mcp.summary.workshop.purchase', ['amount' => $i18n->money($f['net'], 0), 'paid' => $this->paidValue($f['paid'], $ctx)]);
        if ($f['rate'] > 0) $s .= ' ' . $t('mcp.summary.workshop.rate', ['amount' => $i18n->money($f['rate'], 0)]);
        // Geld nicht rechenbar (etwa ein Preis der Technik fehlt): der Grund in Worten wie auf der Seite, nie „0 €“
        if ($f['reason'] !== null) {
            $s .= ' ' . $t('mcp.summary.workshop.moneyOpen', ['reason' => $why($f['reason'])]);
        }
        return $s;
    }

    /** „nach 11 Jahren und 3 Monaten“, „ab dem ersten Monat günstiger“, „nie, es spart nichts“ (Seite: views/werkstatt.js paidValue). */
    private function paidValue(array $p, McpContext $ctx): string
    {
        $i18n = $this->services->get(I18nService::class);
        $state = in_array($p['state'] ?? null, ['years', 'now', 'never', 'beyond', 'none'], true) ? $p['state'] : 'none';
        if ($state === 'now') return $i18n->t('werkstatt.paid.nowCheaper', [], $ctx->locale);
        if ($state !== 'years') return $i18n->t("werkstatt.paid.$state", ['years' => (int)($p['horizon'] ?? 20)], $ctx->locale);
        $y = $i18n->tp('werkstatt.paid.years', (int)$p['years'], ['count' => (int)$p['years']], $ctx->locale);
        $time = (int)($p['months'] ?? 0) > 0
            ? $i18n->t('werkstatt.paid.yearsMonths', ['a' => $y, 'b' => $i18n->tp('werkstatt.paid.months', (int)$p['months'], ['count' => (int)$p['months']], $ctx->locale)], $ctx->locale)
            : $y;
        return $i18n->t('werkstatt.paid.after', ['time' => $time], $ctx->locale);
    }

    /** Was die KI der Person sagt: Bestätigt wird in der Werkstatt, bis zum Ablauf (Lead F7: immer in der App). */
    private function confirmation(array $p, McpContext $ctx): string
    {
        $i18n = $this->services->get(I18nService::class);
        return $i18n->t('mcp.proposal.confirmInWorkshop', ['path' => self::path($i18n, $ctx->locale)] + self::until($i18n, (string)$p['expires_at']), $ctx->locale);
    }

    /** Weg zur Karte: „Prognose → Was können wir sparen? → Vorschlag der KI“. */
    public static function path(I18nService $i18n, string $locale): string
    {
        return implode(' → ', array_map(fn(string $k) => $i18n->t($k, [], $locale), ['nav.forecast', 'werkstatt.title', 'werkstatt.ki.title']));
    }

    /** @return array{date:string, time:string} Ablauf in der Schreibweise der Installation */
    public static function until(I18nService $i18n, string $expiresAt): array
    {
        $ts = (int)strtotime($expiresAt);
        return ['date' => $i18n->date(date('Y-m-d', $ts)), 'time' => date('H:i', $ts)];
    }

    private static function outputSchema(): array
    {
        $num = Num::schema();
        return self::obj([
            'proposal_id' => ['type' => 'string', 'pattern' => WriteTools::PROPOSAL_PATTERN], 'expires_at' => self::str(), 'summary' => self::str(),
            'as_of' => self::date(), 'currency' => self::str(),
            'figures' => self::obj(['today_month' => $num, 'month' => $num, 'purchase' => $num, 'rate_month' => $num, 'paid_after_months' => $num,
                'never' => self::bool(), 'reason' => self::str()]),
            'missing' => self::arr(self::str()),
            'untrusted' => self::obj(['reason' => self::str()]),
            'confirm_in' => self::str(['app']), 'message' => self::str(),
        ], ['proposal_id', 'expires_at', 'summary', 'as_of', 'currency', 'figures', 'confirm_in', 'message']);
    }
}
