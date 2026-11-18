#!/usr/bin/env node
'use strict';
// UC118: source-only regression for the group participant modal.
// No HTTP, DB, SMTP, staging or payment actions are invoked.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const php = read('web/app/DescompteGrup.php');
const css = read('web/public/css1619773569/descompte-grup.min.css');
const page = read('web/public/pagina_descompte_grup.php');
const js = read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const start = php.indexOf('private function __modalAfegirAlumne()');
const end = php.indexOf('private function __modalError()', start);
assert.ok(start >= 0 && end > start, 'student modal exists');
const modal = php.slice(start, end);
assert.match(modal, /uc118-group-student-personal/, 'personal fields have scoped layout');
const errorIds = [
  'nom_cognom_erroni', 'cognom_erroni', 'telf_erroni',
  'correu_erroni', 'correu_conf_erroni', 'adreca_erroni',
  'cp_erroni', 'poble_erroni', 'perfil_erroni', 'titulacio_erroni'
];
for (const id of errorIds) {
  assert.ok(modal.includes("id='" + id + "' class='uc118-inline-error' role='status' aria-live='polite'"),
    id + ' is an accessible inline status, without position-absolute');
}
for (const id of ['nom', 'cog', 'email', 'email_conf', 'adreca', 'cp', 'poble']) {
  assert.ok(modal.includes("for='" + id + "'"), 'field label is bound to ' + id);
}
assert.match(modal, /id='group-student-type'/, 'document type remains');
assert.match(modal, /id='group-student-issuer'/, 'document issuer remains');
assert.match(css, /#modalAfegirAlumne \.uc118-group-student-personal \.form-group > label/);
assert.match(css, /#modalAfegirAlumne \.uc118-inline-error\.erroni/);
assert.match(css, /#modalAfegirAlumne \.uc118-inline-error::after/);
assert.match(css, /#modalAfegirAlumne \.uc118-inline-error:not\(:empty\)/);
assert.match(css, /position:static!important/, 'errors cannot float over adjacent inputs');
assert.match(css, /background:transparent!important/, 'errors are no longer red badges');
assert.match(page, /descompte-grup\.min\.css\?ver=uc118-grup-modal-inline-20261118/,
  'new CSS is cache-busted');
assert.match(js, /function mostrarError\(id_error, error\)/, 'existing validation stays');
assert.match(js, /function eliminarError\(id_error\)/, 'existing recovery stays');
assert.match(js, /addClass\("erroni"\)/, 'logic continues to mark errors');
console.log('PASS UC118: modal inline errors, labels, script and CSS contract; HTTP/visual QA pending');
