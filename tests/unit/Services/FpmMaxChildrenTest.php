<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B-64, Entscheidung P5-F4) — Die Zahl der PHP-Prozesse im Image kommt aus der Umgebungsvariablen
 * `ET_FPM_MAX_CHILDREN` (ganze Zahl von 1 bis 100, Vorgabe 5 wie bisher im Basis-Image). docker/start.sh rechnet daraus
 * die übrigen Werte des Pools (bei 5 genau die des Basis-Images: 2 zum Start, 1 bis 3 in Reserve) und reicht sie an
 * php-fpm weiter, das sie über `${…}` in docker/php-fpm-app.conf liest. Ein ungültiger Wert ergibt eine Warnung im
 * Protokoll und die Vorgabe. Hier läuft das Skript mit nachgebauten Diensten (wie ContainerStartTest); den echten
 * php-fpm im Image prüft der Bericht des Pakets (Container mit 1, 2, ohne und mit Unsinn).
 */
final class FpmMaxChildrenTest extends TestCase
{
    private string $dir = '';

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR !== '/' || !is_executable(getenv('ET_TEST_SH') ?: '/bin/sh')) self::markTestSkipped('braucht /bin/sh');
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            foreach (glob($this->dir . '/{,bin/}*', GLOB_BRACE) ?: [] as $f) if (is_file($f)) @unlink($f);
            @rmdir($this->dir . '/bin');
            @rmdir($this->dir);
        }
    }

    /**
     * Startet docker/start.sh; der nachgebaute php-fpm schreibt die vier Werte und endet, damit endet das Skript.
     *
     * @return array{0:string,1:string} [Werte max/start/min/max_spare, stderr]
     */
    private function startWith(?string $value): array
    {
        $this->dir = sys_get_temp_dir() . '/et-fpm-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/bin', 0700, true);
        $fpm = "#!/bin/sh\necho \"\${ET_FPM_MAX_CHILDREN}/\${ET_FPM_START_SERVERS}/\${ET_FPM_MIN_SPARE_SERVERS}/\${ET_FPM_MAX_SPARE_SERVERS}\" > \"\$OUT\"\nexit 0\n";
        $nginx = "#!/bin/sh\ntrap 'exit 0' TERM\nn=0\nwhile [ \"\$n\" -lt 100 ]; do sleep 0.1; n=\$((n + 1)); done\n";
        file_put_contents($this->dir . '/bin/php-fpm', $fpm);
        file_put_contents($this->dir . '/bin/nginx', $nginx);
        chmod($this->dir . '/bin/php-fpm', 0700);
        chmod($this->dir . '/bin/nginx', 0700);
        $env = ['PATH' => $this->dir . '/bin:/usr/bin:/bin', 'OUT' => $this->dir . '/out.txt'];
        if ($value !== null) $env['ET_FPM_MAX_CHILDREN'] = $value;
        $proc = proc_open([getenv('ET_TEST_SH') ?: '/bin/sh', self::root() . '/docker/start.sh'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $this->dir . '/stdout.log', 'w'], 2 => ['file', $this->dir . '/err.log', 'w']],
            $pipes, $this->dir, $env);
        self::assertIsResource($proc);
        $until = microtime(true) + 10.0;
        while (proc_get_status($proc)['running'] && microtime(true) < $until) usleep(50_000);
        if (proc_get_status($proc)['running']) proc_terminate($proc, 9);
        proc_close($proc);
        return [trim((string)@file_get_contents($this->dir . '/out.txt')), (string)@file_get_contents($this->dir . '/err.log')];
    }

    /** @return array<string,array{?string,string,bool}> */
    public static function values(): array
    {
        return [
            'ohne Angabe: wie das Basis-Image' => [null, '5/2/1/3', false],
            'leer'               => ['', '5/2/1/3', false],
            'ein Prozess'        => ['1', '1/1/1/1', false],
            'zwei'               => ['2', '2/2/1/2', false],
            'drei'               => ['3', '3/2/1/3', false],
            'acht'               => ['8', '8/2/1/3', false],
            'hundert'            => ['100', '100/2/1/3', false],
            'null'               => ['0', '5/2/1/3', true],
            'zu groß'            => ['101', '5/2/1/3', true],
            'Text'               => ['viele', '5/2/1/3', true],
            'Komma'              => ['2,5', '5/2/1/3', true],
            'negativ'            => ['-1', '5/2/1/3', true],
            'führende Null'      => ['05', '5/2/1/3', true],
            // v3.15.1 (#158) — größer als die Shell rechnen kann: Der Vergleich scheiterte, und die Zahl ging an php-fpm
            'vier Ziffern'       => ['5000', '5/2/1/3', true],
            'größte Zahl der Shell' => ['9223372036854775807', '5/2/1/3', true],
            'eins mehr'          => ['9223372036854775808', '5/2/1/3', true],
            'dreißig Ziffern'    => [str_repeat('7', 30), '5/2/1/3', true],
        ];
    }

    #[DataProvider('values')]
    public function testThePoolFollowsTheVariable(?string $value, string $expect, bool $warns): void
    {
        [$got, $err] = $this->startWith($value);
        self::assertSame($expect, $got, 'max_children/start/min_spare/max_spare');
        self::assertSame($warns, str_contains($err, 'ET_FPM_MAX_CHILDREN'), "Warnung: $err");
        if ($warns) {
            self::assertStringContainsString('"level":"warning"', $err);
            self::assertNotNull(json_decode(trim(explode("\n", trim($err))[0]), true), 'Protokollzeile ist JSON');
        }
    }

    public function testTheConfigReadsTheValuesAndTheDocsNameTheVariable(): void
    {
        $conf = (string)file_get_contents(self::root() . '/docker/php-fpm-app.conf');
        foreach (['pm.max_children' => 'ET_FPM_MAX_CHILDREN', 'pm.start_servers' => 'ET_FPM_START_SERVERS',
                  'pm.min_spare_servers' => 'ET_FPM_MIN_SPARE_SERVERS', 'pm.max_spare_servers' => 'ET_FPM_MAX_SPARE_SERVERS'] as $k => $v) {
            self::assertMatchesRegularExpression('/^' . preg_quote($k, '/') . ' = \$\{' . $v . '\}$/m', $conf);
        }
        self::assertMatchesRegularExpression('/^pm = dynamic$/m', $conf);
        foreach (['docs/betrieb/docker.md', 'docs/en/betrieb/docker.md'] as $rel) {
            $md = (string)file_get_contents(self::root() . '/' . $rel);
            self::assertMatchesRegularExpression('/^\| `ET_FPM_MAX_CHILDREN` \| `5` \|/m', $md, "$rel: Zeile in der Tabelle der Umgebungsvariablen");
        }
    }
}
