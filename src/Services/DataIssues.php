<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Storage\JsonStore;
use Energietracker\Support\Dates;
use Energietracker\Support\FieldRules;
use Energietracker\Support\Input;
use Energietracker\Support\TemperatureRules;
use Energietracker\Support\TextLimits;

/**
 * v3.13.0 (K2d) — Bestand beim Start: gespeicherte Werte, die die Schreibwege heute abweisen würden.
 *
 * Ältere Versionen nahmen Werte an, die heute abgewiesen werden (ein Stand im Jahr 0150, ein Vertragsende als Liste,
 * `forecast_model: []`, eine Heizgrenze von 10³⁰⁰, ein Zeitraum ab dem Jahr 0003, ein Tankbestand von 10³⁰⁰). Nach
 * dem Update brachen sie Lesewege mit 500 ab. Dieselbe Prüfung wie auf den Schreibwegen und im Backup-Import
 * (Support\FieldRules, SettingsService::problems) liest den Bestand jetzt so, wie die Rechnung ihn braucht: Ein
 * Datensatz mit unbrauchbarem Pflichtfeld fällt aus der Rechnung, ein anderes Feld fällt weg, eine Einstellung gilt
 * mit ihrer Vorgabe. Die Dateien bleiben, wie sie sind.
 *
 * v3.13.0 — Der Bestand meldet dieselben Funde wie der Import seines eigenen Exports (DataIssuesImportParityTest):
 * dazu Verweise ins Leere (FieldRules::references), Freitext über seiner Höchstlänge (TextLimits) und Einstellungen,
 * die ihr Leser nachsichtig liest (der Fälligkeitstag wird geklemmt). Diese Werte bleiben in der Rechnung, wie sie
 * gespeichert sind (`effect: kept`); bisher meldete sie niemand, und erst das Einspielen einer Sicherung scheiterte.
 *
 * Dieser Dienst sammelt die Funde für /api/health (`data_issues`: Anzahl und Arten, Status bleibt 200) und die
 * Diagnose (Liste mit Topf, Kennung, Fund und Wirkung `effect`: `excluded` aus der Rechnung, `field` Feld gilt als
 * nicht eingetragen, `default` Vorgabe der Einstellung, `kept` bleibt, wie gespeichert). Er liest nur.
 *
 * v3.14.0 — dazu die Temperaturen (Support\TemperatureRules, dieselben Arten wie der Import) und als Hinweis eine
 * Tankgröße 0 (`tank_capacity`, Wirkung `notice`: bleibt, wie gespeichert, und spielt sich auch aus einem Backup ein).
 */
final class DataIssues
{
    /** Töpfe je Verbrauchsart mit Regeln (BackupService::UTILITY_POTS ohne die ohne Regel). */
    public const UTILITY_POTS = ['meters', 'meter_groups', 'readings', 'contracts', 'deliveries', 'periods', 'bills'];
    /** Töpfe auf oberster Ebene mit Regeln. */
    public const TOP_POTS = ['reminders', 'tenancies'];
    /** v3.13.0 — Töpfe auf oberster Ebene, für die nur Höchstlängen gelten (wie im Backup-Import): Topf → Datei. */
    private const LENGTH_POTS = ['tenancy_statements' => 'tenancy_statements.json', 'people' => PeopleService::FILE,
        'inbox' => InboxService::FILE, 'activity' => 'activity.json', 'feed_in_payouts' => FeedInPayoutService::FILE];

    /**
     * v3.14.0 — Ein Tank (Lieferart) mit Größe 0. Die Schreibwege verlangen eine Größe über 0, der Backup-Import nimmt 0
     * an (eine eigene ältere Sicherung wird nie abgewiesen, Entscheidung zum Import 3.14); ohne Größe fehlt der Füllstand
     * in Prozent. Ein Hinweis (Wirkung `notice`): Der Wert bleibt, wie gespeichert.
     */
    public const TANK_CAPACITY = 'tank_capacity';
    /** v3.14.0 — Arten, die nur der Bestand meldet, nicht der Backup-Import (Text in sieben Sprachen: DataIssuesKindsTest). */
    public const KINDS = [self::TANK_CAPACITY];
    /**
     * v3.14.0 — Arten mit Feld (`reference:meter_id`), die nur noch der Bestand als Fund meldet: Der Backup-Import übernimmt
     * Verweise ins Leere wie gesichert und zählt sie unter `unlinked` (BackupService::unlinked). Text mit `{field}` in
     * sieben Sprachen, Diagnose über lib/backup-problems.js (BackupProblemCatalogTest).
     */
    public const KINDS_WITH_FIELD = ['reference'];

    public function __construct(private JsonStore $store) {}

    /**
     * Alle Funde.
     *
     * @return list<array{pot:string, index:?int, id:?string, problems:list<string>, excluded:bool, effect:string}>
     */
    public function scan(): array
    {
        $out = [];
        foreach (Utilities::keys() as $u) {
            $refs = null;
            foreach (self::UTILITY_POTS as $pot) {
                if (!$this->store->exists("$u/$pot.json")) continue;
                $refs ??= ['meters' => FieldRules::ids($this->safeRead("$u/meters.json")), 'groups' => FieldRules::ids($this->safeRead("$u/meter_groups.json"))];
                $tank = $pot === 'meters' && Utilities::isDelivery($u);   // v3.14.0 — Tankgröße 0
                foreach ($this->issuesOf("$u/$pot.json", $pot, $refs, $tank) as $i) $out[] = ['pot' => "$u/$pot"] + $i;
            }
        }
        // v3.14.0 — Temperaturen nach derselben Regel wie Backup-Import und Rechnung (Support\TemperatureRules), ein Fund je
        // Tag: Ein unbrauchbarer Tag fällt aus der Rechnung (ConsumptionService::temperatures), eine unbrauchbare
        // Einstrahlung gilt als nicht eingetragen. Bisher meldete der Bestand nichts, und „warm“ rechnete als 0 °C.
        foreach ($this->store->exists('temperatures.json') ? $this->safeRead('temperatures.json') : [] as $date => $v) {
            $p = TemperatureRules::problemOf($date, $v);
            if ($p === null) continue;
            $out[] = ['pot' => 'temperatures', 'index' => null, 'id' => (string)$date, 'problems' => [$p],
                'excluded' => !str_ends_with($p, '.rad'), 'effect' => str_ends_with($p, '.rad') ? 'field' : 'excluded'];
        }
        foreach (self::TOP_POTS as $pot) {
            if (!$this->store->exists("$pot.json")) continue;
            foreach ($this->issuesOf("$pot.json", $pot, null) as $i) $out[] = ['pot' => $pot] + $i;
        }
        foreach (self::LENGTH_POTS as $pot => $file) {
            if (!$this->store->exists($file)) continue;
            $rows = $this->safeRead($file);
            if ($pot === 'people') $rows = is_array($rows['people'] ?? null) ? $rows['people'] : [];
            foreach (array_is_list($rows) ? $rows : [] as $i => $row) {
                if (!is_array($row) || ($long = self::tooLong($row, $pot)) === []) continue;
                $id = $row['id'] ?? null;
                $out[] = ['pot' => $pot, 'index' => (int)$i, 'id' => is_scalar($id) ? (string)$id : null, 'problems' => $long, 'excluded' => false, 'effect' => 'kept'];
            }
        }
        // Einstellungen: dieselbe Prüfung wie PATCH /api/settings und der Backup-Import (problems()); was der Bestand
        // nicht liest, gilt mit der Vorgabe, der Rest bleibt (der Fälligkeitstag geklemmt, ein langer Ortsname lesbar)
        $settings = $this->safeRead('settings.json');
        $svc = new SettingsService($this->store);
        $fallback = $svc->storedProblems($settings);
        // null heißt „nicht eingetragen“ (wie in storedProblems() und im Import): kein Fund
        foreach ($svc->problems(array_filter($settings, fn($v) => $v !== null)) as $k) {
            $kind = TextLimits::problems([$k => $settings[$k] ?? null], 'settings') !== [] ? 'too_long' : 'setting';
            $out[] = ['pot' => 'settings', 'index' => null, 'id' => $k, 'problems' => ["$kind:$k"], 'excluded' => false,
                'effect' => in_array($k, $fallback, true) ? 'default' : 'kept'];
        }
        // ausgeblendete Empfehlungen: je Kennung ein Tag; ohne Tag gilt die Empfehlung als nicht ausgeblendet
        foreach ($this->safeRead('recommendations_dismissed.json') as $rid => $until) {
            if (is_string($until) && Dates::isIsoDate($until)) continue;
            $out[] = ['pot' => 'recommendations_dismissed', 'index' => null, 'id' => (string)$rid, 'problems' => ['date:until'], 'excluded' => true, 'effect' => 'excluded'];
        }
        return $out;
    }

    /**
     * Für /api/health: Anzahl der Funde und je Art, wie oft sie vorkommt (`date_range`, `setting` …).
     *
     * @return array{count:int, kinds:array<string,int>|\stdClass}
     */
    public function summary(): array
    {
        $kinds = [];
        $all = $this->scan();
        foreach ($all as $i) {
            foreach ($i['problems'] as $p) {
                $k = explode(':', $p, 2)[0];
                $kinds[$k] = ($kinds[$k] ?? 0) + 1;
            }
        }
        ksort($kinds);
        // leer als Objekt `{}` (JSON), damit die Form der Antwort nicht wechselt
        // v3.14.0 — `count` ist die Summe der Arten, also jeder gemeldete Wert (wie das Beispiel der API-Referenz); bisher
        // zählte es die Datensätze mit Fund, und zwei Funde an einer Ablesung ergaben `count` 1 bei zwei Arten
        return ['count' => array_sum($kinds), 'kinds' => $kinds === [] ? new \stdClass() : $kinds];
    }

    /**
     * v3.14.0 — Die Funde, die der Bestand an einem Topf melden würde, ohne Verweise und Hinweise, je Zeile: Index der Liste,
     * Schlüssel der Einstellung, Tag der Temperatur, Kennung der ausgeblendeten Empfehlung → Funde `art:feld`. Dieselben
     * Regeln wie scan() (FieldRules, TextLimits, SettingsService::problems, TemperatureRules). Der Backup-Import übernimmt
     * Werte mit diesen Funden wie gesichert („Was die App exportiert, spielt sie wieder ein“, BackupService::plan).
     *
     * @param string $pot Topf wie im Bericht des Imports: `<art>/<topf>` oder ein Topf auf oberster Ebene
     * @return array<string, list<string>>
     */
    public function findingsOf(string $pot, mixed $data): array
    {
        if (!is_array($data)) return [];
        $out = [];
        if ($pot === 'settings') {
            foreach ((new SettingsService($this->store))->problems(array_filter($data, fn($v) => $v !== null)) as $k) $out[(string)$k] = ["setting:$k"];
            return $out;
        }
        if ($pot === 'temperatures') {
            foreach ($data as $d => $v) if (($p = TemperatureRules::problemOf($d, $v)) !== null) $out[(string)$d] = [$p];
            return $out;
        }
        if ($pot === 'recommendations_dismissed') {
            foreach ($data as $rid => $until) if (!(is_string($until) && Dates::isIsoDate($until))) $out[(string)$rid] = ['date:until'];
            return $out;
        }
        $utility = str_contains($pot, '/');
        $base = $utility ? explode('/', $pot, 2)[1] : $pot;
        $rules = in_array($base, $utility ? self::UTILITY_POTS : self::TOP_POTS, true);
        if (!$rules && ($utility || !isset(self::LENGTH_POTS[$base]))) return [];
        $rows = $base === 'people' ? ($data['people'] ?? null) : $data;
        if (!is_array($rows) || !array_is_list($rows)) return [];
        foreach ($rows as $i => $row) {
            if (!is_array($row)) continue;
            $found = [...($rules ? FieldRules::problems($row, $base) : []), ...self::tooLong($row, $base)];
            if ($found !== []) $out[(string)$i] = $found;
        }
        return $out;
    }

    /**
     * Funde eines Topfs: die Regeln der Felder (Sicht der Rechnung), dazu Verweise ins Leere und Freitext über der
     * Höchstlänge, je Zeile ein Eintrag.
     *
     * v3.14.0 — `$tank`: Zähler einer Lieferart; eine Tankgröße 0 ist ein Hinweis (`tank_capacity`, Wirkung `notice`).
     *
     * @param array{meters: array<string,true>, groups: array<string,true>}|null $refs
     * @return list<array{index:?int, id:?string, problems:list<string>, excluded:bool, effect:string}>
     */
    private function issuesOf(string $file, string $pot, ?array $refs, bool $tank = false): array
    {
        try {
            [, $issues, $rows] = FieldRules::view($this->store, $file, $pot);
        } catch (\Throwable) {
            return [];   // beschädigt: meldet der Gesundheitscheck unter `files`
        }
        $byIndex = [];
        foreach ($issues as $i) {
            $byIndex[(int)$i['index']] = $i + ['effect' => $i['excluded'] ? 'excluded' : 'field'];
        }
        foreach (is_array($rows) ? $rows : [] as $i => $row) {
            if (!is_array($row)) continue;
            $refsOf = $refs === null ? [] : array_map(fn(string $f): string => 'reference:' . $f, FieldRules::references($pot, $row, $refs));
            $long = self::tooLong($row, $pot);
            $tankNotice = $tank && self::tankWithoutSize($row) ? [self::TANK_CAPACITY] : [];
            if ($refsOf === [] && $long === [] && $tankNotice === []) continue;
            $id = $row['id'] ?? null;
            // ein Hinweis allein: Der Wert bleibt, und auch ein Backup davon spielt sich ein (Wirkung `notice`, nicht `kept`).
            // v3.14.0 — dazu Verweise ins Leere: Der Import übernimmt sie wie gesichert (BackupService::unlinked); `kept`
            // bleibt für Freitext über der Höchstlänge (den weist der Import weiter ab)
            $byIndex[(int)$i] ??= ['index' => (int)$i, 'id' => is_scalar($id) ? (string)$id : null, 'problems' => [], 'excluded' => false,
                'effect' => $long === [] ? 'notice' : 'kept'];
            $byIndex[(int)$i]['problems'] = array_values(array_unique([...$byIndex[(int)$i]['problems'], ...$refsOf, ...$long, ...$tankNotice]));
        }
        ksort($byIndex);
        return array_values($byIndex);
    }

    /**
     * v3.14.0 — Tankgröße eingetragen und 0 (auch „0“, „0,0“). Unlesbar oder negativ meldet schon die Regel des Felds.
     * v3.14.0 (Paket N) — ebenso ganz ohne Größe (Feld fehlt, null oder leer, wie „nicht eingetragen“ in FieldRules): Die
     * Wirkung ist dieselbe (kein Füllstand in Prozent, keine Tank-Warnung). Die Schreibwege verlangen die Größe, eine ältere
     * Sicherung kann ohne sie kommen; bis dahin meldete der Bestand sie nicht.
     */
    private static function tankWithoutSize(array $row): bool
    {
        if (!array_key_exists('capacity', $row) || $row['capacity'] === null || $row['capacity'] === '') return true;
        return Input::decimal($row['capacity'] ?? null) === 0.0;
    }

    /**
     * Freitext über seiner Höchstlänge als `too_long:feld` (wie der Backup-Import).
     *
     * @param array<array-key,mixed> $row
     * @return list<string>
     */
    private static function tooLong(array $row, string $pot): array
    {
        return array_map(fn(array $p): string => 'too_long:' . $p['field'], TextLimits::problems($row, $pot));
    }

    /** @return array<array-key,mixed> */
    private function safeRead(string $file): array
    {
        try {
            $v = $this->store->read($file, []);
        } catch (\Throwable) {
            return [];
        }
        return is_array($v) ? $v : [];
    }
}
