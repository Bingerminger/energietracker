<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Countries;
use Energietracker\Config\Rights;
use Energietracker\Country\BaseRules;
use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (E72) — EEG 2027 im Länderkern. Paket eeg: beschlossen, nicht verkündet (nur Stand und Schalter). Paket eeg2:
 * verkündet im BGBl. 2026 I Nr. 426 am 23.12.2026, in Kraft am 01.01.2027 (Art. 9). Die Werte stehen nach dem Tag der
 * Inbetriebnahme: Grenze der Einspeisung (§ 9), anzulegender Wert (§ 48 Abs. 2), Absenkung (§ 49), Abzug (§ 53 Abs. 2),
 * Anspruch (§ 21). Die Zahlungen stehen unter dem Vorbehalt der EU-Genehmigung (§ 104), die Grenze nicht.
 * Kein Test hängt am heutigen Datum.
 */
#[CoversClass(DeRules::class)]
#[CoversClass(DeData::class)]
#[CoversClass(BaseRules::class)]
final class DeEeg2027Test extends TestCase
{
    private const DOCS = ['docs/verstehen/12-pv.md', 'docs/en/verstehen/12-pv.md', 'docs/referenz/rechtsgrundlagen.md',
        'docs/en/referenz/rechtsgrundlagen.md', 'docs/referenz/api.md', 'docs/en/referenz/api.md'];

    /** Erfundene Werte (nicht die des Gesetzes) für die Regel ohne Daten des Moduls. */
    private const INVENTED_ROWS = [
        ['valid_from' => '2031-03-01', 'valid_to' => null, 'value' => ['share' => 0.4, 'always_from_kw' => 15.0], 'source' => 'de.eeg.2027'],
    ];

    private static function tables(): array
    {
        return ['tariff' => DeData::FEED_IN_TARIFF, 'value' => DeData::NEW_PV_VALUE_CT, 'degression' => DeData::NEW_PV_DEGRESSION,
                'deduction' => DeData::NEW_PV_DEDUCTION_CT];
    }

    public function testTheLawIsPromulgatedWithItsGazetteAndTheStateAidSwitch(): void
    {
        $law = DeData::EEG_2027;
        self::assertSame(['stage', 'promulgated_on', 'in_force_from', 'state_aid_approved_on', 'state_aid_source', 'changes', 'source'], array_keys($law));
        self::assertSame(['promulgated', '2026-12-23', '2027-01-01'], [$law['stage'], $law['promulgated_on'], $law['in_force_from']],
            'verkündet am Tag der Ausgabe des BGBl, in Kraft nach Art. 9');
        self::assertNull($law['state_aid_approved_on'], 'Schalter § 104: leer bis zur Bekanntmachung im Bundesanzeiger');
        self::assertSame('de.eeg.104', $law['state_aid_source']);
        $src = DeData::SOURCES[$law['source']];
        self::assertStringContainsString('BGBl. 2026 I Nr. 426', $src['norm']);
        self::assertSame('https://www.recht.bund.de/bgbl/1/2026/426/VO.html', $src['url']);
        self::assertSame(['2026-12-23', 'W', true], [$src['checked_on'], $src['status'], $src['cite']]);
        self::assertNull(Rights::rule('DE', $law['source']), 'keine Regel der Rechte-Prüfungen');
        foreach (['de.eeg.9.2' => '§ 9 Abs. 2', 'de.eeg.21.1' => '§ 21 Abs. 1', 'de.eeg.48.2' => '§ 48 Abs. 2', 'de.eeg.49' => '§ 49',
                  'de.eeg.53.2' => '§ 53 Abs. 2', 'de.eeg.104' => '§ 104'] as $key => $para) {
            self::assertStringStartsWith($para, DeData::SOURCES[$key]['norm'], $key);
            self::assertStringContainsString('BGBl. 2026 I Nr. 426', DeData::SOURCES[$key]['norm'], $key);
            self::assertSame('2026-12-23', DeData::SOURCES[$key]['checked_on'], $key);
        }
        // L-EEG2-1 F3: die Kette rechnet die App; maßgeblich ist die Bundesnetzagentur, geprüft am Tag vor der ersten Absenkung
        self::assertStringContainsString('berechnet nach § 49 EEG 2027; maßgeblich ist die Veröffentlichung der Bundesnetzagentur', DeData::SOURCES['de.eeg.49']['norm']);
        self::assertSame('2027-07-31', DeData::META['NEW_PV_DEGRESSION']['next_review']);
        self::assertSame('2027-01-01', DeData::META['EEG_2027']['next_review']);
    }

    /** § 9 Abs. 2, 2b: am Tag der Inbetriebnahme; vor 2027 altes Recht (§ 100 Abs. 1), andere Länder ohne Grenze. */
    public function testTheFeedInLimitAppliesFromCommissioningIn2027(): void
    {
        $de = Registry::for('DE')->charges();
        self::assertNull($de->newPvFeedInCap('2026-12-31'), 'vor 2027 in Betrieb: altes Recht, nichts im Länderkern');
        foreach (['2027-01-01', '2029-06-30', '2035-01-01'] as $on) {
            self::assertSame(['status' => 'in_force', 'share' => 0.5, 'always_from_kw' => 20.0, 'always_below_kw' => 100.0, 'source' => 'de.eeg.9.2'],
                $de->newPvFeedInCap($on), $on);
        }
        foreach (['AT', 'CH', 'NL'] as $c) {
            self::assertNull(Registry::for($c)->charges()->newPvFeedInCap('2027-06-01'), $c);
            self::assertNull(Registry::for($c)->charges()->newPvFeedIn('2027-06-01', 9.9), $c);
        }
    }

    /**
     * v3.15.1 (#148) — die Oberfläche fragt nach dem Smart Meter nur, wo es eine Grenze der Einspeisung gibt: Merkmal `feed_in_cap` des
     * Länderkerns, am Länderprofil (GET /api/countries) nur dort, wo der Kern eine Grenze nennt.
     */
    public function testOnlyACountryWithALimitSaysSoInItsProfile(): void
    {
        $with = [];
        foreach (Countries::all() as $p) {
            $r = Registry::for($p['code']);
            self::assertSame($r->charges()->newPvFeedInCap('2027-06-01') !== null, $r->has('feed_in_cap'), $p['code'] . ': Merkmal und Regel');
            self::assertSame($r->has('feed_in_cap'), $p['feed_in_cap'] ?? false, $p['code'] . ': Profil');
            if (array_key_exists('feed_in_cap', $p)) $with[] = $p['code'];
        }
        self::assertSame(['DE'], $with, 'andere Profile ohne das Feld');
    }

    /** Wer die Grenze hat: unter 20 kW bis zum Smart Meter, 20 bis unter 100 kW immer, ab 100 kW und Steckersolar nie. */
    public function testWhoHasTheLimit(): void
    {
        $de = Registry::for('DE')->charges();
        $cap = $de->newPvFeedInCap('2027-03-01');
        $cases = [
            ['yes', 9.9, 'none'], ['no', 9.9, 'always'], ['open', 9.9, 'range'],
            ['yes', 19.99, 'none'], ['yes', 20.0, 'always'], ['open', 20.0, 'always'], ['yes', 99.9, 'always'],
            ['yes', 100.0, 'none'], ['no', 100.0, 'none'], ['open', 250.0, 'none'],
            ['yes', null, 'range'], ['open', null, 'range'], ['no', null, 'always'],
        ];
        foreach ($cases as [$sm, $kwp, $want]) self::assertSame($want, $de->feedInCapApplies($cap, $sm, $kwp), "$sm " . var_export($kwp, true));
        // § 9 Abs. 2 letzter Satz: nicht für Steckersolargeräte, auch ohne Smart Meter
        self::assertSame('none', $de->feedInCapApplies($cap, 'no', 0.8, true));
        // dieselbe Regel für jedes Land (sie liest nur die Felder der Grenze)
        self::assertSame('always', Registry::base()->charges()->feedInCapApplies($cap, 'no', 9.9));
    }

    /**
     * Handrechnung (Bericht eeg2): Vergütung = anzulegender Wert nach § 48 Abs. 2, gekürzt nach § 49 (ab 01.08.2027 je Halbjahr
     * × 0,99, ungerundet verkettet, auf zwei Stellen), minus Abzug nach § 53 Abs. 2 im Jahr der Zahlung.
     *   IBN 03/2027 (n=0): 8 − 1 = 7,00 (2027, 2028); 7,5 − 0,5 = 7,00 (2029); 7,4 − 0,4 = 7,00 (2030)
     *   IBN 09/2027 (n=1): 8 × 0,99 = 7,92 − 1 = 6,92; 7,5 × 0,99 = 7,425 → 7,43 − 0,5 = 6,93; 7,4 × 0,99 = 7,326 → 7,33 − 0,4 = 6,93
     *   IBN 03/2028 (n=2): 8 × 0,9801 = 7,8408 → 7,84 − 1 = 6,84; 7,5 × 0,9801 = 7,35075 → 7,35 − 0,5 = 6,85; 7,4 × 0,9801 = 7,25274 → 7,25 − 0,4 = 6,85
     *   IBN 03/2029 (n=4): 7 × 0,99⁴ = 6,72417 → 6,72 − 0,5 = 6,22; 6,9 × 0,99⁴ = 6,62811 → 6,63 − 0,4 = 6,23
     *   IBN 01/2030 (n=5): 6,4 × 0,99⁵ = 6,08634 → 6,09 − 0,4 = 5,69
     */
    public function testTheRateOfANewSystemByHand(): void
    {
        $de = Registry::for('DE')->charges();
        $years = fn(array $r): array => array_map(fn($y) => [$y['year'], $y['value_ct'], $y['deduction_ct'], $y['ct']], $r['by_year']);
        $r = $de->newPvFeedIn('2027-03-01', 9.9);
        self::assertSame(['in_force', 'feed_in_tariff', 7.0, 0, 'pending'], [$r['status'], $r['kind'], $r['ct'], $r['degression_steps'], $r['state_aid']]);
        self::assertSame([[2027, 8.0, 1.0, 7.0], [2028, 8.0, 1.0, 7.0], [2029, 7.5, 0.5, 7.0], [2030, 7.4, 0.4, 7.0]], $years($r));
        self::assertSame(['de.eeg.21.1', 'de.eeg.104', 'de.eeg.48.2', 'de.eeg.53.2'], $r['sources']);
        $r = $de->newPvFeedIn('2027-09-01', 9.9);
        self::assertSame([6.92, 1], [$r['ct'], $r['degression_steps']]);
        self::assertSame([[2027, 7.92, 1.0, 6.92], [2028, 7.92, 1.0, 6.92], [2029, 7.43, 0.5, 6.93], [2030, 7.33, 0.4, 6.93]], $years($r));
        self::assertContains('de.eeg.49', $r['sources'], 'mit Absenkung nennt die Quelle § 49');
        $r = $de->newPvFeedIn('2028-03-01', 9.9);
        self::assertSame([[2028, 7.84, 1.0, 6.84], [2029, 7.35, 0.5, 6.85], [2030, 7.25, 0.4, 6.85]], $years($r));
        $r = $de->newPvFeedIn('2029-03-01', 9.9);
        self::assertSame([[2029, 6.72, 0.5, 6.22], [2030, 6.63, 0.4, 6.23]], $years($r), 'Zeile IBN 2029, gekürzt ab 01.08.2027 (F3 A)');
        $r = $de->newPvFeedIn('2030-01-01', 9.9);
        self::assertSame([[2030, 6.09, 0.4, 5.69]], $years($r));
        // Grenzen: am Stichtag selbst schon gekürzt, am Tag davor nicht
        self::assertSame(7.0, $de->newPvFeedIn('2027-07-31', 9.9)['ct']);
        self::assertSame(6.92, $de->newPvFeedIn('2027-08-01', 9.9)['ct']);
        self::assertSame(6.92, $de->newPvFeedIn('2028-01-31', 9.9)['ct']);
        self::assertSame(6.84, $de->newPvFeedIn('2028-02-01', 9.9)['ct']);
    }

    /** § 21 Abs. 1 Satz 1: feste Vergütung nur unter 20 kW und Inbetriebnahme vor 2031; § 100 Abs. 1: vor 2027 nichts. */
    public function testWhoGetsTheFixedTariff(): void
    {
        $de = Registry::for('DE')->charges();
        self::assertNull($de->newPvFeedIn('2026-12-31', 9.9), 'altes Recht: die Sätze des EEG 2023 stehen nicht im Länderkern');
        self::assertSame('feed_in_tariff', $de->newPvFeedIn('2027-01-01', 19.99)['kind']);
        foreach ([20.0, 35.0, 99.0] as $kwp) {
            $r = $de->newPvFeedIn('2027-01-01', $kwp);
            self::assertSame(['market_value', null], [$r['kind'], $r['ct']], "$kwp kWp: Marktwert ohne Zahl (E72)");
            self::assertArrayNotHasKey('by_year', $r);
        }
        self::assertSame('feed_in_tariff', $de->newPvFeedIn('2030-12-31', 9.9)['kind']);
        self::assertSame(['market_value', null], [$de->newPvFeedIn('2031-01-01', 9.9)['kind'], $de->newPvFeedIn('2031-01-01', 9.9)['ct']], 'ab 2031: Marktwert');
        self::assertSame(['size_unknown', null], [$de->newPvFeedIn('2027-01-01', null)['kind'], $de->newPvFeedIn('2027-01-01', null)['ct']]);
    }

    /** § 49 Satz 1: der erste Stichtag und dann alle sechs Monate, je Stichtag am oder vor dem Tag der Inbetriebnahme. */
    public function testTheDegressionStepsCountTheHalfYears(): void
    {
        $f = '2027-08-01';
        foreach (['2027-07-31' => 0, '2027-08-01' => 1, '2028-01-31' => 1, '2028-02-01' => 2, '2028-08-01' => 3, '2029-01-01' => 3,
                  '2029-02-01' => 4, '2030-01-01' => 5, '2030-12-31' => 7] as $on => $n) {
            self::assertSame($n, DeRules::degressionSteps($f, 6, $on), $on);
        }
    }

    /** § 104: Der Schalter ändert nur den Hinweis (`state_aid`), nie die Werte und nie die Grenze (§ 9 steht in Teil 2). */
    public function testTheStateAidSwitchOnlyChangesTheNote(): void
    {
        $approved = ['state_aid_approved_on' => '2027-03-15'] + DeData::EEG_2027;
        $pending = DeRules::feedInOf(DeData::EEG_2027, self::tables(), '2027-03-01', 9.9);
        $ok = DeRules::feedInOf($approved, self::tables(), '2027-03-01', 9.9);
        self::assertSame(['pending', 'de.eeg.104'], [$pending['state_aid'], $pending['state_aid_source']]);
        self::assertSame(['approved', null], [$ok['state_aid'], $ok['state_aid_source']]);
        self::assertNotContains('de.eeg.104', $ok['sources']);
        self::assertSame($pending['by_year'], $ok['by_year'], 'dieselben Sätze mit und ohne Genehmigung');
        self::assertSame(DeRules::feedInCapOf(DeData::EEG_2027, DeData::FEED_IN_CAP, '2027-03-01'), DeRules::feedInCapOf($approved, DeData::FEED_IN_CAP, '2027-03-01'),
            'die Grenze hängt nicht am Vorbehalt');
    }

    /** Die Regel ohne Daten des Moduls: angekündigt (Schalter leer) und ein Tag der Verkündung ohne Werte. */
    public function testTheRuleWithoutModuleDataStillAnnouncesAndFailsLoudly(): void
    {
        $adopted = ['stage' => 'adopted', 'promulgated_on' => null] + DeData::EEG_2027;
        self::assertSame(['status' => 'pending', 'source' => 'de.eeg.2027', 'changes' => DeData::EEG_2027['changes']],
            DeRules::feedInCapOf($adopted, DeData::FEED_IN_CAP, '2027-01-01'));
        self::assertSame('pending', DeRules::feedInOf($adopted, self::tables(), '2027-01-01', 9.9)['status']);
        $law = ['promulgated_on' => '2031-01-20', 'stage' => 'promulgated'] + DeData::EEG_2027;
        self::assertNull(DeRules::feedInCapOf($law, self::INVENTED_ROWS, '2031-02-28'), 'vor dem Beginn der Grenze');
        self::assertSame(['status' => 'in_force', 'share' => 0.4, 'always_from_kw' => 15.0, 'always_below_kw' => null, 'source' => 'de.eeg.2027'],
            DeRules::feedInCapOf($law, self::INVENTED_ROWS, '2031-03-01'));
        foreach ([null, []] as $rows) {
            try {
                DeRules::feedInCapOf($law, $rows, '2031-03-01');
                self::fail('ein Tag der Verkündung ohne Werte darf nicht still ohne Grenze rechnen');
            } catch (\LogicException $e) {
                self::assertStringContainsString('without values', $e->getMessage());
            }
        }
        // eine Zeile des § 48 ohne Wert für ein Jahr der Zahlung: laut, nie still mit 0
        $broken = self::tables();
        $broken['value'][0]['value']['years'] = [[null, 2028, 8.0]];
        $this->expectException(\LogicException::class);
        DeRules::feedInOf(DeData::EEG_2027, $broken, '2027-03-01', 9.9);
    }

    /** § 51: Der Normtext nennt das EEG 2027 (Intraday ab Inbetriebnahme 2030); die Regel bleibt eine Zeile (E72: nur Text). */
    public function testTheNormTextOfSection51NamesTheIntradayPrice(): void
    {
        $norm = DeData::SOURCES['de.eeg.51']['norm'];
        self::assertStringStartsWith('§ 51 EEG (Anlagen in Betrieb seit dem 25.02.2025', $norm);
        self::assertStringContainsString('BGBl. 2026 I Nr. 426', $norm);
        self::assertStringContainsString('ab 2030 auch negativer Intraday-Referenzpreis', $norm);
        self::assertCount(1, DeData::NEGATIVE_PRICE_RULE, 'die Regel bleibt eine Zeile: für Haushalte gilt dieselbe Wirkung');
        self::assertTrue(Registry::for('DE')->charges()->negativePriceRule('2027-03-01'));
    }

    /**
     * Doku und Hilfe nennen das EEG 2027 als verkündet (Lektion 31): je Seite der Abschnitt mit Marke, Fundstelle, dem
     * Vorbehalt des § 104 und dem Beginn 01.01.2027; das Wort „angekündigt“ steht dort nicht mehr.
     */
    public function testTheDocsCallItPromulgatedWithTheReservation(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (self::DOCS as $rel) {
            $md = (string)file_get_contents("$root/$rel");
            $en = str_contains($rel, '/en/');
            self::assertStringNotContainsString('doc-claim: eeg2027-announced', $md, "$rel: alte Marke");
            $n = preg_match_all('/<!-- doc-claim: eeg2027-promulgated -->(.*?)<!-- \/doc-claim -->/s', $md, $m);
            self::assertGreaterThanOrEqual(1, $n, "$rel: Abschnitt mit Marke");
            foreach ($m[1] as $part) {
                $flat = (string)preg_replace('/\s+/u', ' ', $part);
                self::assertStringContainsString('Nr. 426', $flat, "$rel: Fundstelle");
                self::assertStringContainsString('§ 104', $flat, "$rel: Vorbehalt");
                self::assertMatchesRegularExpression($en ? '/1 January 2027|2027-01-01/' : '/01\.01\.2027|1\. Januar 2027/', $flat, "$rel: Beginn");
                self::assertDoesNotMatchRegularExpression($en ? '/\bannounced\b|not yet law/i' : '/angekündigt|kein geltendes Recht/i', $flat, "$rel: nicht mehr angekündigt");
            }
        }
        foreach (['docs/entwicklung/laenderkern-de.md', 'docs/en/entwicklung/laenderkern-de.md'] as $rel) {
            $md = (string)file_get_contents("$root/$rel");
            self::assertStringContainsString('<!-- doc-claim: eeg2027-switch -->', $md, $rel);
            self::assertStringContainsString('`state_aid_approved_on`', $md, $rel);
            self::assertStringContainsString('`eeg2027_state_aid`', $md, $rel);
        }
    }
}
