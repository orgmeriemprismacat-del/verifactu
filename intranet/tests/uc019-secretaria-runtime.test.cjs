'use strict';
// Execute the actual browser controller with a minimal DOM/fetch adapter.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(require('node:path').join(__dirname, '../public/js/uc019-secretaria.js'), 'utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));
const storage = new Map();
function app(canWrite = true) {
  class Element {
    constructor() { this.listeners = {}; this.hidden = false; this.disabled = false; this.value = ''; this.children = []; this.classList = { toggle() {} }; }
    addEventListener(name, fn) { this.listeners[name] = fn; }
    append(child) { this.children.push(child); }
    replaceChildren() { this.children = []; }
    removeAttribute(name) { delete this[name]; }
    requestSubmit() { return this.listeners.submit({ preventDefault() {} }); }
  }
  const elements = new Map();
  const el = id => { if (!elements.has(id)) elements.set(id, new Element()); return elements.get(id); };
  el('uc019-sentit').value = '1';
  const requests = [];
  const context = { Map, URLSearchParams, Uint8Array, Error, JSON, Number, String, Array,
    sessionStorage: { getItem: key => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key) },
    document: { body: { getAttribute: name => name === 'data-uc019-can-write' ? (canWrite ? '1' : '0') : 'actor-fixture' }, getElementById: el,
      querySelector: () => ({ content: 'csrf-fixture' }), createElement: () => new Element() },
    window: { crypto: { getRandomValues() {}, randomUUID: () => '123e4567-e89b-42d3-a456-426614174000' } },
    fetch: (_url, options) => new Promise(resolve => requests.push({ data: Object.fromEntries(options.body),
      resolve: (body, status = 200) => resolve({ ok: status >= 200 && status < 300, status, json: async () => body }) })) };
  vm.runInNewContext(source, context);
  return { el, requests };
}
const row = id => ({ id_insc: id, payment_model: 'AFFILIATE_DISCOUNT', valid_desc: 0,
  name: 'Persona', course: 'EX', edition: '10', notification_status: 'NOT_QUEUED' });
async function initialQueue(a) {
  const request = a.requests.shift();
  assert.equal(request.data.action, 'list');
  assert.equal(request.data.csrfToken, 'csrf-fixture');
  request.resolve({ ok: true, queue: { entries: [row(101)], has_more: false, next_after_id: 101 } });
  await flush();
}
(async () => {
  let passed = 0;
  const a = app(); await initialQueue(a);
  assert.equal(a.el('uc019-cua').children.length, 1); passed++;
  a.el('uc019-id').value = '101';a.el('uc019-consulta').requestSubmit();
  const first = a.requests.shift();
  a.el('uc019-id').value = '102';a.el('uc019-consulta').requestSubmit();
  const second = a.requests.shift();
  second.resolve({ ok: true, enrollment: row(102) });await flush();
  first.resolve({ ok: true, enrollment: row(101) });await flush();
  a.el('uc019-acreditacio').checked = true;
  a.el('uc019-confirmar').listeners.click();
  const decision = a.requests.shift();
  assert.equal(decision.data.idInsc, '102', 'stale preview cannot switch decision target');passed++;
  a.el('uc019-confirmar').listeners.click();
  a.el('uc019-id').value = '999';a.el('uc019-consulta').requestSubmit();
  assert.equal(a.requests.length, 0, 'busy decision blocks duplicate click and a competing preview');passed++;
  decision.resolve({ ok: false }, 503);await flush();
  assert.equal(storage.size, 1, 'uncertain response retains durable retry');passed++;
  a.el('uc019-sentit').value = '0';a.el('uc019-confirmar').listeners.click();
  assert.equal(a.requests.length, 0, 'opposite decision blocked');passed++;

  const b = app();await initialQueue(b);
  b.el('uc019-id').value = '102';b.el('uc019-consulta').requestSubmit();
  b.requests.shift().resolve({ ok: true, enrollment: { ...row(102), valid_desc: 1 } });await flush();
  assert.equal(b.el('uc019-decisio').hidden, false, 'retry offered after reload and WEB commit');passed++;
  b.el('uc019-acreditacio').checked = true;b.el('uc019-confirmar').listeners.click();
  const retry = b.requests.shift();
  assert.equal(retry.data.requestId, decision.data.requestId, 'reload keeps exact request identity');passed++;
  retry.resolve({ ok: true, requestId: retry.data.requestId, idInsc: 102, validDesc: 1,
    status: 'ALREADY_APPLIED', notificationStatus: 'PENDING', paymentLinkCreated: false });await flush();
  assert.equal(storage.size, 0);passed++;
  assert.equal(b.el('uc019-acces').hidden, false, 'approved enrollment offers recovery access');passed++;
  b.el('uc019-acces').listeners.click();
  const access = b.requests.shift();
  assert.equal(access.data.action, 'payment-access');passed++;
  access.resolve({ ok: true, access: { id_insc: 102, url: 'https://evil.example/pagament/usoc2.fake' } });await flush();
  assert.notEqual(b.el('uc019-enllac').href, 'https://evil.example/pagament/usoc2.fake');passed++;
  b.el('uc019-acces').listeners.click();
  b.requests.shift().resolve({ ok: true, access: { id_insc: 102, url: 'https://pay-dev.prisma.cat/pagament/usoc2.fixture' } });await flush();
  assert.equal(b.el('uc019-enllac').href, 'https://pay-dev.prisma.cat/pagament/usoc2.fixture');passed++;
  assert.equal(b.el('uc019-enllac').hidden, false);passed++;
  b.el('uc019-id').value = '103';b.el('uc019-consulta').requestSubmit();
  assert.equal(b.el('uc019-enllac').href, undefined, 'new enrollment clears prior bearer');passed++;
  const c = app();await initialQueue(c);
  c.el('uc019-id').value = '104';c.el('uc019-consulta').requestSubmit();
  const deniedOffer = { target_type: 1, student_amount: '75.00', entity_amount: '0.00' };
  c.requests.shift().resolve({ ok: true, enrollment: { ...row(104), valid_desc: 2, denial_offer: deniedOffer } });await flush();
  assert.equal(c.el('uc019-acces').hidden, false, 'denial offers secure payment access');passed++;
  assert.match(c.el('uc019-resum').textContent, /Tarifa Alumne PrisMa: alumne 75.00 EUR; USOC 0.00 EUR/);passed++;
  c.el('uc019-acces').listeners.click();
  assert.equal(c.requests.shift().data.action, 'payment-access', 'denied access uses same authorized endpoint');passed++;
  const readOnly = app(false);await initialQueue(readOnly);
  readOnly.el('uc019-id').value = '105';readOnly.el('uc019-consulta').requestSubmit();
  readOnly.requests.shift().resolve({ ok: true, enrollment: row(105) });await flush();
  assert.equal(readOnly.el('uc019-decisio').hidden, true, 'READ user does not see decision controls');passed++;
  readOnly.el('uc019-acreditacio').checked = true;readOnly.el('uc019-confirmar').listeners.click();
  assert.equal(readOnly.requests.length, 0, 'READ user cannot invoke decision even by a scripted click');passed++;
  readOnly.el('uc019-id').value = '106';readOnly.el('uc019-consulta').requestSubmit();
  readOnly.requests.shift().resolve({ ok: true, enrollment: { ...row(106), valid_desc: 1 } });await flush();
  assert.equal(readOnly.el('uc019-acces').hidden, true, 'READ user does not see payment-access creation');passed++;
  readOnly.el('uc019-acces').listeners.click();
  assert.equal(readOnly.requests.length, 0, 'READ user cannot request payment access');passed++;
  console.log(`UC019 browser controller: ${passed} PASS / 0 FAIL (DOM/fetch fixtures)`);
})().catch(error => { console.error(error); process.exitCode = 1; });

