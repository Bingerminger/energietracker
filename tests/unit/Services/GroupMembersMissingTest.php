<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ForecastService;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * v3.14.0 (Paket D3, E20) — Monatszeile einer Gruppe mit fehlendem Mitglied: `members_missing` nennt die Mitglieder, die
 * in diesem Monat zählen sollten und keine Zeile haben (ab ihrem ersten eigenen Monat; außer Betrieb nur bis zu ihrem
 * letzten). Die Summe bleibt die der Mitglieder mit Zeile: keine Zahl ändert sich, das Feld kommt nur dazu.
 *
 * Erfundener Doppeltarifzähler als Gruppe aus zwei Zählwerken, Ablesung am Monatsersten 2025-01-01 bis 2025-07-01,
 * HT 4 kWh und NT 2 kWh am Tag (eigene Physik, kein Modell der App). Von Hand:
 *   Januar  HT 124 kWh + NT 62 kWh = 186 kWh
 *   März    HT 124 kWh, NT ohne Zeile (Zählertausch am 15.03. ohne Endstand: der Abstand 01.03. bis 01.04. ist nicht
 *           rechenbar) → 124 kWh, `members_missing: [m_strom_nt]`
 */
final class GroupMembersMissingTest extends ServiceTestCase
{
    private const GID = 'g_strom_dt';

    /**
     * @param array{swap?:bool, from?:string, until?:string, active?:bool} $nt Zählwerk NT: Zählertausch im März ohne
     *        Endstand, erste bzw. letzte Ablesung, in Betrieb
     */
    private function household(array $nt = []): void
    {
        $dev = fn(string $id, ?string $removed = null) => ['id' => $id, 'serial' => null, 'installed_on' => '2023-01-01', 'initial_counter' => 0.0,
            'removed_on' => $removed, 'final_counter' => null, 'reason' => null];
        $swap = !empty($nt['swap']);
        $ntDevices = $swap ? [$dev('d_nt'), ['id' => 'd_nt2', 'serial' => null, 'installed_on' => '2025-03-15', 'initial_counter' => 0.0,
            'removed_on' => null, 'final_counter' => null, 'reason' => null]] : [$dev('d_nt')];
        if ($swap) $ntDevices[0]['removed_on'] = '2025-03-15';
        $meter = fn(string $id, string $name, array $devices, bool $active = true) => ['id' => $id, 'name' => $name, 'icon' => '',
            'created_at' => '2023-01-01', 'active' => $active, 'notes' => '', 'meter_group_id' => self::GID, 'devices' => $devices];
        $this->store->write('strom/meters.json', [$meter('m_strom_ht', 'HT', [$dev('d_ht')]),
            $meter('m_strom_nt', 'NT', $ntDevices, $nt['active'] ?? true)]);
        $this->store->write('strom/meter_groups.json', [['id' => self::GID, 'name' => 'Doppeltarif', 'created_at' => '2023-01-01']]);
        $rows = [];
        $add = function (string $mid, string $dev, string $date, float $counter) use (&$rows): void {
            $rows[] = ['id' => 'r_' . count($rows), 'meter_id' => $mid, 'date' => $date, 'counter' => $counter, 'device_id' => $dev,
                'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        };
        $c = 0.0;
        for ($d = new \DateTimeImmutable('2025-01-01'); $d <= new \DateTimeImmutable('2025-07-01'); $d = $d->modify('first day of next month')) {
            $add('m_strom_ht', 'd_ht', $d->format('Y-m-d'), $c);
            $c += 4.0 * (int)$d->format('t');
        }
        $c = 0.0;
        for ($d = new \DateTimeImmutable('2025-01-01'); $d <= new \DateTimeImmutable('2025-07-01'); $d = $d->modify('first day of next month')) {
            $date = $d->format('Y-m-d');
            // nach dem Tausch am 15.03. zählt das neue Gerät ab 0 (der Abstand über den Tausch ist ohne Endstand nicht rechenbar)
            if ($swap && $date === '2025-04-01') $c = 2.0 * 17;
            $inRange = $date >= ($nt['from'] ?? '0000') && $date <= ($nt['until'] ?? '9999');
            if ($inRange) $add('m_strom_nt', $swap && $date >= '2025-03-15' ? 'd_nt2' : 'd_nt', $date, $c);
            $c += 2.0 * (int)$d->format('t');
        }
        $this->store->write('strom/readings.json', $rows);
    }

    /** @return array<string,array<string,mixed>> ym → Zeile */
    private function rows(string $id): array
    {
        $target = $id === self::GID ? $this->meters->groupTarget('strom', self::GID) : $this->meters->get('strom', $id);
        return array_column($this->consumption->forMeter('strom', (array)$target, null, '2025-07-15'), null, 'ym');
    }

    /** Jede Monatszeile der Gruppe ist die Summe der Mitglieder mit Zeile, mit und ohne fehlendes Mitglied. */
    private function assertSumOfPresentMembers(): void
    {
        $ht = $this->rows('m_strom_ht');
        $nt = $this->rows('m_strom_nt');
        foreach ($this->rows(self::GID) as $ym => $r) {
            self::assertEqualsWithDelta((float)($ht[$ym]['kwh'] ?? 0) + (float)($nt[$ym]['kwh'] ?? 0), (float)$r['kwh'], 0.001, "$ym: Summe der Mitglieder mit Zeile");
        }
    }

    public function testMarchWithoutTheLowTariffRegisterIsMarkedAndTheSumStays(): void
    {
        $this->household(['swap' => true]);
        $g = $this->rows(self::GID);
        self::assertArrayNotHasKey('2025-03', $this->rows('m_strom_nt'), 'Voraussetzung: NT hat keine Märzzeile');
        self::assertEqualsWithDelta(186.0, (float)$g['2025-01']['kwh'], 0.001, 'Januar HT 124 + NT 62');
        self::assertEqualsWithDelta(124.0, (float)$g['2025-03']['kwh'], 0.001, 'März nur HT, wie bisher');
        self::assertSame(['m_strom_nt'], $g['2025-03']['members_missing'] ?? null, 'März unvollständig: NT fehlt');
        foreach ($g as $ym => $r) {
            if ($ym !== '2025-03') self::assertArrayNotHasKey('members_missing', $r, "$ym vollständig");
        }
        $this->assertSumOfPresentMembers();
    }

    /** Ein Mitglied, das erst im Juni beginnt: vorher zählt es nicht, kein Kennzeichen. */
    public function testAMemberStartingInJuneIsNotMissingBefore(): void
    {
        $this->household(['from' => '2025-06-01']);
        $g = $this->rows(self::GID);
        self::assertEqualsWithDelta(124.0, (float)$g['2025-01']['kwh'], 0.001, 'Januar nur HT');
        self::assertEqualsWithDelta(4.0 * 30 + 2.0 * 30, (float)$g['2025-06']['kwh'], 0.001, 'Juni HT + NT');
        foreach ($g as $ym => $r) self::assertArrayNotHasKey('members_missing', $r, "$ym: vor seinem Beginn fehlt NT nicht");
        $this->assertSumOfPresentMembers();
    }

    /** Zuletzt am 01.05. abgelesen und in Betrieb: Mai und Juni fehlen (wie groupLastCommonMonth). */
    public function testAMemberReadLastInMayIsMissingAfterwards(): void
    {
        $this->household(['until' => '2025-05-01']);
        $g = $this->rows(self::GID);
        self::assertSame(['2025-05', '2025-06'], array_keys(array_filter($g, fn($r) => isset($r['members_missing']))));
        self::assertSame(['m_strom_nt'], $g['2025-06']['members_missing']);
        self::assertEqualsWithDelta(120.0, (float)$g['2025-06']['kwh'], 0.001, 'Juni nur HT 4 × 30');
        $this->assertSumOfPresentMembers();
    }

    /** Dasselbe Mitglied außer Betrieb: Nach seinem letzten Monat zählt es nicht mehr. */
    public function testAMemberOutOfServiceIsNotMissingAfterItsLastMonth(): void
    {
        $this->household(['until' => '2025-05-01', 'active' => false]);
        foreach ($this->rows(self::GID) as $ym => $r) self::assertArrayNotHasKey('members_missing', $r, "$ym: außer Betrieb");
        $this->assertSumOfPresentMembers();
    }

    /** Ein Mitglied ganz ohne Zeilen hat keinen Beginn: nirgends ein Kennzeichen (die Prognose der Gruppe warnt). */
    public function testAMemberWithoutAnyRowIsNeverMissing(): void
    {
        $this->household(['from' => '2099-01-01']);
        self::assertSame([], $this->rows('m_strom_nt'));
        foreach ($this->rows(self::GID) as $ym => $r) self::assertArrayNotHasKey('members_missing', $r, $ym);
    }

    /** @return list<array<string,mixed>> Hinweise `member_no_forecast` der Prognose der Gruppe */
    private function memberWarnings(): array
    {
        $fc = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $f = $this->consumption->atDate('2025-07-15', fn() => $fc->forMeter('strom', (array)$this->meters->groupTarget('strom', self::GID)));
        self::assertTrue((bool)($f['valid'] ?? false), 'Voraussetzung: die Gruppe hat sechs Monate');
        return array_values(array_filter($f['warnings'], fn($w) => $w['code'] === 'member_no_forecast'));
    }

    /** Ein Zählwerk mit einem Monat (Beginn im Juni): Die Prognose der Gruppe warnt mit seinem Namen. */
    public function testTheGroupForecastWarnsWhenARegisterHasNoForecast(): void
    {
        $this->household(['from' => '2025-06-01']);
        self::assertSame([['code' => 'member_no_forecast', 'members' => [['meter_id' => 'm_strom_nt', 'name' => 'NT', 'months' => 1]],
            'min_months' => ForecastService::MIN_MONTHS]], $this->memberWarnings());
    }

    /** Ganz ohne Zeilen warnt sie auch (null Monate); ein Zählwerk außer Betrieb zählt nicht, vollständig nie. */
    public function testTheWarningCoversEmptyMembersButNotRetiredOnes(): void
    {
        $this->household(['from' => '2099-01-01']);
        self::assertSame(0, $this->memberWarnings()[0]['members'][0]['months'] ?? null);
        $this->household(['from' => '2025-06-01', 'active' => false]);
        self::assertSame([], $this->memberWarnings(), 'außer Betrieb');
        $this->household();
        self::assertSame([], $this->memberWarnings(), 'beide mit sechs Monaten');
    }

    /** Ohne fehlendes Mitglied: kein Feld, die Zeilen wie bisher. */
    public function testACompleteGroupHasNoMarker(): void
    {
        $this->household();
        $g = $this->rows(self::GID);
        self::assertCount(6, $g);
        foreach ($g as $ym => $r) self::assertArrayNotHasKey('members_missing', $r, $ym);
        $this->assertSumOfPresentMembers();
    }
}
