<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Jeder Test beginnt wie eine eigene Anfrage ({@see TestIsolationExtension}).
 *
 * Geprüft wird die Wirkung, nicht nur die Methoden: Zwei Vorlagen unter tests/fixtures/test-isolation/ laufen in einem
 * eigenen PHPUnit-Prozess mit der Konfiguration der Runde (phpunit.xml bzw. phpunit.xml.dist, nur die Testdateien
 * ersetzt, wie tools/phpunit-parallel.php es macht). Fehlt die Erweiterung dort, leert sie den Merker nicht, sammelt
 * sie keine Zyklen ein oder setzt sie die Zwischenspeicher einer Klasse nicht zurück, wird der Lauf rot.
 */
#[CoversClass(TestIsolationExtension::class)]
final class TestIsolationTest extends TestCase
{
    private ?string $tmp = null;

    protected function tearDown(): void
    {
        if ($this->tmp !== null) $this->rrmdir($this->tmp);
    }

    public function testEveryTestStartsLikeAFreshRequest(): void
    {
        $root = dirname(__DIR__, 3);
        $this->tmp = sys_get_temp_dir() . '/et-isolation-run-' . bin2hex(random_bytes(6));
        mkdir($this->tmp, 0755, true);
        $base = is_file("$root/phpunit.xml") ? "$root/phpunit.xml" : "$root/phpunit.xml.dist";
        $doc = new \DOMDocument();
        self::assertTrue($doc->load($base));
        $x = $doc->documentElement;
        $x->removeAttribute('xsi:noNamespaceSchemaLocation');
        $x->setAttribute('bootstrap', $root . '/' . $x->getAttribute('bootstrap'));
        $x->setAttribute('cacheDirectory', $this->tmp . '/cache');
        foreach (['source', 'testsuites'] as $tag) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $n) $n->parentNode->removeChild($n);
        }
        $suites = $doc->createElement('testsuites');
        $suite = $doc->createElement('testsuite');
        $suite->setAttribute('name', 'isolation');
        foreach (['LeavesStateBehindTest', 'NextClassStartsCleanTest'] as $f) {
            $suite->appendChild($doc->createElement('file', "$root/tests/fixtures/test-isolation/$f.php"));
        }
        $suites->appendChild($suite);
        $x->appendChild($suites);
        $doc->save($this->tmp . '/phpunit.xml');

        $proc = proc_open(
            [PHP_BINARY, "$root/vendor/bin/phpunit", '-c', $this->tmp . '/phpunit.xml', '--no-coverage', '--colors=never'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $root
        );
        self::assertIsResource($proc);
        $out = (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        self::assertSame(0, $exit, $out);
        self::assertStringContainsString('OK (3 tests', $out, 'beide Vorlagen liefen, alle drei Tests grün');
    }

    /**
     * Jeder statische Merker der Anwendung steht in {@see TestIsolationExtension::APP_RESETS} und hat `reset()`. Als
     * Merker gilt eine statische Eigenschaft, die leer beginnt und Einträge sammelt: Vorgabe `[]`, oder `?array` mit
     * Vorgabe `null`. Konstante Tabellen (Vorgabe mit Inhalt) und einzelne Rückrufe zählen nicht.
     */
    public function testEveryStaticMemoOfTheAppIsReset(): void
    {
        $src = dirname(__DIR__, 3) . '/src';
        $memos = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        // alle Klassen der Anwendung laden (der Autoloader aus src/bootstrap.php, Pfad = Klassenname), dann auch die,
        // die mit einer anderen in einer Datei stehen (App in src/bootstrap.php)
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') continue;
            class_exists('Energietracker\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($src) + 1, -4)));
        }
        $classes = array_filter([...get_declared_classes(), ...get_declared_traits()],
            fn(string $c): bool => str_starts_with($c, 'Energietracker\\') && !str_starts_with($c, 'Energietracker\\Tests\\'));
        self::assertGreaterThan(100, count($classes), 'die Klassen der Anwendung sind geladen');
        foreach ($classes as $class) {
            foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_STATIC) as $p) {
                if ($p->getDeclaringClass()->getName() !== $class || !$p->hasDefaultValue()) continue;
                $type = (string)$p->getType();
                $default = $p->getDefaultValue();
                if ($default === [] || ($default === null && in_array($type, ['?array', 'array|null', 'null|array'], true))) {
                    $memos[$class][] = '$' . $p->getName();
                }
            }
        }
        self::assertNotSame([], $memos, 'die Suche findet den Merker von FieldRules');
        $listed = TestIsolationExtension::APP_RESETS;
        sort($listed);
        $found = array_keys($memos);
        sort($found);
        self::assertSame($found, $listed, 'statische Merker in src/: ' . json_encode($memos, JSON_UNESCAPED_SLASHES));
        foreach ($listed as $class) {
            self::assertTrue(method_exists($class, 'reset') && (new \ReflectionMethod($class, 'reset'))->isStatic(), "$class::reset()");
        }
    }

    /**
     * Ein `static $x` in einer Funktion der Anwendung ist ein Merker, den von außen nichts leeren kann (Reflection sieht
     * ihn nicht). Darum gibt es in src/ keinen: Ein Merker wird eine statische Eigenschaft mit `reset()` und steht in
     * {@see TestIsolationExtension::APP_RESETS}.
     */
    public function testNoFunctionInTheAppKeepsAStaticVariable(): void
    {
        $src = dirname(__DIR__, 3) . '/src';
        $hits = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        $n = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') continue;
            $n++;
            $code = (string)file_get_contents($file->getPathname());
            // nur Code, keine Kommentare: Token T_STATIC, danach (nach Leerraum) eine Variable; davor keine Sichtbarkeit
            // (`private static $x` ist eine Eigenschaft, die der Test oben prüft)
            $tokens = \PhpToken::tokenize($code);
            foreach ($tokens as $i => $tok) {
                if ($tok->id !== T_STATIC) continue;
                $j = $i + 1;
                while (isset($tokens[$j]) && $tokens[$j]->id === T_WHITESPACE) $j++;
                $k = $i - 1;
                while (isset($tokens[$k]) && $tokens[$k]->id === T_WHITESPACE) $k--;
                $property = isset($tokens[$k]) && in_array($tokens[$k]->id, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_VAR, T_READONLY], true);
                if (!$property && isset($tokens[$j]) && $tokens[$j]->id === T_VARIABLE) {
                    $hits[] = substr($file->getPathname(), strlen($src) + 1) . ':' . $tok->line . ' static ' . $tokens[$j]->text;
                }
            }
        }
        self::assertGreaterThan(100, $n, 'die Dateien der Anwendung sind gelesen');
        self::assertSame([], $hits, 'statische Variablen in Funktionen');
    }

    /** Löscht nur, was dieser Test unter dem Temp-Verzeichnis angelegt hat. */
    private function rrmdir(string $dir): void
    {
        if (!str_starts_with($dir, sys_get_temp_dir() . '/et-isolation-run-') || !is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($dir);
    }
}
