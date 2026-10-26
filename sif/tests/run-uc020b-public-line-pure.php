<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountPublicLineFactory;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Service/SensitiveDiscountProjectionPayload.php';
require_once __DIR__ . '/../src/Domain/DecimalAmount.php';
require_once __DIR__ . '/../src/Service/SensitiveDiscountPublicLineFactory.php';

$operation = [
    'UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111',
    'GROSS_AMOUNT'=>'100.00', 'DISCOUNT_AMOUNT'=>'20.00', 'NET_AMOUNT'=>'80.00',
    'UUID_FACTURA'=>null,
];
$case = [
    'UUID_VALIDATION'=>'22222222-2222-4222-8222-222222222222',
    'SUBJECT_PARTY_KEY'=>'BENEF:712',
    'STATUS'=>'APPROVED', 'DISCOUNT_TYPE'=>'8', 'VALIDATED_BY'=>'secretary-actor',
    'VALIDATED_AT'=>'2026-10-16 13:00:00', 'UUID_OPERATION'=>$operation['UUID_OPERATION'],
    'RULE_VERSION'=>'r1', 'RESULT_DISCOUNT_AMOUNT'=>'20.00',
    'RULE_SNAPSHOT_JSON'=>json_encode([
        'kind'=>'SENSITIVE_DOCUMENTARY_PENDING', 'discount_type'=>'8', 'rule_version'=>'r1',
        'public_text'=>'Descompte aplicat', 'price_applied'=>'NO',
    ],JSON_THROW_ON_ERROR),
];
$payload=['actor'=>'secretary-actor','validation'=>$case['UUID_VALIDATION'],
    'operation'=>$operation['UUID_OPERATION'],'subject'=>$case['SUBJECT_PARTY_KEY'],
    'decision'=>'APPROVED','content_hash'=>str_repeat('a',64)];
$work=['WORK_KIND'=>'REVIEW','UUID_VALIDATION'=>$case['UUID_VALIDATION'],
    'UUID_EVIDENCE'=>'33333333-3333-4333-8333-333333333333','STATUS'=>'DONE',
    'PAYLOAD_HASH'=>hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR)),
    'PAYLOAD_JSON'=>json_encode($payload,JSON_THROW_ON_ERROR)];
$projected = [
    'schema'=>'UC020B_PRICE_PROJECTION_V1',
    'proposal_sha256'=>str_repeat('c',64),
    'review_sha256'=>$work['PAYLOAD_HASH'],
    'actor_sha256'=>hash('sha256','operator'),
    'requires_reconfirmation'=>true,
    'confirmation_sha256'=>str_repeat('d',64),
    'confirmation_at_utc'=>'2026-10-16 11:30:00',
    'web_receipt_sha256'=>str_repeat('e',64),
    'web_receipt_at_utc'=>'2026-10-16 12:30:00',
];
$projection = [
    'WORK_KIND'=>'PRICE_PROJECTION',
    'UUID_VALIDATION'=>$case['UUID_VALIDATION'],
    'UUID_EVIDENCE'=>$work['UUID_EVIDENCE'],
    'STATUS'=>'DONE', 'ACTOR_ID'=>'operator',
    'PAYLOAD_JSON'=>json_encode($projected,JSON_THROW_ON_ERROR),
    'PAYLOAD_HASH'=>hash('sha256',json_encode($projected,JSON_THROW_ON_ERROR)),
];
$factory = new SensitiveDiscountPublicLineFactory();
$pass=0;$fail=0;
function check(bool $yes,string $label):void {global $pass,$fail;if($yes){++$pass;echo '[PASS] '.$label.PHP_EOL;}else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function rejected(callable $fn,string $label):void{try{$fn();check(false,$label);}catch(SifException $ex){check($ex->getCode()===409,$label);}}
$public = $factory->fromApprovedSnapshot($case,$operation,$work,$projection);
check($public['amount']==='20.00','approved amount from frozen operation');
check($public['text']==='Descompte aplicat'&&$public['origin']==='DESCOMPTE','generic public labels');
check($public['internal_reason']===null&&$public['code']===null&&$public['id']===null,'no private reason or identifying code');
check(!str_contains(json_encode($public,JSON_THROW_ON_ERROR),'secretary-actor'),'actor never serialized to component');
$badWork=$work;$badWork['STATUS']='PENDING_PROJECTION';
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$badWork,$projection),'unfinished projection blocks invoice');
$badWork=$work;$badWork['PAYLOAD_HASH']=str_repeat('f',64);
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$badWork,$projection),'tampered review hash blocks');
$badWork=$work;$badWork['UUID_VALIDATION']='44444444-4444-4444-8444-444444444444';
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$badWork,$projection),'foreign evidence work blocks');
$badWork=$work;$p=json_decode($work['PAYLOAD_JSON'],true);$p['decision']='REJECTED';
$badWork['PAYLOAD_JSON']=json_encode($p,JSON_THROW_ON_ERROR);
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$badWork,$projection),'rejected journal blocks approved line');
$badWork=$work;$p=json_decode($work['PAYLOAD_JSON'],true);$p['actor']='another';
$badWork['PAYLOAD_JSON']=json_encode($p,JSON_THROW_ON_ERROR);
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$badWork,$projection),'different reviewer blocks approved line');

$bad=$case;$bad['STATUS']='PENDING'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'pending blocks fiscal component');
$bad=$case;$bad['STATUS']='REJECTED'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'rejected blocks fiscal component');
$bad=$case;$bad['DISCOUNT_TYPE']='4'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'USOC not treated as sensitive category');
$bad=$case;$bad['VALIDATED_BY']=null; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'missing reviewer blocks');
$bad=$case;$bad['RESULT_DISCOUNT_AMOUNT']='19.99'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'mismatching discount blocks');
$bad=$case;$bad['RULE_SNAPSHOT_JSON']='not-json'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'corrupt snapshot blocks');
$bad=$case;$bad['RULE_SNAPSHOT_JSON']=json_encode(['kind'=>'SENSITIVE_DOCUMENTARY_PENDING','discount_type'=>'8','rule_version'=>'r1','public_text'=>'Descompte per ser víctima','price_applied'=>'NO']);
rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'non-generic text blocks');
$op=$operation;$op['UUID_FACTURA']='already-issued'; rejected(fn()=>$factory->fromApprovedSnapshot($case,$op,$work,$projection),'emitted invoice immutable');
$op=$operation;$op['NET_AMOUNT']='80.01'; rejected(fn()=>$factory->fromApprovedSnapshot($case,$op,$work,$projection),'operation money inconsistency blocks');
$op=$operation;$op['UUID_OPERATION']='22222222-2222-4222-8222-222222222222'; rejected(fn()=>$factory->fromApprovedSnapshot($case,$op,$work,$projection),'operation binding mismatch');
$bad=$case;$bad['RESULT_DISCOUNT_AMOUNT']='0.00'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'zero result discount blocks');
$bad=$case;$bad['RESULT_DISCOUNT_AMOUNT']='20.0001'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation,$work,$projection),'excess precision blocked');

$badProjection=$projection;$badProjection['STATUS']='READY_FOR_WEB';
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$work,$badProjection),'READY_FOR_WEB not a durable receipt');
$badProjection=$projection;$badProjection['PAYLOAD_HASH']=str_repeat('f',64);
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$work,$badProjection),'projection payload hash tampering rejected');
$badProjection=$projection;$badProjection['UUID_EVIDENCE']='44444444-4444-4444-8444-444444444444';
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$work,$badProjection),'projection must refer to reviewed evidence');
$badProjection=$projection;$bad=json_decode($projection['PAYLOAD_JSON'],true);unset($bad['web_receipt_sha256']);
$badProjection['PAYLOAD_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
$badProjection['PAYLOAD_HASH']=hash('sha256',$badProjection['PAYLOAD_JSON']);
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$work,$badProjection),'missing WEB receipt prohibits fiscal line');
$badProjection=$projection;$bad=json_decode($projection['PAYLOAD_JSON'],true);$bad['confirmation_sha256']=null;
$badProjection['PAYLOAD_JSON']=json_encode($bad,JSON_THROW_ON_ERROR);
$badProjection['PAYLOAD_HASH']=hash('sha256',$badProjection['PAYLOAD_JSON']);
rejected(fn()=>$factory->fromApprovedSnapshot($case,$operation,$work,$badProjection),'missing signed reconfirmation blocks');

 echo 'UC020b public line: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
 exit($fail?1:0);
