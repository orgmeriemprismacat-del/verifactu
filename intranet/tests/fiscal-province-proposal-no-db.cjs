'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const php='intranet/app/FiscalProvinceProposal.php', js='intranet/public/js/prisma-fiscal-province.js';
const api=require(path.join(root,js));
for(const file of ['web/app/inc/FiscalProvinceProposal.php','sif/private/checkout-release/inc/FiscalProvinceProposal.php']) assert.equal(read(file),read(php));
for(const file of ['web/public/js1619773569/prisma-fiscal-province.js','sif/private/checkout-release/js1619773569/prisma-fiscal-province.js']) assert.equal(read(file),read(js));
const entries=[...read(php).matchAll(/'([0-9]{2})'=>'([^']+)'/g)];
assert.equal(entries.length,52);
for(const [,prefix,name] of entries) assert.equal(api.suggest('ES',prefix+'001'),name);
for(const cp of ['','1700','99999','00000','17486\n','１７４８６','17A86',17486,null]) assert.equal(api.suggest('ES',cp),'');
assert.equal(api.suggest('FR','17486'),'');
assert.equal(api.suggest(' es ',' 17486 '),'Girona');
function field(value){const callbacks={};return {value,addEventListener(e,fn){(callbacks[e]||=[]).push(fn)},type(value){this.value=value;for(const fn of callbacks.input||[])fn()}};}
let cp=field('17486'),country=field('ES'),region=field('');
const controller=api.bind(cp,country,region);
assert.equal(region.value,'Girona');
cp.type('08001');assert.equal(region.value,'Barcelona');
country.type('FR');assert.equal(region.value,'');
country.type('ES');assert.equal(region.value,'Barcelona');
region.type('Girona');cp.type('28001');assert.equal(region.value,'Girona');
region.value='';controller.reset();assert.equal(region.value,'Madrid');
region.value='Madrid';controller.reset();cp.type('01001');assert.equal(region.value,'Madrid','persisted same value is explicit');
region.value='Àlaba';controller.reset('Àlaba');assert.equal(controller.automatic(),'Àlaba');
cp.type('17486');assert.equal(region.value,'Girona');
region.type('Girona');assert.equal(controller.automatic(),'');cp.type('28001');assert.equal(region.value,'Girona');
// The checkout's native required state matches the fiscal country, and
// a change-only user edit (even the same string) establishes an explicit value.
let cp2=field('17486'),country2=field('ES'),region2=field('');
const checkout=api.bindCheckout(cp2,country2,region2);
assert.equal(region2.value,'Girona');assert.equal(region2.required,true);
region2.type('Girona');country2.type('FR');assert.equal(region2.required,false);assert.equal(region2.value,'Girona');
region2.value='';checkout.reset();assert.equal(region2.value,'');
country2.type('ES');assert.equal(region2.value,'Girona');assert.equal(region2.required,true);
let cp3=field('08001'),country3=field('ES'),region3=field('');
const change3=[];
const originalListener=region3.addEventListener;
region3.addEventListener=function(event,fn){originalListener.call(this,event,fn);if(event==='change')change3.push(fn);};
const controller3=api.bind(cp3,country3,region3);
assert.equal(controller3.automatic(),'Barcelona');
for(const cb of change3)cb();
assert.equal(controller3.automatic(),'');
cp3.type('28001');assert.equal(region3.value,'Barcelona','a native change-only declaration must win');
const legacyFields={billing_cp:field('17001'),billing_country:field('ES'),billing_province:field('')};
const legacy=api.bindDraftForm({elements:{namedItem:n=>legacyFields[n]},getAttribute:()=>''});
assert.ok(legacy);assert.equal(legacyFields.billing_province.value,'Girona');assert.equal(legacyFields.billing_province.required,true);
legacyFields.billing_country.type('FR');assert.equal(legacyFields.billing_province.required,false);assert.equal(legacyFields.billing_province.value,'');
const crypto=require('node:crypto');
const manifest=JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const deployment=JSON.parse(read('sif/config/pay-domain-deployment.json'));
const assets=['inc/FiscalProvinceProposal.php','js1619773569/prisma-fiscal-province.js','js1619773569/pay-billing-confirmation-shell.js','js1619773569/pay-recipient-fiscal-choice.js',
...['automatic','regal','pack','grup','receptor'].map(kind=>'pagina_confirmar_facturacio_'+kind+'.php')];
for(const name of assets){
 const pay=read('sif/private/checkout-release/'+name);
 assert.equal(pay,read((name.startsWith('inc/')?'web/app/':'web/public/')+name),name);
 assert.equal(manifest.files.find(entry=>entry.path===name)?.sha256,crypto.createHash('sha256').update(pay).digest('hex'),name);
 assert.ok(deployment.webRuntimeFiles.includes(name)||deployment.webFiles.includes(name),name);
}
console.log('9 modified PAY assets: source parity, SHA256 and deployment PASS');
console.log('Fiscal province: 52 prefixes, mirrors, country, invalid CP, persisted/manual values, source changes PASS');
