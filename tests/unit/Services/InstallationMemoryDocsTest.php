<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Storage\ResultCache;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Arbeitsspeicher in der Installationsanleitung (`doc-claim: ram`, DE und EN): mindestens 512 MB, besser 1 GB,
 * ein Prozessorkern; der erste Aufruf nach einem Neustart rechnet die gemerkten Ergebnisse neu (`data/cache/`,
 * ResultCache::DIR); die Grenze je Prozess im Docker-Image wie in `docker/php.ini`. Eigener Webserver: PHP-Prozesse
 * begrenzen (lighttpd `max-procs` und `PHP_FCGI_CHILDREN`, PHP-FPM `pm = ondemand`, `pm.max_children = 2`),
 * `memory_limit` gilt je Prozess, die Diagnose „Speicher je Anfrage“ unter Einstellungen → System (Namen aus dem Katalog).
 * OPcache ist kein Hebel (gemessen ohne Unterschied) und steht deshalb nicht im Abschnitt.
 */
#[CoversNothing]
final class InstallationMemoryDocsTest extends TestCase
{
    /** @return array<string, array{0:string, 1:string}> */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs'], 'en' => ['en', 'docs/en']];
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function value(string $lang, string $key): string
    {
        $n = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
        foreach (explode('.', $key) as $k) $n = is_array($n) ? ($n[$k] ?? null) : null;
        self::assertIsString($n, "$lang: $key");
        return $n;
    }

    /** Der Abschnitt vom Marker bis zum nächsten `---`. */
    private static function claim(string $prefix): string
    {
        $md = (string)file_get_contents(self::root() . "/$prefix/betrieb/installation.md");
        $at = strpos($md, '<!-- doc-claim: ram -->');
        self::assertNotFalse($at, "$prefix: Marker ram");
        $end = strpos($md, "\n---", $at);
        return (string)preg_replace('/[ \t]*\n[ \t]*/u', "\n", substr($md, $at, ($end === false ? strlen($md) : $end) - $at));
    }

    #[DataProvider('langs')]
    public function testTheNumbersAndTheirSources(string $lang, string $prefix): void
    {
        $c = self::claim($prefix);
        $flat = (string)preg_replace('/\s+/u', ' ', $c);
        self::assertMatchesRegularExpression($lang === 'de' ? '/mindestens 512 MB, besser 1 GB/u' : '/at least 512 MB, better 1 GB/u', $flat);
        self::assertMatchesRegularExpression($lang === 'de' ? '/Ein Prozessorkern reicht/u' : '/One processor core is enough/u', $flat);
        self::assertStringContainsString('`data/' . ResultCache::DIR . '/`', $flat, 'Ordner der gemerkten Ergebnisse');
        preg_match('/^memory_limit\s*=\s*(\d+)M/m', (string)file_get_contents(self::root() . '/docker/php.ini'), $m);
        self::assertNotEmpty($m, 'memory_limit im Image');
        self::assertStringContainsString('**' . $m[1] . ' MB**', $flat, "$lang: Grenze je Prozess im Image wie docker/php.ini");
        self::assertStringNotContainsStringIgnoringCase('opcache', $flat, "$lang: OPcache ist kein Hebel");
    }

    #[DataProvider('langs')]
    public function testOwnWebServerLimitsTheProcesses(string $lang, string $prefix): void
    {
        $c = self::claim($prefix);
        $flat = (string)preg_replace('/\s+/u', ' ', $c);
        foreach (['"max-procs" => 1', '"PHP_FCGI_CHILDREN" => "1"', 'pm = ondemand', 'pm.max_children = 2'] as $want) {
            self::assertStringContainsString($want, $c, "$lang: Beispiel $want");
        }
        self::assertMatchesRegularExpression($lang === 'de' ? '/Für einen Haushalt reichen 1–2/u' : '/1–2 are enough for one household/u', $flat);
        self::assertMatchesRegularExpression($lang === 'de' ? '/`memory_limit` ist die \*\*Obergrenze je Prozess\*\*/u' : '/`memory_limit` is the \*\*limit per process\*\*/u', $flat);
        [$o, $cl] = $lang === 'de' ? ['„', '“'] : ['“', '”'];
        $where = self::value($lang, 'settings.page.system.title') . ' → ' . $o . self::value($lang, 'settings.diag.memoryPeak') . $cl;
        self::assertStringContainsString($where, $flat, "$lang: Diagnose mit Namen aus dem Katalog");
    }

    /** Die Diagnose gibt es: Zeile „Speicher je Anfrage“ auf der Seite System aus `memory_peak` der Diagnose. */
    public function testTheDiagnosisExists(): void
    {
        $sys = (string)file_get_contents(self::root() . '/public/js/views/settings-system.js');
        self::assertStringContainsString("t('settings.diag.memoryPeak')", $sys);
        self::assertStringContainsString('d.memory_peak', $sys);
    }
}
