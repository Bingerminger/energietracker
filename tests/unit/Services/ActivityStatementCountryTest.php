<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ActivityService;
use Energietracker\Services\TenancyService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.0 (N1027, Entscheidung P2b-F2 b) — Der Verlaufseintrag „erledigt: Nebenkostenabrechnung … fällig“ erscheint nur,
 * wenn das Land die Frist kennt. Seit P2b steht der Termin nur in Deutschland unter „Zu tun“ (§ 556 Abs. 3 BGB); in
 * Österreich hakte der Verlauf bis dahin einen Termin ab, den die App dort nie gezeigt hat. Beim Ändern bleibt dort der
 * Eintrag „geändert“. In Deutschland unverändert (wie ActivityAdditionsTest).
 */
#[CoversClass(ActivityService::class)]
final class ActivityStatementCountryTest extends ServiceTestCase
{
    private ActivityService $activity;
    private TenancyService $tenancies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenancies = new TenancyService($this->store, $this->meters, $this->i18n);
        $this->activity = new ActivityService($this->store, $this->settings, $this->i18n);
        $this->tenancies->attachActivity($this->activity);
    }

    /** @return array<string, array{0:string, 1:int}> Land → Zahl der Einträge „erledigt“ */
    public static function countries(): array
    {
        return ['Deutschland' => ['DE', 1], 'Österreich' => ['AT', 0], 'Schweiz' => ['CH', 0]];
    }

    #[DataProvider('countries')]
    public function testRecordingAStatementTicksTheDeadlineOffOnlyWhereTheCountryHasIt(string $country, int $done): void
    {
        $this->settings->set(['wohnverhaeltnis' => 'miete', 'country' => $country]);
        // Zeiträume relativ zum Tag des Laufs: ActivityService rechnet mit dem heutigen Tag (wie ActivityAdditionsTest)
        $y = (int)date('Y');
        $t = $this->tenancies->create(['start' => ($y - 2) . '-01-01', 'billing_anchor' => '01-01', 'label' => 'Wohnung']);
        $open = ($y - 1) . '-12-31';
        $s = $this->tenancies->createStatement($t['id'], ['period_from' => ($y - 1) . '-01-01', 'period_to' => $open,
            'total_cost_eur' => 1200, 'prepaid_eur' => 1000]);
        self::assertCount($done, $this->activity->list(['kind' => 'tenancy_statement_due']), "$country: Erfassen");

        // Zeitraum weg und wieder zurück: Die Änderung, die ihn schließt, erledigt nur mit Frist des Lands
        $this->tenancies->updateStatement($t['id'], $s['id'], ['period_from' => ($y - 3) . '-01-01', 'period_to' => ($y - 3) . '-12-31']);
        $this->tenancies->updateStatement($t['id'], $s['id'], ['period_from' => ($y - 1) . '-01-01', 'period_to' => $open]);
        $valid = array_values(array_filter($this->activity->list(['kind' => 'tenancy_statement_due']), fn($e) => empty($e['undone'])));
        self::assertCount($done, $valid, "$country: Ändern");
        self::assertNotSame([], $this->activity->list(['kind' => 'tenancy_statement']), "$country: „geändert“ steht in jedem Land");
    }
}
