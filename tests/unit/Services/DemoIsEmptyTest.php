<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\BackupService;
use Energietracker\Services\DemoService;
use Energietracker\Services\I18nService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Onboarding O1, Baustein 6, Bruchstelle 20) — DemoService::isEmpty zählt jeden Topf der Sicherung. Bis v3.13
 * zählten nur Ablesungen, Lieferungen, Zeiträume und Verträge: Ein Haushalt nur mit Zählern, Rechnungen oder Personen
 * galt als leer, und die Einrichtung spielte den Beispielhaushalt ohne Rückfrage darüber. Was die App selbst holt oder
 * einstellt (Einstellungen, Temperaturen, Börsenpreise, Personen mit Zugang), ist kein Haushalt.
 *
 * Eigener Speicher wie DemoServiceTest: ServiceTestCase legt Zähler an.
 */
#[CoversClass(DemoService::class)]
final class DemoIsEmptyTest extends TestCase
{
    private string $dir;
    private JsonStore $store;

    protected function setUp(): void
    {
        $tmp = sys_get_temp_dir() . '/et-empty-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
        $this->store = new JsonStore($this->dir);
        (new Migrator($this->store))->initFresh();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** @param list<string> $accounts Kennungen der Zugänge */
    private function demo(array $accounts = []): DemoService
    {
        $i18n = new I18nService(dirname(__DIR__, 3) . '/public/locales', new SettingsService($this->store));
        $d = new DemoService($this->store, new BackupService($this->store, $i18n), $i18n);
        $d->attachAccounts(fn(): array => array_map(fn(string $id): array => ['id' => $id, 'name' => 'x', 'role' => 'admin'], $accounts));
        return $d;
    }

    public function testAFreshInstallationIsEmptyEvenWithWhatTheAppFetchesItself(): void
    {
        self::assertTrue($this->demo()->isEmpty(), 'nach dem Erststart');
        $this->store->write('settings.json', ['language' => 'fr', 'active_utilities' => ['strom']]);
        $this->store->write('temperatures.json', ['2026-01-01' => ['avg' => 1.0, 'min' => -2.0, 'max' => 3.0, 'source' => 'open-meteo']]);
        $this->store->write('market_prices.json', [['month' => '2026-01', 'ct_per_kwh' => 9.1]]);
        $this->store->write('intervals.json', ['series' => [['id' => 'p-de-lu-2026', 'kind' => 'price', 'area' => 'DE-LU', 'year' => 2026]], 'samples' => (object)[]]);
        $this->store->write('people.json', ['last_no' => 1, 'people' => [['id' => 'u_admin', 'no' => 1, 'name' => 'Admin', 'role' => 'admin', 'deleted_at' => null]]]);
        self::assertTrue($this->demo(['u_admin'])->isEmpty(), 'Einstellungen, Wetter, Börsenpreise und Personen mit Zugang sind kein Haushalt');
    }

    /** Je Topf ein Eintrag: Der Haushalt ist nicht mehr leer (jeder Topf der Sicherung außer den ausgenommenen). */
    public function testEveryPotOfTheBackupCounts(): void
    {
        $rows = [];
        foreach (Utilities::keys() as $u) {
            foreach (BackupService::UTILITY_POTS as $pot) $rows["$u/$pot.json"] = [['id' => 'x_1', 'meter_id' => "m_{$u}_1"]];
        }
        foreach (BackupService::TOP_POTS as $pot => $file) {
            if (in_array($pot, DemoService::NOT_HOUSEHOLD_DATA, true)) continue;
            $rows[$file] = match ($pot) {
                'people'    => ['last_no' => 1, 'people' => [['id' => 'u_ohne', 'no' => 1, 'name' => 'Ohne Zugang', 'role' => 'member', 'deleted_at' => null]]],
                'intervals' => ['series' => [['id' => 'e-strom-m_1-2026', 'kind' => 'energy', 'utility' => 'strom', 'meter_id' => 'm_1', 'year' => 2026]], 'samples' => (object)[]],
                'recommendations_dismissed' => ['rec_1' => '2027-01-01'],
                default     => [['id' => 'x_1']],
            };
        }
        self::assertGreaterThan(70, count($rows), 'alle neun Arten mit sieben Töpfen und die Töpfe oben');
        foreach ($rows as $file => $content) {
            $before = $this->store->exists($file) ? $this->store->read($file, []) : null;
            $this->store->write($file, $content);
            self::assertFalse($this->demo()->isEmpty(), "$file zählt");
            $before === null ? $this->store->delete($file) : $this->store->write($file, $before);
            self::assertTrue($this->demo()->isEmpty(), "$file zurückgesetzt");
        }
        // ein Stützwert einer Reihe (Home Assistant) zählt wie eine Reihe; eine gelöschte Person nicht
        $this->store->write('intervals.json', ['series' => [], 'samples' => ['strom/m_1' => ['ts' => 1, 'counter' => 2.0]]]);
        self::assertFalse($this->demo()->isEmpty(), 'Stützwert');
        $this->store->write('intervals.json', ['series' => [], 'samples' => (object)[]]);
        $this->store->write('people.json', ['last_no' => 1, 'people' => [['id' => 'u_weg', 'no' => 1, 'name' => 'Weg', 'role' => 'member', 'deleted_at' => '2026-01-01']]]);
        self::assertTrue($this->demo()->isEmpty(), 'gelöschte Person');
    }

    public function testAMeterOrABillAloneIsNoLongerEmptyAndTheStatusSaysSo(): void
    {
        $this->store->write('strom/meters.json', [['id' => 'm_strom_1', 'name' => 'Haus', 'devices' => []]]);
        $d = $this->demo();
        self::assertFalse($d->isEmpty(), 'ein Zähler ohne Ablesung ist ein Haushalt');
        self::assertFalse($d->status()['is_empty']);
        $this->store->write('strom/meters.json', []);
        $this->store->write('gas/bills.json', [['id' => 'b_1', 'period_from' => '2025-01-01', 'period_to' => '2025-12-31']]);
        self::assertFalse($this->demo()->isEmpty(), 'eine Rechnung ohne Zähler');
    }
}
