<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualExternalTpvReceipt as R;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as P;
use Prisma\Sif\Service\Uc002WebPaymentDatePostcondition as D;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void {try{$fn();}catch(SifException|DomainException){return;}throw new RuntimeException($label);}
$p=['ds_order'=>'000012345678','recipient_nif'=>'12345678Z','operation_reference'=>'RECEIPT-TEST',
    'amount'=>'60.00','movement_date'=>'2025-01-01 10:00:00','merchant_code'=>'123456789','terminal'=>'001',
    'bank_reference'=>'BANK-TEST','bank_hash'=>str_repeat('b',64),'commercial_hash'=>str_repeat('c',64),
    'verified_at'=>'2025-01-02 10:00:00','bank_settled'=>true,'commercial_confirmed'=>true,'inscription_id'=>123,'idpag'=>456];
R::validate($p);$charge=R::payload($p);
check($charge['method']==='REDSYS'&&$charge['source_channel']==='RECONCILIATION'&&$charge['movement_type']==='CHARGE'
    &&$charge['idpag']===456&&$charge['allocations']===[]&&$charge['reference']==='BANK-TEST','receipt identity');
check($charge['idempotency_key']===R::PREFIX.'N:12345678','normalized order');
check(R::payload(array_replace($p,['ds_order'=>'12345678']))['idempotency_key']===$charge['idempotency_key'],'same order alias');
check(R::payload(array_replace($p,['ds_order'=>'1234aB']))['idempotency_key']===R::payload(array_replace($p,['ds_order'=>'1234AB']))['idempotency_key'],'same case alias');
foreach([['amount'=>'0.00'],['amount'=>'060.00'],['amount'=>'-1.00'],['bank_settled'=>false],['commercial_confirmed'=>false],['commercial_hash'=>'abc'],
    ['bank_hash'=>'abc'],['movement_date'=>'2025-02-31 10:00:00'],['verified_at'=>'2024-12-31 00:00:00'],['inscription_id'=>0],['idpag'=>'456'],
    ['idpag'=>2147483648],['notification_id'=>1],['operation_reference'=>'<script>'],['ds_order'=>'bad']] as $change)
    reject(fn()=>R::payload(array_replace($p,$change)),json_encode($change));
reject(fn()=>\Prisma\Sif\Service\PaymentService::assertNotCustodyKey(strtolower($charge['idempotency_key'])),'generic payment replay or alias prohibited');
$hash=new PayloadIdempotencyValidator();
check($hash->calculateHash($p)!==$hash->calculateHash(array_replace($p,['inscription_id'=>124])),'owner binding');
$root='30000000-0000-4000-8000-000000000001';$auth='40000000-0000-4000-8000-000000000001';
$effects=[['movement_uuid'=>$root,'origin'=>null,'destination'=>123,'cents'=>6000]];
$base=[123=>['idpag'=>456,'before_cents'=>2000]];
$plan=P::plan('EXTERNAL_TPV_CHARGE',$effects,$base,$auth);
check($plan['rows']=== [['enrollment_id'=>123,'idpag'=>456,'before_cents'=>2000,'after_cents'=>8000]],'absolute positive target');
check(P::normalizeStored($plan)===$plan&&$plan['external_tpv_id']===$auth,'proof-bound journal roundtrip');
check(P::recoveryDisposition($plan,[123=>2000])==='APPLY'&&P::recoveryDisposition($plan,[123=>8000])==='ALREADY_APPLIED','crash retry');
reject(fn()=>P::recoveryDisposition($plan,[123=>4000]),'divergent WEB amount');
reject(fn()=>P::plan('EXTERNAL_TPV_CHARGE',$effects,$base,null),'missing owner');
reject(fn()=>P::normalizeStored(array_replace($plan,['external_tpv_id'=>$root])),'mutated owner');
reject(fn()=>P::normalizeStored($plan+['custody_case_id'=>$auth]),'ambiguous owner');
reject(fn()=>P::plan('EXTERNAL_TPV_CHARGE',[array_replace($effects[0],['origin'=>124])],$base,$auth),'external origin');
reject(fn()=>P::plan('EXTERNAL_TPV_CHARGE',$effects,$base+[124=>['idpag'=>457,'before_cents'=>0]],$auth),'multiple members');
$old=P::plan('CUSTODY_CHARGE',$effects,$base,$auth);
check(P::normalizeStored($old)===$old&&isset($old['custody_case_id'])&&!isset($old['external_tpv_id']),'existing custody contract unchanged');
D::assert(null,'2025-01-01',true,$p['movement_date']);
D::assert('2024-12-01','2024-12-01',true,$p['movement_date']);
reject(fn()=>D::assert(null,'2025-01-02',true,$p['movement_date']),'wrong WEB date');
echo "PASS external TPV proof, canonical charge, alias deduplication, positive projection, retry, date and custody compatibility\n";
