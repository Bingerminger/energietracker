<?php
declare(strict_types=1);

/**
 * v3.14.0 — PHPUnit in mehreren Prozessen gleichzeitig, ohne weitere Abhängigkeit.
 *
 *   php tools/phpunit-parallel.php                 # so viele Prozesse wie Kerne
 *   php tools/phpunit-parallel.php -j 4            # vier Prozesse
 *   php tools/phpunit-parallel.php -- --filter Foo # Optionen für PHPUnit nach "--"
 *   composer test:parallel
 *
 * Ablauf:
 * - Die Testdateien liefert PHPUnit selbst (`--list-test-files`), die Zahl der Tests ebenso (`--list-tests`).
 *   Weicht die Summe der Prozesse davon ab, schlägt der Lauf fehl: Kein Test fällt unbemerkt heraus.
 * - Verteilt wird nach der Dauer je Datei aus dem letzten Lauf (`.phpunit.cache/parallel/zeiten.json`, aus den
 *   JUnit-Protokollen der Prozesse); unbekannte Dateien zählen mit dem Mittel. Gleiche Eingabe, gleiche
 *   Verteilung; welche Datei in welchem Prozess lief, steht in `.phpunit.cache/parallel/lauf-<n>/verteilung.txt`.
 * - Jeder Prozess bekommt eine eigene Konfiguration (aus phpunit.xml, nur die Dateien ersetzt), einen eigenen
 *   Cache und einen eigenen Bereich für die Ports seiner Testserver (`ET_TEST_PORT_BASE`, siehe
 *   tests/unit/Support/TestPorts.php). Jeder Lauf nimmt sich per Sperrdatei einen eigenen Block solcher Bereiche:
 *   Mehrere Läufe auf einem Rechner, auch aus verschiedenen Arbeitskopien, kommen sich nicht in die Quere.
 * - Immer ohne Coverage. Exit 0 nur, wenn jeder Prozess grün ist und die Zahl stimmt.
 * - Abbruch (SIGTERM, Strg+C): Der Läufer beendet seine Prozesse, jeder Prozess seine Testserver.
 *   v3.15.0 — Die Sperre des Blocks erbt kein gestarteter Prozess; endet der Läufer hart (SIGKILL), ist der Block frei.
 *   Geprüft in tests/unit/Support/ParallelRunnerAbortTest.php.
 *
 * Der volle Lauf nacheinander (`vendor/bin/phpunit --no-coverage`) bleibt gültig; die CI nutzt ihn, solange
 * der parallele Lauf dort nicht messbar schneller ist (docs/entwicklung/tests.md, „Tempo“).
 */

// Ports der Testserver: jeder Lauf nimmt sich per Sperrdatei einen freien Block, jeder Prozess darin PORT_SPAN Ports
// (frei gewordene werden wiederverwendet). Über der Zeitreise (19200 ff.) und dem nachgebauten Home Assistant,
// unter den Ports, die Linux selbst vergibt (ab 32768). So laufen bis zu PORT_BLOCKS Läufe nebeneinander, auch aus
// mehreren Arbeitskopien.
const PORT_FIRST = 20000;
const PORT_SPAN = 150;
const MAX_JOBS = 16;
const PORT_BLOCKS = 5;

$root = dirname(__DIR__);
chdir($root);
$phpunit = $root . '/vendor/bin/phpunit';
if (!is_file($phpunit)) { fwrite(STDERR, "vendor/bin/phpunit fehlt: composer install\n"); exit(2); }

// ── Argumente
$jobs = 0;
$pass = [];
$args = array_slice($argv, 1);
for ($i = 0; $i < count($args); $i++) {
    $a = $args[$i];
    if ($a === '--') { $pass = array_merge($pass, array_slice($args, $i + 1)); break; }
    if ($a === '-j' && isset($args[$i + 1])) { $jobs = (int)$args[++$i]; continue; }
    if (preg_match('/^(?:-j|--jobs=)(\d+)$/', $a, $m)) { $jobs = (int)$m[1]; continue; }
    $pass[] = $a;
}
$pass = array_values(array_filter($pass, fn($a) => $a !== '--no-coverage'));
if ($jobs <= 0) $jobs = (int)(getenv('ET_PARALLEL') ?: trim((string)shell_exec('getconf _NPROCESSORS_ONLN 2>/dev/null')) ?: 4);
$jobs = max(1, min($jobs, MAX_JOBS));

// ── Block für die Ports dieses Laufs (die Sperre hält, bis der Lauf endet)
// v3.15.0 (N1033) — Die Sperre gehört dem Läufer allein: Die Datei ist mit close-on-exec geöffnet (Modus `e`), die
// PHPUnit-Prozesse und ihre Testserver erben sie nicht. Bis v3.14.0 hielt jeder gestartete Prozess die Sperre mit;
// überlebte ein Testserver den Lauf (etwa nach SIGKILL des Läufers), blieb der Block belegt, bis jemand den Server
// fand. In der Datei steht, wer den Block hält (Prozessnummer, Beginn, Arbeitskopie); sind alle belegt, nennt der
// Läufer sie.
$lock = null;
$block = 0;
$holders = [];
for ($k = 0; $k < PORT_BLOCKS; $k++) {
    $path = sys_get_temp_dir() . "/et-phpunit-parallel-$k.lock";
    $h = fopen($path, 'ce');
    if ($h !== false && flock($h, LOCK_EX | LOCK_NB)) {
        ftruncate($h, 0);
        fwrite($h, sprintf("%d %s %s\n", getmypid(), date('Y-m-d H:i:s'), $root));
        fflush($h);
        $lock = $h;
        $block = $k;
        break;
    }
    if ($h !== false) fclose($h);
    $who = trim((string)@file_get_contents($path));
    $pid = (int)$who;
    $gone = $pid > 0 && function_exists('posix_kill') && !posix_kill($pid, 0);
    $holders[] = "  Block $k: " . ($who === '' || $gone ? 'ein Läufer ohne Angabe (vor v3.15.0)' : $who);
}
if ($lock === null) {
    fwrite(STDERR, 'Schon ' . PORT_BLOCKS . " Läufe gleichzeitig, später noch einmal\n" . implode("\n", $holders) . "\n");
    exit(2);
}
$portBase = PORT_FIRST + $block * MAX_JOBS * PORT_SPAN;

$run = function (array $cmd) use ($root): string {
    $p = proc_open(array_merge([PHP_BINARY, ...$cmd]), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    return (string)$out;
};

// ── Was PHPUnit selbst findet
preg_match_all('/^ - (\S+Test\.php)$/m', $run([$phpunit, '--list-test-files', ...$pass]), $m);
$files = array_values(array_unique($m[1]));
sort($files);
preg_match_all('/^ - \S/m', $run([$phpunit, '--list-tests', ...$pass]), $t);
$expected = count($t[0]);
if ($files === [] || $expected === 0) { fwrite(STDERR, "PHPUnit findet keine Tests\n"); exit(1); }
$jobs = min($jobs, count($files));

// ── Verteilen nach Dauer (Zeiten gemeinsam, Arbeitsordner je Block)
$cache = "$root/.phpunit.cache/parallel";
$dir = "$cache/lauf-$block";
@mkdir($dir, 0777, true);
$times = is_file("$cache/zeiten.json") ? (array)json_decode((string)file_get_contents("$cache/zeiten.json"), true) : [];
$known = array_values(array_filter(array_map(fn($f) => $times[substr($f, strlen($root) + 1)] ?? null, $files), 'is_numeric'));
$fallback = $known ? array_sum($known) / count($known) : 1.0;
$weight = [];
foreach ($files as $f) $weight[$f] = (float)($times[substr($f, strlen($root) + 1)] ?? $fallback);
$order = $files;
usort($order, fn($a, $b) => [$weight[$b], $a] <=> [$weight[$a], $b]);
$groups = array_fill(0, $jobs, []);
$load = array_fill(0, $jobs, 0.0);
foreach ($order as $f) {
    $i = array_keys($load, min($load))[0];
    $groups[$i][] = $f;
    $load[$i] += $weight[$f];
}
$plan = '';
foreach ($groups as $i => $g) {
    $plan .= sprintf("Prozess %d (%.0f s erwartet, %d Dateien)\n", $i, $load[$i], count($g));
    foreach ($g as $f) $plan .= '  ' . substr($f, strlen($root) + 1) . "\n";
}
file_put_contents("$dir/verteilung.txt", $plan);

// ── Konfiguration je Prozess aus phpunit.xml
$base = is_file("$root/phpunit.xml") ? "$root/phpunit.xml" : "$root/phpunit.xml.dist";
$procs = [];
// ── Abbruch (SIGTERM, SIGINT, SIGHUP): die Prozesse mitnehmen. Sonst liefen sie ohne den Läufer zu Ende, mit ihren
// Testservern und der geerbten Sperre des Blocks. Jeder Prozess beendet auf SIGTERM seine Testserver selbst
// (tests/unit/Support/HttpServerTestCase.php). Ein Signal, das der Lauf ignoriert geerbt hat (nohup), bleibt ignoriert.
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal') && function_exists('pcntl_signal_get_handler')) {
    pcntl_async_signals(true);
    foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
        if (pcntl_signal_get_handler($signal) !== SIG_DFL) continue;
        pcntl_signal($signal, function (int $signal) use (&$procs): void {
            $open = array_filter($procs, 'is_resource');
            foreach ($open as $p) proc_terminate($p, SIGTERM);
            for ($n = 0; $n < 100 && $open; $n++) {
                $open = array_filter($open, fn($p) => proc_get_status($p)['running']);
                if ($open) usleep(100_000);
            }
            foreach ($open as $p) proc_terminate($p, SIGKILL);
            fwrite(STDERR, "\nAbgebrochen (Signal $signal), " . count($procs) . " Prozesse beendet\n");
            exit(128 + $signal);
        });
    }
}
$t0 = microtime(true);
printf("PHPUnit in %d Prozessen, %d Dateien, %d Tests …\n", $jobs, count($files), $expected);
foreach ($groups as $i => $g) {
    @mkdir("$dir/$i", 0777, true);
    $doc = new DOMDocument();
    $doc->load($base);
    $x = $doc->documentElement;
    $x->removeAttribute('xsi:noNamespaceSchemaLocation');
    $x->setAttribute('bootstrap', $root . '/' . $x->getAttribute('bootstrap'));
    $x->setAttribute('cacheDirectory', "$dir/$i/cache");
    foreach (iterator_to_array($doc->getElementsByTagName('source')) as $n) $n->parentNode->removeChild($n);
    foreach (iterator_to_array($doc->getElementsByTagName('testsuites')) as $n) $n->parentNode->removeChild($n);
    $suites = $doc->createElement('testsuites');
    $suite = $doc->createElement('testsuite');
    $suite->setAttribute('name', "teil-$i");
    foreach ($g as $f) $suite->appendChild($doc->createElement('file', $f));
    $suites->appendChild($suite);
    $x->appendChild($suites);
    $doc->save("$dir/$i/phpunit.xml");
    $env = array_merge(getenv(), ['ET_TEST_PORT_BASE' => (string)($portBase + $i * PORT_SPAN), 'ET_TEST_PORT_SPAN' => (string)PORT_SPAN]);
    $procs[$i] = proc_open(
        [PHP_BINARY, $phpunit, '-c', "$dir/$i/phpunit.xml", '--no-coverage', '--colors=never', '--log-junit', "$dir/$i/junit.xml", ...$pass],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', "$dir/$i/ausgabe.log", 'w'], 2 => ['file', "$dir/$i/ausgabe.log", 'a']],
        $pipes, $root, $env
    );
}

// ── Warten
$exit = [];
while (count($exit) < $jobs) {
    foreach ($procs as $i => $p) {
        if (isset($exit[$i])) continue;
        $s = proc_get_status($p);
        if (!$s['running']) {
            $exit[$i] = $s['exitcode'];
            proc_close($p);
            printf("  Prozess %d fertig nach %.0f s%s\n", $i, microtime(true) - $t0, $exit[$i] === 0 ? '' : ' — FEHLER');
        }
    }
    usleep(100_000);
}
$wall = microtime(true) - $t0;

// ── Zusammenzählen, Zeiten für den nächsten Lauf
$tests = $assertions = 0;
$failed = [];
$seen = [];
foreach ($groups as $i => $g) {
    $out = (string)@file_get_contents("$dir/$i/ausgabe.log");
    if (preg_match('/OK \((\d+) tests?, (\d+) assertions?\)/', $out, $c) || preg_match('/Tests: (\d+), Assertions: (\d+)/', $out, $c)) {
        $tests += (int)$c[1];
        $assertions += (int)$c[2];
    }
    if ($exit[$i] !== 0) $failed[] = $i;
    if (is_file("$dir/$i/junit.xml")) {
        $xml = @simplexml_load_file("$dir/$i/junit.xml");
        if ($xml !== false) foreach ($xml->xpath('//testcase[@file]') ?: [] as $tc) {
            $rel = substr((string)$tc['file'], strlen($root) + 1);
            $times[$rel] = ($seen[$rel] ?? false ? $times[$rel] : 0.0) + (float)$tc['time'];
            $seen[$rel] = true;
        }
    }
}
if (!$failed) file_put_contents("$cache/zeiten.json", json_encode($times, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

foreach ($failed as $i) {
    $out = (string)file_get_contents("$dir/$i/ausgabe.log");
    $pos = preg_match('/^There (?:was|were) \d+/m', $out, $mm, PREG_OFFSET_CAPTURE) ? $mm[0][1] : max(0, strlen($out) - 4000);
    echo "\n── Prozess $i (Dateien: .phpunit.cache/parallel/lauf-$block/verteilung.txt, Protokoll: .phpunit.cache/parallel/lauf-$block/$i/ausgabe.log)\n";
    echo substr($out, $pos), "\n";
}
$missing = !$failed && $tests !== $expected;
printf("\n%s: %d Tests, %d Assertions in %.1f s mit %d Prozessen (PHPUnit listet %d Tests)\n",
    $failed || $missing ? 'FEHLER' : 'OK', $tests, $assertions, $wall, $jobs, $expected);
if ($missing) {
    fwrite(STDERR, "Abweichung: gelaufen $tests, erwartet $expected — ein Test fehlt in der Verteilung\n");
    exit(1);
}
exit($failed ? 1 : 0);
