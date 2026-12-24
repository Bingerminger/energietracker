<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Country\De\DeRights;
use Energietracker\Services\LetterService;
use Energietracker\Tests\Support\LetterFixture;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (N4, E48) — Kündigung und Sonderkündigung: Der Brief-Dialog sagt, dass der Brief bis zum Stichtag ankommen
 * muss (§ 130 Abs. 1 Satz 1 BGB: Eine Willenserklärung unter Abwesenden wird wirksam, wenn sie zugeht). Der Server
 * schickt dafür `arrival` mit der Regel aus dem Länderkern (DeRights `de.bgb.130.1`), nur bei diesen zwei Vorlagen und
 * nur im Land mit dieser Regel. Der Brief selbst ändert sich nicht. Daten erfunden (LetterFixture).
 */
#[CoversClass(LetterService::class)]
final class LetterArrivalTest extends ServiceTestCase
{
    use LetterFixture;

    private const RULE = ['key' => 'de.bgb.130.1', 'norm' => '§ 130 Abs. 1 Satz 1 BGB',
        'url' => 'https://www.gesetze-im-internet.de/bgb/__130.html', 'checked_on' => '2026-12-10', 'status' => 'W'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->letterSetUp();
    }

    private function contractLetter(string $utility, string $contractId, string $kind): array
    {
        return $this->letters->render(['utility' => $utility, 'contract_id' => $contractId, 'kind' => $kind] + $this->person(), self::TODAY)['model'];
    }

    public function testTheRuleStandsInTheCountryCore(): void
    {
        self::assertSame(['norm' => '§ 130 Abs. 1 Satz 1 BGB', 'url' => 'https://www.gesetze-im-internet.de/bgb/__130.html',
            'checked_on' => '2026-12-10', 'status' => 'W', 'report' => 62, 'utilities' => null, 'supply_kinds' => null],
            DeRights::RULES['de.bgb.130.1']);
        self::assertSame(['termination', 'special_termination'], LetterService::ARRIVAL_KINDS);
    }

    public function testOnlyTheTwoTerminationsCarryTheRule(): void
    {
        foreach (array_keys($this->raw) as $check) {
            $m = $this->letter($check);
            if ($m['kind'] === 'special_termination') {
                self::assertSame(self::RULE, $m['arrival'], $check);
            } else {
                self::assertArrayNotHasKey('arrival', $m, "$check ({$m['kind']})");
            }
        }
        self::assertSame(self::RULE, $this->contractLetter('strom', $this->stromContract, 'termination')['arrival'], 'Kündigung Strom (Sondervertrag)');
        self::assertArrayNotHasKey('arrival', $this->contractLetter('strom', $this->stromContract, 'advance_adjustment'), 'Abschlag');
    }

    /**
     * v3.15.0 (N4-F3, Lead) — Kündigung der Grundversorgung: kein Stichtag (zwei Wochen ab Zugang, § 20 Abs. 1
     * StromGVV/GasGVV), der Dialog nennt deshalb keinen Termin (`term_gap` basic_supply) und keinen Satz „bis zum
     * Stichtag“. Die Sonderkündigung in der Grundversorgung hat einen Stichtag (Tag vor der Preisänderung) und behält ihn.
     */
    public function testTheBasicSupplyTerminationHasNoDeadlineSentence(): void
    {
        $m = $this->contractLetter('gas', $this->gasContract, 'termination');
        self::assertSame('basic_supply', $m['term_gap']['reason'] ?? null, 'Grundversorgung Gas: Termin bleibt Lücke');
        self::assertArrayNotHasKey('arrival', $m, 'kein Satz „bis zum Stichtag“');
        $this->raw['special_termination'] = ['utility' => 'gas', 'meter_id' => $this->meters->defaultId('gas'), 'contract_id' => $this->gasContract,
            'facts' => ['announced_on' => '2026-10-20', 'valid_from' => '2026-12-01', 'supply_kind' => 'basic']] + $this->raw['special_termination'];
        $this->ids['special_termination'] = \Energietracker\Services\RightsService::id('special_termination',
            ['gas', $this->meters->defaultId('gas'), $this->gasContract, null]);
        self::assertSame(self::RULE, $this->letter('special_termination')['arrival'] ?? null, 'Sonderkündigung Grundversorgung: Stichtag, Satz bleibt');
    }

    public function testTheLetterItselfDoesNotChange(): void
    {
        foreach ([$this->letter('special_termination'), $this->contractLetter('strom', $this->stromContract, 'termination')] as $m) {
            self::assertStringNotContainsString('130', $m['text'], 'der Satz steht im Dialog, nicht im Brief');
            self::assertNotContains('de.bgb.130.1', array_column($m['norms'], 'key'), 'keine Norm im Brief');
        }
    }

    public function testACountryWithoutTheRuleGetsNoSentence(): void
    {
        $this->settings->set(['country' => 'AT']);
        $m = $this->contractLetter('strom', $this->stromContract, 'termination');
        self::assertFalse($m['rules']);
        self::assertArrayNotHasKey('arrival', $m, 'außerhalb Deutschlands kein Satz zum deutschen Recht');
    }
}
