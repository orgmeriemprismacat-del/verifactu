'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const read = p => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');
const js = read('public/js1619773569/prisma-form-accessibility.js');
for (const token of ['combobox', 'listbox', 'aria-controls', 'aria-expanded', 'aria-activedescendant', 'aria-selected', 'aria-invalid', 'aria-live', 'ArrowDown', 'ArrowUp', 'Home', 'End', 'Escape', 'Enter', 'Tab', 'chosen.click()', 'MutationObserver']) {
    assert.ok(js.includes(token), token);
}
for (const file of ['pagina_inscripcions.php', 'pagina_regal.php', 'pagina_bescanvia.php']) {
    const source = read('public/' + file);
    assert.ok(source.includes('/js1619773569/prisma-form-accessibility.js?ver=20261128'), file);
    assert.ok(source.includes('/css1619773569/prisma-form-accessibility.css?ver=20261128'), file);
}
const course = read('public/js1619773569/mostrarInscripcions.min.js');
assert.ok(!course.includes("<label><span class='fons'></span><span class='camp'>"), 'dynamic labels');
assert.equal(course.split('PrismaDynamicFields.input(').length-1, 9);
assert.equal((course.match(/required: false/g) || []).length, 1);
const manifest = JSON.parse(fs.readFileSync(path.join(__dirname, '../../sif/config/pay-domain-deployment.json'), 'utf8'));
assert.ok(manifest.webFiles.includes('js1619773569/prisma-form-accessibility.js'));
assert.ok(manifest.webRuntimeFiles.includes('css1619773569/prisma-form-accessibility.css'));
console.log('Accessibility wiring contract PASS');
