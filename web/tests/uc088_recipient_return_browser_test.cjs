'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(sourcePath(path.join(__dirname, '../js1619773569/pay-recipient-return.js')), 'utf8');
let passed = 0;
function check(value, label) { assert.ok(value, label); ++passed; }
function fixture(search, response, reject = false) {
  const nodes = {};
  const make = tag => ({ tag, children: [], textContent: '', hidden: true, disabled: false,
    replaceChildren() { this.children = []; }, append(...children) { this.children.push(...children); },
    addEventListener(name, callback) { this[name] = callback; } });
  nodes['recipient-payment-status'] = make('section');
  nodes['recipient-payment-refresh'] = make('button');
  nodes['recipient-payment-continue'] = make('form');
  const calls = [];
  const timeouts = [];
  const context = { URLSearchParams, encodeURIComponent, AbortController,
    setTimeout(callback) { timeouts.push(callback); return callback; },
    clearTimeout(callback) { const i = timeouts.indexOf(callback); if (i >= 0) timeouts.splice(i, 1); },
    window: { location: { search } },
    document: { getElementById: id => nodes[id], createElement: make },
    fetch: async (url, options) => {
      calls.push({ url, options });
      if (reject) throw new Error('network');
      if (response === 'stall') return new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject(new Error('AbortError'))));
      return { ok: true, json: async () => response };
    },
  };
  vm.runInNewContext(source, context, { timeout: 1000 });
  return { nodes, calls, timeouts, text: () => nodes['recipient-payment-status'].children.map(n => n.textContent).join(' ') };
}
const flush = () => new Promise(resolve => setImmediate(resolve));
(async () => {
  const query = '?view=' + 'a'.repeat(32);
  const confirmed = fixture(query, { ok: true, payment: { status: 'CONFIRMED', recipient_key: '<script>evil</script>', uuid_payment: 'private-uuid' } });
  await flush();
  check(confirmed.calls.length === 1, 'Return performs one read-only query');
  check(confirmed.calls[0].url === '/ajax/consultar_estat_pagament_receptor.php' + query, 'Only opaque view in query URL');
  check(confirmed.calls[0].options.credentials === 'same-origin' && confirmed.calls[0].options.cache === 'no-store', 'Read uses private uncached credentials');
  check(confirmed.calls[0].options.redirect === 'error', 'Status query cannot redirect to another origin');
  check(confirmed.calls[0].options.headers['X-Requested-With'] === 'XMLHttpRequest', 'Same-origin AJAX header');
  check(confirmed.text().includes('Pagament confirmat'), 'Confirmed receipt has explicit message');
  check(!confirmed.text().includes('private-uuid') && !confirmed.text().includes('<script>'), 'Private server fields are never rendered');
  check(confirmed.nodes['recipient-payment-continue'].hidden === false, 'Confirmed receipt permits separate next checkout');
  check(confirmed.nodes['recipient-payment-refresh'].disabled === false, 'Refresh is restored after response');
  for (const state of ['PENDING', 'PROCESSING', 'REVIEW', 'REJECTED', 'CANCELLED']) {
    const page = fixture(query, { ok: true, payment: { status: state } }); await flush();
    check(page.calls.length === 1, state + ': read attempt');
    check(page.nodes['recipient-payment-continue'].hidden === (state !== 'REJECTED'), state + ': only authoritative terminal status permits a separate user-confirmed checkout');
    check(!page.text().includes('Pagament confirmat'), state + ': no false confirmation');
  }
  for (const invalid of ['', '?view=' + 'a'.repeat(31), query + '&idpag=940', query + '&view=' + 'a'.repeat(32)]) {
    const page = fixture(invalid, { ok: true, payment: { status: 'CONFIRMED' } }); await flush();
    check(page.calls.length === 0 && page.nodes['recipient-payment-refresh'].disabled, 'Malformed capability never reaches SIF');
  }
  for (const bad of [{ ok: false, payment: { status: 'CONFIRMED' } }, { ok: true, payment: { status: 'NOT_A_STATUS' } }, null]) {
    const page = fixture(query, bad); await flush();
    check(page.text().includes('No podem consultar'), 'Invalid response yields unavailable message');
    check(page.nodes['recipient-payment-continue'].hidden, 'Invalid response prevents continuation');
  }
  const unavailable = fixture(query, null, true); await flush();
  check(unavailable.text().includes('abans de repetir el pagament'), 'Network failure does not encourage retrying charge');
  const stalled = fixture(query, 'stall'); await flush();
  check(stalled.nodes['recipient-payment-refresh'].disabled && stalled.timeouts.length === 1, 'Hung status read has a bounded timeout');
  stalled.timeouts[0](); await flush();
  check(!stalled.nodes['recipient-payment-refresh'].disabled && stalled.text().includes('No podem consultar'), 'Aborted read restores consultation without triggering another payment');
  check(stalled.calls[0].options.signal.aborted, 'Timeout actually aborts the pending HTTP read');
  await confirmed.nodes['recipient-payment-refresh'].click(); await flush();
  check(confirmed.calls.length === 2, 'Manual refresh only repeats consultation');
  check(!/location\.(?:href|assign|replace)|setInterval|\.innerHTML/.test(source), 'Return neither redirects, schedules bank actions, nor injects HTML');
  console.log(`UC088 recipient return browser: ${passed} PASS (DOM and transport doubles; no network).`);
})().catch(error => { console.error(error); process.exitCode = 1; });
