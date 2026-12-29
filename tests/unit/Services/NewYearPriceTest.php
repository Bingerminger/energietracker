<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\HomeAssistant\Todo;
use Energietracker\Services\NewYearPrice;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (C1) — Hinweis „neues Jahr ohne neuen Preis“: eine Regel (NewYearPrice::check) für „Zu tun“ (Agenda, Startseite,
 * Kalender, Home Assistant, KI) und die Vertragskarte (`new_year_price`). Feste Tage, erfundener Haushalt: Gas, Vertrag
 * seit 01.01.2025 ohne Ende, Arbeitspreis ab 01.01.2025 und ab 01.04.2026, Grundpreis ab 01.01.2025.
 */
#[CoversClass(NewYearPrice::class)]
#[CoversClass(AgendaService::class)]
final class NewYearPriceTest extends ServiceTestCase
{
    private const DEC = '2026-12-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 10.0], ['from' => '2026-04-01', 'ct_per_kwh' => 11.0]],
            'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 12.0]]]);
    }

    private function rule(?ActivityService $activity = null): NewYearPrice
    {
        return new NewYearPrice($this->contracts, $this->meters, $activity);
    }

    /** @return array<string,mixed> der gespeicherte Vertrag (der einzige) */
    private function stored(): array
    {
        return $this->contracts->list('gas')[0];
    }

    private function check(?array $contract = null, string $today = self::DEC, ?array $all = null): ?array
    {
        $c = $contract ?? $this->stored();
        return $this->rule()->check('gas', $c, $all ?? [$c], $today);
    }

    private function agenda(): AgendaService
    {
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        return new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n,
            new TenancyService($this->store, $this->meters, $this->i18n));
    }

    /** @return list<array<string,mixed>> */
    private function events(string $today, ?AgendaService $agenda = null): array
    {
        return array_values(array_filter(($agenda ?? $this->agenda())->events(90, $today), fn($e) => $e['kind'] === NewYearPrice::KIND));
    }

    public function testTheWindowRunsFromDecemberFirstToJanuaryThirtyFirst(): void
    {
        self::assertNull(NewYearPrice::year('2026-11-30'));
        self::assertSame(2027, NewYearPrice::year('2026-12-01'));
        self::assertSame(2027, NewYearPrice::year('2026-12-31'));
        self::assertSame(2027, NewYearPrice::year('2027-01-01'));
        self::assertSame(2027, NewYearPrice::year('2027-01-31'));
        self::assertNull(NewYearPrice::year('2027-02-01'));
        self::assertNull(NewYearPrice::year('2027-06-30'));
        self::assertSame(2029, NewYearPrice::year('2028-12-01'), 'nach dem Schaltjahr derselbe Tag');
        self::assertNull(NewYearPrice::year('kein Tag'));
    }

    public function testTheHintNamesTheYearAndTheLastPrice(): void
    {
        self::assertSame(['year' => 2027, 'from' => '2027-01-01', 'last_price_from' => '2026-04-01', 'until' => '2027-01-31'], $this->check());
        foreach (['2026-12-01', '2027-01-01', '2027-01-15', '2027-01-31'] as $d) self::assertNotNull($this->check(null, $d), $d);
        foreach (['2026-11-30', '2027-02-01', '2026-07-01'] as $d) self::assertNull($this->check(null, $d), $d);
    }

    /** Ein Preis ab dem ersten Tag des Fensters zählt als neu, gleich welcher Liste (auch nur der Grundpreis). */
    public function testAnyPriceFromDecemberFirstAnswersIt(): void
    {
        $c = $this->stored();
        foreach ([['working_prices', 'ct_per_kwh', '2027-01-01'], ['working_prices', 'ct_per_kwh', '2026-12-01'],
                  ['working_prices', 'ct_per_kwh', '2027-03-01'], ['base_prices', 'eur_per_month', '2027-01-01']] as [$group, $field, $from]) {
            $x = $c;
            $x[$group][] = ['from' => $from, $field => 13.0];
            self::assertNull($this->check($x), "$group ab $from");
        }
        $x = $c;
        $x['working_prices'][] = ['from' => '2026-11-30', 'ct_per_kwh' => 13.0];
        self::assertSame('2026-11-30', $this->check($x)['last_price_from'] ?? null, 'der Tag vor dem Fenster zählt nicht');
    }

    /**
     * v3.15.1 (#138) — Der Betrag für Modul 1 (§ 14a EnWG) kommt vom Netzbetreiber und sagt nichts über den Preis des Lieferanten:
     * Ist nur er für das neue Jahr eingetragen, bleibt der Hinweis, und `last_price_from` nennt den letzten Preis, nicht Modul 1.
     */
    public function testANewAmountForModuleOneAloneDoesNotAnswerIt(): void
    {
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Strom Musterstadt', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2026-03-01', 'ct_per_kwh' => 31.0]], 'base_prices' => [['from' => '2025-01-01', 'eur_per_month' => 11.0]],
            'grid_reduction' => [['from' => '2025-01-01', 'eur_per_year' => 140.0], ['from' => '2027-01-01', 'eur_per_year' => 155.0]]]);
        $c = $this->contracts->list('strom')[0];
        self::assertCount(2, $c['grid_reduction'], 'Vorbedingung: Modul 1 ab 01.01.2027 ist gespeichert');
        foreach (['2026-12-31', '2027-01-01', '2027-01-02', '2027-01-10'] as $day) {
            self::assertSame(['2027-01-01', '2026-03-01'], array_values(array_intersect_key($this->rule()->check('strom', $c, [$c], $day) ?? [],
                array_flip(['from', 'last_price_from']))), $day);
        }
        // ein neuer Preis des Lieferanten daneben beantwortet ihn wie bisher
        $c['base_prices'][] = ['from' => '2027-01-01', 'eur_per_month' => 12.0];
        self::assertNull($this->rule()->check('strom', $c, [$c], '2027-01-10'));
    }

    public function testAPriceGuaranteeBeyondNewYearAsksNothing(): void
    {
        self::assertNull($this->check(['price_guarantee_until' => '2027-06-30'] + $this->stored()));
        self::assertNull($this->check(['price_guarantee_until' => '2027-01-01'] + $this->stored()));
        self::assertNotNull($this->check(['price_guarantee_until' => '2026-12-31'] + $this->stored()), 'Garantie endet zum Jahresende');
    }

    public function testOffersFeedInMonthlyAndDynamicPricesAndContractsWithoutPriceAreLeftOut(): void
    {
        $c = $this->stored();
        self::assertNull($this->check(['is_shadow' => true] + $c), 'Angebot');
        self::assertNull($this->check(['price_model' => 'monthly'] + $c), 'Monatspreise');
        self::assertNull($this->check(['price_model' => 'dynamic'] + $c), 'dynamischer Tarif');
        self::assertNull($this->check(array_merge($c, ['working_prices' => [], 'base_prices' => []])), 'ohne Preis: „Preis fehlt“');
        // Einspeisung: ein Zähler in Betrieb, ein Vertrag mit altem Preis, aber die Vergütung steht fest
        $feed = (string)$this->meters->create('pv_einspeisung', ['name' => 'Einspeisung'])['id'];
        $f = ['meter_id' => $feed] + $c;
        self::assertNull($this->rule()->check('pv_einspeisung', $f, [$f], self::DEC), 'Einspeisung: feste Vergütung');
        self::assertNull($this->rule()->check('heizoel', $c, [$c], self::DEC), 'ohne Verträge');
    }

    /** Wer am 01.01. abrechnet, nach der Regel der Vertragsauswahl (coverageOf). */
    public function testOnlyTheContractThatAppliesOnNewYearsDayIsAsked(): void
    {
        $c = $this->stored();
        self::assertNull($this->check(['end' => '2026-12-31', 'auto_renews' => false] + $c), 'beendet ohne Verlängerung');
        self::assertNotNull($this->check(['end' => '2026-06-30'] + $c), 'weiterlaufend nach dem Ende (der Normalfall)');
        // Folgevertrag ab 01.01.: Der alte rechnet bis 31.12., der neue hat Preise ab seinem Beginn
        $next = ['id' => 'c_next', 'meter_id' => 'm_gas_default', 'start' => '2027-01-01', 'working_prices' => [['from' => '2027-01-01', 'ct_per_kwh' => 12.0]]];
        self::assertNull($this->check($c, self::DEC, [$c, $next]), 'abgelöst zum 01.01.');
        self::assertNull($this->check($next, self::DEC, [$c, $next]), 'der Folgevertrag hat seinen Preis');
        // ein anderer Zähler zählt nicht
        $other = ['meter_id' => 'm_strom_default'] + $next;
        self::assertNotNull($this->check($c, self::DEC, [$c, $other]));
    }

    public function testAMeterOutOfServiceAsksNothing(): void
    {
        $this->meters->update('gas', 'm_gas_default', ['active' => false]);
        self::assertNull($this->check());
    }

    /** Die Preislisten sind die von ContractService::cutDates (ohne Beginn, Ende und Abschläge): Gruppe, Fernwärme, Wasser. */
    public function testThePriceDatesAreTheCutsOfTheContract(): void
    {
        $c = ['start' => '2020-01-01',
            'working_prices' => [['from' => '2021-01-01', 'ct_per_kwh' => 1.0]], 'base_prices' => [['from' => '2021-02-01', 'eur_per_month' => 1.0]],
            'capacity_prices' => [['from' => '2021-03-01']], 'metering_prices' => [['from' => '2021-04-01']], 'grid_reduction' => [['from' => '2021-05-01']],
            'working_prices_by_meter' => ['m1' => [['from' => '2021-06-01']], 'm2' => [['from' => '2021-07-01'], ['from' => '2021-01-01']]],
            'trinkwasser' => ['working_prices' => [['from' => '2021-08-01']], 'base_prices' => [['from' => '2021-09-01']]],
            'schmutzwasser' => ['working_prices' => [['from' => '2021-10-01']], 'base_prices' => [['from' => '2021-11-01']]],
            'niederschlagswasser' => ['rates' => [['from' => '2021-12-01']]]];
        $want = ['2021-01-01', '2021-02-01', '2021-03-01', '2021-04-01', '2021-05-01', '2021-06-01', '2021-07-01', '2021-08-01',
                 '2021-09-01', '2021-10-01', '2021-11-01', '2021-12-01'];
        self::assertSame($want, NewYearPrice::priceDates($c));
        self::assertSame(array_merge(['2020-01-01'], $want), $this->contracts->cutDates([$c]), 'dieselben Listen wie die Schnitte');
        // Wasser und Gruppe: ein Preis ab 01.12. in einer Sparte bzw. bei einem Mitglied zählt
        $water = ['trinkwasser' => ['working_prices' => [['from' => '2026-12-01']]]] + $this->stored();
        self::assertNull($this->check($water));
        self::assertNull($this->check(['working_prices_by_meter' => ['m1' => [['from' => '2027-01-01']]]] + $this->stored()));
    }

    // ── Agenda: „Zu tun“, Kalender, Home Assistant ──────────────────────

    public function testTheAgendaListsItOnNewYearsDayDueInTheWindow(): void
    {
        $ev = $this->events(self::DEC);
        self::assertCount(1, $ev);
        $e = $ev[0];
        $cid = (string)$this->stored()['id'];
        self::assertSame(['new_year_price-' . $cid . '-2027', '2027-01-01', 'due', true, true],
            [$e['uid'], $e['date'], $e['severity'], $e['due_now'], $e['can_mark_done']]);
        self::assertSame('new_year_price-' . $cid . '-2027@2027-01-01', $e['occurrence'], 'ein Haken gilt für das Jahr');
        self::assertSame('#/utility/gas/contracts', $e['href']);
        self::assertSame(['gas', 'm_gas_default', $cid, 2027, '2027-01-01', '2026-04-01', '2027-01-31'],
            [$e['ref']['utility'], $e['ref']['meter_id'], $e['ref']['contract_id'], $e['ref']['year'], $e['ref']['price_from'],
             $e['ref']['last_price_from'], $e['ref']['until']]);
        self::assertSame('Gas: Preis ab 01.01.2027 fehlt (Gas Musterstadt)', $e['title']);
        self::assertTrue(AgendaService::isDated($e), 'im Kalender am 01.01.');
        self::assertCount(1, $this->events('2027-01-31'));
        self::assertSame([], $this->events('2026-11-30'));
        self::assertSame([], $this->events('2027-02-01'));
        // der Sensor „Zu tun“ in Home Assistant: dieselbe Agenda, abhakbar mit eigener Bedeutung
        $item = array_values(array_filter(Todo::summary($this->agenda()->events(90, self::DEC), '', self::DEC, 14, $this->i18n)['items'],
            fn($i) => $i['kind'] === NewYearPrice::KIND))[0] ?? null;
        self::assertNotNull($item);
        self::assertSame([true, 'price_unchanged', 'Abhaken heißt: Der Preis bleibt im neuen Jahr gleich.'],
            [$item['can_mark_done'], $item['done_means'], $item['done_hint']]);
    }

    public function testANewPriceDoesItFromTheData(): void
    {
        $c = $this->stored();
        $this->contracts->update('gas', (string)$c['id'], ['working_prices' => array_merge($c['working_prices'], [['from' => '2027-01-01', 'ct_per_kwh' => 12.0]])]);
        self::assertSame([], $this->events(self::DEC));
        self::assertSame($this->contracts->list('gas'), $this->rule()->decorate('gas', $this->contracts->list('gas'), $this->contracts->list('gas'), self::DEC));
    }

    /** Abgehakt („Preis bleibt gleich“): drängt nicht mehr, die Karte schweigt; im nächsten Jahr fragt es wieder. */
    public function testPriceStaysTheSameSilencesAgendaAndCardForTheYear(): void
    {
        // v3.15.0 (zr, L-ZR1) — Verlauf ohne Aufbewahrungsgrenze: Der Haken trägt den festen Tag DEC, und die Grenze (Vorgabe
        // 60 Monate) rechnet vom echten Heute. Ab dem 16.12.2031 räumte record() den Eintrag sofort wieder weg.
        $this->settings->set(['activity_keep_months' => 0]);
        $activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $agenda = $this->agenda();
        $agenda->attachActivity($activity);
        $e = $this->events(self::DEC, $agenda)[0];
        $activity->record(['action' => 'done', 'subject' => ['kind' => $e['kind'], 'uid' => $e['uid'], 'occurrence' => $e['occurrence']],
            'title_key' => $e['title_key'], 'params' => $e['params'], 'done_on' => self::DEC,
            'reason' => ['key' => 'activity.reason.priceUnchanged', 'params' => []]]);
        $after = $this->events(self::DEC, $agenda)[0];
        self::assertSame([false, false, 'upcoming'], [$after['due_now'], $after['can_mark_done'], $after['severity']]);
        self::assertSame('activity.reason.priceUnchanged', $after['done']['reason']['key'] ?? null);
        $all = $this->contracts->list('gas');
        self::assertArrayNotHasKey('new_year_price', $this->rule($activity)->decorate('gas', $all, $all, self::DEC)[0], 'Karte: dieselbe Regel');
        self::assertArrayHasKey('new_year_price', $this->rule()->decorate('gas', $all, $all, self::DEC)[0], 'ohne Verlauf offen');
        // ein Jahr später (Vertrag unverändert): ein neues Vorkommen, wieder offen
        $next = $this->events('2027-12-15', $agenda)[0] ?? null;
        self::assertNotNull($next);
        self::assertSame([true, '2028-01-01'], [$next['due_now'], $next['date']]);
    }

    /** Die Vertragskarte: das Feld nur, wo der Hinweis offen ist, mit UID und Vorkommen zum Abhaken. */
    public function testTheCardCarriesTheFieldOnlyWhereItApplies(): void
    {
        $all = $this->contracts->list('gas');
        $cid = (string)$all[0]['id'];
        $out = $this->rule()->decorate('gas', $all, $all, self::DEC)[0]['new_year_price'];
        self::assertSame(['year' => 2027, 'from' => '2027-01-01', 'last_price_from' => '2026-04-01', 'until' => '2027-01-31',
            'uid' => "new_year_price-$cid-2027", 'occurrence' => "new_year_price-$cid-2027@2027-01-01"], $out);
        self::assertSame($all, $this->rule()->decorate('gas', $all, $all, '2026-07-01'), 'außerhalb des Fensters unverändert');
    }

    /**
     * Abhaken über die Agenda (AgendaService::markDone sucht das Ereignis am heutigen Tag): nur im Fenster prüfbar. Der Vertrag
     * liegt dazu relativ zu heute; die Zeitreise am 15.12., 01.01. und 15.01. läuft diesen Test.
     */
    public function testMarkDoneRecordsPriceUnchanged(): void
    {
        $today = date('Y-m-d');
        if (NewYearPrice::year($today) === null) self::markTestSkipped('nur vom 01.12. bis 31.01. (Fenster des Hinweises)');
        $activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $agenda = $this->agenda();
        $agenda->attachActivity($activity);
        $e = $this->events($today, $agenda)[0];
        $r = $agenda->markDone(['uid' => $e['uid'], 'occurrence' => $e['occurrence']]);
        self::assertSame(['done', NewYearPrice::KIND, 'activity.reason.priceUnchanged'],
            [$r['entry']['action'], $r['entry']['subject']['kind'], $r['entry']['reason']['key']]);
        self::assertFalse($this->events($today, $agenda)[0]['due_now']);
    }

    /** Was die API-Referenz sagt (DE und EN, an der Marke), halten die Konstanten und die Felder (Lektion 31). */
    public function testTheApiReferenceStatesWindowFieldsAndReason(): void
    {
        $fields = ['`new_year_price`', '`ref.year`', '`ref.price_from`', '`ref.last_price_from`', '`ref.until`', '`year`', '`from`',
                   '`last_price_from`', '`until`', '`uid`', '`occurrence`', '`activity.reason.priceUnchanged`', '`can_mark_done`'];
        $from = substr(NewYearPrice::WINDOW_FROM, 3) . '.' . substr(NewYearPrice::WINDOW_FROM, 0, 2) . '.';
        $until = substr(NewYearPrice::WINDOW_UNTIL, 3) . '.' . substr(NewYearPrice::WINDOW_UNTIL, 0, 2) . '.';
        $want = [
            'docs/referenz/api.md' => [...$fields, "vom $from bis $until", "ab dem $from des Vorjahres", '„Preis bleibt gleich“'],
            'docs/en/referenz/api.md' => [...$fields, 'from 01 December to 31 January', 'from 01 December of the year before',
                '“price stays the same”'],
        ];
        self::assertSame(['12-01', '01-31'], [NewYearPrice::WINDOW_FROM, NewYearPrice::WINDOW_UNTIL], 'die EN-Fassung nennt die Tage ausgeschrieben');
        foreach ($want as $rel => $phrases) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: new-year-price \(NewYearPriceTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $rel);
            $text = preg_replace('/\s+/u', ' ', $m[1]) ?? '';
            foreach ($phrases as $p) self::assertStringContainsString($p, $text, "$rel: $p");
        }
        self::assertSame('Preis bleibt gleich', $this->i18n->t('activity.reason.priceUnchanged'));
    }

    /** Die Anleitung (Überblick, DE und EN) nennt Fenster und Knöpfe mit ihren Namen aus den Katalogen (Lektion 113). */
    public function testTheOverviewNamesWindowAndButtons(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['de' => ['docs/verstehen/00-overview.md', ['vom 01.12. bis 31.01.', 'seit dem 01.12.', '„Rückgängig“'], ['„', '“']],
                  'en' => ['docs/en/verstehen/00-overview.md', ['from 01 December to 31 January', 'since 01 December', '“Undo”'], ['“', '”']]]
                 as $lang => [$rel, $phrases, [$open, $close]]) {
            $cat = json_decode((string)file_get_contents("$root/public/locales/$lang.json"), true, 512, JSON_THROW_ON_ERROR);
            foreach (['todo.title', 'contracts.card.newYearPriceAdd', 'dashboard.todo.newYearPriceKeep'] as $key) {
                $v = $cat;
                foreach (explode('.', $key) as $p) $v = $v[$p] ?? null;
                self::assertIsString($v, "$lang: $key");
                $phrases[] = $open . $v . $close;
            }
            $md = (string)file_get_contents("$root/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: new-year-price-user \(NewYearPriceTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $rel);
            $text = preg_replace('/\s+/u', ' ', $m[1]) ?? '';
            foreach ($phrases as $p) self::assertStringContainsString($p, $text, "$rel: $p");
        }
    }

    public function testTheKindIsManualAndHasItsMeaning(): void
    {
        self::assertContains(NewYearPrice::KIND, AgendaService::KINDS);
        self::assertContains(NewYearPrice::KIND, ActivityService::MANUAL_KINDS);
        self::assertSame('price_unchanged', ActivityService::doneMeans(NewYearPrice::KIND));
        self::assertArrayHasKey('price_unchanged', Todo::HINTS);
    }
}
