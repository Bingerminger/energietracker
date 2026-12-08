<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Inbox\FolderIntake;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket C6) — Was die Anleitungen über das Schreibrecht im überwachten Ordner und über „Neue Adresse
 * übernehmen“ sagen, hängt an Code, Katalog und Image (Lehre 31). Deutsch und Englisch.
 *   - Die Ablagen heißen wie in FolderIntake, in jeder Sprache gleich (auch im Hinweis des Posteingangs).
 *   - „Ein Neustart gibt der App nur den Ordner selbst zurück“: Das Image stellt beim Start nur den Ordner aus
 *     `ET_INBOX_DIR` auf www-data, nicht rekursiv (docker/entrypoint.sh).
 *   - Der Knopf heißt in der Anleitung wie im Katalog.
 */
final class InboxFolderRightsDocsTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string)preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel));
    }

    /** @return array<string,mixed> */
    private static function catalog(string $lang): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
    }

    public function testTheInboxGuideExplainsWriteAccessWithTheStoresOfTheCode(): void
    {
        $claims = [
            // v3.14.0 (W2-42) — ohne Schreibrecht liest kein Weg ein (FolderIntake::scan, `blocked`)
            'de' => ['docs/anleitungen/posteingang.md', '#### Schreibrecht im Ordner *(v3.14.0)*', 'Ohne Schreibrecht** liest die App keine Datei aus dem Ordner ein, auf keinem Weg',
                'es entstehen keine Dokumente, keine Doppel und keine Benachrichtigungen', 'Darf die App wieder schreiben, liest der nächste Lauf die Dateien ganz normal ein.',
                'Legst du aber einen Ordner über das Netz an', '(#schreibrecht-im-ordner-v3140)'],
            'en' => ['docs/en/anleitungen/posteingang.md', '#### Write access in the folder *(v3.14.0)*', 'Without write access** the app reads no file from the folder, on no path',
                'no documents, no duplicates and no notifications come of them', 'Once the app may write again, the next run reads the files in as usual.',
                'But if you create a folder over the network,', '(#write-access-in-the-folder-v3140)'],
        ];
        $stores = ['de' => '**verschiebt** sie danach nach `' . FolderIntake::DONE . '/` oder `' . FolderIntake::FAILED . '/`.',
                   'en' => 'then **moves** it to `' . FolderIntake::DONE . '/` or `' . FolderIntake::FAILED . '/`.'];
        foreach ($claims as $lang => $list) {
            $rel = array_shift($list);
            $want = $list;
            $text = self::read($rel);
            self::assertStringContainsString('<a id="inbox-folder-rights"></a>', $text, "$lang: Sprungmarke aus dem Hinweis im Posteingang");
            self::assertStringContainsString('`folder.writable: false`', $text, "$lang: Feld der API");
            self::assertStringContainsString('`blocked: "not_writable"`', $text, "$lang: Grund am Lauf");
            self::assertStringContainsString($stores[$lang], $text, "$lang: Ablagen wie im Code");
            foreach ($want as $w) self::assertStringContainsString($w, $text, "$lang: „{$w}“");
        }
        // der Hinweis im Posteingang nennt die Ablagen in jeder Sprache mit ihrem Namen aus dem Code
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $lang) {
            $hint = (string)(self::catalog($lang)['inbox']['folderReadOnly']['text'] ?? '');
            self::assertStringContainsString('{dir}', $hint, $lang);
            self::assertStringContainsString(FolderIntake::DONE, $hint, "$lang: Ablage „übernommen“");
            self::assertStringContainsString(FolderIntake::FAILED, $hint, "$lang: Ablage „fehler“");
        }
    }

    public function testARestartReturnsOnlyTheFolderItselfToTheApp(): void
    {
        $entry = (string)file_get_contents(dirname(__DIR__, 3) . '/docker/entrypoint.sh');
        self::assertStringContainsString('chown www-data:www-data "$ET_INBOX_DIR"', $entry, 'der Ordner selbst');
        self::assertStringNotContainsString('chown -R www-data:www-data "$ET_INBOX_DIR"', $entry, 'nicht rekursiv: Unterordner bleiben, wie sie sind');
        foreach (['docs/anleitungen/posteingang.md' => 'Den Ordner `posteingang` selbst gibt ihr ein Neustart der App zurück, seine Unterordner nicht.',
                  'docs/en/anleitungen/posteingang.md' => 'A restart of the app gives the `posteingang` folder itself back to the app, but not its subfolders.'] as $rel => $claim) {
            self::assertStringContainsString($claim, self::read($rel), $rel);
        }
    }

    public function testTheApiReferenceNamesTheField(): void
    {
        foreach (['docs/referenz/api.md' => '*(v3.14.0)* `writable`: Die App darf im Ordner', 'docs/en/referenz/api.md' => '*(v3.14.0)* `writable`: the app may write in the folder'] as $rel => $claim) {
            self::assertStringContainsString($claim, self::read($rel), $rel);
            // v3.14.0 (W2-42) — der Grund am Lauf steht so in der Antwort wie im Code
            self::assertStringContainsString('`"blocked": "not_writable"`', self::read($rel), "$rel: Grund am Lauf");
        }
        self::assertStringContainsString("return \$out + ['blocked' => 'not_writable'];", (string)file_get_contents(dirname(__DIR__, 3) . '/src/Services/Inbox/FolderIntake.php'));
    }

    public function testTheHomeAssistantGuideNamesTheButtonAsTheAppDoes(): void
    {
        foreach (['de' => 'docs/anleitungen/home-assistant.md', 'en' => 'docs/en/anleitungen/home-assistant.md'] as $lang => $rel) {
            $label = (string)(self::catalog($lang)['settings']['haNotify']['takeLocation'] ?? '');
            self::assertNotSame('', $label, $lang);
            $text = self::read($rel);
            self::assertStringContainsString($lang === 'de' ? "**„{$label}“**" : "**“{$label}”**", $text, "$lang: Knopf wie im Katalog");
            self::assertStringContainsString($lang === 'de' ? 'An die neue Adresse geht nichts, bevor du klickst.' : 'Nothing goes to the new address before you click.', $text, $lang);
            self::assertStringContainsString($lang === 'de' ? '(posteingang.md#schreibrecht-im-ordner-v3140)' : '(posteingang.md#write-access-in-the-folder-v3140)', $text, "$lang: Link auf das Schreibrecht");
        }
    }
}
