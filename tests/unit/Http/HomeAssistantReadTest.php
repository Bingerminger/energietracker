<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\HomeAssistant\ReadMarker;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Home Assistant ist „verbunden“, wenn ein Token angelegt ist **oder** Home Assistant in den letzten 7 Tagen
 * gelesen hat (`GET /api/summary` bzw. `/api/todo` mit einer Kennung, die mit `HomeAssistant/` beginnt). Liest die
 * Integration ohne Token (offener Modus, App für Home Assistant), stand bis hier „nicht eingerichtet“. Gemerkt wird nur der
 * Zeitpunkt, außerhalb der Einstellungen und nicht in der Sicherung, höchstens einmal je Stunde geschrieben. Den Stand
 * nennen `GET /api/auth/token` (`last_read_at`, `connected`, nur Verwalter) und der Hauszustand (`connections`).
 */
#[CoversNothing]
final class HomeAssistantReadTest extends HttpServerTestCase
{
    private const HA = 'User-Agent: HomeAssistant/2026.12.0 aiohttp/3.13.2 Python/3.13';

    /** ein neues Haus ohne Zähler (wie die frisch installierte App für Home Assistant) */
    protected bool $defaultMeters = false;

    /** @return array<string,mixed> */
    private function token(): array
    {
        return (array)$this->json('GET', '/api/auth/token');
    }

    private function marker(): mixed
    {
        $f = $this->dataDir . '/' . ReadMarker::FILE;
        return is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    }

    public function testAReadFromHomeAssistantMakesTheConnectionOn(): void
    {
        $this->startServer(['language' => 'de']);
        $before = $this->token();
        self::assertTrue(array_key_exists('last_read_at', $before) && array_key_exists('connected', $before), json_encode($before));
        self::assertSame([false, null, false], [$before['enabled'], $before['last_read_at'], $before['connected']], json_encode($before));
        self::assertNotContains('homeassistant', $this->json('GET', '/api/settings')['household_state']['connections']);

        self::assertSame(200, $this->request('GET', '/api/summary', [self::HA])['status']);
        $after = $this->token();
        self::assertTrue($after['connected'], 'ohne Token, aber gelesen: verbunden');
        self::assertFalse($after['enabled'], 'der Token bleibt, wie er ist');
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', (string)$after['last_read_at']);
        self::assertContains('homeassistant', $this->json('GET', '/api/settings')['household_state']['connections'], 'Hauszustand sagt dasselbe');
    }

    public function testOnlyHomeAssistantReadingSummaryOrTodoCounts(): void
    {
        $this->startServer(['language' => 'de']);
        foreach ([[], ['User-Agent: curl/8.7.1'], ['User-Agent: Mozilla/5.0 (X11) HomeAssistant/2026.12.0'], ['User-Agent: homeassistant/2026.12.0']] as $h) {
            $this->request('GET', '/api/summary', $h);
            $this->request('GET', '/api/todo', $h);
        }
        $this->request('GET', '/api/agenda', [self::HA]);
        self::assertNull($this->marker(), 'kein anderer Aufrufer, kein anderer Weg');
        self::assertFalse($this->token()['connected']);
        self::assertSame(200, $this->request('GET', '/api/todo', [self::HA])['status']);
        self::assertIsString($this->marker()['read_at'] ?? null, '/api/todo zählt wie /api/summary');
    }

    public function testOnlyTheTimeIsKeptAtMostHourlyAndNeitherInSettingsNorInTheBackup(): void
    {
        $this->startServer(['language' => 'de']);
        $this->request('GET', '/api/summary', [self::HA]);
        $m = $this->marker();
        self::assertSame(['read_at'], array_keys((array)$m), 'nur der Zeitpunkt');
        // vor 30 Minuten gelesen: bleibt; vor zwei Stunden: neu
        $half = date('c', time() - 1800);
        file_put_contents($this->dataDir . '/' . ReadMarker::FILE, json_encode(['read_at' => $half]));
        $this->request('GET', '/api/summary', [self::HA]);
        self::assertSame($half, $this->marker()['read_at'], 'höchstens einmal je Stunde');
        $two = date('c', time() - 7200);
        file_put_contents($this->dataDir . '/' . ReadMarker::FILE, json_encode(['read_at' => $two]));
        $this->request('GET', '/api/summary', [self::HA]);
        self::assertNotSame($two, $this->marker()['read_at'], 'nach einer Stunde neu');
        $stamp = (string)$this->marker()['read_at'];
        self::assertStringNotContainsString($stamp, (string)file_get_contents($this->dataDir . '/settings.json'), 'nicht in den Einstellungen');
        self::assertStringNotContainsString('read_at', json_encode($this->json('GET', '/api/settings')), 'nicht in GET /api/settings');
        $backup = $this->request('GET', '/api/backup/export')['body'];
        self::assertStringContainsString('backup_version', $backup);
        self::assertStringNotContainsString('"read_at"', $backup, 'nicht in der Sicherung');
        self::assertStringNotContainsString('ha_read', $backup);
    }

    /**
     * Der Merker ist keine Eingabe einer Rechnung: Sein Schreiben ändert weder den Stand der gemerkten Ergebnisse noch die
     * Kennung (ETag) der Zusammenfassung. Sonst verlöre gerade die Abfrage von Home Assistant einmal je Stunde den
     * Zwischenspeicher. Und ein leeres Haus bleibt „neu“, auch wenn Home Assistant liest (der Assistent kommt wie beim
     * ersten Start).
     */
    public function testTheMarkIsNoInputAndAnEmptyHouseStaysNew(): void
    {
        $this->startServer(['language' => 'de']);
        self::assertSame('new', $this->json('GET', '/api/settings')['household_state']['state']);
        $tag = fn(array $h = []): ?string => $this->request('GET', '/api/summary', $h)['headers']['etag'] ?? null;
        sleep(3);   // ResultCache::SETTLE_SECONDS: sonst gälte jede Eingabe als „eben geschrieben“
        $before = $tag();
        self::assertNotNull($before, 'Zusammenfassung mit ETag');
        self::assertSame($before, $tag(), 'ohne Änderung dieselbe Kennung');
        $tag([self::HA]);
        self::assertIsString($this->marker()['read_at'] ?? null, 'Merker geschrieben');
        self::assertSame($before, $tag(), 'nach dem Merker dieselbe Kennung (keine Eingabe)');
        $s = $this->json('GET', '/api/settings')['household_state'];
        self::assertSame('new', $s['state'], 'Lesen allein macht ein leeres Haus nicht eingerichtet');
        self::assertContains('homeassistant', $s['connections']);
    }

    public function testSevenDaysWindowOnTheServer(): void
    {
        $this->startServer(['language' => 'de']);
        file_put_contents($this->dataDir . '/' . ReadMarker::FILE, json_encode(['read_at' => date('c', time() - 6 * 86400)]));
        self::assertTrue($this->token()['connected'], 'vor sechs Tagen gelesen');
        self::assertContains('homeassistant', $this->json('GET', '/api/settings')['household_state']['connections']);
        file_put_contents($this->dataDir . '/' . ReadMarker::FILE, json_encode(['read_at' => date('c', time() - 8 * 86400)]));
        $s = $this->token();
        self::assertFalse($s['connected'], 'vor acht Tagen gelesen');
        self::assertIsString($s['last_read_at'], 'der Zeitpunkt bleibt sichtbar');
        self::assertNotContains('homeassistant', $this->json('GET', '/api/settings')['household_state']['connections']);
        self::assertSame(201, $this->request('POST', '/api/auth/token', ['Content-Type: application/json', "Origin: {$this->base}"], '{}')['status']);
        self::assertTrue($this->token()['connected'], 'mit Token verbunden');
        self::assertContains('homeassistant', $this->json('GET', '/api/settings')['household_state']['connections']);
    }

    /** Was die Doku sagt, hält der Code: API-Referenz (Marker ha-read), Ansichten, Datenmodell; Namen aus dem Katalog. */
    public function testTheDocsSayTheOneRule(): void
    {
        $root = dirname(__DIR__, 3);
        $flat = fn(string $rel): string => (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$rel"));
        $cat = function (string $lang, string $key) use ($root): string {
            $d = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            foreach (explode('.', $key) as $p) $d = $d[$p] ?? null;
            return (string)$d;
        };
        foreach (['de' => 'docs', 'en' => 'docs/en'] as $lang => $dir) {
            $api = $flat("$dir/referenz/api.md");
            $at = strpos($api, '<!-- doc-claim: ha-read -->');
            self::assertNotFalse($at, "$lang: Marker ha-read");
            $claim = substr($api, $at, 900);
            foreach (['`last_read_at`', '`connected`', '`GET /api/summary`', '`GET /api/todo`', '`' . ReadMarker::UA_PREFIX . '`', 'data/' . ReadMarker::FILE,
                (string)ReadMarker::WINDOW_DAYS, '`household_state.connections`'] as $want) {
                self::assertStringContainsString($want, $claim, "$lang: API nennt $want");
            }
            // die Regel selbst, als ein Satz: Token **oder** in den letzten WINDOW_DAYS Tagen gelesen
            $rule = $lang === 'de' ? '/Token ist angelegt oder Home Assistant hat in den letzten ' . ReadMarker::WINDOW_DAYS . ' Tagen gelesen/u'
                : '/token exists or Home Assistant has read within the last ' . ReadMarker::WINDOW_DAYS . ' days/u';
            self::assertMatchesRegularExpression($rule, $claim, "$lang: API nennt die Regel");
            $views = $flat("$dir/referenz/ansichten.md");
            $lastRead = trim(str_replace('{when}', '', $cat($lang, 'settings.ha.lastRead')));
            self::assertStringContainsString($lastRead, $views, "$lang: Ansichten nennen „{$lastRead} …“");
            self::assertMatchesRegularExpression('/' . preg_quote($cat($lang, 'connections.tag.active'), '/') . '.{0,120}' . ReadMarker::WINDOW_DAYS . '/u', $views, "$lang: Zeile aktiv mit Token oder in 7 Tagen gelesen");
            self::assertMatchesRegularExpression('/' . preg_quote(ReadMarker::FILE, '/') . '[^\n]*' . ($lang === 'de' ? 'nicht im Backup' : 'not in the backup') . '/u',
                (string)file_get_contents("$root/$dir/referenz/datenmodell.md"), "$lang: Datenmodell");
        }
    }

    /** Die gemeinsamen Fälle (tests/fixtures/ha-connected.json), dieselben liest die Oberfläche (tests/onboarding.test.mjs). */
    public function testTheSharedCases(): void
    {
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/fixtures/ha-connected.json'), true, 512, JSON_THROW_ON_ERROR);
        $now = (int)strtotime($fx['now']);
        self::assertGreaterThanOrEqual(6, count($fx['cases']));
        foreach ($fx['cases'] as $c) {
            self::assertSame($c['connected'], ReadMarker::connected(['enabled' => $c['token']], $c['read_at'], $now), $c['name']);
        }
        self::assertTrue(ReadMarker::fromHomeAssistant('HomeAssistant/2026.12.0 aiohttp/3.13.2 Python/3.13'));
        self::assertFalse(ReadMarker::fromHomeAssistant('python-requests/2.32 HomeAssistant/2026.12.0'));
    }
}
