<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

use Energietracker\Config\Utilities;
use Energietracker\Services\I18nService;
use Energietracker\Storage\JsonStore;

/**
 * v3.14.0 (Onboarding O1) — der Haushalt, den der Erststart bis v3.13 von selbst anlegte: je kumulativer Verbrauchsart
 * mit Kosten (Strom, Gas, Wasser, Fernwärme, Heizwärme) ein „Hauptzähler“ `m_<art>_default` mit einem Gerät
 * `d_<art>_1`, eingebaut heute, Anfangsstand 0. Lieferarten und PV bekamen nie einen.
 *
 * Seit O1 legt `Migrator::initFresh()` keine Zähler mehr an. Die meisten Service-Tests sind gegen genau diesen Haushalt
 * geschrieben (sie erfassen auf `m_strom_default` oder lesen den ersten Zähler einer Art); sie prüfen Rechnungen, nicht
 * den Erststart. Für sie legt ServiceTestCase den Haushalt jetzt ausdrücklich an, mit derselben Form wie früher
 * (dieselben Kennungen und Felder), damit kein Test still etwas anderes prüft. Was der Erststart selbst tut, prüfen
 * PristineInitTest und FirstStartWithoutMetersTest gegen die neue Regel.
 */
final class DefaultMeters
{
    /** @return list<string> die Arten, die früher einen Standardzähler bekamen (Reihenfolge der SSOT) */
    public static function utilities(): array
    {
        return array_values(array_filter(Utilities::keys(),
            fn(string $k): bool => Utilities::isCumulative($k) && Utilities::accountingKind($k) === 'consumption'));
    }

    /** Legt die Standardzähler an, wo eine Art noch keinen Zähler hat (wie früher initFresh: nur leere Töpfe). */
    public static function seed(JsonStore $store, ?I18nService $i18n = null): void
    {
        foreach (self::utilities() as $key) {
            $existing = $store->read("$key/meters.json", []);
            if (is_array($existing) && $existing !== []) continue;
            $u = Utilities::get($key);
            $store->write("$key/meters.json", [[
                'id' => 'm_' . $key . '_default',
                'name' => $i18n?->defaultMeterName($key) ?? $u['default_meter_name'],
                'icon' => $u['icon'],
                'created_at' => date('Y-m-d'),
                'active' => true,
                'notes' => '',
                'parent_meter_id' => null,
                'meter_group_id'  => null,
                'external_id'     => null,
                'baseline_events' => [],
                'devices' => [[
                    'id' => 'd_' . $key . '_1',
                    'serial' => null,
                    'installed_on' => date('Y-m-d'),
                    'initial_counter' => 0.0,
                    'removed_on' => null,
                    'final_counter' => null,
                    'reason' => null,
                ]],
            ]]);
        }
    }

    /**
     * Für Tests über HTTP: dieselben Zähler direkt in den Datenordner des Testservers (er liest je Anfrage neu), mit
     * Namen in der Sprache der Installation wie früher beim Erststart.
     */
    public static function seedDir(string $dataDir): void
    {
        $store = new JsonStore(realpath($dataDir) ?: $dataDir);
        self::seed($store, new I18nService(dirname(__DIR__, 3) . '/public/locales', new \Energietracker\Services\SettingsService($store)));
    }
}
