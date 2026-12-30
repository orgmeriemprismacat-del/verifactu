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

test('both fiscal PDF actions share the exact authorized document and availability; no UC001 dependency',()=>{
    const result=src.slice(src.indexOf('const actions=$(\'<div>\').addClass(\'uc004-result-actions\')'),src.indexOf('function lookupUc004Result'));
    assert.match(result,/button\('Veure factura','uc004-view-document'/);
    assert.match(result,/downloadUc004Document\(uc004IssuedUuid,id,true\)/);
    assert.doesNotMatch(result,/\/alumnes\/factura\/#\/uuid/);
    const refresh=src.slice(src.indexOf('function refreshUc004DocumentStatus()'),src.indexOf('function downloadUc004Document'));
    assert.match(refresh,/#uc004-download-document, #uc004-view-document/);
    const download=src.slice(src.indexOf('function downloadUc004Document'),src.indexOf("window.addEventListener('pagehide'"));
    assert.match(download,/window.open\('about:blank', '_blank'\)/);
    assert.match(download,/popup.opener = null/);
    assert.match(download,/serverUuid !== uuid/);
    assert.match(download,/popup.location.replace\(url\)/);
    assert.match(download,/if \(popup && !opened && !popup.closed\) popup.close\(\)/);
    assert.doesNotMatch(download,/iframe|action:\s*['"]confirm/);
});

test('UC004 link continuation is isolated from generic mail and validates bearer before checkout owner selection',()=>{
    const read=p=>fs.readFileSync(path.join(__dirname,'../../',p),'utf8');
    const factory=read('sif/src/Database/ConnectionFactory.php');
    const checkout=read('sif/public/api/invoice-payment/checkout.php');
    const mail=read('sif/src/Service/ManualWorkspaceInvoiceMail.php');
    assert.match(factory,/makeUc004MailCollectionSessions[\s\S]*?PHP_SAPI!==\'cli\'[\s\S]*?directEnabled\(\)[\s\S]*?InvoicePaymentLinkRuntime::enabled\(\)/);
    assert.match(factory,/directUc004CheckoutSessions[\s\S]*?InvoicePaymentLinkToken::verify[\s\S]*?\$proof\[\'version\'\][\s\S]*?GroupedUc004Coverage::isCandidateKey/);
    assert.match(checkout,/directUc004CheckoutSessions\(\$cfg,\$db,\$token\)[\s\S]*?->checkout\(/);
    assert.match(mail,/Original linked delivery reservation unavailable[\s\S]*?readVerified[\s\S]*?\$directUc004Collection\(\)/);
    assert.match(mail,/\$directRecovery[\s\S]*?\!\$allowPublish[\s\S]*?publishAfterIssue/);
    assert.match(mail,/if\(\$directRecovery\)\{[\s\S]*?WAIT_SETTLEMENT/);
});


test('current mail/link evidence cannot silently fall back to the issuance snapshot',()=>{
    assert.equal(ctx.uc004ResultStatusIncomplete({document_status:'READY'}),true);
    const pending={document_status:'READY',payment_status:'PENDING',mail_delivery:{status:'QUEUED',primary_status:'SENT',copy_status:'SENT'},invoice_payment_link:{state:'NOT_CREATED'},invoice_payment_link_publication_enabled:true};
    assert.equal(ctx.uc004ResultStatusIncomplete(pending),false);
    assert.equal(ctx.uc004ResultWaiting(pending),true);
    assert.equal(ctx.uc004ResultWaiting({...pending,invoice_payment_link_publication_enabled:false}),false);
    assert.equal(ctx.uc004ResultWaiting({...pending,invoice_payment_link:{state:'ACTIVE'}}),false);
    assert.equal(ctx.uc004ResultStatusIncomplete({...pending,mail_delivery:{status:'QUEUED'}}),true);
    const render=src.slice(src.indexOf('function uc004RenderResultStatuses'),src.indexOf('function renderUc004IssuedInvoice'));
    assert.doesNotMatch(render,/if\(initial \|\| response\.(mail_delivery|invoice_payment_link)\)/);
    assert.match(src,/const waiting=incomplete \|\| uc004ResultWaiting\(response\)/);
    const focus=src.slice(src.indexOf('function uc004RefreshVisibleResult'),src.indexOf("window.addEventListener('pagehide'"));
    assert.match(focus,/uc004DocumentPollController !== null/);
    assert.match(focus,/refreshUc004DocumentStatus\(\)/);
    assert.doesNotMatch(focus,/confirm|publishAfterIssue/);
});

test('checkout reads the persisted root using exact UUID equality across collations',()=>{
    const factory=fs.readFileSync(path.join(__dirname,'../../sif/src/Database/ConnectionFactory.php'),'utf8');
    assert.match(factory,/JOIN factura f ON BINARY f\.UUID_FACTURA=BINARY l\.UUID_FACTURA/);
    const status=fs.readFileSync(path.join(__dirname,'../../sif/src/Service/Uc004IssuedResultStatus.php'),'utf8');
    assert.match(status,/invoice_payment_link_publication_enabled'\] = InvoicePaymentLinkRuntime::enabled\(\)/);
    assert.doesNotMatch(status,/publishAfterIssue|InvoicePaymentLinkToken::sign/);
});

test('same-label billing entities remain distinct without changing their IDs',()=>{
    const options=ctx.uc004EntityOptions([{id:9,label:'Entitat A'},{id:22,label:'Entitat A'},{id:3,label:'Entitat B'}]);
    assert.deepEqual(JSON.parse(JSON.stringify(options)),[{id:9,label:'Entitat A · Ref. 9'},{id:22,label:'Entitat A · Ref. 22'},{id:3,label:'Entitat B'}]);
});
test('unpublished link distinguishes pending from explicitly disabled and unknown',()=>{
    const response={invoice_payment_link:{state:'NOT_CREATED'},payment_status:'PENDING'};
    assert.equal(ctx.uc004ResultLinkState({...response,invoice_payment_link_publication_enabled:true}),'AWAITING_PUBLICATION');
    assert.equal(ctx.uc004ResultLinkState({...response,invoice_payment_link_publication_enabled:false}),'PUBLICATION_DISABLED');
    assert.equal(ctx.uc004ResultLinkState(response),'NOT_CREATED');
    assert.equal(ctx.uc004ResultLinkState({...response,invoice_payment_link:{state:'ACTIVE'}}),'ACTIVE');
});
test('search clears previous candidates before requesting authoritative results',()=>{
    assert.match(src,/\$\('#resultats-cerca'\)\.off\(\)\.empty\(\)\.attr\('aria-busy', 'true'\)/);
    const proxy=fs.readFileSync(path.join(__dirname,'../app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php'),'utf8');
    assert.match(proxy,/devUser\(true\)[\s\S]*uc004SearchCoverage\([\s\S]*array_column\(\$rows, 'id'\)[\s\S]*array_filter[\s\S]*SifUc004InscriptionSearchHtml::render/);
});

test('deferred original mail schedule is shown without claiming send or cause',()=>{
    const mail={status:'QUEUED',primary_status:'PENDING',copy_status:'SENT',primary_queue_state:'DEFERRED',primary_next_attempt_at:'2026-12-30T18:31:02+01:00'};
    const note=ctx.uc004ResultWaitNote({mail_delivery:mail,invoice_payment_link:{state:'NOT_CREATED'}});
    assert.match(note,/còpia d’arxiu consta acceptada/);
    assert.match(note,/següent intent programat:.*18:31/);
    assert.doesNotMatch(note,/correu enviat|publicat correctament/);
    assert.doesNotMatch(ctx.uc004ResultWaitNote({mail_delivery:{...mail,primary_status:'SENT'}}),/següent intent/);
    assert.doesNotMatch(ctx.uc004ResultWaitNote({mail_delivery:{...mail,primary_next_attempt_at:'<script>'}}),/següent intent|script/);
    assert.match(ctx.uc004ResultWaitNote({mail_delivery:{...mail,primary_queue_state:'UNKNOWN'}}),/programació no acreditada/);
    assert.match(ctx.uc004ResultWaitNote({mail_delivery:mail,invoice_payment_link:{state:'REVIEW_REQUIRED'}}),/no tornis a emetre/);
});
test('mixed deploy with no publication gate cannot attest complete status',()=>{
    const response={document_status:'READY',payment_status:'PENDING',mail_delivery:{status:'QUEUED',primary_status:'SENT',copy_status:'SENT'},invoice_payment_link:{state:'NOT_CREATED'}};
    assert.equal(ctx.uc004ResultStatusIncomplete(response),true);
    assert.equal(ctx.uc004ResultStatusIncomplete({...response,invoice_payment_link_publication_enabled:false}),false);
});
