<?php

declare(strict_types=1);

use Prisma\Sif\Service\SensitiveDiscountProjectionPayload as Payload;
use Prisma\Sif\Service\SensitiveDiscountProjectionRecoveryPolicy;

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionPayload.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionRecoveryPolicy.php';
const VALIDATION='22222222-2222-4222-8222-222222222222';
const OPERATION='11111111-1111-4111-8111-111111111111';
const EVIDENCE='33333333-3333-4333-8333-333333333333';

function fixtures(string $stage=Payload::WAITING,string $decision='APPROVED'): array
{
    $case=['UUID_VALIDATION'=>VALIDATION,'UUID_OPERATION'=>OPERATION,
        'STATUS'=>$decision,'DISCOUNT_TYPE'=>'8'];
    $op=['UUID_OPERATION'=>OPERATION,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712',
        'PRODUCT_CODE'=>'CF01','PRODUCT_EDITION'=>'OCT2026','NET_AMOUNT'=>'80.00',
        'UUID_INTENT'=>null,'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null];
    $work=['WORK_KIND'=>'REVIEW','UUID_VALIDATION'=>VALIDATION,
        'UUID_EVIDENCE'=>EVIDENCE,'STATUS'=>'PENDING_PROJECTION',
        'PAYLOAD_HASH'=>str_repeat('b',64)];
    $payload=Payload::pending(str_repeat('a',64),$work['PAYLOAD_HASH'],'operator');
    if ($stage!==Payload::WAITING) $payload=Payload::confirmed($payload,str_repeat('c',64),new DateTimeImmutable('2026-10-16T12:00:00Z'));
    if ($stage===Payload::DONE) $payload=Payload::withWebReceipt($payload,str_repeat('d',64),new DateTimeImmutable('2026-10-16T13:00:00Z'));
    $encoding=Payload::encode($payload,$stage);
    $projection=['WORK_KIND'=>'PRICE_PROJECTION','UUID_VALIDATION'=>VALIDATION,
        'UUID_EVIDENCE'=>EVIDENCE,'STATUS'=>$stage,
        'PAYLOAD_JSON'=>$encoding['json'],'PAYLOAD_HASH'=>$encoding['hash']];
    $web=['ID'=>712,'CURS'=>'CF01','MES'=>'OCT2026','TIPUS_DESC'=>8,
        'VALID_DESC'=>0,'A_PAGAR'=>'80.00'];
    $plan=['uuid_validation'=>VALIDATION,'uuid_operation'=>OPERATION,'id_insc'=>712,
        'decision'=>$decision,'expected_valid_desc'=>$decision==='APPROVED'?1:2,
        'new_discount_type'=>$decision==='APPROVED'?8:1,'proposed_net'=>$decision==='APPROVED'?'80.00':'90.00',
        'proposal_fingerprint'=>str_repeat('a',64),'price_applied'=>false,'payment_enabled'=>false];
    return [$plan,$case,$op,$work,$projection,$web];
}
$policy=new SensitiveDiscountProjectionRecoveryPolicy();
function readState(array $s):array {global $policy; return $policy->assess(...$s);}
$passes=0;$fails=0;
function check(bool $good,string $label):void{global $passes,$fails;if($good){++$passes;echo '[PASS] '.$label.PHP_EOL;}else{++$fails;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function state(array $set,string $state,string $label):void{$out=readState($set);check($out['state']===$state && $out['payment_enabled']===false,$label);}
$s=fixtures();state($s,'WAITING_RECONFIRMATION','pending needs explicit signature');
$s=fixtures(Payload::READY);state($s,'READY_FOR_WEB','signed proposal can be offered to later WEB writer');
$s=fixtures(Payload::READY);$s[5]['VALID_DESC']=1;
state($s,'WEB_APPLIED_AWAITING_RECEIPT','post-WEB crash requires receipt reconciliation');
$s=fixtures(Payload::DONE);$s[3]['STATUS']='DONE';$s[5]['VALID_DESC']=1;
state($s,'RECONCILED','done work and matching WEB reads reconcile');
check(readState($s)['web_applied']===true,'matching finalized WEB is observed without granting payment');
$s=fixtures(Payload::DONE);$s[3]['STATUS']='DONE';state($s,'REVIEW_REQUIRED','DONE with old WEB row needs incident review');
$s=fixtures();$s[5]['VALID_DESC']=1;state($s,'REVIEW_REQUIRED','WEB approved before reconfirmation is anomalous');
$s=fixtures(Payload::READY);$s[5]['TIPUS_DESC']=7;state($s,'REVIEW_REQUIRED','mismatched documentary type remains blocked');
$s=fixtures(Payload::READY);$s[5]['A_PAGAR']='79.99';state($s,'REVIEW_REQUIRED','changed WEB price is ambiguous');
$s=fixtures(Payload::READY);$s[4]['PAYLOAD_HASH']=str_repeat('f',64);state($s,'REVIEW_REQUIRED','tampered journal digest is not replayable');
$s=fixtures(Payload::READY);$s[0]['proposal_fingerprint']=str_repeat('f',64);state($s,'REVIEW_REQUIRED','drifted quote fingerprint denied');
$s=fixtures(Payload::READY);$s[2]['UUID_PAYMENT']='payment';state($s,'REVIEW_REQUIRED','any payment requires separate fiscal recovery');
$s=fixtures(Payload::READY);$s[2]['UUID_FACTURA']='invoice';state($s,'REVIEW_REQUIRED','issued invoice cannot silently reprice');
$s=fixtures(Payload::READY);$s[2]['UUID_INTENT']='intent';state($s,'REVIEW_REQUIRED','pending intent remains separate');
$s=fixtures(Payload::READY);$s[5]['CURS']='WRONG';state($s,'REVIEW_REQUIRED','course changed after review');
$s=fixtures(Payload::READY);$s[5]['MES']='WRONG';state($s,'REVIEW_REQUIRED','edition changed after review');
$s=fixtures(Payload::READY);$s[0]['payment_enabled']=true;state($s,'REVIEW_REQUIRED','caller cannot claim payment eligibility');
$s=fixtures(Payload::READY);$s[5]['A_PAGAR']='bad';state($s,'REVIEW_REQUIRED','malformed price cannot open WEB mutation');
$s=fixtures(Payload::READY);$s[3]['STATUS']='DONE';state($s,'REVIEW_REQUIRED','review cannot finish before WEB receipt');
$s=fixtures(Payload::WAITING,'REJECTED');state($s,'WAITING_RECONFIRMATION','denial waits for AP buyer confirmation');
$s=fixtures(Payload::READY,'REJECTED');$s[5]['VALID_DESC']=2;$s[5]['TIPUS_DESC']=1;$s[5]['A_PAGAR']='90.00';
state($s,'WEB_APPLIED_AWAITING_RECEIPT','denied AP offer needs independent receipt');
$s=fixtures(Payload::READY,'REJECTED');$s[5]['VALID_DESC']=2;$s[5]['TIPUS_DESC']=8;$s[5]['A_PAGAR']='80.00';
state($s,'REVIEW_REQUIRED','denied case cannot be written back as sensitive');
$s=fixtures(Payload::DONE);$s[3]['STATUS']='DONE';$s[5]['VALID_DESC']=2;
state($s,'REVIEW_REQUIRED','wrong final validation status requires manual handling');
$s=fixtures(Payload::READY);$s[4]['STATUS']='UNKNOWN';state($s,'REVIEW_REQUIRED','unrecognized projection status blocks');
$s=fixtures(Payload::READY);$s[1]['UUID_OPERATION']='different';state($s,'REVIEW_REQUIRED','case operation binding checked');
$s=fixtures(Payload::READY);$s[4]['UUID_EVIDENCE']='different';state($s,'REVIEW_REQUIRED','journal must refer to reviewed evidence');
echo "UC020b projection recovery policy: {$passes} PASS / {$fails} FAIL\n";
exit($fails>0?1:0);
