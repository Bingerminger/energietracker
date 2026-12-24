<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Http\ErrorHandler;
use Energietracker\Http\NotFoundException;
use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Http\Router;
use Energietracker\Support\LocalizedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B-64) — Sammelanfrage der Startseite: eine Route im selben Prozess, ihre Antwort aufgefangen statt gesendet
 * (Response::capture), dieselbe Hülle wie gesendet; Fehler je Teil wie der ErrorHandler (Status, Meldung, Code), auch
 * eine Ausnahme der Route; eine Route ohne Antwort und Antwortarten ohne JSON-Hülle fallen auf.
 */
#[CoversClass(Response::class)]
#[CoversClass(ErrorHandler::class)]
#[CoversClass(Request::class)]
final class ResponseCaptureTest extends TestCase
{
    private static function routed(callable $handler, string $path = '/api/probe'): array
    {
        $r = new Router();
        $r->get('/api/probe', $handler);
        $r->get('/api/probe/{id}', $handler);
        // derselbe Weg wie die Teile der Sammelanfrage (App::subGet)
        return ErrorHandler::run(fn() => $r->dispatch(Request::internalGet($path, ['days' => '90'])));
    }

    public function testJsonAndErrorAreCapturedWithTheirEnvelope(): void
    {
        $ok = self::routed(fn(Request $q) => Response::json(['days' => $q->queryParam('days'), 'id' => $q->param('id')]), '/api/probe/m_1');
        self::assertSame(['status' => 200, 'body' => ['success' => true, 'data' => ['days' => '90', 'id' => 'm_1']]], $ok);
        $err = self::routed(fn() => Response::error('nicht da', 404, ['x' => 1], 'errors.probe'));
        self::assertSame(['status' => 404, 'body' => ['success' => false, 'error' => 'nicht da', 'code' => 'errors.probe']], $err, 'detail nur mit ET_DEBUG');
        $missing = self::routed(fn() => null, '/api/gibt-es-nicht');
        self::assertSame(404, $missing['status'], 'unbekannter Pfad: 404 des Routers');
        $request = Request::internalGet('/api/probe');
        self::assertSame(['GET', '/api/probe', null, ''], [$request->method, $request->path, $request->body, $request->rawBody]);
    }

    public function testExceptionsOfARouteBecomeTheirStatus(): void
    {
        self::assertSame(404, self::routed(fn() => throw new NotFoundException('weg'))['status']);
        $bad = self::routed(fn() => throw new LocalizedException('errors.probe.bad', [], 'probe'));
        self::assertSame([400, 'errors.probe.bad'], [$bad['status'], $bad['body']['code']]);
        $boom = self::routed(fn() => throw new \RuntimeException('intern'));
        self::assertSame(500, $boom['status']);
        self::assertArrayHasKey('error_id', $boom['body'], 'verdeckt mit Fehler-ID wie eine ganze Anfrage');
        self::assertStringNotContainsString('intern', (string)$boom['body']['error']);
    }

    public function testARouteWithoutAnswerAndNonJsonAnswersFailLoudly(): void
    {
        self::assertSame(500, self::routed(fn() => null)['status'], 'Route ohne Antwort');
        self::assertSame(500, self::routed(fn() => Response::csv('a;b', 'x.csv'))['status']);
        self::assertSame(500, self::routed(fn() => Response::raw(['a' => 1]))['status']);
        // nach dem Auffangen sendet Response wieder (der Schalter ist zurückgesetzt): verschachtelt bleibt der äußere
        $outer = Response::capture(function () {
            $inner = Response::capture(fn() => Response::json(1));
            Response::json(['inner' => $inner['body']['data']]);
        });
        self::assertSame(['inner' => 1], $outer['body']['data']);
    }
}
