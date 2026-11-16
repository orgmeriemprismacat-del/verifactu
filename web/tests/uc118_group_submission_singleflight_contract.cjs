'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Browser group POST single-flight, tested against the REAL handler body in a
// tiny isolated VM. No DOM, HTTP, DB, SMTP, SIF, or browser session involved.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'js1619773569', 'mostrarDescompteGrup.min.js')), 'utf8');
const begin = source.indexOf('function enviarDades() {');
const end = source.indexOf('//Mostra el modal d\'afegir alumne', begin);
assert.ok(begin >= 0 && end > begin, 'real POST handler is present');
const handler = source.slice(begin, end);
const blockBegin = source.indexOf('function mostrarBloqueigAltaGrup() {');
const blockEnd = source.indexOf('// The only post-timeout action', blockBegin);
assert.ok(blockBegin >= 0 && blockEnd > blockBegin, 'real blocked-click messaging is present');
const blocking = source.slice(blockBegin, blockEnd);
assert.match(source, /let grupAltaEstat = 'IDLE'/);
assert.match(source, /if \(grupAltaEstat === 'RECONFIRM_REQUIRED'\) \{[\s\S]*?grupAltaEstat = 'IDLE';/);
assert.match(source, /validFreshSummary/);
assert.match(source, /function mostrarBloqueigAltaGrup\(\)/);
assert.match(source, /if \(grupAltaEstat !== 'IDLE'\) \{[\s\S]*?mostrarBloqueigAltaGrup\(\);/);
assert.match(handler, /grupAltaEstat = 'SENDING';[\s\S]*?\$\.ajax\(/);
assert.match(handler, /requestDades\.done\(function\(page\) \{[\s\S]*?grupAltaEstat = 'OUTCOME_UNKNOWN'/);
assert.match(handler, /\[403, 405, 409, 422\]\.includes\(jqXHR\.status\)/);
assert.match(handler, /\? 'RECONFIRM_REQUIRED' : 'OUTCOME_UNKNOWN'/);
let pass = 8;
function runHarness(options = {}) {
  const requests = [];
  const errors = [];
  const recovery = [];
  const modals = [];
  const fields = {
    '#comentaris': '',
    '#valmail': options.mailConsent ?? '0',
    '#uc118_quote_token': 'a'.repeat(64),
    '#uc091_quote_token': 'e30.' + 'b'.repeat(43),
    '#grup-inscripcio-csrf': 'f'.repeat(64)
  };
  function $(selector) {
    return {
      val: () => fields[selector] ?? '',
      is: () => selector === '#uc118_confirmar_oferta',
      html: () => '300 euros',
      modal: value => { modals.push([selector, value]); return this; },
      prop: () => this
    };
  }
  $.ajax = (request) => {
    const call = {
      request, doneCallback: null, failCallback: null,
      done(fn) { this.doneCallback = fn; return this; },
      fail(fn) { this.failCallback = fn; return this; }
    };
    requests.push(call);
    return call;
  };
  const sandbox = {
    $, mostrarModalError: msg => errors.push(msg),
    mostrarComprovacioAltaGrup: (...args) => recovery.push(args),
    respostaConfirmacioGrupValida: () => false,
    PrismaPay: {url: value => value},
    tipusInsc: 'grup'
  };
  const ctx = vm.createContext(sandbox);
  vm.runInContext(`
let grupAltaEstat = 'IDLE';
let grupAltaRecuperacio = null;
let grupAltaMissatgeBloqueig = null;
let grupResumVigent = ${options.summaryReady !== false};
let grupResumEnCurs = ${options.loading === true};
let grupResumPendent = ${options.pending === true};
let grupParticipantEnviant = false;
let grupParticipantsPerRevisar = false;
let grupConsultaEnCurs = false;
${blocking}
${handler}
globalThis.submitGroupForTest = enviarDades;`, ctx, {timeout: 1000});
  const state = () => vm.runInContext('grupAltaEstat', ctx);
  return {ctx,requests,errors,recovery,modals,state,submit:()=>sandbox.submitGroupForTest()};
}
const staleSummary = runHarness({summaryReady:false});
staleSummary.submit();
assert.equal(staleSummary.requests.length, 0, 'stale summary never issues POST'); ++pass;
assert.ok(staleSummary.errors.some(x=>String(x).includes('encara no està confirmat'))); ++pass;
const refreshing = runHarness({loading:true});
refreshing.submit();
assert.equal(refreshing.requests.length, 0, 'in-flight preview blocks POST'); ++pass;
const unknown = runHarness();
unknown.submit();
unknown.submit();
assert.equal(unknown.requests.length, 1, 'double click never issues a second POST'); ++pass;
assert.equal(unknown.state(), 'SENDING'); ++pass;
assert.equal(unknown.requests[0].request.method, 'POST'); ++pass;
assert.equal(unknown.requests[0].request.data.confirmacio_oferta, '1'); ++pass;
unknown.requests[0].failCallback({status:503}, 'error', 'unknown');
assert.equal(unknown.state(), 'OUTCOME_UNKNOWN'); ++pass;
unknown.submit();
assert.equal(unknown.requests.length, 1, 'unknown commit forbids replay'); ++pass;
assert.equal(unknown.recovery.length, 2, 'uncertain result and renewed click both show read-only recovery'); ++pass;
// A classified 503 is operator review, NOT a stale summary.
const pendingAcademic = runHarness();
pendingAcademic.submit();
pendingAcademic.requests[0].failCallback({
  status: 503,
  getResponseHeader: name => ({
    'X-Prisma-Group-Error': 'UC107_GROUP_PENDING_RECONCILIATION',
    'X-Prisma-Group-Trace': '3ef2052ab997'
  }[name] ?? null)
}, 'error', 'pending');
assert.equal(pendingAcademic.state(), 'OUTCOME_UNKNOWN'); ++pass;
assert.equal(pendingAcademic.recovery.length, 1); ++pass;
assert.match(pendingAcademic.recovery[0][0], /pendent de conciliació tècnica/); ++pass;
assert.match(pendingAcademic.recovery[0][0], /3ef2052ab997/); ++pass;
pendingAcademic.submit();
assert.equal(pendingAcademic.requests.length, 1, 'classified pending attempt never issues a second POST'); ++pass;
assert.match(pendingAcademic.recovery[1][0], /pendent de conciliació tècnica/,
  'repeated click preserves the correct review message'); ++pass;
const safeReject = runHarness();
safeReject.submit();
safeReject.requests[0].failCallback({status:409}, 'error', 'stale');
assert.equal(safeReject.state(), 'RECONFIRM_REQUIRED'); ++pass;
safeReject.submit();
assert.equal(safeReject.requests.length, 1, 'a fresh GET required before another POST'); ++pass;
assert.ok(safeReject.errors.some(x=>String(x).includes('Torna enrere')), 'blocked click explains reconfirmation'); ++pass;
const invalid200 = runHarness();
invalid200.submit();
invalid200.requests[0].doneCallback('invalid'); // 200 is not proof of enrollment
assert.equal(invalid200.state(), 'OUTCOME_UNKNOWN'); ++pass;
invalid200.submit();
assert.equal(invalid200.requests.length, 1, 'invalid 200 bearer forbids replay'); ++pass;
assert.equal(invalid200.recovery.length, 1, 'invalid bearer click offers read-only recovery'); ++pass;
const noConsent = runHarness({mailConsent:'1'});
noConsent.submit();
assert.equal(noConsent.requests.length, 0); ++pass;
assert.ok(noConsent.errors.some(x => String(x).includes('Selecciona una opció'))); ++pass;
assert.ok(noConsent.modals.some(([selector,value]) => selector === '#modalLoading' && value === 'hide')); ++pass;
console.log('UC118 group submission single-flight: ' + pass + ' PASS / 0 FAIL; offline VM only');
