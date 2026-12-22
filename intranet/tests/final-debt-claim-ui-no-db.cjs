'use strict';
// Exercise the actual FAC027 UI with an in-memory DOM and mocked signed AJAX
// responses. No network, PHP, SMTP, SIF or campus connection.
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.resolve(__dirname,'../public/js/facturacio-reclamacio-final.js'),'utf8');
class Element {
    constructor(tag){this.tag=tag;this.children=[];this.handlers={};this.dataset={};this.disabled=false;this.checked=false;this.elements=[];this.value='';this.textContent='';}
    append(...items){this.children.push(...items);}
    replaceChildren(...items){this.children=items;}
    setAttribute(name,value){this[name]=value;}
    addEventListener(name,fn){this.handlers[name]=fn;}
    async click(){return this.handlers.click?.();}
    querySelectorAll(selector){
        const tag=selector.split('[')[0];
        return this.children.flatMap(e=>[...(e.tag===tag?[e]:[]),...e.querySelectorAll(selector)]);
    }
    get text(){return [this.textContent,...this.children.map(e=>e.text)].join(' ');}
}
const uuid='00000000-0000-4000-8000-000000000001';
const row={id:'27',type:'G',entity:false,year:'2026',month:'11',course:'C',title:'Curs',end:'2026-11-30',
    name:'Prova',surname:'Sintètica',total:10000,paid:3000,pending:7000,state:'M',academic:'APPROVED',
    last_claim:'',last_claim_date:'',notes:'',fingerprint:'a'.repeat(64),certificate:'0',
    legacy_plan:{target:'M',withdraw_campus:false,recipient:'GROUP_RESPONSIBLE',paid_notice_variant:null}};
const qa={action:'send_qa_delivery',uuid_notification:uuid,destination:'PRIMARY'};
const check={action:'check_delivery',uuid_notification:uuid,destination:'PRIMARY'};
const nextTick=()=>new Promise(resolve=>setImmediate(resolve));
async function harness({candidate=row,actions=[check,qa],confirmation=true,delivery,extra={}}={}){
    const elems=Object.fromEntries(['final-claims','filters','rows','notice','page-status','previous','next','review','selected','reviews','final-select-page','final-clear-selection'].map(k=>[k,new Element('div')]));
    elems['final-claims'].dataset={editable:'1',csrf:'csrf-test'};
    const calls=[],prompts=[];
    const context={
        document:{getElementById:id=>elems[id]??null,createElement:tag=>new Element(tag)},
        window:{confirm:message=>{prompts.push(message);return confirmation;}},
        URLSearchParams,FormData:class { *[Symbol.iterator](){} },Intl,
        fetch:async (url,options)=>{
            const data=options.body?Object.fromEntries(options.body):null;
            calls.push({url,method:options.method,headers:options.headers,data});
            let value;
            if(options.method==='GET')value={ok:true,rows:[candidate],page:0,has_more:false};
            else if(data.action==='review')value={ok:true,id:candidate.id,status:'REVIEW_REQUIRED',candidate,
                journal:[],economic:null,reasons:[],delivery_actions:actions,can_execute:false,mutation_attempted:false,...extra};
            else if(data.action==='send_qa_delivery'||data.action==='check_delivery')value=typeof delivery==='function'?delivery(data):delivery;
            else throw Error('Unexpected mocked action');
            return {ok:true,headers:{get:()=> 'application/json'},json:async()=>value};
        }
    };
    vm.runInNewContext(source,context);
    await nextTick();await elems['final-select-page'].click();await elems.review.click();
    return {elems,calls,prompts,buttons:()=>elems.reviews.querySelectorAll('button'),text:()=>elems.reviews.text};
}
const ack={ok:true,id:row.id,status:'COMMUNICATION_PENDING',uuid_notification:uuid,destination:'PRIMARY',
    mutation_attempted:true,qa_delivery_confirmed:true};
test('QA handoff is never automatic; cancel confirmation does not make an AJAX call',async()=>{
    const h=await harness({confirmation:false,delivery:ack});
    assert.equal(h.calls.length,2);
    const button=h.buttons().find(x=>x.textContent.startsWith('Lliurar'));
    assert.ok(button);await button.click();
    assert.equal(h.prompts.length,1);assert.equal(h.calls.length,2);
});
test('confirmed QA handoff sends only the exact frozen identity and is not retried',async()=>{
    const h=await harness({delivery:ack});
    const button=h.buttons().find(x=>x.textContent.startsWith('Lliurar'));
    await button.click();await button.click();
    assert.equal(h.calls.length,3);
    const request=h.calls[2];assert.equal(request.headers['X-CSRF-Token'],'csrf-test');
    assert.deepEqual(request.data,{action:'send_qa_delivery',id_insc:row.id,fingerprint:row.fingerprint,
        uuid_notification:uuid,confirmed:'1'});
    assert.match(h.text(),/Lliurament a QA acreditat per a aquesta destinació/);
    assert.doesNotMatch(h.text(),/tots els rebuts del lot FINAL conciliats/);
});
test('missing receipt confirmation and wrong UUID do not become success',async()=>{
    for(const bad of [{...ack,qa_delivery_confirmed:false},{...ack,uuid_notification:'00000000-0000-4000-8000-000000000002'}]){
        const h=await harness({delivery:bad});
        await h.buttons().find(x=>x.textContent.startsWith('Lliurar')).click();
        assert.match(h.text(),/Resultat de comunicació no verificable/);
        assert.doesNotMatch(h.text(),/Lliurament a QA acreditat/);
    }
});
test('uncertain SMTP status requires review and does not permit automatic retry',async()=>{
    const h=await harness({delivery:{...ack,status:'AMBIGUOUS_REVIEW',qa_delivery_confirmed:false}});
    const b=h.buttons().find(x=>x.textContent.startsWith('Lliurar'));await b.click();await b.click();
    assert.match(h.text(),/No repeteixis el lliurament/);assert.equal(h.calls.length,3);
});
test('dry-run is distinct and server can omit QA entirely',async()=>{
    const h=await harness({actions:[check],delivery:{...ack,status:'READY_DRY_RUN',mutation_attempted:false,qa_delivery_confirmed:false}});
    assert.equal(h.buttons().length,1);await h.buttons()[0].click();
    assert.equal(h.prompts.length,0);assert.equal(h.calls[2].data.action,'check_delivery');
    assert.equal(Object.hasOwn(h.calls[2].data,'confirmed'),false);
    assert.match(h.text(),/verificada sense enviament/);
});
test('shared X proof displays current obligation without creating an approval or send action',async()=>{
    const candidate={...row,state:'1',academic:'NOT_APPROVED',legacy_plan:{...row.legacy_plan,target:'X'}};
    const h=await harness({candidate,actions:[],extra:{
        shared_cancellation_review:{current_pending:7000,payer_type:'GROUP',extension_guard:'UNVERIFIED',policy_context_allowed:false},
        cancellation_review_url:'/alumnes/mostrar-alumne/'
    }});
    assert.match(h.text(),/Pendent original acreditat per SIF/);
    assert.match(h.text(),/Pròrroga no contrastada/);
    assert.match(h.text(),/La quantitat exigible després de X/);
    assert.equal(h.buttons().length,0);assert.equal(h.calls.length,2);
});
test('malformed X review with a cancellation ticket is rejected',async()=>{
    const candidate={...row,state:'1',academic:'NOT_APPROVED',legacy_plan:{...row.legacy_plan,target:'X'}};
    const h=await harness({candidate,actions:[],extra:{
        shared_cancellation_review:{current_pending:7000,payer_type:'GROUP',extension_guard:'UNVERIFIED',policy_context_allowed:false},
        cancellation_ticket:'b'.repeat(64)
    }});
    assert.match(h.text(),/Revisió econòmica compartida no verificable/);assert.equal(h.buttons().length,0);
});
