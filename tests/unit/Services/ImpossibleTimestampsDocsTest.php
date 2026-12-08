<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\SeriesImportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — Die Beispiele der Anleitungen für Zeitstempel, die es im Kalender nicht gibt (Umzug, Zeitreihen aus
 * Portalen; DE und EN), rechnet der Test mit der App nach (Lektion 99): Jedes Beispiel in der Klammer ist ohne und mit
 * Zeitzone eine Zeile ohne Datum; 24:00 ist das Ende des Tages.
 */
#[CoversClass(SeriesImportService::class)]
final class ImpossibleTimestampsDocsTest extends TestCase
{
    private static function claim(string $rel): string
    {
        $md = (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $start = strpos($md, '<!-- doc-claim: impossible-timestamps -->');
        self::assertNotFalse($start, "$rel: doc-claim impossible-timestamps fehlt");
        $end = strpos($md, '<!-- /doc-claim -->', $start);
        self::assertNotFalse($end, "$rel: Ende fehlt");
        return substr($md, $start, $end - $start);
    }

    /** @return array<string, array{0:string}> */
    public static function docs(): array
    {
        return ['Umzug de' => ['docs/anleitungen/umzug.md'], 'Umzug en' => ['docs/en/anleitungen/umzug.md'],
                'Portale de' => ['docs/anleitungen/daten-aus-portalen.md'], 'Portale en' => ['docs/en/anleitungen/daten-aus-portalen.md']];
    }

    #[DataProvider('docs')]
    public function testTheExamplesOfTheGuideAreWhatTheImportDoes(string $rel): void
    {
        $claim = self::claim($rel);
        self::assertSame(1, preg_match('/\(([^)]*)\)/', $claim, $paren), "$rel: Beispiele in Klammern");
        preg_match_all('/\b(\d{2})[.\/](\d{2})\b/', $paren[1], $dates, PREG_SET_ORDER);
        preg_match_all('/\b(\d{2}):(\d{2})\b/', $paren[1], $times, PREG_SET_ORDER);
        self::assertNotSame([], $dates, "$rel: Tage");
        self::assertNotSame([], $times, "$rel: Uhrzeiten");
        $tz = new \DateTimeZone('Europe/Berlin');
        foreach ($dates as [, $d, $m]) {
            // im Jahr 2026 (kein Schaltjahr)
            self::assertNull(SeriesImportService::stampOf("2026-$m-{$d}T10:00:00Z", '', $tz), "$rel: $d.$m. mit Zeitzone");
            self::assertNull(SeriesImportService::stampOf("$d.$m.2026 10:00", '', $tz), "$rel: $d.$m. ohne Zeitzone");
        }
        foreach ($times as [, $h, $min]) {
            self::assertNull(SeriesImportService::stampOf("2026-05-04T$h:$min:00.000Z", '', $tz), "$rel: $h:$min mit Zeitzone");
            self::assertNull(SeriesImportService::stampOf("04.05.2026 $h:$min", '', $tz), "$rel: $h:$min ohne Zeitzone");
        }
        // „24:00 gilt als Ende des Tages“: 0:00 des Folgetags, ohne und mit Zeitzone
        self::assertStringContainsString('24:00', $claim);
        self::assertSame('2026-05-05 00:00', SeriesImportService::stampOf('04.05.2026 24:00', '', $tz)?->format('Y-m-d H:i'));
        self::assertSame('2026-05-05T00:00:00+00:00', SeriesImportService::stampOf('2026-05-04T24:00:00Z', '', new \DateTimeZone('UTC'))?->format('c'));
    }
}
