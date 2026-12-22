<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetPaidCourseChangePreparation.php';

use IntranetPaidCourseChangePreparation as Prep;
$edition=[2027,'01','B'];
$a=['origin'=>11,'actor'=>'secretaria','origin_kind'=>'COURSE_CHANGE','approved'=>true,
    'fiscal_resolved'=>true,'requires_invoice_scope'=>false,'fiscal_action'=>'NONE',
    'operation_key'=>'change-1','approval_ref'=>'approval-1','fiscal_evidence_ref'=>'fiscal-1',
    'source_edition'=>[2026,'12','A'],'target_edition'=>$edition,'source_idpag'=>101,
    'paid_cents'=>5000,'source_price_cents'=>5000,'destination_price_cents'=>4000];
$scope=Prep::scope($a,'secretaria',11,$edition);
$snapshot=str_repeat('a',64);
$job=['phase'=>'PAID_PREPARED','source_id'=>'11','actor'=>'secretaria','old_idpag'=>'101',
    'new_idpag'=>'102','target_id'=>null,'request_hash'=>Prep::digest($scope),
    'snapshot_hash'=>Prep::checkpointDigest($snapshot,102),'paid_preparation'=>json_encode(['reserved_idpag'=>102,'scope'=>array_reverse($scope,true)],JSON_THROW_ON_ERROR)];
$n=0;
$check=static function(bool $ok) use (&$n):void {
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(callable $fn) use ($check):void {
    try { $fn(); } catch (DomainException|JsonException) { $check(true);return; }
    throw new RuntimeException('Unsafe paid preparation accepted');
};
Prep::assertPrepared($job,$scope,$snapshot);$check(true);
$b=$job;$b['phase']='PAID_PAY_BLOCKED';Prep::assertPrepared($b,$scope,$snapshot);$check(true);
$check(Prep::digest(array_reverse($scope,true))===Prep::digest($scope));
foreach (['origin'=>12,'actor'=>'other','origin_kind'=>'MASS_CANCELLATION','approved'=>false,
    'fiscal_resolved'=>false,'requires_invoice_scope'=>true,'fiscal_action'=>'RECTIFY_DIFFERENCE',
    'operation_key'=>'','approval_ref'=>'','fiscal_evidence_ref'=>'',
    'source_edition'=>$edition,'target_edition'=>[2027,'02','B'],'source_idpag'=>0,
    'paid_cents'=>0,'source_price_cents'=>'5000','destination_price_cents'=>40.0] as $k=>$v) {
    $b=$a;$b[$k]=$v;$reject(fn()=>Prep::scope($b,'secretaria',11,$edition));
}
foreach (['phase'=>'PAY_PENDING','source_id'=>'12','actor'=>'other','old_idpag'=>'100',
    'new_idpag'=>'101','target_id'=>13,'request_hash'=>str_repeat('0',64),
    'snapshot_hash'=>str_repeat('0',64),'paid_preparation'=>'{'] as $k=>$v) {
    $b=$job;$b[$k]=$v;$reject(fn()=>Prep::assertPrepared($b,$scope,$snapshot));
}
$b=$job;unset($b['target_id']);$reject(fn()=>Prep::assertPrepared($b,$scope,$snapshot));
$b=$scope;$b['paid_cents']=4999;$reject(fn()=>Prep::assertPrepared($job,$b,$snapshot));
$b=$scope;$b['destination_price_cents']=3999;$reject(fn()=>Prep::assertPrepared($job,$b,$snapshot));
$b=$scope;$b['operation_key']='change-2';$reject(fn()=>Prep::assertPrepared($job,$b,$snapshot));
$b=$job;$c=$scope;$c['target_edition']=[2027,'02','B'];
$b['paid_preparation']=json_encode(['reserved_idpag'=>102,'scope'=>$c],JSON_THROW_ON_ERROR);$reject(fn()=>Prep::assertPrepared($b,$scope,$snapshot));
$b=$job;$b['new_idpag']='103';$reject(fn()=>Prep::assertPrepared($b,$scope,$snapshot));
$b=$job;$b['paid_preparation']=json_encode(['reserved_idpag'=>103,'scope'=>$scope],JSON_THROW_ON_ERROR);$reject(fn()=>Prep::assertPrepared($b,$scope,$snapshot));
// A reservation is not a capability: only PAY-blocked can stage.
$blocked=$job;$blocked['phase']='PAID_PAY_BLOCKED';
$reservation=Prep::stageReservation($scope,$blocked);
$lease=['reservation'=>$reservation,'evidence_ref'=>'independent-fence-1','source_revoked'=>true,
    'reserved_idpag_fenced'=>true,'all_writers_excluded'=>true,'hold_until_ack'=>true];
$proof=Prep::stageProof($reservation,$lease,12);
$check($proof['destination_idpag']===102&&$proof['destination']===12
    &&$proof['reservation_sha256']===Prep::digest($reservation));
$reject(fn()=>Prep::stageReservation($scope,$job));
foreach (['source_revoked','reserved_idpag_fenced','all_writers_excluded','hold_until_ack'] as $k) {
    $b=$lease;$b[$k]=false;$reject(fn()=>Prep::stageProof($reservation,$b,12));
}
$b=$lease;$b['reservation']['reserved_idpag']=103;$reject(fn()=>Prep::stageProof($reservation,$b,12));
$b=$lease;$b['evidence_ref']='';$reject(fn()=>Prep::stageProof($reservation,$b,12));
$reject(fn()=>Prep::stageProof($reservation,$lease,11));
$staged=$blocked;$staged['phase']='PAID_DESTINATION_STAGED';$staged['target_id']='12';
Prep::assertPrepared($staged,$scope,$snapshot,true);$check(true);
$reject(fn()=>Prep::assertPrepared($staged,$scope,$snapshot));
$check(Prep::stageReservation($scope,$staged)===$reservation);
$check(Prep::sourceFractionTerms(['FRACCIONAT'=>'0','FRACCIO'=>'0'],3000,5000));
$check(Prep::sourceFractionTerms(['FRACCIONAT'=>'1','FRACCIO'=>'0'],3000,5000));
$check(!Prep::sourceFractionTerms(['FRACCIONAT'=>'1','FRACCIO'=>'0'],5000,5000));
$check(!Prep::sourceFractionTerms(['FRACCIONAT'=>'1','FRACCIO'=>'1'],3000,5000));
$check(!Prep::sourceFractionTerms(['FRACCIONAT'=>'3','FRACCIO'=>'0'],3000,5000));
$check(!Prep::sourceFractionTerms(['FRACCIONAT'=>'1'],3000,5000));
$history=['FRACCIONAT'=>'1','FRACCIO'=>"(30 € 01/12/2026)\n(20 € 15/12/2026)"];
$hash=Prep::sourceFractionDigest($history);
$check(is_string($hash)&&strlen($hash)===64);
$check(Prep::sourceFractionTerms($history,3000,5000,$hash));
$check(Prep::sourceFractionTerms($history,5000,5000,$hash));
$check(!Prep::sourceFractionTerms($history,5000,5000));
$check(!Prep::sourceFractionTerms($history,5000,5000,str_repeat('0',64)));
$check(!Prep::sourceFractionTerms(['FRACCIONAT'=>'1','FRACCIO'=>'changed'],5000,5000,$hash));
$check(!Prep::sourceFractionTerms($history,0,5000,$hash));
$check(Prep::sourceFractionDigest(['FRACCIONAT'=>'1','FRACCIO'=>"bad\0"])===null);
$expanded=Prep::scope($a+['source_fraction_sha256'=>$hash],'secretaria',11,$edition);
$check($expanded['source_fraction_sha256']===$hash&&Prep::digest($expanded)!==Prep::digest($scope));
$reject(fn()=>Prep::scope($a+['source_fraction_sha256'=>'bad'],'secretaria',11,$edition));

$planned=array_replace($a,['fiscal_plan'=>'MANUAL_REPLACEMENT','fiscal_resolved'=>false,'requires_invoice_scope'=>true]);
$manual=Prep::scope($planned,'secretaria',11,$edition);
$check($manual['fiscal_plan']==='MANUAL_REPLACEMENT'&&$manual['requires_invoice_scope']===true);
$check(Prep::digest($manual)!==Prep::digest($scope));
foreach (['fiscal_resolved'=>true,'requires_invoice_scope'=>false,'fiscal_plan'=>'UNKNOWN',
    'manual_fiscal_resolution'=>[],'fiscal_action'=>'RECTIFY_AND_REISSUE'] as $k=>$v) {
    $b=$planned;$b[$k]=$v;$reject(fn()=>Prep::scope($b,'secretaria',11,$edition));
}
$manualJob=$job;$manualJob['request_hash']=Prep::digest($manual);
$manualJob['paid_preparation']=json_encode(['reserved_idpag'=>102,'scope'=>$manual],JSON_THROW_ON_ERROR);
Prep::assertPrepared($manualJob,$manual,$snapshot);$check(true);
$reject(fn()=>Prep::assertPrepared($manualJob,$scope,$snapshot));
$feePrep=array_replace($planned,['source_price_cents'=>5000,'paid_cents'=>5000,
    'destination_price_cents'=>5000,'fee_prior_cents'=>500,'fee_increment_cents'=>500]);
$feeScope=Prep::scope($feePrep,'secretaria',11,$edition);
$check($feeScope['fee_prior_cents']===500&&$feeScope['fee_increment_cents']===500
    &&$feeScope['destination_price_cents']===5000);
foreach (['paid_cents'=>5001,'fee_prior_cents'=>-1,'fee_increment_cents'=>4500] as $k=>$v) {
    $bad=$feePrep;$bad[$k]=$v;$reject(fn()=>Prep::scope($bad,'secretaria',11,$edition));
}
$bad=$feePrep;unset($bad['fee_increment_cents']);$reject(fn()=>Prep::scope($bad,'secretaria',11,$edition));
// Paid 30, new price 50 + fee 5: preparation may stage the 55
// obligation without any execution. The final owner still requires signed
// fee collection and real UC004 proof before transferring the money.
$partPrep=array_replace($feePrep,['paid_cents'=>3000,'destination_price_cents'=>5500,
    'fee_prior_cents'=>0,'fee_increment_cents'=>500]);
$partScope=Prep::scope($partPrep,'secretaria',11,$edition);
$check($partScope['paid_cents']===3000&&$partScope['destination_price_cents']===5500);
$check(Prep::scope(array_replace($partPrep,['paid_cents'=>499]),'secretaria',11,$edition)['paid_cents']===499);
$nextPrep=array_replace($feePrep,['destination_price_cents'=>6000]);
$check(Prep::scope($nextPrep,'secretaria',11,$edition)['destination_price_cents']===6000);
// A successor can stage its new total while the old obligation is still
// partially paid; the SIF owner verifies the predecessor's actual signed
// fee coverage before NEW. The preparation cannot itself debit receipts.
$subsequent=array_replace($feePrep,['paid_cents'=>3500,'destination_price_cents'=>6000]);
$subsequentScope=Prep::scope($subsequent,'secretaria',11,$edition);
$check($subsequentScope['paid_cents']===3500&&$subsequentScope['fee_prior_cents']===500
    &&$subsequentScope['destination_price_cents']===6000);
$check(Prep::scope(array_replace($subsequent,['paid_cents'=>999]),'secretaria',11,$edition)['paid_cents']===999);
$reject(fn()=>Prep::scope(array_replace($subsequent,['paid_cents'=>0]),'secretaria',11,$edition));
// Zero-paid fiscal staging uses the existing reservation/fence without
// pretending a payment exists. The fiscal plan is unresolved by design.
$zero=array_replace($a,['paid_cents'=>0,'destination_price_cents'=>6500,'fiscal_resolved'=>false,
    'requires_invoice_scope'=>true,'fiscal_plan'=>'MANUAL_UNPAID_NEW','source_invoice'=>null,
    'fee_prior_cents'=>500,'fee_increment_cents'=>1000]);
$zeroScope=Prep::scope($zero,'secretaria',11,$edition);
$check($zeroScope['schema']==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'
    &&$zeroScope['paid_cents']===0&&$zeroScope['source_invoice']===null);
$invoice='00000000-0000-4000-8000-000000000001';
$rectify=array_replace($zero,['fiscal_plan'=>'MANUAL_UNPAID_REPLACEMENT','source_invoice'=>$invoice]);
$rectifyScope=Prep::scope($rectify,'secretaria',11,$edition);
$check($rectifyScope['source_invoice']===$invoice&&Prep::digest($rectifyScope)!==Prep::digest($zeroScope));
foreach (['fiscal_resolved'=>true,'requires_invoice_scope'=>false,'fiscal_plan'=>'MANUAL_REPLACEMENT',
    'paid_cents'=>1,'source_invoice'=>$invoice] as $k=>$v) {
    $reject(fn()=>Prep::scope(array_replace($zero,[$k=>$v]),'secretaria',11,$edition));
}
$bad=$zero;unset($bad['fee_prior_cents'],$bad['fee_increment_cents']);
$reject(fn()=>Prep::scope($bad,'secretaria',11,$edition));
$reject(fn()=>Prep::scope(array_replace($rectify,['source_invoice'=>null]),'secretaria',11,$edition));
$check(Prep::sourceFractionTerms(['FRACCIONAT'=>'1','FRACCIO'=>'0'],0,5000));
$check(!Prep::sourceFractionTerms($history,0,5000,$hash));
$zeroJob=array_replace($job,['request_hash'=>Prep::digest($zeroScope),
    'paid_preparation'=>json_encode(['reserved_idpag'=>102,'scope'=>$zeroScope],JSON_THROW_ON_ERROR)]);
Prep::assertPrepared($zeroJob,$zeroScope,$snapshot);$check(true);
$reject(fn()=>Prep::assertPrepared($zeroJob,$rectifyScope,$snapshot));
$noFee=array_replace($rectify,['destination_price_cents'=>5000]);
unset($noFee['fee_prior_cents'],$noFee['fee_increment_cents']);
$noFeeScope=Prep::scope($noFee,'secretaria',11,$edition);
$check($noFeeScope['source_invoice']===$invoice&&$noFeeScope['paid_cents']===0
    &&!array_key_exists('fee_prior_cents',$noFeeScope)&&!array_key_exists('fee_increment_cents',$noFeeScope));
$reject(fn()=>Prep::scope(array_replace($noFee,['fiscal_plan'=>'MANUAL_UNPAID_NEW','source_invoice'=>null]),'secretaria',11,$edition));
$reject(fn()=>Prep::scope($noFee+['fee_prior_cents'=>0,'fee_increment_cents'=>0],'secretaria',11,$edition));
echo "PASS $n paid preparation assertions\n";
