#!/usr/bin/env node
'use strict';

// Real management UI, deterministic DOM/fetch doubles. No browser session,
// database, credentials or network. Optional DTOs come from the real SIF service.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(path.join(__dirname,'..','js','sif-auditor-grants.js'),'utf8');
const grantId='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',invoice='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',eventId='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
const big='9007199254740993';let passed=0;
const check=(ok,message)=>{assert.ok(ok,message);++passed;};
const flush=async()=>{for(let i=0;i<8;i++)await new Promise(resolve=>setImmediate(resolve));};
const copy=x=>JSON.parse(JSON.stringify(x));
function grant(){return {grant_id:grantId,version:big,beneficiary_actor_id:'auditor-account',granted_by:'Manager',invoice_uuids:[invoice],can_export:false,
    valid_from:'2026-10-28T10:00:00Z',valid_until:'2026-10-28T11:00:00Z',status:'ACTIVE',reason:'Audit',created_at:'2026-10-28T09:00:00.000000Z',
    revoked_at:null,revoked_by:null,revoke_reason:null};}
function data(operation){
    const base={contract_version:'uc035.grant.v1',operation,audit_event_uuid:eventId};
    if(operation==='create')return {...base,grant:grant(),token:'A'.repeat(43)};
    if(operation==='list')return {...base,grants:[grant()],page:{has_more:false,next_after_grant_id:null,limit:25}};
    if(operation==='revoke')return {...base,changed:true,grant:{...grant(),status:'REVOKED',revoked_at:'2026-10-28T10:30:00.000000Z',revoked_by:'Manager',revoke_reason:'End of audit'}};
    if(operation==='activity')return {...base,grant_id:grantId,events:[{event_id:big,uuid_event:eventId,request_id:eventId,
        actor_id:'<script>actor</script>',actor_role:'AUDITOR',action:'VIEW_FISCAL_HISTORY',result:'READ',resource_type:'FISCAL_HISTORY',resource_id:invoice,
        read_selection:{record_ids:[big],invoice_uuids:[invoice]},occurred_at:'2026-10-28 10:20:00.000000'}],
        page:{has_more:false,next_after_event_id:null,limit:25,consistency:'APPEND_ONLY_LIVE_JOURNAL',timezone:'STORED_DATETIME_NO_OFFSET'}};
}
function harness(){
    const elements=new Map(),requests=[],timers=new Map(),windowEvents={};let timer=0;
    const el=id=>{
        if(!elements.has(id))elements.set(id,{id,dataset:{csrf:'purpose-csrf'},listeners:{},attributes:{},value:id==='uc035-grant-limit'?'25':'',
            checked:false,disabled:false,hidden:true,innerHTML:'',textContent:'',
            addEventListener(type,callback){this.listeners[type]=callback;},setAttribute(k,v){this.attributes[k]=v;},removeAttribute(k){delete this.attributes[k];},focus(){this.focused=true;},contains(){return true;}});
        return elements.get(id);
    };
    vm.runInNewContext(source,{document:{getElementById:el},window:{addEventListener(type,callback){windowEvents[type]=callback;}},AbortController,
        fetch:(url,options)=>new Promise((resolve,reject)=>requests.push({url,options,resolve,reject})),
        setTimeout(callback,delay){timers.set(++timer,{callback,delay});return timer;},clearTimeout(id){timers.delete(id);}},
        {timeout:500,filename:'sif-auditor-grants.js'});
    const submit=action=>el('uc035-grant-'+action+'-form').listeners.submit({preventDefault(){}});
    const respond=(index,value,code=200)=>requests[index].resolve({ok:code===200,status:code,json:async()=>({ok:code===200,data:value})});
    const click=index=>el('uc035-grant-result').listeners.click({target:{closest(){return {dataset:{grantCommand:String(index)}};}}});
    const close=()=>el('uc035-grant-close').listeners.click();
    return {el,requests,timers,windowEvents,submit,respond,click,close};
}
function fill(h,g=grant()){
    h.el('uc035-grant-beneficiary').value=g.beneficiary_actor_id;h.el('uc035-grant-invoices').value=g.invoice_uuids.join('\n');
    h.el('uc035-grant-from').value=g.valid_from.slice(0,-1);h.el('uc035-grant-until').value=g.valid_until.slice(0,-1);
    h.el('uc035-grant-export').checked=g.can_export;h.el('uc035-grant-reason').value=g.reason;
}
const html=h=>h.el('uc035-grant-result').innerHTML;
async function list(h,value=data('list')){h.submit('list');h.respond(0,value);await flush();}

async function main(){
    {
        const h=harness();check(h.requests.length===0,'No management command is sent by page initialization');fill(h);h.submit('create');
        const request=h.requests[0],query=JSON.parse(request.options.body);
        check(request.url==='/ajax/sif/sifFiscalAuditGrant.php'&&request.options.method==='POST'&&request.options.credentials==='same-origin'
            &&request.options.headers['X-CSRF-Token']==='purpose-csrf','Management uses its fixed same-origin purpose-CSRF bridge');
        check(query.action==='create'&&query.valid_from==='2026-10-28T10:00:00Z'&&query.valid_until==='2026-10-28T11:00:00Z','UTC literal inputs do not convert to the workstation timezone');
        check(!Object.hasOwn(query,'beneficiary_identity')&&!Object.hasOwn(query,'roles')&&!Object.hasOwn(query,'actor_id'),'Browser cannot generate account attestation or operator roles');
        check(h.el('uc035-grant-create').disabled,'Create is disabled while a response is outstanding');h.submit('create');check(h.requests.length===1,'Repeated submit never duplicates an outstanding creation');
        h.respond(0,data('create'));await flush();
        check(!h.el('uc035-grant-secret-panel').hidden&&h.el('uc035-grant-secret').value==='A'.repeat(43),'Secret is shown once in its dedicated readonly field');
        check(!html(h).includes('A'.repeat(43))&&h.el('uc035-grant-created-id').value===grantId,'Grant resource and secret are separate; token never interpolated into HTML');
        h.el('uc035-grant-secret-close').listeners.click();check(h.el('uc035-grant-secret-panel').hidden&&h.el('uc035-grant-secret').value==='','Closing the secret clears its DOM value');
    }
    {
        const h=harness();fill(h);h.submit('create');h.respond(0,data('create'));await flush();h.submit('list');
        check(h.el('uc035-grant-secret').value===''&&h.el('uc035-grant-created-id').value==='','Changing the management query clears the one-time secret immediately');
    }
    for(const [field,value] of [['uc035-grant-beneficiary',''],['uc035-grant-invoices',invoice+'\n'+invoice],['uc035-grant-from','2026-02-30T10:00:00'],
        ['uc035-grant-until','2026-10-28T09:59:59'],['uc035-grant-reason','bad\nreason']]){
        const h=harness();fill(h);h.el(field).value=value;h.submit('create');await flush();
        check(!h.requests.length&&h.el(field).attributes['aria-invalid']==='true'&&h.el(field).focused,'Invalid create field is associated/focused: '+field);
    }
    {
        const h=harness();fill(h);h.submit('create');h.close();
        h.respond(0,data('create'));await flush();
        check(h.el('uc035-grant-secret').value===''&&h.el('uc035-grant-result').hidden,'A late creation response never reveals a secret after close');
        check(h.el('uc035-grant-create').disabled&&h.el('uc035-grant-status').textContent.includes('consulta la llista'),'Canceled creation requires reviewing the list before another create');
        h.submit('create');check(h.requests.length===1,'There is no blind retry after an uncertain creation');
        h.submit('list');h.respond(1,data('list'));await flush();check(!h.el('uc035-grant-create').disabled,'Successful list review restores the explicit create form');
    }
    {
        const h=harness();fill(h);h.submit('create');h.requests[0].reject(new Error('PRIVATE_TRANSPORT_SECRET'));await flush();
        check(h.el('uc035-grant-create').disabled&&h.el('uc035-grant-error').textContent.includes('secret no es pot recuperar'),'Lost response explains list/revoke recovery');
        check(!h.el('uc035-grant-error').textContent.includes('PRIVATE_TRANSPORT_SECRET'),'Raw transport details do not enter the UI');
    }
    {
        const h=harness();fill(h);h.submit('create');const timer=[...h.timers.values()][0];timer.callback();
        check(h.requests[0].options.signal.aborted&&timer.delay===30000,'Management timeout is bounded and uses AbortController');
        h.requests[0].reject(new Error('AbortError'));await flush();check(h.el('uc035-grant-create').disabled,'Timeout does not automatically retry a potentially committed create');
    }
    {
        const h=harness();await list(h);
        check(html(h).includes(big)&&html(h).includes('No autoritzada'),'Exact grant version and separate export permission render');
        h.click(1);check(!h.el('uc035-grant-revoke-panel').hidden&&h.el('uc035-grant-revoke-description').textContent.includes(big),'Revocation is prepared with the current exact version');
        h.el('uc035-grant-revoke-reason').value='';h.submit('revoke');check(h.requests.length===1&&!h.el('uc035-grant-revoke-panel').hidden,'Invalid reason preserves prepared revocation for correction');
        h.el('uc035-grant-revoke-reason').value='End of audit';h.submit('revoke');
        check(JSON.parse(h.requests[1].options.body).expected_version===big,'Revocation sends the exact reviewed version and explicit reason');
        h.respond(1,data('revoke'));await flush();check(html(h).includes('REVOKED')&&html(h).includes('End of audit'),'Confirmed revocation and attribution render');
    }
    {
        const h=harness();await list(h);h.click(0);h.respond(1,data('activity'));await flush();
        check(html(h).includes('VIEW_FISCAL_HISTORY')&&html(h).includes(big)&&html(h).includes(invoice),'Activity attributes exact event/resource IDs and selected invoices');
        check(html(h).includes('&lt;script&gt;actor&lt;/script&gt;')&&!html(h).includes('<script>actor'),'Activity actor text is escaped');
        check(html(h).includes('sense offset')&&html(h).includes('denegada no acredita'),'Activity explains live journal time and denial semantics');
    }
    {
        const h=harness();const value=data('list');value.page.has_more=true;value.page.next_after_grant_id=grantId;await list(h,value);h.click(2);
        check(JSON.parse(h.requests[1].options.body).after_grant_id===grantId,'Grant list uses server page continuation');
    }
    {
        const h=harness();await list(h);h.click(0);const value=data('activity');value.page.has_more=true;value.page.next_after_event_id=big;
        h.respond(1,value);await flush();h.click(0);check(JSON.parse(h.requests[2].options.body).after_event_id===big,'Activity page cursor remains exact beyond JavaScript safe integers');
    }
    {
        const h=harness();await list(h);h.click(0);h.submit('list');h.respond(2,{...data('list'),grants:[]});await flush();h.respond(1,data('activity'));await flush();
        check(html(h).includes('No hi ha concessions')&&!html(h).includes('VIEW_FISCAL_HISTORY'),'Older activity response cannot replace a newer list');
    }
    for(const variant of ['noncanonical_token','wrong_beneficiary','unexpected_secret','numeric_version','wrong_operation']){
        const h=harness();fill(h);h.submit('create');const value=data('create');
        if(variant==='noncanonical_token')value.token='A'.repeat(42)+'B';
        if(variant==='wrong_beneficiary')value.grant.beneficiary_actor_id='another-account';
        if(variant==='unexpected_secret')value.token_hash='forbidden';
        if(variant==='numeric_version')value.grant.version=Number(big);
        if(variant==='wrong_operation')value.operation='list';
        h.respond(0,value);await flush();check(h.el('uc035-grant-secret').value===''&&!h.el('uc035-grant-error').hidden,'Malformed management DTO never exposes a secret: '+variant);
    }
    {
        const h=harness();fill(h);h.submit('create');h.respond(0,data('create'));await flush();h.windowEvents.pagehide();
        check(h.el('uc035-grant-secret').value===''&&h.el('uc035-grant-secret-panel').hidden,'Page hide erases the one-time secret and invalidates async work');
    }
    for(const code of [401,403,404,409,422,503]){
        const h=harness();h.submit('list');h.respond(0,null,code);await flush();check(!h.el('uc035-grant-error').hidden&&h.el('uc035-grant-result').hidden,'Management HTTP failure has no stale result: '+code);
    }
    if(process.argv[2]){
        const fixtures=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
        for(const [name,value]of Object.entries(fixtures)){
            const h=harness();
            if(name==='create'){fill(h,value.grant);h.submit('create');h.respond(0,value);}
            else if(name==='list'){h.el('uc035-grant-limit').value=String(value.page.limit);h.submit('list');h.respond(0,value);}
            else if(name==='activity'){await list(h,fixtures.list);h.click(0);h.respond(1,value);}
            else if(name==='revoke'){await list(h,fixtures.list);h.click(1);h.el('uc035-grant-revoke-reason').value=value.grant.revoke_reason;h.submit('revoke');h.respond(1,value);}
            await flush();check(!h.el('uc035-grant-result').hidden&&h.el('uc035-grant-error').hidden,'Real SIF lifecycle DTO renders: '+name);
        }
    }
    console.log(`UC-035 grant management UI: ${passed} PASS / 0 FAIL; real JS, synthetic DOM/fetch, no browser/network`);
}
main().catch(error=>{console.error('[FAIL] '+error.message);process.exitCode=1;});
