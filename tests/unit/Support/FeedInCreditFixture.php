<?php
declare(strict_types=1);

namespace Energietracker\Tests\Support;

/**
 * v3.15.0 (#82) — erfundene Gutschriften eines Netzbetreibers für eingespeisten Strom: Textebene je Seite und
 * Antworten, wie ein Modell sie gäbe (mit dem gedruckten Minus). Zwei Aufbauten, wie sie in öffentlichen
 * Musterabrechnungen vorkommen; Namen, Nummern und Beträge sind ausgedacht und von Hand gerechnet.
 *
 *   signedTable   Tabelle netto/Steuer/brutto, Geld an den Kunden steht mit Minus (auch nachgestellt), der
 *                 Messstellenbetrieb ist im Gesamtbetrag schon abgezogen:
 *                 4.200 kWh × 0,082 € = 344,40 − 20,00 = 324,40 netto + 61,64 Steuer = 386,04 brutto;
 *                 − 330,00 Abschläge = 56,04 Guthaben
 *   blocks        Blöcke „Gutschrift für Leistungen des Anlagenbetreibers“ und „Rechnung für Leistungen des
 *                 Netzbetreibers“, ohne Steuer auf der Vergütung, Teilzeitraum 15.04.–30.09.2026:
 *                 2.500 kWh × 0,0794 € = 198,50; − 14,28 Messung − 160,00 Abschläge = 24,22 Guthaben
 *   corrected     dieselbe Abrechnung korrigiert auf 2.300 kWh: 182,62 − 14,28 − 184,22 schon gezahlt = 15,88 Forderung
 *   withVat       wie signedTable, aber 15.04.–30.09.2026: 198,50 netto + 37,72 Steuer = 236,22 brutto; − 160,00
 *                 Abschläge = 76,22 Guthaben
 *   bareReversal  „Korrekturgutschrift -86,40 EUR“ ohne Abschläge: Das Minus sagt nicht, wer zahlt
 */
final class FeedInCreditFixture
{
    public const METER = 'TEST-PV-01';

    private static function f(mixed $v, string $q, int $p = 1): array
    {
        return ['value' => $v, 'quote' => $q, 'page' => $p];
    }

    /** @return list<string> */
    public static function signedTablePages(): array
    {
        return [
            "Netz Musterstadt GmbH · Beispielweg 1 · Musterstadt\nKundennummer E-300200\nDatum 08.01.2026\nBeleg-Nr. 900100\nGutschrift\n"
            . "für den zurückliegenden Abrechnungszeitraum ergeben sich folgende Beträge:\nNetto USt. Brutto\n"
            . "Strom 324,40- EUR 61,64- EUR 386,04- EUR\nGesamtbetrag -324,40 EUR -61,64 EUR -386,04 EUR\n"
            . "Abschlagszahlungen 277,31 EUR 52,69 EUR 330,00 EUR\nGuthaben -56,04 EUR\nDen Betrag werden wir auf Ihr Konto überweisen.\n"
            . "Anhand der von Ihnen eingespeisten Energiemenge ergibt sich folgender monatlicher Abschlagsbetrag, den wir zu den angegebenen Terminen überweisen.\n"
            . "Gesamt jeweils fällig am: -35,00 EUR\n02.02.2026 02.03.2026 01.04.2026",
            "Anlage zur Rechnung vom 08.01.2026\nStrom\nEinspeisung Solarenergie\nZeitraum: Zähler Nr. Stand alt: Stand neu: Differenz: Faktor: Einspeisung:\n"
            . "01.01.2025 - 31.12.2025 TEST-PV-01 12.000,0 kWh 16.200,0 kWh 4.200,0 kWh 1,0000 4.200,0 kWh\nVergütungsberechnung\n"
            . "01.01.2025 - 31.12.2025 Einspeisevergütung 0,082000 EUR X 4.200,0 kWh -344,40 EUR 19,00 %\n"
            . "01.01.2025 - 31.12.2025 Messstellenbetrieb 20,00 EUR / 365 Tage 20,00 EUR 19,00 %\nUmsatzsteuer 19,00 % -61,64 EUR\nSumme -386,04 EUR",
        ];
    }

    public static function signedTableAnswer(): array
    {
        $period = '01.01.2025 - 31.12.2025 Einspeisevergütung';
        $sum = 'Gesamtbetrag -324,40 EUR -61,64 EUR -386,04 EUR';
        return [
            'supplier' => self::f('Netz Musterstadt GmbH', 'Netz Musterstadt GmbH'),
            'document_date' => self::f('08.01.2026', 'Datum 08.01.2026'),
            'document_title' => self::f('Gutschrift', 'Gutschrift'),
            'period_from' => self::f('01.01.2025', $period, 2),
            'period_to' => self::f('31.12.2025', $period, 2),
            'feed_in_kwh' => self::f('4.200,0', 'Einspeisevergütung 0,082000 EUR X 4.200,0 kWh', 2),
            'total_amount' => self::f('-386,04', $sum),
            'amount_net' => self::f('324,40-', 'Strom 324,40- EUR 61,64- EUR 386,04- EUR'),
            'vat_pct' => self::f('19,00', 'Umsatzsteuer 19,00 % -61,64 EUR', 2),
            'vat_amount' => self::f('-61,64', $sum),
            'advances_total' => self::f('330,00', 'Abschlagszahlungen 277,31 EUR 52,69 EUR 330,00 EUR'),
            'result_kind' => self::f('payout', 'Guthaben -56,04 EUR'),
            'result_amount' => self::f('-56,04', 'Guthaben -56,04 EUR'),
            'meter_number' => self::f(self::METER, 'TEST-PV-01 12.000,0 kWh', 2),
            'customer_number' => self::f('E-300200', 'Kundennummer E-300200'),
            'invoice_number' => self::f('900100', 'Beleg-Nr. 900100'),
        ];
    }

    /** @return list<string> */
    public static function blocksPages(): array
    {
        return [
            "Netz Musterstadt GmbH\nEinspeisegutschrift\nVertragskontonummer 5550001\nBelegnummer 7700\nDatum: 08.10.2026\n"
            . "Abrechnungszeitraum: 15.04.2026 bis 30.09.2026\nGesamtguthaben/-forderung\nEntgelt für Einspeisung -198,50 EUR\n"
            . "Entgelt für Messung 14,28 EUR\nBereits geleistete Abschläge 160,00 EUR\nGesamtguthaben: -24,22 EUR",
            "Mengenermittlung Einspeisung\nZeitraum Zählernummer Zählerstand alt Zählerstand neu Diff. Faktor Menge\n"
            . "15.04.2026 - 30.09.2026 TEST-PV-01 0 2.500 2.500 1 2.500 kWh\nVergütungsrelevante Einspeisemenge 2.500 kWh\n"
            . "Gutschrift für Leistungen des Anlagenbetreibers\nBetragsermittlung Einspeisung\nMenge kWh Einzelpreis Euro/kWh Betrag Euro\n"
            . "15.04.2026 - 30.09.2026 0 bis 10 kW 2.500 -0,0794 -198,50\nEntgelt für Einspeisung -198,50\nKeine Umsatzsteuer nach § 19 UStG\n"
            . "Rechnung für Leistungen des Netzbetreibers\nBetragsermittlung Messentgelt\nEntgelt für Messung netto 12,00\nUmsatzsteuer 19 % auf 12,00 Euro 2,28\nEntgelt für Messung brutto 14,28",
        ];
    }

    public static function blocksAnswer(): array
    {
        $period = 'Abrechnungszeitraum: 15.04.2026 bis 30.09.2026';
        return [
            'supplier' => self::f('Netz Musterstadt GmbH', 'Netz Musterstadt GmbH'),
            'document_date' => self::f('08.10.2026', 'Datum: 08.10.2026'),
            'period_from' => self::f('15.04.2026', $period),
            'period_to' => self::f('30.09.2026', $period),
            'feed_in_kwh' => self::f('2.500', 'Vergütungsrelevante Einspeisemenge 2.500 kWh', 2),
            'total_amount' => self::f('-198,50', 'Entgelt für Einspeisung -198,50 EUR'),
            'metering_fee' => self::f('14,28', 'Entgelt für Messung brutto 14,28', 2),
            'advances_total' => self::f('160,00', 'Bereits geleistete Abschläge 160,00 EUR'),
            'result_kind' => self::f('payout', 'Gesamtguthaben: -24,22 EUR'),
            'result_amount' => self::f('-24,22', 'Gesamtguthaben: -24,22 EUR'),
            'meter_number' => self::f(self::METER, 'TEST-PV-01 0 2.500', 2),
            'contract_number' => self::f('5550001', 'Vertragskontonummer 5550001'),
        ];
    }

    /** Dieselbe Abrechnung, korrigiert: weniger Menge, jetzt eine Forderung. */
    public static function correctedPages(): array
    {
        return [strtr(self::blocksPages()[0], ['Einspeisegutschrift' => 'Korrekturgutschrift', '08.10.2026' => '13.10.2026', '7700' => '7701', '-198,50' => '-182,62',
            '160,00' => '184,22', 'Gesamtguthaben: -24,22 EUR' => 'Gesamtforderung: 15,88 EUR']), strtr(self::blocksPages()[1], ['2.500' => '2.300', '-198,50' => '-182,62'])];
    }

    public static function correctedAnswer(): array
    {
        return array_merge(self::blocksAnswer(), [
            'document_date' => self::f('13.10.2026', 'Datum: 13.10.2026'),
            'feed_in_kwh' => self::f('2.300', 'Vergütungsrelevante Einspeisemenge 2.300 kWh', 2),
            'total_amount' => self::f('-182,62', 'Entgelt für Einspeisung -182,62 EUR'),
            'advances_total' => self::f('184,22', 'Bereits geleistete Abschläge 184,22 EUR'),
            'result_kind' => self::f('reclaim', 'Gesamtforderung: 15,88 EUR'),
            'result_amount' => self::f('15,88', 'Gesamtforderung: 15,88 EUR'),
            'meter_number' => self::f(self::METER, 'TEST-PV-01 0 2.300', 2),
        ]);
    }

    /** @return list<string> */
    public static function withVatPages(): array
    {
        return ["Netz Musterstadt GmbH\nGutschrift\nDatum 08.10.2026\nAbrechnungszeitraum: 15.04.2026 bis 30.09.2026\nNetto USt. Brutto\n"
            . "Gesamtbetrag -198,50 EUR -37,72 EUR -236,22 EUR\nAbschlagszahlungen 160,00 EUR\nGuthaben -76,22 EUR\nEinspeisung 2.500 kWh"];
    }

    public static function withVatAnswer(): array
    {
        $sum = 'Gesamtbetrag -198,50 EUR -37,72 EUR -236,22 EUR';
        return [
            'supplier' => self::f('Netz Musterstadt GmbH', 'Netz Musterstadt GmbH'),
            'document_date' => self::f('08.10.2026', 'Datum 08.10.2026'),
            'period_from' => self::f('15.04.2026', 'Abrechnungszeitraum: 15.04.2026 bis 30.09.2026'),
            'period_to' => self::f('30.09.2026', 'Abrechnungszeitraum: 15.04.2026 bis 30.09.2026'),
            'feed_in_kwh' => self::f('2.500', 'Einspeisung 2.500 kWh'),
            'total_amount' => self::f('-236,22', $sum),
            'amount_net' => self::f('-198,50', $sum),
            'vat_amount' => self::f('-37,72', $sum),
            'advances_total' => self::f('160,00', 'Abschlagszahlungen 160,00 EUR'),
            'result_kind' => self::f('payout', 'Guthaben -76,22 EUR'),
            'result_amount' => self::f('-76,22', 'Guthaben -76,22 EUR'),
        ];
    }

    /** @return list<string> */
    public static function bareReversalPages(): array
    {
        return ["Netz Musterstadt GmbH\nDatum: 13.10.2026\nZeitraum 01.07.2026 bis 30.09.2026\nKorrekturgutschrift Einspeisung -86,40 EUR\nEingespeiste Menge 1.088 kWh"];
    }

    public static function bareReversalAnswer(string $kind = 'payout'): array
    {
        $line = 'Korrekturgutschrift Einspeisung -86,40 EUR';
        return [
            'supplier' => self::f('Netz Musterstadt GmbH', 'Netz Musterstadt GmbH'),
            'document_date' => self::f('13.10.2026', 'Datum: 13.10.2026'),
            'period_from' => self::f('01.07.2026', 'Zeitraum 01.07.2026 bis 30.09.2026'),
            'period_to' => self::f('30.09.2026', 'Zeitraum 01.07.2026 bis 30.09.2026'),
            'feed_in_kwh' => self::f('1.088', 'Eingespeiste Menge 1.088 kWh'),
            'total_amount' => self::f('-86,40', $line),
            'result_kind' => self::f($kind, $line),
        ];
    }
}
