#!/usr/bin/env node
'use strict';
// UC118: visual/source contract for the add-student modal. Does not perform
// browser screenshot, PHP, MySQL, enrollment, SMTP or payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(sourcePath(path.join(root, relative)), 'utf8');
const php = read('web/app/DescompteGrup.php');
const css = read('web/public/css1619773569/descompte-grup.min.css');
const page = read('web/public/pagina_descompte_grup.php');
const js = read('web/public/js1619773569/mostrarDescompteGrup.min.js');
const start = php.indexOf('private function __modalAfegirAlumne() {');
const end = php.indexOf('private function __modalError() {', start);
assert.ok(start >= 0 && end > start, 'find add-student modal');
const modal = php.slice(start, end);
const rowStart = modal.indexOf('$formSelectDniTel = ');
const rowEnd = modal.indexOf('$formCorreus = ', rowStart);
assert.ok(rowStart >= 0 && rowEnd > rowStart, 'find document + phone row');
const row = modal.slice(rowStart, rowEnd);
assert.match(row, /uc118-group-student-document-row/);
assert.doesNotMatch(row, /\$formSelectDniTel \.=/,
  'issuer field must not be appended outside the responsive grid');
const ids = ['group-student-type', 'nif', 'group-student-issuer', 'telf'];
const indices = ids.map(id => row.indexOf("id='" + id + "'"));
assert.ok(indices.every(index => index >= 0), 'all four controls remain present');
assert.ok(indices.every((index, i) => i === 0 || index > indices[i - 1]),
  'type, document, issuer and phone appear in that order');
for (const id of ids) {
  assert.ok(row.includes("for='" + id + "'"), 'label is tied to ' + id);
}
for (const type of ['DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU']) {
  assert.ok(row.includes("value='" + type + "'"), type + ' remains selectable');
}
assert.match(row, /data-uc087-issuer-countries/);
assert.match(row, /maxlength='30'/);
assert.match(row, /maxlength='2'/);
assert.match(row, /maxlength='9'/);
assert.match(row, /uc118-group-student-issuer-column/);
assert.match(row, /col-md-3/);
assert.match(row, /col-md-4/);
assert.match(css, /#modalAfegirAlumne \.uc118-group-student-document-row \.form-group>label/);
assert.match(css, /#modalAfegirAlumne \.uc118-group-student-document-row \.form-group>label\.active/);
assert.match(css, /position:static/);
assert.match(css, /transform:none/);
assert.match(css, /white-space:normal/);
assert.match(css, /@media\(min-width:768px\)/);
assert.match(css, /uc118-group-student-issuer-column/);
assert.match(css, /16\.666667%/);
assert.match(css, /@media\(max-width:767\.98px\)/);
assert.match(page, /descompte-grup\.min\.css\?ver=uc118-document-spacing-20261118-uc118-inline-20261207/);
// Existing JS identities/controls and send logic are untouched. Do not
// replace document controls with decorative fields.
assert.match(js, /#group-student-type/);
assert.match(js, /#group-student-issuer/);
assert.match(js, /validarDocumentAlumneGrup\(\)/);
assert.match(js, /tipus_document: tipusDocumentAlumneGrup/);
assert.match(js, /pais_emissor_document: paisDocumentAlumneGrup/);
console.log('UC118 student modal layout source contract: PASS; not browser/HTTP validation.');
