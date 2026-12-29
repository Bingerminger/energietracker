<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AttachmentService;
use Energietracker\Services\BillService;
use Energietracker\Services\FeedInPayoutService;
use Energietracker\Services\Inbox\Applier;
use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\FeedInCredit;
use Energietracker\Services\Inbox\Gist;
use Energietracker\Services\Inbox\HouseholdDraft;
use Energietracker\Services\Inbox\InboxSchema;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\Inbox\ProviderRegistry;
use Energietracker\Services\InboxService;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\FeedInCreditFixture as F;
use Energietracker\Tests\Support\InboxFixture;
use Energietracker\Tests\Support\ReportFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (#82) — Gutschrift des Netzbetreibers im Posteingang (experimentell): Erkennung, Vorzeichen, Auszahlung an der
 * Saldo-Karte der Einspeisung. Erfundener Haushalt: Einspeisung seit 15.04.2026, Stand 0, am 01.10.2026 2.500 kWh,
 * Vergütung 7,94 ct/kWh, Abrechnungsjahr ab 01.01., heute 15.10.2026. Von Hand: Anspruch 2.500 × 0,0794 € = 198,50 €.
 */
#[CoversClass(FeedInCredit::class)]
final class InboxFeedInCreditTest extends ServiceTestCase
{
    use ReportFixture;

    private const TODAY = '2026-10-15';
    private string $pv = '';
    private FeedInPayoutService $payouts;
    private InboxService $inbox;
    private Proposals $proposals;

    protected function setUp(): void
    {
        parent::setUp();
        $meter = $this->meters->create('pv_einspeisung', ['name' => 'Einspeisung', 'serial' => F::METER, 'installed_on' => '2025-01-01', 'initial_counter' => 0.0]);
        $this->pv = (string)$meter['id'];
        $dev = $meter['devices'][0]['id'];
        $this->setReadings('pv_einspeisung', $this->pv, [['date' => '2026-04-15', 'counter' => 0.0, 'device_id' => $dev], ['date' => '2026-10-01', 'counter' => 2500.0, 'device_id' => $dev]]);
        $this->contracts->create('pv_einspeisung', ['meter_id' => $this->pv, 'provider' => 'Netz Musterstadt', 'tariff_name' => 'Einspeisevergütung',
            'start' => '2026-04-15', 'working_prices' => [['from' => '2026-04-15', 'ct_per_kwh' => 7.94]]]);
        // Zweirichtungszähler: der Stromzähler trägt dieselbe Nummer
        $strom = $this->store->read('strom/meters.json', []);
        $strom[0]['devices'][0]['serial'] = F::METER;
        $this->store->write('strom/meters.json', $strom);

        $activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $this->payouts = new FeedInPayoutService($this->store, $this->meters, $this->i18n);
        $this->payouts->attachActivity($activity);
        $this->consumption->attachFeedInPayouts($this->payouts);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $this->proposals = new Proposals($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings);
        $this->proposals->setToday(self::TODAY);
        $this->proposals->attachFeedInPayouts($this->payouts);
        $applier = new Applier($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n);
        $applier->attachFeedInPayouts($this->payouts);
        $this->inbox = new InboxService($this->store, $this->i18n, new AttachmentService($this->store, $this->settings, $this->i18n),
            new ProviderRegistry($this->settings, InboxFixture::provider('local')), $this->proposals, $applier);
        $this->inbox->attachActivity($activity);
        $this->inbox->attachGist(new Gist($this->meters, $this->contracts, $this->consumption, $bills, $this->readings));
    }

    private function read(array $pages, array $answer, string $tag = 'a'): string
    {
        $this->inbox->providers()->register(InboxFixture::provider('local', ['Musterstadt' => FeedInCredit::TYPE], [FeedInCredit::TYPE => $answer]));
        $id = (string)$this->inbox->upload(InboxFixture::pdf($tag), "$tag.pdf")['id'];
        $this->inbox->extract($id, $pages);
        return $id;
    }

    /** @return array{result: ?array, advances: ?array} */
    private function rows(string $id): array
    {
        $out = ['result' => null, 'advances' => null];
        foreach ($this->inbox->preview($id)['proposals'] as $p) {
            self::assertSame('feed_in_payout', $p['kind']);
            $out[$p['data']['part']] = $p;
        }
        return $out;
    }

    /** Laufende Zeile der Saldo-Karte. */
    private function card(): array
    {
        $rows = $this->consumption->contractStatus('pv_einspeisung', $this->meters->get('pv_einspeisung', $this->pv), self::TODAY)['contracts'];
        return array_values(array_filter($rows, fn($r) => !empty($r['is_current'])))[0];
    }

    private static function reasons(array $pv, string $field): array
    {
        return $pv['entry']['extraction']['fields'][$field]['reasons'];
    }

    // ── Aufbau 1: Tabelle mit Minus ──────────────────────────────────────

    public function testAPrintedMinusIsMoneyToTheHousehold(): void
    {
        $id = $this->read(F::signedTablePages(), F::signedTableAnswer());
        $pv = $this->inbox->preview($id);
        self::assertSame('feed_in_credit', $pv['entry']['type']);
        self::assertSame(0, $pv['entry']['extraction']['flags'], 'jeder Wert belegt: ' . json_encode(array_map(fn($f) => $f['reasons'], $pv['entry']['extraction']['fields'])));
        $val = fn(string $n) => $pv['entry']['extraction']['fields'][$n]['value'];
        self::assertEqualsWithDelta(386.04, $val('total_amount'), 1e-9);
        self::assertEqualsWithDelta(324.40, $val('amount_net'), 1e-9, 'auch mit nachgestelltem Minus');
        self::assertEqualsWithDelta(56.04, $val('result_amount'), 1e-9);

        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertSame('inbox.proposal.feedInPayout', $r['label_key']);
        self::assertSame(['meter_id' => $this->pv, 'date' => '2026-01-08', 'amount' => 56.04, 'period_from' => '2025-01-01', 'period_until' => '2025-12-31', 'part' => 'result'], $r['data'],
            'positiv: Geld an den Haushalt');
        self::assertSame(['date' => '2025-12-31', 'amount' => 330.0], array_intersect_key($a['data'], ['date' => 1, 'amount' => 1]));
        self::assertContains(['field' => 'vat_amount', 'reason' => 'vat_included'], $r['hints'], 'mit Umsatzsteuer: ein Hinweis, keine Marke');
        self::assertContains(['field' => 'document_date', 'reason' => 'date_from_document'], $r['hints']);
        self::assertNotContains('metering_fee_deducted', array_column($r['hints'], 'reason'), 'Abzug schon im Gesamtbetrag: nicht sicher zu erkennen, also kein Satz');
        self::assertArrayNotHasKey('metering_fee', $r['params']);
    }

    public function testAfterTakingOverBothTheYearShowsExactlyTheTotal(): void
    {
        $id = $this->read(F::signedTablePages(), F::signedTableAnswer());
        $res = $this->inbox->apply($id, array_column($this->inbox->preview($id)['proposals'], 'id'));
        self::assertSame([], $res['failed']);
        self::assertSame(['feed_in_payout', 'feed_in_payout'], array_column(array_column($res['applied'], 'ref'), 'type'));
        self::assertSame(['received' => 386.04, 'count' => 2], $this->payouts->receivedIn($this->pv, '2025-01-01', '2025-12-31', self::TODAY), '56,04 + 330,00 = Gesamtbetrag');
        self::assertSame(0.0, $this->card()['payouts']['received'], 'zählt für 2025, nicht für das laufende Abrechnungsjahr');
        $notes = array_column($this->payouts->list($this->pv), 'note');
        sort($notes);
        self::assertSame(['Abschläge laut Dokument „a.pdf“', 'Aus dem Dokument „a.pdf“ übernommen'], $notes);
        self::assertSame(['inbox', 'inbox'], array_column($this->payouts->list($this->pv), 'source'));
        // ein zweiter Blick: beides ist da, nichts lässt sich doppelt übernehmen
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertSame(['exists', 'exists'], [$r['status'], $a['status']]);
        self::assertNull($this->inbox->preview($id)['gist']['action'], 'jetzt ist nichts mehr zu tun');
        self::assertCount(2, $this->inbox->apply($id, [$r['id'], $a['id']])['skipped']);
        self::assertCount(2, $this->payouts->list($this->pv));
    }

    // ── Aufbau 2: Blöcke, ohne Steuer, Teilzeitraum ──────────────────────

    public function testTheBalanceCardCountsThePayoutWithTheRightSign(): void
    {
        $before = $this->card();
        self::assertEqualsWithDelta(198.50, $before['current_balance'], 0.005, 'von Hand: 2.500 kWh × 0,0794 €');
        $id = $this->read(F::blocksPages(), F::blocksAnswer());
        $pv = $this->inbox->preview($id);
        self::assertSame(0, $pv['entry']['extraction']['flags'], 'keine Steuer, eigener Block für die Messung: nichts ist markiert');
        self::assertEqualsWithDelta(198.50, $pv['entry']['extraction']['fields']['total_amount']['value'], 1e-9, 'der Gesamtbetrag bleibt, wie er gedruckt ist');
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertSame([24.22, 160.0], [$r['data']['amount'], $a['data']['amount']]);
        self::assertNotContains('vat_included', array_column($r['hints'], 'reason'), 'ohne Umsatzsteuer kein Hinweis');
        self::assertContains(['field' => 'metering_fee', 'reason' => 'metering_fee_deducted'], $r['hints'], 'der Abzug steht am Vorschlag');
        self::assertSame(14.28, $r['params']['metering_fee']);

        $this->inbox->apply($id, [$r['id'], $a['id']]);
        $after = $this->card();
        self::assertSame($before['current_balance'], $after['current_balance'], 'der Anspruch bleibt');
        self::assertSame($before['verdict'], $after['verdict']);
        self::assertSame(184.22, $after['payouts']['received'], 'von Hand: 24,22 + 160,00');
        self::assertSame($r['params']['metering_fee'], $after['payouts']['open'], 'von Hand: 198,50 − 184,22 = 14,28; genau das abgezogene Messentgelt');

        // die Korrektur: 182,62 − 14,28 − 184,22 = −15,88, Geld zurück an den Netzbetreiber
        $cid = $this->read(F::correctedPages(), F::correctedAnswer(), 'korrektur');
        ['result' => $r2, 'advances' => $a2] = $this->rows($cid);
        self::assertSame(['inbox.proposal.feedInReclaim', 'new', -15.88], [$r2['label_key'], $r2['status'], $r2['data']['amount']]);
        self::assertSame(15.88, $r2['params']['amount'], 'der Satz nennt die Richtung, der Betrag steht ohne Vorzeichen');
        $gist = $this->inbox->preview($cid)['gist'];
        foreach ([$r2['label_key'], $gist['key'], 'mcp.summary.kind.feed_in_payout', 'inbox.applyHintPayout', 'activity.changed.feedInReclaim'] as $k) {
            self::assertStringNotContainsStringIgnoringCase('auszahlung', $this->i18n->t($k), "$k: eine Rückforderung ist keine Auszahlung");
        }
        self::assertSame(['exists', ['received' => 184.22]], [$a2['status'], $a2['detail']], 'was schon gezahlt ist, ist schon erfasst');
        self::assertSame([], $this->inbox->preview($cid)['duplicates'], 'eine Korrektur ist kein Doppel');
        $this->inbox->apply($cid, [$r2['id']]);
        $log = $this->store->read('activity.json', []);
        $own = array_values(array_filter(is_array($log['entries'] ?? null) ? $log['entries'] : $log, fn($x) => ($x['subject']['kind'] ?? '') === 'feed_in_payout'));
        self::assertContains('activity.changed.feedInReclaim', array_column($own, 'title_key'), 'auch im Verlauf eine Rückforderung');
        self::assertCount(2, array_keys(array_column($own, 'title_key'), 'activity.changed.feedInPayout', true), 'die zwei Auszahlungen davor bleiben welche');
        $last = $this->card();
        self::assertSame(168.34, $last['payouts']['received'], 'von Hand: 184,22 − 15,88');
        self::assertSame(30.16, $last['payouts']['open'], 'von Hand: 198,50 − 168,34; eine Rückforderung erhöht das Offene');
        self::assertSame('exists', $this->rows($cid)['result']['status']);
    }

    /**
     * „Zu tun“ nennt für die Einspeisung nur die fällige Ablesung, der Jahresbericht führt die Art, aber weder Anspruch
     * noch Auszahlungen. Eine übernommene Gutschrift oder Rückforderung ändert dort nichts; es steht kein Betrag da, der ein
     * falsches Vorzeichen tragen könnte.
     */
    public function testToDoAndAnnualReportNameNoPayout(): void
    {
        $this->settings->set(['active_utilities' => ['gas', 'strom', 'wasser', 'pv_einspeisung']]);
        $x = $this->reportServices();
        $agenda = (new \ReflectionProperty($x['model'], 'agenda'))->getValue($x['model']);
        $see = fn(): array => [$agenda->events(90, self::TODAY), $x['model']->build(2026, ['today' => self::TODAY, 'billing' => true])];
        [$events, $report] = $see();
        // Anker: Beide Stellen kennen die Einspeisung wirklich (sonst wäre der Vergleich leer)
        self::assertContains('pv_einspeisung', array_map(fn($e) => $e['ref']['utility'] ?? null, $events['events'] ?? $events));
        self::assertContains('pv_einspeisung', array_column($report['utilities'], 'utility'));
        $before = json_encode([$events, $report]);
        foreach ([[F::blocksPages(), F::blocksAnswer(), 'eins'], [F::correctedPages(), F::correctedAnswer(), 'zwei']] as [$pages, $answer, $tag]) {
            $id = $this->read($pages, $answer, $tag);
            $this->inbox->apply($id, array_column($this->inbox->preview($id)['proposals'], 'id'));
        }
        self::assertSame(168.34, $this->card()['payouts']['received'], 'übernommen ist beides');
        self::assertSame($before, json_encode($see()));
        foreach (['184.22', '168.34', '15.88', '24.22', '198.5'] as $x) self::assertStringNotContainsString($x, $before, 'weder Auszahlung noch Anspruch');
        self::assertSame('payout', $this->card()['verdict']);
    }

    /**
     * Umsatzsteuer: Die App rechnet die Vergütung mit dem eingetragenen Satz und kennt keine Steuer. Steht er netto da, zählt
     * die Karte die Steuer als zu viel erhalten; mit dem Satz brutto (7,94 × 1,19 = 9,4486 ct) geht sie auf.
     */
    public function testVatOnANetRateCountsAsReceivedTooMuch(): void
    {
        $id = $this->read(F::withVatPages(), F::withVatAnswer());
        self::assertSame(0, $this->inbox->preview($id)['entry']['extraction']['flags']);
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertSame([76.22, 160.0], [$r['data']['amount'], $a['data']['amount']]);
        self::assertContains('vat_included', array_column($r['hints'], 'reason'));
        $this->inbox->apply($id, [$r['id'], $a['id']]);
        $net = $this->card();
        self::assertEqualsWithDelta(198.50, $net['current_balance'], 0.005, 'Anspruch mit dem Netto-Satz');
        self::assertSame([236.22, -37.72], [$net['payouts']['received'], $net['payouts']['open']], 'von Hand: 198,50 − 236,22, genau die Umsatzsteuer');
        $c = $this->contracts->list('pv_einspeisung', $this->pv)[0];
        $this->contracts->update('pv_einspeisung', (string)$c['id'], ['working_prices' => [['from' => '2026-04-15', 'ct_per_kwh' => 9.4486]]]);
        self::assertEqualsWithDelta(0.0, $this->card()['payouts']['open'], 0.011, 'von Hand: 2.500 × 0,094486 = 236,22 €');
        foreach (['docs/anleitungen/posteingang.md' => '37,72 €', 'docs/en/anleitungen/posteingang.md' => '€37.72'] as $doc => $text) {
            self::assertStringContainsString($text, (string)file_get_contents(dirname(__DIR__, 3) . '/' . $doc));
        }
    }

    // ── Richtung ─────────────────────────────────────────────────────────

    public function testAReversalWithoutAClearWordWaitsForThePerson(): void
    {
        foreach (['payout', 'reclaim'] as $i => $said) {
            $id = $this->read(F::bareReversalPages(), F::bareReversalAnswer($said), "storno$i");
            $pv = $this->inbox->preview($id);
            self::assertContains('direction_unclear', self::reasons($pv, 'result_kind'), "Modell sagt $said");
            self::assertSame([], $pv['proposals'], 'kein Vorschlag mit geratener Richtung');
            self::assertSame(['inbox.gist.feedIn.unknown', null, 'fields'], [$pv['gist']['key'], $pv['gist']['figure'], $pv['gist']['action']['target']]);
        }
        // die Person bestätigt: Rückforderung. Ohne Abschläge ist der Gesamtbetrag das Ergebnis.
        $this->inbox->update($id, ['edits' => ['result_kind' => 'reclaim']]);
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertSame([-86.4, '2026-07-01', '2026-09-30'], [$r['data']['amount'], $r['data']['period_from'], $r['data']['period_until']]);
        self::assertNull($a);
        $this->inbox->apply($id, [$r['id']]);
        self::assertSame(-86.4, $this->card()['payouts']['received']);
        self::assertSame(284.9, $this->card()['payouts']['open'], 'von Hand: 198,50 + 86,40');
    }

    public function testTheWordsOfALineDecideOnlyWhenTheyAgree(): void
    {
        $cases = ['Guthaben -56,04 EUR' => 'payout', 'Auszahlungsbetrag 56,04 €' => 'payout', 'Forderung 15,88 EUR' => 'reclaim', 'Rückforderung: 15,88 €' => 'reclaim',
            'Gesamtguthaben/-forderung -56,04' => null, 'Korrekturgutschrift -86,40 EUR' => null, 'Storno Guthaben 12,00' => null,
            'Korrektur, Rückforderung 12,00 €' => 'reclaim', 'Ergebnis -56,04 EUR' => null,
            'Nachzahlung 56,04 EUR' => null, 'Zu zahlender Betrag 56,04 €' => null, 'Von uns zu zahlen: 56,04 €' => null, 'Bitte überweisen Sie 12,00 €' => null, '' => null];
        foreach ($cases as $line => $want) self::assertSame($want, FeedInCredit::wordDirection($line), $line);
    }

    /** Das Modell dreht die Richtung um: Die Rechnung widerspricht, es entsteht kein Vorschlag über das Ergebnis. */
    public function testTheArithmeticContradictsAWrongDirection(): void
    {
        $answer = F::signedTableAnswer();
        $answer['result_kind'] = ['value' => 'reclaim', 'quote' => 'Guthaben -56,04 EUR', 'page' => 1];
        $id = $this->read(F::signedTablePages(), $answer);
        self::assertContains('inconsistent', self::reasons($this->inbox->preview($id), 'result_kind'));
        self::assertNull($this->rows($id)['result']);
    }

    /** „Gutschrift“ im Titel stützt die Richtung nicht, auch wenn die Stelle fehlt. */
    public function testTheTitleDoesNotSupportTheDirection(): void
    {
        $answer = F::bareReversalAnswer('payout');
        $answer['document_title'] = ['value' => 'Gutschrift', 'quote' => 'Gutschrift Einspeisung', 'page' => 1];
        $answer['result_kind'] = ['value' => 'payout', 'quote' => null, 'page' => null];
        $id = $this->read(["Gutschrift Einspeisung\n" . F::bareReversalPages()[0]], $answer);
        self::assertSame('check', $this->inbox->preview($id)['entry']['extraction']['fields']['result_kind']['status']);
        self::assertNull($this->rows($id)['result']);
        // geht die Rechnung auf, steht die Richtung auch ohne Stelle fest, gegen das Wort im Titel
        $answer = F::correctedAnswer();
        $answer['document_title'] = ['value' => 'Korrekturgutschrift', 'quote' => 'Korrekturgutschrift', 'page' => 1];
        $answer['result_kind'] = ['value' => 'reclaim', 'quote' => null, 'page' => null];
        $id = $this->read(F::correctedPages(), $answer, 'korrektur');
        self::assertSame(-15.88, $this->rows($id)['result']['data']['amount'] ?? null, '182,62 − 14,28 < 184,22: Rückforderung');
    }

    // ── Beträge ──────────────────────────────────────────────────────────

    public function testAdvancesAreProposedOnlyWhenTheStatementAddsUp(): void
    {
        $answer = F::signedTableAnswer();
        $answer['result_amount'] = ['value' => '-61,64', 'quote' => 'Gesamtbetrag -324,40 EUR -61,64 EUR -386,04 EUR', 'page' => 1];   // die Steuer statt des Guthabens
        $id = $this->read(F::signedTablePages(), $answer);
        $pv = $this->inbox->preview($id);
        self::assertContains('inconsistent', self::reasons($pv, 'result_amount'), '386,04 − 330,00 ≠ 61,64');
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertNull($a, 'keine Abschläge');
        self::assertContains(['field' => 'advances_total', 'reason' => 'feed_in_advances_unclear'], $r['hints'], 'und der Vorschlag sagt es');
    }

    public function testWithoutAdvancesTheTotalIsTheResult(): void
    {
        $answer = F::bareReversalAnswer('reclaim');
        $answer['result_amount'] = ['value' => '1.088', 'quote' => 'Eingespeiste Menge 1.088 kWh', 'page' => 1];   // die Menge statt des Betrags
        $pv = $this->inbox->preview($this->read(F::bareReversalPages(), $answer, 'menge'));
        self::assertContains('inconsistent', self::reasons($pv, 'result_amount'));
        self::assertContains('inconsistent', self::reasons($pv, 'total_amount'));
    }

    public function testNetPlusVatMustGiveTheTotalOnlyWhenBothAreThere(): void
    {
        $answer = F::signedTableAnswer();
        $answer['vat_amount'] = ['value' => '52,69', 'quote' => 'Abschlagszahlungen 277,31 EUR 52,69 EUR 330,00 EUR', 'page' => 1];
        $id = $this->read(F::signedTablePages(), $answer);
        self::assertContains('vat_inconsistent', self::reasons($this->inbox->preview($id), 'total_amount'));
        unset($answer['vat_amount'], $answer['vat_pct'], $answer['amount_net']);
        $id = $this->read(F::signedTablePages(), $answer, 'ohne');
        $pv = $this->inbox->preview($id);
        self::assertSame([], self::reasons($pv, 'total_amount'));
        self::assertSame('empty', $pv['entry']['extraction']['fields']['vat_amount']['status'], 'ohne Steuer fehlt nichts');
    }

    /** Von Hand schon erfasste Abschläge gehen ab; ist alles erfasst, bleibt nichts zu tun. */
    public function testPayoutsEnteredByHandAreNotCountedTwice(): void
    {
        foreach (['2026-06-01' => 60, '2026-08-01' => 60] as $d => $eur) $this->payouts->create(['meter_id' => $this->pv, 'date' => $d, 'amount' => $eur]);
        $id = $this->read(F::blocksPages(), F::blocksAnswer());
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertSame(['overlap', 40.0, ['received' => 120.0]], [$a['status'], $a['data']['amount'], $a['detail']], 'von Hand: 160 − 120');
        self::assertSame('new', $r['status']);
        $this->inbox->apply($id, [$r['id'], $a['id']]);
        self::assertSame(184.22, $this->card()['payouts']['received'], 'zusammen wieder Gesamtbetrag minus Messung');
    }

    public function testOnlyTheResultTakenOverLeavesTheAdvancesOpen(): void
    {
        $id = $this->read(F::blocksPages(), F::blocksAnswer());
        $this->inbox->apply($id, [$this->rows($id)['result']['id']]);
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertSame(['exists', 'new', 160.0, null], [$r['status'], $a['status'], $a['data']['amount'], $a['detail']], 'das Ergebnis ist kein Abschlag');
    }

    public function testTheWholeYearEnteredByHandNeedsNothing(): void
    {
        $this->payouts->create(['meter_id' => $this->pv, 'date' => '2026-10-09', 'amount' => 184.22, 'period_from' => '2026-04-15', 'period_until' => '2026-09-30']);
        ['result' => $r, 'advances' => $a] = $this->rows($this->read(F::blocksPages(), F::blocksAnswer()));
        self::assertSame(['exists', 'exists'], [$r['status'], $a['status']]);
        self::assertSame(['received' => 184.22], $r['detail']);
    }

    /**
     * v3.15.0 — Gutschrift ohne Abschläge (der Gesamtbetrag ist das Ergebnis), für den Zeitraum schon eine Auszahlung mit
     * anderem Betrag erfasst: Sie geht ab, der Vorschlag ist der Rest (`overlap`, `detail.received`). Übernommen zeigt die
     * Karte für den Zeitraum genau den Gesamtbetrag. Bis dahin schlug der Posteingang den ganzen Betrag „neu“ vor, zusammen
     * standen dann beide Beträge da.
     */
    public function testAnEarlierPayoutOfThePeriodIsDeductedWithoutAdvances(): void
    {
        $this->payouts->create(['meter_id' => $this->pv, 'date' => '2026-10-02', 'amount' => 60.0, 'period_from' => '2026-07-01', 'period_until' => '2026-09-30']);
        $line = 'Guthaben Einspeisung 86,40 EUR';
        $pages = ["Netz Musterstadt GmbH\nDatum: 13.10.2026\nZeitraum 01.07.2026 bis 30.09.2026\n$line\nEingespeiste Menge 1.088 kWh"];
        $answer = ['supplier' => ['value' => 'Netz Musterstadt GmbH', 'quote' => 'Netz Musterstadt GmbH', 'page' => 1],
            'document_date' => ['value' => '13.10.2026', 'quote' => 'Datum: 13.10.2026', 'page' => 1],
            'period_from' => ['value' => '01.07.2026', 'quote' => 'Zeitraum 01.07.2026 bis 30.09.2026', 'page' => 1],
            'period_to' => ['value' => '30.09.2026', 'quote' => 'Zeitraum 01.07.2026 bis 30.09.2026', 'page' => 1],
            'feed_in_kwh' => ['value' => '1.088', 'quote' => 'Eingespeiste Menge 1.088 kWh', 'page' => 1],
            'total_amount' => ['value' => '86,40', 'quote' => $line, 'page' => 1],
            'result_kind' => ['value' => 'payout', 'quote' => $line, 'page' => 1]];
        $id = $this->read($pages, $answer, 'rest');
        ['result' => $r, 'advances' => $a] = $this->rows($id);
        self::assertNull($a, 'ohne Abschläge kein zweiter Vorschlag');
        self::assertNotNull($r);
        self::assertSame(['overlap', 26.4, ['received' => 60.0]], [$r['status'], $r['data']['amount'], $r['detail']], '86,40 − 60,00');
        $this->inbox->apply($id, [$r['id']]);
        self::assertSame(86.4, (float)$this->payouts->receivedIn($this->pv, '2026-07-01', '2026-09-30', self::TODAY)['received'], 'zusammen der Gesamtbetrag');
    }

    /** Nur das Ergebnis von Hand eingetragen, ohne Zeitraum und ein paar Tage später: dieselbe Auszahlung. */
    public function testTheResultEnteredByHandIsRecognised(): void
    {
        $this->payouts->create(['meter_id' => $this->pv, 'date' => '2026-10-12', 'amount' => 24.22]);
        ['result' => $r, 'advances' => $a] = $this->rows($this->read(F::blocksPages(), F::blocksAnswer()));
        self::assertSame(['exists', ['date' => '2026-10-12', 'amount' => 24.22]], [$r['status'], $r['detail']]);
        self::assertSame(['new', 160.0], [$a['status'], $a['data']['amount']]);
    }

    // ── experimentell, Zuordnung, Nachbarn ───────────────────────────────

    public function testItIsExperimentalAndNeverTickedInAdvance(): void
    {
        $pv = $this->inbox->preview($this->read(F::blocksPages(), F::blocksAnswer()));
        self::assertTrue($pv['experimental']);
        self::assertCount(2, $pv['proposals']);
        foreach ($pv['proposals'] as $p) {
            self::assertSame([false, true], [$p['checked'], $p['check']]);
            self::assertContains('experimental', array_column($p['hints'], 'reason'));
        }
        // andere Arten: kein neues Feld in der Antwort
        $this->inbox->providers()->register(InboxFixture::provider('local', ['Jahresabrechnung' => 'invoice'], ['invoice' => InboxFixture::invoiceAnswer()]));
        $id = (string)$this->inbox->upload(InboxFixture::pdf('gas'), 'gas.pdf')['id'];
        $this->inbox->extract($id, InboxFixture::invoicePages());
        self::assertArrayNotHasKey('experimental', $this->inbox->preview($id));
    }

    public function testItBelongsToTheFeedInMeterNotToThePowerMeterWithTheSameNumber(): void
    {
        $pv = $this->inbox->preview($this->read(F::blocksPages(), F::blocksAnswer()));
        self::assertSame(['pv_einspeisung', $this->pv], [$pv['assignment']['utility'], $pv['assignment']['meter_id']]);
        // ohne Nummer: die Dokumentart nennt die Einspeisung, der einzige Zähler passt
        $answer = F::blocksAnswer();
        unset($answer['meter_number'], $answer['contract_number']);
        $id = $this->read(F::blocksPages(), $answer, 'ohne-nummer');
        $s = $this->inbox->preview($id)['suggested'];
        self::assertSame(['pv_einspeisung', $this->pv, ['document_type', 'single_meter']], [$s['utility'], $s['meter_id'], array_slice($s['by'], 0, 2)]);
        // von Hand an Strom gehängt: keine Auszahlung
        $this->inbox->update($id, ['assignment' => ['utility' => 'strom', 'meter_id' => $this->meters->list('strom')[0]['id'], 'contract_id' => null]]);
        self::assertSame([], $this->inbox->preview($id)['proposals']);
    }

    public function testTheKeyMessageNamesTheDirection(): void
    {
        $g = $this->inbox->preview($this->read(F::blocksPages(), F::blocksAnswer()))['gist'];
        self::assertSame(['inbox.gist.feedIn.payout', ['kind' => 'money', 'value' => 24.22, 'tone' => 'good']], [$g['key'], $g['figure']]);
        self::assertSame(['kind' => 'review', 'key' => 'inbox.gist.action.review.proposals', 'target' => 'proposals'], $g['action'], 'nie „nichts mehr zu tun“, solange etwas offen ist');
        self::assertSame([184.22, 2500.0, 160.0], array_map(fn($d) => array_values($d['params'])[0], $g['details']), 'Vergütung nach Abzug der Messung, Menge, Abschläge');
        $g = $this->inbox->preview($this->read(F::correctedPages(), F::correctedAnswer(), 'k'))['gist'];
        self::assertSame(['inbox.gist.feedIn.reclaim', ['kind' => 'money', 'value' => -15.88, 'tone' => 'warn']], [$g['key'], $g['figure']]);
        foreach ([...array_column($g['details'], 'key'), $g['key']] as $k) self::assertNotSame($k, $this->i18n->t($k), $k);
    }

    public function testTheSameStatementInASecondFileIsADuplicate(): void
    {
        $a = $this->read(F::blocksPages(), F::blocksAnswer(), 'eins');
        $b = $this->read(F::blocksPages(), F::blocksAnswer(), 'zwei');
        self::assertSame([$a], array_column($this->inbox->preview($b)['duplicates'], 'id'));
    }

    public function testTheHouseholdDraftLeavesItInTheInbox(): void
    {
        $this->read(F::blocksPages(), F::blocksAnswer());
        $reminders = new ReminderService($this->store, $this->settings, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $draft = (new HouseholdDraft($this->meters, $this->contracts, $this->readings, $bills, $reminders, $this->settings, $this->i18n, $this->proposals))
            ->build($this->inbox->all());
        self::assertSame([[], []], [$draft['documents'], $draft['items']]);
    }

    public function testEveryFieldReasonAndLabelHasAText(): void
    {
        $keys = ['inbox.type.feed_in_credit', 'inbox.assign.by.document_type', 'inbox.reason.direction_unclear', 'inbox.reason.vat_inconsistent', 'inbox.reason.experimental',
            'inbox.note.experimental', 'inbox.note.dateFromDocument', 'inbox.note.vatIncluded', 'inbox.note.meteringFeeDeducted', 'activity.changed.feedInReclaim', 'inbox.note.feedInAdvancesUnclear', 'inbox.option.payout', 'inbox.option.reclaim',
            'inbox.proposal.feedInPayout', 'inbox.proposal.feedInReclaim', 'inbox.proposal.feedInAdvances', 'inbox.detail.feedInReceived', 'inbox.detail.feedInExists',
            'inbox.gist.detail.noFeedInMeter', 'inbox.manual.payout', 'inbox.applyHintPayout',
            'inbox.gist.action.review.proposals', 'inbox.gist.action.review.fields', 'inbox.gist.action.review.assign'];
        foreach (array_keys(InboxSchema::fields(FeedInCredit::TYPE)) as $f) $keys[] = "inbox.field.$f";
        foreach (['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'] as $l) foreach ($keys as $k) self::assertNotSame($k, $this->i18n->t($k, [], $l), "$l: $k");
    }

    /** Doku-Beispiel (Posteingang → Gutschrift des Netzbetreibers): dieselbe Gutschrift, dieselben Zahlen, DE und EN. */
    public function testTheDocumentedExampleHolds(): void
    {
        ['result' => $r, 'advances' => $a] = $this->rows($id = $this->read(F::blocksPages(), F::blocksAnswer()));
        $this->inbox->apply($id, [$r['id'], $a['id']]);
        $p = $this->card()['payouts'];
        $root = dirname(__DIR__, 3);
        $de = (string)file_get_contents("$root/docs/anleitungen/posteingang.md");
        $en = (string)file_get_contents("$root/docs/en/anleitungen/posteingang.md");
        foreach ([198.50, 14.28, $a['data']['amount'], $r['data']['amount'], $p['received'], $p['open']] as $x) {
            self::assertStringContainsString(number_format($x, 2, ',', '.') . ' €', $de);
            self::assertStringContainsString('€' . number_format($x, 2), $en);
        }
        self::assertSame([24.22, 160.0, 184.22, 14.28], [$r['data']['amount'], $a['data']['amount'], $p['received'], $p['open']]);
    }

    /**
     * v3.15.1 (#159) — die zwei Ausnahmen der Anleitung, DE und EN: Eine Gutschrift für 2025 ändert die Karte des Jahres 2026 nicht,
     * und mit Abschlagsplan zählt eine in dessen Monaten nicht noch einmal (`in_plan`, der Hinweis der Karte). Beide stehen in der Liste.
     */
    public function testTheTwoExceptionsOfTheGuide(): void
    {
        $before = $this->card();
        $id = $this->read(F::signedTablePages(), F::signedTableAnswer());
        $this->inbox->apply($id, array_column($this->inbox->preview($id)['proposals'], 'id'));
        self::assertSame($before['payouts'], $this->card()['payouts'], 'Vorjahr: die Karte bleibt, wie sie ist');
        self::assertCount(2, $this->payouts->list($this->pv), 'steht in der Liste');

        $c = $this->contracts->list('pv_einspeisung', $this->pv)[0];
        $this->contracts->update('pv_einspeisung', (string)$c['id'], ['advance_payments' => [['from' => '2026-04-01', 'amount_eur' => 32.0]]]);
        $plan = $this->card();
        $id = $this->read(F::blocksPages(), F::blocksAnswer(), 'b');
        $this->inbox->apply($id, array_column($this->inbox->preview($id)['proposals'], 'id'));
        $after = $this->card();
        self::assertCount(4, $this->payouts->list($this->pv));
        self::assertSame([0.0, 0, 2], [$after['payouts']['received'], $after['payouts']['count'], $after['payouts']['in_plan'] ?? null]);
        self::assertSame([$plan['current_balance'], $plan['payouts']['open'], $plan['payouts']['paid_to_date']],
            [$after['current_balance'], $after['payouts']['open'], $after['payouts']['paid_to_date']], 'mit Plan ändert sich kein Betrag der Karte');

        $root = dirname(__DIR__, 3);
        foreach (['de' => ['docs', '„', '“', 'Vorjahr', 'Abschlagsplan'], 'en' => ['docs/en', '“', '”', 'previous year', 'Advance plan']] as $lang => [$dir, $q0, $q1, $year, $planName]) {
            $text = (string)file_get_contents("$root/$dir/anleitungen/posteingang.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: feed-in-credit-exceptions \(InboxFeedInCreditTest\) -->([\s\S]*?)<!-- \/doc-claim -->/', $text, $m), $lang);
            $claim = (string)preg_replace('/\s+/', ' ', $m[1]);
            foreach ([$q0 . $this->i18n->t('feedInPayouts.title', [], $lang) . $q1, $year, $planName] as $s) self::assertStringContainsString($s, $claim, $lang);
        }
    }

    public function testItSurvivesTheBackup(): void
    {
        $id = $this->read(F::blocksPages(), F::blocksAnswer());
        $this->inbox->apply($id, array_column($this->inbox->preview($id)['proposals'], 'id'));
        $backup = new \Energietracker\Services\BackupService($this->store, $this->i18n);
        $file = json_decode((string)json_encode($backup->export(false)), true);
        $want = [$this->payouts->list(), $this->store->read('inbox.json', [])];
        $this->store->write(FeedInPayoutService::FILE, []);
        $this->store->write('inbox.json', []);
        $backup->import($file, false, true);
        self::assertSame(json_encode($want), json_encode([$this->payouts->list(), $this->store->read('inbox.json', [])]));
    }
}
