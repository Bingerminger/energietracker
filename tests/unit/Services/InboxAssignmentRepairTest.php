<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\BackupService;
use Energietracker\Services\FeedInPayoutService;
use Energietracker\Services\I18nService;
use Energietracker\Services\Inbox\AssignmentRepair;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use Energietracker\Storage\Migrator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#123) — Dokumente, die bis v3.14 beim Ablegen ihre Zuordnung verloren, bekommen sie beim Update nachträglich,
 * aber nur, wenn eine Kennung im Dokument im ganzen Bestand genau ein Ziel hat (Migrator::REPAIRS, `inbox_assignments`).
 * Alle Nummern sind erfunden.
 */
#[CoversClass(AssignmentRepair::class)]
#[CoversClass(Migrator::class)]
#[RunClassInSeparateProcess]
final class InboxAssignmentRepairTest extends TestCase
{
    private string $dir;
    /** @var list<App> */
    private array $apps = [];
    /** @var array<string,string|false> */
    private array $env = [];

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE=off');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-dms-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
    }

    protected function tearDown(): void
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $this->apps = [];
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function app(): App
    {
        foreach ($this->apps as $prev) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($prev)->release();
        $level = ob_get_level();
        try {
            $app = new App($this->dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
        return $this->apps[] = $app;
    }

    // ── Bausteine ────────────────────────────────────────────────────────

    /** Abgelegtes Dokument aus 3.14: ausgelesen, ohne gespeicherte Zuordnung. @param array<string,string> $fields */
    private static function doc(string $id, array $fields, array $more = []): array
    {
        return $more + ['id' => 'inb_' . str_pad($id, 12, '0', STR_PAD_LEFT), 'attachment_id' => null, 'sha256' => hash('sha256', $id), 'size' => 1,
            'name' => "$id.pdf", 'pages' => 1, 'created_at' => '2026-02-01T10:00:00+01:00', 'updated_at' => '2026-02-01T10:00:00+01:00',
            'status' => 'filed', 'type' => 'contract_confirmation', 'type_confidence' => 0.9, 'cache' => [], 'assignment' => null, 'edits' => [], 'applied' => [], 'error' => null,
            'extraction' => ['provider' => 'local', 'model' => 'x', 'schema_version' => 1, 'type' => 'contract_confirmation', 'flags' => 0,
                'fields' => array_map(fn($v) => ['value' => $v, 'status' => 'ok'], $fields)]];
    }

    private static function meter(string $id, string $serial, array $more = []): array
    {
        return $more + ['id' => $id, 'name' => $id, 'icon' => '', 'created_at' => '2020-01-01', 'active' => true, 'notes' => '', 'parent_meter_id' => null,
            'meter_group_id' => null, 'external_id' => null, 'baseline_events' => [],
            'devices' => [['id' => 'd_' . $id, 'serial' => $serial, 'installed_on' => '2020-01-01', 'initial_counter' => 0.0, 'removed_on' => null, 'final_counter' => null, 'reason' => null]]];
    }

    private static function contract(string $id, string $meter, string $number, string $start, ?string $end = null, array $more = []): array
    {
        return $more + ['id' => $id, 'meter_id' => $meter, 'provider' => 'Musterenergie', 'contract_number' => $number, 'start' => $start, 'end' => $end];
    }

    /** @return array{0:array<string,list<array<string,mixed>>>,1:array<string,list<array<string,mixed>>>} */
    private static function stock(): array
    {
        return [
            ['strom' => [self::meter('m_strom', 'TEST-S1', ['malo_id' => '51234567895']), self::meter('m_strom2', 'TEST-S2')],
             'gas' => [self::meter('m_gas', 'TEST-G1')], FeedInPayoutService::UTILITY => [self::meter('m_ein', 'TEST-S1')]],
            ['strom' => [
                self::contract('c_alt', 'm_strom', 'VN-1', '2023-01-01', '2024-12-31'),
                self::contract('c_neu', 'm_strom', 'VN-1', '2025-01-01'),
                self::contract('c_zwei', 'm_strom2', 'VN-2', '2024-01-01'),
                self::contract('c_schatten', 'm_strom2', 'VN-2', '2024-01-01', null, ['is_shadow' => true]),
            ], 'gas' => [self::contract('c_gas', 'm_gas', 'VN-3', '2024-01-01')]],
        ];
    }

    /** @param array<string,string> $fields */
    private static function assigned(array $fields, array $more = []): ?array
    {
        [$meters, $contracts] = self::stock();
        [$out, $n] = AssignmentRepair::plan([self::doc('1', $fields, $more)], $meters, $contracts);
        $as = $out[0]['assignment'];
        self::assertSame($as === ($more['assignment'] ?? null) ? 0 : 1, $n);
        return $as;
    }

    private static function as(string $u, ?string $m, ?string $c): array
    {
        return ['utility' => $u, 'meter_id' => $m, 'contract_id' => $c, 'auto' => true];
    }

    // ── Regeln ───────────────────────────────────────────────────────────

    public function testAUniqueNumberFindsItsContractOrMeter(): void
    {
        self::assertSame(self::as('strom', 'm_strom2', 'c_zwei'), self::assigned(['contract_number' => 'VN 2']), 'Vertragsnummer, ein Schattenvertrag zählt nicht');
        self::assertSame(self::as('gas', 'm_gas', null), self::assigned(['meter_number' => 'test-g1']), 'nur der Zähler');
        self::assertSame(self::as('strom', 'm_strom', null), self::assigned(['market_location' => '51234567895']), 'Marktlokation');
        self::assertSame(self::as('gas', 'm_gas', 'c_gas'), self::assigned(['contract_number' => 'VN-3', 'meter_number' => 'TEST-G1']));
    }

    /** Regel 1: Vertragsnummer und Zählernummer widersprechen sich → ohne Bezug, auch nicht „wenigstens der Zähler“. */
    public function testContradictingNumbersLeaveTheDocumentAlone(): void
    {
        self::assertNull(self::assigned(['contract_number' => 'VN-2', 'meter_number' => 'TEST-G1']));
        self::assertNull(self::assigned(['meter_number' => 'TEST-G1', 'market_location' => '51234567895']));
    }

    /** Regel 2: dieselbe Nummer an mehreren Verträgen (Verlängerung) → der in der Laufzeit, sonst nur der Zähler. */
    public function testARepeatedContractNumberIsDecidedByTheDateOfTheDocument(): void
    {
        self::assertSame(self::as('strom', 'm_strom', 'c_alt'), self::assigned(['contract_number' => 'VN-1', 'supply_start' => '2024-03-01']));
        self::assertSame(self::as('strom', 'm_strom', 'c_neu'), self::assigned(['contract_number' => 'VN-1', 'document_date' => '2025-06-01']));
        self::assertSame(self::as('strom', 'm_strom', null), self::assigned(['contract_number' => 'VN-1']), 'ohne Datum nur der Zähler');
        self::assertSame(self::as('strom', 'm_strom', null), self::assigned(['contract_number' => 'VN-1', 'document_date' => '2022-06-01']), 'vor beiden Verträgen');
    }

    /** Dieselbe Nummer an zwei Zählern (Zweirichtungszähler) ist nicht eindeutig; die Gutschrift gehört zur Einspeisung. */
    public function testATwoWayMeterIsNotUnique(): void
    {
        self::assertNull(self::assigned(['meter_number' => 'TEST-S1']));
        self::assertSame(self::as(FeedInPayoutService::UTILITY, 'm_ein', null), self::assigned(['meter_number' => 'TEST-S1'], ['type' => 'feed_in_credit']));
        self::assertSame(self::as('strom', 'm_strom', 'c_neu'), self::assigned(['meter_number' => 'TEST-S1', 'contract_number' => 'VN-1', 'supply_start' => '2025-01-01']),
            'der Vertrag entscheidet, welcher');
    }

    /** Schwache Hinweise zählen nicht: Kundennummer, Versorger, Energieart, der einzige Zähler. */
    public function testWeakHintsAreNotEnough(): void
    {
        self::assertNull(self::assigned(['customer_number' => 'VN-2', 'supplier' => 'Musterenergie', 'utility' => 'gas', 'document_date' => '2025-06-01']));
        self::assertNull(self::assigned(['contract_number' => 'VN-99', 'meter_number' => 'TEST-X']));
    }

    /** Regel 3: Nur ohne gespeicherte Zuordnung; „kein Vertrag“ und offene Dokumente bleiben. */
    public function testAChoiceOfThePersonAndOpenDocumentsStay(): void
    {
        $none = ['utility' => 'strom', 'meter_id' => 'm_strom2', 'contract_id' => null];
        self::assertSame($none, self::assigned(['contract_number' => 'VN-2'], ['assignment' => $none]));
        $empty = ['utility' => null, 'meter_id' => null, 'contract_id' => null];
        self::assertSame($empty, self::assigned(['contract_number' => 'VN-2'], ['assignment' => $empty]));
        foreach (['new', 'read', 'queued', 'failed'] as $s) self::assertNull(self::assigned(['contract_number' => 'VN-2'], ['status' => $s]), $s);
        self::assertSame(self::as('strom', 'm_strom2', 'c_zwei'), self::assigned(['contract_number' => 'VN-99'], ['edits' => ['contract_number' => 'VN-2']]), 'die Korrektur gilt');
    }

    /** Regel 4: Ein unlesbares Dokument hält die anderen nicht auf. */
    public function testABrokenDocumentDoesNotStopTheOthers(): void
    {
        [$meters, $contracts] = self::stock();
        $meters['gas'][] = ['id' => ['kaputt'], 'devices' => 'kaputt'];
        $broken = self::doc('2', [], ['extraction' => 'kaputt', 'edits' => 'kaputt']);
        // eines, an dem das Lesen selbst scheitert
        $fails = self::doc('4', [], ['extraction' => new class implements \ArrayAccess {
            public function offsetExists(mixed $o): bool { throw new \RuntimeException('unlesbar'); }
            public function offsetGet(mixed $o): mixed { throw new \RuntimeException('unlesbar'); }
            public function offsetSet(mixed $o, mixed $v): void {}
            public function offsetUnset(mixed $o): void {}
        }]);
        [$out, $n] = AssignmentRepair::plan(['kein Eintrag', $broken, $fails, self::doc('3', ['contract_number' => 'VN-2'])], $meters, $contracts);
        self::assertSame(1, $n);
        self::assertSame(['kein Eintrag', null, null, 'c_zwei'], [$out[0], $out[1]['assignment'], $out[2]['assignment'], $out[3]['assignment']['contract_id']]);
    }

    // ── Beim Update ──────────────────────────────────────────────────────

    /** @param list<array<string,mixed>> $inbox */
    private function legacyInstall(array $inbox): JsonStore
    {
        $store = new JsonStore($this->dir);
        (new Migrator($store))->initFresh();
        [$meters, $contracts] = self::stock();
        foreach ($meters as $u => $list) $store->write("$u/meters.json", $list);
        foreach ($contracts as $u => $list) $store->write("$u/contracts.json", $list);
        $store->write('inbox.json', $inbox);
        // wie eine Installation mit 3.14: kein Merker einer Reparatur
        $store->write('meta.json', ['schema_version' => Migrator::SCHEMA_VERSION, 'created_at' => '2025-01-01T00:00:00+01:00']);
        return $store;
    }

    /** Einmal, mit Sicherung davor, sichtbar im Verlauf und in der Akte; der zweite Start schreibt nichts. */
    public function testTheUpdateAssignsOnceWithASnapshotAndANote(): void
    {
        $this->legacyInstall([self::doc('1', ['contract_number' => 'VN-2']), self::doc('2', ['contract_number' => 'VN-99'])]);
        $app = $this->app();
        $inbox = $app->store->read('inbox.json', []);
        self::assertSame([self::as('strom', 'm_strom2', 'c_zwei'), null], array_column($inbox, 'assignment'));
        self::assertSame([$inbox[0]['id']], array_column($app->dossier->forContract('strom', 'c_zwei'), 'inbox_id'));
        $snaps = glob($this->dir . '/backups/*.json') ?: [];
        self::assertCount(1, $snaps);
        self::assertSame([null, null], array_column(json_decode((string)file_get_contents($snaps[0]), true)['inbox'], 'assignment'), 'die Sicherung hält den Stand davor');
        $log = $app->store->read('activity.json', []);
        self::assertSame([['activity.inbox.assigned', ['count' => 1], 'auto']], array_map(fn($e) => [$e['title_key'], $e['params'], $e['by']['type'] ?? null], $log));

        $before = array_map('md5_file', [$this->dir . '/inbox.json', $this->dir . '/meta.json', $this->dir . '/activity.json']);
        $this->app();
        self::assertSame($before, array_map('md5_file', [$this->dir . '/inbox.json', $this->dir . '/meta.json', $this->dir . '/activity.json']), 'der zweite Start ändert nichts');
        self::assertCount(1, glob($this->dir . '/backups/*.json') ?: []);
    }

    /** Nichts zuzuordnen: keine Sicherung, kein Eintrag im Verlauf, Posteingang unberührt. */
    public function testNothingToAssignLeavesNoTrace(): void
    {
        $this->legacyInstall([self::doc('2', ['contract_number' => 'VN-99'])]);
        $bytes = md5_file($this->dir . '/inbox.json');
        $app = $this->app();
        self::assertSame($bytes, md5_file($this->dir . '/inbox.json'));
        self::assertSame([], glob($this->dir . '/backups/*.json') ?: []);
        self::assertSame([], $app->store->read('activity.json', []));
        self::assertContains(Migrator::REPAIR_INBOX_ASSIGNMENTS, $app->store->read('meta.json', [])['repairs']);
    }

    /** Eine beschädigte Datei blockiert den Start nicht; der Rest der App läuft. */
    public function testADamagedFileNeverBlocksTheStart(): void
    {
        $this->legacyInstall([self::doc('1', ['contract_number' => 'VN-2'])]);
        file_put_contents($this->dir . '/strom/contracts.json', '{kaputt');
        $app = $this->app();
        self::assertNull($app->store->read('inbox.json', [])[0]['assignment']);
        self::assertContains(Migrator::REPAIR_INBOX_ASSIGNMENTS, $app->store->read('meta.json', [])['repairs']);
    }

    /** Eine Sicherung aus 3.14 einspielen: Auch deren Dokumente bekommen ihre Zuordnung, mit und ohne `meta`. */
    public function testARestoredOlderBackupIsAssignedToo(): void
    {
        $store = $this->legacyInstall([self::doc('1', ['contract_number' => 'VN-2'])]);
        $i18n = new I18nService(dirname(__DIR__, 3) . '/public/locales', new SettingsService($store));
        $old = json_decode((string)json_encode((new BackupService($store, $i18n))->export()), true);
        $this->app();
        foreach (['mit meta' => $old, 'ohne meta' => array_diff_key($old, ['meta' => 1])] as $label => $payload) {
            $store->write('inbox.json', []);
            $report = (new BackupService($store, $i18n))->import($payload, false, true);
            self::assertSame(1, $report['documents_assigned'], $label);
            self::assertSame('c_zwei', $store->read('inbox.json', [])[0]['assignment']['contract_id'], $label);
            self::assertFalse((new Migrator($store))->needsRepair(), "$label: der nächste Start schreibt nichts");
        }
    }
}
