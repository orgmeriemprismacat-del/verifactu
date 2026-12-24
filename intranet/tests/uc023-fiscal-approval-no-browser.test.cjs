'use strict';

const assert=require('node:assert/strict');
const uc=require('../public/js/uc023-fiscal-approval.js');
function element() {
    return {
        checked:false,disabled:false,hidden:false,textContent:'',
        handlers:{},children:[],
        addEventListener(name,callback){this.handlers[name]=callback;},
        get firstChild(){return this.children[0]||null;},
        appendChild(child){this.children.push(child);},
        removeChild(child){this.children.splice(this.children.indexOf(child),1);}
    };
}
const controls=Object.fromEntries([
    'fiscal-preview-button','fiscal-approve-button','fiscal-preview-panel',
    'fiscal-preview-fields','fiscal-approval-status','fiscal-confirmation'
].map(name=>['[data-uc023-'+name+']',element()]));
const host={
    querySelector(s){return controls[s]||null;},
    handlers:{},
    addEventListener(name,cb){this.handlers[name]=cb;}
};
const doc={createElement(){return element();},createEvent(){
    return {initEvent(){}};
}};
let confirmed=false;
controls['[data-uc023-fiscal-confirmation]'].dispatchEvent=function(){
    confirmed=false;
};
const draft={id_insc:'17',amount:'40.00',billing_mode:'ORIGINAL',
    billing_province:'Barcelona'};
const form={readDraft(){return {...draft,fiscal_confirmed_in_ui:confirmed};}};
const requests=[];
let status=200;
const fetcher=async (url,opts)=>{
    assert.equal(url,'/ajax/alumnes/uc023FiscalApproval.php');
    assert.equal(opts.method,'POST');
    assert.equal(opts.credentials,'same-origin');
    assert.equal(opts.headers['X-CSRF-Token'],'a'.repeat(64));
    const input=JSON.parse(opts.body);
    requests.push(input);
    return {status,json:async()=>input.action==='PREVIEW'?{
        ok:true,status:'SIF_FISCAL_PREVIEW_ONLY',
        fingerprint:'b'.repeat(64),
        fiscal_approval_recorded:false,creates_invoice:false,creates_payment:false,
        billing:{name:'Entitat',nif:'B00000000',address:'Carrer',cp:'08000',
            city:'Barcelona',province:'Barcelona',country:'ES'},
        product:{concept:'Curs docent'},
        tax:{exemption_reason:'E1'}
    }:{
        ok:true,status:'SIF_FISCAL_APPROVAL_RECORDED',
        uuid_operation:'11111111-1111-4111-8111-111111111111',
        fingerprint:'b'.repeat(64),fiscal_approval_recorded:true,
        creates_invoice:false,creates_payment:false,payment_authorized:false,
        invoice_issued:false
    }};
};
(async()=>{
    const client=uc.mount(host,'a'.repeat(64),fetcher,form,doc);
    const confirmButton=controls['[data-uc023-fiscal-approve-button]'];
    const panel=controls['[data-uc023-fiscal-preview-panel]'];
    assert.equal(confirmButton.disabled,true);
    await client.preview();
    assert.equal(requests.length,1);
    assert.equal(requests[0].action,'PREVIEW');
    assert.equal(requests[0].draft.id_insc,'17');
    assert.equal(panel.hidden,false);
    assert.equal(confirmButton.disabled,false);
    assert.equal(controls['[data-uc023-fiscal-preview-fields]'].children.length,18);
    confirmed=true;
    await client.confirm();
    assert.equal(requests.length,2);
    assert.deepEqual(Object.keys(requests[1]),
        ['action','draft','expected_fingerprint','confirmed_fiscal_snapshot']);
    assert.equal(requests[1].expected_fingerprint,'b'.repeat(64));
    assert.equal(requests[1].confirmed_fiscal_snapshot,true);
    assert.match(controls['[data-uc023-fiscal-approval-status]'].textContent,/confirmat al SIF/);
    await client.confirm();
    assert.equal(requests.length,2,'Confirmed request cannot be dispatched twice');
    // A new component receiving a 503 is NOT allowed to silently retry.
    const nextHost={
        ...host,handlers:{},
        addEventListener(name,cb){this.handlers[name]=cb;}
    };
    const client2=uc.mount(nextHost,'a'.repeat(64),fetcher,form,doc);
    status=503;
    await client2.preview();
    assert.equal(confirmButton.disabled,true);
    assert.match(controls['[data-uc023-fiscal-approval-status]'].textContent,/No s’ha pogut validar/);
    console.log('UC023 browser fiscal preview/confirm fake: PASS (no HTTP, SQL or money)');
})().catch(e=>{console.error(e);process.exitCode=1;});
