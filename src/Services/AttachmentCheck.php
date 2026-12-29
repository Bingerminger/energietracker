<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Storage\JsonStore;

/**
 * v3.15.1 (#142) — Ist die Datei eines Belegs noch die, die der Index kennt? Bis v3.15.0 schrieb jede Sicherung einen
 * beschädigten Beleg (abgebrochenes Schreiben, Fehler des Datenträgers) mit in die Datei, ohne es zu sagen; beim
 * Einspielen passte die Prüfsumme nicht, und die ganze Sicherung wurde abgewiesen.
 *
 * Zwei Tiefen, eine Antwort:
 *  - **beim Sichern** (`forBackup`) jede Datei mit ihrer Prüfsumme: Ein beschädigter Beleg bleibt samt Eintrag draußen;
 *  - **im Betrieb** (`damaged`, für `/api/health` und „Zu tun“) nur die Größe: Der Gesundheitscheck läuft alle paar
 *    Sekunden und darf nicht alle Fotos und PDFs lesen. Was eine Sicherung an der Prüfsumme gefunden hat, merkt sich
 *    FILE; diese wenigen prüft `damaged` erneut am Inhalt. Eine geheilte oder gelöschte Datei fällt so von selbst heraus.
 *
 * Fehlt die Datei ganz, ist der Beleg nicht „beschädigt“: Das ist der Stand nach dem Einspielen einer Sicherung ohne
 * Dateien (`?attachments=0`); der Eintrag geht wie bisher in die Sicherung, der Import nimmt ihn an.
 */
final class AttachmentCheck
{
    /** Merker der Funde an der Prüfsumme: nicht in der Sicherung (gilt nur für die Dateien dieses Datenordners) */
    public const FILE = 'attachments_check.json';

    public function __construct(private JsonStore $store) {}

    /**
     * Belege für eine Sicherung: der Index einmal gelesen, jede vorhandene Datei mit ihrer Prüfsumme verglichen.
     *
     * @return array{files: array<string, array{path:string, sha256:string, stat:string}>, damaged: list<array<string,mixed>>}
     *         heile Dateien je Kennung; beschädigte Einträge des Index
     */
    public function forBackup(mixed $index): array
    {
        $files = [];
        $damaged = [];
        foreach (is_array($index) ? $index : [] as $a) {
            if (!is_array($a) || ($path = $this->pathOf($a)) === null) continue;
            $want = is_string($a['sha256'] ?? null) ? $a['sha256'] : '';
            $stat = self::contentIs($path, $want);
            if ($stat === null) $damaged[] = $a;
            else $files[(string)$a['id']] = ['path' => $path, 'sha256' => $want, 'stat' => $stat];
        }
        $this->remember(array_map(fn(array $a): string => (string)$a['id'], $damaged));
        return ['files' => $files, 'damaged' => $damaged];
    }

    /**
     * Beschädigte Belege, billig genug für jeden Aufruf (s. o.).
     *
     * @return list<array<string,mixed>> Einträge des Index
     */
    public function damaged(): array
    {
        try {
            $index = $this->store->exists(AttachmentService::INDEX) ? $this->store->read(AttachmentService::INDEX, []) : [];
        } catch (\Throwable) {
            return [];   // ein beschädigter Index: meldet der Gesundheitscheck unter `files`
        }
        $known = array_flip($this->remembered());
        $out = [];
        foreach (is_array($index) ? $index : [] as $a) {
            if (!is_array($a) || ($path = $this->pathOf($a)) === null) continue;
            $bad = !is_readable($path) || (is_numeric($a['size'] ?? null) && @filesize($path) !== (int)$a['size'])
                || (isset($known[(string)$a['id']]) && self::contentIs($path, is_string($a['sha256'] ?? null) ? $a['sha256'] : '') === null);
            if ($bad) $out[] = $a;
        }
        return $out;
    }

    /** Name für Menschen: von Hand vergeben, sonst der Dateiname, sonst die Kennung. @param array<string,mixed> $a */
    public static function nameOf(array $a): string
    {
        foreach (['label', 'original_name'] as $f) if (is_string($a[$f] ?? null) && trim($a[$f]) !== '') return trim($a[$f]);
        return is_string($a['id'] ?? null) ? $a['id'] : '';
    }

    /** So nennen Antworten einen ausgelassenen Beleg. @param list<array<string,mixed>> $damaged @return list<array{id:string, name:string}> */
    public static function listed(array $damaged): array
    {
        return array_map(fn(array $a): array => ['id' => (string)$a['id'], 'name' => self::nameOf($a)], $damaged);
    }

    /**
     * Hat die Datei genau diesen Inhalt (SHA-256)? Gelesen in Stücken. Liefert die Kennung des gelesenen Stands
     * (statKey), sonst null: anderer Inhalt, nicht lesbar oder ein Lesefehler mittendrin.
     */
    public static function contentIs(string $path, string $sha256): ?string
    {
        $fp = @fopen($path, 'rb');
        if ($fp === false) return null;
        try {
            return self::handleIs($fp, $sha256) ? self::statKey($fp) : null;
        } finally {
            fclose($fp);
        }
    }

    /** Wie contentIs() an einer offenen Datei, ab dem Anfang; danach steht der Zeiger wieder dort. @param resource $fp */
    public static function handleIs(mixed $fp, string $sha256): bool
    {
        $ctx = hash_init('sha256');
        rewind($fp);
        @hash_update_stream($ctx, $fp);
        rewind($fp);
        return hash_equals($sha256, hash_final($ctx));
    }

    /** Woran ein Schreiber daneben auffällt: Inode, Größe und Änderungszeiten der offenen Datei. @param resource $fp */
    public static function statKey(mixed $fp): string
    {
        $s = fstat($fp) ?: [];
        return implode('|', [$s['ino'] ?? 0, $s['size'] ?? 0, $s['mtime'] ?? 0, $s['ctime'] ?? 0]);
    }

    /** Vorhandene Datei eines Eintrags, sonst null. @param array<string,mixed> $a */
    private function pathOf(array $a): ?string
    {
        $id = is_string($a['id'] ?? null) ? $a['id'] : '';
        if (!preg_match(AttachmentService::ID, $id)) return null;
        $path = $this->store->path('attachments/' . $id . '.' . AttachmentService::extension(is_string($a['mime'] ?? null) ? $a['mime'] : ''));
        clearstatcache(true, $path);
        return is_file($path) ? $path : null;
    }

    /** @return list<string> */
    private function remembered(): array
    {
        $raw = @file_get_contents($this->store->rootDir() . '/' . self::FILE);
        $d = is_string($raw) ? json_decode($raw, true) : null;
        return array_values(array_filter(is_array($d['damaged'] ?? null) ? $d['damaged'] : [], 'is_string'));
    }

    /**
     * Nur bei einer Änderung geschrieben, über Temp-Datei und rename, nicht über JsonStore::write: Das Herunterladen ist
     * ein Lesezugriff und hält keine Schreibsperre (sonst wartete jeder Schreiber auf das Ende des Downloads). Still: Ohne
     * Merker nennt die Antwort den Beleg trotzdem, und die nächste Sicherung findet ihn wieder.
     *
     * @param list<string> $ids
     */
    private function remember(array $ids): void
    {
        sort($ids);
        if ($ids === $this->remembered()) return;
        $path = $this->store->rootDir() . '/' . self::FILE;
        if ($ids === []) { @unlink($path); return; }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode(['damaged' => $ids])) === false || !@rename($tmp, $path)) { @unlink($tmp); return; }
        @chmod($path, 0644);
    }
}
