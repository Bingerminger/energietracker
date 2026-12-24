<?php
/**
 * Energietracker v1.3.0 — SPA shell.
 *
 * Layout: thin top bar + 220px left sidebar (v0.9.0-style),
 * main content area on the right. All rendering happens client-side
 * in /public/js/.
 */
declare(strict_types=1);

$version = trim((string)@file_get_contents(__DIR__ . '/VERSION')) ?: '1.3.0';
// Cache-Buster. v2.2.0: an die VERSION gekoppelt statt an die mtime von
// app.js. Die mtime änderte sich nicht, wenn ein Release nur Views oder CSS
// anfasste — Browser behielten dann die alten Module. Der mtime-Anteil bleibt
// als Zusatz erhalten, damit lokale Entwicklung ohne Versionssprung weiterhin
// frische Dateien bekommt.
$cb = preg_replace('/[^A-Za-z0-9._-]/', '', $version)
    . '-' . (filemtime(__DIR__ . '/public/js/app.js') ?: time());

/**
 * v2.3.1 — Import-Map: JEDES Modul bekommt eine Version, nicht nur der
 * Einstiegspunkt.
 *
 * Bis v2.3.0 hing der Cache-Buster allein an `app.js`. Die Module importieren
 * einander aber ohne Query (`./api.js`, nicht `./api.js?v=…`), also durfte
 * jeder Cache — Service Worker, HTTP-Cache des Browsers, PWA-Container — eine
 * beliebig alte Kopie liefern. Ergebnis nach dem v2.3.0-Update: eine frische
 * `app.js` traf auf eine gecachte `api.js` ohne `tariffSwitch`, und der
 * Tarifvergleich starb mit „api.tariffSwitch is not a function".
 *
 * Der v2.2.3-Fix (Selbstheilung + network-first) griff dagegen nicht
 * zuverlässig: Er räumt die Cache-API auf, nicht den HTTP-Cache — und Safari
 * cacht ohne `Cache-Control` besonders lange.
 *
 * Die Map bildet jeden Modulpfad auf sich selbst mit `?v=<version>-<mtime>`
 * ab. Weil der Browser Import-Specifier VOR dem Laden auflöst, bekommt damit
 * auch ein Import tief im Graphen die Version — ohne dass eine einzige
 * `import`-Zeile angefasst werden muss. Die mtime pro Datei sorgt zusätzlich
 * dafür, dass lokale Änderungen ohne Versionssprung frisch geladen werden.
 */
$moduleMap = [];
$jsRoot = __DIR__ . '/public/js';
if (is_dir($jsRoot)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($jsRoot, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'js') continue;
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen(__DIR__) + 1));
        $moduleMap['./' . $rel] = './' . $rel . '?v='
            . preg_replace('/[^A-Za-z0-9._-]/', '', $version) . '-' . $file->getMTime();
    }
    ksort($moduleMap);
}

// N1009 — Sprache der Shell aus dem `language`-Setting ableiten, damit
// <html lang> und die serverseitig gerenderten Shell-Strings schon beim
// ersten Paint korrekt sind (vor dem JS-i18n-Init). Fallback: 'de'.
$lang = 'de';
// Unterstützte Sprachen datengetrieben aus der Registry (gleiche Quelle wie
// Frontend i18n.js und Backend I18nService).
$supportedLangs = ['de', 'en'];
$langsFile = __DIR__ . '/public/locales/languages.json';
if (is_file($langsFile)) {
    $reg = json_decode((string)@file_get_contents($langsFile), true);
    if (is_array($reg) && $reg !== []) {
        $supportedLangs = array_keys($reg);
    }
}
$dataDir = getenv('ET_DATA_DIR') ?: (__DIR__ . '/data');
$settingsFile = rtrim($dataDir, '/') . '/settings.json';
if (is_file($settingsFile)) {
    $s = json_decode((string)@file_get_contents($settingsFile), true);
    if (is_array($s) && in_array($s['language'] ?? '', $supportedLangs, true)) {
        $lang = $s['language'];
    }
}
$catalog = json_decode((string)@file_get_contents(__DIR__ . "/public/locales/$lang.json"), true) ?: [];

/**
 * v2.6.0 — Sicherheits-Header (Review 2026-09-24).
 *
 * Content-Security-Policy mit Nonce für die vier Inline-Skripte (Theme,
 * Selbstheilung, Import-Map, Service-Worker-Registrierung); alles andere
 * kommt aus der eigenen Installation. Eine zweite Linie gegen eingeschleustes
 * HTML: Selbst wenn ein Wert unescaped im DOM landete, liefe kein Skript.
 *
 * frame-ancestors 'self': Keine fremde Seite darf die App unsichtbar einbetten
 * und Klicks auf „Demo-Daten laden" oder „Token erzeugen" unterschieben.
 * Ausnahmen (z. B. eine Home-Assistant-Webseitenkarte auf anderer Adresse)
 * über ET_FRAME_ANCESTORS oder die Einstellung `frame_ancestors`.
 */
$nonce = base64_encode(random_bytes(16));
$ancestors = ["'self'"];
$extra = trim((string)getenv('ET_FRAME_ANCESTORS')) . ' '
    . (is_array($s ?? null) ? (string)($s['frame_ancestors'] ?? '') : '');
foreach (preg_split('/[\s,]+/', $extra) ?: [] as $src) {
    // nur Ursprünge (Schema://Host[:Port], auch *.domain) — nichts, was die
    // Richtlinie aufbrechen könnte
    if (preg_match('#^https?://(\*\.)?[A-Za-z0-9.-]+(:\d{1,5})?$#', $src)) $ancestors[] = $src;
}
if (!headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; "
        . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; "
        . "connect-src 'self'; worker-src 'self'; manifest-src 'self'; object-src 'none'; "
        . "base-uri 'none'; form-action 'self'; frame-ancestors " . implode(' ', array_unique($ancestors)));
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=(), usb=()');
    header('X-Content-Type-Options: nosniff');
    header_remove('X-Powered-By');
}
// Minimaler Katalog-Lookup für die wenigen Shell-Strings (Skip-Link, Nav-Label,
// Theme-Toggle, Lade-Text). Das volle t() läuft im Frontend.
$tShell = function (string $path, string $fallback) use ($catalog): string {
    $ref = $catalog;
    foreach (explode('.', $path) as $k) {
        if (!is_array($ref) || !array_key_exists($k, $ref)) return $fallback;
        $ref = $ref[$k];
    }
    return is_string($ref) ? $ref : $fallback;
};
$h = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES);
// v3.0.0 — Bau der öffentlichen Demo (tools/build-demo.mjs): `data-demo` schaltet
// lib/demo-mode.js ein, ein Service Worker wird nicht registriert. Nur über die
// Umgebung beim Bauen, nie über eine Anfrage.
$demoBuild = getenv('ET_DEMO_BUILD') === '1';
// v3.1.0 (Ökosystem G1/G3) — hinter Home-Assistant-Ingress?
$ingress = trim((string)($_SERVER['HTTP_X_INGRESS_PATH'] ?? '')) !== '';
// v3.4.0 (N1020) — den Hostnamen des Containers (für die HA-Vorlage) nur
// melden, wenn die Anfrage wirklich vom Supervisor kommt (ET_TRUSTED_PROXIES);
// bis v3.3 bekam ihn jeder, der die Kopfzeile selbst setzte.
require_once __DIR__ . '/src/bootstrap.php';
$ingressMeta = $ingress && \Energietracker\Services\AuthService::fromTrustedProxy($_SERVER);
?>
<!doctype html>
<html lang="<?= $h($lang) ?>"<?= $demoBuild ? ' data-demo' : '' ?>>
<head>
<meta charset="utf-8">
<!-- v2.11.0 (Review UI-25) — viewport-fit=cover: In der Home-Bildschirm-App
     reicht die Seite bis unter Uhr und Home-Balken; die Abstände dafür setzt
     das CSS über env(safe-area-inset-*). -->
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php if ($ingressMeta): ?><meta name="et-ingress-host" content="<?= $h((string)gethostname()) ?>"><?php endif; ?>
<meta name="color-scheme" content="light dark">
<meta name="theme-color" media="(prefers-color-scheme: dark)" content="#111827">
<meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<!-- v2.11.0 — „default" statt „black-translucent": Die weiße Schrift der
     durchsichtigen Statusleiste stand im Hellmodus auf weißer Kopfleiste. -->
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Energietracker">
<!-- v3.1.0 (I18N-30) — Manifest in der Sprache des Geräts (app.js setzt die
     Gerätesprache nach); die Demo hat kein PHP und nimmt die statische Datei. -->
<link rel="manifest" href="<?= $demoBuild ? 'manifest.webmanifest' : 'api.php/api/manifest?lang=' . $h($lang) ?>">
<title>Energietracker</title>
<link rel="icon" type="image/png" sizes="32x32" href="public/img/icon-light-32.png">
<link rel="icon" type="image/png" sizes="16x16" href="public/img/icon-light-16.png">
<link rel="shortcut icon" href="public/favicon.ico">
<link rel="apple-touch-icon" sizes="180x180" href="public/img/icon-light-180.png">
<!--
  Theme anti-flash. Läuft synchron vor dem CSS-Laden und setzt
  data-theme="light|dark" auf <html>, damit das Layout nicht erst dunkel
  rendert und dann auf hell umspringt (umgekehrt analog).
  Quelle der Wahrheit: localStorage["et-theme"] (vom Toggle gesetzt) →
  Fallback prefers-color-scheme → Fallback "dark".
-->
<script nonce="<?= $nonce ?>">
(function() {
  try {
    var saved = localStorage.getItem('et-theme');
    var theme = (saved === 'light' || saved === 'dark')
      ? saved
      : (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
    document.documentElement.setAttribute('data-theme', theme);
  } catch (e) {
    document.documentElement.setAttribute('data-theme', 'dark');
  }
  // v3.1.0 (Review I18N-29) — Sprache dieses Geräts schon für die erste
  // Darstellung (Vorlesen, Silbentrennung); i18n.js setzt sie danach endgültig.
  try {
    var lang = localStorage.getItem('et-language');
    if (lang && /^[a-z]{2}$/.test(lang)) document.documentElement.setAttribute('lang', lang);
  } catch (e) {}
  // v3.15.0 (#127, L-SW1) — Übernimmt ein neuer Service Worker die Seite, während sie lädt (Update), kamen die Stile
  // darunter noch vom alten Worker. Dann einmal neu laden. Nur wenn beim Laden schon ein Worker die Seite hatte (nicht
  // beim ersten Einrichten), höchstens einmal je Version und Tab. Steht vor den Stilen, damit der Wechsel nicht vorbeigeht.
  // Nicht unter Ingress (dort gehört der Worker Home Assistant) und nicht in der Demo (kein Worker).
  try {
    var sw = <?= ($demoBuild || $ingress) ? 'null' : 'navigator.serviceWorker' ?>;
    if (sw && sw.controller) {
      sw.addEventListener('controllerchange', function () {
        var key = 'et-sw-takeover', v = <?= json_encode($version) ?>;
        try { if (sessionStorage.getItem(key) === v) return; sessionStorage.setItem(key, v); } catch (e) { return; }
        location.reload();
      });
    }
  } catch (e) {}
})();
</script>
<!--
  v2.2.0 — Schriften und Chart.js liegen im Repo (public/vendor/). Vorher kamen
  sie von fonts.googleapis.com und cdn.jsdelivr.net: Bei einer selbst
  gehosteten Anwendung wanderte damit die IP jedes Aufrufs zu Dritten, und der
  erste Start ohne Internet hatte weder Schrift noch Diagramme. Lizenzen liegen
  daneben (OFL 1.1 bzw. MIT).
-->
<link rel="preload" href="public/vendor/fonts/dm-sans.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="public/vendor/fonts.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/tokens.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/app.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/components.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/readings-entry.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/inbox.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/inbox-draft.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/werkstatt.css?v=<?= $cb ?>">
<link rel="stylesheet" href="public/css/print.css?v=<?= $cb ?>">
</head>
<body data-app-version="<?= $h($version) ?>">
<a class="skip-link" href="#view"><?= $h($tShell('app.skipToContent', 'Zum Hauptinhalt springen')) ?></a>
<div id="app" class="layout">

  <!-- Thin top bar -->
  <header class="topbar">
    <div class="topbar__brand">
      <!-- v3.12.0 (M6) — Logo und Name führen zur Übersicht -->
      <a class="topbar__home" href="#/dashboard" data-shell-title="nav.footer.home" title="<?= $h($tShell('nav.footer.home', 'Zur Übersicht')) ?>">
        <span class="topbar__logo" aria-hidden="true"></span>
        <span class="topbar__title">Energietracker</span>
      </a>
    </div>
    <div class="topbar__actions">
      <button type="button" class="btn btn--primary btn--sm topbar__capture" data-action="open-capture"><svg class="ico ico--16" aria-hidden="true" focusable="false"><use href="#i-plus"/></svg> <span data-shell="nav.captureButton"><?= $h($tShell('nav.captureButton', 'Erfassen')) ?></span></button>
      <button type="button" id="theme-toggle" class="topbar__btn" aria-label="<?= $h($tShell('app.themeToggle', 'Theme wechseln')) ?>" title="<?= $h($tShell('app.themeToggle', 'Theme wechseln')) ?>">
        <span class="topbar__btn-icon" aria-hidden="true"></span>
      </button>
      <div class="topbar__status" id="topbar-status" role="status" aria-live="polite"></div>
    </div>
  </header>

  <!-- Left sidebar -->
  <aside class="sidebar" id="sidebar">
    <nav class="sidebar__nav" id="primary-nav" aria-label="<?= $h($tShell('app.primaryNav', 'Hauptnavigation')) ?>">
      <div class="loading" role="status"><?= $h($tShell('common.loading', 'Lädt …')) ?></div>
    </nav>
    <!-- v3.12.0 (M6) — Version · Hilfe · Stern · Herz. Der Stern ersetzt den Link „GitHub“ und führt auf die
         Projektseite, das Herz zum Unterstützen; beide öffnen einen neuen Tab, Beschriftung für Maus und Vorleser
         aus dem Katalog (data-shell-label). Am iPhone steht die Fußzeile unter „Mehr“.
         v3.14.0 (S) — beide ohne Herkunft (noreferrer, auch in der Demo ohne Referrer-Policy); der Stern nennt den
         Grund („Auf GitHub unterstützen: …“). -->
    <div class="sidebar__footer">
      <span>v<?= $h($version) ?></span>
      <span aria-hidden="true">·</span>
      <!-- v2.13.0 — Hilfe: erste Schritte, Begriffe, Doku (auch im iPhone-Menü) -->
      <a href="#/help" data-shell="nav.help"><?= $h($tShell('nav.help', 'Hilfe')) ?></a>
      <span aria-hidden="true">·</span>
      <a class="sidebar__footer-ico" data-role="footer-star" href="https://github.com/Bingerminger/energietracker" target="_blank" rel="noopener noreferrer" data-shell-label="nav.footer.star" aria-label="<?= $h($tShell('nav.footer.star', 'Auf GitHub unterstützen: Ein Stern hilft anderen, den Energietracker zu finden (neuer Tab)')) ?>" title="<?= $h($tShell('nav.footer.star', 'Auf GitHub unterstützen: Ein Stern hilft anderen, den Energietracker zu finden (neuer Tab)')) ?>"><svg class="ico ico--16" aria-hidden="true" focusable="false"><use href="#i-stern"/></svg></a>
      <span aria-hidden="true">·</span>
      <a class="sidebar__footer-ico" data-role="footer-heart" href="https://buymeacoffee.com/bingerminger" target="_blank" rel="noopener noreferrer" data-shell-label="nav.footer.heart" aria-label="<?= $h($tShell('nav.footer.heart', 'Unterstützen über Buy Me a Coffee (neuer Tab)')) ?>" title="<?= $h($tShell('nav.footer.heart', 'Unterstützen über Buy Me a Coffee (neuer Tab)')) ?>"><svg class="ico ico--16" aria-hidden="true" focusable="false"><use href="#i-herz"/></svg></a>
    </div>
  </aside>
  <!-- v2.11.0 — Hintergrund des Menüs auf dem iPhone (tippen schließt) -->
  <div class="nav-backdrop" id="nav-backdrop" aria-hidden="true"></div>

  <!-- Main content -->
  <main id="view" class="view" tabindex="-1"><div class="loading" role="status"><?= $h($tShell('common.loading', 'Lädt …')) ?></div></main>

  <!-- v2.11.0 (Review UI-05) — Tab-Leiste auf dem iPhone, gefüllt von lib/mobile-nav.js -->
  <nav class="tabbar" id="tabbar" aria-label="<?= $h($tShell('nav.tabbar', 'Schnellnavigation')) ?>"></nav>
</div>

<!--
  Overlays liegen bewusst AUSSERHALB von #app: Ein offener Dialog setzt #app
  auf `inert` (v2.2.0), damit Screenreader nicht hinter den Dialog wandern
  können. Lägen Toasts und Modal-Wurzel darin, wären sie mit inert gelegt.
  Die Toast-Rollen setzt components/toast.js pro Meldung.
-->
<div id="toast-stack" class="toast-stack"></div>
<div id="modal-root"></div>

<!--
  v2.2.3 — Selbstheilung nach einem Update.

  Die ES-Module importieren einander ohne Cache-Buster (`./lib/sidebar.js`,
  nicht `…?v=…`). Der Service Worker cachte sie, sodass nach einem Update die
  frische Shell auf alte Module traf: `app.js` v2.2.2 importierte
  `refreshSidebarBadges`, das die gecachte `sidebar.js` v2.1.5 nicht kennt —
  ein SyntaxError, der den gesamten Start abbricht. Sichtbar blieb nur „Lädt…".

  Dieses Skript läuft VOR den Modulen. Trägt ein Cache eine andere Version als
  die ausgelieferte Shell, räumt es Caches und Worker ab und lädt genau einmal
  neu (die Sperre in sessionStorage verhindert eine Schleife).
-->
<script nonce="<?= $nonce ?>">
(function () {
  var VERSION = <?= json_encode($version) ?>;
  if (!('caches' in window)) return;
  var GUARD = 'et-cache-healed';
  // v3.1.0 (Ökosystem G1) — nur die Caches und den Worker DIESER Installation:
  // Auf demselben Ursprung können eine zweite Installation oder (unter Ingress)
  // Home Assistant selbst eigene Caches und Worker haben.
  var SCOPE = new URL('.', location.href).pathname;
  var PREFIX = 'et:' + SCOPE + ':';
  var mine = function (k) { return k.indexOf(PREFIX) === 0 || /^et-(static|runtime)-v/.test(k); };
  caches.keys().then(function (keys) {
    keys = keys.filter(mine);
    var stale = keys.filter(function (k) {
      return k.indexOf(VERSION) === -1;
    });
    if (!stale.length) { try { sessionStorage.removeItem(GUARD); } catch (e) {} return; }
    if (sessionStorage.getItem(GUARD) === VERSION) return;   // schon versucht
    try { sessionStorage.setItem(GUARD, VERSION); } catch (e) {}
    Promise.all([
      Promise.all(keys.map(function (k) { return caches.delete(k); })),
      navigator.serviceWorker && navigator.serviceWorker.getRegistrations
        ? navigator.serviceWorker.getRegistrations().then(function (rs) {
            return Promise.all(rs.filter(function (r) {
              return new URL(r.scope).pathname === SCOPE;
            }).map(function (r) { return r.unregister(); }));
          })
        : Promise.resolve()
    ]).then(function () { location.reload(); });
  }).catch(function () {});
})();
</script>
<script src="public/vendor/chart.umd.min.js?v=<?= $cb ?>"></script>
<!-- v2.3.1 — Versionierte Modulpfade. MUSS vor dem ersten Modul-Script stehen
     und es darf nur eine Import-Map im Dokument geben. Siehe die Begründung
     oben bei $moduleMap. -->
<script type="importmap" nonce="<?= $nonce ?>">
<?= json_encode(['imports' => $moduleMap], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>

</script>
<script type="module" src="public/js/app.js?v=<?= $cb ?>"></script>
<!-- N1008 (PWA) — Service Worker registrieren. Inline (kein Modul), damit der
     relative Pfad 'sw.js' gegen die Dokument-URL (Web-Wurzel) auflöst und der
     Worker Root-Scope erhält. -->
<?php
// v3.1.0 (Ökosystem G1/G3) — Unter Home-Assistant-Ingress teilt die App den
// Ursprung mit Home Assistant: kein eigener Service Worker (Scope und Caches
// gehören HA), offline gibt es dort nicht.
if (!$demoBuild && !$ingress): ?>
<script nonce="<?= $nonce ?>">
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('sw.js').catch(function () {});
    });
  }
</script>
<?php endif; ?>
</body>
</html>
