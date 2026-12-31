'use strict';
// UC-020: execute the actual pricing error handler with a Bootstrap 4 modal
// stub. Offline browser-unit scope only: no SQL, SOAP, HTTP or checkout.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');

const js = fs.readFileSync(sourcePath(path.resolve(__dirname,
  '../js1619773569/mostrarInscripcions.min.js')), 'utf8');
const begin = js.indexOf('function mostrarErrorCalculPreuUC020(');
const end = js.indexOf('\nfunction mostraPreu(', begin);
assert.ok(begin !== -1 && end > begin, 'real price-error modal handler exists');
const handler = js.slice(begin, end);

function runScenario({xhr = null, text = undefined, loading = true, stale = false} = {}) {
  const calls = [];
  let visible = loading;
  let hiddenHandler = null;
  const state = {version: 5, pending: false, message: null};
  const loadingNode = {
    hasClass(cls) { return cls === 'show' && visible; },
    is(selector) { assert.equal(selector, ':visible'); return visible; },
    off(event) {
      assert.equal(event, 'hidden.bs.modal.uc020price');
      hiddenHandler = null;
      return this;
    },
    one(event, callback) {
      assert.equal(event, 'hidden.bs.modal.uc020price');
      hiddenHandler = callback;
      return this;
    },
    modal(action) {
      calls.push('loading:' + action);
      if (action === 'hide') {
        visible = false;
        if (stale) state.version += 1;
        if (hiddenHandler) hiddenHandler();
      }
      return this;
    }
  };
  const jquery = selector => {
    if (selector === '#modalLoading') return loadingNode;
    if (selector === '#preu') return {
      html(value) { calls.push('price:invalid'); state.priceHtml = value; }
    };
    if (selector === '#modalErrorsBody') return {
      text(value) { calls.push('body:text'); state.message = value; }
    };
    if (selector === '#modalErrors') return {
      modal(action) { calls.push('error:' + action); }
    };
    throw new Error('Unexpected selector: ' + selector);
  };
  const sandbox = {
    $: jquery,
    preuInscripcio: 80,
    uc020PriceCalculationPending: false,
    esCalculPreuVigentUC020: value => value === state.version,
    actualitzarResumSaldoInscripcio: () => calls.push('saldo:updated')
  };
  vm.runInNewContext(handler, sandbox, {filename: 'uc020-price-error-runtime.js'});
  sandbox.mostrarErrorCalculPreuUC020(5, xhr, text);
  return {calls, state, sandbox};
}

const carnet = runScenario({xhr: {
  status: 503,
  responseText: "No s'ha pogut verificar el Carnet Jove. Torna-ho a provar abans de confirmar la inscripció."
}});
assert.match(carnet.state.message, /Carnet Jove/);
assert.ok(carnet.calls.indexOf('loading:hide') < carnet.calls.indexOf('error:show'),
  'spinner hides before error modal opens');
assert.equal(carnet.calls.filter(x => x === 'error:show').length, 1);
assert.equal(carnet.calls.includes('body:text'), true, 'safe text used instead of injecting server HTML');
assert.ok(Number.isNaN(carnet.sandbox.preuInscripcio), 'stale AP price no longer authorizes a quote');
assert.match(carnet.state.priceHtml, /pendent de verificació/);

const generic = runScenario({xhr: {
  status: 503, responseText: "No s'ha pogut verificar el preu del curs."
}});
assert.doesNotMatch(generic.state.message, /Carnet Jove/);
assert.match(generic.state.message, /preu del curs/);

const connection = runScenario({xhr: {status: 0, responseText: ''}});
assert.match(connection.state.message, /connexió/);

const noDocument = runScenario({text: 'Introdueix un document vàlid abans de verificar el Carnet Jove.'});
assert.match(noDocument.state.message, /document vàlid/);

const noSpinner = runScenario({loading: false});
assert.ok(!noSpinner.calls.some(x => x.startsWith('loading:')));
assert.ok(noSpinner.calls.includes('error:show'));

const outdated = runScenario({stale: true});
assert.ok(outdated.calls.includes('loading:hide'), 'old spinner closes');
assert.ok(!outdated.calls.includes('error:show'), 'older response cannot show modal over new quote');

assert.ok(/mostrarErrorCalculPreuUC020\(uc020RequestVersion, jqXHR(?:,|\))/.test(js),
  'AJAX failure uses the safe modal handler');
assert.ok(js.includes('mostrarErrorCalculPreuUC020(uc020RequestVersion);'),
  'malformed successful AJAX body also closes the spinner');
assert.ok(!js.includes('Hi ha hagut un error en el càlcul del preu: '),
  'generic errorFunction path retired only for price preview');

console.log('UC-020 Carnet Jove price error modal: offline JS checks PASS (no browser/HTTP)');
