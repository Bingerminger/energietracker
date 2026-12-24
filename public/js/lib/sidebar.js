// =====================================================================
// Energietracker — Seitenleiste
//
// v2.11.0 (Review UI-12) — gebaut aus dem Navigationsmodell (nav-model.js):
// sieben Bereiche statt 17 flacher Einträge. Die aktive Markierung setzt das
// Ereignis `et:route` des Routers, nicht mehr eine Liste von Sonderfällen im
// Router. Auf dem iPhone ist dieselbe Leiste das Menü hinter „Mehr"
// (mobile-nav.js). Die Seitenleiste folgt einer geänderten Auswahl der
// Verbrauchsarten sofort (`et:settingschange`, Review FE-12).
// =====================================================================

import { activeUtilities, invalidateUtilities, getSettings } from '../state.js';
import { api, appScope } from '../api.js';
import { t, tp } from './i18n.js';
import { escapeHtml as esc } from './format.js';
import { sidebarModel } from './nav-model.js';
import { openCount } from './inbox.js';   // v3.7.0
import { inboxShown } from './levels.js';   // v3.15.0 (#104)
import { icon, artIcon } from './icons.js';
import { DEMO } from './demo-mode.js';   // v3.15.0 (C2) — die Demo fragt einzeln (ihr Abzug kennt jede Einzelroute)

let lastRoute = null;
// v3.1.0 (H2) — outbox: offline erfasste Stände, die noch nicht beim Server sind
// v3.7.0 — inbox: Dokumente im Posteingang, die noch Arbeit machen
// v3.13.0 — contractsPast: frühere Verträge (Reiter unter Kosten & Verträge), null = noch nicht gezählt
const badgeCounts = { reminders: 0, remindersAlert: false, open: 0, outbox: 0, inbox: 0, contractsPast: null };

function itemHtml(item, cls = 'sidebar__item') {
  const attrs = [
    `class="${cls}"`, `href="${item.href}"`, `data-nav="${esc(item.key)}"`,
    item.section ? `data-section="${esc(item.section)}"` : '',
    item.utility ? `data-utility="${esc(item.utility)}"` : '',
  ].filter(Boolean).join(' ');
  return `<a ${attrs}>
      <span class="sidebar__icon" aria-hidden="true">${item.utility ? artIcon({ key: item.utility, glyph: item.glyph }) : icon(item.icon)}</span><span class="sidebar__label">${esc(item.label)}</span>${item.badge ? `<span data-badge="${esc(item.badge)}"></span>` : ''}
    </a>`;
}

export async function buildSidebar() {
  const nav = document.getElementById('primary-nav');
  if (!nav) return;
  let utilities = [];
  try {
    utilities = await activeUtilities();
  } catch (e) {
    console.error('Sidebar: Laden fehlgeschlagen', e);
    nav.innerHTML = `<div class="sidebar__error" role="alert">
        <p>${esc(t('errors.view.utilitiesFailed', { msg: e?.message || e }))}</p>
        <button type="button" class="btn btn--sm" data-act="retry">${esc(t('app.retry'))}</button>
      </div>`;
    nav.querySelector('[data-act="retry"]')?.addEventListener('click', () => buildSidebar());
    return;
  }

  // v3.15.0 (#104) — `inbox_hidden` braucht die Einstellungen im Zwischenspeicher (sidebarModel liest sie synchron)
  await getSettings().catch(() => {});
  // v3.15.0 (#124) — bei ausgeblendetem Posteingang steht „Dokumente“ im Menü, wenn es welche gibt
  const documentsExist = inboxShown() || ((await api.documentsCount().catch(() => null))?.count ?? 0) > 0;
  // v3.12.0 — Alltag und Einrichtung; Verbrauch ist darin eine Untergruppe
  const groupHtml = (item) => {
    if (!item.children) return itemHtml(item);
    const id = `nav-group-${item.key}`;
    return `<div class="sidebar__group" role="group" aria-labelledby="${id}">
        <div class="sidebar__group-label" id="${id}">${esc(item.group)}</div>
        ${item.children.map(groupHtml).join('')}
      </div>`;
  };
  nav.innerHTML = sidebarModel(utilities, { documentsExist }).map(groupHtml).join('');
  applyBadges();
  if (lastRoute) markActive(lastRoute);
  window.dispatchEvent(new CustomEvent('et:nav-built', { detail: { utilities } }));
}

/** Aktive Markierung für Seitenleiste und Tab-Leiste (aria-current). */
function markActive(route) {
  document.querySelectorAll('[data-nav]').forEach(a => {
    const section = a.getAttribute('data-section');
    const utility = a.getAttribute('data-utility');
    const key = a.getAttribute('data-nav');
    const active = utility
      ? route.utility === utility
      : key === route.key || (!!section && section === route.section);
    a.classList.toggle('active', active);
    if (active) a.setAttribute('aria-current', 'page');
    else a.removeAttribute('aria-current');
  });
}

window.addEventListener('et:route', (e) => {
  lastRoute = e.detail;
  markActive(lastRoute);
});

// v3.2.0 (F1019) — andere Nutzungsstufe: andere Einträge
window.addEventListener('et:levelchange', () => { buildSidebar().catch(() => {}); });

// v2.11.0 (FE-12) — Verbrauchsarten an- oder abgewählt: Leiste neu aufbauen.
// v3.15.0 (#104) — ebenso Posteingang aus- oder eingeblendet (Menüpunkt und Zahl)
window.addEventListener('et:settingschange', (e) => {
  const keys = e.detail?.keys || [];
  if (keys.includes('inbox_hidden')) {
    if (!inboxShown()) badgeCounts.inbox = 0;
    buildSidebar().then(() => refreshSidebarBadges()).catch(() => {});
    return;
  }
  if (!keys.includes('active_utilities')) return;
  invalidateUtilities();
  buildSidebar().catch(() => {});
});

/** Zahlen in alle Platzhalter schreiben — Seitenleiste, Tab-Leiste, Bereichs-Tabs. */
function applyBadges() {
  const values = {
    reminders: [badgeCounts.reminders, badgeCounts.remindersAlert],
    hints: [badgeCounts.open, badgeCounts.remindersAlert],
    outbox: [badgeCounts.outbox, true],
    inbox: [badgeCounts.inbox, false],
    // v3.13.0 — eine Zahl ohne Handlungsbedarf: ruhig gefärbt
    contractsPast: [badgeCounts.contractsPast || 0, false, 'neutral'],
  };
  document.querySelectorAll('[data-badge]').forEach(slot => {
    const kind = slot.getAttribute('data-badge');
    const [count, alert, tone] = values[kind] || [0, false];
    const title = ['outbox', 'inbox', 'contractsPast'].includes(kind) ? ` title="${esc(tp(`nav.badge.${kind}`, count))}"` : '';
    slot.innerHTML = count > 0
      ? `<span class="sidebar__badge${alert ? ' sidebar__badge--alert' : tone ? ` sidebar__badge--${tone}` : ''}"${title}>${count}</span>`
      : '';
  });
}

/**
 * v3.13.0 — Zahl am Reiter „Frühere Verträge“: dieselben Verträge wie auf der Seite (contracts-past.js,
 * countPastContracts). Gezählt, sobald der Reiter steht und noch keine Zahl da ist, und nach einer Änderung an
 * einem Vertrag (`et:contracts-changed`); nicht bei jedem Seitenwechsel.
 */
let pastSeq = 0;
async function refreshPastContracts() {
  const seq = ++pastSeq;
  try {
    const { countPastContracts } = await import('../views/contracts-past.js');
    const n = await appScope(() => countPastContracts());
    if (seq !== pastSeq) return;
    badgeCounts.contractsPast = n;
    applyBadges();
  } catch { /* ohne Zahl bleibt der Reiter, wie er ist */ }
}
window.addEventListener('et:badges-slots', () => {
  applyBadges();
  if (badgeCounts.contractsPast === null && document.querySelector('[data-badge="contractsPast"]')) refreshPastContracts();
});
window.addEventListener('et:contracts-changed', () => { badgeCounts.contractsPast = null; refreshPastContracts(); });
window.addEventListener('et:outbox', (e) => { badgeCounts.outbox = Number(e.detail) || 0; applyBadges(); });

/**
 * v3.15.0 (C2, Discussion #99) — die Teile der Sammelanfrage (GET /api/dashboard?parts=…), aus denen die Seitenleiste
 * zählt. Bis v3.14 fragte sie sechs- bis achtmal einzeln (Agenda, Empfehlungen, Post zweimal, Rechte, Termine, für
 * Verwalter Vorschläge und Stand der KI), auf einem kleinen Gerät gleichzeitig mit der Seite.
 */
export const BADGE_PARTS = ['agenda', 'recommendations', 'inbox', 'rights', 'reminders'];

let badgeSeq = 0;
// v3.15.0 (C2) — Start auf der Startseite: Deren Sammelanfrage bringt die Teile mit (`et:dashboard-parts`), die Leiste wartet
let waitForDashboard = false;

/**
 * v2.2.0 — Zähler an „Zu tun“ nachreichen.
 *
 * Die Zahlen kosten je einen API-Aufruf und dürfen den ersten Inhalt nicht
 * aufhalten. v2.11.0: ein Badge am Bereich, je eins an den Tabs; Ansichten
 * melden Änderungen über `et:badges-refresh`. v3.12.0 (M2): dieselbe Zahl wie der
 * Filter „Alle“ der Seite, also auch Post und KI-Vorschläge (nur für Verwalter).
 *
 * v3.15.0 (C2) — eine Anfrage: die Teile der Sammelanfrage (`bundle`, sonst GET /api/dashboard?parts=…). Fehlt ein Teil
 * oder die ganze Sammelanfrage (Demo im Browser, Fehler), fragt die Leiste diesen Teil einzeln wie bis v3.14 (partOr).
 * Die Vorschläge der KI fragt sie für Verwalter weiter selbst: Die Sammelanfrage bringt nichts, was nur Verwalter sehen.
 * @param {object|null} [bundle] `parts` einer Sammelanfrage, die schon da ist (Startseite)
 */
export async function refreshSidebarBadges(bundle = null) {
  const seq = ++badgeSeq;
  waitForDashboard = false;
  const [{ loadOffen, offenCount }, { partOr }] = await Promise.all([import('../views/todo.js'), import('../views/dashboard.js')]);
  // v3.15.0 (#104) — Posteingang ausgeblendet: keine Abfrage, keine Zahl (auch nicht an „Mehr“)
  const inboxOn = inboxShown(await getSettings().catch(() => null) || undefined);
  const wanted = inboxOn ? BADGE_PARTS : BADGE_PARTS.filter(p => p !== 'inbox');
  const parts = bundle || (DEMO ? null
    : await appScope(() => api.dashboard([], { parts: wanted })).then(d => d?.parts || null, () => null));
  if (seq !== badgeSeq) return;
  const [offen, rem, inbox] = await appScope(() => {
    // Post einmal: für „Zu tun“ und die eigene Zahl am Posteingang (bis v3.14 zweimal gefragt)
    const post = inboxOn ? partOr(parts, 'inbox', () => api.inbox()) : Promise.resolve({ entries: [] });
    return Promise.all([
      loadOffen({ status: false, from: {
        agenda: () => partOr(parts, 'agenda', () => api.agenda(90)),
        recommendations: () => partOr(parts, 'recommendations', () => api.recommendations()),
        inbox: () => post,
        rights: () => partOr(parts, 'rights', () => api.rights()),
      } }),
      partOr(parts, 'reminders', () => api.reminders()).catch(() => null),
      post.catch(() => null),   // v3.7.0
    ]);
  });
  if (seq !== badgeSeq) return;
  const due = Array.isArray(rem) ? rem.filter(r => ['due', 'overdue'].includes(r.status)) : [];
  badgeCounts.reminders = due.length;
  badgeCounts.remindersAlert = due.length > 0;
  badgeCounts.open = offenCount(offen);
  badgeCounts.inbox = inboxOn ? openCount(inbox?.entries) : 0;
  applyBadges();
}

/**
 * v3.15.0 (C2) — Zahlen beim Start der App. Auf der Startseite wartet die Leiste auf deren Sammelanfrage
 * (`et:dashboard-parts`, keine eigene Anfrage); verlässt man die Seite vorher, oder bringt die Startseite keine Teile,
 * fragt sie selbst. Sonst gleich.
 */
export function startSidebarBadges() {
  if (!DEMO && lastRoute?.view === 'dashboard') { waitForDashboard = true; return; }
  refreshSidebarBadges().catch(() => {});
}
window.addEventListener('et:dashboard-parts', (e) => {
  if (!waitForDashboard) return;
  refreshSidebarBadges(e.detail || null).catch(() => {});
});
window.addEventListener('et:route', (e) => {
  if (waitForDashboard && e.detail?.view !== 'dashboard') refreshSidebarBadges().catch(() => {});
});
// v3.7.0 — der Posteingang meldet seine Zahl selbst (nach Ablegen, Auslesen, Übernehmen)
window.addEventListener('et:inbox', (e) => { badgeCounts.inbox = inboxShown() ? Number(e.detail) || 0 : 0; applyBadges(); });
window.addEventListener('et:badges-refresh', () => { refreshSidebarBadges().catch(() => {}); });
