<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Config\Utilities;
use Energietracker\Services\BackupService;
use Energietracker\Services\HouseholdService;
use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 (Onboarding O1, Baustein 3) — `POST /api/household/reset` {mode, confirm}: neu anfangen, immer mit Snapshot
 * davor (Anlass `reset`), bestätigt mit dem Wort der Sprache (`household.reset.confirmWord`, falsches Wort 422).
 *  - `empty`: jeder Topf aus BackupService leer, Einstellungen wie nach dem Erststart des Landes plus
 *    HouseholdService::KEEP_SETTINGS, `setup_pending: true`; Zugänge, Personen mit Zugang, Kennung der Installation
 *    bleiben.
 *  - `keep_structure`: Stammdaten bleiben, Werte gehen (Tabelle HouseholdService::STRUCTURE_TOP/STRUCTURE_UTILITY).
 * Nur Verwalter, nicht von fremden Seiten, mit keinem Schlüssel der KI.
 */
#[CoversNothing]
final class HouseholdResetTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{status:int, body:string, data:mixed, code:?string, detail:mixed} */
    private function call(string $method, string $path, mixed $payload = null, array $headers = []): array
    {
        $lang = array_filter($headers, fn(string $h): bool => stripos($h, 'X-ET-Language:') === 0) === [] ? ['X-ET-Language: de'] : [];
        $r = $this->request($method, $path, array_merge(['Content-Type: application/json', "Origin: {$this->base}"], $lang, $headers),
            $payload === null ? null : json_encode($payload));
        $j = json_decode($r['body'], true);
        return ['status' => $r['status'], 'body' => $r['body'], 'data' => $j['data'] ?? null, 'code' => $j['code'] ?? null, 'detail' => $j['detail'] ?? null];
    }

    private function file(string $rel): mixed
    {
        $p = $this->dataDir . '/' . $rel;
        return is_file($p) ? json_decode((string)file_get_contents($p), true) : null;
    }

    private function put(string $rel, mixed $data): void
    {
        file_put_contents($this->dataDir . '/' . $rel, json_encode($data));
    }

    /** @return list<string> */
    private function snapshots(): array
    {
        return array_map('basename', glob($this->dataDir . '/backups/*.json') ?: []);
    }

    /**
     * Ein Haushalt mit Stammdaten und Werten in fast jedem Topf: Strom (Zähler, Gruppe, Vertrag, Ablesungen,
     * Rechnung, Zeitraum am zweiten Zähler, Viertelstunden), Pellets (Tank mit Peilstand, Lieferung), Termin,
     * Mietverhältnis und Abrechnung, Person ohne Zugang, Beleg an einer Ablesung, Ladevorgang, Verlauf.
     *
     * @return array<string,string> Kennungen
     */
    private function household(): array
    {
        $setup = $this->call('POST', '/api/household/setup', ['utilities' => ['strom', 'pellets'], 'tanks' => ['pellets' => ['capacity' => 5000, 'initial' => 1000]]]);
        self::assertSame(200, $setup['status'], $setup['body']);
        $strom = (string)$setup['data']['created'][0]['id'];
        $tank = (string)$setup['data']['created'][1]['id'];
        $second = (string)$this->call('POST', '/api/utility/strom/meters', ['name' => 'Wallbox', 'capture' => 'period'])['data']['id'];
        $group = $this->call('POST', '/api/utility/strom/meter-groups', ['name' => 'Haus']);
        self::assertSame(201, $group['status'], $group['body']);
        foreach (['2025-01-01' => 1000, '2025-02-01' => 1300, '2025-03-01' => 1550] as $d => $c) {
            self::assertSame(201, $this->call('POST', '/api/utility/strom/readings', ['meter_id' => $strom, 'date' => $d, 'counter' => $c])['status']);
        }
        $contract = $this->call('POST', '/api/utility/strom/contracts', ['meter_id' => $strom, 'provider' => 'Versorger A', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 10]],
            'advance_payments' => [['from' => '2025-01-01', 'amount_eur' => 70]]]);
        self::assertSame(201, $contract['status'], $contract['body']);
        $bill = $this->call('POST', '/api/utility/strom/bills', ['meter_id' => $strom, 'contract_id' => $contract['data']['id'],
            'period_from' => '2025-01-01', 'period_to' => '2025-02-28', 'invoice' => ['energy_kwh' => 550, 'amount_eur' => 185, 'advances_paid_eur' => 140]]);
        self::assertSame(201, $bill['status'], $bill['body']);
        $period = $this->call('POST', '/api/utility/strom/periods', ['meter_id' => $second, 'from' => '2025-01-01', 'to' => '2025-01-31', 'value' => 80]);
        self::assertSame(201, $period['status'], $period['body']);
        self::assertSame(201, $this->call('POST', '/api/utility/pellets/deliveries', ['meter_id' => $tank, 'date' => '2025-02-10', 'quantity' => 2000, 'total_eur' => 700])['status']);
        $m = $this->file('pellets/meters.json');
        $m[0]['tank_levels'] = [['date' => '2025-03-01', 'level' => 2500]];
        $this->put('pellets/meters.json', $m);
        $rem = $this->call('POST', '/api/reminders', ['title' => 'Schornsteinfeger', 'next_due' => '2026-05-01']);
        self::assertSame(201, $rem['status'], $rem['body']);
        $this->put('tenancies.json', [['id' => 'ten_1', 'start' => '2025-01-01']]);
        $this->put('tenancy_statements.json', [['id' => 'ts_1', 'tenancy_id' => 'ten_1', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31']]);
        $this->put('people.json', ['last_no' => 3, 'people' => [['id' => 'u_hausfrau', 'no' => 3, 'name' => 'Ohne Zugang', 'role' => 'member',
            'created_at' => '2025-01-01', 'deleted_at' => null, 'deleted_by' => null]]]);
        $this->put('ev_sessions.json', [['id' => 'ev_1', 'meter_id' => $strom, 'date' => '2025-02-02', 'charged_kwh' => 20]]);
        $this->put('activity.json', [['id' => 'act_1', 'action' => 'done']]);
        $this->put('recommendations_dismissed.json', ['rec_x' => '2027-01-01']);
        $this->put('feed_in_payouts.json', [['id' => 'fip_1', 'meter_id' => 'm_pv', 'date' => '2025-03-01', 'amount' => 12]]);
        $this->put('inbox.json', [['id' => 'inb_1', 'name' => 'rechnung.pdf']]);
        $readings = $this->file('strom/readings.json');
        $this->put('attachments.json', [
            ['id' => 'att_00000000000001', 'kind' => 'reading_photo', 'mime' => 'image/png', 'ref' => ['type' => 'reading', 'utility' => 'strom', 'id' => $readings[0]['id']]],
            ['id' => 'att_00000000000002', 'kind' => 'contract', 'mime' => 'application/pdf', 'ref' => ['type' => 'contract', 'utility' => 'strom', 'id' => $contract['data']['id']]],
        ]);
        @mkdir($this->dataDir . '/intervals');
        $this->put('intervals.json', ['series' => [
            ['id' => "e-strom-$strom-2025", 'kind' => 'energy', 'utility' => 'strom', 'meter_id' => $strom, 'unit' => 'kWh', 'year' => 2025],
            ['id' => 'p-de-lu-2025', 'kind' => 'price', 'area' => 'DE-LU', 'unit' => 'ct/kWh', 'year' => 2025],
        ], 'samples' => ["strom/$strom" => ['ts' => 1735689600, 'counter' => 1000]]]);
        $this->put("intervals/e-strom-$strom-2025.json", ['values' => [0.1, 0.2]]);
        $this->put('intervals/p-de-lu-2025.json', ['values' => [10.0, 11.0]]);
        return ['strom' => $strom, 'tank' => $tank, 'second' => $second, 'contract' => (string)$contract['data']['id'], 'group' => (string)$group['data']['id']];
    }

    public function testAWrongWordIs422AndChangesNothing(): void
    {
        $this->startServer(['language' => 'de']);
        $this->household();
        $before = $this->file('strom/readings.json');
        foreach ([null, '', 'ja', 'NEW', ['NEU'], 'NEU!'] as $word) {
            $r = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => $word]);
            self::assertSame([422, 'errors.household.confirmWrong'], [$r['status'], $r['code']], json_encode($word) . ' ' . $r['body']);
            self::assertSame('NEU', $r['detail']['word'] ?? null, 'die Antwort nennt das Wort');
            self::assertStringContainsString('„NEU“', json_decode($r['body'], true)['error'] ?? '');
        }
        $fr = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU'], ['X-ET-Language: fr']);
        self::assertSame([422, 'NOUVEAU'], [$fr['status'], $fr['detail']['word'] ?? null], 'das Wort der Sprache der Anfrage');
        $bad = $this->call('POST', '/api/household/reset', ['mode' => 'alles', 'confirm' => 'NEU']);
        self::assertSame([400, 'errors.household.modeInvalid'], [$bad['status'], $bad['code']]);
        self::assertSame($before, $this->file('strom/readings.json'), 'nichts gelöscht');
        self::assertSame([], array_values(array_filter($this->snapshots(), fn($s) => str_starts_with($s, HouseholdService::RESET_PREFIX))), 'kein Snapshot');
    }

    public function testEmptyLeavesTheHouseOfAFreshInstallationAndKeepsAccess(): void
    {
        $this->startServer(['language' => 'de']);
        // ein österreichischer Haushalt mit eigenen Angaben (der Erststart hat das Land aus der Sprache genommen)
        self::assertSame(200, $this->call('POST', '/api/settings/country', ['country' => 'AT', 'profile' => true])['status']);
        $patch = $this->call('PATCH', '/api/settings', ['update_check' => true, 'mcp_enabled' => true, 'ui_level' => 'advanced', 'location_name' => 'Hausort',
            'latitude' => 47.1, 'longitude' => 13.2, 'wohnflaeche_m2' => 140, 'billing_cycle_anchor_strom' => '06-01', 'co2_strom' => 999,
            'setup_persona' => 'mieterin', 'setup_pending' => false]);
        self::assertSame(200, $patch['status'], $patch['body']);
        self::assertSame('Europe/Vienna', $this->json('GET', '/api/settings')['timezone'], 'Vorbedingung: Profil Österreich');
        $this->household();
        $key = (string)$this->call('POST', '/api/auth/keys', ['name' => 'Lesen', 'scope' => 'read'])['data']['key'];
        $instance = $this->file('instance.json');
        $auth = (string)file_get_contents($this->dataDir . '/auth.json');

        $r = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => ' neu ']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertSame('empty', $r['data']['mode']);
        self::assertTrue($r['data']['setup_pending']);
        $snap = (string)$r['data']['snapshot'];
        self::assertStringStartsWith(HouseholdService::RESET_PREFIX, $snap);
        self::assertContains($snap, $this->snapshots(), 'der Snapshot liegt da');
        $listed = array_column($this->call('GET', '/api/backup/snapshots')['data'] ?? [], 'reason', 'name');
        self::assertSame('reset', $listed[$snap] ?? null, 'Anlass reset');
        $saved = json_decode((string)file_get_contents($this->dataDir . '/backups/' . $snap), true);
        self::assertCount(3, $saved['utilities']['strom']['readings'], 'der Snapshot hält den Stand davor');

        foreach (Utilities::keys() as $u) {
            foreach (BackupService::UTILITY_POTS as $pot) self::assertSame([], $this->file("$u/$pot.json"), "$u/$pot");
        }
        foreach (BackupService::TOP_POTS as $pot => $file) {
            if (in_array($pot, ['settings', 'people', 'intervals'], true)) continue;
            self::assertSame([], $this->file($file), $pot);
        }
        self::assertSame(['series' => [], 'samples' => []], $this->file('intervals.json'));
        self::assertSame([], glob($this->dataDir . '/intervals/*.json') ?: [], 'keine Reihen mehr');
        self::assertSame(['last_no' => 3, 'people' => []], $this->file('people.json'), 'Person ohne Zugang weg, Nummern laufen weiter');

        $s = $this->json('GET', '/api/settings');
        self::assertSame(['de', 'AT', 'EUR', 'Europe/Vienna', true, true, 'advanced'],
            [$s['language'], $s['country'], $s['currency'], $s['timezone'], $s['update_check'], $s['mcp_enabled'], $s['ui_level']], 'bleibt');
        $at = \Energietracker\Config\Countries::settingsFor('AT');
        self::assertEquals([$at['location_name'], $at['co2_strom'], $at['hdd_base_temp']], [$s['location_name'], $s['co2_strom'], $s['hdd_base_temp']],
            'Standort und Profilwerte wie nach dem Erststart in Österreich');
        self::assertSame(SettingsService::defaultFor('billing_cycle_anchor_strom'), $s['billing_cycle_anchor_strom']);
        self::assertSame(['gas', 'strom', 'wasser'], $s['active_utilities'], 'die Vorgabe');
        self::assertTrue($s['setup_pending'], 'der Einrichtungsassistent beginnt');
        self::assertNull($s['setup_persona']);
        self::assertSame(['wohnflaeche_m2', 'wasser_personen_anzahl'], $s['assumed_keys'], 'Wohnfläche nicht mehr eingetragen');

        self::assertSame($instance, $this->file('instance.json'), 'Kennung der Installation bleibt');
        self::assertSame($auth, (string)file_get_contents($this->dataDir . '/auth.json'), 'Zugänge unberührt');
        self::assertSame(200, $this->request('GET', '/api/summary', ["Authorization: Bearer $key"])['status'], 'der Schlüssel gilt weiter');
    }

    public function testKeepStructureKeepsMastersAndDropsValues(): void
    {
        $this->startServer(['language' => 'de', 'wohnflaeche_m2' => 140]);
        $ids = $this->household();
        $before = ['meters' => $this->file('strom/meters.json'), 'groups' => $this->file('strom/meter_groups.json'),
            'contracts' => $this->file('strom/contracts.json'), 'reminders' => $this->file('reminders.json'), 'tenancies' => $this->file('tenancies.json'),
            'people' => $this->file('people.json'), 'inbox' => $this->file('inbox.json'), 'settings' => $this->file('settings.json')];

        $r = $this->call('POST', '/api/household/reset', ['mode' => 'keep_structure', 'confirm' => 'NEU']);
        self::assertSame(200, $r['status'], $r['body']);
        self::assertFalse($r['data']['setup_pending']);
        self::assertStringStartsWith(HouseholdService::RESET_PREFIX, (string)$r['data']['snapshot']);

        self::assertSame($before['meters'], $this->file('strom/meters.json'), 'Zähler samt Geräten');
        self::assertSame($before['groups'], $this->file('strom/meter_groups.json'), 'Gruppen');
        self::assertSame($before['contracts'], $this->file('strom/contracts.json'), 'Verträge vollständig');
        foreach (['reminders', 'tenancies', 'people', 'inbox', 'settings'] as $k) {
            self::assertSame($before[$k], $this->file($k === 'settings' ? 'settings.json' : "$k.json"), $k);
        }
        foreach (['strom/readings', 'strom/bills', 'strom/periods', 'pellets/deliveries', 'tenancy_statements', 'ev_sessions', 'activity',
                  'recommendations_dismissed', 'feed_in_payouts'] as $pot) {
            self::assertSame([], $this->file("$pot.json"), $pot);
        }
        $tank = $this->file('pellets/meters.json')[0];
        self::assertArrayNotHasKey('tank_levels', $tank, 'Peilstände sind Werte');
        self::assertSame([5000, 1000], [(int)$tank['capacity'], (int)$tank['initial_stock']], 'der Tank bleibt');
        $idx = $this->file('intervals.json');
        self::assertSame(['p-de-lu-2025'], array_column($idx['series'], 'id'), 'Börsenpreise bleiben, die Reihe des Zählers geht');
        self::assertSame([], $idx['samples']);
        self::assertSame(['p-de-lu-2025.json'], array_map('basename', glob($this->dataDir . '/intervals/*.json') ?: []));
        $att = array_column($this->file('attachments.json'), null, 'id');
        self::assertNull($att['att_00000000000001']['ref'], 'Beleg der gelöschten Ablesung ohne Verweis (räumt nach 24 h)');
        self::assertArrayHasKey('unlinked_at', $att['att_00000000000001']);
        self::assertSame('contract', $att['att_00000000000002']['ref']['type'] ?? null, 'Beleg am Vertrag bleibt');
        self::assertSame(140, $this->json('GET', '/api/settings')['wohnflaeche_m2']);
    }

    public function testEveryPotHasItsPlaceInTheTable(): void
    {
        self::assertSame(array_keys(BackupService::TOP_POTS), array_keys(HouseholdService::STRUCTURE_TOP), 'jeder Topf auf oberster Ebene, in der Reihenfolge des Backups');
        self::assertSame(BackupService::UTILITY_POTS, array_keys(HouseholdService::STRUCTURE_UTILITY), 'jeder Topf je Verbrauchsart');
        foreach ([...HouseholdService::STRUCTURE_TOP, ...HouseholdService::STRUCTURE_UTILITY] as $how) self::assertContains($how, ['keep', 'clear', 'values']);
        $known = (new SettingsService(new \Energietracker\Storage\JsonStore(sys_get_temp_dir())))->knownKeys();
        self::assertSame([], array_values(array_diff(HouseholdService::KEEP_SETTINGS, $known)), 'nur bekannte Einstellungen');
        foreach (['setup_pending', 'setup_persona', 'active_utilities', 'location_name', 'wohnflaeche_m2'] as $k) {
            self::assertNotContains($k, HouseholdService::KEEP_SETTINGS, "$k gehört zum Haushalt");
        }
        // die Regel hinter der Liste: die Einstellungen der Verwalter ohne den Standort, dazu Brennwert-Einheit (Region),
        // Nutzungsstufe, Abzeichen und Dank-Hinweis. Eine neue Verwalter-Einstellung macht diesen Test rot, bis sie eingeordnet ist.
        // v3.14.0 — ohne die Antworten der Einrichtung (`setup_*`, seit v3.14.0 nur Verwalter): „Ganz leer“ beginnt die
        // Einrichtung neu (`setup_pending: true`, die übrigen auf der Vorgabe)
        $admin = (new \ReflectionClassConstant(\Energietracker\App::class, 'ADMIN_SETTINGS'))->getValue();
        $setupAnswers = ['setup_pending', 'setup_persona', 'setup_way', 'setup_source', 'setup_equipment'];
        foreach ($setupAnswers as $k) self::assertNotContains($k, HouseholdService::KEEP_SETTINGS, "$k beginnt mit „Ganz leer“ neu");
        // v3.15.0 (B-59) — die Verbrauchsarten wählt seitdem nur die Verwaltung, sie gehören aber zum Haushalt (oben):
        // „Ganz leer“ beginnt sie mit der Einrichtung neu
        // v3.15.0 (#104) — „Technik und Anbindungen zeigen“ (`ui_tech`) gehört zur Person wie die Stufe
        $want = array_merge(array_diff($admin, ['location_name', 'latitude', 'longitude', 'active_utilities'], $setupAnswers), ['gas_cv_unit', 'ui_level', 'ui_tech', 'env_name', 'support_hint']);
        $keep = HouseholdService::KEEP_SETTINGS;
        sort($want);
        sort($keep);
        self::assertSame($want, $keep);
        // die Tabelle steht in der Referenz (DE und EN), je Topf eine Zeile
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $f) {
            $doc = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $f);
            foreach ([...array_keys(HouseholdService::STRUCTURE_TOP), ...array_keys(HouseholdService::STRUCTURE_UTILITY)] as $pot) {
                self::assertMatchesRegularExpression('/^\| `' . preg_quote($pot, '/') . '` \|/m', $doc, "$f: Zeile für $pot");
            }
        }
    }

    /**
     * v3.14.0 — „Ganz leer“ leert jeden Topf aus BackupService (resetEmpty), auch Temperaturen (von Hand eingetragene
     * ebenso) und Börsenpreise. Der Dialog nennt unter „Das geht“ für jeden Topf eine Zeile (RESET_EFFECTS.empty.gone in
     * components/household-reset.js); die Zuordnung steht hier, ein neuer Topf macht den Test rot, bis er eingeordnet ist.
     * Die Anleitung nennt Temperaturen und Börsenpreise im selben Schritt (DE und EN).
     */
    public function testTheDialogNamesEveryPotThatCompletelyEmptyClears(): void
    {
        $effectOf = [
            // oberste Ebene (BackupService::TOP_POTS)
            'temperatures' => 'weather', 'settings' => 'householdSettings', 'reminders' => 'reminders', 'recommendations_dismissed' => 'activity',
            'attachments' => 'inbox', 'tenancies' => 'tenancy', 'tenancy_statements' => 'bills', 'market_prices' => 'marketPrices',
            'ev_sessions' => 'intervals', 'intervals' => 'intervals', 'activity' => 'activity', 'people' => 'peopleWithoutAccess', 'inbox' => 'inbox',
            'feed_in_payouts' => 'bills', 'ingest_held' => 'readings',
            // je Verbrauchsart (BackupService::UTILITY_POTS)
            'meters' => 'meters', 'readings' => 'readings', 'contracts' => 'contracts', 'deliveries' => 'readings', 'meter_groups' => 'meters',
            'periods' => 'readings', 'bills' => 'bills',
        ];
        $pots = [...array_keys(BackupService::TOP_POTS), ...BackupService::UTILITY_POTS];
        sort($pots);
        $mapped = array_keys($effectOf);
        sort($mapped);
        self::assertSame($pots, $mapped, 'jeder Topf hat eine Zeile im Dialog (neuer Topf: hier einordnen)');
        $root = dirname(__DIR__, 3);
        $js = (string)file_get_contents($root . '/public/js/components/household-reset.js');
        self::assertSame(1, preg_match('/empty:\s*\{\s*gone:\s*\[([^\]]*)\]/', $js, $m), 'RESET_EFFECTS.empty.gone gefunden');
        preg_match_all("/'([A-Za-z]+)'/", $m[1], $ids);
        foreach (array_unique(array_values($effectOf)) as $id) self::assertContains($id, $ids[1], "„Ganz leer“ nennt $id nicht unter „Das geht“");
        // jede Zeile steht im Katalog (jede Sprache)
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            foreach ($ids[1] as $id) self::assertIsString($cat['household']['reset']['effect'][$id] ?? null, "$lang: household.reset.effect.$id");
        }
        // die Anleitung nennt Temperaturen und Börsenpreise bei „Ganz leer“
        foreach (['docs/einstieg/tutorial-neu-anfangen.md' => ['Temperaturen', 'Börsenpreise'], 'docs/en/einstieg/tutorial-neu-anfangen.md' => ['temperatures', 'wholesale prices']] as $f => $words) {
            $doc = (string)file_get_contents("$root/$f");
            self::assertSame(1, preg_match('/^- \*\*(?:„Ganz leer“|“Completely empty”):\*\*(.*?)(?=^- \*\*)/ms', $doc, $step), "$f: Schritt „Ganz leer“");
            foreach ($words as $w) self::assertStringContainsString($w, $step[1], "$f: „Ganz leer“ nennt $w");
        }
    }

    public function testOnlyAdminsNotFromAForeignSiteAndNotWithAKeyOfTheAi(): void
    {
        $this->startServer(['language' => 'de']);
        $this->household();
        $foreign = $this->request('POST', '/api/household/reset', ['Content-Type: application/json', 'Origin: https://boese.example', 'Sec-Fetch-Site: cross-site'],
            json_encode(['mode' => 'empty', 'confirm' => 'NEU']));
        self::assertSame(403, $foreign['status'], 'fremde Seite');
        $ai = (string)$this->call('POST', '/api/auth/keys', ['name' => 'KI', 'scope' => 'mcp'])['data']['key'];
        $admin = (string)$this->call('POST', '/api/auth/keys', ['name' => 'Verwalter', 'scope' => 'admin'])['data']['key'];
        $login = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'geheim-123']));
        preg_match('/et_session=([^;]+)/', $login['headers']['set-cookie'] ?? '', $m);
        $cookie = ['Cookie: et_session=' . ($m[1] ?? '')];
        $r = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU'], ["Authorization: Bearer $ai"]);
        self::assertContains($r['status'], [401, 403], 'ein Schlüssel der KI gilt nur an /api/mcp: ' . $r['body']);
        $this->call('POST', '/api/users', ['name' => 'Anna', 'password' => 'annas-passwort', 'role' => 'member'], $cookie);
        $ml = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => 'Anna', 'password' => 'annas-passwort']));
        preg_match('/et_session=([^;]+)/', $ml['headers']['set-cookie'] ?? '', $mm);
        $member = $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU'], ['Cookie: et_session=' . ($mm[1] ?? '')]);
        self::assertSame([403, 'errors.auth.adminOnly'], [$member['status'], $member['code']]);
        self::assertCount(3, $this->file('strom/readings.json'), 'nichts gelöscht');
        // die KI kennt kein Werkzeug dafür (auch ein Schlüssel zum Schreiben sieht keins)
        $this->call('PATCH', '/api/settings', ['mcp_enabled' => true], $cookie);
        $aiWrite = (string)$this->call('POST', '/api/auth/keys', ['name' => 'KI schreiben', 'scope' => 'mcp_write'], $cookie)['data']['key'];
        $list = $this->request('POST', '/api/mcp', ['Content-Type: application/json', 'Accept: application/json, text/event-stream',
            "Authorization: Bearer $aiWrite", 'MCP-Protocol-Version: 2025-06-18'], json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']));
        $names = array_column(json_decode($list['body'], true)['result']['tools'] ?? [], 'name');
        self::assertContains('propose_reading', $names, 'Vorbedingung: die Liste mit den schreibenden Werkzeugen: ' . $list['body']);
        foreach ($names as $t) self::assertDoesNotMatchRegularExpression('/reset|household|demo|delete|empty/i', $t, $t);
        $byKey = $this->call('POST', '/api/household/reset', ['mode' => 'keep_structure', 'confirm' => 'NEU'], ["Authorization: Bearer $admin"]);
        self::assertSame(200, $byKey['status'], 'ein Schlüssel der Verwaltung darf: ' . $byKey['body']);
        // ganz leer: Anna hat einen Zugang und bleibt im Verzeichnis, die Person ohne Zugang geht, die Nummern laufen weiter
        $names = fn(): array => array_column((array)($this->file('people.json')['people'] ?? []), 'name');
        self::assertContains('Anna', $names(), 'Vorbedingung: Anna steht im Verzeichnis');
        self::assertContains('Ohne Zugang', $names());
        $lastNo = (int)$this->file('people.json')['last_no'];
        $withAccount = array_values(array_diff($names(), ['Ohne Zugang']));   // Anna und der Zugang der Verwaltung
        self::assertSame(200, $this->call('POST', '/api/household/reset', ['mode' => 'empty', 'confirm' => 'NEU'], ["Authorization: Bearer $admin"])['status']);
        self::assertSame($withAccount, $names(), 'Personen mit Zugang bleiben, die ohne geht');
        self::assertContains('Anna', $names());
        self::assertSame($lastNo, (int)$this->file('people.json')['last_no']);
        self::assertSame(200, $this->request('GET', '/api/settings', $cookie)['status'], 'die Anmeldung gilt weiter');
    }
}
