#!/usr/bin/env node
'use strict';
// Regression: restore the original GRUP member fields; only reduce the
// excess vertical space reserved for document labels on wide screens.
// Static test without browser, DB, submissions or payment flows.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const php = read('web/app/DescompteGrup.php');
const css = read('web/public/css1619773569/descompte-grup.min.css');
const page = read('web/public/pagina_descompte_grup.php');
const js = read('web/public/js1619773569/mostrarDescompteGrup.min.js');

const begin = php.indexOf('private function __modalAfegirAlumne()');
const end = php.indexOf('private function __modalError()', begin);
assert.ok(begin >= 0 && end > begin, 'member modal still exists');
const modal = php.slice(begin, end);
assert.ok(!modal.includes('uc118-group-student-personal'), 'no intrusive new label layout');
assert.ok(!modal.includes('uc118-inline-error'), 'original error elements restored');
assert.ok(modal.includes('$formNomCognoms.$formSelectDniTel.$formCorreus.$formAdreca.$formCpPoble'),
    'original layout sequence restored');
for (const id of [
    'nom_cognom_erroni', 'cognom_erroni', 'telf_erroni',
    'correu_erroni', 'correu_conf_erroni', 'adreca_erroni',
    'cp_erroni', 'poble_erroni', 'perfil_erroni', 'titulacio_erroni'
]) {
    assert.ok(modal.includes("id='" + id + "' class='d-flex justify-content-center align-items-center px-2 position-absolute text-center text-white'"),
        'original validation badge remains for ' + id);
}
assert.ok(modal.includes("id='group-student-type'"), 'document type unchanged');
assert.ok(modal.includes("id='group-student-issuer'"), 'issuer unchanged');
assert.ok(!css.includes('uc118-inline-error'), 'rejected CSS styles removed');
assert.match(css, /\.uc118-group-student-document-row \.form-group>label/);
assert.match(css, /min-height:2\.5rem/, 'default remains for two-line label on narrower layouts');
assert.match(css, /@media \(min-width: 992px\)\s*\{\s*#modalAfegirAlumne[\s\S]*?min-height:\s*1\.25rem;/,
    'one-line label height only for wide modal');
assert.match(page, /descompte-grup\.min\.css\?ver=uc118-document-spacing-20261118/,
    'stylesheet cache invalidated');
assert.match(js, /function mostrarError\(id_error, error\)/, 'validation unchanged');
assert.match(js, /function eliminarError\(id_error\)/, 'error removal unchanged');
console.log('PASS UC118: original modal restored; only document-label spacing reduced at >=992px');
