'use strict';
// Presentation regression for the UC020b evidence upload (no DB, SOAP or requests).
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.join(__dirname, '..');
const read = name => fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');

const php = read('InscripcioCurs.php');
const css = read('css1619773569/inscripcio.min.css');
const page = read('pagina_inscripcions.php');

assert.ok(php.includes("data-uc020b-evidence-upload='1'"), 'evidence upload remains explicitly gated');
assert.ok(php.includes("<label id='text_carnet' for='carnet'>"), 'document label still points to the file input');
assert.ok(php.includes("type='file' name='carnet' id='carnet'"), 'input and its identifier are unchanged');
const labelRule = "#cnt_input_carnet[data-uc020b-evidence-upload='1'] > label#text_carnet{";
const inputRule = "#cnt_input_carnet[data-uc020b-evidence-upload='1'] > input#carnet[type=file]{";
assert.ok(css.includes(labelRule), 'label style applies only to the authorized evidence field');
assert.ok(css.includes(inputRule), 'file input style applies only to the authorized evidence field');
function declarations(selector) {
  const from = css.indexOf(selector);
  assert.ok(from >= 0, 'selector exists: ' + selector);
  const to = css.indexOf('}', from);
  assert.ok(to > from, 'selector has a CSS block');
  return css.slice(from, to);
}
assert.ok(declarations(labelRule).includes('position:static;'), 'document label is no longer absolute');
assert.ok(declarations(labelRule).includes('display:block;'), 'document label takes a separate row');
assert.ok(declarations(inputRule).includes('display:block;'), 'file input has its own row');
assert.ok(declarations(inputRule).includes('position:static;'), 'file input is in normal flow');
assert.ok(page.includes('inscripcio.min.css?ver=20261109-acreditacio-doc-1'),
  'browser reloads the corrected CSS');
console.log('UC020b evidence document input layout PASS (static)');
