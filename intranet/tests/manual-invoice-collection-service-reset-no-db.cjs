'use strict';
// A draft switched from an unpaid service to a card intent must not carry a
// previous declaration of service completion into the new collection mode.
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/facturacio-crear-factura-manual.js'),'utf8');
const readFn=name=>{
 const start=src.indexOf('  function '+name+'(');
 const end=src.indexOf('\n  }',start)+4;
 assert.ok(start>=0&&end>start,name);
 return src.slice(start,end);
};
const fields=new Map(),nodes=new Map();
const field=key=>{if(!fields.has(key))fields.set(key,{value:'',checked:false});return fields.get(key);};
const getNode=key=>{if(!nodes.has(key))nodes.set(key,{hidden:false,parentElement:{hidden:false},append(){}});return nodes.get(key);};
const value=key=>field(key).value;
const sync=new Function('field','value','document','step','next','independentChoices','clearReceiptLookup','updateEditorTotals',
 readFn('syncServiceDate')+'\n'+readFn('syncReceiptFields')+'\nreturn syncReceiptFields;')(
 field,value,{getElementById:getNode},2,{hidden:false},null,()=>{},()=>{});
field('receipt_mode').value='NONE';field('service_completed').checked=true;field('operation_date').value='2026-12-29';
sync(false);
assert.equal(field('service_completed').checked,true,'same-mode refresh preserves consent');
assert.equal(field('operation_date').value,'2026-12-29');
field('receipt_mode').value='TPV_INTENT';sync(true);
assert.equal(field('service_completed').checked,false,'changed collection mode resets consent');
assert.equal(field('operation_date').value,'');
assert.equal(getNode('manual-service-date-field').hidden,true);
field('service_completed').checked=true;field('operation_date').value='2026-12-30';
sync(false);
assert.equal(field('operation_date').value,'2026-12-30','explicit card-service declaration still available');
field('receipt_mode').value='NONE';sync(true);
assert.equal(field('service_completed').checked,false);
assert.equal(field('operation_date').value,'');
console.log('PASS manual collection switch clears stale service declaration; explicit service confirmation preserved otherwise (no DB)');
