'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8');
const ctx=vm.createContext({$:()=>{},window:{addEventListener(){}},document:{}});
vm.runInContext(src,ctx);
test('PDF, mail, payment and link states are independent and localized',()=>{
    for(const [kind,value,tone] of [['payment','PENDING','pending'],['payment','PARTIAL','pending'],['payment','PAID','success'],
        ['pdf','READY','success'],['pdf','FAILED','error'],['pdf','COMPLETED','error'],['mail','SENT','success'],
        ['mail','PENDING','pending'],['mail','FAILED','error'],['link','REVIEW_REQUIRED','error'],['link','EXPIRED','neutral'],
        ['aeat','PAUSED','neutral'],['projection','REVIEW','error']]){
        assert.equal(ctx.uc004ResultState(kind,value)[1],tone);
    }
    assert.equal(ctx.uc004ResultState('mail','<script>')[0],'Estat no acreditat');
    assert.match(ctx.uc004ResultState('mail','SENT')[0],/Acceptat pel servidor/);
});
test('explicit no-mail, reserved mail and independent archive status are not conflated',()=>{
    assert.equal(ctx.uc004ResultMailState({status:'NOT_REQUESTED',destination:'NONE'},'primary'),'NOT_REQUESTED');
    assert.equal(ctx.uc004ResultMailState({status:'QUEUED'},'primary'),'QUEUED');
    assert.equal(ctx.uc004ResultMailState({status:'QUEUED',primary_status:'SENT',copy_status:'FAILED'},'copy'),'FAILED');
    assert.equal(ctx.uc004ResultMailState(undefined,'copy'),'');
});
test('continue polling mail even after PDF ready, stop on terminal states',()=>{
    assert.equal(ctx.uc004ResultWaiting({document_status:'READY',mail_delivery:{status:'QUEUED',primary_status:'SENT',copy_status:'PENDING'}}),true);
    assert.equal(ctx.uc004ResultWaiting({document_status:'PENDING'}),true);
    assert.equal(ctx.uc004ResultWaiting({document_status:'READY',invoice_payment_link:{state:'PENDING'}}),true);
    assert.equal(ctx.uc004ResultWaiting({document_status:'READY',mail_delivery:{status:'QUEUED',primary_status:'SENT',copy_status:'FAILED'}}),false);
    assert.equal(ctx.uc004ResultWaiting({document_status:'READY',mail_delivery:{status:'NOT_REQUESTED',destination:'NONE'}}),false);
});
test('result is the confirmation, and refresh is strictly bound to the committed invoice',()=>{
    const confirmation=src.slice(src.indexOf('renderUc004IssuedInvoice(response);'),src.indexOf('}).fail(function(jqXHR)',src.indexOf('renderUc004IssuedInvoice(response);')));
    assert.match(confirmation,/uc004SetStep\(5\)/);
    assert.doesNotMatch(confirmation,/mostrarModalSuccess/);
    const refresh=src.slice(src.indexOf('function refreshUc004DocumentStatus()'),src.indexOf('function downloadUc004Document'));
    assert.match(refresh,/action: 'status'/);
    assert.match(refresh,/response.num_visible !== uc004IssuedNumber/);
    assert.match(refresh,/response.document_status==='READY' && response.download_available===true/);
    assert.doesNotMatch(refresh,/action:\s*['"]confirm/);
    assert.match(src,/if\(uc004Developer\(\)\) body.append\(\$\('<details>'\)/);
});
test('PAY document status shares direct UC004 route ACL without opening any other gate',()=>{
    const route=fs.readFileSync(path.join(__dirname,'../../sif/public/api/factures/before-payment-document.php'),'utf8');
    assert.match(route,/SIF_UC004_TRANSITIONAL_DEV_ENABLED'\) === '1'/);
    assert.match(route,/SIF_AEAT_ENABLED'\) === '0'/);
    assert.match(route,/ManualWorkspaceSectionAcl::roles\([\s\S]*?ManualWorkspaceSectionAcl::UC004/);
    assert.match(route,/\$sifSharedDevOwner='UC004'/);
    assert.match(route,/EMESA_ABANS_COBRAMENT/);
    assert.match(route,/\$resultService->read\(\$db, \$invoice\)/);
    assert.match(route,/assertCurrentDownload/);
});

test('read-only exact-number lookup preserves the scope and never confirms',()=>{
    const lookup=src.slice(src.indexOf('function lookupUc004Result('),src.indexOf('function startUc004DocumentTracking('));
    assert.match(lookup,/action:'lookup',num_visible:number/);
    assert.match(lookup,/response.num_visible!==number/);
    assert.match(lookup,/response.recovered_result!==true/);
    assert.match(lookup,/uc004SetStep\(5\)/);
    assert.match(lookup,/selectedInscriptionIds\(\).length/);
    assert.doesNotMatch(lookup,/action:\s*['"]confirm/);
    assert.equal(ctx.uc004ResultState('pdf','REVIEW_REQUIRED')[1],'error');
    const proxy=fs.readFileSync(path.join(__dirname,'../app/ajax/alumnes/sifFacturaAbansPagarDocument.php'),'utf8');
    assert.match(proxy,/devUser\(true\)[\s\S]*assertCsrf[\s\S]*lookupBeforePayment/);
    assert.match(proxy,/assertLookupPayload/);
    const route=fs.readFileSync(path.join(__dirname,'../../sif/public/api/factures/before-payment-document.php'),'utf8');
    assert.match(route,/document_status'=>'REVIEW_REQUIRED','download_available'=>false,'document_id'=>null/);
});
