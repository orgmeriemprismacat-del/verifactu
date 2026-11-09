'use strict';
// Static WEB/CURS presentation contract: no SOAP, MySQL, upload or payment calls.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.join(__dirname, '..');
const read = id => fs.readFileSync(sourcePath(path.join(root, id)), 'utf8');

const form = read('InscripcioCurs.php');
const css = read('css1619773569/inscripcio.min.css');
const js = read('js1619773569/mostrarInscripcions.min.js');
const page = read('pagina_inscripcions.php');

const options = [
  ['carnetjove', 'text_carnet_jove'],
  ['discapacitat', 'text_discapacitat'],
  ['familia_numerosa', 'text_familia_numerosa'],
  ['familia_mono', 'text_familia_mono'],
  ['victima_violencia', 'text_victima_violencia'],
  ['usoc', 'text_usoc']
];
for (const [id, labelId] of options) {
  assert.ok(form.includes("id='" + id + "'"), 'checkbox kept: ' + id);
  assert.ok(form.includes("for='" + id + "' id='" + labelId + "'"),
    'clickable accessible label: ' + id);
}
assert.equal((form.match(/prisma-discount-option/g) || []).length, options.length,
  'all course discount options share one presentation');
assert.match(form, /Només se'n pot seleccionar un/, 'selection guidance is visible');
assert.match(css, /\.prisma-discount-option \.prisma-discount-label\{position:static/,
  'discount label overrides the absolute-position generic label');
assert.match(css, /\.prisma-discount-option \.checksNoAccum:checked\+\.prisma-discount-label/,
  'checked option stays visually distinguishable without JS changes');
assert.match(css, /\.prisma-evidence-field #text_carnet\{display:block;position:static/,
  'evidence label takes its own line');
assert.match(css, /\.prisma-evidence-field input\[type=file\]\{display:block;position:static/,
  'file control stays in document flow');
assert.match(form, /data-uc020b-evidence-upload='1'[\s\S]*?prisma-evidence-field/,
  'private evidence visual wrapper is restricted to the authorized form');
assert.match(js, /checkCarnet = 1/, 'Carnet Jove selection remains wired to existing flow');
assert.match(js, /if \(\$\(this\)\.attr\('id'\) == 'discapacitat'\)/,
  'document evidence flow for disability remains intact');
assert.match(page, /inscripcio\.min\.css\?ver=20261109-descomptes-visual-1/,
  'page invalidates cached CSS');
console.log('WEB course discounts visual contract PASS (static, no browser/SIF)');
