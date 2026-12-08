<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\DataIssues;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — Was nur der Bestand meldet: eine Tankgröße 0 als Hinweis (`tank_capacity`, Wirkung `notice`). Der
 * Backup-Import nimmt sie an (eine eigene ältere Sicherung wird nie abgewiesen); die Schreibwege verlangen eine Größe
 * über 0. Jede Art, die nur der Bestand meldet, und jede Wirkung hat einen Text in sieben Sprachen, und die Diagnose
 * kennt jede Wirkung (sonst zeigte sie für einen Hinweis „lässt sich erst nach dem Korrigieren einspielen“).
 */
#[CoversClass(DataIssues::class)]
final class DataIssuesKindsTest extends ServiceTestCase
{
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** Größe direkt in die Datei (wie aus einer älteren Sicherung): Die Schreibwege nehmen 0 nicht an. */
    private function tankSize(string $u, string $id, mixed $capacity, array $extra = []): void
    {
        $m = (array)$this->store->read("$u/meters.json", []);
        foreach ($m as $i => $x) if (($x['id'] ?? null) === $id) $m[$i] = array_merge($x, ['capacity' => $capacity], $extra);
        $this->store->write("$u/meters.json", $m);
    }

    /** @return list<array<string,mixed>> */
    private function found(string $pot): array
    {
        return array_values(array_filter((new DataIssues($this->store))->scan(), fn($i) => $i['pot'] === $pot));
    }

    public function testATankWithoutSizeIsANoticeAndItsBackupStillImports(): void
    {
        $oil = (string)$this->meters->create('heizoel', ['name' => 'Erdtank', 'capacity' => 3000, 'initial_stock' => 900, 'installed_on' => '2024-01-01'])['id'];
        $pel = (string)$this->meters->create('pellets', ['name' => 'Lager', 'capacity' => 6000, 'initial_stock' => 2000, 'installed_on' => '2024-01-01'])['id'];
        self::assertSame([], (new DataIssues($this->store))->scan(), 'mit Größe kein Fund');
        foreach ([0, '0', 0.0, '0,0'] as $zero) {
            $this->tankSize('heizoel', $oil, $zero);
            self::assertSame([['pot' => 'heizoel/meters', 'index' => 0, 'id' => $oil, 'problems' => [DataIssues::TANK_CAPACITY],
                'excluded' => false, 'effect' => 'notice']], $this->found('heizoel/meters'), 'Größe ' . json_encode($zero));
        }
        $this->tankSize('pellets', $pel, 0);
        self::assertSame(['tank_capacity'], $this->found('pellets/meters')[0]['problems'] ?? null);
        $summary = (new DataIssues($this->store))->summary();
        self::assertSame(2, ((array)$summary['kinds'])['tank_capacity'] ?? null);
        self::assertSame(2, $summary['count']);
        // der eigene Export spielt sich ein (der Hinweis ist kein Fund des Imports)
        $backup = new BackupService($this->store, $this->i18n);
        self::assertSame([], $backup->import($backup->export(false), true)['problems']);
        // eine unlesbare oder negative Größe meldet die Regel des Felds, kein Hinweis (ganz ohne Größe: TankWithoutCapacityTest)
        $this->tankSize('heizoel', $oil, -5);
        self::assertSame(['number:capacity'], $this->found('heizoel/meters')[0]['problems'] ?? null);
        $this->tankSize('heizoel', $oil, 1);
        self::assertSame([], $this->found('heizoel/meters'), 'kleinster Tank, aber über 0');
    }

    /** Nur Lieferarten haben einen Tank; neben einem anderen Fund bleibt dessen Wirkung. */
    public function testOnlyTanksGetTheNoticeAndOtherFindingsKeepTheirEffect(): void
    {
        $gas = (string)$this->meters->list('gas')[0]['id'];
        $this->tankSize('gas', $gas, 0);
        self::assertSame([], $this->found('gas/meters'), 'ein Gaszähler hat keinen Tank');
        $oil = (string)$this->meters->create('heizoel', ['name' => 'Erdtank', 'capacity' => 3000, 'initial_stock' => 900, 'installed_on' => '2024-01-01'])['id'];
        $this->tankSize('heizoel', $oil, 0, ['parent_meter_id' => 'm_heizoel_abgebaut']);
        $f = $this->found('heizoel/meters')[0];
        // v3.14.0 — ein Verweis ins Leere ist selbst ein Hinweis (der Import übernimmt ihn wie gesichert); bis 3.13 `kept`
        self::assertSame([['reference:parent_meter_id', 'tank_capacity'], 'notice'], [$f['problems'], $f['effect']]);
        $this->tankSize('heizoel', $oil, 0, ['parent_meter_id' => 'm_heizoel_abgebaut', 'notes' => str_repeat('Erdtank hinter der Garage. ', 80)]);
        $f = $this->found('heizoel/meters')[0];
        self::assertSame([['reference:parent_meter_id', 'too_long:notes', 'tank_capacity'], 'kept'], [$f['problems'], $f['effect']], 'neben einem zu langen Text: kept');
        $this->tankSize('heizoel', $oil, 0, ['notes' => null]);
        $this->tankSize('heizoel', $oil, 0, ['parent_meter_id' => null, 'active' => 'vielleicht']);
        $f = $this->found('heizoel/meters')[0];
        self::assertSame([['bool:active', 'tank_capacity'], 'field'], [$f['problems'], $f['effect']]);
    }

    public function testEveryKindOnlyTheStockReportsHasATextInSevenLanguages(): void
    {
        $js = (string)file_get_contents($this->root() . '/public/js/lib/backup-problems.js');
        self::assertSame(1, preg_match('/PROBLEM_ARG_IN_TEXT = new Set\(\[([^\]]*)\]\)/', $js, $m));
        self::assertNotEmpty(DataIssues::KINDS);
        foreach (self::LANGS as $l) {
            $cat = json_decode((string)file_get_contents($this->root() . "/public/locales/$l.json"), true, 512, JSON_THROW_ON_ERROR);
            foreach (DataIssues::KINDS as $k) {
                $text = $cat['settings']['backup']['problem'][$k] ?? null;
                self::assertIsString($text, "$l: settings.backup.problem.$k fehlt");
                self::assertNotSame('', trim($text));
                self::assertSame(0, preg_match('/\{[a-z]+\}/', $text), "$l: $k ohne Platzhalter (der Bestand meldet die Art ohne Angabe)");
            }
        }
        foreach (DataIssues::KINDS as $k) self::assertStringNotContainsString("'$k'", $m[1], "$k gehört nicht zu den Arten des Imports");
    }

    /** @return array<string, array{0:string, 1:string, 2:string}> */
    public static function apiDocs(): array
    {
        return ['de' => ['docs/referenz/api.md', 'Summe der Arten', 'Tankgröße 0'], 'en' => ['docs/en/referenz/api.md', 'sum of the kinds', 'tank capacity of 0']];
    }

    /** Was die API-Referenz über `data_issues` zusagt (Zählung, Temperaturen, Hinweis), hält dieser Test zusammen mit den übrigen. */
    #[\PHPUnit\Framework\Attributes\DataProvider('apiDocs')]
    public function testTheReferenceSaysWhatTheStockReports(string $rel, string $sum, string $tank): void
    {
        $md = (string)file_get_contents($this->root() . "/$rel");
        $claim = function (string $name) use ($md, $rel): string {
            self::assertSame(1, preg_match('/<!-- doc-claim: ' . $name . ' -->(.*?)<!-- \/doc-claim -->/s', $md, $m), "$rel: $name");
            return $m[1];
        };
        $health = $claim('health-data-issues');
        foreach ([$sum, $tank, '`temperatures`', '`value:2025-01-10.avg`', '`tank_capacity`', '"count": 3', '"date_range": 1, "setting": 2'] as $s) {
            self::assertStringContainsString($s, $health, "$rel: $s");
        }
        // das Beispiel rechnet nach der Regel: 1 + 2 = 3
        self::assertSame(1, preg_match('/"count": (\d+), "kinds": \{ "date_range": (\d+), "setting": (\d+) \}/', $health, $n));
        self::assertSame((int)$n[1], (int)$n[2] + (int)$n[3]);
        $parity = $claim('data-issues-parity');
        foreach (['`notice`', '`tank_capacity`', '.rad`'] as $s) self::assertStringContainsString($s, $parity, "$rel: $s");
        // v3.14.0 — die Wirkung der Tankgröße im selben Satz (seit dem Hinweis für Verweise ins Leere steht `notice` zweimal da)
        self::assertMatchesRegularExpression('/`tank_capacity`\)[^.]*`notice`/', $parity, "$rel: Tankgröße mit Wirkung notice");
        self::assertSame(DataIssues::TANK_CAPACITY, 'tank_capacity');
        self::assertStringContainsString($tank, $claim('backup-problems'), "$rel: der Import nimmt die Tankgröße 0 an");
    }

    public function testEveryEffectOfTheStockHasATextAndAPlaceInTheDiagnosis(): void
    {
        $src = (string)file_get_contents($this->root() . '/src/Services/DataIssues.php');
        $view = (string)file_get_contents($this->root() . '/public/js/views/settings-system.js');
        self::assertSame(1, preg_match('/const DATA_ISSUE_EFFECT = \{(.*?)\};/s', $view, $m));
        foreach (['excluded', 'field', 'default', 'kept', 'notice'] as $e) {
            self::assertStringContainsString("'$e'", $src, "DataIssues meldet $e");
            $key = 'settings.diag.effect' . ucfirst($e);
            self::assertStringContainsString("$e: '$key'", preg_replace('/\s+/', ' ', $m[1]), "Diagnose kennt $e");
            foreach (self::LANGS as $l) {
                $cat = json_decode((string)file_get_contents($this->root() . "/public/locales/$l.json"), true, 512, JSON_THROW_ON_ERROR);
                self::assertIsString($cat['settings']['diag']['effect' . ucfirst($e)] ?? null, "$l: $key fehlt");
            }
        }
    }
}
