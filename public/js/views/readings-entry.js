// =====================================================================
// Energietracker — Zählerstand-Erfassung (F1004, v1.6.0)
// Zentraler View zur Erfassung aller Zählerstände in einem Durchgang.
// Mobile-First, optimiert für iPhone Safari / Vor-Ort-Ablesungen.
//
// Scope (siehe Utilities::hasAdvancePaymentContracts-ähnliche Logik im
// Backend): nur kumulative Utilities (Gas/Strom/Wasser/Fernwärme).
// Heizöl/Pellets nutzen Lieferungen, kein Zählerstand-Modell.
//
// Architektur:
//   - 1 Initial-Fetch: GET /api/readings-overview (alle Zähler + letzte
//     Ablesungen in einem Roundtrip)
//   - Speichern pro Zeile via POST /api/utility/{u}/readings — robust
//     gegen Teilfehler; eine fehlerhafte Zeile blockiert die anderen nicht
//   - Inline-Validierung: Rückwärts-Zählerstand wird gewarnt (nicht
//     hart blockiert — Zählertausch o. Ä. kann legitim sein)
//   - „Geschätzt"-Toggle setzt is_estimated; mappt auf bestehendes
//     Reading-Schema, keine Datenmodell-Änderung
//
// v2.0.0 (N1007/UX): i18n-Strings über t(); locale-bewusstes fmt;
//   A Verbrauchs-Vorschau bei Eingabe, B globales Ablesedatum,
//   C Fortschrittsanzeige am Speichern-Button, D CTA im Leerzustand.
//
// v3.1.0 (Paket H2, FE-32/MKT-08): Ohne Verbindung landet ein Stand in der
//   Offline-Warteschlange (lib/outbox.js) und wird nachgesendet; jede Karte
//   kann ein Foto als Beleg mitnehmen; ist ein Texterkennungsdienst im
//   Heimnetz eingetragen, schlägt er den Stand vor (gespeichert wird nie
//   ohne Klick).
// =====================================================================
import { api } from '../api.js';
import { getSettings, activeUtilities } from '../state.js';
import { emptyHelpHtml } from '../lib/empty.js';   // v3.14.0 (Onboarding O3) — Hilfelink der leeren Seite
import { rich } from '../lib/rich.js';
import { toastOk, toastErr, toastUndo } from '../components/toast.js';
import { guardSubmit } from '../components/modal.js';
import { t, tp } from '../lib/i18n.js';
import { fmt as baseFmt, escapeHtml as esc, parseDecimal, todayIso, formatForInput } from '../lib/format.js';
import { checkReading, confirmIssues, issueText, neighbours, weatherExpectations, readingPreview } from '../lib/plausibility.js';
import { showFieldError } from '../lib/form.js';
import { info } from '../components/info.js';
import * as outbox from '../lib/outbox.js';
import { shrinkPhoto } from '../lib/photo.js';
import { icon, meterGlyph, artIcon } from '../lib/icons.js';
import { maxAttr } from '../lib/text-limits.js';   // v3.13.0 (Paket F) — Höchstlängen
import { foldHtml } from '../lib/blocks.js';   // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper

// Zeichen einer Zeile: die Grafik der Art, oder was jemand selbst am Zähler eingetragen hat
const readingGlyph = (r) => meterGlyph({ icon: r.meter_icon }, { key: r.utility, icon: r.utility_icon }, { size: 24 });

// Abmeldung der Warteschlangen-Anzeige (cleanup)
let _offOutbox = null;
// Texterkennung eingetragen? (ocr_endpoint)
let _ocrOn = false;

// v2.2.0 — vorher ein eigener Formatierer mit fest verdrahtetem de-DE/en-GB.
// Jetzt die gemeinsame Intl-Quelle; `num` bleibt „bis zu N Stellen" (Zählerstände
// sollen keine aufgefüllten Nullen zeigen), dafür fmt.dec statt fmt.num.
const fmt = {
  num: (n, max = 2) => baseFmt.dec(n, max),
  date: (s) => baseFmt.date(s),
};

export async function render(container, _params = [], ctx = {}) {
  const today = todayIso();

  container.innerHTML = `
    <section class="view-readings-entry">
      <div class="view-header">
        <div>
          <h1 class="view-header__title">${t('readingsEntry.title')}</h1>
          <p class="view-header__subtitle">${t('readingsEntry.subtitle')}</p>
        </div>
      </div>
      <div class="readings-entry" data-role="list">
        <div class="muted" style="padding:var(--sp-4)">${t('readingsEntry.loading')}</div>
      </div>
      <div class="readings-entry__sticky" data-role="sticky" hidden>
        <button class="btn btn--primary btn--lg" data-action="save-all">
          <span data-role="save-label">${t('readingsEntry.saveAll')}</span>
        </button>
      </div>
    </section>
  `;

  const listEl   = container.querySelector('[data-role="list"]');
  const stickyEl = container.querySelector('[data-role="sticky"]');
  const saveBtn  = container.querySelector('[data-action="save-all"]');
  const saveLbl  = container.querySelector('[data-role="save-label"]');

  let rows = [];
  try {
    const [data, settings] = await Promise.all([api.readingsOverview(), getSettings().catch(() => ({}))]);
    rows = Array.isArray(data?.rows) ? data.rows : [];
    _ocrOn = !!String(settings?.ocr_endpoint || '').trim();
  } catch (e) {
    listEl.innerHTML = `<div class="empty" style="padding:32px">
      <div class="empty-icon" aria-hidden="true">${icon('achtung', { size: 48 })}</div>
      <h2>${t('readingsEntry.error.title')}</h2>
      <p class="muted">${esc(e.message || t('readingsEntry.error.unknown'))}</p>
    </div>`;
    return;
  }

  // v3.14.0 (Onboarding O3, Bruchstellen 11 und 12) — Lieferarten (Heizöl, Pellets) stehen hier nie: ein Weg zu ihren
  // Lieferungen, auf der leeren wie auf der vollen Seite
  const active = await activeUtilities().catch(() => []);
  const deliveryKinds = active.filter(u => u.reading_kind === 'delivery');
  // v3.15.0 (Sichtung E84) — der Satz für sich, darunter die Arten als kleine Knöpfe nebeneinander (Symbol und kurzer
  // Name, der ganze Weg im aria-label); bis dahin standen lange Knöpfe im Satz und rutschten einzeln in die nächste Zeile
  const deliveryHint = deliveryKinds.length
    ? `<div class="infobox infobox--info delivery-hint" data-role="delivery-hint">
        <p>${rich('readingsEntry.deliveryHint', { list: deliveryKinds.map(u => u.label).join(', ') })}</p>
        <p class="delivery-hint__arten">${deliveryKinds.map(u => `<a class="btn btn--ghost btn--sm delivery-hint__art" href="#/utility/${esc(u.key)}" data-role="to-deliveries" aria-label="${esc(t('readingsEntry.toDeliveries', { utility: u.label }))}">${artIcon(u, { size: 16 })}<span class="delivery-hint__name">${esc(u.label)}</span></a>`).join('')}</p>
      </div>`
    : '';

  if (rows.length === 0) {
    // D — Grund, ein Schritt, ein Hilfelink. v3.14.0 (O3, Bruchstelle 12) — der Knopf führt zur ersten AKTIVEN Art mit
    // Zählerstand (bis v3.13 zur ersten der Liste, Gas, auch wenn sie abgeschaltet war); nur Lieferarten: keine Zähler hier
    const cumUtil = active.find(u => u.reading_kind === 'cumulative');
    const ctaHref = cumUtil ? `#/household/meters?art=${cumUtil.key}` : '';
    listEl.innerHTML = `${deliveryHint}<div class="empty" style="padding:32px" data-role="readings-empty">
      <div class="empty-icon" aria-hidden="true">${icon('klemmbrett', { size: 48 })}</div>
      <h2>${t('readingsEntry.empty.title')}</h2>
      <p class="muted">${esc(cumUtil ? t('readingsEntry.empty.reason', { utility: cumUtil.label }) : t('readingsEntry.empty.onlyDeliveries'))}</p>
      ${ctaHref ? `<a class="btn btn--primary" href="${ctaHref}" data-role="readings-empty-cta">${esc(t('readingsEntry.empty.ctaFor', { utility: cumUtil.label }))}</a>` : ''}
      ${emptyHelpHtml('start')}
    </div>`;
    stickyEl.hidden = true;
    return;
  }

  // B — globales Ablesedatum oben + alle Zähler-Karten.
  // v3.1.0 — darüber: was noch nicht beim Server angekommen ist
  listEl.innerHTML = `
    ${deliveryHint}
    <div class="readings-entry__outbox card" data-role="outbox" hidden></div>
    <div class="readings-entry__toolbar">
      <label class="field field--date">
        <span class="field__label">${t('readingsEntry.globalDateLabel')}</span>
        <input class="input" data-role="global-date" type="date" min="1900-01-01" max="2100-12-31" value="${esc(today)}" />
      </label>
    </div>
    ${rows.map(r => r.capture === 'period' ? renderPeriodRow(r) : renderRow(r, today)).join('')}
  `;
  rows.forEach((r) => (r.capture === 'period' ? bindPeriodRow : bindRow)(listEl.querySelector(`[data-row-index="${r.__seq}"]`), r));

  // v3.1.0 — Warteschlange anzeigen und bei jeder Änderung neu zeichnen
  const outboxEl = listEl.querySelector('[data-role="outbox"]');
  const drawOutbox = () => renderOutbox(outboxEl, rows, listEl, today).catch(() => {});
  _offOutbox?.();
  _offOutbox = outbox.onChange(drawOutbox);
  drawOutbox();

  // B — globales Datum auf alle Karten anwenden + Vorschau neu berechnen.
  // v2.12.0 — Karten mit eigenem Datum („Anderes Datum" geöffnet) behalten es.
  const globalDateEl = listEl.querySelector('[data-role="global-date"]');
  globalDateEl?.addEventListener('change', () => {
    const v = globalDateEl.value || today;
    listEl.querySelectorAll('.reading-card').forEach(card => {
      if (card.querySelector('[data-role="date-wrap"]')?.hidden !== false) {
        const d = card.querySelector('[data-role="date"]');
        if (d) d.value = v;
      }
      card.__update?.();
    });
  });

  // v2.12.0 (Review UI-15, UI-33) — Weiter-Taste: Enter springt ins nächste
  // Zählerfeld, beim letzten auf „Alle speichern".
  const counters = [...listEl.querySelectorAll('[data-role="counter"]')];
  counters.forEach((el, i) => {
    el.setAttribute('enterkeyhint', i < counters.length - 1 ? 'next' : 'done');
    el.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      (counters[i + 1] || saveBtn).focus();
    });
  });

  // v2.12.0 — Direktsprung je Zähler (#/zaehlerstaende?meter=…): für Kurzbefehle,
  // Lesezeichen auf dem Home-Bildschirm und „Zu tun" in der Übersicht.
  const wanted = ctx.query?.get('meter');
  const target = wanted ? [...listEl.querySelectorAll('.reading-card')].find(c => c.dataset.meterId === wanted) : null;
  if (target) {
    target.classList.add('reading-card--focus');
    target.scrollIntoView?.({ block: 'center' });
    target.querySelector('[data-role="counter"]')?.focus({ preventScroll: true });
  }

  // C — Fortschrittsanzeige am Speichern-Button.
  const progressText = () => {
    const total = rows.length;
    const done = [...listEl.querySelectorAll('[data-role="counter"]')]
      .filter(el => el.value.trim() !== '').length;
    return done > 0
      ? t('readingsEntry.saveAllProgress', { done, total })
      : t('readingsEntry.saveAll');
  };
  const updateProgress = () => { if (!saveBtn.disabled) saveLbl.textContent = progressText(); };
  listEl.addEventListener('input', updateProgress);
  saveLbl.textContent = progressText();

  stickyEl.hidden = false;
  // v3.13.0 — über guardSubmit (components/modal.js): gesperrt, solange gespeichert wird, und Auslöser jeder Rückfrage
  // dabei. Der gesperrte Knopf verlor im Browser den Fokus, während die Seite auf die Erwartung nach dem Wetter wartete;
  // nach „Abbrechen“ stand er dann auf <body>.
  saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
    saveLbl.textContent = t('readingsEntry.saving');
    let ok = 0, skipped = 0, failed = 0, held = 0, queued = 0;
    const created = [];   // neu angelegt → lässt sich rückgängig machen
    const summary = [];
    const cards = listEl.querySelectorAll('.reading-card');
    for (let i = 0; i < cards.length; i++) {
      const card = cards[i];
      const r    = rows[i];
      const res  = await trySaveCard(card, r, today);
      if (res.status === 'ok') {
        ok++;
        if (res.createdId) created.push({ utility: r.utility, id: res.createdId, kind: res.kind || 'reading' });
        for (const id of res.alsoCreated || []) created.push({ utility: r.utility, id, kind: 'reading' });
        if (res.delta) summary.push(res.delta);
      }
      else if (res.status === 'skip') skipped++;
      else if (res.status === 'held') held++;
      else if (res.status === 'queued') queued++;
      else                   failed++;
    }
    // v3.1.0 — ohne Verbindung: eingereiht, wird nachgesendet
    if (queued > 0) toastErr(tp('readingsEntry.queue.waitingN', await outbox.count().catch(() => queued)));
    // v2.6.0 — zurückgestellte Karten (Rückfrage abgelehnt) eigens melden
    if (held > 0) toastErr(tp('readingsEntry.toast.held', held));   // v2.14.0 — Pluralform statt „Stand/Stände“
    if (failed > 0) {
      toastErr(t('readingsEntry.toast.savedFailed', { ok, failed }));
    } else if (ok > 0) {
      // v2.12.0 (Review UI-15) — was gespeichert wurde, mit „Rückgängig" für
      // die neu angelegten Stände (10 Sekunden)
      const msg = (skipped > 0
        ? t('readingsEntry.toast.savedEmpty', { ok, skipped })
        : t('readingsEntry.toast.saved', { ok })) + (summary.length ? ` · ${summary.join(', ')}` : '');
      if (created.length) {
        toastUndo(msg, async () => {
          let undone = 0;
          for (const c of created) {
            try { await (c.kind === 'period' ? api.deletePeriod(c.utility, c.id) : api.deleteReading(c.utility, c.id)); undone++; } catch (e) { toastErr(e.message); }
          }
          if (undone) toastOk(tp('readingsEntry.toast.undone', undone));
          await refreshLastReadings(listEl, rows, today);
        });
      } else {
        toastOk(msg);
      }
      // Letzten Stand in den „Letzter Stand"-Anzeigen aktualisieren,
      // damit ein zweiter Speicher-Klick die frischen Werte sieht.
      await refreshLastReadings(listEl, rows, today);
    } else if (skipped > 0 && held === 0 && queued === 0) {
      // v3.15.0 (#118) — ohne Verbindung eingereiht ist nicht „nichts zu speichern“: dann nur die Meldung der Warteschlange
      toastOk(t('readingsEntry.toast.nothing'));
    }
    saveLbl.textContent = progressText();
  }));
}

function renderRow(r, today) {
  const last     = r.last_reading;
  const lastStr  = last
    ? `${fmt.num(last.counter, 3)} ${esc(r.unit)} · ${fmt.date(last.date)}`
    : t('readingsEntry.row.lastNone');
  const lastTag  = last?.is_estimated
    ? ` <span class="reading-card__tag">${t('readingsEntry.row.estimated')}</span>` : '';
  return `
    <article class="reading-card" data-row-index="${escIdx(r)}" data-utility="${esc(r.utility)}" data-meter-id="${esc(r.meter_id)}" aria-labelledby="rc-name-${escIdx(r)}">
      <div class="reading-card__head">
        <span class="reading-card__icon" aria-hidden="true">${readingGlyph(r)}</span>
        <div class="reading-card__title">
          <div class="reading-card__name" id="rc-name-${escIdx(r)}">${esc(r.meter_name)}</div>
          <div class="reading-card__sub">${esc(r.utility_label)}${r.meter_notes ? ` · ${esc(r.meter_notes)}` : ''}</div>
        </div>
        <span class="reading-card__status" data-role="status" aria-live="polite"></span>
      </div>

      <div class="reading-card__last">
        ${t('readingsEntry.row.lastLabel')} <strong>${lastStr}</strong>${lastTag}
      </div>

      <div class="reading-card__inputs">
        <label class="field field--counter">
          <span class="field__label">${t('readingsEntry.row.newLabel', { unit: esc(r.unit) })}</span>
          <!-- v2.12.0 (Review UI-15) — kein Beispielwert als Platzhalter mehr:
               „z. B. 1.395" sah aus wie ein vorbelegter Stand. Der letzte Stand
               steht darüber. Textfeld mit inputmode=decimal: Auf dem iPhone
               bietet die Tastatur damit auch „Text scannen" (UI-33). -->
          <input
            class="input input--counter"
            data-role="counter"
            type="text"
            inputmode="decimal"
            autocomplete="off"
            aria-describedby="rc-err-${escIdx(r)}"
          />
        </label>
      </div>
      <div class="field-error" data-role="error" id="rc-err-${escIdx(r)}" role="alert" hidden></div>
      ${billHtml(r, today)}

      <!-- v2.12.0 — Datum je Karte eingeklappt: fast immer gilt das Datum oben -->
      <div class="reading-card__date" data-role="date-wrap" id="rc-date-${escIdx(r)}" hidden>
        <label class="field field--date">
          <span class="field__label">${t('readingsEntry.row.dateLabel')}</span>
          <input class="input" data-role="date" type="date" min="1900-01-01" max="2100-12-31" value="${esc(today)}" />
        </label>
      </div>

      <div class="reading-card__preview" data-role="preview" hidden></div>

      <div class="reading-card__extras">
        <span class="toggle-wrap">
          <label class="toggle">
            <input type="checkbox" data-role="estimated" />
            <span>${t('readingsEntry.row.estimated')}</span>
          </label>${info('estimated')}
        </span>
        <!-- v3.11.0 (Paket rechnung) — Stand heute auch dem Versorger gemeldet (Beleg gegen eine Schätzung, A5) -->
        <label class="toggle">
          <input type="checkbox" data-role="reported" />
          <span>${t('readingsEntry.row.reported')}</span>
        </label>
        <button type="button" class="btn btn--ghost btn--sm" data-action="toggle-date"
          aria-expanded="false" aria-controls="rc-date-${escIdx(r)}">
          ${t('readingsEntry.row.otherDate')}
        </button>
        <button type="button" class="btn btn--ghost btn--sm" data-action="toggle-note"
          aria-expanded="false" aria-controls="rc-note-${escIdx(r)}">
          ${t('readingsEntry.row.addNote')}
        </button>
        <!-- v3.1.0 (MKT-08) — Foto als Beleg; capture öffnet am Handy die Kamera -->
        <label class="btn btn--ghost btn--sm reading-card__photo-btn">
          ${icon('kamera')} ${t('readingsEntry.photo.add')}
          <input type="file" accept="image/*" capture="environment" data-role="photo" class="sr-only" />
        </label>
      </div>

      <div class="reading-card__photo" data-role="photo-wrap" hidden>
        <img class="reading-card__thumb" data-role="photo-img" alt="${t('readingsEntry.photo.alt')}" />
        <button type="button" class="btn btn--ghost btn--sm" data-action="photo-remove">${t('readingsEntry.photo.remove')}</button>
        <span class="reading-card__ocr" data-role="ocr" aria-live="polite"></span>
      </div>

      <div class="reading-card__note" data-role="note-wrap" id="rc-note-${escIdx(r)}" hidden>
        <label class="field">
          <span class="field__label">${t('readingsEntry.row.note')}</span>
          <input class="input" data-role="note" type="text" ${maxAttr('readings', 'note')} placeholder="${t('readingsEntry.row.notePlaceholder')}" />
        </label>
      </div>

      <div class="infobox infobox--achtung reading-card__hint" data-role="hint" role="status" aria-live="polite" hidden></div>
    </article>
  `;
}

/**
 * v3.14.0 (Tor) — „Stand von der letzten Rechnung“: an einem Zähler ohne Stand freiwillig ein früherer Stand mit Datum,
 * gespeichert mit dem ersten (POST …/readings `previous`, beide oder keiner). Dann gibt es am ersten Tag Verbrauch, statt
 * auf die nächste Ablesung zu warten. Dorthin führen „Erster Stand“ in der Liste „Erste Schritte“ und „Ablesung fällig“.
 * @param {object} r  Zeile aus GET /api/readings-overview
 */
export const billOffered = (r) => !r.last_reading && !r.last_period && !(Number(r.reading_count) > 0);
function billHtml(r, today) {
  if (!billOffered(r)) return '';
  const i = escIdx(r);
  return `<fieldset class="reading-card__bill" data-role="bill">
        <legend class="reading-card__bill-title">${esc(t('readingsEntry.bill.legend'))}</legend>
        <div class="reading-card__bill-fields">
          <label class="field field--counter">
            <span class="field__label">${esc(t('readingsEntry.bill.counter', { unit: r.unit }))}</span>
            <input class="input" data-role="bill-counter" type="text" inputmode="decimal" autocomplete="off" aria-describedby="rc-bill-hint-${i} rc-bill-err-${i}" />
          </label>
          <label class="field field--date">
            <span class="field__label">${esc(t('readingsEntry.bill.date'))}</span>
            <input class="input" data-role="bill-date" type="date" min="1900-01-01" max="${esc(today)}" aria-describedby="rc-bill-err-${i}" />
          </label>
        </div>
        <p class="settings-field__hint" id="rc-bill-hint-${i}" data-role="bill-hint">${rich('readingsEntry.bill.hint')}</p>
        <div class="field-error" data-role="bill-error" id="rc-bill-err-${i}" role="alert" hidden></div>
      </fieldset>`;
}

/**
 * v3.14.0 (Tor) — die Felder „Stand von der letzten Rechnung“ einer Karte: beide leer → nichts; sonst beide nötig, der
 * Stand eine Zahl ab 0, das Datum vor dem Stand (dieselbe Regel prüft der Server, ReadingService::previousOf).
 * @returns {{previous: {date: string, counter: number}|null, error: string|null, field: Element|null}}
 */
export function billOf(card, date) {
  const cEl = card.querySelector('[data-role="bill-counter"]');
  const dEl = card.querySelector('[data-role="bill-date"]');
  if (!cEl || !dEl) return { previous: null, error: null, field: null };
  const raw = cEl.value.trim();
  const day = dEl.value;
  if (raw === '' && day === '') return { previous: null, error: null, field: null };
  if (raw === '') return { previous: null, error: t('readingsEntry.bill.counterMissing'), field: cEl };
  const counter = parseDecimal(raw);
  if (counter == null || counter < 0) return { previous: null, error: t('readingsEntry.error.invalidNumber'), field: cEl };
  if (!day) return { previous: null, error: t('readingsEntry.bill.dateMissing'), field: dEl };
  if (day >= date) return { previous: null, error: t('readingsEntry.bill.notEarlier', { date: fmt.date(date) }), field: dEl };
  return { previous: { date: day, counter }, error: null, field: null };
}

// Stabiler Index-Schlüssel pro Row (utility+meter), damit DOM-Re-Renders
// und State-Erhalt sauber zusammenpassen.
let __seqCounter = 0;
function escIdx(r) {
  if (typeof r.__seq === 'undefined') r.__seq = __seqCounter++;
  return String(r.__seq);
}

// A — Verbrauchs-Vorschau: Differenz zum letzten Stand + Tage seit der
// letzten Ablesung. Liefert null, wenn kein voriger Stand vorliegt.
// v3.13.0 (Paket K2e) — über readingPreview (lib/plausibility.js), dieselbe Regel wie der Dialog „+ Ablesung“. Ein
// Nachtrag (am oder vor dem letzten Stand) mit den geladenen Ständen des Zählers: seit dem Stand davor und bis zum Stand
// danach zum gewählten Datum. Ohne die Stände keine Vorschau (nicht gegen den späteren Stand).
export function previewText(r, value, dateVal, history = null) {
  if (value == null || Number.isNaN(value)) return null;
  const opts = { value, unit: r.unit, num: (n) => fmt.num(n, 3), view: 'readingsEntry' };
  if (history && needsHistory(r, dateVal)) {
    const n = neighbours(history.readings, history.meter, dateVal, value);   // v3.15.0 (#111) — mit dem Stand
    return readingPreview({ ...opts, date: dateVal, prev: n.prev, next: n.next, deviceChanged: n.deviceChanged, nextDeviceChanged: n.nextDeviceChanged });
  }
  const last = r.last_reading;
  if (!last || last.counter == null) return null;
  // v3.12.0 — Nachtrag vor dem letzten Stand: kein Vergleich mit dem späteren (wie rowIssues: `prev` nur, wenn älter)
  if (last.date && dateVal && dateVal < last.date) return null;
  const deviceChanged = !!(last.device_id && r.active_device_id && last.device_id !== r.active_device_id);
  return readingPreview({ ...opts, date: dateVal || todayIso(), prev: last, deviceChanged });
}

// v2.6.0 — Rückfragen zu einer Karte (lib/plausibility.js). Vergleichsbasis
// ist der letzte Stand aus der Übersicht; stammt er von einem anderen Gerät
// als dem eingebauten, ist ein kleinerer Wert der Tausch selbst.
// v3.12.0 — ein Nachtrag (am oder vor dem letzten Stand) wird wie im Dialog „+ Ablesung“ gegen den vorigen
// und den nächsten Stand ZUM GEWÄHLTEN DATUM geprüft (neighbours). Bis dahin kannte die Seite nur den letzten
// Stand: Ein Nachtrag hatte weder Vorgänger noch Nachfolger, ein Wert über dem nächsten oder unter dem vorigen
// ging ohne Rückfrage durch. Die Stände des Zählers lädt die Karte erst, wenn ein Nachtrag gewählt ist.
const needsHistory = (r, date) => !!(r.last_reading?.date && date && date <= r.last_reading.date);
function historyOf(r) {
  r.__history ??= Promise.all([api.readings(r.utility, r.meter_id), api.meters(r.utility)])
    .then(([readings, meters]) => ({ readings: readings || [], meter: (meters || []).find(m => m.id === r.meter_id) || null }))
    .catch(() => { r.__history = null; return null; });   // ohne Liste: wie bisher gegen den letzten Stand
  return r.__history;
}

// v3.13.0 (Paket K2e) — der Stand am gewählten Tag, den ein neuer ersetzt: eine Regel für Rückfrage, Speichern und die
// Erwartung nach dem Wetter (die alte Zahl bestimmt sie nicht mit, wie beim Vorschlag einer KI)
function rowSameDay(r, date, history = null) {
  if (history && needsHistory(r, date)) return history.readings.find(x => x.date === date && !x.is_future && x.id) || null;
  const last = r.last_reading;
  return last && last.date === date && last.id ? last : null;
}

function rowIssues(r, value, date, today, history = null, expected = null) {
  if (history && needsHistory(r, date)) {
    const sameDay = rowSameDay(r, date, history);
    return checkReading({ value, date, today, typical: r.typical_per_day ?? null, sameDay, ...neighbours(history.readings, history.meter, date, value), expected });
  }
  const last = r.last_reading;
  const sameDay = rowSameDay(r, date);
  const deviceChanged = !!(last?.device_id && r.active_device_id && last.device_id !== r.active_device_id);
  return checkReading({
    value, date, today,
    prev: last && last.date < date ? last : null,
    typical: r.typical_per_day ?? null,
    sameDay, deviceChanged, expected,
  });
}

// v3.13.0 (#65) — voriger Stand der Karte zum Datum (dieselbe Wahl wie rowIssues) und die Erwartung nach dem
// Wetter für den Abstand bis zum Datum, je Karte einmal geladen (wie im Dialog „+ Ablesung“); ohne Antwort die alte Regel
function rowPrev(r, date, history = null) {
  if (history && needsHistory(r, date)) return neighbours(history.readings, history.meter, date).prev;
  const last = r.last_reading;
  return last && last.date < date ? last : null;
}
// v3.13.0 (Paket K2e) — ohne den Stand, den ein neuer am selben Tag ersetzt (der Tag ist das Ende des Abstands)
const weatherOf = (r) => (r.__weather ??= weatherExpectations((from, to) => api.readingExpectation(r.utility, r.meter_id, from, to, rowSameDay(r, to, r.__historyValue || null)?.id ?? null)));

function bindRow(card, r) {
  if (!card) return;
  const counterEl = card.querySelector('[data-role="counter"]');
  const dateEl    = card.querySelector('[data-role="date"]');
  const hintEl    = card.querySelector('[data-role="hint"]');
  const previewEl = card.querySelector('[data-role="preview"]');
  const noteWrap  = card.querySelector('[data-role="note-wrap"]');

  const dateWrap = card.querySelector('[data-role="date-wrap"]');
  const dateBtn = card.querySelector('[data-action="toggle-date"]');
  dateBtn?.addEventListener('click', () => {
    const open = dateWrap.hidden;
    dateWrap.hidden = !open;
    dateBtn.setAttribute('aria-expanded', String(open));
    if (open) dateEl?.focus();
  });
  const errorEl = card.querySelector('[data-role="error"]');
  counterEl?.addEventListener('input', () => { if (errorEl && !errorEl.hidden) showFieldError(counterEl, errorEl, null); });
  // v3.14.0 (Tor) — „Stand von der letzten Rechnung“: der Fehler am Feld geht, sobald jemand dort etwas ändert
  const billErr = card.querySelector('[data-role="bill-error"]');
  const billFields = [...card.querySelectorAll('[data-role="bill-counter"], [data-role="bill-date"]')];
  billFields.forEach(el => el.addEventListener('input', () => { if (billErr && !billErr.hidden) billFields.forEach(f => showFieldError(f, billErr, null)); }));

  const noteBtn = card.querySelector('[data-action="toggle-note"]');
  noteBtn?.addEventListener('click', () => {
    const open = noteWrap.hidden; // wird gerade geöffnet
    noteWrap.hidden = !open;
    noteBtn.setAttribute('aria-expanded', String(open));
    noteBtn.textContent = open ? t('readingsEntry.row.hideNote') : t('readingsEntry.row.addNote');
    // Beim Aufklappen den Fokus ins Notizfeld setzen (Tastatur/Screenreader).
    if (open) card.querySelector('[data-role="note"]')?.focus();
  });

  // Gemeinsame Aktualisierung von Hinweis (Rückwärts-Wert) + Vorschau,
  // damit auch ein geändertes globales Datum die Vorschau neu rechnet.
  const update = () => {
    const raw = (counterEl?.value || '').trim();
    const v = parseDecimal(raw);
    if (v == null) {
      hintEl.hidden = true;
      previewEl.hidden = true;
      return;
    }
    // v2.6.0 — alle Rückfragen schon beim Tippen (vorher nur „kleiner")
    const date = dateEl?.value || todayIso();
    // Nachtrag: die Liste des Zählers einmal laden, dann neu prüfen
    if (needsHistory(r, date) && !r.__historyValue) {
      historyOf(r)?.then(h => { if (h && !r.__historyValue) { r.__historyValue = h; update(); } });
    }
    const history = r.__historyValue || null;
    const prevR = rowPrev(r, date, history);
    const wx = prevR ? weatherOf(r) : null;
    if (wx && !wx.has(prevR.date, date)) wx.load(prevR.date, date).then(() => { if (card.isConnected) update(); });
    const issues = rowIssues(r, v, date, todayIso(), history, wx ? wx.get(prevR.date, date) : null);
    hintEl.hidden = issues.length === 0;
    hintEl.textContent = issues.map(i => issueText(i, { unit: r.unit, date })).join(' · ');
    const prev = previewText(r, v, dateEl?.value, history);
    if (prev) { previewEl.hidden = false; previewEl.textContent = prev; }
    else      { previewEl.hidden = true; }
  };
  counterEl?.addEventListener('input', update);
  dateEl?.addEventListener('change', update);
  card.__update = update;

  // v3.1.0 (MKT-08) — Foto: verkleinern, Vorschau; mit Texterkennung gleich
  // hochladen und den erkannten Stand anbieten
  const photoEl = card.querySelector('[data-role="photo"]');
  const photoWrap = card.querySelector('[data-role="photo-wrap"]');
  const photoImg = card.querySelector('[data-role="photo-img"]');
  const ocrEl = card.querySelector('[data-role="ocr"]');
  const clearPhoto = () => {
    if (card.__photo?.url) URL.revokeObjectURL(card.__photo.url);
    card.__photo = null;
    photoWrap.hidden = true;
    photoImg.removeAttribute('src');
    ocrEl.textContent = '';
    if (photoEl) photoEl.value = '';
  };
  card.__clearPhoto = clearPhoto;
  card.querySelector('[data-action="photo-remove"]')?.addEventListener('click', clearPhoto);
  photoEl?.addEventListener('change', async () => {
    const file = photoEl.files?.[0];
    if (!file) return;
    let blob;
    try { blob = await shrinkPhoto(file); }
    catch { toastErr(t('readingsEntry.photo.unreadable')); photoEl.value = ''; return; }
    clearPhoto();
    card.__photo = { blob, url: URL.createObjectURL(blob), attachment_id: null };
    photoImg.src = card.__photo.url;
    photoWrap.hidden = false;
    if (!_ocrOn) return;
    const photo = card.__photo;
    try {
      ocrEl.textContent = t('readingsEntry.photo.uploading');
      photo.attachment_id = (await api.uploadAttachment(blob, 'reading_photo'))?.id ?? null;
      if (card.__photo !== photo || !photo.attachment_id) return;
      ocrEl.textContent = t('readingsEntry.ocr.reading');
      const res = await api.ocrReading(photo.attachment_id);
      if (card.__photo !== photo) return;
      if (res?.value == null) { ocrEl.textContent = t('readingsEntry.ocr.none'); return; }
      const shown = fmt.num(res.value, 3);
      ocrEl.innerHTML = `${esc(t('readingsEntry.ocr.found', { value: shown }))}
        <button type="button" class="btn btn--ghost btn--sm" data-action="ocr-apply">${t('readingsEntry.ocr.apply')}</button>`;
      ocrEl.querySelector('[data-action="ocr-apply"]').addEventListener('click', () => {
        counterEl.value = formatForInput(res.value);
        counterEl.dispatchEvent(new Event('input', { bubbles: true }));
        counterEl.focus();
        ocrEl.textContent = '';
      });
    } catch (e) {
      if (card.__photo !== photo) return;
      // ohne Netz: das Foto bleibt und geht mit dem Stand (Warteschlange)
      ocrEl.textContent = e.code === 'network' ? '' : t('readingsEntry.ocr.failed', { reason: e.message || '' });
    }
  });
}

// A11y (N1009): Der Status ist visuell nur eine Glyphe (✓/✗/…). Da die
// Status-Span eine aria-live-Region ist, würde ein Screenreader sonst „Häkchen"
// vorlesen. Wir trennen sichtbares Symbol (aria-hidden) und angesagten Klartext.
function setCardStatus(statusEl, kind) {
  if (!statusEl) return;
  const map = {
    saving:  { glyph: '…', cls: 'pending', label: t('readingsEntry.status.saving') },
    saved:   { glyph: icon('haken', { size: 16 }), cls: 'ok',      label: t('readingsEntry.status.saved') },
    failed:  { glyph: icon('kreuz', { size: 16 }), cls: 'err',     label: t('readingsEntry.status.failed') },
    invalid: { glyph: icon('kreuz', { size: 16 }), cls: 'err',     label: t('readingsEntry.status.invalid') },
    held:    { glyph: icon('achtung', { size: 16 }), cls: 'warn',    label: t('readingsEntry.status.held') },
    queued:  { glyph: icon('warten', { size: 16 }), cls: 'warn',   label: t('readingsEntry.queue.queued') },
  };
  const s = map[kind];
  if (!s) return;
  statusEl.className = 'reading-card__status reading-card__status--' + s.cls;
  statusEl.innerHTML = `<span aria-hidden="true">${s.glyph}</span><span class="sr-only">${esc(s.label)}</span>`;
}

// ── v3.1.0 (Paket H3, B2) — Zähler mit Verbrauch je Zeitraum ──────────
// Statt eines Stands: Monat und Verbrauch, etwa aus der monatlichen
// Verbrauchsinfo des Messdienstes (HeizkostenV § 6a), dazu auf Wunsch deren
// Vergleichswerte. Vorbelegt ist der Monat nach dem letzten Zeitraum, sonst
// der Vormonat.

function nextPeriodMonth(r) {
  const to = r.last_period?.to;
  const d = to ? new Date(to + 'T12:00:00') : new Date();
  if (to) d.setDate(d.getDate() + 1); else d.setMonth(d.getMonth() - 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

function renderPeriodRow(r) {
  const unit = r.consumption_unit || r.unit;
  const last = r.last_period;
  const lastStr = last
    ? `${fmt.date(last.from)} – ${fmt.date(last.to)}: ${fmt.num(last.value, 3)} ${esc(unit)}`
    : t('readingsEntry.row.lastNone');
  const i = escIdx(r);
  return `
    <article class="reading-card reading-card--period" data-row-index="${i}" data-utility="${esc(r.utility)}" data-meter-id="${esc(r.meter_id)}" data-capture="period" aria-labelledby="rc-name-${i}">
      <div class="reading-card__head">
        <span class="reading-card__icon" aria-hidden="true">${readingGlyph(r)}</span>
        <div class="reading-card__title">
          <div class="reading-card__name" id="rc-name-${i}">${esc(r.meter_name)}</div>
          <div class="reading-card__sub">${esc(r.utility_label)} · ${t('readingsEntry.period.kind')}</div>
        </div>
        <span class="reading-card__status" data-role="status" aria-live="polite"></span>
      </div>
      <div class="reading-card__last">${t('readingsEntry.period.lastLabel')} <strong>${lastStr}</strong></div>
      <div class="reading-card__inputs reading-card__inputs--period">
        <label class="field field--date">
          <span class="field__label">${t('readingsEntry.period.month')}</span>
          <input class="input" data-role="month" type="month" value="${esc(nextPeriodMonth(r))}" />
        </label>
        <label class="field field--counter">
          <span class="field__label">${t('readingsEntry.period.value', { unit: esc(unit) })}</span>
          <input class="input input--counter" data-role="counter" type="text" inputmode="decimal" autocomplete="off" aria-describedby="rc-err-${i}" />
        </label>
      </div>
      <div class="field-error" data-role="error" id="rc-err-${i}" role="alert" hidden></div>
      ${/* v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App (freiwillige Vergleichswerte, kein Pflichtfeld) */ ''}
      ${foldHtml({ id: `rc-ref-${i}-head`, level: 3, flat: true, cls: 'reading-card__ref', role: 'reading-ref', title: t('readingsEntry.period.reference'), body: `
        <div class="reading-card__inputs">
          ${['prev_month', 'prev_year_month', 'average_user'].map(f => `
          <label class="field field--counter">
            <span class="field__label">${t('readingsEntry.period.ref.' + f, { unit: esc(unit) })}</span>
            <input class="input" data-ref="${f}" type="text" inputmode="decimal" autocomplete="off" />
          </label>`).join('')}
        </div>` })}
      <div class="reading-card__extras">
        <span class="toggle-wrap">
          <label class="toggle"><input type="checkbox" data-role="estimated" /><span>${t('readingsEntry.row.estimated')}</span></label>
        </span>
        <button type="button" class="btn btn--ghost btn--sm" data-action="toggle-note" aria-expanded="false" aria-controls="rc-note-${i}">${t('readingsEntry.row.addNote')}</button>
      </div>
      <div class="reading-card__note" data-role="note-wrap" id="rc-note-${i}" hidden>
        <label class="field">
          <span class="field__label">${t('readingsEntry.row.note')}</span>
          <input class="input" data-role="note" type="text" ${maxAttr('readings', 'note')} placeholder="${t('readingsEntry.row.notePlaceholder')}" />
        </label>
      </div>
    </article>`;
}

function bindPeriodRow(card, r) {
  if (!card) return;
  const noteWrap = card.querySelector('[data-role="note-wrap"]');
  const noteBtn = card.querySelector('[data-action="toggle-note"]');
  noteBtn?.addEventListener('click', () => {
    const open = noteWrap.hidden;
    noteWrap.hidden = !open;
    noteBtn.setAttribute('aria-expanded', String(open));
    noteBtn.textContent = open ? t('readingsEntry.row.hideNote') : t('readingsEntry.row.addNote');
    if (open) card.querySelector('[data-role="note"]')?.focus();
  });
  const counterEl = card.querySelector('[data-role="counter"]');
  const errorEl = card.querySelector('[data-role="error"]');
  counterEl?.addEventListener('input', () => { if (errorEl && !errorEl.hidden) showFieldError(counterEl, errorEl, null); });
}

async function trySavePeriodCard(card, r) {
  const counterEl = card.querySelector('[data-role="counter"]');
  const statusEl = card.querySelector('[data-role="status"]');
  const errorEl = card.querySelector('[data-role="error"]');
  const raw = (counterEl?.value || '').trim();
  if (raw === '') return { status: 'skip' };
  const value = parseDecimal(raw);
  const month = card.querySelector('[data-role="month"]')?.value || '';
  if (value == null || value < 0 || !/^\d{4}-\d{2}$/.test(month)) {
    setCardStatus(statusEl, 'invalid');
    showFieldError(null, errorEl, t('readingsEntry.error.invalidNumber'));
    return { status: 'fail' };
  }
  const reference = {};
  for (const el of card.querySelectorAll('[data-ref]')) {
    const v = parseDecimal(el.value.trim());
    if (v != null && v >= 0) reference[el.dataset.ref] = v;
  }
  const data = {
    meter_id: r.meter_id, month, value,
    is_estimated: !!card.querySelector('[data-role="estimated"]')?.checked,
    note: card.querySelector('[data-role="note"]')?.value || '',
    ...(Object.keys(reference).length ? { reference } : {}),
  };
  card.__clientRef ??= outbox.newClientRef();
  const reset = () => {
    showFieldError(null, errorEl, null);
    counterEl.value = '';
    card.querySelectorAll('[data-ref]').forEach(el => { el.value = ''; });
    const n = card.querySelector('[data-role="note"]'); if (n) n.value = '';
    card.__clientRef = null;
  };
  setCardStatus(statusEl, 'saving');
  try {
    const p = await api.createPeriod(r.utility, { ...data, client_ref: card.__clientRef });
    setCardStatus(statusEl, 'saved');
    reset();
    r.last_period = { from: p.from, to: p.to, value: p.value };
    const monthEl = card.querySelector('[data-role="month"]');
    if (monthEl) monthEl.value = nextPeriodMonth(r);
    return { status: 'ok', createdId: p.duplicate ? null : p.id, kind: 'period', delta: `${r.utility_label} ${fmt.num(value, 3)} ${r.consumption_unit || r.unit}` };
  } catch (e) {
    if (e.code === 'network' || e.code === 'timeout') {
      try {
        await outbox.enqueue({
          kind: 'period', client_ref: card.__clientRef, utility: r.utility, meter_id: r.meter_id,
          meter_label: `${r.utility_label} · ${r.meter_name}`, unit: r.consumption_unit || r.unit,
          date: month + '-01', month, counter: value, note: data.note, is_estimated: data.is_estimated,
          reference: data.reference || null,
        });
        setCardStatus(statusEl, 'queued');
        reset();
        return { status: 'queued' };
      } catch { /* kein IndexedDB */ }
    }
    setCardStatus(statusEl, 'failed');
    showFieldError(null, errorEl, e.message || t('readingsEntry.error.unknown'));
    return { status: 'fail' };
  }
}

async function trySaveCard(card, r, today = todayIso()) {
  if (r.capture === 'period') return trySavePeriodCard(card, r);
  const counterEl   = card.querySelector('[data-role="counter"]');
  const dateEl      = card.querySelector('[data-role="date"]');
  const estimatedEl = card.querySelector('[data-role="estimated"]');
  const noteEl      = card.querySelector('[data-role="note"]');
  const statusEl    = card.querySelector('[data-role="status"]');

  const errorEl     = card.querySelector('[data-role="error"]');

  const raw = (counterEl?.value || '').trim();
  if (raw === '') return { status: 'skip' }; // Leer = nichts speichern

  // v2.5.3 — Textfeld + eigener Parser statt type="number": Dort kam „12345,6"
  // je nach Browser als leerer Wert an, und die Karte galt still als „leer".
  const counter = parseDecimal(raw);
  if (counter == null || counter < 0) {
    setCardStatus(statusEl, 'invalid');
    // v2.12.0 (Review UI-15) — der Grund steht am Feld; bis v2.11 nur im
    // title des ✗, auf dem iPhone unsichtbar
    showFieldError(null, errorEl, t('readingsEntry.error.invalidNumber'));
    counterEl?.setAttribute('aria-invalid', 'true');
    return { status: 'fail' };
  }
  const date = dateEl?.value || today;
  // v3.14.0 (Tor) — „Stand von der letzten Rechnung“ (nur an einem Zähler ohne Stand): beide Felder oder keins, früher
  const bill = billOf(card, date);
  if (bill.error) {
    setCardStatus(statusEl, 'invalid');
    showFieldError(bill.field, card.querySelector('[data-role="bill-error"]'), bill.error);
    return { status: 'fail' };
  }
  const previous = bill.previous;

  // v2.6.0 — Rückfrage je auffälliger Karte, mit Zählername im Titel. Wer
  // ablehnt, behält die Eingabe; die Karte ist markiert und wird nachgemeldet.
  // v3.14.0 (Tor) — mit dem Stand von der Rechnung als vorigem Stand (dieselben Rückfragen wie zwischen zwei Ständen)
  const history = needsHistory(r, date) ? (r.__historyValue || await historyOf(r)) : null;
  if (history && !r.__historyValue) r.__historyValue = history;   // v3.13.0 (Paket K2e) — auch für den Ausschluss in weatherOf
  const prevR = previous || rowPrev(r, date, history);
  const expected = prevR ? await weatherOf(r).load(prevR.date, date) : null;   // v3.13.0 (#65)
  const issues = previous
    ? checkReading({ value: counter, date, today, prev: previous, typical: r.typical_per_day ?? null, sameDay: null, expected })
    : rowIssues(r, counter, date, today, history, expected);
  if (issues.length) {
    const ok = await confirmIssues(issues, {
      unit: r.unit, date, utility: r.utility,
      title: `${r.utility_label} · ${r.meter_name}`,
    });
    if (!ok) { setCardStatus(statusEl, 'held'); return { status: 'held' }; }
  }
  const last = previous || r.last_reading;
  const delta = last && last.counter != null && (!last.date || last.date < date)
    ? `${r.utility_label} ${counter - Number(last.counter) < 0 ? '−' : '+'}${fmt.num(Math.abs(counter - Number(last.counter)), 3)} ${r.unit}`
    : null;
  const replace = issues.find(i => i.type === 'sameDay')?.reading ?? null;

  setCardStatus(statusEl, 'saving');

  const reportedEl = card.querySelector('[data-role="reported"]');
  const data = {
    meter_id:     r.meter_id,
    date,
    counter,
    note:         noteEl?.value || '',
    is_estimated: !!estimatedEl?.checked,
    // v3.11.0 (Paket rechnung) — „an den Versorger gemeldet“: heute (der Tag der Meldung, nicht der Ablesung)
    ...(reportedEl?.checked ? { reported_on: today } : {}),
    ...(previous ? { previous } : {}),   // v3.14.0 (Tor) — Stand von der letzten Rechnung, mit dem ersten gespeichert
  };
  // v3.1.0 (FE-32) — eine Kennung je Erfassung: Kommt die Antwort nicht an
  // (Zeitlimit) und der Stand wird erneut gesendet, legt der Server keinen
  // zweiten an.
  card.__clientRef ??= outbox.newClientRef();
  const photo = card.__photo;
  const resetCard = () => {
    showFieldError(null, errorEl, null);
    counterEl?.removeAttribute('aria-invalid');
    // Eingabe zurücksetzen, damit Doppel-Save nicht doppelt schreibt.
    if (counterEl) counterEl.value = '';
    if (noteEl)    noteEl.value = '';
    if (estimatedEl) estimatedEl.checked = false;
    if (reportedEl) reportedEl.checked = false;
    card.__clientRef = null;
    card.__clearPhoto?.();
    // v3.14.0 (Tor) — Felder „Stand von der letzten Rechnung“ leeren (wartet der Stand in der Warteschlange, bleibt das Feld
    // für „Bearbeiten“; gespeichert, geht es unten)
    card.querySelectorAll('[data-role="bill-counter"], [data-role="bill-date"]').forEach(el => { el.value = ''; });
    // Vorschau/Hinweis dieser Karte zurücksetzen.
    card.__update?.();
  };
  try {
    if (photo && !photo.attachment_id) photo.attachment_id = (await api.uploadAttachment(photo.blob, 'reading_photo'))?.id ?? null;
    if (photo?.attachment_id) data.attachment_id = photo.attachment_id;
    let createdId = null;
    const alsoCreated = [];   // v3.14.0 (Tor) — der Stand von der Rechnung geht mit „Rückgängig“ mit
    if (replace) await api.updateReading(r.utility, replace.id, data);   // ersetzen statt doppeln
    else {
      const res = await api.createReading(r.utility, { ...data, client_ref: card.__clientRef });
      createdId = res?.id ?? null;
      if (res?.previous?.id) alsoCreated.push(res.previous.id);
    }
    setCardStatus(statusEl, 'saved');
    resetCard();
    // v3.14.0 (Tor) — der Zähler hat jetzt einen Stand: das Feld „Stand von der letzten Rechnung“ geht
    card.querySelector('[data-role="bill"]')?.remove();
    return { status: 'ok', createdId, alsoCreated, delta };
  } catch (e) {
    // v3.1.0 — keine Verbindung (oder keine Antwort): einreihen statt verlieren
    if (e.code === 'network' || e.code === 'timeout') {
      try {
        await outbox.enqueue({
          client_ref: card.__clientRef, utility: r.utility, meter_id: r.meter_id,
          meter_label: `${r.utility_label} · ${r.meter_name}`, unit: r.unit,
          ...data, attachment_id: data.attachment_id ?? null,
          photo_blob: photo && !photo.attachment_id ? photo.blob : null,
          resolve: replace ? 'replace' : null,
        });
        setCardStatus(statusEl, 'queued');
        resetCard();
        return { status: 'queued' };
      } catch { /* kein IndexedDB: wie bisher als Fehler melden */ }
    }
    setCardStatus(statusEl, 'failed');
    showFieldError(null, errorEl, e.message || t('readingsEntry.error.unknown'));
    return { status: 'fail' };
  }
}

// v3.1.0 (FE-32) — „Noch nicht gespeichert": wartende, fehlgeschlagene und
// strittige Stände mit ihren Aktionen
async function renderOutbox(el, rows, listEl, today) {
  if (!el) return;
  const items = await outbox.list();
  el.hidden = items.length === 0;
  if (!items.length) { el.innerHTML = ''; return; }
  const waiting = items.filter(i => i.status === 'waiting').length;
  const line = (i) => {
    const when = i.kind === 'period' ? esc(i.month || '') : fmt.date(i.date);
    const what = `${esc(i.meter_label || i.meter_id)} · ${fmt.num(i.counter, 3)} ${esc(i.unit || '')} · ${when}${i.photo_blob || i.attachment_id ? ` · ${icon('kamera', { size: 16 })}` : ''}`;
    const ref = esc(i.client_ref);
    let state, actions = '';
    if (i.status === 'conflict') {
      state = esc(t('readingsEntry.queue.conflict', { date: fmt.date(i.date), value: fmt.num(i.conflict?.counter, 3) }));
      actions = `<button type="button" class="btn btn--sm" data-outbox="replace" data-ref="${ref}">${t('readingsEntry.queue.replace')}</button>
        <button type="button" class="btn btn--ghost btn--sm" data-outbox="keep" data-ref="${ref}">${t('readingsEntry.queue.keep')}</button>`;
    } else if (i.status === 'failed') {
      state = esc(t('readingsEntry.queue.failed', { reason: i.last_error || '' }));
      actions = `<button type="button" class="btn btn--ghost btn--sm" data-outbox="edit" data-ref="${ref}">${t('readingsEntry.queue.edit')}</button>
        <button type="button" class="btn btn--ghost btn--sm" data-outbox="discard" data-ref="${ref}">${t('readingsEntry.queue.discard')}</button>`;
    } else {
      state = esc(t('readingsEntry.queue.queued'));
      actions = `<button type="button" class="btn btn--ghost btn--sm" data-outbox="discard" data-ref="${ref}">${t('readingsEntry.queue.discard')}</button>`;
    }
    return `<li class="outbox-item outbox-item--${esc(i.status)}"><div><strong>${what}</strong><div class="muted">${state}</div></div><div class="outbox-item__actions">${actions}</div></li>`;
  };
  el.innerHTML = `
    <h2 class="card__title">${t('readingsEntry.queue.title')}</h2>
    ${waiting ? `<p class="muted">${esc(tp('readingsEntry.queue.waitingN', waiting))}</p>` : ''}
    <ul class="outbox-list">${items.map(line).join('')}</ul>
    ${waiting ? `<button type="button" class="btn btn--sm" data-outbox="send">${t('readingsEntry.queue.sendNow')}</button>` : ''}`;
  el.onclick = async (ev) => {
    const btn = ev.target.closest('[data-outbox]');
    if (!btn) return;
    const ref = btn.dataset.ref;
    const action = btn.dataset.outbox;
    if (action === 'discard' || action === 'keep') await outbox.remove(ref);
    if (action === 'replace') await outbox.resolve(ref, 'replace');
    if (action === 'edit') {
      // zurück in die Karte; von dort wie gewohnt speichern
      const item = items.find(i => i.client_ref === ref);
      const card = item && listEl.querySelector(`.reading-card[data-utility="${CSS.escape(item.utility)}"][data-meter-id="${CSS.escape(item.meter_id)}"]`);
      if (card) {
        card.querySelector('[data-role="counter"]').value = formatForInput(item.counter);
        const d = card.querySelector('[data-role="date"]');
        if (d) { d.value = item.date; card.querySelector('[data-role="date-wrap"]').hidden = item.date === today; }
        const mo = card.querySelector('[data-role="month"]');
        if (mo && item.month) mo.value = item.month;
        const n = card.querySelector('[data-role="note"]');
        if (n) n.value = item.note || '';
        card.querySelector('[data-role="estimated"]').checked = !!item.is_estimated;
        const rep = card.querySelector('[data-role="reported"]');   // v3.11.0 (Paket rechnung)
        if (rep) rep.checked = !!item.reported_on;
        // v3.14.0 (Tor) — der Stand von der letzten Rechnung geht mit zurück (das Feld bleibt, solange nichts gespeichert ist)
        const bc = card.querySelector('[data-role="bill-counter"]');
        const bd = card.querySelector('[data-role="bill-date"]');
        if (bc && bd) { bc.value = item.previous ? formatForInput(item.previous.counter) : ''; bd.value = item.previous?.date || ''; }
        for (const [k, v] of Object.entries(item.reference || {})) {
          const el = card.querySelector(`[data-ref="${k}"]`);
          if (el) el.value = formatForInput(v);
        }
        // das Foto geht mit zurück (Blob oder schon hochgeladener Beleg)
        if (item.photo_blob || item.attachment_id) {
          card.__clearPhoto?.();
          const img = card.querySelector('[data-role="photo-img"]');
          card.__photo = { blob: item.photo_blob || null, attachment_id: item.attachment_id || null,
            url: item.photo_blob ? URL.createObjectURL(item.photo_blob) : null };
          img.src = card.__photo.url || api.attachmentUrl(item.attachment_id);
          card.querySelector('[data-role="photo-wrap"]').hidden = false;
        }
        card.__update?.();
        card.scrollIntoView?.({ block: 'center' });
        card.querySelector('[data-role="counter"]').focus({ preventScroll: true });
      }
      await outbox.remove(ref);
    }
    if (action === 'send' || action === 'replace') {
      const r = await outbox.flush(api).catch(() => null);
      if (r?.sent) {
        toastOk(tp('readingsEntry.queue.sent', r.sent));
        await refreshLastReadings(listEl, rows, today);
      } else if (r?.stopped === 'offline') {
        toastErr(t('readingsEntry.queue.stillOffline'));
      }
    }
  };
}

// Nach erfolgreichem Speichern den „letzter Stand"-Anker auf den
// frisch gespeicherten Wert heben, damit weitere Eingaben gegen die
// neue Baseline validieren — ohne erneuten Aggregat-Fetch.
async function refreshLastReadings(listEl, rows, today) {
  try {
    const data = await api.readingsOverview();
    const fresh = Array.isArray(data?.rows) ? data.rows : [];
    const byKey = new Map(fresh.map(f => [f.utility + ':' + f.meter_id, f]));
    rows.forEach((r) => {
      const next = byKey.get(r.utility + ':' + r.meter_id);
      if (!next) return;
      r.last_reading      = next.last_reading;
      r.__history = null; r.__historyValue = null;   // v3.12.0 — die Liste für Nachträge ist jetzt alt
      r.expected_next_min = next.expected_next_min;
      r.typical_per_day   = next.typical_per_day;
      r.active_device_id  = next.active_device_id;
      const card = listEl.querySelector(`[data-row-index="${r.__seq}"]`);
      if (!card) return;
      const lastEl = card.querySelector('.reading-card__last');
      // v3.1.0 (H3) — Zeitraum-Zähler: letzter Zeitraum statt letzter Stand
      if (r.capture === 'period') {
        r.last_period = next.last_period;
        const unit = r.consumption_unit || r.unit;
        if (lastEl) {
          lastEl.innerHTML = `${t('readingsEntry.period.lastLabel')} <strong>${next.last_period
            ? `${fmt.date(next.last_period.from)} – ${fmt.date(next.last_period.to)}: ${fmt.num(next.last_period.value, 3)} ${esc(unit)}`
            : t('readingsEntry.row.lastNone')}</strong>`;
        }
        return;
      }
      // v2.12.0 — nach „Rückgängig" kann der Stand wieder leer sein
      if (lastEl) {
        lastEl.innerHTML = `${t('readingsEntry.row.lastLabel')} <strong>${next.last_reading
          ? `${fmt.num(next.last_reading.counter, 3)} ${esc(r.unit)} · ${fmt.date(next.last_reading.date)}`
          : t('readingsEntry.row.lastNone')}</strong>`;
      }
      card.__update?.();
    });
  } catch { /* still */ }
}

export function cleanup() {
  _offOutbox?.();
  _offOutbox = null;
}
