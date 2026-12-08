<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\HouseholdService;
use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Onboarding O5, Nachtrag) — `setup_equipment`: die Ausstattung aus dem Schritt „Womit?“ des
 * Einrichtungsassistenten (Wärmepumpe, Speicher, E-Auto, PV). Bis O5 speicherte der Assistent diese Antworten nicht;
 * zur Miete und in der Wohnung empfahl er das Messkonzept (conceptStepFor), die Liste „Erste Schritte“ nicht. Jetzt
 * schreibt der Assistent die Liste, und beide rufen eine Regel (public/js/lib/onboarding-steps.js conceptRecommended).
 */
#[CoversClass(SettingsService::class)]
final class SetupEquipmentSettingTest extends ServiceTestCase
{
    private function source(string $rel): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
    }

    public function testEmptyByDefault(): void
    {
        self::assertArrayHasKey('setup_equipment', $this->settings->all());
        self::assertSame([], $this->settings->all()['setup_equipment']);
    }

    public function testKnownWordsAreStoredInTheirOrderAndEmptyIsNone(): void
    {
        $this->settings->set(['setup_equipment' => ['pv', 'ev', 'heat_pump', 'pv']]);
        self::assertSame(['heat_pump', 'ev', 'pv'], $this->settings->get('setup_equipment'), 'Reihenfolge von SETUP_EQUIPMENT, ohne Doppel');
        $this->settings->set(['setup_equipment' => SettingsService::SETUP_EQUIPMENT]);
        self::assertSame(SettingsService::SETUP_EQUIPMENT, $this->settings->get('setup_equipment'));
        foreach ([[], null, ''] as $none) {
            $this->settings->set(['setup_equipment' => $none]);
            self::assertSame([], $this->settings->get('setup_equipment'), 'leer = nichts gewählt: ' . var_export($none, true));
        }
    }

    public function testUnknownWordsTextAndMapsAreRejected(): void
    {
        foreach ([['sauna'], 'heat_pump', ['heat_pump' => true], [['ev']], [1]] as $bad) {
            try {
                $this->settings->set(['setup_equipment' => $bad]);
                self::fail('angenommen: ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                self::assertSame([], $this->settings->get('setup_equipment'), 'nichts gespeichert: ' . json_encode($bad));
            }
        }
    }

    public function testNeuAnfangenGanzLeerTakesItAlong(): void
    {
        // Neu anfangen „ganz leer“ setzt die Einstellungen wie nach dem Erststart, außer HouseholdService::KEEP_SETTINGS
        self::assertNotContains('setup_equipment', HouseholdService::KEEP_SETTINGS);
    }

    public function testAssistantListAndServerSpeakTheSameWords(): void
    {
        $steps = $this->source('public/js/lib/onboarding-steps.js');
        self::assertSame(1, preg_match("/export const EQUIPMENT = \\[([^\\]]*)\\]/", $steps, $m), 'EQUIPMENT in der Liste');
        preg_match_all("/'([a-z_]+)'/", $m[1], $words);
        self::assertSame(SettingsService::SETUP_EQUIPMENT, $words[1], 'Liste und Server: dieselben Wörter in derselben Reihenfolge');
        $wizard = $this->source('public/js/components/setup-wizard.js');
        self::assertStringContainsString("setup_equipment: equipmentFor(a),", $wizard, 'der Assistent speichert die Ausstattung am Schluss');
        self::assertStringContainsString("import { conceptRecommended, EQUIPMENT } from '../lib/onboarding-steps.js';", $wizard, 'eine Regel, aus der Liste');
        // v3.14.0 — die Antworten der Einrichtung (wie setup_way) ändert nur die Verwaltung; ein Mitglied schließt den
        // Assistenten mit „Meine Einstellungen“ ab und schreibt keine davon (SettingsRoleMapTest, RoleTableDocsTest)
        $boot = $this->source('src/bootstrap.php');
        self::assertSame(1, preg_match('/ADMIN_SETTINGS = \[(.*?)\];/s', $boot, $mm));
        self::assertStringContainsString("'setup_equipment'", $mm[1]);
        self::assertSame(1, preg_match('/MEMBER_SETTINGS = \[(.*?)\];/s', $boot, $mm));
        self::assertStringNotContainsString("'setup_equipment'", $mm[1]);
    }
}
