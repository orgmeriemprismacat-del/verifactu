'use strict';
// Exact source regression: no real DB, HTTP, payment or SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const paired = [
    'web/public/pagina_confirmacio_inscripcio_grup.php',
    'web/public/ajax/mostrar_confirmacio_inscripcio_grup.php',
    'web/public/js1619773569/mostrarConfirmacioInscripcioGrup.js',
    'web/public/pagina_continuar_pagament_grup.php',
    'web/public/pagina_confirmar_facturacio_receptor.php',
    'web/app/inc/GroupBillingScopeReader.php',
    'web/public/pagina_confirmar_facturacio_grup.php'
];
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for (const p of paired) {
    const rel = p.replace(/^web\/(?:public|app)\//,'');
    const mirror = read('sif/private/checkout-release/'+rel);
    assert.equal(read(p),mirror);
    assert.equal(manifest.files.find(x=>x.path===rel).sha256,crypto.createHash('sha256').update(mirror).digest('hex'));
}
const [page,ajax,js,legacy,recipient,reader,billing] = paired.map(read);
assert.match(page, /strict-origin/);
assert.match(ajax,/authorizeCheckout\(\$checkoutToken, \$freshProof, 'GRUP'\)/);
assert.match(ajax,/GroupBillingScopeReader::readBalance/);
assert.match(ajax,/uc091_group_quote_snapshot/);
assert.match(ajax,/Uc091GroupTierQuoteSeal::assertCurrentMatches/);
assert.match(ajax,/BINARY e\.RETURN_TOKEN=BINARY/);
assert.match(page,/border-left:4px solid var\(--text-blue-link/);
assert.match(ajax,/scope\('GRUP', \$groupId\)/);
assert.doesNotMatch(legacy,/mostrarPaginaConfirmacio\(/);
assert.match(legacy,/\/descompte-curs-grup\/confirmacio\/.*\$freshReceipt/);
assert.match(legacy,/PrismaPayUrls::url\('\/pagaments\/'\)/);
assert.equal((recipient.match(/name="fresh_authorization"/g)||[]).length,2);
assert.match(reader,/public static function readBalance/);
assert.match(billing,/Referrer-Policy: strict-origin/);
const academic={course:'Curs',year:'2026',edition:'10',participants:3};
const proof='a'.repeat(64), token='g1.123.'+(Math.floor(Date.now()/1000)+1800)+'.'+'b'.repeat(43);
async function run(result) {
    const nodes = {}, fields = {}, events = {};
    const form={action:'/continuarPagamentGrup?view=0123456789abcdef',dataset:{},appendChild(n){fields[n.name]=n.value;},addEventListener(k,f){events[k]=f;},querySelector(){return {disabled:false};}};
    nodes['group-payment-form']=form;
    const doc={body:{getAttribute:()=> '0123456789abcdef'},getElementById(id){return nodes[id] ||= {hidden:true,setAttribute(){},textContent:''};},createElement(){return {};}};
    vm.runInNewContext(js,{document:doc,window:{location:{search:'',reload(){}},addEventListener(){}},URLSearchParams,Intl,fetch:()=>Promise.resolve({ok:true,json:()=>Promise.resolve(result)})});
    for(let i=0;i<12;i++)await Promise.resolve();
    return {nodes,fields,form,events};
}
(async()=>{
    const base={status:'confirmed',academic,fresh_status:'ready'};
    const payload={idpag:'123',checkout_token:token,total:'531.00',paid:'0.00',pending:'531.00'};
    let r=await run({...base,fresh_authorization:proof,fresh_checkout:payload});
    assert.equal(r.form.action,'/confirmarFacturacioGrup/');
    assert.deepEqual(r.fields,{idPag:'123',group_checkout_token:token,fresh_authorization:proof,importPagare:'531.00'});
    assert.equal(r.nodes['group-payment-summary'].hidden,false);
    assert.equal(r.nodes['group-payment-progress'].value,0);
    assert.equal(r.nodes['group-academic'].hidden,false);
    let prevented=false;r.events.submit({preventDefault(){prevented=true;}});assert.equal(prevented,false);
    r.events.submit({preventDefault(){prevented=true;}});assert.equal(prevented,true);
    r=await run({...base,fresh_authorization:proof,fresh_checkout:{...payload,paid:'531.00',pending:'0.00'}});
    assert.equal(r.nodes['group-payment-card'].hidden,true);assert.equal(r.nodes['group-payment-no-balance'].hidden,false);assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_authorization:proof,fresh_checkout:{...payload,paid:'100.00',pending:'431.00'}});
    assert.equal(r.fields.importPagare,'431.00');assert.equal(r.nodes['group-payment-progress'].value,19);
    r=await run({...base,fresh_status:'disabled'});assert.match(r.form.action,/continuarPagamentGrup/);assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_status:'session_required'});assert.equal(r.nodes['group-payment-card'].hidden,true);assert.match(r.nodes['group-payment-access-title'].textContent,/caducat/);assert.equal(r.nodes['group-academic'].hidden,false);assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_status:'unavailable'});assert.equal(r.nodes['group-payment-card'].hidden,true);assert.doesNotMatch(r.nodes['group-payment-access-title'].textContent,/caducat/);assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_checkout:null});assert.equal(r.nodes['group-payment-card'].hidden,true);assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_authorization:proof,fresh_checkout:{...payload,checkout_token:'g1.123.1234567890.'+'b'.repeat(43)}});let stale=false;r.events.submit({preventDefault(){stale=true;}});assert.equal(stale,true);
    r=await run({...base,fresh_authorization:proof,fresh_checkout:{...payload,session_expires_at:1}});let expired=false;r.events.submit({preventDefault(){expired=true;}});assert.equal(expired,true);assert.match(r.nodes['group-payment-access-title'].textContent,/caducat/);
    r=await run({...base,fresh_authorization:proof,fresh_checkout:{...payload,pending:'530.99'}});
    assert.equal(r.nodes['group-academic'].hidden,true);assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_authorization:proof,fresh_checkout:{...payload,idpag:'124'}});
    assert.equal(r.nodes['group-academic'].hidden,true);assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_status:'session_required',original_group_price:'531.00'});
    assert.equal(r.nodes['group-original-price'].hidden,false);
    assert.match(r.nodes['group-original-price-amount'].textContent,/531/);
    assert.equal(r.nodes['group-payment-summary'].hidden,true);
    assert.deepEqual(r.fields,{});
    r=await run({...base,fresh_status:'session_required',original_group_price:'<img>'});
    assert.equal(r.nodes['group-original-price'],undefined);
    r=await run({...base,original_group_price:'531.00',fresh_authorization:proof,fresh_checkout:payload});
    assert.equal(r.nodes['group-original-price'].hidden,true);
    assert.equal(r.nodes['group-payment-summary'].hidden,false);
    console.log('UC118 fresh direct checkout: PASS (static + isolated DOM doubles)');
})().catch(e=>{console.error(e);process.exitCode=1;});
