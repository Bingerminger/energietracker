<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Onboarding O2+O3) — `setup_way`: der Weg der Werte aus dem Einrichtungsassistenten (O2 schreibt ihn), die
 * Liste „Erste Schritte“ liest ihn (O3). Beide sprechen dieselben Wörter wie der Server: der Assistent über
 * WAY_SETTINGS, die Liste über Vergleiche mit `settings.setup_way`.
 * v3.14.0 (O6, D4) — getrennt in laufend (`setup_way`: hand, homeassistant, docs, later) und einmalig (`setup_source`:
 * none, move, docs; der Assistent über SOURCE_SETTINGS). Der Umzug stand bis dahin als `move` unter `setup_way` und gilt
 * so gespeichert beim Lesen als `setup_source` (testAMoveStoredAsWayIsReadAsSource).
 */
#[CoversClass(SettingsService::class)]
final class SetupWaySettingTest extends ServiceTestCase
{
    private function source(string $rel): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
    }

    public function testNullByDefault(): void
    {
        self::assertArrayHasKey('setup_way', $this->settings->all());
        self::assertNull($this->settings->all()['setup_way']);
    }

    public function testEveryWayIsStoredAndEmptyIsNone(): void
    {
        foreach (SettingsService::SETUP_WAYS as $way) {
            $this->settings->set(['setup_way' => $way]);
            self::assertSame($way, $this->settings->get('setup_way'));
        }
        $this->settings->set(['setup_way' => '']);
        self::assertNull($this->settings->get('setup_way'), 'leer = nicht gewählt');
    }

    public function testTheAnswerIdOfTheAssistantIsNotAWay(): void
    {
        // Im Assistenten heißt die Antwort „ha“; gespeichert wird „homeassistant“
        $this->expectException(\InvalidArgumentException::class);
        $this->settings->set(['setup_way' => 'ha']);
    }

    public function testEverySourceIsStoredAndNoneIsAnAnswer(): void
    {
        self::assertNull($this->settings->all()['setup_source']);
        foreach (SettingsService::SETUP_SOURCES as $src) {
            $this->settings->set(['setup_source' => $src]);
            self::assertSame($src, $this->settings->get('setup_source'));
        }
        $this->settings->set(['setup_source' => 'none']);
        self::assertSame('none', $this->settings->get('setup_source'), '„none“ heißt „noch keine Daten“, nicht leer');
        $this->settings->set(['setup_source' => '']);
        self::assertNull($this->settings->get('setup_source'), 'leer = nicht gewählt');
    }

    public function testAMoveStoredAsWayIsReadAsSource(): void
    {
        $this->store->write('settings.json', ['setup_way' => 'move'] + (array)$this->store->read('settings.json', []));
        self::assertNull($this->settings->get('setup_way'), 'laufend: nichts gewählt');
        self::assertSame('move', $this->settings->get('setup_source'), 'einmalig: der Umzug');
        $this->store->write('settings.json', ['setup_way' => 'move', 'setup_source' => 'docs'] + (array)$this->store->read('settings.json', []));
        self::assertSame('docs', $this->settings->get('setup_source'), 'ein gespeicherter einmaliger Weg geht vor');
        $this->expectException(\InvalidArgumentException::class);
        $this->settings->set(['setup_way' => 'move']);
    }

    /** v3.14.0 (O6) — umbenannt (bis dahin …SpeakTheWaysOfTheServer): beide Felder, laufend und einmalig. */
    public function testAssistantAndListSpeakTheWaysAndSourcesOfTheServer(): void
    {
        $wizard = $this->source('public/js/components/setup-wizard.js');
        foreach (['WAY_SETTINGS' => [SettingsService::SETUP_WAYS, ['docs', 'ha', 'hand', 'later']],
                  'SOURCE_SETTINGS' => [SettingsService::SETUP_SOURCES, ['docs', 'move', 'none']]] as $const => [$server, $answers]) {
            self::assertSame(1, preg_match('/export const ' . $const . ' = \{([^}]*)\}/', $wizard, $m), "$const im Assistenten");
            preg_match_all("/(\\w+): '([a-z]+)'/", $m[1], $pairs, PREG_SET_ORDER);
            $written = array_map(fn($p) => $p[2], $pairs);
            sort($written);
            sort($server);
            self::assertSame($server, $written, "$const: der Assistent schreibt genau die Werte des Servers");
            $keys = array_map(fn($p) => $p[1], $pairs);
            sort($keys);
            self::assertSame($answers, $keys, "$const: jede Antwort hat ihren Wert");
        }

        $list = $this->source('public/js/lib/onboarding-steps.js');
        foreach (['setup_way' => SettingsService::SETUP_WAYS, 'setup_source' => SettingsService::SETUP_SOURCES] as $key => $allowed) {
            preg_match_all("/$key === '([a-z]+)'/", $list, $read);
            self::assertNotEmpty($read[1], "die Liste liest $key");
            foreach (array_unique($read[1]) as $way) {
                self::assertContains($way, $allowed, "die Liste liest „{$way}“ unter $key, den der Server nicht kennt");
            }
        }
        self::assertGreaterThanOrEqual(1, preg_match_all("/setup_way === 'homeassistant'/", $list));
        self::assertGreaterThanOrEqual(1, preg_match_all("/setup_source === 'move'/", $list));
        self::assertGreaterThanOrEqual(1, preg_match_all("/setup_way === 'docs' \|\| settings\.setup_source === 'docs'/", $list), 'Rechnungen: laufend oder einmalig');
    }
}
