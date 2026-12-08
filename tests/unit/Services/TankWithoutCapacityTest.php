<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\DataIssues;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket N) — Ein Tank ganz ohne Größe (das Feld fehlt, ist null oder leer) bekommt denselben Hinweis wie ein Tank
 * mit Größe 0: `tank_capacity`, Wirkung `notice`. Die Wirkung ist dieselbe (kein Füllstand in Prozent, keine Tank-Warnung).
 * Die Schreibwege verlangen eine Größe, eine ältere Sicherung kann ohne sie kommen, und der Import nimmt „leer“ als „nicht
 * eingetragen“ an. Bis dahin meldete der Bestand einen solchen Tank nicht.
 */
#[CoversClass(DataIssues::class)]
final class TankWithoutCapacityTest extends ServiceTestCase
{
    /** Größe direkt in die Datei (wie aus einer älteren Sicherung); `$drop` nimmt das Feld ganz heraus. */
    private function tankSize(string $id, mixed $capacity, bool $drop = false): void
    {
        $m = (array)$this->store->read('heizoel/meters.json', []);
        foreach ($m as $i => $x) {
            if (($x['id'] ?? null) !== $id) continue;
            if ($drop) unset($m[$i]['capacity']); else $m[$i]['capacity'] = $capacity;
        }
        $this->store->write('heizoel/meters.json', $m);
    }

    /** @return list<array<string,mixed>> */
    private function found(): array
    {
        return array_values(array_filter((new DataIssues($this->store))->scan(), fn($i) => $i['pot'] === 'heizoel/meters'));
    }

    public function testATankWithoutAnySizeGetsTheNoticeOfSizeZero(): void
    {
        $oil = (string)$this->meters->create('heizoel', ['name' => 'Erdtank', 'capacity' => 3000, 'initial_stock' => 900, 'installed_on' => '2024-01-01'])['id'];
        self::assertSame([], $this->found(), 'mit Größe kein Fund');
        $notice = [['pot' => 'heizoel/meters', 'index' => 0, 'id' => $oil, 'problems' => [DataIssues::TANK_CAPACITY], 'excluded' => false, 'effect' => 'notice']];
        $this->tankSize($oil, null, true);
        self::assertSame($notice, $this->found(), 'Feld fehlt');
        foreach ([null, '', 0] as $v) {
            $this->tankSize($oil, $v);
            self::assertSame($notice, $this->found(), 'Größe ' . json_encode($v));
        }
        $summary = (new DataIssues($this->store))->summary();
        self::assertSame([1, 1], [$summary['count'], ((array)$summary['kinds'])['tank_capacity'] ?? null]);
        // Leerraum ist keine leere Angabe, sondern unlesbar: Das meldet die Regel des Felds, kein Hinweis dazu
        $this->tankSize($oil, '  ');
        self::assertSame(['number:capacity'], $this->found()[0]['problems'] ?? null);
        // der eigene Export eines Tanks ohne Größe spielt sich ein (der Hinweis ist kein Fund des Imports)
        $this->tankSize($oil, null, true);
        $backup = new BackupService($this->store, $this->i18n);
        self::assertSame([], $backup->import($backup->export(false), true)['problems']);
    }

    /**
     * v3.14.0 (W2-11, Maintainer) — Ein Text für beide Fälle: Er nennt die fehlende Größe und die Größe 0, in sieben Sprachen
     * (bis dahin „Tankkapazität ist 0“ auch für einen Tank ohne Eintrag).
     */
    public function testTheNoticeTextNamesAMissingSizeAndSizeZero(): void
    {
        $want = ['de' => 'fehlt oder ist 0', 'en' => 'is missing or 0', 'fr' => 'manque ou vaut 0', 'it' => 'manca o è 0', 'es' => 'falta o es 0',
            'pt' => 'falta ou é 0', 'nl' => 'ontbreekt of is 0'];
        foreach ($want as $l => $phrase) {
            $cat = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$l.json"), true, 512, JSON_THROW_ON_ERROR);
            self::assertStringContainsString($phrase, (string)($cat['settings']['backup']['problem']['tank_capacity'] ?? ''), $l);
        }
    }

    /** Die API-Referenz sagt es in beiden Sprachen, im Abschnitt über `data_issues` (doc-claim health-data-issues). */
    public function testTheReferenceNamesTheTankWithoutAnySize(): void
    {
        foreach (['docs/referenz/api.md' => 'ebenso ein Tank ganz ohne Größe (das Feld fehlt oder ist leer)',
                  'docs/en/referenz/api.md' => 'and so is a tank with no capacity at all (the field is missing or empty)'] as $rel => $phrase) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: health-data-issues -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $rel);
            self::assertStringContainsString($phrase, str_replace(["**", "\n"], ['', ' '], $m[1]), $rel);
        }
    }
}
