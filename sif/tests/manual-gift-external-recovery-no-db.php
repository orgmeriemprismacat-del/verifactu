<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePaymentLinkRecovery as Proof;
use Prisma\Sif\Service\PrivatePaymentRecoveryService as PrivateRecovery;
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('Expected rejection');}
$now=strtotime('2026-12-27 12:00:00 UTC');
$intent=['SOURCE_TYPE'=>'REGAL','IDPAG'=>null,'CURRENCY'=>'EUR','DS_ORDER'=>'1234ABC567','EXPIRES_AT'=>'2026-12-27 10:00:00'];
$proof=['ds_order'=>$intent['DS_ORDER'],'bank_verified_unpaid'=>true,'bank_final_closed'=>true,'bank_reference'=>'BANK-REF-01','evidence_sha256'=>str_repeat('a',64),'verified_at'=>'2026-12-27 11:00:00'];
Proof::assertExternalProof($proof,$intent,$now,'REGAL');
foreach([['bank_final_closed'=>false],['bank_verified_unpaid'=>false],['ds_order'=>'1234OTHER'],['bank_reference'=>''],['verified_at'=>'2026-12-27 09:59:59'],['verified_at'=>'2026-12-27 12:00:01'],['evidence_sha256'=>'abc']] as $bad)
    reject(fn()=>Proof::assertExternalProof(array_replace($proof,$bad),$intent,$now,'REGAL'));
foreach([['SOURCE_TYPE'=>'CURS'],['IDPAG'=>12],['CURRENCY'=>'USD'],['EXPIRES_AT'=>'2026-12-27 11:30:00']] as $bad)
    reject(fn()=>Proof::assertExternalProof($proof,array_replace($intent,$bad),$now,'REGAL'));
reject(fn()=>Proof::assertExternalProof($proof,$intent,$now));
$candidate=['SOURCE_TYPE'=>'REGAL','INTENT_STATUS'=>'PENDING','NOTIFICATION_ID'=>null,'BANK_STATUS'=>null,'EXPIRED_UTC'=>1,'IDPAG'=>null,'SIGNED_ROWS'=>0,'PAYMENT_ROWS'=>0,'QUEUE_ROWS'=>0,'CLAIM_ROWS'=>0,'COURSE_FISCAL_ROWS'=>0,'RETIREMENT_ROWS'=>0];
check(PrivateRecovery::externalCandidate($candidate));
foreach(['EXPIRED_UTC'=>0,'SIGNED_ROWS'=>1,'PAYMENT_ROWS'=>1,'QUEUE_ROWS'=>1,'CLAIM_ROWS'=>1,'COURSE_FISCAL_ROWS'=>1,'RETIREMENT_ROWS'=>1,'NOTIFICATION_ID'=>1,'IDPAG'=>701,'INTENT_STATUS'=>'CANCELLED'] as $k=>$v)
    check(!PrivateRecovery::externalCandidate(array_replace($candidate,[$k=>$v])));
echo "REGAL external evidence contract: PASS\n";
