<?php
declare(strict_types=1);

namespace Energietracker\Services\Mcp\Tools;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\DynamicTariffService;
use Energietracker\Services\I18nService;
use Energietracker\Services\Mcp\McpContext;
use Energietracker\Services\Mcp\Num;
use Energietracker\Services\Mcp\Provenance;
use Energietracker\Services\Mcp\Sanitize;
use Energietracker\Services\Mcp\Tool;
use Energietracker\Services\Mcp\ToolGroup;

/**
 * v3.15.0 (#88, E56) — `get_dynamic_tariff_check`: „Lohnt sich ein dynamischer Tarif?“, dieselben Zahlen wie die Karte unter
 * „Wechsel prüfen“ (DynamicTariffService::check). Je gespeichertem dynamischen Angebot die Rechnung der letzten zwölf vollen
 * Monate, was sie mit dem Angebot gekostet hätten und der Unterschied, immer mit Spanne; dazu in `assumptions` jede Annahme
 * als fertiger Satz aus denselben Texten wie die Karte. Kein Betrag steht ohne sie da. Rechnet nur, speichert nichts; der Name
 * des Angebots ist Text des Nutzers (`untrusted`).
 */
final class DynamicTariffTool extends ToolGroup
{
    use ReadSupport;

    public function tools(): array
    {
        return [new Tool('get_dynamic_tariff_check', Tool::READ, self::obj(['meter' => self::meterArg()], ['meter']),
            fn(array $a, McpContext $c): array => $this->check($a, $c), self::outputSchema(), ['readOnlyHint' => true, 'idempotentHint' => true])];
    }

    /** @return array<string,mixed> */
    private function check(array $args, McpContext $ctx): array
    {
        $meter = $this->target('strom', (string)$args['meter']);
        $d = $this->services->get(DynamicTariffService::class)->check((string)$meter['id'], $ctx->today);
        $rows = array_column($this->services->get(ConsumptionService::class)->forMeter('strom', $meter, null, $ctx->today), null, 'ym');
        return self::compact([
            'utility' => 'strom', 'meter' => (string)$meter['id'], 'as_of' => $ctx->today, 'currency' => $this->currency(),
            'period'  => $d['period']['months'] > 0 ? ['from' => (string)$d['period']['from'], 'to' => (string)$d['period']['to']] : null,
            // ohne Verbrauch in den zwölf Monaten bzw. ohne gespeichertes Angebot: kein Ergebnis, mit Grund
            'reason'  => $d['period']['months'] === 0 ? 'no_consumption' : ($d['offers'] === [] ? 'no_dynamic_offer' : null),
            'source'  => (string)$d['attribution'],
        ]) + ['offers' => array_map(fn(array $o): array => $this->offer($o, $d, $rows, $ctx->locale), $d['offers'])];
    }

    /**
     * @param array<string,mixed> $o Angebot aus check()
     * @param array<string,mixed> $d
     * @param array<string,array<string,mixed>> $rows Monatszeilen des Zählers (Herkunft von Menge und Rechnung)
     * @return array<string,mixed>
     */
    private function offer(array $o, array $d, array $rows, ?string $locale): array
    {
        $cur = $this->currency();
        $t = $o['totals'];
        $head = ['contract_id' => (string)$o['contract_id'], 'untrusted' => Sanitize::untrusted(['name' => $this->maskedName((string)$o['label'])]),
            'inputs' => [
                'markup'          => Num::of((float)$o['inputs']['markup_ct_per_kwh'], $this->priceUnit('strom'), 'entered'),
                'standing_charge' => Num::of((float)$o['inputs']['base_eur_month'], "$cur/month", 'entered'),
                'vat'             => Num::of((float)$o['inputs']['vat_pct'], '%', 'entered'),
            ]];
        $tail = ['assumptions' => $this->assumptions($o, $d, $locale)] + self::compact([
            'months_without_price' => $o['missing_months'] ?: null, 'months_without_bill' => $o['no_real_months'] ?: null]);
        if ($t === null) return $head + ['computable' => false] + $tail;

        // gerechnet sind nur die Monate mit Preis und Rechnung; ihre Herkunft wie in get_consumption
        $used = array_intersect_key($rows, array_flip(array_map(fn($m) => (string)$m['ym'],
            array_filter($o['months'], fn($m) => !in_array($m['basis'], ['missing', 'no_real'], true)))));
        $used = array_values($used);
        $range = fn(float $low, float $high): array => ['range' => [$low, $high]];
        $change = fn(float $v): string => abs($v) < 0.5 ? 'even' : ($v < 0 ? 'cheaper' : 'more_expensive');
        [$low, $high] = [(float)$t['delta_eur_low'], (float)$t['delta_eur_high']];
        return $head + [
            'computable' => true,
            'months'     => (int)$t['months'],
            'quantity'   => Provenance::num((float)$t['kwh'], 'kWh', Provenance::orOnly(Provenance::partsOf($used, 'kwh'), 'measured')),
            'bill'       => Provenance::money((float)$t['real_eur'], $cur, Provenance::orOnly(Provenance::partsOf($used, 'cost', $this->costBasisOf('strom')), 'entered')),
            // mit Grundpreis und Messsystem, wie die Kachel der Karte; oben dazu der Einmalbetrag des Einbaus
            'with_offer' => Num::money((float)$t['dynamic_eur'] + (float)$t['metering_eur'], $cur, 'estimated',
                $range((float)$t['dynamic_eur_low'] + (float)$t['metering_eur_low'], (float)$t['dynamic_eur_high'] + (float)$t['metering_eur_high'] + (float)$t['one_off_eur'])),
            'difference' => Num::money((float)$t['delta_eur'], $cur, 'estimated', $range($low, $high)),
            // ein Urteil nur, wenn beide Enden der Spanne es tragen
            'result'     => $change($low) === $change($high) ? $change($low) : 'depends_on_assumptions',
            'daily_pattern' => (string)$o['profile'],
        ] + $tail;
    }

    /**
     * Was das Ergebnis trägt, als fertige Sätze: dieselben Texte und dieselbe Reihenfolge wie „Was die Spanne treibt“ an der Karte.
     *
     * @return list<string>
     */
    private function assumptions(array $o, array $d, ?string $locale): array
    {
        $i18n = $this->services->get(I18nService::class);
        $t = fn(string $k, array $p = []): string => $i18n->t("tariff.dyn.$k", $p, $locale);
        $tp = fn(string $k, int $n): string => $i18n->tp("tariff.dyn.$k", $n, ['count' => $n], $locale);
        $c = $o['counts']; $m = (array)($d['metering'] ?? []); $band = $o['profile_band'];
        $factors = $band !== null ? ['low' => $i18n->number((float)$band['low'], 2), 'high' => $i18n->number((float)$band['high'], 2)] : [];
        $out = [match (true) {
            $o['totals'] === null       => '',
            $o['profile'] === 'own'     => $tp('driver.profileOwn', (int)$c['own']),
            $o['profile'] === 'own_band' => $t('driver.profileBand', $factors),
            $o['profile'] === 'shapes'  => $t('driver.profileShapes', $factors) . ' ' . $t('shapes.text'),
            default                     => $t('driver.profileUnknown'),
        }];
        // v3.15.1 (#135) — die Zähler mit ihrer ID wie überall in den Werkzeugen, nicht mit ihrem Namen (Text des Nutzers)
        if (($d['series_missing'] ?? []) !== []) $out[] = $t('driver.seriesMissing', ['list' => implode(', ', array_column($d['series_missing'], 'id'))]);
        if ($c['own'] > 0) $out[] = $t('driver.resolution', ['date' => $i18n->date((string)$d['quarter_hour_from'])]);
        $basis = $o['totals']['metering_basis'] ?? null;
        if ($basis === 'entered') {
            $out[] = $t('driver.meteringEntered', ['amount' => $i18n->money((float)$o['inputs']['metering_eur_year'])]);
        } elseif ($basis === 'cap') {
            $out[] = $t(($m['current_cap_eur'] ?? 0) > 0 ? 'driver.meteringCap' : 'driver.meteringCapFull', ['extra' => $i18n->money((float)$m['extra_eur_year']),
                'cap' => $i18n->money((float)$m['cap_eur']), 'current' => $i18n->money((float)$m['current_cap_eur'])])
                . (($m['one_off_eur'] ?? 0) > 0 ? ' ' . $t('driver.meteringOneOff', ['amount' => $i18n->money((float)$m['one_off_eur'])]) : '');
        } elseif (($m['device'] ?? null) === 'imsys') {
            $out[] = $t('driver.meteringNone');
        }
        $list = fn(array $yms): string => implode(', ', array_map(fn($ym) => $i18n->month((string)$ym), $yms));
        if ($c['previous_year'] > 0) $out[] = $tp('driver.previousYear', (int)$c['previous_year']);
        if ($o['missing_months'] !== []) $out[] = $i18n->t('tariff.dynamic.missingMonths', ['list' => $list($o['missing_months'])], $locale);
        if ($o['no_real_months'] !== []) $out[] = $t('driver.noReal', ['list' => $list($o['no_real_months'])]);
        $out[] = $t('limit');
        return array_values(array_filter($out));
    }

    private static function outputSchema(): array
    {
        $num = Num::schema();
        return self::obj([
            'utility' => self::str(['strom']), 'meter' => self::str(), 'as_of' => self::date(), 'currency' => self::str(),
            'period' => self::obj(['from' => self::str(), 'to' => self::str()], ['from', 'to']),
            'reason' => self::str(['no_consumption', 'no_dynamic_offer']), 'source' => self::str(),
            'offers' => self::arr(self::obj([
                'contract_id' => self::str(), 'untrusted' => self::untrustedSchema('name'),
                'inputs' => self::obj(['markup' => $num, 'standing_charge' => $num, 'vat' => $num], ['markup', 'standing_charge', 'vat']),
                'computable' => self::bool(), 'months' => self::int(1), 'quantity' => $num, 'bill' => $num, 'with_offer' => $num, 'difference' => $num,
                'result' => self::str(['cheaper', 'more_expensive', 'even', 'depends_on_assumptions']),
                'daily_pattern' => self::str(['own', 'own_band', 'shapes', 'unknown']),
                'assumptions' => self::arr(self::str()),
                'months_without_price' => self::arr(self::str()), 'months_without_bill' => self::arr(self::str()),
            ], ['contract_id', 'untrusted', 'inputs', 'computable', 'assumptions'])),
        ], ['utility', 'meter', 'as_of', 'currency', 'source', 'offers']);
    }
}
