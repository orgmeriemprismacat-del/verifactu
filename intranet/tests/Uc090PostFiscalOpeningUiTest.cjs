'use strict';
// Standalone DOM/transport contract test. No browser, network, SIF or SMTP.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const script = fs.readFileSync(path.join(__dirname, '../js/uc090-correccio-fiscal.js'), 'utf8');
const html = fs.readFileSync(path.join(__dirname, '../uc090-correccio-fiscal.php'), 'utf8');
let pass = 0;
function ok(value, message) { assert.ok(value, message); pass++; }
function mount(enabled) {
  const ids = [...html.matchAll(/\bid="([^"]+)"/g)].map(m => m[1]);
  assert.equal(new Set(ids).size, ids.length, 'page IDs unique');
  const nodes = Object.fromEntries(ids.map(id => {
    const tag = html.match(new RegExp(`<[^>]*id="${id}"[^>]*>`))[0];
    return [id, {value: '', checked: false, disabled: /\sdisabled(?:\s|>|=)/.test(tag),
      hidden: /\shidden(?:\s|>|=)/.test(tag), textContent: '', dataset: {}, listeners: {},
      addEventListener(event, callback) {this.listeners[event] = callback;}}];
  }));
  nodes['f-settlement'].dataset.enabled = enabled ? '1' : '0';
  const calls = [];
  let handler = async () => ({ok: true, json: async () => ({ok: true, result: positive()})});
  const document = {
    getElementById(id) {assert.ok(nodes[id], `real page contains ${id}`); return nodes[id];},
    querySelector(selector) {assert.equal(selector, 'meta[name="uc090-fiscal-csrf"]'); return {content: 'synthetic-csrf'};}
  };
  vm.runInNewContext(script, {document, URLSearchParams, fetch: async (url, request) => {
    calls.push({url, request}); return handler(url, request);
  }});
  return {nodes, calls, respond(result) {handler = async () => ({ok: true, json: async () => ({ok: true, result})});},
    handler(fn) {handler = fn;}, async click(id) {return nodes[id].listeners.click();},
    change(id, checked) {nodes[id].checked = checked; return nodes[id].listeners.change();},
    input(id, value) {nodes[id].value = value; return nodes[id].listeners.input();}};
}
function positive() {return {status: 'SURPLUS_VERIFIED_CHOICE_PREVIEW', available_surplus_cents: 2000,
  remaining_debt_cents: 0, paid_cents: 10000, after_net_cents: 8000,
  choice_case_exists: false, choice_status: null};}
(async () => {
  let page = mount(true);
  ok(page.calls.length === 0, 'no automatic network request at load');
  ok(!page.nodes['f-settlement-preview'].disabled, 'separately enabled preview available');
  await page.click('f-open-choice');
  ok(page.calls.length === 0, 'opening blocked before preview');
  await page.click('f-settlement-preview');
  ok(!page.nodes['f-settlement-review'].hidden, 'positive verified result can be reviewed');
  ok(page.nodes['f-settlement-summary'].textContent.includes('20,00 €'), 'exact cent formatting');
  ok(!page.nodes['f-open-ack'].checked && page.nodes['f-open-choice'].disabled, 'no default staff confirmation');
  await page.click('f-open-choice');
  ok(page.calls.length === 1, 'unchecked confirmation does not POST');
  page.change('f-open-ack', true);
  ok(!page.nodes['f-open-choice'].disabled, 'explicit operator acknowledgement permits opening command');
  page.respond({status: 'AWAITING_CHOICE', available_surplus_cents: 2000, notification_status: 'PENDING'});
  await page.click('f-open-choice');
  const request = page.calls[1].request;
  ok(request.body.get('action') === 'open-choice' && request.body.get('open_choice') === '1', 'only invitation action sent');
  for (const name of ['payer_party_key','available_surplus_cents','choice','expected_reconciliation_fingerprint']) {
    ok(!request.body.has(name), `browser cannot supply ${name}`);
  }
  ok(page.nodes['f-message'].textContent.includes('no ha enviat cap correu ni mogut diners'), 'no false dispatch or financial success');
  ok(page.nodes['f-open-choice'].disabled, 'successful opening clears action until another preview');
  page = mount(true);
  page.respond({...positive(), status: 'FISCAL_CORRECTION_RECORDED_NO_SURPLUS',
    available_surplus_cents: 0, paid_cents: 5000, remaining_debt_cents: 3000});
  await page.click('f-settlement-preview');
  ok(page.nodes['f-message'].textContent.includes('30,00 €'), 'debt-only result displayed');
  ok(page.nodes['f-settlement-review'].hidden && page.nodes['f-open-choice'].disabled, 'debt-only cannot solicit a money choice');
  page = mount(true);
  page.respond({...positive(), choice_case_exists: true, choice_status: 'CHOICE_RECORDED_PENDING_SETTLEMENT'});
  await page.click('f-settlement-preview');
  ok(page.nodes['f-message'].textContent.includes('Ja consta una elecció'), 'existing recorded choice reported');
  ok(page.nodes['f-open-choice'].disabled, 'already-chosen case cannot be invited again');
  page = mount(true);
  page.respond({...positive(), choice_case_exists: true, choice_status: 'AWAITING_CHOICE'});
  await page.click('f-settlement-preview');
  ok(page.nodes['f-settlement-summary'].textContent.includes('Ja existeix una petició pendent'), 'lost-ACK preview acknowledges old case');
  page.input('f-grant', 'changed-case');
  ok(page.nodes['f-open-choice'].disabled && page.nodes['f-settlement-review'].hidden, 'editing a displayed scope invalidates local authorization');
  page = mount(true);
  let release;
  page.handler(() => new Promise(resolve => {release = resolve;}));
  const pending = page.click('f-settlement-preview');
  await page.click('f-settlement-preview');
  ok(page.calls.length === 1, 'busy state blocks double submission');
  page.input('f-invoice', 'changed-in-flight');
  release({ok: true, json: async () => ({ok: true, result: positive()})});
  await pending;
  ok(page.nodes['f-open-choice'].disabled && page.nodes['f-message'].textContent.includes('dades han canviat'), 'in-flight response cannot authorize a changed form');
  page = mount(false);
  await page.click('f-settlement-preview');
  ok(page.calls.length === 0 && page.nodes['f-settlement-preview'].disabled, 'new runtime gate off cannot be bypassed by synthetic click');
  page.respond({status: 'FISCAL_NOT_RECORDED'});
  await page.click('f-status');
  ok(page.nodes['f-settlement-preview'].disabled, 'another request finally block does not enable disabled feature');
  page = mount(true);
  page.respond({...positive(), paid_cents: Number.MAX_SAFE_INTEGER + 1});
  await page.click('f-settlement-preview');
  ok(page.nodes['f-open-choice'].disabled && page.nodes['f-message'].textContent.includes('Import fiscal invàlid'), 'unsafe numeric response cannot open choice');
  console.log(`${pass} PASS / 0 FAIL`);
})().catch(error => {console.error(error); process.exitCode = 1;});
