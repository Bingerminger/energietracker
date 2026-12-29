<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillService;
use Energietracker\Services\Inbox\Evidence;
use Energietracker\Services\Inbox\InvoicePrices;
use Energietracker\Services\Inbox\Proposals;
use Energietracker\Services\ReminderService;
use Energietracker\Tests\Support\InboxReadCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * v3.15.1 (#140) — Nichts verschwindet still: Jede Preis-, Abschlags- und Wasserzeile einer Rechnung steht im Vorschlag oder
 * ist dort als offener Punkt genannt, auch wenn alle Zeilen mit „Stimmt“ bestätigt sind.
 *
 * Viele zufällige Auslesungen mit festem Startwert: Strom, Gas und Wasser, mit und ohne Vertrag, Jahres- und Schlussrechnung,
 * und an jeder Zeile zufällige Lücken (ohne Einheit, Tag, Sparte, Preis, netto/brutto oder Satz, Zitat nicht im Dokument).
 * Jeder Preis kommt nur einmal vor; der Test sucht ihn im Vorschlag und fragt nicht die Bausteine der App.
 *
 * Ausgenommen ist nur, was in diesem Vertrag nie gilt: ein Preis, der erst nach seinem Ende beginnt, und einer von vor dem
 * Beginn, den ein späterer Preis bis zum Beginn schon abgelöst hat.
 */
#[CoversClass(Proposals::class)]
#[CoversClass(InvoicePrices::class)]
#[CoversClass(Evidence::class)]
final class InboxNothingVanishesTest extends InboxReadCase
{
    private const CASES = 400;
    private const FROM = '2025-01-01';
    private const TO = '2025-12-31';

    private Randomizer $r;
    private Proposals $proposals;
    private int $next = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $this->proposals = new Proposals($this->meters, $this->contracts, $this->readings, $this->bills,
            new ReminderService($this->store, $this->settings, $this->i18n), $this->settings);
        $this->proposals->setToday(self::TODAY);
    }

    private function chance(int $percent): bool { return $this->r->getInt(1, 100) <= $percent; }

    private function pick(array $of): mixed { return $of[$this->r->getInt(0, count($of) - 1)]; }

    /** Ein Preis, den es in diesem Lauf nur einmal gibt, wie gedruckt. */
    private function price(int $base): string { return number_format($base + ++$this->next * 0.13, 2, ',', ''); }

    private static function german(string $iso): string { return implode('.', array_reverse(explode('-', $iso))); }

    /** Eine Zeile mit zufälligen Lücken: Textzeile und Eintrag; das Zitat fehlt manchmal im Dokument. */
    private function line(string $label, string $price, string $unit, ?string $from, array $values, array &$text): array
    {
        $basis = $this->pick(['net', 'gross', 'gross', null]);
        $printed = $this->chance(75);
        $quote = trim("$label " . ($from !== null ? 'ab ' . self::german($from) : '') . " $price $unit " . ($printed ? ($basis === 'net' ? 'zzgl.' : 'inkl.') . ' 19 % MwSt' : ''));
        if ($this->chance(92)) $text[] = $quote;
        return $values + ['basis' => $basis, 'vat_pct' => $printed && $this->chance(80) ? '19' : null, 'quote' => $quote, 'page' => 1];
    }

    /**
     * Eine zufällige Rechnung.
     *
     * @return array{entry: array<string,mixed>, utility: string, contract: bool, lines: list<array{field: string, group: string, from: ?string, price: ?float}>, advance: ?float, dates: bool, paid: ?float}
     */
    private function bill(): array
    {
        $u = $this->pick(['strom', 'gas', 'wasser', 'wasser']);
        [$text, $answer] = self::head($u, '3.000', '900,00');
        if ($this->chance(20)) { $text[] = 'Schlussrechnung'; $answer['kind'] = self::f('final', 'Schlussrechnung'); }
        $contract = $this->chance(40);
        if (!$contract && $this->chance(10)) unset($answer['supplier']);   // dann entsteht kein Vertrag aus der Rechnung
        $days = ['2024-07-01', self::FROM, self::FROM, self::FROM, '2025-07-01', '2026-01-01'];
        $lines = [];
        if ($u === 'wasser') {
            $items = [];
            for ($i = 0, $n = $this->r->getInt(1, 6); $i < $n; $i++) {
                $section = $this->pick(['trinkwasser', 'trinkwasser', 'schmutzwasser', 'schmutzwasser', 'niederschlagswasser']);
                $unit = $section === 'niederschlagswasser' && $this->chance(80) ? 'm2_year' : $this->pick(['m3', 'm3', 'year', 'month', 'm2_year']);
                $from = $this->chance(92) ? $this->pick($days) : null;
                $price = $from === null || $this->chance(95) ? $this->price(1) : null;   // eine Zeile ganz ohne Angaben gibt es nicht
                $print = ['m3' => '€/m³', 'year' => '€/Jahr', 'month' => '€/Monat', 'm2_year' => '€/m²'][$unit];
                $read = $this->chance(85) ? $unit : null;
                $items[] = $this->line(ucfirst($section), $price ?? '', $print, $from, ['section' => $this->chance(92) ? $section : null, 'label' => 'Preis',
                    'from' => $from !== null ? self::german($from) : null, 'price' => $price, 'unit' => $read, 'area_m2' => null], $text);
                $lines[] = ['field' => 'water_prices', 'group' => end($items)['section'] . '|' . ($read === 'm3' ? 'm3' : ($read === 'm2_year' ? 'rate' : 'base')), 'from' => $from,
                    'price' => $price !== null ? (float)str_replace(',', '.', $price) : null];
            }
            $answer['water_prices'] = ['value' => $items];
        } else {
            $items = [];
            for ($i = 0, $n = $this->r->getInt(1, 4); $i < $n; $i++) {
                $from = $this->chance(90) ? $this->pick($days) : null;
                $price = $this->price(20);
                $items[] = $this->line('Arbeitspreis', $price, 'ct/kWh', $from, ['from' => $from !== null ? self::german($from) : null, 'ct' => $price,
                    'part' => $this->pick(['energy', 'energy', 'energy_tax', 'co2', null])], $text);
                $lines[] = ['field' => 'working_prices', 'group' => 'energy', 'from' => $from, 'price' => (float)str_replace(',', '.', $price)];
            }
            $answer['working_prices'] = ['value' => $items];
            if ($this->chance(75)) {
                $price = $this->price(100);
                $per = $this->pick(['Monat', 'Jahr']);
                $x = $this->line('Grundpreis', $price, "€ je $per", null, [], $text);
                $answer['base_price'] = self::f($price, $x['quote']);
                $answer['base_price_basis'] = self::f($x['basis'], $x['quote']);
                $answer['base_price_vat_pct'] = self::f($x['vat_pct'], $x['quote']);
                if ($this->chance(80)) $answer['base_price_period'] = self::f($per === 'Jahr' ? 'year' : 'month', $x['quote']);
                $lines[] = ['field' => 'base_price', 'group' => 'base', 'from' => self::FROM, 'price' => (float)str_replace(',', '.', $price)];
            }
        }
        $advance = null; $unsureDates = false;
        if ($this->chance(80)) {
            $value = $this->price(300);
            $advance = (float)str_replace(',', '.', $value);
            $all = $this->pick([[], ['2026-02-01'], ['2026-02-15'], ['2026-02-01', '2026-04-01', '2026-06-01'], ['2026-03-15', '2026-05-15']]);
            $from = $this->pick(['2026-02-01', '2026-02-01', null, '2024-11-01']);
            $sentence = "Neuer Abschlag $value €" . ($from !== null ? ' ab ' . self::german($from) : '');
            if ($this->chance(90)) $text[] = $sentence;
            $answer['advance_new'] = self::f($value, $sentence);
            if ($from !== null) $answer['advance_new_from'] = self::f(self::german($from), $this->chance(85) ? $sentence : 'steht nirgends 01.01.');
            if ($this->chance(50)) $answer['advance_new_every'] = self::f($this->pick(['monthly', 'bimonthly', 'quarterly']), $sentence);
            $items = [];
            foreach ($all as $d) {
                $sure = $this->chance(80);
                $unsureDates = $unsureDates || !$sure;
                if ($sure) $text[] = 'fällig am ' . self::german($d);
                $items[] = ['date' => self::german($d), 'quote' => ($sure ? 'fällig am ' : 'erfunden: ') . self::german($d), 'page' => 1];
            }
            if ($items !== []) $answer['advance_new_dates'] = ['value' => $items];
        }
        $paid = null;
        if ($this->chance(50)) {
            $value = $this->price(600);
            $paid = (float)str_replace(',', '.', $value);
            $sentence = "Summe der Abschläge $value €";
            if ($this->chance(80)) $text[] = $sentence;
            $answer['advances_total'] = self::f($value, $sentence);
        }
        return ['entry' => ['type' => 'invoice', 'attachment_id' => 'a_1', 'name' => 'x.pdf', 'edits' => [], 'extraction' => ['fields' => Evidence::check('invoice', $answer, [implode("\n", $text)])]],
            'utility' => $u, 'contract' => $contract, 'lines' => $lines, 'advance' => $advance, 'dates' => $unsureDates, 'paid' => $paid];
    }

    /** Ist der Preis dieser Zeile in einem Vorschlag, der in den Vertrag schreibt? */
    private static function taken(array $proposals, float $price): bool
    {
        // wie gedruckt oder brutto mit 19 %; ein Jahrespreis steht als Zwölftel auf vier Stellen im Vertrag
        $hit = fn(mixed $x, float $tol = 0.0002): bool => is_numeric($x) && (abs((float)$x - $price) < $tol || abs((float)$x - $price * 1.19) < $tol);
        foreach ($proposals as $p) {
            if ($p['kind'] === 'contract_create') {
                foreach ($p['params']['lines'] ?? [] as $l) foreach ($l['parts'] ?? [] as $part) if ($hit($part['price'])) return true;
            }
            if (in_array($p['kind'], ['contract_price', 'contract_water_price', 'contract_base_price'], true)) {
                foreach ($p['params']['parts'] ?? [] as $part) if ($hit($part['price'])) return true;
                if ($hit($p['data']['value']) || $hit((float)$p['data']['value'] * 12, 0.001)) return true;
            }
        }
        return false;
    }

    /** @return list<string> Felder, die ein Vorschlag als offen nennt */
    private static function named(array $proposals): array
    {
        $out = [];
        foreach ($proposals as $p) foreach ($p['open'] as $o) $out[] = $o['field'];
        return array_values(array_unique($out));
    }

    /** Gilt die Zeile in diesem Vertrag nie (Klassenkopf)? */
    private static function outside(array $line, array $lines, ?string $end): bool
    {
        if ($line['from'] === null) return false;
        if ($end !== null && $line['from'] > $end) return true;
        foreach ($lines as $x) {
            if ($x['group'] === $line['group'] && $x['from'] !== null && $line['from'] < $x['from'] && $x['from'] <= self::FROM) return true;
        }
        return false;
    }

    /** Die Fälle hinter dem Zufall, je einer von Hand: was offen bleibt und wo es steht. */
    public function testTheOpenPointsNameWhatIsLeftOut(): void
    {
        $sentence = 'Neuer Abschlag 95,00 € ab 01.02.2026';
        $open = function (array $more, ?string $drop = null, array $contract = []) use ($sentence): array {
            [$text, $answer] = self::head('strom', '3.000', '900,00');
            if ($drop !== null) unset($answer[$drop]);
            $wp = 'Arbeitspreis ab 01.01.2025 30,00 ct/kWh inkl. 19 % MwSt';
            $answer['working_prices'] = ['value' => [['from' => '01.01.2025', 'ct' => '30,00', 'basis' => 'gross', 'vat_pct' => '19', 'part' => 'energy', 'quote' => $wp, 'page' => 1]]];
            $fields = Evidence::check('invoice', $more + $answer, [implode("\n", [...$text, $wp, 'Schlussrechnung', $sentence, 'fällig am 01.02.2026'])]);
            $out = $this->proposals->build(['type' => 'invoice', 'attachment_id' => 'a_1', 'extraction' => ['fields' => $fields]],
                ['utility' => 'strom', 'meter_id' => 'm_strom_default', 'contract_id' => $contract['id'] ?? null]);
            $rows = [];
            foreach ($out as $p) foreach ($p['open'] as $o) if (!in_array($o['reason'] . $o['field'], ['missingbase_price', 'missingcontract'], true)) $rows[] = "{$p['kind']}: {$o['field']} {$o['reason']}";
            return $rows;
        };
        $new = self::f('95,00', $sentence); $from = self::f('01.02.2026', $sentence);
        self::assertSame([], $open(['advance_new' => $new, 'advance_new_from' => $from]), 'alles übernommen');
        self::assertSame(['contract_create: advance_new missing'], $open([]), 'kein neuer Abschlag im Dokument, wie bisher');
        self::assertSame(['contract_create: advance_new unsure', 'contract_create: advance_new_from missing'], $open(['advance_new' => $new]), 'ohne Beginn');
        self::assertSame(['contract_create: advance_new unsure', 'contract_create: advance_new_from unsure'],
            $open(['advance_new' => $new, 'advance_new_from' => self::f('01.02.2026', 'erfunden 01.02.2026')]), 'Beginn unsicher');
        self::assertSame(['contract_create: advance_new unsure'], $open(['advance_new' => $new, 'advance_new_from' => $from, 'kind' => self::f('final', 'Schlussrechnung')]));
        $dates = ['value' => [['date' => '01.02.2026', 'quote' => 'fällig am 01.02.2026', 'page' => 1], ['date' => '01.04.2026', 'quote' => 'erfunden 01.04.2026', 'page' => 1]]];
        self::assertSame(['contract_create: advance_new_dates unsure'], $open(['advance_new' => $new, 'advance_new_from' => $from, 'advance_new_dates' => $dates]));
        self::assertSame(['bill: supplier missing', 'bill: working_prices unsure', 'bill: advance_new unsure'],
            $open(['advance_new' => $new, 'advance_new_from' => $from], 'supplier'), 'ohne Versorger kein Vertrag');
        // am bestehenden Vertrag
        $c = $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Testwerke Nordau', 'start' => '2024-01-01', 'end' => '2025-12-31', 'auto_renews' => false,
            'working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 30.0]]]);
        $this->contracts->create('strom', ['meter_id' => 'm_strom_default', 'provider' => 'Anderer Versorger', 'start' => '2026-01-01', 'working_prices' => [['from' => '2026-01-01', 'ct_per_kwh' => 28.0]]]);
        self::assertSame(['bill: advance_new unsure'], $open(['advance_new' => $new, 'advance_new_from' => $from], null, $c), 'ab dann liefert ein anderer');
    }

    /** @return array<string,array{bool}> */
    public static function views(): array { return ['wie gelesen' => [false], 'alles mit „Stimmt“ bestätigt' => [true]]; }

    #[DataProvider('views')]
    public function testEveryLineIsTakenOverOrNamed(bool $confirmed): void
    {
        $this->r = new Randomizer(new Mt19937(315140));
        $own = [];
        foreach (['strom' => 'Testwerke Nordau', 'gas' => 'Testwerke Nordau', 'wasser' => 'Zweckverband Seebach'] as $u => $provider) {
            $own[$u] = (string)$this->contracts->create($u, ['meter_id' => "m_{$u}_default", 'provider' => $provider, 'start' => '2024-01-01']
                + ($u === 'wasser' ? ['trinkwasser' => ['working_prices' => [['from' => '2024-01-01', 'ct_per_m3' => 1.0]]]] : ['working_prices' => [['from' => '2024-01-01', 'ct_per_kwh' => 1.0]]]))['id'];
        }
        $seen = array_fill_keys(['übernommen', 'genannt', 'ausgenommen', 'Abschlag übernommen', 'Abschlag genannt'], 0);
        for ($i = 0; $i < self::CASES; $i++) {
            $b = $this->bill();
            $u = $b['utility'];
            $entry = $b['entry'];
            if ($confirmed) {
                foreach ($entry['extraction']['fields'] as $name => $f) foreach (array_keys((array)($f['items'] ?? [])) as $k) $entry['item_edits'][$name][(string)$k] = ['action' => 'confirm'];
                foreach (['base_price', 'advance_new'] as $name) if (($entry['extraction']['fields'][$name]['value'] ?? null) !== null) $entry['edits'][$name] = $entry['extraction']['fields'][$name]['value'];
            }
            $all = $this->store->read("$u/contracts.json", []);
            if (!$b['contract']) $this->store->write("$u/contracts.json", []);
            $out = $this->proposals->build($entry, ['utility' => $u, 'meter_id' => "m_{$u}_default", 'contract_id' => $b['contract'] ? $own[$u] : null]);
            $this->store->write("$u/contracts.json", $all);
            $at = "Fall $i ($u, " . ($b['contract'] ? 'mit' : 'ohne') . ' Vertrag): ';
            $named = self::named($out);
            $create = self::kind(['proposals' => $out], 'contract_create')[0] ?? null;
            // was der Vorschlag aufschlüsselt, steht auch in den Daten, die er schreibt
            $written = [];
            $data = (array)($create['data'] ?? []);
            array_walk_recursive($data, function ($x) use (&$written): void { $written[] = $x; });
            foreach ($create['params']['lines'] ?? [] as $l) if (in_array($l['kind'], ['working', 'base', 'rate', 'advance', 'paid'], true)) self::assertContains($l['value'], $written, $at . json_encode($l));
            foreach ($b['lines'] as $line) {
                $taken = $line['price'] !== null && self::taken($out, $line['price']);
                $outside = !$b['contract'] && self::outside($line, $b['lines'], $create['data']['end'] ?? null);
                self::assertTrue($taken || $outside || in_array($line['field'], $named, true), $at . json_encode($line) . ' offen: ' . json_encode($named));
                $seen[$taken ? 'übernommen' : ($outside ? 'ausgenommen' : 'genannt')]++;
            }
            if ($b['advance'] !== null) {
                $amounts = array_column(array_merge($create['data']['advance_payments'] ?? [], array_map(fn($p) => ['amount_eur' => $p['data']['value']], self::kind(['proposals' => $out], 'contract_advance'))), 'amount_eur');
                $taken = array_filter($amounts, fn($x) => abs((float)$x - $b['advance']) < 0.00005) !== [];
                self::assertTrue($taken || in_array('advance_new', $named, true), $at . 'neuer Abschlag ' . $b['advance'] . ' ' . json_encode($named));
                if ($b['dates'] && !$confirmed && ($b['contract'] || $create !== null)) self::assertContains('advance_new_dates', $named, $at . 'ein unsicherer Fälligkeitstag');
                $seen[$taken ? 'Abschlag übernommen' : 'Abschlag genannt']++;
            }
            if ($b['paid'] !== null) {
                $bill = self::kind(['proposals' => $out], 'bill')[0];
                self::assertEqualsWithDelta($b['paid'], $bill['data']['invoice']['advances_paid_eur'], 0.005, $at . 'gezahlte Abschläge an der Rechnung');
                if ($create !== null) {
                    $total = array_column(array_filter($create['params']['lines'], fn($l) => $l['kind'] === 'paid'), 'total');
                    self::assertTrue($total === [$b['paid']] || in_array('advances_unclear', array_column($create['hints'], 'reason'), true), $at . 'gezahlte Abschläge am Vertrag');
                }
            }
        }
        // die Zufallsrechnungen treffen jeden Ausgang oft genug
        foreach ($seen as $what => $n) self::assertGreaterThan($what === 'Abschlag genannt' ? 25 : 40, $n, $what . ' ' . json_encode($seen, JSON_UNESCAPED_UNICODE));
    }
}
