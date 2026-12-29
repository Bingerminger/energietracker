<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\BaseRules;
use Energietracker\Country\De\DeData;
use Energietracker\Country\Registry;
use Energietracker\Services\ActivityService;
use Energietracker\Services\AgendaService;
use Energietracker\Services\BenchmarkService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\NewYearPrice;
use Energietracker\Services\RecommendationService;
use Energietracker\Services\ReminderService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (st27, E102, L-ST27-1) — Stromsteuer 2027 in „Zu tun“ und an der Vertragskarte:
 *   - „Neues Jahr ohne neuen Preis“ fragt bei einer Steueränderung zum 01.01. auch bei einer Preisgarantie, und erst ein
 *     Preis ab dem 01.01. zählt als neu (F5, F5.1); der Treffer nennt die Änderung (`tax_change`, F10: nur Anzeige).
 *   - „Stand am Preiswechsel ablesen“ auch bei einer Steueränderung (`trigger: tax`) und bei offener Frage nach dem neuen
 *     Preis (`trigger: new_year_price`); „Preis bleibt gleich“ beendet beide (F4.1).
 * Feste Tage, erfundener Haushalt: Strom, Vertrag seit 01.01.2026 ohne Ende, Arbeitspreis 30 ct und Grundpreis ab dem Beginn,
 * Stände am 01.01. und 01.12.2026.
 */
#[CoversClass(NewYearPrice::class)]
#[CoversClass(AgendaService::class)]
final class ElectricityTax2027Test extends ServiceTestCase
{
    private const DEC = '2026-12-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setReadings('strom', 'm_strom_default', [['date' => '2026-01-01', 'counter' => 1000.0], ['date' => '2026-12-01', 'counter' => 4300.0]]);
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Strom Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0]], 'base_prices' => [['from' => '2026-01-01', 'eur_per_month' => 12.0]]]);
    }

    private function stored(): array
    {
        return $this->contracts->list('strom')[0];
    }

    private function rule(?\Energietracker\Country\Charges $country = null, ?ActivityService $activity = null): NewYearPrice
    {
        return new NewYearPrice($this->contracts, $this->meters, $activity, $country ?? Registry::for('DE'));
    }

    private function check(array $contract, string $today = self::DEC, ?\Energietracker\Country\Charges $country = null, string $u = 'strom'): ?array
    {
        return $this->rule($country)->check($u, $contract, [$contract], $today);
    }

    private function agenda(?ActivityService $activity = null): AgendaService
    {
        $recs = new RecommendationService($this->store, $this->meters, $this->consumption, $this->settings,
            new BenchmarkService($this->consumption, $this->meters, $this->settings, $this->i18n),
            new DeliveryService($this->store, $this->meters, $this->i18n), $this->i18n);
        $a = new AgendaService($this->settings, $this->meters, $this->readings, $this->contracts, $this->consumption,
            new ReminderService($this->store, $this->settings, $this->i18n), $recs, $this->i18n,
            new TenancyService($this->store, $this->meters, $this->i18n));
        if ($activity !== null) $a->attachActivity($activity);
        return $a;
    }

    /** @return list<array<string,mixed>> */
    private function events(string $kind, string $today, ?AgendaService $agenda = null): array
    {
        return array_values(array_filter(($agenda ?? $this->agenda())->events(90, $today), fn($e) => $e['kind'] === $kind));
    }

    // ── „Neues Jahr ohne neuen Preis“ (F5, F5.1, F10) ──────────────────

    public function testWithTheTaxChangeAGuaranteeNoLongerSilencesTheQuestion(): void
    {
        $c = ['price_guarantee_until' => '2027-06-30'] + $this->stored();
        $hit = $this->check($c);
        self::assertNotNull($hit, 'Garantie über den 01.01.2027, die Stromsteuer sinkt: fragen');
        self::assertSame(['electricity_tax', '2027-01-01', 'down', 20.5, 1.0, ['source' => 'de.enwg.118.55']],
            [$hit['tax_change']['tax'], $hit['tax_change']['on'], $hit['tax_change']['direction'], $hit['tax_change']['rate_before'],
             $hit['tax_change']['rate_after'], $hit['tax_change']['pass_on']]);
        // F10: nur zur Anzeige. (20,50 − 1,00) €/MWh = 1,95 ct/kWh netto; mit 19 % Umsatzsteuer 2,3205 → 2,32 ct/kWh
        self::assertSame([1.95, 19.0, 2.32], [$hit['tax_change']['ct_per_kwh_net'], $hit['tax_change']['vat_pct'], $hit['tax_change']['ct_per_kwh_gross']]);
        // ohne Länderkern (oder in einem Land ohne Regel) und bei Gas bleibt C1, wie es war
        self::assertNull((new NewYearPrice($this->contracts, $this->meters))->check('strom', $c, [$c], self::DEC), 'ohne Länderkern');
        self::assertNull($this->check($c, self::DEC, Registry::for('AT')), 'Österreich');
        self::assertArrayNotHasKey('tax_change', $this->check($this->stored(), self::DEC, Registry::for('AT')) ?? [], 'ohne Steuer kein Feld');
    }

    public function testWithTheTaxChangeOnlyAPriceFromTheDayItselfIsNew(): void
    {
        $c = $this->stored();
        $dec = $c;
        $dec['working_prices'][] = ['from' => '2026-12-15', 'ct_per_kwh' => 31.0];
        self::assertSame('2026-12-15', $this->check($dec)['last_price_from'] ?? null, 'Preis ab 15.12.: die Steuer ändert sich danach noch');
        self::assertNull($this->check($dec, self::DEC, Registry::for('AT')), 'ohne Steuer zählt ein Preis ab 01.12. (C1)');
        foreach ([['working_prices', 'ct_per_kwh'], ['base_prices', 'eur_per_month']] as [$group, $field]) {
            $jan = $c;
            $jan[$group][] = ['from' => '2027-01-01', $field => 28.0];
            self::assertNull($this->check($jan), "$group ab 01.01.2027 beantwortet es");
        }
    }

    /** v3.15.1 (#138) — auch mit der Steueränderung 2027 beendet ein neuer Betrag für Modul 1 allein den Hinweis nicht (Regel und „Zu tun“). */
    public function testANewAmountForModuleOneAloneDoesNotAnswerIt(): void
    {
        $this->contracts->update('strom', (string)$this->stored()['id'], ['grid_reduction' => [['from' => '2027-01-01', 'eur_per_year' => 155.0]]]);
        foreach (['2026-12-31', '2027-01-01', '2027-01-10'] as $day) {
            $hit = $this->check($this->stored(), $day);
            self::assertSame(['2026-01-01', 'down'], [$hit['last_price_from'] ?? null, $hit['tax_change']['direction'] ?? null], $day);
            self::assertCount(1, $this->events(NewYearPrice::KIND, $day), "$day: steht in „Zu tun“");
        }
        $this->contracts->update('strom', (string)$this->stored()['id'], ['working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0], ['from' => '2027-01-01', 'ct_per_kwh' => 27.7]]]);
        self::assertNull($this->check($this->stored(), '2027-01-10'), 'der neue Arbeitspreis beantwortet ihn');
        self::assertSame([], $this->events(NewYearPrice::KIND, '2027-01-10'));
    }

    public function testTheReturnIn2028AsksAgainWithoutTheDutyToPassItOn(): void
    {
        $c = ['price_guarantee_until' => '2028-06-30'] + $this->stored();
        $c['working_prices'][] = ['from' => '2027-01-01', 'ct_per_kwh' => 27.7];
        self::assertNull($this->check($c, '2027-01-15'), '2027 beantwortet');
        $hit = $this->check($c, '2027-12-15');
        self::assertSame(['2028-01-01', 'up', 2028], [$hit['tax_change']['on'] ?? null, $hit['tax_change']['direction'] ?? null, $hit['year'] ?? null]);
        self::assertTrue(array_key_exists('pass_on', $hit['tax_change']) && $hit['tax_change']['pass_on'] === null,
            '2028: der Vertrag entscheidet, keine Pflicht zur Weitergabe');
    }

    /**
     * Der Länderkern als Funktion wird erst beim ersten Gebrauch gefragt (bootstrap.php baut den ContractController beim Aufbau
     * der Routen, bevor App::handle die Sprache wählt; CorruptDataFileTest), danach nur einmal.
     */
    public function testACountryGivenAsAFunctionIsAskedOnFirstUseOnly(): void
    {
        $calls = 0;
        $rule = new NewYearPrice($this->contracts, $this->meters, null, function () use (&$calls) { $calls++; return Registry::for('DE'); });
        self::assertSame(0, $calls, 'beim Bau nicht gefragt');
        $c = ['price_guarantee_until' => '2027-06-30'] + $this->stored();
        self::assertSame('down', $rule->check('strom', $c, [$c], self::DEC)['tax_change']['direction'] ?? null);
        $rule->check('strom', $c, [$c], '2027-12-15');
        self::assertSame(1, $calls, 'einmal gefragt');
    }

    /** Die Naht im Konstruktor: eine erfundene Steuer auf Gas zum 01.01.2031 schaltet die Regel ohne die Daten des Moduls ein. */
    public function testTheSeamSwitchesTheRuleWithInventedValues(): void
    {
        $gas = new class extends BaseRules {
            public function taxChanges(string $utility, string $from, string $to): array
            {
                $on = '2031-01-01';
                return $utility === 'gas' && $from <= $on && $on <= $to
                    ? [['tax' => 'energy_tax', 'on' => $on, 'rate_before' => 5.5, 'rate_after' => 7.0, 'unit' => 'EUR/MWh',
                        'direction' => 'up', 'source' => 'x.test', 'pass_on' => null]] : [];
            }
        };
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt', 'start' => '2030-01-01',
            'working_prices' => [['from' => '2030-01-01', 'ct_per_kwh' => 10.0]], 'price_guarantee_until' => '2031-12-31']);
        $g = $this->contracts->list('gas')[0];
        $hit = $this->rule($gas)->check('gas', $g, [$g], '2030-12-15');
        self::assertSame(['energy_tax', 0.15], [$hit['tax_change']['tax'] ?? null, $hit['tax_change']['ct_per_kwh_net'] ?? null]);
        self::assertSame(['vat_pct' => null, 'ct_per_kwh_gross' => null], array_intersect_key($hit['tax_change'], ['vat_pct' => 1, 'ct_per_kwh_gross' => 1]),
            'ohne Satz der Umsatzsteuer kein Bruttowert');
        self::assertNull($this->rule(Registry::base())->check('gas', $g, [$g], '2030-12-15'), 'ohne Regel: Garantie gilt');
    }

    public function testTheCardAndTheAgendaCarryTheChange(): void
    {
        $this->contracts->update('strom', (string)$this->stored()['id'], ['price_guarantee_until' => '2027-06-30']);
        $all = $this->contracts->list('strom');
        $card = $this->rule()->decorate('strom', $all, $all, self::DEC)[0]['new_year_price'] ?? null;
        self::assertSame(['2027-01-01', 'down', '2027-06-30'], [$card['from'] ?? null, $card['tax_change']['direction'] ?? null, $card['guarantee_until'] ?? null], 'Vertragskarte');
        $ev = $this->events(NewYearPrice::KIND, self::DEC);
        self::assertCount(1, $ev);
        self::assertSame('2027-06-30', $ev[0]['ref']['guarantee_until'] ?? null, 'Agenda: die Garantie, nach der gefragt wird');
        $noGuarantee = $this->stored();
        unset($noGuarantee['price_guarantee_until']);
        self::assertArrayNotHasKey('guarantee_until', $this->check(['price_guarantee_until' => null] + $noGuarantee) ?? [], 'ohne Garantie kein Feld');
        self::assertSame([1.95, 2.32, 'de.enwg.118.55'], [$ev[0]['ref']['tax_change']['ct_per_kwh_net'] ?? null,
            $ev[0]['ref']['tax_change']['ct_per_kwh_gross'] ?? null, $ev[0]['ref']['tax_change']['pass_on']['source'] ?? null]);
        self::assertSame('Strom: Preis ab 01.01.2027 fehlt (Strom Musterstadt)', $ev[0]['title'], 'Titel wie C1');
    }

    // ── „Stand am Preiswechsel ablesen“ (F2, F4) ───────────────────────

    public function testTheTaxChangeAsksForAReadingAroundNewYear(): void
    {
        $ev = $this->events('price_change_reading', '2026-12-29');
        self::assertCount(1, $ev, 'Strom, Steuer sinkt zum 01.01.2027, kein Stand nahe am Tag');
        self::assertSame(['2027-01-01', 'due', 'tax', '2026-12-29', '2027-01-04', 'down'],
            [$ev[0]['date'], $ev[0]['severity'], $ev[0]['ref']['trigger'], $ev[0]['ref']['near_from'], $ev[0]['ref']['near_until'],
             $ev[0]['ref']['tax_change']['direction']]);
        self::assertSame('Strom: Stand am Preiswechsel ablesen, 01.01.2027 (Strom Musterstadt)', $ev[0]['title'], 'Titel wie bisher');
        $this->setReadings('strom', 'm_strom_default', [['date' => '2026-01-01', 'counter' => 1000.0], ['date' => '2026-12-31', 'counter' => 4400.0]]);
        self::assertSame([], $this->events('price_change_reading', '2027-01-01'), 'Stand am 31.12.: erledigt');
        // die Rückkehr zum 01.01.2028 fragt wieder
        $this->contracts->update('strom', (string)$this->stored()['id'], ['working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0],
            ['from' => '2027-01-01', 'ct_per_kwh' => 27.7]]]);
        $back = $this->events('price_change_reading', '2027-12-30');
        self::assertSame(['2028-01-01', 'tax', 'up'], [$back[0]['date'] ?? null, $back[0]['ref']['trigger'] ?? null, $back[0]['ref']['tax_change']['direction'] ?? null]);
    }

    public function testAnOpenNewYearQuestionAsksForAReadingAlso(): void
    {
        // Gas: keine Steuer, aber die Frage nach dem neuen Preis ist offen
        $this->setReadings('gas', 'm_gas_default', [['date' => '2026-01-01', 'counter' => 100.0], ['date' => '2026-12-01', 'counter' => 1400.0]]);
        $this->contracts->create('gas', ['meter_id' => 'm_gas_default', 'provider' => 'Gas Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0]]]);
        $gas = array_values(array_filter($this->events('price_change_reading', '2026-12-30'), fn($e) => $e['ref']['utility'] === 'gas'));
        self::assertSame(['2027-01-01', 'new_year_price'], [$gas[0]['date'] ?? null, $gas[0]['ref']['trigger'] ?? null]);
        self::assertArrayNotHasKey('tax_change', $gas[0]['ref']);
        // ein eingetragener Arbeitspreis ab 01.01. beantwortet die Frage, die Erinnerung bleibt (Auslöser price)
        $g = $this->contracts->list('gas')[0];
        $this->contracts->update('gas', (string)$g['id'], ['working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 10.0], ['from' => '2027-01-01', 'ct_per_kwh' => 11.0]]]);
        $gas = array_values(array_filter($this->events('price_change_reading', '2026-12-30'), fn($e) => $e['ref']['utility'] === 'gas'));
        self::assertSame('price', $gas[0]['ref']['trigger'] ?? null);
    }

    /**
     * F7 A: Wasser bleibt draußen wie bisher (Preise je Sparte, über das Jahr gleichmäßiger Verbrauch): Die offene Frage nach dem
     * neuen Wasserpreis löst keine Erinnerung an den Stand aus. Die Frage selbst (C1) bleibt.
     */
    public function testWaterGetsNoReadingFromTheOpenQuestion(): void
    {
        $this->setReadings('wasser', 'm_wasser_default', [['date' => '2026-01-01', 'counter' => 100.0], ['date' => '2026-12-01', 'counter' => 190.0]]);
        $this->contracts->create('wasser', ['meter_id' => 'm_wasser_default', 'provider' => 'Wasser Musterstadt', 'start' => '2026-01-01',
            'trinkwasser' => ['working_prices' => [['from' => '2026-01-01', 'ct_per_m3' => 250.0]]]]);
        $water = fn(string $kind) => array_values(array_filter($this->events($kind, '2026-12-30'), fn($e) => $e['ref']['utility'] === 'wasser'));
        self::assertCount(1, $water(NewYearPrice::KIND), 'C1 fragt nach dem Wasserpreis');
        self::assertSame([], $water('price_change_reading'), 'keine Erinnerung an den Stand für Wasser');
    }

    /** F4.1: „Preis bleibt gleich“ (Haken des Jahres) beendet die Erinnerung aus Steuer und offener Frage, nicht aus einer Preiszeile. */
    public function testPriceStaysTheSameEndsTheReadingFromTaxAndQuestion(): void
    {
        $activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $agenda = $this->agenda($activity);
        $ny = $this->events(NewYearPrice::KIND, '2026-12-30', $agenda)[0];
        $activity->record(['action' => 'done', 'subject' => ['kind' => $ny['kind'], 'uid' => $ny['uid'], 'occurrence' => $ny['occurrence']],
            // abgehakt an einem festen Tag in der Vergangenheit (ActivityService lehnt einen Tag nach heute ab; der Test läuft
            // auch in der Zeitreise, etwa am 01.12.2026)
            'title_key' => $ny['title_key'], 'params' => $ny['params'], 'done_on' => '2025-12-15',
            'reason' => ['key' => 'activity.reason.priceUnchanged', 'params' => []]]);
        self::assertSame([], $this->events('price_change_reading', '2026-12-30', $agenda), 'Preis bleibt gleich: nichts zu teilen');
        $c = $this->stored();
        $this->contracts->update('strom', (string)$c['id'], ['working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0], ['from' => '2027-01-01', 'ct_per_kwh' => 27.7]]]);
        $ev = $this->events('price_change_reading', '2026-12-30', $agenda);
        self::assertSame('price', $ev[0]['ref']['trigger'] ?? null, 'eine eingetragene Zeile bleibt ein Preiswechsel');
    }

    /** Die Doku (Überblick und API-Referenz, DE und EN, je an ihrer Marke) sagt, was die Regel tut (Lektion 31, 99). */
    public function testTheDocsStateTriggersFieldsAndTheLaw(): void
    {
        $root = dirname(__DIR__, 3);
        $want = [
            ['docs/verstehen/00-overview.md', 'price-change-triggers', ['eingetragenen Arbeitspreis', 'Steueränderung auf den Arbeitspreis',
                '01.01.2027', '01.01.2028', '„Preis bleibt gleich“ beendet die beiden letzten']],
            ['docs/en/verstehen/00-overview.md', 'price-change-triggers', ['entered working price', 'tax change on the working price',
                '01 January 2027', '01 January 2028', '“Price stays the same” ends the last two']],
            ['docs/referenz/api.md', 'tax-change', ['`ref.tax_change`', '`new_year_price.tax_change`', '`pass_on`', '`ct_per_kwh_net`',
                '`ct_per_kwh_gross`', '`de.enwg.118.55`', '20,50 → 1,00 €/MWh am 01.01.2027', '`get_deadlines` liest dazu `ref.trigger`',
                'Herkunft `law`']],
            ['docs/en/referenz/api.md', 'tax-change', ['`ref.tax_change`', '`new_year_price.tax_change`', '`pass_on`', '`ct_per_kwh_net`',
                '`ct_per_kwh_gross`', '`de.enwg.118.55`', '20.50 → 1.00 €/MWh on 01 January 2027', '`get_deadlines` also reads `ref.trigger`',
                'basis `law`']],
            // die Seite Rechtsgrundlagen: Fundstelle, Wortlaut (DE) und „keine Ausnahme für Preisgarantien“
            ['docs/referenz/rechtsgrundlagen.md', 'electricity-tax-2027-law', [DeData::SOURCES['de.stromstg.16.2']['url'], 'BGBl. 2026 I Nr. 393',
                '„Die Steuer beträgt 20,50 Euro für eine Megawattstunde.“', '1. Januar 2027 bis zum 31. Dezember 2027 1,00 Euro für eine Megawattstunde',
                'Eine Ausnahme für Preisgarantien sieht das Gesetz nicht vor.', '„§ 41 Absatz 6 ist anzuwenden“', 'Hinweis, keine Rechtsberatung.']],
            ['docs/en/referenz/rechtsgrundlagen.md', 'electricity-tax-2027-law', [DeData::SOURCES['de.stromstg.16.2']['url'], 'BGBl. 2026 I Nr. 393',
                '20.50 euros per megawatt hour', '1.00 euro per megawatt hour from 1 January 2027 to 31 December 2027',
                'The law makes no exception for price guarantees.', 'A note, not legal advice.']],
        ];
        foreach ($want as [$rel, $mark, $phrases]) {
            $md = (string)file_get_contents("$root/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: ' . $mark . ' \(ElectricityTax2027Test\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $rel);
            $text = (string)preg_replace('/\s+/u', ' ', $m[1]);
            foreach ($phrases as $p) self::assertStringContainsString($p, $text, "$rel: $p");
        }
        // die Zahlen im Überblick rechnet die Regel nach (F10): 1,95 und rund 2,32 ct/kWh
        $c = ['price_guarantee_until' => '2027-06-30'] + $this->stored();
        $t = $this->check($c)['tax_change'];
        self::assertSame([1.95, 2.32], [$t['ct_per_kwh_net'], $t['ct_per_kwh_gross']]);
        foreach (['docs/verstehen/00-overview.md' => '1,95 ct/kWh, mit Umsatzsteuer rund 2,32 ct/kWh', 'docs/en/verstehen/00-overview.md' => '1.95 ct/kWh, about 2.32 ct/kWh with VAT'] as $rel => $p) {
            self::assertStringContainsString($p, (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$rel")), $rel);
        }
    }

    /** Monatspreise wie C1 ausgenommen; der dynamische Tarif ist nur ein Angebot (Schattenvertrag) und rechnet nicht ab. */
    public function testNoReadingForMonthlyDynamicANewContractOrAnotherCountry(): void
    {
        $c = $this->stored();
        $this->contracts->update('strom', (string)$c['id'], ['price_model' => 'monthly']);
        self::assertSame('monthly', $this->stored()['price_model'] ?? null);
        self::assertSame([], $this->events('price_change_reading', '2026-12-30'), 'Monatspreise');
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Strom Neustadt', 'start' => '2027-01-01',
            'working_prices' => [['from' => '2027-01-01', 'ct_per_kwh' => 28.0]]]);
        self::assertSame([], $this->events('price_change_reading', '2026-12-30'), 'Beginn eines Vertrags ist kein Preiswechsel');
        $this->store->write('strom/contracts.json', []);
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Strom Musterstadt', 'start' => '2026-01-01',
            'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 30.0]], 'price_guarantee_until' => '2027-06-30']);
        $this->settings->set(['country' => 'AT']);
        self::assertSame([], $this->events('price_change_reading', '2026-12-30'), 'Österreich: keine Steuer, Garantie: keine Frage');
        self::assertSame([], $this->events(NewYearPrice::KIND, self::DEC), 'Österreich: Garantie gilt wie in C1');
    }
}
