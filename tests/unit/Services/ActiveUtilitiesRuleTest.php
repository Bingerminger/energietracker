<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Config\Utilities;
use Energietracker\Services\BackupService;
use Energietracker\Services\MeteringConceptService;
use Energietracker\Services\SettingsService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Onboarding O1, Baustein 7, Bruchstelle 8) — eine Regel für `active_utilities` (SettingsService::
 * activeUtilities), dieselbe wie in der Oberfläche (`public/js/state.js` activeUtilities):
 *  - nie gespeichert: die Vorgabe Gas, Strom, Wasser; GET /api/settings liefert sie mit (all()), die Oberfläche liest
 *    also dieselben drei. Bestandsinstallationen ohne Einstellung sehen weiter genau diese Arten, keine geht verloren
 *    und keine kommt ungefragt dazu;
 *  - leer: alle Arten (wie „leer = alle“ im Browser); bis v3.13 las das Messkonzept „leer“ als „keine“ und schaltete
 *    beim Anlegen von allen Arten auf die des Konzepts um, der Jahresbericht ließ die Wärmepumpe weg;
 *    v3.14.0 (O6, E3) — leer heißt seitdem „keine Art gewählt“ („Ohne Fragen leer anfangen“), aber eine Art mit Zählern
 *    schaltet die leere Wahl nie ab: gilt also für die Arten mit Zählern (ActiveUtilitiesEmptyChoiceTest). Die beiden
 *    Tests unten sind dafür umbenannt (bis dahin …MeansAll… und …DoesNotNarrowAnEmptyList);
 *  - Doppeltes zählt einmal; eine Liste, die PATCH abweist (unbekannte Art), gilt wie nie gespeichert (v3.13.0, K2d).
 */
#[CoversClass(SettingsService::class)]
final class ActiveUtilitiesRuleTest extends ServiceTestCase
{
    public function testNeverStoredIsTheDefaultThatTheBrowserAlsoGets(): void
    {
        self::assertArrayNotHasKey('active_utilities', (array)$this->store->read('settings.json', []), 'Vorbedingung: nie gespeichert');
        self::assertSame(['gas', 'strom', 'wasser'], $this->settings->activeUtilities());
        self::assertSame(['gas', 'strom', 'wasser'], $this->settings->all()['active_utilities'], 'GET /api/settings nennt die Vorgabe');
        self::assertSame(SettingsService::defaultFor('active_utilities'), $this->settings->activeUtilities());
    }

    public function testAnEmptyListMeansTheArtsWithMetersAndOddEntriesDoNotCount(): void
    {
        $this->settings->set(['active_utilities' => []]);
        // ServiceTestCase legt Hauptzähler für Gas, Strom, Wasser, Fernwärme und Heizwärme an
        self::assertSame(['gas', 'strom', 'wasser', 'fernwaerme', 'waerme'], $this->settings->activeUtilities(), 'leer = die Arten mit Zählern (O6)');
        self::assertNotSame(Utilities::keys(), $this->settings->activeUtilities(), 'nicht mehr alle neun');
        $this->store->write('settings.json', ['active_utilities' => ['wasser', 'strom', 'wasser']]);
        self::assertSame(['wasser', 'strom'], $this->settings->activeUtilities(), 'ohne Doppeltes, die Reihenfolge bleibt');
        // eine Liste, die PATCH abweist (unbekannte Art), gilt beim Lesen als nicht gespeichert (v3.13.0, K2d): die Vorgabe
        foreach ([['strom', 'kohle'], ['kohle'], ['strom', 7]] as $bad) {
            $this->store->write('settings.json', ['active_utilities' => $bad]);
            self::assertSame(['gas', 'strom', 'wasser'], $this->settings->activeUtilities(), json_encode($bad));
        }
        $this->store->write('settings.json', ['active_utilities' => 'strom']);
        self::assertSame(['gas', 'strom', 'wasser'], $this->settings->activeUtilities(), 'keine Liste: die Vorgabe (wie das Lesen jeder Einstellung)');
    }

    public function testTheReadingsOverviewShowsEveryArtWhenTheListIsEmpty(): void
    {
        $this->settings->set(['active_utilities' => []]);
        $rows = $this->readings->overview($this->settings->activeUtilities());
        // ServiceTestCase legt Hauptzähler für Gas, Strom, Wasser, Fernwärme und Heizwärme an
        self::assertSame(['gas', 'strom', 'wasser', 'fernwaerme', 'waerme'], array_values(array_unique(array_column($rows, 'utility'))));
        $this->settings->set(['active_utilities' => ['strom']]);
        self::assertSame(['strom'], array_values(array_unique(array_column($this->readings->overview($this->settings->activeUtilities()), 'utility'))));
    }

    public function testTheMeteringConceptAddsToAnEmptyChoiceAndKeepsTheArtsWithMeters(): void
    {
        $svc = new MeteringConceptService($this->meters, $this->contracts, $this->settings, $this->i18n, new BackupService($this->store, $this->i18n), $this->readings);
        $input = ['concept' => 'single', 'device' => null, 'pv' => true, 'battery' => false, 'tou' => 'none',
            'slots' => ['main' => ['name' => 'Z1'], 'feed' => ['name' => 'Z1 Einspeisung'], 'gen' => ['name' => 'PV']], 'contracts' => []];
        $this->settings->set(['active_utilities' => ['gas', 'strom']]);
        $plan = $svc->plan($input);
        self::assertSame([], $plan['problems'], json_encode($plan['problems']));
        $activate = array_values(array_filter($plan['actions'], fn($a) => $a['op'] === 'activate'));
        self::assertNotSame([], $activate, 'Vorbedingung: mit einer Liste ohne PV schaltet das Konzept PV ein');

        $this->settings->set(['active_utilities' => []]);
        $plan = $svc->plan($input);
        $on = array_values(array_filter($plan['actions'], fn($a) => $a['op'] === 'activate'));
        self::assertSame(['pv_einspeisung', 'pv_erzeugung'], $on[0]['utilities'] ?? null, 'leer = die Arten mit Zählern: PV kommt dazu');
        $svc->apply($input);
        $after = $this->settings->activeUtilities();
        foreach (['gas', 'strom', 'wasser', 'fernwaerme', 'waerme', 'pv_einspeisung', 'pv_erzeugung'] as $u) {
            self::assertContains($u, $after, "$u: keine Art mit Zählern geht verloren, PV ist dabei");
        }
    }
}
