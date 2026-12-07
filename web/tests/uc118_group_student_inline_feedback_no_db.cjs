#!/usr/bin/env node
'use strict';
// UC118: participant-modal validation and inline visual feedback (no DB/browser).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
const js = read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const css = read('web/public/css1619773569/descompte-grup.min.css');
const page = read('web/public/pagina_descompte_grup.php');
new vm.Script(js);
const begin = js.indexOf('function validarCampAlumneQuanCal(');
const end = js.indexOf("\n//Mostra el modal d'afegir alumne", begin);
assert.ok(begin >= 0 && end > begin, 'helper for participant modal exists');
const cleared = [];
const context = {
  $: el => ({
    val: () => el.value,
    closest: () => ({
      length: el.student ? 1 : 0,
      data: key => { assert.equal(key, 'uc118ValidationAttempted'); return el.attempted; }
    })
  }),
  eliminarError: id => cleared.push(id)
};
vm.runInNewContext(js.slice(begin, end), context);
let calls = 0;
const validator = () => { calls++; return 'Camp obligatori'; };
const field = {student: true, attempted: false, value: ''};
assert.equal(context.validarCampAlumneQuanCal(field, 'nom_cognom_erroni', validator), '');
assert.deepEqual(cleared, ['nom_cognom_erroni']);
assert.equal(calls, 0, 'no premature required error on blur');
field.value = 'A';
assert.equal(context.validarCampAlumneQuanCal(field, 'nom_cognom_erroni', validator), 'Camp obligatori');
assert.equal(calls, 1, 'nonempty values still validated');
field.value = '';
field.attempted = true;
assert.equal(context.validarCampAlumneQuanCal(field, 'nom_cognom_erroni', validator), 'Camp obligatori');
assert.equal(calls, 2, 'required error appears on attempted Add');
field.student = false;
field.attempted = false;
assert.equal(context.validarCampAlumneQuanCal(field, 'nom_cognom_erroni', validator), 'Camp obligatori');
assert.equal(calls, 3, 'contact-step validation is unchanged');
const start = js.indexOf("$('.cntPage').on('change', '#group-student-type'");
const finish = js.indexOf("//Quan es clica l'element amb id afegeix-alumne", start);
assert.ok(start > 0 && finish > start);
const handlers = js.slice(start, finish);
for (const id of ['nom_cognom_erroni', 'cognom_erroni', 'telf_erroni',
  'correu_erroni', 'correu_conf_erroni', 'adreca_erroni', 'poble_erroni']) {
  assert.equal(handlers.split("validarCampAlumneQuanCal(this, '" + id + "'").length - 1, 2,
    id + ': change and blur use modal-specific helper');
}
assert.ok(js.includes("validarCampAlumneQuanCal(this, 'cp_erroni', validarCP)"),
  'empty postal code is not marked before Add');
assert.ok(js.includes('validCP = validarCP()'), 'postal code is checked when adding');
assert.ok(js.includes('if (validCP.length != 0) comprovacio'), 'postal error is in summary');
assert.ok(js.includes("modal.data('uc118ValidationAttempted', false)"));
assert.ok(js.includes("modal.find('[id$=\"_erroni\"]')"));
assert.ok(js.includes("$('#modalAfegirAlumne').data('uc118ValidationAttempted', true)"));
assert.ok(css.includes('#modalAfegirAlumne .form-group > span[id$="_erroni"].erroni{'));
assert.ok(css.includes('#modalAfegirAlumne .form-group > span[id$="_erroni"].erroni:after{'));
assert.ok(css.includes('position:static!important'));
assert.ok(css.includes('#modalAfegirAlumne .uc118-group-student-document-row #dni_erroni'));
assert.ok(page.includes('descompte-grup.min.css?ver=uc118-document-spacing-20261118-uc118-inline-20261207'));
assert.ok(page.includes('uc118-uppercase-code-20261118-uc118-inline-20261207'));
console.log('UC118 participant inline feedback: PASS (pure JS/source, not browser/HTTP)');

const cpStart = js.indexOf('function validarCP()');
const cpEnd = js.indexOf('function haveNumbers(', cpStart);
let postal = '';
const cpCtx = {
  $: () => ({val: () => postal}),
  validacioCampBuit: () => postal.trim() ? '' : 'Camp obligatori',
  mostrarError: () => {}, eliminarError: () => {}
};
vm.runInNewContext(js.slice(cpStart, cpEnd), cpCtx);
for (const value of ['', '12ABC', '1234', '12-34', '123456', '12 34']) {
  postal = value;
  assert.notEqual(cpCtx.validarCP(), '', 'reject postal: ' + value);
}
for (const value of ['08001', '08912', ' 08001 ']) {
  postal = value;
  assert.equal(cpCtx.validarCP(), '', 'accept postal: ' + value);
}
assert.doesNotMatch(handlers, /validarDocumentAlumneGrup\(false\)/);
assert.match(handlers, /input change blur', '#group-student-issuer, #nif'[\s\S]*?eliminarError\('dni_erroni'\)/);
assert.match(js, /validDoc = validarDocumentAlumneGrup\(\)/);
assert.match(js, /validarCampAlumneQuanCal\(this, 'perfil_altres_erroni', validarPerfils\)/);
assert.match(js, /validarCampAlumneQuanCal\(this, idError, validarTitulacio\)/);
assert.match(css, /margin:0 0 3px!important/);
