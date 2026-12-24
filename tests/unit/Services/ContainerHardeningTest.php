<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\TestCase;

/**
 * v3.4.0 (N1020) — Container und Lieferkette: php-fpm nur intern, PHP 8.5 im
 * Image und in der CI, gehärtetes Compose-Beispiel = CI-Probe, wöchentlicher
 * Neubau mit Scan, Fremd-Actions per Commit-SHA, Rechte der Workflows.
 * Die Prüfungen am laufenden Container macht der CI-Job `docker`; hier steht,
 * dass Dateien und Doku zueinander passen.
 */
final class ContainerHardeningTest extends TestCase
{
    private static function file(string $rel): string
    {
        $path = dirname(__DIR__, 3) . '/' . $rel;
        self::assertFileExists($path);
        return (string)file_get_contents($path);
    }

    public function testPhpFpmListensOnLoopbackOnly(): void
    {
        $docker = self::file('Dockerfile');
        self::assertSame(1, preg_match('#COPY docker/(\S+) /usr/local/etc/php-fpm\.d/(zzz-[a-z-]+\.conf)#', $docker, $m),
            'eigene Pool-Datei fehlt im Image');
        self::assertGreaterThan(0, strcmp($m[2], 'zz-docker.conf'), 'lädt nach zz-docker.conf des Basis-Images (listen = 9000)');
        $pool = self::file('docker/' . $m[1]);
        self::assertMatchesRegularExpression('/^\[www\]$/m', $pool);
        self::assertMatchesRegularExpression('/^listen = 127\.0\.0\.1:9000$/m', $pool);
        self::assertMatchesRegularExpression('/^listen\.allowed_clients = 127\.0\.0\.1$/m', $pool);
        preg_match_all('/fastcgi_pass ([^;]+);/', self::file('docker/nginx.conf'), $pass);
        self::assertNotEmpty($pass[1]);
        self::assertSame(['127.0.0.1:9000'], array_values(array_unique($pass[1])), 'nginx spricht php-fpm nur über Loopback an');
        $ci = self::file('.github/workflows/ci.yml');
        self::assertStringContainsString('Port 9000 nur intern', $ci, 'CI prüft am laufenden Container');
    }

    /**
     * v3.15.0 — Image auf PHP 8.6 (#97), die CI prüft 8.4 bis 8.6. Das Basis-Image bringt ab 8.6 kein mbstring mehr mit:
     * Das Image baut es wie bis 8.5 gegen oniguruma (zur Laufzeit gebraucht) und räumt die Bauwerkzeuge danach weg; dass
     * der Bau jede Erweiterung der App prüft, hält ImageExtensionsTest. Der Name stammt aus v3.4.0 und bleibt: Ältere
     * Gegenproben rufen den Test über ihn auf (ein neuer Name ließe sie still grün).
     */
    public function testImageAndCiRunPhp85(): void
    {
        $docker = self::file('Dockerfile');
        // v3.5.0 (N1024) — gemeinsame Stufe `base` für Standard und „ohne root“
        self::assertMatchesRegularExpression('/^FROM php:8\.6-fpm-alpine AS base$/m', $docker);
        self::assertStringContainsString('extension_loaded("Zend OPcache")', $docker, 'OPcache ist ab 8.5 eingebaut: nur einschalten, wenn nicht geladen');
        $base = (string)preg_replace('/^\s*#.*\n/m', '', $docker);
        self::assertMatchesRegularExpression('/&& apk add --no-cache nginx oniguruma \\\\\n/', $base, 'oniguruma zur Laufzeit');
        self::assertMatchesRegularExpression('/&& apk add --no-cache --virtual \.mbstring-build \$PHPIZE_DEPS oniguruma-dev \\\\\n\s+&& docker-php-ext-install mbstring \\\\\n\s+&& apk del --no-network \.mbstring-build \\\\\n/',
            $base, 'mbstring gebaut, Bauwerkzeuge danach entfernt');
        $ci = self::file('.github/workflows/ci.yml');
        // v3.13.0 — Mindestversion 8.4 (8.3 hing in der CI in einer C-Funktion von PHP); v3.15.0 — dazu 8.6
        self::assertSame(2, substr_count($ci, 'php: ["8.4", "8.5", "8.6"]'), 'lint-php und phpunit prüfen 8.4 bis 8.6');
        // setup-php führt 8.6 erst ab 2.41.0 als stabil (2.40.0: „nightly“); jede Einrichtung in ci.yml mit derselben Fassung
        preg_match_all('/uses: shivammathur\/setup-php@([0-9a-f]{40}) # (\d+\.\d+\.\d+)$/m', $ci, $pins, PREG_SET_ORDER);
        self::assertCount(3, $pins, 'setup-php in test, lint-php und phpunit');
        foreach ($pins as [, , $version]) {
            self::assertTrue(version_compare($version, '2.41.0', '>='), "setup-php $version kennt PHP 8.6 nur als nightly");
        }
        self::assertCount(1, array_unique(array_column($pins, 1)), 'eine Fassung von setup-php in ci.yml');
    }

    /**
     * v3.15.0 — Wo die Doku sagt, welche PHP-Versionen die CI prüft, nennt sie die kleinste und die größte der Matrix
     * (bis v3.14 ohne Test; „die CI prüft 8.4 und 8.5“ stand in Anleitung, INSTALL und CONTRIBUTING fest).
     */
    public function testTheDocsNameTheVersionsTheCiChecks(): void
    {
        preg_match_all('/^\s*php: \[([^\]]+)\]/m', self::file('.github/workflows/ci.yml'), $lists);
        $ci = [];
        foreach ($lists[1] as $l) foreach (explode(',', $l) as $v) $ci[] = trim($v, " \"");
        usort($ci, 'version_compare');
        self::assertNotEmpty($ci, 'Matrix in ci.yml');
        $range = [$ci[0], $ci[count($ci) - 1]];
        $claims = [
            'INSTALL.de.md'                   => '/die CI prüft (\d+\.\d+) bis (\d+\.\d+)/',
            'INSTALL.md'                      => '/CI tests (\d+\.\d+) to (\d+\.\d+)/',
            'CONTRIBUTING.de.md'              => '/die CI prüft (\d+\.\d+) bis (\d+\.\d+)/',
            'CONTRIBUTING.md'                 => '/the CI checks (\d+\.\d+) to (\d+\.\d+)/',
            'docs/betrieb/installation.md'    => '/die CI prüft (\d+\.\d+) bis (\d+\.\d+)/',
            'docs/en/betrieb/installation.md' => '/CI tests (\d+\.\d+) to (\d+\.\d+)/',
            '.github/dependabot.yml'          => '/die CI prüft (\d+\.\d+) bis (\d+\.\d+)/',
        ];
        foreach ($claims as $file => $p) {
            $text = (string)preg_replace('/\s+/u', ' ', self::file($file));
            self::assertSame(1, preg_match($p, $text, $m), "$file: Stelle $p");
            self::assertSame($range, [$m[1], $m[2]], "$file nennt {$m[1]} bis {$m[2]}, die CI prüft {$range[0]} bis {$range[1]}");
            self::assertDoesNotMatchRegularExpression('/(CI prüft|CI tests|CI checks) \d+\.\d+ (und|and) \d+\.\d+/u', $text, "$file: alte Angabe");
        }
        foreach (['docs/entwicklung/tests.md' => '/seit v3\.15\.0 dazu (\d+\.\d+) wie im Docker-Image/',
                  'docs/en/entwicklung/tests.md' => '/since v3\.15\.0 also (\d+\.\d+) as in the Docker image/'] as $file => $p) {
            self::assertSame(1, preg_match($p, (string)preg_replace('/\s+/u', ' ', self::file($file)), $m), "$file: Stelle $p");
            self::assertSame($range[1], $m[1], "$file: größte geprüfte Version");
        }
    }

    /** v3.15.0 — Die Doku nennt das PHP des Images so, wie das Dockerfile es baut (bis dahin ohne Test). */
    public function testTheDocsNameThePhpOfTheImage(): void
    {
        self::assertSame(1, preg_match('/^FROM php:(\d+\.\d+)-fpm-alpine AS base$/m', self::file('Dockerfile'), $m));
        $claims = [
            'docs/betrieb/docker.md'          => ['/was Energietracker braucht \(PHP (\d+\.\d+), nginx/', '/läuft es auf \*\*PHP (\d+\.\d+)\*\*/'],
            'docs/en/betrieb/docker.md'       => ['/Energietracker needs \(PHP (\d+\.\d+), nginx/', '/runs\s+on \*\*PHP (\d+\.\d+)\*\*/'],
            'docs/betrieb/webserver.md'       => ['/es bringt PHP (\d+\.\d+) mit/'],
            'docs/en/betrieb/webserver.md'    => ['/it ships PHP (\d+\.\d+)/'],
            'docs/einstieg/funktionen.md'     => ['/\*\*Docker\*\* \(amd64 und arm64, mit PHP (\d+\.\d+)\)/'],
            'docs/en/einstieg/funktionen.md'  => ['/\*\*Docker\*\* \(amd64 and arm64, with PHP (\d+\.\d+)\)/'],
            'docs/betrieb/installation.md'    => ['/das Docker-Image bringt seit v\d+\.\d+\.\d+ (\d+\.\d+) mit/'],
            'docs/en/betrieb/installation.md' => ['/the Docker image ships (\d+\.\d+)/'],
            'INSTALL.de.md'                   => ['/das\s+Docker-Image bringt seit v\d+\.\d+\.\d+ (\d+\.\d+) mit/'],
            'INSTALL.md'                      => ['/the\s+Docker image ships (\d+\.\d+)/'],
        ];
        foreach ($claims as $file => $patterns) {
            foreach ($patterns as $p) {
                self::assertSame(1, preg_match($p, self::file($file), $c), "$file: Stelle $p");
                self::assertSame($m[1], $c[1], "$file nennt PHP {$c[1]}, das Image baut {$m[1]}");
            }
        }
        // die Farm holt das Basis-Image vor dem Bau; seit v3.15.0 liest sie es aus dem Dockerfile (bis v3.14 fest 8.5)
        $farm = self::file('tools/farm/farm.sh');
        self::assertStringContainsString("pull_falls_noetig \"\$(sed -n 's/^FROM \\(php:[^ ]*\\) AS base\$/\\1/p' \"\$ROOT/Dockerfile\")\"", $farm);
        self::assertSame(0, preg_match('/php:\d+\.\d+-fpm-alpine/', $farm), 'tools/farm/farm.sh nennt das Basis-Image fest');
    }

    /**
     * v3.13.0 (Paket gegenproben) — Flags und Capabilities der CI-Probe nur aus ihrem eigenen
     * `docker run` (et-hardened … energietracker:ci): Seit v3.5.0 steht `--read-only` auch im Schritt
     * ohne root (et-rootless), eine Suche in der ganzen Datei fand es dort, auch wenn die Probe es verlor.
     *
     * @return list<string> Capabilities der Probe (--cap-add), sortiert
     */
    private static function hardenedCiProbe(string $ci): array
    {
        self::assertSame(1, preg_match('/docker run -d --name et-hardened(.*?)energietracker:ci\n/s', $ci, $run),
            'CI-Probe et-hardened fehlt');
        $probe = $run[1];
        foreach (['--security-opt no-new-privileges:true', '--cap-drop ALL', '--read-only', '--tmpfs /run', '--tmpfs /tmp',
                  '--tmpfs /var/lib/nginx/tmp', '-p 127.0.0.1:8081:80'] as $flag) {
            self::assertStringContainsString($flag, $probe, "CI-Probe ohne $flag");
        }
        preg_match_all('/--cap-add ([A-Z_]+)/', $probe, $caps);
        $caps = array_values(array_unique($caps[1]));
        sort($caps);
        self::assertNotSame([], $caps, 'CI-Probe ohne --cap-add');
        return $caps;
    }

    /** Das gehärtete Beispiel der Doku ist genau das, was die CI startet. */
    public function testHardenedComposeExampleMatchesTheCiProbe(): void
    {
        $caps = self::hardenedCiProbe(self::file('.github/workflows/ci.yml'));
        foreach (['docs/betrieb/docker.md', 'docs/en/betrieb/docker.md'] as $doc) {
            preg_match_all('/```yaml\n(.*?)```/s', self::file($doc), $blocks);
            // v3.5.0 — das Beispiel ohne root prüft RootlessImageTest
            $hardened = array_values(array_filter($blocks[1], fn($y) => str_contains($y, 'read_only:') && !str_contains($y, '-rootless')));
            self::assertCount(1, $hardened, "$doc: gehärtetes Compose-Beispiel fehlt");
            $yaml = $hardened[0];
            foreach (['no-new-privileges:true', 'cap_drop:', '- ALL', 'read_only: true', '- /run', '- /tmp', '- /var/lib/nginx/tmp', '"127.0.0.1:8080:80"'] as $needle) {
                self::assertStringContainsString($needle, $yaml, "$doc: $needle");
            }
            preg_match_all('/^\s+- (CHOWN|SETUID|SETGID|DAC_OVERRIDE|NET_BIND_SERVICE|[A-Z_]+)$/m', (string)strstr($yaml, 'cap_add:'), $docCaps);
            $docCaps = array_values(array_unique(array_filter($docCaps[1], fn($c) => $c !== 'ALL')));
            sort($docCaps);
            self::assertSame($caps, $docCaps, "$doc: dieselben Capabilities wie die CI-Probe");
        }
    }

    public function testWeeklyRebuildWithANonBlockingScan(): void
    {
        $wf = self::file('.github/workflows/docker-rebuild.yml');
        self::assertMatchesRegularExpression("/schedule:\n\s+- cron: '[^']+'/", $wf);
        self::assertStringContainsString("git tag --list 'v*' --sort=-version:refname", $wf, 'baut den neuesten Release-Tag');
        self::assertStringContainsString('no-cache: true', $wf, 'ohne Cache: neues Basis-Image samt Paketen');
        self::assertStringContainsString('continue-on-error: true', $wf, 'der Scan blockiert nicht');
        self::assertStringContainsString('upload-sarif', $wf);
        self::assertStringContainsString('security-events: write', $wf);
    }

    /** Fremd-Actions per Commit-SHA (mit Versionskommentar), Rechte ausdrücklich. */
    public function testThirdPartyActionsArePinnedAndPermissionsExplicit(): void
    {
        $dir = dirname(__DIR__, 3) . '/.github/workflows';
        $unpinned = [];
        foreach (glob("$dir/*.yml") ?: [] as $f) {
            $yml = (string)file_get_contents($f);
            self::assertMatchesRegularExpression('/^permissions:\n  contents: read$/m', $yml, basename($f) . ': Rechte oben ausdrücklich');
            preg_match_all('/uses: ([\w.-]+\/[\w.\/-]+)@(\S+)(.*)$/m', $yml, $m, PREG_SET_ORDER);
            foreach ($m as [, $action, $ref, $rest]) {
                if (str_starts_with($action, 'actions/') || str_starts_with($action, 'github/')) continue;   // GitHub selbst
                if (!preg_match('/^[0-9a-f]{40}$/', $ref) || !preg_match('/^\s+#\s+v?\d+\.\d+\.\d+$/', $rest)) {
                    $unpinned[] = basename($f) . ": $action@$ref$rest";
                }
            }
        }
        self::assertSame([], $unpinned, "Fremd-Actions ohne Commit-SHA und Versionskommentar:\n" . implode("\n", $unpinned));
        self::assertMatchesRegularExpression('/package-ecosystem: "composer"/', self::file('.github/dependabot.yml'));
    }
}
