<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/TransitionalCourseChangeUnpaidInvitation.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeDestinationLink.php';
use Prisma\Sif\Service\TransitionalCourseChangeUnpaidInvitation as Invite;
use Prisma\Sif\Service\TransitionalCourseChangeDestinationLink as Link;
$op='cc2007:'.str_repeat('a',48);$event=Invite::event($op);
if ($event!=='8101acbf-2624-4895-82cf-1e582672554f') throw new RuntimeException('Scope event differs');
$ctx=['schema'=>'UC071_UNPAID_NOTICE_CONTEXT_V1','event'=>$event,
    'origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,'price_cents'=>5000,
    'fee_cents'=>0,'original_paid_cents'=>0,'destination_paid_cents'=>0,'reserved_at_origin_cents'=>0,
    'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null];
$request=['event'=>$event,'destination'=>12,'idpag'=>102,'due_cents'=>5000,'recipient_sha256'=>str_repeat('d',64)];
Link::assertScope($ctx,$request);
$rejected=static function(Closure $f):void {
    try{$f();}catch(DomainException|JsonException){return;}
    throw new RuntimeException('Unsafe unpaid invitation accepted');
};
foreach (['original_paid_cents'=>1,'fee_cents'=>1,'destination_paid_cents'=>1,'refund_cents'=>1,
    'reserved_at_origin_cents'=>1,'surplus_case_id'=>'case','treatment'=>'KEEP'] as $k=>$v)
    $rejected(fn()=>Link::assertScope(array_replace($ctx,[$k=>$v]),$request));
foreach (['destination'=>11,'idpag'=>101,'due_cents'=>4999,'recipient_sha256'=>'bad'] as $k=>$v)
    $rejected(fn()=>Link::assertScope($ctx,array_replace($request,[$k=>$v])));
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if ($key===false) throw new RuntimeException('OpenSSL test key unavailable');
$pem=openssl_pkey_get_details($key)['key'];
$r=['source_id'=>11,'source_idpag'=>101,'operation_key'=>$op,'input_hash'=>str_repeat('b',64),'actor'=>'secretaria'];
$a=['origin'=>11,'source_idpag'=>101,'operation_key'=>$op,'request_input_hash'=>$r['input_hash'],'actor'=>$r['actor'],
    'notice_schema'=>'UC071_UNPAID_NOTICE_APPROVAL_V1','approved'=>true,'origin_kind'=>'COURSE_CHANGE','paid_cents'=>0,
    'fiscal_resolved'=>true,'fiscal_action'=>'NONE','requires_invoice_scope'=>false,'notice_data_sha256'=>str_repeat('c',64)];
$sign=static function(array $a)use($key):array {
    $json=json_encode(['schema'=>'UC071_PREPARATION_APPROVAL_V1','issued'=>1000,'expires'=>1200,'approval'=>$a],JSON_THROW_ON_ERROR);
    if (!openssl_sign("PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n".$json,$sig,$key,OPENSSL_ALGO_SHA256))
        throw new RuntimeException('Signing failed');
    return ['json'=>$json,'signature'=>base64_encode($sig)];
};
$record=$sign($a);
if (Invite::verify($record,$r,$pem,1100)!==$a) throw new RuntimeException('Original signature differs');
$rejected(fn()=>Invite::verify($record,$r,$pem,1200));
$rejected(fn()=>Invite::verify($record,array_replace($r,['source_idpag'=>102]),$pem,1100));
foreach (['origin'=>12,'paid_cents'=>1,'fiscal_action'=>'RECTIFY','requires_invoice_scope'=>true,'event'=>$event] as $k=>$v)
    $rejected(fn()=>Invite::verify($sign(array_replace($a,[$k=>$v])),$r,$pem,1100));
echo "PASS unpaid invitation scope and signature\n";
