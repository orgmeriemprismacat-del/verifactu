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
async function harness({candidate=row,actions=[check,qa],confirmation=true,delivery,extra={},candidates=[candidate],perRow=null,mutation=null,responsible=null,editable=true,autoReview=true}={}){
    const elems=Object.fromEntries(['final-claims','filters','rows','notice','page-status','previous','next','review','selected','reviews','final-select-page','final-clear-selection','final-process-batch','final-batch-status','final-responsible-panel'].map(k=>[k,new Element('div')]));
    elems['final-claims'].dataset={editable:editable?'1':'0',csrf:editable?'csrf-test':''};
    if(!editable)for(const id of ['review','selected','final-select-page','final-clear-selection','final-process-batch','final-batch-status'])delete elems[id];
    const calls=[],prompts=[];
    const context={
        document:{getElementById:id=>elems[id]??null,createElement:tag=>new Element(tag)},
        window:{confirm:message=>{prompts.push(message);return confirmation;}},
        URLSearchParams,FormData:class { *[Symbol.iterator](){} },Intl,
        fetch:async (url,options)=>{
            const data=options.body?Object.fromEntries(options.body):null;
            calls.push({url,method:options.method,headers:options.headers,data});
            let value;
            if(options.method==='GET'){
                const query=Object.fromEntries(new URLSearchParams(url.split('?')[1]));
                value=query.action==='responsible'?(typeof responsible==='function'?responsible(query):responsible):{ok:true,rows:candidates,page:0,has_more:false};
            }
            else if(data.action==='review'){
                const item=candidates.find(c=>c.id===data.id_insc);
                value={ok:true,id:item.id,status:'REVIEW_REQUIRED',candidate:item,
                    journal:[],economic:null,reasons:[],delivery_actions:actions,can_execute:false,mutation_attempted:false,...extra,...perRow?.(item)};
            }
            else if(data.action==='send_qa_delivery'||data.action==='check_delivery')value=typeof delivery==='function'?delivery(data):delivery;
            else if(['execute','prepare_cancellation'].includes(data.action)&&mutation)value=await mutation(data);
            else throw Error('Unexpected mocked action');
            return {ok:true,headers:{get:()=> 'application/json'},json:async()=>value};
        }
    };
    vm.runInNewContext(source,context);
    await nextTick();if(autoReview&&editable){await elems['final-select-page'].click();await elems.review.click();}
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
        shared_cancellation_review:{current_pending:7000,payer_type:'GROUP',policy_context_allowed:false},
        cancellation_review_url:'/alumnes/mostrar-alumne/'
    }});
    assert.match(h.text(),/Pendent original acreditat per SIF/);
    assert.match(h.text(),/Finestra FINAL original: no acreditada/);
    assert.match(h.text(),/La quantitat exigible després de X/);
    assert.equal(h.buttons().length,0);assert.equal(h.calls.length,2);
});
test('malformed X review with a cancellation ticket is rejected',async()=>{
    const candidate={...row,state:'1',academic:'NOT_APPROVED',legacy_plan:{...row.legacy_plan,target:'X'}};
    const h=await harness({candidate,actions:[],extra:{
        shared_cancellation_review:{current_pending:7000,payer_type:'GROUP',policy_context_allowed:false},
        cancellation_ticket:'b'.repeat(64)
    }});
    assert.match(h.text(),/Revisió econòmica compartida no verificable/);assert.equal(h.buttons().length,0);
});

const approved={...row,state:'1',id:'31',fingerprint:'c'.repeat(64)};
const cancellation={...row,id:'32',type:'I',state:'1',academic:'NOT_APPROVED',fingerprint:'d'.repeat(64),
    legacy_plan:{...row.legacy_plan,target:'X',recipient:'STUDENT_AND_TUTOR',withdraw_campus:true}};
const blocked={...row,id:'33',fingerprint:'e'.repeat(64)};
const recovery={...row,id:'34',fingerprint:'f'.repeat(64)};
const preparedTicket='1'.repeat(64),cancelTicket='2'.repeat(64),recoverTicket='3'.repeat(64);
const perRow=item=>item.id===approved.id?{status:'READY',can_execute:true,final_action:'READY',final_ticket:preparedTicket}:
    item.id===cancellation.id?{cancellation_ticket:cancelTicket}:
    item.id===recovery.id?{status:'RESUME',can_execute:true,final_action:'RESUME',final_ticket:recoverTicket}:{};
const successful=req=>req.action==='execute'?{ok:true,id:req.id_insc,status:'COMMUNICATION_PENDING',uuid_event:uuid,mutation_attempted:true}:
    {ok:true,id:req.id_insc,status:'UC006_PREPARED',phase:'REVIEW',mutation_attempted:true};
const batchHarness=options=>harness({actions:[],candidates:[approved,cancellation,blocked,recovery],perRow,mutation:successful,...options});
const mutations=h=>h.calls.filter(c=>['execute','prepare_cancellation'].includes(c.data?.action));
test('batch offers only new prepared actions and respects cancellation of confirmation',async()=>{
    const h=await batchHarness({confirmation:false});
    assert.equal(h.elems['final-process-batch'].disabled,false);
    assert.match(h.elems['final-batch-status'].text,/2 accions preparades/);
    await h.elems['final-process-batch'].click();
    assert.equal(mutations(h).length,0);
    assert.equal(h.prompts.length,1);
});
test('batch sends signed per-inscription actions sequentially, not recovery, blocked or delivery',async()=>{
    const h=await batchHarness();
    await h.elems['final-process-batch'].click();
    assert.deepEqual(mutations(h).map(c=>c.data),[
        {action:'execute',id_insc:approved.id,fingerprint:approved.fingerprint,ticket:preparedTicket},
        {action:'prepare_cancellation',id_insc:cancellation.id,fingerprint:cancellation.fingerprint,ticket:cancelTicket}
    ]);
    assert.ok(mutations(h).every(c=>c.headers['X-CSRF-Token']==='csrf-test'));
    assert.match(h.text(),/Baixa UC006 preparada/);
    assert.match(h.text(),/Comunicació pendent de lliurament autoritzat/);
    assert.match(h.elems.notice.text,/2 accions acreditades, 0 no verificables/);
    assert.equal(h.elems['final-process-batch'].disabled,true);
    await h.elems['final-process-batch'].click();
    await h.buttons().find(b=>b.textContent==='Confirmar pas a deutor').click();
    assert.equal(mutations(h).length,2);
});
test('batch respects deselection and individual actions consume only their own ticket',async()=>{
    const h=await batchHarness();
    const [first,second]=h.elems.reviews.querySelectorAll('input');
    second.checked=false;second.handlers.change();
    await h.elems['final-process-batch'].click();
    assert.deepEqual(mutations(h).map(c=>c.data.id_insc),[approved.id]);
    assert.equal(first.disabled,true);
    await h.buttons().find(b=>b.textContent==='Preparar baixa UC006').click();
    assert.deepEqual(mutations(h).map(c=>c.data.id_insc),[approved.id,cancellation.id]);
});
test('batch records conflict/uncertain result independently; no refresh or retry',async()=>{
    const h=await batchHarness({mutation:req=>req.id_insc===approved.id?{ok:false,message:'La preparació FINAL ha canviat'}:successful(req)});
    await h.elems['final-process-batch'].click();
    assert.equal(mutations(h).length,2);
    assert.match(h.text(),/La preparació FINAL ha canviat/);
    assert.match(h.text(),/Baixa UC006 preparada/);
    assert.match(h.elems.notice.text,/1 accions acreditades, 1 no verificables/);
    await h.elems['final-process-batch'].click();
    assert.equal(mutations(h).length,2);
    assert.equal(h.calls.filter(c=>c.data?.action==='review').length,4);
});
test('malformed mutation reply cannot count as success, including UC006 phase',async()=>{
    const h=await batchHarness({mutation:req=>req.action==='execute'?{...successful(req),uuid_event:'not-a-uuid'}:{...successful(req),phase:'COMPLETE'}});
    await h.elems['final-process-batch'].click();
    assert.match(h.elems.notice.text,/0 accions acreditades, 2 no verificables/);
    assert.doesNotMatch(h.text(),/Estat acadèmic confirmat|Baixa UC006 preparada/);
});
test('review with changed fingerprint or contradictory target is never included in the batch',async()=>{
    const h=await batchHarness({perRow:item=>item.id===approved.id?{...perRow(item),candidate:{...item,fingerprint:'0'.repeat(64)}}:
        item.id===cancellation.id?{...perRow(approved),candidate:item}:{}});
    assert.equal(h.elems['final-process-batch'].disabled,true);
    assert.match(h.text(),/Inscripció modificada/);
    assert.match(h.text(),/Preparació no verificable/);
    await h.elems['final-process-batch'].click();
    assert.equal(mutations(h).length,0);
});

const contactReply={ok:true,id:row.id,fingerprint:row.fingerprint,read_only:true,mutation_attempted:false,
    responsible:{status:'LEGACY_CONTACT_ONLY',contact:{NOM:'Responsable sintètic',COGNOMS:'Prova',CORREU:'fake@example.test'},members:[
        {ID:row.id,NOM:row.name,COGNOMS:row.surname,CURS:row.course,ANY:row.year,MES:row.month,PAGAMENT:'30.00',A_PAGAR:'100.00',STATE:'M'}
    ]}};
test('READ-only user may inspect a listed original group contact without a POST or ticket',async()=>{
    const h=await harness({editable:false,responsible:contactReply});
    assert.equal(h.calls.length,1);
    assert.equal(h.elems.rows.querySelectorAll('input').length,0);
    await h.elems.rows.querySelectorAll('button')[0].click();
    assert.equal(h.calls.length,2);
    const req=h.calls[1];assert.equal(req.method,'GET');assert.equal(req.data,null);
    assert.deepEqual(Object.fromEntries(new URLSearchParams(req.url.split('?')[1])),{action:'responsible',id_insc:row.id,fingerprint:row.fingerprint});
    assert.match(h.elems['final-responsible-panel'].text,/Responsable sintètic/);
    assert.match(h.elems['final-responsible-panel'].text,/no autorització de cobrament/);
    assert.equal(h.buttons().length,0);
    await h.elems['final-responsible-panel'].querySelectorAll('button')[0].click();
    assert.equal(h.elems['final-responsible-panel'].hidden,true);
});
test('READ-only detail rejects foreign identity, changed source, executable payload or mutation',async()=>{
    for(const bad of [{...contactReply,id:'99'},{...contactReply,fingerprint:'b'.repeat(64)},
        {...contactReply,final_ticket:'a'.repeat(64)},{...contactReply,mutation_attempted:true}]){
        const h=await harness({editable:false,responsible:bad});
        await h.elems.rows.querySelectorAll('button')[0].click();
        assert.match(h.elems['final-responsible-panel'].text,/Consulta del responsable no verificable/);
        assert.doesNotMatch(h.elems['final-responsible-panel'].text,/Responsable sintètic/);
    }
});
test('responsible is not queried on list load or exposed on ordinary individual row',async()=>{
    const h=await harness({candidate:{...row,type:'I',entity:false},editable:false,responsible:contactReply});
    assert.equal(h.calls.length,1);assert.equal(h.elems.rows.querySelectorAll('button').length,0);
});
test('PACK consultation displays unverified holder and family, not a payment authorization',async()=>{
    const candidate={...row,type:'P'};
    const h=await harness({candidate,editable:false,responsible:{...contactReply,responsible:{...contactReply.responsible,status:'LEGACY_STUDENT_ONLY'}}});
    await h.elems.rows.querySelectorAll('button')[0].click();
    assert.match(h.elems['final-responsible-panel'].text,/no acredita el mandat de pagament del pack/);
});
test('cancellation handoff uses only canonical Consulta alumne route and encoded document fragment',async()=>{
    for(const url of ['/alumnes/mostrar-alumne/#/SYNTH%2F123','/alumnes/mostrar-alumne/']){
        const h=await harness({candidate:cancellation,actions:[],extra:{cancellation_review_url:url}});
        assert.equal(h.elems.reviews.querySelectorAll('a')[0].href,url);
    }
    for(const url of ['https://outside.test/alumnes/mostrar-alumne/#/SYNTH','/alumnes/mostrar-alumne/?dni=SYNTH',
        '/alumnes/mostrar-alumne/#/raw/extra','/alumnes/mostrar-alumne/#/%ZZ','//outside.test/#/SYNTH']){
        const h=await harness({candidate:cancellation,actions:[],extra:{cancellation_review_url:url}});
        assert.equal(h.elems.reviews.querySelectorAll('a').length,0);
    }
});

test('compact workspace preserves amounts, course and name columns, and explicit debtor status',async()=>{
    const h=await harness({autoReview:false});
    const cells=h.elems.rows.children[0].children;
    assert.equal(cells.length,14);
    assert.equal(cells[2].textContent,'2026');
    assert.equal(cells[3].textContent,'11');
    assert.match(cells[4].text,/Curs/);
    assert.equal(cells[5].textContent,'Prova');
    assert.match(cells[6].text,/Sintètica/);
    assert.equal(cells[9].className,'final-amount final-pending');
    assert.match(cells[9].text,/70,00/);
    assert.match(cells[10].text,/Deutor/);
});
test('empty result spans exactly the editable or consultation columns',async()=>{
    for(const editable of [true,false]){
        const h=await harness({candidates:[],editable,autoReview:false});
        assert.equal(h.elems.rows.children[0].children[0].colSpan,editable?14:13);
    }
});

test('native zero-payment PACK preparation uses the frozen UC006 ticket and requires separate modal confirmation',async()=>{
    const pack={...cancellation,type:'P',paid:0,pending:10000};
    const h=await harness({candidate:pack,actions:[],extra:{cancellation_ticket:cancelTicket,
        cancellation_review_url:'/alumnes/mostrar-alumne/#/SYNTH'},mutation:req=>({
        ok:true,id:req.id_insc,status:'UC006_PREPARED',phase:'SPECIALIST_READY',mutation_attempted:true
    })});
    await h.buttons().find(b=>b.textContent==='Preparar baixa UC006').click();
    assert.equal(mutations(h).length,1);
    assert.deepEqual(mutations(h)[0].data,{action:'prepare_cancellation',id_insc:pack.id,fingerprint:pack.fingerprint,ticket:cancelTicket});
    assert.match(h.text(),/Baixa UC006 preparada \(SPECIALIST_READY\)/);
    assert.match(h.text(),/no s’ha confirmat la decisió ni enviat cap comunicació FINAL/);
});
