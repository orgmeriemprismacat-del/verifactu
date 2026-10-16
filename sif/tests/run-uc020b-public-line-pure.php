<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountPublicLineFactory;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Domain/DecimalAmount.php';
require_once __DIR__ . '/../src/Service/SensitiveDiscountPublicLineFactory.php';

$operation = [
    'UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111',
    'GROSS_AMOUNT'=>'100.00', 'DISCOUNT_AMOUNT'=>'20.00', 'NET_AMOUNT'=>'80.00',
    'UUID_FACTURA'=>null,
];
$case = [
    'STATUS'=>'APPROVED', 'DISCOUNT_TYPE'=>'8', 'VALIDATED_BY'=>'secretary-actor',
    'VALIDATED_AT'=>'2026-10-16 13:00:00', 'UUID_OPERATION'=>$operation['UUID_OPERATION'],
    'RULE_VERSION'=>'r1', 'RESULT_DISCOUNT_AMOUNT'=>'20.00',
    'RULE_SNAPSHOT_JSON'=>json_encode([
        'kind'=>'SENSITIVE_DOCUMENTARY_PENDING', 'discount_type'=>'8', 'rule_version'=>'r1',
        'public_text'=>'Descompte aplicat', 'price_applied'=>'NO',
    ],JSON_THROW_ON_ERROR),
];
$factory = new SensitiveDiscountPublicLineFactory();
$pass=0;$fail=0;
function check(bool $yes,string $label):void {global $pass,$fail;if($yes){++$pass;echo '[PASS] '.$label.PHP_EOL;}else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function rejected(callable $fn,string $label):void{try{$fn();check(false,$label);}catch(SifException $ex){check($ex->getCode()===409,$label);}}
$public = $factory->fromApprovedSnapshot($case,$operation);
check($public['amount']==='20.00','approved amount from frozen operation');
check($public['text']==='Descompte aplicat'&&$public['origin']==='DESCOMPTE','generic public labels');
check($public['internal_reason']===null&&$public['code']===null&&$public['id']===null,'no private reason or identifying code');
check(!str_contains(json_encode($public,JSON_THROW_ON_ERROR),'secretary-actor'),'actor never serialized to component');
$bad=$case;$bad['STATUS']='PENDING'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'pending blocks fiscal component');
$bad=$case;$bad['STATUS']='REJECTED'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'rejected blocks fiscal component');
$bad=$case;$bad['DISCOUNT_TYPE']='4'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'USOC not treated as sensitive category');
$bad=$case;$bad['VALIDATED_BY']=null; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'missing reviewer blocks');
$bad=$case;$bad['RESULT_DISCOUNT_AMOUNT']='19.99'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'mismatching discount blocks');
$bad=$case;$bad['RULE_SNAPSHOT_JSON']='not-json'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'corrupt snapshot blocks');
$bad=$case;$bad['RULE_SNAPSHOT_JSON']=json_encode(['kind'=>'SENSITIVE_DOCUMENTARY_PENDING','discount_type'=>'8','rule_version'=>'r1','public_text'=>'Descompte per ser víctima','price_applied'=>'NO']);
rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'non-generic text blocks');
$op=$operation;$op['UUID_FACTURA']='already-issued'; rejected(fn()=>$factory->fromApprovedSnapshot($case,$op),'emitted invoice immutable');
$op=$operation;$op['NET_AMOUNT']='80.01'; rejected(fn()=>$factory->fromApprovedSnapshot($case,$op),'operation money inconsistency blocks');
$op=$operation;$op['UUID_OPERATION']='22222222-2222-4222-8222-222222222222'; rejected(fn()=>$factory->fromApprovedSnapshot($case,$op),'operation binding mismatch');
$bad=$case;$bad['RESULT_DISCOUNT_AMOUNT']='0.00'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'zero result discount blocks');
$bad=$case;$bad['RESULT_DISCOUNT_AMOUNT']='20.0001'; rejected(fn()=>$factory->fromApprovedSnapshot($bad,$operation),'excess precision blocked');

 echo 'UC020b public line: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
 exit($fail?1:0);
