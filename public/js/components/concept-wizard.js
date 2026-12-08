// =====================================================================
// v3.9.0 (F1032, GitHub #40) — Assistent „Messkonzept“.
//
// Fünf Schritte: der Aufbau (PV, Speicher, Gerät mit eigenem Tarif, HT/NT),
// „Wie hängen die Zähler?“ mit Schaltbildern, die Zähler (Nummer, Zählwerke
// mit vorbelegter OBIS-Kennzahl, vorhandene zuordnen), die Verträge (Haushalt,
// Gerät, Einspeisung; leer geht auch) und die Zusammenfassung mit dem
// Schaltbild der eigenen Anlage. Angelegt wird erst dort, über
// POST /api/metering-concept (vorher ein Snapshot); die Schritte zeigt vorher
// die Vorschau (schreibt nichts).
//
// Auf einem bestehenden Haushalt keine Doppelten: vorhandene Zähler sind
// vorgewählt, wo es eindeutig ist (lib/metering-concepts.js), und jede Stelle
// lässt sich einem vorhandenen Zähler zuordnen. Ein laufender Vertrag bleibt.
//
// Einstieg: Zähler „Strom“ (Knopf „Messkonzept einrichten“), Einstellungen →
// Verbrauchsarten & Abrechnung (Karte „Messkonzept“) und als Weg am Ende der
// Ersteinrichtung. Nicht in der öffentlichen Demo (dort schreibt nichts).
// =====================================================================

import { api } from '../api.js';
import { t } from '../lib/i18n.js';
import { escapeHtml as esc, todayIso, fmt } from '../lib/format.js';
import { openModal } from './modal.js';
import { toastOk, toastErr } from './toast.js';
import { getUtilities, getSettings, invalidateSettings } from '../state.js';
import { DEMO } from '../lib/demo-mode.js';
import {
  normalizeSetup, conceptsFor, conceptAllowed, layoutTitle, layoutText, schematic, slotTags,
  registerLabel, suggestAssignments, conceptPayload, slotSignature,
  setupFromHousehold, conceptFromHousehold, initialInput, wizardPayload, setupTakenOver, deviceSuggested,
} from '../lib/metering-concepts.js';
import { rich } from '../lib/rich.js';   // v3.14.0 — Satz mit fetter Kernaussage (vorbelegt aus „Womit?“)
import { icon } from '../lib/icons.js';   // v3.14.0 — Knöpfe des Vorschlags mit Grafik

/** v3.14.0 — Name des Geräts mit eigenem Tarif wie die Wahl im Schritt. */
const DEVICE_LABEL = { heat_pump: 'concept.setup.deviceHeatPump', ev_charger: 'concept.setup.deviceEv' };

/** v3.14.0 (Nacharbeit Merge O4+O5) — Namen der Ausstattung wie im Schritt „Womit?“ des Einrichtungsassistenten. */
const EQUIPMENT_LABEL = { heat_pump: 'setup.heating.heatPump', battery: 'setup.extra.battery', ev: 'setup.extra.ev', pv: 'setup.extra.pv' };

// v3.9.0 — die Vorbelegung liegt in der Bibliothek (der Demo-Bau rechnet damit die Vorschau vor)
export { setupFromHousehold };

export const CONCEPT_STEPS = ['setup', 'layout', 'meters', 'contracts', 'summary'];

/** Verbrauchsarten, deren Zählerseite den Assistenten anbietet. */
export const CONCEPT_UTILITIES = ['strom', 'pv_einspeisung', 'pv_erzeugung'];

/** Bietet die App den Assistenten an? Nicht in der öffentlichen Demo (dort schreibt nichts). */
export function conceptOffered(utilityKey = 'strom', demo = DEMO) {
  // v3.9.0 (Schaufenster) — auch in der öffentlichen Demo: die Vorschau ist für den Aufbau
  // jedes Beispielhaushalts vorberechnet, „Anlegen“ lehnt die Demo ab (nichts gespeichert)
  void demo;
  return CONCEPT_UTILITIES.includes(utilityKey);
}


/**
 * Öffnet den Assistenten.
 * @returns {Promise<object|null>} Ergebnis des Anlegens (oder null, abgebrochen)
 */
export async function openConceptWizard() {
  const [settings, utilities] = await Promise.all([getSettings().catch(() => ({})), getUtilities().catch(() => [])]);
  const meterUtilities = ['strom', 'pv_einspeisung', 'pv_erzeugung'];
  const meters = Object.fromEntries(await Promise.all(meterUtilities.map(async (u) => [u, await api.meters(u).catch(() => [])])));
  const label = (u) => utilities.find(x => x.key === u)?.label || u;

  // v3.14.0 — Wärmepumpe oder Wallbox mit eigenem Tarif allein aus „Womit?“: ein Vorschlag, den jemand bestätigt oder abwählt,
  // bevor es weitergeht (nichts ungefragt); ein Zähler mit der Rolle ist kein Vorschlag, sondern der Haushalt
  const suggested = deviceSuggested(settings, meters);
  // v3.14.0 (Nacharbeit) — was aus „Womit?“ vorbelegt ist; der Schritt sagt es, ändern geht wie immer (das Gerät nennt der
  // Vorschlag selbst)
  const fromSetup = setupTakenOver(settings, meters).filter(e => !(suggested && (e === 'heat_pump' || e === 'ev')));
  const state = {
    step: 0,
    // v3.14.0 — der Vorschlag des Geräts ist beantwortet (bestätigt, abgewählt oder selbst gewählt)
    deviceAnswered: !suggested,
    setup: setupFromHousehold(settings, meters),
    concept: null,
    slots: null,          // aus der Vorschau: Stelle → {utility, role, parent, registers, contract, name}
    input: {},            // Stelle → {name, serial, meter_id, meter_ids, obis}
    contracts: {},        // Vertragsschlüssel → {provider, start, ct, ct_nt, base, advance}
    slotInfo: null,       // v3.9.0 (Skeptiker M11) — Vorschau nach den Zählern: laufender Vertrag, Name je Stelle
    preview: null,
  };
  const setConcept = () => {
    const list = conceptsFor(state.setup);
    if (!list.includes(state.concept) || !conceptAllowed(state.concept, state.setup)) {
      state.concept = list.find(c => conceptAllowed(c, state.setup)) || list[0];
    }
  };
  // v3.9.0 — der Aufbau des Haushalts vorgewählt (Wärmepumpe hinter dem Hauptzähler → „dahinter“)
  state.concept = conceptFromHousehold(state.setup, meters);
  setConcept();
  /** Körper für Vorschau und Anlegen; die Einspeisung bekommt ohne eigene Nummer die von Z1 (vorhanden oder eingegeben). */
  const payload = (withContracts = true) => wizardPayload(state.concept, state.setup, state.input, withContracts ? state.contracts : {}, meters);
  /**
   * v3.9.0 (Skeptiker N16) — der Name einer Stelle, wie er erscheint: mit vorhandenem
   * Zähler sein Name (bis dahin stand „Hauszähler“ über dem eigenen „Stromzähler“).
   */
  const existingIds = (key) => {
    const regs = Object.keys(state.slots?.[key]?.registers || {});
    const v = state.input[key] || {};
    return regs.length > 1 ? regs.map(r => v.meter_ids?.[r]) : [v.meter_id];
  };
  const shownName = (key) => {
    const ids = existingIds(key);
    if (ids.length && ids.every(Boolean)) {
      const list = meters[state.slots[key].utility] || [];
      return ids.map(id => list.find(m => m.id === id)?.name || id).join(' / ');
    }
    return state.input[key]?.name || state.slots?.[key]?.name || '';
  };
  /** Die Verbrauchsart hinter dem Namen, nur wenn sie etwas sagt („PV-Erzeugung · PV-Erzeugung“ nicht). */
  const utilSuffix = (key) => {
    const ul = label(state.slots[key].utility);
    return ul.toLowerCase() === shownName(key).toLowerCase() ? '' : ` <span class="muted small">· ${esc(ul)}</span>`;
  };
  const tags = () => slotTags(state.concept, state.setup);

  // ── Schritte ───────────────────────────────────────────────────────
  const radio = (name, value, checked, text, extra = '') => `<label class="settings-field__check">
      <input type="radio" name="${name}" value="${value}" ${checked ? 'checked' : ''}> ${esc(text)}${extra}</label>`;
  /** v3.14.0 — der Vorschlag wartet noch auf eine Antwort (dann geht es nicht weiter). */
  const pending = () => !!suggested && !state.deviceAnswered;
  const setupStep = () => {
    const s = state.setup;
    const mark = (value) => (pending() && value === suggested
      ? ` <span class="badge badge--info" data-role="cw-suggested">${esc(t('concept.setup.suggested'))}</span>` : '');
    return `
      <p class="muted">${esc(t('concept.intro'))}</p>
      <h3 class="setup__question">${esc(t('concept.setup.title'))}</h3>
      ${fromSetup.length ? `<p class="infobox infobox--info small" data-role="cw-from-setup">${rich('concept.setup.fromSetup',
        { step: t('setup.step.utilities'), list: fromSetup.map(e => t(EQUIPMENT_LABEL[e])).join(', ') })}</p>` : ''}
      ${pending() ? `<div class="infobox infobox--info small" data-role="cw-suggest">
        <p>${rich('concept.setup.suggest', { step: t('setup.step.utilities'), device: t(DEVICE_LABEL[suggested]) })}</p>
        <p class="concept-suggest__acts">
          <button type="button" class="btn btn--primary btn--sm" data-act="cw-suggest-yes">${icon('haken', { size: 16 })} ${esc(t('concept.setup.suggestYes'))}</button>
          <button type="button" class="btn btn--ghost btn--sm" data-act="cw-suggest-no">${icon('kreuz', { size: 16 })} ${esc(t('concept.setup.suggestNo'))}</button>
        </p>
      </div>` : ''}
      <div class="concept-setup">
        <label class="settings-field__check"><input type="checkbox" name="cw-pv" ${s.pv ? 'checked' : ''}> ${esc(t('concept.setup.pv'))}</label>
        <label class="settings-field__check"${s.pv ? '' : ' hidden'} data-role="cw-battery"><input type="checkbox" name="cw-battery" ${s.battery ? 'checked' : ''}> ${esc(t('concept.setup.battery'))}</label>
      </div>
      <fieldset class="concept-fieldset">
        <legend>${esc(t('concept.setup.device'))}</legend>
        ${radio('cw-device', '', !s.device, t('concept.setup.deviceNone'))}
        ${radio('cw-device', 'heat_pump', s.device === 'heat_pump', t('concept.setup.deviceHeatPump'), mark('heat_pump'))}
        ${radio('cw-device', 'ev_charger', s.device === 'ev_charger', t('concept.setup.deviceEv'), mark('ev_charger'))}
        <p class="muted small">${esc(t('concept.setup.deviceHint'))}</p>
      </fieldset>
      <fieldset class="concept-fieldset">
        <legend>${esc(t('concept.setup.tou'))}</legend>
        ${radio('cw-tou', 'none', s.tou === 'none', t('concept.setup.touNone'))}
        ${radio('cw-tou', 'all', s.tou === 'all', t('concept.setup.touAll'))}
        ${s.device ? radio('cw-tou', 'device', s.tou === 'device', t('concept.setup.touDevice')) : ''}
        <p class="muted small">${esc(t('concept.setup.touHint'))}</p>
      </fieldset>`;
  };

  const layoutStep = () => `
      <h3 class="setup__question">${esc(t('concept.layout.title'))}</h3>
      <p class="muted small">${esc(t('concept.layout.hint'))}</p>
      <div class="concept-layouts" role="radiogroup" aria-label="${esc(t('concept.layout.title'))}">
        ${conceptsFor(state.setup).map(c => {
          const ok = conceptAllowed(c, state.setup);
          const on = state.concept === c;
          return `<label class="setup-choice concept-layout${on ? ' setup-choice--on' : ''}${ok ? '' : ' concept-layout--off'}" data-concept="${c}">
            <input type="radio" name="cw-concept" value="${c}" ${on ? 'checked' : ''} ${ok ? '' : 'disabled'}>
            <span class="concept-layout__art">${schematic(c, state.setup)}</span>
            <span class="setup-choice__body"><strong>${esc(layoutTitle(c))}</strong>
              <span class="muted small">${esc(ok ? layoutText(c, state.setup) : t('errors.concept.touCascade'))}</span></span>
          </label>`;
        }).join('')}
      </div>
      ${state.setup.battery ? `<p class="muted small">${esc(t('concept.layout.battery'))}</p>` : ''}`;

  const meterOptions = (u, selected) => {
    const list = (meters[u] || []).filter(m => m.active !== false);
    return `<option value="">${esc(t('concept.meters.new'))}</option>`
      + list.map(m => `<option value="${esc(m.id)}" ${m.id === selected ? 'selected' : ''}>${esc(m.name)}${m.obis ? ` (${esc(m.obis)})` : ''}</option>`).join('');
  };
  const metersStep = () => {
    const tg = tags();
    return `
      <h3 class="setup__question">${esc(t('concept.meters.title'))}</h3>
      <p class="muted small">${esc(t('concept.meters.hint'))}</p>
      ${Object.entries(state.slots).map(([key, slot]) => {
        const v = state.input[key] || {};
        const regs = Object.entries(slot.registers);
        const multi = regs.length > 1;
        const allExisting = regs.every(([r]) => (multi ? v.meter_ids?.[r] : v.meter_id));
        const hint = key === 'feed' ? t('concept.meters.sameDevice', { name: shownName('main') })
          : key === 'feed_house' ? t('concept.meters.cascadeFeedHint', { name: shownName('house') })   // v3.10.0 (#40)
          : key === 'gen' ? t('concept.meters.genHint') : key.startsWith('bat_') ? t('concept.meters.batteryHint') : '';
        return `<fieldset class="concept-slot" data-slot="${key}">
          <legend><span class="concept-tag">${esc(tg[key] || '')}</span> ${esc(shownName(key))}${utilSuffix(key)}</legend>
          <div class="fgrid">
            ${regs.map(([r, obis]) => `
            <div class="field">
              <label for="cw-ex-${key}-${r}">${esc(t('concept.meters.existing'))}${multi ? ` · ${esc(registerLabel(slot, r))}` : ''}</label>
              <select class="select" id="cw-ex-${key}-${r}" data-slot="${key}" data-reg="${r}" data-field="existing">${meterOptions(slot.utility, multi ? v.meter_ids?.[r] : v.meter_id)}</select>
            </div>
            ${slot.utility === 'pv_erzeugung' ? '' : `<div class="field">
              <label for="cw-obis-${key}-${r}">${esc(t('meters.modal.obis'))}${multi || slot.utility !== 'strom' ? ` · ${esc(registerLabel(slot, r))}` : ''}</label>
              <input class="input" id="cw-obis-${key}-${r}" data-slot="${key}" data-reg="${r}" data-field="obis" value="${esc(v.obis?.[r] ?? obis)}" inputmode="decimal" autocomplete="off" spellcheck="false">
            </div>`}`).join('')}
            <div class="field"${allExisting ? ' hidden' : ''}>
              <label for="cw-name-${key}">${esc(t('concept.meters.name'))}</label>
              <input class="input" id="cw-name-${key}" data-slot="${key}" data-field="name" value="${esc(v.name ?? slot.name)}" maxlength="80">
            </div>
            <div class="field"${allExisting ? ' hidden' : ''}>
              <label for="cw-serial-${key}">${esc(t('concept.meters.serial'))}</label>
              <input class="input" id="cw-serial-${key}" data-slot="${key}" data-field="serial" value="${esc(v.serial || '')}" maxlength="40" autocomplete="off" spellcheck="false">
            </div>
            <div class="field"${allExisting ? ' hidden' : ''}>
              <label for="cw-inst-${key}">${esc(t('concept.meters.installedOn'))}</label>
              <input class="input" type="date" id="cw-inst-${key}" data-slot="${key}" data-field="installed_on" value="${esc(v.installed_on || '')}" aria-describedby="cw-inst-hint-${key}">
              <span class="muted small" id="cw-inst-hint-${key}">${esc(t('concept.meters.installedHint'))}</span>
            </div>
            ${regs.map(([r]) => `<div class="field"${(multi ? v.meter_ids?.[r] : v.meter_id) ? ' hidden' : ''}>
              <label for="cw-init-${key}-${r}">${esc(t('concept.meters.initialCounter'))}${multi ? ` · ${esc(registerLabel(slot, r))}` : ''}</label>
              <input class="input" id="cw-init-${key}-${r}" data-slot="${key}" data-reg="${r}" data-field="initial_counter" value="${esc(v.initial_counter?.[r] ?? '')}" inputmode="decimal" autocomplete="off">
            </div>`).join('')}
          </div>
          ${hint ? `<p class="muted small">${esc(hint)}</p>` : ''}
        </fieldset>`;
      }).join('')}`;
  };

  const contractSlots = () => Object.entries(state.slots).filter(([, s]) => s.contract);
  const restNote = (key) => {
    if (key === 'main' && state.concept === 'behind') return t('concept.contracts.restNote', { parent: shownName('main'), sub: shownName('dev') });
    if (key === 'main' && state.concept === 'cascade') return t('concept.contracts.restNote', { parent: shownName('main'), sub: shownName('house') });
    return '';
  };
  const contractsStep = () => `
      <h3 class="setup__question">${esc(t('concept.contracts.title'))}</h3>
      <p class="muted small">${esc(t('concept.contracts.hint'))}</p>
      ${contractSlots().map(([key, slot]) => {
        const c = state.contracts[slot.contract] || {};
        const multi = Object.keys(slot.registers).length > 1;
        const feed = slot.utility === 'pv_einspeisung';
        const f = (field, lab, type = 'text', extra = '') => `<div class="field">
            <label for="cw-c-${key}-${field}">${esc(lab)}</label>
            <input class="input" id="cw-c-${key}-${field}" data-contract="${slot.contract}" data-field="${field}" type="${type}" value="${esc(c[field] ?? '')}" ${extra}>
          </div>`;
        const note = restNote(key);
        const legend = `<legend><span class="concept-tag">${esc(tags()[key] || '')}</span> ${esc(shownName(key))}${utilSuffix(key)}</legend>`;
        // v3.9.0 (Skeptiker M11) — ein laufender Vertrag am vorhandenen Zähler bleibt: zeigen statt leerer Felder
        const run = state.slotInfo?.[key]?.running_contract;
        if (run) {
          return `<fieldset class="concept-slot" data-contract-slot="${key}">${legend}
          <p class="muted small" data-role="cw-running-contract">${esc(t('concept.contracts.running', { name: [run.provider, run.tariff_name].filter(Boolean).join(' ') || '–', start: fmt.date(run.start) }))}</p>
          ${note ? `<p class="muted small" data-role="cw-rest-note">${esc(note)}</p>` : ''}
        </fieldset>`;
        }
        return `<fieldset class="concept-slot" data-contract-slot="${key}">
          ${legend}
          <div class="fgrid">
            ${f('provider', t('contracts.modal.provider'), 'text', 'maxlength="80" autocomplete="organization"')}
            ${f('start', t('concept.contracts.start'), 'date')}
            ${f('ct', t(feed ? 'concept.contracts.feedCt' : multi ? 'concept.contracts.ctHt' : 'concept.contracts.ct'), 'text', 'inputmode="decimal"')}
            ${multi ? f('ct_nt', t('concept.contracts.ctNt'), 'text', 'inputmode="decimal"') : ''}
            ${feed ? '' : f('base', t('concept.contracts.base'), 'text', 'inputmode="decimal"') + f('advance', t('concept.contracts.advance'), 'text', 'inputmode="decimal"')}
          </div>
          ${note ? `<p class="muted small" data-role="cw-rest-note">${esc(note)}</p>` : ''}
        </fieldset>`;
      }).join('')}`;

  const actionText = (a) => {
    const name = a.name || '';
    if (a.op === 'activate') return t('concept.summary.op.activate', { list: a.utilities.map(label).join(', ') });
    // v3.9.0 (Skeptiker R2-1) — der Stand beim Einbau wird eine Ablesung am Einbautag
    if (a.op === 'create_reading') return t('concept.summary.op.create_reading', { name, counter: fmt.num(a.counter, 1), date: fmt.date(a.date) });
    const details = [];
    if ((a.op === 'create_meter' || a.op === 'update_meter') && a.data?.obis) details.push(t('concept.summary.detailObis', { obis: a.data.obis }));
    if ((a.op === 'create_meter' || a.op === 'update_meter') && a.parent_ref) {
      const [pk] = a.parent_ref.split('|');
      const parentAction = state.preview.actions.find(x => x.ref === a.parent_ref);
      details.push(t('concept.summary.detailParent', { name: parentAction?.name || state.slots[pk]?.name || pk }));
    }
    // v3.10.0 (#40) — Einspeise-Zählwerk in der Kaskade: an welchem Zähler es sitzt
    if ((a.op === 'create_meter' || a.op === 'update_meter') && a.cascade_ref) {
      const [ck] = a.cascade_ref.split('|');
      details.push(t('concept.summary.detailCascade', { name: shownName(ck) || ck }));
    }
    if (a.op === 'create_meter' && a.data?.installed_on) details.push(t('concept.summary.detailInstalled', { date: fmt.date(a.data.installed_on) }));
    if ((a.op === 'create_meter' || a.op === 'update_meter') && a.data?.role) {
      const r = t(`meters.roles.${a.utility}.${a.data.role}`);
      if (!r.startsWith('meters.roles.')) details.push(r);
    }
    const main = t(`concept.summary.op.${a.op}`, { name, existing: a.existing || '' });
    return details.length ? `${main} (${details.join(', ')})` : main;
  };
  /** v3.9.0 (Skeptiker M11) — Wirkung mit Datum: ab wann (auch rückwirkend) nur der Rest, Vertrag vor dem Einbau. */
  const noticeText = (n) => n.code === 'rest_from'
    ? t(n.retro ? 'concept.summary.restFromPast' : 'concept.summary.restFrom', { date: fmt.date(n.date), parent: n.parent, sub: n.sub })
    : n.code === 'before_install' ? t('concept.summary.beforeInstall', { name: n.name, installed: fmt.date(n.installed), start: fmt.date(n.start) }) : '';
  const summaryStep = () => {
    const p = state.preview;
    const regs = Object.fromEntries(Object.entries(p.slots).map(([k, s]) => [k, s.registers]));
    const tg = tags();
    // Einspeise-Zählwerke stehen beim Zähler, an dem sie sitzen (Z1: feed, Z2 in der Kaskade: feed_house)
    const second = { main: 'feed', house: 'feed_house', bat_in: 'bat_out' };
    const legend = Object.entries(p.slots).filter(([k]) => !Object.values(second).includes(k)).map(([k, s]) => {
      const names = [shownName(k)];
      const extra = second[k] && p.slots[second[k]] ? second[k] : null;
      if (extra) names.push(shownName(extra));
      const codes = [...Object.values(s.registers), ...(extra && extra !== 'bat_out' ? Object.values(p.slots[extra].registers) : [])].filter(Boolean);
      return `<li><span class="concept-tag">${esc(tg[k] || '')}</span> ${esc(names.join(', '))}${codes.length ? ` <span class="muted small">${esc(codes.join(', '))}</span>` : ''}</li>`;
    }).join('');
    return `
      <h3 class="setup__question">${esc(t('concept.summary.title'))}</h3>
      <div class="concept-summary">
        <div class="concept-summary__art">${schematic(state.concept, state.setup, { registers: regs, title: t('concept.art.own') })}</div>
        <ul class="concept-legend" aria-label="${esc(t('concept.summary.legend'))}">${legend}</ul>
      </div>
      ${p.problems.length ? `<div class="infobox infobox--fehler" role="alert" data-role="cw-problems">${p.problems.map(x => `<p>${esc(t('errors.concept.' + x.code, x.params || {}))}</p>`).join('')}</div>` : ''}
      ${(p.notices || []).length ? `<div class="infobox ${p.notices.some(n => n.retro || n.code === 'before_install') ? 'infobox--achtung' : 'infobox--info'}" data-role="cw-notices">${p.notices.map(n => `<p data-notice="${esc(n.code)}">${esc(noticeText(n))}</p>`).join('')}</div>` : ''}
      <ul class="concept-actions" data-role="cw-actions">${p.actions.map(a => `<li data-op="${esc(a.op)}">${esc(actionText(a))}</li>`).join('')}</ul>
      <p class="muted small">${esc(t('concept.summary.snapshot'))}</p>`;
  };
  const html = { setup: setupStep, layout: layoutStep, meters: metersStep, contracts: contractsStep, summary: summaryStep };

  /** Vorschau holen; die Stellen kommen vom Server (Namen, Zählwerke, Verträge). */
  const loadSlots = async () => {
    const p = await api.conceptPreview(conceptPayload(state.concept, state.setup, {}, {}));
    // Eingaben behalten nur bei gleichen Stellen (Art, Rolle, Eltern, Zählwerke); sonst neu vorbelegen
    const keep = state.slots && slotSignature(p.slots) === slotSignature(state.slots);
    state.slots = p.slots;
    if (!keep) {
      const suggested = suggestAssignments(p.slots, meters);
      state.input = initialInput(p.slots, suggested);
      state.contracts = Object.fromEntries(Object.values(p.slots).filter(s => s.contract).map(s => [s.contract, { start: todayIso() }]));
    }
  };

  const ctrl = openModal({
    title: t('concept.title'),
    size: 'lg',
    body: '<div class="setup concept-wizard" data-role="concept-body"></div>',
    footer: `
      <button type="button" class="btn btn--ghost" data-act="cancel">${esc(t('common.cancel'))}</button>
      <span class="setup__progress muted small" data-role="progress"></span>
      <button type="button" class="btn btn--ghost" data-act="back">${esc(t('setup.back'))}</button>
      <button type="button" class="btn btn--primary" data-act="next">${esc(t('setup.next'))}</button>`,
    onMount({ modalEl, close }) {
      const body = modalEl.querySelector('[data-role="concept-body"]');
      const next = modalEl.querySelector('[data-act="next"]');
      const back = modalEl.querySelector('[data-act="back"]');
      const draw = (focusSel) => {
        const name = CONCEPT_STEPS[state.step];
        body.innerHTML = html[name]();
        body.dataset.step = name;
        modalEl.querySelector('[data-role="progress"]').textContent = t('setup.progress', { n: state.step + 1, total: CONCEPT_STEPS.length });
        back.hidden = state.step === 0;
        next.textContent = t(name === 'summary' ? 'concept.summary.apply' : 'setup.next');
        next.disabled = (name === 'summary' && state.preview.problems.length > 0) || (name === 'setup' && pending());
        (focusSel && body.querySelector(focusSel) || body.querySelector('input:not([disabled]), select'))?.focus();
      };
      body.addEventListener('change', (e) => {
        const el = e.target;
        if (el.name === 'cw-pv') { state.setup = normalizeSetup({ ...state.setup, pv: el.checked }); setConcept(); draw('input[name="cw-pv"]'); return; }
        if (el.name === 'cw-battery') { state.setup = normalizeSetup({ ...state.setup, battery: el.checked }); return; }
        if (el.name === 'cw-device') {
          state.deviceAnswered = true;   // v3.14.0 — selbst gewählt beantwortet den Vorschlag
          state.setup = normalizeSetup({ ...state.setup, device: el.value || null }); setConcept(); draw(`input[name="cw-device"][value="${el.value}"]`); return;
        }
        if (el.name === 'cw-tou') { state.setup = normalizeSetup({ ...state.setup, tou: el.value }); setConcept(); return; }
        if (el.name === 'cw-concept') { state.concept = el.value; draw(`input[name="cw-concept"][value="${el.value}"]`); return; }
        if (el.dataset.field === 'existing') {
          const v = state.input[el.dataset.slot] ||= {};
          const multi = Object.keys(state.slots[el.dataset.slot].registers).length > 1;
          if (multi) { v.meter_ids = { ...(v.meter_ids || {}), [el.dataset.reg]: el.value || undefined }; }
          else v.meter_id = el.value || undefined;
          draw(`#${el.id}`);
        }
        if (el.dataset.slot && el.dataset.field === 'installed_on') (state.input[el.dataset.slot] ||= {}).installed_on = el.value;
      });
      body.addEventListener('input', (e) => {
        const el = e.target;
        if (el.dataset.slot && el.dataset.field === 'name') (state.input[el.dataset.slot] ||= {}).name = el.value;
        if (el.dataset.slot && ['serial', 'installed_on'].includes(el.dataset.field)) (state.input[el.dataset.slot] ||= {})[el.dataset.field] = el.value;
        // v3.9.0 (Skeptiker R2-1) — Stand beim Einbau je Zählwerk
        if (el.dataset.slot && el.dataset.field === 'initial_counter') {
          const v = state.input[el.dataset.slot] ||= {};
          v.initial_counter = { ...(v.initial_counter || {}), [el.dataset.reg]: el.value };
        }
        if (el.dataset.slot && el.dataset.field === 'obis') {
          const v = state.input[el.dataset.slot] ||= {};
          v.obis = { ...(v.obis || {}), [el.dataset.reg]: el.value };
        }
        if (el.dataset.contract) (state.contracts[el.dataset.contract] ||= {})[el.dataset.field] = el.value;
      });
      // v3.14.0 — Vorschlag aus „Womit?“: bestätigen (das Gerät bleibt) oder abwählen („Keins“, gehört zum Haushalt)
      body.addEventListener('click', (e) => {
        const act = e.target.closest?.('[data-act]')?.dataset.act;
        if (act !== 'cw-suggest-yes' && act !== 'cw-suggest-no') return;
        state.deviceAnswered = true;
        if (act === 'cw-suggest-no') { state.setup = normalizeSetup({ ...state.setup, device: null }); setConcept(); }
        draw(`input[name="cw-device"][value="${state.setup.device || ''}"]`);
      });
      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(null));
      back.addEventListener('click', () => { state.step = Math.max(0, state.step - 1); draw(); });
      next.addEventListener('click', async () => {
        const name = CONCEPT_STEPS[state.step];
        next.disabled = true;
        try {
          if (name === 'layout') await loadSlots();
          // v3.9.0 (Skeptiker M11) — nach den Zählern: laufende Verträge vorhandener Zähler für Schritt 4
          if (name === 'meters') state.slotInfo = (await api.conceptPreview(payload(false))).slots;
          // Verträge ohne Eintrag fallen weg (später unter Verträge)
          if (name === 'contracts') state.preview = await api.conceptPreview(payload());
          if (name === 'summary') {
            const res = await api.conceptApply(payload());
            if ((res.actions || []).some(a => a.op === 'activate')) {
              invalidateSettings();
              const s = await getSettings().catch(() => null);
              if (s) window.dispatchEvent(new CustomEvent('et:settingschange', { detail: { keys: ['active_utilities'], settings: s } }));
            }
            toastOk(t('concept.done'));
            close(res);
            return;
          }
          state.step++;
          draw();
        } catch (err) {
          toastErr(err.message);
          next.disabled = false;
        }
      });
      draw();
    },
  });
  return ctrl.closedPromise;
}
