<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket Z, W2-24) — Die Einstellung „Home Assistant: Hinweis nach … Tagen ohne Änderung“ steuert seit Paket C2 auch
 * den Hinweis, wenn der Zähler nach der Lücke wieder zählt (`reading_catchup`). Das sagt jetzt auch ihr Hilfetext am Feld, in
 * allen sieben Sprachen, wie die Referenz der Einstellungen (DE und EN) es seit C2 sagt. Fehlt der Satz in einer Sprache, ist
 * meist der Katalog in der falschen Reihenfolge eingespielt (die Schlüsseldatei von Z kommt nach der von C1).
 */
final class UnchangedIngestHintTest extends TestCase
{
    /** Der Satz je Sprache, wie ihn keys-z-kleine-punkte.json einspielt. */
    private const SENTENCE = [
        'de' => 'Dieselbe Zahl gilt für den Hinweis, wenn der Zähler danach wieder zählt.',
        'en' => 'The same number applies to the note when the meter counts again afterwards.',
        'fr' => 'Le même nombre vaut pour la note quand le compteur recommence ensuite à compter.',
        'it' => 'Lo stesso numero vale per l’avviso quando poi il contatore riprende a contare.',
        'es' => 'El mismo número vale para el aviso cuando después el contador vuelve a contar.',
        'pt' => 'O mesmo número vale para o aviso quando depois o contador volta a contar.',
        'nl' => 'Hetzelfde getal geldt voor de melding wanneer de meter daarna weer telt.',
    ];

    private static function file(string $rel): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
    }

    public function testTheHintNamesTheNoteAfterTheGapInEveryLanguage(): void
    {
        foreach (self::SENTENCE as $lang => $sentence) {
            $c = json_decode(self::file("public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
            $hint = (string)($c['settings']['field']['alert_days_unchanged_ingest']['hint'] ?? '');
            // der Satz steht nach dem ersten Satz (dem Hinweis, wenn der Stand steht), der Rest des Hilfetexts bleibt
            self::assertStringContainsString($sentence, $hint, "$lang: Satz zum Hinweis nach der Lücke");
            self::assertSame(1, substr_count($hint, $sentence), $lang);
            self::assertNotSame('', (string)($c['settings']['field']['alert_days_unchanged_ingest']['label'] ?? ''), "$lang: Beschriftung bleibt");
        }
    }

    /** Katalog und Referenz sagen dasselbe: dieselbe Schwelle für den Hinweis nach der Lücke, 0 schaltet aus. */
    public function testTheReferenceSaysTheSame(): void
    {
        foreach (['de' => ['docs/referenz/einstellungen.md', 'Dieselbe Schwelle gilt für den Hinweis nach der Lücke', '0 schaltet auch sie aus'],
                  'en' => ['docs/en/referenz/einstellungen.md', 'The same threshold applies to the note after the gap', '0 switches them off, too']] as $lang => [$rel, $rule, $off]) {
            $row = '';
            foreach (explode("\n", self::file($rel)) as $line) if (str_starts_with($line, '| `alert_days_unchanged_ingest`')) $row = $line;
            self::assertStringContainsString($rule, $row, "$rel: die Regel in der Zeile der Einstellung");
            self::assertStringContainsString($off, $row, $rel);
            $c = json_decode(self::file("public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
            self::assertStringContainsString(self::SENTENCE[$lang], (string)$c['settings']['field']['alert_days_unchanged_ingest']['hint'], "$lang: der Katalog sagt es auch");
        }
    }
}
