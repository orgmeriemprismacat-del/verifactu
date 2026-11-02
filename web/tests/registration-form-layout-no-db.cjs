'use strict';
// Static WEB form presentation contract; no database or browser required.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.join(__dirname, '..');
const read = id => fs.readFileSync(sourcePath(path.join(root, id)), 'utf8');

for (const file of [
  'InscripcioCurs.php',
  'InscripcioCursAfiliat.php',
  'InscripcioPack.php',
  'InscripcioTaller.php'
]) {
  const php = read(file);
  assert.match(php, /col-md-4[^\n]*mostrarInput\("telf"/, file + ': 4-column phone');
  assert.match(php, /col-md-2[^\n]*\n[^\n]*prisma-issuer-field/, file + ': issuer next to phone');
  assert.match(php, /label class='active' for='pais_emissor_document'/, file + ': active label for preset ES');
  assert.match(php, /data-uc087-issuer-countries='"/, file + ': issuer catalog retained');
  assert.match(php, /id='pais_emissor_document'[^>]*required readonly/, file + ': spanish default unchanged');
  assert.equal((php.match(/id='pais_emissor_document'/g) || []).length, 1, file + ': one issuer field');
  assert.ok(php.indexOf('mostrarInput("telf"') < php.indexOf("id='pais_emissor_document'"), file + ': visual/tab order');
}
const css = read('css1619773569/inscripcio.min.css');
assert.match(css, /\.prisma-container #credit_saldo_bloc label\{position:static/, 'credit labels override absolute generic rule');
assert.match(css, /#aplicar_saldo_credit\{position:static/, 'checkbox stays aligned with label');
assert.match(css, /credit-saldo-summary-row\{display:grid/, 'summary has coherent two-column layout');
assert.match(css, /@media\(max-width:575\.98px\)/, 'mobile summary is stacked');
assert.match(css, /\.prisma-issuer-field label\.active/, 'issuer label is constrained and visible');

for (const page of [
  'pagina_inscripcions.php',
  'pagina_inscripcio_afiliats.php',
  'pagina_inscripcio_pack.php',
  'pagina_inscripcio_taller.php'
]) {
  assert.match(read(page), /inscripcio\.min\.css\?ver=20261102-form-layout-1/, page + ': browser reloads updated CSS');
}
const course = read('InscripcioCurs.php');
for (const id of [
  'credit_saldo_bloc', 'credit_saldo_disponible', 'aplicar_saldo_credit',
  'credit_saldo_import_container', 'import_saldo_credit', 'credit_saldo_resum',
  'credit_preu_original', 'credit_preu_total', 'credit_import_aplicat',
  'credit_pendent_targeta', 'credit_saldo_error', 'saldo_credit_info'
]) assert.ok(course.includes("id='" + id + "'"), 'DEV credit selector retained: ' + id);
assert.match(course, /<section class='credit-saldo-card/, 'accessible visual card used');
assert.ok(course.includes("data-credit-source='simulation'"), 'still simulation only');
assert.ok(course.includes('CourseRegistrationDevActivation::previewFromEnvironment()'), 'DEV gate retained');
console.log('WEB registration visual contracts PASS (static, no browser or SIF)');
