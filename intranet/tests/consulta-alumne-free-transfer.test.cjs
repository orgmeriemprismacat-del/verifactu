'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'../..',f),'utf8');
const ui=read('intranet/public/js/alumnes-mostrar-alumne.js');
const reader=read('intranet/app/IntranetEnrollmentWalletReader.php');
const endpoint=read('intranet/app/ajax/alumnes/consulta.php');
const owner=read('sif/src/Service/PendingRefundRuntimeOwner.php');
const transfer=read('sif/src/Service/StudentWalletDirectTransfer.php');
const projector=read('sif/src/Service/TransitionalEnrollmentPaymentProjection.php');
const route=read('sif/public/api/payments/pending-refunds.php');
const part=ui.slice(ui.indexOf('function mountFreeWalletTransfer'),ui.indexOf('// Incorporate ONLY'));
assert(part.includes("status.text('Sol·licitud preparada, sense autorització. No s’ha mogut cap import.')"));
assert(part.includes("d.executable!==false"));
assert(part.includes("call('wallet_transfer_confirm'") && part.includes('window.confirm(') && part.includes('review_token:r.review_token'));
assert(part.includes("call('wallet_transfer_recover'") && part.includes('var cmd=recoveryIdentity(data);'));
const recoveryIdentity=require('node:vm').runInNewContext(part.slice(part.indexOf('function recoveryIdentity('),
    part.indexOf('function call(action,data,done,mutate)'))+'\nrecoveryIdentity');
const recoveryFields={id:'42',dni:'TEST',direction:'IN',counterpart:'43',request_id:'request'};
assert.deepEqual({...recoveryIdentity({...recoveryFields,reason:'note',amount_cents:3000,review_token:'token',
    usoc_funding:{one:2500,two:4500}})},recoveryFields);
assert(part.includes('trackModalMutation(write(action,data))')&&part.includes('academicDetailVersion')&&part.includes('box[0].isConnected'));
assert(ui.includes('freeTransfer=mountFreeWalletTransfer(view,detail,spec[1])'));
assert(reader.includes('IntranetStudentConsultationAccess::requireEditPermission($user)')&&reader.includes('PendingRefundInbox::writable($actor,$roles)'));
assert(reader.includes('foreach ([$id,$counterpart] as $n) IntranetEnrollmentEconomicHistory::assertEnrollment($n,$dni)'));
assert(endpoint.includes("'wallet_transfer_preview', 'wallet_transfer_draft']")&&endpoint.includes("'wallet_transfer_confirm', 'wallet_transfer_recover']"));
assert(route.includes('resolveFull($identity)')&&route.includes('$owner->walletTransfer($db,$identity,$cmd)'));
assert(owner.includes('StudentWalletDirectTransfer::acquireRequest')&&owner.includes('StudentWalletDirectTransfer::releaseRequest'));
assert(owner.includes('capturePreEffectBaseline($sif,$web,$ids,$families)')&&owner.includes('StudentWalletDirectTransfer::freshPlan'));
assert(transfer.includes('openssl_verify(')&&transfer.includes('FAC044_FREE_SCOPED_APPROVAL_V1'));
assert(transfer.includes("'executable'=>false")&&transfer.includes('readPrivateFile')&&transfer.includes('PendingRefundScopedTransfer::writeSealed'));
assert(transfer.includes('PendingRefundCases::availabilityForLots')&&transfer.includes('TransitionalEnrollmentMultiInvoiceScopePlan::prepare'));
assert(transfer.includes('verifyDurableMultiScopeInTransaction')&&projector.includes('StudentWalletDirectTransfer::children'));
assert(!/INSERT INTO (pending_refund_case|payment_transaction|factura)\b/i.test(transfer));
const deployment=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const name of ['StudentWalletDirectTransfer','StudentWalletFamilyEvidence','CourseDestinationConsent','NativeCourseCancellationProjectionOwner',
    'NativeCourseCancellationReservation','CourseCancellationPendingDecision','PendingRefundCourseCancellationHandoffProvider',
    'PendingRefundRetentionEvidenceProvider','EnrollmentCancellationReservation','PendingRefundBankReceiptEvidence'])
    assert(deployment.sifFiles.includes('src/Service/'+name+'.php'),name);
assert(owner.includes('StudentWalletFamilyEvidence::transferLockIds')&&owner.includes('StudentWalletFamilyEvidence::transferEvidence'));
assert(projector.includes('StudentWalletDirectTransfer::assertSharedProjection')&&projector.includes('FAC044_SHARED_PROJECTION'));
assert(ui.includes("view.attr('data-wallet-kind')==='GIFT_ENTITLEMENT'"));
assert(ui.includes("view.find('[data-wallet-action=\"OUT\"],[data-wallet-action=\"IN\"]').prop('disabled',true)"));
assert(part.includes('FAC044_FREE_FISCAL_REQUEST_V2')&&part.includes('aquesta mateixa referència'));
assert(reader.includes('FAC044_FREE_FISCAL_REQUEST_V2'));
assert(transfer.includes('StudentWalletFiscalHandoff::facts')&&transfer.includes('StudentWalletFiscalHandoff::record')&&transfer.includes('StudentWalletFiscalHandoff::verify'));
assert(deployment.sifFiles.includes('src/Service/StudentWalletFiscalHandoff.php'));
assert(deployment.sifFiles.includes('src/Service/HistoricalCompensationFiscalAttribution.php'));
const native=read('sif/src/Service/StudentWalletFiscalProducer.php');
assert(native.includes('FiscalCorrectionCaseRuntime::make')&&native.includes('->issueInvoice(')&&native.includes('FAC044_FISCAL_PREPARED')&&native.includes('FAC044_FISCAL_READY'));
assert(owner.includes('StudentWalletFiscalProducer::execute')&&owner.includes('StudentWalletFiscalProducer::ready')&&owner.includes('FISCAL_REVIEW'));
assert(part.includes('FISCAL_REVIEW')&&part.includes('FISCAL_READY')&&part.includes('Els diners encara no es mouran'));
assert(deployment.sifFiles.includes('src/Service/StudentWalletFiscalProducer.php')&&deployment.sifFiles.includes('src/Service/HistoricalReceiptExactPartition.php'));
console.log('Free wallet transfer: read-only draft, exact signed confirmation, original receipt recovery, flags and owner boundaries PASS');

// Execute the production formatter without the unrelated signed-review callback.
const usocSource=ui.slice(ui.indexOf('function firstUsocTransferMessage('),ui.indexOf('function mountFreeWalletTransfer('));
const quotaMessage=require('node:vm').runInNewContext(ui.match(/function balanceCurrency[^\n]+/)[0]+'\n'+usocSource+'\nfirstUsocTransferMessage');
const quota={student_cents:1000,entity_cents:7555,requires_native_fiscal_issue:true};
const usocDraft={schema:'FAC044_FREE_FISCAL_REQUEST_V2',first_usoc_student:quota};
assert.match(quotaMessage(usocDraft,1000),/10,00\s*€.*75,55\s*€.*cap ingrés bancari/);
assert.match(quotaMessage(usocDraft,999),/9,99.*0,01/);
assert.equal(quotaMessage(usocDraft,1001),null);
const joint={schema:'FAC044_MULTI_ORIGIN_REQUEST_V1',first_usoc_student:{...quota,before_cents:350}};
assert.match(quotaMessage(joint,650),/10,00.*6,50.*0,00.*75,55/);
assert.equal(quotaMessage(joint,651),null);
assert.equal(quotaMessage({...joint,first_usoc_student:{...quota,before_cents:-1}},1000),null);
assert.equal(quotaMessage({...usocDraft,schema:'FAC044_FREE_SCOPED_REQUEST_V1'},1000),null);
for(const invalid of [null,{...quota,entity_cents:0},{...quota,entity_cents:1.5},{...quota,requires_native_fiscal_issue:false}])
    assert.equal(quotaMessage({...usocDraft,first_usoc_student:invalid},1000),null);
assert(part.includes('firstUsocTransferMessage(d,cents)'));
assert.equal(deployment.sifFiles.filter(f=>f==='src/Service/Fac044UsocStudentTransfer.php').length,1);
for(const guard of ['beginTransaction','commit']){
    const line=route.split('\n').find(l=>l.includes('$db->'+guard+'()')&&l.includes('!$walletTransfer'));
    assert(line && line.includes('!$walletMulti') && line.includes('!$usocInvoice'));
}
console.log('USOC transfer quota, PAY packaging and both FAC044 transaction guards PASS');

// Exercise the actual modal policy in both directions. Amounts are cents.
const limit=require('node:vm').runInNewContext(
    ui.slice(ui.indexOf('function combineBalance('),ui.indexOf('function otherWalletSources('))+
    usocSource+'\nwalletTransferLimit');
for(const direction of ['OUT','IN']){
    const args=direction==='OUT'?['OUT','42','43']:['IN','43','42'];
    const snapshot={available:{42:5000,43:0},scopes:{42:8,43:9},balances:{}};
    const cap=(proof=null)=>limit(...args,snapshot,proof,5000);
    for(const [pending,expected] of [[10000,5000],[2000,2000],[1,1],[0,0]]){
        snapshot.balances[43]={id:43,status:'SIF_VERIFIED',total_cents:10000,paid_cents:10000-pending,pending_cents:pending};
        assert.equal(cap(),expected);
    }
    snapshot.balances[43]={status:'REVIEW',pending_cents:null};
    assert.equal(cap(),null);
    snapshot.balances[43]={status:'RECEIPTS_MATCHED',total_cents:5000,paid_cents:0,pending_cents:5000};
    if(direction==='IN')assert.equal(cap({status:'SIF_VERIFIED',total_cents:5000,paid_cents:1,pending_cents:4999}),null);
    snapshot.available[43]='GIFT';assert.equal(cap(),0);
    snapshot.available[43]=0;snapshot.scopes[43]=8;assert.equal(cap(),0);
    delete snapshot.scopes[43];assert.equal(cap(),null);
    assert.equal(limit(...args,null,null,5000),null);
}
console.log('FAC044 transfer ceilings, gifts, shared scopes and conflicting debt PASS');

// Execute the button callback itself, including decimal formatting.
const clickCode=part.slice(part.indexOf("full.on('click'"),part.indexOf("amount.on('input',remainder)"));
for(const [pending,expected] of [[10000,'50,00'],[2000,'20,00'],[1,'0,01'],[0,null]]){
    let filled=null;
    const snapshot={available:{42:5000,43:0},scopes:{42:8,43:9},balances:{43:{status:'SIF_VERIFIED',pending_cents:pending}}};
    require('node:vm').runInNewContext(clickCode,{
        full:{on:(ev,cb)=>cb()},counterpart:{val:()=>'43'},remainder:()=>{},
        transferLimit:other=>limit('OUT','42',other,snapshot,null,5000),
        amount:{val:value=>{filled=value;return {trigger:()=>{}}}}
    });
    assert.equal(filled,expected);
}

const vmWallet=require('node:vm');
const ajaxWallet=vmWallet.runInNewContext(ui.slice(ui.indexOf('function read('),ui.indexOf('function val(selector)'))+
    '\n({read,write})',{api:'/test',csrf:'', $:{ajax:options=>options}});
for(const flow of ['wallet_transfer','wallet_multi_origin','gift_right','gift_course','usoc_entity_transfer','usoc_student_invoice','usoc_entity_invoice']){
    for(const step of ['confirm','recover'])assert.equal(ajaxWallet.write(flow+'_'+step,{}).timeout,45000);
    assert.equal(ajaxWallet.read(flow+'_preview',{}).timeout,25000);
    if(!flow.startsWith('usoc'))assert.equal(ajaxWallet.read(flow+'_draft',{}).timeout,25000);
}
assert.equal(ajaxWallet.write('unrelated',{}).timeout,0);
const recheckWallet=part.slice(part.indexOf('function selectionStillValid('),part.indexOf('function renderTransferPreview('));
for(const direction of ['OUT','IN']){
    const data={direction,counterpart:'42',request_id:'abc',amount_cents:500};
    const scope={direction,fixed:false,request:{val:()=>'abc'},counterpart:{val:()=>'42'},enteredCents:()=>500,
        transferLimit:()=>500,view:{attr:k=>k==='data-wallet-kind'?'CALCULATED':'0'}};
    const check=vmWallet.runInNewContext(recheckWallet+'\nselectionStillValid',scope);
    assert(check(data,500));
    for(const change of [{counterpart:'44'},{request_id:'def'},{direction:'other'}])assert(!check({...data,...change},500));
    assert(!check(data,501));
    scope.transferLimit=()=>499;assert(!check(data,500));
    scope.transferLimit=()=>null;assert(!check(data,500));
    scope.fixed=true;assert(check(data,500));assert(!check({...data,request_id:'other'},500));
}
for(const flow of ['wallet_case','wallet_intake','wallet_retention','withdrawal_transfer']){
    assert.equal(ajaxWallet.read(flow+'_preview',{}).timeout,25000);
    assert.equal(ajaxWallet.write(flow+'_confirm',{}).timeout,45000);
}
assert(part.includes('Motiu o acord') && part.includes('reason:note') && part.includes('Cancel·la'));
assert(transfer.includes("$body['reason']=$audit['wallet_reason']") && reader.includes("$cmd['reason']=trim($input['reason'])"));
assert(transfer.includes("'target_after_cents'=>$after") && transfer.includes('self::verifiedTarget($db,$web,$target,$baseline,$targetEvidence)'));
