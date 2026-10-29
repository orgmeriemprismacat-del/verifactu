'use strict';
const test=require('node:test'),assert=require('node:assert/strict');
const {makeBatches,validate,jsonStable,argsParser}=require('../prepare_uc011_reviewed_batches.cjs');
const SHA='a'.repeat(64);
function evidence(){
 return {original_invoice_verified:true,non_verifactu_verified:true,
  fiscal_details_verified:true,issuer_mapping_verified:true,
  emesa_abans_cobrament:0,reviewer_id:'operator_fixture',
  review_reference:'sha_fixture',issuer_legacy_entity:'Asso',
  issuer:{nif:'SYNTHETIC'},billing:{nif:'SYNTHETIC'},
  totals:{total:'20.00'},lines:[{total:'20.00'}],
  verified_inscription_ids:[]};
}
function input(count){
 return {source_dump_sha256:SHA,items:Array.from({length:count},(_,i)=>({
  legacy_id:count-i,evidence:evidence()
 }))};
}
test('12 individually reviewed synthetic invoices become 10+2 sorted deterministic batches',()=>{
 const x=makeBatches(input(12),SHA);
 assert.equal(x.length,2);assert.equal(x[0].count,10);assert.equal(x[1].count,2);
 assert.equal(x[0].first_source_id,1);assert.equal(x[1].last_source_id,12);
 assert.equal(x[0].sha256.length,64);
});
test('reprocessing the same reviewed input yields exactly identical bytes and SHA',()=>{
 const x=makeBatches(input(12),SHA),y=makeBatches(input(12),SHA);
 assert.deepEqual(x,y);
});
test('duplicate historical origin or changed source SHA is refused',()=>{
 const d=input(2);d.items[1].legacy_id=d.items[0].legacy_id;
 assert.throws(()=>makeBatches(d,SHA),/DUPLICATE_HISTORICAL_SOURCE_ID/);
 assert.throws(()=>makeBatches(input(2),'b'.repeat(64)),/REVIEWED_SOURCE_SHA_MISMATCH/);
});
test('evidence cannot be synthesized from E_FACT or payment method',()=>{
 const d=input(1);delete d.items[0].evidence.emesa_abans_cobrament;
 assert.throws(()=>makeBatches(d,SHA),/BEFORE_PAYMENT_MUST_BE_EVIDENCED/);
 const x=input(1);x.items[0].evidence.fiscal_details_verified=false;
 assert.throws(()=>makeBatches(x,SHA),/MISSING_REVIEWED_FISCAL_EVIDENCE/);
});
test('unverified individual enrollment rights require explicit invoice evidence',()=>{
 const d=input(1);d.items[0].evidence.verified_inscription_ids=[99];
 assert.throws(()=>makeBatches(d,SHA),/UNVERIFIED_PERSONAL_INVOICE_BINDING/);
});
test('historical rectifications remain blocked without approved lineage',()=>{
 const d=input(1);d.items[0].source_series='R';
 assert.throws(()=>makeBatches(d,SHA),/HISTORICAL_RECTIFICATION_WITHOUT_APPROVED_LINKAGE/);
});
test('missing real line array cannot pass the evidence gate',()=>{
 const d=input(1);d.items[0].evidence.lines={total:20};
 assert.throws(()=>makeBatches(d,SHA),/MISSING_REVIEWED_INVOICE_FIELDS/);
});
test('canonical serialization is stable across object property order',()=>{
 assert.equal(jsonStable({b:2,a:{z:3,x:4}}),jsonStable({a:{x:4,z:3},b:2}));
});
test('parser does not expose an --execute or production destination option',()=>{
 assert.throws(()=>argsParser(['--execute=true']),/UNSUPPORTED_ARGUMENT/);
 assert.throws(()=>argsParser(['--input=a']),/USAGE_REVIEWED_SOURCE_SHA_INPUT_SHA_OUTPUT/);
});
