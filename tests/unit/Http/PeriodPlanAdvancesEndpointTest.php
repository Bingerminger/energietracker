<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (E33, B-07) — `plan_advances` an GET …/meters/{id}/consumption über HTTP (Verdrahtung in bootstrap.php): nur bei einem
 * Zähler mit Verbrauch je Zeitraum, je Monat ohne Zeitraum zwischen zwei Zeiträumen; bei Zählern mit Ständen fehlt der Schlüssel,
 * die übrige Antwort bleibt. Erfunden: Fernwärme 01.02. bis 31.05.2026, Abschlag 80 €, Zeiträume März und Mai 2026 (April fehlt).
 */
final class PeriodPlanAdvancesEndpointTest extends HttpServerTestCase
{
    public function testOnlyAPeriodMeterCarriesTheField(): void
    {
        $this->startServer();
        $fw = (string)$this->json('POST', '/api/utility/fernwaerme/meters', ['name' => 'Übergabestation', 'installed_on' => '2026-01-01', 'capture' => 'period'])['id'];
        foreach ([['2026-03-01', '2026-03-31', 465], ['2026-05-01', '2026-05-31', 310]] as [$from, $to, $v]) {
            $this->json('POST', '/api/utility/fernwaerme/periods', ['meter_id' => $fw, 'from' => $from, 'to' => $to, 'value' => $v]);
        }
        // mit Ende ohne Verlängerung: nach Mai kein Plan, das Ergebnis hängt nicht am heutigen Tag (gezählt wird bis heute)
        $this->json('POST', '/api/utility/fernwaerme/contracts', ['meter_id' => $fw, 'provider' => 'Werk Musterstadt', 'start' => '2026-02-01',
            'end' => '2026-05-31', 'auto_renews' => false,
            'working_prices' => [['from' => '2026-02-01', 'ct_per_kwh' => 10]], 'advance_payments' => [['from' => '2026-02-01', 'amount_eur' => 80]]]);
        $period = $this->json('GET', '/api/utility/fernwaerme/meters/' . rawurlencode($fw) . '/consumption');
        self::assertSame([['ym' => '2026-04', 'advance_eur' => 80]], $period['plan_advances'] ?? null, $this->serverLogTail());
        self::assertSame(['2026-03', '2026-05'], array_column($period['monthly'], 'ym'));

        $strom = (string)$this->json('GET', '/api/utility/strom/meters')[0]['id'];
        $counter = $this->json('GET', '/api/utility/strom/meters/' . rawurlencode($strom) . '/consumption');
        self::assertArrayHasKey('monthly', $counter);
        self::assertArrayNotHasKey('plan_advances', $counter, 'Zähler mit Ständen: kein Feld');
    }
}
