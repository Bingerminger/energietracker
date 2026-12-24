<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Countries;
use Energietracker\Config\Rights;
use Energietracker\Country\BaseRules;
use Energietracker\Country\CountryRules;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N1027) — Registry wählt das Modul des Lands: DE → DeRules, jedes andere Land und jeder unbekannte Code →
 * BaseRules. Die Merkmale stimmen mit den Schaltern überein, die es schon gab (Profile, Rechte-Regeln).
 */
#[CoversClass(Registry::class)]
#[CoversClass(BaseRules::class)]
#[CoversClass(DeRules::class)]
final class RegistryTest extends TestCase
{
    public function testGermanyGetsItsModuleEveryOtherCodeTheBase(): void
    {
        self::assertInstanceOf(DeRules::class, Registry::for('DE'));
        self::assertSame('DE', Registry::for('DE')->code());
        foreach ([...array_diff(Countries::codes(), ['DE']), 'XX', 'de', ' DE', 'DEU', ''] as $c) {
            self::assertSame(BaseRules::class, Registry::for($c)::class, "„{$c}“");
            self::assertNull(Registry::for($c)->code(), "„{$c}“");
        }
        self::assertSame(BaseRules::class, Registry::base()::class);
        self::assertEquals(Registry::for('DE'), Registry::for('DE'), 'ohne Zustand: jedes Mal dasselbe');
    }

    public function testCurrentReadsTheSettingEachTime(): void
    {
        $dir = sys_get_temp_dir() . '/et-registry-' . bin2hex(random_bytes(4));
        mkdir($dir, 0755, true);
        try {
            $settings = new SettingsService(new JsonStore(realpath($dir) ?: $dir));
            self::assertSame('DE', Registry::current($settings)->code(), 'Vorgabe DE');
            $settings->set(['country' => 'AT']);
            self::assertNull(Registry::current($settings)->code(), 'kein Merker über das Land');
            $settings->set(['country' => 'DE']);
            self::assertSame('DE', Registry::current($settings)->code());
            self::assertSame('DE', Registry::current(null)->code(), 'ohne Einstellungen die Vorgabe');
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    public function testFeaturesMatchTheSwitchesThatAlreadyExist(): void
    {
        foreach ([...Countries::codes(), 'XX'] as $c) {
            $r = Registry::for($c);
            self::assertSame(Rights::supports($c), $r->has('rights'), "$c rights = Rights::supports");
            if (Countries::exists($c)) {
                // ein unbekannter Code bekommt das DE-Profil (Inventar Nr. 1), aber kein Modul: dort weichen sie ab
                self::assertSame(Countries::co2Scheme($c) !== null, $r->has('co2_price'), "$c co2_price = Profil");
                self::assertSame(Countries::efficiencyScale($c) !== null, $r->has('efficiency_class'), "$c efficiency_class = Profil");
                self::assertSame(($p = Countries::get($c)['ev_flat_rate_ct_years'] ?? []) !== [], $r->has('ev_flat_rate'), "$c ev_flat_rate = Profil");
                self::assertSame($p, $r->charges()->evFlatRateYears(), "$c Pauschale = Profil");
                self::assertSame(Countries::get($c)['co2_price_years'] ?? [], $r->charges()->co2PriceYears(), "$c CO₂-Preis = Profil");
                self::assertSame(Countries::get($c)['co2_strom_years'] ?? [], $r->charges()->co2StromYears(), "$c Strommix = Profil");
            }
            foreach (['strom', 'gas', 'fernwaerme', 'wasser'] as $u) {
                self::assertSame(Countries::billDeadlineDays($c, $u), $r->deadlines()->billDeadlineDays($u, '2026-12-31'), "$c $u Rechnungsfrist");
            }
        }
    }

    public function testEveryFeatureIsKnownAndAnUnknownNameThrows(): void
    {
        self::assertSame([], array_diff(DeRules::FEATURES, CountryRules::KNOWN_FEATURES));
        self::assertSame(CountryRules::KNOWN_FEATURES, DeRules::FEATURES, 'Deutschland regelt heute jedes Merkmal');
        foreach (CountryRules::KNOWN_FEATURES as $f) self::assertFalse(Registry::for('AT')->has($f), $f);
        $this->expectException(\LogicException::class);
        Registry::for('DE')->has('negative_prices');
    }
}
