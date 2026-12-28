<?php
declare(strict_types=1);
require __DIR__.'/../app/CanviCursMail.php';
$event='11111111-1111-4111-8111-111111111111';
$case='22222222-2222-4222-8222-222222222222';
$c=['schema'=>'UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','event'=>$event,'origin'=>11,'destination'=>12,
    'origin_idpag'=>101,'destination_idpag'=>102,'approval_sha256'=>str_repeat('a',64),
    'projection_sha256'=>str_repeat('b',64),'source_state'=>'1','price_cents'=>4000,'fee_cents'=>0,
    'original_paid_cents'=>5000,'destination_paid_cents'=>4000,'reserved_at_origin_cents'=>1000,
    'refund_cents'=>1000,'treatment'=>'devolucio-total','surplus_case_id'=>$case];
$n=0;
$check=static function(bool $ok)use(&$n):void{if(!$ok)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(array $v)use($check):void{try{CanviCursMail::confirmedAmounts($v);}catch(DomainException){$check(true);return;}throw new RuntimeException('Unsafe notice accepted');};
foreach ([['',3000,3000,0,0,null],['',4000,4000,0,0,null],['reserva',5000,5000,0,0,null],
    ['decisio-pendent',5000,4000,1000,0,$case],['devolucio-total',5000,4000,1000,1000,$case],
    ['devolucio-parcial',5000,4500,500,500,$case]] as [$t,$paid,$dest,$held,$refund,$id]) {
    $v=array_replace($c,['treatment'=>$t,'original_paid_cents'=>$paid,'destination_paid_cents'=>$dest,
        'reserved_at_origin_cents'=>$held,'refund_cents'=>$refund,'surplus_case_id'=>$id]);
    $a=CanviCursMail::confirmedAmounts($v);
    $check($a===['price'=>4000,'fee'=>0,'paid'=>$paid,'destination_paid'=>$dest,'treatment'=>$t,'refund'=>$refund]);
}
foreach (['schema'=>'PREVIEW','event'=>'bad','source_state'=>'C','approval_sha256'=>'bad','projection_sha256'=>'bad',
    'origin'=>0,'destination'=>11,'origin_idpag'=>102,'destination_idpag'=>'102','price_cents'=>0,'fee_cents'=>1,
    'original_paid_cents'=>4999,'destination_paid_cents'=>5000,'reserved_at_origin_cents'=>0,
    'refund_cents'=>999,'treatment'=>'reserva','surplus_case_id'=>null] as $k=>$v) {
    $reject(array_replace($c,[$k=>$v]));
}
$v=$c;unset($v['surplus_case_id']);$reject($v);
$v=array_replace($c,['treatment'=>'','original_paid_cents'=>3000,'destination_paid_cents'=>3000,
    'reserved_at_origin_cents'=>0,'refund_cents'=>0]);$reject($v);
$fee=array_replace($c,['price_cents'=>4000,'fee_cents'=>1000,
    'fee_prior_cents'=>500,'fee_increment_cents'=>500,'destination_paid_cents'=>5000,
    'reserved_at_origin_cents'=>0,'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null]);
$check(CanviCursMail::confirmedAmounts($fee)===['price'=>4000,'fee'=>1000,'paid'=>5000,
    'destination_paid'=>5000,'treatment'=>'','refund'=>0,'fee_prior'=>500]);
$refund=array_replace($fee,['original_paid_cents'=>6000,'reserved_at_origin_cents'=>1000,
    'refund_cents'=>1000,'treatment'=>'devolucio-total','surplus_case_id'=>$case]);
$check(CanviCursMail::confirmedAmounts($refund)['fee_prior']===500);
foreach (['fee_increment_cents'=>499,'fee_prior_cents'=>-1,'original_paid_cents'=>4999,
    'destination_paid_cents'=>4999] as $k=>$v) $reject(array_replace($fee,[$k=>$v]));
// Same partition as the linked payment invitation: no fake payment of
// the debt. The context carries the independent fee attestation.
$partial=array_replace($fee,['original_paid_cents'=>3000,'destination_paid_cents'=>3000,'fee_transfer_cents'=>1000]);
$check(CanviCursMail::confirmedAmounts($partial)===['price'=>4000,'fee'=>1000,'paid'=>3000,
    'destination_paid'=>3000,'treatment'=>'','refund'=>0,'fee_prior'=>500]);
$bad=$partial;unset($bad['fee_transfer_cents']);$reject($bad);
$reject(array_replace($partial,['fee_transfer_cents'=>999]));
$reject(array_replace($partial,['original_paid_cents'=>999,'destination_paid_cents'=>999]));
$reject(array_replace($fee,['fee_transfer_cents'=>1000]));
$v2=array_replace($partial,['fee_course_first'=>true,'fee_transfer_cents'=>0]);
$check(CanviCursMail::confirmedAmounts($v2)['fee']===1000);
$low=array_replace($v2,['original_paid_cents'=>100,'destination_paid_cents'=>100]);
$check(CanviCursMail::confirmedAmounts($low)['paid']===100);
$reject(array_replace($low,['fee_transfer_cents'=>1000]));
$reject(array_replace($low,['fee_course_first'=>false]));
$almost=array_replace($v2,['original_paid_cents'=>4500,'destination_paid_cents'=>4500,'fee_transfer_cents'=>500]);
$check(CanviCursMail::confirmedAmounts($almost)['paid']===4500);
$reject(array_replace($fee,['fee_course_first'=>true]));
echo "PASS $n confirmed course-change notice assertions\n";
