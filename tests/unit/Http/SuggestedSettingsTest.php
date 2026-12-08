<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 — `suggested_keys` in den Einstellungen: der Hinweis auf neue Versionen (Abruf bei GitHub), solange ihn niemand
 * gespeichert hat. Der Assistent schlägt ihn dann vor (Haken an, abwählbar); sonst zeigt er den gespeicherten Wert.
 *
 * Anlass: „Neu anfangen → Ganz leer“ behält `update_check` (HouseholdService::KEEP_SETTINGS), der Assistent danach
 * beginnt wie beim ersten Start und setzte den Haken wieder. Wer den Abruf abgeschaltet hatte, schaltete ihn mit
 * „Einrichten“ wieder ein.
 */
final class SuggestedSettingsTest extends HttpServerTestCase
{
    public function testTheUpdateCheckIsSuggestedOnlyUntilSomeoneStoresIt(): void
    {
        $this->startServer();
        $s = $this->json('GET', '/api/settings');
        self::assertSame(SettingsService::SUGGESTED_UNTIL_STORED, $s['suggested_keys'], 'Neuinstallation: vorgeschlagen');
        self::assertContains('update_check', $s['suggested_keys']);
        self::assertFalse($s['update_check'], 'der Wert bleibt die Vorgabe');

        // abgeschaltet gespeichert: nicht mehr vorgeschlagen (auch mit dem Wert der Vorgabe)
        self::assertNotContains('update_check', $this->json('PATCH', '/api/settings', ['update_check' => false])['suggested_keys']);

        // „Ganz leer“ behält ihn: weiter gespeichert, weiter nicht vorgeschlagen
        $r = $this->request('POST', '/api/household/reset', ['Content-Type: application/json'],
            json_encode(['mode' => 'empty', 'confirm' => 'NEU']));
        self::assertSame(200, $r['status'], $r['body']);
        $after = $this->json('GET', '/api/settings');
        self::assertSame([false, true, false], [$after['update_check'], $after['setup_pending'], in_array('update_check', $after['suggested_keys'], true)]);

        // kein Einstellungsschlüssel: zurückgeschickt steht er unter ignored_keys
        $back = $this->json('PATCH', '/api/settings', ['suggested_keys' => ['update_check']]);
        self::assertSame(['suggested_keys'], $back['ignored_keys']);
        self::assertNotContains('update_check', $back['suggested_keys']);
        self::assertNotContains('update_check', $this->json('POST', '/api/settings/country', ['country' => 'AT', 'profile' => true])['suggested_keys']);
    }

    /**
     * v3.14.0 — der Gebäudetyp: Der Assistent setzt ihn aus der Antwort auf „Wie wohnst du?“ (Wohnung, Haus), solange
     * niemand einen gespeichert hat; die Vorgabe „Ein-/Zweifamilienhaus“ allein ist keine Angabe. „Ganz leer“ behält ihn
     * nicht (er gehört zum Haushalt): danach wieder vorgeschlagen.
     */
    public function testTheBuildingTypeIsSuggestedOnlyUntilSomeoneStoresIt(): void
    {
        $this->startServer();
        $s = $this->json('GET', '/api/settings');
        self::assertContains('gebaeudetyp', $s['suggested_keys'], 'Neuinstallation: der Gebäudetyp ist nur die Vorgabe');
        self::assertSame('efh', $s['gebaeudetyp']);
        // gespeichert, auch mit dem Wert der Vorgabe: eine Angabe
        self::assertNotContains('gebaeudetyp', $this->json('PATCH', '/api/settings', ['gebaeudetyp' => 'efh'])['suggested_keys']);
        $r = $this->request('POST', '/api/household/reset', ['Content-Type: application/json'], json_encode(['mode' => 'empty', 'confirm' => 'NEU']));
        self::assertSame(200, $r['status'], $r['body']);
        self::assertContains('gebaeudetyp', $this->json('GET', '/api/settings')['suggested_keys'], 'nach „Ganz leer“ wieder nur die Vorgabe');
    }
}
