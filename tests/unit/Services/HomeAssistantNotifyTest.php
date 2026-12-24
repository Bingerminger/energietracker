<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\HomeAssistant\NotifyConfig;
use Energietracker\Services\HomeAssistant\NotifyTransport;
use Energietracker\Services\HomeAssistant\Todo;
use Energietracker\Services\HomeAssistantNotifyService;
use Energietracker\Services\InstanceService;
use Energietracker\Support\LocalizedException;
use Energietracker\Tests\Support\FakeHomeAssistant;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.9.0 (F1033, GitHub #36) — Benachrichtigungen an Home Assistant: Ziel,
 * Form der Nachricht je Weg, jede Nachricht nur einmal, Zeitpunkt, Sprache,
 * Geheimnisse. Die Quellen (Agenda, Empfehlungen, Posteingang) und die Uhr
 * sind eingespeist; der Transport zeichnet auf (am Ende einmal über echtes
 * HTTP gegen das nachgebaute Home Assistant auf eigenem Port).
 */
#[CoversClass(HomeAssistantNotifyService::class)]
#[CoversClass(NotifyConfig::class)]
#[CoversClass(NotifyTransport::class)]
#[CoversClass(Todo::class)]
final class HomeAssistantNotifyTest extends ServiceTestCase
{
    /** @var list<array{url:string, body:mixed, headers:list<string>, ip:?string}> */
    private array $calls = [];
    /** @var list<array{ok:bool, http_code:?int, error_code:?string}> */
    private array $answers = [];
    private array $events = [];
    private array $recs = [];
    private array $docs = [];
    private int $now;
    private ?string $supervisor = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = mktime(9, 30, 0, 3, 10, 2026);
    }

    private function transport(?callable $send = null): NotifyTransport
    {
        return new NotifyTransport($send ?? function (string $url, string $json, array $headers, int $timeout, ?string $ip): array {
            $this->calls[] = ['url' => $url, 'body' => json_decode($json, true), 'headers' => $headers, 'ip' => $ip];
            return array_shift($this->answers) ?? ['ok' => true, 'http_code' => 200, 'error_code' => null];
        }, fn(string $h): array => ['supervisor' => ['172.30.32.2'], 'homeassistant.local' => ['192.168.178.10'],
            'ha.example.org' => ['93.184.216.34'], 'meta.example' => ['169.254.169.254']][$h] ?? []);
    }

    private function config(): NotifyConfig
    {
        return new NotifyConfig($this->settings, $this->store, fn(string $k) => $k === 'SUPERVISOR_TOKEN' ? ($this->supervisor ?? false) : false);
    }

    private function service(?NotifyTransport $transport = null): HomeAssistantNotifyService
    {
        return new HomeAssistantNotifyService($this->config(), $transport ?? $this->transport(), $this->store, $this->i18n,
            new InstanceService($this->store), fn(int $days, string $today): array => $this->events,
            fn(): array => $this->recs, fn(): array => $this->docs, fn(): int => $this->now);
    }

    private function today(int $offset = 0): string
    {
        return date('Y-m-d', $this->now + $offset * 86400);
    }

    private function event(string $kind, string $uid, int $dayOffset = 0, string $severity = 'due', string $title = ''): array
    {
        $date = $this->today($dayOffset);
        return ['uid' => $uid, 'kind' => $kind, 'date' => $date, 'title' => $title !== '' ? $title : "Titel $uid",
                'severity' => $severity, 'due_now' => true, 'done' => null, 'occurrence' => "$uid@$date", 'href' => '#/'];
    }

    private function webhook(HomeAssistantNotifyService $s, array $extra = []): void
    {
        $s->update(['target' => 'webhook', 'url' => 'http://homeassistant.local:8123', 'webhook_id' => 'Energietracker-Hook_42', 'enabled' => true] + $extra);
    }

    private function key(callable $fn): string
    {
        try { $fn(); } catch (LocalizedException $e) { return $e->key; }
        self::fail('LocalizedException erwartet');
    }

    // ── Ziel ──────────────────────────────────────────────────────────

    public function testOffMeansNoConnection(): void
    {
        $this->events = [$this->event('reading_due', 'reading-strom-m1')];
        $s = $this->service();
        self::assertFalse($s->config()->enabled(), 'Opt-in: aus nach dem Update');
        self::assertFalse($s->due($this->now));
        self::assertSame(['documents' => null, 'daily' => null], $s->tick());
        self::assertSame([], $this->calls);
        // ohne Ziel lässt es sich nicht einschalten
        self::assertSame('errors.haNotify.incomplete', $this->key(fn() => $s->update(['enabled' => true, 'target' => 'webhook', 'url' => 'http://homeassistant.local:8123'])));
        self::assertFalse((bool)$this->settings->get('ha_notify_enabled'), 'nichts geschrieben');
    }

    public function testInTheAppTheSupervisorNeedsNoFurtherSetup(): void
    {
        self::assertSame('errors.haNotify.incomplete', $this->key(fn() => $this->service()->update(['enabled' => true])),
            'ohne SUPERVISOR_TOKEN (Docker, NAS) geht der Weg über den Supervisor nicht');
        $this->supervisor = 'sv-token-abcdef';
        $s = $this->service();
        $s->update(['enabled' => true]);
        self::assertSame('supervisor', $s->config()->target(), 'Standardziel');
        $this->events = [$this->event('reading_due', 'reading-strom-m1', 0, 'due', 'Strom: Zählerstand ablesen (Haus)')];
        $s->tick();
        self::assertCount(1, $this->calls);
        $c = $this->calls[0];
        self::assertSame('http://supervisor/core/api/services/persistent_notification/create', $c['url']);
        self::assertSame('172.30.32.2', $c['ip'], 'verbunden wird mit der geprüften Adresse');
        self::assertContains('Authorization: Bearer sv-token-abcdef', $c['headers']);
        self::assertSame('Energietracker: Zu tun', $c['body']['title']);
        self::assertSame("Strom: Zählerstand ablesen (Haus)\nHeute fällig.", $c['body']['message']);
        self::assertMatchesRegularExpression('/^energietracker_[0-9a-f]{16}$/', $c['body']['notification_id'], 'dieselbe Meldung überschreibt sich');
        self::assertStringNotContainsString('sv-token', json_encode($s->status()), 'der Token des Supervisors bleibt im Prozess');
    }

    public function testTheWebhookGetsTheWholeMessageAndNoToken(): void
    {
        $s = $this->service();
        $this->webhook($s);
        $this->events = [$this->event('cancel_by', 'cancel_by-c1', 9, 'urgent', 'Strom: letzter Tag für die Kündigung (Testwerk)')];
        $s->tick();
        self::assertCount(1, $this->calls);
        $c = $this->calls[0];
        self::assertSame('http://homeassistant.local:8123/api/webhook/Energietracker-Hook_42', $c['url']);
        self::assertSame([], $c['headers'], 'der Webhook braucht keinen Token');
        self::assertSame('192.168.178.10', $c['ip']);
        foreach (['source', 'event', 'kind', 'key', 'title', 'message', 'date', 'severity', 'language', 'instance_id', 'sent_at'] as $k) {
            self::assertArrayHasKey($k, $c['body'], $k);
        }
        self::assertSame(['energietracker', 'deadline', 'cancel_by', 'urgent', 'de'],
            [$c['body']['source'], $c['body']['event'], $c['body']['kind'], $c['body']['severity'], $c['body']['language']]);
        self::assertSame("Strom: letzter Tag für die Kündigung (Testwerk)\nFällig am " . date('d.m.Y', $this->now + 9 * 86400) . '.', $c['body']['message']);
    }

    /**
     * v3.12.0 — ein Rechte-Hinweis nennt sein Ziel in der App: `href` (Webhook, Sprungmarke auf die Empfehlung),
     * dazu ein Satz im Text. Einen Link zum Anklicken gibt es nicht, weil die App ihre Adresse nicht kennt.
     */
    public function testARightsNotePointsToItsRecommendation(): void
    {
        $s = $this->service();
        $this->webhook($s);
        $id = 'rights-bonus_missing-0123456789ab';
        $rights = fn(string $uid) => ['href' => '#/todo?art=rec&rec=' . $uid, 'ref' => ['recommendation_id' => $uid]] + $this->event('rights', $uid, 0, 'due', 'Bonus nicht gutgeschrieben');
        $hidden = ['href' => '#/bill-check?utility=strom', 'ref' => []] + $this->event('rights', 'rights-bill_late-0123456789ab', 0, 'due', 'Rechnung kam spät');
        $this->events = [$rights($id), $hidden, $this->event('cancel_by', 'cancel_by-c1', 0, 'due', 'Kündigung')];
        $s->tick();
        $bodies = array_column($this->calls, 'body');
        self::assertCount(3, $bodies);
        $of = function (string $start) use ($bodies): array {
            foreach ($bodies as $b) if (str_starts_with($b['message'], $start)) return $b;
            self::fail("keine Nachricht „{$start}“");
        };
        self::assertSame('#/todo?art=rec&rec=' . $id, $of('Bonus')['href']);
        self::assertSame("Bonus nicht gutgeschrieben\nHeute fällig.\nMehr dazu in der App unter „Empfehlungen“.", $of('Bonus')['message']);
        self::assertArrayNotHasKey('href', $of('Rechnung'), 'ausgeblendet: keine Empfehlung, kein Sprung');
        self::assertArrayNotHasKey('href', $of('Kündigung'), 'andere Arten bleiben, wie sie waren');
        self::assertStringNotContainsString('Empfehlungen', $of('Kündigung')['message']);

        // notify.*: nur Titel und Text (das Schema lässt nichts anderes zu), der Satz bleibt
        $this->calls = [];
        $this->now += 86400;   // die tägliche Prüfung lief heute schon
        $s2 = $this->service();
        $s2->update(['target' => 'token', 'url' => 'http://homeassistant.local:8123/', 'token' => str_repeat('t', 40), 'service' => 'notify.mobile_app_pixel', 'enabled' => true]);
        $this->events = [$rights('rights-bonus_missing-ba9876543210')];
        $s2->tick();
        self::assertSame(['title', 'message'], array_keys($this->calls[0]['body']));
        self::assertStringContainsString('Empfehlungen', $this->calls[0]['body']['message']);
    }

    public function testATokenAndANotifyServiceForThePhone(): void
    {
        $s = $this->service();
        $s->update(['target' => 'token', 'url' => 'http://homeassistant.local:8123/', 'token' => 'Bearer ' . str_repeat('t', 40),
                    'service' => 'notify.mobile_app_pixel', 'enabled' => true]);
        self::assertSame('http://homeassistant.local:8123', $s->config()->url(), 'Schrägstrich am Ende weg');
        $this->events = [$this->event('reminder', 'reminder-r1', -2, 'overdue', 'Rauchmelder prüfen')];
        $s->tick();
        $c = $this->calls[0];
        self::assertSame('http://homeassistant.local:8123/api/services/notify/mobile_app_pixel', $c['url']);
        self::assertContains('Authorization: Bearer ' . str_repeat('t', 40), $c['headers'], '„Bearer“ beim Einfügen mitkopiert: nur einmal');
        self::assertSame(['title', 'message'], array_keys($c['body']), 'notify.*: title und message, keine notification_id');
        self::assertSame('Energietracker: Termin', $c['body']['title']);
        self::assertSame("Rauchmelder prüfen\nÜberfällig seit " . date('d.m.Y', $this->now - 2 * 86400) . '.', $c['body']['message']);
    }

    // ── jede Nachricht nur einmal ─────────────────────────────────────

    public function testEveryMessageOnlyOnce(): void
    {
        $s = $this->service();
        $this->webhook($s);
        $this->events = [$this->event('reading_due', 'reading-gas-m1'), $this->event('cancel_by', 'cancel_by-c1', 20)];
        $s->tick();
        self::assertCount(2, $this->calls);
        self::assertFalse($s->due($this->now + 60), 'heute schon geprüft');
        $s->tick($this->now + 60);
        self::assertCount(2, $this->calls);

        $this->now += 86400;   // nächster Tag, dieselben Vorkommen
        $this->events = [$this->event('reading_due', 'reading-gas-m1', -1), $this->event('cancel_by', 'cancel_by-c1', 19)];
        self::assertTrue($s->due());
        $s->tick();
        self::assertCount(2, $this->calls, 'dasselbe Vorkommen kommt nicht noch einmal');

        $this->now += 86400;   // die Frist wird dringend, ein neuer Termin kommt dazu
        $this->events = [$this->event('reading_due', 'reading-gas-m1', -2), $this->event('cancel_by', 'cancel_by-c1', 18, 'urgent'),
                         $this->event('reminder', 'reminder-r9')];
        $s->tick();
        self::assertCount(4, $this->calls, 'eine verschärfte Stufe und ein neuer Termin sind neue Nachrichten');
        self::assertSame(['cancel_by', 'reminder'], array_map(fn($c) => $c['body']['kind'], array_slice($this->calls, 2)));
        self::assertGreaterThanOrEqual(4, $s->status()['sent_count']);
    }

    public function testANewKindInToDoCountsWithoutASpecialCase(): void
    {
        // etwa „Heizgrenze anpassen“ (Paket heizgrenze): eine Art, die dieser Dienst nicht kennt
        $this->events = [$this->event('reading_due', 'reading-strom-m1'), $this->event('heat_limit_review', 'heat_limit_review-gas-m1', 0, 'due', 'Gas: Heizgrenze anpassen')];
        $todo = Todo::summary($this->events);
        self::assertSame(2, $todo['count']);
        self::assertContains('heat_limit_review', array_column($todo['items'], 'kind'));
        $s = $this->service();
        $this->webhook($s);
        $s->tick();
        // gleiche Stufe, gleiches Datum: nach Art sortiert
        self::assertSame(['heat_limit_review', 'reading_due'], array_map(fn($c) => $c['body']['kind'], $this->calls));
        self::assertSame('deadline', $this->calls[0]['body']['event'], 'neue Arten laufen unter „Fristen und weitere Punkte“');
        self::assertSame("Gas: Heizgrenze anpassen\nHeute fällig.", $this->calls[0]['body']['message']);
    }

    public function testTheSelectionDecidesWhatIsSent(): void
    {
        $s = $this->service();
        $this->webhook($s, ['events' => ['reminder']]);
        $this->events = [$this->event('reminder', 'reminder-r1'), $this->event('reading_due', 'reading-strom-m1')];
        $this->recs = [['id' => 'r4_x', 'severity' => 'warning', 'category' => 'anomalie', 'title' => 'Ungewöhnlich hoch', 'detail' => '…']];
        $s->tick();
        self::assertSame(['reminder'], array_map(fn($c) => $c['body']['kind'], $this->calls));
    }

    public function testWarningsAreWarningsAndUrgentOnesThatAreNotAlreadyInToDo(): void
    {
        $s = $this->service();
        $this->webhook($s, ['events' => ['warning']]);
        $this->recs = [
            ['id' => 'r1_a', 'severity' => 'info', 'category' => 'effizienz', 'title' => 'Info', 'detail' => ''],
            ['id' => 'r4_b', 'severity' => 'warning', 'category' => 'anomalie', 'title' => 'Strom im Februar 40 % über der Erwartung', 'detail' => 'Kein Wetter erklärt das.'],
            ['id' => 'r6_c', 'severity' => 'urgent', 'category' => 'vertrag', 'title' => 'Frist', 'detail' => ''],
            ['id' => 'r5_d', 'severity' => 'urgent', 'category' => 'bestand', 'title' => 'Tank', 'detail' => ''],
            ['id' => 'r2_e', 'severity' => 'urgent', 'category' => 'trend', 'title' => 'Trend', 'detail' => 'Seit drei Jahren mehr.'],
            // v3.11.0 (F1035) — Rechte als Kunde: steht als Art `rights` in „Zu tun“
            ['id' => 'rights-bonus_missing-0123456789ab', 'severity' => 'warning', 'category' => 'recht', 'title' => 'Bonus', 'detail' => ''],
        ];
        $s->tick();
        self::assertSame(['anomalie', 'trend'], array_map(fn($c) => $c['body']['kind'], $this->calls),
            'Vertrag, Bestand und Rechte stehen schon als Punkt in „Zu tun“');
        self::assertSame("Strom im Februar 40 % über der Erwartung\nKein Wetter erklärt das.", $this->calls[0]['body']['message']);
        self::assertSame('Energietracker: Warnung', $this->calls[0]['body']['title']);
    }

    // ── wann ─────────────────────────────────────────────────────────

    public function testTheDailyCheckWaitsForTheHour(): void
    {
        $s = $this->service();
        $this->webhook($s, ['hour' => 10]);
        $this->events = [$this->event('reading_due', 'reading-strom-m1')];
        self::assertFalse($s->due(), '09:30 vor 10 Uhr');
        $s->tick();
        self::assertSame([], $this->calls);
        $this->now = mktime(10, 0, 0, 3, 10, 2026);
        self::assertTrue($s->due());
        $s->tick();
        self::assertCount(1, $this->calls);
    }

    public function testAtMostFiveMessagesPerRunTheRestInOne(): void
    {
        $s = $this->service();
        $this->webhook($s);
        for ($i = 1; $i <= 8; $i++) $this->events[] = $this->event('reading_due', "reading-strom-m$i", 0, 'due', "Zähler $i");
        $r = $s->tick();
        self::assertCount(HomeAssistantNotifyService::MAX_PER_RUN, $this->calls);
        self::assertSame(['sent' => 8, 'messages' => 5], $r['daily']);
        $more = $this->calls[4]['body'];
        self::assertSame('more', $more['event']);
        self::assertStringStartsWith("Dazu 4 weitere Punkte:\n• Zähler 5\n• Zähler 6", $more['message']);
        self::assertCount(4, $more['items']);
        $this->now += 86400;
        $s->tick();
        self::assertCount(5, $this->calls, 'die zusammengefassten zählen als gesendet');
    }

    public function testAFailureIsRetriedLaterNotWithEveryRequest(): void
    {
        $s = $this->service();
        $this->webhook($s);
        $this->events = [$this->event('reading_due', 'reading-strom-m1'), $this->event('reading_due', 'reading-gas-m1')];
        $this->answers = [['ok' => false, 'http_code' => 404, 'error_code' => 'http']];
        $r = $s->tick();
        self::assertSame(['sent' => 0, 'error' => 'http'], $r['daily']);
        self::assertCount(1, $this->calls, 'nach dem ersten Fehler hört der Lauf auf');
        $last = $s->status()['last'];
        self::assertSame([false, 404, 'http'], [$last['ok'], $last['status'], $last['error']]);
        self::assertFalse($s->due($this->now + 60), 'nicht bei jeder Anfrage erneut');
        $s->tick($this->now + 60);
        self::assertCount(1, $this->calls);
        $this->now += HomeAssistantNotifyService::RETRY_S + 1;
        $s->tick();
        self::assertCount(3, $this->calls, 'später am Tag kommt alles');
    }

    // ── Sprache ──────────────────────────────────────────────────────

    public function testMessagesUseTheLanguageOfTheInstallation(): void
    {
        $this->settings->set(['language' => 'en']);
        $this->i18n->setLocale('de');   // das Gerät, dessen Anfrage die Prüfung auslöst
        $s = $this->service();
        $this->webhook($s);
        $this->events = [$this->event('reading_due', 'reading-strom-m1', 0, 'due', 'Electricity: take a meter reading (House)')];
        $s->tick();
        self::assertSame('Energietracker: to do', $this->calls[0]['body']['title']);
        self::assertSame("Electricity: take a meter reading (House)\nDue today.", $this->calls[0]['body']['message']);
        self::assertSame('en', $this->calls[0]['body']['language']);
        self::assertSame('de', $this->i18n->locale(), 'danach wieder die Sprache der Anfrage');
        $t = $s->sendTest();
        self::assertTrue($t['ok']);
        self::assertSame('Energietracker: test message', $this->calls[1]['body']['title']);
    }

    // ── Dokumente ────────────────────────────────────────────────────

    public function testNewDocumentsOnceAndABatchInOneMessage(): void
    {
        $this->docs = [['id' => 'inb_old', 'name' => 'Alt.pdf', 'created_at' => date('c', $this->now - 3600)]];
        $s = $this->service();
        $this->webhook($s, ['events' => ['document']]);
        $this->now += 5;
        $this->docs[] = ['id' => 'inb_a', 'name' => 'Jahresrechnung Gas.pdf', 'created_at' => date('c', $this->now)];
        $s->documentArrived(end($this->docs));
        self::assertTrue($s->due());
        $s->tick();
        self::assertCount(1, $this->calls);
        self::assertSame('Neues Dokument im Posteingang: Jahresrechnung Gas.pdf', $this->calls[0]['body']['message'], 'der alte Bestand meldet sich nicht');
        self::assertSame('document', $this->calls[0]['body']['event']);

        // ein Stapel: zwei weitere kurz danach
        foreach (['inb_b' => 'Abschlag.pdf', 'inb_c' => 'Preisänderung.pdf'] as $id => $name) {
            $this->now += 10;
            $this->docs[] = ['id' => $id, 'name' => $name, 'created_at' => date('c', $this->now)];
            $s->documentArrived(end($this->docs));
            $s->tick();
        }
        self::assertCount(1, $this->calls, 'innerhalb einer Minute gesammelt');
        self::assertTrue($s->due($this->now + 61), 'gesammelte Dokumente warten auf die nächste Anfrage');
        $this->now += 61;
        $s->tick();
        self::assertCount(2, $this->calls);
        self::assertSame('2 neue Dokumente im Posteingang: Abschlag.pdf, Preisänderung.pdf', $this->calls[1]['body']['message']);
        self::assertSame(['inb_b', 'inb_c'], array_column($this->calls[1]['body']['items'], 'id'));
        $this->now += 120;
        $s->tick();
        self::assertCount(2, $this->calls, 'jedes Dokument nur einmal');
        self::assertFalse($s->due());
    }

    /**
     * v3.15.0 (#104, W2-92) — Posteingang ausgeblendet: keine Meldung „neues Dokument“; wieder eingeblendet nennt die
     * nächste Meldung (beim nächsten Dokument) auch die Dokumente aus der Zwischenzeit, den alten Bestand nicht.
     */
    public function testAHiddenInboxHoldsDocumentsAndTheNextMessageNamesThem(): void
    {
        $this->docs = [['id' => 'inb_old', 'name' => 'Alt.pdf', 'created_at' => date('c', $this->now - 3600)]];
        $s = $this->service();
        $this->webhook($s, ['events' => ['document']]);
        $this->settings->set(['inbox_hidden' => true]);
        $this->now += 5;
        $this->docs[] = ['id' => 'inb_x', 'name' => 'Zwischenzeit.pdf', 'created_at' => date('c', $this->now)];
        $s->documentArrived(end($this->docs));
        self::assertFalse($s->due(), 'ausgeblendet: nichts zu tun');
        $s->tick();
        self::assertSame([], $this->calls, 'ausgeblendet: keine Meldung');

        $this->settings->set(['inbox_hidden' => false]);
        $this->now += 120;
        $s = $this->service();
        self::assertFalse($s->due(), 'Einblenden allein meldet nichts');
        $this->docs[] = ['id' => 'inb_y', 'name' => 'Danach.pdf', 'created_at' => date('c', $this->now)];
        $s->documentArrived(end($this->docs));
        $s->tick();
        self::assertCount(1, $this->calls);
        self::assertSame(['inb_x', 'inb_y'], array_column($this->calls[0]['body']['items'], 'id'),
            'das Dokument aus der Zwischenzeit kommt mit, der alte Bestand nicht');
    }

    // ── Geheimnisse ──────────────────────────────────────────────────

    public function testSecretsNeverReachTheBrowserTheSettingsOrTheBackup(): void
    {
        $s = $this->service();
        $webhook = 'Geheim-Webhook_' . bin2hex(random_bytes(6));
        $token = 'eyJ' . bin2hex(random_bytes(20));
        $s->update(['target' => 'token', 'url' => 'http://homeassistant.local:8123', 'webhook_id' => $webhook, 'token' => $token, 'enabled' => true]);
        $status = json_encode($s->status());
        self::assertStringNotContainsString($webhook, $status);
        self::assertStringNotContainsString($token, $status);
        self::assertTrue($s->status()['has_webhook']);
        self::assertTrue($s->status()['has_token']);
        self::assertStringNotContainsString($token, json_encode($this->settings->all()), 'nicht in settings.json / GET /api/settings');
        $backup = json_encode((new BackupService($this->store, $this->i18n))->export());
        self::assertStringNotContainsString($token, $backup, 'nicht im Backup');
        self::assertStringNotContainsString($webhook, $backup, 'nicht im Backup');
        self::assertStringContainsString('"ha_notify_target":"token"', $backup, 'die Einstellungen ohne Geheimnis schon');
        self::assertSame('0600', substr(sprintf('%o', fileperms($this->store->path(NotifyConfig::SECRET_FILE))), -4));
        // ein leeres Feld lässt das gespeicherte stehen, löschen geht ausdrücklich
        $s->update(['token' => '', 'webhook_id' => '']);
        self::assertTrue($s->status()['has_token']);
        $s->update(['clear_webhook' => true]);
        self::assertFalse($s->status()['has_webhook']);
        self::assertTrue($s->status()['has_token']);
        $s->update(['enabled' => false, 'clear_token' => true]);
        self::assertFalse($this->store->exists(NotifyConfig::SECRET_FILE), 'ohne Geheimnisse keine Datei');
    }

    /**
     * Entscheidung: Das Protokoll der gesendeten Nachrichten gehört nicht ins
     * Backup. Ein Import ersetzt nur die Töpfe des Backups; das Protokoll
     * bleibt stehen, nach einer Wiederherstellung kommt nichts doppelt.
     */
    public function testTheSentLogStaysOutOfTheBackupAndSurvivesARestore(): void
    {
        $s = $this->service();
        $this->webhook($s);
        $this->events = [$this->event('reading_due', 'reading-strom-m1')];
        $s->tick();
        self::assertCount(1, $this->calls);
        $backups = new BackupService($this->store, $this->i18n);
        $export = $backups->export();
        self::assertStringNotContainsString('todo:reading-strom-m1', json_encode($export), 'kein gesendeter Schlüssel im Backup');
        $backups->import($export, false, true);
        self::assertTrue($this->store->exists(HomeAssistantNotifyService::LOG_FILE), 'das Protokoll bleibt beim Einspielen stehen');
        $this->now += 86400;
        $s->tick();
        self::assertCount(1, $this->calls, 'nach der Wiederherstellung nichts doppelt');
    }

    public function testInvalidInputIsRejectedBeforeAnythingIsWritten(): void
    {
        $s = $this->service();
        $before = $this->settings->all();
        foreach ([
            ['url' => 'http://homeassistant.local:8123/api'],          // nur die Adresse
            ['url' => 'ftp://homeassistant.local'],
            ['service' => 'notify.send_message'],                        // braucht ein Ziel-Entity
            ['service' => 'shell_command.rm'],
            ['events' => ['spam']],
            ['hour' => 24],
            ['target' => 'mqtt'],
        ] as $in) {
            self::assertSame('errors.settings.valueInvalid', $this->key(fn() => $s->update($in)), json_encode($in));
        }
        self::assertSame('errors.haNotify.webhookFormat', $this->key(fn() => $s->update(['webhook_id' => 'kurz'])));
        self::assertSame('errors.haNotify.tokenFormat', $this->key(fn() => $s->update(['token' => 'zu kurz'])));
        self::assertSame($before, $this->settings->all());
        // eine ganze Webhook-Adresse wird auf die ID gekürzt
        self::assertSame('Abc_def-123456', NotifyConfig::webhookFrom('http://homeassistant.local:8123/api/webhook/Abc_def-123456'));
        // auch über PATCH /api/settings dieselbe Prüfung
        self::assertSame('errors.settings.valueInvalid', $this->key(fn() => $this->settings->set(['ha_notify_service' => 'script.anything'])));
    }

    public function testAPublicAddressOnlyWithHttpsAndNeverTheMetadataService(): void
    {
        $t = $this->transport();
        self::assertSame('insecure', $t->post('http://ha.example.org:8123/api/webhook/x', [])['error'], 'ein Token im Klartext durchs Internet');
        self::assertTrue($t->post('https://ha.example.org/api/webhook/x', [])['ok']);
        self::assertSame('address', $t->post('http://meta.example/latest', [])['error']);
        self::assertSame('address', $t->post('http://[fe80::1]/x', [])['error']);
        self::assertSame('dns', $t->post('http://unbekannt.invalid/x', [])['error']);
        self::assertSame('url', $t->post('http://user:pw@homeassistant.local/x', [])['error']);
        self::assertTrue($t->post('http://homeassistant.local:8123/api/webhook/x', [])['ok'], 'im Heimnetz auch http');
        self::assertCount(2, $this->calls, 'abgelehnte Adressen werden nie verbunden');
    }

    /**
     * v3.13.0 — Umleitung: nur Schema, Host und Port des Ziels (der Pfad trägt die
     * Webhook-ID), nie Benutzerdaten, nie etwas außer http(s) oder ein ungültiger Name;
     * derselbe Ursprung ist keine neue Adresse.
     */
    public function testARedirectNamesOnlyTheNewOrigin(): void
    {
        $from = 'http://homeassistant.local:8123/api/webhook/Geheim_12345678';
        foreach ([
            'http://homeassistant.local/api/webhook/Geheim_12345678'        => 'http://homeassistant.local',
            'https://homeassistant.local:443/api/webhook/Geheim_12345678?a=1' => 'https://homeassistant.local',
            'https://HomeAssistant.Local:8443/x#frag'                       => 'https://homeassistant.local:8443',
            'http://192.168.178.10:80/api'                                  => 'http://192.168.178.10',
            'http://[fd00::10]:8123/api'                                    => 'http://[fd00::10]:8123',
            'http://homeassistant.local:8123/anders'                        => null,   // derselbe Ursprung
            'HTTP://HOMEASSISTANT.LOCAL:8123/'                              => null,
            'http://user:pw@homeassistant.local/'                           => null,
            'ftp://homeassistant.local/'                                    => null,
            'javascript:alert(1)'                                           => null,
            'http://<b>x</b>/'                                              => null,
            '/api/webhook/x'                                                => null,
        ] as $to => $want) {
            self::assertSame($want, NotifyTransport::redirectOrigin($from, $to), $to);
        }
        self::assertNull(NotifyTransport::redirectOrigin('http://192.168.178.10/x', 'http://192.168.178.10:80/y'), 'Port 80 ist derselbe');
        // nie von https auf http raten (der Token ginge im Klartext); umgekehrt schon
        self::assertNull(NotifyTransport::redirectOrigin('https://homeassistant.local:8443/x', 'http://homeassistant.local/x'));
        self::assertSame('https://homeassistant.local', NotifyTransport::redirectOrigin('http://homeassistant.local:8123/x', 'https://homeassistant.local/x'));

        // im Transport: Umleitung mit Ziel → redirect + location; ohne brauchbares Ziel bleibt es bei http
        $this->answers = [
            ['ok' => false, 'http_code' => 307, 'error_code' => 'redirect', 'location' => 'http://homeassistant.local/api/webhook/x'],
            ['ok' => false, 'http_code' => 307, 'error_code' => 'redirect', 'location' => 'http://homeassistant.local:8123/api/webhook/y'],
            ['ok' => false, 'http_code' => 302, 'error_code' => 'redirect'],
        ];
        $t = $this->transport();
        self::assertSame(['ok' => false, 'status' => 307, 'error' => 'redirect', 'location' => 'http://homeassistant.local'],
            $t->post('http://homeassistant.local:8123/api/webhook/x', []));
        self::assertSame(['ok' => false, 'status' => 307, 'error' => 'http'], $t->post('http://homeassistant.local:8123/api/webhook/x', []));
        self::assertSame(['ok' => false, 'status' => 302, 'error' => 'http'], $t->post('http://homeassistant.local:8123/api/webhook/x', []));

        // die Karte nennt die Adresse in jeder Sprache (Fehlercode → settings.haNotify.error.<code>)
        $root = dirname(__DIR__, 3);
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $l) {
            $cat = json_decode((string)file_get_contents("$root/public/locales/$l.json"), true);
            self::assertStringContainsString('{location}', (string)($cat['settings']['haNotify']['error']['redirect'] ?? ''), "$l: Text für redirect");
        }
        self::assertStringContainsString('location: r.location', (string)file_get_contents("$root/public/js/components/ha-notify.js"), 'reasonText gibt location weiter');
        // die API-Referenz nennt den Fehlercode und das Feld (DE und EN)
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            $d = (string)preg_replace('/\s+/', ' ', (string)file_get_contents("$root/$rel"));
            self::assertMatchesRegularExpression('/`redirect`.{0,40}`noTransport`/', $d, "$rel: redirect in der Liste der Testnachricht");
            self::assertMatchesRegularExpression('/`redirect`[^.]*Home Assistant.{0,120}`location`/', $d, "$rel: was bei redirect in location steht");
        }
    }

    /**
     * v3.13.0 — Über echtes HTTP: Das nachgebaute Home Assistant leitet mit 307 auf
     * Port 80 um (wie Home Assistant OS 18.4). Die Testnachricht nennt die neue
     * Adresse, gefolgt wird nicht (genau eine Anfrage, der Token geht nirgends sonst
     * hin), die Webhook-ID steht weder im Ergebnis noch im Status. Der tägliche Lauf
     * merkt sich die Adresse für „Letzter Versuch gescheitert“. Das Ziel der
     * Umleitung liegt unter .invalid (löst nie auf): Kein echtes Gerät wird erreicht.
     */
    public function testARedirectIsNamedAndNotFollowed(): void
    {
        $ha = new FakeHomeAssistant();
        $to = 'http://homeassistant.invalid';
        try {
            $send = fn(string $url, string $json, array $headers, int $timeout, ?string $ip): array =>
                NotifyTransport::curlPost(str_replace('http://homeassistant.local:8123', $ha->base . '/umleitung', $url), $json, $headers, $timeout, '127.0.0.1');
            $s = $this->service($this->transport($send));
            $this->webhook($s);
            $r = $s->sendTest();
            self::assertSame(['ok' => false, 'status' => 307, 'error' => 'redirect', 'location' => $to, 'target' => 'webhook'], $r);
            self::assertCount(1, $ha->requests(), 'der Umleitung wird nicht gefolgt');
            self::assertSame('/umleitung/api/webhook/Energietracker-Hook_42', $ha->requests()[0]['path']);
            $status = $s->status();
            self::assertSame(['redirect', $to], [$status['last']['error'], $status['last']['location']]);
            self::assertStringNotContainsString('Energietracker-Hook_42', json_encode($r) . json_encode($status), 'die Webhook-ID bleibt auf dem Server');

            // Adresse und Token: dieselbe Meldung, der Token geht nur an die eingetragene Adresse
            $ha->reset();
            $s->update(['target' => 'token', 'token' => FakeHomeAssistant::TOKEN]);
            self::assertSame($to, $s->sendTest()['location']);
            self::assertCount(1, $ha->requests());
            self::assertSame('/umleitung/api/services/persistent_notification/create', $ha->requests()[0]['path']);

            // der tägliche Lauf: gescheitert, mit der Adresse im Protokoll
            $ha->reset();
            $this->events = [$this->event('reading_due', 'reading-strom-m1')];
            self::assertSame(['sent' => 0, 'error' => 'redirect'], $s->tick()['daily']);
            self::assertSame($to, $s->status()['last']['location']);
            self::assertCount(1, $ha->requests());
        } finally {
            $ha->stop();
        }
    }

    /**
     * v3.14.0 (Paket C6, E13) — „Neue Adresse übernehmen“: Die Karte trägt das Ziel der Umleitung über denselben Weg
     * ein wie die Adresse (update mit `url`) und testet neu. Vorher geht nichts an das Ziel: Weder der Status noch das
     * Speichern rufen den Transport auf. Erst der Test danach geht an die übernommene Adresse, genau einmal und mit
     * denselben Prüfungen wie eine eingetragene (aufgelöst, festgelegt).
     */
    public function testTakingOverTheNewAddressSendsNothingBeforeTheNextTest(): void
    {
        $hook = '/api/webhook/Energietracker-Hook_42';
        $this->answers = [['ok' => false, 'http_code' => 307, 'error_code' => 'redirect', 'location' => "http://homeassistant.local$hook"]];
        $s = $this->service();
        $this->webhook($s);
        self::assertSame('http://homeassistant.local', $s->sendTest()['location']);
        self::assertSame(["http://homeassistant.local:8123$hook"], array_column($this->calls, 'url'));

        $to = $s->status()['last']['location'];
        $s->update(['url' => $to]);
        self::assertCount(1, $this->calls, 'Status lesen und Adresse speichern schicken nichts');
        self::assertSame([$to, true], [$s->status()['url'], $s->status()['enabled']], 'nur die Adresse geändert, eingeschaltet bleibt es');

        self::assertTrue($s->sendTest()['ok']);
        self::assertSame(["http://homeassistant.local:8123$hook", "http://homeassistant.local$hook"], array_column($this->calls, 'url'));
        self::assertSame('192.168.178.10', $this->calls[1]['ip'], 'aufgelöst und festgelegt wie jede eingetragene Adresse');
        self::assertTrue($s->status()['last']['ok']);
    }

    // ── Zu tun ───────────────────────────────────────────────────────

    public function testToDoOrderAndNextItem(): void
    {
        $done = $this->event('reminder', 'reminder-done');
        $done['done'] = ['auto' => false];
        $later = $this->event('cancel_by', 'cancel_by-c1', 30, 'due');
        $later['due_now'] = false;
        $events = [$this->event('reading_due', 'reading-a', 0, 'due'), $this->event('cancel_by', 'cancel_by-c2', 12, 'urgent'),
                   $this->event('reminder', 'reminder-r1', -3, 'overdue'), $this->event('bill_expected', 'bill-x', -1, 'due'), $done, $later];
        $t = Todo::summary($events, 'et_0123456789abcdef');
        self::assertSame(4, $t['count'], 'Erledigtes und nicht Fälliges zählt nicht');
        self::assertSame(2, $t['overdue'], 'überfällig und dringend');
        self::assertSame(['reminder-r1', 'cancel_by-c2', 'bill-x', 'reading-a'], array_column($t['items'], 'uid'));
        self::assertSame('reminder-r1', $t['next']['uid']);
        self::assertSame(['uid', 'kind', 'title', 'date', 'severity', 'href'], array_keys($t['next']));
        self::assertNull(Todo::summary([])['next']);
        self::assertSame(0, Todo::summary([])['count']);
    }

    /**
     * v3.10.0 (#36) — Der Sensor zeigt auch das Kommende: `soon` zählt, was im
     * Vorlauf „bald fällig“ (hier 14 Tage) fällig wird, `next_upcoming` ist das
     * nächste noch nicht fällige Ereignis, auch jenseits des Vorlaufs. `count`
     * bleibt bei den fälligen Punkten (Automationen auf „> 0“ stimmen weiter).
     * Fester Stichtag 10.03.2026, Erwartungen von Hand.
     */
    public function testToDoAlsoShowsWhatIsComing(): void
    {
        $upcoming = function (string $kind, string $uid, int $days): array {
            $e = $this->event($kind, $uid, $days, 'upcoming');
            $e['due_now'] = false;
            return $e;
        };
        $doneLater = $upcoming('reminder', 'reminder-done', 1);
        $doneLater['done'] = ['auto' => false];
        $events = [
            $this->event('reading_due', 'reading-a', 0, 'due'),
            $upcoming('reminder', 'reminder-wartung', 2),        // „Heizung Wartung“ in zwei Tagen
            $upcoming('cancel_by', 'cancel_by-c1', 14),          // genau am Ende des Vorlaufs: zählt
            $upcoming('term_end', 'term_end-c1', 15),            // einen Tag danach: nicht mehr
            $upcoming('price_increase', 'price-x', 200),
            $doneLater,                                          // erledigt zählt nie
        ];
        $t = Todo::summary($events, 'et_0123456789abcdef', '2026-03-10', 14);
        self::assertSame(1, $t['count'], 'Zustand: nur das Fällige');
        self::assertSame(2, $t['soon'], 'in zwei Tagen und am 14. Tag');
        self::assertSame(['uid' => 'reminder-wartung', 'kind' => 'reminder', 'title' => 'Titel reminder-wartung',
            'date' => '2026-03-12', 'severity' => 'upcoming', 'href' => '#/'], $t['next_upcoming']);
        self::assertSame(3, Todo::summary($events, '', '2026-03-10', 30)['soon'], 'der Vorlauf kommt aus der Einstellung');
        self::assertSame(0, Todo::summary($events, '', '2026-03-10', 0)['soon']);
        // nur Fälliges oder gar nichts: kein nächster Termin
        self::assertNull(Todo::summary([$this->event('reading_due', 'reading-a', 0, 'due')], '', '2026-03-10')['next_upcoming']);
        self::assertSame([0, null], [Todo::summary([], '', '2026-03-10')['soon'], Todo::summary([], '', '2026-03-10')['next_upcoming']]);
        // gleiches Datum: nach Art, dann UID (stabil)
        $same = Todo::summary([$upcoming('term_end', 'z', 3), $upcoming('cancel_by', 'y', 3)], '', '2026-03-10');
        self::assertSame('y', $same['next_upcoming']['uid']);
    }

    // ── über echtes HTTP ─────────────────────────────────────────────

    public function testOverHttpToTheFakeHomeAssistant(): void
    {
        $ha = new FakeHomeAssistant();
        try {
            // der Weg über den Supervisor, umgeleitet auf das nachgebaute Home Assistant
            $send = fn(string $url, string $json, array $headers, int $timeout, ?string $ip): array =>
                NotifyTransport::curlPost(str_replace('http://supervisor', $ha->base, $url), $json, $headers, $timeout, '127.0.0.1');
            $this->supervisor = FakeHomeAssistant::TOKEN;
            $r = $this->service($this->transport($send))->sendTest();
            self::assertSame(['ok' => true, 'status' => 200, 'error' => null, 'target' => 'supervisor'], $r);
            $req = $ha->requests()[0];
            self::assertSame('/core/api/services/persistent_notification/create', $req['path']);
            self::assertSame('Bearer ' . FakeHomeAssistant::TOKEN, $req['headers']['authorization']);
            self::assertSame('application/json', $req['headers']['content-type']);
            self::assertSame('Energietracker: Testnachricht', $req['body']['title']);
            // falscher Token: 401 kommt als Fehler an, nicht als Erfolg
            $this->supervisor = 'falsch-' . str_repeat('x', 20);
            $r = $this->service($this->transport($send))->sendTest();
            self::assertSame(['ok' => false, 'status' => 401, 'error' => 'http'], array_intersect_key($r, ['ok' => 1, 'status' => 1, 'error' => 1]));
            // unbekannte Aktion: 400
            $this->supervisor = FakeHomeAssistant::TOKEN;
            $s = $this->service($this->transport($send));
            $s->update(['service' => 'notify.unbekannt']);
            self::assertSame(400, $s->sendTest()['status']);
        } finally {
            $ha->stop();
        }
    }
}
