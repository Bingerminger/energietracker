<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Services\Pdf\Chart;
use Energietracker\Services\Pdf\PdfWriter;

/**
 * v3.15.0 (K5, E87) — Der Bericht der Werkstatt als PDF vom Server (`POST /api/forecast/scenario/stages/report.pdf`).
 *
 * Rechnen und Setzen sind getrennt: model() ruft die Rechnung der Stufen (ScenarioStages::compute) und, für Kapitel 6, die
 * Rechnung „Wie sicher ist das?“ (K4) auf und gibt den Inhalt als Daten (WorkshopReportModel); render() setzt ihn mit dem
 * eigenen PDF-Baustein (PdfWriter, Chart), mit dem auch der Jahresbericht entsteht. Keine fremde Bibliothek, kein
 * Druckdialog (ändert E59 F7).
 *
 * Gestaltung wie der Jahresbericht: A4 hoch, Rand 48 pt, Fließtext ≥ 9,5 pt, wichtige Aussagen fett (`**…**` aus dem
 * Katalog), Tabellen statt Absätzen, je Kapitel eine Seite mit Lesezeichen, „Seite x von y“. In der Fußzeile jeder Seite
 * stehen Name des Berichts, „Beispielhaushalt“ (solange einer geladen ist, sonst der Ort) und das Datum (Lead, F1 A).
 */
final class WorkshopReportService
{
    private const M = 48.0;
    private const TOP = 48.0;
    private const BOTTOM = 790.0;
    private const INK = [30, 41, 59];
    private const MUTE = [71, 85, 105];
    private const RULE = [203, 213, 225];
    private const ACCENT = [29, 78, 216];
    private const SOFT = [241, 245, 249];
    private const GOOD = [21, 128, 61];
    private const WARN = [180, 83, 9];
    private const BOX = [255, 251, 235];
    private const BOX_RULE = [217, 119, 6];
    private const BODY = 10.5;
    private const SMALL = 9.5;

    private PdfWriter $pdf;
    private float $y = 0.0;
    private string $pageTitle = '';
    private bool $measuring = false;

    /**
     * @param (\Closure(array<string,mixed>, ?string): ?array<string,mixed>)|null $uncertainty Rechnung „Wie sicher ist das?“
     *        (K4): derselbe Körper wie `/stages`, Antwort in der Form aus dem Auftrag K4; null, solange es sie nicht gibt.
     */
    public function __construct(
        private ScenarioStages $stages,
        private I18nService $i18n,
        private SettingsService $settings,
        private ?ContractService $contracts = null,
        private ?\Closure $uncertainty = null,
    ) {}

    /** Bericht zu einem Körper wie `/stages`. `detail`: short (Kapitel 1 bis 5) oder full. */
    public function build(array $body, string $detail = 'full', ?string $today = null): string
    {
        return $this->render($this->model($body, $detail, $today));
    }

    /**
     * Der Inhalt: rechnet die Stufen (und K4), setzt nichts.
     *
     * @return array<string,mixed>
     */
    public function model(array $body, string $detail = 'full', ?string $today = null): array
    {
        // v3.15.0 (k7b) — Stufen und „Wie sicher“ in einer Rechnung: die Suche läuft einmal (ScenarioStages::shared)
        return $this->stages->shared(function () use ($body, $detail, $today): array {
            $r = $this->stages->compute($body, $today);
            $unc = null;
            if ($this->uncertainty !== null && !empty($r['valid']) && $detail === 'full') {
                // die Rechnung von K4 darf den Bericht nie verhindern: ohne sie sagt Kapitel 6, dass sie fehlt
                try { $unc = ($this->uncertainty)($body, $today); } catch (\Throwable) { $unc = null; }
            }
            return $this->modelOf($r, is_array($unc) ? $unc : null, $detail);
        });
    }

    /** Inhalt aus fertigen Antworten (auch für Tests mit Fixtures). @return array<string,mixed> */
    public function modelOf(array $r, ?array $unc, string $detail): array
    {
        return (new WorkshopReportModel($this->i18n))->build($r, $unc, [
            'detail' => $detail, 'place' => (string)$this->settings->get('location_name', ''),
            'sample' => DemoService::markerOf($this->settings->get(DemoService::MARKER)) !== null,
            'contracts' => $this->contractsOf($r),
        ]);
    }

    /**
     * Je gezähltem Energieträger der Vertrag am Stichtag: Anbieter, Tarif, Ende. Nur zum Lesen, keine Preise: Die Rechnung
     * nimmt die Monatspreise des Normaljahrs, eine zweite Zahl für dieselbe Größe gehört nicht in den Bericht.
     *
     * @return array<string,array{provider:string,tariff:string,end:?string,assumed:bool}|null>
     */
    private function contractsOf(array $r): array
    {
        if ($this->contracts === null || empty($r['valid'])) return [];
        $out = [];
        foreach ($r['carriers'] ?? [] as $c) {
            $u = (string)($c['utility'] ?? ''); $id = $c['meter_id'] ?? null;
            if ($id === null || !\Energietracker\Config\Utilities::exists($u)) continue;
            try {
                $list = array_values(array_filter($this->contracts->list($u, (string)$id), fn($x) => empty($x['is_shadow'])));
                $x = $this->contracts->resolveForDate($list, (string)($r['as_of'] ?? date('Y-m-d')));
            } catch (\Throwable) {
                $x = null;
            }
            $out[(string)$c['key']] = $x === null ? null : ['provider' => (string)($x['contract']['provider'] ?? ''), 'tariff' => (string)($x['contract']['tariff_name'] ?? ''),
                'end' => is_string($x['contract']['end'] ?? null) && $x['contract']['end'] !== '' ? $x['contract']['end'] : null, 'assumed' => (bool)$x['assumed']];
        }
        return $out;
    }

    // ══ Setzen ═════════════════════════════════════════════════════════════

    /** Einen fertigen Inhalt als PDF setzen. */
    public function render(array $m): string
    {
        $this->pdf = new PdfWriter(false);
        $pdf = $this->pdf;
        $version = trim((string)@file_get_contents(dirname(__DIR__, 2) . '/VERSION'));
        $pdf->setInfo(['Title' => $m['title'] . ' – ' . $m['name'], 'Subject' => (string)$m['name'], 'Creator' => 'Energietracker v' . $version, 'Producer' => 'Energietracker v' . $version]);
        $pdf->setLang((string)$m['lang']);
        $pdf->setFooter(function (PdfWriter $w, int $page, int $count) use ($m): void {
            $W = $w->pageWidth();
            $right = $this->i18n->t('report.footer.page', ['page' => $page, 'pages' => $count]);
            $left = $w->wrap((string)$m['footer'], 8.5, $W - 2 * self::M - $w->textWidth($right, 8.5) - 16)[0] ?? '';
            $w->line(self::M, 806, $W - self::M, 806, 0.5, self::RULE);
            $w->text(self::M, 820, $left, 8.5, false, self::MUTE);
            $w->textRight($W - self::M, 820, $right, 8.5, false, self::MUTE);
        });
        foreach ($m['chapters'] as $ch) {
            if ((int)$ch['no'] === 1) $this->titlePage($m, (string)$ch['title']);
            else $this->newPage((string)$ch['title']);
            foreach ($ch['blocks'] as $b) $this->block($b);
        }
        return $pdf->output();
    }

    /**
     * Box-Protokoll und Lesezeichen des zuletzt gesetzten Berichts (für Tests: nichts über den Rand, nichts übereinander).
     *
     * @return array{boxes:list<array>,bookmarks:list<array>,width:float,height:float}
     */
    public function layoutLog(): array
    {
        return ['boxes' => $this->pdf->boxes(), 'bookmarks' => $this->pdf->bookmarks(), 'width' => $this->pdf->pageWidth(), 'height' => $this->pdf->pageHeight()];
    }

    private function cw(): float
    {
        return $this->pdf->pageWidth() - 2 * self::M;
    }

    private function titlePage(array $m, string $title): void
    {
        $pdf = $this->pdf;
        $pdf->addPage();
        $pdf->bookmark($title, 0, self::TOP);
        $this->pageTitle = $title;
        $pdf->text(self::M, self::TOP + 10, 'Energietracker', 10, true, self::MUTE);
        $lines = $pdf->wrap((string)$m['title'], 24, $this->cw(), true);
        $y = self::TOP + 38;
        foreach ($lines as $l) { $pdf->text(self::M, $y, $l, 24, true, self::INK); $y += 28; }
        $sub = $m['name'] . ' · ' . $m['subtitle'];
        foreach ($pdf->wrap($sub, 11, $this->cw()) as $l) { $pdf->text(self::M, $y - 6, $l, 11, false, self::INK); $y += 14; }
        $who = implode(' · ', array_values(array_filter([(string)$m['who'], (string)$m['date']], fn($x) => $x !== '')));
        $pdf->text(self::M, $y + 4, $who, 10, !empty($m['sample']), self::MUTE);
        $pdf->line(self::M, $y + 16, self::M + $this->cw(), $y + 16, 0.5, self::RULE);
        $this->y = $y + 28;
        $pdf->text(self::M, $this->y + 12, $title, 15, true, self::INK);
        $this->y += 28;
    }

    private function newPage(string $title): void
    {
        $this->pdf->addPage();
        $this->pageTitle = $title;
        $this->pdf->bookmark($title, 0, self::TOP);
        $this->pdf->text(self::M, self::TOP + 18, $title, 19, true, self::INK);
        $this->pdf->line(self::M, self::TOP + 28, self::M + $this->cw(), self::TOP + 28, 1.2, self::ACCENT);
        $this->y = self::TOP + 48;
    }

    /** Platz sicherstellen; sonst Folgeseite mit kleiner Überschrift. */
    private function ensure(float $h): void
    {
        if ($this->measuring || $this->y + $h <= self::BOTTOM) return;
        $this->pdf->addPage();
        $this->pdf->text(self::M, self::TOP + 12, $this->pageTitle . ' ' . $this->i18n->t('report.continued'), 12, true, self::MUTE);
        $this->pdf->line(self::M, self::TOP + 20, self::M + $this->cw(), self::TOP + 20, 0.6, self::RULE);
        $this->y = self::TOP + 40;
    }

    /** Höhe eines Blocks durch Probezeichnen, danach zurückgenommen. */
    private function measure(callable $draw): float
    {
        $cp = $this->pdf->checkpoint();
        $y0 = $this->y; $was = $this->measuring;
        $this->measuring = true;
        try { $draw(); } finally { $this->measuring = $was; }
        $h = $this->y - $y0;
        $this->pdf->rollback($cp);
        $this->y = $y0;
        return $h;
    }

    // ── Blöcke ──────────────────────────────────────────────────────────

    private function block(array $b, float $indent = 0.0): void
    {
        match ($b['t']) {
            'h2' => $this->h2((string)$b['text']),
            'h3' => $this->h3((string)$b['text']),
            'p' => $this->rich((string)$b['text'], !empty($b['small']) ? self::SMALL : self::BODY, !empty($b['mute']) ? self::MUTE : self::INK, $indent),
            'list' => $this->listBlock($b['items'], !empty($b['small']) ? self::SMALL : self::BODY, $indent),
            'table' => $this->table($b['head'], $b['rows'], $b['total'] ?? null, $b['widths'] ?? [], (string)($b['align'] ?? 'r'), (float)($b['size'] ?? 9.0), !empty($b['first_bold'])),
            'kv' => $this->table(null, $b['rows'], null, [0.62, 0.38], 'r', 10.0, false),
            'box' => $this->box($b['blocks']),
            'stairs' => $this->stairs($b['bars']),
            'bars' => $this->bars($b['rows']),
            'line' => $this->line($b['points']),
            'scatter' => $this->scatter($b),
            'fan' => $this->fan($b['rows']),
            'tornado' => $this->tornado($b['bars'], $b['mid'] ?? null),
            'glossary' => $this->glossary($b['items']),
            default => null,
        };
    }

    private function h2(string $text): void
    {
        $this->ensure(56);
        $this->y += 6;
        foreach ($this->pdf->wrap($text, 13, $this->cw(), true) as $l) { $this->pdf->text(self::M, $this->y + 11, $l, 13, true, self::INK); $this->y += 16; }
        $this->y += 6;
    }

    private function h3(string $text): void
    {
        $this->ensure(44);
        $this->y += 3;
        foreach ($this->pdf->wrap($text, 11, $this->cw(), true) as $l) { $this->pdf->text(self::M, $this->y + 10, $l, 11, true, self::INK); $this->y += 14; }
        $this->y += 3;
    }

    /**
     * Wörter mit Fettschrift: `**…**` aus dem Katalog, Verweise `[Text](…)` als Text. Ein Wort ohne Leerzeichen davor
     * (Satzzeichen nach dem Fetten) hängt am vorigen.
     *
     * @return list<array{0:string,1:bool,2:bool}> Wort, fett, angehängt
     */
    private function words(string $s): array
    {
        $s = (string)preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $s);
        $out = []; $open = true;
        // nur gewöhnliche Leerzeichen trennen: Das geschützte hält Betrag und Währung zusammen (`\s` träfe es mit /u)
        foreach (explode('**', $s) as $i => $part) {
            $bold = $i % 2 === 1;
            // angehängt nur, wenn weder der vorige Teil mit einem Leerzeichen endet noch dieser damit beginnt
            $glue = $part !== '' && !$open && !preg_match('/^[ \t\r\n]/', $part) && $out !== [];
            if ($part !== '') $open = (bool)preg_match('/[ \t\r\n]$/', $part);
            foreach (preg_split('/[ \t\r\n]+/', $part) ?: [] as $k => $w) {
                if ($w === '') continue;
                $out[] = [$w, $bold, $k === 0 && $glue];
            }
        }
        return $out;
    }

    /** @return list<list<array{0:string,1:bool,2:bool}>> */
    private function lines(string $s, float $size, float $width): array
    {
        $pdf = $this->pdf;
        $space = $pdf->textWidth(' ', $size);
        $lines = []; $line = []; $w = 0.0;
        foreach ($this->words($s) as [$word, $bold, $glue]) {
            $ww = $pdf->textWidth($word, $size, $bold);
            if ($ww > $width) {   // allein zu breit (Adresse): zeichenweise trennen
                if ($line !== []) { $lines[] = $line; $line = []; $w = 0.0; }
                $parts = $pdf->wrap($word, $size, $width, $bold);
                foreach (array_slice($parts, 0, -1) as $p) $lines[] = [[$p, $bold, false]];
                $word = (string)end($parts); $ww = $pdf->textWidth($word, $size, $bold); $glue = false;
            }
            $add = $line === [] ? $ww : $ww + ($glue ? 0.0 : $space);
            if ($line !== [] && $w + $add > $width) {
                $lines[] = $line; $line = [[$word, $bold, false]]; $w = $ww;
                continue;
            }
            $line[] = [$word, $bold, $glue && $line !== []];
            $w += $add;
        }
        if ($line !== []) $lines[] = $line;
        return $lines;
    }

    /** Eine Zeile aus Wörtern setzen: gleiche Schrift in einem Zug. */
    private function drawLine(array $line, float $x, float $y, float $size, array $rgb): void
    {
        $pdf = $this->pdf;
        $space = $pdf->textWidth(' ', $size);
        $runs = [];
        foreach ($line as $i => [$w, $bold, $glue]) {
            $sep = $i === 0 || $glue ? '' : ' ';
            if ($runs !== [] && end($runs)[1] === $bold) { $runs[count($runs) - 1][0] .= $sep . $w; continue; }
            $runs[] = [$w, $bold, $sep];
        }
        foreach ($runs as [$text, $bold, $sep]) {
            if ($sep !== '') $x += $space;
            $pdf->text($x, $y, $text, $size, $bold, $rgb);
            $x += $pdf->textWidth($text, $size, $bold);
        }
    }

    private function rich(string $text, float $size, array $rgb, float $indent = 0.0, float $after = 6.0): void
    {
        if (trim($text) === '') return;
        $w = $this->cw() - $indent;
        $lines = $this->lines($text, $size, $w);
        $lead = round($size * 1.38, 2);
        $this->ensure(min(count($lines), 4) * $lead);
        foreach ($lines as $l) {
            $this->ensure($lead);
            $this->drawLine($l, self::M + $indent, $this->y + $size, $size, $rgb);
            $this->y += $lead;
        }
        $this->y += $after;
    }

    private function listBlock(array $items, float $size, float $indent = 0.0): void
    {
        foreach ($items as $it) {
            $lines = $this->lines((string)$it, $size, $this->cw() - $indent - 14);
            $lead = round($size * 1.38, 2);
            $this->ensure(min(count($lines), 3) * $lead);
            $this->pdf->circle(self::M + $indent + 4, $this->y + $size * 0.62, 1.6, self::MUTE);
            foreach ($lines as $l) {
                $this->ensure($lead);
                $this->drawLine($l, self::M + $indent + 14, $this->y + $size, $size, self::INK);
                $this->y += $lead;
            }
            $this->y += 2;
        }
        $this->y += 4;
    }

    private function box(array $blocks): void
    {
        $draw = function () use ($blocks): void { foreach ($blocks as $b) $this->block($b, 12.0); };
        $h = $this->measure(function () use ($draw): void { $this->y += 10; $draw(); });
        $this->ensure($h + 16);
        $top = $this->y;
        $this->pdf->roundRect(self::M, $top, $this->cw(), $h + 6, 6, self::BOX, self::BOX_RULE, 0.8);
        $this->y = $top + 10;
        $draw();
        $this->y = $top + $h + 6 + 10;
    }

    /**
     * Tabelle mit umbrochenen Zellen: erste Spalte links, die übrigen rechtsbündig (`align` = l: alle links). Der Kopf
     * wiederholt sich auf Folgeseiten. Ohne Kopf: Liste aus Bezeichnung und Wert.
     */
    private function table(?array $head, array $rows, ?array $total, array $widths, string $align, float $size, bool $firstBold): void
    {
        $pdf = $this->pdf; $cw = $this->cw();
        $n = max(count($head ?? []), ...array_map('count', $rows ?: [[0]]));
        if ($n === 0) return;
        if (count($widths) !== $n) $widths = array_fill(0, $n, 1.0 / $n);
        $sum = array_sum($widths);
        $x = []; $w = []; $acc = self::M;
        foreach ($widths as $i => $f) { $x[$i] = $acc; $w[$i] = $cw * $f / $sum; $acc += $w[$i]; }
        $lead = round($size * 1.3, 2);
        $pad = 3.0;
        $cell = function (array $row, bool $bold, array $rgb, bool $measureOnly = false) use ($pdf, $n, $x, $w, $lead, $pad, $size, $align, $firstBold): float {
            $wrapped = []; $hMax = 1;
            for ($i = 0; $i < $n; $i++) {
                $text = str_replace('**', '', (string)($row[$i] ?? ''));
                $inner = $w[$i] - ($i === 0 ? $pad : 2 * $pad);
                $wrapped[$i] = $text === '' ? [] : $pdf->wrap($text, $size, max(10.0, $inner), $bold || ($firstBold && $i === 0));
                $hMax = max($hMax, count($wrapped[$i]));
            }
            if (!$measureOnly) {
                for ($i = 0; $i < $n; $i++) {
                    $b = $bold || ($firstBold && $i === 0);
                    foreach ($wrapped[$i] as $k => $l) {
                        $by = $this->y + $size + $k * $lead;
                        // `align`: je Spalte ein Zeichen (l, r), sonst „l“ alle links, „r“ die erste links und die übrigen rechts
                        $a = strlen($align) > 1 ? ($align[$i] ?? 'r') : ($i === 0 ? 'l' : $align);
                        if ($i === 0 && $a === 'l') $pdf->text($x[$i], $by, $l, $size, $b, $rgb);
                        elseif ($a === 'l') $pdf->text($x[$i] + $pad, $by, $l, $size, $b, $rgb);
                        else $pdf->textRight($x[$i] + $w[$i] - $pad, $by, $l, $size, $b, $rgb);
                    }
                }
            }
            return $hMax * $lead + 4;
        };
        $drawHead = function () use ($head, $cell, $pdf, $cw): void {
            if ($head === null) return;
            $h = $cell($head, true, self::MUTE);
            $this->y += $h;
            $pdf->line(self::M, $this->y - 1, self::M + $cw, $this->y - 1, 0.6, self::RULE);
            $this->y += 3;
        };
        $first = $rows !== [] ? $cell($rows[0], false, self::INK, true) : 0.0;
        $this->ensure(($head !== null ? $cell($head, true, self::MUTE, true) + 4 : 0.0) + $first + 4);
        $drawHead();
        foreach ($rows as $i => $row) {
            $h = $cell($row, false, self::INK, true);
            if (!$this->measuring && $this->y + $h > self::BOTTOM) { $this->ensure(10000); $drawHead(); }
            $cell($row, false, self::INK);
            $this->y += $h;
            if ($head === null || $i < count($rows) - 1) $pdf->line(self::M, $this->y - 2, self::M + $cw, $this->y - 2, 0.3, self::RULE);
        }
        if ($total !== null) {
            $h = $cell($total, true, self::INK, true);
            $this->ensure($h + 4);
            $pdf->line(self::M, $this->y, self::M + $cw, $this->y, 0.8, self::MUTE);
            $this->y += 3;
            $cell($total, true, self::INK);
            $this->y += $h;
        }
        $this->y += 8;
    }

    // ── Bilder ──────────────────────────────────────────────────────────

    /** Die Treppe: je Stufe ein Balken mit dem Betrag im Monat, die Rate eines Kredits schraffiert obendrauf. */
    private function stairs(array $bars): void
    {
        if ($bars === []) return;
        $pdf = $this->pdf; $cw = $this->cw();
        $h = 130.0;
        $n = count($bars); $col = $cw / $n;
        $subH = 0.0;
        foreach ($bars as $b) $subH = max($subH, 13.0 * count($pdf->wrap((string)$b['label'], 9.5, $col - 8, true)) + 12.0 * count($pdf->wrap((string)$b['sub'] . ($b['rate_text'] ? ' ' . $b['rate_text'] : ''), 8.5, $col - 8)));
        $this->ensure($h + 30 + $subH);
        $max = 1.0;
        foreach ($bars as $b) $max = max($max, (float)$b['value'] + (float)($b['rate'] ?? 0));
        $base = $this->y + 18 + $h;
        $bw = min(64.0, $col * 0.52);
        foreach ($bars as $i => $b) {
            $cx = self::M + $col * ($i + 0.5);
            $bh = $h * max(0.0, (float)$b['value']) / $max;
            $rh = $h * max(0.0, (float)($b['rate'] ?? 0)) / $max;
            $last = $i === $n - 1;
            $pdf->rect($cx - $bw / 2, $base - $bh, $bw, $bh, $last ? self::ACCENT : Chart::tint(self::ACCENT, 0.45));
            if ($rh > 0) {
                $pdf->rect($cx - $bw / 2, $base - $bh - $rh, $bw, $rh, Chart::tint(self::WARN, 0.25));
                $pdf->hatch($cx - $bw / 2, $base - $bh - $rh, $bw, $rh, self::WARN, 3.5, 0.6);
            }
            $pdf->textCenter($cx, $base - $bh - $rh - 5, (string)$b['text'], 12, true, self::INK);
            $yy = $base + 13;
            foreach ($pdf->wrap((string)$b['label'], 9.5, $col - 8, true) as $l) { $pdf->textCenter($cx, $yy, $l, 9.5, true, self::INK); $yy += 13; }
            foreach ($pdf->wrap(trim((string)$b['sub'] . ($b['rate_text'] ? ' ' . $b['rate_text'] : '')), 8.5, $col - 8) as $l) { $pdf->textCenter($cx, $yy, $l, 8.5, false, self::MUTE); $yy += 12; }
        }
        $pdf->line(self::M, $base, self::M + $cw, $base, 0.8, self::MUTE);
        $this->y = $base + 6 + $subH + 10;
    }

    /** Waagerechte Balken mit umbrochener Bezeichnung (Unser Monat). */
    private function bars(array $rows): void
    {
        if ($rows === []) return;
        $pdf = $this->pdf; $cw = $this->cw();
        $labelW = $cw * 0.4; $textW = 0.0; $max = 1.0;
        foreach ($rows as $r) { $max = max($max, abs((float)$r['value'])); $textW = max($textW, $pdf->textWidth((string)$r['text'], 10.5, true)); }
        $barMax = $cw - $labelW - $textW - 16;
        foreach ($rows as $r) {
            $lines = $pdf->wrap((string)$r['label'], 10, $labelW - 8);
            $h = max(20.0, 13.0 * count($lines) + 6);
            $this->ensure($h);
            foreach ($lines as $k => $l) $pdf->text(self::M, $this->y + 11 + $k * 13, $l, 10, false, self::INK);
            $bw = $barMax * max(0.0, (float)$r['value']) / $max;
            if ($bw > 0) $pdf->rect(self::M + $labelW, $this->y + 2, $bw, 12, self::ACCENT);
            $pdf->text(self::M + $labelW + $bw + 6, $this->y + 12, (string)$r['text'], 10.5, true, self::INK);
            $this->y += $h;
        }
        $this->y += 6;
    }

    /** Durststrecke: Summe gegen „ohne Investition“, über null grün, darunter getönt. */
    private function line(array $points): void
    {
        if (count($points) < 2) return;
        $this->ensure(160);
        // der letzte Punkt trägt einen Kreis: etwas Luft zum Rand
        Chart::lineChart($this->pdf, self::M, $this->y, $this->cw() - 8, 140, array_map(fn($p) => ['label' => $p['label'], 'value' => (float)$p['value'], 'projected' => false], $points), [
            'color' => self::ACCENT, 'fmt' => fn(float $v) => $this->i18n->money(round($v), 0), 'above' => [220, 252, 231], 'below' => [254, 236, 220],
        ]);
        $this->y += 150;
    }

    /** Achsen eines Bildes mit Werten links und unten; liefert die Umrechnung in Punkte. */
    private function axes(float $x, float $y, float $w, float $h, float $xlo, float $xhi, float $ylo, float $yhi, ?string $xl, ?string $yl): array
    {
        $pdf = $this->pdf;
        $fmt = fn(float $v) => $this->i18n->money(round($v), 0);
        $axisW = max($pdf->textWidth($fmt($ylo), 8), $pdf->textWidth($fmt($yhi), 8)) + 6;
        $px = $x + $axisW; $pw = $w - $axisW - 4; $ph = $h - 16;
        $X = fn(float $v) => $px + ($xhi > $xlo ? ($v - $xlo) / ($xhi - $xlo) : 0.5) * $pw;
        $Y = fn(float $v) => $y + $ph - ($yhi > $ylo ? ($v - $ylo) / ($yhi - $ylo) : 0.5) * $ph;
        // Gitter in Vierteln, beschriftet nur oben, unten und an der Null (keine krummen Zwischenwerte)
        for ($i = 0; $i <= 4; $i++) $pdf->line($px, $Y($ylo + ($yhi - $ylo) * $i / 4), $px + $pw, $Y($ylo + ($yhi - $ylo) * $i / 4), 0.3, Chart::GRID);
        $labels = [$yhi, $ylo];
        if ($ylo < 0 && $yhi > 0 && min($Y(0.0) - $Y($yhi), $Y($ylo) - $Y(0.0)) > 12) $labels[] = 0.0;
        foreach ($labels as $v) $pdf->textRight($px - 4, $Y($v) + 3, $fmt($v), 8, false, self::MUTE);
        if ($ylo < 0 && $yhi > 0) $pdf->line($px, $Y(0.0), $px + $pw, $Y(0.0), 0.8, self::MUTE);
        $pdf->line($px, $y + $ph, $px + $pw, $y + $ph, 0.8, self::MUTE);
        if ($xl !== null) {
            $pdf->text($px, $y + $ph + 12, $fmt($xlo), 8, false, self::MUTE);
            $pdf->textRight($px + $pw, $y + $ph + 12, $fmt($xhi), 8, false, self::MUTE);
            $pdf->textCenter($px + $pw / 2, $y + $ph + 12, $xl, 8, false, self::MUTE);
        }
        return [$X, $Y, $px, $pw, $ph, $axisW];
    }

    /** „Was bringt jeder weitere Euro?“: jede Kombination ein Punkt, die besten als Linie. */
    private function scatter(array $b): void
    {
        $pts = $b['points']; $line = $b['line'];
        $all = array_merge($pts, $line);
        if ($all === []) return;   // ein Punkt allein bekommt sein Bild wie auf der Seite
        $this->ensure(190);
        $xs = array_column($all, 0); $ys = array_column($all, 1);
        $xhi = Chart::niceMax(max(1.0, ...$xs)); $ylo = min(0.0, ...$ys); $yhi = Chart::niceMax(max(1.0, ...$ys));
        if ($ylo < 0) $ylo = -Chart::niceMax(-$ylo);
        $this->pdf->text(self::M, $this->y + 8, (string)$b['y_label'], 8, false, self::MUTE);
        [$X, $Y] = $this->axes(self::M, $this->y + 14, $this->cw(), 160, 0.0, $xhi, $ylo, $yhi, (string)$b['x_label'], null);
        foreach ($pts as [$px, $py]) $this->pdf->circle($X($px), $Y($py), 1.8, Chart::tint(self::MUTE, 0.45));
        if (count($line) >= 2) $this->pdf->polyline(array_map(fn($p) => [$X($p[0]), $Y($p[1])], $line), 1.6, self::ACCENT);
        foreach ($line as [$px, $py]) $this->pdf->circle($X($px), $Y($py), 2.6, self::ACCENT);
        $this->y += 14 + 160 + 10;
    }

    /** Fächer: je Jahr P10 bis P90 (hell), P25 bis P75 (dunkler), die Mitte als Linie. */
    private function fan(array $rows): void
    {
        $n = count($rows);
        if ($n < 2) return;
        $this->ensure(170);
        $vals = [];
        foreach ($rows as $r) foreach (['p10', 'p90'] as $k) $vals[] = (float)$r[$k];
        $lo = min(0.0, ...$vals); $hi = max(0.0, ...$vals);
        $lo = $lo < 0 ? -Chart::niceMax(-$lo) : 0.0; $hi = $hi > 0 ? Chart::niceMax($hi) : 0.0;
        if ($hi - $lo < 1.0) $hi = $lo + 1.0;
        [, $Y, $px, $pw] = $this->axes(self::M, $this->y, $this->cw(), 150, 0.0, 1.0, $lo, $hi, null, null);
        $X = fn(int $i) => $px + $pw * $i / ($n - 1);
        $band = function (string $a, string $b, array $fill) use ($rows, $X, $Y): void {
            if (in_array(null, array_column($rows, $a), true) || in_array(null, array_column($rows, $b), true)) return;
            $seg = [['M', $X(0), $Y((float)$rows[0][$a])]];
            foreach ($rows as $i => $r) $seg[] = ['L', $X($i), $Y((float)$r[$a])];
            for ($i = count($rows) - 1; $i >= 0; $i--) $seg[] = ['L', $X($i), $Y((float)$rows[$i][$b])];
            $seg[] = ['Z'];
            $this->pdf->path($seg, $fill);
        };
        $band('p10', 'p90', Chart::tint(self::ACCENT, 0.15));
        $band('p25', 'p75', Chart::tint(self::ACCENT, 0.32));
        $this->pdf->polyline(array_map(fn($i) => [$X($i), $Y((float)$rows[$i]['p50'])], array_keys($rows)), 1.6, self::ACCENT);
        foreach (array_unique([0, intdiv($n - 1, 2), $n - 1]) as $i) {
            $lab = (string)$rows[$i]['label']; $lw = $this->pdf->textWidth($lab, 8);
            $this->pdf->text(min(max($X($i) - $lw / 2, $px), $px + $pw - $lw), $this->y + 134 + 12, $lab, 8, false, self::MUTE);
        }
        $this->y += 160;
    }

    /** Was das Ergebnis am stärksten bewegt: je Größe ein Balken vom niedrigen zum hohen Wert, die Mitte als Linie. */
    private function tornado(array $bars, ?float $mid): void
    {
        if ($bars === []) return;
        $pdf = $this->pdf; $cw = $this->cw();
        $labelW = $cw * 0.34;
        $vals = [];
        foreach ($bars as $b) { $vals[] = $b['low']; $vals[] = $b['high']; }
        if ($mid !== null) $vals[] = $mid;
        $lo = min($vals); $hi = max($vals); $span = max(1.0, $hi - $lo);
        $lo -= $span * 0.05; $hi += $span * 0.05;
        $px = self::M + $labelW; $pw = $cw - $labelW;
        $X = fn(float $v) => $px + ($v - $lo) / ($hi - $lo) * $pw;
        // lange Namen (etwa „Preis für Gas, Heizöl und Pellets mit CO₂ …“) umbrechen, nie abschneiden; die Zeile wächst mit
        $wrapped = array_map(fn($b) => $pdf->wrap((string)$b['label'], 9, $labelW - 8), $bars);
        $this->ensure(array_sum(array_map(fn($l) => max(18.0, 11.0 * count($l) + 7), $wrapped)) + 30);
        $top = $this->y;
        foreach ($bars as $i => $b) {
            $lines = $wrapped[$i];
            foreach ($lines as $k => $l) $pdf->text(self::M, $this->y + 10 + $k * 11, $l, 9, false, self::INK);
            $a = $X(min($b['low'], $b['high'])); $z = $X(max($b['low'], $b['high']));
            $pdf->rect($a, $this->y + 2, max(1.0, $z - $a), 10, Chart::tint(self::ACCENT, 0.55));
            $this->y += max(18.0, 11.0 * count($lines) + 7);
        }
        if ($mid !== null) $pdf->line($X($mid), $top - 2, $X($mid), $this->y, 1.0, self::INK, [2, 2]);
        $fmt = fn(float $v) => $this->i18n->money(round($v), 0);
        $pdf->text($px, $this->y + 10, $fmt($lo), 8, false, self::MUTE);
        $pdf->textRight($px + $pw, $this->y + 10, $fmt($hi), 8, false, self::MUTE);
        $this->y += 22;
    }

    private function glossary(array $items): void
    {
        foreach ($items as $g) {
            $this->ensure(36);
            foreach ($this->pdf->wrap((string)$g['term'], 10.5, $this->cw(), true) as $l) { $this->pdf->text(self::M, $this->y + 10, $l, 10.5, true, self::INK); $this->y += 14; }
            $this->rich((string)$g['text'], self::SMALL, self::INK, 0.0, 8.0);
        }
    }
}
