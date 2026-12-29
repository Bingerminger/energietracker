<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Countries;
use Energietracker\Config\Utilities;
use Energietracker\Country\De\DeData;
use Energietracker\Storage\JsonStore;

/**
 * Settings (`data/settings.json`). Liest und mergt die Schlüssel aus DEFAULTS über
 * die Defaults der Anwendung. `get($key, $default)` bringt einen
 * type-cast für numerische Settings (float/int). `update($payload)` ist
 * eine partielle PATCH-Semantik: nur übergebene Schlüssel werden überschrieben.
 *
 * Neue Schlüssel werden über `array_merge` mit den Defaults zusammengeführt;
 * eine `settings.json` aus einer älteren Version (ohne die v1.3.0-Schlüssel)
 * funktioniert unverändert weiter — kein Migrationsschritt nötig für die
 * Settings selbst (das Schema-Bumping 1.0.3 → 1.1.0 betrifft nur die
 * Verzeichnisstruktur der Utility-Daten).
 */
final class SettingsService
{
    /**
     * v2.7.0 — Einheiten, in denen der Gas-Brennwert eingegeben wird
     * (Einstellung `gas_cv_unit`). Gespiegelt in public/js/lib/gas-factor.js
     * (CV_UNITS); CountriesTest hält beide Listen gleich.
     */
    public const GAS_CV_UNITS = ['kwh', 'mj', 'gj'];

    /** v3.10.0 — umbenannte Zeitzonen (alter Name → aktueller), für Systeme ohne die alten Verweise */
    public const TIMEZONE_RENAMED = [
        'Europe/Kiev'      => 'Europe/Kyiv',
        'Europe/Uzhgorod'  => 'Europe/Kyiv',
        'Europe/Zaporozhye' => 'Europe/Kyiv',
        'Asia/Calcutta'    => 'Asia/Kolkata',
        'Asia/Saigon'      => 'Asia/Ho_Chi_Minh',
        'Asia/Katmandu'    => 'Asia/Kathmandu',
        'Asia/Rangoon'     => 'Asia/Yangon',
        'America/Buenos_Aires' => 'America/Argentina/Buenos_Aires',
    ];
    /** v3.2.0 (F1019) — Nutzungsstufen: was die Oberfläche zeigt, nicht was sie rechnet. */
    public const UI_LEVELS = ['beginner', 'advanced', 'expert'];
    /** v3.2.0 (F1018) — Personas des Einrichtungsassistenten (= Beispielhaushalte, showcase = alle Arten). */
    public const PERSONAS = ['mieterin', 'etw-fernwaerme', 'eigenheim-klassisch', 'eigenheim-modern', 'wohnung-balkonkraftwerk', 'showcase'];   // v3.15.0 (F1052) Balkonkraftwerk
    /**
     * v3.14.0 (Onboarding) — wie die Werte in die App kommen, gewählt im Einrichtungsassistenten. Rechnet nichts; die
     * Liste „Erste Schritte“ hebt damit die Punkte des Wegs hervor (public/js/lib/onboarding-steps.js).
     * v3.14.0 (O6, D4) — getrennt in **laufend** (`setup_way`, „Wie kommen neue Werte dazu?“: von Hand, Home Assistant,
     * Rechnungen laufend in den Posteingang, später entscheiden) und **einmalig** (`setup_source`, „Hast du schon
     * Daten?“: nein, Umzug aus einer anderen App oder Tabelle, Rechnungen). Bis dahin stand der Umzug als `move` unter
     * `setup_way`; so gespeichert gilt er beim Lesen als `setup_source` (all(), die Datei bleibt).
     */
    public const SETUP_WAYS = ['hand', 'homeassistant', 'docs', 'later'];
    /** v3.14.0 (O6, D4) — einmalig: „Hast du schon Daten?“ (die Sicherung dieser App führt zum Einspielen, ohne Wert). */
    public const SETUP_SOURCES = ['none', 'move', 'docs'];
    /**
     * v3.14.0 (Onboarding O5) — Ausstattung aus dem Schritt „Womit?“ des Einrichtungsassistenten: Wärmepumpe,
     * Speicher, E-Auto, PV. Rechnet nichts; der Assistent und die Liste „Erste Schritte“ empfehlen damit das
     * Messkonzept nach derselben Regel (public/js/lib/onboarding-steps.js conceptRecommended), auch zur Miete.
     */
    public const SETUP_EQUIPMENT = ['heat_pump', 'battery', 'ev', 'pv'];
    /**
     * v3.6.0 — Angaben, deren Default nur eine Annahme ist: Sie gelten als
     * eingetragen, sobald `settings.json` den Schlüssel trägt (gespeichert,
     * aus einem Backup oder einem Beispielhaushalt) — auch mit einem Wert
     * gleich dem Default. Die Kachel „Einordnung“ ordnet erst dann ein
     * (ReferenceService); bis dahin lädt sie zum Feld ein. Alle anderen Leser
     * rechnen weiter mit dem Default. Leeren (null/"") nimmt die Angabe zurück.
     */
    public const ENTERED_ONLY = ['wohnflaeche_m2', 'wasser_personen_anzahl'];

    /**
     * v3.14.0 (Onboarding, Nacharbeit) — Auswahlen, deren Vorgabe niemand gewählt hat: Sie gelten als gewählt, sobald
     * `settings.json` den Schlüssel trägt (Assistent, Seite Verbrauchsarten, Messkonzept, Sicherung, Beispielhaushalt).
     * Gerechnet wird weiter mit der Vorgabe (activeUtilities(): Gas, Strom, Wasser); nur „Neu einrichten“ fragt danach
     * und belegt „Womit?“ ohne gespeicherte Wahl allein mit den Arten vor, die Zähler haben (`default_keys` in
     * GET /api/settings, etwa wenn Home Assistant vor der Einrichtung den ersten Zähler angelegt hat).
     */
    public const CHOSEN_ONLY = ['active_utilities'];

    /**
     * v3.14.0 — Einstellungen, die der Assistent beim Einrichten vorschlägt (Haken an, abwählbar), solange `settings.json`
     * sie nicht trägt; sonst zeigt er den gespeicherten Wert (`suggested_keys` in GET /api/settings). Heute der Hinweis auf
     * neue Versionen: „Ganz leer“ behält ihn (HouseholdService::KEEP_SETTINGS), der Assistent danach beginnt wie beim
     * ersten Start und darf eine abgeschaltete Verbindung nach außen nicht wieder einschalten.
     * v3.14.0 — dazu der Gebäudetyp: „Einrichten“ setzt ihn aus der Antwort auf „Wie wohnst du?“ (Wohnung, Haus), nur solange
     * keiner gespeichert ist; die Vorgabe „Ein-/Zweifamilienhaus“ allein ist keine Angabe.
     */
    public const SUGGESTED_UNTIL_STORED = ['update_check', 'gebaeudetyp'];

    /**
     * v3.12.0 — Grenzen einzelner Zahlen-Einstellungen [min, max, ganzzahlig]: Wohnfläche bis
     * 100.000 m² (eine Wohnung bis zum großen Mehrfamilienhaus), Personen ganzzahlig bis 1.000.
     * 0 heißt bei beiden wie bisher „keine Angabe“ (Einordnung lädt dann zum Eintragen ein),
     * negativ ist nie eine Angabe. Alle anderen Zahlen-Einstellungen prüfen nur, dass es eine
     * Zahl ist (s. set()).
     *
     * @var array<string, array{0: float|int|null, 1: float|int|null, 2: bool}>
     */
    public const NUMBER_LIMITS = [
        'wohnflaeche_m2'         => [0, 100000, false],
        'wasser_personen_anzahl' => [0, 1000, true],
        // v3.12.0 — jede Zahlen-Einstellung mit fachlicher Grenze. Bisher kam 10³⁰⁸ als Heizgrenze durch und
        // legte jede Auswertung lahm, eine Ganzzahl wie 10³⁰⁸ Monate ergab 500. Ganzzahlig, wo die Einheit
        // es ist (Tage, Monate, Personen).
        'hdd_base_temp'            => [ClimateNormalService::BASE_MIN, ClimateNormalService::BASE_MAX, false],   // wie am Zähler
        'co2_gas'                  => [0, 5000, false],
        'co2_strom'                => [0, 5000, false],
        'co2_wasser'               => [0, 100000, false],
        'co2_heizoel'              => [0, 5000, false],
        'co2_pellets'              => [0, 5000, false],
        'co2_fernwaerme'           => [0, 5000, false],
        'min_days_period'          => [1, 31, true],
        'min_hdd_regression'       => [0, 1000, false],
        'blend_max'                => [0, 1, false],
        'forecast_months'          => [1, 60, true],
        'min_temp_days_forecast'   => [0, 366, true],
        'dashboard_months'         => [1, 240, true],
        'alert_days_since_reading' => [1, 3650, true],
        'alert_days_unchanged_ingest' => [0, 3650, true],   // v3.14.0 (#69) — 0 schaltet den Hinweis aus
        'anomaly_threshold'        => [0.1, 10, false],
        'latitude'                 => [-90, 90, false],
        'longitude'                => [-180, 180, false],
        'wasser_personen_referenz' => [1, 1000, false],
        'contract_remind_days_1'   => [0, 3650, true],
        'contract_remind_days_2'   => [0, 3650, true],
        'contract_remind_days_3'   => [0, 3650, true],
        'wasser_sparindex_gut'     => [1, 10000, true],
        'wasser_sparindex_warnung' => [1, 10000, true],
        'heizoel_kwh_per_l'        => [1, 20, false],
        'pellets_kwh_per_kg'       => [1, 10, false],
        'segmented_fixed_split'    => [0, 10000, false],
        'delivery_baseload_share'  => [0, 1, false],
        'tank_warn_pct'            => [0, 100, false],
        'reminder_warn_days_before' => [0, 3650, true],
        'reminder_overdue_days'    => [0, 3650, true],
        'recommendation_anomaly_sigma'  => [0.1, 10, false],
        'recommendation_trend_pct_year' => [0, 100, false],
        'confidence_band_sigma'    => [0, 5, false],
        'advance_due_day'          => [1, 31, true],   // v3.13.0 (Paket wechsel) — Tag im Monat, am Monatsende geklemmt
    ];

    /**
     * v3.13.0 (Paket wechsel) — wie ein monatlicher Abschlag zählt (`advance_counting`), eine Einstellung für alle
     * Verträge: `pro_rata` tagesanteilig nach den Vertragstagen (Standard, wie bis v3.12), `due_day` als ganze Rate an
     * jedem Fälligkeitstag `advance_due_day` im Vertrag. Abschläge mit Rhythmus zählen in beiden Fällen ganz an ihrem
     * Tag. Gelesen über advanceDueDay(), gewirkt an einer Stelle: ContractService::effectiveAdvanceSchedule().
     */
    public const ADVANCE_COUNTING = ['pro_rata', 'due_day'];

    /** v3.12.0 — Auswahlwerte: was die Auswertung kennt (Regressionsmodelle, Knick, Gebäudetyp). */
    public const FORECAST_MODELS = ['linear', 'polynomial', 'robust', 'segmented', 'sigmoid'];
    public const BUILDING_TYPES = ['efh', 'rh', 'mfh', 'whg', 'reihenhaus'];   // „reihenhaus“ wie bisher gelesen

    /**
     * v3.7.0 — Beispielwerte der Seite „Flexibilität“ (FlexibilityInsightService):
     * Bis jemand einen eigenen Wert speichert, rechnet sie mit dem Default und
     * nennt ihn „Beispielwert“; gespeichert (auch gleich dem Default) heißt er
     * „eigener Wert“. Ein geleertes Feld nimmt die Angabe zurück. Grenzen je
     * Schlüssel: [min, max, ganzzahlig].
     */
    public const EXAMPLE_VALUES = [
        'flex_heat_pump_share_pct'        => [0, 100, false],
        'flex_washer_cycles_per_week'     => [0, 21, false],
        'flex_washer_kwh_per_cycle'       => [0, 5, false],
        'flex_dishwasher_cycles_per_week' => [0, 21, false],
        'flex_dishwasher_kwh_per_cycle'   => [0, 5, false],
        'flex_ev_plugged_from'            => [0, 23, true],
        'flex_ev_plugged_until'           => [0, 23, true],
    ];

    /** @var array<string,mixed> */
    private const DEFAULTS = [
        // ── Physical constants ──
        // v2.5.0 — F1012: Der Gas-Faktor ist eine DATIERTE LISTE
        // (Zustandszahl × Brennwert je Stichtag), kein Skalar mehr. Der
        // undatierte Eintrag gilt vor dem ersten Stichtag; die Migration
        // 1.4.0 → 1.5.0 macht aus dem alten `gas_conversion_factor` genau
        // diesen Eintrag. Details: ConversionFactorService.
        'gas_conversion_factors'   => [
            ['from' => null, 'zustandszahl' => null, 'brennwert' => null, 'kwh_per_m3' => 11.5],
        ],
        'hdd_base_temp'            => 15.0,    // °C

        // ── CO2 emission factors (g per consumption unit) ──
        // v2.10.0 (Review CALC-19) — je Faktor eine Quelle, bezogen auf die
        // Einheit, in der die App zählt. Bestandsinstallationen behalten ihre
        // bisherigen Werte (Migration 1.6.0, LEGACY_DEFAULTS; Lektion 36).
        //   Gas: BAFA-Infoblatt CO₂-Faktoren v3.4 (2026) nennt 201 g/kWh
        //        bezogen auf den HEIZWERT; die App zählt Gas nach Brennwert
        //        (z × Hs) → × 0,906 (BAFA, Tabelle 3) = 182 g/kWh.
        //   Strom: Umweltbundesamt je Jahr (co2_strom_years), `co2_strom`
        //        gilt für Jahre davor (s. Countries::CO2_STROM_DE_UBA).
        // v3.15.0 (N1027) — die Werte stehen im Länderkern (De\DeData, Quellen dort); Voreinstellung in jedem Land (P2-F5 a)
        'co2_gas'                  => DeData::CO2_FACTORS_G_PER_KWH['gas'],   // g/kWh (Brennwert)
        'co2_strom'                => DeData::CO2_STROM_BEFORE_G_PER_KWH,   // g/kWh — für Jahre vor dem ersten Eintrag in co2_strom_years
        'co2_strom_years'          => Countries::CO2_STROM_DE_UBA,   // Jahr → g/kWh
        'co2_wasser'               => 350.0,   // g/m³ frisch+abwasser — [Unverifiziert] grober Richtwert, in Einstellungen anpassbar

        // ── Regression filtering ──
        'min_days_period'          => 20,
        'min_hdd_regression'       => 5.0,

        // ── Forecast ──
        'blend_max'                => 0.80,
        'forecast_months'          => 12,
        // veraltet (v2.9.0): ohne Wirkung, ersetzt durch die 90-%-Regel (ConsumptionService::hasTemperatureCoverage). Keine
        // Rechnung liest den Schlüssel; geliefert und angenommen wird er weiter (Einstellungen sind Klasse A der
        // Stabilitätszusage), entfällt frühestens mit v4.0.0 (SettingsTypesTest::testDeprecatedKeysStayUntilTheNextMajor)
        'min_temp_days_forecast'   => 20,
        'forecast_model'           => 'linear', // linear|polynomial|robust|segmented|sigmoid

        // ── Dashboard ──
        'dashboard_months'         => 12,
        'alert_days_since_reading' => 45,
        // v3.14.0 (#69) — Stand aus Home Assistant (`source: ingest`) so viele Tage unverändert: Hinweis unter „Zu tun“
        // (AgendaService, Art `reading_stale`); 0 = aus
        'alert_days_unchanged_ingest' => 3,

        // ── Anomaly detection ──
        'anomaly_threshold'        => 2.0,     // standard deviations

        // ── Weather (Leipzig Zentrum default) ──
        'location_name'            => 'Leipzig Zentrum',
        'latitude'                 => 51.3397,
        'longitude'                => 12.3731,
        'weather_auto_fill'        => true,

        // ── Wasser ──
        'wasser_personen_anzahl'   => 2,
        'wasser_personen_referenz' => DeData::WATER_LITRES_PER_PERSON_DAY,   // L/Person·Tag, BDEW 2024 (v2.10.0; vorher 127)

        // ── Abrechnungszyklus (F-03, v1.1.0) ──
        'billing_cycle_anchor_gas'    => '01-01',
        'billing_cycle_anchor_strom'  => '01-01',
        'billing_cycle_anchor_wasser' => '01-01',
        // v1.3.0 — Abrechnungsanker für die neuen Utilities
        'billing_cycle_anchor_fernwaerme' => '01-01',
        // veraltet (v2.13.0): Heizöl und Pellets haben keine Abschläge und damit
        // keinen Saldo bis zum Stichtag — ohne Wirkung, nicht mehr in der
        // Oberfläche; entfallen mit v3.0.0
        'billing_cycle_anchor_heizoel'    => '01-01',
        'billing_cycle_anchor_pellets'    => '01-01',
        // v2.13.0 — die Einspeisevergütung rechnet ebenfalls nach einem Stichtag
        'billing_cycle_anchor_pv_einspeisung' => '01-01',
        // v3.13.0 (Paket wechsel) — Abschlag zählen: tagesanteilig (Standard) oder ganze Rate am Fälligkeitstag
        // (ADVANCE_COUNTING, advanceDueDay()); der Tag gilt nur mit `due_day`
        'advance_counting'         => 'pro_rata',
        'advance_due_day'          => 1,

        // ── Vertragserinnerungen (F-05, v1.1.0) ──
        'contract_remind_days_1'   => 90,
        'contract_remind_days_2'   => 30,
        'contract_remind_days_3'   => 1,

        // ── Wasser-Spar-Index (F-10, v1.1.0) ──
        'wasser_sparindex_gut'     => 100,
        'wasser_sparindex_warnung' => 150,

        // ── v1.3.0 — Aktive Verbrauchsarten ──
        // Liste der Utilities, die in Sidebar/Dashboard/Reports erscheinen.
        // Daten inaktiver Utilities bleiben auf der Platte; API-Endpoints
        // bleiben aufrufbar, nur UI blendet sie aus.
        'active_utilities'         => ['gas', 'strom', 'wasser'],

        // ── Lokalisierung (N1007 / v2.0.0) ──
        // additiv, kein Schema-Bump; vom I18nService + Frontend genutzt.
        'language'                 => 'de',     // Oberflächensprache (public/locales/languages.json)

        // ── v2.7.0 — Länderprofil (N1014, src/Config/Countries.php) ──
        // Voreinstellungen je Land werden nur beim Erststart oder auf Wunsch
        // übernommen; die Defaults hier bleiben die deutschen, damit sich an
        // Bestandsinstallationen nichts ändert.
        'country'                  => 'DE',     // DE AT CH FR IT ES PT NL GB
        'currency'                 => 'EUR',    // EUR | CHF | GBP — Felder *_eur/ct_* = Haupt-/Untereinheit
        'timezone'                 => 'Europe/Berlin',
        'gas_cv_unit'              => 'kwh',    // Eingabe des Brennwerts: kwh (kWh/m³) | mj (MJ/m³) | gj (GJ/Smc)

        // ── v2.6.0 — Sicherheit ──
        // Weitere Ursprünge, die die App einbetten dürfen (frame-ancestors),
        // z. B. eine Home-Assistant-Instanz auf anderer Adresse. Leer = nur
        // die eigene Seite. Gelesen von index.php.
        'frame_ancestors'          => '',
        // v3.4.0 (N1020) — Hostnamen, unter denen die App antwortet (gegen
        // DNS-Rebinding), Kommaliste, `*.domain` als Platzhalter. Wirkt
        // zusammen mit ET_ALLOWED_HOSTS; leer = alle. IP-Adressen und
        // localhost gelten immer. Nur Verwalter; beim Speichern muss der Name
        // enthalten sein, unter dem man die App gerade aufruft.
        'allowed_hosts'            => '',

        // ── v3.1.0 (Paket H2) — Belege und Texterkennung ──
        'attachments_max_mb'       => 500,      // alle Belege zusammen (Fotos, PDFs)
        // Texterkennung für Zählerfotos über einen eigenen Dienst im Heimnetz.
        // Leer = aus, keine Verbindung. OcrService lehnt öffentliche Adressen ab.
        'ocr_endpoint'             => '',
        'ocr_api'                  => 'ollama', // ollama (/api/chat) | openai (/v1/chat/completions, z. B. LM Studio)
        'ocr_model'                => '',
        'ocr_timeout_s'            => 30,
        // ── v3.7.0 — Posteingang für Versorgerpost ──
        // Wer ausliest: `local` = der Dienst der Texterkennung im Heimnetz
        // (ocr_endpoint/ocr_api), `anthropic` | `openai` = ein Cloud-Dienst
        // (Paket cloud, Inbox\CloudConfig) — den nur, wenn ein Verwalter das
        // Auslesen in der Cloud für ihn eingeschaltet hat und ein Schlüssel da
        // ist (s. set()). Eine Wahrheit für die Auswahl im Posteingang und die
        // Karte „Auslesen in der Cloud“; umstellen dürfen nur Verwalter.
        'inbox_provider'           => 'local',
        // Textmodell des lokalen Diensts; empfohlen qwen3.8 (rund 18 GB Arbeitsspeicher)
        'inbox_model'              => 'qwen3.8',
        // je Schritt (Art, Felder) — unter den 310 s, die nginx im Docker-Image wartet
        'inbox_timeout_s'          => 300,
        // v3.7.0 (Paket cloud) — Auslesen in der Cloud, Opt-in, nur Verwalter
        // (Services\Inbox\CloudConfig). Der API-Schlüssel steht NICHT hier,
        // sondern in inbox_cloud_key.json (nicht im Backup, nie im Browser).
        'inbox_cloud_enabled'      => false,
        'inbox_cloud_provider'     => 'anthropic',   // anthropic | openai
        'inbox_cloud_endpoint'     => '',            // nur openai: https://, nie eine Adresse im Heimnetz
        'inbox_cloud_model'        => '',            // leer = Standard des Anschlusses
        'inbox_cloud_timeout_s'    => 120,

        // ── v3.1.0 (Paket H4) — CO₂-Preis (BEHG) ──
        // Eigene Jahreswerte in €/t; leer = die des Länderprofils (Countries::CO2_PRICE_DE_BEHG)
        'co2_price_eur_t_years'    => [],
        // Szenario für die Prognose: Preis ab einem Jahr (null = aus)
        'co2_price_scenario_eur_t' => null,
        'co2_price_scenario_from'  => 2028,

        // ── v3.1.0 (Paket H7) — PV ──
        // Vermeidungsfaktor der PV in g/kWh; leer = Strommix (co2_strom) wie bisher
        'co2_pv_avoided'           => null,
        // Balkonkraftwerk ohne Einspeisezähler: angenommener Eigenverbrauch in %; leer = keine Annahme
        'pv_assumed_self_consumption_pct' => null,

        // ── v3.1.0 (Paket H8, MKT-11) — Einordnung mit eigenen Vergleichswerten ──
        // Haushaltsstrom kWh/a und Heizung kWh/m²·a, z. B. aus Strom- bzw.
        // Heizspiegel; leer = keine Einordnung. Quelle frei („Stromspiegel 2025").
        'reference_strom_kwh'      => null,
        'reference_heat_kwh_m2'    => null,
        'reference_source'         => '',
        // Warmwasser wird mit Strom bereitet (Durchlauferhitzer, Boiler) — Kontext der Einordnung
        'warmwasser_elektrisch'    => false,
        // v3.6.0 — Hinweis auf neue Versionen (GitHub, einmal am Tag); nur auf Wunsch
        'update_check'             => false,
        // v3.10.0 — Danke sagen: ab und zu (höchstens einmal im Quartal je Gerät) ein Hinweis aufs
        // Unterstützen, wenn die App gerade geholfen hat; nie in der Demo
        'support_hint'             => true,
        // v3.7.1 — Umgebungsname als Abzeichen neben dem Logo (etwa „TEST“); leer = keins
        'env_name'                 => '',

        // ── v3.2.0 — Einstieg (F1018, F1019) ──
        // Nutzungsstufe der Installation; mit Benutzern (F1023) hat jede Person
        // ihre eigene. Bestand nach dem Update: Experte (= die bisherige Oberfläche).
        'ui_level'                 => 'expert',  // beginner | advanced | expert
        // v3.15.0 (#104) — Technik und Anbindungen zeigen (Home Assistant, KI, Schlüssel, evcc, Heimnetz, Zugang,
        // System), unabhängig von der Stufe; mit Benutzern je Person wie die Stufe. null = keine Wahl: die Oberfläche
        // leitet es aus der Stufe ab (Einsteiger aus, Erfahren und Experte an), Bestand ohne Migration (lib/levels.js)
        'ui_tech'                  => null,      // null | true | false
        // v3.15.0 (#104, W2-92) — Posteingang ausblenden (für die Installation): Menü, Hinweise und „Zu tun“ verschwinden,
        // Daten, API und Eingangskanäle bleiben; die KI-Schnittstelle meldet „ausgeblendet“ (Mcp\Config::inboxHidden)
        'inbox_hidden'             => false,
        // true nur bei einer Neuinstallation, bis der Assistent fertig oder übersprungen ist
        'setup_pending'            => false,
        'setup_persona'            => null,      // s. PERSONAS
        'setup_way'                => null,      // v3.14.0 — laufend, s. SETUP_WAYS; null = nicht gewählt (leer angefangen, Bestand)
        'setup_source'             => null,      // v3.14.0 (O6) — einmalig, s. SETUP_SOURCES; null = nicht gewählt
        'setup_equipment'          => [],        // v3.14.0 (O5) — s. SETUP_EQUIPMENT; leer = nichts gewählt (leer angefangen, Bestand)
        // ── v3.2.0 (F1022) — evcc im Heimnetz (leer = aus, nur lokale Adressen) ──
        'evcc_endpoint'            => '',
        // ── v3.9.0 (F1033, #36) — Benachrichtigungen an Home Assistant (opt-in) ──
        // Webhook-ID und Token stehen NICHT hier, sondern in ha_notify_secret.json
        // (nie im Browser, nicht im Backup); Prüfung: HomeAssistant\NotifyConfig::normalizeSetting
        'ha_notify_enabled'        => false,
        'ha_notify_target'         => 'supervisor',   // supervisor (App in Home Assistant) | webhook | token
        'ha_notify_url'            => '',             // Adresse von Home Assistant (webhook, token)
        'ha_notify_service'        => 'persistent_notification.create',   // oder notify.<name>
        'ha_notify_events'         => ['reminder', 'deadline', 'warning', 'document'],
        'ha_notify_hour'           => 8,              // tägliche Prüfung ab dieser Stunde
        // ── v3.10.0 (#36) — HTTPS ins Heimnetz mit eigener PKI (Support\HomeTls) ──
        // Eigenes Stammzertifikat (PEM), zusätzlich zu den Systemzertifikaten und
        // zu ET_CA_FILE; leer = keins. Ein Zertifikat ist kein Geheimnis (Backup ja).
        'home_ca_pem'              => '',
        // „Zertifikat im Heimnetz nicht prüfen“: wirkt nur für Adressen im Heimnetz
        'home_tls_insecure'        => false,
        // ── v3.12.0 (F1037) — Energietracker für deine KI (MCP), nur Verwalter (Services\Mcp\Config) ──
        // ab Werk aus; ET_MCP=off sperrt fest. Ein Schlüssel mit Bereich mcp/mcp_write ist immer Pflicht.
        'mcp_enabled'              => false,
        // Kunden-, Vertrags-, Rechnungs-, Zählernummer, Markt- und Messlokation an die KI
        'mcp_share_identifiers'    => false,
        // Original-PDFs aus dem Posteingang an die KI (Ressource)
        'mcp_share_documents'      => false,
        // v3.12.0 (Skeptiker M1) — Übernahme nur in der App bestätigen: ab Werk an; aus = wie die Nachfrage des KI-Programms
        'mcp_apply_in_app'         => true,
        // ── v3.7.0 — Flexibilität: eigene Werte statt Beispielwerte (EXAMPLE_VALUES) ──
        // Defaults = FlexibilityInsightService::ASSUMPTIONS/APPLIANCES (Test hält es fest)
        'flex_heat_pump_share_pct'        => 30.0,  // % des Tagesverbrauchs der Wärmepumpe verschiebbar
        'flex_washer_cycles_per_week'     => 4.0,
        'flex_washer_kwh_per_cycle'       => 0.9,
        'flex_dishwasher_cycles_per_week' => 5.0,
        'flex_dishwasher_kwh_per_cycle'   => 1.0,
        // Steckzeit des Autos ohne evcc (Stunde von … bis, über Mitternacht, wenn bis ≤ von); leer = ganzer Ladetag
        'flex_ev_plugged_from'            => null,
        'flex_ev_plugged_until'           => null,

        // ── v1.3.0 — Gebäude-Stammdaten für kWh/m²-Benchmark ──
        'wohnflaeche_m2'           => 100,
        // veraltet (v2.9.0): ohne Wirkung, nicht mehr in der Oberfläche; keine Rechnung liest ihn, geliefert und angenommen
        // wird er weiter (Klasse A), entfällt frühestens mit v4.0.0 (wie min_temp_days_forecast)
        'baujahr'                  => null,
        'gebaeudetyp'              => 'efh',   // efh|rh|mfh|whg (Oberfläche; „reihenhaus" wird auch gelesen)
        // v2.10.0 (CALC-07) — energieausweis-nahe Kennzahl: Gebäudenutzfläche
        // 1,35 × Wohnfläche bei EFH/RH mit beheiztem Keller (sonst 1,2);
        // dezentrales Warmwasser bekommt einen Zuschlag: 20 kWh/m²·a bis
        // 31.12.2026, ab 01.01.2027 16 (§ 82 Abs. 2 GModG n. F.; BenchmarkService::CERT_RULES)
        'beheizter_keller'         => false,
        'warmwasser_dezentral'     => false,
        // ── v3.12.0 (m4b) — Angaben für Briefe (freiwillig, Haushalt › Gebäude, LETTER_KEYS) ──
        // Absender und Lieferanschrift; der Brief-Dialog füllt sie vor. Bleiben in den eigenen Daten
        // und im Backup; KI (MCP), Posteingang und Auslesen in der Cloud bekommen sie nie.
        'letter_sender_name'       => '',   // eine Zeile
        'letter_sender_address'    => '',   // Straße, Ort … je Zeile (\n), höchstens LETTER_ADDRESS_LINES
        'letter_supply_address'    => '',   // Lieferanschrift (Verbrauchsstelle), eine Zeile
        // v3.13.0 — mit Anmeldung ändert auf Wunsch nur ein Verwalter diese Angaben (App::adminOnly); ab Werk jede Person
        'letters_admin_only'       => false,
        // v3.1.0 (Paket H3) — Mieter-Paket (F1008) und Warmwasser (CALC-28).
        // eigentum = wie bisher; miete blendet „Mietverhältnis“ ein.
        'wohnverhaeltnis'          => 'eigentum', // eigentum | miete
        // Womit die Heizwärme erzeugt wird — für ihren CO₂-Wert (null = unbekannt, 0)
        'waerme_energietraeger'    => null,       // gas | heizoel | pellets | fernwaerme | strom | null
        // HeizkostenV § 9 Abs. 2: Q = 2,5 · V · (t_w − 10); Rechenwert für Warmwasserzähler
        'warmwasser_temp_c'        => DeData::DHW_TEMP_C,   // 60 °C, Schätzung der App (v3.15.0: Länderkern)
        // Womit das Warmwasser erwärmt wird (Hinweis „davon Warmwasser“ bei dieser Art)
        'warmwasser_energietraeger' => null,      // gas | heizoel | pellets | fernwaerme | strom | waerme | null

        // ── v1.3.0 — Energieträger-Konstanten (Hu, CO₂) ──
        // Heizöl EL: Heizwert ≈ 10.0 kWh/L; CO₂ 266 g/kWh (BAFA v3.4, Heizwert
        //   — passt, weil die App Heizöl mit dem Heizwert rechnet)
        // Pellets DIN EN ISO 17225-2 A1: Heizwert ≈ 4.8 kWh/kg
        //   v2.10.0: CO₂ 36 g/kWh (BAFA v3.4, CO₂-Äquivalente inkl. Vorkette; vorher 26)
        // Fernwärme: v2.10.0 BAFA-Pauschale 280 g/kWh (vorher 180) — der Wert des
        //   eigenen Netzes steht beim Versorger und ist der bessere
        'heizoel_kwh_per_l'        => 10.0,
        'pellets_kwh_per_kg'       => 4.8,
        'co2_heizoel'              => DeData::CO2_FACTORS_G_PER_KWH['heizoel'],
        'co2_pellets'              => DeData::CO2_FACTORS_G_PER_KWH['pellets'],
        'co2_fernwaerme'           => DeData::CO2_FACTORS_G_PER_KWH['fernwaerme'],

        // ── v1.3.0 — Regressionsmodelle ──
        'segmented_split_mode'     => 'auto',  // auto|fixed
        'segmented_fixed_split'    => 50.0,    // HGT-Wert bei mode=fixed

        // ── v1.3.0 — Heizöl/Pellets-Verteilungsmodell ──
        // Anteil der Liefermenge, der unabhängig von der Außentemperatur
        // verbraucht wird (Warmwasser, Stand-by). Rest wird HGT-gewichtet
        // auf die Tage zwischen zwei Lieferungen verteilt.
        'delivery_baseload_share'  => 0.15,    // 15% flach, 85% HGT-gewichtet

        // ── v1.3.0 — Tank-Warnung ──
        'tank_warn_pct'            => 15,      // Tank < 15% → Empfehlung „nachbestellen"

        // ── v1.3.0 — Termin-Erinnerungen ──
        'reminder_warn_days_before' => 14,
        'reminder_overdue_days'     => 0,
        // v3.4.0 (F1024) — Verlauf erledigter Hinweise: so viele Monate
        // aufbewahren (0 = unbegrenzt), aufgeräumt wird beim Schreiben
        'activity_keep_months'      => 60,

        // ── v1.3.0 — Empfehlungs-Engine (statistische Insights) ──
        'recommendation_anomaly_sigma'   => 2.0,  // Mehrverbrauch ohne Wetterkontext
        'recommendation_trend_pct_year'  => 3.0,  // Trend-Detektion
        'confidence_band_sigma'          => 1.28, // Breite des Prognosebands in σ (1,28 ≈ 80 %); bis v2.7 ohne Wirkung

        // ── v1.3.0 — Effizienzklassen kWh/m²·a (Heizenergie kombiniert) ──
        // Bandgrenzen = GModG (bis Juli 2026 GEG) Anlage 10 „Energieeffizienz-
        // klassen von Wohngebäuden“, Endenergie, „bis“ einschließlich. v3.5.0
        // geprüft: BGBl. 2026 I Nr. 226, Art. 2 Nr. 54 ändert ab 01.01.2027 nur
        // Überschrift und Spaltenkopf, die Grenzen bleiben (Begründung,
        // BT-Drs. 21/6278, S. 122). v3.15.0 (N1027) — die Grenzen stehen im Länderkern; alles darüber = H.
        'efficiency_class_thresholds' => DeData::EFFICIENCY_CLASS_THRESHOLDS,
    ];

    /**
     * v2.10.0 — Defaults vor ihrer Korrektur (Lektion 36: „ein Update darf
     * keine Zahl ändern, die der Nutzer nicht selbst angefasst hat").
     *
     * Die Migration 1.6.0 schreibt diese Werte in die settings.json jeder
     * Bestandsinstallation, die den Schlüssel nie gespeichert hat — deren
     * Zahlen bleiben also, wie sie waren. Neue Installationen bekommen die
     * korrigierten Defaults. `defaultUpdates()` bietet den Wechsel an.
     */
    public const LEGACY_DEFAULTS = [
        'co2_gas'                  => 201.0,
        'co2_strom_years'          => [],
        'co2_pellets'              => 26.0,
        'co2_fernwaerme'           => 180.0,
        'wasser_personen_referenz' => 127.0,
    ];

    public function __construct(private JsonStore $store) {}

    /** v2.10.0 — der aktuelle Default eines Schlüssels (für Migration und Angebot). */
    public static function defaultFor(string $key): mixed
    {
        return self::DEFAULTS[$key] ?? null;
    }

    /**
     * v2.10.0 — CO₂-Faktor einer Verbrauchsart für ein Jahr (g je Einheit).
     * Strom: der Wert des letzten eingetragenen Jahres bis einschließlich
     * `$year` aus `co2_strom_years`, davor `co2_strom`. Alle anderen: ihr
     * einer Wert.
     */
    public function co2Factor(string $key, int $year): float
    {
        if ($key === 'co2_strom') {
            $best = null;
            foreach ((array)$this->get('co2_strom_years', []) as $y => $v) {
                if ((int)$y <= $year && ($best === null || (int)$y > $best[0]) && is_numeric($v)) {
                    $best = [(int)$y, (float)$v];
                }
            }
            if ($best !== null) return $best[1];
        }
        return (float)$this->get($key, 0.0);
    }

    /**
     * v2.10.0 — Schlüssel, die noch den bei der Migration festgeschriebenen
     * alten Default tragen, obwohl ein korrigierter vorliegt. Die
     * Einstellungen bieten den Wechsel an („Neuere Standardwerte").
     *
     * @return list<array{key:string, current:mixed, recommended:mixed}>
     */
    public function defaultUpdates(): array
    {
        $user = $this->store->read('settings.json', []);
        if (!is_array($user)) $user = [];
        $out = [];
        foreach (self::LEGACY_DEFAULTS as $key => $legacy) {
            if (!array_key_exists($key, $user)) continue;          // nie festgeschrieben: gilt schon der neue
            $current = $user[$key];
            $sameAsLegacy = is_array($legacy) ? $current == $legacy : is_numeric($current) && abs((float)$current - $legacy) < 1e-9;
            if ($sameAsLegacy && self::DEFAULTS[$key] != $legacy) {
                $out[] = ['key' => $key, 'current' => $current, 'recommended' => self::DEFAULTS[$key]];
            }
        }
        return $out;
    }

    /**
     * v2.10.0 — Jahreswerte `Jahr → g/kWh` (Objekt) oder Liste
     * `[{year, g_per_kwh}]`; streng beim Speichern.
     *
     * @return array<int,float>
     */
    private static function normalizeYearMap(mixed $v, callable $t, string $key = 'co2_strom_years', float $max = 2000.0): array
    {
        if ($v === null || $v === '' || $v === []) return [];
        if (!is_array($v)) {
            throw new \InvalidArgumentException($t('errors.settings.valueInvalid', ['key' => $key, 'value' => gettype($v)]));
        }
        $out = [];
        foreach ($v as $k => $val) {
            if (is_array($val)) { $k = $val['year'] ?? null; $val = $val['g_per_kwh'] ?? $val['eur_t'] ?? $val['value'] ?? null; }
            $year = is_numeric($k) ? (int)$k : 0;
            $num = is_string($val) ? str_replace(',', '.', trim($val)) : $val;
            if ($year < 1990 || $year > 2100 || (string)$year !== trim((string)$k)
                || is_bool($num) || !is_numeric($num) || (float)$num < 0 || (float)$num > $max) {
                throw new \InvalidArgumentException($t('errors.settings.valueInvalid', [
                    'key' => $key, 'value' => trim((string)$k) . ': ' . (is_scalar($val) ? (string)$val : ''),
                ]));
            }
            $out[$year] = round((float)$num, 1);
        }
        ksort($out);
        return $out;
    }

    public function all(): array
    {
        // v2.6.0 — je Anfrage einmal lesen. Die Gas-Faktoren wurden bisher je
        // Tag und Segment neu aus settings.json geholt: 44.000 Dateizugriffe
        // für einen PDF-Bericht über zehn Jahre. Jeder Schreibvorgang über den
        // Store (auch set()) macht das Memo ungültig.
        // v3.15.1 (#160) — ein Schreibvorgang an einer anderen Datei nicht mehr: Ein Stapel mit tausend Ständen las die
        // Einstellungen sonst nach jedem Stand mehrfach neu. Ändert ein anderer Prozess die Datei, fällt es dabei wie bisher auf
        $gen = $this->store->generation();
        if ($this->memo !== null && $this->memoGen === $gen) return $this->memo;
        $key = $this->fileKey();
        if ($this->memo !== null && $this->memoKey === $key) {
            $this->memoGen = $gen;
            return $this->memo;
        }
        $user = $this->store->read('settings.json', []);
        if (!is_array($user)) $user = [];
        // v3.12.0 — Wohnfläche und Personen aus älteren Versionen (ungeprüft gespeichert): „120,5“ ist
        // 120,5; ein unlesbarer („viel“) oder negativer Wert gilt als nicht eingetragen (0 bleibt „keine
        // Angabe“ wie bisher). Bisher rechnete die Effizienz mit 120 m² und hielt die Fläche zugleich
        // für nicht eingetragen, „viel“ wurde 0 m², −5 eine negative Fläche.
        foreach (self::ENTERED_ONLY as $k) {
            if (!array_key_exists($k, $user) || $user[$k] === null || $user[$k] === '') continue;
            $n = \Energietracker\Support\Input::decimal($user[$k]);
            if ($n === null || $n < 0) unset($user[$k]);
            elseif (is_string($user[$k])) $user[$k] = $n == floor($n) ? (int)$n : $n;
        }
        // v3.12.0 — Schalter aus älteren Versionen oder einem Backup: null gilt als nicht gespeichert
        // (Vorgabe), ein Text wie „false“ nach Input::bool; Unlesbares ebenfalls als Vorgabe. Bisher las
        // jeder Leser selbst, `get('weather_auto_fill', true)` machte aus null „an“.
        foreach ($user as $k => $val) {
            if (!is_bool(self::DEFAULTS[$k] ?? null) || is_bool($val)) continue;
            $b = $val === null ? null : \Energietracker\Support\Input::bool($val);
            if ($b === null) unset($user[$k]); else $user[$k] = $b;
        }
        // v3.13.0 (K2d) — Bestand nach derselben Prüfung wie PATCH /api/settings und der Backup-Import (problems()):
        // Ein gespeicherter Wert, den die Prüfung heute abweist (`forecast_model: []`, eine Heizgrenze von 10³⁰⁰ aus
        // einer älteren Version), gilt mit der Vorgabe; die Datei bleibt, wie sie ist. Bisher legte er nach dem Update
        // fast alle Ansichten mit 500 lahm. Ein zu langer Ortsname bleibt lesbar (Paket F: Bestand über der Grenze).
        // v3.14.0 (O6, D4) — der Umzug stand bis zur Trennung in laufend und einmalig unter `setup_way`: so gespeichert
        // gilt er als einmaliger Weg (`setup_source`), laufend ist nichts gewählt. Vor der Prüfung, die `move` sonst
        // als ungültig verwürfe; die Datei bleibt, wie sie ist (der nächste Schluss des Assistenten schreibt beide).
        if (($user['setup_way'] ?? null) === 'move') {
            $user['setup_source'] ??= 'move';
            $user['setup_way'] = null;
        }
        foreach ($this->storedProblems($user) as $k) unset($user[$k]);
        // v3.14.0 (Paket N) — streng beim Speichern, tolerant beim Lesen (Lektion 36): Eine Zahlen-Einstellung, die eine
        // ältere Version oder ein Backup-Import bis 3.13 als Text gespeichert hat („15,5“), gilt als die Zahl, die PATCH
        // /api/settings speichern würde (numbersAsStored, dieselbe Regel wie der Import). Die Datei bleibt, wie sie ist. Bis
        // dahin las jeder Leser selbst, `(float)"15,5"` rechnete mit 15. Ohne Übersetzung geprüft wie in storedProblems():
        // Die Übersetzung liest selbst Einstellungen und käme sonst während all() wieder hier an.
        $i18n = $this->i18n;
        $this->i18n = null;
        try {
            $user = $this->numbersAsStored($user);
        } finally {
            $this->i18n = $i18n;
        }
        $this->memoGen = $gen;
        $this->memoKey = $key;
        $this->memoUser = $user;
        $all = array_merge(self::DEFAULTS, $user);
        // v3.14.0 — die Nutzungsstufe ohne gespeicherte Wahl: Solange die Einrichtung offen ist (`setup_pending`: erster
        // Start, „Ganz leer“) und das Haus keine Werte hat, gilt „Einsteiger“, bis jemand eine Stufe wählt (Liste „Erste
        // Schritte“, „Du bist hier“, Stufenwahl); ein Zähler von Hand ohne Stand ist noch kein Wert
        // (DemoService::isEmptyApartFromMeters). Bestand ohne gespeicherte Stufe bleibt bei der Vorgabe „Experte“ (DEFAULTS,
        // die bisherige Oberfläche): Update aus 3.13 ohne `setup_pending`, und mit Werten auch dann, wenn der Assistent
        // unter 3.13 nur geschlossen wurde (× oder Escape ließen `setup_pending` wahr). Ohne angehängte Quelle die Vorgabe.
        // v3.15.1 (#160) — hängt die Stufe an den Werten des Hauses, zählt für das Memo jeder Schreibvorgang
        if (!isset($user['ui_level']) && $all['setup_pending'] === true) $this->memoKey = null;
        if (!isset($user['ui_level']) && $all['setup_pending'] === true
            && $this->withoutValues !== null && ($this->withoutValues)() === true) $all['ui_level'] = 'beginner';
        return $this->memo = $all;
    }

    /** @var array<string,mixed>|null */
    private ?array $memo = null;
    /** @var array<string,mixed> v3.6.0 — der gespeicherte Teil (ohne Defaults) zum Memo */
    private array $memoUser = [];
    private int $memoGen = -1;
    /** @var string|null v3.15.1 (#160) — fileKey() zum Memo; null: das Memo hängt an mehr als settings.json */
    private ?string $memoKey = null;

    /** Stand von settings.json: eigene Schreibvorgänge und die Datei selbst (Inode, Größe, Zeit) */
    private function fileKey(): string
    {
        $path = $this->store->path('settings.json');
        clearstatcache(true, $path);
        $st = @stat($path);
        return $this->store->generationOf('settings.json') . '|' . ($st === false ? '-' : $st['ino'] . '|' . $st['size'] . '|' . $st['mtime']);
    }

    /**
     * v3.6.0 — Hat jemand die Angabe eingetragen? Wahr, wenn `settings.json`
     * den Schlüssel mit einer Zahl über 0 trägt — auch 100 m² oder 2 Personen,
     * die dem Default gleichen. Nie gespeichert (Neuinstallation, der Erststart
     * schreibt nur Abweichungen) oder geleert: falsch.
     */
    public function isEntered(string $key): bool
    {
        $v = $this->stored($key);
        return is_numeric($v) && (float)$v > 0;
    }

    /** v3.7.0 — Trägt `settings.json` einen Wert für den Schlüssel (nicht nur den Default)? */
    public function isStored(string $key): bool
    {
        return $this->stored($key) !== null;
    }

    /**
     * v3.7.0 — Beispielwerte (EXAMPLE_VALUES), die niemand gespeichert hat
     * (`example_keys` in GET /api/settings): Die Einstellungen zeigen das Feld
     * leer, mit dem Beispielwert als Platzhalter.
     *
     * @return list<string>
     */
    public function exampleKeys(): array
    {
        return array_values(array_filter(array_keys(self::EXAMPLE_VALUES), fn(string $k) => $this->stored($k) === null));
    }

    /** v3.6.0 — der gespeicherte Wert eines Schlüssels ohne Default (null = nie gespeichert oder geleert). */
    private function stored(string $key): mixed
    {
        $this->all();
        $v = $this->memoUser[$key] ?? null;
        return $v === '' ? null : $v;
    }

    /**
     * v3.6.0 — Schlüssel aus ENTERED_ONLY, deren Wert nur der Default ist,
     * weil niemand sie gespeichert hat (`assumed_keys` in GET /api/settings;
     * die Einstellungen zeigen das Feld dann leer, mit dem Default als Platzhalter).
     *
     * @return list<string>
     */
    public function assumedKeys(): array
    {
        return array_values(array_filter(self::ENTERED_ONLY, fn(string $k) => $this->stored($k) === null));
    }

    /**
     * v3.14.0 (Onboarding, Nacharbeit) — Auswahlen aus CHOSEN_ONLY, die nur ihre Vorgabe tragen, weil niemand sie
     * gespeichert hat (`default_keys` in GET /api/settings; eine gespeicherte leere Liste ist eine Wahl: seit O6 „keine
     * Art“, activeUtilities()).
     *
     * @return list<string>
     */
    public function defaultKeys(): array
    {
        return array_values(array_filter(self::CHOSEN_ONLY, fn(string $k) => $this->stored($k) === null));
    }

    /**
     * v3.14.0 — Einstellungen aus SUGGESTED_UNTIL_STORED, die niemand gespeichert hat (`suggested_keys` in GET /api/settings).
     *
     * @return list<string>
     */
    public function suggestedKeys(): array
    {
        return array_values(array_filter(self::SUGGESTED_UNTIL_STORED, fn(string $k) => $this->stored($k) === null));
    }

    /** v2.6.0 — ändert sich mit jedem Schreibvorgang (für abgeleitete Memos). */
    public function version(): int
    {
        return $this->store->generation();
    }

    /**
     * v3.14.0 (Onboarding O1, Bruchstelle 8) — die eingeschalteten Verbrauchsarten, **eine** Regel für jeden Leser:
     * die gespeicherte Liste ohne doppelte Arten, in ihrer Reihenfolge; eine leere Liste heißt „alle“, wie in der
     * Oberfläche (`state.js` activeUtilities, „leer = alle“). Nie gespeichert, oder gespeichert, wie PATCH es abweist
     * (eine unbekannte Art, v3.13.0 K2d: all()), gilt die Vorgabe (`DEFAULTS`: Gas, Strom, Wasser). GET /api/settings liefert die Vorgabe mit, die
     * Oberfläche liest also dasselbe wie der Server; Bestandsinstallationen ohne Einstellung sehen weiter genau diese
     * drei Arten. Bis v3.13 las jeder Dienst selbst: die meisten „leer = alle“, das Messkonzept „leer = keine“ (es
     * schaltete beim Anlegen von „alle“ auf die Arten des Konzepts um), der Jahresbericht für die Wärmepumpe ebenso.
     *
     * v3.14.0 (Onboarding O6, E3) — eine gespeicherte **leere** Liste heißt „keine Art gewählt“ („Ohne Fragen leer
     * anfangen“): Im leeren Haus ist dann keine Art eingeschaltet, die Seitenleiste zeigt keine, und die Liste „Erste
     * Schritte“ führt zuerst zur Wahl. Eine Art mit Zählern schaltet eine leere Wahl nie ab: Sie bleibt eingeschaltet
     * (dieselbe Regel wie der Einrichtungsassistent ohne gespeicherte Wahl, chosenUtilities). Bis v3.13 hieß die leere
     * Liste „alle“; ein Haus, das sie so gespeichert hat (alle Kästchen unter Verbrauchsarten abgewählt), sieht danach
     * die Arten mit Zählern statt aller neun; die Arten ohne Zähler hatten keine Daten (ActiveUtilitiesEmptyChoiceTest).
     * GET /api/settings liefert die so aufgelöste Liste (SettingsController), die Oberfläche liest sie wörtlich.
     *
     * @return list<string>
     */
    public function activeUtilities(): array
    {
        $a = $this->get('active_utilities');
        $out = [];
        foreach (is_array($a) ? $a : [] as $k) {
            if (is_string($k) && Utilities::exists($k) && !in_array($k, $out, true)) $out[] = $k;
        }
        return $out === [] ? $this->utilitiesWithMeters() : $out;
    }

    /**
     * v3.14.0 (O6) — Arten, die Zähler haben (auch abgeschaltete Zähler: an ihnen hängen Daten), in der Reihenfolge der
     * Verbrauchsarten. Nur für die leere Wahl gelesen (activeUtilities), sonst nie.
     *
     * @return list<string>
     */
    private function utilitiesWithMeters(): array
    {
        $out = [];
        foreach (Utilities::keys() as $u) {
            $m = $this->store->read("$u/meters.json", []);
            if (is_array($m) && array_filter($m, 'is_array') !== []) $out[] = $u;
        }
        return $out;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /**
     * v3.13.0 (Paket wechsel) — der Fälligkeitstag, wenn ein monatlicher Abschlag als ganze Rate zählt
     * (`advance_counting` = `due_day`), sonst null (tagesanteilig, Standard). Gespeichert ist der Tag geprüft
     * (1 bis 31); ein anderer Wert aus einer von Hand geänderten Datei gilt geklemmt, ohne Zahl als 1.
     */
    public function advanceDueDay(): ?int
    {
        if ($this->get('advance_counting') !== 'due_day') return null;
        $day = $this->get('advance_due_day');
        return is_numeric($day) ? max(1, min(31, (int)$day)) : 1;
    }

    public function set(array $patch): array
    {
        $current = $this->store->read('settings.json', []);
        if (!is_array($current)) $current = [];
        $current = $this->apply($current, $patch);
        $this->guardInboxProvider($current, $patch);
        $this->store->write('settings.json', $current);
        return $this->all();
    }

    /**
     * v3.12.0 — Schlüssel einer Einstellungsdatei (etwa aus einem Backup), die PATCH /api/settings abweisen
     * würde. Prüft je Schlüssel dieselbe Regel wie set(), ohne zu schreiben; unbekannte Schlüssel zählen
     * nicht (set() übergeht sie ebenso).
     *
     * @param array<string,mixed> $settings
     * @return list<string>
     */
    public function problems(array $settings): array
    {
        $bad = [];
        foreach ($settings as $k => $v) {
            if (!is_string($k) || !array_key_exists($k, self::DEFAULTS)) continue;
            try {
                // die Gas-Faktoren tolerant wie beim Lesen (nur die Form): ältere Stände außerhalb der
                // Plausibilitätsbänder rechnen weiter (Lektion 36, ConversionFactorService::normalizeList)
                if ($k === 'gas_conversion_factors') { ConversionFactorService::normalizeList($v, $this->translator(), false); continue; }
                $this->apply([], [$k => $v]);
            } catch (\InvalidArgumentException) {
                $bad[] = $k;
            }
        }
        return $bad;
    }

    /**
     * v3.14.0 — Eine Einstellungsdatei (Backup-Import) mit Zahlen so, wie set() sie speichert: Ein Text, den
     * Input::decimal als Zahl liest („182,5“, „12.5“), wird an einer Zahlen-Einstellung die Zahl, die PATCH
     * /api/settings speichern würde. Alles andere bleibt, wie es ist: Zahlen, Text an Text-Einstellungen, unbekannte
     * Schlüssel und Werte, die die Prüfung abweist (die meldet problems()). Nur Zahlen ändern ihre Form; die übrigen
     * Bereinigungen von set() (Gas-Faktoren streng, Kürzen, Leeren) wirken hier bewusst nicht, eine ältere eigene
     * Sicherung soll sich unverändert einspielen (Lektion 36).
     *
     * @param array<array-key,mixed> $settings
     * @return array<array-key,mixed>
     */
    public function numbersAsStored(array $settings): array
    {
        foreach ($settings as $k => $v) {
            if (!is_string($k) || !is_string($v) || !array_key_exists($k, self::DEFAULTS)
                || \Energietracker\Support\Input::decimal($v) === null) continue;
            try {
                $stored = $this->apply([], [$k => $v]);
            } catch (\InvalidArgumentException) {
                continue;
            }
            if (is_int($stored[$k] ?? null) || is_float($stored[$k] ?? null)) $settings[$k] = $stored[$k];
        }
        return $settings;
    }

    /**
     * v3.13.0 (K2d) — Bestand: gespeicherte Schlüssel, deren Wert die Prüfung von set() heute abweist (wie problems()),
     * ohne Höchstlängen (ein längerer Text aus einer älteren Version bleibt lesbar, Paket F). Für all() und die Funde
     * des Bestands (DataIssues).
     *
     * @param array<string,mixed> $settings
     * @return list<string>
     */
    /**
     * v3.13.0 (K2d) — Schlüssel, die ihr Leser selbst nachsichtig liest (und die der Bestand deshalb nicht auf die
     * Vorgabe setzt): der Fälligkeitstag wird geklemmt (advanceDueDay(), Paket wechsel).
     */
    private const TOLERANT_READ = ['advance_due_day'];

    public function storedProblems(array $settings): array
    {
        $bad = [];
        // ohne Übersetzung prüfen: Gefragt ist nur, ob, nicht die Meldung. Die Übersetzung liest selbst Einstellungen
        // (Währung, Sprache) und käme sonst während all() wieder hier an.
        $i18n = $this->i18n;
        $this->i18n = null;
        try {
            foreach ($settings as $k => $v) {
                if (!is_string($k) || !array_key_exists($k, self::DEFAULTS) || $v === null || in_array($k, self::TOLERANT_READ, true)) continue;
                try {
                    if ($k === 'gas_conversion_factors') { ConversionFactorService::normalizeList($v, $this->translator(), false); continue; }
                    $this->apply([], [$k => $v]);
                } catch (\Energietracker\Support\LocalizedException $e) {
                    if ($e->key !== 'errors.common.tooLong') $bad[] = $k;
                } catch (\InvalidArgumentException) {
                    $bad[] = $k;
                }
            }
        } finally {
            $this->i18n = $i18n;
        }
        return $bad;
    }

    /**
     * Die Prüfung und Umwandlung von set(), auf eine Kopie angewandt.
     *
     * @param array<string,mixed> $current
     * @param array<string,mixed> $patch
     * @return array<string,mixed>
     */
    private function apply(array $current, array $patch): array
    {
        foreach ($patch as $k => $v) {
            if (!array_key_exists($k, self::DEFAULTS)) continue;
            \Energietracker\Support\TextLimits::assert([$k => $v], 'settings');   // v3.13.0 (Paket F) — Ortsname; auch im Backup-Import (problems())
            // v3.9.0 (F1033) — Benachrichtigungen an Home Assistant: eine Prüfung für Karte und PATCH /api/settings
            if (str_starts_with($k, 'ha_notify_')) {
                $current[$k] = \Energietracker\Services\HomeAssistant\NotifyConfig::normalizeSetting($k, $v);
                continue;
            }
            // v3.12.0 (m4b) — Angaben für Briefe: Zeilen bereinigt, Länge wie im Brief; leer = nicht angegeben
            if (in_array($k, self::LETTER_KEYS, true)) {
                $clean = self::cleanLetterValue($k, $v);
                if ($clean === null) {
                    throw new \InvalidArgumentException(($this->translator())($k === 'letter_sender_address' ? 'errors.settings.letterLines' : 'errors.settings.letterLine', [
                        'lines' => self::LETTER_ADDRESS_LINES, 'chars' => self::LETTER_LINE_MAX,
                    ]));
                }
                if ($clean === '') unset($current[$k]); else $current[$k] = $clean;
                continue;
            }
            // v3.12.0 (F1037) — Schalter streng (ein Text „false“ schaltet nicht ein); zuerst nur die
            // der KI, jetzt jede Einstellung, deren Vorgabe ein Wahrheitswert ist (etwa weather_auto_fill).
            // Eine Regel für alle Schreibwege (Support\Input::bool): auch `null` ist „aus“. Bisher blieb
            // null stehen, und der Wetterabgleich las es als „an“.
            // v3.15.0 (#104) — `ui_tech` ist ein Schalter mit einem dritten Zustand: null oder leer nimmt die Wahl zurück
            // (es gilt wieder die Vorgabe aus der Stufe), sonst streng wie jeder Schalter
            if ($k === 'ui_tech') {
                $noChoice = $v === null || $v === '';
                $tech = $noChoice ? null : \Energietracker\Support\Input::bool($v);
                if (!$noChoice && $tech === null) {
                    throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', ['key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v)]));
                }
                if ($tech === null) unset($current[$k]);
                else $current[$k] = $tech;
                continue;
            }
            if (is_bool(self::DEFAULTS[$k] ?? null)) {
                $b = \Energietracker\Support\Input::bool($v);
                if ($b === null) {
                    throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', ['key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v)]));
                }
                $current[$k] = $b;
                continue;
            }
            // v3.6.0 — ein geleertes Feld nimmt die Angabe zurück (nicht eingetragen,
            // es gilt wieder der Default); bisher stand dann null in settings.json
            if (in_array($k, self::ENTERED_ONLY, true) && ($v === null || $v === '')) {
                unset($current[$k]);
                continue;
            }
            // v3.13.0 (Paket wechsel) — ein leerer Fälligkeitstag (das Feld steht nur bei „ganze Rate“) gilt wieder als 1
            if ($k === 'advance_due_day' && ($v === null || $v === '')) {
                unset($current[$k]);
                continue;
            }
            // v3.7.0 — Beispielwerte der Flexibilität: leer = zurück zum Beispielwert, sonst Zahl in den Grenzen
            if (isset(self::EXAMPLE_VALUES[$k])) {
                if ($v === null || $v === '') { unset($current[$k]); continue; }
                [$min, $max, $int] = self::EXAMPLE_VALUES[$k];
                $num = \Energietracker\Support\Input::decimal($v);   // v3.13.0 — dieselbe Lesart wie jede Zahl
                if ($num === null || $num < $min || $num > $max || ($int && $num != floor($num))) {
                    throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', ['key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v)]));
                }
                $current[$k] = $int ? (int)$num : round($num, 2);
                continue;
            }
            // v3.12.0 — der Typ folgt der Vorgabe: Text bleibt Text (eine Zahl wird Text), eine Liste bleibt
            // eine Liste. Bisher kam jeder Typ durch: `forecast_model: []` wurde gespeichert und legte danach
            // Übersicht, Zu tun und Jahresbericht mit 500 lahm, `reference_source: []` scheiterte beim
            // Speichern selbst mit 500, `env_name: true` wurde „1“.
            $def = self::DEFAULTS[$k];
            if (is_string($def) && $v !== null && !is_string($v)) {
                if (is_int($v) || (is_float($v) && is_finite($v))) $v = (string)$v;
                else throw $this->invalid($k, $v);
            }
            // v3.14.0 (O5) — Ausstattung: eine Liste bekannter Wörter, gespeichert in der Reihenfolge von SETUP_EQUIPMENT;
            // leer (null, '') heißt nichts gewählt
            if ($k === 'setup_equipment') {
                if ($v === null || $v === '') $v = [];
                if (!is_array($v) || !array_is_list($v)) throw $this->invalid($k, $v);
                foreach ($v as $e) if (!is_string($e) || !in_array($e, self::SETUP_EQUIPMENT, true)) throw $this->invalid($k, $e);
                $v = array_values(array_intersect(self::SETUP_EQUIPMENT, $v));
            }
            if ($k === 'active_utilities') {
                if (!is_array($v) || !array_is_list($v)) throw $this->invalid($k, $v);
                foreach ($v as $u) if (!is_string($u) || !Utilities::exists($u)) throw $this->invalid($k, $u);
                $v = array_values(array_unique($v));
            }
            if ($k === 'efficiency_class_thresholds') {
                if (!is_array($v) || ($v !== [] && array_is_list($v))) throw $this->invalid($k, $v);
                foreach ($v as $cls => $lim) {
                    $n = \Energietracker\Support\Input::decimal($lim);
                    if (!array_key_exists($cls, $def) || $n === null || $n < 0 || $n > 10000) throw $this->invalid($k, $lim);
                    $v[$cls] = $n == floor($n) ? (int)$n : $n;
                }
            }
            // nur eine Jahreszahl oder nichts (v3.15.0: wieder wirksam, die Werkstatt schlägt daraus die Heizflächen vor)
            if ($k === 'baujahr' && $v !== null && $v !== '') {
                $n = \Energietracker\Support\Input::decimal($v);
                if ($n === null || $n != floor($n) || $n < 1000 || $n > 2100) throw $this->invalid($k, $v);
                $v = (int)$n;
            }
            if ($k === 'baujahr' && $v === '') $v = null;
            // v2.5.0 — F1012: Die Faktorliste wird beim Speichern normalisiert
            // und validiert (Ableitung z × Hs, Sortierung, Grenzen). Ein
            // Tippfehler wie 115 statt 11,5 würde sonst jeden Gasverbrauch
            // verzehnfachen — still, ohne Fehlermeldung.
            if ($k === 'gas_conversion_factors') {
                $v = ConversionFactorService::normalizeList($v, $this->translator());
                if ($v === []) $v = self::defaultGasConversionFactors();
            }
            // v2.10.0 (CALC-19) — Strom-CO₂ je Jahr
            if ($k === 'co2_strom_years') {
                $v = self::normalizeYearMap($v, $this->translator());
            }
            // v3.1.0 (H4) — CO₂-Preis je Jahr in €/t
            if ($k === 'co2_price_eur_t_years') {
                $v = self::normalizeYearMap($v, $this->translator(), $k, 1000.0);
            }
            // v2.7.0 — Länderprofil: nur bekannte Werte. Eine unbekannte
            // Zeitzone würde date_default_timezone_set() beim nächsten Start
            // mit einer Warnung quittieren und still UTC rechnen.
            // v3.1.0 — „keine Angabe" aus der Oberfläche (none/leer) ist null
            if (in_array($k, ['waerme_energietraeger', 'warmwasser_energietraeger', 'setup_persona', 'setup_way'], true) && ($v === '' || $v === 'none')) $v = null;
            if ($k === 'setup_source' && $v === '') $v = null;   // v3.14.0 (O6) — „none“ ist hier eine Antwort („keine Daten“)
            // v3.10.0 — umbenannte Zeitzonen: Systeme ohne die alten Verweise (Debian/Ubuntu: tzdata-legacy)
            // kennen etwa „Europe/Kiev“ nicht mehr, Browser melden ihn teils noch; dann der neue Name
            if ($k === 'timezone' && is_string($v) && isset(self::TIMEZONE_RENAMED[$v])
                && !in_array($v, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
                $v = self::TIMEZONE_RENAMED[$v];
            }
            $allowed = match ($k) {
                'country'     => Countries::codes(),
                'currency'    => array_keys(Countries::CURRENCIES),
                // ALL_WITH_BC: Browser bieten teils noch ältere Namen an (Europe/Kiev)
                'timezone'    => \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),
                'gas_cv_unit' => self::GAS_CV_UNITS,
                'ocr_api'     => ['ollama', 'openai'],   // v3.1.0
                'ui_level'      => self::UI_LEVELS,        // v3.2.0
                'setup_persona' => [null, ...self::PERSONAS],
                'setup_way'     => [null, ...self::SETUP_WAYS],   // v3.14.0
                'setup_source'  => [null, ...self::SETUP_SOURCES],   // v3.14.0 (O6)
                'wohnverhaeltnis' => ['eigentum', 'miete'],
                'waerme_energietraeger'     => [null, 'gas', 'heizoel', 'pellets', 'fernwaerme', 'strom'],
                'warmwasser_energietraeger' => [null, 'gas', 'heizoel', 'pellets', 'fernwaerme', 'strom', 'waerme'],
                'inbox_provider'       => ['local', ...\Energietracker\Services\Inbox\CloudConfig::PROVIDERS],   // v3.7.0
                'inbox_cloud_provider' => \Energietracker\Services\Inbox\CloudConfig::PROVIDERS,
                // v3.12.0 — Auswahlwerte, die bisher jeden Text (und jede Liste) annahmen
                'forecast_model'       => self::FORECAST_MODELS,
                'segmented_split_mode' => ['auto', 'fixed'],
                'gebaeudetyp'          => self::BUILDING_TYPES,
                'advance_counting'     => self::ADVANCE_COUNTING,   // v3.13.0 (Paket wechsel)
                'language'             => $this->i18n !== null ? $this->i18n->supported() : self::languageCodes(),
                default       => null,
            };
            if ($allowed !== null && !in_array($v, $allowed, true)) {
                throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', [
                    'key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v),
                ]));
            }
            // v2.9.0 (Review CALC-24) — Abrechnungsstichtag als echter
            // Kalendertag (MM-TT). „13-45" ergab bisher ein unmögliches Datum
            // und null verbleibende Monate im Saldo.
            // v3.1.0 (H2) — Grenzen und Adresse der Texterkennung
            $range = match ($k) {
                'attachments_max_mb' => [10, 100000],
                'ocr_timeout_s'      => [5, 300],
                'inbox_timeout_s'    => [30, 300],   // v3.7.0
                'warmwasser_temp_c'  => [30, 90],
                'co2_price_scenario_from' => [2021, 2100],
                'activity_keep_months' => [0, 1200],   // v3.4.0 (F1024)
                'inbox_cloud_timeout_s' => [10, 600],  // v3.7.0
                default              => null,
            };
            // v3.12.0 — erst der Bereich, dann die Ganzzahl: (int)1e308 ist unter PHP 8.5 ein Fehler (500)
            // v3.13.0 — jede Zahl gelesen wie die übrigen (Support\Input::decimal: Komma als Dezimaltrenner)
            $rangeNum = $range !== null ? \Energietracker\Support\Input::decimal($v) : null;
            $bad = ($range !== null && ($rangeNum === null || $rangeNum < $range[0] || $rangeNum > $range[1] || floor($rangeNum) != $rangeNum))
                || (in_array($k, ['ocr_endpoint', 'evcc_endpoint'], true) && !self::isHttpUrlOrEmpty($v))
                || ($k === 'ocr_model' && (!is_string($v) || strlen($v) > 200))
                // v3.7.0 — Modellname des lokalen Diensts wie beim Bildmodell (der Anbieter ist eine
                // Auswahl, s. $allowed); Cloud-Modell wie „claude-opus-5-5“ oder „org/modell:tag“
                || ($k === 'inbox_model' && (!is_string($v) || strlen($v) > 200))
                || ($k === 'inbox_cloud_model' && (!is_string($v) || !preg_match('#^[A-Za-z0-9._:/@+-]{0,200}$#', trim($v))))
                || ($k === 'inbox_cloud_endpoint' && !is_string($v));
            // v3.7.0 — Cloud-Adresse: nur https:// und nie das Heimnetz (Gegenstück zu ocr_endpoint);
            // die Namensauflösung prüft der Anschluss bei jedem Aufruf
            if ($k === 'inbox_cloud_endpoint' && is_string($v) && trim($v) !== '') \Energietracker\Services\Inbox\CloudHttp::checkUrl($v);
            if ($k === 'inbox_cloud_enabled') $v = (bool)$v;
            if ($bad) {
                throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', [
                    'key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v),
                ]));
            }
            if ($range !== null) $v = (int)$rangeNum;
            // v3.1.0 (H7) — PV-Vermeidungsfaktor und angenommener Eigenverbrauch; leer = aus
            if (in_array($k, ['co2_pv_avoided', 'pv_assumed_self_consumption_pct', 'reference_strom_kwh', 'reference_heat_kwh_m2'], true)) {
                $max = ['co2_pv_avoided' => 2000.0, 'pv_assumed_self_consumption_pct' => 100.0,
                        'reference_strom_kwh' => 100000.0, 'reference_heat_kwh_m2' => 1000.0][$k];
                $n = \Energietracker\Support\Input::decimal($v);   // v3.13.0 — Komma wie an jeder Zahl
                if ($v === '' || $v === null) $v = null;
                elseif ($n === null || $n < 0 || $n > $max) {
                    throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', ['key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v)]));
                } else $v = round($n, 1);
            }
            if ($k === 'co2_price_scenario_eur_t') {
                $n = \Energietracker\Support\Input::decimal($v);   // v3.13.0 — Komma wie an jeder Zahl
                if ($v === '' || $v === null) $v = null;
                elseif ($n === null || $n < 0 || $n > 1000) {
                    throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', ['key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v)]));
                } else $v = round($n, 2);
            }
            if ($k === 'ocr_endpoint' || $k === 'ocr_model' || $k === 'evcc_endpoint' || $k === 'inbox_model'
                || $k === 'inbox_cloud_endpoint' || $k === 'inbox_cloud_model') $v = trim((string)$v);
            // v3.4.0 (N1020) — Hostliste: kanonisch „a.example, *.b.example"
            if ($k === 'allowed_hosts') $v = self::normalizeHostList($v, $this->translator());
            if ($k === 'setup_pending') $v = (bool)$v;
            // v3.1.0 (H8) — Quelle der Vergleichswerte: kurzer Text
            if ($k === 'reference_source') $v = mb_substr(trim((string)$v), 0, 120);
            // v3.7.1 — Umgebungsname: bereinigt (ohne Steuerzeichen und Tags, Leerraum
            // zusammengefasst) und auf ENV_NAME_MAX Zeichen begrenzt
            if ($k === 'env_name') {
                if (!is_scalar($v) && $v !== null) {
                    throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', ['key' => $k, 'value' => gettype($v)]));
                }
                $v = self::cleanEnvName((string)$v);
            }
            if ($k === 'warmwasser_elektrisch' || $k === 'update_check' || $k === 'home_tls_insecure' || $k === 'support_hint') $v = (bool)$v;
            // v3.10.0 (#36) — eigenes Stammzertifikat: nur lesbare Zertifikate, nie ein privater Schlüssel
            if ($k === 'home_ca_pem') $v = \Energietracker\Support\HomeTls::normalizeSetting($v);
            if (str_starts_with($k, 'billing_cycle_anchor_') && !self::isMonthDay($v)) {
                throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', [
                    'key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v),
                ]));
            }
            // v3.12.0 — Zahlen-Einstellungen: eine Zahl oder ein Text mit Dezimalpunkt bzw. -komma
            // (Support\Input::decimal), sonst 400. Bisher kam jeder Wert durch: „120,5“ m² rechnete als
            // 120, „viel“ als 0, −5 als negative Fläche. Grenzen, wo sie fachlich klar sind (NUMBER_LIMITS).
            if ($range === null && (is_int(self::DEFAULTS[$k]) || is_float(self::DEFAULTS[$k])) && $v !== null && $v !== '') {
                $n = \Energietracker\Support\Input::decimal($v);
                [$lo, $hi, $int] = self::NUMBER_LIMITS[$k] ?? [null, null, false];   // jede Zahl hat eine Zeile (SettingsTypesTest)
                if ($n === null || ($lo !== null && $n < $lo) || ($hi !== null && $n > $hi) || ($int && $n != floor($n))) {
                    throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', [
                        'key' => $k, 'value' => is_scalar($v) ? (string)$v : gettype($v),
                    ]));
                }
                $v = (is_int(self::DEFAULTS[$k]) && $n == floor($n)) ? (int)$n : $n;
            }
            $current[$k] = $v;
        }
        return $current;
    }

    /** v3.7.1 — höchstens so viele Zeichen hat der Umgebungsname (das Abzeichen bleibt auch am Handy einzeilig). */
    public const ENV_NAME_MAX = 12;

    /**
     * v3.12.0 (m4b) — Angaben für Briefe: persönliche Daten des Haushalts. Eine Liste für alle Stellen, die sie
     * zurückhalten (KI über MCP, Posteingang) oder prüfen (Backup). Zeichen je Zeile wie im Brief
     * (LetterService::LINE_MAX); die Anschrift hat bis zu vier Zeilen, Name und Lieferanschrift eine.
     */
    public const LETTER_KEYS = ['letter_sender_name', 'letter_sender_address', 'letter_supply_address'];
    public const LETTER_LINE_MAX = 60;
    public const LETTER_ADDRESS_LINES = 4;

    /**
     * v3.12.0 (m4b) — eine Angabe für Briefe bereinigt: Steuerzeichen und Leerraum am Rand weg, leere Zeilen weg.
     * Zu lang oder zu viele Zeilen: null (der Aufrufer meldet den Fehler, das Backup ein Problem).
     */
    public static function cleanLetterValue(string $key, mixed $v): ?string
    {
        if ($v === null) return '';
        if (!is_scalar($v) || is_bool($v)) return null;
        $lines = preg_split('/\R/u', (string)$v) ?: [];
        $lines = array_values(array_filter(array_map(
            fn($l) => trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $l))), $lines), fn($l) => $l !== ''));
        $maxLines = $key === 'letter_sender_address' ? self::LETTER_ADDRESS_LINES : 1;
        if (count($lines) > $maxLines) return null;
        foreach ($lines as $l) if (mb_strlen($l) > self::LETTER_LINE_MAX) return null;
        return implode("\n", $lines);
    }

    /** v3.7.1 — Umgebungsname bereinigt: keine Tags, keine Steuerzeichen, einfacher Leerraum, gekürzt. */
    public static function cleanEnvName(string $v): string
    {
        $v = strip_tags($v);
        $v = (string)preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $v);
        $v = trim((string)preg_replace('/\s+/u', ' ', $v));
        return trim(mb_substr($v, 0, self::ENV_NAME_MAX));
    }

    /**
     * v3.7.0 — eine Wahrheit, wer ausliest (`inbox_provider`): ein Cloud-Dienst
     * nur, wenn ein Verwalter das Auslesen in der Cloud für genau ihn
     * eingeschaltet hat (`inbox_cloud_enabled`, `inbox_cloud_provider`) und ein
     * Schlüssel da ist. Wer ihn wählt, ohne dass das gilt, bekommt einen Fehler;
     * schaltet jemand die Cloud aus oder wechselt den Dienst, liest wieder der
     * lokale. Ein Bestand ohne Schlüssel (Sicherung von einem anderen Server)
     * bleibt stehen — der Anschluss sendet dann nicht, der Posteingang sagt es.
     *
     * @param array<string,mixed> $next  Einstellungen nach dem Patch (vor dem Schreiben)
     * @param array<string,mixed> $patch
     */
    private function guardInboxProvider(array &$next, array $patch): void
    {
        $reader = (string)($next['inbox_provider'] ?? self::DEFAULTS['inbox_provider']);
        if ($reader === 'local') return;
        $on = ($next['inbox_cloud_enabled'] ?? false) === true
            && ($next['inbox_cloud_provider'] ?? self::DEFAULTS['inbox_cloud_provider']) === $reader;
        $before = $this->store->read('settings.json', []);
        $chosen = array_key_exists('inbox_provider', $patch) && $reader !== (string)(is_array($before) ? ($before['inbox_provider'] ?? 'local') : 'local');
        if ($chosen && !($on && (new \Energietracker\Services\Inbox\CloudConfig($this, $this->store))->hasKey($reader))) {
            throw new \InvalidArgumentException(($this->translator())('errors.inboxCloud.off', [
                'name' => $reader === 'anthropic' ? \Energietracker\Services\Inbox\AnthropicProvider::LABEL : ($this->translator())('inboxCloud.provider.openai'),
            ]));
        }
        if (!$on) $next['inbox_provider'] = 'local';
    }

    /**
     * v3.5.0 (N1022) — Land wechseln, eine Regel für Erststart, Einrichtung und
     * Einstellungen: Mit `$withProfile` gelten alle Werte des Länderprofils
     * (Countries::settingsFor), sonst nur das Land. Festgeschrieben wird nur,
     * was vom Default abweicht; ein Wert, der dem Default entspricht, verliert
     * seine Festschreibung. Wer nach einem englischen Erststart (Profil GB)
     * Deutschland wählt, behält so keine eingefrorenen deutschen Defaults —
     * eine spätere Korrektur (etwa neue UBA-Jahreswerte) erreicht auch ihn
     * (Lektion 45).
     *
     * @return array<string,mixed> alle Einstellungen nach dem Wechsel
     */
    public function applyCountry(string $code, bool $withProfile = true): array
    {
        if (!Countries::exists($code)) {
            throw new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', ['key' => 'country', 'value' => $code]));
        }
        $wanted = $withProfile ? Countries::settingsFor($code) : ['country' => $code];
        $current = $this->store->read('settings.json', []);
        if (!is_array($current)) $current = [];
        foreach ($wanted as $k => $v) {
            if (self::isDefault($k, $v)) unset($current[$k]);
            else $current[$k] = $v;
        }
        $this->store->write('settings.json', $current);
        return $this->all();
    }

    /** v3.5.0 — entspricht der Wert dem ausgelieferten Default (streng, wie beim Erststart)? */
    public static function isDefault(string $key, mixed $value): bool
    {
        return array_key_exists($key, self::DEFAULTS) && self::DEFAULTS[$key] === $value;
    }

    /**
     * v3.4.0 (N1020) — Hostliste prüfen: höchstens 20 Einträge, je ein Name
     * oder `*.domain` ohne Schema, Port und Pfad. IP-Adressen gehören nicht
     * hinein (sie gelten ohnehin immer).
     */
    public static function normalizeHostList(mixed $v, callable $t): string
    {
        if ($v === null) return '';
        if (!is_string($v) || mb_strlen($v) > 1000) {
            throw new \InvalidArgumentException($t('errors.settings.valueInvalid', ['key' => 'allowed_hosts', 'value' => is_scalar($v) ? (string)$v : gettype($v)]));
        }
        $list = \Energietracker\Http\HostList::parse($v);
        foreach ($list as $h) {
            if (strlen($h) > 253 || !preg_match(\Energietracker\Http\HostList::ENTRY, $h) || filter_var($h, FILTER_VALIDATE_IP) !== false) {
                throw new \InvalidArgumentException($t('errors.settings.valueInvalid', ['key' => 'allowed_hosts', 'value' => $h]));
            }
        }
        if (count($list) > 20) {
            throw new \InvalidArgumentException($t('errors.settings.valueInvalid', ['key' => 'allowed_hosts', 'value' => (string)count($list)]));
        }
        return implode(', ', $list);
    }

    /** v3.1.0 — leer oder eine http(s)-Adresse mit Host. */
    public static function isHttpUrlOrEmpty(mixed $v): bool
    {
        if (!is_string($v)) return false;
        $v = trim($v);
        if ($v === '') return true;
        $p = parse_url($v);
        return is_array($p) && in_array(strtolower((string)($p['scheme'] ?? '')), ['http', 'https'], true)
            && ($p['host'] ?? '') !== '' && !isset($p['user']) && !isset($p['pass']);
    }

    /** v2.9.0 — „MM-TT" als gültiger Kalendertag (der 29.02. zählt, Schaltjahr). */
    public static function isMonthDay(mixed $v): bool
    {
        return is_string($v) && preg_match('/^(\d{2})-(\d{2})$/', $v, $m) === 1
            && checkdate((int)$m[1], (int)$m[2], 2024);
    }

    /** Der ausgelieferte Default der Faktorliste — auch für die Migration. */
    public static function defaultGasConversionFactors(): array
    {
        return self::DEFAULTS['gas_conversion_factors'];
    }

    /**
     * Übersetzer für Validierungsmeldungen. SettingsService kann den
     * I18nService nicht injizieren (Zirkel: I18n → Settings → JsonStore),
     * deshalb wird er nachträglich gesetzt; ohne ihn bleibt der Schlüssel.
     */
    private ?I18nService $i18n = null;

    public function attachI18n(I18nService $i18n): void
    {
        $this->i18n = $i18n;
    }

    /** @var (callable(): bool)|null v3.14.0 — „das Haus hat keine Werte“ (DemoService::isEmptyApartFromMeters), für all() */
    private $withoutValues = null;

    /**
     * v3.14.0 — woher all() weiß, ob das Haus Werte hat (Stufe ohne gespeicherte Wahl). Nachträglich gesetzt wie
     * attachI18n: DemoService braucht selbst die Einstellungen. Die Quelle darf keine Einstellungen lesen.
     */
    public function attachValuesCheck(callable $withoutValues): void
    {
        $this->withoutValues = $withoutValues;
        $this->memo = null;
    }

    /** v3.12.0 — Sprachen der Registry (public/locales/languages.json), wenn kein I18nService angehängt ist. */
    private static function languageCodes(): array
    {
        $data = json_decode((string)@file_get_contents(dirname(__DIR__, 2) . '/public/locales/languages.json'), true);
        return is_array($data) && $data !== [] ? array_map('strval', array_keys($data)) : ['de', 'en'];
    }

    /** v3.12.0 — 400 `errors.settings.valueInvalid` für einen Wert, den die Einstellung nicht annimmt. */
    private function invalid(string $key, mixed $v): \InvalidArgumentException
    {
        return new \InvalidArgumentException(($this->translator())('errors.settings.valueInvalid', [
            'key' => $key, 'value' => is_scalar($v) ? (string)$v : gettype($v),
        ]));
    }

    private function translator(): callable
    {
        $i18n = $this->i18n;
        return static fn(string $key, array $p = []): string
            => $i18n !== null ? $i18n->t($key, $p) : $key;
    }

    /** @return string[] */
    public function knownKeys(): array
    {
        return array_keys(self::DEFAULTS);
    }
}
