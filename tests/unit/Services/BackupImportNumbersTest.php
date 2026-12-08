<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;
use Energietracker\Services\SettingsService;
use Energietracker\Support\Input;
use Energietracker\Support\TemperatureRules;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.14.0 — Der Backup-Import liest Zahlen wie der Schreibweg (Input::decimal: alles, was `is_numeric` nimmt, dazu
 * „12,5“) und speichert sie als Zahl. Bisher wies er eine Temperatur „12,5“ ab (`is_numeric`), schrieb „12.5“ als Text
 * und übernahm Einstellungen roh: „182,5“ m² blieb Text, und wer mit `(float)` las, rechnete mit 182. Eine Tankgröße 0
 * nimmt er an (eine eigene ältere Sicherung wird nie abgewiesen), der Bestand meldet sie als Hinweis (DataIssues).
 */
#[CoversClass(BackupService::class)]
#[CoversClass(SettingsService::class)]
#[CoversClass(TemperatureRules::class)]
final class BackupImportNumbersTest extends ServiceTestCase
{
    private BackupService $backup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backup = new BackupService($this->store, $this->i18n);
        $this->store->write('temperatures.json', [
            '2023-01-04' => ['avg' => 1.5, 'min' => -2, 'max' => 4, 'source' => 'manual'],
            '2023-01-05' => ['avg' => 2, 'min' => -1.5, 'max' => 5, 'source' => 'manual'],
        ]);
    }

    /** @return array<string,mixed> */
    private function settingsFile(): array
    {
        return (array)json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true);
    }

    public function testANumberAsTextInASettingIsStoredAsTheWriteRouteStoresIt(): void
    {
        $dump = $this->backup->export(false);
        $dump['settings']['wohnflaeche_m2'] = '182,5';
        $dump['settings']['hdd_base_temp'] = '15,5';
        $dump['settings']['tank_warn_pct'] = '20';
        $dump['settings']['co2_pv_avoided'] = '381,04';     // der Schreibweg rundet auf eine Stelle
        $dump['settings']['location_name'] = '12';          // Text-Einstellung: bleibt Text
        $dump['settings']['eine_unbekannte'] = '7,5';        // unbekannt: bleibt, wie sie ist
        $this->backup->import($dump);
        $s = $this->settingsFile();
        self::assertSame(182.5, $s['wohnflaeche_m2']);
        self::assertSame(15.5, $s['hdd_base_temp']);
        self::assertSame(20, $s['tank_warn_pct']);
        self::assertSame(381, $s['co2_pv_avoided'], 'gerundet wie am Schreibweg, als Zahl (JSON schreibt 381.0 als 381)');
        self::assertSame('12', $s['location_name']);
        self::assertSame('7,5', $s['eine_unbekannte']);
        // die Leser bekommen die Zahl (bisher „15,5“, und `(float)` machte 15 daraus)
        self::assertSame(15.5, (new SettingsService($this->store))->get('hdd_base_temp'));

        // genau wie PATCH /api/settings
        $direct = new SettingsService($this->store);
        $direct->set(['wohnflaeche_m2' => '182,5', 'hdd_base_temp' => '15,5', 'tank_warn_pct' => '20', 'co2_pv_avoided' => '381,04']);
        $viaPatch = $this->settingsFile();
        foreach (['wohnflaeche_m2', 'hdd_base_temp', 'tank_warn_pct', 'co2_pv_avoided'] as $k) self::assertSame($viaPatch[$k], $s[$k], $k);
    }

    /**
     * Eine Einstellung, die die Prüfung abweist, bleibt ein Fund; der Import ändert sie nicht (keine Umwandlung vorbei an der
     * Prüfung). v3.14.0 — der Fund ist ein Hinweis (`outdated`), eingespielt wird der Wert wie gesichert (bis 3.13
     * abgewiesen); der Bestand nennt ihn danach und liest die Vorgabe.
     */
    public function testARejectedNumberStaysAFinding(): void
    {
        $dump = $this->backup->export(false);
        $dump['settings']['tank_warn_pct'] = '120,5';
        $dry = $this->backup->import($dump, true);
        self::assertSame([[], ['settings' => 1]], [$dry['problems'], $dry['outdated']]);
        $this->backup->import($dump);
        self::assertSame('120,5', $this->settingsFile()['tank_warn_pct'], 'wie gesichert, nicht umgewandelt');
        $found = array_values(array_filter((new \Energietracker\Services\DataIssues($this->store))->scan(), fn($i) => $i['pot'] === 'settings'));
        self::assertSame(['setting:tank_warn_pct'], $found[0]['problems'] ?? null);
    }

    public function testTemperaturesWithCommaOrPointAreStoredAsNumbers(): void
    {
        $dump = $this->backup->export(false);
        $dump['temperatures']['2023-01-04'] = ['avg' => '12,5', 'min' => '12.5', 'max' => 13, 'source' => 'manual'];
        $dump['temperatures']['2023-01-06'] = ['avg' => ' -3,5 ', 'min' => '-7', 'max' => '1e0', 'source' => 'csv', 'rad' => '2.5'];
        $report = $this->backup->import($dump, true);
        self::assertSame([], $report['problems'], '„12,5“ wird nicht mehr abgewiesen');
        $this->backup->import($dump);
        $t = (array)json_decode((string)file_get_contents($this->dataDir . '/temperatures.json'), true);
        self::assertSame(['avg' => 12.5, 'min' => 12.5, 'max' => 13, 'source' => 'manual'], $t['2023-01-04']);
        self::assertSame(['avg' => -3.5, 'min' => -7, 'max' => 1, 'source' => 'csv', 'rad' => 2.5], $t['2023-01-06'], 'als Zahl (JSON schreibt −7.0 als −7)');
        self::assertSame(['avg' => 2, 'min' => -1.5, 'max' => 5, 'source' => 'manual'], $t['2023-01-05'], 'Zahlen bleiben, wie sie sind');
    }

    /**
     * Unlesbares nennt der Import je Tag (bis v3.13.0 nur den ersten Tag). v3.14.0 — als Hinweis: Der Bestand meldet dieselben
     * Tage und lässt sie aus der Rechnung, der Import übernimmt sie wie gesichert und zählt sie unter `outdated` (bis 3.13
     * abgewiesen).
     */
    public function testATemperatureAsAWordIsRejectedAndEveryBadDayIsNamed(): void
    {
        $dump = $this->backup->export(false);
        $dump['temperatures']['2023-01-04']['avg'] = 'warm';
        $dump['temperatures']['2023-01-05']['max'] = 61;
        $dump['temperatures']['2023-01-07'] = 'kalt';
        $dump['temperatures']['2023-01-08'] = ['avg' => '2.405,5', 'min' => 0, 'max' => 1];
        $dry = $this->backup->import($dump, true);
        self::assertSame([[], ['temperatures' => 4]], [$dry['problems'], $dry['outdated']], 'vier Tage, je einer');
        $this->backup->import($dump);
        $days = array_column((new \Energietracker\Services\DataIssues($this->store))->scan(), 'id');
        sort($days);
        self::assertSame(['2023-01-04', '2023-01-05', '2023-01-07', '2023-01-08'], $days, 'der Bestand nennt dieselben Tage');
        self::assertSame('kalt', $this->store->read('temperatures.json', [])['2023-01-07'], 'wie gesichert');
    }

    /** @return array<string, array{0:string}> */
    public static function numericSpellings(): array
    {
        $out = [];
        foreach (['12', '12.5', '-4', '+3', '.5', '5.', '1e1', '2.5E-1', ' 12.5', "12.5 ", "\t7\n", '0', '-0.0'] as $s) $out[json_encode($s)] = [$s];
        return $out;
    }

    /** Alles, was `is_numeric` nimmt, liest Input::decimal ebenso, mit demselben Wert (keine ältere Sicherung fällt durch). */
    #[DataProvider('numericSpellings')]
    public function testEverySpellingIsNumericTookIsReadTheSame(string $s): void
    {
        self::assertTrue(is_numeric($s), "$s ist is_numeric");
        self::assertSame((float)$s, Input::decimal($s), $s);
        self::assertSame((float)$s, TemperatureRules::value($s), "$s als Temperatur");
    }

    /** Was `is_numeric` nicht nahm, bleibt außer „12,5“ unlesbar; der Bereich bleibt −90 bis 60 °C. */
    public function testWhatIsNumericRejectedStaysUnreadableExceptTheComma(): void
    {
        self::assertSame(12.5, TemperatureRules::value('12,5'));
        foreach (['warm', '', '0x1A', '1_000', '2.405,5', '2,405.5', true, false, [], [1], null] as $v) {
            self::assertNull(TemperatureRules::value($v), json_encode($v));
        }
        self::assertSame([-90.0, 60.0, null, null], [TemperatureRules::value(-90), TemperatureRules::value('60'), TemperatureRules::value(-90.1), TemperatureRules::value('60,1')]);
    }

    public function testATankOfSizeZeroIsImportedAsItIs(): void
    {
        $tank = (string)$this->meters->create('heizoel', ['name' => 'Erdtank', 'capacity' => 3000, 'initial_stock' => 900, 'installed_on' => '2023-01-01'])['id'];
        foreach ([0, '0', 0.0] as $zero) {
            $dump = $this->backup->export(false);
            foreach ($dump['utilities']['heizoel']['meters'] as $i => $m) if ($m['id'] === $tank) $dump['utilities']['heizoel']['meters'][$i]['capacity'] = $zero;
            self::assertSame([], $this->backup->import($dump, true)['problems'], 'Tankgröße ' . json_encode($zero) . ' angenommen');
            $this->backup->import($dump);
            $m = array_values(array_filter((array)$this->store->read('heizoel/meters.json', []), fn($x) => $x['id'] === $tank))[0];
            self::assertSame(0.0, (float)$m['capacity']);
            self::assertTrue(is_int($m['capacity']) || is_float($m['capacity']), 'als Zahl gespeichert');
        }
    }

    /** @return array<string, array{0:string}> */
    public static function samples(): array
    {
        return ['Schaufenster' => ['demo-data/energietracker-demo-backup.json'], 'Eigenheim klassisch' => ['demo-data/personas/eigenheim-klassisch.json']];
    }

    /** Die Rundreise mit einer Sicherung aus den Beispieldaten ändert kein Byte im Datenordner. */
    #[DataProvider('samples')]
    public function testTheOwnExportOfASampleHouseholdRoundTripsByteIdentical(string $file): void
    {
        $sample = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/$file"), true, 512, JSON_THROW_ON_ERROR);
        $this->backup->import($sample);
        // Temperaturen und Einstellungen stehen danach so da wie in der Datei (Zahlen bleiben Zahlen, nichts gerundet)
        foreach (['temperatures', 'settings'] as $pot) {
            self::assertSame($sample[$pot], json_decode((string)file_get_contents($this->dataDir . "/$pot.json"), true), "$file: $pot");
        }
        $before = $this->fingerprint();
        self::assertNotEmpty($before);
        $intervals = (string)file_get_contents($this->dataDir . '/intervals.json');
        $this->backup->import($this->backup->export(true));
        $after = $this->fingerprint();
        // Ausnahme, älter als dieser Test und ohne Zahlen: Der leere Index der Viertelstundenreihen kommt mit `samples: []`
        // statt `{}` zurück (json_decode macht aus dem leeren Objekt eine Liste); verglichen wird dort der Inhalt
        self::assertEquals(json_decode($intervals, true), json_decode((string)file_get_contents($this->dataDir . '/intervals.json'), true));
        unset($before['intervals.json'], $after['intervals.json']);
        self::assertSame($before, array_intersect_key($after, $before), "$file: Datenordner nach der Rundreise anders");
        // neu sind nur die leeren Töpfe, die der Export für jede Verbrauchsart mitschreibt (`[]`), wie bisher
        foreach (array_diff_key($after, $before) as $rel => $_) {
            self::assertSame([], json_decode((string)file_get_contents($this->dataDir . "/$rel"), true), "$file: $rel neu und nicht leer");
        }
    }

    /** @return array<string,string> Datei → sha1, ohne Snapshots */
    private function fingerprint(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dataDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr((string)$f, strlen($this->dataDir) + 1);
            if (str_starts_with($rel, 'backups/') || !$f->isFile()) continue;
            $out[$rel] = (string)sha1_file((string)$f);
        }
        ksort($out);
        return $out;
    }
}
