'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/baixa-curs.js'),'utf8');
const sandbox={window:{}};
vm.runInNewContext(src.replace('window.PrismaBaixa = {init};','window.PrismaBaixa = {init, specialistReady, recoveredPreparation};'),sandbox);
const {specialistReady,recoveredPreparation}=sandbox.window.PrismaBaixa;
const sent={expectedPaid:2000,choice:'REVIEW',reason:' Petició ',notes:'',skip:true,partial:''};
const reply={ok:true,phase:'SPECIALIST_READY',owner:'PACK',ticket:'a'.repeat(64),draft:{paid:2000,refund:0,keep:0,hold:2000,choice:'REVIEW',reason:'Petició',notes:'',skip:true}};
test('lost response recovers the exact durable PACK preparation',()=>assert.equal(recoveredPreparation(reply,sent,true),true));
test('same preparation is supported for other specialist owners',()=>{
    for(const owner of ['GRUP','USOC']) assert.equal(recoveredPreparation({...reply,owner},sent,true),true);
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
    assert.match(src,/SPECIALIST_READY:'Continua la mateixa baixa i obre expedients'/);
    assert.ok(src.indexOf("reply.phase==='SPECIALIST_READY' && !specialistReady")<src.indexOf('restore(reply.draft)'));
});
