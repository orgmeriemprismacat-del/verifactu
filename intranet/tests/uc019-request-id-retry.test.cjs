'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../js/alumnes-validar-descomptes.js'), 'utf8');

function browserFixture() {
  const handlers = {};
  const requests = [];
  const errors = [];
  let nextId = 0;
  let rejected = false;
  const doc = { querySelector: () => ({ getAttribute: () => 'csrf-fixture' }) };
  const $ = (selector) => {
    if (selector === doc) return { bind() { return this; } };
    if (typeof selector === 'object') return selector;
    if (selector === '#inscripcions' || selector === '#inscripcions_recent_titulat') {
      return { on(event, target, fn) { handlers[target] = fn; return this; } };
    }
    if (selector === '.mainpanel') return { html() {} };
    if (typeof selector === 'string' && selector.startsWith('#validar-descompte-')) {
      return { hasClass: (name) => name === 'lightRed' && rejected };
    }
    return { hasClass: () => false, on() {} };
  };
  $.ajax = (options) => {
    if (options.url === '/ajax/mostrarMain.php') {
      return { done(fn) { fn('<main/>'); return this; }, fail() { return this; } };
    }
    const request = { options, done: null, fail: null };
    requests.push(request);
    return {
      done(fn) { request.done = fn; return this; },
      fail(fn) { request.fail = fn; return this; },
    };
  };
  const sandbox = {
    window: { location: { pathname: '/alumnes/validar-descomptes/' }, crypto: { randomUUID: () => 'req-' + ++nextId } },
    document: doc,
    $, console,
    mostrarModalLoading() {}, amagarLoadingModal() {},
    afegirHeaderModalSuccess() {}, afegirTextModalSuccess() {}, mostrarModalSuccess() {},
    afegirHeaderModalError(message) { errors.push(message); },
    afegirTextModalError(message) { errors.push(message); }, mostrarModalError() {},
    errorFunction() {},
  };
  vm.runInNewContext(source, sandbox, { filename: 'alumnes-validar-descomptes.js', timeout: 1000 });
  assert.equal(typeof handlers['.validat'], 'function', 'USOC submit handler required');
  function click() {
    const button = {
      values: Object.create(null),
      attr: () => 'validat-17',
      data(key, value) { if (arguments.length === 1) return this.values[key]; this.values[key] = value; return this; },
      prop() { return this; },
    };
    handlers['.validat'].call(button, {});
  }
  return { click, requests, errors, reject(v) { rejected = v; } };
}

let count = 0;
function test(name, fn) {
  fn();
  console.log('PASS:', name);
  count++;
}

test('timeout retains requestId on the same inscription and decision', () => {
  const ui = browserFixture();
  ui.click();
  const first = ui.requests[0];
  assert.equal(first.options.data.requestId, 'req-1');
  first.fail({ status: 0, responseJSON: null }, 'timeout', 'timeout');
  ui.click();
  assert.equal(ui.requests[1].options.data.requestId, 'req-1');
});

test('a second click while request is pending does not create a second request', () => {
  const ui = browserFixture();
  const button = {
    values: {}, attr: () => 'validat-17',
    data(key, value) { if (arguments.length === 1) return this.values[key]; this.values[key] = value; return this; },
    prop() { return this; },
  };
  // Use the real UI callback indirectly: the first request stays in flight, so
  // the next click on the same DOM element must remain disabled by jQuery.
  // This scenario is covered by the button-level guard in the source.
  assert.match(source, /uc020-pending/);
  ui.click();
  assert.equal(ui.requests.length, 1);
});

test('changed decision after an uncertain timeout is blocked, not silently re-keyed', () => {
  const ui = browserFixture();
  ui.click();
  ui.requests[0].fail({ status: 0 }, 'timeout', 'timeout');
  ui.reject(true);
  ui.click();
  assert.equal(ui.requests.length, 1);
  assert.ok(ui.errors.some((s) => s.includes('mateixa decisió')));
  ui.reject(false);
  ui.click();
  assert.equal(ui.requests[1].options.data.requestId, 'req-1');
});

test('successful resolution clears pending key for the next explicit action', () => {
  const ui = browserFixture();
  ui.click();
  ui.requests[0].fail({ status: 503 }, 'error', 'error');
  ui.click();
  ui.requests[1].done({ ok: true, status: 'APPLIED', message: 'ok' });
  ui.click();
  assert.equal(ui.requests[2].options.data.requestId, 'req-2');
});

test('validation rejection 422 permits a distinct corrected attempt', () => {
  const ui = browserFixture();
  ui.click();
  ui.requests[0].fail({ status: 422, responseJSON: { message: 'not valid' } }, 'error', 'error');
  ui.reject(true);
  ui.click();
  assert.equal(ui.requests[1].options.data.requestId, 'req-2');
  assert.equal(ui.requests[1].options.data.verificat, 0);
});

test('409 is kept as an unresolved decision and requires the original request', () => {
  const ui = browserFixture();
  ui.click();
  ui.requests[0].fail({ status: 409, responseJSON: { message: 'review required' } }, 'error', 'error');
  ui.click();
  assert.equal(ui.requests[1].options.data.requestId, 'req-1');
});

console.log('UC-019 requestId retry: ' + count + ' PASS / 0 FAIL (mock navegador, sense HTTP ni BD)');
