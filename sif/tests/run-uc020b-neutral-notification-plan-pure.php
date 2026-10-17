<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountNeutralNotificationPlan;

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/SensitiveDiscountNeutralNotificationPlan.php';
const V='22222222-2222-4222-8222-222222222222';
const O='11111111-1111-4111-8111-111111111111';
const E='33333333-3333-4333-8333-333333333333';
const SHA='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
$case=['UUID_VALIDATION'=>V,'UUID_OPERATION'=>O,'DISCOUNT_TYPE'=>'8','STATUS'=>'APPROVED',
    'VALIDATED_BY'=>'secretaria','VALIDATED_AT'=>'2026-10-16 14:00:00'];
$op=['UUID_OPERATION'=>O,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712'];
$review=['WORK_KIND'=>'REVIEW','UUID_VALIDATION'=>V,'UUID_EVIDENCE'=>E,'STATUS'=>'DONE','PAYLOAD_HASH'=>SHA];
$projection=['WORK_KIND'=>'PRICE_PROJECTION','UUID_VALIDATION'=>V,'UUID_EVIDENCE'=>E,'STATUS'=>'DONE','PAYLOAD_HASH'=>SHA];
$receipt=['committed'=>true,'uuid_validation'=>V,'uuid_operation'=>O,'id_insc'=>712,
    'valid_desc'=>1,'discount_type'=>8,'receipt_sha256'=>SHA,'proposal_sha256'=>SHA];
$plan=new SensitiveDiscountNeutralNotificationPlan('COURSE_PRICE_UPDATED_ALUMNE','v1');
$passed=0;$failed=0;
function ok(bool $p,string $label):void{global $passed,$failed;if($p){++$passed;echo '[PASS] '.$label.PHP_EOL;}else{++$failed;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function conflict(int $status,callable $fn,string $label):void{try{$fn();ok(false,$label);}catch(SifException $e){ok($e->getCode()===$status,$label);}catch(Throwable $e){ok(false,$label.' unexpected '.$e::class);}}
function make(SensitiveDiscountNeutralNotificationPlan $plan,array $c,array $o,array $r,array $p,array $receipt,string $email='STUDENT@EXAMPLE.COM'):array{
    return $plan->build($c,$o,$r,$p,$receipt,$email);
}
$msg=make($plan,$case,$op,$review,$projection,$receipt);
ok($msg['template_code']==='COURSE_PRICE_UPDATED_ALUMNE'&&$msg['template_version']==='v1','neutral configured template');
ok($msg['recipient_type']==='ALUMNE'&&$msg['recipient_hash']===hash('sha256','student@example.com'),'email only hashed');
ok($msg['idempotency_key']==='NOTIFY|UC020B|PRICE_CONFIRMED|ID_INSC:712','stable per enrollment idempotency');
ok($msg['payload']['source_type']==='COURSE_PRICE_UPDATED','public notification does not encode a sensitive category');
ok($msg['payload']['payment_link_status']==='NOT_PROVIDED','no payment link created');
ok($msg['payload']['contains_personal_cause']===false,'personal cause omitted');
$ser=json_encode($msg,JSON_THROW_ON_ERROR);
ok(!str_contains($ser,'STUDENT')&&!str_contains($ser,'student@example.com')&&!str_contains($ser,'secretaria'),'no email or reviewer exposed');
ok(!str_contains($ser,'discapacitat')&&!str_contains($ser,'violencia')&&!str_contains($ser,'victima'),'no personal circumstance in plan');
ok(count($msg)===7&&count($msg['payload'])===8,'strict allowlisted outbox envelope and payload');
ok(make($plan,$case,$op,$review,$projection,$receipt,'student@example.com')===$msg,'stable envelope across email casing');
ok($msg['payload']['case_fingerprint']===hash('sha256', V.'|'.O),'outbox binds opaque case and operation');
ok($msg['payload']['web_receipt_sha256']===SHA,'outbox payload binds reconciled WEB receipt');
$changed=$receipt;$changed['receipt_sha256']=str_repeat('c',64);
ok(make($plan,$case,$op,$review,$projection,$changed)['payload']['web_receipt_sha256']!==$msg['payload']['web_receipt_sha256'],'changed receipt is a different immutable notification intent');
$denied=$case;$denied['STATUS']='REJECTED';$deniedReceipt=$receipt;$deniedReceipt['valid_desc']=2;$deniedReceipt['discount_type']=1;
$deniedMsg=make($plan,$denied,$op,$review,$projection,$deniedReceipt);
ok($deniedMsg['template_code']===$msg['template_code']&&$deniedMsg['idempotency_key']===$msg['idempotency_key'],'rejected AP still uses neutral template and one idempotency key');
$deniedReceipt['discount_type']=0;
ok(make($plan,$denied,$op,$review,$projection,$deniedReceipt)['recipient_hash']===$msg['recipient_hash'],'rejected ordinary also neutral');
$bad=$case;$bad['STATUS']='PENDING';conflict(409,fn()=>make($plan,$bad,$op,$review,$projection,$receipt),'unresolved case blocked');
$bad=$case;$bad['STATUS']='REJECTED';conflict(409,fn()=>make($plan,$bad,$op,$review,$projection,$receipt),'decision mismatch blocked');
$bad=$case;$bad['DISCOUNT_TYPE']='4';conflict(409,fn()=>make($plan,$bad,$op,$review,$projection,$receipt),'USOC is not a sensitive case');
$bad=$case;$bad['VALIDATED_BY']='';conflict(409,fn()=>make($plan,$bad,$op,$review,$projection,$receipt),'missing reviewer blocked');
$bad=$review;$bad['STATUS']='PENDING_PROJECTION';conflict(409,fn()=>make($plan,$case,$op,$bad,$projection,$receipt),'notification forbidden before REVIEW DONE');
$bad=$projection;$bad['STATUS']='READY_FOR_WEB';conflict(409,fn()=>make($plan,$case,$op,$review,$bad,$receipt),'notification forbidden before PRICE DONE');
$bad=$projection;$bad['UUID_EVIDENCE']='44444444-4444-4444-8444-444444444444';conflict(409,fn()=>make($plan,$case,$op,$review,$bad,$receipt),'different evidence blocked');
$bad=$review;$bad['PAYLOAD_HASH']='bad';conflict(409,fn()=>make($plan,$case,$op,$bad,$projection,$receipt),'invalid review journal hash blocked');
$bad=$projection;$bad['PAYLOAD_HASH']='bad';conflict(409,fn()=>make($plan,$case,$op,$review,$bad,$receipt),'invalid PRICE journal hash blocked');
$bad=$receipt;$bad['committed']=false;conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$bad),'WEB receipt must be committed');
$bad=$receipt;$bad['uuid_validation']='bad';conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$bad),'wrong WEB validation rejected');
$bad=$receipt;$bad['id_insc']=713;conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$bad),'wrong WEB enrollment rejected');
$bad=$receipt;$bad['valid_desc']=2;conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$bad),'approved document cannot claim denied WEB state');
$bad=$receipt;$bad['discount_type']=1;conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$bad),'approved category cannot masquerade as AP');
$bad=$op;$bad['SOURCE_ID']=true;conflict(409,fn()=>make($plan,$case,$bad,$review,$projection,$receipt),'boolean enrollment identity rejected');
$bad=$op;$bad['SOURCE_ID']=712.0;conflict(409,fn()=>make($plan,$case,$bad,$review,$projection,$receipt),'float enrollment identity rejected');
$bad=$op;$bad['SOURCE_TYPE']='PAGAMENT';conflict(409,fn()=>make($plan,$case,$bad,$review,$projection,$receipt),'non enrollment operation rejected');
conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$receipt,'bad\r\nBcc:evil@example.com'),'email header injection rejected');
conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$receipt,"student@example.com\r\nBcc:evil@example.com"),'actual CRLF injection rejected');
conflict(409,fn()=>make($plan,$case,$op,$review,$projection,$receipt,'not-an-email'),'unverifiable recipient rejected');
conflict(503,fn()=>new SensitiveDiscountNeutralNotificationPlan('VIOLENCE_DISCOUNT_NOTICE','v1'),'sensitive template is never configured');
conflict(503,fn()=>new SensitiveDiscountNeutralNotificationPlan('COURSE_PRICE_UPDATED_ALUMNE',''),'template version must be explicit');
echo 'UC020b neutral notification plan: '.$passed.' PASS / '.$failed.' FAIL'.PHP_EOL;
exit($failed?1:0);
