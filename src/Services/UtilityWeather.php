<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;

/**
 * v3.13.0 (Paket waermepumpe) — Welcher Zähler folgt dem Wetter? Eine Stelle für die ganze App.
 *
 * Bis v3.12 hing das Wetter an der Verbrauchsart (`hgt_relevant`): Gas, Fernwärme, Heizwärme, Heizöl und
 * Pellets bekamen Heizmodell, Klimanormal und Band, Strom nie, auch nicht der Strom einer Wärmepumpe. Jetzt
 * entscheidet der Zähler (Konzept §4.1 A, Entscheidung E4 vom 2026-11-12):
 *
 *   utility        Art mit Heizbezug (`hgt_relevant`), wie bisher
 *   heat_pump      Strom mit der Rolle `heat_pump` (eigener Zähler neben oder hinter dem Haushalt)
 *   cascade_rest   Z1 einer Kaskade mit der Rolle `heat_pump` und dem Haushalt als Subzähler dahinter: Die
 *                  Wärmepumpe ist der Rest, das Modell steht auf der Menge, die der Vertrag von Z1 rechnet
 *                  (`billed_kwh`), nicht auf Z1 gesamt
 *   heating_power  Hauptstromzähler bei Heizung mit Strom (`waerme_energietraeger = strom`), wenn es keinen
 *                  eigenen Wärmepumpenzähler gibt (E4: automatisch über die Heizungsart)
 *   group          Gruppe, deren Mitglieder alle dem Wetter folgen, aber auf verschiedene Weise (sonst die Art
 *                  der Mitglieder, etwa HT/NT einer Wärmepumpe: heat_pump)
 *
 * Der Hauptstromzähler (E4) ist der eine aktive Zähler ohne Elternzähler mit der Rolle Haushalt; zwei
 * Zählwerke einer Gruppe (HT/NT) zählen als einer. Gibt es mehrere (Einliegerwohnung, Gartenhaus), ist nicht
 * klar, welcher die Heizung misst: dann keiner (nicht raten). Ein stillgelegter Wärmepumpenzähler zählt nicht.
 *
 * Die Entscheidung liest nur Felder (Rolle, Elternzähler, Gruppe, Einstellung), nie einen Namen oder einen
 * Text (keine Logik am Meldungstext). Was die App mit einem Zähler nach dem Wetter rechnet und ob der Baustein freigeschaltet
 * ist, steht in ConsumptionService::weatherKind() und ::heatPumpWeather().
 *
 * Schnittstelle (pakete.md „Schnittstellen“, für Paket I): `isWeatherDriven($meter, $settings, $utility,
 * $meters)`. Gegenüber dem Entwurf `isWeatherDriven(array $meter, array $settings)` kommen die Verbrauchsart
 * und die Zählerliste dazu: Ein Zählerdatensatz trägt seine Art nicht, und Kaskade, E4 und Gruppe hängen an
 * den anderen Zählern. Ohne Zählerliste (leer) entscheiden nur Art und Rolle.
 */
final class UtilityWeather
{
    public const KIND_UTILITY = 'utility';
    public const KIND_HEAT_PUMP = 'heat_pump';
    public const KIND_CASCADE = 'cascade_rest';
    public const KIND_HEATING = 'heating_power';
    public const KIND_GROUP = 'group';

    /**
     * Folgt dieser Zähler (oder diese Gruppe) dem Wetter?
     *
     * @param array<string,mixed> $meter     Zähler oder Gruppe (MeterService::target(), `is_group`)
     * @param array<string,mixed> $settings  Einstellungen (SettingsService::all()), gelesen: `waerme_energietraeger`
     * @param string $utility                Verbrauchsart des Zählers
     * @param list<array<string,mixed>> $meters alle Zähler dieser Art (MeterService::list()), auch stillgelegte
     */
    public static function isWeatherDriven(array $meter, array $settings, string $utility = 'strom', array $meters = [], array $heatMeters = []): bool
    {
        return self::kind($meter, $settings, $utility, $meters, $heatMeters) !== null;
    }

    /**
     * Wie folgt er dem Wetter (eine der KIND_*-Konstanten), null: gar nicht.
     *
     * v3.15.0 (B-49) — `$heatMeters`: die Zähler der Heizwärme (MeterService::list('waerme')), additiv. Misst ein aktiver
     * davon mit der Rolle „Verbrauch“ die Wärme, kommt sie nicht aus dem eigenen Strom (zur Miete mit zentraler
     * Wärmepumpe im Haus): Dann macht „Heizwärme kommt aus: Strom“ den Hauptstromzähler nicht zum Heizstrom.
     *
     * @param list<array<string,mixed>> $meters
     * @param list<array<string,mixed>> $heatMeters
     */
    public static function kind(array $meter, array $settings, string $utility, array $meters = [], array $heatMeters = []): ?string
    {
        if (!Utilities::exists($utility)) return null;
        if (Utilities::isHgtRelevant($utility)) return self::KIND_UTILITY;
        if ($utility !== 'strom') return null;
        if (!empty($meter['is_group'])) {
            $gid = (string)($meter['id'] ?? '');
            $members = array_values(array_filter($meters, fn($m) => $gid !== '' && (string)($m['meter_group_id'] ?? '') === $gid));
            if ($members === []) return null;
            $kinds = [];
            foreach ($members as $m) {
                $k = self::kind($m, $settings, $utility, $meters, $heatMeters);
                if ($k === null) return null;
                $kinds[$k] = true;
            }
            return count($kinds) === 1 ? (string)array_key_first($kinds) : self::KIND_GROUP;
        }
        $id = (string)($meter['id'] ?? '');
        $role = Utilities::roleOf('strom', $meter);
        if ($role === 'heat_pump') {
            foreach ($meters as $m) {
                if ($id !== '' && (string)($m['parent_meter_id'] ?? '') === $id && Utilities::roleOf('strom', $m) === 'household') {
                    return self::KIND_CASCADE;
                }
            }
            return self::KIND_HEAT_PUMP;
        }
        return self::isMainOfPowerHeating($meter, $settings, $meters, $heatMeters) ? self::KIND_HEATING : null;
    }

    /**
     * v3.15.0 (B-49) — Heizt der Haushalt mit eigenem Strom? „Heizwärme kommt aus: Strom“ (`waerme_energietraeger`)
     * und kein aktiver Heizwärme-Zähler mit der Rolle „Verbrauch“: Misst einer die Wärme, kommt sie von außen (zur Miete
     * mit zentraler Wärmepumpe im Haus), und der Strom des Haushalts heizt nicht. Ein Zähler der Wärmemenge der eigenen
     * Wärmepumpe (`heat_pump_output`) spricht nicht dagegen. Es zählen nur Zähler einer genutzten Heizwärme
     * (`active_utilities`; leer oder fehlend: alle Arten): Bis v3.13 legte der Erststart je Art einen Hauptzähler an, auch
     * den „Wärmemengenzähler“, den in vielen Häusern niemand nutzt. Dieselbe Regel liest die Oberfläche
     * (`public/js/lib/onboarding-steps.js` heatsWithOwnPower), geprüft an derselben Fixture.
     *
     * @param array<string,mixed> $settings
     * @param list<array<string,mixed>> $heatMeters
     */
    public static function heatsWithOwnPower(array $settings, array $heatMeters): bool
    {
        if (($settings['waerme_energietraeger'] ?? null) !== 'strom') return false;
        $active = $settings['active_utilities'] ?? null;
        if (is_array($active) && $active !== [] && !in_array('waerme', $active, true)) return true;
        foreach ($heatMeters as $m) {
            if (is_array($m) && ($m['active'] ?? true) !== false && Utilities::roleOf('waerme', $m) === 'consumption') return false;
        }
        return true;
    }

    /**
     * E4 — der Hauptstromzähler eines Hauses, das mit Strom heizt und keinen eigenen Wärmepumpenzähler hat.
     *
     * @param list<array<string,mixed>> $meters
     * @param list<array<string,mixed>> $heatMeters v3.15.0 (B-49) — Zähler der Heizwärme, s. heatsWithOwnPower()
     */
    private static function isMainOfPowerHeating(array $meter, array $settings, array $meters, array $heatMeters = []): bool
    {
        if (!self::heatsWithOwnPower($settings, $heatMeters)) return false;
        if (Utilities::roleOf('strom', $meter) !== 'household' || !empty($meter['parent_meter_id']) || ($meter['active'] ?? true) === false) return false;
        $units = [];
        foreach ($meters as $m) {
            if (($m['active'] ?? true) === false) continue;
            if (Utilities::roleOf('strom', $m) === 'heat_pump') return false;   // eigener Wärmepumpenzähler
            if (Utilities::roleOf('strom', $m) !== 'household' || !empty($m['parent_meter_id'])) continue;
            $gid = (string)($m['meter_group_id'] ?? '');
            $units[$gid !== '' ? "g:$gid" : 'm:' . (string)($m['id'] ?? '')] = true;
        }
        if (count($units) !== 1) return false;
        $gid = (string)($meter['meter_group_id'] ?? '');
        return isset($units[$gid !== '' ? "g:$gid" : 'm:' . (string)($meter['id'] ?? '')]);
    }
}
