'use strict';
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const code = fs.readFileSync(path.join(__dirname, '../public/js/alumnes-usoc-canvi-curs-fiscal.js'), 'utf8');
const studentEvent = '11111111-1111-4111-8111-111111111111';
const entityEvent = '22222222-2222-4222-8222-222222222222';
const source = '33333333-3333-4333-8333-333333333333';
let assertions = 0;
const check = (actual, expected, label) => { assert.deepEqual(actual, expected, label); assertions++; };
function harness(saved) {
    const fields = ['usoc-change-fiscal','usoc-change-request','usoc-id-insc','usoc-idpag','usoc-fiscal-message','usoc-fiscal-summary',
        'usoc-fiscal-load','usoc-fiscal-status','usoc-fiscal-form','usoc-fiscal-confirm','usoc-fiscal-execute','usoc-fiscal-effective-at','usoc-fiscal-entity-billing'];
    for (const role of ['student', 'entity']) for (const name of ['type','legal','facts','ack','approve','approval']) fields.push('usoc-fiscal-' + role + '-' + name);
    for (const key of ['name','nif','address','cp','city','province','country','email']) fields.push('usoc-fiscal-billing-' + key);
    const nodes = new Map(fields.map(id => [id, { value:'',checked:false,disabled:false,hidden:false,textContent:'',listeners:{},addEventListener(event,callback){ this.listeners[event]=callback; } }]));
    const get = id => nodes.get(id);
    get('usoc-change-request').value='change-1';get('usoc-id-insc').value='88';get('usoc-idpag').value='188';
    const queue=[], calls=[], storage=new Map(); if (saved) storage.set('uc013-fiscal-recovery',JSON.stringify(saved));
    let sequence=0;
    vm.runInNewContext(code,{document:{getElementById:get,querySelector:()=>({content:'csrf-token'})},
        window:{crypto:{randomUUID:()=>`00000000-0000-4000-8000-${String(++sequence).padStart(12,'0')}`}},
        sessionStorage:{getItem:key=>storage.get(key)||null,setItem:(key,value)=>storage.set(key,value)},
        fetch:async(url,options)=>{const body=JSON.parse(options.body);calls.push({url,options,body});const response=queue.shift();
            if (response instanceof Error) throw response; if (!response) throw new Error('Missing response fixture');
            return {ok:response.httpOk!==false,json:async()=>response};}});
    const status = (override={}) => ({ok:true,execution:{request_id:'change-1',id_insc:88,idpag:188,state:'REQUESTED',phase:'LEGACY_COMPLETED',
        result:{destination_id_insc:89},capabilities:{fiscal_proposal:true,approve_fiscal:true,submit_fiscal_execution:true},...override}});
    const proposal = (entity=true) => ({ok:true,proposal:{ok:true,read_only:true,request_id:'change-1',payers:{
        student:{invoice_uuid:source,requires_uc74_approval:true,proposal_fingerprint:'a'.repeat(64),correction:{amount:'-10.00',mode:'DIFERENCIES'}},
        entity:entity?{invoice_uuid:entityEvent,requires_uc74_approval:true,proposal_fingerprint:'b'.repeat(64),correction:{amount:'-70.00',mode:'DIFERENCIES'}}:
            {invoice_uuid:null,requires_uc74_approval:false,proposal_fingerprint:null,correction:null}}}});
    const click = async id => get(id).listeners.click();
    const submit = async () => get('usoc-fiscal-form').listeners.submit({preventDefault(){}});
    async function load(entity=true,override={}) {queue.push(status(override),proposal(entity));await click('usoc-fiscal-load');}
    function executionFields(entity=true) {
        get('usoc-fiscal-student-approval').value=studentEvent;
        get('usoc-fiscal-entity-approval').value=entity?entityEvent:'';
        get('usoc-fiscal-effective-at').value='2026-10-26T12:00:03';
        get('usoc-fiscal-confirm').checked=true;get('usoc-fiscal-confirm').listeners.change();
    }
    return {get,queue,calls,storage,status,proposal,click,submit,load,executionFields};
}
(async()=>{
    const h=harness();check(h.get('usoc-fiscal-execute').disabled,true,'No auto execution');
    await h.submit();check(h.calls.length,0,'Cannot submit without server status/proposal');
    await h.load();
    check(h.calls.map(v=>v.body.action),['course_change_execution_status','course_change_fiscal_proposal']);
    check(h.calls[0].url,'/ajax/alumnes/sifUsoc.php');check(h.calls[0].options.headers['X-CSRF-Token'],'csrf-token');
    check(h.get('usoc-fiscal-student-type').value,'','Never choose an R type automatically');
    check(h.get('usoc-fiscal-student-approve').disabled,true,'Explicit human acknowledgment required');
    h.get('usoc-fiscal-student-ack').checked=true;await h.click('usoc-fiscal-student-approve');
    check(h.calls.length,2,'Type and evidence required before approval request');
    h.get('usoc-fiscal-student-type').value='R4';h.get('usoc-fiscal-student-legal').value='Synthetic human legal basis';h.get('usoc-fiscal-student-facts').value='Synthetic documented facts';
    h.queue.push({ok:true,approval:{decision_event_uuid:studentEvent}});await h.click('usoc-fiscal-student-approve');
    check(h.calls.at(-1).body.action,'course_change_approve_fiscal');
    check(h.calls.at(-1).body.proposal_fingerprint,'a'.repeat(64));
    check(Object.keys(h.calls.at(-1).body),['action','request_id','payer_role','approval_request_id','proposal_fingerprint','invoice_type','legal_basis','business_facts'],'No client correction or money');
    check(h.get('usoc-fiscal-student-approval').value,studentEvent);
    check(h.get('usoc-fiscal-confirm').checked,false,'Approval does not imply execution consent');
    h.executionFields();h.get('usoc-fiscal-entity-approval').value=studentEvent;await h.submit();check(h.calls.length,3,'Cannot share approvals');
    h.executionFields();h.get('usoc-fiscal-effective-at').value='2026-02-30T12:00:00';await h.submit();check(h.calls.length,3,'Reject calendar rollover');
    h.executionFields();h.queue.push(new Error('Connection lost'));await h.submit();
    const command=h.calls.at(-1).body;
    check(command.action,'execute_course_change');check(command.destination_id_insc,'89');
    check(command.input,{effective_at:'2026-10-26 12:00:03',fiscal_approvals:{student:studentEvent,entity:entityEvent}},'Exact approved payload, no prices');
    check(h.get('usoc-fiscal-execute').disabled,true,'Uncertain response requires status lookup');
    const count=h.calls.length;await h.submit();check(h.calls.length,count,'Never blindly repeat mutation');
    const saved=JSON.parse(h.storage.get('uc013-fiscal-recovery'));check(saved['change-1|execution'],{request_id:'change-1'});
    check(JSON.stringify(saved).includes('Synthetic'),false,'Evidence not persisted in browser storage');
    h.queue.push(h.status({state:'COMPLETED',phase:'COMPLETED',result:{student:{target_num_visible:'A2026/0003',payment_status:'PAID',economic:{compensate_amount:'10.00',amount_due:'0.00',excess_amount:'0.00'}},requires_follow_up:true}}));
    await h.click('usoc-fiscal-status');check(h.get('usoc-fiscal-execute').disabled,true);
    check(h.get('usoc-fiscal-summary').textContent.includes('A2026/0003'),true);check(h.get('usoc-fiscal-summary').textContent.includes('resolució expressa'),true);
    check(JSON.parse(h.storage.get('uc013-fiscal-recovery')),{});

    for (const override of [{phase:'FISCAL_EXECUTING'},{state:'REVIEW_REQUIRED'},{phase:'REQUESTED'},{id_insc:99}]) {
        const t=harness();t.queue.push(t.status(override));await t.click('usoc-fiscal-load');check(t.calls.length,1,'Status blocks proposal in unsafe phase/context');check(t.get('usoc-fiscal-execute').disabled,true);
    }
    const changed=harness();await changed.load();changed.executionFields();changed.get('usoc-id-insc').value='99';await changed.submit();check(changed.calls.length,2,'Changed source cannot submit old proposal');
    changed.get('usoc-id-insc').listeners.input();check(changed.get('usoc-fiscal-student-approval').value,'','Clear previous case references');
    const denied=harness();await denied.load(true,{capabilities:{fiscal_proposal:true,approve_fiscal:false,submit_fiscal_execution:false}});
    check(denied.get('usoc-fiscal-student-approve').disabled,true);check(denied.get('usoc-fiscal-execute').disabled,true);
    const recover=harness({'change-1|student':{request_id:'change-1',approval_request_id:'lost-response'}});
    recover.queue.push(recover.status(),recover.proposal(),{ok:true,approval:{decision_event_uuid:studentEvent,invoice_type:'R4'}});await recover.click('usoc-fiscal-load');
    check(recover.calls.at(-1).body.action,'course_change_fiscal_approval_status','Recover approval read-only');check(recover.get('usoc-fiscal-student-approval').value,studentEvent);
    check(recover.get('usoc-fiscal-student-type').value,'R4','Shows registered classification, never a new default');
    const stale=harness({'change-1|student':{request_id:'change-1',approval_request_id:'stale-source'}});
    stale.get('usoc-fiscal-student-type').value='R4';stale.get('usoc-fiscal-student-legal').value='Old basis';
    stale.queue.push(stale.status(),stale.proposal(),{ok:true,approval:null,review_required:true});await stale.click('usoc-fiscal-load');
    check(stale.get('usoc-fiscal-student-approval').value,'','Stale approval is not reusable');
    check(stale.get('usoc-fiscal-student-type').value,'','Fresh human classification required');
    check(stale.get('usoc-fiscal-message').textContent.includes('desactualitzada'),true);
    const unissued=harness();await unissued.load(false);unissued.executionFields(false);await unissued.submit();check(unissued.calls.length,2,'Unissued entity needs explicit recipient');
    check(unissued.get('usoc-fiscal-entity-billing').hidden,false);
    for (const [key,value] of Object.entries({name:'USOC Test',nif:'G00000000',address:'Carrer Entitat 1',cp:'08001',city:'Barcelona',province:'Barcelona',country:'ES'})) unissued.get('usoc-fiscal-billing-'+key).value=value;
    unissued.queue.push({ok:true,execution:{state:'COMPLETED',request_id:'change-1'}});await unissued.submit();
    check(Object.keys(unissued.calls.at(-1).body.input.fiscal_approvals),['student']);
    check(unissued.calls.at(-1).body.input.entity_billing.name,'USOC Test');
    check(unissued.get('usoc-fiscal-execute').disabled,true);
    console.log(`UC013 fiscal UI: ${assertions} assertions PASS`);
})().catch(error=>{console.error(error);process.exitCode=1;});
