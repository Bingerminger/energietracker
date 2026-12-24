<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\I18nService;
use Energietracker\Services\MeterService;
use Energietracker\Services\ScenarioHousehold;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\ScenarioUncertainty;
use Energietracker\Http\NotFoundException;

/**
 * v3.6.0 (F1031) — Prognose-Werkstatt: `POST /api/forecast/scenario`.
 *
 * Rechnet ein Szenario zu einem Zähler oder einer Zählergruppe und schreibt
 * nichts (POST nur wegen der verschachtelten Eingaben: Maßnahmen, Tarif). Die
 * Anfrage braucht deshalb keine Schreibsperre und ist auch mit einem
 * API-Schlüssel erlaubt, der nur lesen darf (App::READ_ONLY_POST).
 */
final class ScenarioController
{
    public function __construct(
        private ScenarioService $scenarios,
        private MeterService $meters,
        private I18nService $i18n,
        // v3.15.0 (W1) — Haushaltsrechnung
        private ?ScenarioHousehold $household = null,
        // v3.15.0 (K1) — Werkstatt in drei Stufen
        private ?ScenarioStages $stages = null,
        // v3.15.0 (K4) — Wie sicher ist das?
        private ?ScenarioUncertainty $uncertainty = null,
    ) {}

    /**
     * v3.15.0 — Der Körper ist kein Objekt: kein Feld, eine Liste, auch eine leere (`[]`; `{}` ist das Haus heute). PHP liest
     * `[]` und `{}` gleich (leeres Feld), entschieden wird darum am Text der Anfrage. Bis dahin nahm die Werkstatt `[]` still an.
     */
    public static function notAnObject(Request $req, mixed $body): bool
    {
        if (!is_array($body)) return true;
        return $body === [] ? str_starts_with(ltrim((string)$req->rawBody), '[') : array_is_list($body);
    }

    public function compute(Request $req): never
    {
        $body = $req->body;
        if (!is_array($body)) Response::error($this->i18n->t('errors.forecast.paramInvalid', ['param' => 'body', 'value' => '', 'range' => 'object']));
        $s = ScenarioService::normalize($body);   // ungültig → 400
        if (ScenarioService::supports($s['utility']) && !$this->meters->target($s['utility'], $s['meter_id'])) {
            Response::error($this->i18n->t('errors.meter.notFound'), 404);
        }
        Response::json($this->scenarios->compute($s));
    }

    /**
     * v3.15.0 (W1, E58/E59) — `POST /api/forecast/scenario/household`: Heizung, Strom und PV des Hauses zusammen
     * (ScenarioHousehold), schreibt nichts. Ungültige Eingaben 400, ein unbekannter Zähler 404.
     */
    public function household(Request $req): never
    {
        $body = $req->body;
        if (self::notAnObject($req, $body)) {
            Response::error($this->i18n->t('errors.forecast.paramInvalid', ['param' => 'body', 'value' => '', 'range' => 'object']));
        }
        $s = ScenarioHousehold::normalize($body);   // ungültig → 400
        $unknown = ($s['heat'] !== null && !$this->meters->target($s['heat']['utility'], $s['heat']['meter_id']))
            || ($s['power']['meter_id'] !== null && !$this->meters->target('strom', $s['power']['meter_id']));
        if ($unknown) Response::error($this->i18n->t('errors.meter.notFound'), status: 404);
        Response::json($this->household->compute($body));
    }

    /**
     * v3.15.0 (K1, E83) — `POST /api/forecast/scenario/stages`: das Haus heute, nach dem Sparen und nach der Investition
     * (ScenarioStages), schreibt nichts. Ungültige Eingaben 400, ein unbekannter Zähler 404.
     */
    public function stages(Request $req): never
    {
        $body = $req->body;
        if (self::notAnObject($req, $body)) {
            Response::error($this->i18n->t('errors.forecast.paramInvalid', ['param' => 'body', 'value' => '', 'range' => 'object']));
        }
        try {
            $out = $this->stages->compute($body);
        } catch (NotFoundException) {
            Response::error($this->i18n->t('errors.meter.notFound'), status: 404);
        }
        Response::json($out);
    }

    /**
     * v3.15.0 (K4, E76 R1) — `POST /api/forecast/scenario/stages/uncertainty`: wie sicher die gewählte Lösung und die
     * Vorschläge sind (ScenarioUncertainty), schreibt nichts. Derselbe Körper wie `/stages`, dazu wahlfrei
     * `uncertainty.sd`. Ungültige Eingaben 400, ein unbekannter Zähler 404.
     */
    public function uncertainty(Request $req): never
    {
        $body = $req->body;
        if (self::notAnObject($req, $body)) {
            Response::error($this->i18n->t('errors.forecast.paramInvalid', ['param' => 'body', 'value' => '', 'range' => 'object']));
        }
        try {
            $out = $this->uncertainty->compute($body);
        } catch (NotFoundException) {
            Response::error($this->i18n->t('errors.meter.notFound'), status: 404);
        }
        Response::json($out);
    }
}
