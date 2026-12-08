<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\HostList;
use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Support\LocalizedException;
use Energietracker\Config\Countries;
use Energietracker\Services\SettingsService;

/**
 * Settings als Read und partielles PATCH. Sensitive Validierungen
 * (z.B. negative Konstanten) werden im SettingsService durchgesetzt.
 */
final class SettingsController
{
    /**
     * @param (\Closure(): bool)|null $isAdmin v3.14.0 (O6) — Verwalter ohne Nur-Lese-Schlüssel (App::role); ohne Angabe Verwalter
     */
    public function __construct(private SettingsService $settings, private ?\Energietracker\Services\HouseholdService $household = null,
        private ?\Closure $isAdmin = null) {}

    public function index(Request $req): never
    {
        Response::json($this->withAssumed($this->settings->all()));
    }

    /**
     * v3.6.0 — additiv `assumed_keys`: Angaben, die nur ihren Default tragen,
     * weil niemand sie eingetragen hat (SettingsService::ENTERED_ONLY). Die
     * Einstellungen zeigen das Feld leer mit dem Default als Platzhalter; kein
     * Einstellungsschlüssel, ein PATCH damit meldet ihn unter `ignored_keys`.
     *
     * @param array<string,mixed> $all
     * @return array<string,mixed>
     */
    private function withAssumed(array $all): array
    {
        // v3.7.0 — additiv `example_keys`: Beispielwerte der Flexibilität ohne eigenen Wert
        // v3.14.0 (Onboarding O1) — additiv `demo_household`: der geladene Beispielhaushalt {persona, loaded_at, snapshot}
        // oder null (DemoService::MARKER); lesend, PATCH damit meldet ihn unter `ignored_keys`
        $all['demo_household'] = \Energietracker\Services\DemoService::markerOf($all[\Energietracker\Services\DemoService::MARKER] ?? null);
        // v3.14.0 (Onboarding O6, E3) — die eingeschalteten Arten aufgelöst (SettingsService::activeUtilities, eine Regel):
        // eine gespeicherte leere Wahl heißt „keine“ (Arten mit Zählern bleiben); die Oberfläche liest die Liste wörtlich
        $all['active_utilities'] = $this->settings->activeUtilities();
        // v3.14.0 (Onboarding O6, D22) — additiv `household_state` {state, basics_done, basics_total, set_up, connections}
        // (HouseholdService::state); lesend, PATCH damit meldet ihn unter `ignored_keys`
        if ($this->household !== null) {
            $hs = $this->household->state();
            // die Gründe und Verbindungen (etwa: ein Token für Home Assistant ist eingerichtet) sehen nur Verwalter, wie
            // GET /api/auth/token; Zustand und Grundlagen sehen alle
            if ($this->isAdmin !== null && !($this->isAdmin)()) $hs = array_diff_key($hs, ['set_up' => true, 'connections' => true]);
            $all['household_state'] = $hs;
        }
        // v3.14.0 (O6b) — additiv `restore_followup`: Merker „Wieder in Betrieb“ nach dem Einspielen {at, source, done} oder
        // null (RestoreFollowup); lesend wie die Markierung, geändert über /api/backup/followup
        $all['restore_followup'] = \Energietracker\Services\RestoreFollowup::of($all[\Energietracker\Services\RestoreFollowup::KEY] ?? null);
        // v3.14.0 (Onboarding, Nacharbeit) — additiv `default_keys`: Auswahlen, die nur ihre Vorgabe tragen
        // (SettingsService::CHOSEN_ONLY, heute `active_utilities`); lesend, PATCH damit meldet ihn unter `ignored_keys`
        // v3.14.0 — additiv `suggested_keys`: Einstellungen, die der Assistent vorschlägt, solange niemand sie gespeichert hat
        // (SettingsService::SUGGESTED_UNTIL_STORED, heute `update_check` und `gebaeudetyp`); lesend, PATCH damit meldet ihn
        // unter `ignored_keys`
        return $all + ['assumed_keys' => $this->settings->assumedKeys(), 'example_keys' => $this->settings->exampleKeys(),
            'default_keys' => $this->settings->defaultKeys(), 'suggested_keys' => $this->settings->suggestedKeys()];
    }

    public function update(Request $req): never
    {
        $patch = (array)$req->body;
        // v3.4.0 (N1020) — Hostliste: Der Name, unter dem die App gerade
        // aufgerufen wird, muss danach noch gelten, sonst sperrte man sich
        // selbst aus. Über eine IP-Adresse aufgerufen gilt sie immer.
        if (array_key_exists('allowed_hosts', $patch) && is_string($patch['allowed_hosts'])) {
            $list = HostList::parse($patch['allowed_hosts']);
            $host = (string)($_SERVER['HTTP_HOST'] ?? '');
            if ($list !== [] && !HostList::allows($host, array_merge(HostList::fromEnv(), $list))) {
                throw new LocalizedException('errors.settings.hostNotListed', ['host' => HostList::hostOf($host)],
                    'allowed_hosts would lock out the current host');
            }
        }
        $result = $this->withAssumed($this->settings->set($patch));
        // v2.6.0 — unbekannte Schlüssel wurden still verworfen; ein Skript mit
        // dem Altschlüssel `gas_conversion_factor` (bis v2.4) bekam „Erfolg"
        // ohne Wirkung. Jetzt stehen sie in der Antwort (nur wenn es welche
        // gibt, sonst bleibt die Antwort wie bisher).
        $ignored = array_values(array_diff(array_keys($patch), $this->settings->knownKeys()));
        if ($ignored !== []) {
            if (!headers_sent()) header('X-Ignored-Keys: ' . implode(', ', $ignored));
            $result['ignored_keys'] = $ignored;
            if (in_array('gas_conversion_factor', $ignored, true)) {
                $result['ignored_hint'] = 'gas_conversion_factor → gas_conversion_factors (v2.5.0)';
            }
        }
        Response::json($result);
    }

    /**
     * v2.7.0 — Länderprofile (GET /api/countries): Voreinstellungen je Land,
     * damit die Einstellungen vor dem Übernehmen zeigen können, was sich
     * ändert. Quelle der Wahrheit: Config\Countries.
     */
    public function countries(Request $req): never
    {
        Response::json(Countries::all());
    }

    /**
     * v3.5.0 (N1022) — Land wechseln (POST /api/settings/country):
     * `{"country": "AT", "profile": true}` übernimmt das Länderprofil, mit
     * `"profile": false` nur das Land. Festgeschrieben wird nur, was vom
     * Default abweicht (SettingsService::applyCountry) — dieselbe Regel wie
     * beim Erststart. Antwort: alle Einstellungen wie bei PATCH.
     */
    public function country(Request $req): never
    {
        $body = (array)$req->body;
        $code = is_string($body['country'] ?? null) ? $body['country'] : '';
        // ein unbekanntes Land meldet applyCountry() als 400 (errors.settings.valueInvalid)
        Response::json($this->withAssumed($this->settings->applyCountry($code, ($body['profile'] ?? true) !== false)));
    }

    /**
     * v2.10.0 — Korrigierte Standardwerte, die diese Installation noch nicht
     * nutzt (Migration 1.6.0 hat die alten festgeschrieben, Lektion 36).
     * Übernommen wird per PATCH /api/settings.
     */
    public function defaultUpdates(Request $req): never
    {
        Response::json($this->settings->defaultUpdates());
    }
}
