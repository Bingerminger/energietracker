<?php
declare(strict_types=1);

namespace Energietracker\Tests\Country;

use Energietracker\Country\De\DeRights;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (N4, E36) — Die neun bundesweiten Feiertage der App (Rechtsgrundlagen Nr. 61) sind gegen die
 * Feiertagsgesetze aller 16 Länder im Wortlaut geprüft (10.12.2026): Neujahr, Karfreitag, Ostermontag, 1. Mai,
 * Christi Himmelfahrt, Pfingstmontag, 25. und 26. Dezember stehen in jedem Land als gesetzlicher Feiertag für das
 * ganze Land; der 3. Oktober gilt nach Art. 2 Abs. 2 Einigungsvertrag überall (15 Länder nennen ihn auch selbst).
 * Der Test hält die Liste und den Status fest; die Erklärseite sagt „geprüft“ nur, solange die Regel W trägt.
 */
#[CoversClass(DeRights::class)]
final class DeHolidaysTest extends TestCase
{
    public function testTheNineDaysAreTheCheckedOnes(): void
    {
        self::assertSame(['fixed' => ['01-01', '05-01', '10-03', '12-25', '12-26'], 'easter' => [-2, 1, 39, 50]],
            DeRights::NATIONWIDE_HOLIDAYS, 'Neujahr, 1. Mai, 3. Oktober, 25./26. Dezember; Karfreitag, Ostermontag, Himmelfahrt, Pfingstmontag');
        $r = DeRights::RULES['de.feiertage'];
        self::assertSame(['W', '2026-12-10', 61], [$r['status'], $r['checked_on'], $r['report']]);
    }

    public function testTheExplanationSaysCheckedOnlyWhenTheRuleIs(): void
    {
        $checked = DeRights::RULES['de.feiertage']['status'] === 'W';
        $root = dirname(__DIR__, 3);
        foreach (['docs/verstehen/17-rechte.md' => 'aller 16 Länder geprüft (Nr. 61)',
                  'docs/en/verstehen/17-rechte.md' => 'holiday acts of all 16 states (no. 61)'] as $file => $claim) {
            $md = (string)preg_replace('/\s+/u', ' ', (string)file_get_contents("$root/$file"));
            self::assertSame($checked, str_contains($md, $claim), "$file: „{$claim}“");
        }
    }
}
