<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 — In der App für Home Assistant nennt der Hinweis „Automatische Updates“ den Schalter und den Weg zur App so,
 * wie Home Assistant 2026.12 sie in jeder Sprache zeigt (Frontend, `ui.panel.config.apps.dashboard.option.auto_update`,
 * Seitenleiste `panel.config`, Menüpunkt `ui.panel.config.dashboard.apps.main`). Sonst sucht man auf der Info-Seite ein
 * Wort, das es dort nicht gibt.
 */
#[CoversNothing]
final class HaAppWordingTest extends TestCase
{
    /** Wortlaute von Home Assistant 2026.12: [Schalter, Einstellungen, Apps] */
    private const HA = [
        'de' => ['Automatische Updates', 'Einstellungen', 'Apps'],
        'en' => ['Auto update', 'Settings', 'Apps'],
        'fr' => ['Mise à jour automatique', 'Paramètres', 'Applications'],
        'it' => ['Aggiornamento automatico', 'Impostazioni', 'Applicazioni'],
        'es' => ['Actualización automática', 'Configuración', 'Aplicaciones'],
        'pt' => ['Auto atualizar', 'Configuração', 'Apps'],
        'nl' => ['Automatisch bijwerken', 'Instellingen', 'Apps'],
    ];

    /** @return array<string, array{0:string}> */
    public static function langs(): array
    {
        return array_combine(array_keys(self::HA), array_map(static fn(string $l): array => [$l], array_keys(self::HA)));
    }

    #[DataProvider('langs')]
    public function testHintUsesTheWordsOfHomeAssistant(string $lang): void
    {
        $cat = json_decode((string)file_get_contents(dirname(__DIR__, 3) . "/public/locales/$lang.json"), true);
        [$auto, $settings, $apps] = self::HA[$lang];
        self::assertSame($auto, $cat['settings']['haApp']['autoUpdateName'] ?? null, "$lang: Schalter");
        self::assertSame("$settings → $apps → Energietracker", $cat['settings']['haApp']['pathValue'] ?? null, "$lang: Weg");
    }
}
