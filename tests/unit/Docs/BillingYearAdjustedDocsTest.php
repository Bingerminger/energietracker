<?php
declare(strict_types=1);

namespace Energietracker\Tests\Docs;

use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#92, Paket a12b) — die Zusagen der Doku zum witterungsbereinigten Abrechnungsjahr (Lektion 31, 113): Namen
 * aus den Katalogen, das Rechenbeispiel aus BillingYearHeatAdjustedTest, die Regel so im Code. Gerechnet wird in
 * tests/unit/Services/BillingYearHeatAdjustedTest.php, die Ansicht prüft tests/browser-render.test.mjs („Abrechnungsjahr“).
 */
final class BillingYearAdjustedDocsTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function catalog(string $lang, string $key): string
    {
        $node = json_decode((string)file_get_contents(self::root() . "/public/locales/$lang.json"), true);
        foreach (explode('.', $key) as $k) $node = is_array($node) ? ($node[$k] ?? null) : null;
        self::assertIsString($node, "$lang: $key");
        return $node;
    }

    private static function claim(string $rel, string $id): string
    {
        $md = (string)file_get_contents(self::root() . "/$rel");
        self::assertSame(1, preg_match('/<!-- doc-claim: ' . preg_quote($id, '/') . ' \(BillingYearAdjustedDocsTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), "$rel: $id");
        return (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
    }

    public function testTheViewDescribesTheSwitchInTheBillingYear(): void
    {
        foreach (['de' => ['docs/referenz/ansichten.md', '„', '“', 'Stichtag'], 'en' => ['docs/en/referenz/ansichten.md', '“', '”', 'settlement date']]
            as $lang => [$rel, $open, $close, $anchorWord]) {
            $text = self::claim($rel, 'billing-adjusted');
            self::assertStringContainsString('*' . self::catalog($lang, 'utility.chart.modeMeasured') . '*', $text, $rel);
            self::assertStringContainsString('*' . self::catalog($lang, 'utility.chart.modeAdjusted') . '*', $text, $rel);
            self::assertStringContainsString($open . self::catalog($lang, 'utility.monthlyTable.colAdjusted') . $close, $text, "$rel: Spalte");
            self::assertStringContainsString($anchorWord, $text, $rel);
        }
        // Der Umschalter und die Spalte hängen an bereinigten Werten der gezeigten Zeilen; im Abrechnungsjahr sind das die
        // Monate der Periode vom Server (periodRows übernimmt alle Felder des Periodenmonats)
        $view = (string)file_get_contents(self::root() . '/public/js/views/utility.js');
        self::assertStringContainsString('const canAdjust = !!u.hgt_relevant && monthlyYear.some(m => m.heat_adjusted != null);', $view);
        self::assertStringContainsString('const adj = !!u.hgt_relevant && monthly.some(m => m.heat_adjusted != null);', $view);
        $lib = (string)file_get_contents(self::root() . '/public/js/lib/billing-period.js');
        self::assertSame(1, preg_match('/export function periodRows\(.*?return \{\s*\.\.\.r,/s', $lib), 'periodRows übernimmt den Periodenmonat');
    }

    public function testTheYearComparisonOfTheAnalysisIsDescribedAsBuilt(): void
    {
        foreach (['de' => ['docs/referenz/ansichten.md', '„', '“', 'Zäsur'], 'en' => ['docs/en/referenz/ansichten.md', '“', '”', 'baseline date']]
            as $lang => [$rel, $open, $close, $baseline]) {
            $text = self::claim($rel, 'years-adjusted');
            self::assertStringContainsString('*' . self::catalog($lang, 'utility.chart.modeAdjusted') . '*', $text, $rel);
            self::assertStringContainsString($open . self::catalog($lang, 'utility.monthlyTable.colAdjusted') . $close, $text, "$rel: Spalte");
            self::assertStringContainsString(self::catalog($lang, 'level.advanced'), $text, "$rel: Stufe");
            self::assertStringContainsString($baseline, $text, $rel);
        }
        $js = (string)file_get_contents(self::root() . '/public/js/views/analysis.js');
        // ab Erfahren, nur Zähler, die heizen, mit bereinigten Werten; dasselbe Feld wie die Monatstabelle; Jahre ohne fallen heraus
        self::assertStringContainsString('class="card__title-action seg" data-min-level="advanced"', $js);
        self::assertStringContainsString('const canAdjust = heating && series.keys.some(k => (series.rows[k] || []).some(r => r?.heat_adjusted != null));', $js);
        self::assertStringContainsString("mode === 'adjusted' ? adjustedSeries(seriesOf('heat_adjusted')) : series", $js);
        self::assertStringContainsString('if (yoy) yoy.innerHTML = renderYoyWidget(s, u);', $js, 'die Tabelle darunter folgt');
        self::assertStringContainsString('const yearsMode = {};', $js, 'je Art, solange die Seite offen ist');
    }

    public function testTheCalculationExampleIsTheTest(): void
    {
        $test = (string)file_get_contents(self::root() . '/tests/unit/Services/BillingYearHeatAdjustedTest.php');
        foreach (['162.4', '146.1', '308.5', '336.5', '511.7'] as $n) self::assertStringContainsString($n, $test, "Test rechnet $n");
        foreach (['de' => ['docs/verstehen/00-overview.md', ','], 'en' => ['docs/en/verstehen/00-overview.md', '.']] as $lang => [$rel, $dec]) {
            $text = self::claim($rel, 'billing-adjusted-calc');
            foreach (['336.5', '605', '511.7', '308.5', '28.0 × 14/31', '162.4', '28.0 × 17/31', '146.1'] as $n) {
                self::assertStringContainsString(str_replace('.', $dec, $n), $text, "$rel: $n");
            }
            self::assertStringContainsString('BillingYearHeatAdjustedTest', $text, $rel);
        }
        foreach (['docs/referenz/api.md' => '25,0 statt 51,6 kg', 'docs/en/referenz/api.md' => '25.0 instead of 51.6 kg'] as $rel => $co2) {
            $md = (string)file_get_contents(self::root() . "/$rel");
            self::assertStringContainsString('| `periods[].months[].heat_adjusted` |', $md, $rel);
            // CO₂ der Randmonate (BillingYearCo2EdgeTest rechnet 51,6 kg nach, bis dahin 25,0)
            self::assertStringContainsString('| `periods[].co2_kg`, `periods[].months[].co2_kg` |', $md, $rel);
            self::assertStringContainsString($co2, $md, $rel);
        }
        $co2Test = (string)file_get_contents(self::root() . '/tests/unit/Services/BillingYearCo2EdgeTest.php');
        self::assertStringContainsString("assertEqualsWithDelta(51.6, \$mar['co2_kg']", $co2Test);
        // Die Regel im Code: nur die Monate der Periode rechnen mit `heat_adjusted`, die Bereinigung der Zeile nach ihren Tagen
        $svc = (string)file_get_contents(self::root() . '/src/Services/BillingPeriodService.php');
        self::assertStringContainsString('$heat = $this->heatRows && Utilities::isHgtRelevant($utility);', $svc);
        self::assertSame(1, preg_match('/function months\(.*?\$this->heatRows = true;\s*try \{\s*return \$this->monthRows\(/s', $svc), 'nur die Monate');
        self::assertStringContainsString('$part = $rowDays > 0 ? min(1.0, self::days($a, $b) / $rowDays) : 1.0;', $svc);
        self::assertStringContainsString("\$adj += ((float)\$row['heat_adjusted'] - (float)(\$row[\$hv] ?? 0)) * \$part;", $svc);
    }
}
