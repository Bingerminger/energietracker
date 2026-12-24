<?php
declare(strict_types=1);

namespace Energietracker\Tests\Docs;

use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#92, #93) — die Zusagen der Doku zu „Vergleich mit“ und „Foto hinzufügen“ (Lektion 31, 113): Die Namen in
 * der Doku kommen aus den Katalogen der jeweiligen Sprache, und die Regeln, die sie nennen, stehen so im Code. Das
 * Verhalten selbst prüft tests/browser-render.test.mjs („vergleichsjahr“, „foto“).
 */
final class CompareYearPhotoDocsTest extends TestCase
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
        self::assertSame(1, preg_match('/<!-- doc-claim: ' . preg_quote($id, '/') . ' \(CompareYearPhotoDocsTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), "$rel: $id");
        return (string)preg_replace('/\s+/', ' ', str_replace('**', '', $m[1]));
    }

    /** @return array<string,array{0:string,1:string,2:string}> Datei, öffnendes und schließendes Anführungszeichen */
    private static function docs(string $page): array
    {
        return ['de' => ["docs/referenz/$page", '„', '“'], 'en' => ["docs/en/referenz/$page", '“', '”']];
    }

    public function testTheComparisonYearIsDescribedAsBuilt(): void
    {
        foreach (self::docs('ansichten.md') as $lang => [$rel, $open, $close]) {
            $text = self::claim($rel, 'compare-year');
            self::assertStringContainsString($open . self::catalog($lang, 'utility.chart.compareLabel') . $close, $text, $rel);
            self::assertStringContainsString(self::catalog($lang, 'level.advanced'), $text, "$rel: Stufe");
            self::assertStringContainsString(['de' => 'festes Jahr', 'en' => 'fixed year'][$lang], $text, $rel);
            self::assertStringContainsString(['de' => 'Browser-Tab', 'en' => 'browser tab'][$lang], $text, $rel);
            self::assertStringContainsString(['de' => 'Zäsur', 'en' => 'baseline date'][$lang], $text, $rel);
        }
        $js = (string)file_get_contents(self::root() . '/public/js/lib/compare-year.js');
        $view = (string)file_get_contents(self::root() . '/public/js/views/utility.js');
        // „ab Erfahren“, „solange der Tab offen ist“, „festes Jahr, außer es ist das gezeigte“
        self::assertStringContainsString('data-role="month-compare" data-min-level="advanced"', $view);
        self::assertStringContainsString("const stored = atLeast('advanced') ? storedCompare(u.key, kind) : null;", $view);
        self::assertStringContainsString('window.sessionStorage', $js);
        self::assertStringNotContainsString('localStorage', $js);
        self::assertStringContainsString('chosen !== year && chosen !== year - 1', $js);
        // „Sie gilt gemessen und witterungsbereinigt“: der Umschalter hängt an bereinigten Werten der gezeigten Zeilen, im
        // Abrechnungsjahr an denen der Periodenmonate (seit v3.15.0 vom Server, BillingYearAdjustedDocsTest)
        self::assertStringContainsString("const canAdjust = !!u.hgt_relevant && monthlyYear.some(m => m.heat_adjusted != null);", $view);
    }

    public function testAddingAPhotoLaterIsDescribedAsBuilt(): void
    {
        foreach (self::docs('ansichten.md') as $lang => [$rel, $open, $close]) {
            $text = self::claim($rel, 'photo-later');
            foreach (['utility.photo.add', 'utility.photo.save', 'utility.photo.saveAndEdit'] as $key) {
                self::assertStringContainsString($open . self::catalog($lang, $key) . $close, $text, "$rel: $key");
            }
            $match = self::catalog($lang, 'utility.photo.ocrMatch');
            self::assertStringContainsString(trim(substr($match, (int)strpos($match, '.') + 1)), $text, "$rel: Satz der Gegenprobe");
            self::assertStringContainsString(['de' => 'weniger als einer Einheit', 'en' => 'less than one unit'][$lang], $text, $rel);
        }
        $js = (string)file_get_contents(self::root() . '/public/js/components/reading-photo.js');
        $view = (string)file_get_contents(self::root() . '/public/js/views/utility.js');
        self::assertStringContainsString('return Math.abs(a - b) < 1;', $js);
        self::assertStringContainsString('export const photoPatch = (attachmentId) => ({ attachment_id: attachmentId });', $js);
        // Kamera oder Galerie: kein `capture`, das am Handy nur die Kamera öffnete
        self::assertSame(1, preg_match('/<input type="file" accept="image\/\*" data-role="photo-file"[^>]*>/', $js, $input));
        self::assertStringNotContainsString('capture', $input[0]);
        self::assertStringContainsString('${!r.attachment_id && !r.is_future ? `<button class="icon-btn" data-action="add-photo"', $view);
        foreach (['docs/anleitungen/texterkennung.md', 'docs/en/anleitungen/texterkennung.md'] as $rel) {
            $md = (string)file_get_contents(self::root() . "/$rel");
            self::assertStringNotContainsString('nimmt aber keines auf', $md, $rel);
            self::assertStringNotContainsString('but does not take one', $md, $rel);
        }
    }
}
