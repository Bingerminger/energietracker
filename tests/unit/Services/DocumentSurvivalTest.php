<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\HouseholdService;
use Energietracker\Services\InboxService;
use Energietracker\Tests\Support\InboxFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (#123) — Wege, auf denen ein zugeordnetes Dokument verschwinden könnte: Vertrag, Zähler oder Rechnung löschen,
 * „Werte löschen“, Beispielhaushalt laden und verlassen, Sicherung einspielen. Geprüft wird jeweils, dass die Datei auch
 * nach dem Aufräumen (zwei Tage später) noch da ist bzw. mit der Sicherung zurückkommt.
 */
#[CoversClass(AttachmentService::class)]
#[CoversClass(InboxService::class)]
#[RunClassInSeparateProcess]
final class DocumentSurvivalTest extends TestCase
{
    private string $dir;
    private ?App $app = null;
    /** @var array<string,string|false> */
    private array $env = [];
    private string $meter = '';
    private string $contract = '';
    private string $bill = '';

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE=off');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-dms-wege-' . bin2hex(random_bytes(5));
        mkdir($tmp, 0755, true);
        $this->dir = realpath($tmp) ?: $tmp;
        $level = ob_get_level();
        try {
            $this->app = new App($this->dir);
        } finally {
            while (ob_get_level() > $level) ob_end_clean();
        }
        restore_error_handler();
        restore_exception_handler();
    }

    protected function tearDown(): void
    {
        if ($this->app !== null) (new \ReflectionProperty(App::class, 'writeLock'))->getValue($this->app)->release();
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** Ein abgelegtes Dokument am Vertrag, das zugleich als Beleg an einer Rechnung hängt. @return array<string,mixed> */
    private function household(): array
    {
        $a = $this->app;
        $this->meter = (string)$a->meters->create('gas', ['name' => 'Gas', 'installed_on' => '2023-01-01', 'initial_counter' => 0])['id'];
        $this->contract = (string)$a->contracts->create('gas', ['meter_id' => $this->meter, 'provider' => 'Musterenergie', 'start' => '2024-01-01',
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 11.0]]])['id'];
        $e = $a->inbox->upload(InboxFixture::pdf('weg'), 'weg.pdf');
        $a->inbox->update($e['id'], ['assignment' => ['utility' => 'gas', 'meter_id' => $this->meter, 'contract_id' => $this->contract], 'status' => 'filed']);
        $this->bill = (string)$a->bills->create('gas', ['meter_id' => $this->meter, 'kind' => 'annual', 'period_from' => '2024-01-01', 'period_to' => '2024-12-31',
            'invoice' => ['amount_eur' => 1500.0], 'attachment_ids' => [$e['attachment_id']]])['id'];
        return $e;
    }

    private function assertSurvives(array $e, string $way): void
    {
        AttachmentService::sweep($this->app->store, time() + 2 * 86400);
        self::assertContains($e['id'], array_column($this->app->inbox->all(), 'id'), "$way: Eintrag");
        self::assertFileExists($this->app->attachments->path($e['attachment_id']), "$way: PDF");
    }

    public function testDeletingABillOrAContractKeepsTheDocument(): void
    {
        $e = $this->household();
        $this->app->bills->delete('gas', $this->bill);
        $this->assertSurvives($e, 'Rechnung gelöscht');
        $this->app->contracts->delete('gas', $this->contract);
        $this->assertSurvives($e, 'Vertrag gelöscht');
    }

    public function testDeletingAMeterWithItsDataKeepsTheDocument(): void
    {
        $e = $this->household();
        $this->app->household->deleteMeter('gas', $this->meter);
        $this->assertSurvives($e, 'Zähler samt Daten gelöscht');
        self::assertSame([], $this->app->inbox->links($e['id']), 'ohne Bezug: nichts davon gibt es noch');
    }

    public function testStartingOverWithTheStructureKeepsTheDocument(): void
    {
        $e = $this->household();
        $this->app->household->reset('keep_structure', $this->app->household->confirmWord());
        $this->assertSurvives($e, 'Werte gelöscht');
        self::assertSame(['contract', 'meter'], array_column($this->app->inbox->links($e['id']), 'type'));
    }

    /** „Ganz leer“ nimmt alles mit, die Sicherung davor bringt es samt Datei zurück, auch nach dem Aufräumen. */
    public function testStartingOverEmptyComesBackFromItsSnapshot(): void
    {
        $e = $this->household();
        $snapshot = $this->app->household->reset('empty', $this->app->household->confirmWord())['snapshot'];
        AttachmentService::sweep($this->app->store, time() + 2 * 86400);
        self::assertSame([], glob($this->dir . '/attachments/att_*') ?: [], 'aufgeräumt');
        $this->app->backups->restoreSnapshot($snapshot);
        $this->assertSurvives($e, 'Sicherung eingespielt');
    }

    /** Beispielhaushalt laden, Tage später verlassen: Das eigene Dokument ist wieder da. */
    public function testLeavingTheSampleHouseholdBringsTheDocumentBack(): void
    {
        $e = $this->household();
        $this->app->demo->import(true);
        AttachmentService::sweep($this->app->store, time() + 2 * 86400);
        $this->app->demo->leave('before');
        $this->assertSurvives($e, 'Beispiel verlassen');
        self::assertContains('contract', array_column($this->app->inbox->links($e['id']), 'type'));
    }

    /** Eine ältere Sicherung einspielen: Das neue Dokument geht mit dem Stand, die Sicherung davor bringt es zurück. */
    public function testRestoringAnOlderBackupKeepsAWayBack(): void
    {
        $older = json_decode((string)json_encode($this->app->backups->export()), true);
        $e = $this->household();
        $report = $this->app->backups->import($older);
        AttachmentService::sweep($this->app->store, time() + 2 * 86400);
        self::assertSame([], $this->app->inbox->all());
        $this->app->backups->restoreSnapshot((string)$report['auto_snapshot_before_restore']);
        $this->assertSurvives($e, 'Stand vor dem Einspielen');
    }
}
