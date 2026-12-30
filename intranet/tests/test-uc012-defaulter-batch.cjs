'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const batch=require('../public/js/uc012-defaulter-batch.js');
const category='DEFAULTER_ENTITY',fp='a'.repeat(64);
const selection=[{id:1,category},{id:2,category},{id:3,category}];
const uuid=n=>String(n).padStart(8,'0')+'-1111-4111-8111-111111111111';
const preview=(row,allowed=true)=>({ok:true,status:'PREVIEW',id:Number(row.id),category:row.category,fingerprint:fp,can_prepare:allowed,reason:allowed?'REPEAT_WINDOW_REACHED':'EXTENSION_UNVERIFIED'});
const queue=row=>({ok:true,status:'QUEUED',case:{source_type:'LEGACY_INSCRIPTION',source_id:row.id,state:'OPEN',uuid_case:uuid(10)},
    event:{uuid_case:uuid(10),stage:'DEFAULTER',result:'REQUESTED',uuid_event:uuid(20)},
    notification:{status:'PENDING',uuid_notification:uuid(Number(row.id))}});
test('selection per page is frozen, normalized and capped; reject duplicates and category mixing',()=>{
    const r=[{...selection[0]},{...selection[1]}];
    const frozen=batch.selection(r);
    r[0].id=4;r.push(selection[2]);
    assert.deepEqual(frozen.map(x=>x.id),['1','2']);
    assert.throws(()=>batch.selection([selection[0],{...selection[0],id:'1'}]));
    assert.throws(()=>batch.selection([selection[0],{...selection[1],category:'DEFAULTER_STUDENT_CERT'}]));
    assert.equal(batch.selection(Array.from({length:100},(_,i)=>({id:i+1,category}))).length,100);
    assert.throws(()=>batch.selection(Array.from({length:101},(_,i)=>({id:i+1,category}))));
    for (const cat of [category,'DEFAULTER_STUDENT_NO_CERT','DEFAULTER_STUDENT_CERT']) assert.equal(batch.selection([{id:1,category:cat}])[0].category,cat);
});
test('verify uses read-only preview; veto and wrong identity are explicit',async()=>{
    const seen=[];
    const result=await batch.verify(selection,async row=>{
        seen.push(row); assert.equal(row.action,'preview');assert.equal(Object.keys(row).length,3);
        if(row.id==='3') return {...preview(row),id:999};
        return preview(row,row.id==='1');
    });
    assert.equal(seen.length,3);
    assert.deepEqual(result.summary.confirmed,['1']);
    assert.deepEqual(result.summary.rejected,['2']);
    assert.deepEqual(result.summary.ambiguous,['3']);
    assert.equal(result.results[1].reason,'EXTENSION_UNVERIFIED');
});
test('prepare only verified eligible rows and exact frozen fingerprints; no automatic retry',async()=>{
    const verified=await batch.verify(selection,async row=>preview(row,row.id!=='2'));
    const seen=[],snapshots=[];
    const result=await batch.prepare(verified.results,async row=>{
        seen.push(row);
        assert.equal(row.action,'prepare');
        assert.equal(row.confirmed,true);
        assert.equal(row.fingerprint,fp);
        if(row.id==='3') throw Error('timeout after possible commit');
        return queue(row);
    },(item,snap)=>snapshots.push(snap));
    assert.deepEqual(seen.map(x=>x.id),['1','3']);
    assert.equal(snapshots[0].allConfirmed,false);
    assert.deepEqual(result.summary.confirmed,['1']);
    assert.deepEqual(result.summary.ambiguous,['3']);
    assert.equal(result.results[0].uuid,uuid(1));
});
test('queue classification requires matching case, event and pending durable notification',()=>{
    const row={id:'1',category},q=queue(row);
    assert.equal(batch.queued(q,row),true);
    for(const bad of [
        {...q,case:{...q.case,source_id:'2'}},
        {...q,case:{...q.case,state:'CLOSED'}},
        {...q,event:{...q.event,stage:'FINAL'}},
        {...q,event:{...q.event,uuid_case:uuid(11)}},
        {...q,event:{...q.event,result:'APPLIED'}},
        {...q,notification:{...q.notification,status:'SENT'}},
        {...q,notification:{status:'PENDING',uuid_notification:'bad'}},
        {ok:true,status:'QUEUED'}
    ]) assert.equal(batch.queued(bad,row),false);
});
test('NOT_QUEUED vs unconfirmed transport and malformed success',async()=>{
    const v=await batch.verify(selection,async row=>preview(row));
    const r=await batch.prepare(v.results,async row=>row.id==='1'?{ok:true,status:'NOT_QUEUED'}:
        row.id==='2'?{ok:true,status:'QUEUED'}:queue(row));
    assert.deepEqual(r.summary.rejected,['1']);
    assert.deepEqual(r.summary.ambiguous,['2']);
    assert.deepEqual(r.summary.confirmed,['3']);
});
test('QA delivery never calls ambiguous/rejected preparations and does not infer actual mail',async()=>{
    const v=await batch.verify(selection,async row=>preview(row,row.id!=='3'));
    const p=await batch.prepare(v.results,async row=>queue(row));
    const seen=[];
    const delivered=await batch.deliver([...p.results,{id:'3',category,reason:'UNCONFIRMED',state:'ambiguous'}],async row=>{
        seen.push(row);assert.deepEqual(row,{action:'deliver',uuid_notification:row.uuid_notification,mode:'send_qa',confirmed:true});
        return row.uuid_notification===uuid(1)?{ok:true,uuid_notification:uuid(1),status:'QA_ACCEPTED_PROJECTED',copy_status:'COPY_SENDING'}:
            {ok:true,uuid_notification:uuid(2),status:'ACCEPTED_UNPROJECTED_REVIEW'};
    });
    assert.deepEqual(seen.map(x=>x.uuid_notification),[uuid(1),uuid(2)]);
    assert.deepEqual(delivered.summary.confirmed,['1']);
    assert.deepEqual(delivered.summary.ambiguous,['2']);
    assert.equal(delivered.results[0].copy_status,'COPY_SENDING');
});
test('foreign UUID, SENT without explicit projection, and duplicate UUID never confirm new QA',async()=>{
    const rows=[{id:'1',category,state:'confirmed',reason:'QUEUED',uuid:uuid(1)},{id:'2',category,state:'confirmed',reason:'QUEUED',uuid:uuid(2)}];
    const r=await batch.deliver(rows,async row=>row.uuid_notification===uuid(1)?
        {ok:true,uuid_notification:uuid(99),status:'QA_ACCEPTED_PROJECTED'}:{ok:true,uuid_notification:uuid(2),status:'SENT'});
    assert.deepEqual(r.summary.ambiguous,['1','2']);
    await assert.rejects(()=>batch.deliver([rows[0],{...rows[1],uuid:uuid(1)}],async()=>{throw Error('must not dispatch')}));
});

test('resume pending durable queue after refresh without preparing another notice',async()=>{
    const checked=await batch.verify(selection,async row=>row.id==='1'?{...preview(row,false),
        reason:'NOTICE_PENDING_REVIEW',case_state:'OPEN',notification:{status:'PENDING',uuid:uuid(1)}}:
        preview(row,row.id==='2'));
    assert.equal(checked.results[0].reason,'EXISTING_PENDING');
    const p=await batch.prepare(checked.results,async row=>{assert.equal(row.id,'2');return queue(row);});
    const result=await batch.deliver([checked.results[0],...p.results],async req=>({ok:true,
        uuid_notification:req.uuid_notification,status:'QA_ACCEPTED_PROJECTED'}));
    assert.deepEqual(result.summary.confirmed,['1','2']);
});

test('unavailable preview stops the remaining read requests and cannot authorize preparation',async()=>{
    let calls=0;
    const result=await batch.verify(selection,async req=>{
        assert.equal(req.action,'preview'); calls++;
        const error=Error('No disponible');error.code='SERVICE_UNAVAILABLE';throw error;
    });
    assert.equal(calls,1);
    assert.deepEqual(result.results.map(row=>row.reason),['SERVICE_UNAVAILABLE','SERVICE_UNAVAILABLE','SERVICE_UNAVAILABLE']);
    assert.equal(result.summary.confirmed.length,0);
    await assert.rejects(()=>batch.prepare(result.results,async()=>{throw Error('must not dispatch')}));
});

test('a complete 100-record page verifies and prepares each selected ID without delivery',async()=>{
    const full=Array.from({length:100},(_,i)=>({id:i+1,category}));
    let previews=0,preparations=0;
    const verified=await batch.verify(full,async req=>{
        assert.equal(req.action,'preview');previews++;return preview(req);
    });
    const result=await batch.prepare(verified.results,async req=>{
        assert.equal(req.action,'prepare');assert.equal(req.confirmed,true);preparations++;return queue(req);
    });
    assert.equal(previews,100);assert.equal(preparations,100);assert.equal(result.summary.confirmed.length,100);
});

test('403 preserves safe PAY stage and reference; stops remaining previews',async()=>{
    let calls=0;
    const result=await batch.verify(selection,async()=>{
        calls++;
        const error=Error('No autoritzat');
        Object.assign(error,{code:'ACCESS_DENIED',http:403,stage:'FAC028_ACL',reference:'0123456789abcdef'});
        throw error;
    });
    assert.equal(calls,1);
    assert.deepEqual(result.results.map(r=>r.reason),['ACCESS_DENIED','ACCESS_DENIED','ACCESS_DENIED']);
    assert.equal(result.results[0].stage,'FAC028_ACL');
    assert.equal(result.results[0].reference,'0123456789abcdef');
    assert.match(batch.diagnosticText(result.results[0]),/Permisos actuals.*HTTP 403.*0123456789abcdef/);
    assert.equal(batch.diagnosticText({stage:'SELECT password',reference:'private email',http:200}),'');
    assert.equal(result.summary.confirmed.length,0);
});
