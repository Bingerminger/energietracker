<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

/**
 * v3.14.0 (Paket C4) — Open-Meteo ohne Netz, als Transport für `new WeatherService($transport)`.
 *
 * Antwortet in der Form der echten Dienste (Archiv, Vorhersage, Tagesmittel fürs Klimanormal) mit erfundenen Werten,
 * die nur am Tag hängen, nicht an der Anfrage: Ein Tag hat in einem Jahresstück denselben Wert wie im Abruf am Stück.
 * Die Werte tragen Nachkommastellen wie Open-Meteo (Temperatur eine, Einstrahlung in MJ/m² zwei), damit die Reihenfolge
 * der Summen auffällt. Jede Anfrage steht in `calls`; `rules` kann eine Antwort ersetzen (429, Netzfehler, Lücken).
 */
final class FakeOpenMeteo
{
    /** @var list<string> */
    public array $calls = [];
    /** @var list<\Closure(string,array<string,string>):?array> erste Regel mit Ergebnis gewinnt */
    public array $rules = [];
    /** @var array<string,true> Tage ohne Einstrahlung in der Antwort */
    public array $noRad = [];
    /** @var array<string,true> Tage, die im Archiv ganz fehlen */
    public array $noDay = [];

    /** @param int $now Uhr der Vorhersage (heute) */
    public function __construct(public int $now) {}

    public function transport(): \Closure
    {
        return fn(string $url, int $timeout): array => $this->answer($url);
    }

    /** Antwort auf eine Adresse von WeatherService. */
    public function answer(string $url): array
    {
        $this->calls[] = $url;
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        foreach ($this->rules as $rule) {
            $r = $rule($url, $q);
            if ($r !== null) return $r;
        }
        return ['ok' => true, 'body' => (string)json_encode(['daily' => $this->daily($url, $q)]), 'http_code' => 200, 'error' => null];
    }

    /** archive | forecast | means | geocode */
    public static function kind(string $url): string
    {
        if (str_contains($url, 'geocoding-api.')) return 'geocode';
        if (str_contains($url, 'api.open-meteo.com/v1/forecast')) return 'forecast';
        return str_contains($url, 'temperature_2m_min') ? 'archive' : 'means';
    }

    /** @return list<array{0:string,1:string}> Zeiträume der Anfragen einer Art */
    public function ranges(string $kind): array
    {
        $out = [];
        foreach ($this->calls as $url) {
            if (self::kind($url) !== $kind) continue;
            parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
            $out[] = [(string)($q['start_date'] ?? ''), (string)($q['end_date'] ?? '')];
        }
        return $out;
    }

    /** Antwort 429 mit Kopfzeilen (Liste wie `$http_response_header`). */
    public static function tooMany(array $headers = []): array
    {
        return ['ok' => false, 'body' => '{"error":true,"reason":"Too many requests"}', 'http_code' => 429,
                'error' => 'HTTP 429', 'headers' => array_merge(['HTTP/1.1 429 Too Many Requests'], $headers)];
    }

    /** Netzfehler, wie ihn WeatherService::httpGet meldet. */
    public static function offline(): array
    {
        return ['ok' => false, 'body' => null, 'http_code' => null, 'error' => 'cURL #6: Could not resolve host',
                'error_code' => 'network', 'detail' => 'Could not resolve host'];
    }

    /** Tagesmittel in °C, eine Nachkommastelle. */
    public static function mean(string $d): float
    {
        $z = (int)date('z', (int)strtotime($d . ' 12:00'));
        return round(9.5 - 9.0 * cos(2 * M_PI * ($z - 15) / 365.25) + (crc32($d) % 1000) / 100 - 5.0, 1);
    }

    /** Einstrahlung in MJ/m² am Tag, zwei Nachkommastellen. */
    public static function radMj(string $d): float
    {
        $z = (int)date('z', (int)strtotime($d . ' 12:00'));
        return round(max(0.4, 11.0 - 9.5 * cos(2 * M_PI * ($z + 10) / 365.25) + (crc32('r' . $d) % 700) / 100 - 3.5), 2);
    }

    /** @return list<string> Tage von bis */
    public static function days(string $from, string $to): array
    {
        $out = [];
        for ($t = strtotime($from . ' 12:00'); date('Y-m-d', $t) <= $to; $t = strtotime('+1 day', $t)) $out[] = date('Y-m-d', $t);
        return $out;
    }

    private function daily(string $url, array $q): array
    {
        $kind = self::kind($url);
        if ($kind === 'forecast') {
            $past = (int)($q['past_days'] ?? 0); $ahead = (int)($q['forecast_days'] ?? 14);
            $days = self::days(date('Y-m-d', strtotime("-$past days", $this->now)), date('Y-m-d', strtotime('+' . ($ahead - 1) . ' days', $this->now)));
        } else {
            $days = array_values(array_filter(self::days((string)$q['start_date'], (string)$q['end_date']), fn($d) => !isset($this->noDay[$d])));
        }
        $out = ['time' => $days, 'temperature_2m_mean' => [], 'shortwave_radiation_sum' => []];
        foreach ($days as $d) {
            $m = $kind === 'forecast' ? round(self::mean($d) + 0.5, 1) : self::mean($d);
            $out['temperature_2m_mean'][] = $m;
            if ($kind !== 'means') {
                $out['temperature_2m_min'][] = round($m - 4.2, 1);
                $out['temperature_2m_max'][] = round($m + 5.1, 1);
            }
            $out['shortwave_radiation_sum'][] = isset($this->noRad[$d]) ? null : self::radMj($d);
        }
        return $out;
    }
}
