<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\App;
use Energietracker\Config\Rights;
use Energietracker\Country\BaseRules;
use Energietracker\Country\DatedValue;
use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRights;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use Energietracker\Services\ContractService;
use Energietracker\Services\LetterService;
use Energietracker\Services\RightsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1027, Welle 2) — Fristen und Rechte im Länderkern. Die alten Namen (Config\Rights, ContractService) sind
 * Fassaden: Ihre Konstanten sind Projektionen der Daten in DeRights und DeData, ihre Methoden fragen das Modul. Die
 * Rechnung ist die des Ausgangsstands: Die Prüfsummen unten hat der Stand vor dem Umzug (eb01fbb5) mit den alten Namen
 * über ein Raster gerechnet (Skript fristen-hash.php der Umsetzung P2b); der Test rechnet dasselbe Raster mit DeRules.
 */
#[CoversClass(DeRules::class)]
#[CoversClass(DeRights::class)]
#[CoversClass(BaseRules::class)]
final class DeRightsTest extends TestCase
{
    /** sha1 der Ergebnisse am Ausgangsstand (Config\Rights und ContractService vor dem Umzug) */
    private const PINNED = [
        'announcement'       => 'd22cf130ab96424b2ab18008fac345cd2d226e14',
        'feeNotice'          => 'b37fb1c86980cb919f5c2a68c29e4f30fc0304a2',
        'workingDays'        => '33517e18ca2a732b0b232cd5cb455255ca42a52e',
        'metering'           => '9eb6dbb99b827b8022e009cbf6a099e43338e964',
        'heatRenewal'        => '22694d9674cc06ccd71274c13aa6d32c120e2326',
        'specialTermination' => 'ba6362e9af99ac9a0938c50a1998ffa0ea24555d',
    ];

    /**
     * Datierte Listen der Welle 2 → die alten Namen, die als Alias auf ihre erste Zeile zeigen (Regel wie
     * DeDataTest::ALIASES): Bekommt eine Liste eine zweite Zeile, muss der Alias vorher weg.
     */
    private const ALIASES = [
        'ANNOUNCE_SPECIAL_MONTHS' => [Rights::class . '::DEADLINES'],
        'ANNOUNCE_BASIC_DAYS'     => [Rights::class . '::DEADLINES'],
        'NOTICE_POSTAL_DAYS'      => [Rights::class . '::DEADLINES'],
        'NOTICE_MONTHS'           => [Rights::class . '::DEADLINES'],
        'METERING_ONE_OFF_EUR'    => [Rights::class . '::METERING_ONE_OFF_EUR'],
        'BASIC_NOTICE_DAYS'       => [ContractService::class . '::BASIC_NOTICE_DAYS'],
        'HEAT_RENEWAL'            => [ContractService::class . '::HEAT_RENEWAL_MONTHS', ContractService::class . '::HEAT_NOTICE_MONTHS'],
    ];

    private static function days(string $from, string $to): \Generator
    {
        for ($d = new \DateTimeImmutable($from, new \DateTimeZone('UTC')); $d <= new \DateTimeImmutable($to, new \DateTimeZone('UTC')); $d = $d->modify('+1 day')) {
            yield $d->format('Y-m-d');
        }
    }

    public function testTheOldNamesAreProjectionsOfTheModule(): void
    {
        self::assertSame(['DE' => DeRights::RULES], Rights::RULES);
        self::assertCount(77, Rights::RULES['DE'], 'alle 75 Regeln bis v3.14, § 130 BGB (v3.15.0, N4, E48) und § 193 BGB (N4-F5, E63)');
        self::assertSame(DeRights::CHECKED_ON, Rights::CHECKED_ON);
        self::assertSame(['DE' => ['strom', 'gas']], Rights::ENERGY_UTILITIES);
        self::assertSame(['DE' => DeRights::NATIONWIDE_HOLIDAYS], Rights::NATIONWIDE_HOLIDAYS);
        self::assertSame(['DE' => DeRights::METERING_CAPS], Rights::METERING_CAPS);
        // Form, Reihenfolge und Typen der Fristen wie bis v3.14 (int, nicht float)
        self::assertSame(['DE' => ['announce_special_months' => 1, 'announce_basic_days' => 42, 'notice_postal_days' => 4, 'notice_months' => 1]],
            Rights::DEADLINES);
        self::assertSame(['DE' => 100.0], Rights::METERING_ONE_OFF_EUR);
        self::assertSame(14, ContractService::BASIC_NOTICE_DAYS);
        self::assertSame(60, ContractService::HEAT_RENEWAL_MONTHS);
        self::assertSame(9, ContractService::HEAT_NOTICE_MONTHS);
        // die Projektion aus den Listen, nicht nur die Zahl
        $first = fn(string $list) => constant(DeData::class . '::' . $list)[0]['value'];
        self::assertSame($first('ANNOUNCE_SPECIAL_MONTHS'), Rights::DEADLINES['DE']['announce_special_months']);
        self::assertSame($first('ANNOUNCE_BASIC_DAYS'), Rights::DEADLINES['DE']['announce_basic_days']);
        self::assertSame($first('NOTICE_POSTAL_DAYS'), Rights::DEADLINES['DE']['notice_postal_days']);
        self::assertSame($first('NOTICE_MONTHS'), Rights::DEADLINES['DE']['notice_months']);
        self::assertSame($first('METERING_ONE_OFF_EUR'), Rights::METERING_ONE_OFF_EUR['DE']);
        self::assertSame($first('BASIC_NOTICE_DAYS'), ContractService::BASIC_NOTICE_DAYS);
        self::assertSame($first('HEAT_RENEWAL'), ['months' => ContractService::HEAT_RENEWAL_MONTHS, 'notice_months' => ContractService::HEAT_NOTICE_MONTHS]);
    }

    public function testAnAliasHoldsOnlyWhileItsListHasOneRow(): void
    {
        foreach (self::ALIASES as $list => $aliases) {
            $rows = constant(DeData::class . '::' . $list);
            foreach ($aliases as $alias) {
                self::assertTrue(count($rows) === 1 || !defined($alias),
                    "DeData::$list hat " . count($rows) . " Zeilen, aber den Alias $alias ohne Datum: erst den Alias entfernen und "
                    . 'die Aufrufer über die Methode mit Datum fragen lassen');
            }
        }
    }

    public function testEveryListOfWaveTwoHasAHeadAndKnownSources(): void
    {
        $known = fn(string $key): bool => isset(DeData::SOURCES[$key]) || isset(DeRights::RULES[$key]);
        foreach ([...array_keys(self::ALIASES), 'TERM_WARNING', 'TENANCY_STATEMENT_MONTHS', 'TENANCY_OBJECTION_MONTHS'] as $list) {
            self::assertArrayHasKey($list, DeData::META, "$list ohne Kopf in META");
            self::assertSame(constant(DeData::class . '::' . $list)[0]['source'], DeData::META[$list]['source'], "$list: Quelle im Kopf");
            self::assertSame([], DatedValue::problems(constant(DeData::class . '::' . $list), \Closure::fromCallable($known)), $list);
        }
        // `also`: weitere Quellen derselben Regel (etwa GasGVV neben StromGVV), jede bekannt
        foreach ((new \ReflectionClass(DeData::class))->getConstants() as $name => $v) {
            if (!is_array($v) || !array_is_list($v) || !is_array($v[0] ?? null) || !array_key_exists('valid_from', $v[0])) continue;
            foreach ($v as $i => $row) {
                foreach ((array)($row['also'] ?? []) as $s) self::assertTrue(is_string($s) && $known($s), "DeData::$name Zeile $i: also $s unbekannt");
            }
        }
        self::assertSame(['de.gasgvv.20'], DeData::BASIC_NOTICE_DAYS[0]['also']);
        self::assertSame(DeRights::RULES['de.stromgvv.20']['checked_on'], DeData::META['BASIC_NOTICE_DAYS']['checked_on'], 'Stand aus der Regel');
    }

    /**
     * v3.15.0 (eeg2, L-EEG2-1 F7 A) — Art. 4 Nr. 3 BGBl. 2026 I Nr. 426: In § 30 Abs. 1 Nr. 4 MsbG wird „7 Kilowatt“ durch
     * „2 Kilowatt“ ersetzt, ab 01.01.2027. Die Tabelle ab 2027 ist die von 2026 bis auf genau diese Grenze; vor 2027 bleibt alles.
     */
    public function testFrom2027TheMeteringGroupStartsAbove2Kw(): void
    {
        self::assertSame(['2026-01-01', '2027-01-01'], array_column(DeRights::METERING_CAPS, 'from'));
        $t26 = DeRights::METERING_CAPS[0]['cases'];
        $t27 = DeRights::METERING_CAPS[1]['cases'];
        $t26[3]['kw_above'] = 2;
        self::assertSame($t26, $t27, 'nur die Leistung der Gruppe imsys_10000 ändert sich');
        $de = new DeRules();
        foreach ([2.5, 5.0, 7.0] as $kw) {
            self::assertSame('imsys_optional', $de->meteringCap('2026-12-31', 'imsys', 3000.0, $kw)['case'], "2026, $kw kW: optionaler Einbau");
            self::assertSame(['case' => 'imsys_10000', 'cap_eur' => 50.0, 'rule' => 'de.msbg.30.1.4', 'from' => '2027-01-01'],
                $de->meteringCap('2027-01-01', 'imsys', 3000.0, $kw), "2027, $kw kW: mehr als 2 bis 15 kW");
        }
        self::assertSame('imsys_optional', $de->meteringCap('2027-06-30', 'imsys', 3000.0, 2.0)['case'], 'genau 2 kW: nicht „mehr als 2“');
        self::assertSame('imsys_20000', $de->meteringCap('2027-06-30', 'imsys', 3000.0, 16.0)['case']);
    }

    public function testTheGermanDeadlinesAreTheOnesOfTheStartingPoint(): void
    {
        $de = new DeRules();
        $h = array_fill_keys(array_keys(self::PINNED), '');
        foreach (self::days('2026-01-01', '2028-12-31') as $from) {
            foreach ([0, 1, 13, 27, 28, 29, 30, 31, 32, 41, 42, 43, 44, 60] as $k) {
                $ann = (new \DateTimeImmutable($from))->modify("-$k days")->format('Y-m-d');
                $h['announcement'] .= json_encode($de->announcement($ann, $from)) . ',';
            }
            $h['specialTermination'] .= $de->specialTerminationDeadline($from) . ',';
        }
        foreach (self::days('2025-12-01', '2028-12-31') as $d) {
            $h['feeNotice'] .= json_encode($de->feeNoticeDeadline($d)) . ',';
            foreach ([2, 4, 6, 15] as $k) {
                $r = (new \DateTimeImmutable($d))->modify("+$k days")->format('Y-m-d');
                $h['feeNotice'] .= json_encode($de->feeNoticeDeadline($d, null, $r)) . json_encode($de->feeNoticeDeadline($d, $r)) . ',';
            }
        }
        foreach (self::days('2024-01-01', '2032-12-31') as $d) $h['workingDays'] .= ($de->isNonWorkingDay($d) ? '1' : '0') . $de->nextWorkingDay($d) . ',';
        // v3.15.0 (eeg2) — die Tabelle ab 2027 (MsbG § 30 Abs. 1 Nr. 4: 2 statt 7 kW) prüft testFrom2027TheMeteringGroupStartsAbove2Kw;
        // die Prüfsumme gilt der Rechnung des Ausgangsstands mit seiner einen Tabelle
        $de2026 = new class extends BaseRules { public function meteringTables(): array { return [DeRights::METERING_CAPS[0]]; } };
        foreach (['2025-12-31', '2026-01-01', '2026-06-30', '2030-01-01'] as $d) foreach (['mme', 'imsys', 'conventional'] as $dev)
            foreach ([null, 3000.0, 6000.0, 6000.000000000001, 8000.0, 10000.0, 15000.0, 20000.0, 30000.0, 50000.0, 80000.0, 100000.0, 150000.0] as $kwh)
                foreach ([null, 5.0, 7.0, 7.5, 15.0, 20.0, 25.0, 50.0, 100.0, 150.0] as $kw) foreach ([false, true] as $p)
                    $h['metering'] .= json_encode($de2026->meteringCap($d, $dev, $kwh, $kw, $p)) . ',';
        foreach (self::days('2026-01-01', '2029-12-31') as $end) foreach (['2026-11-13', '2031-06-01'] as $t)
            $h['heatRenewal'] .= json_encode($de->heatRenewalTerm($end, $t)) . ',';
        foreach (self::PINNED as $k => $sha) self::assertSame($sha, sha1($h[$k]), $k);
    }

    public function testTheValuesComeFromTheDatedListsOnTheirDay(): void
    {
        $de = new DeRules();
        foreach (['2006-11-08', '2026-12-31', '2099-06-30'] as $on) {
            self::assertSame(14, $de->basicSupplyNoticeDays('strom', $on));
            self::assertSame(14, $de->basicSupplyNoticeDays('gas', $on));
            self::assertNull($de->basicSupplyNoticeDays('fernwaerme', $on), 'Grundversorgung nur bei Energie');
            self::assertNull($de->basicSupplyNoticeDays('wasser', $on));
            self::assertSame(['months' => 60, 'notice_months' => 9], $de->heatRenewal($on));
            self::assertSame(100.0, $de->meteringOneOffEur($on));
        }
        self::assertSame('2026-05-12', $de->billDeadline('strom', '2026-03-31'));
        self::assertNull($de->billDeadline('strom', '2026-03-31', 'interim'));
        self::assertNull($de->billDeadline('wasser', '2026-03-31'));
        self::assertSame(['strom', 'gas'], $de->energyUtilities());
        self::assertSame(['key' => 'de.enwg.40c.2'] + DeRights::RULES['de.enwg.40c.2'] + ['cite' => true], $de->rule('de.enwg.40c.2'));
        self::assertSame(Rights::rule('DE', 'de.bgh.iii_zr_172_04'), $de->rule('de.bgh.iii_zr_172_04'));
        self::assertFalse($de->rule('de.bgh.iii_zr_172_04')['cite'], 'cite: false bleibt');
        self::assertNull($de->rule('de.unbekannt'));
    }

    /** Ein Land ohne eigenes Modul: keine Regeln, keine Fristen, nur das Wochenende (wie bis v3.14 außerhalb DE). */
    public function testWithoutAModuleThereAreNoRightsAndOnlyWeekends(): void
    {
        foreach (['AT', 'CH', 'FR', 'XX', 'de', ''] as $code) {
            $b = Registry::for($code);
            self::assertInstanceOf(BaseRules::class, $b);
            self::assertNotInstanceOf(DeRules::class, $b, $code);
            self::assertSame([], $b->rights()->rules(), $code);
            self::assertNull($b->rights()->rule('de.enwg.40c.2'));
            self::assertSame([], $b->rights()->energyUtilities());
            self::assertSame([], $b->rights()->meteringTables());
            self::assertNull($b->rights()->meteringCap('2026-06-30', 'mme', 3000.0));
            self::assertNull($b->rights()->meteringOneOffEur('2026-06-30'));
            self::assertSame([], $b->rights()->checks());
            self::assertNull($b->rights()->letterTemplates());
            self::assertNull($b->deadlines()->billDeadline('strom', '2026-03-31'));
            self::assertNull($b->deadlines()->specialTerminationDeadline('2026-12-01'));
            self::assertNull($b->deadlines()->announcement('2026-11-06', '2026-12-01'));
            self::assertNull($b->deadlines()->feeNoticeDeadline('2026-01-27'));
            self::assertNull($b->deadlines()->basicSupplyNoticeDays('strom', '2026-12-01'));
            self::assertNull($b->deadlines()->heatRenewal('2026-12-31'));
            self::assertNull($b->deadlines()->heatRenewalTerm('2026-12-31', '2026-11-13'));
            self::assertFalse($b->deadlines()->isNonWorkingDay('2026-12-25'), "$code: Weihnachten ist ohne Liste ein Werktag");
            self::assertTrue($b->deadlines()->isNonWorkingDay('2026-12-26'), "$code: Samstag");
            self::assertSame('2026-12-28', $b->deadlines()->nextWorkingDay('2026-12-26'));
            self::assertFalse(Rights::supports($code));
            self::assertFalse(Rights::isEnergy($code, 'strom'));
            self::assertNull(Rights::rule($code, 'de.enwg.40c.2'), "$code: keine Regel");
            self::assertSame([], Rights::applicable($code, ['de.enwg.40c.2'], 'strom'));
        }
        $de = Registry::for('DE');
        self::assertTrue($de->deadlines()->isNonWorkingDay('2026-12-25'));
        self::assertSame('2026-12-28', $de->deadlines()->nextWorkingDay('2026-12-25'));
        self::assertTrue(Rights::supports('DE'));
    }

    /**
     * Entscheidung P2-F1 b — die zwei Lecks sind geschlossen: Laufzeitwarnung (§ 309 Nr. 9 BGB, § 32 AVBFernwärmeV) und
     * Fristen der Nebenkostenabrechnung (§ 556 Abs. 3 BGB) gelten nur in Deutschland; dort rechnen sie wie bis v3.14
     * (Grenze am Vertragsbeginn, Ende bzw. Zugang + 12 Monate wie + 1 Jahr, auch am 29.02.).
     */
    public function testTheTwoLeaksHoldOnlyInGermany(): void
    {
        $de = new DeRules();
        $cases = [
            ['strom', '2025-01-01', '2026-12-31', null], ['strom', '2025-01-01', '2027-01-01', 'term_over_24_months'],
            ['gas', '2024-02-29', '2026-02-28', null], ['gas', '2024-02-29', '2026-03-01', 'term_over_24_months'],
            ['fernwaerme', '2026-01-01', '2035-12-31', null], ['fernwaerme', '2026-01-01', '2036-01-01', 'term_over_10_years'],
            ['fernwaerme', '2026-01-01', '2028-01-01', null], ['wasser', '2026-01-01', '2040-01-01', null],
            ['heizoel', '2026-01-01', '2040-01-01', null], ['strom', '', '2040-01-01', null], ['strom', '2026-01-01', '', null],
        ];
        foreach ($cases as [$u, $start, $min, $want]) {
            self::assertSame($want, $de->termWarning(['start' => $start, 'min_term_end' => $min], $u), "$u $start $min");
        }
        foreach (['AT', 'CH', 'FR', 'XX'] as $code) {
            $b = Registry::for($code)->deadlines();
            self::assertNull($b->termWarning(['start' => '2025-01-01', 'min_term_end' => '2030-01-01'], 'strom'), $code);
            self::assertNull($b->tenancyStatementDue('2025-12-31'), $code);
            self::assertNull($b->tenancyObjectionDue('2026-04-20'), $code);
            self::assertSame([], ContractService::warnings(['start' => '2025-01-01', 'min_term_end' => '2030-01-01'], 'strom', $code), $code);
        }
        // v3.15.0 (N4, E34) — nach dem 29.02. endet die Frist am 28.02. (§ 188 Abs. 3 BGB), bis dahin der 01.03.
        foreach (['2025-12-31' => '2026-12-31', '2025-06-15' => '2026-06-15', '2024-02-29' => '2025-02-28', '2025-01-31' => '2026-01-31'] as $d => $want) {
            self::assertSame($want, $de->tenancyStatementDue($d), "Ende $d");
            self::assertSame($want, $de->tenancyObjectionDue($d), "Zugang $d");
            if ($d !== '2024-02-29') self::assertSame(date('Y-m-d', (int)strtotime("$d +1 year")), $de->tenancyStatementDue($d), 'wie bis v3.14');
        }
    }

    /** Fassaden ohne Land: die Regel ist deutsch, jeder Aufrufer fragt sie nur hinter dem Ländertor. */
    public function testFacadesWithoutACountryGiveTheGermanRule(): void
    {
        $de = new DeRules();
        self::assertSame($de->specialTerminationDeadline('2028-03-01'), Rights::specialTerminationDeadline('2028-03-01'));
        self::assertSame('2028-02-29', Rights::specialTerminationDeadline('2028-03-01'));
        self::assertSame($de->heatRenewalTerm('2027-02-28', '2026-11-13'), ContractService::heatRenewalTerm('2027-02-28', '2026-11-13'));
        $long = ['start' => '2025-01-01', 'min_term_end' => '2027-03-31'];
        self::assertSame(['warnings' => ['term_over_24_months']], ContractService::warnings($long, 'strom'), 'Vorgabe DE');
        self::assertSame(ContractService::warnings($long, 'strom'), ContractService::warnings($long, 'strom', 'DE'));
        self::assertSame([], ContractService::warnings($long, 'wasser', 'DE'));
    }

    /**
     * Die Prüfungen meldet das Modul an: dieselben Namen in derselben Reihenfolge wie bis v3.14, unabhängig vom Land.
     * Eigener Prozess: Der Container setzt Fehlerbehandlung und Merker (wie PriceMissingDaysCacheTest).
     */
    #[RunInSeparateProcess]
    public function testTheModuleRegistersTheChecksInTheirOrder(): void
    {
        putenv('ET_LOG_DEST=null');
        putenv('ET_WEATHER=off');
        $order = ['bill_late', 'bonus_missing', 'estimate_despite_reading', 'metering_cap', 'fee_notice_deadline', 'advance_high', 'special_termination'];
        self::assertSame($order, DeRights::CHECKS);
        self::assertSame($order, (new DeRules())->checks());
        self::assertEqualsCanonicalizing(array_keys(RightsService::CHECKS), DeRights::CHECKS, 'jede Prüfung genau einmal');
        $dir = sys_get_temp_dir() . '/et-p2b-checks-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $level = ob_get_level();
        try {
            // wie PriceMissingDaysCacheTest::container(): Puffer, Fehler- und Ausnahmebehandlung des Containers abräumen
            try {
                $app = new App($dir);
            } finally {
                while (ob_get_level() > $level) ob_end_clean();
            }
            restore_error_handler();
            restore_exception_handler();
            self::assertSame($order, $app->rights->registered());
            (new \ReflectionProperty(App::class, 'writeLock'))->getValue($app)->release();
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    /** Die Briefbausteine bleiben liegen (Tests lesen den Pfad); das Modul zeigt auf genau die Datei, die LetterService liest. */
    public function testTheModulePointsAtTheLetterTemplates(): void
    {
        $path = (string)(new DeRules())->letterTemplates();
        self::assertFileExists($path);
        $param = null;
        foreach ((new \ReflectionMethod(LetterService::class, '__construct'))->getParameters() as $p) if ($p->getName() === 'templates') $param = $p;
        self::assertNotNull($param);
        self::assertSame(realpath((string)$param->getDefaultValue()), realpath($path));
    }
}
