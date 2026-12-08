<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AuthService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Was die Doku über die Sperre nach Fehlversuchen sagt, hängt an den Konstanten von AuthService (seit v3.4.0 je
 * Gerät, je Name und als Notbremse für alle), DE und EN: die Zeile der Fehlersuche in der Anleitung „Benutzer und
 * Rechte“ (bis v3.14 stand dort „für die ganze Installation“), die Fehlersuche des Betriebs, die Sicherheit und die
 * API-Referenz (`429`).
 */
#[CoversNothing]
final class LoginLockDocsTest extends TestCase
{
    /** Zahlen, wie die Doku sie in Worten schreibt */
    private const WORDS = ['de' => [5 => 'fünf', 10 => 'zehn', 100 => 'hundert'], 'en' => [5 => 'five', 10 => 'ten', 100 => 'hundred']];

    private static function file(string $rel): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
    }

    /** @return array{ip:int, name:int, all:int, window:int, lock:int} Grenzen, Fenster und Sperre in Minuten */
    private static function rule(): array
    {
        $c = fn(string $n) => (new \ReflectionClassConstant(AuthService::class, $n))->getValue();
        $limits = $c('LIMITS');
        return ['ip' => $limits['ip'], 'name' => $limits['name'], 'all' => $limits['all'], 'window' => intdiv($c('FAILURE_WINDOW'), 60), 'lock' => intdiv($c('LOCK_SECONDS'), 60)];
    }

    /** @return array<string, array{0:string, 1:string}> Sprache, Pfad-Präfix */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs/'], 'en' => ['en', 'docs/en/']];
    }

    /** Die Zeile der Tabelle „Fehlersuche“ der Anleitung, die die Meldung der App zitiert. */
    #[DataProvider('langs')]
    public function testTheGuideForPeopleSaysPerDevice(string $lang, string $dir): void
    {
        $r = self::rule();
        $w = self::WORDS[$lang];
        $catalog = json_decode(self::file("public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
        $message = str_replace('{minutes}', (string)$r['lock'], $catalog['errors']['auth']['locked']);
        $rel = $dir . 'anleitungen/benutzer.md';
        $rows = array_values(array_filter(explode("\n", self::file($rel)), fn($l) => str_starts_with($l, '| ') && str_contains($l, $message)));
        self::assertCount(1, $rows, "$rel: eine Zeile mit der Meldung „{$message}“");
        $row = mb_strtolower($rows[0]);
        foreach ([$w[$r['ip']], $w[$r['name']], $w[$r['all']]] as $word) self::assertMatchesRegularExpression('/\b' . $word . '\b/u', $row, "$rel: $word");
        $min = $lang === 'de' ? 'minuten' : 'minutes';
        self::assertStringContainsString("{$r['window']} $min", $row, "$rel: Fenster");
        self::assertStringContainsString("{$r['lock']} $min", $row, "$rel: Dauer der Sperre");
        self::assertStringContainsString($lang === 'de' ? 'je gerät' : 'per device', $row, "$rel: je Gerät");
        self::assertStringContainsString($lang === 'de' ? 'anderen gerät' : 'another device', $row, "$rel: was hilft");
        self::assertStringContainsString('ET_TRUSTED_PROXIES', $rows[0], "$rel: hinter einem Reverse-Proxy");
        self::assertStringNotContainsString($lang === 'de' ? 'ganze installation' : 'whole installation', $row, "$rel: nicht mehr für alle");
    }

    /** Betrieb, Sicherheit und API-Referenz sagen dasselbe (seit v3.4.0). */
    #[DataProvider('langs')]
    public function testOperationSecurityAndApiSayTheSame(string $lang, string $dir): void
    {
        $r = self::rule();
        $w = self::WORDS[$lang];
        $de = $lang === 'de';
        $flat = fn(string $rel) => mb_strtolower((string)preg_replace('/\s+/u', ' ', self::file($rel)));
        self::assertStringContainsString($de ? "je gerät ({$w[$r['ip']]} versuche) und je name ({$w[$r['name']]})" : "per device ({$w[$r['ip']]} attempts) and per name ({$w[$r['name']]})",
            $flat($dir . 'betrieb/fehlersuche.md'));
        self::assertStringContainsString($de ? "**für dieses gerät {$r['lock']} minuten** gesperrt; {$w[$r['name']]} fehlversuche" : "**for this device for {$r['lock']} minutes**; {$w[$r['name']]} failed attempts",
            $flat($dir . 'betrieb/sicherheit.md'));
        self::assertStringContainsString($de ? "nach {$w[$r['name']]} fehlversuchen je name, nach {$w[$r['all']]} für alle" : "after {$w[$r['name']]} failures per name, after a {$w[$r['all']]} for everyone",
            $flat($dir . 'referenz/api.md'));
        self::assertStringContainsString($de ? "die sperre gilt je gerät" : 'the lock applies per device', $flat($dir . 'referenz/api.md'));
    }
}
