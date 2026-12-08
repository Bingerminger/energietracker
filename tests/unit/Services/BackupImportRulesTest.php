<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;
use Energietracker\Support\FieldRules;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.13.0 (K2d) — Der Backup-Import prüft mit denselben Regeln wie die Schreibwege (Support\FieldRules) und schreibt,
 * was er annimmt, so, wie die Schreibwege speichern. Bisher spielte er ein: eine Ablesung an einem unbekannten oder
 * artfremden Zähler, einen Preis „abc“ oder −5, eine Notiz als Objekt, zwei Ablesungen mit derselben Kennung, einen
 * Zählernamen und einen Termintitel als Liste (danach 500 auf Übersicht und Agenda), einen Tankbestand von 10³⁰⁰
 * (danach 500 auf Übersicht und Jahresbericht) und Wahrheitswerte als Text (`"false"`), die die Leser mit `empty()`
 * als ja nahmen: Ein Vertrag mit `is_shadow: "false"` fiel aus dem Saldo.
 *
 * v3.14.0 — „Was die App exportiert, spielt sie wieder ein“: Einträge an einem Zähler oder einer Gruppe, die es nach dem
 * Einspielen nicht gibt, übernimmt der Import wie gesichert und zählt sie unter `unlinked` (unlinkedRows()); 3.13 wies sie
 * ab, auch die eigene Sicherung eines Bestands mit solchen Einträgen. Ebenso Werte, die der Bestand meldet (outdatedRows(),
 * Bericht `outdated`); abgewiesen bleiben Fehler der Form (poisoned()).
 */
#[CoversClass(BackupService::class)]
#[CoversClass(FieldRules::class)]
final class BackupImportRulesTest extends ServiceTestCase
{
    private BackupService $backup;
    private string $strom;
    private string $wasser;
    private string $tank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backup = new BackupService($this->store, $this->i18n);
        $this->strom = (string)$this->meters->list('strom')[0]['id'];
        $this->wasser = (string)$this->meters->list('wasser')[0]['id'];
        $this->readings->create('strom', ['meter_id' => $this->strom, 'date' => '2023-01-02', 'counter' => 18000]);
        $this->readings->create('strom', ['meter_id' => $this->strom, 'date' => '2023-07-03', 'counter' => 19650]);
        $this->readings->create('wasser', ['meter_id' => $this->wasser, 'date' => '2023-01-02', 'counter' => 310]);
        $this->contracts->create('strom', ['meter_id' => $this->strom, 'provider' => 'Stadtwerk Probe', 'start' => '2023-01-01',
            'working_prices' => [['from' => '2023-01-01', 'ct_per_kwh' => 29]], 'advance_payments' => [['from' => '2023-01-01', 'amount_eur' => 70]]]);
        $this->tank = (string)$this->meters->create('heizoel', ['name' => 'Kellertank', 'capacity' => 4500, 'initial_stock' => 1200,
            'installed_on' => '2023-01-01', 'tank_levels' => [['date' => '2023-03-01', 'level' => 1100]]])['id'];
        $this->store->write('reminders.json', [['id' => 'rem_k2d', 'title' => 'Schornsteinfeger', 'next_due' => '2027-02-01']]);
    }

    /**
     * Was der Import weiter abweist: Fehler der Form (doppelte Kennung, Kennung mit unzulässigen Zeichen, fehlender
     * Pflichtteil). v3.14.0 — die Werte, die bis 3.13 hier standen, meldet auch der Bestand: outdatedRows().
     *
     * @return array<string, array{0: callable(array): array, 1: string}>
     */
    public static function poisoned(): array
    {
        return [
            'zweimal dieselbe Kennung'            => [function (array $d): array { $d['utilities']['strom']['readings'][1]['id'] = $d['utilities']['strom']['readings'][0]['id']; return $d; }, 'duplicate_id'],
            'Geräte-Kennung mit spitzer Klammer'  => [function (array $d): array { $d['utilities']['strom']['readings'][0]['device_id'] = 'd<1>'; return $d; }, 'unsafe_id:device_id'],
            'Lieferung ohne Menge'                => [fn(array $d) => self::delivery($d, ['quantity' => null]), 'missing:quantity'],
        ];
    }

    /**
     * v3.14.0 — Werte, die die Schreibwege abweisen und die auch der Bestand meldet (FieldRules, DataIssues): bis 3.13 unter
     * poisoned() abgewiesen, jetzt wie gesichert eingespielt und unter `outdated` gezählt (Topf → Zeilen).
     *
     * @return array<string, array{0: callable(array): array, 1: string}>
     */
    public static function outdatedRows(): array
    {
        $at = fn(string $u, string $pot, int $i, array $patch) => function (array $d) use ($u, $pot, $i, $patch): array {
            $d['utilities'][$u][$pot][$i] = array_merge($d['utilities'][$u][$pot][$i], $patch);
            return $d;
        };
        return [
            'Preis als Wort'                      => [$at('strom', 'readings', 0, ['price_cents' => 'billig']), 'strom/readings'],
            'Preis negativ'                       => [$at('strom', 'readings', 0, ['price_cents' => -3]), 'strom/readings'],
            'Notiz als Objekt'                    => [$at('strom', 'readings', 1, ['note' => ['x' => 2]]), 'strom/readings'],
            'Zählername als Liste'                => [$at('strom', 'meters', 0, ['name' => ['Haus']]), 'strom/meters'],
            'Tankbestand 10^306'                  => [fn(array $d) => self::tank($d, ['initial_stock' => 5e306]), 'heizoel/meters'],
            'Tankgröße als Wort'                  => [fn(array $d) => self::tank($d, ['capacity' => 'groß']), 'heizoel/meters'],
            'Preis des Anfangsbestands negativ'   => [fn(array $d) => self::tank($d, ['initial_stock_price_ct' => -3]), 'heizoel/meters'],
            'Peilstand im Jahr 0099'              => [fn(array $d) => self::tank($d, ['tank_levels' => [['date' => '0099-03-01', 'level' => 900]]]), 'heizoel/meters'],
            'Anfangsstand des Geräts über 10^12'  => [function (array $d): array { $d['utilities']['strom']['meters'][0]['devices'][0]['initial_counter'] = 4e12; return $d; }, 'strom/meters'],
            'Termintitel als Liste'               => [function (array $d): array { $d['reminders'][0]['title'] = ['Kamin']; return $d; }, 'reminders'],
            'Vertrag: Schatten als Wort'          => [$at('strom', 'contracts', 0, ['is_shadow' => 'kaum']), 'strom/contracts'],
            'Lieferung mit negativem Betrag'      => [fn(array $d) => self::delivery($d, ['total_eur' => -7.5]), 'heizoel/deliveries'],
            'Brennwert-Abschnitt bis 2101'        => [function (array $d): array {
                $d['utilities']['gas']['bills'] = [['id' => 'b_k2d', 'meter_id' => (string)$d['utilities']['gas']['meters'][0]['id'], 'period_from' => '2023-01-01',
                    'period_to' => '2023-12-31', 'factors' => [['from' => '2023-01-01', 'to' => '2101-03-15', 'zustandszahl' => 0.97, 'brennwert' => 11.3]]]];
                return $d; }, 'gas/bills'],
        ];
    }

    #[DataProvider('outdatedRows')]
    public function testWhatTheStockAlsoReportsImportsAsSaved(callable $poison, string $pot): void
    {
        $dump = $poison($this->backup->export(false));
        $dry = $this->backup->import($dump, true);
        self::assertSame([[], [$pot => 1]], [$dry['problems'], $dry['outdated']], 'Hinweis in der Vorschau');
        $this->backup->import($dump);
        $saved = str_contains($pot, '/') ? $dump['utilities'][explode('/', $pot)[0]][explode('/', $pot)[1]] : $dump[$pot];
        // wie gesichert, so wie JSON es schreibt (4e12 kommt als ganze Zahl zurück)
        self::assertSame(json_decode((string)json_encode($saved), true), $this->store->read("$pot.json", []), "$pot wie gesichert");
    }

    private static function wasserAmStrom(array $d): array
    {
        $d['utilities']['wasser']['readings'][0]['meter_id'] = (string)$d['utilities']['strom']['meters'][0]['id'];
        return $d;
    }

    private static function tank(array $d, array $patch): array
    {
        $d['utilities']['heizoel']['meters'][0] = array_merge($d['utilities']['heizoel']['meters'][0], $patch);
        return $d;
    }

    private static function delivery(array $d, array $patch): array
    {
        $d['utilities']['heizoel']['deliveries'] = [array_merge(['id' => 'del_k2d', 'meter_id' => (string)$d['utilities']['heizoel']['meters'][0]['id'],
            'date' => '2023-05-04', 'quantity' => 800], $patch)];
        return $d;
    }

    /**
     * v3.14.0 — Verweise ins Leere (FieldRules::references): bis 3.13 hier unter poisoned() als `reference:<feld>`
     * abgewiesen, jetzt wie gesichert eingespielt und unter `unlinked` gezählt (Verbrauchsart → Topf → Anzahl).
     *
     * @return array<string, array{0: callable(array): array, 1: array<string,array<string,int>>}>
     */
    public static function unlinkedRows(): array
    {
        $at = fn(string $u, string $pot, int $i, array $patch) => function (array $d) use ($u, $pot, $i, $patch): array {
            $d['utilities'][$u][$pot][$i] = array_merge($d['utilities'][$u][$pot][$i], $patch);
            return $d;
        };
        return [
            'Ablesung an unbekanntem Zähler'      => [$at('strom', 'readings', 0, ['meter_id' => 'm_strom_unbekannt']), ['strom' => ['readings' => 1]]],
            'Wasser-Ablesung am Stromzähler'      => [fn(array $d) => self::wasserAmStrom($d), ['wasser' => ['readings' => 1]]],
            'Elternzähler ins Leere'              => [$at('strom', 'meters', 0, ['parent_meter_id' => 'm_strom_abgebaut']), ['strom' => ['meters' => 1]]],
            'Gruppe am Zähler ins Leere'          => [$at('strom', 'meters', 0, ['meter_group_id' => 'g_strom_aufgeloest']), ['strom' => ['meters' => 1]]],
            'Gruppe einer anderen Art am Zähler'  => [function (array $d): array {
                $d['utilities']['gas']['meter_groups'] = [['id' => 'g_gas_k4b', 'name' => 'Gas oben']];
                $d['utilities']['strom']['meters'][0]['meter_group_id'] = 'g_gas_k4b';
                return $d; }, ['strom' => ['meters' => 1]]],
            'Vertrag an einer Gruppe ins Leere'   => [$at('strom', 'contracts', 0, ['meter_group_id' => 'g_strom_frueher']), ['strom' => ['contracts' => 1]]],
            'Lieferung ohne Tank'                 => [fn(array $d) => self::delivery($d, ['meter_id' => 'm_heizoel_frueher']), ['heizoel' => ['deliveries' => 1]]],
        ];
    }

    #[DataProvider('unlinkedRows')]
    public function testEntriesWithoutTheirTargetImportAsSaved(callable $poison, array $expected): void
    {
        $dump = $poison($this->backup->export(false));
        $dry = $this->backup->import($dump, true);
        self::assertSame([], $dry['problems']);
        self::assertEquals($expected, (array)$dry['unlinked'], 'Hinweis in der Vorschau');
        $this->backup->import($dump);
        foreach ($expected as $u => $pots) {
            foreach (array_keys($pots) as $pot) {
                self::assertSame($dump['utilities'][$u][$pot], $this->store->read("$u/$pot.json", []), "$u/$pot wie gesichert");
            }
        }
    }

    #[DataProvider('poisoned')]
    public function testWhatTheWriteRoutesRejectTheImportRejects(callable $poison, string $expected): void
    {
        $dump = $poison($this->backup->export(false));
        $before = [$this->store->read('strom/readings.json', []), $this->store->read('heizoel/meters.json', []), $this->store->read('reminders.json', [])];
        try {
            $this->backup->import($dump);
            self::fail("eingespielt trotz $expected");
        } catch (BackupInvalidException $e) {
            $found = array_column($e->problems, 'problem');
            self::assertContains($expected, $found, json_encode($found));
        }
        self::assertSame($before, [$this->store->read('strom/readings.json', []), $this->store->read('heizoel/meters.json', []), $this->store->read('reminders.json', [])], 'nichts eingespielt');
    }

    /** Was die eine Regel annimmt, schreibt der Import, wie die Schreibwege speichern: „false“ ist false, „12,5“ ist 12.5. */
    public function testAcceptedSpellingsAreWrittenAsTheWriteRoutesStoreThem(): void
    {
        $dump = $this->backup->export(false);
        $c0 = $this->contracts->list('strom')[0];
        $dump['utilities']['strom']['contracts'][0]['is_shadow'] = 'false';
        $dump['utilities']['strom']['contracts'][0]['auto_renews'] = 'ja';
        $dump['utilities']['strom']['readings'][0]['is_billing_only'] = 'nein';
        $dump['utilities']['strom']['readings'][0]['price_cents'] = '31,5';
        $dump['utilities']['strom']['meters'][0]['active'] = 'Ja';
        $dump['reminders'][0]['active'] = 'off';
        // v3.14.0 — ein zweiter Termin mit einem Wert nach älteren Regeln (wie gesichert): Der erste wird trotzdem einheitlich
        $dump['reminders'][] = ['id' => 'rem_alt', 'title' => ['Kamin'], 'next_due' => '2027-03-01'];
        $this->backup->import($dump);

        $c = $this->contracts->list('strom')[0];
        self::assertFalse($c['is_shadow']);
        self::assertTrue($c['auto_renews']);
        $r = $this->store->read('strom/readings.json', [])[0];
        self::assertFalse($r['is_billing_only']);
        self::assertSame(31.5, $r['price_cents']);
        self::assertTrue($this->store->read('strom/meters.json', [])[0]['active']);
        self::assertFalse($this->store->read('reminders.json', [])[0]['active']);
        // der Vertrag rechnet weiter wie vorher (bisher fiel er mit dem Text „false“ als Schatten aus dem Saldo)
        $status = $this->consumption->contractStatus('strom', (array)$this->meters->get('strom', $this->strom), '2023-08-01');
        self::assertContains($c0['id'], array_column($status['contracts'] ?? [], 'contract_id'), json_encode($status));
    }

    /**
     * v3.13.0 — Der Bericht nennt jeden Fund, auch mehrere in derselben Datei und derselben Zeile (bisher endete die
     * Prüfung am ersten: Ein Stand „abc“ verdeckte einen Wahrheitswert „eventuell“ dahinter), jedes Feld einer Zeile einmal.
     * v3.14.0 — Probleme sind nur noch, was der Bestand nicht meldet (Form, Kennung, Rhythmus); die Werte, die er meldet,
     * stehen hier, damit sie keinen Fund verdecken, und zählen als Hinweis.
     */
    public function testTheReportNamesEveryFindingNotOnlyTheFirstOfAFile(): void
    {
        $dump = $this->backup->export(false);
        unset($dump['utilities']['strom']['readings'][0]['counter']);
        $dump['utilities']['strom']['readings'][0]['device_id'] = 'd<1>';
        $dump['utilities']['strom']['readings'][0]['is_billing_only'] = 'eventuell';
        $dump['utilities']['strom']['readings'][1]['id'] = $dump['utilities']['strom']['readings'][0]['id'];
        $dump['utilities']['strom']['readings'][1]['is_estimated'] = 'womöglich';
        $dump['utilities']['strom']['meters'][0]['parent_meter_id'] = 'm_strom_abgebaut';
        $dump['reminders'][0]['recurrence'] = 'irgendwann';
        $dump['reminders'][0]['title'] = ['Kamin'];
        // nach dem Fund am Rhythmus laufen die gemeinsamen Regeln für Termine weiter: die doppelte Kennung im zweiten Termin
        $dump['reminders'][] = ['id' => $dump['reminders'][0]['id'], 'title' => 'Zweiter Termin', 'next_due' => '2027-04-01'];
        $dump['utilities']['heizoel']['meters'][0]['tank_levels'] = [['date' => '0098-03-01', 'level' => -6]];
        // zwei kaputte Listen im selben Block einer Zeile (die Preise im Wasserblock prüft nur der Import): zwei Funde
        $dump['utilities']['strom']['contracts'][0]['trinkwasser'] = ['working_prices' => [['from' => '2023-01-01', 'ct_per_m3' => 'teuer']],
            'base_prices' => [['from' => '2023-01-01', 'eur_per_month' => -4]]];
        try {
            $this->backup->import($dump, true);
            self::fail('eingespielt');
        } catch (BackupInvalidException $e) {
            $found = array_map(fn($p) => $p['pot'] . '#' . $p['index'] . ' ' . $p['problem'], $e->problems);
            sort($found);
            self::assertSame([
                'reminders#0 recurrence', 'reminders#1 duplicate_id',
                'strom/contracts#0 amount:trinkwasser.base_prices', 'strom/contracts#0 amount:trinkwasser.working_prices',
                'strom/readings#0 missing:counter', 'strom/readings#0 unsafe_id:device_id',
                'strom/readings#1 duplicate_id',
            ], $found);
        }
    }

    /**
     * v3.13.0 — Eine Rechnung ohne Zähler zählt für die CO₂-Kosten der Art (Bestand); der Import nimmt sie ebenso an.
     * v3.14.0 — eine Rechnung an einem Zähler, den es nicht gibt, auch (bis 3.13 abgewiesen): wie gesichert, als Hinweis.
     */
    public function testABillWithoutAMeterImportsLikeTheStockReadsIt(): void
    {
        $dump = $this->backup->export(false);
        $dump['utilities']['gas']['bills'] = [['id' => 'b_k4b', 'meter_id' => null, 'period_from' => '2023-01-01', 'period_to' => '2023-12-31']];
        $dry = $this->backup->import($dump, true);
        self::assertSame([], $dry['problems']);
        self::assertEquals(new \stdClass(), $dry['unlinked'], 'ohne Zähler ist kein Verweis ins Leere');
        $dump['utilities']['gas']['bills'][0]['meter_id'] = 'm_gas_abgebaut';
        $dry = $this->backup->import($dump, true);
        self::assertSame([], $dry['problems']);
        self::assertSame(['gas' => ['bills' => 1]], $dry['unlinked']);
    }

    public function testTheOwnExportOfEveryUtilityStillImports(): void
    {
        $dump = $this->backup->export(false);
        self::assertSame([], $this->backup->import($dump, true)['problems']);
        $this->backup->import($dump);
        self::assertSame($dump['utilities'], $this->backup->export(false)['utilities'], 'Rundreise ohne Änderung');
    }
}
