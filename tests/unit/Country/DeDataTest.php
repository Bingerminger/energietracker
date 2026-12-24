<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Countries;
use Energietracker\Config\Rights;
use Energietracker\Country\DatedValue;
use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRules;
use Energietracker\Services\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1027) — Die deutschen Daten im Länderkern: Die alten Namen liefern genau sie (Projektion, Typ und
 * Reihenfolge), jede Liste ist in sich stimmig und hat eine Quelle, und ein Alias auf eine Liste mit Gültigkeit hält nur,
 * solange sie eine einzige Zeile hat.
 */
#[CoversClass(DeData::class)]
#[CoversClass(DeRules::class)]
final class DeDataTest extends TestCase
{
    /**
     * Datierte Listen in DeData → die alten Namen, die als Alias auf ihre erste Zeile zeigen. Bekommt eine Liste eine
     * zweite Zeile (eine Gesetzesänderung), kann ein Alias ohne Datum nicht mehr stimmen: dann den Alias entfernen und
     * die Aufrufer über die Methode mit Datum fragen lassen (Vorklärung P2 §2.3).
     */
    private const ALIASES = [
        'BILL_DEADLINE_DAYS' => [Countries::class . '::BILL_DEADLINE_DAYS'],
    ];

    public function testTheOldNamesAreProjectionsOfTheModule(): void
    {
        self::assertSame(DeData::CO2_STROM_G_PER_KWH, Countries::CO2_STROM_DE_UBA);
        self::assertSame(DeData::CO2_PRICE_EUR_T, Countries::CO2_PRICE_DE_BEHG);
        self::assertSame(DeData::EV_FLAT_RATE_CT, Countries::EV_FLAT_RATE_DE);
        $defaults = (new \ReflectionClassConstant(SettingsService::class, 'DEFAULTS'))->getValue();
        self::assertSame(DeData::CO2_STROM_G_PER_KWH, $defaults['co2_strom_years'], 'Voreinstellung = Länderkern');
        // die datierte Liste, als Tabelle je Land und Verbrauchsart (die Form der alten Konstante)
        $projection = [];
        foreach (DeData::BILL_DEADLINE_DAYS as $row) foreach ($row['utilities'] as $u) $projection[$u] = $row['value'];
        self::assertSame(['DE' => $projection], Countries::BILL_DEADLINE_DAYS);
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

    public function testEveryDatedListIsConsistentAndHasAKnownSource(): void
    {
        $known = fn(string $key): bool => isset(DeData::SOURCES[$key]) || Rights::rule('DE', $key) !== null;
        $lists = 0;
        foreach ((new \ReflectionClass(DeData::class))->getConstants() as $name => $v) {
            if (!is_array($v) || !array_is_list($v) || !is_array($v[0] ?? null) || !array_key_exists('valid_from', $v[0])) continue;
            self::assertSame([], DatedValue::problems($v, \Closure::fromCallable($known)), "DeData::$name");
            $lists++;
        }
        self::assertGreaterThanOrEqual(1, $lists, 'mindestens eine datierte Liste geprüft');
        foreach (DeData::META as $table => $meta) {
            self::assertTrue(defined(DeData::class . '::' . $table), "META nennt $table, die Tabelle fehlt");
            self::assertSame(['unit', 'source', 'checked_on', 'update', 'next_review'], array_keys($meta), $table);
            self::assertTrue($known($meta['source']), "$table: Quelle {$meta['source']} unbekannt");
        }
        foreach (['CO2_STROM_G_PER_KWH', 'CO2_PRICE_EUR_T', 'EV_FLAT_RATE_CT', 'BILL_DEADLINE_DAYS'] as $table) {
            self::assertArrayHasKey($table, DeData::META, "$table ohne Kopf in META");
        }
        foreach (DeData::SOURCES as $key => $s) {
            self::assertNull(Rights::rule('DE', $key), "$key steht schon in Config\\Rights::RULES");
            self::assertSame(['norm', 'url', 'checked_on', 'status', 'cite'], array_keys($s), $key);
            // v3.15.0 (C1) — zitiert (ⓘ an Länderwerten) nur mit abgerufenem Wortlaut; sonst keine Norm, die ein Text der App nennt
            if ($s['cite'] !== false) {
                self::assertTrue($s['cite'], $key);
                self::assertSame('W', $s['status'], "$key: zitiert nur mit Wortlaut");
                self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string)$s['checked_on'], "$key: Abruf");
                self::assertStringStartsWith('https://', (string)$s['url'], "$key: Adresse");
            }
        }
    }

    public function testYearTablesKeepFloatsAndAscendingYears(): void
    {
        foreach (['CO2_STROM_G_PER_KWH', 'CO2_PRICE_EUR_T', 'EV_FLAT_RATE_CT'] as $table) {
            $t = constant(DeData::class . '::' . $table);
            $years = array_keys($t);
            $sorted = $years;
            sort($sorted);
            self::assertSame($sorted, $years, "$table: Jahre aufsteigend");
            foreach ($t as $y => $v) self::assertIsFloat($v, "$table $y");
        }
    }

    public function testTheBillDeadlineAsAMethodWithADate(): void
    {
        $de = new DeRules();
        foreach (['2020-01-01', '2026-12-31', '2099-06-30'] as $on) {
            self::assertSame(42, $de->billDeadlineDays('strom', $on));
            self::assertSame(42, $de->billDeadlineDays('gas', $on));
            self::assertNull($de->billDeadlineDays('fernwaerme', $on), 'Fernwärme: keine gesetzliche Frist');
            self::assertNull($de->billDeadlineDays('wasser', $on));
        }
    }
}
