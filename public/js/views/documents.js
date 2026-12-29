// =====================================================================
// v3.15.0 (#124) — „Dokumente“: alle Dokumente der Installation mit lesbarem
// Namen, Suche und Filtern. Ein Dokument steht einmal da und nennt alle
// Stellen, an denen es hängt; offene liegen zusätzlich im Posteingang.
// =====================================================================

import { api } from '../api.js';
import { t, tp } from '../lib/i18n.js';
import { fmt, escapeHtml as esc } from '../lib/format.js';
import { toastOk, toastErr } from '../components/toast.js';
import { openModal } from '../components/modal.js';
import { deleteDocument, deleteReceipt, linkText } from '../components/document-delete.js';
import { filterDocuments, filterValues, filtersFrom, documentsHash } from '../lib/documents.js';
import { typeLabel } from '../lib/inbox.js';
import { activeUtilities } from '../state.js';
import { DEMO } from '../lib/demo-mode.js';
import { docUrl } from '../lib/docs.js';
import { icon } from '../lib/icons.js';
import { foldHtml } from '../lib/blocks.js';   // v3.15.0 (L-DMS) — der eine Aufklapper
import { NAME } from '../lib/text-limits.js';

const REASONS = ['bill', 'contract', 'reading', 'period', 'tenancy_statement', 'activity', 'detached'];
const DRAFT_REASONS = ['duplicate', 'no_utility', 'no_meter', 'meter_choice', 'no_start', 'nothing'];   // Zustände im Haushalt aus Dokumenten
const OWN_TYPES = ['photo', 'statement', 'receipt'];
const kindLabel = (type) => (OWN_TYPES.includes(type) ? t(`documents.type.${type}`) : !type || type === 'other' ? t('documents.type.unknown') : typeLabel(type));
/** Grund eines Dokuments ohne Bezug („hing an einer gelöschten Rechnung“), soweit die App ihn kennt. */
const reasonLabel = (d) => (REASONS.includes(d.unlinked_reason) ? t(`documents.reason.${d.unlinked_reason}`)
  : DRAFT_REASONS.includes(d.unlinked_reason) ? t(`inboxDraft.docState.${d.unlinked_reason}`) : '');
/** Woran das Dokument hängt, in einer Zeile; ohne Stelle „Ohne Bezug“. */
export const linksLine = (d) => (d.links.length ? d.links.map(l => linkText({ ...l, keeps_file: false })).join(' · ') : [t(d.status === 'open' ? 'documents.stillOpen' : 'documents.unlinked'), reasonLabel(d)].filter(Boolean).join(': '));

export function rowHtml(d) {
  return `<li class="documents__row" data-doc="${esc(d.id)}"${d.links.length ? '' : ' data-unlinked'}>
    <span class="documents__icon" aria-hidden="true">${icon(d.photo ? 'kamera' : 'dokument', { size: 20 })}</span>
    <span class="documents__main"><span class="documents__title">${esc(d.title)}</span>
      <span class="documents__links muted small">${d.status === 'open' ? `<span class="badge badge--info">${esc(t('documents.open'))}</span> ` : ''}${esc(linksLine(d))}</span></span>
    <button type="button" class="btn btn--ghost btn--sm" data-act="doc-details" data-for="${esc(d.id)}" aria-label="${esc(t('documents.detailsOf', { name: d.title }))}"><span class="documents__more">${esc(t('documents.details'))}</span><span class="documents__chev" aria-hidden="true">${icon('rechts', { size: 16 })}</span></button>
  </li>`;
}

export async function render(container, params = [], ctx = {}) {
  container.innerHTML = `<div class="loading">${esc(t('common.loading'))}</div>`;
  const head = `<div class="view-header"><div><h1 class="view-title">${esc(t('documents.title'))}</h1>
      <p class="view-subtitle">${esc(t('documents.subtitle'))} <a href="${esc(docUrl('inbox', 'inbox-documents'))}">${esc(t('common.guide'))}</a></p></div></div>`;
  let data;
  try {
    data = await api.documents();
  } catch (e) {
    container.innerHTML = `${head}<div class="infobox infobox--fehler">${esc(t('documents.loadError', { msg: e.message || e }))}</div>`;
    return;
  }
  const utilities = await activeUtilities().catch(() => []);
  const utilityLabel = (u) => utilities.find(x => x.key === u)?.label || u;
  const filters = filtersFrom(ctx.query);

  const select = (key, options) => (options.length > (filters[key] ? 0 : 1) ? `<div class="field"><label for="doc-${key}">${esc(t(`documents.filter.${key}`))}</label>
      <select class="select" id="doc-${key}" data-filter="${key}"><option value="">${esc(t('documents.filter.all'))}</option>
        ${options.map(([v, label]) => `<option value="${esc(v)}"${filters[key] === v ? ' selected' : ''}>${esc(label)}</option>`).join('')}</select></div>` : '');
  const check = (key, label) => `<label class="checkbox"><input type="checkbox" data-filter="${key}"${filters[key] ? ' checked' : ''}> ${esc(label)}</label>`;

  // v3.15.0 (L-DMS) — gesetzte Filter bleiben als kleine Marken sichtbar, auch wenn der Aufklapper zu ist; ✕ hebt einen auf
  const MARKED = ['type', 'utility', 'contract', 'meter', 'provider', 'year'];
  const marksHtml = () => MARKED.filter(k => filters[k]).map((k) => {
    const label = container.querySelector(`#doc-${k} option:checked`)?.textContent || filters[k];
    const name = `${t(`documents.filter.${k}`)}: ${label}`;
    return `<span class="chip documents__mark">${esc(name)}<button type="button" class="chip__x" data-clear="${esc(k)}" aria-label="${esc(t('documents.filter.clear', { name }))}">${icon('kreuz', { size: 12 })}</button></span>`;
  }).join('');

  const drawList = () => {
    const marks = container.querySelector('#documents-marks');
    if (marks) {
      marks.innerHTML = marksHtml();
      marks.hidden = !marks.innerHTML;
      marks.querySelectorAll('[data-clear]').forEach(b => b.addEventListener('click', () => {
        const k = b.dataset.clear;
        delete filters[k];
        const el = container.querySelector(`#doc-${k}`);
        if (el) el.value = '';
        try { history.replaceState(history.state, '', documentsHash(filters)); } catch { /* egal */ }
        drawList();
      }));
    }
    const shown = filterDocuments(data.documents, filters, linksLine);
    container.querySelector('#documents-count').textContent = tp('documents.count', shown.length);
    container.querySelector('#documents-list').innerHTML = shown.length ? shown.map(rowHtml).join('')
      : `<li class="muted">${esc(t(data.documents.length ? 'documents.none' : 'documents.empty'))}</li>`;
    container.querySelectorAll('[data-act="doc-details"]').forEach(b => b.addEventListener('click', () => {
      openDetails(data.documents.find(d => d.id === b.closest('[data-doc]').dataset.doc));
    }));
  };

  const draw = () => {
    const v = filterValues(data.documents, data.targets);
    const photos = data.documents.filter(d => d.photo).length;
    // v3.15.0 (L-DMS) — der eine Aufklapper der App (lib/blocks.js) statt des Aufklappers des Browsers; zu beim ersten
    // Aufruf, danach gemerkt je Gerät; die gesetzten Filter stehen als Marken darunter (drawList)
    container.innerHTML = `${head}
      <div class="documents__tools">
        <input class="input" type="search" data-filter="q" value="${esc(filters.q || '')}" placeholder="${esc(t('documents.filter.q'))}" aria-label="${esc(t('documents.filter.q'))}">
        ${foldHtml({ id: 'documents-filters-head', level: 2, flat: true, cls: 'documents__filters', key: 'et.fold.documents-filters', role: 'documents-filters',
          title: t('documents.filter.title'), body: `
          <div class="form-row">
            ${select('type', v.type.map(x => [x, kindLabel(x)]))}
            ${select('utility', v.utility.map(x => [x, utilityLabel(x)]))}
            ${select('contract', v.contract.map(x => [x.id, linkText(x).replace(/^[^:]*: /, '')]))}
            ${select('meter', v.meter.map(x => [x.id, x.name || x.id]))}
            ${select('provider', v.provider.map(x => [x, x]))}
            ${select('year', v.year.map(x => [x, x]))}
          </div>` })}
        <div class="documents__marks" id="documents-marks" hidden></div>
        <div class="documents__checks">${check('unlinked', t('documents.unlinked'))}${photos || filters.photos ? check('photos', tp('documents.filter.photos', photos)) : ''}
          <span class="muted small" id="documents-count" role="status"></span></div>
      </div>
      <ul class="documents__list" id="documents-list"></ul>`;
    container.querySelectorAll('[data-filter]').forEach(el => el.addEventListener(el.type === 'search' ? 'input' : 'change', () => {
      const value = el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value;
      if (value) filters[el.dataset.filter] = value; else delete filters[el.dataset.filter];
      try { history.replaceState(history.state, '', documentsHash(filters)); } catch { /* egal */ }
      drawList();
    }));
    drawList();
  };

  const replace = (doc) => {
    data.documents = data.documents.map(d => (d.id === doc.id ? doc : d));
    drawList();
    return doc;
  };

  /** Einzelheiten: Name ändern, Dateiname, Stellen lösen oder ergänzen, öffnen, löschen. */
  const openDetails = (doc) => {
    if (!doc) return;
    const body = document.createElement('div');
    const file = doc.attachment_id ? api.inboxFileUrl(doc.attachment_id) : null;
    const edit = !DEMO && !!doc.attachment_id;
    let titleEl = null;
    let busy = false;
    const paint = () => {
      const linked = new Set(doc.links.map(l => `${l.type}|${l.id}`));
      const free = data.targets.filter(x => !linked.has(`${x.type}|${x.id}`)
        && (x.type !== 'meter' || (doc.inbox_id && !doc.links.some(l => l.type === 'meter'))));
      body.innerHTML = `
        ${edit ? `<div class="field"><label for="doc-label">${esc(t('documents.detail.name'))}</label>
          <div class="documents__rename"><input class="input" id="doc-label" maxlength="${NAME}" value="${esc(doc.label || '')}" placeholder="${esc(doc.title)}" aria-describedby="doc-label-hint">
            <button type="button" class="btn btn--ghost btn--sm" data-act="rename">${esc(t('common.save'))}</button></div>
          <p class="muted small" id="doc-label-hint">${esc(t('documents.detail.nameHint'))}</p></div>` : ''}
        <dl class="documents__facts">
          <dt>${esc(t('documents.detail.file'))}</dt><dd>${file && doc.file_name ? `<a href="${esc(file)}" download="${esc(doc.file_name)}">${esc(doc.file_name)}</a>` : esc(doc.file_name || '–')}</dd>
          <dt>${esc(t('documents.detail.added'))}</dt><dd>${esc(doc.added ? fmt.date(doc.added) : '–')}</dd></dl>
        <h3 data-role="doc-places" tabindex="-1">${esc(t('documents.detail.links'))}</h3>
        ${doc.links.length ? `<ul class="documents__places">${doc.links.map((l, i) => `<li><span>${esc(linkText({ ...l, keeps_file: false }))}${l.taken_over ? ` <span class="muted small">${esc(t('documents.detail.takenOver'))}</span>` : ''}</span>
          ${edit && ['contract', 'meter', 'bill'].includes(l.type) && !l.taken_over ? `<button type="button" class="btn btn--ghost btn--sm" data-unlink="${i}" aria-label="${esc(t('documents.detail.unlinkFrom', { name: linkText({ ...l, keeps_file: false }) }))}">${esc(t('documents.detail.unlink'))}</button>` : ''}</li>`).join('')}</ul>`
          : `<p class="muted">${esc([t('documents.detail.noLinks'), reasonLabel(doc)].filter(Boolean).join(' '))}</p>`}
        ${edit && free.length ? `<div class="field"><label for="doc-target">${esc(t('documents.detail.add'))}</label>
          <div class="documents__rename"><select class="select" id="doc-target"><option value="">${esc(t('documents.detail.choose'))}</option>
            ${free.map(x => `<option value="${esc(`${x.type}|${x.utility}|${x.id}`)}">${esc(`${linkText(x)} (${utilityLabel(x.utility)})`)}</option>`).join('')}</select>
            <button type="button" class="btn btn--ghost btn--sm" data-act="link" disabled>${esc(t('inbox.gist.action.file'))}</button></div></div>` : ''}`;
      // v3.15.1 (#156) — Jede Aktion zeichnet den Inhalt neu, der Knopf mit dem Fokus verschwindet: Danach bekommt ihn, was an
      // seiner Stelle steht (`next`: Selektoren der Reihe nach), zuletzt die Überschrift „Hängt an“. Bis v3.15.0 fiel er auf
      // die Seite, und die Tabulator-Taste begann im Dialog von vorn. Der Titel des Dialogs zieht mit.
      const run = async (fn, msg, next) => {
        if (busy) return;
        busy = true;
        try {
          doc = replace(await fn());
          toastOk(t(msg));
          paint();
          if (titleEl) titleEl.textContent = doc.title;
          [...next, '[data-role="doc-places"]'].map(s => body.querySelector(s)).find(Boolean)?.focus();
        } catch (e) { toastErr(e.message || e); } finally { busy = false; }
      };
      body.querySelector('[data-act="rename"]')?.addEventListener('click', () => run(() => api.renameDocument(doc.id, body.querySelector('#doc-label').value), 'documents.toast.renamed', ['[data-act="rename"]']));
      const unlinks = [...body.querySelectorAll('[data-unlink]')];
      unlinks.forEach((b, i) => b.addEventListener('click', () => run(() => api.unlinkDocument(doc.id, doc.links[Number(b.dataset.unlink)]), 'documents.toast.unlinked',
        // der Knopf, der nachrückt, sonst der davor
        [unlinks[i + 1] ? `[data-unlink="${Number(unlinks[i + 1].dataset.unlink) - 1}"]` : unlinks[i - 1] ? `[data-unlink="${unlinks[i - 1].dataset.unlink}"]` : '[data-role="doc-places"]'])));
      // v3.15.1 (#156) — erst wählen, dann ablegen: Ein getippter Buchstabe (unter Windows und Linux auch eine Pfeiltaste)
      // stellt eine geschlossene Auswahl um; bis v3.15.0 legte das Dokument damit sofort am ersten Treffer ab
      const target = body.querySelector('#doc-target');
      const linkBtn = body.querySelector('[data-act="link"]');
      target?.addEventListener('change', () => { linkBtn.disabled = !target.value; });
      linkBtn?.addEventListener('click', () => {
        const [type, utility, id] = target.value.split('|');
        if (id) run(() => api.linkDocument(doc.id, { type, utility, id }), 'documents.toast.linked', ['#doc-target']);
      });
    };
    paint();
    openModal({
      title: doc.title, body,
      footer: `${DEMO ? '' : `<button type="button" class="btn btn--danger" data-act="delete">${esc(t('inbox.delete.ok'))}</button>`}
        ${doc.inbox_id ? `<a class="btn btn--ghost" data-act="inbox" href="#/inbox/${esc(encodeURIComponent(doc.inbox_id))}">${esc(t('documents.detail.review'))}</a>` : ''}
        ${file ? `<a class="btn btn--primary" href="${esc(file)}" target="_blank" rel="noopener">${esc(t('documents.detail.openFile'))}</a>` : ''}`,
      onMount({ modalEl, close }) {
        titleEl = modalEl.querySelector('.modal__title');
        modalEl.querySelector('[data-act="inbox"]')?.addEventListener('click', () => close());
        modalEl.querySelector('[data-act="delete"]')?.addEventListener('click', async () => {
          try {
            // v3.15.0 (L-DMS F3) — ein offenes Dokument fragt kurz nach, außer in der Sicht „Ohne Bezug“
            const open = doc.status === 'open' && !filters.unlinked;
            if (!await (doc.inbox_id ? deleteDocument(doc.inbox_id, doc.title, { open }) : deleteReceipt(doc.id, doc.title, doc.links))) return;
            const at = [...container.querySelectorAll('[data-doc]')].findIndex(r => r.dataset.doc === doc.id);
            data.documents = data.documents.filter(d => d.id !== doc.id);
            toastOk(t('inbox.toast.deleted'));
            close();
            draw();
            // v3.15.1 (#156) — die Zeile ist weg: Der Fokus geht auf die nachrückende, sonst die davor, ohne Zeilen in die Suche
            const rows = container.querySelectorAll('[data-act="doc-details"]');
            (rows[Math.min(Math.max(at, 0), rows.length - 1)] || container.querySelector('[data-filter="q"]'))?.focus();
            window.dispatchEvent(new CustomEvent('et:badges-refresh'));
          } catch (e) { toastErr(e.message || e); }
        });
      },
    });
  };

  draw();
}
