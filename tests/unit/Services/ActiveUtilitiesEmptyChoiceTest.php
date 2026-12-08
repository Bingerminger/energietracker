<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\BackupService;
use Energietracker\Services\HouseholdService;
use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Onboarding O6, E3) — „Ohne Fragen leer anfangen“ speichert eine leere Wahl der Verbrauchsarten, und die heißt
 * „keine Art“ (SettingsService::activeUtilities): Im leeren Haus ist keine Art eingeschaltet. Eine Art mit Zählern
 * schaltet sie nie ab; ein Haus, das die leere Liste aus einer älteren Version trägt (bis v3.13: „alle“), sieht die
 * Arten mit Zählern. Nie gespeichert gilt weiter die Vorgabe. Dazu „Ergänzen“ und der Tank für später in
 * HouseholdService::setup().
 */
#[CoversClass(SettingsService::class)]
#[CoversClass(HouseholdService::class)]
final class ActiveUtilitiesEmptyChoiceTest extends ServiceTestCase
{
    private function emptyHouse(): void
    {
        foreach (Utilities::keys() as $u) $this->store->write("$u/meters.json", []);
    }

    private function household(): HouseholdService
    {
        return new HouseholdService($this->store, new BackupService($this->store, $this->i18n), $this->meters, $this->settings, $this->i18n);
    }

    public function testNeverStoredIsTheDefault(): void
    {
        $this->emptyHouse();
        self::assertSame(['gas', 'strom', 'wasser'], $this->settings->activeUtilities());
        self::assertSame(['active_utilities'], $this->settings->defaultKeys());
    }

    public function testAStoredEmptyChoiceInAnEmptyHouseIsNone(): void
    {
        $this->emptyHouse();
        $this->settings->set(['active_utilities' => []]);
        self::assertSame([], $this->settings->activeUtilities(), 'leer angefangen: keine Art');
        self::assertSame([], $this->settings->defaultKeys(), 'eine Wahl, nicht die Vorgabe');
    }

    public function testAnEmptyChoiceNeverSwitchesOffAnArtWithMeters(): void
    {
        // ein Haus aus einer älteren Version, das „alle“ als leere Liste gespeichert hat (alle Kästchen abgewählt)
        $this->emptyHouse();
        $this->meters->create('strom', ['name' => 'Haus']);
        $this->meters->create('gas', ['name' => 'Keller']);
        $this->store->write('settings.json', ['active_utilities' => []] + (array)$this->store->read('settings.json', []));
        self::assertSame(['gas', 'strom'], $this->settings->activeUtilities(), 'die Arten mit Zählern, in der Reihenfolge der Arten');
        // auch ein abgeschalteter Zähler trägt Daten
        $id = (string)$this->meters->create('wasser', ['name' => 'Garten'])['id'];
        $this->meters->update('wasser', $id, ['active' => false]);
        self::assertSame(['gas', 'strom', 'wasser'], $this->settings->activeUtilities());
    }

    public function testAStoredChoiceIsReadAsStored(): void
    {
        $this->settings->set(['active_utilities' => ['wasser', 'strom', 'wasser']]);
        self::assertSame(['wasser', 'strom'], $this->settings->activeUtilities());
    }

    public function testCompletingKeepsEveryActiveArtWithMeters(): void
    {
        $this->emptyHouse();
        $strom = (string)$this->meters->create('strom', ['name' => 'Haus'])['id'];
        $this->readings->create('strom', ['meter_id' => $strom, 'date' => '2026-01-01', 'counter' => 100]);
        $this->settings->set(['active_utilities' => ['strom', 'wasser']]);
        $out = $this->household()->setup(['utilities' => ['gas']]);
        self::assertSame(['gas', 'strom'], $out['active_utilities'], 'Strom hat Daten und bleibt; Wasser ohne Zähler nennen die Antworten nicht');
        self::assertSame(['strom'], $out['kept']);
        self::assertSame(['gas', 'strom'], $this->settings->activeUtilities());
    }

    public function testATankLeftOpenIsCreatedLaterAndTheArtIsOn(): void
    {
        $this->emptyHouse();
        foreach ([[], ['capacity' => '', 'initial' => ''], ['capacity' => null]] as $tank) {
            $out = $this->household()->setup(['utilities' => ['strom', 'pellets'], 'tanks' => $tank === [] ? [] : ['pellets' => $tank]]);
            self::assertSame(['pellets'], $out['tank_later'], json_encode($tank));
            self::assertSame([], $this->meters->list('pellets'), 'kein Tank ohne Größe und Bestand');
            self::assertSame(['strom', 'pellets'], $this->settings->activeUtilities(), 'die Art ist eingeschaltet');
        }
    }
}
