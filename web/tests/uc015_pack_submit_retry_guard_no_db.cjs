'use strict';

// WEB PACK client-side regression tests. Pure Node: no DB, emails, HTTP or PAY.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');

const source = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'js1619773569', 'mostrarInscripcioPack.min.js')),
  'utf8'
);
const page = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'pagina_inscripcio_pack.php')),
  'utf8'
);
let passed = 0;
function check(condition, description) {
  assert.ok(condition, description);
  ++passed;
}
function section(start, end) {
  const a = source.indexOf(start);
  const b = source.indexOf(end, a + start.length);
  assert.ok(a !== -1 && b > a, 'Script section present: ' + start);
  return source.slice(a, b);
}

new vm.Script(source, {filename: 'mostrarInscripcioPack.min.js'});
check(true, 'whole PACK JS parses');
check(/\bidPreu\s*=\s*0,\s*codiPostal\s*=\s*'';/.test(source),
  'postcode comparison has its own initialized global variable');
check(source.includes(".off('click.uc015PackSubmit').on('click.uc015PackSubmit'"),
  'only one submit event handler when the form is reconstructed');
check(source.includes('e.preventDefault();'), 'native form submission is prevented');
check(source.includes('.off("click.uc015Poble", "li")'),
  'postcode dropdown listeners do not accumulate');
check(source.includes('.off("click.uc015Conegut", "li")'),
  'How did you hear about us dropdown listeners do not accumulate');
check(source.includes(".off('change.uc015Conegut', '#com_conegut')"),
  'How did you hear about us change listeners do not accumulate');
check(source.includes('consultaMailPendentPack.request.abort()'),
  'outdated mailing requests are cancelled');
check(source.includes('consultaMailPendentPack !== consulta'),
  'outdated mailing response cannot overwrite newer state');
check(!section('sendInscr.done(function( msg ) {', 'sendInscr.fail(function(').includes('netejarRequestIdPack();'),
  'ACK does not clear the original idempotency ID before navigation');
check(section('sendInscr.done(function( msg ) {', 'sendInscr.fail(function(')
  .includes('bloquejarReintentPack('),
  'invalid HTTP 200 response blocks a second submission');
check(section('sendInscr.fail(function(', 'function validacioCampBuit(')
  .includes('bloquejarReintentPack('),
  'uncertain HTTP or network response blocks a second submission');
check(source.includes('if (jqXHRMailing.status === 422)'),
  'only safe, pre-DB validation rejection lets user amend inputs');
check(page.includes('-safe-retry-20261105-path'), 'cache-busted direct HASH version will reach browsers');
const confirmed = section('sendInscr.done(function( msg ) {', 'sendInscr.fail(function(');
check(confirmed.includes("PrismaPay.url('/packs/confirmacio/') +") &&
      confirmed.includes('encodeURIComponent(msg.trim())') &&
      !confirmed.includes("PrismaPay.url('/packs/confirmacio/') + '#'"),
  'successful PACK navigation appends v2 HASH directly to the confirmation path');
check(confirmed.includes('window.location.replace(urlConf)') &&
      !confirmed.includes('formConfirmacio.submit()'),
  'confirmation URL retains the hash in its path, not a tokenless form POST');


// Execute the real isolated mailing function with controlled jQuery/AJAX.
const requests = [];
const ui = {mailing: '', howFoundCalls: 0, failures: 0};
const $ = selector => ({
  html(value) {
    if (selector === '#txtHint_mailing') ui.mailing = value;
    return this;
  }
});
$.ajax = function(options) {
  const request = {
    options,
    aborted: false,
    success: null,
    failure: null,
    done(callback) {this.success = callback; return this;},
    fail(callback) {this.failure = callback; return this;},
    abort() {this.aborted = true; if (this.failure) this.failure({}, 'abort', '');},
    resolve(value) {if (this.success) this.success(value);},
    reject() {if (this.failure) this.failure({}, 'error', 'offline');}
  };
  requests.push(request);
  return request;
};
const mailing = {
  $, path: '/', ultimMailConsultatPack: null, consultaMailPendentPack: null,
  comHasConegut() {ui.howFoundCalls += 1;},
  errorFunction() {ui.failures += 1;}
};
vm.runInNewContext(section('function enviament_publi(mail) {', '//Afegim opcions'), mailing);
mailing.enviament_publi('a@example.test');
mailing.enviament_publi('a@example.test');
check(requests.length === 1, 'same pending email makes only one GET');
requests[0].resolve('consent-a');
check(ui.mailing === 'consent-a' && ui.howFoundCalls === 1,
  'one GET triggers one downstream consent and provenance update');
mailing.enviament_publi('a@example.test');
check(requests.length === 1, 'already resolved email is not refetched on form validation');
mailing.enviament_publi('b@example.test');
mailing.enviament_publi('c@example.test');
check(requests.length === 3 && requests[1].aborted, 'different email aborts stale request');
requests[1].resolve('stale');
check(ui.mailing === 'consent-a', 'stale response ignored');
requests[2].resolve('consent-c');
check(ui.mailing === 'consent-c' && ui.howFoundCalls === 2,
  'latest email result wins without duplicate follow-up');
mailing.enviament_publi('d@example.test');
requests[3].reject();
check(ui.failures === 1, 'network GET failure is visible');
mailing.enviament_publi('d@example.test');
check(requests.length === 5, 'failed GET can be retried without stale cache');

// Execute uncertainty helper against controlled UI surfaces.
const dom = {disabled: false, loadingHidden: false, modalText: ''};
const uiGuard = {
  inscripcioPackEnviant: false,
  $(selector) {
    return {
      prop(key, value) {if (selector === '#form_enviar_dades' && key === 'disabled') dom.disabled = value;},
      modal(action) {if (selector === '#modalLoading' && action === 'hide') dom.loadingHidden = true;}
    };
  },
  mostrarModalError(message) {dom.modalText = message;}
};
vm.runInNewContext(
  section('function bloquejarReintentPack(missatgeError) {', 'function enviarInscripcio() {'),
  uiGuard
);
uiGuard.bloquejarReintentPack('confirmation uncertain');
check(uiGuard.inscripcioPackEnviant && dom.disabled,
  'unknown outcome keeps both logical and native submit locks engaged');
check(dom.loadingHidden && dom.modalText === 'confirmation uncertain',
  'unknown outcome closes spinner and explains manual recovery');

console.log('UC015 PACK safe submit retry: ' + passed + ' PASS / 0 FAIL (no DB/HTTP)');
