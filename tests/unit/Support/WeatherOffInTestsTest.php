<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket E, E6) — Tests und Farm fragen nicht bei Open-Meteo: Jeder Server, den eine Runde startet, läuft mit
 * `ET_WEATHER=off` (die eine Sperre in WeatherService::httpGet, Paket C5).
 *
 * - Node-Suiten: Jeder `php -S` einer Suite setzt die Variable selbst, unabhängig vom Aufrufer.
 * - CI: die Jobs `test` (Server der Node-Suiten) und `phpunit`; Testserver von PHPUnit setzen sie ab Werk
 *   (HttpServerTestCase, TestServerWeatherOffTest).
 * - Zeitreise: für die ganze Runde, PHPUnit parallel je Stichtag (tools/phpunit-parallel.php).
 * - Farm: jeder Container der App (tools/farm/compose.yml).
 *
 * Eine neue Suite mit eigenem Server oder ein neuer Container der App ohne die Sperre wird hier rot.
 */
final class WeatherOffInTestsTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function read(string $rel): string
    {
        return (string)file_get_contents(self::root() . '/' . $rel);
    }

    /** @return list<string> Node-Suiten und Werkzeuge der Suiten, die einen eigenen PHP-Server starten */
    private static function serverSuites(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/tests', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen(self::root()) + 1);
            if (preg_match('/\.(mjs|js)$/', $rel) && str_contains(self::read($rel), "spawn('php', ['-S'")) $out[] = $rel;
        }
        $out[] = 'tools/build-demo.mjs';   // baut die Demo für tests/demo.test.mjs
        sort($out);
        return $out;
    }

    public function testEveryNodeSuiteStartsItsServerWithoutTheWeatherRequest(): void
    {
        $suites = self::serverSuites();
        self::assertGreaterThanOrEqual(11, count($suites), 'die Suche findet die Suiten mit eigenem Server: ' . implode(', ', $suites));
        foreach ($suites as $rel) {
            $src = self::read($rel);
            $servers = substr_count($src, "spawn('php', ['-S'");
            self::assertGreaterThanOrEqual(1, $servers, $rel);
            self::assertGreaterThanOrEqual($servers, substr_count($src, "ET_WEATHER: 'off'"),
                "$rel: jeder php -S mit ET_WEATHER: 'off' in seiner Umgebung ($servers Server)");
        }
    }

    /** Job-Ebene in ci.yml: `env:` mit vier Leerzeichen im Block des Jobs, vor den Schritten */
    public function testTheCiJobsWithTestsRunWithoutTheWeatherRequest(): void
    {
        $ci = self::read('.github/workflows/ci.yml');
        foreach (['test', 'phpunit'] as $job) {
            self::assertSame(1, preg_match('/^  ' . $job . ':\n(.*?)^    steps:/ms', $ci, $m), "Job $job gefunden");
            self::assertMatchesRegularExpression('/^    env:\n(      [A-Z_]+: .*\n)*      ET_WEATHER: "off"\n/m', $m[1],
                "Job $job: ET_WEATHER auf Ebene des Jobs");
        }
    }

    public function testTheTimeTravelRunsWithoutTheWeatherRequestAndInParallel(): void
    {
        $zr = self::read('tools/zeitreise.sh');
        $export = strpos($zr, "\nexport ET_WEATHER=off\n");
        self::assertNotFalse($export, 'die ganze Runde ohne Wetterabruf');
        self::assertLessThan(strpos($zr, "\nrun_phpunit() {"), $export, 'vor dem ersten Lauf gesetzt');
        self::assertSame(1, preg_match('/^run_phpunit\(\) \{.*?^\}/ms', $zr, $m));
        self::assertStringContainsString('"$FT" -f "$off" php tools/phpunit-parallel.php -- "${args[@]}"', $m[0],
            'PHPUnit parallel, jeder Prozess unter der verstellten Uhr');
        self::assertStringNotContainsString('ET_HA_FAKE_PORT', $m[0], 'kein fester Port für alle Prozesse');
        self::assertStringNotContainsString('--no-coverage', $m[0], 'den Schalter setzt der Läufer selbst');
    }

    public function testEveryAppContainerOfTheFarmRunsWithoutTheWeatherRequest(): void
    {
        $yml = self::read('tools/farm/compose.yml');
        self::assertSame(1, preg_match('/^services:\n(.*?)^networks:/ms', $yml, $m));
        preg_match_all('/^  ([a-z0-9-]+):\n((?:(?!^  [a-z0-9-]+:\n).*\n)*)/m', $m[1], $blocks, PREG_SET_ORDER);
        $app = [];
        foreach ($blocks as [, $name, $body]) {
            if (!str_contains($body, 'image: ${FARM_IMAGE')) continue;   // Image aus dem Arbeitsstand bzw. der Update-Weg
            $app[] = $name;
            self::assertMatchesRegularExpression('/^    environment:\n(      [A-Z_]+: .*\n)*      ET_WEATHER: "off"\n/m', $body, $name);
        }
        sort($app);
        self::assertSame(['apache-php84', 'apache-php85', 'energietracker', 'energietracker-proxy', 'energietracker-rootless', 'et-update'], $app,
            'alle Container der App');
    }

    /** Die Daten der Farm: Nach jedem Beispielhaushalt (er bringt weather_auto_fill: true mit) ist der Abgleich aus. */
    public function testTheFarmDataSwitchTheAutomaticWeatherFillOff(): void
    {
        $src = self::read('tools/farm/pruefen.mjs');
        self::assertSame(1, preg_match('/^async function ohneWetterabruf\(base\) \{\n(.*?)^\}/ms', $src, $m), 'Hilfe ohneWetterabruf');
        self::assertStringContainsString("api(base, 'PATCH', '/settings', { json: { weather_auto_fill: false } })", $m[1]);
        $imports = preg_match_all("/^( +)const imp = await api\((\w+), 'POST', '\/demo\/import'.*\n\\1check\(.*\n(?:\\1 .*\n)*\\1await ohneWetterabruf\(\\2\);\n/m", $src);
        self::assertSame(substr_count($src, "'POST', '/demo/import'"), $imports, 'jeder Beispielhaushalt der Farm, gleich nach seiner Prüfung');
        self::assertGreaterThanOrEqual(4, $imports);
    }

    public function testTheTestDocsSayItInBothLanguages(): void
    {
        $de = (string)preg_replace('/\s+/', ' ', self::read('docs/entwicklung/tests.md'));
        $en = (string)preg_replace('/\s+/', ' ', self::read('docs/en/entwicklung/tests.md'));
        self::assertStringContainsString('**Kein Test fragt Open-Meteo:** Testserver laufen mit `ET_WEATHER=off`', $de);
        self::assertStringContainsString('**No test asks Open-Meteo:** test servers run with `ET_WEATHER=off`', $en);
        self::assertStringContainsString('**Die Zeitreise** (`tools/zeitreise.sh`) fährt PHPUnit seit v3.14.0 je Stichtag über `tools/phpunit-parallel.php`', $de);
        self::assertStringContainsString('**The time travel** (`tools/zeitreise.sh`) runs PHPUnit through `tools/phpunit-parallel.php` for every date', $en);
        self::assertStringNotContainsString('ihn nutzen die CI und die Zeitreise', $de, 'die Zeitreise läuft nicht mehr nacheinander');
        self::assertStringNotContainsString('CI and the time travel use it', $en);
    }
}
