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
    ['web/public/pagina_bescanvia.php','pagina_bescanvia.php']
]) {
    const payload = fs.readFileSync(path.join(root,'sif/private/checkout-release',mirror));
    assert.deepEqual(fs.readFileSync(path.join(root,web)),payload);
    const entry = manifest.files.filter(row=>row.path===mirror);
    assert.equal(entry.length,1);
    assert.equal(entry[0].sha256,crypto.createHash('sha256').update(payload).digest('hex'));
}
for (const page of ['pagina_regal.php','pagina_bescanvia.php']) {
    assert.ok(read(page).includes('prisma-form-accessibility.css?ver=20261128-visual-1-regal-responsive-2'));
}
console.log('REGAL responsive source contract and mirror hashes checked (static; browser QA pending).');
