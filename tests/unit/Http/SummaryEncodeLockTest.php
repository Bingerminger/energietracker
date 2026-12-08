<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Controllers\AgendaController;
use Energietracker\Http\ErrorHandler;
use Energietracker\Http\Request;
use Energietracker\Services\AgendaService;
use Energietracker\Services\CalendarService;
use Energietracker\Services\SummaryService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * v3.14.0 (Paket E) — die eigene Sperre der Kodierung in `AgendaController::summary` (`GET /api/summary`).
 *
 * Seit v3.13.0 erreicht kein INF mehr die Zusammenfassung (FieldRules liest einen unendlichen Preis als nicht
 * eingetragen), der Weg über HTTP prüft die Sperre also nicht mehr. Die Naht des Controllers liefert die Daten statt
 * SummaryService (final): Ein Wert, den JSON nicht kennt, läuft durch das echte `json_encode` mit seinen Schaltern.
 * Erwartet wird ein Fehler mit ID (500, ohne Cache-Kopfzeile), wie seit v3.12.0, kein leerer Körper mit 200.
 *
 * summary() beendet den Prozess, sobald die Kodierung gelingt. Im eigenen Prozess wird eine fehlende Sperre deshalb
 * rot, statt PHPUnit still mit Exit 0 zu beenden.
 */
#[CoversClass(AgendaController::class)]
final class SummaryEncodeLockTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testAValueJsonCannotWriteIsAnErrorWithIdNotAnEmpty200(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/api/summary?utility=gas&meter=m_gas_1';
        $_SERVER['SCRIPT_NAME'] = '';
        // Die Dienste rechnen hier nicht: Die Naht liefert die Daten
        $none = static fn(string $class): object => (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $asked = [];
        $ctrl = new AgendaController($none(AgendaService::class), $none(CalendarService::class), $none(SummaryService::class), null,
            function (?string $utility, ?string $meter) use (&$asked): array {
                $asked[] = [$utility, $meter];
                return ['meters' => [['key' => 'gas.m_gas_1', 'cost_eur' => INF]]];
            });

        $level = ob_get_level();
        ob_start();
        try {
            $ctrl->summary(new Request());
            self::fail('INF als Antwort angenommen');
        } catch (\RuntimeException $e) {
            self::assertSame('', ob_get_clean(), 'kein Körper vor dem Fehler');
            self::assertSame($level, ob_get_level(), 'der Fehler kommt vor dem Leeren der Ausgabe');
            self::assertStringStartsWith('summary not encodable: ', $e->getMessage());
            $d = ErrorHandler::describe($e, 'err_0123abcd');
            self::assertSame(500, $d['status']);
            self::assertSame('errors.http.internal', $d['payload']['code'] ?? null);
            self::assertSame('err_0123abcd', $d['payload']['error_id'] ?? null);
            self::assertSame([], $d['headers'], 'keine Kopfzeile aus dem Fehler, auch kein Cache-Control');
        }
        self::assertSame([['gas', 'm_gas_1']], $asked, 'die Naht bekommt Art und Zähler der Anfrage');
    }
}
