'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.resolve(__dirname,'../..',f),'utf8');
const js=read('intranet/public/js/alumnes-mostrar-alumne.js');
const form=js.slice(js.indexOf('function mountEntityReassignment('),js.indexOf('function mountUsocEntityInvoice('));
const http=read('intranet/app/ajax/alumnes/consulta.php'),bridge=read('intranet/app/IntranetEnrollmentWalletReader.php');
const svc=n=>read('sif/src/Service/'+n+'.php');
const transfer=svc('Fac044UsocEntityTransfer');
const owner=svc('PendingRefundRuntimeOwner');
for(const op of ['preview','confirm','recover']){
    const action='usoc_entity_transfer_'+op;
    assert.ok(http.includes("'"+action+"'"));
    assert.ok(bridge.includes("'"+action+"'=>'"+op+"_usoc_entity_transfer'"));
    assert.ok(transfer.includes("'"+op+"_usoc_entity_transfer'"));
    assert.ok(form.includes("send('"+op+"')"));
}
assert.ok(form.includes('data.review_token=reviewed.review_token')&&form.includes('window.confirm('));
assert.ok(form.includes("locked=true")&&form.includes("origin.add(ref).add(amount).prop('disabled',locked)"));
assert.ok(form.includes('if(cents!==null)data.amount_cents=cents')&&!form.includes('data.payment='));
assert.ok(owner.includes('!$owner->canOperate($actor,true)'));
const circuit=owner.slice(owner.indexOf('if(Fac044UsocEntityTransfer::handles'),owner.indexOf('try{return Fac044UsocEntityInvoice::run'));
for(const k of ['acquireRequest','lockHistory','capturePreEffectBaseline','->acquire(','::run(','assertRequest','->held(','->commit(','->finish(','releaseRequest']){
    assert.ok(circuit.includes(k),k);
}
assert.ok(circuit.indexOf('->held(')<circuit.indexOf('->commit('));
for(const k of ['approval_sha256','source_hash','target_hash',
    'UUID_FACTURA_ORIGEN','transferSource(','transferTarget(','$cents<=$maximum',
    '$nif($src)===$nif($dst)',"['TOTAL'])===-$src['total_cents']","'ENTITY_PARTIAL':'FINANCING_RECONCILED'",
    "['available_cents']===$remaining","['paid_cents']===$dst['paid_cents']+$cents"])assert.ok(transfer.includes(k),k);
assert.doesNotMatch(transfer,/INSERT INTO credit_balance|UPDATE inscripcions|INSERT INTO enrollment_fund_movement|'movement_type'=>'CHARGE'/i);
assert.ok(svc('UsocEntityRefundOwner').includes('Fac044UsocEntityTransfer::posted'));
assert.ok(svc('IndependentInvoiceCompensationOwner').includes('Fac044UsocEntityTransfer::owns'));
assert.ok(read('sif/config/pay-domain-deployment.json').includes('src/Service/Fac044UsocEntityTransfer.php'));
console.log('FAC044 USOC entity route, permissions, transaction and independent funding static contract PASS');

const matches=require('node:vm').runInNewContext(js.slice(js.indexOf('function matchesEntityReview('),
    js.indexOf('function mountEntityReassignment('))+'\nmatchesEntityReview');
const before={request_id:'11111111-1111-4111-8111-111111111111',origin:43,destination:42,
    status:'REVIEW',amount_cents:5000,review_token:'a'.repeat(64)};
const receipt={...before,status:'APPLIED',payment:'22222222-2222-4222-8222-222222222222',scope_sha256:before.review_token};
delete receipt.review_token;
assert.ok(matches(before,null)&&matches(receipt,before)&&matches(receipt,null));
for(const changed of [{amount_cents:4999},{scope_sha256:'b'.repeat(64)},{payment:'invalid'},
    {origin:44},{destination:45},{request_id:'another'},{status:'UNKNOWN'}]){
    assert.equal(matches({...receipt,...changed},before),false);
}
assert.equal(matches({...before,review_token:'c'.repeat(64)},before),false);
assert.ok(form.includes('submitted=reviewed')&&form.includes('matchesEntityReview(r,submitted)'));
assert.ok(transfer.includes("hash_equals(self::originalToken($done),$cmd['review_token'])"));
console.log('USOC confirmation and recovery scope matching PASS');

const cents=require('node:vm').runInNewContext(js.slice(js.indexOf('function entityTransferCents('),
    js.indexOf('function mountEntityReassignment('))+'\nentityTransferCents');
for(const [input,expected] of [['',null],['0,01',1],['12,3',1230],['9.99',999],[' 20 ',2000],
    ['9999999999,99',999999999999],['0',false],['-1',false],['1e2',false],['1,005',false],['1.000,00',false]]){
    assert.equal(cents(input),expected,input);
}
for(const field of ['remaining_cents','pending_cents']){
    assert.ok(bridge.includes(field)&&form.includes(field)&&transfer.includes(field));
}
assert.ok(form.includes("kind==='recover'?null:entityTransferCents"));
assert.ok(transfer.includes("$visited===count($nodes)")&&transfer.includes("$received-$spent-$nodes[$id]['refunded']"));
assert.ok(svc('UsocEntityPendingRefund').includes("['funding'][$part['origin_payment_uuids'][0]]"));
console.log('USOC partial amounts and residuals PASS');
const choose=require('node:vm').runInNewContext(js.slice(js.indexOf('function entityTransferCents('),
    js.indexOf('function mountEntityReassignment('))+'\nentityFundingSelection');
const sources={a:500,b:250};
assert.deepEqual({...choose(sources,{a:'1,50',b:'2'},350)},{a:150,b:200});
assert.deepEqual({...choose(sources,{a:'',b:'2'},200)},{b:200});
for(const invalid of [{a:'2,01'}, {a:'1,99'}, {a:'-1',b:'3'}, {c:'2'}, {a:'1.999'}]){
    assert.equal(choose(sources,invalid,200),null);
}
assert.equal(choose(sources,{b:'2.51'},251),null);
assert.ok(form.includes('data.funding=entityFundingSelection')&&form.includes("on('input',clearSplit)"));
console.log('USOC manual source allocation PASS');

assert.ok(svc('IndependentInvoiceCompensationOwner').includes('UsocEntityRefundOwner::assertRoute($db,$payload,reassignedOnly:true)'));
assert.ok(svc('UsocEntityRefundOwner').includes("&&$part['amount']===$payload['amount']"));
for(const code of [http,bridge,form])assert.ok(code.includes('usoc_entity_transfer_history'));
assert.ok(js.slice(js.indexOf('function read('),js.indexOf('function write(')).includes('usoc_entity_transfer_history'));
const history=transfer.slice(transfer.indexOf('public static function history('),transfer.indexOf('private static function pair('));
for(const marker of ['pending_refund_access',"$event['actor']!==$actor",'self::posted','StudentWalletFamilyEvidence::discover','findByInscriptionAndIdpag'])
    assert.ok(history.includes(marker),marker);
assert.doesNotMatch(history,/INSERT INTO|UPDATE [a-z_]+ SET|registerPayment|->commit\(/i);
assert.ok(form.includes('sequence!==historyVersion')&&form.includes('refreshWalletAfterEffect(view)'));
console.log('USOC authorized receipt history and refresh PASS');
for(const code of [form,bridge,transfer]){
    assert.ok(code.includes('FAC044_USOC_STUDENT_FUNDS_V1'));
    assert.ok(!code.includes('approval_status'));
}
assert.ok(!transfer.includes('approvalStatus(')&&!transfer.includes('entity_consent'));
assert.ok(transfer.includes('self::canReadReceipt($db,$scope,$actor)')&&transfer.includes('self::canReadReceipt($db,$body,$actor)'));
assert.ok(form.includes('paid.total_cents'));
assert.ok(circuit.indexOf('lockHistory')<circuit.indexOf('::replay('));
assert.ok(circuit.indexOf('::replay(')<circuit.indexOf('capturePreEffectBaseline'));
assert.ok(bridge.includes("$action==='usoc_entity_transfer_recover'&&($r['status']??null)==='NOT_FOUND'"));
assert.ok(form.includes("locked&&kind!=='recover'")&&form.includes("preview.prop('disabled',locked)"));
const missing=form.slice(form.indexOf("if(kind==='recover'&&r.status==='NOT_FOUND')"),form.indexOf("if(r.status==='SELECT_FUNDING'"));
assert.match(missing,/submitted=null;locked=false;reset\(\)/);
assert.doesNotMatch(missing,/send\(|write\(|ref\.val\(/);
assert.match(bridge,/unset\(\$r\['_http_status'\]\);\s*if\(\$action==='usoc_entity_transfer_recover'/);
assert.ok(transfer.includes('self::canReadReceipt($db,$event,$actor)')&&transfer.includes('self::canReadReceipt($db,$done,$actor)'));
assert.ok(history.includes('c.origin_key=?')&&history.includes("'UC013|ENTITY|'.$event['source']"));

const combinedMatches=require('node:vm').runInNewContext(js.slice(js.indexOf('function matchesEntityReview('),
    js.indexOf('function mountEntityReassignment('))+'\nmatchesCombinedUsoc');
const combinedPlan={origin:43,destination:42,request_id:'request',student_cents:3000,entity_cents:7000,
    remaining_cents:0,invoice_cents:7000,key:'a'.repeat(64)};
const entityBill={uuid_factura:'bill',total:'70.00'};
const combinedReview={ok:true,policy:'FAC044_USOC_STUDENT_FUNDS_V1',status:'REVIEW',id:42,destination:42,origin:43,
    request_id:'request',target_invoice:'bill',amount_cents:7000,pending_cents:0,remaining_cents:0,
    review_token:'b'.repeat(64),combined_key:combinedPlan.key};
assert.equal(combinedMatches(combinedPlan,entityBill,combinedReview),true);
for(const [field,value] of Object.entries({status:'APPLIED',origin:45,destination:46,request_id:'other',
    amount_cents:6999,remaining_cents:1,pending_cents:1,combined_key:'c'.repeat(64),target_invoice:'another',review_token:null})){
    assert.equal(combinedMatches(combinedPlan,entityBill,{...combinedReview,[field]:value}),false,field);
}
assert.equal(combinedMatches(combinedPlan,{...entityBill,total:'69.99'},combinedReview),false);
assert.ok(transfer.includes("direct['status']==='ACKNOWLEDGED'")&&transfer.includes("hash_equals($plan['key'],$joint)"));
console.log('USOC 30 + 70 combined review and stale invoice checks PASS');

const splitSelection=require('node:vm').runInNewContext(js.slice(js.indexOf('function entityTransferCents('),
    js.indexOf('function entityFundingSelection('))+js.slice(js.indexOf('function combinedFundingSelection('),
    js.indexOf('function combinedFundingForm('))+'\ncombinedFundingSelection');
const choices={available:{a:5000,b:4000},limit:7000};
assert.equal(splitSelection(choices,{a:'40',b:'30,00'}).total,7000);
assert.equal(splitSelection(choices,{a:'',b:'0,01'}).total,1);
for(const values of [{a:'50,01'},{b:'41'},{a:'40,01',b:'30'},{c:'2'},{a:'-1'},{a:'1.234'},{}])
    assert.equal(splitSelection(choices,values),null);
const withParts={...combinedPlan,funding:{a:4000,b:3000}};
assert.equal(combinedMatches(withParts,entityBill,{...combinedReview,funding:{b:3000,a:4000}}),true);
assert.equal(combinedMatches(withParts,entityBill,{...combinedReview,funding:{a:3000,b:4000}}),false);
assert.equal(combinedMatches(withParts,entityBill,combinedReview),false);
console.log('USOC split limits and unchanged confirmation PASS');

const resume=require('node:vm').runInNewContext(js.slice(js.indexOf('function usocResumeAction('),
    js.indexOf('function mountEntityReassignment('))+'\nusocResumeAction');
const original={destination:42,request_id:'abc',student_cents:3000,entity_cents:7000};
const ack={ok:true,id:42,request_id:'abc',status:'ACKNOWLEDGED'};
for(const phase of ['INVOICE_PENDING','TRANSFER_PENDING','APPLIED']){
    const reply={...ack,combined_usoc:{...original,phase}};
    assert.equal(resume(original,reply),phase);
    assert.equal(resume(original,{...reply,id:43}),null);
    assert.equal(resume(original,{...reply,request_id:'other'}),null);
    assert.equal(resume(original,{...reply,combined_usoc:{...reply.combined_usoc,entity_cents:7001}}),null);
}
assert.equal(resume(original,{...ack,status:'PROJECTION_PENDING'}),'PROJECTION_PENDING');
assert.equal(resume(original,{...ack,combined_review:true}),null);
const openResume=require('node:vm').runInNewContext(js.slice(js.indexOf('function openUsocContinuation('),
    js.indexOf('function usocResumeAction('))+'\nopenUsocContinuation',{
    mountEntityReassignment:(_v,_d,c)=>c.automatic?'unsafe':'receipt',
    mountUsocEntityInvoice:()=>'invoice'
});
assert.equal(openResume(null,null,{phase:'APPLIED'}),null);
assert.equal(openResume(null,null,{phase:'TRANSFER_PENDING'}),'receipt');
assert.equal(openResume(null,null,{phase:'INVOICE_PENDING'}),'invoice');
console.log('USOC pending recovery without automatic submission PASS');
