<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\Mcp\Provenance;
use Energietracker\Support\TextLimits;
use Energietracker\Tests\Support\ServiceTestCase;

/**
 * v3.14.0 — Was `docs/referenz/api.md` (DE und EN) zu Teilmonaten ohne Preis, zur Herkunft nach Tagen und zum Wortlaut der
 * Fehler zu Texten zusagt, liefern Katalog und Code: dieselben Sätze, dieselbe Untergrenze, dieselben Felder.
 */
final class KennzeichenDocsTest extends ServiceTestCase
{
    /** Ein Abschnitt `<!-- doc-claim: $name -->` … `<!-- /doc-claim -->` der Referenz in einer Zeile. */
    private static function claim(string $lang, string $name): string
    {
        $md = (string)file_get_contents(dirname(__DIR__, 3) . ($lang === 'en' ? '/docs/en/referenz/api.md' : '/docs/referenz/api.md'));
        self::assertStringContainsString("<!-- doc-claim: $name -->", $md, "$lang: $name");
        $part = explode('<!-- /doc-claim -->', explode("<!-- doc-claim: $name -->", $md, 2)[1], 2)[0];
        return trim((string)preg_replace('/\s+/u', ' ', $part));
    }

    public function testTheTooLongSentenceIsTheOneOfTheCatalog(): void
    {
        $quote = ['de' => ['„', '“'], 'en' => ['“', '”']];
        foreach (['de', 'en'] as $lang) {
            $c = self::claim($lang, 'too-long-label');
            $named = $this->i18n->t('errors.common.tooLong', TextLimits::tooLong('note', 500, 501)->params, $lang);
            $plain = $this->i18n->t('errors.common.tooLong', TextLimits::tooLong('obis', 200, 201, TextLimits::INBOX_LABELS)->params, $lang);
            self::assertStringContainsString($quote[$lang][0] . $named . $quote[$lang][1], $c, "$lang: mit Bezeichnung");
            self::assertStringContainsString($quote[$lang][0] . $plain . $quote[$lang][1], $c, "$lang: ohne Bezeichnung");
            self::assertStringContainsString('`detail.field`', $c, $lang);
        }
    }

    public function testTheTwoTextErrorsAreWordedAsTheDocsSay(): void
    {
        $md = ['de' => (string)file_get_contents(dirname(__DIR__, 3) . '/docs/referenz/api.md'), 'en' => (string)file_get_contents(dirname(__DIR__, 3) . '/docs/en/referenz/api.md')];
        $quote = ['de' => ['„', '“'], 'en' => ['“', '”']];
        foreach (['de', 'en'] as $lang) {
            $flat = (string)preg_replace('/\s+/u', ' ', $md[$lang]);
            foreach (['errors.activity.noteInvalid', 'errors.reminder.assigneeInvalid'] as $key) {
                $text = $this->i18n->t($key, ['max' => 60], $lang);
                self::assertStringNotContainsString('60', $text, "$lang $key: ohne Länge");
                self::assertStringContainsString($quote[$lang][0] . $text . $quote[$lang][1], $flat, "$lang $key");
            }
        }
    }

    /** Raten je Jahr mit der Einheit, die die KI nennt (McpAdvanceDatesPerYearTest), und die offenen Auszahlungen in Worten. */
    public function testTheContractFieldsOfTheAiAreAsTheDocsSay(): void
    {
        $md = ['de' => (string)file_get_contents(dirname(__DIR__, 3) . '/docs/referenz/api.md'), 'en' => (string)file_get_contents(dirname(__DIR__, 3) . '/docs/en/referenz/api.md')];
        $src = (string)file_get_contents(dirname(__DIR__, 3) . '/src/Services/Mcp/Tools/ReadSupport.php');
        self::assertStringContainsString("Num::of((int)\$c['current_advance_dates_per_year'], 'dates/year'", $src);
        $payouts = ['de' => '`payouts_open` und `payouts_open_at_settle` tragen `meaning` und `text` wie jeder Saldo',
                    'en' => '`payouts_open` and `payouts_open_at_settle` carry `meaning` and `text` like every balance'];
        foreach ($payouts as $lang => $sentence) {
            $flat = (string)preg_replace('/\s+/u', ' ', $md[$lang]);
            self::assertStringContainsString('`prices.advance_dates_per_year`', $flat, $lang);
            self::assertStringContainsString('`dates/year`', $flat, $lang);
            self::assertStringContainsString($sentence, $flat, $lang);
        }
    }

    public function testThePartialMonthAndTheBasisByDaysAreAsTheDocsSay(): void
    {
        foreach (['de' => 'n Tage', 'en' => 'n days'] as $lang => $n) {
            $c = self::claim($lang, 'price-missing-days');
            // der Hinweis wörtlich wie im Katalog (Zahl als „n“)
            self::assertStringContainsString($this->i18n->t('priceMissing.days.other', ['count' => 'n'], $lang), $c, $lang);
            self::assertStringContainsString($n, $c, $lang);
            self::assertStringContainsString('`price_missing`', $c, $lang);
            // v3.14.0 (Paket D4b) — Vertrag, Abrechnungsjahr und /api/summary nennen die Tage jetzt auch
            self::assertStringNotContainsString($lang === 'de' ? 'noch nicht' : 'not name the days yet', $c, $lang);
            foreach (['`contract-status`', '`billing-periods`', '`/api/summary`'] as $where) self::assertStringContainsString($where, $c, "$lang $where");
            $p = self::claim($lang, 'provenance-by-days');
            // die Untergrenze wie Provenance::PART_MIN (0,5 %)
            self::assertSame(0.005, Provenance::PART_MIN);
            self::assertStringContainsString($lang === 'de' ? '0,5 %' : '0.5 %', $p, $lang);
            self::assertStringContainsString('`measured_share`', $p, $lang);
        }
    }
}
