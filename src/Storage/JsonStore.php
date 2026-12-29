<?php
declare(strict_types=1);

namespace Energietracker\Storage;

/**
 * Atomic JSON file storage with shared/exclusive locking.
 *
 * All file I/O in the application goes through this class.
 * Reads use shared locks; writes use exclusive locks + tmp-file-rename.
 */
final class JsonStore
{
    /** v3.3.0 — Dateien unter diesem Verzeichnis werden kompakt geschrieben (IntervalService::DIR). */
    private const COMPACT_DIR = 'intervals/';

    /**
     * v3.12.0 — Härtung: Dateien mit Geheimnissen, nur für den Benutzer des
     * Webservers lesbar (0600); alles andere 0644 wie bisher. Die eine Liste:
     *   - auth.json (AuthService::FILE): Sitzungsgeheimnis, Passwort-, Token- und Schlüssel-Hashes
     *   - inbox_cloud_key.json (CloudConfig::KEY_FILE): API-Schlüssel des Cloud-Diensts
     *   - ha_notify_secret.json (NotifyConfig::SECRET_FILE): Webhook-ID und Token für Home Assistant
     * SecretFilesTest hält die Liste mit den Diensten deckungsgleich. Wer einen
     * neuen Topf mit Geheimnis anlegt, trägt ihn hier ein.
     */
    public const SECRET_FILES = ['auth.json', 'inbox_cloud_key.json', 'ha_notify_secret.json'];

    private const MODE_SECRET = 0600;
    private const MODE_DEFAULT = 0644;

    /** v3.12.0 — Liegt unter diesem relativen Pfad ein Geheimnis? */
    public static function isSecret(string $relative): bool
    {
        return in_array($relative, self::SECRET_FILES, true);
    }

    private static function modeFor(string $relative): int
    {
        return self::isSecret($relative) ? self::MODE_SECRET : self::MODE_DEFAULT;
    }

    /**
     * v3.12.0 — Härtung für bestehende Installationen: Geheimnis-Dateien aus
     * früheren Versionen (0644) beim Start auf 0600 setzen. Gehört die Datei einem
     * anderen Benutzer, scheitert chmod still; lesen kann die App sie dann ohnehin
     * nur, wenn die Rechte es erlauben (das meldet /api/health).
     *
     * @return int Zahl der Dateien, deren Rechte jetzt enger sind
     */
    public function protectSecrets(): int
    {
        $n = 0;
        foreach (self::SECRET_FILES as $relative) {
            $path = $this->rootDir . '/' . $relative;
            $perms = @fileperms($path);
            if ($perms === false || !is_file($path) || ($perms & 0077) === 0) continue;
            if (@chmod($path, self::MODE_SECRET)) $n++;
        }
        return $n;
    }

    /**
     * v3.12.0 — Temp-Datei für ein atomares Schreiben: im selben Verzeichnis,
     * Rechte des Ziels gesetzt, bevor ein Byte darin steht (eine Datei mit
     * Geheimnis ist so auch nach einem Abbruch nie für andere lesbar).
     *
     * @return array{0: string, 1: resource}|null Pfad und offener Zeiger
     */
    private function openTemp(string $relative, string $path): ?array
    {
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $fp = @fopen($tmp, 'xb');
        if ($fp === false) return null;
        @chmod($tmp, self::modeFor($relative));
        return [$tmp, $fp];
    }

    public function __construct(private string $rootDir)
    {
        if (!is_dir($this->rootDir)) {
            @mkdir($this->rootDir, 0755, true);
        }
        // macOS: /tmp ist ein Symlink auf /private/tmp; path() prüft den
        // realpath()-Prefix und würde sonst jeden Lese-/Schreibzugriff
        // mit „Ungültiger Speicherpfad" ablehnen. rootDir einmal beim
        // Konstruktor auflösen, dann sind alle Path-Prüfungen konsistent.
        $resolved = realpath($this->rootDir);
        if ($resolved !== false) {
            $this->rootDir = $resolved;
        }
    }

    public function rootDir(): string
    {
        return $this->rootDir;
    }

    /**
     * v3.4.0 (N1020) — Schreibsperre vor jedem Schreiben (vom App-Container
     * gesetzt, s. WriteLock). Schreibende Anfragen holen sie wie bisher
     * vorab; Abgleiche mit fremden Diensten (Wetter, SMARD, evcc) holen erst
     * die Daten und sperren dann über lock() — so blockiert ein langsamer
     * Dienst keinen anderen Schreibzugriff mehr.
     *
     * @var (callable(): void)|null
     */
    private $writeGuard = null;

    public function setWriteGuard(?callable $guard): void
    {
        $this->writeGuard = $guard;
    }

    /**
     * Sperre holen (idempotent), bevor ein Lesen-Ändern-Schreiben beginnt.
     * Ohne Wächter (Tests, Werkzeuge) ohne Wirkung.
     */
    public function lock(): void
    {
        if ($this->writeGuard !== null) ($this->writeGuard)();
    }

    public function path(string $relative): string
    {
        // v3.4.0 (N1020) — lexikalisch vor dem realpath-Abgleich: Der greift nur
        // bei vorhandenen Dateien, beim Neuanlegen also nicht. Heute verhindern
        // die Positivlisten der Dienste Pfadtricks; dies ist die zweite Linie.
        if ($relative === '' || str_contains($relative, "\0") || str_contains($relative, '\\')
            || $relative[0] === '/' || preg_match('#(^|/)\.\.?(/|$)#', $relative)) {
            throw new \InvalidArgumentException('Ungültiger Speicherpfad: ' . str_replace("\0", '\0', $relative));
        }
        $path = $this->rootDir . '/' . $relative;
        // Defense-in-depth: resolve and assert that the resulting path stays
        // inside rootDir. This catches any '../' traversal attempts that slip
        // through the Service-layer whitelist validation.
        $resolved = realpath($path);
        if ($resolved !== false && !str_starts_with($resolved . '/', $this->rootDir . '/')) {
            throw new \InvalidArgumentException('Ungültiger Speicherpfad: ' . $relative);
        }
        return $path;
    }

    /**
     * @return mixed default if file missing (or empty)
     * @throws StorageCorruptedException if the file exists but cannot be read or parsed
     *
     * v2.5.3 — „fehlt" und „kaputt" sind zwei verschiedene Fälle. Bis v2.5.2
     * gab eine unlesbare oder abgeschnittene Datei still den Default zurück,
     * und der nächste Schreibzugriff machte den Verlust endgültig. Jetzt:
     *   - Datei fehlt oder ist leer → Default (es gibt nichts zu verlieren)
     *   - Datei unlesbar oder kein gültiges JSON → Kopie `<datei>.corrupt-<hash>`
     *     daneben, dann StorageCorruptedException (HTTP 503)
     */
    public function read(string $relative, mixed $default = []): mixed
    {
        // v3.1.0 — im Stapel (batch) zuerst die gepufferte Fassung
        if ($this->buffer !== null && array_key_exists($relative, $this->buffer)) return $this->buffer[$relative];
        $path = $this->path($relative);
        if (!is_file($path)) return $default;

        $fp = @fopen($path, 'rb');
        if (!$fp) {
            throw new StorageCorruptedException('Datei ist nicht lesbar: ' . $relative
                . ' — bitte Dateirechte des Datenverzeichnisses prüfen.', 'unreadable', $relative);
        }
        try {
            if (!flock($fp, LOCK_SH)) {
                throw new StorageCorruptedException('Datei lässt sich nicht sperren: ' . $relative, 'locked', $relative);
            }
            $contents = stream_get_contents($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }

        if (!is_string($contents)) {
            throw new StorageCorruptedException('Datei ist nicht lesbar: ' . $relative, 'unreadable', $relative);
        }
        if (trim($contents) === '') return $default;

        $decoded = json_decode($contents, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $copy = $this->quarantine($relative, $contents);
            throw new StorageCorruptedException(
                'Datei ist beschädigt (kein gültiges JSON): ' . $relative
                . ($copy !== null ? ' — eine Kopie liegt unter ' . $copy : '')
                . '. Bitte aus einer Sicherung wiederherstellen oder die Datei reparieren;'
                . ' bis dahin wird sie nicht überschrieben.',
                $copy !== null ? 'corruptedCopy' : 'corrupted', $relative, $copy
            );
        }
        return is_array($decoded) ? $decoded : $default;
    }

    /**
     * Kopie einer beschädigten Datei neben dem Original. Der Name hängt am
     * Inhalt, damit wiederholte Lesezugriffe nicht jedes Mal eine neue Kopie
     * anlegen. Liefert den relativen Pfad der Kopie oder null.
     */
    private function quarantine(string $relative, string $contents): ?string
    {
        $copyRel = $relative . '.corrupt-' . substr(hash('sha256', $contents), 0, 8);
        $copyAbs = $this->rootDir . '/' . ltrim($copyRel, '/');
        if (is_file($copyAbs)) return $copyRel;
        // v3.12.0 — Härtung: die Kopie einer Geheimnis-Datei trägt dieselben Geheimnisse
        $fp = @fopen($copyAbs, 'xb');
        if ($fp === false) return null;
        @chmod($copyAbs, self::modeFor($relative));
        $ok = fwrite($fp, $contents) === strlen($contents);
        fclose($fp);
        return $ok ? $copyRel : null;
    }

    /**
     * v3.1.0 (Paket H1, API-34) — Stapel: Schreibvorgänge innerhalb von `$fn`
     * landen zuerst im Speicher (Lesen sieht sie), am Ende wird jede Datei
     * genau einmal geschrieben. Ein Sammel-Ingest mit 365 Tageswerten schreibt
     * so `readings.json` einmal statt 365-mal. Wirft `$fn`, wird nichts
     * geschrieben. Verschachtelt gilt der äußere Stapel.
     *
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public function batch(callable $fn): mixed
    {
        if ($this->buffer !== null) return $fn();
        $this->buffer = [];
        $pending = null;
        $done = false;
        try {
            $result = $fn();
            $pending = $this->buffer;
            $this->buffer = null;
            foreach ($pending as $relative => $data) $this->writeNow($relative, $data);
            $done = true;
            return $result;
        } finally {
            // v3.15.1 (#160) — abgebrochen: Es gilt wieder, was in den Dateien steht. Wer sich die gepufferte Fassung gemerkt
            // hat (generationOf), liest neu
            if (!$done) foreach (array_keys($pending ?? $this->buffer ?? []) as $relative) $this->changed((string)$relative);
            $this->buffer = null;
        }
    }

    /** @var array<string,mixed>|null gepufferte Schreibvorgänge eines Stapels */
    private ?array $buffer = null;

    /**
     * v3.1.0 (Paket H2, B1) — Binärdatei atomar schreiben (Belege: Fotos, PDFs),
     * wie write(): Temp-Datei im selben Verzeichnis, fsync, rename. Nur unter
     * `attachments/` (BackupSafetyTest prüft das für alle Aufrufer).
     */
    public function writeBinary(string $relative, string $bytes): void
    {
        if (!str_starts_with($relative, 'attachments/')) {
            throw new \InvalidArgumentException('Binary files belong under attachments/: ' . $relative);
        }
        $path = $this->path($relative);
        $this->lock();
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        [$tmp, $fp] = $this->openTemp($relative, $path) ?? throw new StorageNotWritableException($relative);   // v3.13.0 (K2d)
        $ok = false;
        try {
            $ok = fwrite($fp, $bytes) === strlen($bytes) && fflush($fp);
            if ($ok && function_exists('fsync')) @fsync($fp);
        } finally {
            fclose($fp);
        }
        if (!$ok || !@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Could not write file: ' . $relative);
        }
        @chmod($path, self::modeFor($relative));
        $this->diskWrites++;
    }

    /**
     * v3.15.0 (Paket res) — Binärdatei atomar aus einem Strom schreiben (ein Beleg aus einer Sicherung, Datei für Datei), wie
     * writeBinary: Temp-Datei im selben Verzeichnis, fsync, rename, nur unter `attachments/`. `$fill` schreibt in die
     * Temp-Datei und darf mit einer Ausnahme abbrechen; dann bleibt nichts liegen. Reste eines harten Abbruchs
     * (`*.tmp.*`) räumt die Gesundheitsprüfung nach einer Stunde ab (HealthCheckService).
     *
     * @param callable(resource): void $fill
     */
    public function writeBinaryStream(string $relative, callable $fill): void
    {
        if (!str_starts_with($relative, 'attachments/')) {
            throw new \InvalidArgumentException('Binary files belong under attachments/: ' . $relative);
        }
        $path = $this->path($relative);
        $this->lock();
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        [$tmp, $fp] = $this->openTemp($relative, $path) ?? throw new StorageNotWritableException($relative);
        $ok = false;
        try {
            $fill($fp);
            $ok = fflush($fp);
            if ($ok && function_exists('fsync')) @fsync($fp);
        } finally {
            fclose($fp);
            if (!$ok) @unlink($tmp);
        }
        if (!$ok) throw new \RuntimeException('Could not write file: ' . $relative);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Could not write file: ' . $relative);
        }
        @chmod($path, self::modeFor($relative));
        $this->diskWrites++;
    }

    /** Anzahl der Schreibvorgänge auf die Platte (für Tests des Stapels). */
    public function diskWrites(): int
    {
        return $this->diskWrites;
    }

    private int $diskWrites = 0;

    public function write(string $relative, mixed $data): void
    {
        if ($this->buffer !== null) {
            $this->path($relative);   // Pfadprüfung wie beim echten Schreiben
            $this->buffer[$relative] = $data;
            $this->changed($relative);      // Zwischenergebnisse (forMeter-Memo) verfallen trotzdem
            return;
        }
        $this->writeNow($relative, $data);
    }

    private function writeNow(string $relative, mixed $data): void
    {
        $path = $this->path($relative);
        $this->lock();
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);

        // v2.6.0 — JSON_INVALID_UTF8_SUBSTITUTE als letzte Verteidigung: Ein
        // CSV in Windows-1252 brach bisher mitten im Import mit HTTP 500 ab,
        // nachdem die ersten Zeilen schon geschrieben waren.
        // v3.3.0 (F1021) — Viertelstundenreihen (35 040 Zahlen je Datei, mit
        // Home Assistant bis zu 96-mal am Tag neu geschrieben) liest nur die
        // App: kompakt statt eine Zahl je Zeile, weniger als die Hälfte der Größe.
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
        if (!str_starts_with($relative, self::COMPACT_DIR)) $flags |= JSON_PRETTY_PRINT;
        $json = json_encode($data, $flags);
        if ($json === false) {
            throw new \RuntimeException('JSON-Kodierung fehlgeschlagen für ' . $relative);
        }

        // Write to tmp file in same dir, then atomic rename.
        // v2.6.0 — fflush + fsync vor dem rename: Ohne sie kann die umbenannte
        // Datei nach einem Stromausfall leer sein (je nach Dateisystem).
        // v3.12.0 — Härtung: Rechte des Ziels (0600 bei Geheimnissen) schon an der Temp-Datei
        // v3.13.0 (K2d) — keine Temp-Datei im Verzeichnis: nicht beschreibbar (503 statt 500, s. ErrorHandler)
        [$tmp, $fp] = $this->openTemp($relative, $path)
            ?? throw new StorageNotWritableException($relative);
        $ok = false;
        try {
            $ok = fwrite($fp, $json) === strlen($json) && fflush($fp);
            if ($ok && function_exists('fsync')) @fsync($fp);
        } finally {
            fclose($fp);
        }
        if (!$ok) {
            @unlink($tmp);
            throw new \RuntimeException('Konnte temporäre Datei nicht schreiben: ' . $relative);
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Konnte Datei nicht ersetzen: ' . $relative);
        }
        // v3.12.0 — Härtung: 0600 für Geheimnisse (SECRET_FILES), sonst 0644
        @chmod($path, self::modeFor($relative));
        $this->changed($relative);
        $this->diskWrites++;
    }

    /**
     * v2.6.0 — Zähler der Schreibvorgänge dieser Instanz. Rechenergebnisse,
     * die innerhalb einer Anfrage zwischengespeichert werden
     * (ConsumptionService::forMeter), hängen ihn an ihren Schlüssel; jede
     * Änderung macht sie damit ungültig.
     */
    public function generation(): int
    {
        return $this->generation;
    }

    private int $generation = 0;

    /**
     * v3.15.1 (#160) — wie generation(), für eine Datei: Wer nur aus dieser Datei liest (Support\FieldRules::view,
     * SettingsService), muss nach dem Schreiben einer anderen nichts neu lesen. Ein Stapel mit tausend Ständen las und
     * prüfte sonst nach jedem Stand Zähler und Einstellungen neu.
     */
    public function generationOf(string $relative): int
    {
        return $this->generations[$relative] ?? 0;
    }

    /** @var array<string,int> */
    private array $generations = [];

    private function changed(string $relative): void
    {
        $this->generation++;
        $this->generations[$relative] = ($this->generations[$relative] ?? 0) + 1;
    }

    public function exists(string $relative): bool
    {
        if ($this->buffer !== null && array_key_exists($relative, $this->buffer)) return true;
        return is_file($this->path($relative));
    }

    public function delete(string $relative): bool
    {
        $path = $this->path($relative);
        if ($this->buffer !== null) unset($this->buffer[$relative]);
        if (is_file($path)) $this->lock();
        $this->changed($relative);
        return is_file($path) ? @unlink($path) : true;
    }

    /** @return string[] basenames matching glob */
    public function glob(string $pattern): array
    {
        $matches = glob($this->rootDir . '/' . $pattern) ?: [];
        return array_map('basename', $matches);
    }
}
