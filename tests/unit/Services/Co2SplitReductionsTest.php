<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Co2CostService;
use Energietracker\Services\Co2SplitService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (N1027, Welle 3) — Kürzungen des Vermieteranteils bei der Etagenheizung (§ 6 Abs. 3, § 9 CO2KostAufG). Die
 * Faktoren stehen im Länderkern (De\DeData::CO2_SPLIT_REDUCTIONS); hier wirken sie auf den Betrag. Bis 3.14 hielt nur
 * der Gasherd (−5 %) einen Test; die zwei Kürzungen nach § 9 (halbiert, aufgehoben) bekommen ihn hier, mit derselben
 * Ausgangsrechnung wie Co2CostTest (80 m², 12.000 kWh Gas 2025, 60 €/t: Stufe 5, 40 %).
 */
#[CoversClass(Co2SplitService::class)]
final class Co2SplitReductionsTest extends ServiceTestCase
{
    private TenancyService $ten;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ten = new TenancyService($this->store, $this->meters, $this->i18n);
    }

    private function split(): Co2SplitService
    {
        $costs = new Co2CostService($this->store, $this->settings, $this->meters, $this->consumption, $this->contracts, $this->i18n, $this->ten);
        return new Co2SplitService($costs, $this->ten, $this->settings, $this->i18n);
    }

    public function testRestrictionsHalveOrCancelTheLandlordShareAndStackWithOwnAppliances(): void
    {
        $this->settings->set(['wohnverhaeltnis' => 'miete', 'co2_price_eur_t_years' => ['2025' => 60]]);
        $t = $this->ten->create(['start' => '2024-01-01', 'wohnflaeche_m2' => 80]);
        $f = (new \Energietracker\Services\ConversionFactorService($this->settings, $this->i18n))->factorOn('gas', '2025-06-01');
        $this->setReadings('gas', (string)$this->meters->defaultId('gas'), [
            ['date' => '2025-01-01', 'counter' => 1000],
            ['date' => '2026-01-01', 'counter' => 1000 + 12000 / $f],
        ]);
        $base = $this->split()->forYear(2025);
        self::assertSame('self_supplied', $base['case']);
        self::assertSame(40, $base['landlord_share_pct']);
        // Handrechnung: Betrag = CO₂-Kosten × 40 % × Faktor, auf Cent gerundet
        $full = $base['co2_cost_eur'] * 40 / 100;
        self::assertEqualsWithDelta(round($full, 2), $base['landlord_amount_eur'], 0.011);
        self::assertSame([], $base['reductions']);

        $this->ten->update($t['id'], ['co2_restriction' => 'one']);
        $r = $this->split()->forYear(2025);
        self::assertSame(['restriction_one'], $r['reductions']);
        self::assertEqualsWithDelta($full * 0.5, $r['landlord_amount_eur'], 0.011, '§ 9: eine Vorgabe halbiert den Anteil');

        $this->ten->update($t['id'], ['co2_restriction' => 'one', 'co2_own_appliances' => true]);
        $r = $this->split()->forYear(2025);
        self::assertSame(['own_appliances', 'restriction_one'], $r['reductions']);
        self::assertEqualsWithDelta($full * 0.95 * 0.5, $r['landlord_amount_eur'], 0.011, 'Gasherd und Vorgabe wirken zusammen');

        $this->ten->update($t['id'], ['co2_restriction' => 'both', 'co2_own_appliances' => true]);
        $r = $this->split()->forYear(2025);
        self::assertSame(['own_appliances', 'restriction_both'], $r['reductions']);
        self::assertSame(0.0, $r['landlord_amount_eur'], '§ 9: beide Vorgaben heben den Anteil auf');
        self::assertSame(40, $r['landlord_share_pct'], 'Stufe und Anteil bleiben, nur der Betrag fällt weg');
    }
}
