<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\HomeAssistant\Todo;
use Energietracker\Services\I18nService;
use Energietracker\Services\SettingsService;
use Energietracker\Storage\JsonStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B1, #83, E75) — Abhaken aus Home Assistant: was der Haken je Art heißt (`done_means`, `done_hint` in
 * `GET /api/todo`). Abhakbar sind genau die Arten der App (ActivityService::MANUAL_KINDS); jede hat eine Bedeutung
 * und einen Satz in jeder Sprache; der Kündigungsstichtag sagt, dass „gekündigt“ in die App gehört.
 */
#[CoversClass(Todo::class)]
#[CoversClass(ActivityService::class)]
final class TodoTickTest extends TestCase
{
    private const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];

    public function testEveryManualKindHasAMeaningAndOnlyThose(): void
    {
        self::assertSame([], array_diff(array_keys(ActivityService::DONE_MEANS), ActivityService::MANUAL_KINDS), 'nur abhakbare Arten');
        foreach (ActivityService::MANUAL_KINDS as $k) {
            self::assertArrayHasKey((string)ActivityService::doneMeans($k), Todo::HINTS, $k);
        }
        self::assertNull(ActivityService::doneMeans('reading_due'));
        self::assertNull(ActivityService::doneMeans('heat_limit'));
        self::assertSame('done', ActivityService::doneMeans('reminder'));
        self::assertSame('not_read', ActivityService::doneMeans('price_change_reading'));
        self::assertSame('bill_without_entry', ActivityService::doneMeans('bill_expected'));
    }

    public function testFieldsOfAnItem(): void
    {
        $ev = ['uid' => 'cancel_by-c1', 'kind' => 'cancel_by', 'occurrence' => 'cancel_by-c1@2027-03-31', 'can_mark_done' => true];
        self::assertSame(['occurrence' => 'cancel_by-c1@2027-03-31', 'can_mark_done' => true, 'done_means' => 'done', 'done_hint' => null],
            Todo::tick($ev));
        // nicht abhakbar (auch eine abhakbare Art, die schon erledigt ist): keine Bedeutung, der Satz „aus den Daten“
        $ro = Todo::tick(['kind' => 'reminder', 'occurrence' => 'r@x', 'can_mark_done' => false]);
        self::assertSame([false, null], [$ro['can_mark_done'], $ro['done_means']]);
        $items = Todo::summary([$ev + ['due_now' => true, 'severity' => 'due', 'date' => '2027-03-31', 'title' => 'T', 'href' => '#/']])['items'];
        self::assertSame(['uid', 'kind', 'title', 'date', 'severity', 'href', 'occurrence', 'can_mark_done', 'done_means', 'done_hint'], array_keys($items[0]));
    }

    public function testEveryHintInEveryLanguage(): void
    {
        $root = dirname(__DIR__, 3);
        $tmp = sys_get_temp_dir() . '/et-tick-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        try {
            $i18n = new I18nService($root . '/public/locales', new SettingsService(new JsonStore($tmp)));
            $keys = array_merge(array_values(Todo::HINTS), ['todo.doneMeans.cancelBy', 'todo.doneMeans.fromData']);
            foreach (self::LANGS as $lang) {
                $i18n->setLocale($lang);
                foreach ($keys as $key) self::assertNotSame($key, $i18n->t($key), "$lang: $key");
            }
            $i18n->setLocale('de');
            $ev = ['kind' => 'cancel_by', 'occurrence' => 'c@d', 'can_mark_done' => true];
            self::assertSame('Abhaken heißt: erledigt. Ob du gekündigt hast, trägst du in der App ein.', Todo::tick($ev, $i18n)['done_hint']);
            self::assertSame('Erledigt sich in der App, sobald die Daten passen.',
                Todo::tick(['kind' => 'reading_due', 'can_mark_done' => false], $i18n)['done_hint']);
            self::assertSame('Abhaken heißt: Nicht jetzt.', Todo::tick(['kind' => 'level_shift', 'can_mark_done' => true], $i18n)['done_hint']);
        } finally {
            @rmdir($tmp);
        }
    }
}
