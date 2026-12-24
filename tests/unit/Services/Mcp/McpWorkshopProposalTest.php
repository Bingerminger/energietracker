<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\ActivityService;
use Energietracker\Services\ClimateNormalService;
use Energietracker\Services\Mcp\PendingChanges;
use Energietracker\Services\Mcp\ProposalApplier;
use Energietracker\Services\Mcp\RateLimiter;
use Energietracker\Services\Mcp\Tools\WorkshopProposalTool;
use Energietracker\Services\Mcp\ToolRegistry;
use Energietracker\Services\RecordChanges;
use Energietracker\Services\ScenarioStages;
use Energietracker\Services\WorkshopLimits;
use Energietracker\Services\WorkshopReportModel;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (W5, E61) — `propose_workshop_scenario`: Die KI schlägt der Werkstatt eine Auswahl vor, der Server prüft sie gegen
 * die Regler der Seite (WorkshopLimits), rechnet sie einmal und legt einen Vorschlag an. Übernommen wird nur in der App
 * (Lead F7: auch mit ausgeschaltetem `mcp_apply_in_app`), dann steht ein Eintrag im Verlauf und an den Daten des Haushalts
 * ändert sich nichts. Eine ungültige Auswahl oder eine Förderung wird abgewiesen, ohne Vorschlag.
 */
#[CoversClass(WorkshopProposalTool::class)]
final class McpWorkshopProposalTest extends McpReadTestCase
{
    private const DAY = '2026-06-10';
    private const PERSON = ['type' => 'person', 'id' => 'u_anna', 'name' => 'Anna'];
    private ?ActivityService $activity = null;

    protected function buildService(string $class): ?object
    {
        if ($class === ActivityService::class) return $this->activity ??= new ActivityService($this->store, $this->settings, $this->i18n);
        return parent::buildService($class);
    }

    private function load(): void
    {
        $this->persona('eigenheim-klassisch');
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
    }

    private function writer(): \Energietracker\Services\Mcp\McpContext
    {
        return $this->context('mcp_write', self::DAY);
    }

    /**
     * Eine Auswahl wie aus get_workshop_stages: Hebel, Vertrag, Wärmepumpe (Kosten als Richtwert der Werkstatt), Budget, Kredit.
     * Eine neue PV rechnet die Werkstatt ohne Einspeisevergütung nicht (`feed_in_open`); die setzt die KI nicht.
     */
    private const ARGS = [
        'reason' => 'Die Hebel kosten nichts, und die Wärmepumpe passt ins Budget.',
        'saving' => ['room_delta' => -1, 'hot_water_pct' => 10, 'standby_watt' => 30, 'contract' => true],
        'choice' => ['heating' => 'heat_pump'],
        'budget_eur' => 40000,
        'money' => ['mode' => 'loan', 'loan_years' => 10],
    ];

    public function testTheProposalIsCalculatedOnceWithTheBodyOfThePage(): void
    {
        $this->load();
        $out = $this->callTool('propose_workshop_scenario', self::ARGS, $this->writer());
        self::assertMatchesRegularExpression(PendingChanges::ID_PATTERN, $out['proposal_id']);
        self::assertSame('app', $out['confirm_in']);
        self::assertStringContainsString(WorkshopProposalTool::path($this->i18n, 'de'), $out['message']);

        // dieselben Zahlen wie die Seite nach „Übernehmen“: der Körper aus der Auswahl, gerechnet wie POST /stages
        $sel = WorkshopProposalTool::selection(self::ARGS);
        $body = WorkshopProposalTool::body($sel, WorkshopProposalTool::carriersOf($this->settings));
        self::assertSame(['kind' => 'cheapest'], $body['saving']['tariffs']['gas'] ?? null, 'Vertrag: das günstigste Angebot je Vertrag');
        self::assertSame(-1.0, $body['saving']['room_delta']);
        $v = WorkshopReportModel::resultView($this->buildService(ScenarioStages::class)->compute($body, self::DAY));
        self::assertSame((float)$v['after'], $out['figures']['month']['value']);
        self::assertSame((float)$v['today'], $out['figures']['today_month']['value']);
        self::assertSame((float)$v['net'], $out['figures']['purchase']['value']);
        self::assertGreaterThan(0, $v['rate'], 'Kredit: eine Rate');
        self::assertSame((float)$v['rate'], $out['figures']['rate_month']['value']);
        $this->assertEveryNumberHasProvenance($out);

        // die Zusammenfassung: nur Katalog und Zahlen, nie der Satz der KI (der steht unter untrusted)
        $money = fn(int $v): string => $this->i18n->money((float)$v, 0);
        // geschützte Leerzeichen (Katalog, Geldbeträge) wie normale vergleichen
        $plain = fn(string $s): string => (string)preg_replace('/[\x{00A0}\x{202F}]/u', ' ', $s);
        self::assertSame($plain('Werkstatt: Räume kühler: 1 Grad kühler; Weniger Warmwasser: 10 % weniger; Dauerverbrauch: 30 Watt weniger; '
            // v3.15.0 (skw, L-SK5) — in einer Aufzählung „Wärmepumpe“ (vorher „Nur Wärmepumpe“, das sagt nur noch die Kachel)
            . "Günstigerer Vertrag: mit dem günstigsten Angebot; Wärmepumpe; Budget {$money(40000)}; Kredit, 10 Jahre. "
            . "Im Monat {$money($v['after'])} statt heute {$money($v['today'])}. Anschaffung {$money($v['net'])}, bezahlt: "
            . $this->i18n->t('werkstatt.paid.' . $v['paid']['state'], ['years' => 20]) . ". Dazu die Kreditrate {$money($v['rate'])} im Monat."), $plain($out['summary']));
        self::assertStringNotContainsString('Budget passt', $out['summary']);
        self::assertSame(self::ARGS['reason'], $out['untrusted']['reason']);

        // in der Liste der Vorschläge: Art, Auswahl und Beträge für die Karte, Satz der KI daneben
        $open = $this->pending->listOpen();
        self::assertCount(1, $open);
        // abgelegt als JSON (ganze Zahlen ohne „.0“), also wie dort verglichen
        self::assertSame(['workshop', json_decode((string)json_encode($sel), true)], [$open[0]['kind'], $open[0]['workshop']['selection']]);
        self::assertSame([$v['after'], $v['today'], $v['net']], [$open[0]['workshop']['figures']['after'], $open[0]['workshop']['figures']['today'], $open[0]['workshop']['figures']['net']]);
        self::assertSame(self::ARGS['reason'], $open[0]['untrusted']['reason']);
        // immer 24 Stunden (bestätigt wird in der App)
        self::assertSame(PendingChanges::TTL_APP_SECONDS, strtotime($open[0]['expires_at']) - strtotime($open[0]['created_at']));
    }

    /** Ohne Preis der Technik (Hybrid ohne Richtwert): Grund in Worten wie auf der Seite, keine Anschaffung von 0 €. */
    public function testWithoutAPriceOfTheTechnologyTheSentenceSaysWhy(): void
    {
        $this->load();
        $out = $this->callTool('propose_workshop_scenario', ['reason' => 'x', 'choice' => ['heating' => 'hybrid']], $this->writer());
        self::assertSame('costs_open', $out['figures']['reason'] ?? null);
        self::assertArrayNotHasKey('purchase', $out['figures']);
        self::assertStringContainsString($this->i18n->t('mcp.summary.workshop.moneyOpen', ['reason' => $this->i18n->t('werkstatt.code.costs_open')]), $out['summary']);
        self::assertStringNotContainsString('Anschaffung 0', $out['summary']);
        self::assertContains('hybrid_eur', $out['missing']);
    }

    /** Eine neue PV ohne Vergütung: kein Betrag nach allem, der Satz nennt den Grund in Worten, nie den Code. */
    public function testWithoutAnAmountTheSentenceSaysWhyInWords(): void
    {
        $this->load();
        $out = $this->callTool('propose_workshop_scenario', ['reason' => 'x', 'choice' => ['heating' => 'stay', 'pv_kwp' => 6]], $this->writer());
        self::assertSame('feed_in_open', $out['figures']['reason'] ?? null);
        self::assertArrayNotHasKey('month', $out['figures']);
        self::assertStringContainsString($this->i18n->t('mcp.summary.workshop.noAmount', ['reason' => $this->i18n->t('werkstatt.code.feed_in_open')]), $out['summary']);
        self::assertStringNotContainsString('(feed_in_open)', $out['summary']);
    }

    /** Der Beispielvorschlag des Schaufensters rechnet dort: Monat nach allem, Anschaffung, bezahlt (sonst zeigte „Ansehen“ nichts). */
    public function testTheExampleOfTheShowcaseHasAnAmountThere(): void
    {
        $this->persona('demo');
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $sel = json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/tests/fixtures/workshop-proposal/cases.json'), true, 512, JSON_THROW_ON_ERROR)['example'];
        $r = $this->buildService(ScenarioStages::class)->compute(WorkshopProposalTool::body($sel, WorkshopProposalTool::carriersOf($this->settings)), self::DEMO_TODAY);
        $v = WorkshopReportModel::resultView($r);
        self::assertIsInt($v['after'], 'Monat nach allem');
        self::assertNull($v['reason'], 'Geld rechenbar');
        self::assertGreaterThan(0, $v['net']);
        self::assertLessThan($v['today'], $v['after']);
    }

    public function testApplyingHappensOnlyInTheAppEvenWithTheSwitchOff(): void
    {
        $this->load();
        foreach ([true, false] as $inApp) {
            $this->settings->set(['mcp_apply_in_app' => $inApp]);
            $p = $this->callTool('propose_workshop_scenario', self::ARGS, $this->writer());
            $before = RecordChanges::capture($this->store);
            $a = $this->callTool('apply_proposal', ['proposal_id' => $p['proposal_id'], 'summary' => $p['summary']], $this->writer());
            self::assertSame(['awaiting_confirmation', 'workshop', 'app', false], [$a['status'], $a['kind'], $a['confirm_in'], $a['repeated']], 'Schalter ' . ($inApp ? 'an' : 'aus'));
            self::assertSame($p['message'], $a['message']);
            self::assertSame([], array_filter($this->buildService(ActivityService::class)->all(), fn($e) => ($e['subject']['kind'] ?? '') === 'workshop'),
                'nichts im Verlauf, solange die Person nicht bestätigt');
            // auch der Weg über den Schlüssel selbst übernimmt nie (Schutz in ProposalApplier::viaKey)
            try {
                (new ProposalApplier($this->mcpServices()))->viaKey($p['proposal_id'], $p['summary'], $this->writer());
                self::fail('viaKey darf einen Vorschlag der Werkstatt nicht übernehmen');
            } catch (\Energietracker\Support\LocalizedException $e) {
                self::assertSame('errors.mcp.proposal.workshopInApp', $e->key);
            }
            self::assertSame('open', $this->pending->listOpen()[0]['status'] ?? null);
            $this->pending->cancel($p['proposal_id'], $this->writer());
            self::assertSame($before, RecordChanges::capture($this->store));
        }
    }

    public function testConfirmingInTheAppLeavesAnEntryInTheHistoryAndNoData(): void
    {
        $this->load();
        $p = $this->callTool('propose_workshop_scenario', self::ARGS, $this->writer());
        $before = RecordChanges::capture($this->store);
        $had = array_column($this->buildService(ActivityService::class)->all(), 'id');
        $r = (new ProposalApplier($this->mcpServices()))->inApp($p['proposal_id'], self::PERSON, ['k_test0001']);
        self::assertFalse($r['repeated']);
        self::assertSame([['kind' => 'workshop', 'ref' => ['type' => 'workshop']]], $r['result']['applied']);
        self::assertSame($before, RecordChanges::capture($this->store), 'kein Topf des Haushalts geändert');
        $entries = array_values(array_filter($this->buildService(ActivityService::class)->all(), fn($e) => !in_array($e['id'], $had, true)));
        self::assertCount(1, $entries, 'genau ein neuer Eintrag im Verlauf');
        self::assertSame($r['result']['activity_ids'], [$entries[0]['id']]);
        $e = $entries[0];
        self::assertSame(['updated', 'workshop', 'activity.mcp.workshop', $p['summary']], [$e['action'], $e['subject']['kind'], $e['title_key'], $e['changes']]);
        self::assertSame(['key', 'Test-Schlüssel', 'mcp', 'Anna'], [$e['by']['type'], $e['by']['name'], $e['by']['via'], $e['by']['confirmed_by']['name']]);
        self::assertArrayNotHasKey('revert', $e, 'kein Rückweg: nichts zurückzustellen, darum kein „Rückgängig“');
        // die KI erfährt es beim nächsten apply_proposal
        $a = $this->callTool('apply_proposal', ['proposal_id' => $p['proposal_id'], 'summary' => $p['summary']], $this->writer());
        self::assertSame(['applied', true], [$a['status'], $a['repeated']]);
        self::assertSame([], $this->pending->listOpen());
    }

    public function testAnInvalidSelectionIsRejectedWithoutAProposal(): void
    {
        $this->load();
        $room = WorkshopLimits::of('room');
        $cases = [
            // Förderung: eigener Code und Satz (Lead F5)
            [['costs' => ['subsidy_eur' => 5000]], 'errors.mcp.workshop.subsidy'],
            // nicht auf dem Raster des Reglers
            [['saving' => ['room_delta' => -($room['step'] / 2)]], 'errors.mcp.workshop.step'],
            [['choice' => ['heating' => 'heat_pump', 'pv_kwp' => 5.5]], 'errors.mcp.workshop.step'],
            [['budget_eur' => 25500], 'errors.mcp.workshop.step'],
            // außerhalb der Regler oder unbekannt: schon das Schema
            [['saving' => ['room_delta' => -($room['max'] + $room['step'])]], 'errors.mcp.invalidArguments'],
            [['choice' => ['heating' => 'heat_pump', 'pv_kwp' => WorkshopLimits::of('pv_kwp')['max'] + 1]], 'errors.mcp.invalidArguments'],
            [['costs' => ['heat_pump_eur' => 20000]], 'errors.mcp.invalidArguments'],
            [['weather' => ['kind' => 'cold']], 'errors.mcp.invalidArguments'],
            // was die Seite so nicht zeigen kann
            [['choice' => ['heating' => 'stay', 'surface_new' => 'large']], 'errors.mcp.workshop.combination'],
            [['choice' => ['heating' => 'stay', 'plug' => true, 'pv_kwp' => 3]], 'errors.mcp.workshop.combination'],
            [['money' => ['mode' => 'own', 'own_eur' => 5000]], 'errors.mcp.workshop.ownWithoutMix'],
            [['money' => ['mode' => 'mix', 'own_eur' => 30000], 'budget_eur' => 20000], 'errors.mcp.workshop.ownOverBudget'],
            // nichts an Hebeln und Technik: kein Vorschlag (Budget und Geld allein ändern keinen Betrag)
            [[], 'errors.mcp.workshop.nothing'],
            [['budget_eur' => 20000, 'money' => ['mode' => 'loan']], 'errors.mcp.workshop.nothing'],
        ];
        foreach ($cases as [$args, $code]) {
            $err = $this->callToolError('propose_workshop_scenario', ['reason' => 'x'] + $args, $this->writer());
            self::assertSame($code, $err['code'] ?? null, json_encode($args) . ': ' . json_encode($err));
        }
        self::assertSame([], $this->pending->listOpen(), 'kein Vorschlag angelegt');
    }

    /** v3.15.0 — die Meldung nennt den Wert, wie er gesendet war (−0,37), nicht den intern umgedrehten Betrag (0,37). */
    public function testTheStepMessageNamesTheValueAsSent(): void
    {
        $err = $this->callToolError('propose_workshop_scenario', ['reason' => 'x', 'saving' => ['room_delta' => -0.37]], $this->writer());
        self::assertSame('errors.mcp.workshop.step', $err['code'] ?? null);
        self::assertStringContainsString('saving.room_delta = -0.37', $err['message']);
    }

    public function testWithoutAPricedHouseNothingIsProposed(): void
    {
        // ohne Zähler mit Preis rechnet die Werkstatt nicht: Fehler mit Grund, kein Vorschlag
        $err = $this->callToolError('propose_workshop_scenario', ['reason' => 'x', 'saving' => ['room_delta' => -1]], $this->writer());
        self::assertSame('errors.mcp.workshop.notComputable', $err['code'] ?? null);
        self::assertStringContainsString('no_priced_meter', $err['message']);
        self::assertSame([], $this->pending->listOpen());
    }

    public function testWithoutAWritingKeyNothingIsProposed(): void
    {
        $this->load();
        $r = $this->rpc('tools/call', ['name' => 'propose_workshop_scenario', 'arguments' => self::ARGS], $this->context('mcp', self::DAY));
        self::assertSame(403, $r['status']);
        self::assertSame([], $this->pending->listOpen());
        $list = $this->rpc('tools/list', [], $this->context('mcp', self::DAY))['body']['result']['tools'];
        self::assertNotContains('propose_workshop_scenario', array_column($list, 'name'), 'ein Leseschlüssel sieht das Werkzeug nicht');
    }

    public function testTheProposalsOfTheHourAreLimited(): void
    {
        $this->load();
        self::assertSame('propose', RateLimiter::bucketForTool('propose_workshop_scenario'));
        $limiter = new RateLimiter($this->dataDir, fn(): int => $this->now);
        $services = $this->mcpServices();
        $server = new \Energietracker\Services\Mcp\Server(new ToolRegistry($services), new \Energietracker\Services\Mcp\Prompts($services, $this->i18n),
            new \Energietracker\Services\Mcp\Resources($services, $this->i18n), $this->i18n, '9.9.9', fn(\Throwable $e) => throw $e, $limiter);
        $call = fn(): int => $server->handle((string)json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'propose_workshop_scenario', 'arguments' => self::ARGS]]), $this->writer(), [])['status'];
        self::assertSame(200, $call());
        for ($i = 1; $i < RateLimiter::LIMITS['propose'][0]; $i++) $limiter->hit('propose', 'k_test0001');
        self::assertSame(429, $call(), 'Topf „propose“ voll');
        self::assertCount(1, $this->pending->listOpen());
    }

    /**
     * Server und Seite rechnen mit demselben Körper: Auswahl und Körper je Fall wie in der gemeinsamen Fixture; die Seite prüft
     * withProposal und stagesBody gegen dieselben Zeilen (tests/werkstatt-ki.test.mjs). Jeder Körper ist eine gültige Anfrage.
     */
    public function testSelectionAndBodyAreThoseOfThePage(): void
    {
        $fx = json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/tests/fixtures/workshop-proposal/cases.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(3, $fx['cases']);
        $json = fn(array $a): mixed => json_decode((string)json_encode($a), true);
        foreach ($fx['cases'] as $c) {
            $sel = WorkshopProposalTool::selection($c['args']);
            self::assertEquals($c['selection'], $json($sel), "{$c['name']}: Auswahl");
            $body = WorkshopProposalTool::body($sel, $c['carriers']);
            self::assertEquals($c['body'], $json($body), "{$c['name']}: Körper");
            self::assertSame($json(ScenarioStages::normalize($c['body'])), $json(ScenarioStages::normalize($body)), "{$c['name']}: dieselbe Anfrage");
        }
    }

    /**
     * v3.15.0 — „§ 14a anmelden“ folgt ohne Angabe der Vorgabe der Seite (an). Beschreibung des Werkzeugs und Zusammenfassung
     * sagen das: Steht im Haus ein Gerät für den Hebel (Eigenheim modern: Wallbox), nennt die Zusammenfassung „§ 14a anmelden:
     * angemeldet“; mit `p14a: false` nicht. Bis dahin hieß es „nicht genannt heißt 0 bzw. aus“, gerechnet wurde mit § 14a, und
     * die Zusammenfassung schwieg.
     */
    public function testParagraph14aFollowsThePageAndTheSummaryNamesIt(): void
    {
        $this->persona('eigenheim-modern');
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $line = $this->i18n->t('mcp.summary.workshop.lever', ['title' => $this->i18n->t('werkstatt.lever.p14a.title'), 'value' => $this->i18n->t('werkstatt.lever.p14a.on')]);
        $args = ['reason' => 'Kühler heizen spart.', 'saving' => ['room_delta' => -1]];
        $stages = $this->callTool('get_workshop_stages', [], $this->context('mcp', self::DAY));
        self::assertNotEmpty($stages['p14a']['devices'] ?? $stages['p14a'] ?? [], 'Vorbedingung: ein Gerät für § 14a im Haus');
        $on = $this->callTool('propose_workshop_scenario', $args, $this->writer());
        self::assertStringContainsString($line, $on['summary'], 'ohne Angabe: an, wie die Seite, und genannt');
        $off = $this->callTool('propose_workshop_scenario', ['reason' => 'Ohne § 14a.', 'saving' => ['room_delta' => -1, 'p14a' => false]], $this->writer());
        self::assertStringNotContainsString($this->i18n->t('werkstatt.lever.p14a.title'), $off['summary'], 'aus: nicht genannt');
        foreach (['de', 'en'] as $lang) {
            $d = json_decode((string)file_get_contents(dirname(__DIR__, 4) . "/public/locales/$lang.json"), true)['mcp']['tools']['propose_workshop_scenario']['args']['saving'];
            self::assertStringContainsString('p14a', $d, "$lang: Beschreibung nennt p14a");
        }
    }

    public function testGetWorkshopStagesKnowsTheContractLeverLikeThePage(): void
    {
        // das Schaufenster hat Angebote unter „Wechsel prüfen“ (Schattenverträge)
        $this->persona('demo');
        $this->store->write(ClimateNormalService::FILE, json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/demo-data/climate_normal.json'), true, 512, JSON_THROW_ON_ERROR));
        $with = $this->callTool('get_workshop_stages', ['saving' => ['contract' => true]], $this->context('mcp', self::DAY));
        $body = WorkshopProposalTool::body(WorkshopProposalTool::selection(['saving' => ['contract' => true]]), WorkshopProposalTool::carriersOf($this->settings));
        $r = $this->buildService(ScenarioStages::class)->compute(['saving' => ['tariffs' => $body['saving']['tariffs']]], self::DAY);
        self::assertSame(round((float)$r['stages']['saved']['eur_year'], 2), $with['stages']['saved']['cost_year']['value']);
        self::assertNotSame($with['stages']['today']['cost_year']['value'], $with['stages']['saved']['cost_year']['value'], 'der Vertrag wirkt');
        // aus: wie ohne Angabe
        $without = $this->callTool('get_workshop_stages', ['saving' => ['contract' => false]], $this->context('mcp', self::DAY));
        self::assertSame($this->callTool('get_workshop_stages', [], $this->context('mcp', self::DAY))['stages'], $without['stages']);
    }
}
