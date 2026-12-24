// v3.15.0 — Vorlage für tests/unit/Support/ServerWatchTest.php: eine Node-„Suite“, die wie die echten einen `php -S`
// startet und bei guardServer anmeldet, ihre Prozessnummer in ET_TEST_SERVER_NOTE schreibt und dann wartet
// (Argument `warten`) oder mit einer Ausnahme endet (Argument `ausnahme`).
import { spawn } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createServer } from 'node:net';
import { guardServer } from '../../server-guard.mjs';

const port = await new Promise(res => { const s = createServer().listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); }); });
const dir = mkdtempSync(join(tmpdir(), 'et-node-guard-'));
writeFileSync(join(dir, 'index.php'), "<?php echo 'ok';");
const proc = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', dir], { env: { ...process.env, ET_WEATHER: 'off' }, stdio: 'ignore' });
guardServer(proc);
for (let i = 0; i < 100; i++) {
  if (await fetch(`http://127.0.0.1:${port}/`).then(r => r.ok).catch(() => false)) break;
  await new Promise(r => setTimeout(r, 50));
}
writeFileSync(process.env.ET_TEST_SERVER_NOTE, `${proc.pid}\n${dir}`);
if (process.argv[2] === 'ausnahme') throw new Error('Suite bricht ab');
await new Promise(r => setTimeout(r, 60000));
