<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BackupService;
use Energietracker\Services\HomeAssistant\Todo;
use Energietracker\Services\HomeAssistantNotifyService;
use Energietracker\Services\MeterService;
use Energietracker\Services\StandingReadingService;
use Energietracker\Services\SummaryService;
use Energietracker\Support\FieldRules;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Services\Mcp\McpReadTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B-13, P4-F9) — Der Hinweis „Stand aus Home Assistant steht“ (`reading_stale`) und der Nachholverbrauch
 * (`reading_catchup`) gelten standardmäßig nicht für Zähler, die zu Recht tagelang stehen: Einspeisung (PV mit Speicher im
 * Winter), Speicher laden und entladen, Wallbox und Gartenwasser. Ein Schalter am Zähler (`stale_alert`) weicht davon ab;
 * fehlt er, gilt die Vorgabe der Rolle. Die Liste „Stehende Stände entfernen“ bleibt für jeden Zähler, die Werte der
 * Übersicht (`last_change_date`, `days_since_change`) auch. Die KI liest es über die Agenda (`get_deadlines`).
 *
 * Erfundener Haushalt: je Art mit Zählerständen und je Rolle ein Zähler, Stände aus Home Assistant täglich, +5 bis 05.03.,
 * dann fünf Tage derselbe Stand, ab 11.03. wieder +5 (Sprung). Feste Tage: 09.03. (vier Tage unverändert) und 12.03.
 */
#[CoversClass(StandingReadingService::class)]
#[CoversClass(AgendaService::class)]
#[CoversClass(MeterService::class)]
#[CoversClass(Utilities::class)]
final class StaleAlertRoleTest extends McpReadTestCase
{
    /** Vorgabe je Art und Rolle laut Auftrag (B-13): aus bei Einspeisung, Speicher, Wallbox und Garten; '' = Art ohne Rollen. */
    private const DEFAULTS = [
        'strom'          => ['household' => true, 'heat_pump' => true, 'ev_charger' => false],
        'gas'            => ['heating' => true, 'hot_water' => true],   // Rollen seit v3.15.0 (#102); Warmwasser zählt ganzjährig
        'wasser'         => ['cold' => true, 'warm' => true, 'garden' => false],
        'fernwaerme'     => ['' => true],
        'pv_einspeisung' => ['' => false],
        'pv_erzeugung'   => ['generation' => true, 'battery_charge' => false, 'battery_discharge' => false],
        'waerme'         => ['consumption' => true, 'heat_pump_output' => true],
    ];

    private static function meterId(string $u, string $role): string
    {
        return "m_{$u}_" . ($role === '' ? 'ohne' : $role);
    }

    /** je Art und Rolle ein Zähler mit stehendem Stand aus Home Assistant (siehe Klassenkommentar) */
    private function seed(array $extra = []): void
    {
        $this->settings->set(['active_utilities' => array_keys(self::DEFAULTS)]);
        foreach (self::DEFAULTS as $u => $roles) {
            $meters = [];
            $readings = [];
            foreach (array_keys($roles) as $i => $role) {
                $id = self::meterId($u, (string)$role);
                $meters[] = ['id' => $id, 'name' => "Probe $role", 'icon' => '', 'created_at' => '2026-01-01', 'active' => true, 'notes' => '',
                    'devices' => [['id' => "d_$id", 'serial' => null, 'installed_on' => '2026-01-01', 'initial_counter' => 0.0,
                        'removed_on' => null, 'final_counter' => null, 'reason' => null]]]
                    + ($i > 0 ? ['role' => $role] : []) + ($extra[$id] ?? []);
                $c = 100.0;
                for ($d = '2026-03-01'; $d <= '2026-03-12'; $d = date('Y-m-d', (int)strtotime("$d +1 day"))) {
                    if ($d <= '2026-03-05' || $d >= '2026-03-11') $c += 5.0;
                    $readings[] = ['id' => "r_{$id}_$d", 'meter_id' => $id, 'device_id' => "d_$id", 'date' => $d, 'counter' => $c,
                        'price_cents' => null, 'note' => 'Home Assistant', 'is_estimated' => false, 'is_future' => false, 'source' => 'ingest'];
                }
            }
            $this->store->write("$u/meters.json", $meters);
            $this->store->write("$u/readings.json", $readings);
        }
    }

    /** @return list<string> Zähler mit einem Hinweis der Art am Tag */
    private function hinted(string $kind, string $today): array
    {
        $ids = [];
        foreach ($this->svc(AgendaService::class)->events(60, $today) as $e) if ($e['kind'] === $kind) $ids[] = (string)$e['ref']['meter_id'];
        sort($ids);
        return $ids;
    }

    /** @return list<string> Zähler, deren Vorgabe „melden“ ist */
    private static function watchedByDefault(): array
    {
        $ids = [];
        foreach (self::DEFAULTS as $u => $roles) foreach ($roles as $role => $on) if ($on) $ids[] = self::meterId($u, (string)$role);
        sort($ids);
        return $ids;
    }

    // ── Vorgabe nach Rolle (SSOT) ─────────────────────────────────────────

    public function testTheDefaultFollowsTheRoleForEveryUtilityWithReadings(): void
    {
        $cumulative = array_values(array_filter(Utilities::keys(), [Utilities::class, 'isCumulative']));
        self::assertEqualsCanonicalizing($cumulative, array_keys(self::DEFAULTS), 'jede Art mit Zählerständen hat eine beschlossene Vorgabe');
        foreach (self::DEFAULTS as $u => $roles) {
            self::assertSame(Utilities::meterRoles($u) ?: [''], array_map('strval', array_keys($roles)), "$u: alle Rollen");
            foreach ($roles as $role => $on) {
                $r = $role === '' ? null : (string)$role;
                self::assertSame($on, Utilities::staleAlertDefault($u, $r), "$u/$role");
                $meter = ['id' => 'x'] + ($r !== null && $r !== (Utilities::meterRoles($u)[0] ?? null) ? ['role' => $r] : []);
                self::assertSame($on, StandingReadingService::watches($u, $meter), "$u/$role am Zähler ohne Schalter");
            }
        }
        // die Wärmepumpe als älteres Feld heat_source zählt wie die Rolle
        self::assertTrue(StandingReadingService::watches('strom', ['heat_source' => true]));
    }

    // ── Hinweise unter „Zu tun“ ───────────────────────────────────────────

    public function testOnlyMetersThatShouldNotStandRaiseTheHintAndTheCatchUp(): void
    {
        $this->seed();
        self::assertSame(self::watchedByDefault(), $this->hinted('reading_stale', '2026-03-09'), 'Stand steht: nur überwachte Zähler');
        self::assertSame(self::watchedByDefault(), $this->hinted('reading_catchup', '2026-03-12'), 'Nachholverbrauch: dieselbe Regel');
        // 10 von 15 Zählern melden (Gas mit zwei Rollen seit v3.15.0), 5 stehen zu Recht (Einspeisung, zwei Speicher, Wallbox, Garten)
        self::assertCount(10, self::watchedByDefault());
        // die Übersicht zählt nur, was die Agenda meldet; Tage seit der Änderung stehen für jeden Zähler
        $s = $this->svc(SummaryService::class)->build(null, null, '2026-03-09');
        $quiet = array_values(array_filter($s['meters'], fn($m) => $m['meter_id'] === 'm_pv_einspeisung_ohne'))[0];
        self::assertSame(['2026-03-05', 4], [$quiet['last_change_date'], $quiet['days_since_change']], 'Einspeisung: Werte bleiben');
    }

    public function testTheListOfStandingReadingsStaysForEveryMeter(): void
    {
        $this->seed();
        $svc = new StandingReadingService($this->store, $this->settings, $this->meters, $this->readings, $this->i18n);
        foreach (['strom' => 'm_strom_ev_charger', 'pv_einspeisung' => 'm_pv_einspeisung_ohne', 'wasser' => 'm_wasser_garden'] as $u => $id) {
            $g = $svc->gaps($u, $id, '2026-03-12')['gaps'];
            self::assertSame([['2026-03-05', '2026-03-11', 5]], array_map(fn($x) => [$x['changed_on'], $x['resumed_on'], count($x['readings'])], $g),
                "$u: „Stehende Stände entfernen“ bleibt");
        }
    }

    public function testTheSwitchAtTheMeterOverridesTheRole(): void
    {
        $this->seed([
            'm_strom_ev_charger'    => [MeterService::STALE_ALERT => true],    // Wallbox, die jeden Tag lädt
            'm_strom_household'     => [MeterService::STALE_ALERT => false],   // Zweitwohnung
            'm_pv_einspeisung_ohne' => [MeterService::STALE_ALERT => true],
        ]);
        $expected = array_values(array_diff(array_merge(self::watchedByDefault(), ['m_strom_ev_charger', 'm_pv_einspeisung_ohne']), ['m_strom_household']));
        sort($expected);
        self::assertSame($expected, $this->hinted('reading_stale', '2026-03-09'));
        self::assertSame($expected, $this->hinted('reading_catchup', '2026-03-12'));
    }

    /** Die KI liest es lesend über die Agenda (E11, P5-F3): get_deadlines nennt nur, was „Zu tun“ nennt. */
    public function testTheAiReadsTheSameThroughTheDeadlines(): void
    {
        $this->seed(['m_wasser_garden' => [MeterService::STALE_ALERT => true]]);
        $r = $this->callTool('get_deadlines', ['days' => 30], $this->context('mcp', '2026-03-09'));
        $ids = [];
        foreach ($r['events'] as $e) if ($e['kind'] === 'reading_stale') $ids[] = $e['ref']['meter_id'];
        sort($ids);
        $expected = array_merge(self::watchedByDefault(), ['m_wasser_garden']);
        sort($expected);
        self::assertSame($expected, $ids);
        // der Sensor „Zu tun“ (GET /api/todo, HomeAssistantController) fasst dieselbe Agenda zusammen
        $todo = Todo::summary($this->svc(AgendaService::class)->events(HomeAssistantNotifyService::HORIZON_DAYS, '2026-03-09'), '', '2026-03-09');
        $uids = array_column($todo['items'], 'uid');
        self::assertContains('reading_stale-wasser-m_wasser_garden', $uids, 'Garten mit Schalter: im Sensor');
        self::assertNotContains('reading_stale-strom-m_strom_ev_charger', $uids, 'Wallbox ohne Schalter: nicht im Sensor');
        self::assertCount(count($expected), array_filter($todo['items'], fn($i) => $i['kind'] === 'reading_stale'));
    }

    // ── Schalter am Zähler (API) ──────────────────────────────────────────

    public function testTheSwitchIsStoredOnlyAsADeviationFromTheRoleAfterTheChange(): void
    {
        $this->settings->set(['active_utilities' => ['strom', 'pv_einspeisung', 'wasser']]);
        $f = MeterService::STALE_ALERT;
        // Anlegen: die Vorgabe der Rolle wird nicht gespeichert, die Abweichung schon
        $a = $this->meters->create('strom', ['name' => 'Wallbox', 'role' => 'ev_charger', $f => false]);
        self::assertArrayNotHasKey($f, $a, 'Wallbox aus = Vorgabe');
        $b = $this->meters->create('strom', ['name' => 'Wallbox täglich', 'role' => 'ev_charger', $f => 'ja']);
        self::assertTrue($b[$f], 'Wallbox an = Abweichung');
        $c = $this->meters->create('pv_einspeisung', ['name' => 'Einspeisung', $f => 'true']);
        self::assertTrue($c[$f], 'Einspeisung ohne Rollen: an ist eine Abweichung');
        // Rollenwechsel ohne den Schalter: kein eigener Wert, die neue Vorgabe gilt (der Dialog schickt ihn unberührt nicht)
        $h = $this->meters->create('strom', ['name' => 'Haushalt']);
        $h = $this->meters->update('strom', $h['id'], ['role' => 'ev_charger']);
        self::assertArrayNotHasKey($f, $h);
        self::assertFalse(StandingReadingService::watches('strom', $h), 'als Wallbox: aus');
        $h = $this->meters->update('strom', $h['id'], ['role' => 'household']);
        self::assertTrue(StandingReadingService::watches('strom', $h), 'zurück zum Haushalt: an');
        // Rolle und Schalter im selben Schritt: gemessen an der neuen Rolle
        $h = $this->meters->update('strom', $h['id'], ['role' => 'ev_charger', $f => true]);
        self::assertTrue($h[$f], 'Wallbox, ausdrücklich an');
        $h = $this->meters->update('strom', $h['id'], ['role' => 'household', $f => true]);
        self::assertArrayNotHasKey($f, $h, 'Haushalt an = Vorgabe: kein eigener Wert');
        // aus am Haushalt (Zweitwohnung), Text nach der einen Regel; leer und null nehmen den Schalter zurück
        $h = $this->meters->update('strom', $h['id'], [$f => 'nein']);
        self::assertFalse($h[$f]);
        self::assertFalse(StandingReadingService::watches('strom', $h));
        $h = $this->meters->update('strom', $h['id'], ['name' => 'Haushalt neu']);
        self::assertFalse($h[$f], 'ohne das Feld bleibt der Schalter');
        foreach (['', null] as $v) {
            $h = $this->meters->update('strom', $h['id'], [$f => false]);
            $h = $this->meters->update('strom', $h['id'], [$f => $v]);
            self::assertArrayNotHasKey($f, $h, var_export($v, true) . ': zurück zur Vorgabe');
        }
        // Unlesbares: 400 mit dem Feld (errors.common.boolExpected), nichts gespeichert
        foreach (['vielleicht', ['ja'], 2] as $bad) {
            try {
                $this->meters->update('strom', $h['id'], [$f => $bad]);
                self::fail('kein Fehler für ' . json_encode($bad));
            } catch (LocalizedException $e) {
                self::assertSame('errors.common.boolExpected', $e->key);
                self::assertSame(['field' => $f], $e->params);
            }
        }
        self::assertArrayNotHasKey($f, $this->meters->get('strom', $h['id']));
    }

    // ── Doku ──────────────────────────────────────────────────────────────

    /** Was api.md (DE/EN) und die Anleitung sagen, steht so im Code und im Katalog (Lektion 31). */
    public function testTheDocsSayWhatTheCodeDoes(): void
    {
        $root = dirname(__DIR__, 3);
        $offRoles = [];
        $offUtilities = [];
        foreach (Utilities::keys() as $u) {
            if (!Utilities::isCumulative($u)) continue;
            foreach (Utilities::meterRoles($u) ?: [null] as $r) {
                if (Utilities::staleAlertDefault($u, $r)) continue;
                if ($r === null) $offUtilities[] = $u; else $offRoles[] = $r;
            }
        }
        sort($offRoles);
        self::assertSame(['battery_charge', 'battery_discharge', 'ev_charger', 'garden'], $offRoles);
        self::assertSame(['pv_einspeisung'], $offUtilities);
        foreach (['de' => ['docs/referenz/api.md', 'docs/anleitungen/home-assistant.md', '#zähler-stale_alert-v3150-additiv'],
                  'en' => ['docs/en/referenz/api.md', 'docs/en/anleitungen/home-assistant.md', '#meters-stale_alert-v3150-additive']] as $lang => [$api, $guide, $anchor]) {
            $doc = (string)file_get_contents("$root/$api");
            self::assertSame(1, preg_match('/<!-- doc-claim: stale-alert-roles -->(.*?)<!-- \/doc-claim -->/s', $doc, $m), "$api: Aussage markiert");
            preg_match_all('/`([a-z_]+)`/', $m[1], $codes);
            $named = $codes[1];
            sort($named);
            self::assertSame($offRoles, $named, "$api: die Rollen ohne Hinweis wie im Code");
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
            self::assertStringContainsString($cat['utilityNames']['pv_einspeisung'], $m[1], "$api: die Art ohne Hinweis");
            self::assertStringContainsString('`stale_alert_off_roles`', $doc, "$api: Vorgabe in /api/utilities");
            $g = preg_replace('/\s+/', ' ', (string)file_get_contents("$root/$guide"));
            self::assertStringContainsString('**' . ($lang === 'de' ? '„' : '“') . $cat['meters']['modal']['staleAlert'] . ($lang === 'de' ? '“' : '”') . '**', $g,
                "$guide: der Schalter heißt wie in der Oberfläche");
            self::assertStringContainsString($anchor, $g, "$guide: Verweis auf die Referenz");
            // die Anleitung nennt dieselben Fälle wie der Hilfetext am Schalter
            // v3.15.0 (tf) — im Absatz dazu: Seit N2 steht „**Gartenwasser**“ auch beim Gartenpreis, ein Fehlen hier fiel nicht auf
            $head = $lang === 'de' ? '**Nicht für Zähler, die zu Recht stehen**' : '**Not for meters that stand still for good reason**';
            self::assertSame(1, preg_match('/' . preg_quote($head, '/') . '(.*?)(?= - \*\*|$)/u', $g, $para), "$guide: Absatz $head");
            foreach ($lang === 'de' ? ['Einspeisung', 'Speicher', 'Wallbox', 'Gartenwasser'] : ['feed-in', 'battery', 'EV charger', 'garden water'] as $w) {
                self::assertStringContainsString("**$w**", $para[1], "$guide: $w im Absatz");
            }
        }
    }

    // ── Sicherung ─────────────────────────────────────────────────────────

    public function testTheSwitchTravelsThroughTheBackup(): void
    {
        $f = MeterService::STALE_ALERT;
        $this->seed(['m_strom_household' => [$f => false], 'm_strom_ev_charger' => [$f => true]]);
        $backup = new BackupService($this->store, $this->i18n);
        $dump = $backup->export(false);
        // ein älterer Text „false“ (Backup von Hand bearbeitet): als Wahrheitswert eingespielt
        foreach ($dump['utilities']['wasser']['meters'] as $i => $m) if ($m['id'] === 'm_wasser_garden') $dump['utilities']['wasser']['meters'][$i][$f] = 'true';
        foreach (['strom', 'wasser', 'pv_einspeisung'] as $u) $this->store->write("$u/meters.json", []);
        $report = $backup->import($dump);
        self::assertSame([], $report['problems']);
        $by = fn(string $u) => array_column($this->meters->list($u), null, 'id');
        self::assertSame([false, true, null], [$by('strom')['m_strom_household'][$f] ?? null, $by('strom')['m_strom_ev_charger'][$f] ?? null,
            $by('strom')['m_strom_heat_pump'][$f] ?? null], 'aus, an, fehlt (Vorgabe) bleiben');
        self::assertTrue($by('wasser')['m_wasser_garden'][$f], '„true“ als Text: an');
        self::assertArrayNotHasKey($f, $by('pv_einspeisung')['m_pv_einspeisung_ohne']);
        // dieselbe Regel im Bestand: Unlesbares gilt als nicht eingetragen, dann zählt die Vorgabe
        self::assertContains("bool:$f", FieldRules::problems(['id' => 'm', 'devices' => [], $f => 'vielleicht'], 'meters'));
        self::assertNull(FieldRules::usable(['id' => 'm', 'devices' => [], $f => 'vielleicht'], 'meters')[$f]);
        self::assertSame(['id' => 'm', 'devices' => [], $f => false], FieldRules::normalize(['id' => 'm', 'devices' => [], $f => 'nein'], 'meters'));
        self::assertTrue(StandingReadingService::watches('strom', ['id' => 'm', $f => null]), 'nicht eingetragen: Vorgabe');
    }
}
