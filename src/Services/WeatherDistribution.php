<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;

/**
 * v3.14.0 (Paket A1, Entscheidung E2) — Monatswerte nach dem Wetter.
 *
 * Bis v3.13 verteilte die App den Verbrauch zwischen zwei Ablesungen gleichmäßig auf die Tage: Bei Ablesungen am
 * 15.12. und 15.02. bekam der milde Dezemberanfang so viel Gas wie der kalte Januar. Jetzt verteilt sie die Menge
 * eines Abstands, der über eine Monatsgrenze reicht, nach einem Gewicht je Tag (Mittel 1, die Summe des Abstands
 * bleibt die gemessene):
 *
 *   Gas und Wärme  wie das Heizmodell der App (F1013): die Grundlast c je Tag gleich, der Heizanteil a × Gradtage
 *                  des Tages zur Heizgrenze des Zählers. Das ist ähnlich dem Gradtagzahlverfahren der Versorger
 *                  (Kochen und Warmwasser linear, Heizung nach Gradtagen), nicht identisch: Gewichte und Heizgrenze
 *                  kommen aus den eigenen Ablesungen, nicht aus einem Verfahren des Netzbetreibers.
 *   PV             nach der Einstrahlung des Tages, mit dem Faktor je Jahreszeit aus PvWeatherModel.
 *
 * Strom, Wasser, Lieferarten (dort verteilt schon der Tankverbrauch nach Gradtagen) und Zähler mit Verbrauch je
 * Zeitraum bleiben tagesanteilig, die Wärmepumpe auch (Entscheidung E1).
 *
 * **Nur die Monatswerte** (Monatstabelle, Auswertung, CSV-Monate). Abrechnungsjahr, Saldo und Kosten folgen nicht dem
 * Wetter: Die Verträge bekommen die Menge nach Tagen bzw. seit v3.15.0 (F1045) bei Heizgas nach Gradtagzahlen
 * (BillingSplit; `_bill_kwh`, in der Antwort `billed_kwh`), wie bei den
 * Ständen „nur für die Abrechnung“ aus v3.9. Die Kennung „gemessen oder verteilt“ (`interpolated`,
 * `measured_share`) bleibt die der Ablesungen: Ein Monat aus einem langen Abstand ist auch nach dem Wetter
 * geschätzt, und verteilte Monate gehen weiter nicht als Messung in ein Modell ein (Zirkelschluss, #37).
 *
 * Die Gewichte kommen nie aus den Monatszeilen, sondern aus den Ablesungsabständen selbst
 * (ConsumptionService::heatIntervalPoints, PvWeatherModel::points): Sonst bestimmten die verteilten Monate das
 * Modell, das sie verteilt.
 *
 * **Urteil, vor dem Urteilslauf festgelegt** (Paket A1, Rückfallregel; tools/rueckrechnung.php --block verteilung):
 *   Maß       mittlerer absoluter Fehler je voller Kalendermonat zwischen erster und letzter Ablesung gegen die
 *             Wahrheit eines Haushalts mit eigener Physik (Generator, nicht das Modell der App), verteilt gegen
 *             gleichmäßig mit demselben Code (ConsumptionService::setWeatherDistribution)
 *   besser    strikt kleiner; sonst bleibt die Art gleichmäßig (Schalter aus) und die Bekannte Grenze stehen
 *   PV        Erzeugung und Einspeisung je für sich; abgestimmt an der ausgedünnten V1 des Prüfhaushalts A, geurteilt
 *             einmal an A/V2 (vierteljährlich, dann jährlich abgelesen)
 *   Gas       abgestimmt am unordentlichen Haushalt (tests/fixtures/messy-household), geurteilt einmal am
 *             Rand-Haushalt (tests/fixtures/edge-household, Gas A)
 *   Parameter BASE_MIN_SHARE, SUMMER_HDD_PER_DAY, SUN_SEASONAL_K, FEED_SEASONAL_K, RAD_COVERAGE vor dem Urteil fest
 */
final class WeatherDistribution
{
    /** Schalter je Art: aus = gleichmäßig wie bis v3.13. ConsumptionService::setWeatherDistribution() übersteuert. */
    public const HEAT_ENABLED = true;
    public const SUN_ENABLED = true;
    public const FEED_ENABLED = true;

    /**
     * Grundlast der Verteilung: c des Heizmodells, wenn es mindestens diesen Anteil der gemessenen Sommerrate erreicht
     * (Abstände mit weniger als SUMMER_HDD_PER_DAY Gradtagen je Tag), sonst die gemessene Sommerrate. Dieselbe Regel
     * wie bei der Schätzung der Saldo-Karte ohne verlässliches Heizmodell (ForecastService::heatTrusted,
     * ConsumptionService::volumeEstimator). Abgestimmt am unordentlichen Haushalt: Dort drückt die konvexe Heizkurve
     * das lineare Modell auf c = 0; mit c häufte die Sommerpause ihr Warmwasser auf die wenigen kühlen Junitage
     * (Juni 336 statt 187 kWh), mit der Sommerrate nicht.
     */
    public const BASE_MIN_SHARE = 0.5;
    public const SUMMER_HDD_PER_DAY = 0.5;

    /** Ein Abstand wird nach der Sonne verteilt, wenn so viele seiner Tage eine gemessene Einstrahlung haben. */
    public const RAD_COVERAGE = PvWeatherModel::RAD_COVERAGE;

    /**
     * PV-Erzeugung: Faktor je Jahreszeit (PvWeatherModel, die Neigung des Dachs) × Einstrahlung, wenn ein Modell trägt.
     * Einspeisung: nur die Einstrahlung. Abgestimmt an der ausgedünnten V1 des Prüfhaushalts (jede 2., 3., 4. und 6.
     * Ablesung): Bei der Erzeugung halbiert der Faktor je Jahreszeit den Fehler gegen die Einstrahlung allein noch
     * einmal; bei der Einspeisung macht er ihn größer als gleichmäßig, denn was eingespeist wird, hängt am
     * Eigenverbrauch, und der ändert sich mit Speicher und Wallbox (der Faktor je Jahreszeit kippt mit wenigen
     * Abständen).
     */
    public const SUN_SEASONAL_K = true;
    public const FEED_SEASONAL_K = false;

    /** Welche Verteilung für diesen Zähler: `heat`, `sun` oder null (gleichmäßig). */
    public static function kind(string $utility, array $meter): ?string
    {
        if (!Utilities::exists($utility) || !empty($meter['is_group']) || ($meter['capture'] ?? 'counter') === 'period') return null;
        if (!Utilities::isCumulative($utility) || Utilities::isDelivery($utility)) return null;
        // v3.15.0 (#102) — ein Gaszähler nur für Warmwasser verteilt gleichmäßig (Utilities::isHeatingMeter)
        if (Utilities::isHgtRelevant($utility)) return Utilities::isHeatingMeter($utility, $meter) ? 'heat' : null;
        if (PvWeatherModel::applies($utility, $meter)) return 'sun';
        return null;
    }

    /** Eingebauter Schalter für eine Art (`heat`, `sun`); bei der Sonne getrennt für Erzeugung und Einspeisung. */
    public static function enabled(string $utility, string $kind): bool
    {
        if ($kind === 'heat') return self::HEAT_ENABLED;
        return Utilities::isFeedIn($utility) ? self::FEED_ENABLED : self::SUN_ENABLED;
    }

    /** PV: mit dem Faktor je Jahreszeit (Erzeugung, SUN_SEASONAL_K) oder nur nach der Einstrahlung (Einspeisung)? */
    public static function seasonal(string $utility): bool
    {
        return Utilities::isFeedIn($utility) ? self::FEED_SEASONAL_K : self::SUN_SEASONAL_K;
    }

    /** Schlüssel des Schalters (für die Übersteuerung): `heat`, `sun` (Erzeugung) oder `feed` (Einspeisung). */
    public static function switchKey(string $utility, string $kind): string
    {
        return $kind === 'heat' ? 'heat' : (Utilities::isFeedIn($utility) ? 'feed' : 'sun');
    }

    /** Reicht der Abstand [from, to) über eine Monatsgrenze? Sonst ändert keine Verteilung einen Monatswert. */
    public static function crossesMonth(string $from, string $to): bool
    {
        $last = (new \DateTimeImmutable($to . ' 12:00:00'))->modify('-1 day')->format('Y-m');
        return $to > $from && substr($from, 0, 7) !== $last;
    }

    /**
     * Grundlast je Tag, mit der das Heizmodell aus den Ablesungsabständen verteilt (BASE_MIN_SHARE): c, wenn es den
     * gemessenen Sommer trägt, sonst die gemessene Sommerrate (Median der Sommerabstände). Null, wenn das Modell nicht
     * trägt: kein Heizsignal (a ≤ 0) oder weder ein Sommerabstand noch eine Grundlast über null.
     *
     * @param array{a:float,c:float} $model
     * @param list<array{0:float,1:float,2:float}> $points [Gradtage, Tage, Verbrauch] je Abstand
     */
    public static function heatBase(array $model, array $points): ?float
    {
        if ((float)$model['a'] <= 0) return null;
        $c = max(0.0, (float)$model['c']);
        $summer = [];
        foreach ($points as $p) {
            [$h, $d, $y] = $p;
            if ((float)$d > 0 && (float)$h / (float)$d < self::SUMMER_HDD_PER_DAY) $summer[] = (float)$y / (float)$d;
        }
        if ($summer === []) return $c > 0 ? $c : null;
        sort($summer);
        $n = count($summer);
        $median = $n % 2 ? $summer[intdiv($n, 2)] : ($summer[$n / 2 - 1] + $summer[$n / 2]) / 2;
        if ($c >= self::BASE_MIN_SHARE * $median && $c > 0) return $c;
        return $median > 0 ? max($c, $median) : null;
    }

    /**
     * Gewichte je Tag (Mittel 1) für den Abstand [from, to) nach der Sonne: k der Jahreszeit des Tages ×
     * Einstrahlung des Tages; Tage ohne Einstrahlung mit dem mittleren Tag ihres Kalendermonats (`$perDay`, Normal).
     * Null (gleichmäßig), wenn weniger als RAD_COVERAGE der Tage gemessen sind, ein Tag weder Einstrahlung noch
     * Normal hat oder die Summe null ist.
     *
     * @param array{k:array<int,float>,k_all:float}|null $model PvWeatherModel::fit(), ohne Modell (oder Einspeisung,
     *        FEED_SEASONAL_K) k = 1
     * @param array<string,mixed> $temps temperatures.json
     * @param array<int,?float> $perDay Monat → mittlere Einstrahlung je Tag (kWh/m²)
     * @return array<string,float>|null
     */
    public static function sunWeights(?array $model, string $from, string $to, array $temps, array $perDay): ?array
    {
        $w = []; $measured = 0;
        for ($t = strtotime($from . ' 12:00:00'), $e = strtotime($to . ' 00:00:00'); $t !== false && $t < $e; $t += 86400) {
            $d = date('Y-m-d', $t);
            $mo = (int)date('n', $t);
            $r = TemperatureService::radValue(is_array($temps[$d] ?? null) ? ($temps[$d]['rad'] ?? null) : null);
            if ($r !== null) $measured++;
            else $r = $perDay[$mo] ?? null;
            if ($r === null) return null;
            $k = $model !== null ? (float)($model['k'][PvWeatherModel::GROUPS[$mo]] ?? $model['k_all'] ?? 1.0) : 1.0;
            $w[$d] = max(0.0, $k * (float)$r);
        }
        $n = count($w);
        if ($n === 0 || $measured < $n * self::RAD_COVERAGE) return null;
        $sum = array_sum($w);
        if ($sum <= 0) return null;
        foreach ($w as $d => $v) $w[$d] = $v * $n / $sum;
        return $w;
    }
}
