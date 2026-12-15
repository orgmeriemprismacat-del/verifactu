'use strict';
const assert = require('node:assert/strict');
const createClosingCommunicationBatch = require('../public/js/comunicat-tancament-curs-batch.js');

async function runTests(createClosingCommunicationBatch, assert) {
    let count = 0;
    const eq = (a,b,msg) => {assert(JSON.stringify(a) === JSON.stringify(b), msg); count++;};
    const reject = async (p, message) => {
        let reason;
        try { await p; } catch (e) { reason = e.message; }
        eq(reason,message,message);
    };
    const a = {idCurs:'C1',aula:'A'}, b = {idCurs:'C2',aula:'B'}, c = {idCurs:'C3',aula:'A'};
    const reply = (item,status) => ({...item,status});
    const pending = [];
    let finished = false;
    const controller = createClosingCommunicationBatch(item => new Promise(resolve => pending.push({item,resolve})));
    const mutable = [{...a},{...b},{...c}];
    const promise = controller.run(mutable).then(result => {finished=true;return result;});
    mutable[1].idCurs='CHANGED';
    eq(pending.map(x=>x.item),[a],'first call only');
    eq(controller.running,true,'busy during first call');
    await reject(controller.run([a]),'LOT_ALREADY_STARTED');
    pending[0].resolve(reply(a,'FAILED_NO_EFFECT'));
    await Promise.resolve();
    eq(pending.map(x=>x.item),[a,b],'continues after definite failure; selection snapshot');
    eq(finished,false,'no premature result');
    pending[1].resolve(reply(b,'FAILED_NO_EFFECT'));
    await Promise.resolve();
    eq(pending.map(x=>x.item),[a,b,c],'third call after second');
    eq(finished,false,'no result before last settles');
    pending[2].resolve(reply(c,'PUBLISHED'));
    const mixed = await promise;
    eq([mixed.selected,mixed.published,mixed.failed,mixed.unknown,mixed.notAttempted,mixed.allConfirmed],[3,1,2,0,0,false],'global mixed counts');
    eq(mixed.results.map(x=>x.status),['FAILED_NO_EFFECT','FAILED_NO_EFFECT','PUBLISHED'],'retains all failures');
    eq(controller.running,false,'busy released');
    await reject(controller.run([a]),'LOT_ALREADY_STARTED');
    const all = await createClosingCommunicationBatch(item=>reply(item,item.idCurs==='C1'?'PUBLISHED':'ALREADY_PUBLISHED')).run([a,b]);
    eq([all.published,all.alreadyPublished,all.allConfirmed],[1,1,true],'already published separately');
    for (const send of [
        ()=>Promise.reject(new Error('timeout')),
        ()=>'<html>ok</html>',
        ()=>({idCurs:'WRONG',aula:'A',status:'PUBLISHED'}),
        item=>reply(item,'OK')
    ]) {
        let calls=0;
        const result = await createClosingCommunicationBatch(item=>{calls++;return send(item);}).run([a,b,c]);
        eq(calls,1,'no following writes after ambiguous result');
        eq([result.unknown,result.notAttempted,result.allConfirmed],[1,2,false],'ambiguous and untouched distinct');
        eq(result.results.map(x=>x.status),['UNKNOWN','NOT_ATTEMPTED','NOT_ATTEMPTED'],'per-item reconciliation');
    }
    const last = await createClosingCommunicationBatch(item=>item.idCurs==='C2'?Promise.reject(new Error('HTTP 500')):reply(item,'PUBLISHED')).run([a,b]);
    eq([last.published,last.unknown,last.notAttempted,last.allConfirmed],[1,1,0,false],'last rejection is not success');
    let invalidCalls=0;
    const invalid = createClosingCommunicationBatch(()=>{invalidCalls++;});
    await reject(invalid.run([]),'EMPTY_SELECTION');
    await reject(invalid.run([a,a]),'DUPLICATE_SELECTION');
    await reject(invalid.run([{idCurs:'',aula:'A'}]),'INVALID_SELECTION');
    eq(invalidCalls,0,'invalid inputs never write');
    eq(invalid.used,false,'invalid selection does not consume controller');
    return count;
}

runTests(createClosingCommunicationBatch, (ok,msg)=>assert.ok(ok,msg)).then(count=>console.log('PASS '+count+' assertions (no network)')).catch(error=>{console.error(error);process.exitCode=1;});
