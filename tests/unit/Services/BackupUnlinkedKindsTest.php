<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;
use Energietracker\Services\DataIssues;
use Energietracker\Support\FieldRules;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.14.0 — „Was die App exportiert, spielt sie wieder ein“, für die ganze Klasse der Funde, die der Bestand an
 * gespeicherten Daten melden kann (DataIssues): je Art ein Haushalt mit genau diesem Fund → Export → Einspielen.
 *
 *  - **Verweise ins Leere** (FieldRules::references, je Topf und Feld): Der Import übernimmt den Eintrag wie gesichert,
 *    die Vorschau zählt ihn unter `unlinked`, der Bestand meldet ihn danach wie vorher (Wirkung `notice`). Kein Weg lässt
 *    einen Zähler oder Einträge weg (Elternzähler oder Gruppe fehlt → der Zähler bleibt samt Ständen und Vertrag).
 *  - **Schreibweisen, die FieldRules::normalize einheitlich schreibt** („false“, „12,5“): kein Fund, der eigene Export
 *    spielt sich ein und steht danach in der einen Form da.
 *  - **Die übrigen Arten** (unbrauchbarer Tag, Stand, Betrag, zu langer Text, Einstellung, Temperatur …) übernimmt der
 *    Import ebenso wie gesichert und zählt sie unter `outdated`; abgewiesen bleiben Fehler der Form (fehlender Pflichtteil,
 *    Eintrag kein Objekt). Bis 3.13 wies er alle ab (seit 3.13.0, K2d). Der Test hält fest,
 *    welche Art wohin gehört: Eine neue Art des Bestands ohne Fall macht ihn rot.
 */
#[CoversClass(BackupService::class)]
#[CoversClass(DataIssues::class)]
final class BackupUnlinkedKindsTest extends ServiceTestCase
{
    private BackupService $backup;
    private string $strom;
    private string $sub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backup = new BackupService($this->store, $this->i18n);
        $this->strom = (string)$this->meters->list('strom')[0]['id'];
        $this->sub = (string)$this->meters->create('strom', ['name' => 'Werkstatt', 'installed_on' => '2024-01-01', 'parent_meter_id' => $this->strom])['id'];
        foreach (['2024-01-02' => 18000, '2024-07-01' => 19650] as $d => $c) $this->readings->create('strom', ['meter_id' => $this->strom, 'date' => $d, 'counter' => $c]);
        foreach (['2024-01-02' => 300, '2024-07-01' => 520] as $d => $c) $this->readings->create('strom', ['meter_id' => $this->sub, 'date' => $d, 'counter' => $c]);
        $this->contracts->create('strom', ['meter_id' => $this->strom, 'provider' => 'Stadtwerk Probe', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 29]], 'advance_payments' => [['from' => '2024-01-01', 'amount_eur' => 70]]]);
        $this->contracts->create('strom', ['meter_id' => $this->sub, 'provider' => 'Stadtwerk Probe', 'tariff_name' => 'Werkstatt', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 31]]]);
        $tank = (string)$this->meters->create('heizoel', ['name' => 'Kellertank', 'capacity' => 4500, 'initial_stock' => 1200, 'installed_on' => '2024-01-01'])['id'];
        $this->store->write('heizoel/deliveries.json', [['id' => 'del_t8', 'meter_id' => $tank, 'date' => '2024-05-04', 'quantity' => 800, 'total_eur' => 780]]);
        $water = (string)$this->meters->list('wasser')[0]['id'];
        $this->store->write('wasser/periods.json', [['id' => 'per_t8', 'meter_id' => $water, 'from' => '2024-01-01', 'to' => '2024-06-30', 'value' => 41]]);
        $gas = (string)$this->meters->list('gas')[0]['id'];
        $this->store->write('gas/bills.json', [['id' => 'b_t8', 'meter_id' => $gas, 'period_from' => '2024-01-01', 'period_to' => '2024-12-31']]);
        $this->store->write('strom/meter_groups.json', [['id' => 'g_strom_t8', 'name' => 'Haus', 'created_at' => '2024-01-01']]);
        $this->store->write('reminders.json', [['id' => 'rem_t8', 'title' => 'Schornsteinfeger', 'next_due' => '2027-02-01']]);
        $this->store->write('temperatures.json', ['2024-01-10' => ['avg' => 1.5, 'min' => -2, 'max' => 4]]);
    }

    /** Einen Datensatz in der Datei ändern, wie es eine ältere Version gespeichert hätte (ohne Prüfung). */
    private function patch(string $file, int $index, array $set, array $unset = []): void
    {
        $rows = (array)$this->store->read($file, []);
        $rows[$index] = array_merge($rows[$index], $set);
        foreach ($unset as $k) unset($rows[$index][$k]);
        $this->store->write($file, $rows);
    }

    private function index(string $file, string $id): int
    {
        return (int)array_search($id, array_column((array)$this->store->read($file, []), 'id'), true);
    }

    /** @return list<array<string,mixed>> */
    private function scan(): array
    {
        return (new DataIssues($this->store))->scan();
    }

    // ── Verweise ins Leere ──────────────────────────────────────────────

    /** @return array<string, array{0:string, 1:string, 2:string, 3:string}> Fall → [Verbrauchsart, Topf, Feld, Änderung] */
    public static function references(): array
    {
        return [
            'Ablesung an einem Zähler, den es nicht mehr gibt'  => ['strom', 'readings', 'meter_id', 'set'],
            'Lieferung an einem Tank, den es nicht mehr gibt'   => ['heizoel', 'deliveries', 'meter_id', 'set'],
            'Lieferung ganz ohne Tank'                          => ['heizoel', 'deliveries', 'meter_id', 'unset'],
            'Zeitraum an einem Zähler, den es nicht mehr gibt'  => ['wasser', 'periods', 'meter_id', 'set'],
            'Rechnung an einem Zähler, den es nicht mehr gibt'  => ['gas', 'bills', 'meter_id', 'set'],
            'Vertrag an einem Zähler, den es nicht mehr gibt'   => ['strom', 'contracts', 'meter_id', 'set'],
            'Vertrag an einer Gruppe, die es nicht mehr gibt'   => ['strom', 'contracts', 'meter_group_id', 'set'],
            'Zähler mit Elternzähler, den es nicht mehr gibt'   => ['strom', 'meters', 'parent_meter_id', 'set'],
            'Zähler in einer Gruppe, die es nicht mehr gibt'    => ['strom', 'meters', 'meter_group_id', 'set'],
        ];
    }

    /** Jedes Feld, das FieldRules::references in einem Topf melden kann, hat oben einen Fall. */
    public function testEveryReferenceTheStockCanReportHasACase(): void
    {
        $none = ['meters' => [], 'groups' => []];
        $possible = [];
        foreach (DataIssues::UTILITY_POTS as $pot) {
            foreach ([['meter_id' => 'x', 'meter_group_id' => 'y', 'parent_meter_id' => 'z'], ['meter_id' => 'x']] as $row) {
                foreach (FieldRules::references($pot, $row, $none) as $f) $possible["$pot:$f"] = true;
            }
        }
        $cases = [];
        foreach (self::references() as [, $pot, $field]) $cases["$pot:$field"] = true;
        ksort($possible);
        ksort($cases);
        self::assertSame(array_keys($possible), array_keys($cases));
    }

    #[DataProvider('references')]
    public function testAStockWithThisReferenceRestoresItsOwnBackupAsSaved(string $u, string $pot, string $field, string $how): void
    {
        self::assertSame([], $this->scan(), 'Vorbedingung: Haushalt ohne Fund');
        $file = "$u/$pot.json";
        // der Datensatz mit dem Verweis: der Unterzähler und sein Vertrag (am Hauptzähler hängt der Unterzähler), sonst der erste
        $i = match ($pot) { 'meters' => $this->index($file, $this->sub), 'contracts' => 1, default => 0 };
        $target = str_starts_with($field, 'meter_group') ? "g_{$u}_frueher" : "m_{$u}_frueher";
        $how === 'set' ? $this->patch($file, $i, [$field => $target]) : $this->patch($file, $i, [], [$field]);
        $saved = $this->store->read($file, []);
        $id = (string)$saved[$i]['id'];

        $before = $this->scan();
        self::assertSame([['pot' => "$u/$pot", 'index' => $i, 'id' => $id, 'problems' => ["reference:$field"], 'excluded' => false, 'effect' => 'notice']],
            $before, 'der Bestand meldet genau diesen Verweis, als Hinweis');

        $dump = $this->backup->export(false);
        $dry = $this->backup->import($dump, true);
        self::assertSame([], $dry['problems'], 'die eigene Sicherung spielt sich ein');
        self::assertSame([$u => [$pot => 1]], $dry['unlinked'], 'die Vorschau nennt den Eintrag');

        $all = [];
        foreach (\Energietracker\Config\Utilities::keys() as $k) foreach (BackupService::UTILITY_POTS as $p) $all["$k/$p"] = $this->store->read("$k/$p.json", []);
        $report = $this->backup->import($dump);
        self::assertSame([$u => [$pot => 1]], $report['unlinked']);
        self::assertSame($saved, $this->store->read($file, []), 'wie gesichert: nichts gelöscht, nichts verändert');
        foreach ($all as $k => $rows) self::assertSame($rows, $this->store->read("$k.json", []), "$k unverändert");
        self::assertSame($before, $this->scan(), 'danach derselbe Hinweis unter System');
    }

    /**
     * Kein Weg lässt einen Zähler weg: Fehlen Elternzähler und Gruppe, bleibt der Zähler samt Ständen und Vertrag, auch
     * wenn die Sicherung den Elternzähler gar nicht mehr enthält.
     */
    public function testAMeterWhoseParentAndGroupAreMissingStaysWithItsReadingsAndContract(): void
    {
        $dump = $this->backup->export(false);
        // die Sicherung ohne Hauptzähler: der Unterzähler verweist auf einen Zähler, den es nach dem Einspielen nicht gibt
        $dump['utilities']['strom']['meters'] = array_values(array_filter($dump['utilities']['strom']['meters'], fn($m) => $m['id'] !== $this->strom));
        $dump['utilities']['strom']['meters'][0]['meter_group_id'] = 'g_strom_aufgeloest';
        $dump['utilities']['strom']['meter_groups'] = [];
        $dry = $this->backup->import($dump, true);
        self::assertSame([], $dry['problems']);
        // der Unterzähler (Eltern und Gruppe fehlen: ein Eintrag), Stände und Vertrag des Hauptzählers
        self::assertSame(['strom' => ['meters' => 1, 'readings' => 2, 'contracts' => 1]], $dry['unlinked']);
        $this->backup->import($dump);
        foreach (['meters', 'readings', 'contracts', 'meter_groups'] as $pot) {
            self::assertSame($dump['utilities']['strom'][$pot], $this->store->read("strom/$pot.json", []), "strom/$pot wie gesichert");
        }
        self::assertCount(1, $this->store->read('strom/meters.json', []));
        self::assertCount(4, $this->store->read('strom/readings.json', []), 'alle vier Stände bleiben');
        self::assertSame(['reference:parent_meter_id', 'reference:meter_group_id'],
            array_values(array_filter($this->scan(), fn($i) => $i['pot'] === 'strom/meters'))[0]['problems'] ?? null);
    }

    // ── Schreibweisen, die normalize einheitlich schreibt ───────────────

    public function testSpellingsNormalizeWritesAreNoFindingAndRestoreInTheOneForm(): void
    {
        $this->patch('strom/readings.json', 0, ['is_estimated' => 'false', 'price_cents' => '29,8']);
        $this->patch('strom/contracts.json', 0, ['is_shadow' => 'nein']);
        $this->patch('strom/meters.json', 0, ['active' => 'ja']);
        $this->patch('heizoel/deliveries.json', 0, ['quantity' => '800,5', 'is_planned' => 'off']);
        self::assertSame([], $this->scan(), 'kein Fund');
        $dump = $this->backup->export(false);
        self::assertSame([], $this->backup->import($dump, true)['problems']);
        $this->backup->import($dump);
        $r = $this->store->read('strom/readings.json', [])[0];
        self::assertSame([false, 29.8], [$r['is_estimated'], $r['price_cents']]);
        self::assertFalse($this->store->read('strom/contracts.json', [])[0]['is_shadow']);
        self::assertTrue($this->store->read('strom/meters.json', [])[0]['active']);
        $d = $this->store->read('heizoel/deliveries.json', [])[0];
        self::assertSame([800.5, false], [$d['quantity'], $d['is_planned']]);
    }

    // ── Die ganze Klasse: jede Art des Bestands und was der Import damit tut ──

    /**
     * Fall je Art: [Änderung am Haushalt, Art im Bestand, Ergebnis des Imports]. `imports`: wie gesichert eingespielt
     * (v3.14.0, „Was die App exportiert, spielt sie wieder ein“; bis 3.13 abgewiesen bis auf die Tankgröße);
     * `rejected`: abgewiesen mit derselben Art (Fehler der Form: fehlender Pflichtteil, Eintrag kein Objekt).
     *
     * @return array<string, array{0: callable(self): void, 1: string, 2: string}>
     */
    public static function stockKinds(): array
    {
        $readings = 'strom/readings.json';
        return [
            'reference: Lieferung ohne Tank'           => [fn(self $t) => $t->patch('heizoel/deliveries.json', 0, ['meter_id' => 'm_heizoel_frueher']), 'reference', 'imports'],
            'tank_capacity: Tank ohne Größe'           => [fn(self $t) => $t->patch('heizoel/meters.json', 0, ['capacity' => 0]), 'tank_capacity', 'imports'],
            'bool: Wahrheitswert „womöglich“'          => [fn(self $t) => $t->patch($readings, 0, ['is_estimated' => 'womöglich']), 'bool', 'imports'],
            'date: Vertragsende „31.12.2024“'          => [fn(self $t) => $t->patch('strom/contracts.json', 0, ['end' => '31.12.2024']), 'date', 'imports'],
            'date_range: Stand im Jahr 0150'           => [fn(self $t) => $t->patch($readings, 0, ['date' => '0150-03-01']), 'date_range', 'imports'],
            'counter: Stand „elf“'                     => [fn(self $t) => $t->patch($readings, 1, ['counter' => 'elf']), 'counter', 'imports'],
            'number: Lieferung mit negativem Betrag'   => [fn(self $t) => $t->patch('heizoel/deliveries.json', 0, ['total_eur' => -7.5]), 'number', 'imports'],
            'text: Notiz als Objekt'                   => [fn(self $t) => $t->patch($readings, 0, ['note' => ['text' => 'alt']]), 'text', 'imports'],
            'list: Preisliste als Text'                => [fn(self $t) => $t->patch('strom/contracts.json', 0, ['working_prices' => 'x']), 'list', 'imports'],
            'object: Wasserblock als Liste'            => [fn(self $t) => $t->patch('strom/contracts.json', 0, ['trinkwasser' => [1, 2]]), 'object', 'imports'],
            // v3.15.0 (B-12) — Uhrzeit des Pushs um Mitternacht
            'time: Uhrzeit „24:00“'                    => [fn(self $t) => $t->patch($readings, 0, ['time_of_day' => '24:00']), 'time', 'imports'],
            'missing: Lieferung ohne Menge'            => [fn(self $t) => $t->patch('heizoel/deliveries.json', 0, [], ['quantity']), 'missing', 'rejected'],
            'not_an_object: Ablesung als Text'         => [function (self $t) use ($readings): void {
                $r = (array)$t->store->read($readings, []); $r[] = 'kaputt'; $t->store->write($readings, $r); }, 'not_an_object', 'rejected'],
            'too_long: Notiz über 2.000 Zeichen'       => [fn(self $t) => $t->patch($readings, 0, ['note' => str_repeat('Keller, Regal links. ', 100)]), 'too_long', 'imports'],
            'setting: Fälligkeitstag 40'               => [function (self $t): void {
                $s = (array)$t->store->read('settings.json', []); $s['advance_due_day'] = 40; $t->store->write('settings.json', $s); }, 'setting', 'imports'],
            'entry: Temperatur an einem Tag 2024-13-01' => [fn(self $t) => $t->store->write('temperatures.json', ['2024-13-01' => ['avg' => 1, 'min' => 0, 'max' => 2]]), 'entry', 'imports'],
            'value: Temperatur „warm“'                 => [fn(self $t) => $t->store->write('temperatures.json', ['2024-01-10' => ['avg' => 'warm', 'min' => 0, 'max' => 2]]), 'value', 'imports'],
        ];
    }

    /**
     * Jede Art, die der Bestand melden kann, hat einen Fall: die Arten der Regeln (FieldRules::KINDS, `missing`), die
     * nur der Bestand meldet (DataIssues::KINDS, ::KINDS_WITH_FIELD), dazu Zeile ohne Objekt, Höchstlänge, Einstellung
     * und Temperaturen (Support\TemperatureRules). Eine neue Art ohne Fall macht den Test rot.
     */
    public function testEveryKindTheStockCanReportHasACase(): void
    {
        $root = dirname(__DIR__, 3);
        $stockSrc = (string)file_get_contents("$root/src/Services/DataIssues.php") . (string)file_get_contents("$root/src/Support/TemperatureRules.php")
            . (string)file_get_contents("$root/src/Support/FieldRules.php");
        $more = ['not_an_object', 'too_long', 'setting', 'entry', 'value'];
        foreach ($more as $k) self::assertMatchesRegularExpression("/['\"]$k/", $stockSrc, "der Bestand meldet $k");
        $kinds = array_unique([...FieldRules::KINDS, 'missing', ...DataIssues::KINDS, ...DataIssues::KINDS_WITH_FIELD, ...$more]);
        sort($kinds);
        $cases = array_unique(array_map(fn($c) => $c[1], self::stockKinds()));
        sort($cases);
        self::assertSame($kinds, $cases);
    }

    /** @param callable(self): void $make */
    #[DataProvider('stockKinds')]
    public function testWhatTheImportDoesWithEachKindOfTheStock(callable $make, string $kind, string $outcome): void
    {
        self::assertSame([], $this->scan(), 'Vorbedingung: Haushalt ohne Fund');
        $make($this);
        $found = [];
        foreach ($this->scan() as $i) foreach ($i['problems'] as $p) $found[] = explode(':', $p, 2)[0];
        self::assertSame([$kind], array_values(array_unique($found)), 'der Bestand meldet genau diese Art');
        $dump = $this->backup->export(false);
        $before = $this->scan();
        try {
            $report = $this->backup->import($dump, true);
            self::assertSame('imports', $outcome, "$kind spielt sich ein, erwartet: $outcome");
            self::assertSame([], $report['problems']);
        } catch (BackupInvalidException $e) {
            $kinds = array_values(array_unique(array_map(fn($p) => explode(':', (string)$p['problem'], 2)[0], $e->problems)));
            self::assertSame('rejected', $outcome, "$kind abgewiesen: " . json_encode($e->problems));
            self::assertSame([$kind], $kinds, 'der Import nennt dieselbe Art');
            return;
        }
        // v3.14.0 — der Hinweis: Verweise unter `unlinked`, die Tankgröße ohne Hinweis (wie seit 3.14 im Bestand), sonst `outdated`
        $hints = ['unlinked' => count((array)$report['unlinked']), 'outdated' => array_sum((array)$report['outdated'])];
        self::assertSame(match ($kind) { 'reference' => ['unlinked' => 1, 'outdated' => 0], 'tank_capacity' => ['unlinked' => 0, 'outdated' => 0],
            default => ['unlinked' => 0, 'outdated' => 1] }, $hints, json_encode($report['outdated']));
        $this->backup->import($dump);
        self::assertSame($before, $this->scan(), 'danach derselbe Fund unter System');
    }
}
