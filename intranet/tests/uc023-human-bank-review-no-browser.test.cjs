'use strict';
const assert=require('node:assert/strict');
const moduleUnderTest=require('../public/js/uc023-human-bank-review.js');
function element() {
    return {disabled:true,textContent:'',handlers:{},addEventListener(name,fn){this.handlers[name]=fn;}};
}
const button=element(), status=element();
const host={
  handlers:{},
  querySelector(s) {
    return s==='[data-uc023-review-submit]'?button:
      s==='[data-uc023-review-status]'?status:null;
  },
  addEventListener(name,fn){this.handlers[name]=fn;}
};
const draft={
    id_insc:'17',payment_origin:'BBVA',payment_reference:'TRF-FAKE',
    amount:'40.00',movement_date:'2026-10-23',
    bank_review_confirmed:true,fiscal_confirmed_in_ui:true,
    billing_mode:'ORIGINAL'
};
const form={readDraft(){return {...draft};}};
const requests=[];
let statusCode=200;
const fetcher=async(url,opts)=>{
    assert.equal(url,'/ajax/alumnes/uc023HumanBankReview.php');
    assert.equal(opts.method,'POST');
    assert.equal(opts.credentials,'same-origin');
    assert.equal(opts.headers['X-CSRF-Token'],'a'.repeat(64));
    requests.push(JSON.parse(opts.body));
    return {
       status:statusCode,
       async json(){return {
         ok:true,status:'BANK_REVIEW_RECORDED',
         review_recorded:true,
         uuid_review:'22222222-2222-4222-8222-222222222222',
         bank_provider_signed:false,
         economic_mutation_performed:false,fiscal_receiver_confirmed:false,
         payment_authorized:false
       };}
    };
};
(async()=>{
    const a=moduleUnderTest.mount(host,'a'.repeat(64),fetcher,form);
    assert.equal(button.disabled,true);
    a.setObservedScope({id_insc:17,amount:'40.00',
      invoice_already_issued:true,observed_only:true});
    assert.equal(button.disabled,false);
    await a.submit();
    assert.equal(button.disabled,true);
    assert.equal(requests.length,1);
    assert.deepEqual(Object.keys(requests[0]),['action','draft']);
    assert.equal(requests[0].draft.uuid_operation,undefined);
    assert.match(status.textContent,/revisió humana registrada/i);
    await a.submit();
    assert.equal(requests.length,1,'duplicate should never be sent');
    const b=moduleUnderTest.mount(host,'a'.repeat(64),fetcher,form);
    draft.payment_reference='TRF-FAKE-2';
    b.setObservedScope({id_insc:17,amount:'40.00',
      invoice_already_issued:false,observed_only:true});
    assert.equal(button.disabled,false);
    draft.amount='41.00';
    await b.submit();
    assert.equal(requests.length,1,'stale amount should not be sent');
    statusCode=503;
    draft.amount='40.00';
    b.setObservedScope({id_insc:17,amount:'40.00',
      invoice_already_issued:false,observed_only:true});
    await b.submit();
    assert.equal(requests.length,2);
    assert.match(status.textContent,/no generis una nova ordre/i);
    await b.submit();
    assert.equal(requests.length,2,'ambiguous attempt cannot be replayed');
    console.log('UC023 staged one-shot review browser fake PASS (no real HTTP/DB)');
})().catch(e=>{console.error(e);process.exitCode=1;});
