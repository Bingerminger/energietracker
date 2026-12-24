// =====================================================================
// v3.9.0 (GitHub #38) — Heizgrenze-Vorschlag dort, wo seine Folgen sichtbar
// sind: „Zu tun“ auf der Übersicht, Saldo-Karte, Prognose und Werkstatt.
//
// Bis v3.7 stand der Vorschlag nur in der Analyse. Auf echten Daten stimmte
// die Gas-Prognose erst halbwegs, nachdem der Maintainer ihn dort gefunden und
// übernommen hatte: Prognose, Saldo und Abschlag hängen am Heizmodell. Eine
// Quelle für Texte und Knöpfe, damit alle Stellen dasselbe sagen:
//   GET …/heat-limit (ConsumptionService::heatLimitSuggestion + heatLimitEffect)
//   PATCH …/meters/{id} bzw. …/meter-groups/{id} mit `hdd_base_temp`,
//   danach „Rückgängig“ (vorheriger Wert oder leer = Standard).
// =====================================================================
import { api } from '../api.js';
import { t } from './i18n.js';
import { fmt, escapeHtml } from './format.js';
import { balanceRangeEnds, tHtml } from './semantics.js';
import { currentLevel } from './levels.js';   // v3.9.0 (Skeptiker N4) — Einsteiger kurz
import { foldHtml, wireFolds } from './blocks.js';   // v3.15.0 (Feinschliff F4) — Herleitung im einen Aufklapper
import { toastErr, toastOk, toastUndo } from '../components/toast.js';

/** Eine Gruppe (Gruppenvertrag) statt eines Zählers? IDs nach MeterService::createGroup. */
export const isGroupId = (id) => String(id || '').startsWith('g_');

/**
 * v3.9.0 (Skeptiker N5) — der Heizgrenze-Vorschlag kennt eine Art Aufschub: „Nicht jetzt“ bis neue
 * Monate gemessen sind (die Empfehlung trägt den Datenstand in ihrer ID), höchstens ein Jahr. So
 * in „Zu tun“ und in den Empfehlungen; dort stand bis dahin daneben „30 Tage ausblenden“.
 */
export const isHeatLimitRec = (r) => String(r?.id || '').startsWith('r_heat_limit_');
export const HEAT_LIMIT_LATER_DAYS = 365;
export function heatLimitLaterUntil(now = Date.now()) {
  return new Date(now + HEAT_LIMIT_LATER_DAYS * 86400000).toISOString().slice(0, 10);
}

const memo = new Map();

/**
 * Vorschlag eines Zählers oder einer Gruppe (`heat_limit` oder null). Nur
 * gleichzeitige Anfragen teilen sich eine Antwort (Prognose und Werkstatt fragen
 * beide); nach wenigen Sekunden fragt die nächste Ansicht neu, damit nach dem
 * Speichern eines Zählers kein alter Stand stehen bleibt. `fresh` erzwingt es.
 */
export function loadHeatLimit(utility, id, { fresh = false } = {}) {
  const key = `${utility}|${id}`;
  if (fresh) memo.delete(key);
  if (!memo.has(key)) {
    memo.set(key, api.heatLimit(utility, id, isGroupId(id)).then(r => r?.heat_limit ?? null).catch(() => null));
    setTimeout(() => memo.delete(key), 3000);
  }
  return memo.get(key);
}

const deg = (v) => fmt.num(Number(v), 1);
const pct = (v) => v == null ? '–' : fmt.pct(Number(v), 0);

/** Vorher und nachher: Streuung je Monat und Grundlast im Sommer (je Tag). */
export function heatLimitFacts(h, unit = 'kWh') {
  if (!h?.before || !h?.after) return [];
  const out = [t('heatLimit.fit', { best: deg(h.best), now: pct(h.before.ratio), then: pct(h.after.ratio) })];
  const b = h.before, a = h.after;
  const now = b.base_per_day ?? b.model_per_day;
  const then = a.base_per_day ?? a.model_per_day;
  if (now != null && then != null && b.measured_per_day != null) {
    out.push(t('heatLimit.baseLoad', { best: deg(h.best), unit, now: fmt.num(now, 1), then: fmt.num(then, 1), measured: fmt.num(b.measured_per_day, 1) }));
  }
  if (Array.isArray(h.range) && h.range[1] - h.range[0] > 0.01) {
    out.push(t('heatLimit.range', { from: deg(h.range[0]), to: deg(h.range[1]) }));
  }
  return out;
}

// Saldo in Worten wie die Saldo-Karte (positiv = Nachzahlung); eine Spanne, wo die Schätzung unsicher ist.
// v3.12.0 (M4) — `html`: als fertiges HTML, jeder Betrag in der Farbe seines Vorzeichens (Sichtung S1)
function balanceWords(side, { html = false } = {}) {
  const plain = (v) => Math.abs(v) < 1 ? t('balanceUncertain.even')
    : t(v > 0 ? 'balanceUncertain.due' : 'balanceUncertain.credit', { amount: t('report.fmt.approx', { amount: fmt.eur0(Math.abs(v)) }) });
  const word = !html ? plain
    : (v) => (Math.abs(v) < 1 ? escapeHtml(plain(v)) : `<span class="${v > 0 ? 'ton-fehler' : 'ton-ok'}">${escapeHtml(plain(v))}</span>`);
  const r = Array.isArray(side?.balance_range) ? side.balance_range.map(Number) : null;
  if (r && r.length === 2 && r.every(Number.isFinite)) {
    // v3.9.0 (Paket doku) — Lesereihenfolge wie an der Saldo-Karte (zwei Guthaben: kleineres zuerst)
    const [a, b] = balanceRangeEnds(r);
    return html ? tHtml('heatLimit.effect.between', {}, { low: word(a), high: word(b) }) : t('heatLimit.effect.between', { low: word(a), high: word(b) });
  }
  return side?.balance != null ? word(Number(side.balance)) : '–';
}

function advanceWords(side) {
  const r = side?.advance_range;
  if (Array.isArray(r) && r.length === 2) return t('heatLimit.effect.advanceRange', { low: fmt.eur0(r[0]), high: fmt.eur0(r[1]) });
  if (side?.advance != null) return t('heatLimit.effect.advanceValue', { amount: fmt.eur0(side.advance) });
  return t('heatLimit.effect.noAdvance');
}

/**
 * Wirkung auf erwarteten Saldo und Abschlag des laufenden Vertrags (oder leer).
 * @param {object} h
 * @param {{html?: boolean}} [o]  html: fertiges HTML mit den Salden in Farbe, sonst Text
 */
export function heatLimitEffect(h, { html = false } = {}) {
  const e = h?.effect;
  if (!e?.before || !e?.after) return [];
  const params = { date: e.until ? fmt.date(e.until) : '–', best: deg(h.best) };
  const out = [html
    ? tHtml('heatLimit.effect.balance', params, { before: balanceWords(e.before, { html }), after: balanceWords(e.after, { html }) })
    : t('heatLimit.effect.balance', { ...params, before: balanceWords(e.before), after: balanceWords(e.after) })];
  const changed = advanceWords(e.before) !== advanceWords(e.after);
  if (changed) {
    const line = t('heatLimit.effect.advance', { best: deg(h.best), before: advanceWords(e.before), after: advanceWords(e.after),
      current: e.current_advance != null ? fmt.eur0(e.current_advance) : '–' });
    out.push(html ? escapeHtml(line) : line);
  }
  return out;
}

/**
 * v3.9.0 (Skeptiker N4) — für Einsteiger: ein Satz ohne Fachwörter, dazu die Wirkung auf den
 * erwarteten Saldo und (wenn er sich ändert) den passenden Abschlag. Die Fachzeilen
 * (heatLimitFacts, heatLimitEffect) stehen aufklappbar darunter.
 */
export function heatLimitBeginnerLines(h, { html = false } = {}) {
  const out = [t('heatLimit.beginner.sentence', { best: deg(h.best) })];
  const e = h?.effect;
  if (!e?.before || !e?.after) return out;
  const date = e.until ? fmt.date(e.until) : '–';
  if (html) {
    out[0] = escapeHtml(out[0]);
    out.push(tHtml('heatLimit.beginner.balance', { date }, { before: balanceWords(e.before, { html }), after: balanceWords(e.after, { html }) }));
  } else {
    out.push(t('heatLimit.beginner.balance', { date, before: balanceWords(e.before), after: balanceWords(e.after) }));
  }
  const has = (side) => side?.advance != null || Array.isArray(side?.advance_range);
  const before = advanceWords(e.before), after = advanceWords(e.after);
  if (has(e.after) && before !== after) {
    const line = t(has(e.before) ? 'heatLimit.beginner.advance' : 'heatLimit.beginner.advanceOnly', { before, after });
    out.push(html ? escapeHtml(line) : line);
  }
  return out;
}

/**
 * Hinweis mit Knopf für Saldo-Karte und Prognose (`context`: balance, forecast; bis v3.15.0 auch workshop, die Werkstatt
 * je Zähler, mit ihr entfallen). Leer ohne Vorschlag.
 */
export function heatLimitHintHtml(h, { context = 'balance', unit = 'kWh', id = '', label = '', beginner = currentLevel() === 'beginner' } = {}) {
  if (!h?.suggest || h.best == null) return '';
  const group = isGroupId(id);
  const lines = [...heatLimitFacts(h, unit).map(escapeHtml), ...(context === 'balance' ? heatLimitEffect(h, { html: true }) : []),
    escapeHtml(t(group ? 'heatLimit.scopeGroup' : 'heatLimit.scope'))];
  const button = `<button type="button" class="btn btn--sm btn--primary" data-role="heat-limit-hint-apply" data-value="${escapeHtml(String(h.best))}">${escapeHtml(t(group ? 'heatLimit.applyGroup' : 'heatLimit.apply'))}</button>`;
  const head = `${escapeHtml(t(`heatLimit.hint.${context}`))} <strong>${escapeHtml(t('heatLimit.title', { best: deg(h.best) }))}.</strong>`;
  // v3.15.0 (Feinschliff F4, A5-11) — die Herleitung (Güte vorher und nachher, Grundlast, Spanne) im einen Aufklapper, zu;
  // sichtbar bleiben Kernsatz und Knopf. Bis dahin stand sie in Saldo, Prognose und Werkstatt jedes Mal ganz da (über
  // 500 Zeichen klein); ausführlich steht sie in der Analyse.
  const more = (body) => foldHtml({ id: `heat-limit-more-${context}-${String(id || 'x').replace(/[^a-z0-9_-]/gi, '')}`, level: 3,
    title: t('heatLimit.beginner.more'), body, flat: true, cls: 'heat-limit-hint__more', role: 'heat-limit-more' });
  // v3.9.0 (Skeptiker N4, Runde 2) — Einsteiger: wie in „Zu tun“ kurz (ein Satz, Wirkung, Knopf), die Fachzeilen aufklappbar
  if (beginner) {
    return `<div class="infobox infobox--info heat-limit-hint" data-role="heat-limit-hint" data-context="${escapeHtml(context)}" data-variant="beginner">
      <p><strong>${escapeHtml(label ? t('heatLimit.beginner.title', { label }) : t('heatLimit.beginner.titlePlain'))}</strong></p>
      <p class="small">${heatLimitBeginnerLines(h, { html: true }).join(' ')}</p>
      ${button}
      ${more(`<p class="small">${head} ${lines.join(' ')}</p>`)}
    </div>`;
  }
  return `<div class="infobox infobox--info heat-limit-hint" data-role="heat-limit-hint" data-context="${escapeHtml(context)}">
      <p>${head}</p>
      ${button}
      ${more(`<p class="small">${lines.join(' ')}</p>`)}
    </div>`;
}

/**
 * Heizgrenze übernehmen (nur dieser Zähler bzw. diese Gruppe), mit
 * „Rückgängig“: zurück auf die eigene Grenze von vorher oder auf den Standard.
 * `previous`: die eigene Grenze vorher (null = keine).
 */
export async function applyHeatLimit({ utility, id, value, previous = null, onChange = () => {} }) {
  const group = isGroupId(id);
  const patch = (v) => group ? api.updateMeterGroup(utility, id, { hdd_base_temp: v }) : api.updateMeter(utility, id, { hdd_base_temp: v });
  try {
    await patch(Number(value));
  } catch (e) { toastErr(e.message); return false; }
  memo.delete(`${utility}|${id}`);
  toastUndo(t(group ? 'heatLimit.appliedGroup' : 'heatLimit.applied', { value: deg(value) }), async () => {
    try {
      await patch(previous == null ? null : Number(previous));
      memo.delete(`${utility}|${id}`);
      toastOk(t('heatLimit.undone'));
      await onChange();
    } catch (e) { toastErr(e.message); }
  });
  await onChange();
  return true;
}

/**
 * Einen Platzhalter füllen: laden, Hinweis zeichnen, Knopf binden. Ohne Vorschlag
 * bleibt er leer. `utility`: Schlüssel der Verbrauchsart.
 */
export async function fillHeatLimitSlot(slot, { utility, id, context, unit, label = '', onChange }) {
  if (!slot || !utility || !id) return;
  const h = await loadHeatLimit(utility, id);
  if (!slot.isConnected) return;
  slot.innerHTML = heatLimitHintHtml(h, { context, unit, id, label });
  wireFolds(slot);   // v3.15.0 (Feinschliff F4) — nachgeladen nach dem Zeichnen der Ansicht
  slot.querySelector('[data-role="heat-limit-hint-apply"]')?.addEventListener('click', async (ev) => {
    const btn = ev.currentTarget;
    btn.disabled = true;
    const ok = await applyHeatLimit({ utility, id, value: btn.dataset.value, previous: h?.own ? h.current : null, onChange });
    if (!ok) btn.disabled = false;
  });
}

/** Braucht diese unsichere Schätzung den Hinweis? (schlecht passendes Heizmodell) */
export const poorFitIn = (reasons) => Array.isArray(reasons) && reasons.includes('poor_fit');
