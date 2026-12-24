<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\NewYearPrice;
use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (C1) — `new_year_price` an GET /api/utility/{u}/contracts über HTTP (Verdrahtung in bootstrap.php): Der Server
 * rechnet mit dem heutigen Tag. Im Fenster (01.12. bis 31.01.) trägt ein Vertrag mit einem Preis von 2025 das Feld, ein
 * Angebot nie; außerhalb fehlt es überall. Die Zeitreise (15.12., 01.01., 15.01.) prüft den Fall im Fenster; die Regel
 * selbst prüft NewYearPriceTest an festen Tagen.
 */
final class NewYearPriceEndpointTest extends HttpServerTestCase
{
    public function testTheContractListCarriesTheFieldInTheWindowOnly(): void
    {
        $this->startServer();
        $strom = (string)$this->json('GET', '/api/utility/strom/meters')[0]['id'];
        $this->json('POST', '/api/utility/strom/contracts', ['meter_id' => $strom, 'provider' => 'Strom Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30]]]);
        $this->json('POST', '/api/utility/strom/contracts', ['meter_id' => $strom, 'provider' => 'Angebot', 'start' => '2025-01-01',
            'is_shadow' => true, 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 25]]]);
        $list = $this->json('GET', '/api/utility/strom/contracts');
        $by = [];
        foreach ($list as $c) $by[(string)$c['provider']] = $c;
        // v3.15.0 (zr) — der Tag des Servers: am 01.12. und 01.02. vor 01:00 lag der Testprozess (UTC) auf der anderen Seite des Fensters
        $year = NewYearPrice::year($this->appToday());
        self::assertArrayNotHasKey('new_year_price', $by['Angebot'], 'Angebot nie');
        if ($year === null) {
            self::assertArrayNotHasKey('new_year_price', $by['Strom Musterstadt'], 'außerhalb des Fensters kein Feld');
            return;
        }
        $n = $by['Strom Musterstadt']['new_year_price'] ?? null;
        self::assertIsArray($n, $this->serverLogTail());
        self::assertSame([$year, "$year-01-01", '2025-01-01'], [$n['year'], $n['from'], $n['last_price_from']]);
        $one = $this->json('GET', '/api/utility/strom/contracts/' . rawurlencode((string)$by['Strom Musterstadt']['id']));
        self::assertSame($n, $one['new_year_price'] ?? null, 'ein Vertrag: dasselbe Feld');
    }

    /**
     * v3.15.0 (st27) — die Vertragsliste fragt den Länderkern des eingestellten Lands (bootstrap.php wie AgendaService): Ändert
     * sich zum 01.01. des Fensters die Stromsteuer (2027, 2028), trägt ein Vertrag mit Preisgarantie das Feld samt
     * `tax_change`; sonst nicht (Garantie wie C1). Am heutigen Tag, wie der Test darüber.
     */
    public function testAGuaranteeContractCarriesTheTaxChangeInTheWindow(): void
    {
        $this->startServer();
        $strom = (string)$this->json('GET', '/api/utility/strom/meters')[0]['id'];
        $year = NewYearPrice::year($this->appToday());
        $until = sprintf('%04d-06-30', ($year ?? $this->appYear()) + 1);
        $this->json('POST', '/api/utility/strom/contracts', ['meter_id' => $strom, 'provider' => 'Strom Garantie', 'start' => '2025-01-01',
            'price_guarantee_until' => $until, 'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30]]]);
        $c = $this->json('GET', '/api/utility/strom/contracts')[0];
        $tax = $year === null ? [] : (new \Energietracker\Country\De\DeRules())->taxChanges('strom', "$year-01-01", "$year-01-01");
        if ($tax === []) {
            self::assertArrayNotHasKey('new_year_price', $c, 'ohne Steueränderung: Garantie gilt (C1)');
            return;
        }
        self::assertSame([$tax[0]['direction'], $tax[0]['source'], $until], [$c['new_year_price']['tax_change']['direction'] ?? null,
            $c['new_year_price']['tax_change']['source'] ?? null, $c['new_year_price']['guarantee_until'] ?? null], $this->serverLogTail());
    }
}
