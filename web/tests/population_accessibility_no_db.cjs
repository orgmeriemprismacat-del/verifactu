'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const read = p => fs.readFileSync(path.join(__dirname, '..', p), 'utf8');
const postal = require('../public/js1619773569/prisma-postal-address.js');
assert.deepEqual(postal.filterPopulation(['Sant Adrià de Besòs', 'Barcelona'], 'adria'), ['Sant Adrià de Besòs']);
assert.deepEqual(postal.filterPopulation(['Barcelona', 'Badalona'], ''), ['Barcelona', 'Badalona']);
assert.deepEqual(postal.filterPopulation(['Barcelona'], 'Madrid'), []);
assert.equal(postal.usesSpanishCatalog('ES', '08912'), true);
assert.equal(postal.usesSpanishCatalog('FR', '08912'), false);
assert.equal(postal.usesSpanishCatalog('ES', '8912'), false);
assert.equal(postal.usesSpanishCatalog('ES', '08912\n'), false);
assert.equal(postal.usesSpanishCatalog('ES', null), false);
const js = read('public/js1619773569/prisma-postal-address.js');
for (const token of ['aria-activedescendant', 'aria-expanded', 'aria-autocomplete', 'aria-live', 'ArrowDown', 'ArrowUp', 'Escape', 'Tab', 'Enter', 'generation === state.generation', 'state.input.isConnected', 'previous.abort()', 'state.input.dispatchEvent', 'anchor.textContent = value', 'document.activeElement !== state.input']) assert.ok(js.includes(token), token);
for (const file of ['mostrarRegal.min.js', 'mostrarBescanvia.min.js', 'mostrarInscripcions.min.js']) {
    const source = read('public/js1619773569/' + file);
    assert.equal(source.split('PrismaPostalAddress.loadPopulation(').length - 1, 1, file);
    assert.ok(!source.includes('$("#llistat_poblacions").html(llistat)'), file);
}
for (const file of ['pagina_regal.php', 'pagina_bescanvia.php', 'pagina_inscripcions.php']) assert.ok(read('public/' + file).includes('prisma-postal-address.js?ver=20261128-population-a11y'), file);
const config = JSON.parse(read('../sif/config/pay-domain-deployment.json'));
assert.ok(config.webFiles.includes('js1619773569/prisma-postal-address.js'));
assert.ok(config.webRuntimeFiles.includes('inc/PostalAddressValidation.php'));
console.log('Population suggestion contract PASS');
