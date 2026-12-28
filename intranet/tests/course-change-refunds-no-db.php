<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangeRefunds.php';
function verifyRefund2007(bool $ok): void { if (!$ok) throw new RuntimeException('Unexpected refund projection'); }
$one=['id'=>7,'case_id'=>'private','reference'=>'R1','label'=>'En curs','open'=>true,'reserved'=>500,'authorized'=>200,'confirmed'=>0];
$view=['enabled'=>true,'items'=>[$one,['id'=>8,'reference'=>'R2']+$one]];
$rows=IntranetCourseChangeRefunds::project($view,7);
verifyRefund2007(count($rows)===1 && !isset($rows[0]['case_id']) && IntranetCourseChangeRefunds::needsReview($rows));
verifyRefund2007(IntranetCourseChangeRefunds::project(['enabled'=>false]+$view,7)===null);
verifyRefund2007(IntranetCourseChangeRefunds::project(['items'=>null]+$view,7)===null);
verifyRefund2007(IntranetCourseChangeRefunds::project($view,9)===[]);
verifyRefund2007(IntranetCourseChangeRefunds::needsReview(null));
verifyRefund2007(!IntranetCourseChangeRefunds::needsReview([]));
verifyRefund2007(IntranetCourseChangeRefunds::needsReview([[]]));
verifyRefund2007(IntranetCourseChangeRefunds::needsReview(['invalid']));
verifyRefund2007(IntranetCourseChangeRefunds::needsReview([['open'=>false,'reserved'=>0,'confirmed'=>0,'authorized'=>null]]));
$closed=['open'=>false,'reserved'=>0]+$one;
verifyRefund2007(!IntranetCourseChangeRefunds::needsReview([$closed]));
verifyRefund2007(IntranetCourseChangeRefunds::needsReview([['confirmed'=>200]+$closed]));
verifyRefund2007(IntranetCourseChangeRefunds::needsReview([['confirmed'=>null]+$closed]));
$r=['source'=>['refunds'=>[]],'target'=>['course'=>'A'],'commercial_preview'=>['rule'=>'STANDARD']];
$hash=IntranetCourseChangeRefunds::revision($r);
$r['source']['refunds']=$rows;
verifyRefund2007($hash!==IntranetCourseChangeRefunds::revision($r));

$withdrawn=['state'=>'X','change_progress'=>null];
$decision=['reference'=>'R1','open'=>true,'reserved'=>500,'authorized'=>0,'confirmed'=>0];
$q=IntranetCourseChangeRefunds::withdrawnQuote($withdrawn,[$decision]);
verifyRefund2007($q!==null && $q['status']==='RESERVED_REVIEW' && $q['reserved_cents']===500
    && $q['transferable_cents']===null && $q['origin_verified']===false && $q['fiscal_status']==='REVIEW');
foreach ([
    null, [], [$decision,$decision], [['reserved'=>null]+$decision],
    [['authorized'=>100]+$decision], [['confirmed'=>100]+$decision], [['open'=>false]+$decision],
    [['reserved'=>0]+$decision]
] as $invalid) verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote($withdrawn,$invalid)===null);
foreach (['CANCELLATION','CANCELLED','PAY_PENDING','MOODLE_PENDING','COMPLETE','REVIEW'] as $phase)
    verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote(['change_progress'=>$phase]+$withdrawn,[$decision])===null);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote(['state'=>'M']+$withdrawn,[$decision])===null);
$caseId='11111111-1111-4111-8111-111111111111';
$metadata=['case_id'=>$caseId,'reference'=>'R1','reserved_cents'=>500,'discount_percent'=>0,'decision'=>null];
$resolved=['pending_refund_case'=>$metadata,'change_progress'=>'CANCELLED']+$withdrawn;
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote($resolved,[$decision])['transferable_cents']===null);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote($resolved,[['reserved'=>499]+$decision])===null);
$tariff=['standard_cents'=>10001,'status'=>'ESTIMATE_ONLY','target_price_cents'=>8200];
verifyRefund2007(IntranetCourseChangeRefunds::offerQuote($metadata,$tariff)===null);
$promo=['discount_percent'=>25]+$metadata;
verifyRefund2007(IntranetCourseChangeRefunds::offerQuote($promo,$tariff)===
    ['base_cents'=>10001,'discount_cents'=>2500,'net_cents'=>7501]);
verifyRefund2007(IntranetCourseChangeRefunds::offerQuote($promo,['standard_cents'=>null]+$tariff)===null);
$source=['id'=>7,'kind'=>'I','shared_idpag'=>false,'gift_relation'=>false]+$resolved;
$fac=['id'=>7,'case_id'=>$caseId,'withdrawal_transfer_version'=>8]+$decision;
$view=['enabled'=>true,'items'=>[$fac]];
$handoff=IntranetCourseChangeRefunds::transferSource($view,$source,$caseId);
verifyRefund2007($handoff['withdrawal_transfer_version']===8&&count($handoff)===4);
foreach (['authorized'=>1,'confirmed'=>1,'withdrawal_transfer_version'=>null,'reserved'=>0,'id'=>8] as $k=>$v)
    verifyRefund2007(IntranetCourseChangeRefunds::transferSource(['items'=>[[$k=>$v]+$fac]]+$view,$source,$caseId)===null);
verifyRefund2007(IntranetCourseChangeRefunds::transferSource(['items'=>[$fac,$fac]]+$view,$source,$caseId)===null);
verifyRefund2007(IntranetCourseChangeRefunds::transferSource($view,$source,'other')===null);
verifyRefund2007(IntranetCourseChangeRefunds::transferSource($view,['change_progress'=>'CANCELLATION']+$source,null)===null);
$linked=array_replace($one,['case_id'=>$caseId,'pending_change'=>$metadata]);
$linkedView=['enabled'=>true,'items'=>[$linked]];
verifyRefund2007(IntranetCourseChangeRefunds::pendingCase($linkedView,7,$caseId)===$metadata);
verifyRefund2007(IntranetCourseChangeRefunds::pendingCase($linkedView,8,$caseId)===null);
verifyRefund2007(IntranetCourseChangeRefunds::pendingCase($linkedView,7,'other')===null);
verifyRefund2007(IntranetCourseChangeRefunds::pendingCase(['enabled'=>false]+$linkedView,7,$caseId)===null);
verifyRefund2007(IntranetCourseChangeRefunds::pendingCase(['enabled'=>true,'items'=>[$linked,$linked]],7,$caseId)===null);

// Completed withdrawal plus canonical FAC044 owner handoff: catalogue quote
// only, including a historical closed row. No authorization or available funds.
$withdrawnSource=['id'=>7,'kind'=>'I','shared_idpag'=>false,'gift_relation'=>false,'change_progress'=>'CANCELLED']+$withdrawn;
$ownerQuote=IntranetCourseChangeRefunds::withdrawnQuote($withdrawnSource,[$closed,$decision],$handoff);
verifyRefund2007($ownerQuote!==null && $ownerQuote['status']==='RESERVED_REVIEW' && $ownerQuote['transferable_cents']===null);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote($withdrawnSource,[$decision],['id'=>8]+$handoff)===null);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote($withdrawnSource,[$decision],['reserved'=>499]+$handoff)===null);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnQuote($withdrawnSource,[$decision,$decision],$handoff)===null);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnComparison($withdrawnSource,null)===['status'=>'TARIFF_ONLY','reason'=>'UNAVAILABLE']);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnComparison($withdrawnSource,[])===['status'=>'TARIFF_ONLY','reason'=>'NO_CASE']);
verifyRefund2007(IntranetCourseChangeRefunds::withdrawnComparison($withdrawnSource,[$decision])===['status'=>'TARIFF_ONLY','reason'=>'REVIEW']);
foreach (['state'=>'M','kind'=>'P','shared_idpag'=>true,'gift_relation'=>null,'change_progress'=>'PAY_PENDING','pending_refund_case'=>$metadata] as $key=>$value) {
    verifyRefund2007(IntranetCourseChangeRefunds::withdrawnComparison([$key=>$value]+$withdrawnSource,[])===null);
}
