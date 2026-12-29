// =====================================================================
// Einstellungen › Daten: CSV-Export, Sicherung, Wiederherstellung.
// v3.12.0 — aus views/settings.js ausgelagert, Verhalten unverändert.
// =====================================================================
import { api } from '../api.js';
import { fmt, escapeHtml, todayIso, stampText } from '../lib/format.js';
import { toast, toastOk, toastErr, toastAfterReload } from '../components/toast.js';
import { confirmModal, openModal } from '../components/modal.js';
import { t, tp, getLocale, getLanguages } from '../lib/i18n.js';
// v3.14.0 (O5) — „Beispielhaushalt ansehen“: dieselbe Wahl wie Startbildschirm und Übersicht (bis O5 lud der Knopf ohne Wahl
// das Schaufenster)
import { openSetupWizard } from '../components/setup-wizard.js';
import { icon } from '../lib/icons.js';
import { unlistenAll } from './settings-shared.js';
import { exportActive } from './settings-fields.js';
import { backupProblemText } from '../lib/backup-problems.js';
import { openHouseholdImport, householdImportOffered } from '../components/household-import.js';   // v3.14.0 (Paket B3)
// v3.14.0 (Onboarding O3) — Neu anfangen, Beispielhaushalt verlassen (Dialoge zum Wiederverwenden)
import { openHouseholdReset, householdResetOffered, wizardPlace } from '../components/household-reset.js';
import { openDemoLeave, demoLeaveOffered, demoName } from '../components/demo-leave.js';
import { rich } from '../lib/rich.js';
import { sessionRole } from '../lib/levels.js';
import { infoNote } from '../components/info.js';   // v3.14.0 (O6b) — Vorschau: warum Zugänge und Token neu
import { DEMO } from '../lib/demo-mode.js';   // v3.15.0 (Paket res) — öffentliche Demo ohne PHP: Herunterladen wie bisher

/**
 * v3.14.0 (O5) — Einspielen (Datei, Snapshot), Snapshots löschen und den Beispielhaushalt laden darf nur, wer verwaltet
 * (App::adminOnly); Mitglieder sehen diese Knöpfe nicht, sondern einen Satz, wer es kann. Herunterladen und einen
 * Snapshot anlegen dürfen alle. Bis O5 bekamen Mitglieder die Knöpfe und danach ein 403 (Szenario U10).
 */
export const backupAdmin = (role = sessionRole()) => role !== 'member';


// ── Seite „Daten": Export, Sicherung, Demo-Daten ───────────────────────────
// v3.1.0 (Review I18N-10) — CSV in der Standardsprache oder als Format 1; die
// Wahl merkt sich der Browser.
const CSV_FORMAT_KEY = 'et-csv-format';

function csvFormat() {
  try { return localStorage.getItem(CSV_FORMAT_KEY) === '1' ? '1' : 'local'; } catch { return 'local'; }
}

function csvUrl(kind, utility, format) {
  if (kind === 'monthly') return api.exportMonthlyCsvUrl(utility, format);
  if (kind === 'billing') return api.exportBillingCsvUrl(utility, format);   // v3.6.0 (F1030)
  if (kind === 'deliveries') return api.exportDeliveriesCsvUrl(utility, format);
  if (kind === 'temperatures') return api.exportTemperaturesCsvUrl(format);
  return api.exportReadingsCsvUrl(utility, format);
}


export function renderExportCard(settings, utilities) {
  const fmt = csvFormat();
  const langName = getLanguages()[settings.language] || getLanguages()[getLocale()] || '';
  return `
    <div class="card settings-card settings-card--wide" id="export-card" data-field="export">
      <h2 class="card__title">${icon('hoch')} ${t('settings.export.title')}</h2>
      <p class="muted" style="margin-bottom: var(--sp-4)">
        ${t('settings.export.hint')}
      </p>
      <!-- v3.15.0 (Feinschliff fs3, A5-20) — breitere Spalte fürs Feld und kürzere Option: Der Text stand abgeschnitten da -->
      <div class="field settings-field settings-field--weit" style="margin-bottom: var(--sp-4)">
        <label for="csv-format">${t('settings.export.formatLabel')}</label>
        <select class="select" id="csv-format">
          <option value="local" ${fmt === 'local' ? 'selected' : ''}>${escapeHtml(t('settings.export.formatLocal', { lang: langName }))}</option>
          <option value="1" ${fmt === '1' ? 'selected' : ''}>${escapeHtml(t('settings.export.formatV1'))}</option>
        </select>
        <p class="settings-field__hint">${t('settings.export.formatHint')}</p>
      </div>
      <div class="export-grid">
        <div class="export-tile">
          <div class="export-tile__label">${t('settings.export.monthly')}</div>
          <div class="export-tile__hint">${t('settings.export.monthlyHint')}</div>
          <div class="export-tile__actions">
            ${(utilities || [])
              .filter(u => exportActive(settings, u.key))
              .map(u => `<a class="btn btn--sm btn--art" href="${csvUrl('monthly', u.key, fmt)}" data-csv="monthly" data-utility="${u.key}" download>${escapeHtml(u.label)}</a>`)
              .join('') || `<span class="muted" style="font-size:var(--fs-xs)">${t('settings.export.noActive')}</span>`}
          </div>
        </div>
        <div class="export-tile">
          <div class="export-tile__label">${t('billing.export.label')}</div>
          <div class="export-tile__hint">${t('billing.export.hint')}</div>
          <div class="export-tile__actions">
            ${(utilities || [])
              .filter(u => exportActive(settings, u.key) && u.supports_bill_check)
              .map(u => `<a class="btn btn--sm btn--art" href="${csvUrl('billing', u.key, fmt)}" data-csv="billing" data-utility="${u.key}" download>${escapeHtml(u.label)}</a>`)
              .join('') || `<span class="muted" style="font-size:var(--fs-xs)">${t('settings.export.noActive')}</span>`}
          </div>
        </div>
        <div class="export-tile">
          <div class="export-tile__label">${t('settings.export.readings')}</div>
          <div class="export-tile__hint">${t('settings.export.readingsHint')}</div>
          <div class="export-tile__actions">
            ${(utilities || [])
              .filter(u => exportActive(settings, u.key))
              .map(u => {
                const isDelivery = u.reading_kind === 'delivery';
                const kind = isDelivery ? 'deliveries' : 'readings';
                const tag = isDelivery ? t('settings.export.deliveriesTag') : '';
                return `<a class="btn btn--sm btn--art" href="${csvUrl(kind, u.key, fmt)}" data-csv="${kind}" data-utility="${u.key}" download>${escapeHtml(u.label)}${tag}</a>`;
              })
              .join('') || `<span class="muted" style="font-size:var(--fs-xs)">${t('settings.export.noActive')}</span>`}
          </div>
        </div>
        <div class="export-tile">
          <div class="export-tile__label">${t('settings.export.temperatures')}</div>
          <div class="export-tile__hint">${t('settings.export.temperaturesHint')}</div>
          <div class="export-tile__actions">
            <a class="btn btn--sm" href="${csvUrl('temperatures', null, fmt)}" data-csv="temperatures" download>${t('settings.export.exportTemperatures')}</a>
          </div>
        </div>
      </div>
    </div>`;
}


export function renderBackupCard(snapshots, attachments = null, admin = backupAdmin()) {
  // v3.15.0 (Paket res) — Grenze fürs Hochladen, soweit der Server sie kennt (PHP, App); das Einspielen prüft die Datei davor
  const uploadMax = Number(attachments?.backup?.upload_max_bytes) || 0;
  return `
    <div class="card settings-card settings-card--wide" id="backup-card" data-field="backup"${uploadMax ? ` data-upload-max="${uploadMax}"` : ''}>
      <h2 class="card__title">${icon('diskette')} ${t('settings.backup.title')}</h2>
      <p class="muted" style="margin-bottom: var(--sp-3)">
        ${t('settings.backup.hint')}
      </p>
      ${renderAttachmentUsage(attachments)}
      ${renderSizeOverUpload(attachments?.backup)}
      <div class="section-actions">
        <button class="btn" id="btn-export">${icon('herunter', { size: 16 })}<span>${t('settings.backup.download')}</span></button>
        <button class="btn" id="btn-snapshot">${icon('kamera', { size: 16 })}<span>${t('settings.backup.snapshot')}</span></button>
        ${admin ? `<button class="btn btn--ghost" id="btn-import">${icon('diskette', { size: 16 })}<span>${t('settings.backup.import')}</span></button>
        <input type="file" id="import-file" accept=".json,application/json" style="display:none">
        <button class="btn btn--ghost" id="btn-demo">${icon('suche', { size: 16 })}<span>${t('settings.backup.demo')}</span></button>` : ''}
      </div>
      <p class="settings-card__hint" style="margin-top:.5rem"${admin ? '' : ' data-role="backup-admin-only"'}>
        ${admin ? t('settings.backup.demoHint') : escapeHtml(t('settings.backup.adminOnly'))}
      </p>

      <hr class="settings-rule">

      <h3 class="settings-subhead">${t('settings.backup.snapshotsTitle')}</h3>
      <!-- v3.15.0 (Feinschliff fs3, A5-14) — der erste Satz sichtbar, Aufräumen und Aufbewahren im ⓘ (bis dahin 383 Zeichen klein) -->
      <p class="muted" style="font-size:var(--fs-xs);margin: 0 0 var(--sp-2)" data-role="snapshots-hint">
        ${escapeHtml(t('settings.backup.snapshotsLead'))}\u2060${infoNote(t('settings.backup.snapshotsTitle'), t('settings.backup.snapshotsHint'))}
      </p>
      <div id="snap-list" class="snapshot-list">${renderSnapshots(snapshots, admin)}</div>
    </div>`;
}


// v3.14.0 (Paket B3, E10) — Umzug aus einer anderen App: nur Verwalter, nicht in der Demo, jede Stufe
export function renderMoveCard(offered = householdImportOffered()) {
  if (!offered) return '';
  return `
    <div class="card settings-card" id="move-card" data-field="move">
      <h2 class="card__title">${icon('herunter')} ${escapeHtml(t('move.title'))}</h2>
      <p class="settings-card__hint">${escapeHtml(t('move.entry.text'))}</p>
      <button type="button" class="btn btn--ghost" id="btn-move">${escapeHtml(t('move.entry.button'))}</button>
    </div>`;
}


/**
 * v3.14.0 (Onboarding O3) — Gefahrenbereich am Ende der Seite: Neu anfangen (ganz leer oder Zähler und Verträge behalten)
 * und, solange markiert, den Beispielhaushalt verlassen. Nur Verwalter, nicht in der öffentlichen Demo.
 */
export function renderResetCard(settings, offered = householdResetOffered()) {
  if (!offered) return '';
  const marker = settings?.demo_household || null;
  return `
    <div class="card settings-card settings-card--wide settings-card--danger" id="reset-card" data-field="reset">
      <h2 class="card__title">${icon('achtung')} ${escapeHtml(t('household.reset.cardTitle'))}</h2>
      ${marker && demoLeaveOffered(marker) ? `<div class="infobox infobox--achtung infobox--zeile" data-role="reset-demo">
        <span class="infobox__text">${rich('household.reset.cardDemo', { name: demoName(marker.persona) })}</span>
        <span class="infobox__aktion"><button type="button" class="btn btn--sm" data-act="leave-demo">${icon('tuer', { size: 16 })}<span>${escapeHtml(t('demoBanner.leave'))}</span></button></span>
      </div>` : ''}
      <p class="settings-card__hint">${rich('household.reset.cardText')}</p>
      <p class="settings-card__hint" data-role="reset-wizard">${rich('household.reset.wizardHint', { place: wizardPlace() })}</p>
      <button type="button" class="btn btn--danger" id="btn-reset">${icon('eimer', { size: 16 })}<span>${escapeHtml(t('household.reset.cardButton'))}</span></button>
    </div>`;
}


// v3.1.0 (H2) — Belege im Backup: Anzahl, Speicher, Warnung ab 80 % der Grenze
function renderAttachmentUsage(a) {
  const u = a?.usage;
  if (!u || !u.count) return '';
  const mb = (b) => fmt.dec(b / 1048576, 1);
  const pct = u.max_bytes > 0 ? u.bytes / u.max_bytes : 0;
  return `<p class="settings-card__hint${pct >= 0.8 ? ' settings-card__hint--warn' : ''}" style="margin: 0 0 var(--sp-3)">
    ${escapeHtml(tp('settings.backup.attachments', u.count, { size: mb(u.bytes), max: mb(u.max_bytes) }))}
    ${pct >= 0.8 ? ' ' + escapeHtml(t('settings.backup.attachmentsFull')) : ''}
  </p>`;
}


/**
 * v3.15.0 (Paket res) — vorher warnen: Eine Sicherung dieses Haushalts wird größer, als sich hier hochladen lässt. Dann geht
 * das Einspielen über die Datei auf dem Server (data/backups/). Ohne Angabe des Servers (ältere Version) kein Hinweis.
 */
export function renderSizeOverUpload(b) {
  const size = Number(b?.size_bytes) || 0;
  const max = Number(b?.upload_max_bytes) || 0;
  if (!size || !max || size <= max) return '';
  return `<p class="settings-card__hint settings-card__hint--warn" data-role="backup-over-upload">
    ${escapeHtml(t('settings.backup.sizeOverUpload', { size: fmt.int(Math.max(1, Math.round(size / 1048576))), max: fmt.int(Math.floor(max / 1048576)) }))}
  </p>`;
}

/** v3.15.0 (Paket res) — Hinweis mit dem Weg über die Datei auf dem Server (zu groß zum Hochladen). */
function showUploadHint(message) {
  openModal({
    title: t('settings.backup.problemsTitle'),
    body: `<p data-role="backup-upload-limit">${escapeHtml(message)}</p>`,
    footer: `<button type="button" class="btn btn--primary" data-act="ok">${t('common.close')}</button>`,
    onMount({ modalEl, close }) {
      modalEl.querySelector('[data-act="ok"]')?.addEventListener('click', () => close(true));
    },
  });
}

export function wireDataPage(container, utilities, rerender, query = null) {
  // v3.14.0 (Paket B3) — Umzug: aus der Karte oder aus dem Einrichtungsassistenten (#/settings/data?move=1)
  const move = () => openHouseholdImport({ onDone: () => rerender?.() }).catch(e => toastErr(e.message));
  container.querySelector('#btn-move')?.addEventListener('click', move);
  if (query?.get?.('move') && container.querySelector('#btn-move')) {
    try { history.replaceState(history.state, '', '#/settings/data'); } catch { /* egal */ }
    // v3.14.0 (O5) — eingelöst: Nach dem Übernehmen zeichnet sich die Seite mit derselben Anfrage neu (rerender); mit dem
    // alten ?move=1 ging der Dialog sofort wieder auf (Szenario U7)
    query.delete?.('move');
    move();
  }
  // v3.14.0 (Onboarding O3) — Neu anfangen und Beispielhaushalt verlassen, auch aus dem Assistenten und der Liste
  // (#/settings/data?reset=1, ?leave=1). Ohne Markierung (auch ein Beispiel von vor diesem Stand) führt ?leave=1 zu
  // „Neu anfangen“: verlassen lässt sich nur, was markiert ist
  const reset = () => openHouseholdReset({ beforeReload: unlistenAll }).catch(e => toastErr(e.message));
  const leave = () => openDemoLeave({ beforeReload: unlistenAll }).catch(e => toastErr(e.message));
  container.querySelector('#btn-reset')?.addEventListener('click', reset);
  container.querySelector('[data-act="leave-demo"]')?.addEventListener('click', leave);
  if ((query?.get?.('reset') || query?.get?.('leave')) && container.querySelector('#btn-reset')) {
    const wantLeave = !!query.get('leave') && !!container.querySelector('[data-act="leave-demo"]');
    try { history.replaceState(history.state, '', '#/settings/data'); } catch { /* egal */ }
    // v3.14.0 (O5) — eingelöst wie ?move=1: ein Neuzeichnen der Seite öffnet den Dialog nicht noch einmal
    query.delete?.('reset'); query.delete?.('leave');
    // nach dem Router: Er setzt den Fokus nach dem Zeichnen auf die Seite, der Dialog soll ihn behalten
    setTimeout(() => (wantLeave ? leave : reset)(), 0);
  }
  const fmtSel = container.querySelector('#csv-format');
  fmtSel?.addEventListener('change', () => {
    try { localStorage.setItem(CSV_FORMAT_KEY, fmtSel.value); } catch { /* nur für diese Ansicht */ }
    container.querySelectorAll('[data-csv]').forEach(a => { a.href = csvUrl(a.dataset.csv, a.dataset.utility, fmtSel.value); });
  });
  container.querySelector('#btn-export')?.addEventListener('click', async () => {
    // v3.15.0 (Paket res) — der Server schickt die Datei gestreamt, der Browser speichert sie, ohne sie zu lesen. Bis v3.14
    // las die Seite die ganze Sicherung, um sie neu zu schreiben (mit vielen PDFs zu groß für den Browser)
    if (!DEMO) {
      const a = document.createElement('a');
      a.href = api.backupDownloadUrl(); a.download = `energietracker-backup-${todayIso()}.json`;
      a.click();
      return;
    }
    try {
      const data = await api.exportBackup();
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = `energietracker-backup-${todayIso()}.json`;
      a.click(); URL.revokeObjectURL(url);
    } catch (e) { toastErr(e.message); }
  });

  // v2.6.0 — Liste der Snapshots neu laden (nach Anlegen/Löschen)
  const refreshSnapshots = async () => {
    const el = container.querySelector('#snap-list');
    if (!el) return;
    try { el.innerHTML = renderSnapshots(await api.snapshots()); } catch { /* alte Liste bleibt */ }
  };

  container.querySelector('#btn-snapshot')?.addEventListener('click', async () => {
    try {
      const r = await api.snapshotBackup();
      toastOk(t('settings.backup.snapshotToast', { file: r.file || r.path || 'ok' }));
      // v3.15.1 (#142) — beschädigte Belege fehlen in der Sicherung: gleich gesagt, danach unter „Zu tun“
      for (const a of (r.attachments_damaged || []).slice(0, 3)) toast(t('calendar.event.attachmentDamaged', { name: a.name }), 'warning', 12000);
      if (r.attachments_damaged?.length) window.dispatchEvent(new CustomEvent('et:badges-refresh'));
      refreshSnapshots();
    } catch (e) { toastErr(e.message); }
  });

  container.querySelector('#snap-list')?.addEventListener('click', async (ev) => {
    const restoreBtn = ev.target.closest('[data-snap-restore]');
    const deleteBtn  = ev.target.closest('[data-snap-delete]');
    if (!restoreBtn && !deleteBtn) return;
    const btn  = restoreBtn || deleteBtn;
    const name = btn.getAttribute(restoreBtn ? 'data-snap-restore' : 'data-snap-delete');
    const date = stampText(btn.getAttribute('data-snap-date'));
    if (restoreBtn) {
      const ok = await confirmModal({
        title: t('settings.backup.snapRestoreTitle'),
        message: t('settings.backup.snapRestoreMsg', { date }),
        confirmLabel: t('settings.backup.snapRestore').replace(/…$/, ''), danger: true,
      });
      if (!ok) return;
      try {
        const report = await withSnapshotGuard(
          () => api.restoreSnapshot(name),
          () => api.restoreSnapshot(name, { allowWithoutSnapshot: true }));
        if (!report) return;
        afterRestore(t('settings.backup.snapRestored'));
      } catch (e) { showBackupError(e); }
      return;
    }
    const ok = await confirmModal({
      title: t('settings.backup.snapDeleteTitle'),
      message: t('settings.backup.snapDeleteMsg', { date }),
      confirmLabel: t('settings.backup.snapDelete'), danger: true,
    });
    if (!ok) return;
    try { await api.deleteSnapshot(name); toastOk(t('settings.backup.snapDeleted')); refreshSnapshots(); }
    catch (e) { toastErr(e.message); }
  });

  // F1007 — Demo-Daten-Komfort-Import (v2.13.0: gemeinsam mit der leeren Übersicht)
  container.querySelector('#btn-demo')?.addEventListener('click', () => {
    openSetupWizard({ start: 'demo' }).catch(e => toastErr(e.message));
  });

  container.querySelector('#btn-import')?.addEventListener('click',
    () => container.querySelector('#import-file')?.click());
  // v2.6.0 — Import in zwei Schritten: Erst prüft der Server das Backup
  // (dry_run) und die Vorschau zeigt, was ersetzt wird und was unverändert
  // bleibt; eingespielt wird erst nach der Bestätigung. Ein fehlerhaftes
  // Backup ändert nichts und nennt die Fundstellen.
  container.querySelector('#import-file')?.addEventListener('change', async (e) => {
    const f = e.target.files[0];
    e.target.value = '';
    if (!f) return;
    // v3.15.0 (Paket res) — die Datei geht, wie sie ist, an den Server (kein JSON.parse im Browser; kaputtes JSON meldet der
    // Server). Größer als die Grenze, die der Server kennt: gar nicht erst hochladen, sondern den Weg über den Server nennen
    const mb = (b) => fmt.int(Math.ceil(b / 1048576));
    const max = Number(container.querySelector('#backup-card')?.dataset.uploadMax) || 0;
    if (max && f.size > max) {
      showUploadHint(t('errors.backup.uploadTooLarge', { size: mb(f.size), max: fmt.int(Math.floor(max / 1048576)) }));
      return;
    }
    try {
      const preview = await api.importBackupFile(f, { dryRun: true });
      if (!await confirmImport(preview, utilities)) return;
      const report = await withSnapshotGuard(
        () => api.importBackupFile(f),
        () => api.importBackupFile(f, { allowWithoutSnapshot: true }));
      if (!report) return;
      const snap = report.auto_snapshot_before_restore;
      afterRestore(typeof snap === 'string'
        ? t('settings.backup.importedSnap', { snap })
        : t('settings.backup.imported'));
    } catch (err) {
      // 413 von der App: Der Text nennt Größe, Grenze und Weg. 413 von davor (Webserver, Proxy, Ingress von Home Assistant;
      // keine Antwort der App): derselbe Weg mit der Größe der Datei
      if (err?.status === 413) { showUploadHint(err.code === 'errors.backup.uploadTooLarge' ? err.message : t('settings.backup.uploadBlocked', { size: mb(f.size) })); return; }
      // Verbindung beim Hochladen abgebrochen (keine Antwort): Bei einer großen Datei schneidet oft eine Stelle davor ab
      if (err?.status === 0 && err?.code === 'network' && f.size > 1048576) { showUploadHint(t('settings.backup.uploadAborted', { size: mb(f.size) })); return; }
      if (err?.code === 'errors.http.bodyInvalid') { toastErr(t('settings.backup.migrateReadError', { msg: err.message })); return; }
      showBackupError(err);
    }
  });
}


// ── v2.6.0 — Snapshots und Import ────────────────────────────────────────

function renderSnapshots(list, admin = backupAdmin()) {
  if (!Array.isArray(list) || !list.length) return `<p class="muted">${t('settings.backup.snapshotsNone')}</p>`;
  return `<div class="table-wrap"><table class="table table--compact">
    <thead><tr>
      <th scope="col">${t('settings.backup.colDate')}</th>
      <th scope="col">${t('settings.backup.colReason')}</th>
      <th scope="col" class="num snapshot-list__size">${t('settings.backup.colSize')}</th>
      <th scope="col"><span class="sr-only">${t('common.actions')}</span></th>
    </tr></thead>
    <tbody>${list.map(s => `<tr>
      <td title="${escapeHtml(s.name)}">${stampHtml(s.created_at)}</td>
      <td>${escapeHtml(t('settings.backup.reason.' + (s.reason || 'manual')))}</td>
      <td class="num snapshot-list__size">${bytesText(s.size)}</td>
      <td class="snapshot-list__actions">
        <a class="icon-btn" href="${api.snapshotUrl(s.name)}" download="${escapeHtml(s.name)}" title="${t('settings.backup.snapDownload')}" aria-label="${t('settings.backup.snapDownload')}">${icon('herunter')}</a>
        ${admin ? `<button type="button" class="icon-btn" data-snap-restore="${escapeHtml(s.name)}" data-snap-date="${escapeHtml(s.created_at)}" title="${t('settings.backup.snapRestore')}" aria-label="${t('settings.backup.snapRestore')}">${icon('zurueck')}</button>
        <button type="button" class="icon-btn" data-snap-delete="${escapeHtml(s.name)}" data-snap-date="${escapeHtml(s.created_at)}" title="${t('settings.backup.snapDelete')}" aria-label="${t('settings.backup.snapDelete')}">${icon('eimer')}</button>` : ''}
      </td>
    </tr>`).join('')}</tbody>
  </table></div>`;
}


// Zeitstempel (ISO mit Uhrzeit) im Format der Oberflächensprache: lib/format.js stampText (v3.14.0, auch für die Meldungen,
// die auf eine Sicherung zeigen)
export const stampHtml = (iso) => escapeHtml(stampText(iso));


function bytesText(n) {
  const b = Number(n) || 0;
  return b >= 1048576 ? `${fmt.num(b / 1048576, 1)} MB` : `${fmt.int(Math.max(1, Math.round(b / 1024)))} KB`;
}


/**
 * Einspielen mit Rückweg: Scheitert der Sicherungs-Snapshot vorher (409),
 * fragt die Oberfläche nach, statt still ohne Rückweg weiterzumachen.
 * Liefert den Bericht oder null (abgebrochen).
 */
async function withSnapshotGuard(run, runWithoutSnapshot) {
  try {
    return await run();
  } catch (e) {
    if (e.status !== 409 || e.code !== 'errors.backup.snapshotFailed') throw e;
    const ok = await confirmModal({
      title: t('settings.backup.noSnapshotTitle'),
      message: e.message,
      confirmLabel: t('settings.backup.noSnapshotBtn'), danger: true,
    });
    return ok ? runWithoutSnapshot() : null;
  }
}


/** Fehler beim Einspielen: Fundstellen im Dialog, sonst als Hinweis. */
function showBackupError(err) {
  const problems = err?.detail?.problems;
  if (!Array.isArray(problems) || !problems.length) { toastErr(err?.message || String(err)); return; }
  const rows = problems.map(p => {
    // v3.13.0 (Paket K1) — eine Regel für jede Art (lib/backup-problems.js); bis v3.12 zeigten rund zwanzig den Schlüssel
    const what = backupProblemText(p);
    const where = `${p.pot}${Number.isInteger(p.index) ? ' #' + (p.index + 1) : ''}`;
    return `<li><code>${escapeHtml(where)}</code> — ${escapeHtml(what)}</li>`;
  }).join('');
  openModal({
    title: t('settings.backup.problemsTitle'),
    body: `<p>${escapeHtml(err.message)}</p>
      <ul class="problem-list">${rows}</ul>
      ${problems.length >= 50 ? `<p class="muted">${t('settings.backup.problemsMore')}</p>` : ''}`,
    footer: `<button type="button" class="btn btn--primary" data-act="ok">${t('common.close')}</button>`,
    onMount({ modalEl, close }) {
      modalEl.querySelector('[data-act="ok"]')?.addEventListener('click', () => close(true));
    },
  });
}


/** Vorschau eines geprüften Backups (dry_run); true = einspielen. */
function confirmImport(report, utilities) {
  const label = (key) => (utilities || []).find(u => u.key === key)?.label || key;
  const items = [];
  for (const key of ['settings', 'temperatures', 'reminders', 'recommendations_dismissed']) {
    if (report[key] == null) continue;
    items.push(key === 'settings'
      ? escapeHtml(t('settings.backup.top.settings'))
      : `${escapeHtml(t('settings.backup.top.' + key))}: ${fmt.int(report[key])}`);
  }
  for (const [key, counts] of Object.entries(report.utilities || {})) {
    // „Verträge: 1" statt „1 Verträge" — ohne Pluralformen in allen Sprachen richtig
    const parts = Object.entries(counts || {})
      .filter(([, n]) => n > 0)
      .map(([pot, n]) => `${escapeHtml(t('settings.backup.pot.' + pot))}: ${fmt.int(n)}`);
    if (parts.length) items.push(`<strong>${escapeHtml(label(key))}</strong> — ${parts.join(', ')}`);
  }
  const untouched = (report.untouched || []).map(p => {
    const [u, pot] = String(p).split('/');
    return pot ? `${label(u)} – ${t('settings.backup.pot.' + pot)}` : t('settings.backup.top.' + u);
  });
  // v3.14.0 — Einträge ohne ihren Zähler, Elternzähler oder ihre Gruppe (etwa aus einer älteren Version): Der Server spielt
  // sie wie gesichert ein und zählt sie je Verbrauchsart und Topf (`unlinked`); hier ein Hinweis, kein Fehler. Ein Server
  // vor 3.14 schickt den Schlüssel nicht (dann kein Hinweis).
  const unlinked = Object.entries(report.unlinked || {}).flatMap(([u, pots]) => Object.entries(pots || {})
    .filter(([, n]) => Number(n) > 0)
    .map(([pot, n]) => `${escapeHtml(label(u))} – ${escapeHtml(t('settings.backup.pot.' + pot))}: ${fmt.int(n)}`));
  // v3.14.0 — Werte, die den heutigen Regeln nicht entsprechen (etwa aus einer älteren Version): ebenso wie gesichert
  // übernommen, je Topf gezählt (`outdated`: „strom/readings“ oder „settings“ → Anzahl)
  const outdated = Object.entries(report.outdated || {}).filter(([, n]) => Number(n) > 0).map(([p, n]) => {
    const [u, pot] = String(p).split('/');
    return `${escapeHtml(pot ? `${label(u)} – ${t('settings.backup.pot.' + pot)}` : t('settings.backup.top.' + u))}: ${fmt.int(n)}`;
  });
  return new Promise(resolve => {
    openModal({
      title: t('settings.backup.previewTitle'),
      body: `<p>${t('settings.backup.previewIntro')}</p>
        <ul class="import-preview">${items.map(i => `<li>${i}</li>`).join('')}</ul>
        ${untouched.length ? `<p class="muted">${escapeHtml(t('settings.backup.previewUntouched', { list: untouched.join(', ') }))}</p>` : ''}
        ${unlinked.length ? `<div class="infobox infobox--info" role="note" data-role="import-unlinked">
          <p>${rich('settings.backup.unlinkedIntro', { page: t('settings.page.system.title'), diag: t('settings.diag.title') })}</p>
          <ul>${unlinked.map(i => `<li>${i}</li>`).join('')}</ul></div>` : ''}
        ${outdated.length ? `<div class="infobox infobox--info" role="note" data-role="import-outdated">
          <p>${rich('settings.backup.outdatedIntro', { page: t('settings.page.system.title'), diag: t('settings.diag.title') })}</p>
          <ul>${outdated.map(i => `<li>${i}</li>`).join('')}</ul></div>` : ''}
        <p data-role="restore-notice">${rich('settings.backup.restoreNotice')} ${infoNote(t('settings.backup.restoreNoticeTerm'), t('settings.backup.restoreNoticeInfo'))}</p>
        <div class="infobox infobox--achtung">${escapeHtml(t('settings.backup.importConfirmMsg'))}</div>`,
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
        <button type="button" class="btn btn--danger" data-act="ok">${t('settings.backup.importConfirmBtn')}</button>`,
      onMount({ modalEl, close }) {
        modalEl.querySelector('[data-act="cancel"]')?.addEventListener('click', () => close(false));
        modalEl.querySelector('[data-act="ok"]')?.addEventListener('click', () => close(true));
      },
    }).closedPromise.then(v => resolve(v === true));
  });
}


/**
 * Nach Demo-Daten, Import oder Wiederherstellung die App neu starten.
 *
 * v2.11.0 (Review UI-24) — bis v2.10 wurden hier Zwischenspeicher und
 * Seitenleiste einzeln erneuert. Sprache, Land, Theme-Farben und Badges
 * blieben dabei auf dem alten Stand, und nach Demo-Daten zeigte die
 * Seitenleiste weiter drei statt acht Verbrauchsarten. Ein Neustart erneuert
 * alles; die Meldung erscheint danach. Die eigenen Listener (beforeunload)
 * gehen vorher ab, damit kein „ungespeicherte Änderungen" dazwischenfragt.
 */
function afterRestore(message) {
  unlistenAll();
  toastAfterReload(message);
  location.reload();
}
