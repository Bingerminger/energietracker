<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services\Mcp;

use Energietracker\Services\AgendaService;
use Energietracker\Services\Mcp\IdentifierMask;
use Energietracker\Services\ResponsibilityService;

/**
 * v3.14.0 — Ohne `mcp_share_identifiers` geht jeder Text, den die KI bekommt, durch die Kennnummern-Maske, auch
 * „Zuständig“ an einem Termin (freier Text oder der Name einer Person, auch geerbt vom Zähler). Die Maske prüft den Text,
 * wie ihn die Person sieht: Formatzeichen und Steuerzeichen, die die App nicht anzeigt, trennen keine Kennnummer und
 * keinen Namen. Mit dem Schalter kommt die Nummer an, wie sie zu sehen ist. Alle Nummern und Namen erfunden.
 */
final class McpMaskFieldsTest extends McpReadTestCase
{
    private const NUMBER = '2718281828';
    private const SENDER = 'Ida Quellberg';
    private const PERSON = 'u_paul0001';

    /** unsichtbare Zeichen, je eins zwischen den Ziffern der Nummer */
    private const INVISIBLE = [
        'Nullbreite'                => "\u{200B}",
        'weicher Trennstrich'       => "\u{00AD}",
        'Wortverbinder'             => "\u{2060}",
        'Nullbreite ohne Umbruch'   => "\u{FEFF}",
        'unsichtbares Trennzeichen' => "\u{2063}",
        'Nullbreiten-Verbinder'     => "\u{200D}",
        'Richtungszeichen'          => "\u{200E}",
        'Steuerzeichen'             => "\u{0001}",
        // v3.15.0 — Härtung: ignorierbare Zeichen außerhalb der Formatzeichen (Mn, Lo)
        'Graphem-Verbinder'         => "\u{034F}",
        'Variantenwähler 1'         => "\u{FE00}",
        'Variantenwähler 16'        => "\u{FE0F}",
        'Variantenwähler 17'        => "\u{E0100}",
        'Khmer-Vokal ohne Bild'     => "\u{17B4}",
        'Mongolischer Variantenwähler' => "\u{180B}",
        'Hangul-Füllzeichen'        => "\u{3164}",
        'halbbreites Füllzeichen'   => "\u{FFA0}",
        // v3.15.0 — Härtung: Zeichen privater Nutzung (Co)
        'private Nutzung'           => "\u{E000}",
    ];

    /** Termine: Titel → Zuständig */
    private const ASSIGNED = [
        'Ablesen lassen'   => 'Kundennr. 2718281828',
        'Heizung prüfen'   => 'Paul KdNr2718281828',
        'Fenster abdichten' => 'Hausverwaltung Z-7654321',
        'Rauchmelder'      => 'Anna Beispiel',
    ];

    /** @param array<string,array{0:string,1?:string}> $rows Titel → [Zuständig, Personen-ID] */
    private function reminders(array $rows): void
    {
        $out = [];
        $i = 0;
        foreach ($rows as $title => $who) {
            $out[] = ['id' => sprintf('rem_mask%04d', $i), 'title' => $title, 'category' => 'heizung_wartung',
                'next_due' => date('Y-m-d', (int)strtotime(self::TODAY . ' +' . (++$i) . ' days')), 'recurrence' => 'none',
                'recurrence_months' => null, 'last_done' => null, 'notes' => '', 'active' => true]
                + ($who[0] !== '' ? ['assignee' => $who[0]] : []) + (isset($who[1]) ? ['assignee_id' => $who[1]] : []);
        }
        $this->store->write('reminders.json', $out);
    }

    /** Die Kundennummer am Gasvertrag, die Person am Gaszähler (Termine des Zählers erben sie). */
    private function withAssignees(): void
    {
        $this->household();
        $c = $this->contracts->list('gas')[0];
        $this->contracts->update('gas', (string)$c['id'], ['customer_number' => self::NUMBER]);
        $meters = (array)$this->store->read('gas/meters.json', []);
        $meters[0]['assignee_id'] = self::PERSON;
        $this->store->write('gas/meters.json', $meters);
        $people = new ResponsibilityService($this->store);
        $people->attachPeople(fn(string $id): ?array => $id === self::PERSON ? ['id' => self::PERSON, 'name' => 'Paul KdNr2718281828'] : null);
        $agenda = $this->svc(AgendaService::class);
        self::assertInstanceOf(AgendaService::class, $agenda);
        $agenda->attachResponsibility($people);
        $rows = [];
        foreach (self::ASSIGNED as $title => $who) $rows[$title] = $who === 'Paul KdNr2718281828' ? [$who, self::PERSON] : [$who];
        $rows['Rückruf 2718281828'] = ['Anna Beispiel'];
        $this->reminders($rows);
    }

    /** @return array<string,?string> Titel → Zuständig bei der KI */
    private function assignees(): array
    {
        $out = [];
        foreach ($this->callTool('get_deadlines', ['days' => 60], $this->context('mcp', self::TODAY))['events'] as $e) {
            $out[(string)($e['untrusted']['title'] ?? '')] = $e['untrusted']['assignee'] ?? null;
        }
        return $out;
    }

    public function testTheAssigneeGoesThroughTheIdentifierMask(): void
    {
        $this->withAssignees();
        $seen = $this->assignees();
        self::assertSame('Kundennr. […]', $seen['Ablesen lassen'], 'freier Text: bekannte Nummer');
        self::assertSame('Paul KdNr[…]', $seen['Heizung prüfen'], 'Person: bekannte Nummer am Namen');
        self::assertSame('Hausverwaltung Z-[…]', $seen['Fenster abdichten'], 'zweiter Schritt wie beim Titel');
        self::assertSame('Anna Beispiel', $seen['Rauchmelder'], 'ein Name ohne Nummer bleibt');
        self::assertSame('Anna Beispiel', $seen['Rückruf […]'], 'der Titel daneben wie bisher');
        // geerbt vom Gaszähler: jeder Termin des Zählers nennt die Person, keiner die Nummer
        $inherited = array_diff_key($seen, self::ASSIGNED + ['Rückruf […]' => 1]);
        $inherited = array_filter($inherited, fn($a) => $a !== null);
        self::assertNotSame([], $inherited, 'mindestens ein Termin des Zählers');
        foreach ($inherited as $title => $a) self::assertSame('Paul KdNr[…]', $a, $title);
        $flat = (string)preg_replace('/[^\p{L}\p{N}]+/u', '', (string)json_encode($seen, JSON_UNESCAPED_UNICODE));
        foreach ([self::NUMBER, '7654321'] as $n) self::assertStringNotContainsString($n, $flat);
    }

    public function testWithTheSwitchTheAssigneeStaysAsEntered(): void
    {
        $this->withAssignees();
        $this->settings->set(['mcp_share_identifiers' => true]);
        $seen = $this->assignees();
        foreach (self::ASSIGNED as $title => $who) self::assertSame($who, $seen[$title], $title);
        self::assertSame('Anna Beispiel', $seen['Rückruf 2718281828']);
    }

    /**
     * Zuständige tragen oft einen Namen aus der Absenderzeile (wie im Schaufenster: „Anna und Paul Muster“). Die KI nennt
     * sie trotzdem, mit und ohne Schalter; im Titel daneben bleiben die Angaben für Briefe ersetzt.
     */
    public function testTheAssigneeKeepsFirstNamesFromTheSenderLine(): void
    {
        $this->household();
        $this->settings->set(['letter_sender_name' => 'Anna und Paul Muster']);
        $this->reminders(['Tonne rausstellen' => ['Anna'], 'Keller lüften' => ['Paul'], 'Paul anrufen' => ['Anna']]);
        foreach ([false, true] as $share) {
            $this->settings->set(['mcp_share_identifiers' => $share]);
            $seen = $this->assignees();
            self::assertSame(['Anna', 'Paul', 'Anna'], [$seen['Tonne rausstellen'], $seen['Keller lüften'], $seen['[…] anrufen']]);
        }
    }

    /** Heißt eine zuständige Person wie die ganze Absenderzeile (oder eine Zeile der Anschrift), ersetzt die Maske sie. */
    public function testAnAssigneeNamedLikeTheWholeSenderLineIsReplaced(): void
    {
        $this->household();
        $this->settings->set(['letter_sender_name' => self::SENDER, 'letter_sender_address' => "Lindenhof 7\n12345 Musterstadt"]);
        $this->reminders(['Tonne rausstellen' => [self::SENDER], 'Keller lüften' => ['ida quellberg'], 'Garten' => ["Ida Quell\u{200B}berg"],
            'Fenster' => ['Lindenhof 7'], 'Heizung' => ['Max Quellberg'], 'Dach' => ['Ida']]);
        foreach ([false, true] as $share) {
            $this->settings->set(['mcp_share_identifiers' => $share]);
            $seen = $this->assignees();
            self::assertSame(['[…]', '[…]', '[…]', '[…]', 'Max Quellberg', 'Ida'],
                [$seen['Tonne rausstellen'], $seen['Keller lüften'], $seen['Garten'], $seen['Fenster'], $seen['Heizung'], $seen['Dach']],
                $share ? 'mit Schalter' : 'ohne Schalter');
        }
    }

    /** Die Anleitung nennt die Grenze bei Zuständigen (DE und EN), an der Zusage zu den Angaben für Briefe. */
    public function testTheDocsNameTheLimitForAssignees(): void
    {
        $root = dirname(__DIR__, 4);
        $want = ['de' => ['Einzelne Wörter des Absendernamens', 'bei Zuständigen nicht'],
                 'en' => ['single words of the sender’s name', 'person responsible']];
        foreach (['de' => 'docs/anleitungen/ki-assistent.md', 'en' => 'docs/en/anleitungen/ki-assistent.md'] as $lang => $file) {
            $src = (string)file_get_contents("$root/$file");
            $at = strpos($src, '<!-- doc-claim: letter-data-private');
            self::assertNotFalse($at, "$file: Marker fehlt");
            $start = (int)strrpos(substr($src, 0, $at), "\n- ");
            $bullet = (string)preg_replace('/\s+/u', ' ', substr($src, $start, $at - $start));
            foreach ($want[$lang] as $w) self::assertStringContainsString($w, $bullet, "$file: „{$w}“");
        }
    }

    /** Ein Auslassungszeichen, ein Gedankenstrich oder ein Buchstabe wie „ę“ am Rand ändert nichts daran, was eine Nummer ist. */
    public function testPunctuationAtTheEdgeOfAPieceChangesNothing(): void
    {
        $m = IdentifierMask::of([self::NUMBER]);
        self::assertSame('Code […]', $m->name('Code AB123'));
        self::assertSame('Code […]', $m->name('Code …AB123'), 'Auslassungszeichen');
        self::assertSame('Ablauf […]', $m->name('Ablauf –XY4567'), 'Gedankenstrich');
        self::assertSame('Ablauf […]', $m->name('Ablauf XY4567–'), 'Gedankenstrich danach');
        self::assertSame('Wartung […]', $m->name('Wartung AB123ę'), 'Buchstabe mit zwei Bytes');
        self::assertSame('Rechnung […]', $m->name('Rechnung –12AB'), 'Wert hinter einer Bezeichnung');
        self::assertNull($m->quote('Notiz …AB123'), 'ein Zitat mit Nummer fällt weg');
        self::assertTrue(IdentifierMask::looksLikeIdentifier('…AB123'));
        // wie bisher: ganze Satzzeichen am Rand, Tage, Beträge, Wörter ohne Nummer
        self::assertSame('Kennung „[…]“', $m->name('Kennung „AB123“'));
        self::assertSame('Rate 27,18 € … fällig am 31.12.2026', $m->name('Rate 27,18 € … fällig am 31.12.2026'));
        self::assertSame('Fenster – Wärmepumpe WP2 – „Keller“', $m->name('Fenster – Wärmepumpe WP2 – „Keller“'));
    }

    /**
     * Daten des Haushalts mit der Nummer in jedem Textfeld, das die KI bekommt; `$c` steht zwischen den Ziffern.
     *
     * @return list<string> die gespeicherten Felder (zur Vorbedingung)
     */
    private function withHiddenNumber(string $c): array
    {
        $n = substr(self::NUMBER, 0, 5) . $c . substr(self::NUMBER, 5);
        $this->reminders(["Rückruf $n" => ["Hausverwaltung Kd.-Nr. $n"], "Brief an Ida Quell{$c}berg" => ['']]);
        $meters = (array)$this->store->read('gas/meters.json', []);
        $meters[0]['name'] = "Gas $n";
        $this->store->write('gas/meters.json', $meters);
        $readings = (array)$this->store->read('gas/readings.json', []);
        $readings[0]['note'] = "Notiz $n";
        $this->store->write('gas/readings.json', $readings);
        $contracts = (array)$this->store->read('gas/contracts.json', []);
        $contracts[0]['provider'] = "Gaswerk $n";
        $contracts[0]['tariff_name'] = "Grund $n";
        $this->store->write('gas/contracts.json', $contracts);
        $bills = (array)$this->store->read('gas/bills.json', []);
        $bills[0]['note'] = "Zwischenrechnung $n";
        $this->store->write('gas/bills.json', $bills);
        // v3.15.0 — auch der Name einer Zählergruppe
        $this->store->write('gas/meter_groups.json', [['id' => 'g_gas_mask0001', 'name' => "Gruppe $n", 'created_at' => '2026-01-01']]);
        return [$meters[0]['name'], $readings[0]['note'], $contracts[0]['provider'], $contracts[0]['tariff_name'], $bills[0]['note'],
            (string)$this->store->read('reminders.json', [])[0]['title'], (string)$this->store->read('reminders.json', [])[0]['assignee'],
            (string)$this->store->read('gas/meter_groups.json', [])[0]['name']];
    }

    /**
     * v3.15.0 — Orakel nur aus Ziffern: jeder Text der Antwort ohne alles außer Ziffern. Das Orakel aus Buchstaben und
     * Ziffern übersähe ein Füllzeichen zwischen den Ziffern (es ist selbst ein Buchstabe).
     */
    private static function digitsOfEveryText(string $json): string
    {
        $out = [];
        $data = json_decode($json, true);
        if (is_array($data)) array_walk_recursive($data, function ($v) use (&$out): void { if (is_string($v)) $out[] = (string)preg_replace('/\D+/u', '', $v); });
        return implode(' ', $out);
    }

    /** @return array<string,string> Werkzeug → Antwort als Text */
    private function answers(): array
    {
        $ctx = $this->context('mcp', self::TODAY);
        $out = [];
        foreach ([['get_deadlines', ['days' => 60]], ['list_meters', ['include_inactive' => true]],
                  ['list_readings', ['utility' => 'gas', 'meter' => 'm_gas_default']], ['get_contracts', ['utility' => 'gas', 'include_past' => true]],
                  ['list_bills', ['utility' => 'gas']]] as [$tool, $args]) {
            $out[$tool] = (string)json_encode($this->callTool($tool, $args, $ctx), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return $out;
    }

    public function testFormatCharactersDoNotSplitAKnownNumber(): void
    {
        $this->household();
        $c = $this->contracts->list('gas')[0];
        $this->contracts->update('gas', (string)$c['id'], ['customer_number' => self::NUMBER]);
        $this->settings->set(['letter_sender_name' => self::SENDER]);
        foreach (self::INVISIBLE as $label => $char) {
            foreach ($this->withHiddenNumber($char) as $stored) self::assertStringContainsString($char, $stored, "$label: so gespeichert");
            $answers = $this->answers();
            foreach ($answers as $tool => $json) {
                // Orakel: alles außer Buchstaben und Ziffern weg, dann die Ziffernfolge suchen
                $flat = (string)preg_replace('/[^\p{L}\p{N}]+/u', '', $json);
                self::assertStringNotContainsString(self::NUMBER, $flat, "$label, $tool");
                self::assertStringNotContainsString(self::NUMBER, self::digitsOfEveryText($json), "$label, $tool: nur Ziffern");
                self::assertStringNotContainsString('Quellberg', $flat, "$label, $tool: Angaben für Briefe");
            }
            foreach (['"title":"Rückruf […]"', '"assignee":"Hausverwaltung Kd.-Nr. […]"', '"title":"Brief an […]"'] as $t) {
                self::assertStringContainsString($t, $answers['get_deadlines'], "$label: lesbar");
            }
            self::assertStringContainsString('"name":"Gas […]"', $answers['list_meters'], $label);
            self::assertStringContainsString('"name":"Gruppe […]"', $answers['list_meters'], "$label: Zählergruppe");
            self::assertStringContainsString('"provider":"Gaswerk […]","tariff":"Grund […]"', $answers['get_contracts'], $label);
            // v3.15.0 — ein Füllzeichen ist ein Buchstabe: Eine Notiz gilt als Zitat und fällt schon im ersten Durchgang ganz weg
            $dropped = preg_match('/^\p{L}$/u', $char) === 1;
            foreach (['list_readings' => '"note":"Notiz […]"', 'list_bills' => '"note":"Zwischenrechnung […]"'] as $tool => $note) {
                if ($dropped) self::assertStringNotContainsString(substr($note, 0, -6), $answers[$tool], "$label, $tool: fällt weg");
                else self::assertStringContainsString($note, $answers[$tool], "$label, $tool");
            }
        }
    }

    public function testWithTheSwitchTheNumberArrivesAsShown(): void
    {
        $this->household();
        $this->settings->set(['letter_sender_name' => self::SENDER, 'mcp_share_identifiers' => true]);
        foreach (self::INVISIBLE as $label => $char) {
            $this->withHiddenNumber($char);
            $json = $this->answers()['get_deadlines'];
            self::assertStringContainsString('"title":"Rückruf 2718281828"', $json, $label);
            self::assertStringContainsString('"assignee":"Hausverwaltung Kd.-Nr. 2718281828"', $json, $label);
            self::assertStringContainsString('"title":"Brief an […]"', $json, "$label: Angaben für Briefe auch mit dem Schalter");
        }
    }

    /** Buchstaben und Ziffern ohne alles dazwischen, wie das Orakel oben */
    private static function flat(?string $s): string
    {
        return (string)preg_replace('/[^\p{L}\p{N}]+/u', '', (string)$s);
    }

    /**
     * Die Regel an jedem Schritt der Maske: Ein Text mit unsichtbaren Zeichen zwischen allen Zeichen verbirgt mindestens,
     * was der Text verbirgt, den die Person sieht. Ein Zitat, das dort wegfällt, fällt auch hier weg. Zeilen bleiben Zeilen.
     */
    public function testTheMaskSeesTheTextAsShown(): void
    {
        $personal = IdentifierMask::personal([self::SENDER], ['Lindenhof 7']);
        $masks = ['ohne Schalter' => IdentifierMask::of([self::NUMBER, 'GZ-0001'], $personal), 'mit Schalter' => IdentifierMask::off($personal)];
        $texts = ['Gasvertrag 2718281828 prüfen', 'Rückruf 98765 43210', 'Keller Z-7654321', 'Zähler AB123', 'Wärmepumpe WP2',
            'Ablesung am 31.12.2026 um 12:34', 'Rate 27,18 €', 'Brief an Ida Quellberg, Lindenhof 7', "Zeile eins\nZeile zwei GZ 0001",
            'Rechnung_2026_2718281828.pdf', 'Tank 1.500 l nachfüllen'];
        $hiddenSomewhere = 0;
        foreach ($masks as $which => $m) {
            foreach ($texts as $t) {
                // was die Maske am sichtbaren Text verbirgt: jede Folge aus Buchstaben und Ziffern ab drei Zeichen, die fehlt
                $runs = preg_split('/[^\p{L}\p{N}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                foreach (self::INVISIBLE as $label => $char) {
                    $hidden = implode($char, mb_str_split($t));
                    $why = "$which, $label: $t";
                    foreach (['known', 'name', 'quote', 'fileName'] as $step) {
                        $shown = $m->$step($t);
                        $got = $m->$step($hidden);
                        if ($shown === null) { self::assertNull($got, "$step, $why: fällt weg"); continue; }
                        if ($got === null) continue;
                        foreach ($runs as $r) {
                            if (mb_strlen($r) < 3 || str_contains(self::flat($shown), $r)) continue;
                            $hiddenSomewhere++;
                            self::assertStringNotContainsString($r, self::flat($got), "$step, $why: „{$r}“");
                        }
                    }
                }
            }
        }
        self::assertGreaterThan(100, $hiddenSomewhere, 'die Probe prüft etwas');
        $m = $masks['ohne Schalter'];
        self::assertSame('Gasvertrag […] prüfen', $m->name("Gasvertrag 27182\u{200B}81828 prüfen"), 'der Rest bleibt lesbar');
        self::assertSame('Wärmepumpe WP2', $m->name("Wärme\u{00AD}pumpe WP2"), 'ohne Nummer nur das Zeichen weg');
        self::assertSame("Zeile eins\nZeile zwei […]", $m->quote("Zeile eins\u{200B}\nZeile zwei 27182\u{00AD}81828"), 'Zeilen bleiben');
        self::assertSame('Rückruf […]', $m->name("Rückruf 98765\u{200B}43210"), 'auch eine unbekannte Nummer bleibt eine Nummer');
        self::assertSame('Abschlag 98765 43210', $m->name('Abschlag 98765 43210'), 'mit sichtbarem Leerzeichen wie bisher');
        self::assertSame("Gas\xFF", IdentifierMask::off()->known("Gas\xFF"), 'ungültiges UTF-8 bleibt (die Bereinigung danach repariert es)');
    }

    /**
     * Steht ein unsichtbares Zeichen als einziger Trenner zwischen einem Wort und einer Nummer oder einem Namen, galt es
     * schon bisher als Grenze. Die Maske ersetzt dort weiter, was sie bisher ersetzte (sichtbar wird es zusammengeschrieben).
     */
    public function testAnInvisibleCharacterAsTheOnlyBoundaryStillCounts(): void
    {
        $m = IdentifierMask::of([self::NUMBER, 'GZ-0001'], IdentifierMask::personal([self::SENDER], []));
        self::assertSame('Herr[…]', $m->name("Herr\u{200B}Quellberg"), 'Angaben für Briefe');
        self::assertSame('Herr[…]', IdentifierMask::off(IdentifierMask::personal([self::SENDER], []))->name("Herr\u{200B}Quellberg"), 'auch mit dem Schalter');
        self::assertSame('1[…]', $m->known("1\u{00AD}" . self::NUMBER), 'Anbieter und Tarif: nur bekannte Nummern');
        self::assertSame('Zähler[…]', $m->known("Zähler\u{200B}GZ-0001"), 'kurze Nummer mit Buchstaben am Rand');
        self::assertSame('XKundennummer […]', $m->name("X\u{200B}Kundennummer 54321"), 'zweiter Schritt: Wert hinter der Bezeichnung');
        self::assertNull($m->quote("X\u{200B}Kundennummer 54321"), 'ein Zitat mit Nummer fällt weg');
    }
}
