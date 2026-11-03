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
  assert.match(php, /col-md-2 prisma-issuer-column[^\n]*\n[^\n]*prisma-issuer-field/, file + ': issuer has scoped responsive column');
  assert.match(php, /label class='active' for='pais_emissor_document'/, file + ': active label for preset ES');
  assert.match(php, /data-uc087-issuer-countries='"/, file + ': issuer catalog retained');
  assert.match(php, /id='pais_emissor_document'[^>]*required readonly/, file + ': spanish default unchanged');
  assert.equal((php.match(/id='pais_emissor_document'/g) || []).length, 1, file + ': one issuer field');
  assert.ok(php.indexOf("id='doc'") < php.indexOf('mostrarInput("nif"') && php.indexOf('mostrarInput("nif"') < php.indexOf("id='pais_emissor_document'") && php.indexOf("id='pais_emissor_document'") < php.indexOf('mostrarInput("telf"'), file + ': document type, number, issuer, phone in visual/tab order');
}

function issuerSelection(code, type, value) {
  const begin = code.indexOf("const spanish = id === 'doc-dni' || id === 'doc-nie';");
  assert.ok(begin > -1, 'document type mapping available');
  const end = code.indexOf('var nomCamp', begin);
  assert.ok(end > begin, 'document type mapping delimited');
  const mock = {value, readOnly:false};
  const field = {
    val(next) { if (arguments.length === 0) return mock.value; mock.value = next; return this; },
    prop(name, next) { assert.equal(name, 'readOnly'); mock.readOnly = next; return this; }
  };
  const dollar = selector => { assert.equal(selector, '#pais_emissor_document'); return field; };
  new Function('id', '$', code.slice(begin, end))(type, dollar);
  return mock;
}
for (const script of [
  'js1619773569/mostrarInscripcions.min.js',
  'js1619773569/mostrarInscripcionsAfiliats.min.js',
  'js1619773569/mostrarInscripcioPack.min.js',
  'js1619773569/mostrarInscripcioTaller.min.js'
]) {
  const code = read(script);
  assert.deepEqual(issuerSelection(code, 'doc-dni', 'FR'), {value:'ES', readOnly:true}, script + ': DNI/NIF defaults to ES');
  assert.deepEqual(issuerSelection(code, 'doc-nie', 'FR'), {value:'ES', readOnly:true}, script + ': NIE defaults to ES');
  assert.deepEqual(issuerSelection(code, 'doc-passaport', 'ES'), {value:'', readOnly:false}, script + ': passport allows foreign issuer');
  assert.deepEqual(issuerSelection(code, 'doc-estranger', 'FR'), {value:'FR', readOnly:false}, script + ': foreign document keeps editable issuer');
}

const css = read('css1619773569/inscripcio.min.css');
assert.match(css, /\.prisma-container #credit_saldo_bloc label\{position:static/, 'credit labels override absolute generic rule');
assert.match(css, /#aplicar_saldo_credit\{position:static/, 'checkbox stays aligned with label');
assert.match(css, /credit-saldo-summary-row\{display:grid/, 'summary has coherent two-column layout');
assert.match(css, /@media\(max-width:575\.98px\)/, 'mobile summary is stacked');
assert.match(css, /\.prisma-issuer-field label\.active/, 'issuer label is constrained and visible');

const frameworkCss = read('css1619773569/estructura.min.css');
assert.ok(!frameworkCss.includes('.col-md-2{'), 'legacy Bootstrap subset lacks .col-md-2');
assert.match(css, /@media\s*\(min-width:768px\)\s*\{\s*\.prisma-container \.form-dades \.prisma-issuer-column\s*\{/, 'issuer has breakpoint-specific width');
assert.match(css, /\.prisma-issuer-column\s*\{[^}]*flex:0 0 16\.666667%;[^}]*max-width:16\.666667%/s, 'issuer width is 2 of 12 columns');


for (const page of [
  'pagina_inscripcions.php',
  'pagina_inscripcio_afiliats.php',
  'pagina_inscripcio_pack.php',
  'pagina_inscripcio_taller.php'
]) {
  assert.match(read(page), /inscripcio\.min\.css\?ver=20261103-issuer-column-2/, page + ': browser reloads updated CSS');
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
