<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Config\Countries;
use Energietracker\Country\BaseRules;
use Energietracker\Country\De\DeData;
use Energietracker\Country\De\DeRights;
use Energietracker\Country\De\DeRules;
use Energietracker\Country\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (C1) — Quelle und Gültigkeit der Länderwerte für das ⓘ (`value_sources` am Profil DE in GET /api/countries):
 * dieselben Zahlen und Gültigkeiten wie die Tabellen in DeData; eine Norm nur, wenn ihr Wortlaut abgerufen ist (Regel
 * aus DeRights, die ein Hinweis nennen darf, oder Quelle mit Status W und `cite: true`); in einem Land ohne eigenes Modul
 * nichts (Lektion 98, 124).
 */
#[CoversClass(DeRules::class)]
#[CoversClass(BaseRules::class)]
#[CoversClass(Countries::class)]
final class DeValueSourcesTest extends TestCase
{
    /** @return array<string,mixed> */
    private static function src(): array
    {
        return (new DeRules())->valueSources();
    }

    public function testTheValuesTheSurfaceNames(): void
    {
        // v3.15.0 (Feinschliff, Vermerk B3 § 2) — dazu die Karte § 14a: Festlegung und die beiden Umlagen nach dem EnFG
        // v3.15.0 (co2) — dazu der CO₂-Preis für Wärme aus Anlagen im EU-ETS 1 (Karte „CO₂-Preis“ der Fernwärme)
        self::assertSame(['co2_price', 'co2_price_heat', 'ev_flat_rate', 'vat', 'co2_split', 'basic_notice', 'para14a', 'enfg_kwkg', 'enfg_offshore'], array_keys(self::src()));
        self::assertSame([80.4, 83.68, 65.01, 73.86, 80.63], array_column(self::src()['co2_price_heat']['rows'], 'value'));
        self::assertSame(['2027-01-01', '2027-12-31', ['de.co2kostaufg.3.4', 'de.dehst.co2kostaufg']],
            [self::src()['co2_price_heat']['rows'][4]['valid_from'], self::src()['co2_price_heat']['rows'][4]['valid_to'],
             array_column(self::src()['co2_price_heat']['rows'][4]['sources'], 'key')], 'je Jahr der Rechnungsstellung, Norm und Veröffentlichung');
        self::assertSame([['2024-01-01', null, null]], array_map(fn($r) => [$r['valid_from'], $r['valid_to'], $r['value']], self::src()['para14a']['rows']),
            'Festlegung: eine Zeile, der Wert ist eine Regel und steht als null');
        self::assertSame([0.446, 0.451], array_column(self::src()['enfg_kwkg']['rows'], 'value'));
        self::assertSame(['de.bnetza.bk8_22_010a', 'de.uenb.kwkg_levy', 'de.uenb.offshore_levy'],
            [self::src()['para14a']['rows'][0]['sources'][0]['key'], self::src()['enfg_kwkg']['rows'][0]['sources'][0]['key'], self::src()['enfg_offshore']['rows'][0]['sources'][0]['key']]);
        foreach (self::src() as $key => $v) {
            self::assertSame(['unit', 'next_review', 'rows'], array_keys($v), $key);
            self::assertSame(DeData::META[DeRules::UI_VALUES[$key]['tables'][0]]['unit'], $v['unit'], $key);
            self::assertNotSame([], $v['rows'], $key);
        }
        self::assertSame([], (new BaseRules())->valueSources());
        self::assertSame([], Registry::for('AT')->valueSources());
    }

    public function testYearTablesBecomeOneRowPerYearAndPendingYearsAreMarked(): void
    {
        $rows = self::src()['co2_price']['rows'];
        $years = array_values(array_filter($rows, fn($r) => empty($r['pending'])));
        self::assertSame(array_values(DeData::CO2_PRICE_EUR_T), array_column($years, 'value'));
        foreach ($years as $i => $r) {
            $y = array_keys(DeData::CO2_PRICE_EUR_T)[$i];
            self::assertSame(["$y-01-01", "$y-12-31"], [$r['valid_from'], $r['valid_to']]);
        }
        $pending = array_values(array_filter($rows, fn($r) => !empty($r['pending'])));
        self::assertCount(count(DeData::CO2_PRICE_PENDING), $pending);
        foreach ($pending as $r) {
            $y = (int)substr($r['valid_from'], 0, 4);
            self::assertNull($r['value']);
            self::assertSame(DeData::CO2_PRICE_PENDING[$y]['expected_by'], $r['expected_by']);
        }
        self::assertSame(DeData::META['CO2_PRICE_EUR_T']['next_review'], self::src()['co2_price']['next_review']);
        // v3.15.0 (co2) — ein veröffentlichtes Jahr nennt nach der Norm seine Veröffentlichung, ein Jahr aus dem Gesetz nur die Norm
        $byYear = array_column($years, 'sources', 'valid_from');
        self::assertSame(['de.behg.co2_price', 'de.dehst.co2kostaufg.2027'], array_column($byYear['2027-01-01'], 'key'));
        self::assertSame(['de.behg.co2_price'], array_column($byYear['2026-01-01'], 'key'));
        self::assertSame(array_values(DeData::EV_FLAT_RATE_CT), array_column(self::src()['ev_flat_rate']['rows'], 'value'));
        // v3.15.0 (tf) — ein offenes Jahr mit festem Jahr aus der Fixture: Seit der Preis 2027 veröffentlicht ist, ist
        // CO2_PRICE_PENDING leer, und die Zählung oben prüft 0 gegen 0
        $fixture = [2028 => ['expected_by' => '2027-12-17', 'source' => 'de.co2kostaufg.4']];
        $read = fn(string $name): array => $name === 'CO2_PRICE_PENDING' ? $fixture : constant(DeData::class . '::' . $name);
        $withPending = DeRules::valueSourcesOf($read)['co2_price']['rows'];
        self::assertCount(count(DeData::CO2_PRICE_EUR_T) + 1, $withPending, 'je veröffentlichtes Jahr eine Zeile, dazu das offene');
        $open = end($withPending);
        self::assertSame(['2028-01-01', '2028-12-31', null, null, true, '2027-12-17', ['de.co2kostaufg.4']],
            [$open['valid_from'], $open['valid_to'], $open['value'], $open['utilities'], $open['pending'], $open['expected_by'], array_column($open['sources'], 'key')],
            'offenes Jahr: ganzes Jahr, ohne Wert, mit Quelle und Termin der Veröffentlichung');
        self::assertSame(self::src(), DeRules::valueSourcesOf(fn(string $name): array => constant(DeData::class . '::' . $name)), 'ohne Fixture dieselbe Antwort wie valueSources()');
    }

    public function testDatedListsKeepValidityValueAndUtilities(): void
    {
        $vat = self::src()['vat']['rows'];
        self::assertSame([[null, null, 19.0, null], ['2022-10-01', '2024-03-31', 7.0, ['gas', 'fernwaerme']]],
            array_map(fn($r) => [$r['valid_from'], $r['valid_to'], $r['value'], $r['utilities']], $vat));
        $notice = self::src()['basic_notice']['rows'][0];
        self::assertSame([14, ['strom', 'gas']], [$notice['value'], $notice['utilities']]);
        self::assertSame(['de.stromgvv.20', 'de.gasgvv.20'], array_column($notice['sources'], 'key'), 'Regel und gleichlautende Regel');
        self::assertNull(self::src()['co2_split']['rows'][0]['value'], 'Stufen sind keine Zahl (und INF kein JSON)');
        json_encode(Countries::all(), JSON_THROW_ON_ERROR);
    }

    /** Zitiert wird nur mit abgerufenem Wortlaut; ohne ihn bleibt die Zeile ohne Norm (Pauschale: BMF-Schreiben, ermäßigte USt). */
    public function testOnlyCitableSourcesAreNamed(): void
    {
        $cited = [];
        foreach (self::src() as $v) foreach ($v['rows'] as $r) foreach ($r['sources'] as $s) $cited[$s['key']] = $s;
        foreach ($cited as $key => $s) {
            $rule = DeRights::RULES[$key] ?? null;
            if ($rule !== null) {
                self::assertNotSame('U', $rule['status'], $key);
                self::assertNotFalse($rule['cite'] ?? true, $key);
            } else {
                self::assertSame([true, 'W'], [DeData::SOURCES[$key]['cite'], DeData::SOURCES[$key]['status']], $key);
            }
            self::assertStringStartsWith('https://', (string)$s['url'], $key);
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string)$s['checked_on'], $key);
        }
        // v3.15.0 (co2) — 2027 veröffentlicht: statt der Norm des offenen Jahres (de.co2kostaufg.4) die Meldung der DEHSt
        self::assertSame(['de.behg.co2_price', 'de.dehst.co2kostaufg.2027', 'de.co2kostaufg.3.4', 'de.dehst.co2kostaufg', 'de.ustg.12.1', 'de.co2kostaufg.anlage', 'de.stromgvv.20', 'de.gasgvv.20',
            'de.bnetza.bk8_22_010a', 'de.uenb.kwkg_levy', 'de.uenb.offshore_levy'], array_keys($cited));
        self::assertSame([], array_merge(...array_column(self::src()['ev_flat_rate']['rows'], 'sources')), 'BMF-Schreiben: Wortlaut nicht abgerufen');
        self::assertSame([], self::src()['vat']['rows'][1]['sources'], '§ 28 Abs. 5 UStG: Wortlaut nicht abgerufen');
    }

    /** Transport: additiv am Profil DE der Liste (GET /api/countries); Countries::get() und andere Profile bleiben, wie sie waren. */
    public function testTheCountryListCarriesThemOnlyForGermany(): void
    {
        foreach (Countries::all() as $p) {
            if ($p['code'] === 'DE') {
                self::assertSame(self::src(), $p['value_sources']);
                self::assertSame('value_sources', array_key_last($p), 'am Ende, additiv');
            } else {
                self::assertArrayNotHasKey('value_sources', $p, $p['code']);
            }
        }
        self::assertArrayNotHasKey('value_sources', Countries::get('DE'));
    }

    /**
     * Jeder Länderwert hat sein ⓘ an der Stelle, die ihn nennt, und kein ⓘ fragt einen Wert, den der Länderkern nicht
     * liefert: CO₂-Karte (Preis, Umsatzsteuer), Ladestrom-Nachweis (Pauschale), CO₂-Aufteilung (Anteil des Vermieters),
     * Wechsel in der Grundversorgung (Frist).
     */
    public function testEveryValueHasItsInfoWhereTheSurfaceNamesIt(): void
    {
        $root = dirname(__DIR__, 3) . '/public/js';
        // v3.15.0 (Feinschliff) — auch Bausteine: die Karte § 14a (components/para14a-card.js)
        $want = ['utility.js' => ['co2_price', 'co2_price_heat', 'vat', 'ev_flat_rate'], 'tenancy.js' => ['co2_split'], 'tariff.js' => ['basic_notice'],
            'para14a-card.js' => ['para14a', 'enfg_kwkg', 'enfg_offshore']];
        $used = [];
        foreach ([...(glob("$root/views/*.js") ?: []), ...(glob("$root/components/*.js") ?: [])] as $f) {
            preg_match_all("/countryInfo\\('([a-z0-9_]+)'/", (string)file_get_contents($f), $m);
            foreach ($m[1] as $k) $used[basename($f)][] = $k;
        }
        foreach ($want as $file => $keys) {
            foreach ($keys as $k) self::assertContains($k, $used[$file] ?? [], "$file: ⓘ $k");
        }
        $all = array_unique(array_merge(...array_values($used)));
        sort($all);
        $keys = array_keys(DeRules::UI_VALUES);
        sort($keys);
        self::assertSame($keys, $all, 'jeder Länderwert an einer Stelle, keine Stelle ohne Länderwert');
    }

    /** Die Seite „Länderkern Deutschland“ (DE und EN) nennt jeden Schlüssel, den Transport und die Regel des Zitierens. */
    public function testTheCountryCorePageStatesIt(): void
    {
        foreach (['docs/entwicklung/laenderkern-de.md', 'docs/en/entwicklung/laenderkern-de.md'] as $rel) {
            $md = (string)file_get_contents(dirname(__DIR__, 3) . "/$rel");
            self::assertSame(1, preg_match('/<!-- doc-claim: value-sources \(DeValueSourcesTest\) -->(.*?)<!-- \/doc-claim -->/s', $md, $m), $rel);
            $text = preg_replace('/\s+/u', ' ', $m[1]) ?? '';
            foreach ([...array_map(fn($k) => "`$k`", array_keys(DeRules::UI_VALUES)), '`DeRules::UI_VALUES`', '`value_sources`',
                      '`GET /api/countries`', '`cite: true`', '`W`', '`DeDataTest`'] as $want) {
                self::assertStringContainsString($want, $text, "$rel: $want");
            }
        }
        // API-Referenz: die Felder der Antwort
        foreach (['docs/referenz/api.md', 'docs/en/referenz/api.md'] as $rel) {
            $text = preg_replace('/\s+/u', ' ', (string)file_get_contents(dirname(__DIR__, 3) . "/$rel")) ?? '';
            $at = strpos($text, '`value_sources`');
            self::assertNotFalse($at, $rel);
            $part = substr($text, $at, 900);
            foreach ([...array_map(fn($k) => "`$k`", array_keys(DeRules::UI_VALUES)), '`unit`', '`next_review`', '`rows`', '`valid_from`',
                      '`valid_to`', '`value`', '`utilities`', '`sources`', '`key`', '`norm`', '`url`', '`checked_on`', '`pending: true`',
                      '`expected_by`'] as $want) {
                self::assertStringContainsString($want, $part, "$rel: $want");
            }
        }
    }
}
