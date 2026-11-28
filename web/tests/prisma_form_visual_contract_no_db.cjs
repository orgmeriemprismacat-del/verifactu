'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const read = p => fs.readFileSync(path.join(__dirname, '../public', p), 'utf8');
const css = read('css1619773569/prisma-form-accessibility.css');
assert.ok(css.includes('position: static !important'));
assert.ok(css.includes('overflow-wrap: anywhere'));
assert.ok(css.includes('min-height: 35px'));
assert.ok(css.includes('top: 100%'));
assert.ok(css.includes('max-height: 12rem'));
for (const page of ['pagina_inscripcions.php','pagina_regal.php','pagina_bescanvia.php']) {
    assert.ok(read(page).includes('prisma-form-accessibility.css?ver=20261128-visual-1'));
}
console.log('Shared visual contract wired (static only; browser QA pending)');
