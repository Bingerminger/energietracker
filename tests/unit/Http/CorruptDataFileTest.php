<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.15.0 — Eine beschädigte Datendatei antwortet 503 mit Meldung (`errors.storage.corrupted`), in der Sprache der
 * Anfrage und mit dem Namen der Datei. Bis v3.15 kam in einem Haus mit offener Einrichtung (erster Start, noch keine
 * Stufe gewählt) 500 mit leerem Körper: Der Fehlerhandler übersetzte die Meldung, die Übersetzung las die Einstellungen,
 * die Einstellungen fragten für die Stufe „Einsteiger“, ob das Haus leer ist, und lasen dabei dieselbe kaputte Datei.
 * Die zweite Ausnahme fiel im Handler selbst, die dritte im Abschluss für fatale Fehler. Der Handler übersetzt jetzt
 * notfalls ohne Daten (I18nService::catalogText: Sprache der Anfrage, Katalog, keine Einstellungen).
 */
#[CoversNothing]
final class CorruptDataFileTest extends HttpServerTestCase
{
    /** @return array{0:int, 1:array<string,mixed>|null} Status und Körper (null = kein JSON) */
    private function get(string $path, string $lang = 'en'): array
    {
        $r = $this->request('GET', $path, ["X-ET-Language: $lang"]);
        $body = json_decode($r['body'], true);
        return [$r['status'], is_array($body) ? $body : null];
    }

    private function corrupt(string $file): void
    {
        $path = $this->dataDir . '/' . $file;
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0755, true);
        file_put_contents($path, '{kaputt');
    }

    /** Erster Start (Einrichtung offen, keine Stufe gespeichert): Posteingang und Ablesungen, Englisch und Deutsch. */
    public function testACorruptFileInAFreshHouseAnswers503WithItsMessage(): void
    {
        foreach (['inbox.json', 'strom/readings.json'] as $file) {
            $this->startServer(['language' => 'de']);
            $s = $this->json('GET', '/api/settings');
            self::assertTrue((bool)($s['setup_pending'] ?? false), 'Vorbedingung: Einrichtung offen');
            self::assertArrayNotHasKey('ui_level', (array)json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true), 'Vorbedingung: keine Stufe gespeichert');
            $this->corrupt($file);
            [$status, $body] = $this->get('/api/inbox');
            self::assertSame(503, $status, "$file: " . $this->serverLogTail(600));
            self::assertNotNull($body, "$file: Körper ist JSON");
            self::assertSame([false, 'errors.storage.corrupted'], [$body['success'] ?? null, $body['code'] ?? null], $file);
            self::assertStringStartsWith("The file $file is damaged (not valid JSON)", (string)($body['error'] ?? ''), 'in der Sprache der Anfrage');
            self::assertArrayNotHasKey('error_id', $body, 'erwartet, nicht verdeckt');
            // Deutsch (Sprache des Geräts) ebenso
            [$status, $body] = $this->get('/api/inbox', 'de');
            self::assertSame(503, $status);
            self::assertStringStartsWith("Die Datei $file ist beschädigt", (string)($body['error'] ?? ''));
        }
    }

    /** Eingerichtetes Haus (Stufe gespeichert): dieselbe Antwort, auch als Teil der Sammelanfrage der Startseite. */
    public function testASettledHouseAnswersTheSameAlsoInTheBundle(): void
    {
        $this->startServer(['language' => 'de', 'ui_level' => 'expert', 'setup_pending' => false]);
        $this->corrupt('inbox.json');
        [$status, $body] = $this->get('/api/inbox');
        self::assertSame([503, 'errors.storage.corrupted'], [$status, $body['code'] ?? null]);
        self::assertStringStartsWith('The file inbox.json is damaged', (string)($body['error'] ?? ''));
        [$status, $body] = $this->get('/api/dashboard?utilities=strom');
        self::assertSame(200, $status, 'die übrigen Teile kommen');
        $part = $body['data']['parts']['inbox'] ?? [];
        self::assertSame([503, 'errors.storage.corrupted'], [$part['status'] ?? null, $part['code'] ?? null]);
        self::assertStringStartsWith('The file inbox.json is damaged', (string)($part['error'] ?? ''));
        self::assertSame(200, $body['data']['parts']['consumption.strom']['status'] ?? null);
    }

    /** Kaputte Einstellungen: schon der Start scheitert, die Antwort ist trotzdem 503 mit Meldung (ohne Übersetzung). */
    public function testCorruptSettingsAnswer503WithAMessage(): void
    {
        $this->startServer(['language' => 'de']);
        $this->corrupt('settings.json');
        [$status, $body] = $this->get('/api/settings');
        self::assertSame([503, 'errors.storage.corrupted'], [$status, $body['code'] ?? null]);
        self::assertStringContainsString('settings.json', (string)($body['error'] ?? ''));
    }
}
