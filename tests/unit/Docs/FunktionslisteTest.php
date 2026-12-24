<?php
declare(strict_types=1);

namespace Energietracker\Tests\Docs;

use Energietracker\Services\Mcp\Prompts;
use Energietracker\Services\Mcp\Tool;
use Energietracker\Services\Mcp\ToolRegistry;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Die Funktionsliste (docs/referenz/funktionen.json) gegen den Code. Die Liste sagt je Funktion, was die KI
 * (MCP), Home Assistant und weitere Anbindungen damit können; dieser Test hält, dass jeder Haken etwas nennt, das es
 * gibt, und dass nichts im Code fehlt, das die Liste nennen müsste:
 *
 *  - KI vorwärts: jeder Haken nennt ein Werkzeug der Registry, einen Auftrag (Prompt) oder Lesestoff (Ressource);
 *  - KI rückwärts: jedes Werkzeug, jeder Auftrag, jeder Lesestoff kommt in mindestens einer Funktion vor;
 *  - Bereich: „vorschlag“ nennt ein Werkzeug mit Tool::WRITE, „lesen“ keines;
 *  - Belege: jede Datei gibt es, jedes Symbol steht darin (App; Integration und App für Home Assistant nur, wenn ihre
 *    Arbeitskopien über ET_INTEGRATION_REPO und ET_HA_APP_REPO genannt sind, sonst prüft sie das Tor Farm);
 *  - Seit: die Version hat einen Abschnitt im CHANGELOG.md, das Stichwort steht darin;
 *  - Vollständigkeit: jeder Controller und jede Ansicht ist in einem Beleg genannt, jede Sprungmarke aus stufen.md
 *    einer Funktion zugeordnet;
 *  - Home Assistant: die Endpunkte, über die die Wege laufen, gibt es in der App;
 *  - Summen und Sprachen: die erzeugten Dateien nennen die Zahlen der Quelle, deutsch und englisch gleich gebaut.
 *
 * Aufbau und Textregeln der Quelle prüft tools/build-funktionen.mjs (auch --check), die Ansicht
 * tests/funktionsliste.test.mjs. Grenze: Der Test belegt, dass es Werkzeug und Symbol gibt, nicht, dass der Satz
 * daneben stimmt.
 */
#[CoversNothing]
final class FunktionslisteTest extends TestCase
{
    private const SOURCE = 'docs/referenz/funktionen.json';
    private const RESOURCES = ['energietracker://hilfe/glossar', 'energietracker://hilfe/herkunft', 'energietracker://hilfe/{path}', 'energietracker://dokument/{id}.pdf'];
    /** Ansichten ohne eigene Funktion (Helfer, die andere Ansichten einbinden). */
    private const VIEWS_WITHOUT_FUNCTION = ['settings-shared.js'];
    private const OTHER_REPOS = ['energietracker-integration' => 'ET_INTEGRATION_REPO', 'energietracker-ha' => 'ET_HA_APP_REPO'];

    /** @var array<string,mixed>|null */
    private static ?array $src = null;

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,mixed> */
    private static function src(): array
    {
        return self::$src ??= json_decode((string)file_get_contents(self::root() . '/' . self::SOURCE), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string,mixed>> jede Funktion, mit der Kennung ihrer Gruppe unter `_gruppe` */
    private static function functions(): array
    {
        $out = [];
        foreach (self::src()['gruppen'] as $g) foreach ($g['funktionen'] as $f) $out[] = $f + ['_gruppe' => $g['id']];
        return $out;
    }

    /** @return array<string,string> Werkzeug → Bereich (Tool::READ oder Tool::WRITE), aus den Gruppen der Registry */
    private static function tools(): array
    {
        $out = [];
        foreach (ToolRegistry::GROUPS as $class) {
            $file = (string)(new \ReflectionClass($class))->getFileName();
            preg_match_all("/new Tool\('([a-z_]+)',\s*Tool::(READ|WRITE)/", (string)file_get_contents($file), $m, PREG_SET_ORDER);
            foreach ($m as $x) $out[$x[1]] = $x[2] === 'WRITE' ? Tool::WRITE : Tool::READ;
        }
        return $out;
    }

    private static function hasSymbol(string $source, string $symbol): bool
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $symbol) === 1) {
            return preg_match('/(^|[^A-Za-z0-9_])' . preg_quote($symbol, '/') . '([^A-Za-z0-9_]|$)/', $source) === 1;
        }
        return str_contains($source, $symbol);
    }

    public function testEveryTickForTheAiNamesAToolPromptOrResourceThatExists(): void
    {
        $tools = self::tools();
        self::assertGreaterThanOrEqual(20, count($tools), 'Werkzeuge der Registry gelesen');
        $withTick = 0;
        foreach (self::functions() as $f) {
            $m = $f['mcp'];
            $refs = [...($m['werkzeuge'] ?? []), ...($m['prompts'] ?? []), ...($m['ressourcen'] ?? [])];
            if ($m['stufe'] === 'nein') {
                self::assertSame([], $refs, "{$f['id']}: „nein“ nennt nichts");
                continue;
            }
            $withTick++;
            self::assertNotSame([], $refs, "{$f['id']}: Haken ohne Werkzeug, Auftrag oder Lesestoff");
            foreach ($m['werkzeuge'] ?? [] as $t) self::assertArrayHasKey($t, $tools, "{$f['id']}: Werkzeug $t gibt es nicht");
            foreach ($m['prompts'] ?? [] as $p) self::assertArrayHasKey($p, Prompts::PROMPTS, "{$f['id']}: Auftrag $p gibt es nicht");
            foreach ($m['ressourcen'] ?? [] as $r) self::assertContains($r, self::RESOURCES, "{$f['id']}: Lesestoff $r gibt es nicht");
        }
        self::assertGreaterThan(50, $withTick);
    }

    public function testEveryToolPromptAndResourceAppearsInAFunction(): void
    {
        $used = ['werkzeuge' => [], 'prompts' => [], 'ressourcen' => []];
        foreach (self::functions() as $f) foreach (array_keys($used) as $k) foreach ($f['mcp'][$k] ?? [] as $x) $used[$k][$x] = true;
        foreach (array_keys(self::tools()) as $t) self::assertArrayHasKey($t, $used['werkzeuge'], "Werkzeug $t steht in keiner Funktion: Zeile in " . self::SOURCE . ' nachziehen');
        foreach (array_keys(Prompts::PROMPTS) as $p) self::assertArrayHasKey($p, $used['prompts'], "Auftrag $p steht in keiner Funktion");
        foreach (self::RESOURCES as $r) self::assertArrayHasKey($r, $used['ressourcen'], "Lesestoff $r steht in keiner Funktion");
        $resources = (string)file_get_contents(self::root() . '/src/Services/Mcp/Resources.php');
        foreach (['hilfe/', 'dokument/', "'glossar'", "'herkunft'"] as $part) self::assertStringContainsString($part, $resources, "Resources.php kennt „{$part}“");
    }

    public function testProposeNamesAWriteToolAndReadNone(): void
    {
        $tools = self::tools();
        foreach (self::functions() as $f) {
            $m = $f['mcp'];
            if ($m['stufe'] === 'nein') continue;
            $write = array_filter($m['werkzeuge'] ?? [], fn($t) => ($tools[$t] ?? null) === Tool::WRITE);
            if ($m['stufe'] === 'vorschlag') self::assertNotSame([], $write, "{$f['id']}: „vorschlag“ ohne Werkzeug aus dem Bereich mcp_write");
            else self::assertSame([], array_values($write), "{$f['id']}: „lesen“ nennt ein Werkzeug aus dem Bereich mcp_write");
            if (!empty($m['teilweise'])) self::assertNotEmpty($m['hinweis']['de'] ?? '', "{$f['id']}: zum Teil ohne Erklärung");
        }
    }

    public function testEveryReferenceExistsInTheCode(): void
    {
        $refs = [];
        foreach (self::functions() as $f) foreach ($f['belege'] as $b) $refs[] = [$f['id'], $b['repo'] ?? 'energietracker', $b['datei'], $b['symbol']];
        foreach (['ha', 'anbindungen'] as $art) {
            foreach (self::src()['wege'][$art] as $id => $w) {
                self::assertNotSame([], $w['belege'], "Weg $art.$id ohne Beleg");
                foreach ($w['belege'] as $b) $refs[] = ["wege.$art.$id", $b['repo'] ?? 'energietracker', $b['datei'], $b['symbol']];
            }
        }
        $roots = ['energietracker' => self::root()];
        foreach (self::OTHER_REPOS as $repo => $env) {
            $dir = (string)getenv($env);
            if ($dir !== '' && is_dir($dir)) $roots[$repo] = rtrim($dir, '/');
        }
        $checked = 0;
        foreach ($refs as [$wo, $repo, $datei, $symbol]) {
            self::assertArrayHasKey($repo, ['energietracker' => 1] + self::OTHER_REPOS, "$wo: unbekanntes Repo $repo");
            self::assertStringNotContainsString('..', $datei, "$wo: Pfad");
            self::assertStringStartsNotWith('/', $datei, "$wo: Pfad ohne Wurzel");
            if (!isset($roots[$repo])) continue;   // Arbeitskopie nicht da: prüft das Tor Farm
            $file = $roots[$repo] . '/' . $datei;
            self::assertFileExists($file, "$wo: Datei fehlt ($repo)");
            self::assertTrue(self::hasSymbol((string)file_get_contents($file), $symbol), "$wo: „{$symbol}“ steht nicht in $datei ($repo)");
            $checked++;
        }
        self::assertGreaterThan(300, $checked, 'Belege der App geprüft');
    }

    public function testSinceIsAVersionOfTheChangelogAndItsKeywordStandsThere(): void
    {
        $changelog = (string)file_get_contents(self::root() . '/CHANGELOG.md');
        preg_match_all('/^## \[(\d+\.\d+\.\d+)\][^\n]*$/m', $changelog, $m, PREG_OFFSET_CAPTURE);
        $sections = [];
        foreach ($m[1] as $i => [$version]) {
            $from = $m[0][$i][1];
            $to = $m[0][$i + 1][1] ?? strlen($changelog);
            $sections[$version] = substr($changelog, $from, $to - $from);
        }
        self::assertGreaterThan(40, count($sections));
        foreach (self::functions() as $f) {
            self::assertArrayHasKey($f['seit'], $sections, "{$f['id']}: Version {$f['seit']} hat keinen Abschnitt im CHANGELOG.md");
            self::assertStringContainsString($f['stichwort'], $sections[$f['seit']], "{$f['id']}: Stichwort „{$f['stichwort']}“ steht nicht im Abschnitt {$f['seit']}");
        }
    }

    public function testEveryControllerAndViewIsNamedAndEveryLevelAnchorAssigned(): void
    {
        $files = [];
        $anchors = [];
        foreach (self::functions() as $f) {
            foreach ($f['belege'] as $b) if (($b['repo'] ?? 'energietracker') === 'energietracker') $files[$b['datei']] = true;
            foreach ($f['anker_stufen'] ?? [] as $a) $anchors[$a] = true;
        }
        foreach (['ha', 'anbindungen'] as $art) foreach (self::src()['wege'][$art] as $w) foreach ($w['belege'] as $b) if (($b['repo'] ?? 'energietracker') === 'energietracker') $files[$b['datei']] = true;
        foreach ((array)glob(self::root() . '/src/Controllers/*.php') as $c) {
            $rel = 'src/Controllers/' . basename((string)$c);
            self::assertArrayHasKey($rel, $files, "$rel steht in keinem Beleg: Funktion in " . self::SOURCE . ' nachziehen');
        }
        foreach ((array)glob(self::root() . '/public/js/views/*.js') as $v) {
            if (in_array(basename((string)$v), self::VIEWS_WITHOUT_FUNCTION, true)) continue;
            $rel = 'public/js/views/' . basename((string)$v);
            self::assertArrayHasKey($rel, $files, "$rel steht in keinem Beleg: Funktion in " . self::SOURCE . ' nachziehen');
        }
        // v3.15.0 (#104) — dazu die Marken der Technik (stufen.md § 4, tech-*)
        preg_match_all('/<a id="((?:level|tech)-[a-z0-9-]+)"><\/a>/', (string)file_get_contents(self::root() . '/docs/referenz/stufen.md'), $m);
        $inDocs = array_values(array_unique($m[1]));
        self::assertGreaterThan(80, count($inDocs));
        foreach ($inDocs as $a) self::assertArrayHasKey($a, $anchors, "Sprungmarke $a aus stufen.md ist keiner Funktion zugeordnet");
        foreach (array_keys($anchors) as $a) self::assertContains($a, $inDocs, "Sprungmarke $a gibt es in stufen.md nicht");
    }

    public function testTheWaysToHomeAssistantRunOverEndpointsOfTheApp(): void
    {
        $routes = (string)file_get_contents(self::root() . '/src/bootstrap.php');
        foreach (['/api/ingest', '/api/summary', '/api/todo'] as $path) self::assertStringContainsString("'$path'", $routes, "Endpunkt $path");
        $used = [];
        foreach (self::functions() as $f) {
            $h = $f['ha'];
            foreach ($h['wege'] as $w) $used[$w] = true;
            if ($h['stufe'] === 'nein') self::assertSame([], $h['wege'], "{$f['id']}: „nein“ nennt Wege");
            else self::assertNotSame([], $h['wege'], "{$f['id']}: Haken bei Home Assistant ohne Weg");
            if ($h['stufe'] === 'teilweise') self::assertNotEmpty($h['hinweis']['de'] ?? '', "{$f['id']}: zum Teil ohne Erklärung");
        }
        $ways = self::src()['wege']['ha'];
        self::assertSame([], array_values(array_diff(array_keys($ways), array_keys($used))), 'jeder Weg zu Home Assistant wird benutzt');
        // die Seite der App je Weg: mindestens ein Beleg im Haupt-Repo, wo die App etwas dafür tut
        foreach (['staende', 'sensoren', 'zutun', 'benachrichtigungen'] as $id) {
            self::assertArrayHasKey($id, $ways, "Weg ha.$id steht in der Quelle");
            self::assertNotSame([], array_filter($ways[$id]['belege'], fn($b) => ($b['repo'] ?? 'energietracker') === 'energietracker'), "Weg ha.$id ohne Beleg in der App");
        }
    }

    public function testTheGeneratedFilesCarryTheNumbersOfTheSourceInBothLanguages(): void
    {
        $all = self::functions();
        $n = count($all);
        $ki = count(array_filter($all, fn($f) => $f['mcp']['stufe'] !== 'nein'));
        $ha = count(array_filter($all, fn($f) => $f['ha']['stufe'] !== 'nein'));
        $an = count(array_filter($all, fn($f) => $f['anbindungen'] !== []));
        $groups = count(self::src()['gruppen']);
        $ids = array_column($all, 'id');
        self::assertSame($ids, array_values(array_unique($ids)), 'Kennungen eindeutig');
        foreach (['de' => "**$n Funktionen in $groups Gruppen, Stand ", 'en' => "**$n functions in $groups groups, as of "] as $lang => $lead) {
            $page = (string)file_get_contents(self::root() . ($lang === 'de' ? '/docs/referenz/funktionsliste.md' : '/docs/en/referenz/funktionsliste.md'));
            self::assertStringContainsString($lead . self::src()['version'], $page, "$lang: Zahl und Version der Seite");
            foreach ($all as $f) self::assertStringContainsString('<a id="f-' . $f['id'] . '"></a>**' . str_replace('|', '\\|', $f['name'][$lang]) . '**', $page, "$lang: Zeile {$f['id']}");
            $data = json_decode((string)file_get_contents(self::root() . "/public/data/funktionen.$lang.json"), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(['n' => $n, 'ki' => $ki, 'ha' => $ha, 'an' => $an], array_intersect_key($data['summen'], ['n' => 1, 'ki' => 1, 'ha' => 1, 'an' => 1]), "$lang: Summen der Ansicht");
            $dataIds = [];
            foreach ($data['gruppen'] as $g) foreach ($g['funktionen'] as $f) $dataIds[] = $f['id'];
            self::assertSame($ids, $dataIds, "$lang: dieselben Funktionen in derselben Reihenfolge");
            self::assertStringNotContainsString('"belege"', (string)json_encode($data), "$lang: die Daten der Ansicht tragen keine Belege");
        }
        self::assertSame(trim((string)file_get_contents(self::root() . '/VERSION')), self::src()['version'], 'die Liste trägt die Version des Release');
    }

    public function testNoPrivatePathAndNoForbiddenSignInTheSource(): void
    {
        $raw = (string)file_get_contents(self::root() . '/' . self::SOURCE);
        self::assertSame(0, preg_match('#/Users/|/home/[a-z]|[A-Za-z]:\\\\\\\\#', $raw), 'kein privater Pfad in der Quelle');
        foreach (self::functions() as $f) {
            foreach (['de', 'en'] as $lang) {
                foreach ([$f['name'][$lang], $f['text'][$lang], $f['ort'][$lang], $f['mcp']['hinweis'][$lang] ?? '', $f['ha']['hinweis'][$lang] ?? ''] as $s) {
                    self::assertSame(0, preg_match('/[–—·€]|\*\*/u', $s), "{$f['id']} ($lang): Gedankenstrich, Mittelpunkt, Betrag oder Fettung in „{$s}“");
                }
                self::assertMatchesRegularExpression('/[.?]$/', $f['text'][$lang], "{$f['id']} ($lang): der Satz endet");
            }
        }
    }
}
