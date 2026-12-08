<?php
declare(strict_types=1);

namespace Energietracker\Services\HomeAssistant;

use Energietracker\Storage\JsonStore;

/**
 * v3.14.0 — Hat Home Assistant zuletzt gelesen? Die Integration (und jede REST-Vorlage) fragt `GET /api/summary` und
 * `GET /api/todo` über die HTTP-Sitzung von Home Assistant ab; deren Kennung (`User-Agent`) beginnt mit `HomeAssistant/`
 * („HomeAssistant/2026.12.0 aiohttp/… Python/…“). Liest Home Assistant ohne Token (offener Modus, App für Home Assistant),
 * war die Verbindung bis hier „nicht eingerichtet“, obwohl Werte flossen.
 *
 * **Eine Regel „verbunden“** (connected): ein Token ist angelegt **oder** Home Assistant hat in den letzten
 * WINDOW_DAYS Tagen gelesen. Sie gilt für die Zeile in „Verbindungen“, die Liste „Erste Schritte“ (über
 * `GET /api/auth/token` `connected`) und den Hauszustand (HouseholdService::connections); tests/fixtures/ha-connected.json
 * hält die Fälle gleich.
 *
 * Gemerkt wird **nur der Zeitpunkt** (`read_at`), außerhalb von `settings.json` in `ha_read.json`, nicht im Backup (wie
 * `update_check.json`: ein Zwischenstand, der beim nächsten Lesen ohnehin neu entsteht). Geschrieben wird höchstens
 * einmal je Stunde (TOUCH_S), wie der Zeitpunkt der letzten Nutzung des Tokens (AuthService::touch).
 */
final class ReadMarker
{
    public const FILE = 'ha_read.json';
    public const UA_PREFIX = 'HomeAssistant/';
    public const WINDOW_DAYS = 7;
    public const TOUCH_S = 3600;

    /** @param (\Closure(): int)|null $now Uhr (Tests), sonst time() */
    public function __construct(private JsonStore $store, private ?\Closure $now = null) {}

    private function now(): int
    {
        return $this->now !== null ? ($this->now)() : time();
    }

    /** Kommt die Anfrage von Home Assistant? Nur am Anfang der Kennung, Groß/klein wie Home Assistant sie sendet. */
    public static function fromHomeAssistant(?string $userAgent): bool
    {
        return is_string($userAgent) && str_starts_with($userAgent, self::UA_PREFIX);
    }

    /** Merkt den Lesezugriff, wenn er von Home Assistant kommt; höchstens einmal je Stunde, Fehler beim Schreiben schaden nicht. */
    public function note(?string $userAgent): void
    {
        if (!self::fromHomeAssistant($userAgent)) return;
        $last = $this->lastRead();
        $now = $this->now();
        if ($last !== null && ($t = strtotime($last)) !== false && $t > $now - self::TOUCH_S && $t <= $now) return;
        try { $this->store->write(self::FILE, ['read_at' => date('c', $now)]); } catch (\Throwable) { /* Statistik, kein Grund zum Scheitern */ }
    }

    /** Zeitpunkt des letzten Lesens durch Home Assistant (ISO 8601) oder null. */
    public function lastRead(): ?string
    {
        $d = $this->store->read(self::FILE, []);
        $at = is_array($d) ? ($d['read_at'] ?? null) : null;
        return is_string($at) && strtotime($at) !== false ? $at : null;
    }

    /**
     * Die eine Regel: Token angelegt oder in den letzten WINDOW_DAYS Tagen gelesen.
     * @param array<string,mixed> $token AuthService::status()
     */
    public static function connected(array $token, ?string $readAt, int $now): bool
    {
        if (!empty($token['enabled'])) return true;
        $t = $readAt !== null ? strtotime($readAt) : false;
        return $t !== false && $t >= $now - self::WINDOW_DAYS * 86400;
    }

    /**
     * Stand für Oberfläche und Hauszustand: der des Tokens (AuthService::status) und dazu `last_read_at` und `connected`.
     * @param array<string,mixed> $token
     * @return array<string,mixed>
     */
    public function status(array $token): array
    {
        $readAt = $this->lastRead();
        return $token + ['last_read_at' => $readAt, 'connected' => self::connected($token, $readAt, $this->now())];
    }
}
