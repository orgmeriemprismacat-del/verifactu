#!/usr/bin/env node
'use strict';
// UC118: no DB, HTTP, cookies, enrollment, payment or SMTP is run here.
// A browsing GET must never overwrite the group already staged by POST.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const catalog = read('web/public/ajax/mosrar_cursos_descompte_grup.php');
const step2 = read('web/public/ajax/mostrar_formulari_inscripcions_grup.php');
const step3 = read('web/public/ajax/mostrar_formulari_dades_contacte.php');
const step4 = read('web/public/ajax/mostra_dades_curs_i_grup.php');
const js = read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const page = read('web/public/pagina_descompte_grup.php');
const transport = read('web/app/inc/Uc118GroupFormTransport.php');

assert.match(catalog, /new DescompteGrup\(\$dispositiu\)/);
assert.match(catalog, /->mostraCursos\(\$hores\)/);
assert.doesNotMatch(catalog, /\$_SESSION\s*\[/,
  'course lookup must not replace a persisted group');
assert.doesNotMatch(catalog, /session_start\s*\(/,
  'catalog GET must not mutate the session');
assert.match(step2, /Uc118GroupFormTransport::authorizePreview\(\['codi', 'tipusInsc'\]\)/);
assert.ok(step2.indexOf("$_SESSION['descompteGrup'] = serialize($descompteGrup);")
  < step2.indexOf('session_write_close()'),
  'commit group state to the session before the success response');
assert.ok(step2.indexOf('session_write_close()') < step2.indexOf('echo $mostrar;'),
  'the next step must not see success before the session is written');
assert.match(step2, /UC118_GROUP_SESSION_SAVE_FAILED/);
assert.match(transport, /PublicWebMutationAuthorization::assertSameOriginAjax\(\)/);
assert.match(transport, /hash_equals\(\$token, \$given\)/);

for (const [name, handler] of [['step3', step3], ['step4', step4]]) {
  assert.match(handler, /Uc118GroupFormTransport::authorizePreview\(\[/,
    name + ' must still check the session CSRF and POST method');
  assert.match(handler, /UC118_GROUP_SESSION_MISSING/,
    name + ' must distinguish missing prepared state');
  assert.match(handler, /UC118_GROUP_SESSION_INVALID/,
    name + ' must distinguish invalid prepared state');
  assert.match(handler, /http_response_code\(409\)/);
  assert.match(handler, /@unserialize\(\$groupState, \['allowed_classes' => true\]\)/);
  assert.match(handler, /if \(!\$descompteGrup instanceof DescompteGrup\)/,
    name + ' must not accept any other object');
  assert.doesNotMatch(handler, /new DescompteGrup\(\$dispositiu\);(?!\s*\*\/)/,
    name + ' cannot silently recreate a lost group');
}
assert.match(js, /function recuperarSessioGrupPerduda\(jqXHR\)/);
assert.match(js, /requestPagina3\.fail\([\s\S]*?recuperarSessioGrupPerduda\(jqXHR\)/);
assert.match(js, /requestPagina4\.fail\([\s\S]*?recuperarSessioGrupPerduda\(jqXHR\)/);
assert.match(page, /mostrarDescompteGrup\.min\.js\?ver=uc118-post-409-diagnostics-20261115/);

// Simulate only the session-loss UI function, not the payment/enrollment logic.
const begin = js.indexOf('function recuperarSessioGrupPerduda(jqXHR) {');
const end = js.indexOf('function errorAfegirAlumneGrup(revisar) {', begin);
assert.ok(begin >= 0 && end > begin);
const snippet = js.slice(begin, end);
function simulate(status, reason) {
  const calls = [];
  const mock = function(selector, attrs) {
    if (typeof selector === 'string' && selector.startsWith('<')) {
      return {
        append() { return this; },
        prependTo(target) { calls.push('restart-link:'+target); return this; },
        text() { return this; }
      };
    }
    if (selector === '.cntPage') return {
      stop() { return this; },
      fadeIn() { calls.push('show-original-form'); return this; }
    };
    if (selector === '#grup-sessio-caducada') return {length: 0};
    if (selector === '#continuaForm, #afegeix-alumne, #form_afegir_alumne')
      return {prop() { calls.push('disable-form'); return this; }};
    throw Error('Unexpected selector in test: ' + selector);
  };
  const response = {status, getResponseHeader: key =>
    key === 'X-Prisma-Group-Error' ? reason : 'not exposed'};
  const context = {
    $: mock,
    window: {location: {pathname: '/descompte-curs-grup/curs-test'}},
    mostrarModalError(message) { calls.push('modal:'+message); },
    jqXHR: response
  };
  const result = vm.runInNewContext(snippet +
    '\nrecuperarSessioGrupPerduda(jqXHR);', context, {timeout: 500});
  return {result, calls};
}
for (const reason of ['UC118_GROUP_SESSION_MISSING','UC118_GROUP_SESSION_INVALID']) {
  const v = simulate(409, reason);
  assert.equal(v.result, true, reason + ' must be recovered visibly');
  assert.ok(v.calls.includes('show-original-form'));
  assert.ok(v.calls.includes('restart-link:.cntPage'));
  assert.ok(v.calls.includes('disable-form'));
  assert.ok(v.calls.some(x=>x.startsWith('modal:')));
}
for (const [code, reason] of [[503,'UC118_GROUP_SESSION_MISSING'],
  [409,'OTHER_FAILURE']]) {
  const v=simulate(code,reason);
  assert.equal(v.result,false, 'unrelated failures cannot be misclassified');
  assert.deepEqual(v.calls,[]);
}
console.log('UC118 group session continuity: PASS (static and UI simulation; no HTTP/DB)');
