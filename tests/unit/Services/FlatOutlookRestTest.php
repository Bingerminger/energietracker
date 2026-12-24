<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * v3.15.0 — Erwartung zur Abrechnung ohne Hochrechnung (`projection_method` flat_average: Mittel der abgelesenen
 * Monate; die Einspeisung ohne Wettermodell, Wasser ohne Abschlag). Der Rest zählt ab dem Ende des gemessenen Zeitraums
 * (letzte Ablesung) bis zum Abrechnungstag, tagesgenau, der angebrochene Monat anteilig. Bis dahin zählte er ab heute in
 * ganzen Monaten, ab dem 16. gerundet: Die Tage zwischen letzter Ablesung und heute fehlten, und ab etwa zwei Wochen vor der
 * Abrechnung fehlte der ganze Rest (am 20.12. kein Dezember).
 *
 * Handrechnung je Stichtag: erwartet = Stand + Mittel je abgelesenem Monat × Monate ab der letzten Ablesung bis zum Tag nach
 * dem Abrechnungstag (je Monat Tage ÷ Tage des Monats); Monate und Mittel aus derselben Zeile (`months_actual`,
 * `actual_cost`), die Ablesung aus der Liste der Stände.
 */
final class FlatOutlookRestTest extends ServiceTestCase
{
    use ReportFixture;

    private function current(string $utility, string $meterId, string $day): array
    {
        $rows = $this->consumption->contractStatus($utility, $this->meters->get($utility, $meterId), $day)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    private static function monthsFrom(string $from, string $toExcl): float
    {
        $n = 0.0;
        for ($m = new \DateTimeImmutable(substr($from, 0, 7) . '-01'); $m->format('Y-m-d') < $toExcl; $m = $m->modify('+1 month')) {
            $a = max($from, $m->format('Y-m-d'));
            $b = min($toExcl, $m->modify('+1 month')->format('Y-m-d'));
            if ($a < $b) $n += (new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($b))->days / (int)$m->format('t');
        }
        return $n;
    }

    private function assertRestFromTheLastReading(string $utility, string $meterId, string $day): void
    {
        $r = $this->current($utility, $meterId, $day);
        self::assertSame('flat_average', $r['projection_method'], "$utility $day");
        $last = max(array_filter(array_column($this->readings->list($utility, $meterId), 'date'), fn($d) => $d <= $day));
        $from = max((string)$r['balance_from'], $last);
        $toExcl = (new \DateTimeImmutable((string)$r['settle_on']))->modify('+1 day')->format('Y-m-d');
        $avg = (int)$r['months_actual'] > 0 ? (float)$r['actual_cost'] / (int)$r['months_actual'] : 0.0;
        $adv = (float)($r['current_advance_amount'] ?? 0.0);
        self::assertGreaterThan(0.5, self::monthsFrom($from, $toExcl), "$utility $day: Vorbedingung, ein Rest ist offen");
        self::assertEqualsWithDelta((float)$r['current_balance'] + ($avg - $adv) * self::monthsFrom($from, $toExcl), (float)$r['projected_end_balance'],
            0.02, "$utility $day: erwartet = Stand + Mittel × Monate ab der letzten Ablesung ($from bis $toExcl)");
    }

    /** Einspeisung ohne Wettermodell und ohne Plan (der Anspruch): am 14.06. und am 20.12. der Rest ab der letzten Ablesung. */
    public function testFeedInWithoutTheWeatherModel(): void
    {
        $this->importPersona('demo');
        $this->store->write('feed_in_payouts.json', []);
        $this->contracts->update('pv_einspeisung', 'c_pv_eeg_2023', ['advance_payments' => []]);
        $this->consumption->setPvWeather(null, null, false);
        foreach (['2026-06-14', '2026-12-20'] as $day) $this->assertRestFromTheLastReading('pv_einspeisung', 'm_pv_einspeisung_main', $day);
    }

    /** Dieselbe Rechnung bei Wasser ohne Abschlag (Kosten bis zur Abrechnung). */
    public function testWaterWithoutAdvances(): void
    {
        $this->importPersona('demo');
        foreach ($this->contracts->list('wasser') as $c) $this->contracts->update('wasser', (string)$c['id'], ['advance_payments' => [], 'special_payments' => []]);
        foreach (['2026-06-14', '2026-12-20'] as $day) $this->assertRestFromTheLastReading('wasser', 'm_wasser_haupt', $day);
    }
}
