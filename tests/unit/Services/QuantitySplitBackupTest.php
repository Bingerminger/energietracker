<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\ContractService;
use Energietracker\Support\FieldRules;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1045) — Das Vertragsfeld „Aufteilung bei Preisänderung“ (`quantity_split`) übersteht Sicherung und
 * Einspielen (Lektion: hartkodierte Feldlisten verlieren still Daten), und der Import prüft es wie jedes Feld der Liste
 * (FieldRules: Text).
 */
#[CoversClass(BackupService::class)]
#[CoversClass(ContractService::class)]
final class QuantitySplitBackupTest extends ServiceTestCase
{
    public function testTheSplitOfAContractSurvivesExportAndImport(): void
    {
        $gas = $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'start' => '2026-01-01', 'quantity_split' => 'days',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]]]);
        $fw = $this->contracts->create('fernwaerme', ['meter_id' => 'm_fernwaerme_default', 'start' => '2026-01-01', 'quantity_split' => 'degree_days',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 12.0]]]);
        $plain = $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'start' => '2027-01-01',
            'working_prices' => [['from' => '2027-01-01', 'ct_per_kwh' => 11.0]]]);
        $backups = new BackupService($this->store, $this->i18n);
        $dump = $backups->export();
        $this->store->write('gas/contracts.json', []);
        $this->store->write('fernwaerme/contracts.json', []);
        $backups->import($dump);
        self::assertSame('days', $this->contracts->get('gas', (string)$gas['id'])['quantity_split'] ?? null, 'Aufteilung verloren');
        self::assertSame('degree_days', $this->contracts->get('fernwaerme', (string)$fw['id'])['quantity_split'] ?? null);
        self::assertArrayNotHasKey('quantity_split', $this->contracts->get('gas', (string)$plain['id']), 'ohne Wahl kein Feld (Vorgabe)');
    }

    public function testTheImportChecksTheFieldLikeEveryListedField(): void
    {
        self::assertSame('text', FieldRules::FIELDS['contracts']['quantity_split'] ?? null);
    }
}
