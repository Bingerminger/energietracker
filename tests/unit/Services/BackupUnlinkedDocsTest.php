<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.14.0 — Was die Doku über Einträge ohne Zähler oder Gruppe beim Einspielen einer Sicherung sagt, hält dieser Test
 * gegen Code und Katalog: API-Referenz (Abschnitt `doc-claim: backup-unlinked`, Beispiel gleich dem Bericht des Servers,
 * Meldung `errors.backup.invalid` wie im Katalog), UI-Referenz (Hinweis der Vorschau mit Namen aus dem Katalog),
 * Docker (Wiederherstellen) und Fehlersuche (Fundstelle von 3.13, Weg), je DE und EN.
 */
#[CoversNothing]
final class BackupUnlinkedDocsTest extends ServiceTestCase
{
    /** @return array<string, array{0:string, 1:string}> Sprache → [Sprache, Doku-Präfix] */
    public static function langs(): array
    {
        return ['de' => ['de', 'docs'], 'en' => ['en', 'docs/en']];
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string,mixed> */
    private function cat(string $lang): array
    {
        return json_decode((string)file_get_contents($this->root() . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function flat(string $s): string
    {
        return (string)preg_replace('/\s+/u', ' ', $s);
    }

    private function doc(string $rel): string
    {
        return self::flat((string)file_get_contents($this->root() . "/$rel"));
    }

    /**
     * Name des Hinweises: der fette Anfang des Katalogtexts ohne Doppelpunkt („Einträge ohne Zähler oder Gruppe“, v3.14.0
     * auch „Werte nach älteren Regeln“ mit `outdatedIntro`).
     */
    private function hintName(string $lang, string $key = 'unlinkedIntro'): string
    {
        $text = (string)($this->cat($lang)['settings']['backup'][$key] ?? '');
        self::assertSame(1, preg_match('/^\*\*(.+?)\s*:\s*\*\*/u', $text, $m), "$lang: $key beginnt fett mit dem Namen");
        return $m[1];
    }

    /** Der Name fett, wie er mitten im Satz steht: Deutsch wie im Katalog, Englisch mit kleinem Anfang („**values by …**“). */
    private function inSentence(string $lang, string $key): string
    {
        $n = $this->hintName($lang, $key);
        return '**' . ($lang === 'de' ? $n : mb_strtolower(mb_substr($n, 0, 1)) . mb_substr($n, 1)) . '**';
    }

    #[DataProvider('langs')]
    public function testTheApiReferenceShowsTheReportOfTheServer(string $lang, string $dir): void
    {
        $raw = (string)file_get_contents($this->root() . "/$dir/referenz/api.md");
        self::assertSame(1, preg_match('/<!-- doc-claim: backup-unlinked -->(.*?)<!-- \/doc-claim -->/s', $raw, $m), "$lang: Abschnitt backup-unlinked");
        $claim = self::flat($m[1]);
        $cat = $this->cat($lang);
        foreach (['`unlinked`', '`reference`', '`notice`', '`{}`', '`reference:<' . ($lang === 'de' ? 'feld' : 'field') . '>`',
                  $cat['demoBanner']['leave'], $cat['demoBanner']['to']['before']['title'],
                  // v3.14.0 — Werte älterer Versionen: `outdated` je Topf, abgewiesen bleiben die Fehler der Form
                  '`outdated`', '`strom/readings`', '`settings`', '`temperatures`', '`duplicate_id`', '`missing:<' . ($lang === 'de' ? 'feld' : 'field') . '>`'] as $s) {
            self::assertStringContainsString($s, $claim, "$lang: $s");
        }
        // die Arten, die der Import wie gesichert übernimmt, sind keine Fehler der Form (die Doku nennt diese als abgewiesen)
        foreach (['duplicate_id', 'missing', 'not_an_object', 'not_a_list', 'unsafe_id'] as $k) self::assertNotContains($k, BackupService::AS_SAVED_KINDS, $k);
        // das Beispiel ist der Bericht des Servers für einen Tank mit vier Lieferungen, drei davon ohne ihren Tank, eine mit
        // negativem Betrag (ein Wert nach älteren Regeln)
        self::assertSame(1, preg_match('/```json\s*(\{.*?\})\s*```/s', $m[1], $j), "$lang: JSON-Beispiel");
        $example = json_decode($j[1], true, 512, JSON_THROW_ON_ERROR)['data'];
        $tank = (string)$this->meters->create('heizoel', ['name' => 'Erdtank', 'capacity' => 4000, 'initial_stock' => 900, 'installed_on' => '2024-01-01'])['id'];
        $this->store->write('heizoel/deliveries.json', [
            ['id' => 'del_doc_1', 'meter_id' => $tank, 'date' => '2024-05-04', 'quantity' => 800, 'total_eur' => -7.5],
            ['id' => 'del_doc_2', 'meter_id' => 'm_heizoel_frueher', 'date' => '2019-03-12', 'quantity' => 2100],
            ['id' => 'del_doc_3', 'meter_id' => 'm_heizoel_frueher', 'date' => '2019-11-04', 'quantity' => 1800],
            ['id' => 'del_doc_4', 'date' => '2020-05-20', 'quantity' => 900],
        ]);
        $backup = new BackupService($this->store, $this->i18n);
        $report = $backup->import($backup->export(false), true);
        self::assertSame($example['unlinked'], $report['unlinked'], "$lang: unlinked wie der Server");
        self::assertSame($example['outdated'], $report['outdated'], "$lang: outdated wie der Server");
        self::assertSame($example['problems'], $report['problems']);
        self::assertSame($example['dry_run'], $report['dry_run']);
        foreach ($example['utilities'] as $u => $pots) {
            foreach ($pots as $pot => $n) self::assertSame($n, $report['utilities'][$u][$pot] ?? null, "$lang: $u/$pot im Beispiel");
        }
        // der Trockenlauf nennt `unlinked` unter den Teilen des Berichts
        $flat = self::flat($raw);
        self::assertMatchesRegularExpression('/`\?dry_run=1`[^.]*`untouched`[^)]*`unlinked`[^)]*`outdated`\)/u', $flat, "$lang: Trockenlauf nennt unlinked und outdated");
        // die Meldung des Beispiels ist die des Katalogs (bis v3.14 stand im deutschen Beispiel noch „Das Backup ist …“)
        $msg = str_replace('{count}', '3', (string)$cat['errors']['backup']['invalid']);
        self::assertStringContainsString('"error": ' . json_encode($msg, JSON_UNESCAPED_UNICODE), $flat, "$lang: Meldung errors.backup.invalid");
        // Bestand: Verweise ins Leere mit der Wirkung notice, gezählt unter unlinked
        self::assertSame(1, preg_match('/<!-- doc-claim: data-issues-parity -->(.*?)<!-- \/doc-claim -->/s', $raw, $p));
        foreach (['`unlinked`', '`outdated`', '`notice`', '`kept`'] as $s) self::assertStringContainsString($s, $p[1], "$lang: Parität nennt $s");
        // die Wirkung „bleibt“ sagt nicht mehr, eine Sicherung lasse sich erst nach dem Korrigieren einspielen: Sie ist der
        // Anfang des Hinweises (der sagt, die Sicherung spiele sich ein), in allen sieben Sprachen
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $l) {
            $diag = $this->cat($l)['settings']['diag'];
            self::assertStringStartsWith((string)$diag['effectKept'], (string)$diag['effectNotice'], "$l: effectKept");
            self::assertStringNotContainsString(';', (string)$diag['effectKept'], "$l: effectKept ohne Zusatz zur Sicherung");
        }
    }

    #[DataProvider('langs')]
    public function testTheUiReferenceNamesTheHintWithTheNamesOfTheApp(string $lang, string $dir): void
    {
        $cat = $this->cat($lang);
        $doc = $this->doc("$dir/referenz/ansichten.md");
        $start = mb_strpos($doc, $lang === 'de' ? '**Sicherung und Wiederherstellung (v2.6.0):**' : '**Backup and restore (v2.6.0):**');
        self::assertNotFalse($start, "$lang: Abschnitt Sicherung");
        $section = mb_substr($doc, $start, 3000);
        $q = $lang === 'de' ? ['„', '“'] : ['“', '”'];
        foreach ([
            '**' . $this->hintName($lang) . '**',
            $q[0] . $cat['settings']['backup']['previewTitle'] . $q[1],
            $q[0] . $cat['settings']['page']['system']['title'] . $q[1],
            $q[0] . $cat['settings']['diag']['title'] . $q[1],
            // eine Zeile des Hinweises, wie die Vorschau sie baut: Verbrauchsart – Topf: Anzahl
            $cat['utilityNames']['heizoel'] . ' – ' . $cat['settings']['backup']['pot']['deliveries'] . ': 2',
            // v3.14.0 — der zweite Hinweis: Werte nach älteren Regeln, je Topf (Verbrauchsart – Topf oder Topf oben)
            $this->inSentence($lang, 'outdatedIntro'),
            $q[0] . $cat['utilityNames']['strom'] . ' – ' . $cat['settings']['backup']['pot']['readings'] . ': 1' . $q[1],
            $q[0] . $cat['settings']['backup']['top']['settings'] . ': 1' . $q[1],
        ] as $s) {
            self::assertStringContainsString($s, $section, "$lang: $s");
        }
        // der Katalogtext nennt dieselben Seiten über Platzhalter (settings-data.js setzt sie aus dem Katalog)
        $js = (string)file_get_contents($this->root() . '/public/js/views/settings-data.js');
        foreach (['unlinkedIntro', 'outdatedIntro'] as $key) {
            $intro = (string)$cat['settings']['backup'][$key];
            self::assertStringContainsString('{page}', $intro, $key);
            self::assertStringContainsString('{diag}', $intro, $key);
            self::assertStringContainsString("rich('settings.backup.$key', { page: t('settings.page.system.title'), diag: t('settings.diag.title') })", $js);
        }
    }

    #[DataProvider('langs')]
    public function testOperationsAndTroubleshootingSayWhatHappens(string $lang, string $dir): void
    {
        $name = '**' . $this->hintName($lang) . '**';
        $old = $this->inSentence($lang, 'outdatedIntro');   // v3.14.0 — der zweite Hinweis (Werte nach älteren Regeln)
        $docker = $this->doc("$dir/betrieb/docker.md");
        // v3.15.0 (#119) — der folgende Punkt heißt „Gespeicherte Sicherungen“ (vorher „Snapshots“)
        self::assertSame(1, preg_match($lang === 'de' ? '/\*\*Wiederherstellen:\*\*(.*?)\*\*Gespeicherte Sicherungen\*\*/u' : '/\*\*Restore:\*\*(.*?)\*\*Stored backups\*\*/u', $docker, $m), "$lang: Wiederherstellen");
        foreach (['(v3.14.0)', $name, $old, 'v3.13'] as $s) {
            self::assertStringContainsString($s, $m[1], "$lang docker: $s");
        }
        $row = array_values(array_filter(explode("\n", (string)file_get_contents($this->root() . "/$dir/betrieb/fehlersuche.md")),
            fn($l) => str_starts_with($l, $lang === 'de' ? '| Eine Sicherung lässt sich nicht einspielen' : '| A backup import is rejected')))[0] ?? '';
        self::assertNotSame('', $row, "$lang: Zeile der Fehlersuche");
        // die Fundstelle, wie der Dialog von 3.13 sie zeigte (Katalogtext ohne das Feld), und der Weg
        $finding = trim((string)preg_replace('/^.*\{field\}\S*\s*/u', '', (string)$this->cat($lang)['settings']['backup']['problem']['reference']));
        foreach (['(v3.14.0)', $name, $finding, 'v3.13', $old] as $s) {
            self::assertStringContainsString($s, $row, "$lang Fehlersuche: $s");
        }
    }
}
