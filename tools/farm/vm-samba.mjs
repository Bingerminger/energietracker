#!/usr/bin/env node
// v3.14.0 (Paket C6) — Probe in der VM der Test-Farm (tools/farm/README.md, „VM“): der überwachte Ordner der App
// für Home Assistant in /share, beschrieben über die App „Samba share“ wie von einem Rechner im Netz.
// Aufruf nur über tools/farm/vm.sh samba (aus „sauber“, danach zurück auf „sauber“):
//   node vm-samba.mjs <ip>
//
// Ablauf:
//   1. App aus dem Arbeitsstand als lokale App (der Supervisor baut sie in der VM), App „Samba share“ mit
//      erfundenem Zugang, smbclient in „Terminal & SSH“ (spricht SMB über die Adresse der VM, wie ein Rechner im Netz)
//   2. Fall a: ein PDF über SMB in den Ordner, den die App beim Start angelegt hat
//   3. Fall b: die Ablage `übernommen/` über SMB angelegt, bevor die App es tut
//   4. Fall c: der Ordner selbst über SMB neu angelegt, danach die App neu gestartet
//   5. Rechte-Flags des Supervisors (app_drop_net_raw, app_reduced_capabilities), wenn er sie kennt
// Festgehalten werden Besitzer, Gruppe und Rechte numerisch (`stat -c '%u:%g %a'`; die Namen unterscheiden sich je
// Container), ob die App liest, einliest und verschiebt, und was `folder.writable` meldet. Am Ende eine Tabelle.
// Nur ein erfundenes PDF, Zugänge erfunden und nur in der VM gültig.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { HaWs, api, bericht, haAnmelden, isObj, sleep, warten } from './lib.mjs';

const E = process.env;
const CACHE = join(E.HOME || '', '.cache', 'energietracker-farm');
const SSH_KEY = E.FARM_VM_SSH_KEY || join(CACHE, 'ssh', 'id_ed25519');
const APP_DIR = E.FARM_VM_APP_DIR || join(CACHE, 'vm-app');
const LOKAL = 'local_energietracker';
const SAMBA = 'core_samba';
const ADMIN = { username: 'farm', password: 'farm-ha-123' };
const SMB = { username: 'farm', password: 'farm-smb-123' };
const ORDNER = '/share/energietracker/posteingang';
const FLAGS = ['app_drop_net_raw', 'app_reduced_capabilities'];

const ip = process.argv[2];
if (!ip) { console.error('Adresse der VM fehlt'); process.exit(2); }
const BASE = `http://127.0.0.1:${E.FARM_PORT_VM_HA || 19855}`;   // Weiterleitung aus vm.sh (vm/relay.yml)
const { check, hinweis, abschnitt, ende } = bericht();

const sshArgs = ['-i', SSH_KEY, '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=no', '-o', `UserKnownHostsFile=${join(CACHE, 'ssh', 'known_hosts')}`,
    '-o', 'ConnectTimeout=10', `root@${ip}`];
const ssh = (cmd, input) => execFileSync('ssh', [...sshArgs, cmd], { encoding: 'utf8', input, stdio: ['pipe', 'pipe', 'pipe'], maxBuffer: 16 * 1024 * 1024 });
const lokalOrdner = () => ssh('if [ -d /local_apps ]; then echo /local_apps; else echo /addons; fi').trim();
function kopieren(quelle, ziel) {
    const tar = execFileSync('tar', ['-c', '-f', '-', '-C', quelle, '.'], { env: { ...E, COPYFILE_DISABLE: '1' }, maxBuffer: 1024 * 1024 * 1024 });
    execFileSync('ssh', [...sshArgs, `rm -rf '${ziel}' && mkdir -p '${ziel}' && tar -x -f - -C '${ziel}'`], { input: tar, stdio: ['pipe', 'pipe', 'pipe'] });
}
/** Besitzer:Gruppe Rechte (numerisch) oder „fehlt“. */
const stat = (p) => ssh(`stat -c '%u:%g %a' '${p}' 2>/dev/null || echo fehlt`).trim();
/** Darf www-data (UID und GID 82 im Image) laut `stat` dort schreiben? */
function schreibbarFuer82(s) {
    const m = /^(\d+):(\d+) ([0-7]{3,4})$/.exec(s);
    if (!m) return false;
    const mode = m[3].slice(-3).split('').map(Number);
    return (m[1] === '82' && (mode[0] & 2) !== 0) || (m[2] === '82' && (mode[1] & 2) !== 0) || (mode[2] & 2) !== 0;
}
/** smbclient gegen die Freigabe „share“ über die Adresse der VM; `befehle` wie in smbclient -c. */
const smb = (befehle) => ssh(`smbclient '//${ip}/share' -U '${SMB.username}%${SMB.password}' -c '${befehle}' 2>&1`);
const pdf = (tag) => `%PDF-1.4\n% farm samba ${tag}\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n`;

let ws = null;
async function verbinden() {
    const access = await haAnmelden(BASE, ADMIN);
    ws?.close();
    ws = await HaWs.verbinden(BASE, access);
}
const info = (slug) => ws.sup(`/addons/${slug}/info`);
async function installieren(slug) {
    try { await ws.sup(`/store/addons/${slug}/install`, 'post', undefined, null); }
    catch (e) {
        if (!/not found|404/i.test(String(e.message))) throw e;
        await ws.sup(`/addons/${slug}/install`, 'post', undefined, null);
    }
}
async function ingress() {
    const i = await info(LOKAL);
    const s = await ws.sup('/ingress/session', 'post');
    const cookie = `ingress_session=${s.session}`;
    return (method, pfad, o = {}) => api(`${BASE}${i.ingress_entry}/api.php`, method, pfad, { ...o, headers: { ...(o.headers ?? {}), Cookie: cookie } });
}
async function appBereit(sekunden = 300) {
    return warten('App gesund', sekunden, async () => {
        if ((await info(LOKAL)).state !== 'started') return null;
        const a = await ingress();
        return (await a('GET', '/health')).status === 200 ? a : null;
    }, 3000);
}

const zeilen = [];   // Tabelle am Ende
const zeile = (fall, was, wert) => { zeilen.push([fall, was, wert]); hinweis(`${fall} · ${was}: ${wert}`); };
let app = null;
const folder = async () => (await app('GET', '/inbox')).d?.folder ?? null;
const scan = async () => (await app('POST', '/inbox/folder', { json: {} })).d ?? {};
/**
 * Datei über SMB ablegen, warten, bis sie „gesetzt“ ist (FolderIntake::SETTLE_SECONDS), dann einlesen lassen. Der
 * Gesundheitscheck des Supervisors kann den Lauf nach einer Anfrage (FolderIntake::tick) vorher auslösen; gezählt wird
 * deshalb der Endstand: Eintrag im Posteingang, Datei im Ordner oder in `übernommen/`.
 */
async function ablegenUndEinlesen(fall, name, inhalt, unter = 'energietracker/posteingang') {
    ssh(`mkdir -p /tmp/c6 && cat > '/tmp/c6/${name}'`, inhalt);
    const out = smb(`cd ${unter}; put /tmp/c6/${name} ${name}`);
    zeile(fall, `${name} über SMB abgelegt`, /NT_STATUS_/.test(out) ? `Fehler: ${out.trim().split('\n').pop()}` : 'ja');
    zeile(fall, `${name} Besitzer, Rechte`, stat(`${ORDNER}/${name}`));
    await sleep(12000);
    const vor = await folder();
    zeile(fall, '`folder` vor dem Einlesen', JSON.stringify(vor));
    const r = await scan();
    const imp = (r.imported ?? []).find((x) => x.name === name);
    const dup = (r.duplicates ?? []).find((x) => x.name === name);
    const sk = [...(r.skipped ?? []), ...(r.failed ?? [])].find((x) => x.name === name);
    zeile(fall, 'Lauf (POST /api/inbox/folder)', imp ? `eingelesen, moved ${JSON.stringify(imp.moved)}` : dup ? `Doppel, moved ${JSON.stringify(dup.moved)}`
        : sk ? `nicht eingelesen (${sk.reason})` : r.blocked ? `nichts eingelesen (blocked: ${r.blocked})` : 'nichts (schon vorher eingelesen)');
    const eintrag = ((await app('GET', '/inbox')).d?.entries ?? []).some((e) => e.name === name);
    const liegt = stat(`${ORDNER}/${name}`);
    const ablage = stat(`${ORDNER}/übernommen/${name}`);
    zeile(fall, 'Eintrag im Posteingang', eintrag ? 'ja' : 'nein');
    zeile(fall, `${name} danach`, `im Ordner ${liegt}; in übernommen/ ${ablage}`);
    return { vor, eintrag, verschoben: liegt === 'fehlt' && ablage !== 'fehlt', liegt: liegt !== 'fehlt' };
}

await abschnitt('Home Assistant OS, Supervisor', async () => {
    await warten('Home Assistant', 600, async () => { await verbinden(); return true; }, 5000);
    const core = await ws.sup('/core/info');
    const os = await ws.sup('/os/info').catch(() => ({}));
    const sv = await ws.sup('/supervisor/info');
    check(`Home Assistant ${core.version}, OS ${os.version ?? '?'}, Supervisor ${sv.version}`, true);
    zeile('Umgebung', 'Versionen', `Home Assistant ${core.version}, OS ${os.version ?? '?'}, Supervisor ${sv.version}`);
    const text = JSON.stringify(sv);
    const bekannt = FLAGS.filter((f) => text.includes(f));
    zeile('Umgebung', 'Rechte-Flags im Supervisor', bekannt.length ? bekannt.join(', ') : `nicht verfügbar (Supervisor ${sv.version}; Felder: ${Object.keys(sv).join(', ')})`);
    await ws.sup('/store/reload', 'post', undefined, 300);
});

await abschnitt('App aus dem Arbeitsstand, Samba share, smbclient', async () => {
    kopieren(join(APP_DIR, 'arbeitsstand', 'energietracker'), `${lokalOrdner()}/energietracker`);
    await ws.sup('/store/reload', 'post', undefined, 300);
    const t0 = Date.now();
    await installieren(LOKAL);
    hinweis(`Bau und Installation in der VM: ${Math.round((Date.now() - t0) / 1000)} s`);
    await ws.sup(`/addons/${LOKAL}/start`, 'post', undefined, 300);
    app = await appBereit();
    check('App aus dem Arbeitsstand läuft', !!app, (await info(LOKAL)).version);
    if (!(await info(SAMBA).catch(() => ({}))).version) await installieren(SAMBA);
    const s = await info(SAMBA);
    hinweis(`Samba share ${s.version}, Optionen ab Werk: ${JSON.stringify(s.options)}`);
    await ws.sup(`/addons/${SAMBA}/options`, 'post', { options: { ...s.options, username: SMB.username, password: SMB.password } });
    await ws.sup(`/addons/${SAMBA}/start`, 'post', undefined, 300);
    await warten('Samba share gestartet', 120, async () => (await info(SAMBA)).state === 'started', 3000);
    ssh('command -v smbclient >/dev/null || apk add --no-cache samba-client >/dev/null');
    const ls = smb('ls');
    check('Freigabe „share“ über SMB erreichbar', /energietracker/.test(ls), ls.trim().split('\n').slice(0, 3).join(' | '));
    zeile('Grundstand', 'Samba share', `${s.version}`);
    zeile('Grundstand', '/share/energietracker', stat('/share/energietracker'));
    zeile('Grundstand', ORDNER, stat(ORDNER));
    const f = await folder();
    zeile('Grundstand', '`folder`', JSON.stringify(f));
    check('Ordner beim Start angelegt und beschreibbar', f?.present === true && f?.writable === true, JSON.stringify(f));
});

await abschnitt('Fall a: PDF über SMB in den Ordner der App', async () => {
    const a = await ablegenUndEinlesen('a', 'brief-a.pdf', pdf('a'));
    check('über SMB abgelegt, eingelesen und nach übernommen/ verschoben', a.eintrag && a.verschoben, JSON.stringify(a));
    zeile('a', 'übernommen/', stat(`${ORDNER}/übernommen`));
    zeile('a', '`folder` danach', JSON.stringify(await folder()));
});

await abschnitt('Fall b: Ablage übernommen/ über SMB angelegt', async () => {
    ssh(`rm -rf '${ORDNER}/übernommen'`);
    const out = smb('cd energietracker/posteingang; mkdir übernommen');
    zeile('b', 'übernommen/ über SMB angelegt', /NT_STATUS_/.test(out) ? `Fehler: ${out.trim()}` : stat(`${ORDNER}/übernommen`));
    const b = await ablegenUndEinlesen('b', 'brief-b.pdf', pdf('b'));
    hinweis(`Fall b: ${JSON.stringify(b)}`);
    const frei = schreibbarFuer82(stat(`${ORDNER}/übernommen`));
    // v3.14.0 (W2-42) — ohne Schreibrecht liest die App nichts ein: kein Eintrag, die Datei bleibt liegen
    check(`\`writable\` ${frei ? 'true' : 'false'} wie die Rechte der Ablage, die Datei ${frei ? 'eingelesen und verschoben' : 'nicht eingelesen, sie bleibt liegen'}`,
        b.vor?.writable === frei && (frei ? b.eintrag && b.verschoben : !b.eintrag && b.liegt), JSON.stringify(b));
    const r2 = await scan();
    zeile('b', 'zweiter Lauf', JSON.stringify({ imported: (r2.imported ?? []).length, duplicates: (r2.duplicates ?? []).map((x) => [x.name, x.moved]) }));
});

await abschnitt('Fall c: Ordner über SMB neu angelegt, dann App neu gestartet', async () => {
    ssh(`rm -rf '${ORDNER}'`);
    const out = smb('cd energietracker; mkdir posteingang; cd posteingang; mkdir übernommen');
    zeile('c', 'posteingang/ und übernommen/ über SMB angelegt', /NT_STATUS_/.test(out) ? `Fehler: ${out.trim()}` : `${stat(ORDNER)} · ${stat(`${ORDNER}/übernommen`)}`);
    const f1 = await folder();
    zeile('c', '`folder` vor dem Neustart', JSON.stringify(f1));
    const frei = schreibbarFuer82(stat(ORDNER)) && schreibbarFuer82(stat(`${ORDNER}/übernommen`));
    check(`\`writable\` ${frei} wie die Rechte von Ordner und Ablage`, f1?.present === true && f1?.writable === frei, JSON.stringify(f1));
    await ws.sup(`/addons/${LOKAL}/restart`, 'post', undefined, 300);
    app = await appBereit();
    zeile('c', 'nach dem Neustart', `${stat(ORDNER)} · übernommen/ ${stat(`${ORDNER}/übernommen`)}`);
    const f2 = await folder();
    zeile('c', '`folder` nach dem Neustart', JSON.stringify(f2));
    // die fremde Ablage über SMB löschen: die App legt sie beim nächsten Verschieben selbst an
    const del = smb('cd energietracker/posteingang; rmdir übernommen');
    zeile('c', 'übernommen/ über SMB gelöscht', /NT_STATUS_/.test(del) ? `Fehler: ${del.trim()}` : 'ja');
    const f3 = await folder();
    zeile('c', '`folder` danach', JSON.stringify(f3));
    check('nach Neustart und ohne fremde Ablage beschreibbar', f3?.writable === true, JSON.stringify(f3));
    const c = await ablegenUndEinlesen('c', 'brief-c.pdf', pdf('c'));
    check('danach eingelesen und verschoben', c.eintrag && c.verschoben, JSON.stringify(c));
});

await abschnitt('Fall d: Rechte-Flags des Supervisors an (app_drop_net_raw, app_reduced_capabilities)', async () => {
    const sv = await ws.sup('/supervisor/info');
    const key = Object.keys(sv).find((k) => FLAGS.some((f) => JSON.stringify(sv[k] ?? null).includes(f)));
    zeile('d', 'Feld im Supervisor', key ? `${key} = ${JSON.stringify(sv[key])}` : 'keins');
    if (!key || !isObj(sv[key])) { hinweis('Form unbekannt: Flags nicht gesetzt'); return; }
    await ws.sup('/supervisor/options', 'post', { [key]: { ...sv[key], ...Object.fromEntries(FLAGS.map((f) => [f, true])) } });
    const nach = (await ws.sup('/supervisor/info'))[key];
    zeile('d', 'nach dem Setzen', JSON.stringify(nach));
    if (!check('Flags an', FLAGS.every((f) => nach?.[f] === true), JSON.stringify(nach))) return;
    // stoppen und starten: der Supervisor legt den Container neu an, jetzt mit den verringerten Rechten
    await ws.sup(`/addons/${LOKAL}/stop`, 'post', undefined, 120);
    await ws.sup(`/addons/${LOKAL}/start`, 'post', undefined, 300);
    app = await appBereit();
    check('App startet mit den Flags (gesund)', !!app);
    zeile('d', ORDNER, stat(ORDNER));
    const d = await ablegenUndEinlesen('d', 'brief-d.pdf', pdf('d'));
    check('mit den Flags über SMB eingelesen und verschoben', d.eintrag && d.verschoben, JSON.stringify(d));
});

console.log('\n| Fall | Was | Ergebnis |\n|---|---|---|');
for (const [f, w, v] of zeilen) console.log(`| ${f} | ${w} | ${String(v).replace(/\\/g, '\\\\').replace(/\|/g, '\\|')} |`);
ws?.close();
process.exit(ende());
