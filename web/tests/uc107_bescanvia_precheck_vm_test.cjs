'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-107: execute the actual WEB "enviarInscripcio" function with synthetic
// jQuery/DOM callbacks. No browser, database, SMTP or payment gateway.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(sourcePath(path.resolve(__dirname, '../js1619773569/mostrarBescanvia.min.js')), 'utf8');
const start = source.indexOf('function enviarInscripcio()');
const end = source.indexOf('\nfunction removeEvents()', start);
assert.ok(start >= 0 && end > start, 'actual registration function exists');
const functionSource = source.slice(start, end);
let assertions = 1;
function verify(ok, msg) {
  assertions++;
  assert.ok(ok, msg);
}
function scenario(reply, transportError = false) {
  const requests = [];
  const modalCalls = [];
  const errors = [];
  const navigation = [];
  function $(selector) {
    return {
      html: () => selector === '.nom-curs' ? 'Curs TEA' : 'valor',
      val: () => 'valor',
      is: () => false,
      modal: (action) => modalCalls.push([selector, action]),
    };
  }
  $.ajax = (options) => {
    requests.push(options);
  };
  const globals = {
    $,
    PrismaPay: {
      webUrl: () => '/',
      url: (part) => part,
    },
    documentacio: 'NIF_SINTETIC',
    any: '2026',
    edicio: '10',
    codiCursTriat: 'TEA',
    codiRegal: 'CODI_TEST',
    mostrarModalError: (message) => errors.push(message),
    window: {location: {replace: (url) => navigation.push(url)}},
  };
  vm.createContext(globals);
  vm.runInContext(functionSource, globals, {timeout: 1500});
  globals.enviarInscripcio();
  verify(requests.length === 1, 'only precheck before response');
  verify(requests[0].type === 'POST', 'document not sent in GET');
  verify(requests[0].data.dni === 'NIF_SINTETIC', 'document passed in POST body');
  if (transportError) {
    requests[0].error({status: 503});
  } else {
    requests[0].success(reply);
  }
  return {requests, modalCalls, errors, navigation};
}

let result = scenario('');
verify(result.requests.length === 2, 'only empty string opens enrollment');
verify(result.requests[1].type === 'POST' && result.requests[1].url.includes('enviarInscripcioBescanvia.php'), 'legitimate POST preserved');
result = scenario('DUPLICATE');
verify(result.requests.length === 1, 'explicit duplicate does not enroll');
verify(result.errors.length === 1 && result.errors[0].includes("Ja t'has inscrit"), 'duplicate message');
for (const bad of ['Error: SQL unavailable', '42', [], 0, null, {error: true}, ' ', 'DUPLICATE\n']) {
  result = scenario(bad);
  verify(result.requests.length === 1, 'unrecognized response never enrolls');
  verify(result.errors.length === 1 && result.errors[0].includes('No s\'ha pogut verificar'), 'unrecognized response does not claim duplicate');
  verify(result.navigation.length === 0, 'unrecognized response does not navigate');
}
result = scenario(undefined, true);
verify(result.requests.length === 1 && result.navigation.length === 0, 'transport failure no enrollment');
verify(result.errors.length === 1 && result.errors[0].includes('No s\'ha pogut comprovar'), 'transport failure generic feedback');
verify(result.modalCalls.some(([selector, action]) => selector === '#modalLoading' && action === 'hide'), 'transport failure closes spinner');
console.log('UC107 BES CANVIA precheck VM PASS ' + assertions + ' assertions');
