<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\App;
use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Die Rollentabelle der Anleitung „Benutzer im Haushalt“ (`docs/anleitungen/benutzer.md` § 4, EN-Spiegel
 * gleich) folgt dem Code. Bis v3.13 gab die Zeile „Einstellungen des Haushalts“ das Wetter den Mitgliedern, und
 * Auslesen, Benachrichtigungen, KI-Schnittstelle und weitere Sperren fehlten ganz.
 *
 * ROWS belegt jede Zeile der Tabelle, in derselben Reihenfolge, mit Schlüsseln (App::ADMIN_SETTINGS,
 * App::MEMBER_SETTINGS, SettingsService::LETTER_KEYS) oder Routen (App::adminOnly):
 * - jede Zeile hat einen Beleg; DE und EN haben dieselben Zeilen mit denselben Häkchen;
 * - jeder Schlüssel aus ADMIN_SETTINGS steht unter genau einer Zeile „nur Verwalter“, keiner unter einer Zeile für
 *   Mitglieder; jeder Pfad, den adminOnly sperrt, hat eine Zeile;
 * - was eine Zeile „nur Verwalter“ nennt (Begriffe), steht in keiner Zeile für Mitglieder;
 * - der Server hält es: Ein Mitglied bekommt auf jede Route und jeden Schlüssel einer Zeile „nur Verwalter“
 *   403 `errors.auth.adminOnly`, auf die Belege der Zeilen für Mitglieder nicht.
 * Eine neue Sperre ohne Zeile (oder eine neue Zeile ohne Beleg) macht diesen Test rot.
 */
#[CoversNothing]
final class RoleTableDocsTest extends HttpServerTestCase
{
    /**
     * Zeilen der Tabelle in ihrer Reihenfolge. `de`/`en`: ein Stück der ersten Spalte, das nur diese Zeile trägt;
     * `admin`: nur Verwalter (Mitglied „—“); `keys`: Einstellungen, bei Mitgliedern mit einem gültigen neuen Wert;
     * `routes`: [Methode, Pfad] (ohne Körper, `{}` bei POST/PATCH); `terms`: Begriffe einer Zeile „nur Verwalter“,
     * die in keiner Zeile für Mitglieder stehen dürfen.
     */
    private const ROWS = [
        ['de' => 'Zählerstände, Lieferungen', 'en' => 'meter readings, deliveries', 'admin' => false, 'keys' => [],
         'routes' => [['POST', '/api/utility/strom/readings'], ['POST', '/api/utility/strom/contracts'], ['POST', '/api/utility/strom/bills'],
                      ['POST', '/api/utility/heizoel/deliveries'], ['POST', '/api/reminders'], ['POST', '/api/temperatures']]],
        ['de' => 'alle Daten ansehen', 'en' => 'see all data', 'admin' => false, 'keys' => [],
         'routes' => [['GET', '/api/summary'], ['GET', '/api/reports/yearly'], ['GET', '/api/export/strom/readings.csv'], ['GET', '/api/backup/export']]],
        ['de' => 'Einstellungen des Haushalts', 'en' => 'household settings', 'admin' => false,
         // v3.15.0 (B-59) — die Verbrauchsarten gehören zum Einrichten (Zeile „Haushalt einrichten“)
         'keys' => ['wohnflaeche_m2' => 123, 'hdd_base_temp' => 14, 'forecast_months' => 6],
         'routes' => []],
        ['de' => 'eigene Nutzungsstufe', 'en' => 'own experience level', 'admin' => false, 'keys' => [],
         'routes' => [['PATCH', '/api/session/me'], ['POST', '/api/session/me/password']]],
        ['de' => 'Hinweise abhaken', 'en' => 'tick off notices', 'admin' => false, 'keys' => [],
         // v3.15.0 (B1, #83) — dazu das Abhaken über die Schnittstelle (Aufgabenliste in Home Assistant)
         'routes' => [['POST', '/api/agenda/done'], ['POST', '/api/activity/a_k7/undo'], ['PATCH', '/api/activity/a_k7'], ['POST', '/api/todo/done']]],
        ['de' => 'Verlauf leeren', 'en' => 'clear the history', 'admin' => true, 'keys' => ['activity_keep_months'],
         'routes' => [['DELETE', '/api/activity']], 'terms' => ['de' => ['Verlauf leeren', 'Aufbewahrung'], 'en' => ['clear the history', 'retention']]],
        ['de' => 'Personen anlegen', 'en' => 'add people', 'admin' => true, 'keys' => [],
         'routes' => [['GET', '/api/users'], ['POST', '/api/users'], ['PATCH', '/api/users/u_k7'], ['DELETE', '/api/users/u_k7'], ['GET', '/api/users/u_k7/handover']],
         'terms' => ['de' => ['Personen anlegen', 'Rollen'], 'en' => ['add people', 'roles']]],
        ['de' => 'Anmeldung ein- und ausschalten', 'en' => 'switch sign-in on and off', 'admin' => true, 'keys' => [],
         'routes' => [['POST', '/api/session/password'], ['DELETE', '/api/session/password'], ['GET', '/api/auth/keys'], ['POST', '/api/auth/keys'],
                      ['DELETE', '/api/auth/keys/k_k7'], ['GET', '/api/auth/token'], ['POST', '/api/auth/token'], ['DELETE', '/api/auth/token']],
         'terms' => ['de' => ['Anmeldung', 'API-Schlüssel', 'Token'], 'en' => ['sign-in', 'API keys', 'token']]],
        ['de' => 'Sicherung einspielen', 'en' => 'restore a backup', 'admin' => true, 'keys' => [],
         'routes' => [['POST', '/api/backup/import'], ['POST', '/api/backup/snapshots/k7.json/restore'], ['DELETE', '/api/backup/snapshots/k7.json'], ['POST', '/api/demo/import'],
                      // v3.14.0 (O6b) — die Liste „Wieder in Betrieb“ danach abschließen (Merker)
                      ['POST', '/api/backup/followup'], ['DELETE', '/api/backup/followup']],
         // v3.15.0 (#121) — die Zeile nennt die Liste mit ihrem Namen (testTheRestoreRowNamesTheList);
         // v3.15.0 (#119) — „gespeicherte Sicherung“ statt „Snapshot“ (ein Wort je Sprache, wie die Oberfläche)
         'terms' => ['de' => ['einspielen', 'gespeicherte Sicherung', 'Beispielhaushalt', 'Wieder in Betrieb'], 'en' => ['restore', 'stored backup', 'sample household', 'Back in service']]],
        // v3.14.0 (Paket B3, E10) — Umzug aus einer anderen App, auch der Trockenlauf
        ['de' => 'Umzug aus einer anderen App', 'en' => 'move from another app', 'admin' => true, 'keys' => [],
         'routes' => [['POST', '/api/household/import-csv'], ['POST', '/api/household/import-csv?dry_run=1'],
                      // v3.15.0 (Paket P6) — das Format der Datei erkennen
                      ['POST', '/api/household/import-format']],
         'terms' => ['de' => ['Umzug', 'anderen App'], 'en' => ['move', 'another app']]],
        // v3.14.0 (Onboarding O1) — Haushalt einrichten: legt Zähler an und setzt die Verbrauchsarten für alle
        // v3.14.0 — mit den Antworten der Einrichtung (`setup_*`); die Verbrauchsarten bleiben beim Mitglied (Zeile oben)
        // v3.15.0 (B-59, P5-F2) — dazu die Verbrauchsarten wählen und einen Zähler anlegen (Server gleich Oberfläche)
        ['de' => 'Haushalt einrichten', 'en' => 'set up the household', 'admin' => true,
         'keys' => ['setup_pending', 'setup_persona', 'setup_way', 'setup_source', 'setup_equipment', 'active_utilities'],
         'routes' => [['POST', '/api/household/setup'], ['POST', '/api/household/reset'], ['POST', '/api/demo/leave'],
                      // v3.14.0 — Zähler samt Daten löschen (ohne Daten löschen Mitglieder weiter)
                      ['DELETE', '/api/utility/strom/meters/m_k7?with_data=1'],
                      ['POST', '/api/utility/strom/meters'],
                      // v3.15.0 (E29) — die Wege, die mehrere Zähler auf einmal anlegen (ihre Vorschau bleibt offen)
                      ['POST', '/api/metering-concept'], ['POST', '/api/inbox/draft/apply']],
         'terms' => ['de' => ['Haushalt einrichten', 'neu anfangen', 'Zähler samt Daten löschen', 'Verbrauchsarten wählen', 'Zähler anlegen',
                              'Messkonzept einrichten', 'Haushalt aus Dokumenten'],
                     'en' => ['set up the household', 'start over', 'delete a meter with its data', 'choose the utilities', 'add a meter',
                              'Set up metering concept', 'Household from documents']]],
        ['de' => 'Adressen im Netz', 'en' => 'addresses in the network', 'admin' => true,
         'keys' => ['frame_ancestors', 'ocr_endpoint', 'evcc_endpoint', 'allowed_hosts'], 'routes' => [],
         'terms' => ['de' => ['Adressen', 'Einbetten', 'Texterkennung', 'evcc', 'Hostnamen'], 'en' => ['addresses', 'embedding', 'text recognition', 'evcc', 'host names']]],
        ['de' => 'Auslesen im Posteingang', 'en' => 'reading documents in the inbox', 'admin' => true,
         'keys' => ['inbox_provider', 'inbox_cloud_enabled', 'inbox_cloud_provider', 'inbox_cloud_endpoint', 'inbox_cloud_model',
                    'ocr_api', 'ocr_model', 'ocr_timeout_s', 'inbox_model', 'inbox_timeout_s', 'inbox_cloud_timeout_s'],
         'routes' => [['PATCH', '/api/inbox/cloud'], ['GET', '/api/inbox/cloud/models'], ['GET', '/api/inbox/local/check'], ['POST', '/api/inbox/folder']],
         'terms' => ['de' => ['Auslesen', 'Cloud', 'Ordner', 'Modell', 'Zeitlimit'], 'en' => ['reading documents', 'cloud', 'folder', 'model', 'time limit']]],
        ['de' => 'Benachrichtigungen an Home Assistant', 'en' => 'notifications to Home Assistant', 'admin' => true,
         'keys' => ['ha_notify_enabled', 'ha_notify_target', 'ha_notify_url', 'ha_notify_service', 'ha_notify_events', 'ha_notify_hour'],
         'routes' => [['PATCH', '/api/homeassistant/notify'], ['POST', '/api/homeassistant/notify/test']],
         'terms' => ['de' => ['Benachrichtigung', 'Home Assistant'], 'en' => ['notification', 'Home Assistant']]],
        ['de' => 'Sicherheit im Heimnetz', 'en' => 'security in the home network', 'admin' => true,
         'keys' => ['home_ca_pem', 'home_tls_insecure'], 'routes' => [],
         'terms' => ['de' => ['Heimnetz', 'Zertifikat'], 'en' => ['home network', 'certificate']]],
        ['de' => 'KI-Schnittstelle', 'en' => 'AI interface', 'admin' => true,
         'keys' => ['mcp_enabled', 'mcp_share_identifiers', 'mcp_share_documents', 'mcp_apply_in_app'],
         'routes' => [['GET', '/api/mcp/journal'], ['GET', '/api/mcp/proposals'], ['GET', '/api/mcp/status'],
                      ['POST', '/api/mcp/proposals/p_k7/apply'], ['DELETE', '/api/mcp/proposals/p_k7']],
         'terms' => ['de' => ['KI-Schnittstelle', 'Kennnummern', 'Originale', 'Vorschläge'], 'en' => ['AI interface', 'identifiers', 'originals', 'proposals']]],
        ['de' => 'Vorgabe für alle', 'en' => 'the default for everyone', 'admin' => true,
         'keys' => ['language', 'country', 'currency', 'timezone'], 'routes' => [['POST', '/api/settings/country']],
         'terms' => ['de' => ['Vorgabe für alle', 'Land', 'Währung', 'Zeitzone'], 'en' => ['default for everyone', 'country', 'currency', 'time zone']]],
        // v3.15.0 (B-59) — dazu der Wetterabgleich von Hand (der automatische beim Start bleibt für alle)
        ['de' => 'Hinweis auf neue Versionen', 'en' => 'notice of new versions', 'admin' => true,
         'keys' => ['update_check', 'location_name', 'latitude', 'longitude', 'weather_auto_fill'],
         'routes' => [['POST', '/api/temperatures/sync-open-meteo'], ['POST', '/api/temperatures/sync-open-meteo?reload=1'],
                      ['POST', '/api/temperatures/sync-open-meteo?auto=1&start=2020-01-01']],
         'terms' => ['de' => ['neue Versionen', 'Standort', 'Wetter'], 'en' => ['new versions', 'location', 'weather']]],
        ['de' => 'Speicher für Belege', 'en' => 'storage for receipts', 'admin' => true, 'keys' => ['attachments_max_mb'], 'routes' => [],
         'terms' => ['de' => ['Speicher', 'Belege'], 'en' => ['storage', 'receipts']]],
        // v3.15.0 (#104, W2-92) — Posteingang ausblenden gilt für den Haushalt und die KI-Schnittstelle
        ['de' => 'Posteingang ausblenden', 'en' => 'hiding the inbox', 'admin' => true, 'keys' => ['inbox_hidden'], 'routes' => [],
         'terms' => ['de' => ['Posteingang ausblenden'], 'en' => ['hiding the inbox']]],
        ['de' => 'Angaben für Briefe', 'en' => 'details for letters', 'admin' => false,
         'keys' => ['letter_sender_name' => 'Familie Muster', 'letter_sender_address' => "Musterweg 1\n12345 Musterstadt",
                    'letter_supply_address' => 'Musterweg 1, 12345 Musterstadt'], 'routes' => []],
        ['de' => 'der Schalter „Nur Verwalter', 'en' => 'the switch “Only admins', 'admin' => true, 'keys' => ['letters_admin_only'], 'routes' => [],
         'terms' => ['de' => ['der Schalter'], 'en' => ['the switch']]],
    ];

    private const DOCS = ['de' => 'docs/anleitungen/benutzer.md', 'en' => 'docs/en/anleitungen/benutzer.md'];

    /** @return list<string> */
    private static function constant(string $name): array
    {
        return (new \ReflectionClassConstant(App::class, $name))->getValue();
    }

    /** @return list<string> Schlüssel einer Zeile (bei Mitgliedern die Schlüssel der Wertliste) */
    private static function keysOf(array $row): array
    {
        return array_is_list($row['keys']) ? $row['keys'] : array_keys($row['keys']);
    }

    /**
     * Zeilen der Tabelle in § 4: erste Spalte und die Häkchen von Verwaltung und Mitglied.
     *
     * @return list<array{label:string, admin:string, member:string}>
     */
    private static function table(string $lang): array
    {
        $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . self::DOCS[$lang]);
        self::assertSame(1, preg_match('/^## 4\. .*?$(.*?)^## 5\. /msu', $md, $m), self::DOCS[$lang] . ': § 4 fehlt');
        $rows = [];
        foreach (preg_split('/\R/u', $m[1]) as $line) {
            if (!str_starts_with($line, '|') || str_starts_with($line, '|---') || str_starts_with($line, '| |')) continue;
            $cells = array_map('trim', explode('|', trim($line, " \t|")));
            self::assertCount(3, $cells, self::DOCS[$lang] . ": Zeile mit drei Spalten erwartet: $line");
            $rows[] = ['label' => $cells[0], 'admin' => $cells[1], 'member' => $cells[2]];
        }
        return $rows;
    }

    /** Zeile „nur Verwalter“: Verwaltung ✓, Mitglied —; sonst beide ✓ (die Briefangaben mit Bedingung in Klammern). */
    private static function adminOnlyRow(array $r): ?bool
    {
        if ($r['admin'] !== '✓') return null;
        if ($r['member'] === '—') return true;
        return str_starts_with($r['member'], '✓') ? false : null;
    }

    public function testEachRowOfTheTableIsBackedInTheSameOrder(): void
    {
        foreach (['de', 'en'] as $lang) {
            $table = self::table($lang);
            self::assertCount(count(self::ROWS), $table, self::DOCS[$lang] . ': Zeilen der Tabelle ≠ Belege in ROWS ('
                . implode(' | ', array_column($table, 'label')) . ')');
            foreach (self::ROWS as $i => $row) {
                $hits = array_keys(array_filter($table, fn($r) => mb_stripos($r['label'], $row[$lang]) !== false));
                self::assertSame([$i], $hits, self::DOCS[$lang] . ": „{$row[$lang]}“ als Zeile " . ($i + 1) . ' erwartet');
                self::assertSame($row['admin'], self::adminOnlyRow($table[$i]), self::DOCS[$lang] . ": Häkchen der Zeile „{$table[$i]['label']}“");
                self::assertNotSame([], [...self::keysOf($row), ...$row['routes']], "Zeile „{$row['de']}“ ohne Beleg");
            }
        }
    }

    /**
     * v3.15.0 (#121) — Wer die Liste „Wieder in Betrieb“ nach dem Einspielen abschließt (POST/DELETE /api/backup/followup),
     * ist Verwaltung; die Zeile „Sicherung einspielen“ nennt die Liste mit dem Namen aus der Oberfläche
     * (`onboarding.restore.group.title`, Lektion 113). Bis v3.14 fehlte sie in der Tabelle.
     */
    public function testTheRestoreRowNamesTheList(): void
    {
        foreach (['de', 'en'] as $lang) {
            $cat = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
            $name = (string)($cat['onboarding']['restore']['group']['title'] ?? '');
            self::assertNotSame('', $name, "$lang: Name der Liste fehlt im Katalog");
            $row = array_values(array_filter(self::table($lang), fn($r) => mb_stripos($r['label'], $lang === 'de' ? 'Sicherung einspielen' : 'restore a backup') !== false));
            self::assertCount(1, $row, self::DOCS[$lang] . ': Zeile zum Einspielen');
            self::assertStringContainsString($name, $row[0]['label'], self::DOCS[$lang] . ": die Zeile nennt „{$name}“");
            self::assertTrue(self::adminOnlyRow($row[0]), 'nur Verwaltung');
        }
    }

    public function testGermanAndEnglishShowTheSameRoles(): void
    {
        $de = self::table('de');
        $en = self::table('en');
        self::assertCount(count($de), $en, 'EN hat eine andere Zahl von Zeilen als DE');
        foreach ($de as $i => $r) {
            self::assertSame(self::adminOnlyRow($r), self::adminOnlyRow($en[$i]), "Zeile „{$r['label']}“ / „{$en[$i]['label']}“: andere Rolle in EN");
        }
    }

    public function testEveryAdminSettingFallsUnderOneAdminOnlyRow(): void
    {
        $admin = self::constant('ADMIN_SETTINGS');
        $memberOk = [...self::constant('MEMBER_SETTINGS'), ...SettingsService::LETTER_KEYS];
        $covered = [];
        foreach (self::ROWS as $row) {
            foreach (self::keysOf($row) as $k) {
                if ($row['admin']) {
                    self::assertContains($k, $admin, "„{$row['de']}“: $k ist kein Schlüssel nur für Verwalter");
                    self::assertNotContains($k, $covered, "$k steht unter zwei Zeilen");
                    $covered[] = $k;
                } else {
                    self::assertContains($k, $memberOk, "„{$row['de']}“: $k dürfen Mitglieder nicht ändern");
                }
            }
        }
        $missing = array_values(array_diff($admin, $covered));
        self::assertSame([], $missing, 'Schlüssel nur für Verwalter ohne Zeile in der Tabelle');
    }

    public function testNothingAnAdminOnlyRowNamesStandsInAMemberRow(): void
    {
        foreach (['de', 'en'] as $lang) {
            $table = self::table($lang);
            foreach (self::ROWS as $i => $row) {
                if (!$row['admin']) continue;
                self::assertNotEmpty($row['terms'][$lang] ?? [], "„{$row['de']}“: Begriffe ($lang) fehlen");
                foreach ($row['terms'][$lang] as $term) {
                    self::assertNotFalse(mb_stripos($table[$i]['label'] ?? '', $term), self::DOCS[$lang] . ": „{$term}“ fehlt in der Zeile „{$row[$lang]}“");
                }
                foreach (self::ROWS as $j => $other) {
                    if ($other['admin'] || !isset($table[$j])) continue;
                    foreach ($row['terms'][$lang] as $term) {
                        self::assertFalse(mb_stripos($table[$j]['label'], $term), self::DOCS[$lang]
                            . ": „{$term}“ (nur Verwalter, Zeile „{$row[$lang]}“) steht in der Zeile für Mitglieder „{$table[$j]['label']}“");
                    }
                }
            }
        }
    }

    public function testEveryPathTheCodeLocksHasAnAdminOnlyRow(): void
    {
        $m = new \ReflectionMethod(App::class, 'adminOnly');
        $src = implode('', array_slice((array)file($m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
        preg_match_all("#'(/api/[^']*)'#", $src, $plain);
        preg_match_all("#'\\#\\^(/api/[^\\#]*)\\$\\#'#", $src, $patterns);
        self::assertNotEmpty($plain[1], 'adminOnly ohne Pfade? Die Suche im Quelltext greift nicht mehr');
        self::assertNotEmpty($patterns[1], 'adminOnly ohne Muster? Die Suche im Quelltext greift nicht mehr');
        $paths = [];
        foreach (self::ROWS as $row) {
            if ($row['admin']) foreach ($row['routes'] as [, $p]) $paths[] = $p;
        }
        foreach ($plain[1] as $lit) {
            // `/api/settings` sperrt die Schlüssel aus ADMIN_SETTINGS, belegt in testEveryAdminSettingFallsUnderOneAdminOnlyRow
            if ($lit === '/api/settings') continue;
            $hit = array_filter($paths, fn($p) => $p === $lit || str_starts_with($p, $lit));
            self::assertNotEmpty($hit, "adminOnly sperrt $lit, die Tabelle hat dafür keine Zeile (Route in ROWS)");
        }
        foreach ($patterns[1] as $re) {
            $hit = array_filter($paths, fn($p) => preg_match('#^' . $re . '$#', $p) === 1);
            self::assertNotEmpty($hit, "adminOnly sperrt #^$re\$#, die Tabelle hat dafür keine Zeile (Route in ROWS)");
        }
    }

    private function login(string $name, string $password): array
    {
        $r = $this->request('POST', '/api/session', ['Content-Type: application/json'], json_encode(['name' => $name, 'password' => $password]));
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        return ['Cookie: et_session=' . ($m[1] ?? '')];
    }

    /** @return array{status:int, code:?string, body:string} */
    private function call(array $who, string $method, string $path, mixed $payload = null): array
    {
        $body = $payload !== null ? json_encode($payload) : (in_array($method, ['POST', 'PATCH', 'PUT'], true) ? '{}' : null);
        $res = $this->request($method, $path, array_merge($body !== null ? ['Content-Type: application/json'] : [], $who), $body);
        return ['status' => $res['status'], 'code' => json_decode($res['body'], true)['code'] ?? null, 'body' => substr($res['body'], 0, 300)];
    }

    public function testTheServerHoldsEveryRow(): void
    {
        $this->startServer();
        $r = $this->request('POST', '/api/session/password', ['Content-Type: application/json'], json_encode(['password' => 'Verwalter-Probe-7']));
        preg_match('/et_session=([^;]+)/', $r['headers']['set-cookie'] ?? '', $m);
        $admin = ['Cookie: et_session=' . ($m[1] ?? '')];
        $this->json('POST', '/api/users', ['name' => 'Kim', 'password' => 'kims-passwort-4', 'role' => 'member'], $admin);
        $member = $this->login('Kim', 'kims-passwort-4');

        foreach (self::ROWS as $row) {
            foreach ($row['routes'] as [$method, $path]) {
                $res = $this->call($member, $method, $path);
                if ($row['admin']) {
                    self::assertSame([403, 'errors.auth.adminOnly'], [$res['status'], $res['code']], "„{$row['de']}“: $method $path als Mitglied: {$res['body']}");
                } else {
                    self::assertNotSame('errors.auth.adminOnly', $res['code'], "„{$row['de']}“: $method $path als Mitglied gesperrt");
                    self::assertNotSame(403, $res['status'], "„{$row['de']}“: $method $path als Mitglied: {$res['body']}");
                }
            }
            if ($row['admin']) {
                // ein Wert, den keine Einstellung hat: zählt als Änderung (403 vor 400)
                foreach ($row['keys'] as $k) {
                    $res = $this->call($member, 'PATCH', '/api/settings', [$k => 'k7-probe']);
                    self::assertSame([403, 'errors.auth.adminOnly'], [$res['status'], $res['code']], "„{$row['de']}“: $k als Mitglied: {$res['body']}");
                }
            } else {
                foreach ($row['keys'] as $k => $v) {
                    $res = $this->call($member, 'PATCH', '/api/settings', [$k => $v]);
                    self::assertSame(200, $res['status'], "„{$row['de']}“: $k als Mitglied: {$res['body']}");
                    self::assertEquals($v, $this->json('GET', '/api/settings', null, $member)[$k] ?? null, "„{$row['de']}“: $k nicht gespeichert");
                }
            }
        }

        // die Bedingung der Briefangaben: mit „Nur Verwalter ändern diese Angaben“ gesperrt
        self::assertSame(200, $this->call($admin, 'PATCH', '/api/settings', ['letters_admin_only' => true])['status']);
        foreach (SettingsService::LETTER_KEYS as $k) {
            $res = $this->call($member, 'PATCH', '/api/settings', [$k => 'Familie Probe']);
            self::assertSame([403, 'errors.auth.adminOnly'], [$res['status'], $res['code']], "$k bei „Nur Verwalter“: {$res['body']}");
        }
    }
}
