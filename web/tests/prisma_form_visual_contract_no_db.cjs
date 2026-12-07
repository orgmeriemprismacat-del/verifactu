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
    assert.ok(read(page).includes('prisma-form-accessibility.css?ver=20261128-regal-visual-3'));
    assert.ok(release(page).includes('prisma-form-accessibility.css?ver=20261128-regal-visual-3'));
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

/* REGAL document layout: source contract; real viewport QA is separate. */
const root = path.resolve(__dirname, '../..');
const readRoot = p => fs.readFileSync(path.join(root,p),'utf8');
for (const name of ['RegalCurs.php','BescanviaRegal.php']) {
    const source = readRoot('web/app/'+name);
    assert.equal((source.match(/prisma-gift-document-row/g)||[]).length,1);
    const row = source.slice(source.indexOf('prisma-gift-document-row'));
    for (const id of ["id='doc'","id='input_doc'","id='pais_emissor_document'","'telf'"]) {
        assert.ok(row.includes(id),name+' '+id);
    }
    assert.equal(source,readRoot('sif/private/checkout-release/'+name));
}
assert.match(css, /@media \(min-width: 768px\) and \(max-width: 991\.98px\)\s*\{\s*\.prisma-container \.prisma-gift-document-row\s*\{\s*flex-wrap: wrap;\s*\}\s*\.prisma-container \.prisma-gift-document-row > div\s*\{\s*flex: 0 0 50%;\s*max-width: 50%;/);
assert.match(css, /#doc \.select-list a\s*\{\s*white-space: normal;\s*overflow-wrap: anywhere;/);
const manifest = JSON.parse(readRoot('sif/private/checkout-release/release-manifest.json'));
const crypto = require('node:crypto');
for (const [web, mirror] of [
    ['web/app/RegalCurs.php','RegalCurs.php'],
    ['web/app/BescanviaRegal.php','BescanviaRegal.php'],
    ['web/public/css1619773569/prisma-form-accessibility.css','css1619773569/prisma-form-accessibility.css'],
    ['web/public/pagina_regal.php','pagina_regal.php'],
    ['web/public/pagina_bescanvia.php','pagina_bescanvia.php'],
    ['web/public/pagina_inscripcions.php','pagina_inscripcions.php']
]) {
    const payload = fs.readFileSync(path.join(root,'sif/private/checkout-release',mirror));
    assert.deepEqual(fs.readFileSync(path.join(root,web)),payload);
    const entry = manifest.files.filter(row=>row.path===mirror);
    assert.equal(entry.length,1);
    assert.equal(entry[0].sha256,crypto.createHash('sha256').update(payload).digest('hex'));
}
for (const page of ['pagina_regal.php','pagina_bescanvia.php']) {
    assert.ok(read(page).includes('prisma-form-accessibility.css?ver=20261128-regal-visual-3'));
}
console.log('REGAL responsive source contract and mirror hashes checked (static; browser QA pending).');

for (const name of ['RegalCurs.php','BescanviaRegal.php']) {
    assert.doesNotMatch(readRoot('web/app/'+name), /algin-items-center/);
    assert.doesNotMatch(readRoot('sif/private/checkout-release/'+name), /algin-items-center/);
}
