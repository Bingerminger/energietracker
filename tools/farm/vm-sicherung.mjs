#!/usr/bin/env node
// v3.15.0 (Tor, L-RES) — Probe in der VM der Test-Farm (tools/farm/README.md, „VM“): große Sicherung über den Ingress der
// App für Home Assistant, so wie die Seite „Sicherung und Wiederherstellung“ sie hoch- und herunterlädt.
// Aufruf nur über tools/farm/vm.sh sicherung (aus „sauber“, danach zurück auf „sauber“):
//   node vm-sicherung.mjs <ip>
//
// Ablauf:
//   1. App aus dem Arbeitsstand als lokale App (der Supervisor baut sie in der VM), Beispielhaushalt „showcase“
//   2. Sicherungen von etwa 300 und 900 MB in der App erzeugt: erfundene PDFs zu 1 MiB (Zufall, nicht komprimierbar) als
//      Belege über den Ingress, dann „Sicherung herunterladen“ über den Ingress (`api.php/api/backup/export?download=1`)
//   3. Jede Sicherung über den Ingress einspielen wie die Seite: erst Trockenlauf (Vorschau), dann echt; Antwort, Dauer und
//      freier Speicher der VM währenddessen
// Festgehalten wird, was ankommt: 200 mit Vorschau, 413 von davor oder ein Abbruch ohne Antwort. Am Ende eine Tabelle.
// FARM_SICHERUNG_MB (Standard „300,900“): Zielgrößen der Sicherungen. Nur erfundene Dateien, Zugänge erfunden und nur in
// der VM gültig.
import { execFile, execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { promisify } from 'node:util';
import { HaWs, api, bericht, haAnmelden, warten } from './lib.mjs';

const E = process.env;
const CACHE = join(E.HOME || '', '.cache', 'energietracker-farm');
const SSH_KEY = E.FARM_VM_SSH_KEY || join(CACHE, 'ssh', 'id_ed25519');
const APP_DIR = E.FARM_VM_APP_DIR || join(CACHE, 'vm-app');
const ARBEIT = join(CACHE, 'vm-sicherung');
const LOKAL = 'local_energietracker';
// Der erfundene Verwalter der VM steht einmal in vm-pruefen.mjs (dort angelegt); hier nur gelesen
const ADMIN = (() => {
    const m = /const ADMIN = \{[^}]*username: '([^']+)', password: '([^']+)'/.exec(readFileSync(new URL('./vm-pruefen.mjs', import.meta.url), 'utf8'));
    if (!m) { console.error('Zugang der VM in vm-pruefen.mjs nicht gefunden'); process.exit(2); }
    return { username: m[1], password: m[2] };
})();
const ZIELE = String(E.FARM_SICHERUNG_MB || '300,900').split(',').map(Number).filter((n) => n > 0).sort((a, b) => a - b);
const MIB = 1048576;

const ip = process.argv[2];
if (!ip) { console.error('Adresse der VM fehlt'); process.exit(2); }
const BASE = `http://127.0.0.1:${E.FARM_PORT_VM_HA || 19855}`;   // Weiterleitung aus vm.sh (vm/relay.yml)
const { check, hinweis, abschnitt, ende } = bericht();

const sshArgs = ['-i', SSH_KEY, '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=no', '-o', `UserKnownHostsFile=${join(CACHE, 'ssh', 'known_hosts')}`,
    '-o', 'ConnectTimeout=10', `root@${ip}`];
const ssh = (cmd) => execFileSync('ssh', [...sshArgs, cmd], { encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'] });
const sshAsync = promisify(execFile);
const lokalOrdner = () => ssh('if [ -d /local_apps ]; then echo /local_apps; else echo /addons; fi').trim();
function kopieren(quelle, ziel) {
    const tar = execFileSync('tar', ['-c', '-f', '-', '-C', quelle, '.'], { env: { ...E, COPYFILE_DISABLE: '1' }, maxBuffer: 1024 * 1024 * 1024 });
    execFileSync('ssh', [...sshArgs, `rm -rf '${ziel}' && mkdir -p '${ziel}' && tar -x -f - -C '${ziel}'`], { input: tar, stdio: ['pipe', 'pipe', 'pipe'] });
}
/** Freier Speicher der VM in MB (MemAvailable), ohne die Ereignisschleife anzuhalten. */
async function freiMb() {
    try {
        const { stdout } = await sshAsync('ssh', [...sshArgs, "awk '/MemAvailable/ {print int($2 / 1024)}' /proc/meminfo"]);
        return Number(stdout.trim()) || null;
    } catch { return null; }
}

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
/** Ingress wie die Seitenleiste: Sitzung des angemeldeten Benutzers, Anfragen mit dem Cookie (vm-pruefen.mjs). */
async function ingress() {
    const i = await info(LOKAL);
    let s;
    try { s = await ws.call({ type: 'supervisor/ingress/session', slug: LOKAL }); }
    catch (e) {
        if (!/^unknown_command/.test(String(e.message))) throw e;
        s = await ws.sup('/ingress/session', 'post');
    }
    const cookie = `ingress_session=${s.session}`;
    const base = `${BASE}${i.ingress_entry}/api.php`;
    return {
        api: (method, pfad, o = {}) => api(base, method, pfad, { ...o, headers: { ...(o.headers ?? {}), Cookie: cookie } }),
        /** Roher Körper (Buffer) wie fetch der Seite; Ergebnis mit Status, Text und Dauer, ein Abbruch als status 0. */
        roh: async (method, pfad, body, typ, timeout = 900000) => {
            const t0 = Date.now();
            try {
                const r = await fetch(`${base}/api${pfad}`, { method, body, headers: { Cookie: cookie, Accept: 'application/json', ...(typ ? { 'Content-Type': typ } : {}) },
                    redirect: 'manual', signal: AbortSignal.timeout(timeout) });
                const buf = Buffer.from(await r.arrayBuffer());
                return { status: r.status, headers: r.headers, buf, s: Math.round((Date.now() - t0) / 1000) };
            } catch (e) {
                return { status: 0, fehler: String(e?.cause?.code || e?.message || e), buf: Buffer.alloc(0), s: Math.round((Date.now() - t0) / 1000) };
            }
        },
    };
}
async function appBereit(sekunden = 300) {
    return warten('App gesund', sekunden, async () => {
        if ((await info(LOKAL)).state !== 'started') return null;
        const a = await ingress();
        return (await a.api('GET', '/health')).status === 200 ? a : null;
    }, 3000);
}
const pdf = (n) => Buffer.concat([Buffer.from(`%PDF-1.4\n% farm sicherung ${n}\n`), randomBytes(MIB), Buffer.from('\n%%EOF\n')]);
const kurz = (r) => { try { const j = JSON.parse(r.buf.toString('utf8')); return JSON.stringify(j.data ?? j).slice(0, 160); } catch { return r.buf.toString('utf8').slice(0, 160).replace(/\s+/g, ' '); } };

const zeilen = [];
const zeile = (fall, was, wert) => { zeilen.push([fall, was, wert]); hinweis(`${fall} · ${was}: ${wert}`); };
let app = null;
const dateien = [];   // [{mb, pfad, groesse}]

await abschnitt('Home Assistant OS, Supervisor', async () => {
    await warten('Home Assistant', 600, async () => { await verbinden(); return true; }, 5000);
    const core = await ws.sup('/core/info');
    const os = await ws.sup('/os/info').catch(() => ({}));
    const sv = await ws.sup('/supervisor/info');
    check(`Home Assistant ${core.version}, OS ${os.version ?? '?'}, Supervisor ${sv.version}`, true);
    zeile('Umgebung', 'Versionen', `Home Assistant ${core.version}, OS ${os.version ?? '?'}, Supervisor ${sv.version}`);
    zeile('Umgebung', 'Speicher der VM frei', `${await freiMb()} MB`);
    await ws.sup('/store/reload', 'post', undefined, 300);
});

await abschnitt('App aus dem Arbeitsstand, Beispielhaushalt', async () => {
    kopieren(join(APP_DIR, 'arbeitsstand', 'energietracker'), `${lokalOrdner()}/energietracker`);
    await ws.sup('/store/reload', 'post', undefined, 300);
    const t0 = Date.now();
    await installieren(LOKAL);
    hinweis(`Bau und Installation in der VM: ${Math.round((Date.now() - t0) / 1000)} s`);
    await ws.sup(`/addons/${LOKAL}/start`, 'post', undefined, 300);
    app = await appBereit();
    const i = await info(LOKAL);
    check('App aus dem Arbeitsstand läuft', !!app, i.version);
    const stream = (/^ingress_stream:\s*(\S+)/m.exec(readFileSync(join(APP_DIR, 'arbeitsstand', 'energietracker', 'config.yaml'), 'utf8')) || [])[1] ?? 'nicht gesetzt';
    zeile('Grundstand', 'App', `${i.version}, ingress_stream ${stream} (config.yaml)`);
    const imp = await app.api('POST', '/demo/import', { json: { force: true, persona: 'showcase' }, timeout: 180000 });
    check('Beispielhaushalt „showcase“ geladen', imp.status === 200, `HTTP ${imp.status}`);
    const q = await app.api('PATCH', '/settings', { json: { attachments_max_mb: 2000 } });
    check('Platz für Belege 2.000 MB (für die große Sicherung)', q.status === 200, `HTTP ${q.status}`);
    const g = (await app.api('GET', '/attachments')).d?.backup ?? {};
    zeile('Grundstand', 'Grenze der App fürs Hochladen', `${Math.round(Number(g.upload_max_bytes ?? 0) / MIB)} MB`);
});

await abschnitt('Sicherungen in der App erzeugen und über den Ingress herunterladen', async () => {
    rmSync(ARBEIT, { recursive: true, force: true });
    mkdirSync(ARBEIT, { recursive: true });
    let belege = 0;
    for (const mb of ZIELE) {
        // Base64 vergrößert um 4/3; der Beispielhaushalt bringt wenige MB mit
        const ziel = Math.ceil((mb * 3) / 4);
        let fehler = 0;
        while (belege < ziel) {
            belege++;
            const r = await app.roh('POST', `/attachments?kind=other&name=beleg-${belege}.pdf`, pdf(belege), 'application/pdf', 60000);
            if (r.status !== 201) { fehler++; if (fehler === 1) hinweis(`Beleg ${belege}: HTTP ${r.status} ${kurz(r)}`); }
        }
        check(`${ziel} Belege zu 1 MiB über den Ingress angelegt`, fehler === 0, `${fehler} Fehler`);
        const frei0 = await freiMb();
        const r = await app.roh('GET', '/backup/export?download=1', undefined, null);
        const pfad = join(ARBEIT, `sicherung-${mb}.json`);
        writeFileSync(pfad, r.buf);
        const groesse = Math.round(r.buf.length / MIB);
        const datei = /attachment/.test(r.headers?.get?.('content-disposition') ?? '');
        check(`Sicherung herunterladen über den Ingress (?download=1): ${groesse} MB als Datei`, r.status === 200 && datei && groesse >= mb * 0.9,
            `HTTP ${r.status} in ${r.s} s, Content-Disposition ${datei ? 'attachment' : 'fehlt'}`);
        zeile(`${mb} MB`, 'Herunterladen über den Ingress', `HTTP ${r.status}, ${groesse} MB in ${r.s} s, frei vorher ${frei0} MB`);
        dateien.push({ mb, pfad, groesse });
    }
});

for (const { mb, pfad, groesse } of dateien) {
    await abschnitt(`Sicherung ${groesse} MB über den Ingress einspielen`, async () => {
        const body = readFileSync(pfad);
        for (const modus of ['Trockenlauf', 'echt']) {
            const q = modus === 'Trockenlauf' ? '?dry_run=1' : '';
            let min = await freiMb();
            const proben = setInterval(async () => { const f = await freiMb(); if (f !== null && (min === null || f < min)) min = f; }, 2000);
            const r = await app.roh('POST', `/backup/import${q}`, body, 'application/json');
            clearInterval(proben);
            const wie = r.status === 0 ? `Abbruch ohne Antwort (${r.fehler})` : `HTTP ${r.status}`;
            zeile(`${mb} MB`, `${modus} über den Ingress`, `${wie} in ${r.s} s, freier Speicher der VM mindestens ${min} MB · ${kurz(r)}`);
            check(`${groesse} MB, ${modus}: kommt an und wird eingespielt (200)`, r.status === 200, `${wie} in ${r.s} s`);
            if (r.status !== 200) break;
        }
        const n = (await app.api('GET', '/attachments')).d;
        const belege = n?.usage?.count ?? null;
        zeile(`${mb} MB`, 'Belege danach', String(belege));
        check(`${groesse} MB: danach so viele Belege wie in der Sicherung`, belege !== null && belege >= Math.ceil((mb * 3) / 4), String(belege));
        const h = await app.api('GET', '/health');
        check('App danach gesund', h.status === 200, `HTTP ${h.status}`);
    });
}

rmSync(ARBEIT, { recursive: true, force: true });
ws?.close();
console.log('\n| Fall | Was | Ergebnis |\n|---|---|---|');
for (const [f, w, v] of zeilen) console.log(`| ${f} | ${w} | ${String(v).replace(/\|/g, '/')} |`);
process.exit(ende());
