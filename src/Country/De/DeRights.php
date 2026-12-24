<?php
declare(strict_types=1);

namespace Energietracker\Country\De;

/**
 * v3.15.0 (N1027, Welle 2) — Länderkern Deutschland: die Rechte-Regeln. Nur Konstanten, keine Logik (die steht in
 * DeRules, die Fristen mit Gültigkeit in DeData).
 *
 * Wörtlich aus Config\Rights hierher gezogen (Vorklärung P2 §2.2): die Regeln für „Deine Rechte als Kunde“ mit Norm,
 * Quelle, Stand und Prüfstatus, die Arten „Energie“ im Sinne des EnWG, die bundesweiten Feiertage und die
 * Preisobergrenzen des Messstellenbetriebs. Dazu die Prüfungen, die Deutschland anmeldet. Die alten Namen in
 * Config\Rights sind Aliase (`Rights::RULES = ['DE' => DeRights::RULES]` usw.); Form, Reihenfolge und Typen bleiben.
 *
 * Status einer Regel (Config\Rights::STATUSES): W Wortlaut abgerufen, S Sekundärquelle, G gegenlesen, U unsicher (nie
 * in einem Hinweis). `cite: false`: nur für die Gestaltung, nie im Text für Nutzer.
 */
final class DeRights
{
    /** Tag des Abrufs aller Quellen (Konzept §12). */
    public const CHECKED_ON = '2026-11-03';

    /**
     * „Energie“ im Sinne des EnWG: Elektrizität, Gas (und Wasserstoff), § 3 Nr. 31 EnWG
     * (Prüfbericht 55). Nur dort gibt es Grundversorgung, die Fristen des § 40c und die
     * Sonderkündigung nach § 41 Abs. 5 EnWG; nicht bei Fernwärme und Wasser.
     */
    public const ENERGY_UTILITIES = ['strom', 'gas'];

    private const G = 'https://www.gesetze-im-internet.de/';

    /**
     * Regeln Deutschlands. Schlüssel: `<land>.<gesetz>.<paragraf>[.<absatz>[.<satz/nr>]]`, für
     * Quellen ohne Paragraf `<land>.<herausgeber>.<thema>`.
     *
     * @var array<string, array{norm:string, url:string, checked_on:string, status:string,
     *      report:int, utilities:?list<string>, supply_kinds:?list<string>, cite?:bool}>
     */
    public const RULES = [
        // ── EnWG: Abrechnung (A1, A4) ──
        'de.enwg.40c.2' => ['norm' => '§ 40c Abs. 2 EnWG', 'url' => self::G . 'enwg_2005/__40c.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 1, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40c.3' => ['norm' => '§ 40c Abs. 3 EnWG', 'url' => self::G . 'enwg_2005/__40c.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 2, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40c.1' => ['norm' => '§ 40c Abs. 1 EnWG', 'url' => self::G . 'enwg_2005/__40c.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 3, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40b.1' => ['norm' => '§ 40b Abs. 1 EnWG', 'url' => self::G . 'enwg_2005/__40b.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 4, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40.2.6' => ['norm' => '§ 40 Abs. 2 Satz 1 Nr. 6 EnWG', 'url' => self::G . 'enwg_2005/__40.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 5, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40.2.13' => ['norm' => '§ 40 Abs. 2 Satz 1 Nr. 13 EnWG', 'url' => self::G . 'enwg_2005/__40.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 6, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40.3.4' => ['norm' => '§ 40 Abs. 3 Nr. 4 EnWG', 'url' => self::G . 'enwg_2005/__40.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 7, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        // ── EnWG/GVV: Schätzung (A5) ──
        'de.enwg.40a.2.s1' => ['norm' => '§ 40a Abs. 2 Satz 1, 2 EnWG', 'url' => self::G . 'enwg_2005/__40a.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 8, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40a.2.s3' => ['norm' => '§ 40a Abs. 2 Satz 3 EnWG', 'url' => self::G . 'enwg_2005/__40a.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 9, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.40a.1' => ['norm' => '§ 40a Abs. 1 Satz 4, 5 EnWG', 'url' => self::G . 'enwg_2005/__40a.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 10, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.stromgvv.11' => ['norm' => '§ 11 Abs. 1 StromGVV', 'url' => self::G . 'stromgvv/__11.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 11, 'utilities' => ['strom'], 'supply_kinds' => ['basic']],
        'de.gasgvv.11' => ['norm' => '§ 11 Abs. 1 GasGVV', 'url' => self::G . 'gasgvv/__11.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'G', 'report' => 11, 'utilities' => ['gas'], 'supply_kinds' => ['basic']],
        // ── Abschläge (A2) ──
        'de.stromgvv.13' => ['norm' => '§ 13 StromGVV', 'url' => self::G . 'stromgvv/__13.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 12, 'utilities' => ['strom'], 'supply_kinds' => ['basic']],
        'de.gasgvv.13' => ['norm' => '§ 13 GasGVV', 'url' => self::G . 'gasgvv/__13.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 12, 'utilities' => ['gas'], 'supply_kinds' => ['basic']],
        'de.enwg.41b.3' => ['norm' => '§ 41b Abs. 3 EnWG', 'url' => self::G . 'enwg_2005/__41b.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 13, 'utilities' => ['strom', 'gas'], 'supply_kinds' => ['special']],
        'de.avbfernwaermev.25' => ['norm' => '§ 25 AVBFernwärmeV', 'url' => self::G . 'avbfernw_rmev/__25.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 14, 'utilities' => ['fernwaerme'], 'supply_kinds' => null],
        'de.avbwasserv.25' => ['norm' => '§ 25 AVBWasserV', 'url' => self::G . 'avbwasserv/__25.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 15, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.lg_ffm.3_06_o_13_23' => ['norm' => 'LG Frankfurt a. M., 30.05.2023, 3-06 O 13/23',
            'url' => 'https://www.vzbv.de/urteile/gaspreise-vzbv-stoppt-ueberhoehte-abschlaege', 'checked_on' => self::CHECKED_ON,
            'status' => 'S', 'report' => 16, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.vz.advance' => ['norm' => 'Verbraucherzentrale Niedersachsen: Abschlagszahlungen',
            'url' => 'https://www.verbraucherzentrale-niedersachsen.de/wissen/energie/preise-tarife-anbieterwechsel/abschlagszahlungen-fuer-strom-und-gas-richtig-berechnen-120062',
            'checked_on' => self::CHECKED_ON, 'status' => 'S', 'report' => 17, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        // ── Preisänderung und Kündigung (A3, C) ──
        // v3.13.0 — Wortlaut von Satz 2 (Ankündigung) und § 5 Abs. 2 GVV abgerufen 2026-11-16 (Zählung der Frist wie Nr. 52)
        'de.enwg.41.5.s1' => ['norm' => '§ 41 Abs. 5 Satz 1 bis 3 EnWG', 'url' => self::G . 'enwg_2005/__41.html', 'checked_on' => '2026-11-16',
            'status' => 'W', 'report' => 18, 'utilities' => ['strom', 'gas'], 'supply_kinds' => ['special']],
        'de.enwg.41.5.s4' => ['norm' => '§ 41 Abs. 5 Satz 4 EnWG', 'url' => self::G . 'enwg_2005/__41.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 19, 'utilities' => ['strom', 'gas'], 'supply_kinds' => ['special']],
        'de.enwg.41.6' => ['norm' => '§ 41 Abs. 6 EnWG', 'url' => self::G . 'enwg_2005/__41.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 20, 'utilities' => ['strom', 'gas'], 'supply_kinds' => ['special']],
        'de.vz.special_termination' => ['norm' => 'Verbraucherzentrale Niedersachsen: Sonderkündigungsrecht (Stand 24.04.2026)',
            'url' => 'https://www.verbraucherzentrale-niedersachsen.de/themen/energie-wohnen/energiepreise-anbieterwechsel/preiserhoehung-wenn-energieanbieter-das-sonderkuendigungsrecht-verweigern',
            'checked_on' => self::CHECKED_ON, 'status' => 'S', 'report' => 21, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.41b.1' => ['norm' => '§ 41b Abs. 1 Satz 2 EnWG', 'url' => self::G . 'enwg_2005/__41b.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 22, 'utilities' => ['strom', 'gas'], 'supply_kinds' => ['special']],
        'de.enwg.41.4' => ['norm' => '§ 41 Abs. 4 Satz 2 Nr. 6, Abs. 1 Satz 2 Nr. 5 EnWG', 'url' => self::G . 'enwg_2005/__41.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 23, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.stromgvv.5.2' => ['norm' => '§ 5 Abs. 2 StromGVV', 'url' => self::G . 'stromgvv/__5.html', 'checked_on' => '2026-11-16',
            'status' => 'W', 'report' => 24, 'utilities' => ['strom'], 'supply_kinds' => ['basic']],
        'de.gasgvv.5.2' => ['norm' => '§ 5 Abs. 2 GasGVV', 'url' => self::G . 'gasgvv/__5.html', 'checked_on' => '2026-11-16',
            'status' => 'W', 'report' => 24, 'utilities' => ['gas'], 'supply_kinds' => ['basic']],
        'de.stromgvv.5.3' => ['norm' => '§ 5 Abs. 3 StromGVV', 'url' => self::G . 'stromgvv/__5.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 25, 'utilities' => ['strom'], 'supply_kinds' => ['basic']],
        'de.gasgvv.5.3' => ['norm' => '§ 5 Abs. 3 GasGVV', 'url' => self::G . 'gasgvv/__5.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 25, 'utilities' => ['gas'], 'supply_kinds' => ['basic']],
        'de.stromgvv.20' => ['norm' => '§ 20 StromGVV', 'url' => self::G . 'stromgvv/__20.html', 'checked_on' => '2026-11-13',
            'status' => 'W', 'report' => 26, 'utilities' => ['strom'], 'supply_kinds' => ['basic']],
        // v3.13.0 — Wortlaut abgerufen 2026-11-13: gleichlautend mit § 20 StromGVV (zwei Wochen, Textform, Bestätigung)
        'de.gasgvv.20' => ['norm' => '§ 20 GasGVV', 'url' => self::G . 'gasgvv/__20.html', 'checked_on' => '2026-11-13',
            'status' => 'W', 'report' => 26, 'utilities' => ['gas'], 'supply_kinds' => ['basic']],
        'de.stromgvv.17' => ['norm' => '§ 17 Abs. 1 StromGVV', 'url' => self::G . 'stromgvv/__17.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 27, 'utilities' => ['strom'], 'supply_kinds' => ['basic']],
        'de.gasgvv.17' => ['norm' => '§ 17 Abs. 1 GasGVV', 'url' => self::G . 'gasgvv/__17.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'G', 'report' => 27, 'utilities' => ['gas'], 'supply_kinds' => ['basic']],
        'de.stromgvv.18' => ['norm' => '§ 18 StromGVV', 'url' => self::G . 'stromgvv/__18.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 28, 'utilities' => ['strom'], 'supply_kinds' => ['basic']],
        'de.gasgvv.18' => ['norm' => '§ 18 GasGVV', 'url' => self::G . 'gasgvv/__18.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'G', 'report' => 28, 'utilities' => ['gas'], 'supply_kinds' => ['basic']],
        // ── Fernwärme, Wasser, BGB (B1, B2, A1, A5) ──
        'de.avbfernwaermev.24.4' => ['norm' => '§ 24 Abs. 4 bis 7 AVBFernwärmeV', 'url' => self::G . 'avbfernw_rmev/__24.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 29, 'utilities' => ['fernwaerme'], 'supply_kinds' => null],
        'de.avbfernwaermev.32' => ['norm' => '§ 32 AVBFernwärmeV', 'url' => self::G . 'avbfernw_rmev/__32.html', 'checked_on' => '2026-11-13',
            'status' => 'W', 'report' => 30, 'utilities' => ['fernwaerme'], 'supply_kinds' => null],
        'de.bgb.310.2' => ['norm' => '§ 310 Abs. 2 BGB', 'url' => self::G . 'bgb/__310.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 31, 'utilities' => ['strom', 'gas', 'fernwaerme', 'wasser'], 'supply_kinds' => null],
        // v3.15.0 (N4, Lead) — Wortlaut Buchst. a gelesen (10.12.2026): „eine den anderen Vertragsteil länger als zwei Jahre
        // bindende Laufzeit des Vertrags“; ob die Regel für einen Strom- oder Gasvertrag gilt, sagt § 310 Abs. 2 BGB (Nr. 31)
        'de.bgb.309.9' => ['norm' => '§ 309 Nr. 9 BGB', 'url' => self::G . 'bgb/__309.html', 'checked_on' => '2026-12-10',
            'status' => 'W', 'report' => 32, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        // v3.11.0 (Skeptiker H3) — Kündigung nach stillschweigender Verlängerung: nicht sicher belegt, nie im Hinweis
        'de.bgb.309.9.b' => ['norm' => '§ 309 Nr. 9 Buchst. b BGB', 'url' => self::G . 'bgb/__309.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'U', 'report' => 59, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.avbfernwaermev.24.1' => ['norm' => '§ 24 Abs. 1 AVBFernwärmeV', 'url' => self::G . 'avbfernw_rmev/__24.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'U', 'report' => 33, 'utilities' => ['fernwaerme'], 'supply_kinds' => null],
        'de.avbwasserv.24.1' => ['norm' => '§ 24 Abs. 1 AVBWasserV', 'url' => self::G . 'avbwasserv/__24.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 34, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.avbwasserv.20.2' => ['norm' => '§ 20 Abs. 2 AVBWasserV', 'url' => self::G . 'avbwasserv/__20.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 35, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.avbfernwaermev.20.2' => ['norm' => '§ 20 Abs. 2 AVBFernwärmeV', 'url' => self::G . 'avbfernw_rmev/__20.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 35, 'utilities' => ['fernwaerme'], 'supply_kinds' => null],
        'de.avbwasserv.30' => ['norm' => '§ 30 AVBWasserV', 'url' => self::G . 'avbwasserv/__30.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'G', 'report' => 36, 'utilities' => ['wasser'], 'supply_kinds' => null],
        // ── Bonus (A4) ──
        'de.vz.bonus' => ['norm' => '§ 40c Abs. 3 EnWG (Auslegung der Verbraucherzentrale)',
            'url' => 'https://www.verbraucherzentrale.de/wissen/vertraege-reklamation/kundenrechte/wenn-energieanbieter-guthaben-oder-bonus-nicht-auszahlen-10913',
            'checked_on' => self::CHECKED_ON, 'status' => 'S', 'report' => 37, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.bgh.ix_zr_267_20' => ['norm' => 'BGH, 27.07.2023, IX ZR 267/20', 'url' => 'https://rewis.io/urteile/urteil/f7q-27-07-2023-ix-zr-26720/',
            'checked_on' => self::CHECKED_ON, 'status' => 'S', 'report' => 38, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.bgb.195' => ['norm' => '§§ 195, 199 Abs. 1 BGB', 'url' => self::G . 'bgb/__195.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'G', 'report' => 39, 'utilities' => null, 'supply_kinds' => null],
        // ── Messstellenbetrieb (A6, nur Strom) ──
        // v3.13.0 — Wortlaut § 30 Abs. 1 bis 6 MsbG abgerufen 2026-11-13 (keine Regel zur Umrechnung auf 365 Tage)
        'de.msbg.30' => ['norm' => '§ 30 Abs. 1, 3 MsbG', 'url' => self::G . 'messbg/__30.html', 'checked_on' => '2026-11-13',
            'status' => 'W', 'report' => 40, 'utilities' => ['strom'], 'supply_kinds' => null],
        'de.msbg.30.1.4' => ['norm' => '§ 30 Abs. 1 Nr. 4 MsbG', 'url' => self::G . 'messbg/__30.html', 'checked_on' => '2026-11-13',
            'status' => 'W', 'report' => 41, 'utilities' => ['strom'], 'supply_kinds' => null],
        'de.msbg.30.4' => ['norm' => '§ 30 Abs. 4 bis 6 MsbG', 'url' => self::G . 'messbg/__30.html', 'checked_on' => '2026-11-13',
            'status' => 'W', 'report' => 42, 'utilities' => ['strom'], 'supply_kinds' => null],
        'de.msbg.32.1' => ['norm' => '§ 32 Abs. 1 MsbG', 'url' => self::G . 'messbg/__32.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 43, 'utilities' => ['strom'], 'supply_kinds' => null],
        'de.msbg.35.1' => ['norm' => '§ 35 Abs. 1 Nr. 1 MsbG', 'url' => self::G . 'messbg/__35.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 44, 'utilities' => ['strom'], 'supply_kinds' => null],
        'de.msbg.29' => ['norm' => '§ 29 MsbG', 'url' => self::G . 'messbg/__29.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 45, 'utilities' => ['strom'], 'supply_kinds' => null],
        'de.bnetza.msb_costs' => ['norm' => 'Bundesnetzagentur: Kosten des Messstellenbetriebs',
            'url' => 'https://www.bundesnetzagentur.de/DE/Vportal/Energie/Metering/_faq/Kosten_table.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'S', 'report' => 46, 'utilities' => ['strom'], 'supply_kinds' => null],
        // ── Gebührenbescheid (A7, Wasser/Abwasser) ──
        'de.vwgo.70.1' => ['norm' => '§ 70 Abs. 1 VwGO', 'url' => self::G . 'vwgo/__70.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 47, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.vwgo.58.2' => ['norm' => '§ 58 Abs. 2 VwGO', 'url' => self::G . 'vwgo/__58.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 48, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.vwgo.68.1' => ['norm' => '§ 68 Abs. 1 Satz 2, § 74 Abs. 1 VwGO', 'url' => self::G . 'vwgo/__68.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'G', 'report' => 49, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.vwvfg.41.2' => ['norm' => '§ 41 Abs. 2 Satz 1 VwVfG', 'url' => self::G . 'vwvfg/__41.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 50, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.ao.122.2' => ['norm' => '§ 122 Abs. 2 Nr. 1 AO', 'url' => self::G . 'ao_1977/__122.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 50, 'utilities' => ['wasser'], 'supply_kinds' => null],
        // v3.12.0 — späterer Zugang verschiebt die Bekanntgabe (Wortlaut abgerufen 2026-11-09)
        'de.vwvfg.41.2.3' => ['norm' => '§ 41 Abs. 2 Satz 3 VwVfG', 'url' => self::G . 'vwvfg/__41.html', 'checked_on' => '2026-11-09',
            'status' => 'W', 'report' => 50, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.ao.122.2.zugang' => ['norm' => '§ 122 Abs. 2 AO, letzter Halbsatz', 'url' => self::G . 'ao_1977/__122.html', 'checked_on' => '2026-11-09',
            'status' => 'W', 'report' => 50, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.vwgo.80' => ['norm' => '§ 80 Abs. 2 Satz 1 Nr. 1, Abs. 4 Satz 3 VwGO', 'url' => self::G . 'vwgo/__80.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 51, 'utilities' => ['wasser'], 'supply_kinds' => null],
        // v3.13.0 — Wortlaut §§ 186–188, 193 BGB, § 222 ZPO, § 31 VwVfG abgerufen 2026-11-13; dazu der Kündigungsstichtag
        // (ContractService::lastNoticeDay): letzter Zugangstag, dessen Frist spätestens mit dem Vertragsende abläuft
        'de.bgb.188' => ['norm' => '§§ 187 Abs. 1, 188 Abs. 2, 3 BGB', 'url' => self::G . 'bgb/__188.html', 'checked_on' => '2026-11-13',
            'status' => 'W', 'report' => 52, 'utilities' => null, 'supply_kinds' => null],
        // v3.13.0 — § 193 BGB verschiebt keinen Kündigungsstichtag; das Berufungsgericht nannte dort für „bis zum 30.04.
        // mit einer Frist von einem Monat“ den 31.03. als Fristende (Volltext abgerufen 2026-11-13). Nur für die Doku.
        'de.bgh.iii_zr_172_04' => ['norm' => 'BGH, 17.02.2005, III ZR 172/04', 'url' => 'https://lorenz.userweb.mwn.de/urteile/iiizr172_04.htm',
            'checked_on' => '2026-11-13', 'status' => 'S', 'report' => 52, 'utilities' => ['strom', 'gas', 'fernwaerme'], 'supply_kinds' => null, 'cite' => false],
        'de.land.vorverfahren' => ['norm' => '§ 110 JustG NRW, Art. 12 AGVwGO (Bayern)',
            'url' => 'https://steuerzahler.de/aktuelles/detail/rechtsschutz-gegenueber-behoerden-das-widerspruchsverfahren/', 'checked_on' => self::CHECKED_ON,
            'status' => 'U', 'report' => 53, 'utilities' => ['wasser'], 'supply_kinds' => null, 'cite' => false],
        // v3.11.0 (Nachprüfung NP1) — Fristende am Samstag, Sonntag oder Feiertag: der nächste Werktag
        // (Wortlaut gelesen 03.11.2026); Rechtsbehelfsfrist nach VwGO, im Verwaltungsverfahren VwVfG, für Abgaben AO
        'de.vwgo.57.2' => ['norm' => '§ 57 Abs. 2 VwGO, § 222 Abs. 2 ZPO', 'url' => self::G . 'vwgo/__57.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 60, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.vwvfg.31.3' => ['norm' => '§ 31 Abs. 3 VwVfG', 'url' => self::G . 'vwvfg/__31.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 60, 'utilities' => ['wasser'], 'supply_kinds' => null],
        'de.ao.108.3' => ['norm' => '§ 108 Abs. 3 AO', 'url' => self::G . 'ao_1977/__108.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 60, 'utilities' => ['wasser'], 'supply_kinds' => null],
        // Welche Feiertage bundesweit gelten (NATIONWIDE_HOLIDAYS): der 3. Oktober nach dem Einigungsvertrag
        // (gelesen), die übrigen acht nach den Feiertagsgesetzen der Länder. v3.15.0 (N4, E36) — die Feiertagsgesetze
        // aller 16 Länder im Wortlaut gelesen (10.12.2026): Jeder der acht steht in jedem Land als gesetzlicher
        // Feiertag für das ganze Land; den 3. Oktober nennen 15 Länder selbst, Baden-Württemberg nur in § 7 FTG.
        'de.feiertage' => ['norm' => 'Art. 2 Abs. 2 Einigungsvertrag, Feiertagsgesetze der Länder', 'url' => self::G . 'einigvtr/art_2.html',
            'checked_on' => '2026-12-10', 'status' => 'W', 'report' => 61, 'utilities' => ['wasser'], 'supply_kinds' => null],
        // ── Beschwerde, Begriffe, Gestaltung ──
        'de.enwg.111a' => ['norm' => '§ 111a EnWG', 'url' => self::G . 'enwg_2005/__111a.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 54, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.3.31' => ['norm' => '§ 3 Nr. 31, Nr. 57 EnWG', 'url' => self::G . 'enwg_2005/__3.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'W', 'report' => 55, 'utilities' => null, 'supply_kinds' => null],
        'de.bgh.i_zr_113_20' => ['norm' => 'BGH, 09.09.2021, I ZR 113/20',
            'url' => 'https://www.lto.de/recht/juristen/b/bgh-urteil-izr11320-vertragsgenerator-smartlaw-keine-unzulaessige-rechtsdienstleistung-rak-hamburg-rdg-legal-tech',
            'checked_on' => self::CHECKED_ON, 'status' => 'S', 'report' => 56, 'utilities' => null, 'supply_kinds' => null, 'cite' => false],
        'de.bnetza.bills' => ['norm' => 'Bundesnetzagentur: Rechnungen',
            'url' => 'https://www.bundesnetzagentur.de/DE/Vportal/Energie/RechnungenSperrungen/Rechnungen-table.html', 'checked_on' => self::CHECKED_ON,
            'status' => 'S', 'report' => 57, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        'de.enwg.2026' => ['norm' => 'EnWG, Änderung durch BGBl. 2026 I Nr. 226', 'url' => 'https://www.buzer.de/41_EnWG.htm', 'checked_on' => self::CHECKED_ON,
            'status' => 'U', 'report' => 58, 'utilities' => ['strom', 'gas'], 'supply_kinds' => null],
        // v3.15.0 (N4, E48) — Eine Kündigung wirkt erst mit dem Zugang (Wortlaut abgerufen 10.12.2026). Der Brief-Dialog
        // sagt es bei Kündigung und Sonderkündigung (LetterService, Feld `arrival`), nur im Land mit dieser Regel.
        'de.bgb.130.1' => ['norm' => '§ 130 Abs. 1 Satz 1 BGB', 'url' => self::G . 'bgb/__130.html', 'checked_on' => '2026-12-10',
            'status' => 'W', 'report' => 62, 'utilities' => null, 'supply_kinds' => null],
        // v3.15.0 (N4-F5, Entscheidung E63) — Fristende am Wochenende oder Feiertag: nach verbreiteter Ansicht der nächste
        // Werktag auch für die Frist der Nebenkostenabrechnung (§ 193 BGB entsprechend); gerichtlich nicht abschließend
        // geklärt, deshalb U: nie zitiert. Die App rechnet das früheste Ende und sagt am Termin, dass es offen ist
        // (DeRules::tenancyStatementDueMayMove). Wortlaut abgerufen 10.12.2026.
        'de.bgb.193' => ['norm' => '§ 193 BGB', 'url' => self::G . 'bgb/__193.html', 'checked_on' => '2026-12-10',
            'status' => 'U', 'report' => 63, 'utilities' => null, 'supply_kinds' => null],
    ];

    /**
     * v3.11.0 (Nachprüfung NP1) — gesetzliche Feiertage, die in jedem Land des Landes gelten
     * (Prüfbericht 61): feste Tage `MM-DD` und Abstände zum Ostersonntag in Tagen (Karfreitag −2,
     * Ostermontag +1, Christi Himmelfahrt +39, Pfingstmontag +50). Fällt das Ende einer Frist auf
     * Samstag, Sonntag oder einen dieser Tage, endet sie am nächsten Werktag (Prüfbericht 60).
     * Feiertage nur einzelner Länder kennt die App nicht; das sagt der Text.
     *
     * @var array{fixed:list<string>, easter:list<int>}
     */
    public const NATIONWIDE_HOLIDAYS = [
        'fixed' => ['01-01', '05-01', '10-03', '12-25', '12-26'],
        'easter' => [-2, 1, 39, 50],
    ];

    /**
     * Preisobergrenzen des Messstellenbetriebs, eine datierte Liste (`from`, wie die
     * Gas-Umrechnung): brutto je Jahr und Zählpunkt, Anteil des Anschlussnutzers, für den
     * grundzuständigen Messstellenbetreiber (MsbG in der Fassung vom 23.12.2025, BGBl. 2025 I
     * Nr. 347; Prüfbericht 40 bis 46). Geprüft erst ab 2026-01-01 (Entscheidung 4a): Die Beträge
     * der Fassungen 2023 und 02/2025 sind nicht belegt (Prüfbericht 40: U).
     *
     * Je Fall: `device` (mme moderne Messeinrichtung, imsys intelligentes Messsystem), die
     * Fallgruppe über Jahresverbrauch (`kwh_above` < kWh ≤ `kwh_upto`), Leistung der Anlage
     * (`kw_above` < kW ≤ `kw_upto`) oder eine Vereinbarung nach § 14a EnWG (`para_14a`); jedes
     * Merkmal allein genügt, mehrere → die höchste Grenze (§ 30 Abs. 5 MsbG). `cap_eur: null` =
     * angemessenes Entgelt, kein fester Betrag (§ 30 Abs. 1 Nr. 1). Ohne einschlägige Gruppe
     * gilt beim intelligenten Messsystem der optionale Einbau (§ 30 Abs. 3).
     *
     * @var list<array{from:string, cases:list<array<string,mixed>>}>
     */
    public const METERING_CAPS = [
        ['from' => '2026-01-01', 'cases' => [
            ['case' => 'mme', 'device' => 'mme', 'cap_eur' => 25.0, 'rule' => 'de.msbg.32.1'],
            ['case' => 'imsys_optional', 'device' => 'imsys', 'cap_eur' => 30.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_6000', 'device' => 'imsys', 'kwh_above' => 6000, 'kwh_upto' => 10000, 'cap_eur' => 40.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_10000', 'device' => 'imsys', 'kwh_above' => 10000, 'kwh_upto' => 20000, 'kw_above' => 7, 'kw_upto' => 15,
             'para_14a' => true, 'cap_eur' => 50.0, 'rule' => 'de.msbg.30.1.4'],
            ['case' => 'imsys_20000', 'device' => 'imsys', 'kwh_above' => 20000, 'kwh_upto' => 50000, 'kw_above' => 15, 'kw_upto' => 25,
             'cap_eur' => 110.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_50000', 'device' => 'imsys', 'kwh_above' => 50000, 'kwh_upto' => 100000, 'kw_above' => 25, 'kw_upto' => 100,
             'cap_eur' => 140.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_100000', 'device' => 'imsys', 'kwh_above' => 100000, 'kw_above' => 100, 'cap_eur' => null, 'rule' => 'de.msbg.30'],
        ]],
        // v3.15.0 (eeg2, L-EEG2-1 F7 A) — ab 01.01.2027 (Art. 9 BGBl. 2026 I Nr. 426): Art. 4 Nr. 3 „In § 30 Absatz 1 Nummer 4
        // wird die Angabe ‚7 Kilowatt‘ durch die Angabe ‚2 Kilowatt‘ ersetzt.“ (Regelungstext abgerufen 2026-12-23). Die
        // Fallgruppe „Anlagen mit einer installierten Leistung von mehr als 2 Kilowatt bis einschließlich 15 Kilowatt“ (130 €
        // brutto, davon 50 € beim Anschlussnutzer); sonst wie 2026. Dazu Art. 4 Nr. 2: Pflichteinbau nach § 29 Abs. 1 Nr. 2 b
        // „bei Betreibern von Anlagen mit einer installierten Leistung von mehr als 2 Kilowatt“ (bisher 7).
        ['from' => '2027-01-01', 'cases' => [
            ['case' => 'mme', 'device' => 'mme', 'cap_eur' => 25.0, 'rule' => 'de.msbg.32.1'],
            ['case' => 'imsys_optional', 'device' => 'imsys', 'cap_eur' => 30.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_6000', 'device' => 'imsys', 'kwh_above' => 6000, 'kwh_upto' => 10000, 'cap_eur' => 40.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_10000', 'device' => 'imsys', 'kwh_above' => 10000, 'kwh_upto' => 20000, 'kw_above' => 2, 'kw_upto' => 15,
             'para_14a' => true, 'cap_eur' => 50.0, 'rule' => 'de.msbg.30.1.4'],
            ['case' => 'imsys_20000', 'device' => 'imsys', 'kwh_above' => 20000, 'kwh_upto' => 50000, 'kw_above' => 15, 'kw_upto' => 25,
             'cap_eur' => 110.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_50000', 'device' => 'imsys', 'kwh_above' => 50000, 'kwh_upto' => 100000, 'kw_above' => 25, 'kw_upto' => 100,
             'cap_eur' => 140.0, 'rule' => 'de.msbg.30'],
            ['case' => 'imsys_100000', 'device' => 'imsys', 'kwh_above' => 100000, 'kw_above' => 100, 'cap_eur' => null, 'rule' => 'de.msbg.30'],
        ]],
    ];

    /**
     * Die Prüfungen „Deine Rechte als Kunde“, die Deutschland anmeldet, in der Reihenfolge der Anmeldung (bis v3.14 in
     * src/bootstrap.php: Paket rechnung A1, A4, A5, A6, A7, dann Paket vertrag A2, A3). Die Namen sind eingefroren
     * (RightsService::CHECKS, IDs der Befunde); src/bootstrap.php ordnet jedem Namen seine Prüfmaschine zu.
     */
    public const CHECKS = ['bill_late', 'bonus_missing', 'estimate_despite_reading', 'metering_cap', 'fee_notice_deadline',
        'advance_high', 'special_termination'];
}
