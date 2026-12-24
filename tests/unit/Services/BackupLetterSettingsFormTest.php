<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;
use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (N1033) — Angaben für Briefe in den Einstellungen einer Sicherung mit falscher Form (kein Text).
 *
 * Die Regel „Text oder nichts“ steht an zwei Stellen: im Import (`personal:<feld>`) und in SettingsService::problems. Seit
 * v3.14.0 übernimmt der Import einen Wert, den auch der Bestand meldet, wie gesichert (`outdated`). Das gilt für Liste,
 * Objekt und Wahrheitswert. **Eine Zahl** meldet der Bestand nicht; sie weist allein die Prüfung im Import ab. Die Prüfung
 * dort ist also nicht überflüssig (Klärung zum Aufräumen nach 3.14: erst die Liste galt, nicht die Zahl). Am Vertrag bleibt
 * jede falsche Form ein Problem (`personal:provider_address`, LetterDataTest).
 */
final class BackupLetterSettingsFormTest extends ServiceTestCase
{
    /** @return array<string, array{mixed, bool}> Form → abgewiesen? */
    public static function wrongForms(): array
    {
        return [
            'Liste' => [['Zora'], false], 'Objekt' => [['name' => 'Zora'], false], 'leere Liste' => [[], false],
            'wahr' => [true, false], 'falsch' => [false, false],
            'Zahl' => [42, true], 'Null als Zahl' => [0, true], 'Kommazahl' => [4.2, true],
        ];
    }

    #[DataProvider('wrongForms')]
    public function testAWrongFormInALetterField(mixed $value, bool $rejected): void
    {
        $backup = new BackupService($this->store, $this->i18n);
        $export = json_decode((string)json_encode($backup->export(false)), true);
        foreach (SettingsService::LETTER_KEYS as $key) {
            $bad = $export;
            $bad['settings'][$key] = $value;
            try {
                $report = $backup->import($bad, true);
            } catch (BackupInvalidException $e) {
                self::assertTrue($rejected, "$key: abgewiesen mit " . json_encode(array_column($e->problems, 'problem')));
                self::assertSame(["personal:$key"], array_column($e->problems, 'problem'), $key);
                continue;
            }
            self::assertFalse($rejected, "$key: angenommen, obwohl keine Angabe für Briefe als Zahl gilt");
            self::assertSame(['settings' => 1], (array)$report['outdated'], "$key: wie gesichert, als Hinweis gezählt");
            self::assertSame([], $report['problems'], $key);
        }
    }

    /** Gegenprobe: Text und nichts sind richtig, kein Hinweis. */
    public function testTextAndNothingAreFine(): void
    {
        $backup = new BackupService($this->store, $this->i18n);
        $export = json_decode((string)json_encode($backup->export(false)), true);
        foreach ([null, '', 'Zora Musterfrau'] as $value) {
            $ok = $export;
            foreach (SettingsService::LETTER_KEYS as $key) $ok['settings'][$key] = $value;
            $report = $backup->import($ok, true);
            self::assertSame([], (array)$report['outdated'], var_export($value, true));
            self::assertSame([], $report['problems'], var_export($value, true));
        }
    }
}
