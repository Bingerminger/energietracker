<?php
declare(strict_types=1);

namespace Energietracker\Services;

/**
 * v3.15.0 (W5, Lead F5) — Grenzen der Regler der Werkstatt in drei Stufen, aus derselben Quelle wie die Seite:
 * `public/js/lib/werkstatt-limits.js`, der JSON-Block zwischen `json:start` und `json:end`. Keine zweite Liste im Server;
 * reicht ein Regler der Seite weiter, gilt er auch für einen Vorschlag der KI (Mcp\Tools\WorkshopProposalTool).
 *
 * Fehlt die Datei oder ist der Block kein JSON, ist das ein Fehler der Auslieferung (LogicException, kein Rückfall auf
 * eigene Zahlen).
 */
final class WorkshopLimits
{
    public const FILE = 'public/js/lib/werkstatt-limits.js';
    private const BLOCK = '#/\*\s*json:start\s*\*/(.*?)/\*\s*json:end\s*\*/#s';

    /**
     * Die Grenzen, bei jedem Aufruf frisch gelesen (kleine Datei, kein Merker im Prozess).
     *
     * @return array<string,mixed>
     */
    public static function all(): array
    {
        $path = dirname(__DIR__, 2) . '/' . self::FILE;
        $src = is_file($path) ? file_get_contents($path) : false;
        if (!is_string($src) || !preg_match(self::BLOCK, $src, $m)) throw new \LogicException('workshop limits: ' . self::FILE . ' without json block');
        try {
            $data = json_decode(trim($m[1]), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \LogicException('workshop limits: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($data) || !is_array($data['levers'] ?? null)) throw new \LogicException('workshop limits: no levers');
        return $data;
    }

    /**
     * Ein Regler: `min`, `max` (wo es eine feste gibt), `step`, bei den Hebeln dazu `start`.
     *
     * @return array{min:float|int, max?:float|int, step:float|int, start?:float|int}
     */
    public static function of(string $key, ?array $all = null): array
    {
        $a = $all ?? self::all();
        $x = $a['levers'][$key] ?? $a[$key] ?? null;
        if (!is_array($x)) throw new \LogicException("workshop limits: no slider '$key'");
        return $x;
    }

    /** Liegt `$v` auf dem Raster des Reglers (Vielfaches von `step` ab `min`, auf 1e-9 genau)? */
    public static function onStep(float $v, array $limit): bool
    {
        $step = (float)($limit['step'] ?? 0);
        if ($step <= 0) return true;
        $n = ($v - (float)$limit['min']) / $step;
        return abs($n - round($n)) < 1e-9;
    }
}
