#!/usr/bin/env node
'use strict';
// Regression against real WEB sources; safe offline, without HTTP/DB/payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');

const endpoint = read('web/public/ajax/mostrar_formulari_inscripcions_grup.php');
const js = read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const page = read('web/public/pagina_descompte_grup.php');
const group = read('web/app/DescompteGrup.php');
const transport = read('web/app/inc/Uc118GroupFormTransport.php');

assert.match(endpoint, /Uc118GroupFormTransport::authorizePreview\(\['codi', 'tipusInsc'\]\)/);
assert.match(transport, /PublicWebMutationAuthorization::assertSameOriginAjax\(\)/);
assert.match(transport, /hash_equals\(\$token, \$given\)/);
assert.match(endpoint, /http_response_code\(\$status\)/);
assert.match(endpoint, /X-Prisma-Group-Error:/);
assert.match(endpoint, /unset\(\$_SESSION\['descompteGrup'\]\)/);
assert.match(endpoint, /htmlspecialchars\(\$publicMessage, ENT_QUOTES, 'UTF-8'\)/);
assert.doesNotMatch(endpoint, /echo missatgeError\(/,
  'backend errors must not be disguised as HTTP 200 HTML');
assert.match(endpoint, /'UC118_GROUP_COURSE_NOT_AVAILABLE' => \[409/);
assert.match(endpoint, /'UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS' => \[409/);
assert.match(endpoint, /'UC118_GROUP_PRICE_READ_FAILED' => \[503/);
assert.match(group, /return \$pagina \. \$this->groupParticipantCountMarker\('initialized'\)/);
assert.match(js, /recompteParticipantsGrup\(page, 'initialized'\) !== 0/);
assert.match(js, /requestPagina2.fail\(function\(jqXHR\) \{\s*mostrarErrorInicialitzarGrup\(jqXHR\);/);
assert.match(js, /if \(paginaInicialDesti === 3\)/);
assert.match(page, /mostrarDescompteGrup\.min\.js\?ver=uc118-step2-diagnostics-20261103/);

// Numeric addition to a DATE is not calendar-day addition; it can invalidate
// the late-October/early-November 8-day enrollment window.
assert.doesNotMatch(group, /DATAI\s*\+\s*(?:8|\?)/);
assert.match(group, /DATE_ADD\(DATAI, INTERVAL 8 DAY\)>CURRENT_DATE/);
assert.equal((group.match(/DATE_ADD\(DATAI, INTERVAL \? DAY\)>CURRENT_DATE/g) || []).length, 3);
assert.match(group, /DATEDIFF\(DATE_ADD\(c\.DATAI, INTERVAL \? DAY\),CURRENT_DATE\)>0/);

const i = js.indexOf('function mostrarErrorInicialitzarGrup(jqXHR) {');
const j = js.indexOf('function errorAfegirAlumneGrup(revisar) {', i);
assert.ok(i >= 0 && j > i);
const handler = js.slice(i, j);
function simulate(code, status, rawBody) {
  const shown = [];
  const fake = {
    status,
    responseText: rawBody,
    getResponseHeader(name) {
      assert.equal(name, 'X-Prisma-Group-Error');
      return code;
    }
  };
  vm.runInNewContext(handler + '\nmostrarErrorInicialitzarGrup(jqXHR);',
    {jqXHR: fake, mostrarModalError: msg => shown.push(msg)}, {timeout: 400});
  assert.equal(shown.length, 1);
  assert.equal(typeof shown[0], 'string');
  assert.ok(!shown[0].includes(rawBody),
    'private SQL response content must never be shown in the browser');
  return shown[0];
}
assert.match(simulate('UC118_GROUP_COURSE_NOT_AVAILABLE', 409, 'private SQL course row'),
  /edició del curs disponible/);
assert.match(simulate('UC118_GROUP_TIER_MISSING_OR_AMBIGUOUS', 409, 'private commercial row'),
  /tarifa vigent/);
assert.match(simulate('UC118_GROUP_PRICE_READ_FAILED', 503, 'mysql password'),
  /No es poden consultar/);
assert.match(simulate(null, 403, 'private session'),
  /sessió o l’origen/);
assert.match(simulate('UNKNOWN_CODE', 503, 'private internal detail'),
  /No s’ha pogut carregar el formulari/);
console.log('WEB GRUP step2 error classification and calendar dates: PASS (no DB/HTTP/payment)');
