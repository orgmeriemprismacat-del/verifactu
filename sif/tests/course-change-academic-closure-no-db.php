<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeAcademicClosure as Closure;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeAcademicClosure.php';
$row=['ID'=>'11','IDPAG'=>'101','ANY'=>'2026','MES'=>'12','CURS'=>'A','Grup'=>'B','usuari'=>'fixture',
    'state'=>'1','PERENNE'=>'0','CERTIFICAT'=>'0','DATA_BAIXA'=>null,'QUI_BAIXA'=>null,'MOTIU_BAIXA'=>''];
$plan=[['CURRENT','2026A12B',['membership'=>'1','assignment'=>'2','student'=>'3','course'=>'4',
    'enrol'=>'manual','shortname'=>'student','component'=>'','deleted'=>'0']]];
$a=['origin'=>11,'destination'=>12,'actor'=>'secretaria','operation_key'=>'change-1',
    'source_edition'=>[2026,'12','A'],'target_edition'=>[2027,'01','B'],
    'fiscal_evidence_ref'=>'fiscal-1','amounts'=>['paid'=>5000,'price'=>4000],
    'baseline'=>[11=>['idpag'=>101],12=>['idpag'=>102]],'academic'=>[
    'reason'=>'Primer canvi','source_state'=>'1','source_perenne'=>'0','source_identity_sha256'=>Closure::sourceIdentity($row),
    'moodle_plan_sha256'=>Closure::digest($plan),'preparation_request_hash'=>str_repeat('a',64),
    'preparation_snapshot_hash'=>str_repeat('b',64)]];
$prep=['scope'=>['schema'=>'PAID_COURSE_CHANGE_PREPARATION_V1','operation_key'=>'change-1','origin'=>11,
    'actor'=>'secretaria','source_edition'=>$a['source_edition'],'target_edition'=>$a['target_edition'],
    'source_idpag'=>101,'approval_ref'=>'approval-1','fiscal_evidence_ref'=>'fiscal-1',
    'paid_cents'=>5000,'source_price_cents'=>5000,'destination_price_cents'=>4000],'reserved_idpag'=>102];
$a['academic']['preparation_request_hash']=Binding::digest($prep['scope']);
$job=['phase'=>'PAID_DESTINATION_STAGED','source_id'=>'11','target_id'=>'12','actor'=>'secretaria','old_idpag'=>'101',
    'new_idpag'=>'102','request_hash'=>$a['academic']['preparation_request_hash'],'snapshot_hash'=>str_repeat('b',64),'paid_academic'=>null,
    'paid_preparation'=>json_encode($prep,JSON_THROW_ON_ERROR),'moodle_plan'=>json_encode($plan,JSON_THROW_ON_ERROR)];
$n=0;
$check=static function()use(&$n):void{++$n;};
$reject=static function(callable $fn)use($check):void{try{$fn();}catch(DomainException|JsonException){$check();return;}throw new RuntimeException('Unsafe closure accepted');};
Closure::assertJob($a,$job);$check();Closure::assertSource($a,$row,false);$check();
$closed=array_replace($row,['state'=>'C','PERENNE'=>'X','DATA_BAIXA'=>'2026-12-17 01:00:00','QUI_BAIXA'=>'secretaria','MOTIU_BAIXA'=>'Historial Primer canvi']);
Closure::assertSource($a,$closed,true);$check();
$b=$job;$b['phase']='PAID_MOODLE_PENDING';$b['paid_academic']='{}';Closure::assertJob($a,$b);$check();
foreach (['phase'=>'PAID_PAY_BLOCKED','source_id'=>'13','target_id'=>'14','actor'=>'other','old_idpag'=>'103','new_idpag'=>'104',
    'request_hash'=>str_repeat('c',64),'snapshot_hash'=>str_repeat('d',64),'paid_academic'=>'{}','paid_preparation'=>'{}','moodle_plan'=>'[]'] as $k=>$v){
    $b=$job;$b[$k]=$v;$reject(fn()=>Closure::assertJob($a,$b));
}
foreach (['reason'=>'<bad>','source_state'=>'X','source_perenne'=>'X','source_identity_sha256'=>'bad','moodle_plan_sha256'=>str_repeat('e',64)] as $k=>$v){
    $b=$a;$b['academic'][$k]=$v;$reject(fn()=>Closure::assertJob($b,$job));
}
foreach (['Grup'=>'C','usuari'=>'other','IDPAG'=>'103','CERTIFICAT'=>'1','state'=>'X','PERENNE'=>'1','DATA_BAIXA'=>'2026-12-17'] as $k=>$v){
    $b=$row;$b[$k]=$v;$reject(fn()=>Closure::assertSource($a,$b,false));
}
foreach (['state'=>'1','PERENNE'=>'0','DATA_BAIXA'=>null,'QUI_BAIXA'=>'other','MOTIU_BAIXA'=>'Altres motius'] as $k=>$v){
    $b=$closed;$b[$k]=$v;$reject(fn()=>Closure::assertSource($a,$b,true));
}
// Original producer digest must match the complete persisted scope.
if (Closure::assertJob($a,$job)!==$prep['scope']) throw new RuntimeException('Scope not returned');
$check();
$b=$job;$p=$prep;$p['scope']=array_reverse($p['scope'],true);
$b['paid_preparation']=json_encode($p,JSON_THROW_ON_ERROR);
if (Binding::digest(Closure::assertJob($a,$b))!==$job['request_hash']) throw new RuntimeException('JSON order');
$check();
foreach (['schema'=>'OTHER','paid_cents'=>4999,'destination_price_cents'=>3999,
    'source_price_cents'=>0,'approval_ref'=>'other','fiscal_evidence_ref'=>'other',
    'source_idpag'=>103,'operation_key'=>'other','actor'=>'other','origin'=>13] as $k=>$v) {
    $b=$job;$p=$prep;$p['scope'][$k]=$v;$b['paid_preparation']=json_encode($p,JSON_THROW_ON_ERROR);
    $reject(fn()=>Closure::assertJob($a,$b));
}
foreach (['paid'=>4999,'price'=>3999] as $k=>$v) {
    $b=$a;$b['amounts'][$k]=$v;$reject(fn()=>Closure::assertJob($b,$job));
}
$b=$a;$b['fiscal_evidence_ref']='other';$reject(fn()=>Closure::assertJob($b,$job));
$b=$job;$p=$prep;$p['scope']['unapproved']='extra';$b['paid_preparation']=json_encode($p,JSON_THROW_ON_ERROR);
$reject(fn()=>Closure::assertJob($a,$b));
$b=$job;$p=$prep;unset($p['scope']['approval_ref']);$b['paid_preparation']=json_encode($p,JSON_THROW_ON_ERROR);
$reject(fn()=>Closure::assertJob($a,$b));
$b=$job;$p=$prep;$p['reserved_idpag']=103;$b['paid_preparation']=json_encode($p,JSON_THROW_ON_ERROR);
$reject(fn()=>Closure::assertJob($a,$b));
// Producer and consumer must bind the same original staging checkpoint.
$reservation=['schema'=>'UC071_STAGE_RESERVATION_V1','operation_key'=>$a['operation_key'],
    'origin'=>11,'actor'=>'secretaria','source_idpag'=>101,'reserved_idpag'=>102,
    'request_hash'=>$job['request_hash'],'snapshot_hash'=>$job['snapshot_hash']];
$proof=['schema'=>'UC071_STAGE_PROOF_V1','reservation_sha256'=>Binding::digest($reservation),
    'evidence_ref'=>'independent-fence-1','destination'=>12,'destination_idpag'=>102];
$reject(fn()=>Closure::assertStageProof($a,$job)); // no fabricated legacy proof
$a['academic']['stage_sha256']=Binding::digest($proof);
$job['paid_stage']=json_encode($proof,JSON_THROW_ON_ERROR);
Closure::assertStageProof($a,$job);$check();
foreach (['schema'=>'OTHER','destination'=>13,'destination_idpag'=>103,
    'reservation_sha256'=>str_repeat('0',64),'evidence_ref'=>'other'] as $k=>$v) {
    $b=$job;$p=$proof;$p[$k]=$v;$b['paid_stage']=json_encode($p,JSON_THROW_ON_ERROR);
    $reject(fn()=>Closure::assertStageProof($a,$b));
}
$b=$a;$b['academic']['stage_sha256']=str_repeat('1',64);$reject(fn()=>Closure::assertStageProof($b,$job));
foreach ([[6000,3000,'1'],[6000,5999,'1'],[6000,6000,'0'],[4000,5000,'0']] as [$price,$paid,$expected]) {
    if (Closure::fractionFlag($price,$paid)!==$expected) throw new RuntimeException('Destination fraction flag differs');
    $check();
}
foreach ([[0,100],[100,0],[100,-1]] as $v) $reject(fn()=>Closure::fractionFlag(...$v));
require_once dirname(__DIR__,2).'/intranet/app/IntranetPaidCourseChangePreparation.php';
$history=['FRACCIONAT'=>'1','FRACCIO'=>"(30 € 01/12/2026)\n(20 € 15/12/2026)"];
$hash=Closure::sourceFractionDigest($history);
if ($hash!==IntranetPaidCourseChangePreparation::sourceFractionDigest($history)
    ||!Closure::sourceFractionTerms($history,5000,5000,$hash)
    ||Closure::sourceFractionTerms($history,5000,5000)
    ||Closure::sourceFractionTerms(['FRACCIONAT'=>'1','FRACCIO'=>'changed'],5000,5000,$hash))
    throw new RuntimeException('Fraction history contract differs');$check();
$expanded=$a+['source_fraction_sha256'=>$hash];$j=$job;$p=$prep;
$p['scope']['source_fraction_sha256']=$hash;
$j['paid_preparation']=json_encode($p,JSON_THROW_ON_ERROR);
$j['request_hash']=Binding::digest($p['scope']);
$expanded['academic']['preparation_request_hash']=$j['request_hash'];
Closure::assertJob($expanded,$j);$check();
$reject(fn()=>Closure::assertJob($a,$j)); // unsigned extra history
$bad=$expanded;$bad['source_fraction_sha256']=str_repeat('0',64);
$reject(fn()=>Closure::assertJob($bad,$j));

$manualApproval=$a+['fiscal_plan'=>'MANUAL_REPLACEMENT','fiscal_resolved'=>true,'requires_invoice_scope'=>true];
$manualPrep=$prep;
$manualPrep['scope']['requires_invoice_scope']=true;$manualPrep['scope']['fiscal_plan']='MANUAL_REPLACEMENT';
$manualJob=$job;$manualJob['paid_preparation']=json_encode($manualPrep,JSON_THROW_ON_ERROR);
$manualJob['request_hash']=Binding::digest($manualPrep['scope']);
$manualApproval['academic']['preparation_request_hash']=$manualJob['request_hash'];
Closure::assertJob($manualApproval,$manualJob);$check();
$reject(fn()=>Closure::assertJob(array_replace($manualApproval,['fiscal_resolved'=>false]),$manualJob));
$reject(fn()=>Closure::assertJob(array_replace($manualApproval,['requires_invoice_scope'=>false]),$manualJob));
$missing=$manualApproval;unset($missing['fiscal_plan']);
$reject(fn()=>Closure::assertJob($missing,$manualJob));
$reject(fn()=>Closure::assertJob($manualApproval,$job));
$feeApproval=$manualApproval;
$feeApproval['amounts']=['paid'=>5000,'price'=>4000,'fee'=>1000,'fee_prior'=>500,
    'fee_increment'=>500,'due'=>0,'refund'=>0,'treatment'=>''];
$feePrep=$manualPrep;$feePrep['scope']['destination_price_cents']=5000;
$feePrep['scope']['fee_prior_cents']=500;$feePrep['scope']['fee_increment_cents']=500;
$feeJob=$manualJob;$feeJob['paid_preparation']=json_encode($feePrep,JSON_THROW_ON_ERROR);
$feeJob['request_hash']=Binding::digest($feePrep['scope']);
$feeApproval['academic']['preparation_request_hash']=$feeJob['request_hash'];
if (Closure::assertJob($feeApproval,$feeJob)!==$feePrep['scope']) throw new RuntimeException('Fee scope differs');
$check();$reject(fn()=>Closure::assertJob($feeApproval,$manualJob));
$bad=$feeApproval;$bad['amounts']['fee_prior']=499;$reject(fn()=>Closure::assertJob($bad,$feeJob));
echo "PASS $n academic closure assertions\n";
