'use strict';
/**
 * UC-015 / PACK status ingress: genuine local HTTP, no DB, no Redsys.
 * These requests MUST exit before HMAC authentication/configuration is read.
 * Run: node sif/tests/run-uc015-pack-status-ingress-http.cjs
 */
const assert = require('node:assert/strict');
const { spawn, spawnSync } = require('node:child_process');
const net = require('node:net');
const http = require('node:http');
const path = require('node:path');

const root = path.resolve(__dirname, '../public');
const endpoint = '/api/redsys/pack-status.php';
const lint = spawnSync('php', ['-l', path.join(root, 'api/redsys/pack-status.php')], {
  encoding: 'utf8', timeout: 5000,
});
if (lint.error || lint.status !== 0) {
  throw new Error('PACK ingress PHP syntax failed: ' + (lint.stderr || lint.error));
}

async function freePort() {
  const server = net.createServer();
  await new Promise((resolve, reject) => {
    server.once('error', reject);
    server.listen(0, '127.0.0.1', resolve);
  });
  const port = server.address().port;
  await new Promise(resolve => server.close(resolve));
  return port;
}

function request(port, method, body, chunked = false) {
  return new Promise((resolve, reject) => {
    const options = {
      host: '127.0.0.1', port, method, path: endpoint, timeout: 3500,
      headers: chunked ? { 'Transfer-Encoding': 'chunked' } : {},
    };
    const req = http.request(options, res => {
      const chunks = [];
      res.on('data', x => chunks.push(x));
      res.on('end', () => resolve({ status: res.statusCode, body: Buffer.concat(chunks).toString('utf8') }));
    });
    req.on('timeout', () => req.destroy(new Error('PACK ingress request timed out')));
    req.on('error', reject);
    req.end(body);
  });
}

async function run() {
  const port = await freePort();
  const child = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', root], {
    stdio: 'ignore', env: { ...process.env, SIF_ENV: 'development' },
  });
  let checks = 0;
  try {
    let ready = false;
    for (let n = 0; n < 35; n++) {
      if (child.exitCode !== null) throw new Error('PHP server terminated before ready');
      try {
        const hello = await request(port, 'GET', '');
        if (hello.status === 405) { ready = true; break; }
      } catch (_) { /* PHP socket startup */ }
      await new Promise(resolve => setTimeout(resolve, 75));
    }
    assert.ok(ready, 'PHP loopback server not ready'); checks++;

    for (const [method, size, chunked, wanted] of [
      ['GET', 0, false, 405],
      ['PUT', 10, false, 405],
      ['POST', 4097, false, 413],
      ['POST', 16384, false, 413],
      ['POST', 4097, true, 413],
    ]) {
      const response = await request(port, method, 'X'.repeat(size), chunked);
      assert.equal(response.status, wanted, `${method} ${size} bytes, chunked=${chunked}`); checks++;
      const payload = JSON.parse(response.body);
      assert.equal(payload.ok, false); checks++;
      assert.equal(payload.error, wanted === 413 ? 'Request body too large' : 'Method not allowed'); checks++;
      assert.ok(!response.body.includes('XXXX'), 'request body must never be reflected'); checks++;
    }
    // Before DB/HMAC, a well-formed small POST must fail closed under the
    // default OFF flag rather than expose an active status endpoint.
    const off = await request(port, 'POST', '{}');
    assert.equal(off.status, 503); checks++;
    assert.deepEqual(JSON.parse(off.body),
      {ok:false,error:'STATUS_UNAVAILABLE'}); checks++;
    console.log(`UC015 PACK status bounded HTTP ingress: ${checks}/${checks} PASS`);
  } finally {
    child.kill('SIGTERM');
    await new Promise(resolve => {
      if (child.exitCode !== null) return resolve();
      child.once('exit', resolve);
      setTimeout(resolve, 1500).unref();
    });
  }
}
run().catch(error => { console.error('UC015 PACK ingress FAIL:', error.message); process.exitCode = 1; });
