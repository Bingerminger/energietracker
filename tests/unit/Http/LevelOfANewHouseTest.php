<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Config\Utilities;
use Energietracker\Services\BackupService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Nutzungsstufe eines neuen Hauses: Solange die Einrichtung offen ist (`setup_pending`, nach dem ersten Start
 * oder „Ganz leer“), das Haus keine Werte hat und niemand eine Stufe gespeichert hat, gilt „Einsteiger“ (Liste „Erste
 * Schritte“: Grundlagen, „Du bist hier“, Stufenwahl), auch wenn danach von Hand schon ein Zähler entsteht, bis eine Stufe
 * gewählt ist. Installationen ohne gespeicherte Stufe aus der Zeit davor bleiben „Experte“: ohne `setup_pending` (Update
 * aus 3.13) und mit Werten auch mit `setup_pending` (unter 3.13 den Assistenten nur geschlossen). Regression mit den
 * Daten der mitgelieferten Sicherung, die seit 3.13 unverändert ist.
 */
#[CoversNothing]
final class LevelOfANewHouseTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array<string,mixed> */
    private function settings(): array
    {
        return (array)$this->json('GET', '/api/settings');
    }

    public function testANewHouseWithoutAChosenLevelIsBeginnerUntilALevelIsChosen(): void
    {
        $this->startServer(['language' => 'de']);
        $s = $this->settings();
        self::assertSame([true, 'new'], [$s['setup_pending'], $s['household_state']['state']], 'Vorbedingung: Erststart, neues Haus');
        self::assertSame('beginner', $s['ui_level'], 'neues Haus ohne gewählte Stufe: Einsteiger (Grundlagen)');

        // Assistent abgebrochen, ein Zähler von Hand: das Haus ist eingerichtet mit offenen Grundlagen, die Stufe bleibt
        $h = ['Content-Type: application/json', 'X-ET-Language: de'];
        self::assertSame(200, $this->request('POST', '/api/household/setup', $h, json_encode(['utilities' => ['strom']]))['status']);
        $s = $this->settings();
        self::assertSame(['setup', true], [$s['household_state']['state'], $s['setup_pending']], 'Vorbedingung: Zähler da, Einrichtung offen');
        self::assertSame('beginner', $s['ui_level'], 'nach einem Zähler von Hand weiter Einsteiger, bis eine Stufe gewählt ist');

        // eine gewählte Stufe gilt, auch „Experte“
        self::assertSame(200, $this->request('PATCH', '/api/settings', $h, json_encode(['ui_level' => 'expert']))['status']);
        self::assertSame('expert', $this->settings()['ui_level']);
        self::assertSame('expert', json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true)['ui_level'] ?? null, 'gespeichert');
    }

    /** Einrichtung abgeschlossen oder übersprungen, ohne gespeicherte Stufe (Bestand): Experte wie bisher. */
    public function testWithoutOpenSetupTheDefaultStaysExpert(): void
    {
        $this->startServer(['language' => 'de']);
        self::assertSame(200, $this->request('PATCH', '/api/settings', ['Content-Type: application/json'], json_encode(['setup_pending' => false]))['status']);
        $stored = json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true);
        self::assertSame([false, false], [$stored['setup_pending'] ?? null, array_key_exists('ui_level', $stored)], 'Vorbedingung: Einrichtung zu, keine Stufe gespeichert');
        self::assertSame('expert', $this->settings()['ui_level']);
    }

    /**
     * Regression: Daten aus 3.13 (die mitgelieferte Sicherung, ohne `ui_level` und ohne `setup_pending`) als Datenordner,
     * wie ihn ein Update vorfindet, und eingespielt: Experte.
     */
    public function testDataFromTheLastReleaseStayExpert(): void
    {
        $root = dirname(__DIR__, 3);
        $raw = (string)file_get_contents("$root/demo-data/energietracker-demo-backup.json");
        $payload = json_decode($raw, true);
        self::assertArrayNotHasKey('ui_level', $payload['settings'], 'Bestand ohne gespeicherte Stufe');
        self::assertArrayNotHasKey('setup_pending', $payload['settings'], 'Bestand ohne Merker des Assistenten');

        $this->startServer((array)$payload['settings'], [], false);
        foreach (BackupService::TOP_POTS as $pot => $file) {
            if ($pot !== 'settings' && array_key_exists($pot, $payload)) file_put_contents("{$this->dataDir}/$file", json_encode($payload[$pot]));
        }
        file_put_contents("{$this->dataDir}/meta.json", json_encode($payload['meta']));
        foreach (Utilities::keys() as $u) {
            @mkdir("{$this->dataDir}/$u");
            foreach (BackupService::UTILITY_POTS as $pot) {
                if (isset($payload['utilities'][$u][$pot])) file_put_contents("{$this->dataDir}/$u/$pot.json", json_encode($payload['utilities'][$u][$pot]));
            }
        }
        $s = $this->settings();
        self::assertContains($s['household_state']['state'], ['setup', 'ready'], 'Vorbedingung: eingerichtet');
        self::assertSame('expert', $s['ui_level'], 'Datenordner aus 3.13: Experte');

        $r = $this->request('POST', '/api/backup/import', ['Content-Type: application/json', 'X-ET-Language: de'], $raw);
        self::assertSame(200, $r['status'], substr($r['body'], 0, 300));
        self::assertSame('expert', $this->settings()['ui_level'], 'eingespielt: Experte');
    }

    /**
     * Einrichtung offen, keine gespeicherte Stufe, aber Werte im Haus: „Experte“ wie jede eingerichtete Installation. So
     * steht eine Installation aus 3.13 da, deren Assistent nur mit × oder Escape geschlossen wurde (`setup_pending` blieb
     * wahr; falsch setzten es nur „Überspringen“ und der Abschluss). Ihre Navigation zeigte nach dem Update sonst nur die
     * Seiten für Einsteiger.
     */
    public function testDataFromTheLastReleaseWithAnOpenSetupStayExpert(): void
    {
        $root = dirname(__DIR__, 3);
        $payload = json_decode((string)file_get_contents("$root/demo-data/energietracker-demo-backup.json"), true);
        self::assertArrayNotHasKey('ui_level', $payload['settings'], 'Bestand ohne gespeicherte Stufe');

        $this->startServer(['setup_pending' => true] + (array)$payload['settings'], [], false);
        foreach (BackupService::TOP_POTS as $pot => $file) {
            if ($pot !== 'settings' && array_key_exists($pot, $payload)) file_put_contents("{$this->dataDir}/$file", json_encode($payload[$pot]));
        }
        file_put_contents("{$this->dataDir}/meta.json", json_encode($payload['meta']));
        foreach (Utilities::keys() as $u) {
            @mkdir("{$this->dataDir}/$u");
            foreach (BackupService::UTILITY_POTS as $pot) {
                if (isset($payload['utilities'][$u][$pot])) file_put_contents("{$this->dataDir}/$u/$pot.json", json_encode($payload['utilities'][$u][$pot]));
            }
        }
        $stored = json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true);
        self::assertSame([true, false], [$stored['setup_pending'] ?? null, array_key_exists('ui_level', $stored)], 'Vorbedingung: Einrichtung offen, keine Stufe gespeichert');
        $s = $this->settings();
        self::assertSame(true, $s['setup_pending'], 'Vorbedingung: Einrichtung offen');
        self::assertContains($s['household_state']['state'], ['setup', 'ready'], 'Vorbedingung: Daten da, also eingerichtet');
        self::assertSame('expert', $s['ui_level'], 'Datenordner aus 3.13 mit offener Einrichtung: Experte');
    }

    /**
     * Die Referenz der Einstellungen nennt die drei Bedingungen der Vorgabe „Einsteiger“, die die Tests oben am Server
     * prüfen: Einrichtung offen, keine Werte (ein Zähler allein zählt nicht), keine Stufe gespeichert.
     */
    public function testTheSettingsReferenceNamesTheThreeConditions(): void
    {
        $root = dirname(__DIR__, 3);
        $want = [
            'docs/referenz/einstellungen.md'    => ['Solange die Einrichtung offen ist (`setup_pending`', 'das Haus noch keine Werte hat (ein Zähler allein zählt nicht)', 'keine Stufe gespeichert ist, gilt Einsteiger'],
            'docs/en/referenz/einstellungen.md' => ['While setup is open (`setup_pending`', 'the home has no values yet (a meter on its own does not count)', 'no level is stored, Beginner applies'],
        ];
        foreach ($want as $file => $needles) {
            $rows = array_values(array_filter(explode("\n", (string)file_get_contents("$root/$file")), fn(string $l): bool => str_starts_with($l, '| `ui_level` |')));
            self::assertCount(1, $rows, "$file: Zeile `ui_level`");
            foreach ($needles as $n) self::assertStringContainsString($n, $rows[0], "$file: „{$n}“");
        }
    }

    /**
     * Die Regel liest „keine Werte“ aus der angehängten Quelle (App: DemoService::isEmptyApartFromMeters). Ohne Quelle weiß
     * sie es nicht und bleibt bei der Vorgabe „Experte“; mit Quelle entscheidet deren Antwort.
     */
    public function testWithoutASourceTheDefaultStaysExpert(): void
    {
        $this->dataDir = sys_get_temp_dir() . '/et-level-' . bin2hex(random_bytes(4));
        mkdir($this->dataDir, 0755, true);
        file_put_contents($this->dataDir . '/settings.json', json_encode(['setup_pending' => true]));
        $settings = new \Energietracker\Services\SettingsService(new \Energietracker\Storage\JsonStore($this->dataDir));
        self::assertSame('expert', $settings->all()['ui_level'], 'ohne Quelle: Vorgabe');
        $settings->attachValuesCheck(fn(): bool => true);
        self::assertSame('beginner', $settings->all()['ui_level'], 'Quelle: keine Werte');
        $settings->attachValuesCheck(fn(): bool => false);
        self::assertSame('expert', $settings->all()['ui_level'], 'Quelle: Werte da');
    }

    /**
     * Ein Zähler von Hand allein ist noch kein Wert: Einsteiger. Mit dem ersten Stand hat das Haus Werte, und ohne gewählte
     * Stufe gilt wieder die Vorgabe „Experte“.
     */
    public function testTheFirstValueEndsTheBeginnerDefault(): void
    {
        $this->startServer(['language' => 'de']);
        $h = ['Content-Type: application/json', 'X-ET-Language: de'];
        self::assertSame(200, $this->request('POST', '/api/household/setup', $h, json_encode(['utilities' => ['strom']]))['status']);
        self::assertSame('beginner', $this->settings()['ui_level'], 'Zähler von Hand ohne Stand: Einsteiger');

        $meters = (array)$this->json('GET', '/api/utility/strom/meters');
        self::assertCount(1, $meters, 'Vorbedingung: ein Zähler');
        $r = $this->request('POST', '/api/utility/strom/readings', $h, json_encode(['meter_id' => $meters[0]['id'], 'date' => '2025-01-01', 'counter' => 1000]));
        self::assertSame(201, $r['status'], substr($r['body'], 0, 300));
        $s = $this->settings();
        self::assertSame(true, $s['setup_pending'], 'Vorbedingung: Einrichtung weiter offen');
        self::assertSame('expert', $s['ui_level'], 'mit dem ersten Stand: Vorgabe „Experte“');

        // der Stand allein, ohne seinen Eintrag im Verlauf (so liegen Stände aus Versionen vor dem Verlauf): Experte
        $activity = $this->dataDir . '/activity.json';
        self::assertNotSame([], json_decode((string)file_get_contents($activity), true), 'Vorbedingung: der Stand steht im Verlauf');
        file_put_contents($activity, '[]');
        self::assertSame('expert', $this->settings()['ui_level'], 'Stand ohne Verlauf: Experte');
    }
}
