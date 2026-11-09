'use strict';

// Executes the actual Secretary page inline JavaScript under a synthetic DOM.
// No external HTTP, cookies, SQL, mail, uploaded documents or real identities.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {createHash, webcrypto} = require('node:crypto');
const html = fs.readFileSync(path.join(__dirname,'..','app','pages','validar-descomptes-sensibles.php'),'utf8');
const match = html.match(/<script\s+nonce="[^"]*">([\s\S]*?)<\/script>/i);
if (!match) throw new Error('UC020b Secretary inline script missing');
const CASE = '22222222-2222-4222-8222-222222222222';
const proof = Buffer.from('%PDF-1.4 SYNTHETIC UC020B');
const sha = createHash('sha256').update(proof).digest('hex');
let pass=0;
function ok(condition,label) {
    assert.ok(condition,label);++pass;process.stdout.write('[PASS] '+label+'\n');
}
function browser(caseReply = null) {
    const elements=Object.create(null),listeners=new Map(),calls=[];
    for (const id of ['evidence','validation','status','resolve','proof','operationUuid',
        'subjectParty','documentaryType','requestCase','download','reviewed','decision','preview','submit']) {
        elements[id]={value:'',checked:false,disabled:false,textContent:'',files:[],
            addEventListener(event,handler){listeners.set(id+':'+event,handler);}};
    }
    elements.evidence.elements={csrfToken:{value:'a'.repeat(64)}};
    elements.validation.value=CASE;
    elements.operationUuid.value='11111111-1111-4111-8111-111111111111';
    elements.subjectParty.value='INSCRIPCIO:712';
    elements.documentaryType.value='8';
    elements.decision.value='APPROVED';
    elements.reviewed.disabled=true;
    elements.resolve.disabled=true;
    elements.download.disabled=true;
    let downloaded=0,attempted=0,submitted=0,requested=0;
    const fetch=async(url,opts)=>{
        assert.equal(opts.method,'POST');
        assert.equal(opts.credentials,'same-origin');
        assert.equal(opts.redirect,'error');
        if(String(url).endsWith('requestSensitiveDiscountCase.php')) {
            ++requested;
            if(caseReply!==null)return {ok:true,status:200,json:async()=>caseReply};
            throw new Error('Case creation must not run in this test');
        }
        const action=opts.body.get('action');
        if(action==='preview')return {ok:true,status:200,json:async()=>({
            ok:true,uuid_validation:CASE,content_hash:sha,mime_type:'application/pdf',size_bytes:proof.length
        })};
        if(action==='download')return {ok:true,status:200,
            headers:{get:k=>k==='Content-Type'?'application/pdf':k==='X-UC020B-Content-SHA256'?sha:null},
            arrayBuffer:async()=>Uint8Array.from(proof).buffer};
        if(action==='submit'){++submitted;throw new Error('Unexpected document submission');}
        if(action==='resolve'){
            calls.push({id:opts.body.get('request_id'),decision:opts.body.get('decision'),
                uuid:opts.body.get('uuid_validation'),hash:opts.body.get('content_hash')});
            ++attempted;
            return attempted===1
                ?{ok:false,status:409,json:async()=>({ok:false,status:'REVIEW_REQUIRED'})}
                :{ok:true,status:200,json:async()=>({ok:true,status:opts.body.get('decision'),projection_status:'PENDING_PROJECTION'})};
        }
        throw new Error('Unexpected action '+action);
    };
    const document={
        getElementById:id=>{if(!elements[id])throw new Error('Unknown stub '+id);return elements[id];},
        body:{appendChild(){}},
        createElement:()=>({click(){++downloaded;},remove(){},href:'',download:''})
    };
    vm.runInNewContext(match[1],{
        document,fetch,Blob,FormData,Uint8Array,crypto:webcrypto,
        URL:{createObjectURL:()=> 'blob:synthetic',revokeObjectURL(){}},
        setTimeout:fn=>fn()
    },{filename:'UC020b-secretaria-inline.js',timeout:3000});
    async function fire(id,event='click') {
        const handler=listeners.get(id+':'+event);
        assert.equal(typeof handler,'function','No listener '+id+':'+event);
        handler();
        // The real page disables preview+submit while any asynchronous action
        // (including WebCrypto SHA-256) is pending. Avoid fixed timer races.
        for(let i=0;i<200;i++) {
            if(!elements.preview.disabled && !elements.submit.disabled
                && (id!=='requestCase' || !elements.requestCase.disabled))return;
            await new Promise(resolve=>setTimeout(resolve,10));
        }
        throw new Error('Synthetic Secretary event did not finish: '+id);
    }
    async function review(){
        await fire('preview');await fire('download');
        elements.reviewed.checked=true;await fire('reviewed','change');
    }
    return {elements,calls,fire,review,downloads:()=>downloaded,
        submissions:()=>submitted,newCases:()=>requested};
}
(async()=>{
    const a=browser();await a.review();
    ok(a.downloads()===1,'first synthetic document downloaded');
    ok(!a.elements.resolve.disabled,'reviewer can attempt first decision');
    await a.fire('resolve');
    ok(a.calls.length===1&&a.calls[0].decision==='APPROVED','first APPROVED sent once');
    const id=a.calls[0].id;
    ok(/^[0-9a-f-]{36}$/i.test(id),'request id has UUID shape');
    ok(a.elements.status.textContent.includes('Cal revisar'),'uncertain response visible');
    await a.review();await a.fire('resolve');
    ok(a.calls.length===2&&a.calls[1].id===id,'same case and decision retry preserves id');
    ok(a.calls[1].uuid===CASE&&a.calls[1].hash===sha,'retry preserves case and verified proof');
    ok(a.elements.status.textContent.includes('Decisió registrada'),'second verified response succeeds');
    const b=browser();await b.review();await b.fire('resolve');
    const original=b.calls[0].id;
    b.elements.decision.value='REJECTED';await b.fire('decision','change');
    ok(!b.elements.reviewed.checked&&b.elements.resolve.disabled,'changing decision cancels checkbox review');
    b.elements.reviewed.checked=true;await b.fire('reviewed','change');await b.fire('resolve');
    ok(b.calls.length===1&&b.calls[0].id===original,'contradictory retry cannot reach SIF');
    ok(b.elements.status.textContent.includes('decisió anterior'),'contradiction requires reconciliation');
    await b.fire('proof','change');await b.fire('submit');
    ok(b.submissions()===0,'new document blocked after uncertain resolution');
    await b.fire('requestCase');
    ok(b.newCases()===0,'no new case after an uncertain resolution');
    b.elements.validation.value='44444444-4444-4444-8444-444444444444';
    await b.fire('validation','input');
    ok(b.elements.status.textContent.includes('decisió anterior'),'changing case after uncertainty requires reconciliation');
    b.elements.validation.value=CASE;
    await b.fire('validation','input');
    b.elements.decision.value='APPROVED';
    await b.fire('decision','change');
    await b.review();await b.fire('resolve');
    ok(b.calls.length===2 && b.calls[1].id===original,'switching back to original case preserves first business request id');
    ok(b.calls[1].decision==='APPROVED','after reconciliation only original intended decision can retry');
    const c=browser();c.elements.decision.value='REJECTED';await c.fire('decision','change');await c.review();await c.fire('resolve');
    ok(c.calls.length===1&&c.calls[0].decision==='REJECTED','decision can change BEFORE initial request');
    ok(c.calls[0].hash===sha,'first rejection binds evidence digest');
    const caseReply={ok:true,result:{uuid_validation:CASE,status:'PENDING',
        idempotency_reused:false,payment_enabled:false,commercial_applied:false}};
    const d=browser(caseReply);await d.fire('requestCase');
    ok(d.newCases()===1&&d.elements.validation.value===CASE,'properly bound pending case confirmed once');
    ok(d.elements.status.textContent.includes('Sol·licitud pendent registrada'),'verified case result shown without payment');
    const wrongUuid=browser({ok:true,result:{...caseReply.result,uuid_validation:'not-a-uuid'}});
    await wrongUuid.fire('requestCase');
    ok(wrongUuid.elements.status.textContent.includes('No s’ha autoritzat'),'malformed case UUID cannot be displayed as confirmed');
    const wrongReplay=browser({ok:true,result:{...caseReply.result,idempotency_reused:'true'}});
    await wrongReplay.fire('requestCase');
    ok(wrongReplay.elements.status.textContent.includes('No s’ha autoritzat'),'string idempotency proof cannot confirm case intake');
    process.stdout.write('UC020b Secretary inline JS: '+pass+' PASS / 0 FAIL\n');
})().catch(error=>{process.stderr.write('UC020b Secretary inline JS FAIL: '+error.stack+'\n');process.exitCode=1;});
