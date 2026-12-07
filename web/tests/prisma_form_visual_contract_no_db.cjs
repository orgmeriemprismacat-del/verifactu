'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const read = p => fs.readFileSync(path.join(__dirname, '../public', p), 'utf8');
const css = read('css1619773569/prisma-form-accessibility.css');
assert.ok(css.includes('position: static !important'));
assert.ok(css.includes('overflow-wrap: anywhere'));
assert.match(css, /\.form-group > \.select\s*\{\s*min-height: 35px;/);
const mobile = css.split('@media (max-width: 767.98px)')[1];
assert.ok(mobile, 'shared mobile breakpoint');
assert.match(mobile, /\.form-group > \.select,\s*\.prisma-container \.form-group > select\.form-control,\s*\.prisma-container select#pais_domicili\.form-control\s*\{\s*min-height: 44px;/);
assert.match(mobile, /ul\.select-list > li\s*\{\s*min-height: 44px;/);
const release = p => fs.readFileSync(path.join(__dirname, '../../sif/private/checkout-release', p), 'utf8');
assert.equal(css, release('css1619773569/prisma-form-accessibility.css'));
assert.ok(css.includes('top: 100%'));
assert.ok(css.includes('max-height: 12rem'));
for (const page of ['pagina_inscripcions.php','pagina_regal.php','pagina_bescanvia.php']) {
    assert.ok(read(page).includes('prisma-form-accessibility.css?ver=20261128-touch-1'));
    assert.ok(release(page).includes('prisma-form-accessibility.css?ver=20261128-touch-1'));
}
// REGAL: align field columns at the top even when inline feedback grows.
const framework = read('css1619773569/estructura.min.css');
assert.match(framework, /\.align-items-start\{[^}]*align-items:flex-start!important/);
assert.match(framework, /\.h-auto\{height:auto!important/);
assert.match(framework, /\.text-break\{word-wrap:break-word!important/);
for (const [file, start, end] of [
    ['RegalCurs.php', 'public function mostrarFormulariComprador()', '//Comentaris'],
    ['BescanviaRegal.php', 'private function __mostrarDadesPersonals()', 'private function __mostrarDadesCurs()']
]) {
    const source = fs.readFileSync(path.join(__dirname, '../app', file), 'utf8');
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, file + ': form boundaries');
    const form = source.slice(from, to);
    assert.equal((form.match(/flex-column flex-md-row align-items-start justify-content-center/g) || []).length, 5, file + ': field rows top-aligned');
    assert.doesNotMatch(form, /flex-column flex-md-row (?:align|algin)-items-center/);
    assert.match(form, /class='prisma-issuer-error h-auto text-break'/, file + ': issuer error can grow and wrap');
}
console.log('Shared visual contract wired (static only; browser QA pending)');
