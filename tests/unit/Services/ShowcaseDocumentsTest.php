<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\App;
use Energietracker\Services\DemoService;
use Energietracker\Services\DocumentArchive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (Paket kf) — „ein paar Beispieldokumente“ im Schaufenster: Unter „Dokumente“ (#124) hat der Beispielhaushalt
 * neben der offenen Jahresabrechnung Gas drei abgelegte Dokumente (`filedShowcase` in tools/build-personas.mjs), damit
 * Suche und Filter etwas zu filtern haben: verschiedene Arten, Jahre, Anbieter und Verbrauchsarten. Sie sind abgelegt und
 * Vertrag und Zähler zugeordnet, nichts ist übernommen; der Posteingang zeigt weiter nur die Jahresabrechnung Gas.
 */
#[CoversClass(DemoService::class)]
#[CoversClass(DocumentArchive::class)]
#[RunClassInSeparateProcess]
final class ShowcaseDocumentsTest extends TestCase
{
    /** Das offene Beispieldokument des Posteingangs (v3.7.0) */
    private const OPEN = 'Jahresabrechnung-Erdgas-2025.pdf';

    private string $dir;
    private App $app;
    /** @var array<string,string|false> */
    private array $env = [];

    protected function setUp(): void
    {
        foreach (['ET_CACHE', 'ET_WEATHER', 'ET_LOG_DEST'] as $k) $this->env[$k] = getenv($k);
        putenv('ET_CACHE=off');
        putenv('ET_WEATHER=off');
        putenv('ET_LOG_DEST=null');
        $tmp = sys_get_temp_dir() . '/et-kf-schaufenster-' . bin2hex(random_bytes(5));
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
        $this->app->i18n->setLocale('de');
        $this->app->demo->import(true, '2026-12-03');
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(App::class, 'writeLock'))->getValue($this->app)->release();
        foreach ($this->env as $k => $v) putenv($v === false ? $k : "$k=$v");
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** @return list<array<string,mixed>> */
    private function filed(): array
    {
        return array_values(array_filter($this->app->documents->list(), fn($d) => $d['file_name'] !== self::OPEN));
    }

    public function testTheArchiveNamesEveryDocumentByTypeSupplierAndDate(): void
    {
        self::assertSame([
            'Rechnung · Stadtwerke Musterstadt · 17.02.2026',
            'Rechnung · Nordwind Energie GmbH · 31.12.2025',
            'Abschlagsänderung · Wasserwerke Musterstadt · 10.12.2024',
            'Preisänderung · Stadtwerke Musterstadt · 15.02.2024',
        ], array_column($this->app->documents->list(), 'title'), 'neueste zuerst, nie der Dateiname');
        $this->app->i18n->setLocale('en');
        self::assertContains('Price change · Stadtwerke Musterstadt · 15/02/2024', array_column($this->app->documents->list(), 'title'),
            'der Name folgt der Sprache der App');
    }

    public function testTheFiltersHaveSomethingToFilter(): void
    {
        $docs = $this->app->documents->list();
        $distinct = fn(array $values) => count(array_unique(array_filter($values)));
        self::assertGreaterThanOrEqual(3, $distinct(array_column($docs, 'type')), 'Arten');
        self::assertGreaterThanOrEqual(3, $distinct(array_map(fn($d) => substr((string)$d['date'], 0, 4), $docs)), 'Jahre');
        self::assertGreaterThanOrEqual(3, $distinct(array_column($docs, 'provider')), 'Anbieter');
        self::assertGreaterThanOrEqual(3, $distinct(array_merge(...array_column($docs, 'utilities'))), 'Verbrauchsarten');
        $contracts = array_merge(...array_map(fn($d) => array_column(array_filter($d['links'], fn($l) => $l['type'] === 'contract'), 'id'), $docs));
        self::assertGreaterThanOrEqual(3, $distinct($contracts), 'Verträge');
    }

    public function testTheSampleDocumentsAreFiledWithContractAndMeter(): void
    {
        $filed = $this->filed();
        self::assertCount(3, $filed);
        foreach ($filed as $d) {
            self::assertSame('filed', $d['status'], $d['title']);
            $contract = array_values(array_filter($d['links'], fn($l) => $l['type'] === 'contract'))[0] ?? null;
            $meter = array_values(array_filter($d['links'], fn($l) => $l['type'] === 'meter'))[0] ?? null;
            self::assertNotNull($contract, "{$d['title']}: am Vertrag");
            self::assertNotNull($meter, "{$d['title']}: am Zähler");
            self::assertSame($contract['meter_id'], $meter['id'], "{$d['title']}: Zähler des Vertrags");
            // derselbe Anbieter im Namen und am Vertrag: Der Filter „Anbieter“ nennt ihn nur einmal
            self::assertSame($contract['provider'], $d['provider'], $d['title']);
        }
    }

    public function testOnlyTheGasBillWaitsInTheInboxAndNothingIsTakenOver(): void
    {
        $open = array_values(array_filter($this->app->inbox->all(), fn($e) => !in_array($e['status'] ?? '', ['filed', 'done'], true)));
        self::assertSame([self::OPEN], array_column($open, 'name'), 'der Posteingang zeigt weiter nur die Jahresabrechnung Gas');
        foreach ($this->app->inbox->all() as $e) {
            self::assertSame([], $e['applied'] ?? [], "{$e['name']}: nichts übernommen");
            self::assertSame([], $e['edits'] ?? [], "{$e['name']}: nichts korrigiert");
        }
        // Kein Vertrag und keine Rechnung nennt die PDFs als Beleg: Zugeordnet sind sie nur über den Posteingang
        $files = array_column($this->filed(), 'attachment_id');
        foreach (['gas', 'strom', 'wasser', 'fernwaerme'] as $u) {
            foreach ([...$this->app->contracts->list($u), ...$this->app->bills->list($u)] as $row) {
                self::assertSame([], array_values(array_intersect($files, (array)($row['attachment_ids'] ?? []))), "$u {$row['id']}");
            }
        }
    }
}
