// =====================================================================
// v3.15.0 (#123) — Dokument löschen: Ohne Bezug und erledigt genügt ein Klick. Hängt es
// irgendwo, antwortet der Server 409 mit der Liste (`detail.links`); die App
// zeigt sie und löscht erst nach der Bestätigung. Eine Stelle für Liste,
// Vorschau und jede weitere Ansicht mit Dokumenten.
// =====================================================================

import { api } from '../api.js';
import { t } from '../lib/i18n.js';
import { fmt } from '../lib/format.js';
import { confirmModal } from './modal.js';

const span = (from, to) => [from, to].filter(Boolean).map(d => fmt.date(d)).join(' – ');

/** Eine Stelle, an der ein Dokument hängt, als Text: „Vertrag: Musterstrom · 01.01.2025 – …“ (DocumentLinks). */
export function linkText(link) {
  const name = {
    contract: () => [link.provider || link.tariff_name, link.start ? `${fmt.date(link.start)} – ${link.end ? fmt.date(link.end) : '…'}` : ''].filter(Boolean).join(' · '),
    meter: () => link.name,
    reading: () => (link.date ? fmt.date(link.date) : ''),
    period: () => span(link.from, link.to),
    activity: () => link.title,
  }[link.type]?.() ?? span(link.period_from, link.period_to);
  const text = t(`inbox.link.${link.type}`, { name: name || '–' });
  return link.keeps_file ? `${text} (${t('inbox.link.keeps')})` : text;
}

const ask = (name, links) => confirmModal({
  title: t('inbox.delete.title'),
  message: t('inbox.delete.text', { name }),
  items: links.map(linkText),
  detail: t(links.some(l => l.keeps_file) ? 'inbox.delete.kept' : 'inbox.delete.gone'),
  confirmLabel: t('inbox.delete.ok'), danger: true,
});

/**
 * v3.15.0 (L-DMS F3) — `open`: Das Dokument ist noch nicht bearbeitet (Posteingang, offene in „Dokumente“). Dann fragt
 * die App kurz nach, bevor sie löscht; am Handy liegt das ✕ neben „Öffnen“. Ein offenes Dokument geht nur in der Sicht
 * „Ohne Bezug“ mit dem einen Klick. Hängt es irgendwo, folgt die Rückfrage mit der Liste wie bisher.
 * @returns {Promise<boolean>} gelöscht? (false: in der Rückfrage abgebrochen)
 */
export async function deleteDocument(id, name, { open = false } = {}) {
  if (open && !await confirmModal({ title: t('inbox.delete.title'), message: t('inbox.delete.open', { name }),
    confirmLabel: t('inbox.delete.ok'), danger: true })) return false;
  try {
    await api.deleteInbox(id);
    return true;
  } catch (e) {
    if (e.code !== 'errors.inbox.linked') throw e;
    if (!await ask(name, e.detail?.links || [])) return false;
    await api.deleteInbox(id, { confirm: true });
    return true;
  }
}

/** Ein Beleg, der nie im Posteingang lag (PDF einer Rechnung, Foto): gelöscht verschwindet er überall. */
export async function deleteReceipt(id, name, links) {
  if (links.length && !await ask(name, links.map(l => ({ ...l, keeps_file: false })))) return false;
  await api.deleteAttachment(id, { confirm: true });
  return true;
}
