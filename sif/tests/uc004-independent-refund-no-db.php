<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\IndependentInvoiceRefundLedger as Ledger;
use Prisma\Sif\Service\UsocEntityPendingRefund as Entity;
use Prisma\Sif\Service\RefundRegistrationSourceResolver as Resolver;
use Prisma\Sif\Service\RefundRegistrationTransitionalScope as Scope;
use Prisma\Sif\Service\SpecialistRecipientRectificationLines as Fiscal;
use Prisma\Sif\Exception\SifException;
foreach(['SIF_ENV'=>'development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'] as $k=>$v)putenv($k.'='.$v);
function eq(mixed $actual,mixed $expected,string $name):void{
    if($actual!==$expected)throw new RuntimeException($name.': '.json_encode($actual));
    echo "[PASS] $name\n";
}
function reject(callable $fn,string $name):void{
    try{$fn();}catch(SifException|DomainException $e){echo "[PASS] $name\n";return;}
    throw new RuntimeException($name);
}
function uid(int $id):string{return sprintf('00000000-0000-4000-8000-%012d',$id);}
$invoice=uid(1);$pay=uid(2);$credit=uid(3);$receipt=uid(4);$cash=uid(5);$other=uid(6);
$owner='NIF:B12345678';
$app=['payment'=>$pay,'credit'=>$credit,'invoice'=>$invoice,'kind'=>'USOC_ENTITY','line'=>1,'case'=>uid(7),
    'owner'=>hash('sha256','ENTITY|B12345678'),'hash'=>str_repeat('a',64),'cents'=>4000,'receipts'=>[$receipt]];
$binding=['uuid_credit'=>$credit,'owner_type'=>'ENTITY','owner_ref'=>$owner,'ownership_basis'=>'DIRECT',
    'ownership_evidence_ref'=>'accounting','consent_evidence_ref'=>null];
$part=['source_enrollment_id'=>11,'uuid_factura'=>$invoice,'amount'=>'25.00','origin_payment_uuids'=>[$receipt],
    'owner_type'=>'ENTITY','owner_ref'=>$owner,'ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'bank',
    'consent_evidence_ref'=>null,'uuid_credit'=>null,'credit_ownership_bindings'=>[$binding]];
$e=['version'=>'UC028-EXTERNAL-REFUND-v1','environment'=>'development','status'=>'SETTLED','currency'=>'EUR',
    'method'=>'TRANSFERENCIA','amount'=>'25.00','beneficiary'=>['type'=>'ENTITY','ref'=>$owner],'allocations'=>[$part]];
$account=['document'=>['payload'=>['billing'=>['nif'=>'B12345678']]],'enrollment_id'=>11,'invoice_uuid'=>$invoice,
    'entries'=>[['TIPUS_MOVIMENT'=>'CHARGE','UUID_PAYMENT'=>$cash],['TIPUS_MOVIMENT'=>'COMPENSATION','UUID_PAYMENT'=>$pay]],
    'applications'=>[$pay=>$app],'indirect_returns'=>[$pay=>1500],'available_cents'=>1000,'paid_cents'=>3500];
eq(Entity::receiptScope($account,$e)['application'],$app,'USOC exact applied credit and roots');
eq(Entity::receiptAmount($account,$e),2500,'remaining indirect quota');
reject(fn()=>Entity::receiptAmount(array_replace($account,['indirect_returns'=>[$pay=>1501]]),$e),'cannot use previously refunded application');
$foreign=$part;$foreign['origin_payment_uuids']=[$other];
reject(fn()=>Ledger::select([$app],[],$foreign,$e),'foreign physical receipt rejected');
reject(fn()=>Ledger::select([$app,array_replace($app,['payment'=>$other])],[],$part,$e),'ambiguous credit application rejected');
reject(fn()=>Ledger::select([$app],[],$part,array_replace($e,['method'=>'REDSYS'])),'indirect TPV evidence not inferred');
$direct=$part;unset($direct['credit_ownership_bindings']);$direct['origin_payment_uuids']=[$cash];$direct['amount']='10.00';
$d=array_replace($e,['amount'=>'10.00','allocations'=>[$direct]]);
eq(Entity::receiptScope($account,$d)['application'],null,'cash remains independent from compensation');
reject(fn()=>Entity::receiptAmount($account,array_replace($e,['allocations'=>[array_replace($direct,['amount'=>'25.00'])]])),'cash cannot use compensation balance');
$free=$part;$free['source_enrollment_id']=null;$free['uc004_entity_line']=1;
$freeEvidence=array_replace($e,['allocations'=>[$free]]);
$plan=(new Resolver())->receiptPlan($freeEvidence);Scope::assertPlan($freeEvidence,$plan);
eq($plan['allocations'],[['uuid_factura'=>$invoice,'amount'=>'25.00','allocation_type'=>'INVOICE_REFUND']],'non-native independent ordinal one preserves exact sum');
eq(Resolver::memberCents($freeEvidence),0,'no artificial enrollment allocation');
reject(fn()=>(new Resolver())->receiptPlan(array_replace($freeEvidence,['method'=>'REDSYS'])),'free indirect Redsys remains review');
$bad=$free;unset($bad['credit_ownership_bindings']);
reject(fn()=>(new Resolver())->receiptPlan(array_replace($freeEvidence,['allocations'=>[$bad]])),'native first ordinal cannot masquerade as independent legacy');
$mixedMember=$direct;$mixedMember['amount']='10.00';$mixedMember['uuid_factura']=uid(9);
$mixed=array_replace($freeEvidence,['amount'=>'35.00','allocations'=>[$free,$mixedMember]]);
eq(Resolver::memberCents($mixed),1000,'mixed reservation amount excludes independent line');
eq((new Resolver())->receiptPlan($mixed)['amount'],'35.00','mixed plan conserves both fiscal allocations');
$header=['TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A'];
$frozen=['relations'=>[],'lines'=>[['source_type'=>null,'total'=>'40.00'],['source_type'=>'FREE','source_id'=>null,'total'=>'20.00']]];
eq(Fiscal::isIndependentFree($frozen,$header),true,'non-native positive free lines qualify for scoped fiscal history');
$bad=$frozen;$bad['lines'][0]['total']='-5.00';
eq(Fiscal::isIndependentFree($bad,$header),false,'unallocated negative discount not attributed');
$bad=$frozen;$bad['lines'][0]['source_id']=11;
eq(Fiscal::isIndependentFree($bad,$header),false,'linked ownership not inferred');
$tpv=array_replace($freeEvidence,['method'=>'REDSYS','redsys_origin'=>['uuid_payment'=>$receipt,'ds_order'=>'1234ABC56789']]);
eq(Ledger::select([$app],[],$free,$tpv),$app,'signed TPV order selects only its applied credit');
eq((new Resolver())->receiptPlan($tpv)['amount'],'25.00','TPV free-line evidence retains exact allocation');
$bad=$tpv;$bad['redsys_origin']['uuid_payment']=$other;
reject(fn()=>Ledger::select([$app],[],$free,$bad),'cannot use another physical order');
$bad=$tpv;$bad['allocations'][0]['origin_payment_uuids']=[$receipt,$other];
reject(fn()=>Ledger::select([$app],[],$free,$bad),'TPV receipt cannot merge unrelated physical orders');
$assigned=$free;$assigned['owner_ref']='NIF:B87654321';$assigned['ownership_basis']='ASSIGNMENT';$assigned['consent_evidence_ref']='signed assignment';
$assigned['credit_ownership_bindings'][0]['owner_ref']=$assigned['owner_ref'];
$assigned['credit_ownership_bindings'][0]['ownership_basis']='ASSIGNMENT';$assigned['credit_ownership_bindings'][0]['consent_evidence_ref']='signed credit assignment';
$assigned['uuid_factura']=uid(9);$assigned['credit_ownership_bindings'][0]['uuid_credit']=uid(10);
$combined=array_replace($freeEvidence,['amount'=>'50.00','allocations'=>[$free,$assigned]]);
eq(count((new Resolver())->receiptPlan($combined)['allocations']),2,'one bank receipt retains two explicitly distinct owners and fiscal roots');
$bad=$combined;$bad['allocations'][1]['credit_ownership_bindings'][0]['consent_evidence_ref']=null;
reject(fn()=>(new Resolver())->receiptPlan($bad),'intermediate owner consent cannot be omitted');
$bad=$combined;$bad['allocations'][1]['consent_evidence_ref']=null;
reject(fn()=>(new Resolver())->receiptPlan($bad),'source owner consent cannot be omitted');
$native=$assigned;unset($native['credit_ownership_bindings']);$native['uc004_entity_line']=2;
eq((new Resolver())->receiptPlan(array_replace($freeEvidence,['allocations'=>[$native]]))['amount'],'25.00','native line may return to explicitly authorized other beneficiary');
reject(fn()=>(new Resolver())->receiptPlan(array_replace($freeEvidence,['method'=>'REDSYS','allocations'=>[$native]])),'TPV third party not inferred from assignment');
putenv('SIF_ENV=production');
eq(Fiscal::isIndependentFree($frozen,$header),false,'no new production path');
reject(fn()=>Scope::assertPlan($freeEvidence,$plan),'indirect transitional path requires existing qualified DEV fence');
echo "Independent refund and fiscal scope: 28 PASS / 0 FAIL\n";
