// =====================================================================
// v3.15.0 (W5, E61) — Werkstatt: Karte „Vorschlag der KI“ oben auf der Seite.
//
// Eine KI schlägt über `propose_workshop_scenario` eine Auswahl vor (Hebel, Technik, Rahmen) und sagt in einem Satz, warum.
// Hier steht sie mit den Beträgen, die der Server dafür gerechnet hat, und drei Knöpfen (Lead F1 bis F3):
//   • „Ansehen“ rechnet sie mit den übrigen Eingaben der Seite und stellt sie in den Vergleich der gemerkten Varianten;
//   • „Übernehmen“ setzt die Eingaben der Seite (POST /api/mcp/proposals/{id}/apply: Eintrag im Verlauf, sonst nichts
//     gespeichert);
//   • „Verwerfen“ lehnt ihn ab (DELETE /api/mcp/proposals/{id}).
// Ohne Klick ändert sich nichts. Nur Verwalter sehen Vorschläge der KI (Lead F9). Der Satz der KI ist Fremdtext: Er steht
// als Zitat da und wird nur als Text gezeigt.
//
// Schaufenster (Lead F8): Im Beispielhaushalt „Schaufenster“ (auch in der Pages-Demo) steht ein Beispielvorschlag, klar als
// Beispiel ohne KI gekennzeichnet; „Übernehmen“ und „Verwerfen“ wirken nur auf der Seite.
// =====================================================================
import { api } from '../api.js';
import { escapeHtml as esc, fmt } from '../lib/format.js';
import { t, tp } from '../lib/i18n.js';
import { icon } from '../lib/icons.js';
import { DEMO, demoPersona } from '../lib/demo-mode.js';
import { sessionRole } from '../lib/levels.js';
import { toastOk, toastErr } from '../components/toast.js';
import { confirmModal } from '../components/modal.js';
import * as W from '../lib/werkstatt.js';

/** Der Beispielvorschlag ist in dieser Sitzung verworfen oder übernommen: nicht noch einmal zeigen. */
let exampleDone = false;

/** Platz der Karte (unter den Hinweisen, über den Stufen). */
export const kiSlotHtml = () => '<div class="wk-ki" data-role="wk-ki" aria-live="polite"></div>';

/**
 * @param {Element} root  die Werkstatt
 * @param {{eur: (n:number) => string, techText: (x:object) => string, paidValue: (p:object) => string,
 *          onView: (sel:object, label:string) => Promise<boolean>, onAdopt: (sel:object) => void, keep?: (draw: () => void) => void}} o
 *        keep: v3.15.1 (#156) — zeichnen und den Tastaturfokus behalten (lib/focus-keep.js)
 */
export function kiController(root, o) {
  let list = [], example = false, status = null, off = false;
  const viewed = new Set();
  const box = () => root.querySelector('[data-role="wk-ki"]');

  async function load() {
    const admin = sessionRole() === 'admin';
    const [props, st, demo] = await Promise.all([
      admin && !DEMO ? api.mcpProposals().catch(() => []) : [],
      admin && !DEMO ? api.mcpStatus().catch(() => null) : null,
      DEMO ? null : api.demoStatus().catch(() => null),
    ]);
    if (off) return;
    list = W.workshopProposals(props);
    status = st;
    example = !exampleDone && (DEMO ? demoPersona() === 'showcase' : demo?.household?.persona === 'showcase');
    paint();
  }

  // ── Malen ──────────────────────────────────────────────────────────
  function partText(x) {
    if (x.kind === 'lever') return `${t(`werkstatt.lever.${x.key}.title`)}: ${tp(`werkstatt.lever.${x.key}.value`, x.value, { count: fmt.num(x.value, x.value % 1 ? 1 : 0) })}`;
    if (x.kind === 'contract') return `${t('werkstatt.lever.contract.title')}: ${t('werkstatt.lever.contract.on')}`;
    if (x.kind === 'hybrid') return t('werkstatt.lever.hybrid.title');
    if (x.kind === 'tech') return o.techText(x);
    if (x.kind === 'budget') return t('werkstatt.ki.budget', { amount: o.eur(x.value) });
    if (x.mode === 'mix') return t('werkstatt.ki.mix', { own: x.own != null ? o.eur(x.own) : '–' });
    if (x.mode === 'loan') return x.years != null ? t('werkstatt.kept.loan', { years: x.years }) : t('werkstatt.frame.loan');
    return t('werkstatt.frame.own');
  }

  function figuresHtml(f, asOf) {
    if (!f) return '';
    // Geld oder Betrag nicht rechenbar: der Grund wie auf der Seite (werkstatt.code.*), nie „0 €“
    const why = f.reason ? t(`werkstatt.code.${W.codeKey(f.reason)}`, { code: f.reason, carrier: '', n: '', lever: '' }) : '';
    if (f.after == null || f.today == null) return `<p class="wk-sub">${esc(`${t('werkstatt.ki.noAmount')} ${why}`.trim())}</p>`;
    const money = f.net > 0 ? ` ${esc(t('werkstatt.ki.purchase', { net: o.eur(f.net), paid: o.paidValue(f.paid || { state: 'none' }) }))}` : '';
    const rate = f.rate > 0 ? ` ${esc(t('werkstatt.ki.rate', { amount: o.eur(f.rate) }))}` : '';
    const open = why ? ` ${esc(t('werkstatt.ki.moneyOpen', { reason: why }))}` : '';
    return `<p class="wk-ki__fig"><b>${esc(t('werkstatt.ki.month', { month: o.eur(f.after), today: o.eur(f.today) }))}</b>${money}${rate}${open}</p>
      <small class="wk-note">${esc(t('werkstatt.ki.asOf', { date: fmt.date(asOf) }))}</small>`;
  }

  function cardHtml(p) {
    const ex = p.id === W.EXAMPLE_PROPOSAL.id;
    const sel = ex ? W.EXAMPLE_PROPOSAL.selection : p.workshop.selection;
    const parts = W.proposalParts(sel).map(partText);
    const reason = ex ? t('werkstatt.ki.example.reason') : String(p.untrusted?.reason || '');
    const canAdopt = ex || status?.enabled !== false;
    const until = !ex && p.expires_at ? new Date(p.expires_at) : null;
    const head = ex ? `<p class="wk-sub">${esc(t('werkstatt.ki.example.lead'))}</p>`
      : `<p class="wk-sub">${esc(t('werkstatt.ki.from', { key: p.key_name || '', date: until ? fmt.date(p.expires_at.slice(0, 10)) : '', time: until ? until.toTimeString().slice(0, 5) : '' }))}</p>`;
    return `<section class="card wk-card wk-ki-card" data-ki="${esc(p.id)}">
      <h3 class="wk-h">${icon('ki', { size: 20 })} ${esc(t('werkstatt.ki.title'))}${ex ? ` <span class="wk-mark wk-mark--assumption">${esc(t('werkstatt.ki.example.badge'))}</span>` : ''}</h3>
      ${head}
      ${reason ? `<blockquote class="wk-ki__reason"><span class="wk-cap">${esc(t(ex ? 'werkstatt.ki.example.says' : 'werkstatt.ki.says'))}</span> ${esc(reason)}</blockquote>` : ''}
      <ul class="wk-list">${(parts.length ? parts : [t('werkstatt.ki.nothing')]).map(x => `<li>${esc(x)}</li>`).join('')}</ul>
      ${ex ? '' : figuresHtml(p.workshop.figures, p.workshop.as_of)}
      <div class="wk-next wk-next--in">
        <button type="button" class="btn" data-ki-view="${esc(p.id)}">${esc(t('werkstatt.ki.view'))}</button>
        ${canAdopt ? `<button type="button" class="btn btn--primary" data-ki-adopt="${esc(p.id)}">${esc(t('werkstatt.ki.adopt'))}</button>` : ''}
        <button type="button" class="btn btn--ghost" data-ki-drop="${esc(p.id)}">${esc(t('werkstatt.ki.drop'))}</button>
      </div>
      ${viewed.has(p.id) ? `<p class="wk-sub" data-role="wk-ki-viewed">${esc(t('werkstatt.ki.viewed'))}</p>` : ''}
      <small class="wk-note">${esc(t(ex ? 'werkstatt.ki.example.note' : canAdopt ? 'werkstatt.ki.note' : 'werkstatt.ki.off'))}</small></section>`;
  }

  function paint() {
    const el = box();
    if (!el) return;
    const cards = [...list, ...(example ? [{ id: W.EXAMPLE_PROPOSAL.id }] : [])];
    const draw = () => { el.innerHTML = cards.map(cardHtml).join(''); };
    if (o.keep) o.keep(draw); else draw();
  }

  // ── Knöpfe ─────────────────────────────────────────────────────────
  const selOf = (id) => (id === W.EXAMPLE_PROPOSAL.id ? W.EXAMPLE_PROPOSAL.selection : list.find(p => p.id === id)?.workshop?.selection || null);
  const labelOf = (id) => t(id === W.EXAMPLE_PROPOSAL.id ? 'werkstatt.ki.example.variant' : 'werkstatt.ki.variant');
  const changedList = () => { if (typeof window !== 'undefined') window.dispatchEvent(new CustomEvent('et:badges-refresh')); return load(); };

  async function onClick(e) {
    const b = e.target.closest('[data-ki-view],[data-ki-adopt],[data-ki-drop]');
    if (!b || !box()?.contains(b) || b.getAttribute('aria-busy') === 'true') return;
    const d = b.dataset;
    const id = d.kiView || d.kiAdopt || d.kiDrop;
    const sel = selOf(id);
    if (!sel) return;
    const ex = id === W.EXAMPLE_PROPOSAL.id;
    b.setAttribute('aria-busy', 'true');
    try {
      if (d.kiView) {
        if (await o.onView(sel, labelOf(id))) { viewed.add(id); paint(); }
        return;
      }
      if (d.kiAdopt) {
        if (!ex) await api.applyMcpProposal(id);
        o.onAdopt(sel);
        toastOk(t('werkstatt.ki.adopted'));
        if (ex) { exampleDone = true; example = false; return paint(); }
        return changedList();
      }
      if (ex) { exampleDone = true; example = false; return paint(); }
      const ok = await confirmModal({ title: t('settings.mcp.rejectTitle'), message: t('settings.mcp.rejectMsg'), confirmLabel: t('werkstatt.ki.drop'), danger: true });
      if (!ok) return;
      await api.rejectMcpProposal(id);
      toastOk(t('werkstatt.ki.dropped'));
      return changedList();
    } catch (err) {
      toastErr(err?.message || t('werkstatt.error'));
      if (!ex) changedList();
    } finally {
      b.removeAttribute('aria-busy');
    }
  }
  root.addEventListener('click', onClick);

  return { load, paint, destroy() { off = true; root.removeEventListener('click', onClick); } };
}

/** Für Tests: den Beispielvorschlag wieder zeigen. */
export function forgetKiExample() { exampleDone = false; }
