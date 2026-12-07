'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Source contract for the future final UC107 regression package.
// No browser, hosting, data, email, payments or network is used here.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '..');

let count = 0;
const course = fs.readFileSync(sourcePath(path.join(root, 'js1619773569/mostrarInscripcions.min.js')), 'utf8');
assert.ok(course.includes("PrismaPay.url('/confirmacio/' + encodeURIComponent(receiptToken))")); count++;
assert.doesNotMatch(course, /PrismaPay\.url\('\/confirmacio\/'\)\s*\+\s*['"]#/); count++;
assert.ok(course.includes(String.raw`/^uc107v2\.[A-Za-z0-9_-]{39,240}$/`)); count++;
assert.doesNotMatch(course, /urlConf\s*\+=\s*(?:urlPart2|msg\.trim\(\))/); count++;
const coursePage = fs.readFileSync(sourcePath(path.join(root, 'pagina_inscripcions.php')), 'utf8');
assert.ok(coursePage.includes('uc107-path-hash-1')); count++;
for (const [file, route, page] of [
  ['js1619773569/mostrarInscripcionsAfiliats.min.js', '/confirmacio/', 'pagina_inscripcio_afiliats.php'],
  ['js1619773569/mostrarInscripcioTaller.min.js', '/tallers/confirmacio/', 'pagina_inscripcio_taller.php']
]) {
  const source = fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
  assert.ok(source.includes("PrismaPay.url('" + route + "') + '#' + encodeURIComponent(msg.trim())")); count++;
  assert.ok(source.includes(String.raw`/^uc107v2\.[A-Za-z0-9_-]{39,240}$/`)); count++;
  assert.ok(fs.readFileSync(sourcePath(path.join(root, page)), 'utf8').includes('uc087-confirmation-ack')); count++;
}
const transport = fs.readFileSync(sourcePath(path.join(root, 'js1619773569/pay-browser-privacy.js')), 'utf8');
assert.ok(transport.includes('/confirmacio')); count++;
assert.ok(transport.includes('tallers') && transport.includes('confirmacio')); count++;
assert.ok(transport.includes('window.location.hash')); count++;
console.log('UC107 CURS path + other-channel fragment contract PASS ' + count + '/' + count);
