'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../js/course-payment.js'), 'utf8');
let pass = 0;
async function run({url, status = true, ok = true, busy = false, raw = '201', type = 'I', thrown = false, buttonId, ownIdpag = false, ownIdpagValue, payOrigin = 'https://pay-dev.prisma.cat'} = {}) {
  let listener, target, calls = [], messages = [], stopped = false;
  const message = {set textContent(value) { messages.push(value); }};
  const button = {id: buttonId === undefined ? 'pay-' + raw + '-' + type : buttonId, dataset: busy ? {paymentBusy: '1'} : {}, disabled: false};
  if (ownIdpag) button.dataset.idpag = ownIdpagValue === undefined ? raw : ownIdpagValue;
  const document = {
    currentScript: {src: 'https://campus-dev.example.test/intranet-alumnes/js/course-payment.js'},
    body: {dataset: {payOrigin}},
    getElementById() { return message; },
    querySelector() { return null; },
    addEventListener(type, fn, capture) { assert.equal(type, 'click'); assert.equal(capture, true); listener = fn; }
  };
  vm.runInNewContext(source, {document, URL, MutationObserver: class {observe(){}}, window: {location: {assign(value) { target = value; }}, alert() {}} ,
    fetch: async function(endpoint, options) {
      calls.push({endpoint: endpoint.href, options});
      if (thrown) throw new Error('network');
      return {ok: status, async json() { return {ok, url: url || 'https://pay-dev.prisma.cat/pagament/#v1.201.101.9999999999.' + 'a'.repeat(43)}; }};
    }
  });
  await listener({target: {closest() { return button; }}, preventDefault() {}, stopImmediatePropagation() {stopped = true;}});
  return {target, calls, button, messages, stopped};
}
(async () => {
  let result = await run();
  assert.equal(result.calls.length, 1); ++pass;
  const endpoint = new URL(result.calls[0].endpoint);
  assert.equal(endpoint.origin, 'https://campus-dev.example.test'); ++pass;
  assert.equal(endpoint.pathname, '/intranet-alumnes/ajax/cursos/obtenirUrlPagament.php'); ++pass;
  assert.equal(endpoint.searchParams.get('idPag'), '201'); ++pass;
  assert.equal(endpoint.searchParams.size, 1); ++pass;
  assert.equal(result.calls[0].options.credentials, 'same-origin'); ++pass;
  assert.equal(result.calls[0].options.cache, 'no-store'); ++pass;
  assert.ok(result.target.startsWith('https://pay-dev.prisma.cat/pagament/#v1.201.101.')); ++pass;
  const privacy = fs.readFileSync(path.join(__dirname, '../../web/js1619773569/pay-browser-privacy.js'), 'utf8');
  const entry = new URL(result.target);
  let submitted, clean;
  vm.runInNewContext(privacy, {
    URLSearchParams,
    window: {location: entry, history: {replaceState(a,b,url) { clean = url; }}},
    document: {
      documentElement: {appendChild() {}},
      createElement(tag) {
        if (tag === 'form') return {children: [], appendChild(input) { this.children.push(input); }, submit() { submitted = this; }};
        return {};
      }
    }
  });
  assert.equal(clean, '/pagament/'); ++pass;
  assert.equal(submitted.method, 'POST'); ++pass;
  assert.equal(submitted.action, '/pagament/'); ++pass;
  assert.equal(submitted.children[0].name, 'accessToken'); ++pass;
  assert.equal(submitted.children[0].value, entry.hash.slice(1)); ++pass;
  for (const config of [{status:false}, {ok:false}, {thrown:true},
    {payOrigin: 'https://pay.prisma.cat'},
    {payOrigin: 'https://example.invalid'},
    {url:'https://pay-dev.prisma.cat/pagament/#v1.202.101.9999999999.'+'a'.repeat(43)},
    {url:'https://pay.prisma.cat/pagament/#v1.201.101.9999999999.'+'a'.repeat(43)},
    {url:'https://evil.example.test/'}, {url:'javascript:alert(1)'},
    {url:'https://pay-dev.prisma.cat/pagament/legacy'},
    {url:'https://user:pass@pay-dev.prisma.cat/pagament/#v1.201.101.9999999999.'+'a'.repeat(43)},
    {url:'https://pay-dev.prisma.cat/pagament/#v1.201.101.9999999999.'+'a'.repeat(43)+'#leak'}]) {
    result=await run(config);
    assert.equal(result.target, undefined); ++pass;
    assert.equal(result.button.disabled, false); ++pass;
    assert.ok(result.messages.at(-1).includes('secretaria')); ++pass;
  }
  for (const config of [{busy:true}, {raw:'0'}, {raw:'201&username=other'}, {raw:'1e3'}]) {
    result=await run(config); assert.equal(result.calls.length,0); ++pass;
  }
  for (const type of ['G', 'P', 'T', 'UNKNOWN']) {
    result = await run({type});
    assert.equal(result.calls.length, 0); ++pass;
    assert.equal(result.stopped, false, 'separate product handler remains active'); ++pass;
  }
  for (const buttonId of ['pay-201', 'pay-201-X', 'pay-201-I-extra', 'other-201-I', '']) {
    result = await run({buttonId});
    assert.equal(result.calls.length, 0); ++pass;
    assert.equal(result.stopped, false); ++pass;
  }
  for (const type of ['G', 'P', 'T']) {
    result = await run({type, ownIdpag:true});
    assert.equal(result.calls.length, 0); ++pass;
    assert.equal(result.stopped, false); ++pass;
  }
  for (const ownIdpagValue of ['202', '0', '0201', '201&x=1']) {
    result = await run({buttonId:'pay-201-I', ownIdpag:true, ownIdpagValue});
    assert.equal(result.calls.length, 0, 'conflicting attribute cannot select a different enrollment'); ++pass;
    assert.equal(result.target, undefined); ++pass;
    assert.ok(result.messages.at(-1).includes('secretaria')); ++pass;
  }
  result = await run({buttonId:'pay-201-I', ownIdpag:true});
  assert.equal(result.calls.length, 1, 'matching legacy ID and dataset remain usable'); ++pass;
  result = await run({buttonId:'', ownIdpag:true});
  assert.equal(result.calls.length, 1); ++pass;
  console.log(`UC106 browser payment adapter: ${pass} PASS / 0 FAIL (VM, no browser/HTTP)`);
})().catch(error => { console.error(error); process.exitCode=1; });
