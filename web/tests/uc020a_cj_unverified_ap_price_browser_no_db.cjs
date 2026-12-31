'use strict';

// Run: node web/tests/uc020a_cj_unverified_ap_price_browser_no_db.cjs
// Executes the actual registration price handler in an isolated VM with
// deterministic AJAX responses. No browser, personal data, SOAP, SQL or payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');

const js = fs.readFileSync(sourcePath(path.resolve(
  __dirname, '../js1619773569/mostrarInscripcions.min.js'
)), 'utf8');
const start = js.indexOf('function calcularPreuSenseCodiPromo(');
const end = js.indexOf('\n// Bootstrap 4 cannot safely show', start);
assert.ok(start >= 0 && end > start, 'actual canonical WEB price handler found');
const actual = js.slice(start, end);

function scenario({selectedCJ = 1, stale = false} = {}) {
  const requests = [];
  const calls = [];
  const state = {
    checked: selectedCJ === 1, disabled: true, valid: null,
    rendered: null, errors: [], stale, price: null
  };
  const stub = {
    html(value) { if (value !== undefined) state.price = value; return value === undefined ? '' : this; },
    val() { return '00000000T'; },
    modal(action) { calls.push('modal:' + action); return this; },
    removeAttr() { state.disabled = false; return this; },
    removeClass() { return this; },
    next() { return this; },
    prop(name, value) {
      if (value !== undefined) {
        if (name === 'checked') state.checked = value;
        if (name === 'disabled') state.disabled = value;
        return this;
      }
      return name === 'checked' ? state.checked : state.disabled;
    }
  };
  const $ = () => stub;
  $.ajax = options => {
    const request = {
      options, doneCallback: null, failCallback: null,
      done(callback) { this.doneCallback = callback; return this; },
      fail(callback) { this.failCallback = callback; return this; },
      resolve(body) { assert.ok(this.doneCallback, 'done registered'); this.doneCallback(body); },
      reject(xhr) { assert.ok(this.failCallback, 'fail registered'); this.failCallback(xhr, 'error', 'error'); }
    };
    requests.push(request);
    return request;
  };
  const sandbox = {
    $, codiCurs: 'CURS_SYNTH', hores: '30', idPreu: 1, edicio: '11',
    path: '/dev/', preuCurs: 120, preuInscripcio: 120,
    checkCarnet: selectedCJ, checkUSOC: 0, checkDiscapacitat: 0,
    checkFamNum: 0, checkFamMono: 0, checkVictViolencia: 0,
    tipusPreuAplicat: 0, vectorTipusMsgPreu: null,
    esDocumentEspanyol: () => true, numeroDocumentAlumne: () => '00000000T',
    tipusDocumentAlumne: () => 'DNI', uc020PriceAjaxTimeoutMs: 20000,
    // Lifecycle itself is exercised by uc020-price-no-artificial-delay.test.cjs.
    protegirCalculPreuUC020: (version, fn) => (...args) => {
      if (version === 7 && !state.stale) fn(...args);
    },
    esCalculPreuVigentUC020: version => version === 7 && !state.stale,
    finalitzarCalculPreuUC020: (version, valid) => {
      assert.equal(version, 7);
      state.valid = valid !== false;
    },
    mostrarErrorCalculPreuUC020: (version, xhr) => {
      assert.equal(version, 7);
      state.errors.push(xhr ? xhr.status : 'invalid quote');
    },
    mostraPreu: (priceHtml, modalHtml, showModal) => {
      state.rendered = {priceHtml, modalHtml, showModal};
    }
  };
  vm.runInNewContext(actual, sandbox, {filename: 'canonical-registration-price-handler.js'});
  sandbox.calcularPreuSenseCodiPromo(1, 7);
  assert.equal(requests.length, 1);
  assert.equal(requests[0].options.method, 'POST', 'personal document never placed in query URL');
  return {requests, calls, state, sandbox};
}

const cjError = {
  status: 503,
  responseText: "No s'ha pogut verificar el Carnet Jove. Torna-ho a provar abans de confirmar la inscripció."
};

{
  const s = scenario();
  s.requests[0].reject(cjError);
  assert.equal(s.requests.length, 2, 'only CJ-specific 503 causes an independent quote');
  assert.equal(s.requests[0].options.data.checkCarnet, 1);
  assert.equal(s.requests[1].options.data.checkCarnet, 0, 'second request does not claim CJ');
  s.requests[1].resolve('1|90.00|Alumne PrisMa|Missatge AP');
  assert.equal(s.state.valid, true);
  assert.equal(s.sandbox.tipusPreuAplicat, 1);
  assert.equal(s.sandbox.preuInscripcio, 90);
  assert.equal(s.state.checked, false, 'no longer claims the unverified CJ discount');
  assert.equal(s.state.rendered.showModal, false, 'no misleading error modal');
  assert.match(s.state.rendered.priceHtml, /90 euros/);
  assert.match(s.state.rendered.priceHtml,
    /\(Alumne PrisMa; no s'ha pogut verificar el Carnet Jove\)/);
  assert.deepEqual(s.state.errors, []);
}
{
  const s = scenario();
  s.requests[0].reject(cjError);
  s.requests[1].resolve('0|0|0|0');
  assert.equal(s.state.valid, true);
  assert.equal(s.sandbox.tipusPreuAplicat, 0);
  assert.equal(s.sandbox.preuInscripcio, 120);
  assert.equal(s.state.checked, false);
  assert.match(s.state.rendered.priceHtml,
    /120 euros.*\(no s'ha pogut verificar el Carnet Jove\)/);
  assert.equal(s.state.rendered.showModal, false);
}
{
  const s = scenario();
  s.requests[0].resolve('2|80.00|Carnet Jove|Modal CJ');
  assert.equal(s.requests.length, 1);
  assert.equal(s.state.valid, true);
  assert.equal(s.sandbox.tipusPreuAplicat, 2);
  assert.equal(s.sandbox.checkCarnet, 1);
  assert.doesNotMatch(s.state.rendered.priceHtml, /no s'ha pogut verificar/);
}
{
  const s = scenario();
  s.requests[0].resolve('1|90.00|Alumne PrisMa|Modal AP|CJ_NOT_ASSOCIATED');
  assert.equal(s.requests.length, 1, 'definitive CJ denial was resolved by PHP/AP');
  assert.equal(s.state.valid, true);
  assert.equal(s.sandbox.tipusPreuAplicat, 1);
  assert.equal(s.sandbox.preuInscripcio, 90);
  assert.equal(s.state.checked, false, 'CJ checkbox cleared, AP discount remains');
  assert.equal(s.state.disabled, false, 'all discount checkboxes can be selected again');
  assert.match(s.state.rendered.priceHtml,
    /Alumne PrisMa; no hem pogut verificar que el teu NIF\/NIE estigui associat a un Carnet Jove/i);
  assert.match(s.state.rendered.modalHtml,
    /<strong>No hem pogut verificar que el teu NIF\/NIE estigui associat a un Carnet Jove<\/strong>/);
  assert.match(s.state.rendered.modalHtml,
    /aplicat el descompte d’Alumnes PrisMa/);
  assert.equal(s.state.rendered.showModal, true);
}
{
  const s = scenario();
  s.requests[0].resolve('0|0|0|0|CJ_NOT_ASSOCIATED');
  assert.equal(s.requests.length, 1, 'real CJ denial, AP not eligible');
  assert.equal(s.state.valid, true);
  assert.equal(s.sandbox.tipusPreuAplicat, 0);
  assert.equal(s.sandbox.preuInscripcio, 120);
  assert.equal(s.state.checked, false);
  assert.equal(s.state.disabled, false, 'other discounts enabled even on base price');
  assert.match(s.state.rendered.priceHtml,
    /120 euros.*no hem pogut verificar que el teu NIF\/NIE estigui associat a un Carnet Jove/i);
  assert.match(s.state.rendered.modalHtml, /No s’ha aplicat el descompte del Carnet Jove/);
  assert.equal(s.state.rendered.showModal, true);
}
{
  const s = scenario({selectedCJ: 0});
  s.requests[0].resolve('1|90.00|Alumne PrisMa|Modal AP');
  assert.equal(s.state.valid, true, 'AP without requesting CJ is unchanged');
  assert.equal(s.sandbox.tipusPreuAplicat, 1);
  assert.doesNotMatch(s.state.rendered.priceHtml, /Carnet Jove/i);
}
{
  const s = scenario();
  s.requests[0].resolve('2|80.00|Carnet Jove|Modal CJ|CJ_NOT_ASSOCIATED');
  assert.equal(s.state.valid, false, 'contradictory provider denial cannot grant CJ');
  assert.equal(s.state.rendered, null);
  assert.equal(s.state.errors.length, 1);
}
{
  const s = scenario();
  s.requests[0].reject({status: 503, responseText: "No s'ha pogut verificar el preu del curs."});
  assert.equal(s.requests.length, 1, 'SQL/price 503 cannot be retried as CJ');
  assert.equal(s.state.valid, false);
  assert.equal(s.state.errors.length, 1);
}
{
  const s = scenario();
  s.requests[0].reject(cjError);
  s.requests[1].reject(cjError);
  assert.equal(s.requests.length, 2, 'a second CJ error cannot trigger infinite retries');
  assert.equal(s.state.valid, false, 'independent AP read failure keeps checkout blocked');
  assert.equal(s.state.rendered, null);
  assert.equal(s.state.errors.length, 1);
}
{
  const s = scenario();
  s.requests[0].reject(cjError);
  s.requests[1].resolve('0|not-a-price|0|0');
  assert.equal(s.state.valid, false, 'malformed second offer cannot authorize checkout');
  assert.equal(s.state.rendered, null);
  assert.equal(s.state.errors.length, 1);
}
{
  const s = scenario({stale: true});
  s.requests[0].reject(cjError);
  assert.equal(s.requests.length, 1, 'outdated error never issues a fallback quote');
  assert.equal(s.state.valid, null);
}
console.log('UC-020a CJ unavailable -> AP/ordinary: 11 isolated browser scenarios PASS (no HTTP/E2E)');
