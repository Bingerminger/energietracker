<?php
declare(strict_types=1);

namespace Energietracker\Services;

use Energietracker\Config\Utilities;
use Energietracker\Country\Charges;
use Energietracker\Support\Dates;

/**
 * v3.15.0 (C1) — Hinweis „neues Jahr ohne neuen Preis“. Reicht ein Vertrag ins neue Jahr, aber sein neuester Preis
 * ist älter als das Fenster und kein Preis gilt ab dem 01.01., rechnen Saldo und Prognose still mit dem alten Preis
 * weiter (der letzte Eintrag einer Preisliste gilt, bis ein neuer kommt). Der Hinweis lädt ein, den neuen Preis
 * einzutragen.
 *
 * **Eine Regel** (check) für alle Stellen (Lektion 107): „Zu tun“ und damit Startseite, Kalender, Home Assistant und
 * KI (AgendaService, Art KIND) und die Vertragskarte (ContractController, Feld `new_year_price`). Abgehakt („Preis
 * bleibt gleich“, ActivityService::DONE_MEANS) gilt für das Jahr; die Karte fragt denselben Haken (open).
 *
 * **Fenster** (Lektion 93): vom 01.12. des Vorjahres bis 31.01. Eine Preisänderung zum 01.01. ist am 01.12. angekündigt
 * (in Deutschland im Sondervertrag spätestens einen Monat vorher, § 41 Abs. 5 EnWG; in der Grundversorgung sechs Wochen,
 * § 5 Abs. 2 StromGVV/GasGVV); im Januar kommen Rechnung und neuer Abschlag. Danach rechnet die App weiter mit dem
 * letzten Preis, ohne zu fragen.
 *
 * **Neuer Preis** heißt: irgendein Preiseintrag des Vertrags ab dem ersten Tag des Fensters (Arbeits-, Grund-,
 * Leistungs- und Messpreis, Preise je Mitglied einer Gruppe, Wasser je Sparte). Ein Preiswechsel im Dezember und ein im
 * Dezember begonnener Vertrag zählen als gepflegt. v3.15.1 (#138) — nicht der Betrag für Modul 1 (`grid_reduction`, § 14a EnWG):
 * Er kommt vom Netzbetreiber und sagt nichts über den Preis des Lieferanten.
 *
 * **Nicht gefragt:** Angebote, Einspeisung (feste Vergütung), Monatspreise und dynamischer Tarif, ein Vertrag ganz ohne
 * Preis (dafür gibt es „Preis fehlt“), eine Preisgarantie über den 01.01. hinaus, ein Zähler außer Betrieb und ein
 * Vertrag, der am 01.01. nicht gilt (nach der Regel der Vertragsauswahl, ContractService::coverageOf: ein
 * weiterlaufender gilt, ein beendeter nicht, ein abgelöster bis zum Vortag des Folgevertrags).
 *
 * v3.15.0 (st27, E102, L-ST27-1) — **Steueränderung zum 01.01.** (Länderkern, Charges::taxChanges, nur verkündete Werte;
 * heute die Stromsteuer 2027 und ihre Rückkehr 2028): Dann fragt der Hinweis auch bei einer Preisgarantie über den 01.01.
 * (2027 verlangt § 118 Abs. 55 EnWG den niedrigeren Satz ohne Ausnahme für Preisgarantien), und als neuer Preis zählt erst
 * ein Eintrag ab dem Tag der Änderung, nicht schon einer ab dem 01.12. Der Treffer trägt dann `tax_change` (taxNotice: Satz
 * vorher und nachher, Richtung, Quelle, Pflicht zur Weitergabe, Unterschied in ct/kWh netto und mit Umsatzsteuer, nur zur
 * Anzeige). Ohne Steueränderung bleibt alles wie in C1.
 */
final class NewYearPrice
{
    /** Art in Agenda, Verlauf, Kalender und Home Assistant. */
    public const KIND = 'new_year_price';
    /** Erster Tag des Fensters im Vorjahr (MM-TT). */
    public const WINDOW_FROM = '12-01';
    /** Letzter Tag des Fensters im neuen Jahr (MM-TT). */
    public const WINDOW_UNTIL = '01-31';
    /** Preislisten eines Vertrags, wie ContractService::cutDates sie schneidet (ohne Beginn, Ende und Abschläge). */
    public const GROUPS = ['working_prices', 'base_prices', 'capacity_prices', 'metering_prices', 'grid_reduction'];
    /** Wasser: die Preise der Sparten. */
    public const WATER_GROUPS = [['trinkwasser', 'working_prices'], ['trinkwasser', 'base_prices'], ['schmutzwasser', 'working_prices'],
                                 ['schmutzwasser', 'base_prices'], ['niederschlagswasser', 'rates']];

    public function __construct(
        private ContractService $contracts,
        private MeterService $meters,
        private ?ActivityService $activity = null,
        // v3.15.0 (st27) — Länderkern für Steueränderungen, oder eine Funktion, die ihn liefert (erst bei Bedarf gefragt: Der
        // ContractController entsteht beim Aufbau der Routen, bevor App::handle die Sprache wählt; ein Lesen der Einstellungen
        // dort ließ die Meldung einer beschädigten Datei in der falschen Sprache stehen, CorruptDataFileTest); null: keine (wie C1)
        private Charges|\Closure|null $country = null,
    ) {}

    /** v3.15.0 (st27) — der Länderkern, beim ersten Gebrauch aufgelöst. */
    private function country(): ?Charges
    {
        if ($this->country instanceof \Closure) $this->country = ($this->country)();
        return $this->country instanceof Charges ? $this->country : null;
    }

    /**
     * v3.15.0 (st27) — Steueränderung auf den Arbeitspreis der Art am Tag `$on` mit den Zahlen des Hinweises; null ohne
     * Änderung oder ohne Länderkern.
     *
     * @return array<string,mixed>|null
     */
    public function taxChangeOn(string $utility, string $on): ?array
    {
        $country = $this->country();
        $change = $country?->taxChanges($utility, $on, $on)[0] ?? null;
        return $change === null ? null : self::taxNotice($change, $country?->vatPct($utility, $on));
    }

    /**
     * v3.15.0 (st27, L-ST27-1 F10) — die Zahlen des Hinweises zu einer Steueränderung (Charges::taxChanges), nur zur
     * Anzeige, keine Rechnung: Unterschied in ct/kWh netto (bei €/MWh: ÷ 10) und mit dem Satz der Umsatzsteuer des
     * Länderkerns (vatPct), auf ganze Hundertstel Cent. Eine Stelle für „Zu tun“, Vertragskarte und KI.
     *
     * @param array<string,mixed> $change
     * @return array<string,mixed>
     */
    public static function taxNotice(array $change, ?float $vatPct): array
    {
        $net = ($change['unit'] ?? '') === 'EUR/MWh'
            ? round(abs((float)$change['rate_after'] - (float)$change['rate_before']) / 10, 3) : null;
        return $change + ['ct_per_kwh_net' => $net, 'vat_pct' => $vatPct,
            'ct_per_kwh_gross' => $net !== null && $vatPct !== null ? round($net * (1 + $vatPct / 100), 2) : null];
    }

    /** Das neue Jahr, nach dessen Preis gefragt wird; null außerhalb des Fensters. */
    public static function year(string $today): ?int
    {
        if (!Dates::isIsoDate($today)) return null;
        $y = (int)substr($today, 0, 4);
        $md = substr($today, 5);
        if ($md >= self::WINDOW_FROM) return $y + 1;
        if ($md <= self::WINDOW_UNTIL) return $y;
        return null;
    }

    /**
     * Alle Tage, ab denen ein Preis des Vertrags gilt, sortiert und ohne Doppel.
     *
     * @param array<string,mixed> $c
     * @return list<string>
     */
    public static function priceDates(array $c): array
    {
        $dates = [];
        foreach (self::GROUPS as $group) {
            foreach ((array)($c[$group] ?? []) as $e) if (is_array($e)) $dates[] = (string)($e['from'] ?? '');
        }
        foreach ((array)($c['working_prices_by_meter'] ?? []) as $list) {
            foreach ((array)$list as $e) if (is_array($e)) $dates[] = (string)($e['from'] ?? '');
        }
        foreach (self::WATER_GROUPS as [$part, $group]) {
            foreach ((array)($c[$part][$group] ?? []) as $e) if (is_array($e)) $dates[] = (string)($e['from'] ?? '');
        }
        $dates = array_values(array_unique(array_filter($dates, fn($d) => Dates::isIsoDate($d))));
        sort($dates);
        return $dates;
    }

    /** UID des Hinweises: je Vertrag und Jahr (der Kalender aktualisiert dasselbe Ereignis). */
    public static function uid(string $contractId, int $year): string
    {
        return AgendaService::uid(self::KIND, $contractId, (string)$year);
    }

    /** Anker des Vorkommens: der 01.01. des Jahres (ein Haken gilt für dieses Jahr). */
    public static function anchor(int $year): string
    {
        return sprintf('%04d-01-01', $year);
    }

    /**
     * Die Regel: Gilt der Hinweis für diesen Vertrag am Tag `$today`?
     *
     * @param array<string,mixed> $contract wie gespeichert
     * @param list<array<string,mixed>> $all Verträge der Verbrauchsart oder desselben Ziels, wie gespeichert
     * @return array{year:int, from:string, last_price_from:string, until:string, tax_change?:array<string,mixed>, guarantee_until?:string}|null
     */
    public function check(string $utility, array $contract, array $all, string $today): ?array
    {
        $year = self::year($today);
        if ($year === null || !Utilities::exists($utility) || !Utilities::hasContracts($utility) || Utilities::isFeedIn($utility)) return null;
        // Angebote rechnen nicht ab: Sie fallen unten mit der Vertragsauswahl heraus (coverageOf gibt für sie null)
        if (in_array($contract['price_model'] ?? null, ['monthly', 'dynamic'], true)) return null;
        $newYear = self::anchor($year);
        // v3.15.0 (st27) — ändert sich zum 01.01. eine Steuer auf den Arbeitspreis, zählt die Preisgarantie nicht
        $tax = $this->taxChangeOn($utility, $newYear);
        $guarantee = $tax === null ? ($contract['price_guarantee_until'] ?? null) : null;
        if (is_string($guarantee) && $guarantee >= $newYear) return null;
        // v3.15.1 (#138) — ohne Modul 1 (priceDates bleibt bei allen Listen von ContractService::cutDates)
        $dates = self::priceDates(array_diff_key($contract, ['grid_reduction' => true]));
        if ($dates === []) return null;
        $last = $dates[count($dates) - 1];
        // v3.15.0 (st27, L-ST27-1 F5.1) — mit Steueränderung ist erst ein Preis ab dem Tag der Änderung der neue
        if ($last >= ($tax['on'] ?? sprintf('%04d-%s', $year - 1, self::WINDOW_FROM))) return null;
        if (!$this->targetInService($utility, $contract)) return null;
        if (ContractService::coveredOn($this->contracts->coverageOf($contract, $all), $newYear) === null) return null;
        // st27 — mit Steueränderung auch die Preisgarantie über den 01.01. (`guarantee_until`), nur dann: Bei einer Erhöhung
        // ohne Pflicht zur Weitergabe entscheidet der Vertrag
        $g = $contract['price_guarantee_until'] ?? null;
        return ['year' => $year, 'from' => $newYear, 'last_price_from' => $last, 'until' => sprintf('%04d-%s', $year, self::WINDOW_UNTIL)]
            + ($tax !== null ? ['tax_change' => $tax] + (is_string($g) && $g >= $newYear ? ['guarantee_until' => $g] : []) : []);
    }

    /**
     * Die Regel samt Haken: offen, solange niemand „Preis bleibt gleich“ abgehakt hat (ohne Verlauf wie check()).
     *
     * @param array<string,mixed> $contract
     * @param list<array<string,mixed>> $all
     * @return array{year:int, from:string, last_price_from:string, until:string}|null
     */
    public function open(string $utility, array $contract, array $all, string $today): ?array
    {
        $hit = $this->check($utility, $contract, $all, $today);
        if ($hit === null || $this->activity === null) return $hit;
        $occurrence = ActivityService::occurrence(self::uid((string)($contract['id'] ?? ''), $hit['year']), self::anchor($hit['year']));
        return $this->activity->doneEntry($occurrence) === null ? $hit : null;
    }

    /**
     * Verträge für die Antwort der Vertragsliste: additiv `new_year_price` mit `uid` und `occurrence` des Hinweises
     * (zum Abhaken über `POST /api/agenda/done`), nur wo er offen ist; sonst bleibt die Antwort Byte für Byte, wie sie war.
     *
     * @param list<array<string,mixed>> $list
     * @param list<array<string,mixed>> $all alle Verträge der Verbrauchsart
     * @return list<array<string,mixed>>
     */
    public function decorate(string $utility, array $list, array $all, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        if (self::year($today) === null) return $list;
        return array_map(function (array $c) use ($utility, $all, $today): array {
            $hit = $this->open($utility, $c, $all, $today);
            if ($hit === null) return $c;
            $uid = self::uid((string)($c['id'] ?? ''), $hit['year']);
            return $c + ['new_year_price' => $hit + ['uid' => $uid, 'occurrence' => ActivityService::occurrence($uid, self::anchor($hit['year']))]];
        }, $list);
    }

    /** Zähler in Betrieb bzw. eine vorhandene Gruppe (wie AgendaService über ContractService::targets). */
    private function targetInService(string $utility, array $c): bool
    {
        $gid = (string)($c['meter_group_id'] ?? '');
        if ($gid !== '') return $this->meters->getGroup($utility, $gid) !== null;
        $m = $this->meters->get($utility, (string)($c['meter_id'] ?? ''));
        return $m !== null && MeterService::inService($m);
    }
}
