<?php
declare(strict_types=1);

namespace Energietracker\Tests\Docs;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\CalendarService;
use Energietracker\Services\HomeAssistant\Todo;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B1, #83, #86) — Was die Doku über Kalender, Aufgabenlisten und das Abhaken aus Home Assistant sagt, hält
 * der Code (Lektion 31, 113): API-Referenz (`todo-done`, `calendar-json`) und Anleitung Home Assistant
 * (`ha-calendar-todo`, `ha-diagnostics`), DE und EN; Namen aus den Katalogen.
 */
#[CoversNothing]
final class HomeAssistantCalendarTodoDocsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private static function claim(string $file, string $name): string
    {
        $text = (string)file_get_contents(self::ROOT . '/' . $file);
        $from = strpos($text, "<!-- doc-claim: $name -->");
        self::assertNotFalse($from, "$file: $name");
        $to = strpos($text, '<!-- /doc-claim -->', $from);
        self::assertNotFalse($to, "$file: Ende von $name");
        return preg_replace('/\s+/u', ' ', substr($text, $from, $to - $from)) ?? '';
    }

    /** @return array<string,mixed> */
    private static function catalog(string $lang): array
    {
        return json_decode((string)file_get_contents(self::ROOT . "/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function t(string $lang, string $key): string
    {
        $v = self::catalog($lang);
        foreach (explode('.', $key) as $p) $v = $v[$p] ?? null;
        self::assertIsString($v, "$lang: $key");
        return $v;
    }

    public function testTickOffInTheApiReference(): void
    {
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $file) {
            $c = self::claim($file, 'todo-done');
            foreach (array_unique(array_merge(['done'], array_values(ActivityService::DONE_MEANS))) as $means) {
                self::assertStringContainsString("| `$means` |", $c, "$file: $means");
            }
            foreach (array_keys(ActivityService::DONE_MEANS) as $kind) self::assertStringContainsString("`$kind`", $c, "$file: $kind");
            foreach (['`read_todo`', 'errors.auth.readOnlyKey', 'errors.activity.eventNotFound', 'errors.activity.occurrenceChanged',
                      'errors.activity.notManual', 'errors.todo.occurrenceMissing', '`201`', '`200`', 'duplicate: true',
                      'POST /api/agenda/done', '`' . \Energietracker\Services\HomeAssistant\ReadMarker::UA_PREFIX . '…`'] as $want) {
                self::assertStringContainsString($want, $c, "$file: $want");
            }
            self::assertStringContainsString('todo_version: ' . Todo::VERSION, $c);
        }
    }

    public function testCalendarJsonInTheApiReference(): void
    {
        $default = (new \ReflectionMethod(CalendarService::class, 'json'))->getParameters()[1]->getDefaultValue();
        foreach (['docs/referenz/api.md' => ['auf „heute“ stehen (', '),'], 'docs/en/referenz/api.md' => ['on “today” (', ')']] as $file => [$open, $close]) {
            $c = self::claim($file, 'calendar-json');
            foreach (['calendar_version', 'events', 'payments', 'uid', 'kind', 'date', 'end', 'title', 'done', 'description', 'href',
                      'amount', 'assumed', 'utility', 'contract_id', 'name', 'payments_name', 'days', 'instance_id', 'generated_at',
                      'advance_due_day', CalendarService::PAYMENT_KIND] as $key) {
                self::assertStringContainsString("`$key", $c, "$file: $key");
            }
            self::assertStringContainsString('`calendar_version` (' . ($file === 'docs/referenz/api.md' ? 'heute' : 'today') . ' `' . CalendarService::VERSION . '`)', $c);
            self::assertStringContainsString("$default", $c, "$file: Vorgabe $default Tage");
            self::assertStringContainsString('730', $c);
            // die Hinweise auf „heute“: jede Art aus UNDATED_KINDS, dazu die fällige Ablesung und Rechte ohne Frist
            $at = strpos($c, $open);
            self::assertNotFalse($at, $file);
            $list = substr($c, $at + strlen($open), strpos($c, $close, $at + strlen($open)) - $at - strlen($open));
            $items = preg_split('/, | (und|and) /u', $list) ?: [];
            self::assertCount(count(AgendaService::UNDATED_KINDS) + 2, $items, "$file: $list");
        }
    }

    /**
     * Die Oberfläche hält, was die Doku sagt: Der Bereich „Lesen und abhaken“ ist wählbar und benannt, der Fälligkeitstag
     * steht immer da (bei „tagesanteilig“ für die Abschläge im Kalender), die Einstellungsreferenz sagt es.
     */
    public function testTheSurfaceOffersTheScopeAndAlwaysShowsTheDueDay(): void
    {
        $access = (string)file_get_contents(self::ROOT . '/public/js/views/settings-access.js');
        self::assertStringContainsString('<option value="read_todo">${t(\'settings.security.scopeReadTodo\')}</option>', $access);
        self::assertStringContainsString("read_todo: 'settings.security.scopeReadTodo'", $access);
        self::assertStringContainsString("['admin', 'inbox', 'read_todo'].includes(picked)", $access);
        $fields = (string)file_get_contents(self::ROOT . '/public/js/views/settings-fields.js');
        self::assertMatchesRegularExpression("/\\{ key: 'advance_due_day', step: '1' \\}/", $fields, 'ohne showIf');
        foreach (['de' => ['docs/referenz/einstellungen.md', 'immer sichtbar'], 'en' => ['docs/en/referenz/einstellungen.md', 'always shown']] as $lang => [$file, $want]) {
            $row = array_values(array_filter(explode("\n", (string)file_get_contents(self::ROOT . "/$file")), fn($l) => str_starts_with($l, '| `advance_due_day` |')));
            self::assertCount(1, $row, $file);
            self::assertStringContainsString($want, $row[0], $file);
            self::assertStringContainsString('`GET /api/calendar`', $row[0], $file);
            self::assertStringContainsString('Home Assistant', self::t($lang, 'settings.field.advance_due_day.hint'), "$lang: Hinweis am Feld");
        }
    }

    public function testTheGuideUsesTheNamesOfTheApp(): void
    {
        $default = (new \ReflectionMethod(CalendarService::class, 'json'))->getParameters()[1]->getDefaultValue();
        foreach (['de' => 'docs/anleitungen/home-assistant.md', 'en' => 'docs/en/anleitungen/home-assistant.md'] as $lang => $file) {
            $c = self::claim($file, 'ha-calendar-todo');
            $scope = trim((string)preg_replace('/\s*\(Home Assistant\)$/u', '', self::t($lang, 'settings.security.scopeReadTodo')));
            self::assertStringContainsString($lang === 'de' ? "„{$scope}“" : "“{$scope}”", $c, "$file: Bereich");
            self::assertStringContainsString(self::t($lang, 'nav.todo') . ' → ' . self::t($lang, 'nav.activity'), $c, "$file: Verlauf");
            self::assertStringContainsString(self::t($lang, 'household.utilities.tab') . ' → ' . self::t($lang, 'settings.group.advance.title'), $c);
            self::assertStringContainsStringIgnoringCase(self::t($lang, 'settings.field.advance_due_day.label'), $c);
            self::assertStringContainsString("$default", $c);
            foreach (['nav.connections', 'connections.keys.title', 'settings.security.keysTitle'] as $k) {
                self::assertStringContainsString(self::t($lang, $k), $c, "$file: $k");
            }
            $d = self::claim($file, 'ha-diagnostics');
            foreach (['`<text>`', '`<number>`', '3.9.0', '3.15.0'] as $want) self::assertStringContainsString($want, $d, "$file: $want");
        }
    }
}
