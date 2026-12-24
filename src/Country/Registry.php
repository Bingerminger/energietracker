<?php
declare(strict_types=1);

namespace Energietracker\Country;

use Energietracker\Config\Countries;
use Energietracker\Services\SettingsService;

/**
 * v3.15.0 (N1027) — Welches Modul gilt für ein Land: 'DE' → De\DeRules, jedes andere Land (auch ein unbekannter Code)
 * → BaseRules. Statisch statt über Konstruktoren (Vorklärung P2 §2.3): Eine Konstruktor-Änderung träfe die Dienste
 * und ihre Tests ohne Gewinn. Rein und ohne Zustand: Die Module tragen keinen, ein neues Objekt kostet nichts, und
 * ohne statischen Merker gibt es nichts zurückzusetzen (TestIsolationTest). Der Code wird genau verglichen (kein
 * Trimmen, keine Großschreibung), wie bisher `=== 'DE'`.
 */
final class Registry
{
    public static function for(string $code): CountryRules
    {
        return $code === 'DE' ? new De\DeRules() : self::base();
    }

    /**
     * Modul des eingestellten Lands (Einstellung `country`, Vorgabe DE). Liest die Einstellung bei jedem Aufruf neu;
     * die Einstellungen geben für einen gespeicherten unbekannten Code die Vorgabe zurück.
     */
    public static function current(?SettingsService $settings): CountryRules
    {
        return self::for((string)($settings?->get('country', Countries::DEFAULT) ?? Countries::DEFAULT));
    }

    /** Das Verhalten ohne eigenes Modul, für Regeln, die heute in jedem Land gleich gelten (Fassaden ohne Land). */
    public static function base(): BaseRules
    {
        return new BaseRules();
    }
}
