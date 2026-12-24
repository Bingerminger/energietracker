<?php
declare(strict_types=1);

namespace Energietracker\Storage;

/**
 * v3.14.0 (Paket B1, Bau-7) — die höchste Speicherspitze einer Anfrage der letzten Tage, gemessen statt geschätzt.
 *
 * Am Ende jeder Anfrage (Shutdown-Funktion, sie läuft auch nach einem Abbruch am Speicher) hält die App die Spitze
 * fest, wie PHP sie gegen `memory_limit` prüft (`memory_get_peak_usage(true)`, belegte Blöcke), dazu die genutzte
 * Spitze und die Grenze. Geschrieben wird nur bei einem neuen Höchstwert des Tages, in `data/cache/` (ein
 * Zwischenspeicher wie die gemerkten Ergebnisse: nicht im Backup, darf gelöscht werden). Die Diagnose zeigt den
 * höchsten Wert der letzten KEEP_DAYS Tage als eine Zeile, ohne Warnung (Entscheidung W2-6).
 *
 * Eine Schätzung aus der Datenmenge trug nicht (Paket B2, `docs/entwicklung/messung-grosse-daten.md`): Der Bedarf
 * hängt an der Form der Daten. Gemessen nach einem Abbruch am Speicher unter `php -S` (Grenzen 40, 56 und 96 MB):
 * jede Anfrage hinterließ ihre Zeile, auch jede mit Fehler 500.
 */
final class MemoryPeak
{
    /**
     * Inhalt JSON, Endung nicht `.json`: Sie ändert sich mit Lesezugriffen (auch mit `ET_CACHE=off`); die Prüfungen
     * „keine Leseanfrage ändert eine JSON-Datei der Daten“ (LegacyValuesAfterUpdateTest) bleiben so ganz
     */
    public const FILE = 'memory-peak.dat';
    /** Tage, über die die Diagnose den höchsten Wert nennt */
    public const KEEP_DAYS = 7;

    /** Am Ende der Anfrage: die Spitze festhalten, wenn sie die des Tages übertrifft. Still. */
    public static function record(string $dataDir, ?string $today = null, ?int $peak = null, ?int $used = null, ?string $limit = null): void
    {
        $peak ??= memory_get_peak_usage(true);
        $used ??= memory_get_peak_usage();
        $limit ??= (string)ini_get('memory_limit');
        $today ??= date('Y-m-d');
        // nur in einem eingerichteten, beschreibbaren Datenordner: Ein leerer bleibt leer (Gesundheitscheck vor dem ersten
        // Start), in einen schreibgeschützten schreibt die App nichts (wie ihre Schreibwege, 503)
        if (!is_file(rtrim($dataDir, '/') . '/meta.json') || !is_writable($dataDir)) return;
        $dir = rtrim($dataDir, '/') . '/' . ResultCache::DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0755) && !is_dir($dir)) return;
        $fp = @fopen("$dir/" . self::FILE, 'c+');
        if ($fp === false) return;
        try {
            if (!flock($fp, LOCK_EX)) return;
            $raw = stream_get_contents($fp);
            $days = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($days)) $days = [];
            $cur = is_array($days[$today] ?? null) ? $days[$today] : null;
            if ($cur !== null && (int)($cur['peak'] ?? 0) >= $peak) return;
            $days[$today] = ['peak' => $peak, 'used' => max($used, (int)($cur['used'] ?? 0)), 'limit' => $limit];
            $from = date('Y-m-d', (int)strtotime("$today -" . (self::KEEP_DAYS - 1) . ' days'));
            $days = array_filter($days, fn($v, $d) => is_string($d) && $d >= $from && $d <= $today && is_array($v), ARRAY_FILTER_USE_BOTH);
            ksort($days);
            $json = (string)json_encode($days);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $json);
            fflush($fp);
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * Die höchste Spitze der letzten KEEP_DAYS Tage, sonst null (noch keine Anfrage gemessen).
     *
     * @return array{peak_mb:float,used_mb:float,limit_mb:?float,day:string,days:int}|null `limit_mb` null: ohne Grenze
     */
    public static function highest(string $dataDir, ?string $today = null): ?array
    {
        $today ??= date('Y-m-d');
        $raw = @file_get_contents(rtrim($dataDir, '/') . '/' . ResultCache::DIR . '/' . self::FILE);
        $days = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($days)) return null;
        $from = date('Y-m-d', (int)strtotime("$today -" . (self::KEEP_DAYS - 1) . ' days'));
        $best = null;
        foreach ($days as $d => $v) {
            if (!is_string($d) || $d < $from || $d > $today || !is_array($v) || !is_numeric($v['peak'] ?? null)) continue;
            if ($best === null || (int)$v['peak'] > (int)$best[1]['peak']) $best = [$d, $v];
        }
        if ($best === null) return null;
        [$day, $v] = $best;
        $limit = self::bytes((string)($v['limit'] ?? ''));
        return ['peak_mb' => round((int)$v['peak'] / 1048576, 1), 'used_mb' => round((int)($v['used'] ?? 0) / 1048576, 1),
            'limit_mb' => $limit === null ? null : round($limit / 1048576, 1), 'day' => $day, 'days' => self::KEEP_DAYS];
    }

    /**
     * v3.15.0 (B-64) — Ab diesem Anteil der heutigen Grenze warnt die Diagnose. Gemessen (docs/entwicklung/
     * messung-grosse-daten.md, v3.14.0): bis 72 % der Grenze kam jede Folge von Anfragen durch, ab 81 % nicht.
     */
    public const WARN_SHARE = 0.75;

    /**
     * v3.15.0 (B-64) — Ist `memory_limit` knapp? Ja, wenn die höchste gemessene Spitze der letzten Tage (highest())
     * mindestens WARN_SHARE der heutigen Grenze erreicht; die heutige, weil eine angehobene Grenze die Warnung beendet.
     * Null ohne Messung, ohne Grenze oder mit genug Luft. Gemessen, nicht aus der Datenmenge geschätzt (die Schätzung
     * trug nicht, v3.14.0).
     *
     * @param array{peak_mb:float}|null $peak highest()
     * @return array{peak_mb:float,limit_mb:float,share_pct:int,warn_pct:int}|null
     */
    public static function tight(?array $peak, string $limitNow): ?array
    {
        $limit = self::bytes($limitNow);
        if ($peak === null || $limit === null || $limit <= 0) return null;
        $limitMb = round($limit / 1048576, 1);
        $share = (float)$peak['peak_mb'] / $limitMb;
        if ($share < self::WARN_SHARE) return null;
        return ['peak_mb' => (float)$peak['peak_mb'], 'limit_mb' => $limitMb, 'share_pct' => (int)round($share * 100),
            'warn_pct' => (int)round(self::WARN_SHARE * 100)];
    }

    /** `128M` → Byte, wie PHP `memory_limit` liest (K, M, G); `-1` oder leer: ohne Grenze (null). */
    public static function bytes(string $limit): ?int
    {
        $limit = trim($limit);
        if ($limit === '' || $limit === '-1' || !preg_match('/^(\d+)\s*([kmg]?)$/i', $limit, $m)) return null;
        $n = (int)$m[1];
        return match (strtolower($m[2])) { 'k' => $n * 1024, 'm' => $n * 1048576, 'g' => $n * 1073741824, default => $n };
    }
}
