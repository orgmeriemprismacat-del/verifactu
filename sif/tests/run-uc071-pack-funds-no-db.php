<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Service/PackCourseChangeFundsPlan.php';
use Prisma\Sif\Service\PackCourseChangeFundsPlan as Plan;
$n=0;
$check=static function(bool $ok,string $label) use (&$n):void {
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    ++$n;
};
$deny=static function(callable $fn,string $reason) use ($check):void {
    try {$fn();} catch (DomainException $e) {$check($e->getMessage()===$reason,$reason);return;}
    throw new RuntimeException('Expected '.$reason);
};
function preview(string $a='67.50',string $b='67.50',string $pa='67.50',string $pb='52.50',string $fee='0.00'):array {
    return ['kind'=>'PACK','idpag'=>123,'pack_origin_id'=>9,'same_hours'=>false,
        'total_before'=>'120.00','total_after'=>number_format((float)$a+(float)$b,2,'.',''),
        'web_projection'=>['paid_before'=>number_format((float)$pa+(float)$pb,2,'.','')],
        'management_fee'=>['amount'=>$fee],
        'lines'=>[
            ['enrollment_id'=>11,'ordinal'=>1,'replaced'=>false,'a_pagar_before'=>'67.50',
                'a_pagar_after'=>$a,'base_after'=>'90.00','discount_after'=>number_format(90-(float)$a,2,'.',''),'pagament_web_before'=>$pa,'after_edition'=>['course'=>'A']],
            ['enrollment_id'=>12,'ordinal'=>2,'replaced'=>true,'a_pagar_before'=>'52.50',
                'a_pagar_after'=>$b,'base_after'=>'90.00','discount_after'=>number_format(90-(float)$b,2,'.',''),'pagament_web_before'=>$pb,'after_edition'=>['course'=>'C']],
        ]];
}
function ledger(string $a='67.50',string $b='52.50'):array {
    return [11=>['available'=>$a,'holder_key'=>'owner-a'],12=>['available'=>$b,'holder_key'=>'owner-a'],13=>['available'=>'0.00','holder_key'=>null]];
}
$build=static fn(array $p,array $l,string $mode='FULL')=>Plan::build($p,12,13,$l,$mode);
$p=$build(preview(),ledger());
$check($p['status']==='FUNDS_PLAN_READY' && $p['pack_pending']==='15.00','increase');
$check($p['transfers']===[['order'=>1,'source_enrollment_id'=>12,'target_enrollment_id'=>13,'amount'=>'52.50']],'same retained line');
$check(array_column($p['after'],'pagament_after')===['67.50','52.50'],'ordered funds');
$p=$build(preview('52.50','52.50'),ledger());
$check($p['status']==='EXCESS_DECISION_REQUIRED' && $p['pack_excess']==='15.00','full excess not issued');
$check($p['unresolved_excess_by_source']===[12=>'15.00'],'actual excess origin after deterministic routing');
$check($p['creates_credit_or_refund']===false,'no fabricated credit');
$p=$build(preview('52.50','52.50'),ledger(),'TRANSITIONAL');
$check($p['status']==='MANUAL_EXCESS_REVIEW','transitional excess blocked');
$p=$build(preview('52.50','52.50','67.50','12.50'),ledger('67.50','12.50'));
$check($p['transfers']===[
    ['order'=>1,'source_enrollment_id'=>11,'target_enrollment_id'=>13,'amount'=>'15.00'],
    ['order'=>2,'source_enrollment_id'=>12,'target_enrollment_id'=>13,'amount'=>'12.50']
],'retained course releases excess coverage to new course');
$check(array_column($p['after'],'pagament_after')===['52.50','27.50'] && $p['pack_pending']==='25.00','partial conserved');
$p=$build(preview('80.00','55.00','67.50','12.50'),ledger('67.50','12.50'));
$check($p['transfers'][0]['target_enrollment_id']===11 && $p['transfers'][0]['amount']==='12.50','ordered earlier course funded first');
$check($p['after'][1]['pagament_after']==='0.00','no premature later allocation');
$p=$build(preview('67.50','52.50','0.00','0.00'),ledger('0.00','0.00'));
$check($p['transfers']===[] && $p['pack_pending']==='120.00','unpaid');
$p=$build(preview('67.50','52.50'),ledger(),'TRANSITIONAL');
$check($p['status']==='TRANSITIONAL_RECONCILIATION_REQUIRED','paid transitional not auto');
$p=$build(preview('67.50','52.50','0.00','0.00'),ledger('0.00','0.00'),'TRANSITIONAL');
$check($p['status']==='FUNDS_PLAN_READY' && $p['transfers']===[],'unpaid transitional has no monetary effects');
$p=$build(preview('52.50','52.50','67.50','52.50','20.00'),ledger());
$check($p['status']==='FEE_REQUIRES_SEPARATE_COVERAGE' && $p['pack_excess']==='15.00','fee separate');
$bad=ledger();$bad[12]['holder_key']='owner-b';$deny(fn()=>$build(preview(),$bad),'PACK_EXECUTION_MULTIPLE_HOLDERS');
$bad=ledger();$bad[12]['holder_key']=null;$deny(fn()=>$build(preview(),$bad),'PACK_EXECUTION_HOLDER_UNVERIFIED');
$bad=ledger();$bad[12]['available']='52.49';$deny(fn()=>$build(preview(),$bad),'PACK_EXECUTION_LEDGER_MISMATCH');
$bad=ledger();$bad[13]['available']='0.01';$deny(fn()=>$build(preview(),$bad),'PACK_EXECUTION_TOTAL_OR_TARGET_MISMATCH');
$bad=ledger();unset($bad[12]);$deny(fn()=>$build(preview(),$bad),'PACK_EXECUTION_LEDGER_MISSING');
$bad=preview();$bad['lines'][1]['ordinal']=1;$deny(fn()=>$build($bad,ledger()),'PACK_EXECUTION_SCOPE_INVALID');
$bad=preview();$bad['lines'][1]['discount_after']='0.00';$deny(fn()=>$build($bad,ledger()),'PACK_EXECUTION_PRICE_MISMATCH');
$bad=preview();$bad['same_hours']=true;$deny(fn()=>$build($bad,ledger()),'PACK_EXECUTION_PRICE_MISMATCH');
$bad=preview();$bad['total_after']='1.00';$deny(fn()=>$build($bad,ledger()),'PACK_EXECUTION_TOTAL_OR_TARGET_MISMATCH');
$bad=preview();$bad['lines'][0]['a_pagar_after']=67.5;$deny(fn()=>$build($bad,ledger()),'PACK_EXECUTION_MONEY_INVALID');
$bad=preview();$bad['lines'][1]['replaced']=false;$deny(fn()=>$build($bad,ledger()),'PACK_EXECUTION_SCOPE_INVALID');
echo "UC071 PACK family funds: $n PASS / 0 FAIL (no DB)\n";
