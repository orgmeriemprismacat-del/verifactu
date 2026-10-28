#!/usr/bin/env node
// Diagnostic for the existing UC009/UC054 shared panel; NOT a PASS acceptance runner.
// Baseline ebc252d5fbe687741405b14262c1feddb821b272 has TWO known FAIL cases.
// Exit 1 while either race persists. The shared source is intentionally unchanged:
// route corrections to its owning front. DOM and fetch are entirely in-memory.
'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '..', 'js', 'sif-registres-aeat.js'), 'utf8');
const tick = () => new Promise(resolve => setImmediate(resolve));
function harness() {
  const elements = new Map(), pending = new Map();
  const element = id => {
    if (!elements.has(id)) {
      const hidden = new Set(['d-none']);
      elements.set(id, {id, innerHTML: '', textContent: '', value: '', className: '', dataset: {}, listeners: {},
        classList: {add(x) {hidden.add(x);}, remove(x) {hidden.delete(x);}, contains(x) {return hidden.has(x);}},
        addEventListener(type, fn) {this.listeners[type] = fn;}, scrollIntoView() {}});
    }
    return elements.get(id);
  };
  const document = {getElementById: element, querySelector: () => ({dataset: {csrf: 'synthetic'}}),
    createElement: () => {let value = ''; return {set textContent(x) {value = String(x);}, get innerHTML() {return value.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');}};}};
  const fetch = async (_url, options) => {
    const payload = JSON.parse(options.body);
    if (payload.action === 'detail') return new Promise(resolve => pending.set(payload.queue_id, resolve));
    const data = payload.action === 'summary' ? {queue: {counts: {}}, open_incidents: 0} : [];
    return {ok: true, status: 200, json: async () => ({ok: true, data})};
  };
  vm.runInNewContext(source, {document, fetch, window: {location: {search: ''}}, URLSearchParams, console}, {timeout: 500});
  const choose = id => element('sif-aeat-queue').listeners.click({target: {closest: () => ({dataset: {id}})}});
  const reply = id => pending.get(id)({ok: true, status: 200, json: async () => ({ok: true,
    data: {queue: {ID: id, UUID_FACTURA: 'invoice-' + id, FISCAL_ORDER: id, STATUS: 'SENT'},
      record: {ESTAT_AEAT: 'ACCEPTED', HASH_FACT: 'hash-' + id}, attempts: [], incidents: []}, capabilities: {reconcile: false}})});
  return {element, choose, reply};
}
(async () => {
  const a = harness();
  a.choose('1'); a.choose('2');
  a.reply('2'); await tick(); await tick();
  a.reply('1'); await tick(); await tick();
  const oldOverridesNew = a.element('sif-aeat-detail-summary').innerHTML.includes('invoice-1');
  console.log(JSON.stringify({case: 'last-selected-record-survives-out-of-order-response', expected: 'invoice-2', actual: oldOverridesNew ? 'invoice-1' : 'invoice-2', result: oldOverridesNew ? 'FAIL' : 'PASS'}));
  const b = harness();
  b.choose('1');
  b.element('sif-aeat-close-detail').listeners.click();
  b.reply('1'); await tick(); await tick();
  const reopened = !b.element('sif-aeat-detail').classList.contains('d-none');
  console.log(JSON.stringify({case: 'close-invalidates-in-flight-read', expected: 'closed', actual: reopened ? 'open' : 'closed', result: reopened ? 'FAIL' : 'PASS'}));
  process.exitCode = oldOverridesNew || reopened ? 1 : 0;
})();
