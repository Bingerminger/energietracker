<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\ContractService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (B3, E55) — Kennung „§ 14a Modul 2“ am Stromvertrag (`grid_module2`): Der Vertrag gehört zu einem eigenen
 * Zählpunkt der steuerbaren Verbrauchseinrichtung mit reduziertem Arbeitspreis (BK8-22/010-A Tenor 2). Additiv, nur
 * Strom, nur `true` wird gespeichert, nicht zusammen mit Modul 1 (Rn. 110), übersteht das Backup.
 * Erfundener Haushalt: Strom, Zähler „Wärmepumpe“, Tarif „Wärmepumpe“ ab 01.01.2026.
 */
#[CoversClass(ContractService::class)]
final class GridModule2ContractTest extends ServiceTestCase
{
    /** @param array<string,mixed> $more */
    private function create(array $more, string $u = 'strom'): array
    {
        return $this->contracts->create($u, $more + ['meter_id' => $this->meters->defaultId($u), 'provider' => 'Stadtwerke Musterstadt',
            'tariff_name' => 'Wärmepumpe', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 24.0]]]);
    }

    private function code(\Closure $fn): ?string
    {
        try { $fn(); } catch (LocalizedException $e) { return $e->key; }
        return null;
    }

    public function testOnlyTrueIsStoredAndTheOneRuleForBooleansApplies(): void
    {
        $c = $this->create(['grid_module2' => true]);
        self::assertTrue($c['grid_module2']);
        self::assertSame(2, ContractService::gridModuleOf($c, '2026-06-01'));
        // „ja“ als Text wie jedes andere Schaltfeld (Support\Input::bool), „nein“ und null entfernen das Feld
        self::assertTrue($this->create(['grid_module2' => 'ja'])['grid_module2']);
        foreach ([false, 'nein', null, ''] as $v) {
            self::assertArrayNotHasKey('grid_module2', $this->create(['grid_module2' => $v]), var_export($v, true));
        }
        self::assertSame('errors.common.boolExpected', $this->code(fn() => $this->create(['grid_module2' => 'vielleicht'])));
        // umschalten am gespeicherten Vertrag
        $id = (string)$c['id'];
        self::assertArrayNotHasKey('grid_module2', $this->contracts->update('strom', $id, ['grid_module2' => false]));
        self::assertTrue($this->contracts->update('strom', $id, ['grid_module2' => true])['grid_module2']);
    }

    public function testModule2IsAnAlternativeToModule1(): void
    {
        $red = ['grid_reduction' => [['from' => '2026-01-01', 'eur_per_year' => 151.4]]];
        self::assertSame('errors.contract.module2WithModule1', $this->code(fn() => $this->create($red + ['grid_module2' => true])));
        $c = $this->create($red);
        self::assertSame(1, ContractService::gridModuleOf($c, '2026-06-01'));
        self::assertSame('errors.contract.module2WithModule1', $this->code(fn() => $this->contracts->update('strom', (string)$c['id'], ['grid_module2' => true])));
        // Rabatt leeren und Modul 2 setzen geht in einem Schritt
        self::assertSame(2, ContractService::gridModuleOf($this->contracts->update('strom', (string)$c['id'], ['grid_reduction' => [], 'grid_module2' => true]), '2026-06-01'));
        self::assertNull(ContractService::gridModuleOf($this->create([]), '2026-06-01'));
    }

    public function testOnlyElectricityContractsCarryTheMark(): void
    {
        $gas = $this->contracts->create('gas', ['meter_id' => $this->meters->defaultId('gas'), 'provider' => 'Stadtwerke Musterstadt',
            'tariff_name' => 'Gas', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]], 'grid_module2' => true]);
        self::assertArrayNotHasKey('grid_module2', $gas);
        self::assertArrayNotHasKey('grid_module2', $this->contracts->update('gas', (string)$gas['id'], ['grid_module2' => true]));
    }

    public function testTheMarkSurvivesTheBackup(): void
    {
        $id = (string)$this->create(['grid_module2' => true])['id'];
        $backups = new BackupService($this->store, $this->i18n);
        $dump = $backups->export();
        $this->store->write('strom/contracts.json', []);
        $backups->import($dump);
        self::assertTrue($this->contracts->get('strom', $id)['grid_module2'] ?? null);
    }
}
