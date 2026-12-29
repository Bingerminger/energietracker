<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\Mcp\IdentifierMask;

/**
 * v3.13.0 — Härtung: Ohne `mcp_share_identifiers` ersetzt die App eine Nummer, die der Haushalt kennt, auch dann,
 * wenn sie in einem Namen oder Titel an Buchstaben klebt oder mit anderen Trennern geschrieben ist. Namen und Titel
 * bekommen dazu den zweiten Schritt wie
 * Zitate und Notizen: Was danach noch wie eine Nummer aussieht, wird ersetzt, der Rest des Namens bleibt.
 * Alle Nummern erfunden.
 */
final class McpKnownNumbersInNamesTest extends McpReadTestCase
{
    private const CUSTOMER = '3141592653';
    private const MALO = '50998877665';
    private const SERIAL = '2718';

    /** @var list<string> Titel der Termine: die Kundennummer in verschiedenen Schreibweisen */
    private const TITLES = [
        'Bonus 3141/592653', "Zählerwechsel 3141\u{2014}592653", 'Rückruf Kunde3141592653', 'Lieferstelle DE50998877665',
        "Vertrag 3141\u{00A0}592\u{00A0}653", 'Notiz 3141:592653', 'Gasvertrag 3141592653 prüfen', "Abschlag 3141\u{00B7}592653",
        'Brief 3141592653ab', "Mahnung 3141\u{2013}592653", 'Schreiben 3141 592 653', 'Messstelle DE-509-988-776-65',
    ];
    /** bleiben, wie sie sind: Uhrzeit, Betrag, Tag, Jahr, Menge, die kurze Gerätenummer nur mit Doppelpunkt oder Komma */
    private const HARMLESS = ['Ablesen um 27:18 Uhr', 'Rate 27,18 €', 'Ablesung am 31.12.2026', 'Wartung 2027', 'Tank 1.500 l nachfüllen'];

    private function withNumbers(): void
    {
        $this->household();
        $c = $this->contracts->list('gas')[0];
        $this->contracts->update('gas', (string)$c['id'], ['customer_number' => self::CUSTOMER]);
        $meters = (array)$this->store->read('gas/meters.json', []);
        $meters[0]['malo_id'] = self::MALO;
        $meters[0]['devices'][0]['serial'] = self::SERIAL;
        // eine Bezeichnung der Maske direkt an der Nummer: ihr Wert ist schon ersetzt, sie kippt nicht den ganzen Namen
        $meters[0]['name'] = 'Gas 3141592653 / Vertragskonto3141592653 / Z-7654321';
        $this->store->write('gas/meters.json', $meters);
        $rows = [];
        foreach ([...self::TITLES, ...self::HARMLESS] as $i => $title) {
            $rows[] = ['id' => sprintf('rem_test%04d', $i), 'title' => $title, 'category' => 'heizung_wartung',
                'next_due' => date('Y-m-d', (int)strtotime(self::TODAY . ' +' . ($i + 1) . ' days')), 'recurrence' => 'none',
                'recurrence_months' => null, 'last_done' => null, 'notes' => '', 'active' => true];
        }
        $this->store->write('reminders.json', $rows);
    }

    /** @return array<string,string> Werkzeug → Antwort als Text */
    private function answers(): array
    {
        $ctx = $this->context('mcp', self::TODAY);
        $out = [];
        foreach ([['get_deadlines', ['days' => 60]], ['list_meters', ['include_inactive' => true]], ['get_overview', []],
                  ['get_contracts', ['utility' => 'gas', 'include_past' => true]], ['get_yearly_report', ['year' => 2026]],
                  ['get_insights', []]] as [$tool, $args]) {
            $out[$tool] = (string)json_encode($this->callTool($tool, $args, $ctx), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return $out;
    }

    public function testAKnownNumberIsReplacedInEveryWriting(): void
    {
        $this->withNumbers();
        foreach ($this->answers() as $tool => $json) {
            // Orakel: alles außer Buchstaben und Ziffern weg, dann die Ziffernfolge suchen
            $flat = (string)preg_replace('/[^\p{L}\p{N}]+/u', '', $json);
            foreach ([self::CUSTOMER, self::MALO, '7654321'] as $n) self::assertStringNotContainsString($n, $flat, "$tool: $n");
        }
        $deadlines = $this->answers()['get_deadlines'];
        // die Titel bleiben lesbar, nur die Nummer ist ersetzt
        foreach (['Gasvertrag […] prüfen', 'Rückruf Kunde[…]', 'Brief […]ab', 'Notiz […]', 'Lieferstelle DE[…]'] as $t) {
            self::assertStringContainsString($t, $deadlines);
        }
        foreach (self::HARMLESS as $t) self::assertStringContainsString($t, $deadlines, 'unverändert');
        self::assertStringContainsString('"name":"Gas […] / Vertragskonto[…] / Z-[…]"', $this->answers()['list_meters'], 'der Zählername bleibt lesbar');
    }

    public function testWithTheSwitchEverythingStays(): void
    {
        $this->withNumbers();
        $this->settings->set(['mcp_share_identifiers' => true]);
        $json = $this->answers()['get_deadlines'];
        self::assertStringContainsString('Rückruf Kunde3141592653', $json);
        self::assertStringContainsString('Lieferstelle DE50998877665', $json);
    }

    /** doc-claim `mcp-identifier-mask`: Die Anleitung verspricht, was die Tests hier halten (DE und EN). */
    public function testTheDocsPromiseWhatTheseTestsHold(): void
    {
        $root = dirname(__DIR__, 4);
        $want = ['de' => ['Trennzeichen zwischen den Ziffern', 'an Buchstaben', 'Namen und Titeln', 'lesbar'],
                 'en' => ['separators between the digits', 'next to letters', 'names and titles', 'readable']];
        foreach (['de' => 'docs/anleitungen/ki-assistent.md', 'en' => 'docs/en/anleitungen/ki-assistent.md'] as $lang => $file) {
            $src = (string)file_get_contents("$root/$file");
            $at = strpos($src, '<!-- doc-claim: mcp-identifier-mask');
            self::assertNotFalse($at, "$file: Marker fehlt");
            $bullet = (string)preg_replace('/\s+/u', ' ', substr($src, (int)strrpos(substr($src, 0, $at), "\n- "), $at - (int)strrpos(substr($src, 0, $at), "\n- ")));
            foreach ($want[$lang] as $w) self::assertStringContainsString($w, $bullet, "$file: „{$w}“");
        }
    }

    /** Die Regeln der Maske an Beispielen: Rand, Trenner, Länge; Angaben für Briefe nie in einem längeren Wort. */
    public function testTheMaskRules(): void
    {
        $m = IdentifierMask::of([self::CUSTOMER, self::SERIAL, 'ABCD1234EFGH'], IdentifierMask::personal(['Ida Muster'], ['Ahornstieg 4']));
        self::assertSame('Kunde[…]', $m->known('Kunde3141592653'));
        self::assertSame('Nr. […]', $m->known("Nr. 3141\u{2013}592653"));
        self::assertSame('03141592653', $m->known('03141592653'), 'eine längere Zahl ist eine andere Nummer');
        self::assertSame('31415926530', $m->known('31415926530'));
        self::assertSame('MeLo[…]', $m->known('MeLoABCD1234EFGH'), 'lang: an Buchstaben');
        self::assertSame('27:18 Uhr, 27,18 €, Gerät […]', $m->known('27:18 Uhr, 27,18 €, Gerät 2718'), 'kurz: nur die bisherigen Trenner');
        self::assertSame('Gerät[…]x', $m->known('Gerät2718x'), 'Ziffern am Rand: auch kurz an Buchstaben');
        self::assertSame('27185', $m->known('27185'), 'nie an Ziffern');
        self::assertSame('ABCD1234EFG', $m->known('ABCD1234EFG'), 'ein Zeichen fehlt: keine Nummer des Haushalts');
        self::assertSame('Musterstadt, […]', $m->known('Musterstadt, Ida Muster'), 'Name nicht im längeren Wort');
        self::assertSame('Musterweg', $m->known('Musterweg'));
        // zweiter Schritt nur an Namen und Titeln: Unbekanntes, das wie eine Nummer aussieht
        self::assertSame('Keller Z-[…]', $m->name('Keller Z-7654321'));
        self::assertSame('Keller […]', $m->name('Keller AB123CD'), 'Buchstaben mit drei Ziffern: das ganze Stück');
        self::assertSame('Wärmepumpe WP2', $m->name('Wärmepumpe WP2'));
        self::assertSame('Ablesung am 31.12.2026 um 12:34', $m->name('Ablesung am 31.12.2026 um 12:34'));
        self::assertSame('Kundennummer […]', $m->name('Kundennummer 98-76-54-32'));
        self::assertSame('Keller Z-7654321', IdentifierMask::off()->name('Keller Z-7654321'), 'mit dem Schalter unverändert');
    }

    /**
     * v3.15.0 — Zeichen je Art, fest gewählt (nicht aus der Maske abgeleitet). Die Person sieht sie nicht; die Maske
     * entfernt sie vor dem Vergleich, auch außerhalb der Formatzeichen (Cf).
     */
    private const INVISIBLE_BY_KIND = [
        'Steuerzeichen (Cc)'                 => [0x0001, 0x001B, 0x007F, 0x009F],
        'Formatzeichen (Cf)'                 => [0x00AD, 0x061C, 0x180E, 0x200B, 0x200D, 0x2060, 0x2063, 0xFEFF, 0x1BCA0, 0x1D173, 0xE0001, 0xE0041],
        'Variantenwähler und Verbinder (Mn)' => [0x034F, 0x17B4, 0x17B5, 0x180B, 0x180F, 0xFE00, 0xFE0E, 0xFE0F, 0xE0100, 0xE01EF],
        'Füllzeichen (Lo)'                   => [0x115F, 0x1160, 0x3164, 0xFFA0],
        'reserviert und ignorierbar (Cn)'    => [0x2065, 0xFFF0, 0xE0FFF],
    ];
    /** sichtbare Trennzeichen (Zs, Zl, Zp): Sie bleiben stehen, die Maske überbrückt sie */
    private const SEPARATORS = [0x0020, 0x00A0, 0x2009, 0x202F, 0x3000, 0x2028, 0x2029];

    /** Durchlauf über die Arten: unsichtbar zwischen den Ziffern, an jedem Schritt der Maske */
    public function testInvisibleCharactersOfEveryKindDoNotSplitAKnownNumber(): void
    {
        $m = IdentifierMask::of([self::CUSTOMER, self::SERIAL]);
        $n = 0;
        foreach (self::INVISIBLE_BY_KIND as $kind => $points) {
            foreach ($points as $cp) {
                $c = mb_chr($cp, 'UTF-8');
                $why = sprintf('%s, U+%04X', $kind, $cp);
                $split = substr(self::CUSTOMER, 0, 5) . $c . substr(self::CUSTOMER, 5);
                self::assertSame('Gaswerk […]', $m->known("Gaswerk $split"), "$why: Anbieter und Tarif");
                self::assertSame('Gaswerk […]', $m->known('Gaswerk ' . implode($c, str_split(self::CUSTOMER))), "$why: zwischen allen Ziffern");
                self::assertSame('Gerät […]', $m->known("Gerät 27{$c}18"), "$why: kurze Nummer");
                self::assertSame('Rückruf […]', $m->name("Rückruf $split"), "$why: Name oder Titel");
                // ein Füllzeichen ist ein Buchstabe: Schon der erste Durchgang sieht ein Stück aus Buchstaben und Ziffern, das Zitat fällt weg
                self::assertSame($kind === 'Füllzeichen (Lo)' ? null : 'Zitat […]', $m->quote("Zitat $split"), "$why: Zitat");
                self::assertSame('Rechnung_[…].pdf', $m->fileName("Rechnung_$split.pdf"), "$why: Dateiname");
                self::assertSame('Rückruf […]', $m->name("Rückruf 98765{$c}43210"), "$why: auch eine unbekannte Nummer bleibt eine Nummer");
                self::assertSame('Gaswerk ' . self::CUSTOMER, IdentifierMask::off()->known("Gaswerk $split"), "$why: mit dem Schalter, wie sie zu sehen ist");
                $n++;
            }
        }
        self::assertSame(33, $n, 'alle Zeichen geprüft');
        // Trennzeichen bleiben stehen und trennen keine bekannte Nummer
        foreach (self::SEPARATORS as $cp) {
            $c = mb_chr($cp, 'UTF-8');
            $why = sprintf('Trennzeichen U+%04X', $cp);
            self::assertSame('Gaswerk […]', $m->known('Gaswerk ' . substr(self::CUSTOMER, 0, 5) . $c . substr(self::CUSTOMER, 5)), $why);
            self::assertSame('Gerät […]', $m->known("Gerät 27{$c}18"), "$why: kurze Nummer");
            self::assertSame("Gaswerk 31415{$c}92653", IdentifierMask::off()->known("Gaswerk 31415{$c}92653"), "$why: bleibt stehen");
            self::assertSame("Abschlag 98765{$c}43210", $m->name("Abschlag 98765{$c}43210"), "$why: sichtbare Lücke wie bisher");
        }
        // das leere Braille-Zeichen: eine Lücke, also ein Leerzeichen
        self::assertSame('Gaswerk […]', $m->known("Gaswerk 31415\u{2800}92653"), 'leeres Zeichen');
        self::assertSame('Gerät […]', $m->known("Gerät 27\u{2800}18"), 'leeres Zeichen, kurze Nummer');
        self::assertSame('Gaswerk 31415 92653', IdentifierMask::off()->known("Gaswerk 31415\u{2800}92653"), 'mit dem Schalter als Leerzeichen');
        self::assertSame('Abschlag 98765 43210', $m->name("Abschlag 98765\u{2800}43210"), 'wie ein sichtbares Leerzeichen');
    }

    /** Ein bekannter Wert, gespeichert mit einem unsichtbaren Zeichen, trifft den Text ohne dieses Zeichen (beide Seiten gleich). */
    public function testAKnownValueIsReadAsShownToo(): void
    {
        foreach ([0x3164, 0x115F, 0xFE0F, 0x034F, 0x200B] as $cp) {
            $c = mb_chr($cp, 'UTF-8');
            $m = IdentifierMask::of(["31415{$c}92653"]);
            self::assertSame('Kd […]', $m->known('Kd ' . self::CUSTOMER), sprintf('U+%04X im bekannten Wert', $cp));
            self::assertSame('Kd […]', $m->known("Kd 31415{$c}92653"), sprintf('U+%04X auf beiden Seiten', $cp));
        }
    }

    /**
     * Durchlauf über alle Zeichen und Kategorien: Die Maske entfernt genau Steuerzeichen (außer Leerraum), Formatzeichen
     * und die ignorierbaren Zeichen (Unicode-Eigenschaft, hier aus PCRE selbst), seit v3.15.0 auch Zeichen privater
     * Nutzung; alles andere bleibt, wie es ist.
     */
    public function testOnlyIgnorableCharactersVanish(): void
    {
        if (PCRE_VERSION_MAJOR === 10 && PCRE_VERSION_MINOR < 40) self::markTestSkipped('PCRE ' . PCRE_VERSION . ' kennt die Eigenschaft \p{DI} nicht (ab 10.40)');
        $off = IdentifierMask::off();
        $wrong = [];
        $vanished = 0;
        for ($cp = 0; $cp <= 0x10FFFF; $cp++) {
            if ($cp >= 0xD800 && $cp <= 0xDFFF) continue;
            $c = (string)mb_chr($cp, 'UTF-8');
            $gone = preg_match('/^(?:\p{Cf}|\p{DI}|\p{Co}|(?!\s)\p{Cc})$/u', $c) === 1;
            $want = $cp === 0x2800 ? 'a b' : ($gone ? 'ab' : "a{$c}b");
            if ($off->known("a{$c}b") !== $want) $wrong[] = sprintf('U+%04X', $cp);
            if ($gone) $vanished++;
        }
        self::assertSame([], array_slice($wrong, 0, 20), count($wrong) . ' Zeichen falsch behandelt');
        self::assertGreaterThan(4000, $vanished, 'die Probe prüft etwas');
        // die Bereiche der Maske sind die Eigenschaft, Codepunkt für Codepunkt
        $diff = [];
        for ($cp = 0; $cp <= 0x10FFFF; $cp++) {
            if ($cp >= 0xD800 && $cp <= 0xDFFF) continue;
            $c = (string)mb_chr($cp, 'UTF-8');
            if (preg_match('/^[' . IdentifierMask::IGNORABLE . ']$/u', $c) !== preg_match('/^\p{DI}$/u', $c)) $diff[] = sprintf('U+%04X', $cp);
        }
        self::assertSame([], $diff, 'IGNORABLE weicht von Default_Ignorable_Code_Point ab');
    }

    /** @return array<string,array{0:list<int>}> v3.15.0 — Härtung der Maske, je Art */
    public static function hardeningKinds(): array
    {
        return [
            'Mn' => [[0x0332, 0x0333, 0x0336, 0x0335, 0x0338, 0x0305, 0x0301, 0x20D2, 0x1AB0]],
            'Me' => [[0x20E3, 0x20DD, 0x20DE, 0x20E0, 0x0488]],
            'Mc' => [[0x0903, 0x093E, 0x0BBE, 0x1D165]],
        ];
    }

    /**
     * v3.15.0 — Härtung der Maske für Kennnummern: an jedem Schritt, mit und ohne Schalter. Dasselbe Zeichen an einem
     * Buchstaben bleibt.
     *
     * @param list<int> $points
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('hardeningKinds')]
    public function testHardeningOfTheMaskPerKind(array $points): void
    {
        $m = IdentifierMask::of([self::CUSTOMER, self::SERIAL]);
        foreach ($points as $cp) {
            $c = mb_chr($cp, 'UTF-8');
            $why = sprintf('U+%04X', $cp);
            $each = implode('', array_map(fn(string $d): string => $d . $c, str_split(self::CUSTOMER)));
            $split = substr(self::CUSTOMER, 0, 5) . $c . substr(self::CUSTOMER, 5);
            foreach (['an jeder Ziffer' => $each, 'einmal dazwischen' => $split] as $how => $n) {
                self::assertSame('Gaswerk […]', $m->known("Gaswerk $n"), "$why, $how: Anbieter und Tarif");
                self::assertSame('Rückruf […]', $m->name("Rückruf $n"), "$why, $how: Name oder Titel");
                self::assertSame('Zitat […]', $m->quote("Zitat $n"), "$why, $how: Zitat");
                self::assertSame('Rechnung_[…].pdf', $m->fileName("Rechnung_$n.pdf"), "$why, $how: Dateiname");
                self::assertSame('Gaswerk ' . self::CUSTOMER, IdentifierMask::off()->known("Gaswerk $n"), "$why, $how: mit dem Schalter, wie sie zu sehen ist");
            }
            self::assertSame('Gerät […]', $m->known("Gerät 2{$c}7{$c}1{$c}8{$c}"), "$why: kurze Nummer");
            self::assertSame('Rückruf […]', $m->name("Rückruf 98765{$c}43210"), "$why: auch eine unbekannte Nummer bleibt eine Nummer");
            self::assertSame('Rückruf […]', $m->name("{$c}Rückruf 98765{$c}43210"), "$why: am Anfang ohne Buchstaben davor");
            self::assertSame("Zähler A{$c}", $m->name("Zähler A{$c}"), "$why: an einem Buchstaben bleibt es");
            self::assertSame("Zähler A{$c}", IdentifierMask::off()->known("Zähler A{$c}"), "$why: an einem Buchstaben auch mit dem Schalter");
        }
    }

    /**
     * v3.15.0 — Härtung der Maske für Kennnummern, Reihenfolge der Schritte: erst die ignorierbaren Zeichen, dann der Rest.
     * Ein Füllzeichen ist ein Buchstabe.
     */
    public function testHardeningOfTheMaskStepByStep(): void
    {
        $m = IdentifierMask::of([self::CUSTOMER, self::SERIAL]);
        foreach ([0x3164, 0x115F, 0x1160, 0xFFA0] as $filler) {
            $f = mb_chr($filler, 'UTF-8');
            $why = sprintf('U+%04X', $filler);
            self::assertSame('Gaswerk […]', $m->known("Gaswerk 31415{$f}\u{0332}92653"), $why);
            self::assertSame('Gerät […]', $m->known("Gerät 27{$f}\u{20E3}18"), "$why: kurze Nummer");
            self::assertSame('Gaswerk ' . self::CUSTOMER, IdentifierMask::off()->known("Gaswerk 31415{$f}\u{0332}92653"), "$why: mit dem Schalter");
        }
        self::assertSame('Raum 1', $m->name("Raum 1\u{FE0F}\u{20E3}"), 'mit Variantenwähler davor');
        self::assertSame('Gaswerk […]', $m->known("Gaswerk 31415\u{FE0F}\u{20E3}92653"), 'mit Variantenwähler davor, zwischen den Ziffern');
        self::assertSame('Gaswerk […]', $m->known("Gaswerk 31415\u{2800}\u{0332}92653"), 'am leeren Zeichen: die Lücke bleibt');
    }

    /**
     * v3.15.0 — Härtung der Maske für Kennnummern, Durchlauf über alle Zeichen zwischen zwei Ziffern: Es verschwinden
     * genau die ignorierbaren und die kombinierenden Zeichen (Kategorie M, aus PCRE selbst). Zwischen zwei Buchstaben
     * hält testOnlyIgnorableCharactersVanish fest, dass M bleibt.
     */
    public function testHardeningOfTheMaskEveryCodePoint(): void
    {
        if (PCRE_VERSION_MAJOR === 10 && PCRE_VERSION_MINOR < 40) self::markTestSkipped('PCRE ' . PCRE_VERSION . ' kennt die Eigenschaft \p{DI} nicht (ab 10.40)');
        $off = IdentifierMask::off();
        $wrong = [];
        $marks = 0;
        for ($cp = 0; $cp <= 0x10FFFF; $cp++) {
            if ($cp >= 0xD800 && $cp <= 0xDFFF) continue;
            $c = (string)mb_chr($cp, 'UTF-8');
            $mark = preg_match('/^\p{M}$/u', $c) === 1;
            $gone = $mark || preg_match('/^(?:\p{Cf}|\p{DI}|\p{Co}|(?!\s)\p{Cc})$/u', $c) === 1;
            $want = $cp === 0x2800 ? '1 2' : ($gone ? '12' : "1{$c}2");
            if ($off->known("1{$c}2") !== $want) $wrong[] = sprintf('U+%04X', $cp);
            if ($mark) $marks++;
        }
        self::assertSame([], array_slice($wrong, 0, 20), count($wrong) . ' Zeichen falsch behandelt');
        self::assertGreaterThan(2000, $marks, 'die Probe prüft etwas');
    }

    /**
     * v3.15.0 — Härtung der Maske für Kennnummern: bekannte Werte und Angaben für Briefe auch dann, wenn ihre Zeichen
     * kombinierende Zeichen tragen (an jedem Zeichen oder an einem Buchstaben). Der übrige Text bleibt, wie er ist.
     */
    public function testHardeningOfTheMaskKnownValues(): void
    {
        $personal = IdentifierMask::personal(['Ida Quellberg'], ['Lindenhof 7']);
        $m = IdentifierMask::of(['GZ-0001', self::CUSTOMER], $personal);
        $each = fn(string $s, string $c): string => implode('', array_map(fn(string $x): string => $x . $c, mb_str_split($s)));
        foreach ([0x0332, 0x0336, 0x0301, 0x0308, 0x20DD, 0x0903] as $cp) {
            $c = mb_chr($cp, 'UTF-8');
            $why = sprintf('U+%04X', $cp);
            self::assertSame('Gaswerk […]', $m->known('Gaswerk ' . $each('GZ-0001', $c)), "$why: Anbieter und Tarif, an jedem Zeichen");
            self::assertSame('Gaswerk […]', $m->known("Gaswerk G{$c}Z-0001"), "$why: an einem Buchstaben");
            self::assertSame('Grund […]', $m->known('Grund ' . $each(self::CUSTOMER, $c)), "$why: lange Nummer");
            self::assertSame('Brief an […]', $m->name('Brief an Ida ' . $each('Quellberg', $c)), "$why: Name für Briefe, an jedem Buchstaben");
            self::assertSame('Brief an […]', $m->name("Brief an Ida Quel{$c}lberg"), "$why: Name für Briefe, an einem Buchstaben");
            self::assertSame('Post an […]', $m->known("Post an Que{$c}llberg"), "$why: ein Wort des Namens");
            self::assertSame('Brief an […]', IdentifierMask::off($personal)->name('Brief an Ida ' . $each('Quellberg', $c)), "$why: Name für Briefe auch mit dem Schalter");
            // auch am Leerzeichen: Wörter unter MIN_KNOWN Zeichen bleiben wie im Text ohne solche Zeichen, der Rest verschwindet
            foreach (['ohne Schalter' => $m, 'mit Schalter' => IdentifierMask::off($personal)] as $which => $mm) {
                $flat = (string)preg_replace('/[^\p{L}\p{N}]+/u', '', (string)$mm->name('Brief an ' . $each('Ida Quellberg', $c)));
                self::assertStringNotContainsString('Quellberg', $flat, "$why, $which: an jedem Zeichen der Zeile");
            }
            self::assertSame("Zähler A{$c}B", $m->name("Zähler A{$c}B"), "$why: ohne bekannten Wert bleibt der Text");
        }
    }

    /**
     * v3.15.0 — Härtung der Maske für Kennnummern: Zeichen privater Nutzung, je Ebene, an jedem Schritt der Maske.
     */
    public function testHardeningOfTheMaskPrivateUse(): void
    {
        $m = IdentifierMask::of([self::CUSTOMER, self::SERIAL]);
        foreach ([0xE000, 0xF8FF, 0xF0000, 0xFFFFD, 0x100000, 0x10FFFD] as $cp) {
            $c = mb_chr($cp, 'UTF-8');
            $why = sprintf('U+%04X', $cp);
            $split = substr(self::CUSTOMER, 0, 5) . $c . substr(self::CUSTOMER, 5);
            self::assertSame('Gaswerk […]', $m->known("Gaswerk $split"), "$why: Anbieter und Tarif");
            self::assertSame('Gaswerk […]', $m->known('Gaswerk ' . implode($c, str_split(self::CUSTOMER))), "$why: zwischen allen Ziffern");
            self::assertSame('Gerät […]', $m->known("Gerät 27{$c}18"), "$why: kurze Nummer");
            self::assertSame('Gerät […]', $m->known("Gerät 27{$c}\u{0332}18"), "$why: mit einem kombinierenden Zeichen dahinter");
            self::assertSame('Rückruf […]', $m->name("Rückruf $split"), "$why: Name oder Titel");
            self::assertSame('Zitat […]', $m->quote("Zitat $split"), "$why: Zitat");
            self::assertSame('Rechnung_[…].pdf', $m->fileName("Rechnung_$split.pdf"), "$why: Dateiname");
            self::assertSame('Rückruf […]', $m->name("Rückruf 98765{$c}43210"), "$why: auch eine unbekannte Nummer bleibt eine Nummer");
            self::assertSame('Gaswerk ' . self::CUSTOMER, IdentifierMask::off()->known("Gaswerk $split"), "$why: mit dem Schalter, wie sie zu sehen ist");
            self::assertSame('Heizung', $m->name("Heizung{$c}"), "$why: allein");
        }
    }

    /** v3.15.1 — Härtung der Maske für Kennnummern: Namen und Titel an jeder Stelle der Nummer, bekannt oder nicht. */
    public function testHardeningOfTheMaskEveryPosition(): void
    {
        $long = '2236067977499789';
        $m = IdentifierMask::of([self::CUSTOMER, $long]);
        $n = 0;
        foreach ([...array_merge(...array_values(self::INVISIBLE_BY_KIND)), 0xE000, 0x0332, 0x20E3] as $cp) {
            $c = mb_chr($cp, 'UTF-8');
            $why = sprintf('U+%04X', $cp);
            for ($i = 1; $i < strlen(self::CUSTOMER); $i++) {
                $split = fn(string $number): string => substr($number, 0, $i) . $c . substr($number, $i);
                self::assertSame('Rückruf […]', $m->name('Rückruf ' . $split(self::CUSTOMER)), "$why, Stelle $i");
                self::assertSame('Rückruf […]', $m->name('Rückruf ' . $split('9876543210')), "$why, Stelle $i: eine Nummer, die der Haushalt nicht kennt");
                $n++;
            }
            self::assertSame('Rückruf […] prüfen', $m->name('Rückruf ' . implode($c, [substr($long, 0, 5), substr($long, 5, 6), substr($long, 11)]) . ' prüfen'), "$why, zweimal");
        }
        self::assertSame(36 * 9, $n, 'alle Zeichen und Stellen geprüft');
        for ($i = 1; $i < strlen(self::CUSTOMER); $i++) {
            self::assertSame('Rückruf […]', $m->name('Rückruf ' . substr(self::CUSTOMER, 0, $i) . "\u{2800}" . substr(self::CUSTOMER, $i)), "leeres Zeichen, Stelle $i");
        }
        // mit einem Trennzeichen daneben, und eine Nummer mit Buchstaben
        $m = IdentifierMask::of([self::CUSTOMER, 'ABCD1234567EFGH']);
        self::assertSame('Rückruf […] prüfen', $m->name("Rückruf 3141\u{200B} 592653 prüfen"));
        self::assertSame('Rückruf […] prüfen', $m->name("Rückruf 3141-\u{00AD}592653 prüfen"));
        foreach ([2, 4, 6, 11, 13] as $i) {
            self::assertSame('Zähler […]', $m->name('Zähler ' . substr('ABCD1234567EFGH', 0, $i) . "\u{200B}" . substr('ABCD1234567EFGH', $i)), "Stelle $i");
        }
        self::assertSame('Rückruf ' . self::CUSTOMER, IdentifierMask::off()->name("Rückruf 3141\u{200B}592653"), 'mit dem Schalter, wie sie zu sehen ist');
    }

    /**
     * Gegenprobe: Namen mit Umlauten, Akzenten, Bindestrichen, andere Schriften und Emojis bleiben, wie sie sind. Die
     * Paare darunter zeigen, warum ganze Kategorien nicht taugen: Das sichtbare Zeichen bleibt, das ignorierbare
     * daneben aus derselben Kategorie fällt.
     */
    public function testNamesWithAccentsHyphensAndOtherScriptsStayAsTheyAre(): void
    {
        $names = ['Müller-Lüdenscheidt', "Mu\u{0308}ller-Lu\u{0308}denscheidt", 'Groß-Öztürk', 'François Lefèvre', 'Łódź-Süd',
            'Zoë Ærø', 'Hans-Jürgen', 'Wärmepumpe WP2', 'Ablesung am 31.12.2026 um 12:34', 'Rate 27,18 €', '김하늘', 'Ελένη',
            'Дмитрий', 'स्मिता', 'สมศักดิ์', 'عبد الله', 'Heizung 🔥', 'Tank 1.500 l nachfüllen',
            // v3.15.0 — mehrere Akzente übereinander an einem Buchstaben (zerlegt)
            "Nguye\u{0302}\u{0303}n", "\u{05E9}\u{05B8}\u{05C1}\u{05DC}\u{05D5}\u{05B9}\u{05DD}"];
        foreach (['ohne Schalter' => IdentifierMask::of([self::CUSTOMER, self::SERIAL]), 'mit Schalter' => IdentifierMask::off()] as $which => $m) {
            foreach ($names as $name) {
                foreach (['known', 'name', 'quote'] as $step) self::assertSame($name, $m->$step($name), "$which, $step: $name");
            }
        }
        $m = IdentifierMask::of([self::CUSTOMER]);
        self::assertSame("Mu\u{0308}ller", $m->name("Mu\u{034F}\u{0308}ller"), 'Mn: der Umlaut bleibt, der Verbinder fällt');
        self::assertSame('김하늘', $m->name("김\u{3164}하늘"), 'Lo: der Hangul-Buchstabe bleibt, das Füllzeichen fällt');
        self::assertSame('☀ PV-Anlage', $m->name("☀\u{FE0F} PV-Anlage"), 'das Emoji bleibt, sein Variantenwähler fällt');
    }
}
