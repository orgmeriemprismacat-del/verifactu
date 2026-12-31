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
assert.ok(form.includes("locked=true")&&form.includes("origin.add(ref).prop('disabled',locked)"));
assert.ok(!form.includes('data.amount_cents=')&&!form.includes('data.payment='));
assert.ok(owner.includes('!$owner->canOperate($actor,true)'));
const circuit=owner.slice(owner.indexOf('if(Fac044UsocEntityTransfer::handles'),owner.indexOf('try{return Fac044UsocEntityInvoice::run'));
for(const k of ['acquireRequest','lockHistory','capturePreEffectBaseline','->acquire(','::run(','assertRequest','->held(','->commit(','->finish(','releaseRequest']){
    assert.ok(circuit.includes(k),k);
}
assert.ok(circuit.indexOf('->held(')<circuit.indexOf('->commit('));
for(const k of ['openssl_verify','entity_consent','approval_sha256','source_hash','target_hash',
    'UUID_FACTURA_ORIGEN','transferSource(','transferTarget(','$src[\'available_cents\']===$cents',
    '$nif($src)===$nif($dst)',"['TOTAL'])===-$cents","['STATUS']==='FINANCING_RECONCILED'",
    "['available_cents']===0","['paid_cents']===$cents"])assert.ok(transfer.includes(k),k);
assert.doesNotMatch(transfer,/INSERT INTO credit_balance|UPDATE inscripcions|INSERT INTO enrollment_fund_movement|'movement_type'=>'CHARGE'/i);
assert.ok(svc('UsocEntityRefundOwner').includes('Fac044UsocEntityTransfer::posted'));
assert.ok(svc('IndependentInvoiceCompensationOwner').includes('Fac044UsocEntityTransfer::owns'));
assert.ok(read('sif/config/pay-domain-deployment.json').includes('src/Service/Fac044UsocEntityTransfer.php'));
console.log('FAC044 USOC entity route, permissions, transaction and independent funding static contract PASS');
