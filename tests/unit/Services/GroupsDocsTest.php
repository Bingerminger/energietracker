<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ForecastService;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * v3.14.0 (Paket D3) — Was `docs/referenz/api.md` und `docs/verstehen/13-meter-topologie.md` (DE und EN) zu Gruppen mit
 * fehlendem Mitglied und zu Subzählern ohne eigene Prognose zusagen, liefern Katalog und Code: dieselben Felder, dieselbe
 * Schranke (ForecastService::MIN_MONTHS), dieselben Wortlaute der Oberfläche.
 */
final class GroupsDocsTest extends ServiceTestCase
{
    private const QUOTE = ['de' => ['„', '“'], 'en' => ['“', '”']];

    /** Ein Abschnitt `<!-- doc-claim: $name -->` … `<!-- /doc-claim -->` in einer Zeile. */
    private static function claim(string $lang, string $file, string $name): string
    {
        $md = (string)file_get_contents(dirname(__DIR__, 3) . '/docs/' . ($lang === 'en' ? 'en/' : '') . $file);
        self::assertStringContainsString("<!-- doc-claim: $name -->", $md, "$lang $file: $name");
        $part = explode('<!-- /doc-claim -->', explode("<!-- doc-claim: $name -->", $md, 2)[1], 2)[0];
        return trim((string)preg_replace('/\s+/u', ' ', $part));
    }

    public function testTheReferenceNamesTheFieldsAndTheThreshold(): void
    {
        self::assertSame(6, ForecastService::MIN_MONTHS, 'die Doku nennt 6');
        foreach (['de', 'en'] as $lang) {
            $c = self::claim($lang, 'referenz/api.md', 'members-missing');
            foreach (['`members_missing`', '`active: false`', 'member_no_forecast', 'min_months: ' . ForecastService::MIN_MONTHS, 'meter_id, name, months', '`get_consumption`'] as $s) {
                self::assertStringContainsString($s, $c, "$lang: $s");
            }
            [$o, $q] = self::QUOTE[$lang];
            self::assertStringContainsString($o . $this->i18n->t('utility.monthlyTable.membersMissing', ['names' => 'NT'], $lang) . $q, $c, "$lang: Wortlaut");
            $r = self::claim($lang, 'referenz/api.md', 'submeter-at-rate');
            foreach (['`estimated_cost`', '`estimated_meters`', '`money.forecast`', '`valid: false`', '`forecast_12m`', (string)ForecastService::MIN_MONTHS] as $s) {
                self::assertStringContainsString($s, $r, "$lang: $s");
            }
        }
    }

    /**
     * Die Seite der Verbrauchsart mit Gruppe (W2-40): dieselben Wortlaute wie die App, dieselbe Adresse; die Ansicht hält
     * `tests/browser-render.test.mjs` („Gruppenansicht: …“), hier, dass die Seite die Bausteine nimmt, die die Doku nennt.
     */
    public function testTheViewReferenceNamesTheGroupView(): void
    {
        foreach (['de' => 'referenz/ansichten.md', 'en' => 'referenz/ansichten.md'] as $lang => $file) {
            [$o, $q] = self::QUOTE[$lang];
            $c = self::claim($lang, $file, 'group-view');
            self::assertStringContainsString($o . $this->i18n->t('tariff.groupOption', ['name' => '…'], $lang) . $q, $c, "$lang: Eintrag der Auswahl");
            self::assertStringContainsString($o . $this->i18n->t('utility.monthlyTable.membersMissing', ['names' => '…'], $lang) . $q, $c, "$lang: Kennzeichen");
            self::assertStringContainsString($lang === 'de' ? '`?meter=<Gruppe>`' : '`?meter=<group>`', $c, $lang);
        }
        $src = (string)file_get_contents(dirname(__DIR__, 3) . '/public/js/views/utility.js');
        foreach (["t('tariff.groupOption', { name: m.name })", 'state.targets = groupTargets(meters, groups);',
                  'monthlyTable(rows, u, rows.some(m => m.contract_id), names)'] as $s) {
            self::assertStringContainsString($s, $src, $s);
        }
    }

    public function testTheGuideUsesTheWordingOfTheApp(): void
    {
        foreach (['de' => ['sechs', 'Werkstatt'], 'en' => ['six', 'Workshop']] as $lang => [$six, $name]) {
            [$o, $q] = self::QUOTE[$lang];
            $g = self::claim($lang, 'verstehen/13-meter-topologie.md', 'group-incomplete');
            self::assertStringContainsString($o . $this->i18n->t('utility.monthlyTable.membersMissing', ['names' => 'NT'], $lang) . $q, $g, $lang);
            self::assertStringContainsString($six, $g, "$lang: Schranke in Worten");
            $s = self::claim($lang, 'verstehen/13-meter-topologie.md', 'submeter-forecast-rate');
            // der erste Satz des Jahresberichts, mit „…“ für den Betrag
            $sentence = explode('. ', $this->i18n->t('report.money.forecastEstimated', ['amount' => '…', 'names' => $name], $lang), 2)[0];
            self::assertStringContainsString($o . $sentence . $q, $s, "$lang: Satz des Jahresberichts");
            self::assertStringContainsString($six, $s, $lang);
        }
    }
}
