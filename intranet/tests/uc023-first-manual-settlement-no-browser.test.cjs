'use strict';

const assert=require('node:assert/strict');
const terminal=require('../public/js/uc023-first-manual-settlement.js');

function item() {
    return {disabled:true,textContent:'',handlers:{},
        addEventListener(event,fn){this.handlers[event]=fn;}};
}
const button=item(), status=item();
const host={
    handlers:{},
    querySelector(selector){
        if(selector==='[data-uc023-final-settlement-button]')return button;
        if(selector==='[data-uc023-final-settlement-status]')return status;
        return null;
    },
    addEventListener(event,fn){this.handlers[event]=fn;}
};
const bus={handlers:{},
    addEventListener(event,fn){this.handlers[event]=fn;},
    emit(event,detail){this.handlers[event]({detail});}
};
const draft={
    id_insc:'17',amount:'40.00',payment_origin:'BBVA',
    payment_reference:'TRF-SYNTHETIC-1',movement_date:'2026-10-23',
    bank_review_confirmed:true,fiscal_confirmed_in_ui:true,
    billing_mode:'ORIGINAL',billing_province:'Barcelona'
};
const form={readDraft(){return {...draft};}};
const requests=[];
let httpCode=200;
const fetcher=async (url,opts)=>{
    assert.equal(url,'/ajax/alumnes/uc023FirstManualSettlement.php');
    assert.equal(opts.method,'POST');
    assert.equal(opts.credentials,'same-origin');
    assert.equal(opts.headers['X-CSRF-Token'],'a'.repeat(64));
    requests.push(JSON.parse(opts.body));
    return {status:httpCode,async json(){return {
        ok:true,status:'SIF_F1_CHARGE_COMMITTED',
        uuid_factura:'11111111-1111-4111-8111-111111111111',
        uuid_payment:'22222222-2222-4222-8222-222222222222',
        invoice_issued:true,payment_registered:true,
        retry_payment:false,safe_to_repeat_settlement:false,
        web_projection_status:'PENDING_OR_REVIEW',
        web_summary_status:'PENDING_OR_REVIEW',notification_status:'PENDING'
    };}};
};
function fireAck() {
    bus.emit('prisma:uc023-human-review-ack',{
        uuid_review:'33333333-3333-4333-8333-333333333333',
        id_insc:'17',amount:'40.00',
        payment_origin:'BBVA',payment_reference:'TRF-SYNTHETIC-1',
        movement_date:'2026-10-23'
    });
    bus.emit('prisma:uc023-fiscal-approval-ack',{
        uuid_operation:'44444444-4444-4444-8444-444444444444',
        fingerprint:'b'.repeat(64),
        fiscal_input:{id_insc:'17',amount:'40.00',
            billing_mode:'ORIGINAL',billing_province:'Barcelona'}
    });
}
(async()=>{
    const app=terminal.mount(host,'a'.repeat(64),fetcher,form,bus);
    assert.equal(button.disabled,true,'cannot emit F1 without both approvals');
    fireAck();
    assert.equal(button.disabled,false,'same reviewed draft enables one-shot action');
    await app.submit();
    assert.equal(requests.length,1);
    assert.deepEqual(requests[0],{
        action:'ISSUE_FIRST_MANUAL_F1',
        uuid_review:'33333333-3333-4333-8333-333333333333'
    },'browser must not send money amount, receiver, invoice or actor');
    assert.equal(button.disabled,true);
    await app.submit();
    assert.equal(requests.length,1,'cannot replay successful F1');
    assert.match(status.textContent,/No tornis a registrar/i);
    const app2=terminal.mount(host,'a'.repeat(64),fetcher,form,bus);
    fireAck();
    assert.equal(button.disabled,false);
    draft.payment_reference='TRF-ALTERED';
    app2.update();
    assert.equal(button.disabled,true,'changed bank reference must cancel readiness');
    draft.payment_reference='TRF-SYNTHETIC-1';
    app2.update();
    assert.equal(button.disabled,false);
    draft.billing_province='Girona';
    app2.update();
    assert.equal(button.disabled,true,'fiscal party edits invalidate readiness');
    draft.billing_province='Barcelona';
    app2.update();
    assert.equal(button.disabled,false);
    httpCode=503;
    await app2.submit();
    assert.equal(requests.length,2);
    assert.match(status.textContent,/COMMIT podria haver estat/i);
    await app2.submit();
    assert.equal(requests.length,2,'ambiguous HTTP cannot result in second charge');
    console.log('UC023 staged terminal browser fake: PASS, no HTTP/DB/CHARGE');
})().catch(e=>{console.error(e);process.exitCode=1;});
