<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\FeedInPayoutService;

/**
 * v3.15.1 (#136) — Eine erfundene PV-Anlage mit Abschlagsplan für die Tests zum Saldo der Einspeisung: Oktober bis März 4 kWh am
 * Tag, April bis September 20 kWh, 8 ct/kWh, Abschlag 28 €/Monat, Ablesung am Monatsersten. Für Klassen auf McpHouseholdTestCase.
 */
trait FeedInPlantFixture
{
    private const FEED = 'pv_einspeisung';
    private const FEED_METER = 'm_netz';

    /** kWh am Tag je Kalendermonat */
    private static function perDay(int $month): float
    {
        return $month >= 4 && $month <= 9 ? 20.0 : 4.0;
    }

    /** Stand der Anlage am Morgen eines Tages, gezählt ab `$from`. */
    private static function counterOn(string $from, string $day): float
    {
        $kwh = 0.0;
        for ($d = new \DateTimeImmutable($from); $d->format('Y-m-d') < $day; $d = $d->modify('+1 day')) $kwh += self::perDay((int)$d->format('n'));
        return $kwh;
    }

    /**
     * @param list<string> $extraDays weitere Ablesungen neben den Monatsersten
     * @param list<array<string,mixed>>|null $plan null: 28 € ab dem Vertragsbeginn
     */
    private function home(string $firstReading = '2025-01-01', array $extraDays = [], ?array $plan = null, string $start = '2025-01-01', string $until = '2027-12-31'): void
    {
        $days = $extraDays;
        for ($d = $firstReading; $d <= $until; $d = date('Y-m-d', (int)strtotime(substr($d, 0, 7) . '-01 +1 month'))) $days[] = $d;
        $days = array_values(array_unique($days));
        sort($days);
        $this->meters(self::FEED, [self::FEED_METER => 'Netz']);
        $this->counters(self::FEED, [self::FEED_METER => array_map(fn(string $d): array => [$d, self::counterOn($firstReading, $d)], $days)]);
        $this->store->write(self::FEED . '/contracts.json', []);
        $this->store->write('feed_in_payouts.json', []);
        $this->contracts->create(self::FEED, ['meter_id' => self::FEED_METER, 'provider' => 'Netz Musterstadt', 'start' => $start,
            'working_prices' => [['from' => $start, 'ct_per_kwh' => 8.0]], 'advance_payments' => $plan ?? [['from' => $start, 'amount_eur' => 28.0]]]);
        $this->consumption->attachFeedInPayouts(new FeedInPayoutService($this->store, $this->meters, $this->i18n));
    }

    /** @return list<string> jeder Tag in [from, to] */
    private static function daily(string $from, string $to): array
    {
        $out = [];
        for ($d = new \DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) $out[] = $d->format('Y-m-d');
        return $out;
    }

    /** @return array<string,mixed> laufender Vertrag am Tag */
    private function on(string $day): array
    {
        $rows = $this->consumption->contractStatus(self::FEED, $this->meters->get(self::FEED, self::FEED_METER), $day)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    /** Einstrahlung und Klimanormal (erfunden): dieselbe Jahreszeit wie die Anlage, 0,2 kWh/m² je eingespeister kWh. */
    private function radiation(): void
    {
        $temps = [];
        for ($d = new \DateTimeImmutable('2025-01-01'); $d->format('Y') < '2028'; $d = $d->modify('+1 day')) {
            $temps[$d->format('Y-m-d')] = ['avg' => 10.0, 'min' => 5.0, 'max' => 15.0, 'source' => 'archive', 'rad' => self::perDay((int)$d->format('n')) * 0.2];
        }
        $this->store->write('temperatures.json', $temps);
        $n = ClimateNormalService::compute(array_fill_keys(array_keys($temps), 10.0), 51.34, 12.37, ['from' => '1996-01-01', 'to' => '2025-12-31']);
        $n['rad_month'] = array_map(fn(int $m): float => self::perDay($m) * 0.2 * ($m === 2 ? 28.25 : (int)date('t', (int)mktime(0, 0, 0, $m, 1, 2027))), range(1, 12));
        $n['rad_sd'] = array_map(fn(float $v): float => round(0.08 * $v, 2), $n['rad_month']);
        $n['rad_year_sd'] = 60.0;
        $this->store->write(ClimateNormalService::FILE, $n);
    }
}
