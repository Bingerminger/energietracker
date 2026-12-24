<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1033) — Die Werkzeuge der Node-Testsuiten (jsdom, Playwright) haben feste Versionen.
 *
 * Bis v3.14.0 installierte die CI `npm install jsdom` und `npm install playwright` ohne Version. jsdom 31 prüfte den
 * Fokus anders als die Fassung am Entwicklungsrechner; die CI wurde erst beim Release-Commit rot. Seitdem stehen die
 * Versionen in `tests/package.json` und `tests/package-lock.json`, und jeder Workflow installiert mit `npm ci`.
 */
final class TestToolVersionsTest extends TestCase
{
    private const TOOLS = ['jsdom', 'playwright'];

    private static function file(string $rel): string
    {
        $path = dirname(__DIR__, 3) . '/' . $rel;
        self::assertFileExists($path);
        return (string)file_get_contents($path);
    }

    /** @return array<string,mixed> */
    private static function json(string $rel): array
    {
        $j = json_decode(self::file($rel), true);
        self::assertIsArray($j, "$rel ist kein JSON");
        return $j;
    }

    public function testPackageJsonPinsExactVersions(): void
    {
        $pkg = self::json('tests/package.json');
        self::assertTrue($pkg['private'] ?? false, 'nie veröffentlichen');
        self::assertArrayNotHasKey('dependencies', $pkg, 'nur Testwerkzeuge (devDependencies)');
        $dev = (array)($pkg['devDependencies'] ?? []);
        self::assertSame(self::TOOLS, array_keys($dev));
        foreach ($dev as $name => $ver) {
            self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', (string)$ver, "$name: genau eine Version, kein Bereich");
        }
    }

    public function testLockfileMatchesThePinnedVersions(): void
    {
        $dev = (array)self::json('tests/package.json')['devDependencies'];
        $lock = self::json('tests/package-lock.json');
        self::assertSame(3, $lock['lockfileVersion'] ?? null);
        self::assertSame($dev, (array)($lock['packages']['']['devDependencies'] ?? []), 'Lockfile zum package.json erzeugt');
        foreach ($dev as $name => $ver) {
            $entry = (array)($lock['packages']["node_modules/$name"] ?? []);
            self::assertSame($ver, $entry['version'] ?? null, "$name im Lockfile");
            self::assertStringStartsWith('https://registry.npmjs.org/', (string)($entry['resolved'] ?? ''), "$name aus der öffentlichen Registry");
            self::assertNotSame('', (string)($entry['integrity'] ?? ''), "$name mit Prüfsumme");
        }
        // Playwright bringt den Kern in derselben Version mit (der Browser gehört zu dieser Version)
        self::assertSame($dev['playwright'], $lock['packages']['node_modules/playwright-core']['version'] ?? null);
    }

    /** Alle Workflows installieren aus dem Lockfile; keiner holt eine Fassung ohne Version. */
    public function testWorkflowsInstallFromTheLockfileOnly(): void
    {
        foreach (glob(dirname(__DIR__, 3) . '/.github/workflows/*.yml') ?: [] as $path) {
            $wf = (string)preg_replace('/^\s*#.*$/m', '', (string)file_get_contents($path));   // ohne Kommentare
            $name = basename($path);
            self::assertDoesNotMatchRegularExpression('/npm (i|install)\b[^\n]*\b(jsdom|playwright)\b/', $wf, "$name: npm install ohne Lockfile");
            self::assertDoesNotMatchRegularExpression('/npx (-y |--yes )?playwright\b/', $wf, "$name: npx holt Playwright ohne feste Version");
            if (preg_match('/\b(jsdom|playwright)\b/', $wf) || str_contains($wf, 'node tests/')) {
                self::assertStringContainsString('npm ci --prefix tests', $wf, "$name: Node-Suiten ohne npm ci --prefix tests");
            }
        }
        $ci = self::file('.github/workflows/ci.yml');
        self::assertSame(1, preg_match('/- name: Chromium für die Layout-Prüfung\n(?:.*\n){0,2}\s+run: (.+)\n/', $ci, $m), 'Schritt Chromium');
        self::assertSame('tests/node_modules/.bin/playwright install --with-deps chromium', trim($m[1]), 'Browser zur festen Playwright-Version');
    }

    public function testInstalledToolsStayOutOfGitAndTheImage(): void
    {
        self::assertMatchesRegularExpression('#^/tests/node_modules/$#m', self::file('.gitignore'));
        self::assertMatchesRegularExpression('#^tests$#m', self::file('.dockerignore'), 'tests/ (mit package.json) nicht im Image');
        self::assertFileDoesNotExist(dirname(__DIR__, 3) . '/package.json', 'die App selbst bleibt ohne package.json');
    }
}
