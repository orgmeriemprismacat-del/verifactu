<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalCourseChangeUnpaidFiscalPacket as Packet;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;

require_once __DIR__.'/../src/autoload.php';

$n=0;
$ok=static function(Closure $f)use(&$n):void{$f();++$n;};
$reject=static function(Closure $f)use(&$n):void {
    try {$f();} catch (DomainException|JsonException) {++$n;return;}
    throw new RuntimeException('Unsafe unpaid fiscal packet accepted');
};
$k='cc2007:'.str_repeat('a',48);$actor='secretaria';
$from='11111111-1111-4111-8111-111111111111';$to='22222222-2222-4222-8222-222222222222';
$o=['enrollment_id'=>10,'idpag'=>101,'payment_cents'=>0,'price_cents'=>6000,'state'=>'0'];
$d=['enrollment_id'=>20,'idpag'=>202,'payment_cents'=>0,'price_cents'=>9500];
$r=['actor'=>$actor,'operation_key'=>$k,'input_hash'=>str_repeat('a',64)];
$s=['schema'=>'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1','origin'=>10,'actor'=>$actor,
    'operation_key'=>$k,'source_idpag'=>101,'paid_cents'=>0,'source_price_cents'=>6000,
    'destination_price_cents'=>9500,'source_edition'=>[2026,'11','ORIG'],'target_edition'=>[2026,'12','DEST'],
    'requires_invoice_scope'=>true,'fee_prior_cents'=>500,'fee_increment_cents'=>1000,
    'fiscal_plan'=>'MANUAL_UNPAID_NEW','source_invoice'=>null];
$m=['price'=>8000,'fee'=>1500,'paid'=>0,'due'=>9500,'fee_prior'=>500,'fee_increment'=>1000,
    'destination_paid'=>0,'reserved_at_origin'=>0,'refund'=>0,'treatment'=>''];
$i=['amounts'=>$m,'input'=>['target'=>['year'=>2026,'month'=>'12','course'=>'DEST'],'draft'=>['reason'=>'Fixture']]];
$hash=Binding::digest($s);$snapshot=str_repeat('b',64);
$reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$k,'origin'=>10,'actor'=>$actor,
 'source_idpag'=>101,'reserved_idpag'=>202,'request_hash'=>$hash,'snapshot_hash'=>$snapshot];
$stage=['schema'=>'UC071_STAGE_PROOF_V1','destination'=>20,'destination_idpag'=>202,
    'reservation_sha256'=>Binding::digest($reservation),'evidence_ref'=>'fixture-proof'];
$j=['phase'=>'PAID_DESTINATION_STAGED','actor'=>$actor,'source_id'=>10,'target_id'=>20,'old_idpag'=>101,
    'new_idpag'=>202,'request_hash'=>$hash,'snapshot_hash'=>$snapshot,
    'paid_preparation'=>json_encode(['scope'=>$s,'reserved_idpag'=>202],JSON_THROW_ON_ERROR),
    'paid_stage'=>json_encode($stage,JSON_THROW_ON_ERROR)];
$actual=Packet::staged($j,$r,$i,$o,$d);
$ok(function()use($actual,$s,$stage):void {
    if ($actual!==['unpaid_preparation_scope'=>$s,'unpaid_stage'=>$stage]) throw new RuntimeException('Wrong scope');
});
foreach (['phase'=>'PAID_PAY_BLOCKED','actor'=>'other','source_id'=>20,'target_id'=>10,'old_idpag'=>202,
    'new_idpag'=>101,'request_hash'=>str_repeat('c',64),'snapshot_hash'=>str_repeat('d',64)] as $f=>$v)
    $reject(fn()=>Packet::staged(array_replace($j,[$f=>$v]),$r,$i,$o,$d));
foreach (['destination'=>21,'destination_idpag'=>203,'reservation_sha256'=>str_repeat('c',64),
    'evidence_ref'=>"bad\nref"] as $f=>$v)
    $reject(fn()=>Packet::staged(array_replace($j,['paid_stage'=>json_encode(array_replace($stage,[$f=>$v]),JSON_THROW_ON_ERROR)]),$r,$i,$o,$d));
foreach (['payment_cents'=>1,'price_cents'=>9499,'idpag'=>101] as $f=>$v)
    $reject(fn()=>Packet::staged($j,$r,$i,$o,array_replace($d,[$f=>$v])));
foreach (['price'=>7999,'fee'=>1499,'paid'=>1,'due'=>9499,'destination_paid'=>1,
    'reserved_at_origin'=>1,'refund'=>1,'treatment'=>'RETURN','fee_prior'=>501,'fee_increment'=>999] as $f=>$v)
    $reject(fn()=>Packet::staged($j,$r,array_replace($i,['amounts'=>array_replace($m,[$f=>$v])]),$o,$d));

$academic=['source_state'=>'0','source_perenne'=>'0','source_identity_sha256'=>str_repeat('1',64),
    'destination_identity_sha256'=>str_repeat('2',64),'moodle_plan_sha256'=>str_repeat('3',64),
    'preparation_request_hash'=>$hash,'preparation_snapshot_hash'=>$snapshot,'reason'=>'Fixture'];
$p=['schema'=>'UC071_EVIDENCE_CONTEXT_V1','status'=>'INDEPENDENT_APPROVAL_REQUIRED',
    'operation_key'=>$k,'actor'=>$actor,'origin'=>$o,'destination'=>$d,'input_hash'=>$r['input_hash'],'intent'=>$i,
    'preparation_phase'=>'PAID_DESTINATION_STAGED','stage_sha256'=>Binding::digest($stage),
    'unpaid_no_money'=>true,'receipt_candidates'=>[],'unresolved_lots'=>[],'reservations'=>[],
    'destination_reservations'=>[],'notice_data_sha256'=>str_repeat('e',64),'unpaid_academic'=>$academic]+$actual;
$a=['schema'=>'UC071_UNPAID_FISCAL_FINAL_V1','origin_kind'=>'COURSE_CHANGE','approved'=>true,
    'actor'=>$actor,'operation_key'=>$k,'request_input_hash'=>$r['input_hash'],'origin'=>10,'destination'=>20,
    'source_idpag'=>101,'destination_idpag'=>202,'stage_sha256'=>$p['stage_sha256'],'prepared_scope_sha256'=>$hash,
    'fiscal_resolved'=>true,'requires_invoice_scope'=>true,'fiscal_action'=>'NONE','notice_data_sha256'=>str_repeat('e',64),
    'academic'=>$academic,'amounts'=>array_intersect_key($m,array_flip(['price','fee','paid','due','fee_prior','fee_increment'])),
    'unpaid_fiscal_resolution'=>['schema'=>'UC071_UNPAID_FISCAL_RESOLUTION_V1','source_invoice'=>null,
        'destination_invoice'=>$to,'destination_fee_line_id'=>22]];
$ok(fn()=>Packet::assertFinal($p,$a));
foreach (['actor'=>'other','destination'=>10,'source_idpag'=>202,'destination_idpag'=>101,
    'stage_sha256'=>str_repeat('c',64),'request_input_hash'=>str_repeat('c',64),'prepared_scope_sha256'=>str_repeat('c',64),
    'fiscal_resolved'=>false,'fiscal_action'=>'RECTIFY','requires_invoice_scope'=>false,'notice_data_sha256'=>str_repeat('f',64),'academic'=>[],
    'event'=>null,'parts'=>[],'reserve_parts'=>[],'uuid_operation'=>null] as $f=>$v)
    $reject(fn()=>Packet::assertFinal($p,array_replace($a,[$f=>$v])));
foreach (['unpaid_no_money'=>false,'receipt_candidates'=>['lot'],'unresolved_lots'=>['lot'],
    'reservations'=>['refund'],'destination_reservations'=>['refund']] as $f=>$v)
    $reject(fn()=>Packet::assertFinal(array_replace($p,[$f=>$v]),$a));
foreach (['price'=>8001,'fee'=>1501,'paid'=>1,'due'=>9499,'fee_prior'=>0,'fee_increment'=>1500,'refund'=>0] as $f=>$v)
    $reject(fn()=>Packet::assertFinal($p,array_replace($a,['amounts'=>array_replace($a['amounts'],[$f=>$v])])));
foreach (['source_state'=>'1','source_perenne'=>'1','source_identity_sha256'=>str_repeat('f',64),
    'destination_identity_sha256'=>str_repeat('f',64),'moodle_plan_sha256'=>str_repeat('f',64),
    'preparation_request_hash'=>str_repeat('f',64),'preparation_snapshot_hash'=>str_repeat('f',64),'reason'=>'Other'] as $f=>$v)
    $reject(fn()=>Packet::assertFinal($p,array_replace($a,['academic'=>array_replace($academic,[$f=>$v])])));
$bad=$a;$bad['unpaid_fiscal_resolution']['source_invoice']=$from;
$reject(fn()=>Packet::assertFinal($p,$bad));
echo "PASS $n unpaid fiscal packet assertions (no DB)\n";
