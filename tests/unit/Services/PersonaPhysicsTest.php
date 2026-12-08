<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket A2, E3) — „Eigenheim klassisch“ (Gas) und „Eigenheim modern“ (Wärmepumpe) rechnen mit eigener
 * Physik (tools/build-personas.mjs, „eigene Physik der zwei Eigenheime“), nicht mehr mit dem Modell der App
 * (Konstante × Heizgradtage bei 15 °C). Geprüft nur aus den Ständen und Temperaturen der Dateien, ohne die
 * Rechnung der App:
 *
 *   - Die Mengen je Ablesung sind nicht proportional zu den Heizgradtagen bei 15 °C: Die Gerade durch den Ursprung
 *     (Menge minus Grundlast gegen Heizgradtage, nur Abschnitte mit Heizung) erklärt weniger als R2_MAX. Bis v3.13
 *     lag sie bei 0,987 (Gas, mit dem Sprung am Abgleich) und 0,999 (Wärme der Wärmepumpe).
 *   - Die Heizgrenze, mit der Menge = a × HGT(Grenze) + c × Tage am besten passt, liegt mindestens
 *     LIMIT_MIN_DISTANCE unter 15 °C (bis v3.13 genau 15 °C), im Neubau tiefer als im Haus mit Gas.
 *
 * Dass die Viertelstunden 2025 (auch die der Wärmepumpe) zwischen zwei Ablesungen in den Ständen aufgehen, prüft
 * weiter PersonaUseCasesTest::testQuarterHoursAddUpToTheReadings.
 *
 * Die Wärmepumpe wird an ihrem Wärmemengenzähler geprüft: Ihr Strom folgte schon bis v3.13 nicht den
 * Heizgradtagen (Leistungszahl nach der Außentemperatur), die Wärme schon.
 */
final class PersonaPhysicsTest extends TestCase
{
    /** Höchste Bestimmtheit der Geraden durch den Ursprung, die noch als „eigene Physik“ gilt. */
    public const R2_MAX = 0.97;
    /** Mindestabstand der am besten passenden Heizgrenze von 15 °C (Kelvin). */
    public const LIMIT_MIN_DISTANCE = 1.0;
    /** Abschnitt mit Heizung: mindestens so viele Heizgradtage (15 °C) je Tag. */
    private const HEATING_HDD_PER_DAY = 1.0;
    /** Grundlast: Abschnitte mit weniger Heizgradtagen je Tag. */
    private const SUMMER_HDD_PER_DAY = 0.3;

    private const HOUSES = [
        'eigenheim-klassisch' => ['gas', 'm_gas_haus'],
        'eigenheim-modern'    => ['waerme', 'm_waerme_waermepumpe'],
    ];

    /** @var array<string,array<string,mixed>> */
    private static array $files = [];

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,mixed> */
    private static function persona(string $id): array
    {
        return self::$files[$id] ??= json_decode((string)file_get_contents(self::root() . "/demo-data/personas/$id.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function addDays(string $d, int $n): string
    {
        return (new \DateTimeImmutable($d . ' 00:00:00', new \DateTimeZone('UTC')))->modify("$n day")->format('Y-m-d');
    }

    /**
     * Abschnitte zwischen zwei Ablesungen eines Zählers: Tage, Menge (Gas in kWh nach dem Faktor des Tags, Stand am
     * Morgen des Ablesetags), mittlere Tagestemperaturen.
     *
     * @return list<array{from:string,days:int,kwh:float,temps:list<float>}>
     */
    private static function spans(string $persona, string $utility, string $meterId): array
    {
        $p = self::persona($persona);
        $rs = array_values(array_filter($p['utilities'][$utility]['readings'], fn($r) => $r['meter_id'] === $meterId));
        usort($rs, fn($a, $b) => strcmp($a['date'], $b['date']));
        $factors = (array)($p['settings']['gas_conversion_factors'] ?? []);
        $factorOn = function (string $d) use ($factors, $utility): float {
            if ($utility !== 'gas') return 1.0;
            $f = null;
            foreach ($factors as $x) if ($x['from'] === null || $x['from'] <= $d) $f = (float)$x['kwh_per_m3'];
            self::assertNotNull($f, "Gasfaktor am $d");
            return $f;
        };
        $out = [];
        for ($i = 1; $i < count($rs); $i++) {
            $a = $rs[$i - 1]['date'];
            $n = (int)((new \DateTimeImmutable($a))->diff(new \DateTimeImmutable($rs[$i]['date']))->days);
            $perDay = ((float)$rs[$i]['counter'] - (float)$rs[$i - 1]['counter']) / $n;
            $kwh = 0.0; $temps = [];
            for ($k = 0; $k < $n; $k++) {
                $d = self::addDays($a, $k);
                self::assertArrayHasKey($d, $p['temperatures'], "$persona: Temperatur am $d");
                $kwh += $perDay * $factorOn($d);
                $temps[] = (float)$p['temperatures'][$d]['avg'];
            }
            $out[] = ['from' => $a, 'days' => $n, 'kwh' => $kwh, 'temps' => $temps];
        }
        return $out;
    }

    /** @param array{temps:list<float>} $s */
    private static function hdd(array $s, float $base): float
    {
        return array_sum(array_map(fn($t) => max(0.0, $base - $t), $s['temps']));
    }

    /** Bestimmtheit der Geraden durch den Ursprung: (Menge − Grundlast × Tage) gegen HGT15, nur Abschnitte mit Heizung. */
    private static function originR2(array $spans): float
    {
        $sk = 0.0; $sd = 0;
        foreach ($spans as $s) if (self::hdd($s, 15.0) / $s['days'] < self::SUMMER_HDD_PER_DAY) { $sk += $s['kwh']; $sd += $s['days']; }
        self::assertGreaterThan(60, $sd, 'Sommer für die Grundlast');
        $base = $sk / $sd;
        $xs = []; $ys = [];
        foreach ($spans as $s) {
            $h = self::hdd($s, 15.0);
            if ($h / $s['days'] < self::HEATING_HDD_PER_DAY) continue;
            $xs[] = $h; $ys[] = $s['kwh'] - $base * $s['days'];
        }
        self::assertGreaterThanOrEqual(12, count($xs), 'Abschnitte mit Heizung');
        $sxy = 0.0; $sxx = 0.0;
        foreach ($xs as $i => $x) { $sxy += $x * $ys[$i]; $sxx += $x * $x; }
        $a = $sxy / $sxx;
        $mean = array_sum($ys) / count($ys);
        $res = 0.0; $tot = 0.0;
        foreach ($xs as $i => $x) { $res += ($ys[$i] - $a * $x) ** 2; $tot += ($ys[$i] - $mean) ** 2; }
        return 1 - $res / $tot;
    }

    /** Heizgrenze (10 bis 18 °C, halbe Grad) mit der kleinsten Fehlerquadratsumme für Menge = a × HGT + c × Tage. */
    private static function bestLimit(array $spans): float
    {
        $best = null; $bestSse = INF;
        for ($b = 10.0; $b <= 18.0 + 1e-9; $b += 0.5) {
            $s11 = $s12 = $s22 = $s1y = $s2y = $syy = 0.0;
            foreach ($spans as $s) {
                $h = self::hdd($s, $b); $d = (float)$s['days']; $y = $s['kwh'];
                $s11 += $h * $h; $s12 += $h * $d; $s22 += $d * $d; $s1y += $h * $y; $s2y += $d * $y; $syy += $y * $y;
            }
            $det = $s11 * $s22 - $s12 * $s12;
            $a = ($s1y * $s22 - $s2y * $s12) / $det;
            $c = ($s2y * $s11 - $s1y * $s12) / $det;
            $sse = $syy - 2 * ($a * $s1y + $c * $s2y) + $a * $a * $s11 + 2 * $a * $c * $s12 + $c * $c * $s22;
            if ($sse < $bestSse - 1e-6) { $bestSse = $sse; $best = $b; }
        }
        return (float)$best;
    }

    public function testTheAmountsAreNotProportionalToTheDegreeDaysOfTheApp(): void
    {
        foreach (self::HOUSES as $persona => [$u, $id]) {
            $r2 = self::originR2(self::spans($persona, $u, $id));
            self::assertLessThan(self::R2_MAX, $r2, "$persona: Gerade durch den Ursprung zu HGT15 erklärt " . round($r2, 4));
            self::assertGreaterThan(0.8, $r2, "$persona: Heizung folgt der Kälte weiter");
        }
    }

    /** Dazu die Richtung, wie sie `tests.md` beschreibt: unter 15 °C, im Neubau mit Wärmepumpe tiefer als im Haus mit Gas. */
    public function testTheHeatLimitFollowsFromThePhysicsNotFromTheSetting(): void
    {
        $best = [];
        foreach (self::HOUSES as $persona => [$u, $id]) {
            $best[$persona] = self::bestLimit(self::spans($persona, $u, $id));
            self::assertLessThanOrEqual(15.0 - self::LIMIT_MIN_DISTANCE, $best[$persona], "$persona: beste Heizgrenze {$best[$persona]} °C");
            self::assertSame(15.0, (float)self::persona($persona)['settings']['hdd_base_temp'], "$persona: eingestellt bleibt 15 °C");
        }
        self::assertLessThan($best['eigenheim-klassisch'], $best['eigenheim-modern'], 'Neubau: tiefere Heizgrenze');
    }

    /** Doku-Behauptung: `docs/entwicklung/tests.md` (DE und EN) nennt die eigene Physik und die Schwellen dieses Tests. */
    public function testTheTestGuideNamesThePhysicsAndTheThresholds(): void
    {
        $words = [
            'de' => ['/docs/entwicklung/tests.md', '0,97', '1 K', 'eigener Physik'],
            'en' => ['/docs/en/entwicklung/tests.md', '0.97', '1 K', 'their own physics'],
        ];
        self::assertSame(0.97, self::R2_MAX);
        self::assertSame(1.0, self::LIMIT_MIN_DISTANCE);
        foreach ($words as $lang => [$file, $r2, $limit, $physics]) {
            $md = (string)file_get_contents(self::root() . $file);
            self::assertStringContainsString('<!-- doc-claim: persona-physics -->', $md, $lang);
            $part = explode('<!-- /doc-claim -->', explode('<!-- doc-claim: persona-physics -->', $md, 2)[1], 2)[0];
            $c = trim((string)preg_replace('/\s+/u', ' ', $part));
            foreach (['eigenheim-klassisch', 'eigenheim-modern', 'PersonaPhysicsTest', $r2, $limit, $physics] as $w) {
                self::assertStringContainsString($w, $c, "$lang: „{$w}“");
            }
        }
    }
}
