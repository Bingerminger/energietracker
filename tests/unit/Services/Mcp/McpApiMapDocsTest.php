<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B-61, Entscheidung P5-F3) — Die Liste „KI-Schnittstelle und API je Funktion“
 * (`docs/entwicklung/ki-schnittstelle.md`, EN-Spiegel) ist vollständig und stimmt:
 *  - jede registrierte Route steht in genau einer Zeile (eine neue Route ohne Zeile macht diesen Test rot: Dann ist die
 *    Frage „lesen oder vorschlagen über die KI-Schnittstelle?“ für sie nicht beantwortet), keine Zeile nennt eine Route,
 *    die es nicht gibt;
 *  - jedes Werkzeug der KI-Schnittstelle steht in mindestens einer Zeile, keine nennt ein Werkzeug, das es nicht gibt;
 *  - die Art passt zum Werkzeug: „lesen“ nur mit lesenden, „vorschlagen“ mit mindestens einem schreibenden (Vorschlag),
 *    „—“ ohne Werkzeug und mit Grund;
 *  - DE und EN nennen dieselben Routen und Werkzeuge je Zeile.
 */
#[CoversNothing]
final class McpApiMapDocsTest extends TestCase
{
    private const DOCS = ['de' => 'docs/entwicklung/ki-schnittstelle.md', 'en' => 'docs/en/entwicklung/ki-schnittstelle.md'];
    private const KIND = ['de' => ['lesen' => 'read', 'vorschlagen' => 'propose', '—' => 'none'], 'en' => ['read' => 'read', 'propose' => 'propose', '—' => 'none']];

    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }

    /** @return list<string> „METHODE /pfad“ aus src/bootstrap.php (wie ReleaseConsistencyTest) */
    private static function routes(): array
    {
        preg_match_all('/\$r->(get|post|put|patch|delete)\(\'([^\']+)\'/', (string)file_get_contents(self::root() . '/src/bootstrap.php'), $m, PREG_SET_ORDER);
        return array_map(fn($x) => strtoupper($x[1]) . ' ' . $x[2], $m);
    }

    /** @return array<string,string> Werkzeug → `read` | `write` (Tool::READ / Tool::WRITE) */
    private static function tools(): array
    {
        $out = [];
        foreach (glob(self::root() . '/src/Services/Mcp/Tools/*.php') ?: [] as $f) {
            preg_match_all("/new Tool\\('([a-z_]+)', Tool::(READ|WRITE)/", (string)file_get_contents($f), $m, PREG_SET_ORDER);
            foreach ($m as $x) $out[$x[1]] = strtolower($x[2]);
        }
        return $out;
    }

    /** @return list<array{name:string, routes:list<string>, tools:list<string>, kind:string, why:string}> */
    private static function table(string $lang): array
    {
        $md = (string)file_get_contents(self::root() . '/' . self::DOCS[$lang]);
        $rows = [];
        foreach (preg_split('/\R/u', $md) ?: [] as $line) {
            if (!str_starts_with($line, '| ') || str_starts_with($line, '|---') || preg_match('/^\| (Funktion|Function) \|/', $line)) continue;
            $cells = array_map('trim', explode(' | ', trim($line, " |")));
            self::assertCount(5, $cells, self::DOCS[$lang] . ": fünf Spalten erwartet: $line");
            preg_match_all('/`((GET|POST|PUT|PATCH|DELETE) \/api\/[^`]*)`/', $cells[1], $r);
            preg_match_all('/`([a-z_]+)`/', $cells[2], $t);
            $rows[] = ['name' => $cells[0], 'routes' => $r[1], 'tools' => $t[1], 'kind' => $cells[3], 'why' => $cells[4]];
        }
        self::assertGreaterThan(20, count($rows), self::DOCS[$lang] . ': Tabelle nicht gefunden');
        return $rows;
    }

    public function testEveryRouteStandsInExactlyOneRow(): void
    {
        $routes = self::routes();
        self::assertGreaterThan(200, count($routes));
        foreach (array_keys(self::DOCS) as $lang) {
            $listed = array_merge(...array_column(self::table($lang), 'routes'));
            self::assertSame([], array_values(array_diff($routes, $listed)), self::DOCS[$lang] . ': Routen ohne Zeile (lesen oder vorschlagen über die KI-Schnittstelle?)');
            self::assertSame([], array_values(array_diff($listed, $routes)), self::DOCS[$lang] . ': Routen, die es nicht gibt');
            self::assertSame([], array_values(array_unique(array_diff_assoc($listed, array_unique($listed)))), self::DOCS[$lang] . ': Route in mehreren Zeilen');
        }
    }

    public function testEveryToolStandsInARowAndTheKindFits(): void
    {
        $tools = self::tools();
        // v3.15.0 (W1) — 21 mit `run_house_scenario` (Zeile „Prognose und Werkstatt“)
        // v3.15.0 (#88) — 22 mit `get_dynamic_tariff_check`
        // v3.15.0 (K1-2) — 23 mit `get_workshop_stages` (Zeile „Werkstatt in drei Stufen“)
        // v3.15.0 (W5) — 24 mit `propose_workshop_scenario` (dieselbe Zeile, Art „vorschlagen“, E61)
        self::assertCount(24, $tools, 'Werkzeuge nicht gefunden (oder ein neues: dann auch hier eine Zeile)');
        foreach (array_keys(self::DOCS) as $lang) {
            $rows = self::table($lang);
            $named = array_merge(...array_column($rows, 'tools'));
            self::assertSame([], array_values(array_diff(array_keys($tools), $named)), self::DOCS[$lang] . ': Werkzeug ohne Zeile');
            foreach ($rows as $row) {
                $kind = self::KIND[$lang][$row['kind']] ?? null;
                self::assertNotNull($kind, self::DOCS[$lang] . ": Art „{$row['kind']}“ in „{$row['name']}“");
                foreach ($row['tools'] as $tool) {
                    // Werkzeuge in der Spalte „Warum“ (`apply_proposal` als Weg) zählen nicht; die Spalte KI-Werkzeuge nur echte
                    self::assertArrayHasKey($tool, $tools, self::DOCS[$lang] . ": „{$row['name']}“ nennt das Werkzeug $tool, das es nicht gibt");
                }
                $kinds = array_map(fn($t) => $tools[$t], $row['tools']);
                if ($kind === 'none') self::assertSame([], $row['tools'], self::DOCS[$lang] . ": „{$row['name']}“: „—“ ohne Werkzeug");
                if ($kind === 'read') self::assertSame([], array_values(array_diff($kinds, ['read'])), self::DOCS[$lang] . ": „{$row['name']}“: lesen nur mit lesenden Werkzeugen");
                if ($kind === 'propose') self::assertContains('write', $kinds, self::DOCS[$lang] . ": „{$row['name']}“: vorschlagen mit einem Vorschlag-Werkzeug");
                if ($kind !== 'none') self::assertNotSame([], $row['tools'], self::DOCS[$lang] . ": „{$row['name']}“ ohne Werkzeug");
                self::assertNotSame('', $row['why'], self::DOCS[$lang] . ": „{$row['name']}“ ohne Grund");
            }
        }
    }

    public function testGermanAndEnglishListTheSameRowsAndTheRuleIsWritten(): void
    {
        $de = self::table('de');
        $en = self::table('en');
        self::assertCount(count($de), $en);
        foreach ($de as $i => $row) {
            self::assertSame($row['routes'], $en[$i]['routes'], "Zeile $i: Routen");
            self::assertSame($row['tools'], $en[$i]['tools'], "Zeile $i: Werkzeuge");
            self::assertSame(self::KIND['de'][$row['kind']] ?? null, self::KIND['en'][$en[$i]['kind']] ?? null, "Zeile $i: Art");
        }
        $md = (string)file_get_contents(self::root() . '/' . self::DOCS['de']);
        self::assertStringContainsString('„lesen oder vorschlagen über die KI-Schnittstelle?“', $md);
        self::assertStringContainsString('Seit v3.15.0 gilt für neue Funktionen: lesend', $md);
        // das Beispiel der Seite gibt es wirklich (#102: die Rolle „nur Warmwasser“ in list_meters)
        self::assertStringContainsString('testTheHotWaterRoleOfAGasMeterIsReadable', (string)file_get_contents(self::root() . '/tests/unit/Services/Mcp/McpListMetersTest.php'));
    }
}
