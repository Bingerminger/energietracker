<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\IntervalService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Services\WorkshopReportModel;
use Energietracker\Services\WorkshopReportService;
use Energietracker\Tests\Support\PdfInspector;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (K5, E87) — Der Bericht der Werkstatt als PDF: dieselben Zahlen wie die Seite, ein gültiges PDF in sieben
 * Sprachen, kurz und ausführlich, an Gas-Haus, Schaufenster, Wohnung zur Miete und dem unordentlichen Haushalt.
 *
 * „Dieselben Zahlen“ in drei Richtungen: jeder Betrag der Kapitel 1, 4 und 5 mit Pfad ist der Wert der Antwort von `/stages`
 * (eigene, zweite Rechnung desselben Körpers); jeder Betrag steht als ganzes Wort auf den Seiten seines Kapitels; jeder Betrag
 * auf diesen Seiten ist einer der festgehaltenen. Die Beträge, die die Seite selbst bildet (Treppe, Unser Monat, Vorschläge),
 * prüft tests/werkstatt-report.test.mjs gegen lib/werkstatt.js (Fixture `tests/fixtures/workshop-report/figures.json`).
 */
#[CoversClass(WorkshopReportService::class)]
#[CoversClass(WorkshopReportModel::class)]
final class WorkshopReportTest extends ServiceTestCase
{
    private const TODAY = '2026-06-10';
    private const MESSY_TODAY = '2025-11-15';
    /** Was im Bericht nie steht (Konzept 10: „Energieberater“, solange nicht geprüft ist, wer sich so nennen darf). */
    private const FORBIDDEN = ['Energieberater', 'energy consultant', 'energy advisor', 'conseiller en énergie', 'consulente energetico', 'asesor energético',
        'consultor energético', 'consultor de energia', 'energieadviseur'];
    private const RAW = ['werkstatt', 'glossary', 'report', 'format', 'errors'];

    private ScenarioStages $st;

    private function services(): void
    {
        $intervals = new IntervalService($this->store, $this->settings);
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $pv = new PvSummaryService($this->consumption, $this->settings);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing, $pv, $intervals);
        $hh = new ScenarioHousehold($svc, $forecast, $this->consumption, $this->meters, $this->settings, $pv, $intervals);
        // v3.15.0 (W4) — mit § 14a wie bootstrap.php
        $w = new \Energietracker\Services\WorkshopPara14a($this->consumption, $this->meters, $this->settings);
        $p14 = new \Energietracker\Services\Para14aService($this->meters, $this->contracts, $this->consumption, $this->settings,
            new \Energietracker\Services\FlexibilityService($intervals, $this->meters, $this->contracts), $intervals, null, fn(array $m, int $y, string $t): ?array => $w->estimate($m, $y, $t));
        $this->st = new ScenarioStages($hh, $svc, $this->consumption, $this->meters, $this->settings, $intervals, null, $p14);
    }

    private function report(?\Closure $unc = null): WorkshopReportService
    {
        return new WorkshopReportService($this->st, $this->i18n, $this->settings, $this->contracts, $unc);
    }

    /** Ein Haus laden: Beispielhaushalt (mit Klimanormal der Beispieldaten) oder der unordentliche Haushalt. Liefert den Stichtag. */
    private function load(string $house): string
    {
        if ($house === 'messy') {
            $h = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/messy-household/household.json'), true, 512, JSON_THROW_ON_ERROR);
            $this->store->write('settings.json', $h['settings']);
            $this->store->write('temperatures.json', $h['temperatures']);
            foreach ($h['utilities'] as $u => $pots) foreach ($pots as $pot => $rows) $this->store->write("$u/$pot.json", $rows);
            $this->services();
            return self::MESSY_TODAY;
        }
        $file = __DIR__ . '/../../../demo-data/' . ($house === 'showcase' ? 'energietracker-demo-backup.json' : "personas/$house.json");
        (new BackupService($this->store, $this->i18n))->import(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR));
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(__DIR__ . '/../../../demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $this->services();
        return self::TODAY;
    }

    /**
     * Der Körper, den die Seite beim Start schickt (lib/werkstatt.js initialState + stagesBody mit Suche), mit dem Vorschlag
     * „am schnellsten bezahlt“ als Wahl, wie die Seite ihn nach der ersten Suche wählt.
     *
     * @return array<string,mixed>
     */
    private function pageBody(string $house, string $today): array
    {
        $tenant = $house === 'mieterin';
        $tariffs = [];
        foreach (['gas', 'strom', 'fernwaerme'] as $u) if ($this->meters->list($u) !== []) $tariffs[$u] = ['kind' => 'cheapest'];
        $b = ['basis' => 'saved', 'weather' => ['kind' => 'normal'],
              // v3.15.0 (W4) — „§ 14a anmelden“ wie die Seite (Vorgabe an)
              'saving' => ['room_delta' => -1, 'hot_water_pct' => 10, 'standby_watt' => 30, 'dryer_loads_week' => 2, 'water_pct' => 10, 'tariffs' => $tariffs, 'p14a' => true],
              // die Vergütung trägt man selbst ein (K2: sie kennt nur der Netzbetreiber), sonst rechnet die Suche keine neue PV
              'invest' => ['heating' => 'stay', 'feed_in_ct' => 7.5], 'costs' => [], 'money' => ['mode' => 'own'],
              'search' => $tenant ? ['budget_eur' => 5000, 'tenant' => true, 'allow' => ['plug' => true]]
                  : ['budget_eur' => 30000, 'tenant' => false, 'allow' => ['heat_pump' => true, 'hybrid' => true, 'surface' => true, 'pv' => true, 'battery' => true]]];
        $r = $this->st->compute($b, $today);
        $props = $r['search']['proposals'] ?? [];
        $c = null;
        foreach ($props as $p) if (in_array('fastest', $p['tags'], true)) { $c = $p['choice']; break; }
        $c ??= $props[0]['choice'] ?? null;
        if ($c !== null) $b['invest'] = self::invest($c) + $b['invest'];
        return $b;
    }

    /** lib/werkstatt.js choiceToInvest (ohne Dach). */
    private static function invest(array $c): array
    {
        $o = ['heating' => $c['heating'] ?? 'stay'];
        if ($o['heating'] === 'hybrid') $o['hybrid_mode'] = $c['hybrid_mode'] ?? 'cheapest';
        if (!empty($c['surface_new'])) $o['surface_new'] = $c['surface_new'];
        if (($c['pv_kwp'] ?? 0) > 0) $o['pv_kwp'] = $c['pv_kwp'];
        if (($c['battery_kwh'] ?? 0) > 0) $o['battery_kwh'] = $c['battery_kwh'];
        if (!empty($c['plug'])) $o['plug_kwp'] = 0.8;
        return $o;
    }

    private function lang(string $lang): void
    {
        $this->settings->set(['language' => $lang]);
        $this->i18n->setLocale($lang);
    }

    /** Wert eines Pfads der Antwort; mehrere Pfade mit „+“ werden addiert. */
    private static function at(array $r, string $path): mixed
    {
        $sum = null;
        foreach (explode('+', $path) as $p) {
            $v = $r;
            foreach (explode('.', $p) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) return null; $v = $v[$k]; }
            if (!is_int($v) && !is_float($v)) return null;
            $sum = ($sum ?? 0.0) + (float)$v;
        }
        return $sum;
    }

    /** @return array<int,string> Text je Seite (aus dem PDF gelesen, ohne Fußzeile) */
    private static function pages(array $boxes): array
    {
        $out = [];
        foreach ($boxes as $b) if ($b['kind'] === 'text' && $b['y0'] < 800) $out[$b['page']] = ($out[$b['page']] ?? '') . "\n" . $b['text'];
        return $out;
    }

    /** @return array<int,list<int>> Kapitel → seine Seiten (nach den Lesezeichen) */
    private static function chapterPages(array $log, array $model): array
    {
        $starts = array_values(array_map(fn($b) => $b['page'], array_filter($log['bookmarks'], fn($b) => $b['level'] === 0)));
        $last = max(array_column($log['boxes'], 'page'));
        $out = [];
        foreach ($model['chapters'] as $i => $c) $out[(int)$c['no']] = range($starts[$i], ($starts[$i + 1] ?? $last + 1) - 1);
        return $out;
    }

    private static function token(string $text): string
    {
        return '/(?<![\d.,\x{00A0}\x{202F}-])' . preg_quote($text, '/') . '(?![\d]|[.,]\d)/u';
    }

    /** Ein Bericht in allen Belangen prüfen; liefert Text je Seite. @return array<int,string> */
    private function check(WorkshopReportService $svc, array $model, string $label): array
    {
        $pdf = $svc->render($model);
        $log = $svc->layoutLog();
        self::assertSame([], PdfInspector::structureIssues($pdf), "$label: Dateistruktur");
        self::assertSame([], PdfInspector::boxIssues($log['boxes'], $log['width'], $log['height']), "$label: über den Rand oder übereinander");
        self::assertSame(array_column($model['chapters'], 'title'), array_column(array_filter($log['bookmarks'], fn($b) => $b['level'] === 0), 'title'), "$label: ein Lesezeichen je Kapitel");
        // Text aus dem PDF gelesen (Content-Streams, wie beim Jahresbericht), nicht aus dem Modell
        $read = PdfInspector::textBoxes($pdf);
        self::assertSame(count(array_filter($log['boxes'], fn($b) => $b['kind'] === 'text')), count($read), "$label: jede gesetzte Zeile steht im PDF");
        $all = implode("\n", array_column($read, 'text'));
        self::assertDoesNotMatchRegularExpression('/\b(?:' . implode('|', self::RAW) . ')\.[a-z_]+[A-Za-z_.]*/', $all, "$label: roher Katalogschlüssel");
        foreach (self::FORBIDDEN as $w) self::assertStringNotContainsStringIgnoringCase($w, $all, "$label: „{$w}“ steht im Bericht");
        // keine verklebten Wörter: Stoßen zwei Stücke einer Zeile (fett und normal) mit Buchstabe oder Ziffer aneinander, steht ein Leerzeichen dazwischen
        $lines = [];
        foreach ($read as $b) $lines[$b['page'] . '|' . round($b['y1'], 1)][] = $b;
        foreach ($lines as $list) {
            usort($list, fn($a, $c) => $a['x0'] <=> $c['x0']);
            for ($i = 1; $i < count($list); $i++) {
                [$a, $c] = [$list[$i - 1], $list[$i]];
                if (preg_match('/[\p{L}\p{N}€]$/u', (string)$a['text']) && preg_match('/^[\p{L}\p{N}]/u', (string)$c['text'])) {
                    self::assertGreaterThan(1.5, $c['x0'] - $a['x1'], "$label: „{$a['text']}“ und „{$c['text']}“ kleben aneinander");
                }
            }
        }
        // jeder gesetzte Text kommt in den PDF-Schriften an (CP1252)
        foreach ($log['boxes'] as $b) {
            if ($b['kind'] !== 'text') continue;
            self::assertSame(\Energietracker\Services\Pdf\PdfWriter::normalize((string)$b['text']), iconv('CP1252', 'UTF-8', \Energietracker\Services\Pdf\PdfWriter::toCp1252((string)$b['text'])), "$label: Zeichen verloren in „{$b['text']}“");
        }
        // jeder Betrag als ganzes Wort auf den Seiten seines Kapitels
        $pages = self::pages($read); $of = self::chapterPages($log, $model);
        self::assertCount(1, $of[1], "$label: Kapitel 1 auf einer Seite (Konzept 10)");
        foreach ($model['figures'] as $f) {
            $text = implode("\n", array_map(fn($p) => $pages[$p] ?? '', $of[$f['ch']] ?? []));
            self::assertMatchesRegularExpression(self::token($f['text']), $text, "$label: {$f['key']} „{$f['text']}“ fehlt in Kapitel {$f['ch']}");
        }
        return $pages;
    }

    // ── Dieselben Zahlen, gültiges PDF, alle Sprachen ───────────────────

    /** @return iterable<string,array{string}> */
    public static function houses(): iterable
    {
        yield 'Gas-Haus' => ['eigenheim-klassisch'];
        yield 'Schaufenster' => ['showcase'];
        yield 'Wohnung zur Miete' => ['mieterin'];
        yield 'unordentlicher Haushalt' => ['messy'];
    }

    #[DataProvider('houses')]
    public function testEveryHouseInEveryLanguageShortAndFull(string $house): void
    {
        $today = $this->load($house);
        $body = $this->pageBody($house, $today);
        $svc = $this->report();
        $this->lang('de');
        $model = $svc->model($body, 'full', $today);
        self::assertTrue($model['valid'], $house);
        // v3.15.0 (K3b) — Strom zweimal (Wärmepumpe mit eigenem Vertrag hinter dem Hauptzähler): die zweite Zeile nennt die Wärmepumpe
        if ($house === 'showcase') {
            $two = json_encode($model['chapters'][1]['blocks'], JSON_UNESCAPED_UNICODE);
            self::assertStringContainsString('["Strom (Wärmepumpe)",', $two, 'Schaufenster: die Wärmepumpe genannt');
            self::assertStringContainsString('["Strom",', $two, 'Schaufenster: der Hauptzähler heißt Strom');
        }
        // eine zweite, eigene Rechnung desselben Körpers: jeder Betrag mit Pfad ist ihr Wert
        $answer = $this->st->compute($body, $today);
        foreach ($model['figures'] as $f) {
            if ($f['path'] === null) continue;
            self::assertSame($f['value'], WorkshopReportModel::shownInt(self::at($answer, $f['path'])), "$house: {$f['key']} ({$f['path']})");
        }
        // vollständig: jede Stufe der Treppe (Kapitel 1), jeder Vorschlag (Kapitel 4), Anschaffung und jedes Jahr (Kapitel 5)
        $keys = array_column($model['figures'], 'key');
        foreach ($answer['stairs'] as $s) if ($s['kind'] === 'level') self::assertContains("stairs.{$s['key']}.month", $keys, $house);
        foreach ($answer['search']['proposals'] ?? [] as $i => $p) foreach (['during', 'net', 'plus', 'saving_eur_year'] as $k) self::assertContains("proposal.$i.$k", $keys, $house);
        if (($answer['money']['net_eur'] ?? 0) > 0 && ($answer['money']['reason_code'] ?? null) === null) {
            self::assertContains('money.net_eur', $keys, $house);
            foreach ($answer['money']['years'] as $y) if ($y['year'] > 0) self::assertContains("dry.{$y['year']}", $keys, $house);
        }
        // jeder Betrag auf den Seiten der Kapitel 1, 4 und 5 ist einer der festgehaltenen (deutsch: „1.234 €“)
        $pages = $this->check($svc, $model, "$house de full");
        $log = $svc->layoutLog();
        $of = self::chapterPages($log, $model);
        foreach ([1, 4, 5] as $ch) {
            $known = array_column(array_filter($model['figures'], fn($f) => $f['ch'] === $ch), 'text');
            foreach ($of[$ch] as $p) {
                preg_match_all('/-?\d{1,3}(?:\.\d{3})*\x{00A0}€/u', $pages[$p] ?? '', $m);
                foreach ($m[0] as $tok) self::assertContains($tok, $known, "$house: Betrag „{$tok}“ in Kapitel $ch ohne Beleg");
            }
        }
        // alle sieben Sprachen, kurz und ausführlich, aus derselben Antwort
        foreach ($this->i18n->supported() as $lang) {
            $this->lang($lang);
            foreach (['short', 'full'] as $detail) {
                $m = $svc->modelOf($answer, null, $detail);
                self::assertCount($detail === 'short' ? 5 : 10, $m['chapters'], "$house $lang $detail");
                $this->check($svc, $m, "$house $lang $detail");
            }
        }
    }

    /**
     * Jede Fixture der Stufen (auch Kredit mit Erspartem, E-Auto mit eigener Stufe, Förderung, Kessel, Abzinsung, Wärmepumpe mit
     * PV) als PDF, deutsch, kurz und ausführlich; die mit Wärmepumpe dazu mit der Antwort von K4 (alle sieben Größen aktiv).
     */
    public function testEveryStagesFixtureAsPdf(): void
    {
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        $k4 = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/workshop-report/uncertainty-k4-heat-pump.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach (['answer', 'answer-heat-pump', 'answer-tenant', 'answer-modern', 'answer-messy', 'answer-p14a', 'answer-p14a-lever', 'answer-co2', 'answer-co2-dearer', 'answer-co2-loan', 'answer-co2-pv'] as $name) {
            $f = json_decode((string)file_get_contents(__DIR__ . "/../../fixtures/scenario-stages/$name.json"), true, 512, JSON_THROW_ON_ERROR);
            $unc = $name === 'answer-heat-pump' ? $k4['response'] : null;
            if ($unc !== null) self::assertSame($f['request'], $k4['request'], 'dieselbe Anfrage wie K4');
            foreach (['short', 'full'] as $detail) {
                $m = $svc->modelOf($f['response'], $unc, $detail);
                $this->check($svc, $m, "$name $detail");
                foreach ($m['figures'] as $x) {
                    if ($x['path'] !== null) self::assertSame($x['value'], WorkshopReportModel::shownInt(self::at($f['response'], $x['path'])), "$name: {$x['key']}");
                }
            }
            if ($name === 'answer-heat-pump') {
                $text = json_encode($m['chapters'], JSON_UNESCAPED_UNICODE);
                foreach (['Kredit', 'mit E-Auto', 'Förderung', 'Heutiger Wert, abgezinst', 'Arbeitszahl der Wärmepumpe', 'Zins des Kredits'] as $w) self::assertStringContainsString($w, $text, $w);
                self::assertNotNull($f['response']['money']['rate_eur_month'] ?? null);
                self::assertContains('stairs.invested.rate', array_column($m['figures'], 'key'), 'Rate in der Treppe');
            }
        }
    }

    /** Der Bericht ruft die Rechnung auf, er rechnet nichts nach: dieselbe Antwort, derselbe Inhalt. */
    public function testTheReportUsesTheAnswerOfTheStages(): void
    {
        $today = $this->load('eigenheim-klassisch');
        $body = $this->pageBody('eigenheim-klassisch', $today);
        $this->lang('de');
        $svc = $this->report();
        self::assertSame($svc->modelOf($this->st->compute($body, $today), null, 'full'), $svc->model($body, 'full', $today));
        // die Wahl zählt: ohne Wahl kein Geld, keine Anschaffung
        $none = $svc->model(['invest' => ['heating' => 'stay']] + $body, 'full', $today);
        self::assertNotContains('money.net_eur', array_column($none['figures'], 'key'));
    }

    /**
     * Die Seite zeichnet die Stufen aus dem schnellen Körper (ohne Suche), der Bericht rechnet mit Suche und Wahl in einem
     * Körper: Stufen, Treppe und Geld sind dieselben, für jeden Vorschlag.
     */
    public function testSearchAndChoiceInOneBodyGiveTheNumbersOfThePage(): void
    {
        $today = $this->load('eigenheim-klassisch');
        $body = $this->pageBody('eigenheim-klassisch', $today);
        $r = $this->st->compute($body, $today);
        self::assertGreaterThanOrEqual(2, count($r['search']['proposals']));
        foreach ($r['search']['proposals'] as $p) {
            // die Wahl wie lib/werkstatt.js choiceToInvest, eigene Werte (Vergütung) bleiben
            $both = ['invest' => self::invest($p['choice']) + $body['invest']] + $body;
            $fast = $both; unset($fast['search']);
            $a = $this->st->compute($both, $today); $b = $this->st->compute($fast, $today);
            self::assertNotNull($a['stages']['invested']['eur_year'], 'Stufe 3 rechenbar mit ' . json_encode($p['choice']));
            self::assertNotNull($a['money']['paid_month'] ?? null, 'Geld gerechnet');
            foreach (['stages', 'stairs', 'money', 'steps'] as $k) self::assertSame($b[$k], $a[$k], "$k mit " . json_encode($p['choice']));
            // die Vorschläge hängen nicht an der Wahl: dieselben wie in der Suche der Seite
            self::assertSame($r['search']['proposals'], $a['search']['proposals'], 'Vorschläge mit ' . json_encode($p['choice']));
        }
    }

    /**
     * v3.15.0 (K3b, Befund B1 aus K5) — keine Ausnahme mehr beim Dach: Der eigene Anteil „Dach dämmen“ geht getrennt an die Suche
     * (`search.roof_heat_pct`), Stufe 3 rechnet das Dach nur mit der Wahl. Suche mit Wahl = schneller Körper, mit und ohne Dach.
     */
    public function testTheRoofOfTheSearchStaysOutOfStageThree(): void
    {
        $today = $this->load('eigenheim-klassisch');
        $body = $this->pageBody('eigenheim-klassisch', $today);
        $body['search']['allow']['roof'] = true;
        $body['search']['roof_heat_pct'] = 12.0;
        $body['costs']['roof_eur'] = 9000.0;
        $r = $this->st->compute($body, $today);
        self::assertSame(12.0, $r['inputs']['search']['roof_heat_pct'], 'normalize behält den Anteil der Suche');
        self::assertSame(0.0, $r['inputs']['invest']['roof_heat_pct'], 'Stufe 3 ohne Dach, solange die Wahl keins hat');
        self::assertContains(true, array_map(fn($p) => $p['choice']['roof'], $r['search']['frontier']), 'die Suche rechnet das Dach mit');
        // … mit dem eigenen Anteil (12 %), nicht mit dem Vorschlag der Dämmung: die Kombination „nur Dach“ wie eine einzelne Rechnung damit
        $keys = $r['search']['combo_keys'];
        $only = null;
        foreach ($r['search']['combos'] as $i => $c) { $x = array_combine($keys, $c); if ($x['roof'] && $x['heating'] === 'stay' && $x['pv_kwp'] == 0 && $x['battery_kwh'] == 0) $only = $i; }
        self::assertNotNull($only, 'Kombination nur Dach');
        $one = $this->st->compute(['invest' => ['heating' => 'stay', 'roof_heat_pct' => 12.0, 'feed_in_ct' => 7.5]] + array_diff_key($body, ['search' => 1]), $today);
        self::assertSame($one['money']['saving_eur_year'], $r['search']['points'][$only][1], 'die Suche rechnet das Dach mit dem eigenen Anteil');
        foreach ([false, true] as $roof) {
            $inv = self::invest(['heating' => 'stay', 'pv_kwp' => 5.0]) + ($roof ? ['roof_heat_pct' => 12.0] : []) + $body['invest'];
            $both = ['invest' => $inv] + $body;
            $fast = $both; unset($fast['search']);
            $a = $this->st->compute($both, $today); $b = $this->st->compute($fast, $today);
            foreach (['stages', 'stairs', 'money', 'steps'] as $k) self::assertSame($b[$k], $a[$k], "$k, Dach gewählt: " . json_encode($roof));
        }
        // ohne Anteil der Suche: dieselbe Antwort wie bisher (der Schlüssel fehlt in den Eingaben)
        unset($body['search']['roof_heat_pct']);
        self::assertArrayNotHasKey('roof_heat_pct', $this->st->compute($body, $today)['inputs']['search']);
    }

    // ── Kapitel 6 gegen die Form aus dem Auftrag K4 ───────────────────

    public function testChapterSixWithAndWithoutTheUncertainty(): void
    {
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer.json'), true, 512, JSON_THROW_ON_ERROR);
        // die echte Antwort von K4 für dieselbe Anfrage (Gas-Haus), eine Variante ohne Zahlen dazu (`reason_code`, alles null)
        $k4 = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/workshop-report/uncertainty-k4.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($f['request'], $k4['request'], 'dieselbe Anfrage');
        $u = $k4['response'];
        foreach ($u['variants'] as $i => $v) {
            if ($v['key'] !== 'largest') continue;
            $u['variants'][$i] = ['reason_code' => 'costs_open', 'saving_eur' => array_fill_keys(['p10', 'p25', 'p50', 'p75', 'p90', 'mean', 'err'], null),
                'pays_off' => ['share' => null, 'lo' => null, 'hi' => null], 'paid_year' => ['p50' => null, 'hist' => ['beyond' => 0]], 'month_eur' => ['p10' => null, 'p50' => null, 'p90' => null], 'fan' => []] + $v;
        }
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        $six = fn(array $m) => implode("\n", array_map(fn($b) => json_encode($b, JSON_UNESCAPED_UNICODE), $m['chapters'][5]['blocks']));

        $m = $svc->modelOf($f['response'], $u, 'full');
        self::assertSame('6 Wie sicher ist das?', $m['chapters'][5]['title']);
        $pages = $this->check($svc, $m, 'Kapitel 6');
        // zum Ansehen: `ET_REPORT_OUT=<ordner>` schreibt den Bericht mit Kapitel 6 aus der Fixture
        if (is_dir((string)getenv('ET_REPORT_OUT'))) file_put_contents(getenv('ET_REPORT_OUT') . '/kapitel6-fixture.pdf', $svc->render($m));
        $text = $six($m);
        self::assertStringContainsString('**Eure Wahl** trägt sich in **98 von 100** Fällen.', $text, 'pays_off.share 0,9819');
        // K3b: in der Klammer klein, außer der ersten Bezeichnung (vor der Klammer)
        self::assertStringContainsString('Kleinste Anschaffung (am schnellsten bezahlt)', $text, 'same_as: ein Vorschlag mit zwei Merkmalen in einer Zeile');
        self::assertSame('größte Ersparnis', WorkshopReportModel::lcFirst('Größte Ersparnis'), 'Umlaut am Anfang');
        self::assertStringContainsString('Für die gewählte Technik fehlt ein Preis', $text, 'reason_code: der Grund statt Zahlen');
        self::assertStringContainsString('Strompreis, Änderung im Jahr', $text);
        // K3b (Befund Lead): der Brennstoff nennt die Preisreihe, die K4 nimmt (erste Heizung des Hauses)
        self::assertStringContainsString('Preis für Gas, Änderung im Jahr', $text, 'Gas-Haus: Preisreihe Gas');
        $fw = $u;
        foreach ($fw['dims'] as $i => $d) if ($d['key'] === 'fuel_growth') $fw['dims'][$i]['carrier'] = 'fernwaerme';
        $six6 = $six($svc->modelOf($f['response'], $fw, 'full'));
        self::assertStringContainsString('Preis für Fernwärme, Änderung im Jahr', $six6, 'Fernwärme: ihre Preisreihe');
        self::assertStringNotContainsString('Heizöl und Pellets mit CO2', $six6);
        self::assertStringNotContainsString('Arbeitszahl der Wärmepumpe', $text, 'eine nicht aktive Größe steht nicht in der Liste');
        self::assertStringContainsString('{"t":"fan"', $text, 'Fächer der Variante des Tornados');
        self::assertStringContainsString('{"t":"tornado"', $text);
        self::assertStringContainsString('(Korrelation 0,73)', $text, 'corr: Strom und Brennstoff schwanken gemeinsam');
        self::assertStringContainsString('Der Weg des CO₂-Preises nach 2027.', $text, 'not_included von K4');
        self::assertStringContainsString('× 1,00', $text, 'Vielfaches (lognormal, Mitte 1)');
        $all = implode("\n", $pages);
        foreach (['98 von 100', '8.192', 'Sobol', 'Destatis'] as $w) self::assertStringContainsString($w, $all);

        // K4 nicht rechenbar: der Satz, dazu der Grund
        $bad = $svc->modelOf($f['response'], ['form' => 'stages_uncertainty', 'valid' => false, 'reason_code' => 'no_priced_meter', 'variants' => []], 'full');
        self::assertSame([$this->i18n->t('werkstatt.report.unc.none'), $this->i18n->t('werkstatt.code.no_priced_meter')], array_column($bad['chapters'][5]['blocks'], 'text'));

        // ohne Rechnung: ein Satz, die übrigen Kapitel stehen
        $none = $svc->modelOf($f['response'], null, 'full');
        self::assertCount(10, $none['chapters']);
        if (is_dir((string)getenv('ET_REPORT_OUT'))) file_put_contents(getenv('ET_REPORT_OUT') . '/kapitel6-ohne.pdf', $svc->render($none));
        self::assertSame([['t' => 'p', 'text' => $this->i18n->t('werkstatt.report.unc.none')]], $none['chapters'][5]['blocks']);
        $this->check($svc, $none, 'ohne Kapitel 6');
    }

    /** @return iterable<string,array{string}> */
    public static function answersOfK4(): iterable
    {
        yield 'Gas-Haus, PV und Speicher' => ['uncertainty-k4'];
        yield 'Wärmepumpe, Kredit, E-Auto' => ['uncertainty-k4-heat-pump'];
    }

    /**
     * Kapitel 6 über die Naht, wie `bootstrap.php` sie verdrahtet: Die Funktion bekommt den Körper und den Stichtag und gibt die
     * Antwort von K4. Gibt es `ScenarioUncertainty` (nach dem Zusammenführen mit K4), rechnet hier die echte Rechnung, sonst
     * die Fixture; geprüft wird gegen das, was die Funktion zurückgab, und nur die Form (welche Blöcke, wie viele Zeilen), keine
     * Zahl. Wirft die Rechnung, wird der Test rot (der Bericht selbst schluckt den Fehler und schreibt einen Satz).
     */
    #[DataProvider('answersOfK4')]
    public function testChapterSixTakesAnyAnswerOfK4ThroughTheSeam(string $fixture): void
    {
        $k4 = json_decode((string)file_get_contents(__DIR__ . "/../../fixtures/workshop-report/$fixture.json"), true, 512, JSON_THROW_ON_ERROR);
        $today = $this->load((string)$k4['persona']);
        $this->lang('de');
        $cls = 'Energietracker\\Services\\ScenarioUncertainty';
        $real = class_exists($cls) ? new $cls($this->st, $this->settings, $this->consumption) : null;   // wie bootstrap.php in v3.15
        $calls = []; $u = null; $err = null;
        $svc = $this->report(function (array $b, ?string $d) use ($k4, $real, &$calls, &$u, &$err): ?array {
            $calls[] = [$b, $d];
            try { return $u = ($real !== null ? $real->compute($b, $d) : $k4['response']); }
            catch (\Throwable $e) { $err = $e; throw $e; }
        });
        $m = $svc->model($k4['request'], 'full', $today);
        self::assertNull($err, 'die Rechnung von K4 wirft: ' . ($err?->getMessage() ?? ''));
        self::assertSame([[$k4['request'], $today]], $calls, 'die Naht bekommt Körper und Stichtag, einmal');
        self::assertTrue(is_array($u) && ($u['valid'] ?? false) === true, 'K4 rechnet für diesen Körper');
        $this->check($svc, $m, $fixture);
        $six = $m['chapters'][5]['blocks'];
        $types = array_column($six, 't');
        $vars = array_values(array_filter($u['variants'], fn($v) => empty($v['same_as'])));
        $main = null;
        foreach ($u['variants'] as $v) if ($main === null && empty($v['same_as']) && ($v['reason_code'] ?? null) === null) $main = $v;
        foreach ($u['variants'] as $v) if (($v['key'] ?? '') === 'chosen' && ($v['reason_code'] ?? null) === null) $main = $v;
        self::assertMatchesRegularExpression('/^\*\*.+\*\* trägt sich in \*\*\d{1,3} von 100\*\* Fällen\.$/u', $six[1]['text'] ?? '', 'Satz zur Sicherheit');
        $table = array_values(array_filter($six, fn($b) => $b['t'] === 'table'));
        self::assertCount(count($vars), $table[0]['rows'], 'eine Zeile je Variante, `same_as` in derselben Zeile');
        $for = null;
        foreach ($u['variants'] as $v) if (($v['key'] ?? '') === ($u['tornado_for'] ?? '')) $for = $v;
        self::assertSame(count(($for ?? $main)['fan'] ?? []) >= 2, in_array('fan', $types, true), 'Fächer der Variante des Tornados');
        $tor = array_values(array_filter($six, fn($b) => $b['t'] === 'tornado'));
        // K3b (Lead F5 A): ein Balken je Größe mit Wirkung (wie die Seite, lib/werkstatt-sure.js), die übrigen in einem Satz darunter
        $moving = array_values(array_filter($u['tornado'], fn($x) => abs((float)$x['span_eur']) >= WorkshopReportModel::TORNADO_MIN_EUR));
        $idle = count($u['tornado']) - count($moving);
        self::assertCount(count($moving), $tor[0]['bars'] ?? [], 'je Größe mit Wirkung ein Balken');
        $idleText = array_values(array_filter($six, fn($b) => $b['t'] === 'p' && str_starts_with($b['text'], 'Ändert bei dieser Wahl nichts')));
        self::assertCount($idle > 0 ? 1 : 0, $idleText, 'Größen ohne Wirkung in einem Satz');
        self::assertCount(count(array_filter($u['dims'], fn($d) => ($d['active'] ?? true) !== false)), $table[2]['rows'] ?? [], 'je aktive Größe eine Zeile');
        $lists = array_values(array_filter($six, fn($b) => $b['t'] === 'list'));
        self::assertCount(count(array_unique($u['not_included'])), end($lists)['items'] ?? [], 'was die Rechnung nicht kennt');
        self::assertStringContainsString($this->i18n->number((float)$u['n'], 0), end($six)['text'], 'Methode mit n');
        // Kapitel 6 mit dieser Antwort in allen sieben Sprachen gesetzt (Rand, Schlüssel, CP1252, Tornado ohne Abschneiden)
        $r = $this->st->compute($k4['request'], $today);
        foreach ($this->i18n->supported() as $lang) {
            $this->lang($lang);
            $ml = $svc->modelOf($r, $u, 'full');
            $tor = array_values(array_filter($ml['chapters'][5]['blocks'], fn($b) => $b['t'] === 'tornado'));
            self::assertCount(count($moving), $tor[0]['bars'] ?? [], "$fixture $lang: Tornado");
            $this->check($svc, $ml, "$fixture $lang");
        }
    }

    /**
     * v3.15.0 (K3b, Auftrag 4) — „Bezahlt“ wie die Seite: im ersten Monat bezahlt (Kredit ohne Erspartes) nie „sofort“, sondern „ab dem
     * ersten Monat günstiger“; sonst „nach …“; in Kapitel 6 das erste Jahr „im ersten Jahr“ statt „nach 0 Jahren“.
     */
    public function testPaidNeverSaysImmediately(): void
    {
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer.json'), true, 512, JSON_THROW_ON_ERROR);
        $k4 = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/workshop-report/uncertainty-k4.json'), true, 512, JSON_THROW_ON_ERROR);
        $r = $f['response'];
        self::assertNotEmpty($r['search']['proposals']);
        $r['search']['proposals'][0] = ['paid_month' => 1, 'paid_years' => 0, 'paid_rest_months' => 0] + $r['search']['proposals'][0];
        $u = $k4['response'];
        foreach ($u['variants'] as $i => $v) if (($v['key'] ?? '') === 'chosen') $u['variants'][$i]['paid_year']['p50'] = 0;
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        $m = $svc->modelOf($r, $u, 'full');
        $four = json_encode($m['chapters'][3]['blocks'], JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('"ab dem ersten Monat günstiger"', $four, 'Vorschlag im ersten Monat bezahlt');
        self::assertMatchesRegularExpression('/"nach \d+ Jahren?( und \d+ Monaten?)?"/u', $four, 'die übrigen „nach …“');
        self::assertStringNotContainsString('"sofort"', $four);
        self::assertStringContainsString('"im ersten Jahr"', json_encode($m['chapters'][5]['blocks'], JSON_UNESCAPED_UNICODE), 'Kapitel 6: erstes Jahr');
        self::assertStringNotContainsString('"0 Jahren"', json_encode($m['chapters'][5]['blocks'], JSON_UNESCAPED_UNICODE));
        $this->check($svc, $m, 'bezahlt im ersten Monat');
    }

    /**
     * v3.15.0 (K3b, Lead F4 A) — Kapitel 5 bei „nichts investiert“ wie die Seite: „Unser Monat“ mit Heute und Nach dem Sparen (Betrag
     * der Stufe 2, Satz „Ihr investiert nichts …“ darüber); ohne Wirkung des Sparens nur Heute.
     */
    public function testChapterFiveWithoutInvestmentShowsTheSavedMonth(): void
    {
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer.json'), true, 512, JSON_THROW_ON_ERROR);
        $r = $f['response'];
        $r['money'] = null; $r['search'] = null;
        $r['stairs'] = array_values(array_filter($r['stairs'], fn($s) => !($s['kind'] === 'level' && $s['key'] === 'invested') && ($s['stage'] ?? null) !== 'invested'));
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        $m = $svc->modelOf($r, null, 'short');
        $bars = array_values(array_filter($m['chapters'][4]['blocks'], fn($b) => $b['t'] === 'bars'));
        self::assertSame(['Heute', 'Nach dem Sparen'], array_column($bars[0]['rows'] ?? [], 'label'));
        self::assertSame([365.0, 319.0], array_column($bars[0]['rows'], 'value'), 'Beträge der Treppe');
        self::assertContains('result.saved', array_column($m['figures'], 'key'));
        $this->check($svc, $m, 'nichts investiert');
        // Sparen ändert nichts: nur Heute
        foreach ($r['stairs'] as $i => $s) if ($s['kind'] === 'level' && $s['key'] === 'saved') $r['stairs'][$i]['eur_month'] = 365;
        $bars = array_values(array_filter($svc->modelOf($r, null, 'short')['chapters'][4]['blocks'], fn($b) => $b['t'] === 'bars'));
        self::assertSame(['Heute'], array_column($bars[0]['rows'] ?? [], 'label'));
    }

    /**
     * v3.15.0 (wkf, L-WKF1) — der Bericht sagt dasselbe wie die Seite: Hinweise mit einer Anzahl in der Mehrzahl der Zahl („1 Monat
     * ist“, „3 Monate sind“, vorher „1 Monate“) und „1 Grad weniger spart“ je Energie mit ihrem Namen (vorher derselbe Name je Zeile).
     */
    public function testCountedHintsAndTheRoomEffectPerEnergyReadAsOnThePage(): void
    {
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer.json'), true, 512, JSON_THROW_ON_ERROR);
        $r = $f['response'];
        $r['warnings'] = [['code' => 'interpolated', 'carrier' => 'gas', 'months' => 1], ['code' => 'interpolated', 'carrier' => 'strom', 'months' => 3],
            ['code' => 'pv_interpolated', 'months' => 1], ['code' => 'model_filled', 'months' => 1], ['code' => 'heating_rod', 'kwh' => 40, 'count' => 1]];
        $room = array_values(array_filter($r['values'], fn($v) => ($v['key'] ?? null) === 'room_effect_pct'));
        self::assertNotEmpty($room, 'Fixture mit „1 Grad weniger“');
        $other = $room[0];
        $other['detail']['carrier'] = $room[0]['detail']['carrier'] === 'strom' ? 'gas' : 'strom';
        $r['values'][] = $other;
        $this->services();
        foreach (['de' => ['1 Monat ist zwischen zwei Ablesungen geschätzt', '3 Monate sind zwischen zwei Ablesungen geschätzt', 'PV-Anlage: 1 Monat ist',
                           'fehlt 1 Monat, er kommt', 'an rund 1 Tag im Jahr'], 'en' => ['1 month is estimated', '3 months are estimated', 'on about 1 day a year']] as $lang => $want) {
            $this->lang($lang);
            $text = json_encode($this->report()->modelOf($r, null, 'full')['chapters'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            foreach ($want as $w) self::assertStringContainsString($w, $text, "$lang: $w");
            self::assertDoesNotMatchRegularExpression('/(^|[^\d.])1 (Monate|months|Tagen|days)\b/u', $text, "$lang: Mehrzahl an der 1");
            $label = $this->i18n->t('werkstatt.value.room_effect_pct');
            preg_match_all('/"([^"]+): ' . preg_quote($label, '/') . '"/u', $text, $m);
            self::assertCount(2, array_unique($m[1]), "$lang: „1 Grad weniger“ je Energie mit Namen");
            self::assertStringNotContainsString('"' . $label . '"', $text, "$lang: kein Name ohne Energie");
        }
    }

    /**
     * v3.15.0 (K3b, Auftrag 1a) — eigene Streuungen der Seite (`uncertainty.sd` im Körper des Berichts, lib/werkstatt.js reportBody)
     * kommen über die Naht bei K4 an; die Stufen rechnen mit demselben Körper unverändert.
     */
    public function testOwnSpreadsReachChapterSix(): void
    {
        $today = $this->load('eigenheim-klassisch');
        $body = $this->pageBody('eigenheim-klassisch', $today);
        $this->lang('de');
        $seen = [];
        $svc = $this->report(function (array $b, ?string $d) use (&$seen): ?array { $seen[] = $b['uncertainty'] ?? null; return null; });
        $with = ['uncertainty' => ['sd' => ['jaz' => 0.3, 'heat' => 12.0]]] + $body;
        $a = $svc->model($with, 'full', $today);
        $b = $svc->model($body, 'full', $today);
        self::assertSame([['sd' => ['jaz' => 0.3, 'heat' => 12.0]], null], $seen, 'die Naht bekommt die eigenen Streuungen');
        self::assertSame(array_slice($b['chapters'], 0, 5), array_slice($a['chapters'], 0, 5), 'Kapitel 1 bis 5 hängen nicht an den Streuungen');
    }

    /** Wirft die Rechnung von K4, entsteht der Bericht trotzdem, Kapitel 6 sagt es in einem Satz. */
    public function testAFailingUncertaintyDoesNotStopTheReport(): void
    {
        $today = $this->load('eigenheim-klassisch');
        $body = $this->pageBody('eigenheim-klassisch', $today);
        $this->lang('de');
        $calls = 0;
        $m = $this->report(function (array $b, ?string $d) use (&$calls, $body, $today): ?array { $calls++; self::assertSame([$body, $today], [$b, $d]); throw new \RuntimeException('kaputt'); })->model($body, 'full', $today);
        self::assertSame(1, $calls);
        self::assertSame($this->i18n->t('werkstatt.report.unc.none'), $m['chapters'][5]['blocks'][0]['text']);
        // kurz: die Rechnung von K4 wird gar nicht erst gerufen
        $this->report(function () use (&$calls): ?array { $calls++; return null; })->model($body, 'short', $today);
        self::assertSame(1, $calls);
    }

    // ── Ränder ──────────────────────────────────────────────────────────

    /** Nicht rechenbar, ohne Geld, ohne Suche, ohne Heizung, unbekannte Schlüssel: der Grund steht da, nie ein roher Schlüssel, nie 0 €. */
    public function testEdgesStayHonest(): void
    {
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        // nicht rechenbar: nur Kapitel 1 mit dem Grund
        $m = $svc->modelOf(['form' => 'stages', 'valid' => false, 'reason_code' => 'no_priced_meter', 'as_of' => self::TODAY, 'inputs' => [], 'uncounted' => [], 'warnings' => []], null, 'full');
        self::assertCount(1, $m['chapters']);
        $this->check($svc, $m, 'nicht rechenbar');
        self::assertStringContainsString($this->i18n->t('werkstatt.code.no_priced_meter'), json_encode($m['chapters'][0]['blocks'], JSON_UNESCAPED_UNICODE));

        // „Was bringt jeder weitere Euro?“ wie die Seite: die Karte, sobald die Suche Punkte hat; die Tabelle nur mit Linie
        $g = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $blocks = fn(array $r) => array_column($svc->modelOf($r, null, 'full')['chapters'][3]['blocks'], 't');
        $front = fn(array $r) => in_array($this->i18n->t('werkstatt.x.frontier'), array_column($svc->modelOf($r, null, 'full')['chapters'][3]['blocks'], 'text'), true);
        self::assertContains('scatter', $blocks($g));
        $one = $g; $one['search']['frontier'] = array_slice($g['search']['frontier'], 0, 1);
        self::assertContains('scatter', $blocks($one), 'ein Punkt auf der Linie: die Seite zeigt die Karte');
        $this->check($svc, $svc->modelOf($one, null, 'full'), 'Linie aus einem Punkt');
        $none = $g; $none['search']['points'] = [];
        self::assertFalse($front($none), 'ohne Punkte keine Karte, auch nicht die Überschrift');
        self::assertNotContains('scatter', $blocks($none));
        $lone = $g; $lone['search']['points'] = array_slice($g['search']['points'], 0, 1); $lone['search']['frontier'] = [];
        self::assertContains('scatter', $blocks($lone), 'ein Punkt ohne Linie bekommt sein Bild');
        // gezeichnet: mit dem Bild entstehen mehr Formen als ohne den Block
        $mLone = $svc->modelOf($lone, null, 'full');
        $this->check($svc, $mLone, 'ein Punkt ohne Linie');
        $shapes = function (array $m) use ($svc): int { $svc->render($m); return count(array_filter($svc->layoutLog()['boxes'], fn($b) => $b['kind'] === 'shape')); };
        $noPic = $mLone; $noPic['chapters'][3]['blocks'] = array_values(array_filter($mLone['chapters'][3]['blocks'], fn($b) => $b['t'] !== 'scatter'));
        self::assertGreaterThan($shapes($noPic), $shapes($mLone), 'das Bild mit einem Punkt ist gezeichnet');

        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-tenant.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        self::assertNull($f['heating'], 'Mietwohnung ohne Heizung mit Brennstoff');
        // ohne Suche und ohne Anschaffung
        $plain = ['search' => null, 'money' => null] + $f;
        $plain['stairs'] = array_values(array_filter($f['stairs'], fn($s) => $s['stage'] !== 'invested' || ($s['kind'] === 'level')));
        $m = $svc->modelOf($plain, null, 'full');
        $this->check($svc, $m, 'ohne Suche, ohne Geld');
        $four = json_encode($m['chapters'][3]['blocks'], JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString($this->i18n->t('werkstatt.report.invest.noSearch'), $four);
        self::assertSame([], array_values(array_filter(array_column($m['figures'], 'key'), fn($k) => str_starts_with($k, 'money.'))), 'ohne Geld kein Betrag der Anschaffung');
        self::assertStringContainsString($this->i18n->t('werkstatt.result.nothing'), json_encode($m['chapters'][4]['blocks'], JSON_UNESCAPED_UNICODE));
        // unbekannte Schlüssel der Rechnung (neue Hebel, Werte, Codes): ein allgemeiner Satz
        $odd = $f;
        $odd['warnings'][] = ['code' => 'ganz_neu', 'carrier' => 'strom'];
        $odd['stairs'][] = ['key' => 'neuer_hebel', 'kind' => 'step', 'stage' => 'saved', 'eur_month' => -3, 'eur_year' => -36.0];
        $odd['values'][] = ['key' => 'neuer_wert', 'value' => 1.5, 'used' => 1.5, 'unit' => 'factor', 'origin' => 'assumption'];
        $odd['not_included'][] = 'neues_ding';
        $odd['search']['excluded'][] = ['key' => 'neue_technik', 'reason_code' => 'neuer_grund'];
        $m = $svc->modelOf($odd, null, 'full');
        $text = json_encode($m['chapters'], JSON_UNESCAPED_UNICODE);
        foreach (['werkstatt.report.codeOther', 'werkstatt.report.stepOther', 'werkstatt.report.valueOther', 'werkstatt.notIncluded.other'] as $k) self::assertStringContainsString($this->i18n->t($k), $text, $k);
        foreach (['ganz_neu', 'neuer_hebel', 'neuer_wert', 'neues_ding', 'neue_technik', 'neuer_grund'] as $k) self::assertStringNotContainsString($k, $text);
        $this->check($svc, $m, 'unbekannte Schlüssel');
    }

    /**
     * v3.15.1 (#148) — jeder Schritt der Stufe 3 und jeder Posten der Anschaffung heißt im Bericht wie auf der Seite; „Weitere
     * Änderung“ bleibt unbekannten Schlüsseln. Der Hebel „§ 14a anmelden“ (Stufe 2) behält seinen Namen, der Umbau hat seinen eigenen.
     */
    public function testEveryStepAndEveryPurchaseHasItsName(): void
    {
        $this->services();
        $svc = $this->report();
        $r = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-p14a.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $r['money']['items'][] = ['key' => 'disconnect', 'eur' => 400.0];
        foreach ($r['steps'] as &$s) if ($s['key'] === 'net') $s['values']['items'][] = ['key' => 'disconnect', 'eur' => 400.0];
        unset($s);
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $this->lang($lang);
            $text = json_encode($svc->modelOf($r, null, 'full')['chapters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            self::assertStringContainsString('3 ' . $this->i18n->t('werkstatt.stage.3') . ': ' . $this->i18n->t('werkstatt.x.way3.heating'), $text, "$lang: Schritt der neuen Heizung");
            foreach (['werkstatt.p14a.stepNew', 'werkstatt.value.disconnect_eur', 'werkstatt.value.p14a_install_eur'] as $k) self::assertStringContainsString($this->i18n->t($k), $text, "$lang: $k");
            self::assertStringNotContainsString($this->i18n->t('werkstatt.report.stepOther'), $text, "$lang: kein allgemeiner Name");
        }
        $this->lang('de');
        $lever = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-p14a-lever.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $text = json_encode($svc->modelOf($lever, null, 'full')['chapters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('2 ' . $this->i18n->t('werkstatt.stage.2') . ': ' . $this->i18n->t('werkstatt.lever.p14a.title'), $text, 'der Hebel heißt wie in Stufe 2');
        self::assertStringNotContainsString($this->i18n->t('werkstatt.value.p14a_install_eur') . '"', json_encode($svc->modelOf($lever, null, 'full')['chapters'][2], JSON_UNESCAPED_UNICODE), 'Kapitel „Sofort sparen“ ohne Umbau');
    }

    /** Fußzeile jeder Seite: Name, „Beispielhaushalt“ (Markierung) oder der Ort, Datum der Rechnung (Lead, F1 A). */
    public function testFooterNamesTheSampleHouseholdAndTheDate(): void
    {
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        $footers = function (array $m) use ($svc): array {
            $svc->render($m);
            $log = $svc->layoutLog();
            $out = [];
            foreach ($log['boxes'] as $b) if ($b['kind'] === 'text' && $b['y0'] > 800 && !str_starts_with((string)$b['text'], 'Seite')) $out[$b['page']] = $b['text'];
            return $out;
        };
        $this->settings->set(['location_name' => 'Musterstadt']);
        $plain = $footers($svc->modelOf($f, null, 'full'));
        self::assertGreaterThan(8, count($plain));
        self::assertSame(['Bericht der Werkstatt · Musterstadt · 10.06.2026'], array_values(array_unique($plain)));
        $s = $this->store->read('settings.json', []);
        $s['demo_household'] = ['persona' => 'eigenheim-klassisch', 'loaded_at' => '2026-06-01T10:00:00+02:00', 'snapshot' => null];
        $this->store->write('settings.json', $s);
        $sample = $footers($svc->modelOf($f, null, 'full'));
        self::assertSame(count($plain), count($sample));
        self::assertSame(['Bericht der Werkstatt · Beispielhaushalt · 10.06.2026'], array_values(array_unique($sample)), 'jede Seite');
    }

    // ── Rechenweg (Kapitel 7) von Hand ───────────────────────────────

    /**
     * Zwei Formeln aus Kapitel 7, mit getippten Zahlen nachgerechnet (Gas-Haus, Fixture `answer.json`): eine Zeile der Treppe
     * (Menge × Preis + Grundpreis) und die Anschaffung (Posten − Förderung − Kessel).
     */
    public function testTwoFormulasOfChapterSevenByHand(): void
    {
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $this->services();
        $this->lang('de');
        $m = $this->report()->modelOf($f, null, 'full');
        $seven = json_encode($m['chapters'][6]['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // „Räume kühler“, Gas: 16.770,7 kWh × 9,4 ct + 155 € = 1.731,25 € vorher (getippt aus der Fixture, Zeile von Hand)
        $l = $f['steps'][0]['values']['lines'][0];
        self::assertSame(['room', 'gas'], [$f['steps'][0]['key'], $l['carrier']]);
        self::assertEqualsWithDelta($l['eur_before'], $l['qty_before'] * $l['ct_before'] / 100 + $l['fixed_before'], 0.01, 'Zeile vorher geht auf');
        self::assertEqualsWithDelta($l['eur_after'], $l['qty_after'] * $l['ct_after'] / 100 + $l['fixed_after'], 0.01, 'Zeile nachher geht auf');
        $line = sprintf('%s kWh × %s ct/kWh + %s = %s', number_format($l['qty_before'], 1, ',', '.'), number_format($l['ct_before'], 2, ',', '.'),
            number_format($l['fixed_before'], 2, ',', '.') . "\u{00A0}€", number_format($l['eur_before'], 2, ',', '.') . "\u{00A0}€");
        self::assertStringContainsString($line, $seven);
        // Anschaffung: 7.500 € + 3.000 € − 0 € − 0 € = 10.500 €
        self::assertStringContainsString("PV-Anlage 7.500,00\u{00A0}€ + Speicher 3.000,00\u{00A0}€ − Förderung 0,00\u{00A0}€ − Kessel, den ihr nicht braucht, 0,00\u{00A0}€ = **10.500,00\u{00A0}€**", $seven);
        self::assertSame(10500.0, 7500.0 + 3000.0 - 0.0 - 0.0);
    }

    /**
     * v3.15.0 — Modul 1 gilt je Zählpunkt (Marktlokation, Festlegung BK8-22/010-A Rn. 90), nicht je Hausanschluss (Rn. 103
     * verwirft genau diese Lesart). Rechnung (WorkshopPara14a: ein Gerät mit eigenem Zählpunkt bekommt Modul 1 dort neu), Satz
     * im Bericht und Doku sagen dasselbe, in jeder Sprache.
     */
    public function testModule1AppliesOncePerMeteringPointNotPerConnection(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['de' => '/je Zählpunkt/', 'en' => '/per metering point/'] as $lang => $want) {
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            $text = (string)$cat['werkstatt']['report']['way']['p14aShared'];
            self::assertMatchesRegularExpression($want, $text, "$lang: Bericht");
            self::assertDoesNotMatchRegularExpression('/Hausanschluss|grid connection/', $text, "$lang: Bericht");
        }
        foreach (['fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true);
            self::assertDoesNotMatchRegularExpression('/raccordement|allacciamento|acometida|ligação à rede|aansluiting/',
                (string)$cat['werkstatt']['report']['way']['p14aShared'], "$lang: Bericht");
        }
        foreach (['docs/verstehen/02-strom.md', 'docs/anleitungen/was-waere-wenn.md'] as $f) {
            $md = (string)file_get_contents("$root/$f");
            self::assertStringContainsString('Zählpunkt', $md, $f);
            self::assertDoesNotMatchRegularExpression('/Modul 1 zählt je Hausanschluss/', $md, $f);
        }
        foreach (['docs/en/verstehen/02-strom.md', 'docs/en/anleitungen/was-waere-wenn.md'] as $f) {
            self::assertDoesNotMatchRegularExpression('/once per grid\s+connection/', (string)file_get_contents("$root/$f"), $f);
        }
    }

    /**
     * v3.15.0 (W4) — § 14a im Bericht mit denselben Zahlen wie die Seite: Schritt „§ 14a anmelden“ in Kapitel 3 (Betrag der
     * Treppe), der Posten § 14a in den Monatstabellen, der Rechenweg in Kapitel 7 (Sätze aus `steps[].values.p14a`).
     *   „Eigenheim modern“, Wallbox: Modul 1 = 80,00 € + 750 kWh × 9,653 ct/kWh = 152,40 € (Vertrag der Wärmepumpe 152,40 €)
     *   Gas-Haus, neue Wärmepumpe mit E-Auto: Modul 1 nur einmal (E-Auto), die Wärmepumpe mit Umbau Modul 2
     */
    public function testParagraph14aInTheReportLikeOnThePage(): void
    {
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-p14a-lever.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $m = $svc->modelOf($f, null, 'full');
        $step = array_values(array_filter($f['stairs'], fn($s) => $s['kind'] === 'step' && $s['key'] === 'p14a'))[0];
        self::assertSame(-152.4, $step['eur_year']);
        $ch = array_column($m['chapters'], null, 'key');
        $three = json_encode($ch['saving']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $row = array_values(array_filter(array_merge(...array_map(fn($b) => $b['rows'] ?? [], $ch['saving']['blocks'])), fn($r) => ($r[0] ?? '') === '§ 14a anmelden'))[0];
        self::assertSame('Wallbox: Modul 1', $row[1]);
        self::assertStringContainsString('152', $row[3], 'derselbe Betrag wie die Treppe');
        $seven = json_encode($ch['way']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString("Wallbox: Modul 1 = 80,00\u{00A0}€ + 750 kWh × 9,653 ct/kWh = 152,40\u{00A0}€ im Jahr", $seven);
        // woher der Netz-Arbeitspreis kommt (Lead F6): der Vertrag der Wärmepumpe mit Modul 1
        self::assertStringContainsString('Netz-Arbeitspreis 9,653 ct/kWh: aus dem Modul-1-Betrag des Vertrags „Nordring Wärme 24“ am Zähler „Wärmepumpe“ zurückgerechnet', $seven);
        // Lead Runde 2 A: Modul 1 an einem kleinen eigenen Zählpunkt mit dem Satz der Karte (die Rechnung dazu:
        // WorkshopPara14aStagesTest::testModule1FloorAtASmallOwnPointLikeTheCard, Schaufenster)
        $fl = $f;
        foreach ($fl['steps'] as &$s) if ($s['key'] === 'p14a') foreach ($s['values']['p14a'] as &$d) $d['flags'] = ['without_grid_base_price', 'module1_floor_possible'];
        unset($s, $d);
        $wayFl = json_encode(array_column($svc->modelOf($fl, null, 'full')['chapters'], null, 'key')['way']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString("Modul 1 senkt das Netzentgelt eines Zählpunkts nicht unter 0\u{00A0}€", str_replace(' €', "\u{00A0}€", $wayFl));
        self::assertStringNotContainsString('nicht unter 0', $seven, 'ohne den Hinweis kein Satz');
        // Lead W4 Runde 2: dynamischer Tarif nur für das Gerät unter „nicht enthalten“
        self::assertStringContainsString('Dynamischer Tarif nur für das Gerät (§ 14a, BK8-22/010-A Rn. 118)', json_encode($ch['values']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        self::assertStringContainsString('§ 14a (Netzentgelt)', json_encode($ch['appendix']['blocks'] ?? [], JSON_UNESCAPED_UNICODE), 'Posten in den Monatstabellen');
        self::assertStringNotContainsString('strom_p14a', json_encode($m['chapters'], JSON_UNESCAPED_UNICODE), 'kein roher Schlüssel');
        // neue Wärmepumpe: Schritt der Stufe 3 und Rechenweg je Gerät aus der Antwort
        $g = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-p14a.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $seven = json_encode(array_column($svc->modelOf($g, null, 'full')['chapters'], null, 'key')['way']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ev = array_values(array_filter($g['p14a']['reference']['devices'], fn($d) => $d['kind'] === 'ev'))[0];
        self::assertSame(['module1', 151.4], [$ev['module'], $ev['amount_eur']]);
        self::assertStringContainsString("Neue Wallbox: Modul 1 = 80,00\u{00A0}€ + 750 kWh × 9,520 ct/kWh = 151,40\u{00A0}€ im Jahr", $seven);
        self::assertStringContainsString('Netz-Arbeitspreis 9,520 ct/kWh: von euch eingetragen.', $seven);
        $hp = array_values(array_filter($g['p14a']['invested']['devices'], fn($d) => $d['kind'] === 'heat_pump'))[0];
        if ($hp['module'] === 'module2') {
            self::assertStringContainsString('Neue Wärmepumpe: Modul 2 = (', $seven);
            self::assertStringContainsString(number_format($hp['amount_eur'], 2, ',', '.') . "\u{00A0}€ im Jahr", $seven);
            self::assertStringContainsString('Wärmepumpe', json_encode(array_column($svc->modelOf($g, null, 'full')['chapters'], null, 'key')['way']['blocks'], JSON_UNESCAPED_UNICODE));
        } else {
            // v3.15.0 — je Zählpunkt (Marktlokation, BK8-22/010-A Rn. 90), nicht je Hausanschluss (Rn. 103 verwirft das)
            self::assertStringContainsString('Neue Wärmepumpe: Modul 1 gilt je Zählpunkt nur einmal und ist am Haushaltszähler schon gezählt', $seven);
            self::assertStringNotContainsString('Hausanschluss', $seven);
        }
        // beide Fixtures als PDF in allen sieben Sprachen, kurz und ausführlich (Zeichen, Ränder, keine rohen Schlüssel)
        foreach ($this->i18n->supported() as $lang) {
            $this->lang($lang);
            foreach (['short', 'full'] as $detail) foreach (['p14a' => $g, 'p14a-lever' => $f] as $n => $resp) $this->check($svc, $svc->modelOf($resp, null, $detail), "$n $lang $detail");
        }
    }

    /**
     * v3.15.0 (co2w, E90, Auftrag 4, Lead F1) — CO₂-Preis ab einem Jahr im Bericht mit den Zahlen der Seite: Kapitel 5 „davon
     * CO₂-Preis ab 2028 (150 €/t): +308 € im Jahr“ ohne und mit der Investition, Kapitel 7 eine Zeile je Jahr ab dem Szenario (die
     * Beträge von `money.years`), Kapitel 6 nennt den Wert unter „nicht enthalten“, Kapitel 8 Wert und Herkunft. Ohne Eintrag fehlen
     * die Zeilen, und Kapitel 8 nennt, womit die App weiterrechnet.
     */
    public function testTheCo2ScenarioInTheReportLikeOnThePage(): void
    {
        $this->services();
        $this->lang('de');
        $svc = $this->report();
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-co2.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $c = $f['money']['co2'];
        self::assertSame([150, 2028], [(int)$c['eur_t'], $c['from']]);
        $unc = ['valid' => false, 'reason_code' => 'not_computable', 'not_included' => ['co2_path_after_2027'], 'co2_scenario' => ['eur_t' => 150.0, 'from' => 2028]];
        $m = $svc->modelOf($f, null, 'full');
        $ch = array_column($m['chapters'], null, 'key');
        $five = json_encode($ch['money']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ref = WorkshopReportModel::shownInt($c['reference_eur_year']);
        self::assertGreaterThan(0, $ref);
        self::assertStringContainsString("Ohne Investition: davon CO₂-Preis ab 2028 (150\u{00A0}€/t)", $five);
        self::assertStringContainsString('+' . number_format($ref, 0, ',', '.') . "\u{00A0}€ im Jahr", $five);
        self::assertStringContainsString("Mit Investition: davon CO₂-Preis ab 2028 (150\u{00A0}€/t)", $five);
        self::assertStringContainsString("\"0\u{00A0}€ im Jahr\"", $five, 'die Wärmepumpe verbrennt kein Gas');
        // Kapitel 7: eine Zeile je Jahr ab dem ersten mit Aufschlag bis zum Ende des Zeitraums, Beträge von money.years
        $seven = json_encode($ch['way']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('Geld: der CO₂-Preis im Szenario', $seven);
        $lines = array_column($f['steps'], null, 'key')['co2']['values']['lines'];
        $years = array_column($f['money']['years'], null, 'year');
        foreach ($lines as $l) {
            self::assertStringContainsString('Jahr ' . $l['year'] . ': Gas ' . $l['parts'][0]['cal_year'], $seven);
            self::assertStringContainsString('Aufschlag **' . number_format($years[$l['year']]['co2_reference_eur'], 2, ',', '.') . "\u{00A0}€** ohne", $seven);
        }
        self::assertSame(count(array_filter($f['money']['years'], fn($y) => $y['co2_reference_eur'] > 0.005)), count($lines));
        self::assertStringContainsString('× 1,835 ct/kWh', $seven);
        // „wann es sich trägt“ nennt, dass die Ersparnis ab 2028 um den Unterschied der Aufschläge wächst
        self::assertStringContainsString('Ab 2028 wächst die Ersparnis um den Unterschied der CO₂-Aufschläge oben.', $seven);
        // Kapitel 8: Wert und Herkunft (eigener Wert), das Jahr ohne Tausenderpunkt
        $eight = json_encode($ch['values']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('["CO₂-Preis im Szenario","150 €/t","eigener Wert",""]', $eight);
        self::assertStringContainsString('["Szenario ab Jahr","2028","eigener Wert",""]', $eight);
        // Kapitel 6: der Weg des CO₂-Preises mit dem eingetragenen Wert, ohne Streuung
        $u = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/workshop-report/uncertainty-k4-heat-pump.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $six = json_encode(array_column($svc->modelOf($f, $u + ['co2_scenario' => ['eur_t' => 150.0, 'from' => 2028]], 'full')['chapters'], null, 'key')['uncertainty']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString("Der Weg des CO₂-Preises nach 2027: gerechnet mit 150\u{00A0}€/t ab 2028, ohne Streuung.", $six);
        $six0 = json_encode(array_column($svc->modelOf($f, $u, 'full')['chapters'], null, 'key')['uncertainty']['blocks'], JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Der Weg des CO₂-Preises nach 2027.', $six0);
        unset($unc);
        // ohne Eintrag: keine Zeile in 5 und 7, Kapitel 8 sagt, womit die App weiterrechnet
        $g = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-heat-pump.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
        $n = array_column($svc->modelOf($g, null, 'full')['chapters'], null, 'key');
        self::assertStringNotContainsString('davon CO₂-Preis', json_encode($n['money']['blocks'], JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString('CO₂-Preis im Szenario', json_encode($n['way']['blocks'], JSON_UNESCAPED_UNICODE));
        self::assertStringContainsString('Ohne Eintrag rechnet die App ab 2028 mit dem zuletzt veröffentlichten Preis weiter (65 €/t).', json_encode($n['values']['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        // alle sieben Sprachen, kurz und ausführlich (Zeichen, Ränder, keine rohen Schlüssel)
        foreach ($this->i18n->supported() as $lang) {
            $this->lang($lang);
            foreach (['short', 'full'] as $detail) $this->check($svc, $svc->modelOf($f, $u + ['co2_scenario' => ['eur_t' => 150.0, 'from' => 2028]], $detail), "co2 $lang $detail");
        }
    }

    /**
     * v3.15.0 (co2w, Lead F7 A) — der Satz oben im Ergebnis mit CO₂-Preis: Eigenheim klassisch, Wärmepumpe zum Richtwert, 150 €/t ab
     * 2028 (Fixture answer-co2-dearer). Zu Preisen von heute 8 € mehr im Monat, ab 2028 18 € weniger (−8 + 307,70 € ÷ 12 = 25,6 → 26):
     * „Das spart kein Geld.“ entfällt, der Satz zu „bezahlt“ folgt. Derselbe Satz steht auf der Seite (tests/werkstatt-report.test.mjs,
     * lib/werkstatt.js answerParts). Ohne Szenario derselbe Satz wie bisher, wörtlich.
     */
    public function testTheAnswerWithTheCo2ScenarioLikeThePage(): void
    {
        $this->services();
        $this->lang('de');
        $f = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-co2-dearer.json'), true, 512, JSON_THROW_ON_ERROR);
        $r = $f['response'];
        self::assertSame(['eigenheim-klassisch', ['heating' => 'heat_pump']], [$f['persona'], $f['request']['invest']]);
        $v = WorkshopReportModel::resultView($r);
        self::assertSame(['dearer', -8, 34898], [$v['state'], $v['less'], $v['net']]);
        self::assertSame(307.7, $r['money']['co2']['reference_eur_year']);
        self::assertSame(['year' => 2028, 'eurT' => 150.0, 'less' => 18, 'delta' => 26], WorkshopReportModel::co2MonthView($r));
        $want = "Für **34.898\u{00A0}€** Anschaffung zahlt ihr danach **8\u{00A0}€ mehr** im Monat, zu Preisen von heute. Ab 2028 mit dem CO₂-Preis (150\u{00A0}€/t): **18\u{00A0}€ weniger**. In 20 Jahren ist das Geld nicht wieder drin.";
        $m = $this->report()->modelOf($r, null, 'full');
        $text = json_encode($m['chapters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString(json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $text);
        self::assertStringNotContainsString('Das spart kein Geld.', $text);
        // ohne Szenario: der Satz wie bisher, wörtlich (aus der Antwort ohne money.co2)
        $plain = $r; unset($plain['money']['co2']);
        $text0 = json_encode($this->report()->modelOf($plain, null, 'full')['chapters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString(json_encode("Für **34.898\u{00A0}€** Anschaffung zahlt ihr danach **8\u{00A0}€ mehr** im Monat. Das spart kein Geld.", JSON_UNESCAPED_UNICODE), $text0);
        self::assertStringNotContainsString('zu Preisen von heute', $text0);
    }

    /**
     * v3.15.0 (co2w, Lead F8 A) — der Satz oben mit Kredit und bei gleichem Aufschlag auf beiden Seiten, wie die Seite
     * (tests/werkstatt-report.test.mjs). Kredit (Gas-Haus, Wärmepumpe, 15 Jahre, Fixture answer-co2-loan): der Unterschied, der während
     * und nach dem Kredit gilt, 276,37 € ÷ 12 = 23,03 → 23 €. PV und Speicher (Gas bleibt, answer-co2-pv): kein Zusatz, der Satz wie
     * ohne Szenario.
     */
    public function testTheAnswerWithTheCo2ScenarioWithALoanAndWithoutADifference(): void
    {
        $this->services();
        $this->lang('de');
        $answer = function (string $name): string {
            $r = json_decode((string)file_get_contents(__DIR__ . "/../../fixtures/scenario-stages/$name.json"), true, 512, JSON_THROW_ON_ERROR)['response'];
            $blocks = array_column($this->report()->modelOf($r, null, 'full')['chapters'], null, 'key')['money']['blocks'];
            return (string)$blocks[0]['text'];
        };
        $loan = $answer('answer-co2-loan');
        self::assertStringStartsWith("**5.000\u{00A0}€** vom Ersparten, der Rest als Kredit. Solange der Kredit läuft (15 Jahre), zahlt ihr **36\u{00A0}€ mehr** im Monat. "
            . "Danach sind es **142\u{00A0}€ weniger**, zu Preisen von heute. Ab 2028 mit dem CO₂-Preis (150\u{00A0}€/t): jeden Monat **23\u{00A0}€ weniger** als zu Preisen von heute. ", $loan);
        self::assertStringContainsString('ist das Geld wieder drin', $loan);
        $pv = $answer('answer-co2-pv');
        self::assertStringStartsWith("**10.500\u{00A0}€** vom Ersparten. Dafür zahlt ihr **79\u{00A0}€ weniger** im Monat. Nach ", $pv);
        self::assertStringNotContainsString('CO₂', $pv);
        self::assertStringNotContainsString('zu Preisen von heute', $pv);
        // Grenze „unter 1 €/Monat“ ungerundet (wie lib/werkstatt.js): 0,60 € entfällt, 1,00 € bleibt als „1 € weniger“
        $edge = function (float $perMonth): array {
            $r = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/scenario-stages/answer-co2-loan.json'), true, 512, JSON_THROW_ON_ERROR)['response'];
            $r['money']['co2']['with_eur_year'] = $r['money']['co2']['reference_eur_year'] - $perMonth * 12;
            return $r;
        };
        $text = fn(array $r): string => (string)array_column($this->report()->modelOf($r, null, 'full')['chapters'], null, 'key')['money']['blocks'][0]['text'];
        self::assertNull(WorkshopReportModel::co2MonthView($edge(0.6)));
        self::assertStringNotContainsString('CO₂', $text($edge(0.6)));
        self::assertSame(1, WorkshopReportModel::co2MonthView($edge(1.0))['delta'] ?? null);
        self::assertStringContainsString("jeden Monat **1\u{00A0}€ weniger** als zu Preisen von heute. ", $text($edge(1.0)));
    }

    /** Die Anleitung nennt Knopf, Umfang, Kapitel und Fußzeile so, wie die App sie nennt (Lektion 113), in beiden Sprachen. */
    public function testTheGuideNamesTheReportLikeTheApp(): void
    {
        foreach (['de' => 'docs/anleitungen/was-waere-wenn.md', 'en' => 'docs/en/anleitungen/was-waere-wenn.md'] as $lang => $file) {
            $this->lang($lang);
            $md = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(__DIR__ . "/../../../$file"));   // Zeilenumbrüche im Absatz
            $names = ['werkstatt.result.pdf', 'werkstatt.report.detail.full', 'werkstatt.report.detail.short', 'werkstatt.report.sample'];
            foreach (['glance', 'house', 'saving', 'invest', 'money', 'uncertainty', 'way', 'values', 'next'] as $ch) $names[] = "werkstatt.report.ch.$ch";
            foreach ($names as $k) self::assertStringContainsString($this->i18n->t($k), $md, "$lang: „{$this->i18n->t($k)}“ ($k) fehlt in $file");
            // Knopf und Fußzeile in Anführungszeichen, wie die Anleitung Namen der Oberfläche schreibt
            [$open, $close] = $lang === 'de' ? ['„', '“'] : ['“', '”'];
            foreach (['werkstatt.result.pdf', 'werkstatt.report.sample'] as $k) self::assertStringContainsString($open . $this->i18n->t($k) . $close, $md, "$lang: $k in Anführungszeichen");
        }
    }

    // ── Fixture für die Prüfung gegen die Seite ──────────────────────

    /**
     * Die Beträge, die die Seite selbst bildet, je Fixture der Stufen (Schlüssel → ganze Euro). tests/werkstatt-report.test.mjs
     * rechnet sie mit lib/werkstatt.js nach. Neu schreiben: `ET_WRITE_FIXTURE=1 vendor/bin/phpunit --filter testFiguresForThePage`.
     */
    public function testFiguresForThePage(): void
    {
        $this->services();
        $this->lang('de');
        $out = [];
        foreach (['answer', 'answer-heat-pump', 'answer-tenant', 'answer-modern', 'answer-messy', 'answer-p14a', 'answer-p14a-lever', 'answer-co2', 'answer-co2-dearer', 'answer-co2-loan', 'answer-co2-pv'] as $name) {
            $f = json_decode((string)file_get_contents(__DIR__ . "/../../fixtures/scenario-stages/$name.json"), true, 512, JSON_THROW_ON_ERROR);
            $m = $this->report()->modelOf($f['response'], null, 'full');
            $view = [];
            foreach ($m['figures'] as $x) if ($x['path'] === null) $view[$x['key']] = $x['value'];
            ksort($view);
            self::assertNotEmpty($view, $name);
            $out[$name] = $view;
        }
        $file = __DIR__ . '/../../fixtures/workshop-report/figures.json';
        if (getenv('ET_WRITE_FIXTURE') === '1') file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        self::assertSame(json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR), $out, 'Fixture neu schreiben (ET_WRITE_FIXTURE=1)');
    }
}
