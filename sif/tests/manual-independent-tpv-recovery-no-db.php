<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualIndependentTpvService as Tpv;
use Prisma\Sif\Service\ManualIndependentTpvRetirement as Retirement;
use Prisma\Sif\Service\PrivatePaymentRecoveryService as Recovery;
use Prisma\Sif\Service\ManualIndependentHistoricalTpvService as Historical;
use Prisma\Sif\Service\InvoicePaymentLinkRecovery as Link;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void {try{$fn();}catch(SifException){return;}throw new RuntimeException($label);}
$order='123456789012';
foreach([Tpv::ISSUE,Tpv::COLLECT] as $source){
    $r=['SOURCE_TYPE'=>$source,'INTENT_STATUS'=>'PENDING','BANK_STATUS'=>'ERROR','SIGNATURE_VALID'=>1,
        'RESPONSE_CODE'=>'0190','PAYMENT_ROWS'=>0,'QUEUE_ROWS'=>0,'CLAIM_ROWS'=>0,'RETIREMENT_ROWS'=>0,
        'COURSE_FISCAL_ROWS'=>0,'SIGNED_ROWS'=>1,'NOTIFICATION_ID'=>42,'IDPAG'=>null,'EXPIRED_UTC'=>1];
    check(Retirement::isSource($source)&&Recovery::candidate($r),'signed refusal candidate');
    check(!Recovery::candidate(array_replace($r,['PAYMENT_ROWS'=>1])),'money prevents retirement');
    check(Recovery::externalCandidate(array_replace($r,['INTENT_STATUS'=>'REVIEW','RESPONSE_CODE'=>'9999'])),'explicit bank review candidate');
    check(!Recovery::externalCandidate(array_replace($r,['RESPONSE_CODE'=>'0000'])),'positive not a retirement candidate');
    check(!Recovery::externalCandidate(array_replace($r,['SIGNED_ROWS'=>2])),'ambiguous evidence not a candidate');
    $empty=array_replace($r,['BANK_STATUS'=>null,'NOTIFICATION_ID'=>null,'SIGNED_ROWS'=>0]);
    check(Recovery::externalCandidate($empty),'expired without notification');
    check(!Recovery::externalCandidate(array_replace($empty,['EXPIRED_UTC'=>0])),'expiry necessary for external proof');
    check(!Recovery::externalCandidate(array_replace($empty,['IDPAG'=>123])),'academic intent blocked');
    $intent=['SOURCE_TYPE'=>$source,'IDPAG'=>null,'CURRENCY'=>'EUR','DS_ORDER'=>$order,'EXPIRES_AT'=>'2026-01-01 10:00:00'];
    $proof=['ds_order'=>$order,'bank_verified_unpaid'=>true,'bank_final_closed'=>true,'bank_reference'=>'BANK-REF',
        'verified_at'=>'2026-01-01 11:00:00','evidence_sha256'=>str_repeat('a',64)];
    Link::assertExternalProof($proof,$intent,strtotime('2026-01-01 12:00:00 UTC'),$source);
    reject(fn()=>Link::assertExternalProof(array_replace($proof,['bank_final_closed'=>false]),$intent,null,$source),'closure mandatory');
    reject(fn()=>Link::assertExternalProof(array_replace($proof,['verified_at'=>'2026-01-01 09:00:00']),$intent,null,$source),'proof before expiry');
}
check(!Retirement::isSource('CURS'),'existing course owner separate');
$p=['ds_order'=>$order,'invoice_uuid'=>'12345678-1234-4234-8234-123456789012','recipient_nif'=>'TEST-NIF',
    'operation_reference'=>'ORIGINAL','amount'=>'100.00','movement_date'=>'2025-01-01 10:00:00','merchant_code'=>'123456789','terminal'=>'001',
    'bank_reference'=>'ORIGINAL-CHARGE','bank_hash'=>str_repeat('b',64),'commercial_hash'=>str_repeat('c',64),
    'verified_at'=>'2025-01-02 10:00:00','bank_settled'=>true,'commercial_confirmed'=>true];
Historical::validate($p);
foreach(['bank_settled'=>false,'commercial_confirmed'=>false,'bank_hash'=>'CSV','commercial_hash'=>'','amount'=>'100.001',
    'amount'=>'0.00','movement_date'=>'2025-02-31 10:00:00','verified_at'=>'2024-01-01 10:00:00','invoice_uuid'=>'123','ds_order'=>'DROP TABLE'] as $k=>$v)
    reject(fn()=>Historical::validate(array_replace($p,[$k=>$v])),'must reject '.$k);
echo "Independent TPV retirement and historical evidence contract: PASS\n";
