// =====================================================================
// v3.15.0 (#124) — „Dokumente“: filtern, Auswahl je Filter, Adresse.
// Ohne DOM, damit Ansicht, Akte und Tests dieselben Regeln nehmen.
// =====================================================================

/** Filter in der Adresse: `#/documents?type=invoice&contract=c_…` — so verlinkt die Akte eines Vertrags hierher. */
export const FILTER_KEYS = ['q', 'type', 'utility', 'contract', 'meter', 'provider', 'year', 'unlinked', 'photos'];

export const filtersFrom = (query) => Object.fromEntries(FILTER_KEYS.map(k => [k, query?.get(k) || '']).filter(([, v]) => v !== ''));

export function documentsHash(filters = {}) {
  const q = new URLSearchParams(FILTER_KEYS.filter(k => filters[k]).map(k => [k, String(filters[k])]));
  return `#/documents${q.size ? `?${q}` : ''}`;
}

const contractsOf = (d) => d.links.filter(l => l.type === 'contract').map(l => l.id);
/** Zähler eines Dokuments: direkt zugeordnet oder über Vertrag, Rechnung, Ablesung. */
const metersOf = (d) => d.links.map(l => (l.type === 'meter' ? l.id : l.meter_id)).filter(Boolean);
const yearOf = (d) => String(d.date || '').slice(0, 4);

/** Fotos von Zählerständen sind anfangs ausgeblendet (sie überdecken sonst die Post); ein eigener Filter zeigt sie. */
export function filterDocuments(docs, f = {}, textOf = (d) => d.title) {
  const q = (f.q || '').trim().toLowerCase();
  return docs.filter(d => (f.photos || !d.photo || (f.unlinked && !d.links.length))
    && (!f.type || (d.type || 'other') === f.type)
    && (!f.utility || d.utilities.includes(f.utility))
    && (!f.contract || contractsOf(d).includes(f.contract))
    && (!f.meter || metersOf(d).includes(f.meter))
    && (!f.provider || d.provider === f.provider)
    && (!f.year || yearOf(d) === f.year)
    && (!f.unlinked || d.links.length === 0)
    && (!q || `${d.title} ${d.file_name} ${d.provider || ''} ${textOf(d)}`.toLowerCase().includes(q)));
}

/** Werte je Filter, nur was vorkommt (beendete Verträge eingeschlossen). */
export function filterValues(docs, targets = []) {
  const uniq = (list) => [...new Set(list.filter(Boolean))];
  const named = (type, ids) => targets.filter(x => x.type === type && ids.has(x.id));
  return {
    type: uniq(docs.map(d => d.type || 'other')),
    utility: uniq(docs.flatMap(d => d.utilities)),
    contract: named('contract', new Set(docs.flatMap(contractsOf))),
    meter: named('meter', new Set(docs.flatMap(metersOf))),
    provider: uniq(docs.map(d => d.provider)).sort((a, b) => a.localeCompare(b)),
    year: uniq(docs.map(yearOf)).sort().reverse(),
  };
}
