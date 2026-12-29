// =====================================================================
// Energietracker v1.1.0 — Meters view
// F2 (Zählertausch) and F3 (multiple meters per utility).
// One row per meter showing its device chain. Buttons: add meter,
// replace device, CSV import (F-06), edit, delete.
// =====================================================================

import { api } from '../api.js';
import { getUtility, getSettings, activeUtilities } from '../state.js';
import { loadHeatLimit } from '../lib/heat-limit.js';   // v3.9.0 (#38)
import { fmt, escapeHtml, todayIso, parseDecimal, formatForInput } from '../lib/format.js';
import { toastOk, toastErr } from '../components/toast.js';
import { openModal, confirmModal, guardSubmit } from '../components/modal.js';
import { showFieldError } from '../lib/form.js';
import { t, tp } from '../lib/i18n.js';
import { checkReading, issueText, typicalPerDay, deviceChangedBetween } from '../lib/plausibility.js';
import { associateFieldLabels } from '../lib/a11y.js';
import { exampleReadingsCsv, downloadExample } from '../lib/csv-example.js';
import { renderError } from '../components/error.js';
// v3.7.0 — Zuständig am Zähler (Person aus dem Verzeichnis)
import { chipHtml, personSelectHtml, personPayload } from '../lib/assignee.js';
// v3.7.0 (Paket betrieb) — Akte je Zähler
import { dossierHtml, wireDossiers } from '../components/dossier.js';
// v3.9.0 (F1032) — Assistent „Messkonzept“ (nicht in der öffentlichen Demo: dort schreibt nichts)
import { openConceptWizard, conceptOffered } from '../components/concept-wizard.js';
import { deleteMeterFlow } from '../components/meter-delete.js';   // v3.14.0 (Onboarding O3) — Zähler samt Daten löschen
import { icon, artIcon, meterGlyph } from '../lib/icons.js';
import { meterTreeHtml } from '../lib/meter-tree.js';   // v3.12.0 (Sichtung S8)
import { rich } from '../lib/rich.js';
import { foldHtml } from '../lib/blocks.js';   // v3.15.0 (Feinschliff fs3, A5-15) — „Mehr dazu“ im einen Aufklapper
import { maxAttr } from '../lib/text-limits.js';   // v3.13.0 (Paket F) — Höchstlängen
import { sessionRole } from '../lib/levels.js';   // v3.15.0 (B-59) — Zähler anlegen nur die Verwaltung
import { MIN_DAY, earlierInput, earlierTank, dayBefore } from '../lib/tank.js';   // v3.14.0 (Tor) — Bestand an einem früheren Tag
// v3.15.0 (B-13) — Schalter „Hinweis bei stehendem Stand“, Vorgabe nach Rolle
import { staleAlertChecked, wireStaleAlert, staleAlertPayload } from '../lib/standing-readings.js';

/** v3.14.0 (Tor) — Fehler des früheren Bestands: Feld und Satz (dieselben Sätze wie im Assistenten) */
const EARLIER_FIELD = { earlierStock: 'earlierStock', earlierDate: 'earlierDate', earlier_not_before: 'earlierDate', earlier_above: 'earlierStock' };
const EARLIER_MESSAGE = { earlierStock: 'setup.tank.earlierStockMissing', earlierDate: 'setup.tank.earlierDateMissing',
  earlier_not_before: 'setup.tank.earlierNotBefore', earlier_above: 'setup.tank.earlierAbove' };

export async function render(container, params, ctx = {}) {
  const utilityKey = params[0];
  const u = await getUtility(utilityKey);
  if (!u) {
    container.innerHTML = `<div class="infobox infobox--fehler">${t('meters.unknown', { key: escapeHtml(utilityKey) })}</div>`;
    return;
  }

  container.setAttribute('data-utility', u.key);
  const meters = await refresh(container, u);
  // v3.7.0 (Paket betrieb) — Zählerwechsel aus dem Posteingang: der Dialog mit
  // Tag, End- und Anfangsstand und neuer Nummer vorbelegt (#/household/meters?art=<u>&replace=<id>&…)
  const q = ctx.query;
  const wanted = q?.get('replace');
  const m = wanted ? (meters || []).find(x => x.id === wanted) : null;
  // v3.9.0 (F1032) — aus der Ersteinrichtung: #/household/meters?art=strom&concept=1 öffnet den Assistenten „Messkonzept“
  if (q?.get('concept') && conceptOffered(u.key)) {
    try { history.replaceState(history.state, '', `#/household/meters?art=${u.key}`); } catch { /* egal */ }
    // v3.15.0 (E29) — übernehmen darf nur die Verwaltung: für Mitglieder öffnet der Link nur die Zählerseite
    if (sessionRole() === 'admin') openConceptWizard().then(done => { if (done && container.isConnected) refresh(container, u); }).catch(() => {});
  }
  // v3.15.0 (F1052) — aus „Erste Schritte“ und von der Startseite (Anschaffungspreis eintragen):
  // #/household/meters?art=pv_erzeugung&edit=<id> öffnet den Zählerdialog wie der Knopf am Zähler; die Adresse verliert
  // `edit` sofort (wie bei replace unten), sonst öffnete jedes Neuladen ihn wieder
  const editId = q?.get('edit');
  if (editId) {
    try { history.replaceState(history.state, '', `#/household/meters?art=${u.key}`); } catch { /* egal */ }
    [...container.querySelectorAll('[data-edit-meter]')].find(b => b.getAttribute('data-edit-meter') === editId)?.click();
  }
  if (m && m.capture !== 'period') {
    // v3.12.0 (M3b) — sofort aus der Adresse, wie beim Messkonzept oben: Sonst führt der Weg aus dem Dialog zurück auf
    // `replace=…`, Abbrechen öffnet ihn gleich wieder und nach × oder Escape öffnet ihn das Neuladen.
    try { history.replaceState(history.state, '', `#/household/meters?art=${u.key}`); } catch { /* egal */ }
    // nicht abwarten: Der Dialog bleibt offen, bis man ihn schließt — die Ansicht ist fertig
    openReplaceDeviceModal(u, m, swapPrefill(q)).then((changed) => {
      if (changed && container.isConnected) refresh(container, u);
    }).catch(() => {});
  }
}

/**
 * v3.12.0 (M3) — Haushalt › Zähler: alle Zähler an einem Ort. Je Verbrauchsart ein Abschnitt mit Baum,
 * Gruppen und allen Knöpfen von bisher; `?art=` zeigt eine Art (auch eine nicht aktive, wie die alte Seite).
 */
export async function renderHouseholdMeters(container, ctx = {}) {
  const q = ctx.query;
  const wanted = q?.get('art') || '';
  const active = await activeUtilities().catch(() => []);
  const head = `<div class="view-header"><div>
      <h1 class="view-header__title">${escapeHtml(t('household.meters.title'))}</h1>
      <div class="view-header__subtitle">${rich('household.meters.subtitle')}</div>
    </div></div>`;
  const filter = `<nav class="section-tabs section-tabs--filter" aria-label="${escapeHtml(t('household.meters.filter'))}">
      <a class="section-tabs__tab${wanted ? '' : ' active'}" href="#/household/meters"${wanted ? '' : ' aria-current="page"'}>${escapeHtml(t('household.meters.all'))}</a>
      ${active.map(u => `<a class="section-tabs__tab${u.key === wanted ? ' active' : ''}" href="#/household/meters?art=${encodeURIComponent(u.key)}"${u.key === wanted ? ' aria-current="page"' : ''} data-utility="${escapeHtml(u.key)}">${artIcon(u, { size: 16 })} ${escapeHtml(u.label)}</a>`).join('')}
    </nav>`;
  // v3.15.0 (Feinschliff fs3, A5-15) — ein Satz, der Rest im Aufklapper „Mehr dazu“, ohne Fachwörter wie „Topologie“,
  // „Elternzähler“ oder „Gerätehistorie“ (bis dahin am Handy elf Zeilen über der Liste)
  const info = `<div class="infobox infobox--info" data-role="meters-info">
      <p>${escapeHtml(t('meters.info.lead'))}</p>
      ${foldHtml({ id: 'meters-info-more', level: 2, title: t('blocks.more'), flat: true, role: 'meters-info-more',
        body: `<p class="small">${escapeHtml(t('meters.info.devices'))}</p><p class="small">${escapeHtml(t('meters.info.sub'))}</p>` })}
    </div>`;
  container.innerHTML = `${head}${filter}${info}<div data-role="household-meters"></div>`;
  const list = container.querySelector('[data-role="household-meters"]');
  const section = (key) => {
    const el = document.createElement('section');
    el.className = 'card household-art';
    el.id = `art-${key}`;
    list.append(el);
    return el;
  };
  if (wanted) return render(section(wanted), [wanted], ctx);
  // v3.13.0 — „Alle“ mit einer Sammelabfrage (GET /api/meters-overview) statt je Art Zähler und Gruppen
  // (bei neun Arten 18 Anfragen); nach einer Änderung lädt der Abschnitt seine Art wieder einzeln. Ohne
  // Antwort wie bisher je Art.
  const ov = await api.metersOverview().catch(() => null);
  const byKey = new Map((ov?.utilities || []).map(x => [x.utility, x]));
  await Promise.all(active.map(async (u) => {
    const el = section(u.key);
    el.setAttribute('data-utility', u.key);
    await refresh(el, u, byKey.get(u.key) || null);
  }));
}

/** Vorbelegung des Zählertauschs aus der Adresse (Zahlen mit Punkt, wie der Server sie schreibt). */
export function swapPrefill(q) {
  const num = (k) => { const v = q?.get(k); return v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v)) ? Number(v) : null; };
  const date = q?.get('date') || '';
  return {
    date: /^\d{4}-\d{2}-\d{2}$/.test(date) ? date : null,
    old: num('old'), new: num('new'),
    serial: (q?.get('serial') || '').slice(0, 64) || null,
    fromInbox: !!q?.get('inbox'),
  };
}

async function refresh(container, u, preloaded = null) {
  container.innerHTML = `<div class="loading">${t('meters.loading')}</div>`;
  let meters, groups;
  try {
    // v3.13.0 — beim ersten Zeichnen unter „Alle“ aus der Sammelabfrage
    [meters, groups] = Array.isArray(preloaded?.meters) && Array.isArray(preloaded?.groups)
      ? [preloaded.meters, preloaded.groups]
      : await Promise.all([
        api.meters(u.key),
        api.meterGroups(u.key),
      ]);
  } catch (e) {
    // v2.11.0 (Review FE-25) — sonst hing die Ansicht nach dem Speichern bei „Lädt…"
    renderError(container, e, () => refresh(container, u));
    return null;
  }

  // C — Übersichtszeile aus den bereits geladenen Daten.
  const activeCount = meters.filter(m => m.active !== false).length;
  const subCount    = meters.filter(m => m.parent_meter_id).length;
  // v2.14.0 — Pluralformen („1 meter“ statt „1 meters“, „1 Gruppe“ statt „1 Gruppe(n)“)
  const summaryLine = meters.length ? [
    tp('meters.summary.meters', meters.length),
    tp('meters.summary.active', activeCount),
    ...(subCount ? [tp('meters.summary.sub', subCount)] : []),
    ...(groups.length ? [tp('meters.summary.groups', groups.length)] : []),
  ].join(' · ') : '';

  // v3.15.0 (B-59) — einen Zähler anlegen nur die Verwaltung, wie der Server (Mitglieder sehen, wer es einrichtet)
  const canAddMeter = sessionRole() === 'admin';
  container.innerHTML = `
    <div data-utility="${u.key}">
      <div class="section-head">
        <h2>${artIcon(u, { size: 24 })} ${t('meters.title', { label: escapeHtml(u.label) })}</h2>
        <div class="section-actions">
          <a class="btn btn--ghost" href="#/utility/${u.key}">${t('meters.toOverview')}</a>
          ${meters.length >= 2 ? `<button type="button" class="btn btn--ghost" data-action="merge-meters">${t('meters.merge')}</button>` : ''}
          ${conceptOffered(u.key) && canAddMeter ? `<button type="button" class="btn btn--ghost" data-action="concept">${escapeHtml(t('concept.title'))}</button>` : ''}
          ${canAddMeter ? `<button type="button" class="btn btn--primary" data-action="new-meter">${t('meters.newMeter')}</button>` : ''}
        </div>
      </div>
      ${canAddMeter ? '' : `<p class="settings-field__hint" data-role="meter-admin-only">${escapeHtml(t('settings.adminOnlyCard'))}</p>`}

      ${renderGroupsBar(groups)}

      ${summaryLine ? `<div class="muted" style="margin:8px 0">${summaryLine}</div>` : ''}

      <div class="meters-list" id="meters-list-${u.key}">
        ${meters.length === 0 ? `<p class="muted">${t('meters.empty')}</p>${canAddMeter ? `<button type="button" class="btn btn--primary" data-action="new-meter">${t('meters.emptyCta')}</button>` : ''}` : ''}
        ${renderMeterTree(meters, groups, u)}
      </div>
    </div>
  `;

  container.querySelectorAll('[data-action="new-meter"]').forEach(btn => {
    btn.addEventListener('click', () => {
      openMeterModal(u, null, meters, groups).then(changed => { if (changed) refresh(container, u); });
    });
  });

  // v3.9.0 (F1032) — Assistent „Messkonzept“: Zähler, Zählwerke, Subzähler und Verträge aus dem Aufbau
  container.querySelector('[data-action="concept"]')?.addEventListener('click', () => {
    openConceptWizard().then(done => { if (done && container.isConnected) refresh(container, u); }).catch(e => toastErr(e.message));
  });

  container.querySelector('[data-action="merge-meters"]')?.addEventListener('click', () => {
    openMergeModal(u, meters, groups).then(changed => { if (changed) refresh(container, u); });
  });

  container.querySelectorAll('[data-delete-group]').forEach(b => {
    b.addEventListener('click', async () => {
      const gid = b.getAttribute('data-delete-group');
      const g = groups.find(x => x.id === gid);
      const ok = await confirmModal({
        title: t('meters.deleteGroup.title'),
        message: t('meters.deleteGroup.message', { name: g?.name ?? gid }),
        confirmLabel: t('meters.deleteGroup.confirm'), danger: true
      });
      if (!ok) return;
      try { await api.deleteMeterGroup(u.key, gid); toastOk(t('meters.deleteGroup.done')); refresh(container, u); }
      catch (e) { toastErr(e.message); }
    });
  });

  container.querySelectorAll('[data-edit-meter]').forEach(b => {
    b.addEventListener('click', async () => {
      const id = b.getAttribute('data-edit-meter');
      const m = meters.find(x => x.id === id);
      const changed = await openMeterModal(u, m, meters, groups);
      if (changed) refresh(container, u);
    });
  });

  container.querySelectorAll('[data-replace-device]').forEach(b => {
    b.addEventListener('click', async () => {
      const id = b.getAttribute('data-replace-device');
      const m = meters.find(x => x.id === id);
      const changed = await openReplaceDeviceModal(u, m);
      if (changed) refresh(container, u);
    });
  });

  container.querySelectorAll('[data-import-readings]').forEach(b => {
    b.addEventListener('click', async () => {
      const id = b.getAttribute('data-import-readings');
      const m = meters.find(x => x.id === id);
      const changed = await openImportReadingsModal(u, m);
      if (changed) refresh(container, u);
    });
  });

  // v3.1.0 (H8, MKT-19) — Zeitreihe aus einem Portal
  container.querySelectorAll('[data-import-series]').forEach(b => {
    b.addEventListener('click', async () => {
      const m = meters.find(x => x.id === b.getAttribute('data-import-series'));
      if (m && await openImportSeriesModal(u, m)) refresh(container, u);
    });
  });

  container.querySelectorAll('[data-delete-meter]').forEach(b => {
    b.addEventListener('click', async () => {
      const id = b.getAttribute('data-delete-meter');
      const m = meters.find(x => x.id === id);
      // v3.14.0 (Onboarding O3, Bruchstelle 2) — erst fragen, was dranhängt; mit Daten: samt Daten löschen (Snapshot davor)
      await deleteMeterFlow(u, m || { id }, { onDone: () => refresh(container, u) });
    });
  });
  wireDossiers(container);   // v3.7.0 (Paket betrieb) — Akte je Zähler
  return meters;
}

// ───── Gruppen-Übersicht + Topologie-Baum ───────────────────────────

function renderGroupsBar(groups) {
  if (!groups || groups.length === 0) return '';
  return `
    <div class="infobox infobox--neutral infobox--zeile">
      <strong>${t('meters.groupsBar.label')}</strong>
      ${groups.map(g => `
        <span class="tag tag--util" style="display:inline-flex;align-items:center;gap:6px">
          ${escapeHtml(g.name)}
          <button type="button" class="btn btn--sm btn--ghost" style="padding:0 6px" title="${t('meters.groupsBar.dissolveTitle')}" aria-label="${t('meters.groupsBar.dissolveTitle')}" data-delete-group="${escapeHtml(g.id)}">${icon('kreuz')}</button>
        </span>
      `).join('')}
    </div>
  `;
}

// Sortiert: Elternzähler/Top-Level zuerst, ihre Subzähler direkt darunter
// (eingerückt). Subzähler ohne auffindbaren Elternzähler werden als
// Top-Level behandelt (defensiv).
function renderMeterTree(meters, groups, u) {
  // v3.12.0 (Sichtung S8) — eingerückt unter dem Hauptzähler, mit Linie (lib/meter-tree.js, M3 übernimmt den Baustein)
  return meterTreeHtml(meters, (m, depth) => renderMeterCard(m, u, groups, depth > 0));
}

function groupName(groups, id) {
  return (groups || []).find(g => g.id === id)?.name ?? null;
}

function renderMeterCard(meter, u, groups, isSub) {
  const devices = meter.devices || [];
  const gName = meter.meter_group_id ? groupName(groups, meter.meter_group_id) : null;
  return `
    <div class="meter-card${isSub ? ' meter-card--sub' : ''}" data-utility="${u.key}">
      <div class="meter-card__icon">${meterGlyph(meter, u, { size: 24 })}</div>
      <div class="meter-card__main">
        <div class="meter-card__name">
          ${escapeHtml(meter.name)}
          ${meter.active ? '' : `<span class="tag tag--warning">${t('meters.card.inactive')}</span>`}
          ${isSub ? `<span class="tag">${t('meters.card.sub')}</span>` : ''}
          ${gName ? `<span class="tag tag--util">${t('meters.card.group', { name: escapeHtml(gName) })}</span>` : ''}
          ${meter.capture === 'period' ? `<span class="tag">${t('meters.card.periodTag')}</span>` : ''}
          ${meter.obis ? `<span class="tag" data-role="obis-tag">${escapeHtml(t('meters.card.obis', { obis: meter.obis }))}</span>` : ''}
          ${meter.cascade_meter_id ? `<span class="tag" data-role="cascade-tag">${escapeHtml(t('meters.card.cascade'))}</span>` : ''}
          ${roleOf(u, meter) && roleOf(u, meter) !== u.meter_roles[0] ? `<span class="tag">${escapeHtml(t(`meters.roles.${u.key}.${roleOf(u, meter)}`))}</span>` : ''}
          ${chipHtml(meter)}
        </div>
        <div class="meter-card__meta">
          ${tp('meters.card.devices', devices.length)}
          ${meter.notes ? ' · ' + escapeHtml(meter.notes) : ''}
        </div>
        <ul class="device-list">
          ${devices.map((d, i) => `
            <li class="${d.removed_on ? 'closed' : 'open'}">
              ${t('meters.card.deviceLine', { n: i + 1 })}${d.serial ? ' · ' + t('meters.card.serial', { serial: escapeHtml(d.serial) }) : ''}
              · ${fmt.date(d.installed_on)} ${d.removed_on ? '→ ' + fmt.date(d.removed_on) : t('meters.card.active')}
              · ${t('meters.card.start', { value: fmt.num(d.initial_counter, 2), unit: u.unit })}
              ${d.final_counter != null ? ' · ' + t('meters.card.end', { value: fmt.num(d.final_counter, 2), unit: u.unit }) : ''}
              ${d.digits ? ' · ' + t('meters.card.digits', { n: Number(d.digits) }) : ''}
              ${d.reason ? ' · ' + escapeHtml(d.reason) : ''}
            </li>
          `).join('')}
        </ul>
        ${dossierHtml({ utility: u.key, meterId: meter.id })}
      </div>
      <div class="row-actions meter-card__aktionen">
        ${meter.capture === 'period' ? '' : `<button class="btn btn--sm" data-replace-device="${escapeHtml(meter.id)}">${t('meters.card.replace')}</button>`}
        <button class="btn btn--sm" data-import-readings="${escapeHtml(meter.id)}">${t('meters.card.csvImport')}</button>
        ${u.reading_kind === 'delivery' ? '' : `<button class="btn btn--sm btn--ghost" data-min-level="expert" data-import-series="${escapeHtml(meter.id)}">${t('import.series.button')}</button>`}
        <button class="btn btn--sm btn--ghost" data-edit-meter="${escapeHtml(meter.id)}">${t('meters.card.edit')}</button>
        <button class="btn btn--sm btn--danger btn--quiet" data-delete-meter="${escapeHtml(meter.id)}">${t('meters.card.delete')}</button>
      </div>
    </div>
  `;
}

// v3.1.0 (H3, B9) — Rolle eines Zählers wie Utilities::roleOf (strom: heat_source = heat_pump)
function roleOf(u, meter) {
  const roles = Array.isArray(u.meter_roles) ? u.meter_roles : [];
  if (!roles.length) return null;
  const r = meter?.role ?? (u.key === 'strom' && meter?.heat_source ? 'heat_pump' : null);
  return roles.includes(r) ? r : roles[0];
}

// v3.9.0 (F1032) — Vorschläge für das Zählwerk (OBIS-Kennzahl) je Verbrauchsart: Kennzahl und Katalogschlüssel
export function obisOptions(u) {
  if (u?.key === 'strom') return [['1.8.0', 'meters.obis.import'], ['1.8.1', 'meters.obis.importHt'], ['1.8.2', 'meters.obis.importNt']];
  if (u?.key === 'pv_einspeisung') return [['2.8.0', 'meters.obis.export'], ['2.8.1', 'meters.obis.exportHt'], ['2.8.2', 'meters.obis.exportNt']];
  return [];
}

// ───── New / Edit meter ─────────────────────────────────────────────
async function openMeterModal(u, existing, allMeters = [], groups = []) {
  // Mögliche Elternzähler: alle anderen Zähler, die selbst KEIN Subzähler
  // sind (max. 1 Ebene) und nicht der bearbeitete Zähler selbst.
  const parentOptions = (allMeters || []).filter(m =>
    m.id !== existing?.id && !m.parent_meter_id
  );
  const curParent = existing?.parent_meter_id || '';
  const curGroup  = existing?.meter_group_id || '';
  // v2.1.1 — Fix #18: Delivery-Utilities (Heizöl/Pellets) verlangen beim
  // Anlegen eine Tank-Kapazität (> 0) und einen Anfangsbestand — sonst wirft
  // MeterService::create() errors.meter.capacityRequired. Diese Felder fehlten
  // bisher im Formular, daher ließ sich gar kein Tank anlegen (#18).
  const isDelivery = u.reading_kind === 'delivery';
  const volUnit = u.volume_unit || u.unit || '';
  // v2.6.0 — Stellen des Zählwerks am eingebauten Gerät (Überlauf-Erkennung)
  const activeDigits = (existing?.devices || []).find(d => !d.removed_on)?.digits ?? '';
  // v3.7.0 — Personen für „Zuständig“ (auch ohne Anmeldung, etwa im Beispielhaushalt)
  const people = await api.people().catch(() => []);
  // v3.9.0 (#38) — Standard-Heizgrenze für den Platzhalter des eigenen Felds
  const defaultHddBase = u.hgt_relevant ? Number((await getSettings().catch(() => null))?.hdd_base_temp ?? 15) : null;
  // v3.14.0 (Tor) — „heute“ für den Bestand an einem früheren Tag: der Tag des Servers wie im Assistenten (sonst des Geräts)
  const today = isDelivery && !existing ? ((await getSettings().catch(() => null))?.household_state?.today || todayIso()) : todayIso();
  return new Promise(resolve => {
    // v3.4.0 (N1021) — ein Raster wie im Vertrag. Rolle und Erfassung
    // bestimmen den Zähler und stehen jetzt oben (bis v3.3 hinter Notizen
    // und Zäsuren); Gerät, Aufbau, Marktlokation, Anlage, Zäsuren je als
    // Gruppe, Notizen und „Aktiv" am Ende.
    const hasRoles = Array.isArray(u.meter_roles) && u.meter_roles.length > 0;
    const body = `
      <form id="meter-form">
        <fieldset class="fgroup" data-section="meter">
          <legend>${t('meters.modal.section.meter')}</legend>
          <div class="fgrid">
            <div class="field field--l">
              <label>${t('meters.modal.name')}</label>
              <input class="input input--text" name="name" required ${maxAttr('meters', 'name')} value="${escapeHtml(existing?.name || '')}" placeholder="${t('meters.modal.namePlaceholder')}">
            </div>
            <div class="field field--s">
              <label>${t('meters.modal.icon')}</label>
              <input class="input input--text" name="icon" value="${escapeHtml(existing?.icon || u.icon)}">
            </div>
            ${hasRoles ? `
            <div class="field">
              <label for="mf-role">${t('meters.modal.role')}</label>
              <select class="input" id="mf-role" name="role" aria-describedby="mf-role-hint">
                ${u.meter_roles.map(r => `<option value="${r}" ${r === roleOf(u, existing) ? 'selected' : ''}>${escapeHtml(t(`meters.roles.${u.key}.${r}`))}</option>`).join('')}
              </select>
              <span class="settings-field__hint" id="mf-role-hint">${t(`meters.modal.roleHint.${u.key}`)}</span>
            </div>` : ''}
            ${isDelivery ? '' : `
            <div class="field">
              <label for="mf-capture">${t('meters.modal.capture')}</label>
              <select class="input" id="mf-capture" name="capture" aria-describedby="mf-capture-hint">
                <option value="counter" ${existing?.capture === 'period' ? '' : 'selected'}>${t('meters.capture.counter')}</option>
                <option value="period" ${existing?.capture === 'period' ? 'selected' : ''}>${t('meters.capture.period')}</option>
              </select>
              <span class="settings-field__hint" id="mf-capture-hint">${t('meters.modal.captureHint')}</span>
            </div>`}
            ${isDelivery ? '' : `
            <!-- v3.15.0 (B-13) — Hinweis „Stand aus Home Assistant steht“: Vorgabe nach Rolle, hier je Zähler; ab Erfahren
                 wie die Schwelle (E26), die Vorgabe nach Rolle gilt auf jeder Stufe. v3.15.0 (#104, E75 F1) — eine Einstellung
                 der Anbindung: nach dem Schalter „Technik und Anbindungen“, nicht nach der Stufe -->
            <div class="field field--full" data-role="stale-alert" data-tech>
              <label class="check"><input type="checkbox" name="stale_alert" id="mf-stale-alert" aria-describedby="mf-stale-alert-hint"
                ${staleAlertChecked(u, existing, hasRoles ? roleOf(u, existing) : null) ? 'checked' : ''}> ${t('meters.modal.staleAlert')}</label>
              <span class="settings-field__hint" id="mf-stale-alert-hint">${t('meters.modal.staleAlertHint')}</span>
            </div>`}
            ${personSelectHtml({ id: 'mf-assignee', record: existing, people, hintKey: 'assignee.hintMeter' })}
          </div>
        </fieldset>
        ${isDelivery ? `
        <fieldset class="fgroup" data-section="tank">
          <legend>${t('meters.modal.section.tank')}</legend>
          <div class="fgrid">
            <div class="field field--s">
              <label>${t('meters.modal.capacity', { unit: volUnit })}</label>
              <input class="input" name="capacity" type="text" inputmode="decimal" autocomplete="off" required value="${escapeHtml(formatForInput(existing?.capacity))}">
            </div>
            <div class="field field--s">
              <label>${t('meters.modal.initialStock', { unit: volUnit })}</label>
              <input class="input" name="initial_stock" type="text" inputmode="decimal" autocomplete="off" required value="${escapeHtml(formatForInput(existing?.initial_stock))}">
            </div>
            <div class="field field--s">
              <label for="mf-initial-price">${t('meters.modal.initialStockPrice', { unit: volUnit })}</label>
              <input class="input" id="mf-initial-price" name="initial_stock_price_ct" type="text" inputmode="decimal" autocomplete="off"
                     value="${escapeHtml(formatForInput(existing?.initial_stock_price_ct))}" aria-describedby="mf-initial-price-hint">
              <small class="settings-field__hint" id="mf-initial-price-hint">${t('meters.modal.initialStockPriceHint')}</small>
            </div>
          </div>
          ${existing ? '' : `
          <div class="fgrid" data-role="tank-earlier">
            <div class="field field--s">
              <label for="mf-earlier-stock">${t('setup.tank.earlierStock', { unit: volUnit })}</label>
              <input class="input" id="mf-earlier-stock" name="earlier_stock" type="text" inputmode="decimal" autocomplete="off" aria-describedby="mf-earlier-stock-msg mf-earlier-hint">
              <div class="field-error" id="mf-earlier-stock-msg" role="alert" hidden></div>
            </div>
            <div class="field field--s">
              <label for="mf-earlier-date">${t('setup.tank.earlierDate')}</label>
              <input class="input" id="mf-earlier-date" name="earlier_date" type="date" min="${MIN_DAY}" max="${escapeHtml(dayBefore(today))}" aria-describedby="mf-earlier-date-msg mf-earlier-hint">
              <div class="field-error" id="mf-earlier-date-msg" role="alert" hidden></div>
            </div>
          </div>
          <small class="settings-field__hint" id="mf-earlier-hint" data-role="tank-earlier-hint">${rich('setup.tank.earlierHint')}</small>`}
        </fieldset>` : ''}
        ${existing && isDelivery ? '' : `
        <fieldset class="fgroup" data-section="device">
          <legend>${t('meters.modal.section.device')}</legend>
          <div class="fgrid">
            ${existing ? '' : `
            <div class="field field--s">
              <label>${t('meters.modal.deviceSerial')}</label>
              <input class="input" name="device_serial" type="text" ${maxAttr('meters', 'devices.serial')}>
            </div>
            <div class="field field--s">
              <label>${t('meters.modal.installedOn')}</label>
              <input class="input" name="installed_on" type="date" value="${todayIso()}">
            </div>
            ${isDelivery ? '' : `
            <div class="field field--s">
              <label>${t('meters.modal.initialCounter', { unit: u.unit })}</label>
              <input class="input" name="initial_counter" type="text" inputmode="decimal" autocomplete="off" value="${escapeHtml(formatForInput(0))}">
            </div>`}`}
            ${isDelivery ? '' : `
            <div class="field field--l field--new">
              <label for="mf-digits">${t('meters.modal.digits')}</label>
              <input class="input input--short" id="mf-digits" name="digits" type="text" inputmode="numeric" autocomplete="off" maxlength="2"
                     value="${escapeHtml(String(activeDigits))}" aria-describedby="mf-digits-hint">
              <small class="settings-field__hint" id="mf-digits-hint">${t('meters.modal.digitsHint')}</small>
            </div>`}
          </div>
        </fieldset>`}
        <fieldset class="fgroup" data-section="topology">
          <legend>${t('meters.modal.section.topology')}</legend>
          <div class="fgrid">
            <div class="field">
              <label>${t('meters.modal.parent')}</label>
              <select class="input" name="parent_meter_id">
                <option value="">${t('meters.modal.parentNone')}</option>
                ${parentOptions.map(m => `<option value="${escapeHtml(m.id)}" ${m.id === curParent ? 'selected' : ''}>${escapeHtml(m.name)}</option>`).join('')}
              </select>
              <small class="settings-field__hint">${t('meters.modal.parentHint')}</small>
            </div>
            ${isDelivery ? '' : `
            <!-- v3.9.0 (F1032, #40) — Zählwerk als OBIS-Kennzahl (HT/NT, Bezug/Einspeisung) -->
            <div class="field field--s">
              <label for="mf-obis">${t('meters.modal.obis')}</label>
              <input class="input" id="mf-obis" name="obis" type="text" autocomplete="off" maxlength="24" list="mf-obis-list"
                     value="${escapeHtml(existing?.obis || '')}" aria-describedby="mf-obis-hint" placeholder="${escapeHtml(obisOptions(u)[0]?.[0] || '')}">
              <datalist id="mf-obis-list">${obisOptions(u).map(([code, key]) => `<option value="${code}">${escapeHtml(code + ' · ' + t(key))}</option>`).join('')}</datalist>
              <small class="settings-field__hint" id="mf-obis-hint">${t('meters.modal.obisHint')}</small>
            </div>`}
            <div class="field" data-min-level="expert">
              <label>${t('meters.modal.group')}</label>
              <select class="input" name="meter_group_id">
                <option value="">${t('meters.modal.groupNone')}</option>
                ${(groups || []).map(g => `<option value="${escapeHtml(g.id)}" ${g.id === curGroup ? 'selected' : ''}>${escapeHtml(g.name)}</option>`).join('')}
              </select>
            </div>
          </div>
        </fieldset>
        ${isDelivery ? '' : `
        <!-- v3.1.0 (H5, MKT-24) — für den Lieferantenwechsel -->
        <fieldset class="fgroup" data-section="market">
          <legend>${t('meters.modal.section.market')}</legend>
          <div class="fgrid">
            <div class="field">
              <label for="mf-malo">${t('meters.modal.malo')}</label>
              <input class="input" id="mf-malo" name="malo_id" type="text" inputmode="numeric" autocomplete="off" maxlength="11" value="${escapeHtml(existing?.malo_id || '')}" aria-describedby="mf-malo-hint">
            </div>
            <div class="field">
              <label for="mf-melo">${t('meters.modal.melo')}</label>
              <input class="input" id="mf-melo" name="melo_id" type="text" autocomplete="off" maxlength="33" value="${escapeHtml(existing?.melo_id || '')}" aria-describedby="mf-malo-hint">
            </div>
          </div>
          <p class="fgroup__hint" id="mf-malo-hint">${t('meters.modal.maloHint')}</p>
        </fieldset>`}
        ${u.key === 'strom' ? `
        <!-- v3.11.0 (Paket rechnung) — Messeinrichtung und Messstellenbetreiber: Obergrenze des Messentgelts (A6) -->
        <fieldset class="fgroup" data-role="metering">
          <legend>${t('meters.metering.title')}</legend>
          <div class="fgrid">
            <div class="field">
              <label for="mf-metering-device">${t('meters.metering.device')}</label>
              <select class="input" id="mf-metering-device" name="metering_device">
                ${['', 'conventional', 'mme', 'imsys'].map(v => `<option value="${v}" ${(existing?.metering_device || '') === v ? 'selected' : ''}>${escapeHtml(t('meters.metering.' + (v || 'unknown')))}</option>`).join('')}
              </select>
            </div>
            <div class="field">
              <label for="mf-msb">${t('meters.metering.operator')}</label>
              <select class="input" id="mf-msb" name="msb_basic">
                ${[['', 'unknown'], ['1', 'basic'], ['0', 'competitive']].map(([v, k]) => `<option value="${v}" ${(existing?.msb_basic === true ? '1' : existing?.msb_basic === false ? '0' : '') === v ? 'selected' : ''}>${escapeHtml(t('meters.metering.' + k))}</option>`).join('')}
              </select>
            </div>
          </div>
          <p class="fgroup__hint">${t('meters.metering.hint')}</p>
        </fieldset>` : ''}
        ${u.key === 'pv_einspeisung' ? `
        <!-- v3.11.0 (Paket rechnung) — Leistung der Anlage: Fallgruppe beim Messentgelt (A6) -->
        <fieldset class="fgroup" data-role="pv-kw">
          <legend>${t('meters.metering.title')}</legend>
          <div class="fgrid">
            <div class="field field--s">
              <label for="mf-pv-kw">${t('meters.pvKw.label')}</label>
              <input class="input" id="mf-pv-kw" name="pv_kw" type="text" inputmode="decimal" autocomplete="off" value="${escapeHtml(formatForInput(existing?.pv_kw))}" aria-describedby="mf-pv-kw-hint">
              <small class="settings-field__hint" id="mf-pv-kw-hint">${t('meters.pvKw.hint')}</small>
            </div>
          </div>
        </fieldset>` : ''}
        ${u.key === 'pv_erzeugung' ? `
        <!-- v3.1.0 (H7, CALC-29) — Balkonkraftwerk, Amortisation, Speicher
             v3.7.0 — ab Erfahren (bis v3.6 Experte), wie Speicher und Amortisation in der Verbrauchsansicht -->
        <fieldset class="fgroup" data-role="pv-plant" data-min-level="advanced"><legend data-role="pv-plant-title">${pvPlantTexts(!!existing?.plug_in).title}</legend>
          <div class="fgrid">
            <div class="field field--full">
              <label class="check"><input type="checkbox" name="plug_in" ${existing?.plug_in ? 'checked' : ''}> ${t('meters.pv.plugIn')}</label>
              <span class="settings-field__hint">${t('meters.pv.plugInHint')}</span>
            </div>
            <div class="field field--s"><label for="mf-invest" data-role="pv-plant-investment">${pvPlantTexts(!!existing?.plug_in).investment}</label>
              <input class="input" id="mf-invest" name="investment_eur" type="text" inputmode="decimal" autocomplete="off" value="${escapeHtml(formatForInput(existing?.investment_eur))}"></div>
            <div class="field field--s"><label for="mf-comm">${t('meters.pv.commissionedOn')}</label>
              <input class="input" id="mf-comm" name="commissioned_on" type="date" value="${escapeHtml(existing?.commissioned_on || '')}"></div>
            <!-- v3.15.0 (F1052) — die Speicherkapazität bleibt ab Erfahren, auch wenn der Abschnitt beim Balkonkraftwerk für alle steht -->
            <div class="field field--s" data-min-level="advanced"><label for="mf-batcap">${t('meters.pv.batteryCapacity')}</label>
              <input class="input" id="mf-batcap" name="battery_capacity_kwh" type="text" inputmode="decimal" autocomplete="off" value="${escapeHtml(formatForInput(existing?.battery_capacity_kwh))}"></div>
          </div>
          <p class="fgroup__hint" data-role="pv-plant-hint">${pvPlantTexts(!!existing?.plug_in).hint}</p>
        </fieldset>` : ''}
        ${u.key === 'waerme' ? `
        <!-- v3.1.0 (H7, MKT-18) — Stromzähler der Wärmepumpe für die Jahresarbeitszahl
             v3.7.0 — ab Erfahren (bis v3.6 Experte), wie die Jahresarbeitszahl selbst -->
        <fieldset class="fgroup" data-role="hp-link" data-min-level="advanced"><legend>${t('meters.heatPumpLink.title')}</legend>
          <div data-role="hp-list" class="check-grid muted small">${t('meters.heatPumpLink.loading')}</div>
          <p class="fgroup__hint">${t('meters.heatPumpLink.hint')}</p>
        </fieldset>` : ''}
        ${u.key === 'pv_einspeisung' ? `
        <!-- v3.10.0 (#40) — Einspeise-Zählwerk eines Zählers hinter dem Netzanschluss (Kaskade) -->
        <fieldset class="fgroup" data-role="cascade-link" data-min-level="advanced"><legend>${t('meters.cascade.title')}</legend>
          <div class="fgrid">
            <div class="field">
              <label for="mf-cascade">${t('meters.cascade.label')}</label>
              <select class="input" id="mf-cascade" aria-describedby="mf-cascade-hint" disabled>
                <option value="">${t('meters.cascade.none')}</option>
              </select>
            </div>
          </div>
          <p class="fgroup__hint" id="mf-cascade-hint">${t('meters.cascade.hint')}</p>
        </fieldset>` : ''}
        ${heatLimitFieldsetHtml(u, existing, defaultHddBase)}
        <fieldset class="fgroup" data-section="baseline" data-min-level="expert">
          <legend>${t('meters.baseline.title')}</legend>
          <p class="fgroup__hint">${t('meters.baseline.hint')}</p>
          <div id="bl-list" class="fgroup__list"></div>
          <div class="fgrid">
            <div class="field field--s">
              <label for="bl-date">${t('meters.baseline.date')}</label>
              <input class="input" id="bl-date" type="date">
            </div>
            <div class="field field--s">
              <label for="bl-label">${t('meters.baseline.label')}</label>
              <input class="input input--text" id="bl-label" type="text"
                     ${maxAttr('meters', 'baseline_events.label')} placeholder="${t('meters.baseline.labelPlaceholder')}">
            </div>
            <div class="field field--s">
              <button type="button" class="btn btn--ghost" id="bl-add">${t('meters.baseline.add')}</button>
            </div>
          </div>
        </fieldset>
        <div class="fgrid">
          <div class="field field--full">
            <label>${t('meters.modal.notes')}</label>
            <textarea class="input input--text" name="notes" ${maxAttr('meters', 'notes')} data-counter>${escapeHtml(existing?.notes || '')}</textarea>
          </div>
          ${existing ? `
          <div class="field field--full">
            <label class="check"><input type="checkbox" name="active" ${existing.active ? 'checked' : ''}> ${t('meters.modal.active')}</label>
            <span class="settings-field__hint">${t('meters.modal.activeHint')}</span>
          </div>` : ''}
        </div>
      </form>
    `;
    openModal({
      title: existing ? t('meters.modal.titleEdit') : t('meters.modal.titleNew'),
      body,
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
        <button type="button" class="btn btn--primary" data-act="save">${t('meters.modal.save')}</button>
      `,
      onMount({ modalEl, close }) {
        associateFieldLabels(modalEl);
        modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => { close(false); resolve(false); });
        // v3.14.0 (Tor) — Bestand an einem früheren Tag: dann beginnt der Tank an diesem Tag; das Einbaudatum zeigt ihn und
        // ist nicht mehr frei (sonst trüge das Formular zwei Anfänge). Leer: wieder frei, wie vorher.
        const earlierDate = modalEl.querySelector('#mf-earlier-date');
        const installedOn = modalEl.querySelector('#meter-form [name="installed_on"]');
        if (earlierDate && installedOn) {
          let own = installedOn.value;
          const sync = () => {
            const d = earlierDate.value.trim();
            if (d && !installedOn.disabled) own = installedOn.value;
            installedOn.disabled = !!d;
            installedOn.value = d || own;
          };
          earlierDate.addEventListener('input', sync);
          earlierDate.addEventListener('change', sync);
        }
        // ── F1011: Zäsuren verwalten ────────────────────────────────────
        // Die Liste wird lokal gehalten und beim Speichern als Ganzes
        // mitgeschickt — Anlegen, Bearbeiten und Löschen laufen damit über
        // denselben Pfad, und der MeterService validiert einmal zentral.
        let baselineEvents = (existing?.baseline_events || []).map(e => ({
          date: String(e.date || ''), label: String(e.label || ''),
        }));
        const blListEl = modalEl.querySelector('#bl-list');

        function drawBaseline() {
          if (!blListEl) return;
          if (!baselineEvents.length) {
            blListEl.innerHTML = `<p class="muted">${t('meters.baseline.none')}</p>`;
            return;
          }
          const today = todayIso();
          const sorted = [...baselineEvents].sort((a, b) => a.date.localeCompare(b.date));
          // Wirksam ist das späteste Ereignis, das nicht in der Zukunft liegt —
          // dieselbe Regel wie MeterService::activeBaselineEvent().
          const activeDate = sorted.filter(e => e.date <= today).at(-1)?.date;
          blListEl.innerHTML = `<ul style="list-style:none; padding:0; margin:0">${sorted.map(e => `
            <li style="padding:4px 0">
              <strong>${fmt.date(e.date)}</strong>
              ${e.label ? ' · ' + escapeHtml(e.label) : ''}
              ${e.date === activeDate
                ? ` <span class="badge badge--success">${t('meters.baseline.active')}</span>`
                : (e.date > today ? ` <span class="badge">${t('meters.baseline.future')}</span>` : '')}
              <button type="button" class="btn btn--ghost btn--sm" data-bl-del="${escapeHtml(e.date)}">
                ${t('meters.baseline.remove')}
              </button>
            </li>`).join('')}</ul>`;
        }

        blListEl?.addEventListener('click', ev => {
          const d = ev.target.closest('[data-bl-del]')?.getAttribute('data-bl-del');
          if (!d) return;
          baselineEvents = baselineEvents.filter(e => e.date !== d);
          drawBaseline();
        });

        modalEl.querySelector('#bl-add')?.addEventListener('click', () => {
          const d = modalEl.querySelector('#bl-date')?.value || '';
          const l = modalEl.querySelector('#bl-label')?.value || '';
          if (!d) { toastErr(t('meters.baseline.dateRequired')); return; }
          if (baselineEvents.some(e => e.date === d)) {
            toastErr(t('errors.meter.duplicateBaselineDate', { date: d }));
            return;
          }
          baselineEvents.push({ date: d, label: l.trim() });
          modalEl.querySelector('#bl-date').value = '';
          modalEl.querySelector('#bl-label').value = '';
          drawBaseline();
        });

        drawBaseline();
        wireHeatLimitField(modalEl, u, existing);   // v3.9.0 (#38)
        wireStaleAlert(modalEl.querySelector('#meter-form'), u, existing);   // v3.15.0 (B-13) — folgt der Rolle, bis angefasst
        wirePvPlant(modalEl, existing);   // v3.15.0 (F1052) — Bezeichnungen und Sichtbarkeit beim Balkonkraftwerk

        // v3.1.0 (H7) — Wärmezähler: Stromzähler mit der Rolle Wärmepumpe zur Auswahl
        const hpList = modalEl.querySelector('[data-role="hp-list"]');
        if (hpList) {
          api.meters('strom').then(list => {
            const pumps = list.filter(m => m.role === 'heat_pump' || m.heat_source);
            const linked = new Set(existing?.heat_pump_meter_ids || []);
            hpList.innerHTML = pumps.length
              ? pumps.map(m => `<label class="check"><input type="checkbox" data-hp-meter="${escapeHtml(m.id)}" ${linked.has(m.id) ? 'checked' : ''}> ${escapeHtml(m.name)}</label>`).join('')
              : escapeHtml(t('meters.heatPumpLink.none'));
          }).catch(() => { hpList.textContent = t('meters.heatPumpLink.none'); });
        }
        // v3.10.0 (#40) — Einspeisung: die Stromzähler hinter einem anderen (Zählwerke von Z2) zur Auswahl
        const cascadeSel = modalEl.querySelector('#mf-cascade');
        if (cascadeSel) {
          api.meters('strom').then(list => {
            const cur = existing?.cascade_meter_id || '';
            cascadeSel.insertAdjacentHTML('beforeend', list.filter(m => m.parent_meter_id)
              .map(m => `<option value="${escapeHtml(m.id)}" ${m.id === cur ? 'selected' : ''}>${escapeHtml(m.name)}</option>`).join(''));
            cascadeSel.disabled = false;
          }).catch(() => {});
        }
        // Felder der PV-Anlage und der Wärmepumpe (nur, wo es sie gibt)
        const energyFields = (f) => {
          const out = {};
          if (u.key === 'pv_erzeugung') {
            out.plug_in = !!f.plug_in?.checked;
            for (const k of ['investment_eur', 'battery_capacity_kwh']) {
              const raw = f[k]?.value.trim() ?? '';
              out[k] = raw === '' ? null : parseDecimal(raw);
              if (raw !== '' && out[k] == null) throw new Error(t('common.invalidNumber', { example: formatForInput(1234.5) }));
            }
            out.commissioned_on = f.commissioned_on?.value || null;
          }
          if (u.key === 'waerme' && hpList) {
            out.heat_pump_meter_ids = [...modalEl.querySelectorAll('[data-hp-meter]:checked')].map(b => b.getAttribute('data-hp-meter'));
          }
          // v3.10.0 (#40) — nur, wenn die Liste geladen ist (sonst bliebe die Verbindung still weg); leer entfernt sie
          if (cascadeSel && !cascadeSel.disabled) out.cascade_meter_id = cascadeSel.value || null;
          // v3.11.0 (Paket rechnung) — Messstellenbetrieb (Strom) und Leistung der Anlage (Einspeisung); leer entfernt
          const dev = f.querySelector('[name="metering_device"]'), msb = f.querySelector('[name="msb_basic"]'), kw = f.querySelector('[name="pv_kw"]');
          if (dev && msb) {
            out.metering_device = dev.value || null;
            out.msb_basic = msb.value === '' ? null : msb.value === '1';
          }
          if (kw) {
            const raw = kw.value.trim();
            out.pv_kw = raw === '' ? null : parseDecimal(raw);
            if (raw !== '' && !(out.pv_kw > 0)) throw new Error(t('common.invalidNumber', { example: formatForInput(9.8) }));
          }
          return out;
        };

        const saveBtn = modalEl.querySelector('[data-act="save"]');
        saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
          const f = modalEl.querySelector('#meter-form');
          // D (v2.1.4) — Tank-Kapazität sofort clientseitig prüfen statt erst den
          // Backend-Fehler abzuwarten (gleiche lokalisierte Meldung).
          // v2.5.3 — Zahlen mit Komma oder Punkt; leer ist leer, nicht 0.
          const capacity     = isDelivery ? parseDecimal(f.capacity.value) : null;
          const initialStock = isDelivery ? parseDecimal(f.initial_stock.value) : null;
          if (isDelivery && !(capacity > 0)) {
            toastErr(t('errors.meter.capacityRequired', { label: u.label }));
            return;
          }
          if (isDelivery && (initialStock == null || initialStock < 0)) {
            toastErr(t('common.invalidNumber', { example: formatForInput(1234.5) }));
            return;
          }
          // v3.14.0 (Tor) — Bestand an einem früheren Tag (neuer Tank, freiwillig): geprüft wie im Assistenten, Fehler am Feld
          const early = isDelivery && !existing && f.earlier_stock
            ? earlierInput({ stock: f.earlier_stock.value, date: f.earlier_date.value }, { capacity, today }) : { earlier: null, code: null };
          for (const [k, el] of [['earlierStock', f.earlier_stock], ['earlierDate', f.earlier_date]]) {
            if (!el) continue;
            const mine = early.code && EARLIER_FIELD[early.code] === k ? t(EARLIER_MESSAGE[early.code]) : null;
            showFieldError(el, modalEl.querySelector(`#${el.id}-msg`), mine);
          }
          if (early.code) {
            toastErr(t(EARLIER_MESSAGE[early.code]));
            return;
          }
          // v2.10.0 — Preis des Anfangsbestands: leer bleibt leer (= Preis der ersten Lieferung)
          const initialPriceRaw = isDelivery ? String(f.initial_stock_price_ct?.value ?? '').trim() : '';
          const initialPrice = initialPriceRaw === '' ? null : parseDecimal(initialPriceRaw);
          if (initialPriceRaw !== '' && (initialPrice == null || initialPrice < 0)) {
            toastErr(t('common.invalidNumber', { example: formatForInput(98.5) }));
            return;
          }
          const initialCounterRaw = !isDelivery && f.initial_counter ? String(f.initial_counter.value).trim() : '';
          const initialCounter = initialCounterRaw === '' ? 0 : parseDecimal(initialCounterRaw);
          if (!isDelivery && f.initial_counter && (initialCounter == null || initialCounter < 0)) {
            toastErr(t('common.invalidNumber', { example: formatForInput(1234.5) }));
            return;
          }
          // v2.6.0 — Stellen des Zählwerks: leer oder 3–12
          const digitsRaw = !isDelivery ? String(f.digits?.value ?? '').trim() : '';
          if (digitsRaw !== '' && !(/^\d{1,2}$/.test(digitsRaw) && +digitsRaw >= 3 && +digitsRaw <= 12)) {
            toastErr(t('errors.meter.digitsInvalid', { value: digitsRaw }));
            return;
          }
          try {
            if (existing) {
              const payload = {
                name:   f.name.value,
                icon:   f.icon.value,
                notes:  f.notes.value,
                active: f.active.checked,
                ...(f.role ? { role: f.role.value } : {}),         // v3.1.0 (B9; strom: heat_pump = Heizstrom)
                ...(f.malo_id ? { malo_id: f.malo_id.value, melo_id: f.melo_id.value } : {}),   // v3.1.0 (MKT-24)
                ...(f.capture ? { capture: f.capture.value } : {}),   // v3.1.0 (B2)
                parent_meter_id: f.parent_meter_id.value || null,
                meter_group_id:  f.meter_group_id.value || null,
                baseline_events: baselineEvents,   // F1011
                ...(f.obis ? { obis: f.obis.value.trim() } : {}),   // v3.9.0 (F1032) — leer entfernt das Zählwerk
                ...energyFields(f),                // v3.1.0 (H7)
                ...personPayload(f.querySelector('[name="assignee_id"]'), existing),   // v3.7.0
                ...heatLimitPayload(f, true),      // v3.9.0 (#38) — leer entfernt die eigene Grenze
                ...staleAlertPayload(u, f.role ? f.role.value : null, f.stale_alert),   // v3.15.0 (B-13) — nur angefasst
              };
              // v2.1.1 — Fix #18: Tank-Felder mitsenden (nur Heizöl/Pellets).
              if (isDelivery) {
                payload.capacity      = capacity;
                payload.initial_stock = initialStock;
                payload.initial_stock_price_ct = initialPrice;   // v2.10.0, null entfernt
              } else {
                payload.digits = digitsRaw === '' ? null : Number(digitsRaw);   // leer entfernt
              }
              await api.updateMeter(u.key, existing.id, payload);
            } else {
              const payload = {
                name:            f.name.value,
                icon:            f.icon.value,
                notes:           f.notes.value,
                device_serial:   f.device_serial.value || null,
                installed_on:    f.installed_on.value,
                parent_meter_id: f.parent_meter_id.value || null,
                meter_group_id:  f.meter_group_id.value || null,
                baseline_events: baselineEvents,   // F1011
                ...(f.role ? { role: f.role.value } : {}),            // v3.1.0 (B9)
                ...(f.malo_id?.value ? { malo_id: f.malo_id.value } : {}),
                ...(f.melo_id?.value ? { melo_id: f.melo_id.value } : {}),
                ...(f.capture?.value === 'period' ? { capture: 'period' } : {}),   // v3.1.0 (B2)
                ...(f.obis?.value.trim() ? { obis: f.obis.value.trim() } : {}),   // v3.9.0 (F1032)
                ...energyFields(f),                                                  // v3.1.0 (H7)
                ...personPayload(f.querySelector('[name="assignee_id"]'), null),     // v3.7.0
                ...heatLimitPayload(f, false),                                       // v3.9.0 (#38)
                ...staleAlertPayload(u, f.role ? f.role.value : null, f.stale_alert),   // v3.15.0 (B-13)
              };
              // v2.1.1 — Fix #18: Delivery-Utilities bekommen Tank-Kapazität +
              // Anfangsbestand statt eines kumulativen Anfangsstands.
              if (isDelivery) {
                payload.capacity      = capacity;
                payload.initial_stock = initialStock;
                if (initialPrice != null) payload.initial_stock_price_ct = initialPrice;   // v2.10.0
                // v3.14.0 (Tor) — mit früherem Bestand dieselben Felder wie aus dem Assistenten (HouseholdService::setup):
                // Start am früheren Tag mit dem Bestand damals, der Bestand oben als Peilstand von heute
                if (early.earlier) Object.assign(payload, earlierTank(early.earlier, initialStock, today));
              } else {
                payload.initial_counter = initialCounter;
                if (digitsRaw !== '') payload.digits = Number(digitsRaw);
              }
              await api.createMeter(u.key, payload);
            }
            toastOk(t('meters.modal.saved'));
            close(true); resolve(true);
          } catch (e) { toastErr(e.message); }
        }));
      }
    });
  });
}

// ───── v3.9.0 (#38): Heizgrenze dieses Zählers ──────────────────────
// Eigener Block im Zählerformular, nur für Heizarten (auch Heizöl und Pellets:
// Sie verteilen ihre Lieferungen nach den Gradtagen dieser Grenze). Leer heißt:
// der Standard aus den Einstellungen. Mit gemessenen Monaten steht der
// Vorschlag aus der Analyse darunter, mit einem Knopf, der ihn einträgt.
const HDD_BASE_MIN = 6;
const HDD_BASE_MAX = 22;

/**
 * v3.15.0 (F1052, #100) — Abschnitt der PV-Erzeugung: beim Balkonkraftwerk heißt er „Balkonkraftwerk“ und das Feld
 * „Anschaffungspreis (brutto)“ (dasselbe Feld `investment_eur`, dieselbe Prüfung), sonst wie bisher „PV-Anlage“ und
 * „Investition (brutto)“. Klartext aus dem Katalog (ohne Marken).
 * @param {boolean} plugIn
 * @returns {{title: string, investment: string, hint: string}}
 */
export function pvPlantTexts(plugIn) {
  return plugIn
    ? { title: t('meters.pv.plugInTitle'), investment: t('meters.pv.plugInInvestment'), hint: t('meters.pv.plugInSectionHint') }
    : { title: t('meters.pv.title'), investment: t('meters.pv.investment'), hint: t('meters.pv.hint') };
}

/**
 * v3.15.0 (F1052) — Haken „Balkonkraftwerk“ wechselt die Bezeichnungen sofort; ein Zähler mit Haken zeigt den Abschnitt in
 * jeder Stufe (die Speicherkapazität bleibt ab „Erfahren“): „Anschaffungspreis eintragen“ aus „Erste Schritte“ und von der
 * Startseite führt auch Einsteiger hierher.
 */
export function wirePvPlant(modalEl, existing) {
  const box = modalEl?.querySelector('[data-role="pv-plant"]');
  if (!box) return;
  if (existing?.plug_in) box.removeAttribute('data-min-level');
  const check = box.querySelector('input[name="plug_in"]');
  const apply = () => {
    const x = pvPlantTexts(!!check?.checked);
    const title = box.querySelector('[data-role="pv-plant-title"]');
    const inv = box.querySelector('[data-role="pv-plant-investment"]');
    const hint = box.querySelector('[data-role="pv-plant-hint"]');
    if (title) title.textContent = x.title;
    if (inv) inv.textContent = x.investment;
    if (hint) hint.textContent = x.hint;
  };
  check?.addEventListener('change', apply);
}

function heatLimitFieldsetHtml(u, existing, defaultBase) {
  if (!u.hgt_relevant) return '';
  const own = existing?.hdd_base_temp;
  return `
        <fieldset class="fgroup" data-section="heat-limit">
          <legend>${t('meters.heatLimit.title')}</legend>
          <div class="fgrid">
            <div class="field field--s">
              <label for="mf-hdd-base">${t('meters.heatLimit.label')}</label>
              <input class="input" id="mf-hdd-base" name="hdd_base_temp" type="text" inputmode="decimal" autocomplete="off"
                     value="${escapeHtml(own != null ? formatForInput(own) : '')}" placeholder="${escapeHtml(t('meters.heatLimit.placeholder', { value: fmt.num(defaultBase ?? 15, 1) }))}"
                     aria-describedby="mf-hdd-base-hint">
              <div class="field-error" id="mf-hdd-base-msg" role="alert" hidden></div>
            </div>
          </div>
          <p class="fgroup__hint" id="mf-hdd-base-hint">${escapeHtml(t(u.reading_kind === 'delivery' ? 'meters.heatLimit.hintTank' : 'meters.heatLimit.hint', { value: fmt.num(defaultBase ?? 15, 1) }))}</p>
          <p class="fgroup__hint" data-role="heat-limit-suggestion" hidden></p>
        </fieldset>`;
}

/** Den Vorschlag der Analyse nachladen (nur bestehende Zähler mit Zählerständen). */
function wireHeatLimitField(modalEl, u, existing) {
  const box = modalEl.querySelector('[data-role="heat-limit-suggestion"]');
  if (!box || !existing || u.reading_kind === 'delivery') return;
  loadHeatLimit(u.key, existing.id, { fresh: true }).then(h => {
    if (!h?.suggest || !box.isConnected) return;
    box.innerHTML = `${escapeHtml(t('meters.heatLimit.suggest', { best: fmt.num(h.best, 1), now: fmt.pct(h.before?.ratio ?? h.current_ratio, 0), then: fmt.pct(h.after?.ratio ?? h.best_ratio, 0) }))}
      <button type="button" class="btn btn--sm btn--ghost" data-role="heat-limit-use">${escapeHtml(t('meters.heatLimit.use', { value: fmt.num(h.best, 1) }))}</button>`;
    box.hidden = false;
    box.querySelector('[data-role="heat-limit-use"]').addEventListener('click', () => {
      const input = modalEl.querySelector('#mf-hdd-base');
      if (input) { input.value = formatForInput(h.best); input.dispatchEvent(new Event('input', { bubbles: true })); input.focus(); }
    });
  });
}

/** `hdd_base_temp` für den Speichern-Aufruf: leer entfernt (beim Bearbeiten), sonst 6 bis 22 °C. */
export function heatLimitPayload(f, editing) {
  const input = f.hdd_base_temp;
  if (!input) return {};
  const raw = String(input.value ?? '').trim();
  if (raw === '') return editing ? { hdd_base_temp: null } : {};
  const v = parseDecimal(raw);
  if (v == null || v < HDD_BASE_MIN || v > HDD_BASE_MAX) {
    const msg = t('meters.heatLimit.invalid', { min: HDD_BASE_MIN, max: HDD_BASE_MAX });
    showFieldError(input, f.querySelector('#mf-hdd-base-msg'), msg);
    throw new Error(msg);
  }
  return { hdd_base_temp: v };
}

// ───── Device replacement (F2) ──────────────────────────────────────
async function openReplaceDeviceModal(u, meter, prefill = {}) {
  // v2.5.3 — Letzter erfasster Stand als Orientierung und Plausibilitätsgrenze
  // für den Endstand des alten Geräts (UI-03 im Review 2026-09-24).
  // v3.15.0 (Feinschliff, #111) — der letzte Stand **vor dem Tauschtag**, nicht der jüngste überhaupt: Wird der Tausch
  // nach Ablesungen des neuen Zählers erfasst, war der jüngste ein Stand des neuen. Folgt dem Datum im Dialog.
  let known = [];
  try {
    const rs = await api.readings(u.key, meter.id);
    known = (rs || []).filter(r => !r.is_future && r.date).sort((a, b) => String(b.date).localeCompare(String(a.date)));
  } catch { /* ohne Hinweis weiter */ }
  const lastBefore = (day) => known.find(r => String(r.date) < String(day || '')) || null;
  // v3.7.0 (Paket betrieb) — aus dem Posteingang vorbelegt (Zählerwechsel des Netzbetreibers)
  const pre = {
    date: prefill.date || todayIso(),
    old: prefill.old !== null && prefill.old !== undefined ? formatForInput(prefill.old) : '',
    new: formatForInput(prefill.new !== null && prefill.new !== undefined ? prefill.new : 0),
    serial: prefill.serial || '',
  };
  const lastHint = (r) => r ? t('meters.replace.lastKnown', { value: fmt.num(r.counter, 2), unit: u.unit, date: fmt.date(r.date) }) : '';
  let last = lastBefore(pre.date);
  return new Promise(resolve => {
    const body = `
      <p>${t('meters.replace.intro')}</p>
      ${prefill.fromInbox ? `<p class="infobox infobox--info" data-role="swap-prefilled">${escapeHtml(t('meters.replace.fromInbox'))}</p>` : ''}
        <form id="replace-form">
        <!-- v3.4.0 (N1021) — Formularraster: Die lange Beschriftung des
             Anfangsstands brach um und schob das Feld 17 px tiefer -->
        <div class="fgrid">
          <div class="field field--s">
            <label>${t('meters.replace.date')}</label>
            <input class="input" name="date" type="date" required value="${escapeHtml(pre.date)}">
          </div>
          <div class="field field--s">
            <label>${t('meters.replace.oldFinal', { unit: u.unit })}</label>
            <input class="input" name="old_final_counter" type="text" inputmode="decimal" autocomplete="off" required value="${escapeHtml(pre.old)}" aria-describedby="rp-old-msg${known.length ? ' rp-old-hint' : ''}">
            ${known.length ? `<small class="settings-field__hint" id="rp-old-hint" data-role="swap-last-before"${last ? '' : ' hidden'}>${escapeHtml(lastHint(last))}</small>` : ''}
            <div class="field-error" id="rp-old-msg" role="alert" hidden></div>
          </div>
          <div class="field field--s">
            <label>${t('meters.replace.newInitial', { unit: u.unit })}</label>
            <input class="input" name="new_initial_counter" type="text" inputmode="decimal" autocomplete="off" required value="${escapeHtml(pre.new)}" aria-describedby="rp-new-msg">
            <div class="field-error" id="rp-new-msg" role="alert" hidden></div>
          </div>
          <div class="field field--s">
            <label>${t('meters.replace.serial')}</label>
            <input class="input" name="serial" type="text" ${maxAttr('meters', 'devices.serial')} value="${escapeHtml(pre.serial)}">
          </div>
          <div class="field field--l">
            <label>${t('meters.replace.reason')}</label>
            <input class="input input--text" name="reason" type="text" placeholder="${t('meters.replace.reasonPlaceholder')}">
          </div>
        </div>
      </form>
    `;
    openModal({
      title: t('meters.replace.title', { name: meter.name }),
      body,
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
        <button type="button" class="btn btn--primary" data-act="save">${t('meters.replace.submit')}</button>
      `,
      onMount({ modalEl, close }) {
        associateFieldLabels(modalEl);
        // v3.15.0 (Feinschliff, #111) — Hinweis und Grenze folgen dem Tauschtag
        const hintEl = modalEl.querySelector('#rp-old-hint');
        modalEl.querySelector('#replace-form [name="date"]')?.addEventListener('change', (ev) => {
          last = lastBefore(ev.target.value);
          if (hintEl) { hintEl.textContent = lastHint(last); hintEl.hidden = !last; }
        });
        modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => { close(false); resolve(false); });
        const saveBtn = modalEl.querySelector('[data-act="save"]');
        saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
          const f = modalEl.querySelector('#replace-form');
          last = lastBefore(f.date.value);
          // v2.5.3 — Leere Felder sind Fehler, keine 0. Ein Tausch mit
          // Endstand 0 schloss das alte Gerät scheinbar sauber ab und ließ
          // sich in der Oberfläche nicht rückgängig machen (UI-03, Issue #13).
          const oldFinal = parseDecimal(f.old_final_counter.value);
          const newInit  = parseDecimal(f.new_initial_counter.value);
          const invalid  = t('common.invalidNumber', { example: formatForInput(1234.5) });
          if (!f.date.value) { toastErr(t('utility.readingModal.validation')); return; }
          if (oldFinal == null || oldFinal < 0) { showFieldError(f.old_final_counter, modalEl.querySelector('#rp-old-msg'), invalid); return; }
          if (newInit == null || newInit < 0)   { showFieldError(f.new_initial_counter, modalEl.querySelector('#rp-new-msg'), invalid); return; }
          if (last && oldFinal < Number(last.counter)) {
            const okLower = await confirmModal({
              message: t('meters.replace.confirmLower', {
                oldFinal: fmt.num(oldFinal, 2), last: fmt.num(last.counter, 2), unit: u.unit, lastDate: fmt.date(last.date),
              }),
              confirmLabel: t('utility.readingModal.confirmLowerOk'),
            });
            if (!okLower) return;
          }
          const ok = await confirmModal({
            title: t('meters.replace.title', { name: meter.name }),
            message: t('meters.replace.confirmSummary', {
              date: fmt.date(f.date.value), oldFinal: fmt.num(oldFinal, 2), newInitial: fmt.num(newInit, 2), unit: u.unit,
            }),
            confirmLabel: t('meters.replace.submit'),
          });
          if (!ok) return;
          try {
            await api.replaceDevice(u.key, meter.id, {
              date: f.date.value,
              old_final_counter:   oldFinal,
              new_initial_counter: newInit,
              serial: f.serial.value || null,
              reason: f.reason.value || null,
            });
            toastOk(t('meters.replace.done'));
            close(true); resolve(true);
          } catch (e) { toastErr(e.message); }
        }));
      }
    });
  });
}

// ───── CSV reading import (F-06) ────────────────────────────────────
// Bulk-imports meter readings from a CSV into one specific meter.
// Existing readings on the same date are overwritten and reported.
async function openImportReadingsModal(u, meter) {
  if (meter.capture === 'period') return openImportPeriodsModal(u, meter);
  return new Promise(resolve => {
    const body = `
      <p>${t('meters.import.intro', { name: escapeHtml(meter.name) })}</p>
      <div style="background:var(--bg-2);border-radius:var(--r-md);padding:12px 14px;margin:12px 0;font-size:var(--fs-xs)">
        <div style="font-size:var(--fs-xs);color:var(--text-2);margin-bottom:6px">${t('meters.import.formatLabel')}</div>
        ${exampleReadingsCsv().trim().split('\n').map((l, i) => `<code class="mono" style="display:block;color:var(${i ? '--text-2' : '--text-1'})">${escapeHtml(l)}</code>`).join('')}
        <div style="margin-top:8px;color:var(--text-2)">
          ${t('meters.import.formatHint')}
        </div>
        <button type="button" class="btn btn--sm btn--ghost" id="dl-example" style="margin-top:10px">${icon('herunter')} ${t('meters.import.downloadExample')}</button>
      </div>
      <div class="drop-zone" id="import-drop" role="button" tabindex="0" aria-label="${t('meters.import.dropZoneAria')}">
        <p>${t('meters.import.dropZone')}</p>
        <input type="file" id="import-csv-input" accept=".csv,text/csv,text/plain" style="display:none">
      </div>
      <div id="import-result" style="margin-top:12px"></div>
    `;
    openModal({
      title: t('meters.import.title', { name: meter.name }),
      body,
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${t('meters.import.close')}</button>
      `,
      onMount({ modalEl, close }) {
        let didImport = false;
        const drop   = modalEl.querySelector('#import-drop');
        const input  = modalEl.querySelector('#import-csv-input');
        const result = modalEl.querySelector('#import-result');

        // v2.12.0 (Review UI-23) — zweistufig: erst lesen und zeigen, was
        // sich ändert (Trockenlauf), dann auf Knopfdruck importieren. Bis v2.11
        // schrieb schon die Dateiauswahl; Tippfehler landeten ungeprüft.
        const handleFile = async (file) => {
          if (!file) return;
          result.innerHTML = `<p class="muted">${t('meters.import.reading')}</p>`;
          try {
            const text = await file.text();
            const [preview, existing] = await Promise.all([
              api.importReadingCsv(u.key, meter.id, text, { dryRun: true }),
              api.readings(u.key, meter.id).catch(() => []),
            ]);
            const list = Array.isArray(existing) ? existing : [];
            // v3.13.0 (Paket K1, #65) — Erwartung nach dem Wetter für alle Abstände der Datei in einer Anfrage;
            // die Zeilen (voriger und nächster Stand) einmal gerechnet, für Anfrage und Vorschau
            const rows = previewRows(preview, list);
            const weather = await previewWeather(u, meter, rows);
            drop.hidden = true;
            result.innerHTML = previewHtml(u, meter, preview, list, weather, rows);
            result.querySelector('[data-act="other-file"]')?.addEventListener('click', () => {
              result.innerHTML = ''; drop.hidden = false; input.value = ''; drop.focus();
            });
            result.querySelector('[data-act="import"]')?.addEventListener('click', () => runImport(text));
          } catch (e) {
            result.innerHTML = `<div class="infobox infobox--fehler">${escapeHtml(e.message)}</div>`;
          }
        };

        const runImport = async (text) => {
          result.innerHTML = `<p class="muted">${t('meters.import.importing')}</p>`;
          try {
            const res = await api.importReadingCsv(u.key, meter.id, text);
            didImport = didImport || (res.imported > 0 || res.overwritten > 0);
            const errs = res.errors || [];
            result.innerHTML = `
              <div class="infobox ${res.skipped || errs.length ? 'infobox--achtung' : 'infobox--erfolg'}">
                <div>${importResultText(res)}</div>
                ${errs.length ? `<div style="margin-top:6px;color:var(--text-2)">
                  ${errs.slice(0, 8).map(e => `· ${escapeHtml(e)}`).join('<br>')}
                  ${errs.length > 8 ? `<br>${t('meters.import.moreErrors', { count: errs.length - 8 })}` : ''}
                </div>` : ''}
              </div>
            `;
            if (res.imported > 0 || res.overwritten > 0) {
              toastOk(tp('meters.import.imported', res.imported + res.overwritten));
            }
            drop.hidden = false; input.value = '';
          } catch (e) {
            result.innerHTML = `<div class="infobox infobox--fehler">${escapeHtml(e.message)}</div>`;
          }
        };

        // B — Beispiel-CSV als Datei erzeugen und herunterladen.
        modalEl.querySelector('#dl-example')?.addEventListener('click', () => {
          downloadExample(exampleReadingsCsv(), 'exampleReadings');
        });

        drop.addEventListener('click', () => input.click());
        // A11y (N1009): role="button" — Enter/Leertaste lösen die Dateiwahl aus.
        drop.addEventListener('keydown', (e) => {
          if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
        });
        drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('dragover'); });
        drop.addEventListener('dragleave', () => drop.classList.remove('dragover'));
        drop.addEventListener('drop', (e) => {
          e.preventDefault(); drop.classList.remove('dragover');
          handleFile(e.dataTransfer.files[0]);
        });
        input.addEventListener('change', (e) => handleFile(e.target.files[0]));

        modalEl.querySelector('[data-act="cancel"]')?.addEventListener('click', () => {
          close(didImport); resolve(didImport);
        });
      }
    });
  });
}

/**
 * v3.1.0 (H3, B2) — CSV-Import für Zähler mit Verbrauch je Zeitraum:
 * `von;bis;wert[;notiz]` oder `monat;wert`. Erst Trockenlauf, dann Import;
 * überlappende Zeilen bleiben draußen und werden genannt.
 */
async function openImportPeriodsModal(u, meter) {
  const unit = u.consumption_unit || u.unit || '';
  return new Promise(resolve => {
    openModal({
      title: t('meters.import.title', { name: meter.name }),
      body: `
        <p>${t('meters.periodImport.intro', { name: escapeHtml(meter.name) })}</p>
        <div style="background:var(--bg-2);border-radius:var(--r-md);padding:12px 14px;margin:12px 0;font-size:var(--fs-xs)">
          <code class="mono" style="display:block">2026-01;812</code>
          <code class="mono" style="display:block">${escapeHtml(fmt.date('2026-02-01'))};${escapeHtml(fmt.date('2026-02-28'))};745</code>
          <div style="margin-top:8px;color:var(--text-2)">${t('meters.periodImport.formatHint', { unit: escapeHtml(unit) })}</div>
        </div>
        <div class="drop-zone" id="pimport-drop" role="button" tabindex="0" aria-label="${t('meters.import.dropZoneAria')}">
          <p>${t('meters.import.dropZone')}</p>
          <input type="file" id="pimport-input" accept=".csv,text/csv,text/plain" style="display:none">
        </div>
        <div id="pimport-result" style="margin-top:12px"></div>`,
      footer: `<button type="button" class="btn btn--ghost" data-act="cancel">${t('meters.import.close')}</button>`,
      onMount({ modalEl, close }) {
        let done = false;
        const drop = modalEl.querySelector('#pimport-drop');
        const input = modalEl.querySelector('#pimport-input');
        const result = modalEl.querySelector('#pimport-result');
        const errorsHtml = (errs) => errs.length
          ? `<ul class="import-preview__errors">${errs.slice(0, 8).map(e => `<li>${escapeHtml(e)}</li>`).join('')}${errs.length > 8 ? `<li>${t('meters.import.moreErrors', { count: errs.length - 8 })}</li>` : ''}</ul>` : '';
        const handle = async (file) => {
          if (!file) return;
          const text = await file.text();
          result.innerHTML = `<p class="muted">${t('meters.import.reading')}</p>`;
          try {
            const p = await api.importPeriodCsv(u.key, meter.id, text, { dryRun: true });
            const n = p.would_import ?? 0;
            drop.hidden = true;
            result.innerHTML = `
              <div class="import-preview">
                <p class="import-preview__summary">${escapeHtml(tp('meters.periodImport.previewSummary', n))}</p>
                ${errorsHtml(p.errors || [])}
                ${(p.rows || []).length ? `<div class="table-wrap"><table class="data-table import-preview__table"><thead><tr>
                  <th scope="col">${t('utility.periods.colPeriod')}</th><th scope="col" class="num">${t('utility.periods.colValue', { unit: escapeHtml(unit) })}</th>
                </tr></thead><tbody>${p.rows.slice(0, 50).map(r => `<tr><td>${fmt.date(r.from)} – ${fmt.date(r.to)}</td><td class="num">${fmt.dec(r.value, 3)}</td></tr>`).join('')}</tbody></table></div>` : ''}
                <div class="import-preview__actions">
                  <button type="button" class="btn btn--ghost" data-act="other-file">${t('meters.import.otherFile')}</button>
                  ${n ? `<button type="button" class="btn btn--primary" data-act="import">${escapeHtml(tp('meters.periodImport.confirm', n))}</button>` : ''}
                </div>
              </div>`;
            result.querySelector('[data-act="other-file"]')?.addEventListener('click', () => { result.innerHTML = ''; drop.hidden = false; input.value = ''; });
            result.querySelector('[data-act="import"]')?.addEventListener('click', async () => {
              try {
                const res = await api.importPeriodCsv(u.key, meter.id, text);
                done = done || res.imported > 0;
                result.innerHTML = `<div class="infobox ${res.skipped ? 'infobox--achtung' : 'infobox--erfolg'}">
                  ${escapeHtml(tp('meters.periodImport.result', res.imported, { skipped: res.skipped }))}${errorsHtml(res.errors || [])}</div>`;
                if (res.imported) toastOk(tp('meters.periodImport.result', res.imported, { skipped: res.skipped }));
                drop.hidden = false; input.value = '';
              } catch (e) { result.innerHTML = `<div class="infobox infobox--fehler">${escapeHtml(e.message)}</div>`; }
            });
          } catch (e) {
            result.innerHTML = `<div class="infobox infobox--fehler">${escapeHtml(e.message)}</div>`;
          }
        };
        drop.addEventListener('click', () => input.click());
        drop.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
        drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('dragover'); });
        drop.addEventListener('dragleave', () => drop.classList.remove('dragover'));
        drop.addEventListener('drop', (e) => { e.preventDefault(); drop.classList.remove('dragover'); handle(e.dataTransfer.files[0]); });
        input.addEventListener('change', (e) => handle(e.target.files[0]));
        modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => { close(done); resolve(done); });
      },
    });
  });
}

/**
 * v3.13.0 (Paket K1) — die gelesenen Zeilen nach Datum, je Zeile der vorige und der nächste Stand aus Bestand und
 * Datei: eine Regel für die Rückfragen der Vorschau und die Abstände der Erwartung nach dem Wetter.
 * v3.15.1 (#141) — welchen gespeicherten Stand eine Zeile trifft, sagt der Server je Zeile (`effect`, `replaces`): am
 * Tauschtag der desselben Geräts, bei mehreren Zeilen eines Tages nur die letzte.
 */
export function previewRows(preview, existing) {
  const rows = [...(preview?.rows || [])].map((r, i) => ({ ...r, i })).sort((a, b) => a.date.localeCompare(b.date) || a.i - b.i);
  return rows.map((r, idx) => {
    // voriger Stand: der jüngste aus Bestand und Datei vor diesem Datum
    const prevExisting = existing.filter(e => e.date < r.date && !e.is_future).sort((a, b) => a.date.localeCompare(b.date)).pop() || null;
    const prevFile = rows.slice(0, idx).filter(p => p.date < r.date).pop() || null;
    const prev = [prevExisting, prevFile].filter(Boolean).sort((a, b) => a.date.localeCompare(b.date)).pop() || null;
    // v3.12.0 (Skeptiker M7) — der nächste Stand aus Bestand und Datei
    const nextExisting = existing.filter(e => e.date > r.date && !e.is_future && !e.is_suspect).sort((a, b) => a.date.localeCompare(b.date))[0] || null;
    const nextFile = rows.slice(idx + 1).filter(p => p.date > r.date && p.effect !== 'superseded')[0] || null;
    const next = [nextExisting, nextFile].filter(Boolean).sort((a, b) => a.date.localeCompare(b.date))[0] || null;
    // v3.13.0 (Paket K2e) — der gespeicherte Stand dieses Tags, den die Zeile mit einem anderen Wert überschreibt
    const same = existing.find(e => e.id && (r.effect ? e.id === r.replaces : e.date === r.date)) || null;
    const replaces = same && Number(same.counter) !== Number(r.counter) ? same : null;
    return { r, prev, next, replaces, same };
  });
}

/** v3.13.0 (Paket K1) — die Abstände voriger Stand → Zeile, jeder einmal (für die Sammelabfrage). */
export function previewPairs(items) {
  const seen = new Set();
  const out = [];
  for (const { r, prev } of items) {
    if (!prev || !(prev.date < r.date)) continue;
    const k = `${prev.date}|${r.date}`;
    if (!seen.has(k)) { seen.add(k); out.push({ from: prev.date, to: r.date }); }
  }
  return out;
}

/**
 * v3.13.0 (Paket K1, Entscheidung 11 b, #65) — Erwartung nach dem Wetter für alle Abstände der Datei, in EINER
 * Anfrage (`POST …/reading-expectations`): bei vielen Zeilen keine Anfrage je Zeile, und das Paar (vorher, Datum)
 * bestimmt die Vorschau selbst (previewRows), der Server rechnet genau diese Abstände. Fehler, keine Verbindung, zu
 * viele Abstände oder die Demo: leer, dann prüft die Vorschau nach der bisherigen Regel.
 * v3.13.0 (Paket K2e) — die gespeicherten Stände, die die Datei mit einem anderen Wert überschreibt, bestimmen die
 * Erwartung nicht mit (wie „Ersetzen“ im Dialog „+ Ablesung“ und auf der Seite „Zählerstände“). Gleiche Werte
 * bleiben: Sie ändern nichts, und ein erneuter Import derselben Datei rechnet wie zuvor.
 *
 * @returns {Promise<Map<string, object>>} `vorher|Datum` → Erwartung
 */
export async function previewWeather(u, meter, items) {
  const pairs = previewPairs(items);
  if (!pairs.length) return new Map();
  try {
    const exclude = [...new Set(items.filter(x => x.replaces).map(x => String(x.replaces.id)))];
    const res = await api.readingExpectations(u.key, meter.id, pairs, exclude);
    const list = Array.isArray(res?.expectations) ? res.expectations : [];
    return new Map(list.filter(e => e && typeof e === 'object' && e.from && e.to).map(e => [`${e.from}|${e.to}`, e]));
  } catch {
    return new Map();
  }
}

/**
 * v2.12.0 (Review UI-23) — Vorschau eines CSV-Imports. Jede gelesene Zeile
 * mit ihrer Wirkung (neu, ersetzt, unverändert) und den Rückfragen der
 * Erfassung (lib/plausibility.js): Rückgang, Sprung, Größenordnung, Zukunft.
 * Verglichen wird mit dem jeweils vorigen Stand aus Bestand und Datei.
 * v3.13.0 (Paket K1, #65) — `weather`: Erwartung nach dem Wetter je Abstand (`vorher|Datum`, previewWeather); bei
 * Heizarten misst der Sprung daran wie in Dialog und Seite „Zählerstände“, ohne Antwort die bisherige Regel.
 */
/**
 * Ergebnis des CSV-Imports je Zähler. v3.15.0 (E30) — mit „unverändert“: Ein gespeicherter Stand mit gleichem Inhalt
 * bleibt unberührt (`unchanged`); bis dahin ging die Summe beim zweiten Einspielen derselben Datei nicht auf.
 * @param {{imported?: number, overwritten?: number, unchanged?: number, skipped?: number}} res
 */
export function importResultText(res) {
  const n = (v) => Number.isFinite(Number(v)) ? Number(v) : 0;
  return t('meters.import.result', { imported: n(res?.imported), overwritten: n(res?.overwritten), unchanged: n(res?.unchanged), skipped: n(res?.skipped) });
}

export function previewHtml(u, meter, preview, existing, weather = new Map(), sorted = previewRows(preview, existing)) {
  const unit = u.unit || '';
  const today = todayIso();
  const byDate = new Map(existing.map(e => [e.date, e]));
  const typical = typicalPerDay(existing.filter(e => (e.meter_id ?? meter.id) === meter.id));
  const dates = sorted.map(x => x.r.date);
  // v3.15.1 (#141) — die Wirkung, die der Import hat (Server, Trockenlauf): Vorschau und Ergebnis nennen dieselben Zahlen.
  // Eine Zeile, die eine spätere desselben Tages ablöst (superseded), ändert nichts; am Tauschtag zählen beide Zeilen
  const superseded = new Set(sorted.filter(x => x.r.effect === 'superseded').map(x => x.r.date));
  let counts = { new: 0, overwrite: 0, same: 0, flagged: 0 };
  const items = sorted.map(({ r, prev, next, same }) => {
    const old = r.effect ? same : byDate.get(r.date) || null;
    const effect = r.effect ? (r.effect === 'superseded' ? 'same' : r.effect)
      : !old ? 'new' : Number(old.counter) === Number(r.counter) ? 'same' : 'overwrite';
    const issues = checkReading({
      value: Number(r.counter), date: r.date, today, prev, typical,
      // v3.15.0 (#111) — mit den Ständen: am Tauschtag entscheidet der Stand das Gerät (lib/plausibility.js)
      deviceChanged: prev ? deviceChangedBetween(meter, prev.date, r.date, prev.counter, Number(r.counter)) : false,
      next, nextDeviceChanged: next ? deviceChangedBetween(meter, r.date, next.date, Number(r.counter), next.counter) : false,
      expected: prev ? weather.get(`${prev.date}|${r.date}`) ?? null : null,
    });
    const notes = issues.map(i => issueText(i, { unit, date: r.date }));
    if (r.effect ? superseded.has(r.date) : dates.indexOf(r.date) !== dates.lastIndexOf(r.date)) notes.push(t('meters.import.duplicate'));
    counts[effect]++;
    if (notes.length) counts.flagged++;
    return { r, effect, old, notes };
  });
  const LIMIT = 50;
  const flagged = items.filter(x => x.notes.length);
  const plain = items.filter(x => !x.notes.length);
  const shown = [...flagged, ...plain.slice(0, Math.max(0, LIMIT - flagged.length))]
    .sort((a, b) => a.r.date.localeCompare(b.r.date) || a.r.i - b.r.i);
  const hidden = items.length - shown.length;
  const errs = preview.errors || [];
  const importable = counts.new + counts.overwrite + counts.same;
  const effectText = (x) => x.effect === 'overwrite'
    ? t('meters.import.effect.overwrite', { counter: `${fmt.dec(x.old?.counter, 3)} ${unit}` })
    : t('meters.import.effect.' + x.effect);
  return `
    <div class="import-preview">
      <p class="import-preview__summary">${escapeHtml(t('meters.import.previewSummary', { rows: items.length, ...counts }))}</p>
      ${preview.skipped ? `<p class="muted small">${escapeHtml(tp('meters.import.unreadable', preview.skipped))}</p>` : ''}
      ${preview.other_meter_rows ? `<p class="muted small">${escapeHtml(tp('meters.import.otherMeterRows', preview.other_meter_rows))}</p>` : ''}
      ${errs.length ? `<ul class="import-preview__errors">${errs.slice(0, 8).map(e => `<li>${escapeHtml(e)}</li>`).join('')}${errs.length > 8 ? `<li>${t('meters.import.moreErrors', { count: errs.length - 8 })}</li>` : ''}</ul>` : ''}
      ${items.length ? `
      <div class="table-wrap"><table class="data-table import-preview__table">
        <thead><tr>
          <th scope="col">${t('meters.import.col.date')}</th>
          <th scope="col" class="num">${t('meters.import.col.counter')}</th>
          <th scope="col">${t('meters.import.col.effect')}</th>
          <th scope="col">${t('meters.import.col.notes')}</th>
        </tr></thead>
        <tbody>${shown.map(x => `
          <tr class="${x.notes.length ? 'import-preview__row--warn' : ''}">
            <td>${fmt.date(x.r.date)}</td>
            <td class="num">${fmt.dec(x.r.counter, 3)} ${escapeHtml(unit)}</td>
            <td>${escapeHtml(effectText(x))}</td>
            <td>${x.notes.map(n => escapeHtml(n)).join('<br>')}</td>
          </tr>`).join('')}
        </tbody>
      </table></div>
      ${hidden > 0 ? `<p class="muted small">${escapeHtml(tp('meters.import.moreRows', hidden))}</p>` : ''}`
      : `<div class="infobox infobox--achtung">${t('meters.import.nothing')}</div>`}
      <div class="import-preview__actions">
        <button type="button" class="btn btn--ghost" data-act="other-file">${t('meters.import.otherFile')}</button>
        ${importable ? `<button type="button" class="btn btn--primary" data-act="import">${escapeHtml(tp('meters.import.confirm', importable))}</button>` : ''}
      </div>
    </div>`;
}

// ───── Merge-Wizard (F1006) ─────────────────────────────────────────
// Führt mehrere bestehende Zähler zu einer Gruppe zusammen (z. B. NT + HT
// Strom). Entweder neue Gruppe (Name) oder bestehende Gruppe wählen.
async function openMergeModal(u, meters, groups) {
  return new Promise(resolve => {
    const body = `
      <p>${t('meters.mergeModal.intro')}</p>
      <form id="merge-form">
        <!-- v3.4.0 (N1021) — Auswahl als Feldgruppe, Kästchen in Satzschreibung -->
        <fieldset class="fgroup" aria-describedby="merge-select-msg">
          <legend>${t('meters.mergeModal.select')}</legend>
          <div class="check-grid check-scroll">
            ${meters.map(m => `
              <label class="check">
                <input type="checkbox" name="meter_ids" value="${escapeHtml(m.id)}">
                <!-- v3.14.0 (Sichtung) — Name und Abzeichen in einem Textfeld: Wird es eng, bricht das Abzeichen im
                     eigenen Eintrag um. Bis dahin standen beide einzeln neben dem Kästchen, und „bereits in Gruppe“ ragte
                     am iPad in den nächsten Eintrag. -->
                <span class="check__text">${escapeHtml(m.name)}${m.meter_group_id ? ` <span class="tag tag--util">${t('meters.mergeModal.alreadyInGroup')}</span>` : ''}</span>
              </label>
            `).join('')}
          </div>
          <!-- v2.12.0 (Review UI-22) — Fehler am Feld statt im Toast -->
          <div class="field-error" id="merge-select-msg" data-role="select-msg" role="alert" hidden></div>
        </fieldset>
        <div class="fgrid">
          <div class="field">
            <label>${t('meters.mergeModal.existingGroup')}</label>
            <select class="input" name="group_id">
              <option value="">${t('meters.mergeModal.newGroupOption')}</option>
              ${(groups || []).map(g => `<option value="${escapeHtml(g.id)}">${escapeHtml(g.name)}</option>`).join('')}
            </select>
          </div>
          <div class="field">
            <label>${t('meters.mergeModal.newGroupName')}</label>
            <input class="input input--text" name="name" ${maxAttr('meter_groups', 'name')} placeholder="${t('meters.mergeModal.newGroupPlaceholder')}">
            <div class="field-error" data-role="name-msg" role="alert" hidden></div>
          </div>
        </div>
      </form>
    `;
    openModal({
      title: t('meters.mergeModal.title'),
      body,
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
        <button type="button" class="btn btn--primary" data-act="save">${t('meters.mergeModal.submit')}</button>
      `,
      onMount({ modalEl, close }) {
        associateFieldLabels(modalEl);
        modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => { close(false); resolve(false); });
        modalEl.querySelector('[data-act="save"]').addEventListener('click', async () => {
          const f = modalEl.querySelector('#merge-form');
          const ids = Array.from(f.querySelectorAll('input[name="meter_ids"]:checked')).map(c => c.value);
          const selMsg = f.querySelector('[data-role="select-msg"]');
          const nameMsg = f.querySelector('[data-role="name-msg"]');
          showFieldError(null, selMsg, null);
          showFieldError(f.name, nameMsg, null);
          if (ids.length < 2) {
            showFieldError(null, selMsg, t('meters.mergeModal.needTwo'));
            f.querySelector('input[name="meter_ids"]')?.focus();
            return;
          }
          const groupId = f.group_id.value;
          if (!groupId && !f.name.value.trim()) { showFieldError(f.name, nameMsg, t('meters.mergeModal.needName')); return; }
          try {
            const payload = { meter_ids: ids };
            if (groupId) payload.group_id = groupId;
            else payload.name = f.name.value.trim();
            const res = await api.mergeMeterGroup(u.key, payload);
            toastOk(tp('meters.mergeModal.done', res.members, { name: res.group.name }));
            close(true); resolve(true);
          } catch (e) { toastErr(e.message); }
        });
      }
    });
  });
}

// v3.1.0 (H8, MKT-19) — Zeitreihe aus einem Portal (Netzbetreiber, Wechselrichter,
// Wärmepumpe): Spalten zuordnen, als Tageswerte prüfen, übernehmen. Die letzte
// Zuordnung je Zähler merkt sich der Browser.
async function openImportSeriesModal(u, meter) {
  const storeKey = `et-series-map-${u.key}-${meter.id}`;
  let saved = {};
  try { saved = JSON.parse(localStorage.getItem(storeKey) || '{}') || {}; } catch { saved = {}; }
  const kwhUnit = (u.unit || '') === 'kWh';
  return new Promise(resolve => {
    let text = '';
    let ok = false;
    const body = `
      <p class="muted">${t('import.series.intro')}</p>
      <div class="field">
        <label class="btn btn--ghost btn--sm">${t('import.series.pickFile')}
          <input type="file" accept=".csv,.txt,text/csv,text/plain" data-role="series-file" class="sr-only"></label>
        <span class="muted small" data-role="series-name"></span>
      </div>
      <pre class="small" data-role="series-head" style="max-height:8rem;overflow:auto;white-space:pre"></pre>
      <div class="form-row">
        <div class="field"><label for="ser-skip">${t('import.series.skipRows')}</label>
          <input class="input" id="ser-skip" type="text" inputmode="numeric" value="${escapeHtml(String(saved.skip_rows ?? 1))}"></div>
        <div class="field"><label for="ser-date">${t('import.series.dateCol')}</label><select class="select" id="ser-date"></select></div>
        <div class="field"><label for="ser-time">${t('import.series.timeCol')}</label><select class="select" id="ser-time"></select></div>
        <div class="field"><label for="ser-value">${t('import.series.valueCol')}</label><select class="select" id="ser-value"></select></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="ser-kind">${t('import.series.kindLabel')}</label>
          <select class="select" id="ser-kind">${['consumption', 'counter'].map(k => `<option value="${k}" ${saved.value_kind === k ? 'selected' : ''}>${t('import.series.kind.' + k)}</option>`).join('')}</select></div>
        <div class="field"><label for="ser-unit">${t('import.series.unit')}</label>
          <select class="select" id="ser-unit">${(kwhUnit ? [['1', 'kWh'], ['0.001', 'Wh'], ['1000', 'MWh']] : [['1', u.unit || '']]).map(([f, l]) => `<option value="${f}" ${String(saved.unit_factor ?? '1') === f ? 'selected' : ''}>${escapeHtml(l)}</option>`).join('')}</select></div>
        <div class="field"><label for="ser-stamp">${t('import.series.stampLabel')}</label>
          <select class="select" id="ser-stamp">${['start', 'end'].map(k => `<option value="${k}" ${saved.interval_stamp === k ? 'selected' : ''}>${t('import.series.stamp.' + k)}</option>`).join('')}</select></div>
        <div class="field"><label for="ser-anchor">${t('import.series.anchor')}</label>
          <input class="input" id="ser-anchor" type="text" inputmode="decimal" autocomplete="off"></div>
      </div>
      <span class="settings-field__hint">${t('import.series.anchorHint')}</span>
      <div data-role="series-preview" style="margin-top:12px"></div>`;
    openModal({
      title: t('import.series.title', { name: meter.name || meter.id }),
      body, size: 'lg',
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
        <button type="button" class="btn btn--ghost" data-act="preview">${t('import.series.previewButton')}</button>
        <button type="button" class="btn btn--primary" data-act="import" disabled>${t('import.series.importButton')}</button>`,
      onMount({ modalEl, close }) {
        associateFieldLabels(modalEl);
        const q = (s) => modalEl.querySelector(s);
        const fillColumns = () => {
          const lines = text.split(/\r\n|\n|\r/).filter(l => l.trim() !== '');
          q('[data-role="series-head"]').textContent = lines.slice(0, 6).join('\n');
          const skip = Math.max(0, parseInt(q('#ser-skip').value, 10) || 0);
          const sample = lines[skip] || lines[0] || '';
          const sep = sample.includes(';') ? ';' : (sample.includes('\t') ? '\t' : ',');
          const head = skip > 0 ? (lines[skip - 1] || '').split(sep) : [];
          const n = sample.split(sep).length;
          const label = (i) => `${i + 1}: ${(head[i] || t('import.series.column', { n: i + 1 })).trim().slice(0, 40)}`;
          const opts = (sel, withNone) => (withNone ? `<option value="">${t('import.series.none')}</option>` : '')
            + Array.from({ length: n }, (_, i) => `<option value="${i}" ${String(sel) === String(i) ? 'selected' : ''}>${escapeHtml(label(i))}</option>`).join('');
          q('#ser-date').innerHTML = opts(saved.date_col ?? 0, false);
          q('#ser-time').innerHTML = opts(saved.time_col ?? '', true);
          q('#ser-value').innerHTML = opts(saved.value_col ?? Math.min(1, n - 1), false);
        };
        const mapping = () => ({
          skip_rows: Math.max(0, parseInt(q('#ser-skip').value, 10) || 0),
          date_col: Number(q('#ser-date').value || 0),
          time_col: q('#ser-time').value === '' ? null : Number(q('#ser-time').value),
          value_col: Number(q('#ser-value').value || 1),
          value_kind: q('#ser-kind').value,
          unit_factor: Number(q('#ser-unit').value),
          interval_stamp: q('#ser-stamp').value,
          start_counter: q('#ser-anchor').value.trim() === '' ? null : parseDecimal(q('#ser-anchor').value),
        });
        q('[data-role="series-file"]').addEventListener('change', async ev => {
          const file = ev.target.files?.[0];
          if (!file) return;
          text = await file.text();
          q('[data-role="series-name"]').textContent = file.name;
          fillColumns();
        });
        q('#ser-skip').addEventListener('change', () => { if (text) fillColumns(); });
        modalEl.querySelectorAll('select, input').forEach(el => el.addEventListener('change', () => { ok = false; q('[data-act="import"]').disabled = true; }));
        q('[data-act="cancel"]').addEventListener('click', () => { close(false); resolve(false); });
        const previewBtn = q('[data-act="preview"]');
        previewBtn.addEventListener('click', guardSubmit(previewBtn, async () => {
          if (!text) { toastErr(t('import.series.noFile')); return; }
          try {
            const r = await api.importSeries(u.key, meter.id, text, mapping(), { dryRun: true });
            q('[data-role="series-preview"]').innerHTML = `
              <p><strong>${escapeHtml(r.total != null
                ? tp('import.series.summary', r.days, { from: fmt.date(r.from), to: fmt.date(r.to), total: fmt.num(r.total, 1), unit: u.consumption_unit || u.unit })
                : tp('import.series.summaryCounter', r.days, { from: fmt.date(r.from), to: fmt.date(r.to) }))}</strong></p>
              ${r.skipped ? `<p class="muted small">${escapeHtml(tp('import.series.skipped', r.skipped))}</p>` : ''}
              ${r.intervals ? `<p class="muted small">${escapeHtml(t('import.series.intervals', { slots: fmt.int(r.intervals.slots), minutes: r.intervals.step / 60 }))}</p>` : ''}
              <div class="table-wrap"><table class="table table--compact"><tbody>${(r.preview || []).map(p => `<tr><td>${fmt.date(p.date)}</td><td class="num">${fmt.num(p.value, 3)}</td></tr>`).join('')}</tbody></table></div>`;
            ok = true;
            q('[data-act="import"]').disabled = false;
          } catch (e) { toastErr(e.message); }
        }));
        const importBtn = q('[data-act="import"]');
        importBtn.addEventListener('click', guardSubmit(importBtn, async () => {
          if (!ok) return;
          try {
            const m = mapping();
            await api.importSeries(u.key, meter.id, text, m);
            try { localStorage.setItem(storeKey, JSON.stringify({ ...m, start_counter: undefined })); } catch { /* ohne Speicher */ }
            toastOk(t('import.series.done'));
            close(true); resolve(true);
          } catch (e) { toastErr(e.message); }
        }));
      },
    });
  });
}
