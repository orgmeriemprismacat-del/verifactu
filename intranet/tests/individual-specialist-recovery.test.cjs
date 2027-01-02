'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/baixa-curs.js'),'utf8');
const sandbox={window:{}};
vm.runInNewContext(src.replace('window.PrismaBaixa = {init};','window.PrismaBaixa = {init, specialistReady, recoveredPreparation, specialistPlan, specialistReceipt};'),sandbox);
const {specialistReady,recoveredPreparation,specialistPlan,specialistReceipt}=sandbox.window.PrismaBaixa;
const sent={expectedPaid:2000,choice:'REVIEW',reason:' Petició ',notes:'',skip:true,partial:''};
const reply={ok:true,phase:'SPECIALIST_READY',owner:'PACK',partitions:[{payer_role:'TITULAR_ACREDITAT',receipt_cents:2000,receipt_lots:1,documents:1}],ticket:'a'.repeat(64),draft:{paid:2000,refund:0,keep:0,hold:2000,choice:'REVIEW',reason:'Petició',notes:'',skip:true}};
test('lost response recovers the exact durable PACK preparation',()=>assert.equal(recoveredPreparation(reply,sent,true),true));
test('same preparation is supported for other specialist owners',()=>{
    for(const owner of ['GRUP','USOC']) assert.equal(recoveredPreparation({...reply,owner,partitions:[{...reply.partitions[0],payer_role:owner==='USOC'?'ALUMNE':'TITULAR_ACREDITAT'}]},sent,true),true);
});
test('read-only preview cannot be promoted',()=>assert.equal(recoveredPreparation({...reply,phase:'SPECIALIST_REVIEW'},sent,true),false));
test('unrelated or malformed specialist preparation cannot be confirmed',()=>{
    for(const patch of [{owner:'CURS'},{ticket:'bad'},{ok:false},{draft:undefined},{draft:{...reply.draft,hold:0}},{draft:{...reply.draft,reason:'other'}},{draft:{...reply.draft,skip:false}},{draft:{...reply.draft,paid:2100,hold:2100}}]){
        assert.equal(recoveredPreparation({...reply,...patch},sent,true),false);
    }
    assert.equal(specialistReady(reply,false),false);
});
test('ordinary preparation recovery remains available',()=>{
    for(const phase of ['PREPARING','REVIEW','READY']) assert.equal(recoveredPreparation({...reply,phase},sent,false),true);
});
test('resumed specialist confirmation has an explicit heading and validates before restoring',()=>{
    assert.match(src,/SPECIALIST_READY:'Continua la mateixa baixa especialitzada'/);
    assert.ok(src.indexOf("reply.phase==='SPECIALIST_READY' && !specialistReady")<src.indexOf('restore(reply.draft)'));
});
const unpaid={...reply,draft:{...reply.draft,paid:0,hold:0,choice:'NO_PAYMENT'},
    partitions:[{payer_role:'SENSE_COBRAMENT',receipt_cents:0,receipt_lots:0,documents:0}]};
const entity={payer_role:'ENTITAT',receipt_cents:4500,receipt_lots:2,documents:1};
const id='11111111-2222-4333-8444-555555555555';
const complete=specialist_cases=>specialistReceipt({ok:true,phase:'COMPLETE',specialist_cases});
test('unpaid without documents has no case, invoice alone requires fiscal review',()=>{
    assert.equal(specialistPlan(unpaid).cases,0);
    assert.equal(complete({UNPAID:{case_id:null,cents:0}}).cases,0);
    const fiscal={...unpaid,partitions:[{...unpaid.partitions[0],documents:1}]};
    assert.equal(specialistPlan(fiscal).cases,1);
    assert.match(complete({UNPAID:{case_id:id,cents:0}}).lines[0][1],/revisió fiscal/);
});
test('USOC entity payment never changes the WEB student amount',()=>{
    for(const source of [unpaid,reply]){
        const prepared={...source,owner:'USOC',partitions:[entity,{...source.partitions[0],payer_role:'ALUMNE'}]};
        assert.equal(specialistReady(prepared,true),true);
        assert.equal(specialistPlan(prepared).cases,source===unpaid?1:2);
        assert.match(specialistPlan(prepared).lines[0],/ENTITAT.*45,00/);
    }
    const receipt=complete({STUDENT:{case_id:null,cents:0},ENTITY:{case_id:id,cents:4500}});
    assert.equal(receipt.cases,1);
    assert.match(receipt.lines[1][1],/45,00.*reservats/);
});
test('several accredited owners, no internal references in receipt',()=>{
    const split=[700,1300].map(receipt_cents=>({...reply.partitions[0],receipt_cents}));
    assert.equal(specialistPlan({...reply,partitions:split}).cases,2);
    const receipt=complete({['OWNER-'+'a'.repeat(64)]:{case_id:id,cents:700}});
    assert.doesNotMatch(JSON.stringify(receipt),/OWNER|11111111/);
});
test('incomplete or inconsistent plan cannot enable confirmation or recovery',()=>{
    for(const partitions of [null,[],[null],[entity],[{...reply.partitions[0],receipt_lots:0}],
        [{...reply.partitions[0],receipt_cents:1999}],[{...reply.partitions[0],documents:-1}]]){
        assert.equal(recoveredPreparation({...reply,partitions},sent,true),false);
    }
    assert.equal(specialistReady({...reply,owner:'USOC',partitions:[entity]},true),false);
    assert.equal(complete({STUDENT:{case_id:null,cents:1}}),null);
    assert.equal(complete({STUDENT:{case_id:id,cents:1},ENTITY:{case_id:id,cents:20}}),null);
});
