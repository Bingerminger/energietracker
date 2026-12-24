<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Rights;
use Energietracker\Country\De\DeData;
use Energietracker\Services\Co2CostService;
use Energietracker\Support\Dates;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (N1027, Welle 4) — Jahreswerte, die jedes Jahr nachgetragen werden (Entscheidung P2-F4 a): CO₂-Preis,
 * Ladestrom-Pauschale, Strommix. Jede dieser Tabellen trägt in DeData::META einen Termin `next_review`, ab dem sie als
 * fällig gilt und vor einem Release geprüft wird. Ein noch nicht veröffentlichter CO₂-Preis steht als Platzhalter in
 * DeData::CO2_PRICE_PENDING, nicht in der Tabelle: Bis er da ist, rechnet die App mit dem letzten Wert als „Annahme“.
 * Kein Test hängt am heutigen Datum.
 */
#[CoversClass(DeData::class)]
#[CoversClass(Co2CostService::class)]
final class DeAnnualValuesTest extends ServiceTestCase
{
    /** Jahrestabellen, die jedes Jahr eine neue Zeile bekommen. */
    private const YEARLY = ['CO2_PRICE_EUR_T', 'EV_FLAT_RATE_CT', 'CO2_STROM_G_PER_KWH', 'CO2_PRICE_HEAT_ETS1_EUR_T'];   // v3.15.0 (co2)

    /**
     * B-01 (Rückfallregel des Auftrags P2c): Der CO₂-Preis 2027 war beim Bau (10.12.2026) noch nicht veröffentlicht und bis
     * zum Eintrag eine Annahme mit dem Preis von 2026. v3.15.0 (co2) — eingetragen: 65,00 € (§ 4 Abs. 1 Nr. 3
     * CO2KostAufG, Meldung der DEHSt vom 11.12.2026), ohne Annahme; 2028 ist bis zur Veröffentlichung die Annahme mit 65 €.
     */
    public function testTheCo2PriceOf2027IsPublished(): void
    {
        self::assertArrayNotHasKey(2027, DeData::CO2_PRICE_PENDING, 'Platzhalter 2027 gestrichen');
        self::assertSame(65.0, DeData::CO2_PRICE_EUR_T[2027]);
        self::assertSame('de.dehst.co2kostaufg.2027', DeData::CO2_PRICE_PUBLISHED[2027]);
        self::assertSame(['eur_t' => 65.0, 'assumed' => false], Co2CostService::priceForYear($this->settings, 2027));
        self::assertSame(['eur_t' => 60.0, 'assumed' => false], Co2CostService::priceForYear($this->settings, 2026));
        self::assertSame(['eur_t' => 65.0, 'assumed' => true], Co2CostService::priceForYear($this->settings, 2028));
        // eine eigene Angabe geht vor und ist keine Annahme (wie bisher)
        $this->settings->set(['co2_price_eur_t_years' => ['2027' => 70]]);
        self::assertSame(['eur_t' => 70.0, 'assumed' => false], Co2CostService::priceForYear($this->settings, 2027));
        self::assertSame(['eur_t' => 70.0, 'assumed' => true], Co2CostService::priceForYear($this->settings, 2028));
    }

    /** v3.15.0 (co2) — Jedes veröffentlichte Jahr hat seinen Preis und eine zitierbare Quelle; nur Jahre ab 2027. */
    public function testEveryPublishedYearHasItsPriceAndACitableSource(): void
    {
        self::assertNotSame([], DeData::CO2_PRICE_PUBLISHED);
        foreach (DeData::CO2_PRICE_PUBLISHED as $year => $key) {
            self::assertGreaterThanOrEqual(2027, $year, 'bis 2026 stehen die Preise im Gesetz');
            self::assertArrayHasKey($year, DeData::CO2_PRICE_EUR_T, "$year: veröffentlicht, aber ohne Preis");
            self::assertSame([true, 'W'], [DeData::SOURCES[$key]['cite'] ?? null, DeData::SOURCES[$key]['status'] ?? null], $key);
        }
        // die nächste Prüfung gilt dem Jahr nach dem letzten Preis, nicht einem schon eingetragenen
        $last = max(array_keys(DeData::CO2_PRICE_EUR_T));
        self::assertGreaterThanOrEqual("$last-01-01", (string)DeData::META['CO2_PRICE_EUR_T']['next_review']);
        // … und ist spätestens am letzten möglichen Tag der Veröffentlichung fällig (zehn Werktage vor Jahresbeginn)
        self::assertLessThanOrEqual("$last-12-18", (string)DeData::META['CO2_PRICE_EUR_T']['next_review']);
    }

    public function testAPendingYearHasNoPriceYetAndIsDueBeforeItsDeadline(): void
    {
        $known = fn(string $key): bool => isset(DeData::SOURCES[$key]) || Rights::rule('DE', $key) !== null;
        $last = max(array_keys(DeData::CO2_PRICE_EUR_T));
        self::assertIsArray(DeData::CO2_PRICE_PENDING, 'die Liste bleibt, auch leer (v3.15.0 co2: 2027 veröffentlicht)');
        foreach (DeData::CO2_PRICE_PENDING as $year => $p) {
            self::assertArrayNotHasKey($year, DeData::CO2_PRICE_EUR_T, "$year steht als Platzhalter und mit Preis: Platzhalter streichen");
            self::assertGreaterThan($last, $year, "$year: nur Jahre nach dem letzten Preis");
            self::assertSame(['expected_by', 'source'], array_keys($p));
            self::assertTrue(Dates::isIsoDate($p['expected_by']), "$year: expected_by");
            self::assertTrue($known($p['source']), "$year: Quelle {$p['source']} unbekannt");
            self::assertLessThanOrEqual($p['expected_by'], DeData::META['CO2_PRICE_EUR_T']['next_review'],
                "$year: Der Preis gilt spätestens am Tag der Veröffentlichung als fällig");
        }
    }

    public function testTheYearlyTablesHaveAReviewDate(): void
    {
        foreach (DeData::META as $table => $meta) {
            self::assertTrue($meta['next_review'] === null || Dates::isIsoDate($meta['next_review']), "$table: next_review");
        }
        foreach (self::YEARLY as $table) {
            self::assertNotNull(DeData::META[$table]['next_review'], "$table: Termin, ab dem der Wert als fällig gilt");
            self::assertNotNull(DeData::META[$table]['update'], "$table: wie fortgeschrieben wird");
        }
    }
}
