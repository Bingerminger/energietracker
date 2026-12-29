<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Services\ContractService;
use Energietracker\Services\PeriodService;
use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.1 (#158) — Eine abgewiesene Anfrage an Verträge oder Zeiträume ändert nichts, wie bei Ablesungen und Rechnungen: Es
 * entsteht kein Zähler, der Haushalt gilt weiter als neu, und ein unbekannter Beleg lässt nichts halb gespeichert zurück.
 * Eine angenommene Anfrage ohne `meter_id` legt den Zähler ihrer Art weiter an.
 */
#[CoversClass(ContractService::class)]
#[CoversClass(PeriodService::class)]
final class RejectedRequestChangesNothingTest extends HttpServerTestCase
{
    protected bool $defaultMeters = false;

    /** @return array{0:int, 1:?string} Status und Fehlercode */
    private function send(string $method, string $path, array $payload): array
    {
        $r = $this->request($method, $path, ['Content-Type: application/json'], json_encode((object)$payload));
        return [$r['status'], json_decode($r['body'], true)['code'] ?? null];
    }

    /** Inhalt aller Datendateien (ohne Protokoll und Zwischenspeicher) */
    private function files(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dataDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($this->dataDir) + 1);
            if (str_ends_with($rel, '.json') && !str_starts_with($rel, 'cache/')) $out[$rel] = (string)file_get_contents($f->getPathname());
        }
        ksort($out);
        return $out;
    }

    private function contract(array $extra = []): array
    {
        return $extra + ['provider' => 'Musterwerk', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 31.0]]];
    }

    public function testAnEmptyHouseholdStaysEmpty(): void
    {
        $this->startServer();
        $before = $this->files();
        foreach ([
            ['/api/utility/strom/contracts', []],
            ['/api/utility/gas/contracts', ['start' => '2026-13-01']],
            ['/api/utility/wasser/contracts', ['provider' => 'Wasserwerk']],
            ['/api/utility/strom/contracts', $this->contract(['attachment_ids' => ['att_gibt_es_nicht']])],
            ['/api/utility/strom/periods', []],
            ['/api/utility/strom/periods', ['month' => '2026-01', 'value' => 120]],   // ein Zählerstandszähler, kein Zeitraumzähler
            ['/api/utility/wasser/readings', []],
            ['/api/utility/gas/bills', []],
        ] as [$path, $payload]) {
            [$status, $code] = $this->send('POST', $path, $payload);
            self::assertSame(400, $status, "$path " . json_encode($payload) . " $code");
            $utility = explode('/', $path)[3];
            self::assertSame([], $this->json('GET', "/api/utility/$utility/meters"), "$path: kein Zähler");
        }
        self::assertSame('new', $this->json('GET', '/api/settings')['household_state']['state'], 'der Haushalt gilt weiter als neu');
        self::assertSame($before, $this->files(), 'keine Datei geändert');
    }

    public function testAnAcceptedContractStillBringsItsMeter(): void
    {
        $this->startServer();
        self::assertSame(201, $this->send('POST', '/api/utility/strom/contracts', $this->contract())[0]);
        self::assertSame(['m_strom_default'], array_column($this->json('GET', '/api/utility/strom/meters'), 'id'));
        self::assertSame(['m_strom_default'], array_column($this->json('GET', '/api/utility/strom/contracts'), 'meter_id'));
    }

    /** Auch beim Ändern: ein unbekannter Beleg weist die ganze Anfrage ab. */
    public function testAnUnknownAttachmentLeavesTheRecordAsItWas(): void
    {
        $this->startServer();
        $c = $this->json('POST', '/api/utility/strom/contracts', $this->contract());
        $m = $this->json('POST', '/api/utility/waerme/meters', ['name' => 'Heizung', 'capture' => 'period']);
        $p = $this->json('POST', '/api/utility/waerme/periods', ['meter_id' => $m['id'], 'month' => '2026-01', 'value' => 900]);
        $before = $this->files();
        self::assertSame(400, $this->send('PATCH', "/api/utility/strom/contracts/{$c['id']}", ['provider' => 'Anders', 'attachment_ids' => ['att_gibt_es_nicht']])[0]);
        self::assertSame(400, $this->send('PATCH', "/api/utility/waerme/periods/{$p['id']}", ['value' => 1, 'attachment_id' => 'att_gibt_es_nicht'])[0]);
        self::assertSame($before, $this->files());
    }
}
