<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/plan.php';
function test(bool $x,string $why):void{if(!$x)throw new RuntimeException($why);}
test(PackFinalPlan::scopeMode([])==='HISTORICAL','legacy scope preserved');
test(PackFinalPlan::scopeMode(['scope'=>'OPERATIONAL_UNPAID'])==='OPERATIONAL_UNPAID','early scope explicit');
try{PackFinalPlan::scopeMode(['scope'=>'anything']);throw new RuntimeException('invalid scope accepted');}catch(DomainException $e){test($e->getMessage()==='PACK_SCOPE','invalid scope blocked');}
$p=['status'=>'CANDIDATE_COMMERCIAL_ONLY','operational'=>true,'active_members'=>2,'history_ids'=>[],'composition_evidence'=>['gestio'=>'EXACT_PUBLISHED_CHECKOUT','web'=>'EXACT_PUBLISHED_CHECKOUT'],'totals'=>['before_pagament_cents'=>0,'proposed_pagament_cents'=>0,'fees_cents'=>0]];
test(PackFinalPlan::operationalCandidate($p),'unpaid active commercial case');
foreach(['history_ids'=>[5],'active_members'=>1,'composition_evidence'=>['gestio'=>'EXACT_CATALOG','web'=>'EXACT_PUBLISHED_CHECKOUT']] as $k=>$v)
    test(!PackFinalPlan::operationalCandidate(array_replace($p,[$k=>$v])),'reject '.$k);
foreach(['PREVIEW','PREPARE','APPLY'] as $phase){
    PackFinalPlan::productionScope('OPERATIONAL_UNPAID',$phase);
    try{PackFinalPlan::productionScope('HISTORICAL',$phase);throw new RuntimeException('historical allowed');}
    catch(DomainException $e){test($e->getMessage()==='PACK_HISTORICAL_DEFERRED','historical deferred '.$phase);}
}
PackFinalPlan::productionScope('HISTORICAL','RECONCILE');
foreach(['before_pagament_cents','proposed_pagament_cents','fees_cents'] as $k){
    $bad=$p;$bad['totals'][$k]=1;test(!PackFinalPlan::operationalCandidate($bad),'reject '.$k);
}
foreach(['REVIEW_FISCAL_OR_PAYMENT','REVIEW_CHECKOUT_SNAPSHOT','ALREADY_NORMALIZED','REVIEW_HISTORICAL_MEMBERS'] as $status)
    test(!PackFinalPlan::operationalCandidate(array_replace($p,['status'=>$status])),'reject '.$status);
require_once dirname(__DIR__).'/executor.php';
$nk=['gestio'=>0,'web'=>0];$report=['format'=>PackFinalPlan::FORMAT,'scope'=>'OPERATIONAL_UNPAID','status'=>'FINISHED','stable_two_passes'=>false,
    'single_pass_operational'=>true,'pass'=>1,'database_writes'=>0,'no_idpag'=>$nk,'detail_pages'=>0,'last_idpag'=>0,
    'preview_chain_sha256'=>PackFinalPlan::hash([str_repeat('0',64),$nk])];
test(PackFinalExecutor::previewRows('/not-used',$report)===[],'valid one-pass operational chain');
try{PackFinalExecutor::previewRows('/not-used',array_replace($report,['scope'=>'HISTORICAL']));throw new RuntimeException('historical bypass');}
catch(DomainException $e){test($e->getMessage()==='PREVIEW_NOT_STABLE','historical still requires stable two passes');}
echo "OK operational pack contracts\n";

