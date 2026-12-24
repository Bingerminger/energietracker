<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Countries;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1027, W0) — Die deutschen Tabellen unter ihren alten Namen, Wert für Wert mit Typ und Reihenfolge
 * (assertSame auf Arrays prüft beides). Vor dem Umzug in den Länderkern geschrieben und am Ausgangsstand grün: Nach
 * dem Umzug zeigen die alten Namen auf die neuen Tabellen und müssen genau dasselbe liefern. JSON schreibt 42 und
 * 42.0 verschieden („42“ gegen „42.0“ mit JSON_PRESERVE_ZERO_FRACTION), deshalb zählt der Typ.
 *
 * Ein neuer Jahreswert (etwa der CO₂-Preis 2027) ändert diesen Test mit Absicht.
 */
#[CoversNothing]
final class CountryTablesPinTest extends TestCase
{
    public function testTheGermanYearTablesKeepValuesTypesAndOrder(): void
    {
        self::assertSame([2015 => 530.0, 2016 => 524.0, 2017 => 490.0, 2018 => 474.0, 2019 => 409.0, 2020 => 365.0,
            2021 => 406.0, 2022 => 433.0, 2023 => 379.0, 2024 => 353.0, 2025 => 344.0], Countries::CO2_STROM_DE_UBA);
        // v3.15.0 (co2) — 2027 veröffentlicht: 65,00 € (Meldung der DEHSt vom 11.12.2026)
        self::assertSame([2021 => 25.0, 2022 => 30.0, 2023 => 30.0, 2024 => 45.0, 2025 => 55.0, 2026 => 60.0, 2027 => 65.0], Countries::CO2_PRICE_DE_BEHG);
        self::assertSame([2026 => 34.0, 2027 => 32.0], Countries::EV_FLAT_RATE_DE);
    }

    public function testTheGermanProfileCarriesTheTables(): void
    {
        $de = Countries::get('DE');
        self::assertSame(Countries::CO2_STROM_DE_UBA, $de['co2_strom_years']);
        self::assertSame(Countries::CO2_PRICE_DE_BEHG, $de['co2_price_years']);
        self::assertSame(Countries::EV_FLAT_RATE_DE, $de['ev_flat_rate_ct_years']);
        self::assertSame(['code', 'languages', 'currency', 'timezone', 'hdd_base_temp', 'co2_strom', 'co2_strom_source', 'co2_strom_years',
            'location', 'efficiency_scale', 'gas_cv_unit', 'co2_price_scheme', 'co2_price_years', 'ev_flat_rate_ct_years', 'bill_terms',
            'comparison_portal'], array_keys($de), 'Reihenfolge der Felder in GET /api/countries');
        foreach (Countries::codes() as $c) {
            if ($c === 'DE') continue;
            $p = Countries::get($c);
            self::assertArrayNotHasKey('co2_price_years', $p, $c);
            self::assertArrayNotHasKey('ev_flat_rate_ct_years', $p, $c);
            self::assertArrayNotHasKey('co2_strom_years', $p, $c);
        }
    }

    public function testTheBillDeadlinesKeepTheirShape(): void
    {
        self::assertSame(['DE' => ['strom' => 42, 'gas' => 42]], Countries::BILL_DEADLINE_DAYS);
        foreach (Countries::codes() as $c) {
            foreach (['gas', 'strom', 'wasser', 'fernwaerme', 'heizoel', 'pellets', 'pv_einspeisung', 'pv_erzeugung', 'waerme'] as $u) {
                $want = $c === 'DE' && in_array($u, ['strom', 'gas'], true) ? 42 : null;
                self::assertSame($want, Countries::billDeadlineDays($c, $u), "$c $u");
            }
        }
    }

    public function testTheSwitchesPerCountry(): void
    {
        foreach (Countries::codes() as $c) {
            self::assertSame($c === 'DE' ? 'geg' : null, Countries::efficiencyScale($c), $c);
            self::assertSame($c === 'DE' ? 'behg' : null, Countries::co2Scheme($c), $c);
        }
    }
}
