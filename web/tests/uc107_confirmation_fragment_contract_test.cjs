'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Source contract for the future final UC107 regression package.
// No browser, hosting, data, email, payments or network is used here.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');

const paths = [
  ['js1619773569/mostrarInscripcions.min.js', '/confirmacio/'],
  ['js1619773569/mostrarInscripcionsAfiliats.min.js', '/confirmacio/'],
  ['js1619773569/mostrarInscripcioTaller.min.js', '/tallers/confirmacio/'],
];
let count = 0;
for (const [file, route] of paths) {
  const source = fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
  assert.ok(source.includes("PrismaPay.url('" + route + "') + '#' + encodeURIComponent(msg.trim())")); count++;
  assert.ok(source.includes(String.raw`/^uc107v2\.[A-Za-z0-9_-]{39,240}$/`)); count++;
  assert.doesNotMatch(source, /urlConf\s*\+=\s*(?:urlPart2|msg\.trim\(\))/); count++;
}
for (const file of ['pagina_inscripcions.php', 'pagina_inscripcio_afiliats.php', 'pagina_inscripcio_taller.php']) {
  const page = fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
  assert.ok(page.includes('pay-5-uc107-aead-fragment')); count++;
}
const transport = fs.readFileSync(sourcePath(path.join(root, 'js1619773569/pay-browser-privacy.js')), 'utf8');
assert.ok(transport.includes('/confirmacio')); count++;
assert.ok(transport.includes('tallers') && transport.includes('confirmacio')); count++;
assert.ok(transport.includes('window.location.hash')); count++;
console.log('UC107 confirmation fragment contract PASS ' + count + '/' + count);
