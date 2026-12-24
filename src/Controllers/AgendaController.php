<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\AgendaService;
use Energietracker\Services\CalendarService;
use Energietracker\Services\I18nService;
use Energietracker\Services\PeopleService;
use Energietracker\Services\SummaryService;
use Energietracker\Storage\ResultCache;

/**
 * v3.1.0 (Paket H1) — Fristen und Kennzahlen für außen:
 *   GET /api/agenda?days=90   Ereignisse (Klasse B), Quelle für „Zu tun"
 *   GET /api/calendar.ics     Kalender-Abo (Klasse A: Form und UIDs); v3.7.0 `?person=<id>`
 *   GET /api/summary          Kennzahlen für Home Assistant (Klasse A)
 *   POST /api/agenda/done     v3.4.0 (F1024) — Hinweis abhaken {uid, occurrence?,
 *                             done_on?, note?, attachment_id?, cancelled?} (Klasse C)
 */
final class AgendaController
{
    public function __construct(
        private AgendaService $agenda,
        private CalendarService $calendar,
        private SummaryService $summary,
        private ?I18nService $i18n = null,   // v3.7.0 — Meldung zum Filter `person`
        // v3.14.0 (Paket E) — Naht für die Kodierung, nur für Tests: liefert statt SummaryService::build (die Klasse
        // ist final) die Daten der Antwort. So erreicht ein Wert, den JSON nicht kennt, die Sperre in summary().
        private ?\Closure $summaryData = null,
        // v3.14.0 — Stand der Daten und des Codes (ETag der Zusammenfassung); null mit ET_CACHE=off
        private ?ResultCache $results = null,
    ) {}

    public function agenda(Request $req): never
    {
        $days = (int)($req->queryParam('days') ?? 90);
        Response::json(['events' => $this->agenda->events($days)]);
    }

    /** v3.4.0 (F1024) — 201 mit dem Verlaufseintrag; schon erledigt: 200 mit `duplicate`. */
    public function done(Request $req): never
    {
        $r = $this->agenda->markDone(is_array($req->body) ? $req->body : []);
        Response::json($r, empty($r['duplicate']) ? 201 : 200);
    }

    /** v3.7.0 — `?person=<id>`: nur, was bei dieser Person liegt (eigene oder geerbte Zuständigkeit). */
    public function calendar(Request $req): never
    {
        $person = $req->queryParam('person');
        if ($person !== null && $person !== '' && !preg_match(PeopleService::ID, $person)) {
            Response::error($this->i18n?->t('errors.assignee.unknown') ?? 'errors.assignee.unknown', 400, null, 'errors.assignee.unknown');
        }
        $ics = $this->calendar->ics(null, $person !== '' ? $person : null);
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="energietracker.ics"');
        header('Cache-Control: private, max-age=900');
        header('Content-Length: ' . strlen($ics));
        echo $ics;
        exit;
    }

    /**
     * v3.15.0 (B1, #83, E75) — `GET /api/calendar?days=365`: der Kalender für Home Assistant als JSON (Klasse A,
     * CalendarService::json): Einträge mit eigenem Datum aus derselben Quelle wie das Abo, dazu die Abschläge.
     * `days` wie bei der Agenda (0 bis 730, Vorgabe 365).
     */
    public function calendarJson(Request $req): never
    {
        $days = (int)($req->queryParam('days') ?? 365);
        Response::json($this->calendar->json(null, $days));
    }

    public function summary(Request $req): never
    {
        $utility = $req->queryParam('utility');
        $meter = $req->queryParam('meter');
        // v3.14.0 — `private, no-cache` mit ETag statt `max-age=300` (v3.1.0, für Home Assistant): Der Browser nahm nach
        // „Beispielhaushalt laden“, „Sicherung einspielen“, „Neu anfangen“ oder „Verlassen“ bis zu fünf Minuten die Antwort
        // von vorher, auch nach dem Neuladen. Jetzt fragt er vor jeder Anzeige nach; ohne Änderung 304 ohne Rechnung.
        $etag = $this->summaryTag($utility !== '' ? $utility : null, $meter !== '' ? $meter : null);
        if ($etag !== null && self::matches($etag)) {
            while (ob_get_level() > 0) ob_end_clean();
            http_response_code(304);
            self::summaryHeaders($etag);
            exit;
        }
        $build = $this->summaryData ?? $this->summary->build(...);
        $data = $build($utility !== '' ? $utility : null, $meter !== '' ? $meter : null);
        // v3.12.0 — wie Response::json: eine Zahl, die JSON nicht kennt (INF, NaN), ergab hier bisher 200 mit
        // leerem Körper und fünf Minuten Zwischenspeicher. Jetzt 500 mit Fehler-ID, ohne Cache-Kopfzeile.
        $body = json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) throw new \RuntimeException('summary not encodable: ' . json_last_error_msg());
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        self::summaryHeaders($etag);
        echo $body;
        exit;
    }

    /**
     * v3.14.0 — ETag der Zusammenfassung: der Stand der Daten und des Codes (ResultCache::stand, mit Tag und Zeitzone), die
     * Sprache der Anfrage und die Auswahl (`utility`, `meter`). Null ohne nutzbaren Stand (eben geändert, ET_CACHE=off):
     * dann kein ETag, jede Anfrage rechnet. Nicht mit der Naht für Tests (deren Daten kennt der Stand nicht).
     */
    private function summaryTag(?string $utility, ?string $meter): ?string
    {
        if ($this->summaryData !== null) return null;
        $stand = $this->results?->stand();
        if ($stand === null) return null;
        $parts = [$stand, (string)SummaryService::VERSION, $this->i18n?->locale() ?? '', $utility ?? '', $meter ?? ''];
        return '"s-' . substr(hash('sha256', implode("\n", $parts)), 0, 32) . '"';
    }

    /** Passt der ETag zu `If-None-Match` (Liste, auch schwach `W/…`, wie ein Proxy ihn nach dem Komprimieren schreibt)? */
    private static function matches(string $etag): bool
    {
        $sent = array_map(fn(string $t): string => preg_replace('#^W/#', '', trim($t)) ?? '', explode(',', (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')));
        return in_array($etag, $sent, true);
    }

    /** Kopfzeilen der Zusammenfassung, mit und ohne Körper (200 und 304). */
    private static function summaryHeaders(?string $etag): void
    {
        header('Cache-Control: private, no-cache');
        if ($etag !== null) header('ETag: ' . $etag);
        header('Vary: X-ET-Language, Accept-Language');
    }
}
