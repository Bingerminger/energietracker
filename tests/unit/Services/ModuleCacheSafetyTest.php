<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use PHPUnit\Framework\TestCase;

/**
 * v2.2.3 — Schutz gegen den Fehler, der die Oberfläche nach dem Update auf
 * „Lädt…" stehen ließ.
 *
 * Die ES-Module importieren einander ohne Cache-Buster. Lieferte der Service
 * Worker sie unter `stale-while-revalidate` aus dem alten Cache, traf eine
 * frische `app.js` auf ein veraltetes `sidebar.js` ohne den erwarteten Export
 * — ein SyntaxError, der den gesamten Modulgraphen abbrach. Ein einziger
 * veralteter Baustein legte die ganze Anwendung lahm.
 *
 * Diese Prüfungen halten die beiden Gegenmaßnahmen fest. Sie kosten nichts und
 * hätten den Ausfall verhindert.
 */
final class ModuleCacheSafetyTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function read(string $rel): string
    {
        return (string)file_get_contents(self::root() . '/' . $rel);
    }

    /**
     * Anwendungscode darf nicht aus einem veralteten Cache kommen. Sonst kann
     * eine neue Shell auf alte Module treffen.
     */
    public function testServiceWorkerServesApplicationCodeNetworkFirst(): void
    {
        $sw = self::read('sw.js');

        self::assertMatchesRegularExpression(
            '#/public/js/.*\n.*\n?.*networkFirst#s',
            $sw,
            'sw.js muss /public/js/ über networkFirst ausliefern — unter '
            . 'stale-while-revalidate liefert er nach einem Update alte Module aus'
        );
        self::assertStringContainsString('/public/locales/', $sw,
            'Auch die Sprachkataloge gehören in den network-first-Zweig');

        // Der Zweig muss VOR dem allgemeinen Zweig für statische Assets stehen,
        // sonst greift stale-while-revalidate zuerst.
        $posModules = strpos($sw, "/public/js/");
        $posStatic  = strpos($sw, 'isStaticAsset(url)) || !sameOrigin');
        self::assertNotFalse($posModules);
        self::assertNotFalse($posStatic);
        self::assertLessThan($posStatic, $posModules,
            'Der network-first-Zweig für Module muss vor dem allgemeinen '
            . 'stale-while-revalidate-Zweig stehen');
    }

    /**
     * Die Shell bringt eine Selbstheilung mit: Trägt ein Cache eine andere
     * Version, wird er samt Worker abgeräumt und einmal neu geladen.
     */
    public function testShellCarriesTheCacheHealingScript(): void
    {
        $index = self::read('index.php');

        self::assertStringContainsString('et-cache-healed', $index,
            'Die Shell braucht die Selbstheilung für veraltete Caches');
        self::assertStringContainsString('caches.keys()', $index);
        self::assertStringContainsString('location.reload()', $index);

        // Ohne Sperre gäbe es eine Endlosschleife aus Löschen und Neuladen.
        self::assertStringContainsString('sessionStorage', $index,
            'Die Heilung braucht eine Sperre gegen Endlosschleifen');

        // Sie muss vor dem Modul-Einstiegspunkt stehen.
        $posHeal   = strpos($index, 'et-cache-healed');
        $posModule = strpos($index, 'type="module"');
        self::assertNotFalse($posHeal);
        self::assertNotFalse($posModule);
        self::assertLessThan($posModule, $posHeal,
            'Die Selbstheilung muss laufen, bevor die Module geladen werden');
    }

    /**
     * v2.3.1 — Die Shell muss JEDES Modul versionieren, nicht nur den
     * Einstiegspunkt.
     *
     * Bis v2.3.0 hing der Cache-Buster allein an `app.js`. Die Module
     * importieren einander ohne Query, also durfte jeder Cache eine alte Kopie
     * liefern. Nach dem v2.3.0-Update traf eine frische `app.js` auf eine
     * gecachte `api.js` ohne `tariffSwitch` — der Tarifvergleich starb mit
     * „api.tariffSwitch is not a function". Die Import-Map schließt das, indem
     * sie jeden Modulpfad auf eine versionierte URL abbildet.
     */
    public function testEveryModuleIsVersionedThroughTheImportMap(): void
    {
        $index = self::read('index.php');

        self::assertStringContainsString('type="importmap"', $index,
            'Die Shell braucht eine Import-Map, sonst laden Module ohne Version');

        // Sie muss VOR dem Einstiegspunkt stehen — danach ignoriert der
        // Browser sie, und zwar stillschweigend.
        $posMap    = strpos($index, 'type="importmap"');
        $posModule = strpos($index, 'type="module"');
        self::assertNotFalse($posMap);
        self::assertNotFalse($posModule);
        self::assertLessThan($posModule, $posMap,
            'Die Import-Map muss vor dem ersten Modul-Script stehen');

        // Es darf nur eine geben.
        self::assertSame(1, substr_count($index, 'type="importmap"'),
            'Mehrere Import-Maps im Dokument: der Browser nimmt nur die erste');

        // Die Map wird aus dem Dateibestand erzeugt — jede Moduldatei muss
        // erfasst sein, sonst reißt genau dort die Versionierung.
        self::assertStringContainsString('RecursiveDirectoryIterator', $index,
            'Die Map soll aus dem Dateibestand kommen, nicht handgepflegt sein');
        self::assertStringContainsString("'?v='", $index,
            'Jeder Eintrag der Map braucht eine Version');
    }

    /**
     * Der ausgelieferte Server muss Anwendungscode revalidieren lassen.
     *
     * Prod sendete für Module weder `Cache-Control` noch `Expires` — nur ETag
     * und Last-Modified. Damit darf ein Browser heuristisch cachen, und Safari
     * tat das: Es lieferte nach dem Update eine alte `api.js` aus, obwohl der
     * Server längst die neue hatte.
     */
    public function testServerConfigsRevalidateApplicationCode(): void
    {
        $htaccess = self::read('.htaccess');
        self::assertStringContainsString('no-cache', $htaccess,
            '.htaccess muss Anwendungscode revalidieren lassen (Apache/Synology)');
        self::assertMatchesRegularExpression('/FilesMatch\s+"\\\\\.\((css\|)?js/', $htaccess,
            'Die Regel muss auf JavaScript greifen');

        $nginx = self::read('docker/nginx.conf');
        self::assertStringContainsString('no-cache', $nginx,
            'Die Docker-Konfiguration braucht dieselbe Zusage wie Apache');
        self::assertStringContainsString('public/(js|css|locales)', $nginx,
            'Module, Stile und Kataloge müssen erfasst sein (Stile seit v3.15.0, #127)');
    }

    /**
     * v3.15.0 (#127, Discussion #125) — Nach einem Update kamen alte Stile zur neuen Oberfläche, und zwar dauerhaft.
     *
     * Nachgestellt mit `.claude/release/sw-update-nachstellen.mjs` (Stand 3.14.0 → 3.15 mit Cache-Angaben wie nginx):
     * Beim ersten Laden half die Selbstheilung, ab dem zweiten kamen die alten Stile zurück. Der neue Worker hatte die
     * Shell-URLs ohne Version vorab geladen, der Browser lieferte sie aus seinem HTTP-Cache (Stile hatten keine
     * Cache-Regel, nur Last-Modified), und stale-while-revalidate mit `ignoreSearch` gab sie bei jedem Aufruf aus.
     * Drei Gegenmaßnahmen, jede für sich prüfbar.
     */
    public function testStylesComeFreshAfterAnUpdate(): void
    {
        $sw = self::read('sw.js');
        self::assertStringContainsString("cache.addAll(SHELL_URLS.map(u => new Request(u, { cache: 'reload' })))", $sw,
            'Das Vorabladen muss am HTTP-Cache des Browsers vorbeigehen, sonst landen alte Stile im neuen Cache');
        self::assertMatchesRegularExpression("#includes\\('/public/css/'\\)[^;]*\\)\\) \\{\\s*event\\.respondWith\\(networkFirst#", $sw,
            'Stile müssen wie der Programmcode network-first kommen');
        $posCss    = strpos($sw, "includes('/public/css/')");
        $posStatic = strpos($sw, 'isStaticAsset(url)) || !sameOrigin');
        self::assertNotFalse($posCss);
        self::assertLessThan($posStatic, $posCss, 'Der Zweig für Stile muss vor stale-while-revalidate stehen');

        $htaccess = self::read('.htaccess');
        self::assertMatchesRegularExpression('/FilesMatch "\\\\\.\(css\|js\|mjs\|json\)\$">\s*Header set Cache-Control "no-cache, must-revalidate"/', $htaccess,
            'Apache muss Stile revalidieren lassen');

        $index = self::read('index.php');
        $posTakeover = strpos($index, "addEventListener('controllerchange'");
        $posCssLink  = strpos($index, 'rel="stylesheet"');
        self::assertNotFalse($posTakeover, 'Die Shell lädt einmal neu, wenn ein neuer Worker sie während des Ladens übernimmt');
        self::assertLessThan($posCssLink, $posTakeover, 'Der Wechsel muss vor dem Laden der Stile beobachtet werden');
        self::assertStringContainsString("'et-sw-takeover'", $index, 'Sperre gegen wiederholtes Neuladen');
        self::assertStringContainsString('sw.controller', $index, 'Nur wenn schon ein Worker die Seite hatte');
    }

    /**
     * Jeder Import zwischen Modulen muss auf eine Datei zeigen, die es gibt und
     * die den Namen auch exportiert. Genau diese Zusage war gebrochen —
     * allerdings über Versionsgrenzen hinweg, was ein Test im selben Stand
     * nicht sieht. Er fängt aber den einfacheren Fall: einen Import, den es im
     * aktuellen Stand gar nicht gibt.
     */
    public function testEveryNamedImportResolvesToAnExistingExport(): void
    {
        $jsDir = self::root() . '/public/js';
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($jsDir));
        foreach ($it as $f) {
            if ($f->isFile() && $f->getExtension() === 'js') $files[] = $f->getPathname();
        }
        self::assertNotEmpty($files);

        $problems = [];
        foreach ($files as $path) {
            $rel = substr($path, strlen(self::root()) + 1);
            $src = (string)file_get_contents($path);

            // import { a, b as c } from './x.js';
            preg_match_all('/import\s*\{([^}]+)\}\s*from\s*[\'"]([^\'"]+)[\'"]/', $src, $m, PREG_SET_ORDER);
            foreach ($m as $hit) {
                $target = $hit[2];
                if (!str_starts_with($target, '.')) continue;   // keine externen
                $resolved = realpath(dirname($path) . '/' . $target);
                if ($resolved === false) {
                    $problems[] = "$rel → $target (Datei fehlt)";
                    continue;
                }
                $targetSrc = (string)file_get_contents($resolved);
                foreach (explode(',', $hit[1]) as $spec) {
                    $name = trim(explode(' as ', trim($spec))[0]);
                    if ($name === '') continue;
                    $pattern = '/export\s+(?:async\s+)?(?:function|const|let|var|class)\s+'
                             . preg_quote($name, '/') . '\b/';
                    $alt = '/export\s*\{[^}]*\b' . preg_quote($name, '/') . '\b[^}]*\}/';
                    if (!preg_match($pattern, $targetSrc) && !preg_match($alt, $targetSrc)) {
                        $problems[] = "$rel → $target exportiert „$name" . '" nicht';
                    }
                }
            }
        }
        self::assertSame([], $problems,
            "Nicht auflösbare Modul-Importe:\n" . implode("\n", $problems));
    }
}
