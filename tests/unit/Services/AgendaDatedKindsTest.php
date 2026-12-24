<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\AgendaService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * v3.15.0 (B1, #83, E75) — Welche Arten der Agenda haben ein eigenes Datum (Kalender in Home Assistant), welche stehen
 * immer auf „heute“ (nur „Zu tun“)? Jede Art aus AgendaService::KINDS ist hier eingeordnet: Eine neue Art ohne
 * Einordnung macht diesen Test rot, damit sie nicht still in den Kalender wandert oder aus ihm fällt (Lektion 93).
 */
#[CoversClass(AgendaService::class)]
final class AgendaDatedKindsTest extends TestCase
{
    /** Arten mit eigenem Datum: Termin, Frist, Stichtag. */
    private const DATED = ['reminder', 'cancel_by', 'term_end', 'price_guarantee_end', 'price_increase', 'tenancy_statement_due',
                           'objection_deadline', 'co2_claim_deadline', 'bill_expected', 'price_change_reading', 'advance_plan_end',
                           'new_year_price'];   // v3.15.0 (C1) — am 01.01. des neuen Jahres
    /** Arten mit Datum nur in einem Fall: die Ablesung, solange sie nicht fällig ist; Rechte mit Frist. */
    private const DEPENDS = ['reading_due', 'rights'];

    public function testEveryKindIsPlaced(): void
    {
        $placed = array_merge(self::DATED, self::DEPENDS, AgendaService::UNDATED_KINDS);
        self::assertSame(count($placed), count(array_unique($placed)), 'keine Art doppelt');
        $kinds = AgendaService::KINDS;
        sort($kinds);
        sort($placed);
        self::assertSame($kinds, $placed);
    }

    public function testDatedOrNot(): void
    {
        foreach (self::DATED as $k) self::assertTrue(AgendaService::isDated(['kind' => $k, 'due_now' => true, 'ref' => []]), $k);
        foreach (AgendaService::UNDATED_KINDS as $k) self::assertFalse(AgendaService::isDated(['kind' => $k, 'due_now' => false, 'ref' => []]), $k);
        // die Ablesung: fällig steht sie auf heute, vorher auf dem Tag, an dem sie fällig wird
        self::assertFalse(AgendaService::isDated(['kind' => 'reading_due', 'due_now' => true, 'ref' => []]));
        self::assertTrue(AgendaService::isDated(['kind' => 'reading_due', 'due_now' => false, 'ref' => []]));
        // Rechte: mit Frist ein Termin, ohne Frist ein Hinweis
        self::assertTrue(AgendaService::isDated(['kind' => 'rights', 'ref' => ['deadline' => '2027-02-28']]));
        self::assertFalse(AgendaService::isDated(['kind' => 'rights', 'ref' => ['deadline' => null]]));
        self::assertFalse(AgendaService::isDated(['kind' => 'rights', 'ref' => ['deadline' => '']]));
    }
}
