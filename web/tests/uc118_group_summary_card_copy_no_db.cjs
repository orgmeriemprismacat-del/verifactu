'use strict';
// Visual-only contract. Does not authorize a payment or execute DB/HTTP.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const paired=["web/app/templates/vistes/paginaPagaments/grup.php","web/app/PagamentGrupAutomatic.php","web/public/pagina_pagament_grup_automatic.php","web/app/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php","web/app/PagamentTallerAutomatic.php","web/app/PagamentRegal.php","web/public/pagina_confirmacio_inscripcio_grup.php"];
const manifest=JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for(const p of paired){
    const rel=p.replace(/^web\/(?:app|public)\//,'');
    const mirror=read('sif/private/checkout-release/'+rel);
    assert.equal(read(p),mirror);
    assert.equal(manifest.files.find(x=>x.path===rel).sha256,crypto.createHash('sha256').update(mirror).digest('hex'));
    assert.doesNotMatch(mirror,/compra segura/i);
}
const [template,renderer,page,card,taller,regal,receipt]=paired.map(read);
assert.match(template,/prisma-group-summary/);
for(const label of ['Preu del grup','Pagat','Pendent','[PERCENT_PAID]','[PERCENT_PENDING]']) assert.ok(template.includes(label));
assert.match(renderer,/groupMoney\(\$preuAPagar\)/);
assert.match(renderer,/groupMoney\(\$preuPagat\)/);
assert.match(renderer,/groupMoney\(\$faltaPagar\)/);
assert.match(page,/\.prisma-group-summary\{[^}]*width:100%;max-width:none/);
assert.match(receipt,/\.prisma-group-receipt-summary\{[^}]*width:100%;max-width:none/);
assert.match(receipt,/id="group-original-price-amount"/);
assert.equal((receipt.match(/aria-label="Import no verificat"/g)||[]).length,2);
assert.match(receipt,/id="group-payment-summary"/);
assert.match(receipt,/border-left:4px solid var\(--text-blue-link/);
assert.match(card,/name='importPagare'/);
assert.match(card,/\[INPUTS_HIDDEN\]/);
console.log('GRUP summary and card copy contract: PASS');
