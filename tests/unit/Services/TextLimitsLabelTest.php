<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Http\ErrorHandler;
use Energietracker\Services\I18nService;
use Energietracker\Support\CatalogText;
use Energietracker\Support\TextLimits;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — Die Meldung zu langer Texte (`errors.common.tooLong`) nennt das Feld mit seiner Bezeichnung aus dem Formular,
 * in der Sprache der Anfrage („„Notiz“ ist zu lang …“); ein Feld ohne Bezeichnung bekommt einen Satz ohne Feldnamen.
 * Code, Status und `detail` (`field` ist der technische Schlüssel, `max`, `length`) bleiben, wie sie waren. Bis dahin
 * nannte der Satz den Schlüssel („„notes“ ist zu lang …“).
 */
#[CoversClass(TextLimits::class)]
#[CoversClass(CatalogText::class)]
#[CoversClass(I18nService::class)]
final class TextLimitsLabelTest extends ServiceTestCase
{
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    /** Text ohne geschützte Leerzeichen der Typografie (fr), zum Vergleich. */
    private static function plain(string $s): string
    {
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $s);
    }

    public function testEveryFieldOfTheListHasALabelOrIsListedWithout(): void
    {
        foreach (TextLimits::FIELDS as $pot => $fields) {
            foreach (array_keys($fields) as $field) {
                self::assertTrue(isset(TextLimits::LABELS[$field]) xor in_array($field, TextLimits::WITHOUT_LABEL, true),
                    "$pot.$field: eine Bezeichnung oder ausdrücklich ohne");
            }
        }
        // jede Bezeichnung ist ein Text in allen sieben Sprachen (nicht der Schlüssel, ohne Platzhalter)
        foreach ([TextLimits::LABELS, TextLimits::INBOX_LABELS] as $map) {
            foreach ($map as $field => $key) {
                foreach (self::LANGS as $lang) {
                    $label = $this->i18n->t($key, [], $lang);
                    self::assertNotSame($key, $label, "$field ($lang)");
                    self::assertStringNotContainsString('{', $label, "$field ($lang)");
                }
            }
        }
    }

    public function testTheSentenceNamesTheFieldInTheLanguageOfTheRequest(): void
    {
        $e = TextLimits::tooLong('notes', 2000, 2001);
        self::assertSame('errors.common.tooLong', $e->key);
        self::assertSame('„Notizen“ ist zu lang: 2001 Zeichen, erlaubt sind höchstens 2000.', $this->i18n->t($e->key, $e->params, 'de'));
        self::assertSame('“Notes” is too long: 2001 characters, at most 2000 are allowed.', $this->i18n->t($e->key, $e->params, 'en'));
        // die Sprache der Anfrage, nicht die der Installation (so übersetzt die KI ihre Fehler, Mcp\Server::toolError)
        $this->settings->set(['language' => 'de']);
        self::assertSame('« Notes » est trop long : 2001 caractères, 2000 au maximum.', self::plain($this->i18n->t($e->key, $e->params, 'fr')));
        self::assertSame('‘Notities’ is te lang: 2001 tekens, hoogstens 2000 toegestaan.', $this->i18n->t($e->key, $e->params, 'nl'));
        // Zuständig, Titel und die Notiz im Verlauf
        self::assertSame('„Zuständig“ ist zu lang: 61 Zeichen, erlaubt sind höchstens 60.', $this->i18n->t('errors.common.tooLong', TextLimits::tooLong('assignee', 60, 61)->params, 'de'));
        self::assertSame('“Responsible” is too long: 61 characters, at most 60 are allowed.', $this->i18n->t('errors.common.tooLong', TextLimits::tooLong('assignee', 60, 61)->params, 'en'));
        self::assertSame('„Notiz“ ist zu lang: 501 Zeichen, erlaubt sind höchstens 500.', $this->i18n->t('errors.common.tooLong', TextLimits::tooLong('note', 500, 501)->params, 'de'));
        // ein Feld im Posteingang mit seiner Bezeichnung dort
        $inbox = TextLimits::tooLong('supplier', 200, 201, TextLimits::INBOX_LABELS);
        self::assertSame('„Versorger“ ist zu lang: 201 Zeichen, erlaubt sind höchstens 200.', $this->i18n->t($inbox->key, $inbox->params, 'de'));
    }

    public function testAFieldWithoutALabelGetsASentenceWithoutAFieldName(): void
    {
        $e = TextLimits::tooLong('obis', 200, 201, TextLimits::INBOX_LABELS);
        self::assertSame('Der Text ist zu lang: 201 Zeichen, erlaubt sind höchstens 200.', $this->i18n->t($e->key, $e->params, 'de'));
        self::assertSame('The text is too long: 201 characters, at most 200 are allowed.', $this->i18n->t($e->key, $e->params, 'en'));
        foreach (self::LANGS as $lang) {
            $text = $this->i18n->t($e->key, $e->params, $lang);
            self::assertStringNotContainsString('obis', $text, $lang);
            self::assertStringNotContainsString('{', $text, $lang);
            self::assertStringContainsString('201', $text, $lang);
        }
    }

    /** `detail` bleibt technisch: der Schlüssel des Felds, Grenze und Länge als Zahl, keine Bezeichnung. */
    public function testTheDetailStaysTheTechnicalKey(): void
    {
        self::assertSame(['field' => 'notes', 'max' => 2000, 'length' => 2001], ErrorHandler::fieldDetail(TextLimits::tooLong('notes', 2000, 2001)));
        self::assertSame(['field' => 'obis', 'max' => 200, 'length' => 201], ErrorHandler::fieldDetail(TextLimits::tooLong('obis', 200, 201, TextLimits::INBOX_LABELS)));
    }

    /** Ein Zeilenfehler des Imports nennt die Bezeichnung in seinem Satz (die Meldung je Zeile). */
    public function testARowErrorOfTheImportNamesTheLabel(): void
    {
        $mid = (string)$this->meters->list('gas')[0]['id'];
        $r = $this->readings->upsertMany('gas', $mid, [['date' => '2025-03-01', 'counter' => 10.0, 'note' => str_repeat('n', TextLimits::NOTE + 1), 'line' => 2]]);
        self::assertSame(1, $r['skipped']);
        self::assertStringContainsString('„Notiz“ ist zu lang: 2001 Zeichen, erlaubt sind höchstens 2000.', $r['errors'][0]);
    }
}
