<?php
declare(strict_types=1);

require_once __DIR__.'/../app/IntranetCancellationCommand.php';

function checkAcademic2008(bool $ok): void {
    if (!$ok) throw new LogicException('Unexpected academic confirmation result');
}

$row=['ID'=>5,'PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>null,
    'FRACCIONAT'=>0,'FRACCIO'=>0,'paid_at'=>null];
$intent=['choice'=>'NO_PAYMENT','paid'=>0,'reason'=>'Motiu'];
$job=['request_id'=>'CANCEL-academic-test','enrollment_id'=>5];
$snapshot=['enrollment_id'=>5,'invoice_count'=>0,'related_invoice_count'=>0,
    'fiscal_status'=>'NO_ISSUED_INVOICE','fund_source'=>'SIF_PAYMENT_ALLOCATION_FALLBACK',
    'fund_attribution_review_required'=>false,'invoice_before_payment_detected'=>false,
    'available_funds'=>'0.00','net_paid_allocated'=>'0.00'];
$decision=['economic_action'=>'NO_RETURN','fiscal_action'=>'NO_FISCAL_EFFECT',
    'administrative_reason'=>'Motiu','return_amount'=>'0.00','credit_amount'=>'0.00',
    'compensation_amount'=>'0.00','non_return_amount'=>'0.00',
    'refund_confirmed'=>false,'requires_review'=>false];
$case=['request_id'=>$job['request_id'],'enrollment_id'=>5,'state'=>'ECONOMIC_FISCAL_APPLIED',
    'decision'=>$decision,'snapshot'=>$snapshot];
$current=static fn(array $candidate)=>IntranetCancellationCommand::zeroDecisionCurrent($candidate,$job,$row,$intent);
checkAcademic2008($current($case));
foreach (['ACADEMIC_REVIEW_REQUIRED','ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'] as $state) {
    checkAcademic2008($current(['state'=>$state]+$case));
}
foreach (['request_id'=>'CANCEL-other','enrollment_id'=>6,'state'=>'DECISION_REQUIRED','snapshot'=>null,'decision'=>null] as $k=>$v) {
    checkAcademic2008(!$current([$k=>$v]+$case));
}
foreach (['mode'=>'INTRA_2008','economic_action'=>'CREDIT','fiscal_action'=>'RECTIFICATION_COMPLETED',
    'administrative_reason'=>'Altre','return_amount'=>'0.01','credit_amount'=>'0.01',
    'compensation_amount'=>'0.01','non_return_amount'=>'0.01','refund_confirmed'=>true,'requires_review'=>true] as $k=>$v) {
    checkAcademic2008(!$current(['decision'=>[$k=>$v]+$decision]+$case));
}
foreach (array_keys($decision) as $k) {
    $missing=$decision;
    unset($missing[$k]);
    checkAcademic2008(!$current(['decision'=>$missing]+$case));
}
checkAcademic2008(!$current(['snapshot'=>['available_funds'=>'0.01']+$snapshot]+$case));
checkAcademic2008(!IntranetCancellationCommand::zeroDecisionCurrent($case,$job,['PAGAMENT'=>'0.01']+$row,$intent));

// Canonical workflow: no academic callback until the bound durable decision;
// Moodle review prevents communication, and a persisted academic ACK resumes
// at communication without calling the academic service again.
$calls=[];
$live=$case;
$workflow=new EnrollmentCancellationWorkflow(
    static function($actor,$roles,$payload) use (&$calls,&$live,$current) {
        $calls[]=$payload['action'];
        if ($payload['action']==='status') {
            if (!$current($live)) throw new RuntimeException('Decision mismatch',409);
            return ['_http_status'=>200,'ok'=>true,'case'=>$live];
        }
        if ($payload['action']==='academic') {
            $live['state']=$payload['academic']['moodle_status']==='REVIEW_REQUIRED'
                ?'ACADEMIC_REVIEW_REQUIRED':'ACADEMIC_APPLIED';
        } elseif ($payload['action']==='communicate') {
            $live['state']='COMPLETED';
        } else throw new LogicException('Unexpected SIF action');
        return ['_http_status'=>200,'ok'=>true,'request_id'=>$live['request_id'],'state'=>$live['state']];
    },
    static function($id,$request,$actor,$reason) use (&$calls,$job) {
        checkAcademic2008($id===5 && $request===$job['request_id'] && $actor==='operator' && $reason==='Motiu');
        $calls[]='withdraw';
        return ['moodle_status'=>'REVIEW_REQUIRED'];
    },
    static fn($id)=>null
);
$requests=[5=>$job['request_id']];
$complete=static function() use ($workflow,&$requests) {
    return $workflow->handle('complete',5,'operator',['WRITE'],['motiu'=>'Motiu'], $requests);
};
$live=['state'=>'DECISION_REQUIRED']+$case;
try { $complete(); throw new LogicException('Unapproved cancellation allowed'); }
catch (RuntimeException $error) { checkAcademic2008($error->getCode()===409); }
checkAcademic2008($calls===['status']);
$calls=[]; $live=$case;
checkAcademic2008($complete()['state']==='ACADEMIC_REVIEW_REQUIRED');
checkAcademic2008($calls===['status','withdraw','academic']);
$calls=[]; $live=['state'=>'ACADEMIC_APPLIED']+$case;
checkAcademic2008($complete()['state']==='COMPLETED');
checkAcademic2008($calls===['status','communicate']);
$calls=[];
checkAcademic2008($complete()['state']==='COMPLETED' && $calls===['status']);
echo "OK academic confirmation handoff and recovery\n";

$source=['ID'=>37,'IDPAG'=>52,'PAGAMENT'=>'110.50','A_PAGAR'=>'90.00','FACTURA_RELACIONADA'=>null,
    'state'=>'1','CURS'=>'TEST','Grup'=>'A','paid_at'=>'2026-10-10'];
$matches=static function(array $before,array $after): bool {
    return IntranetCancellationCommand::reconciledSource($after,
        IntranetCancellationModal::cents($before['PAGAMENT']),
        hash('sha256',json_encode($before,JSON_THROW_ON_ERROR)));
};
$settled=array_replace($source,['PAGAMENT'=>'90.00']);
$invoiced=array_replace($settled,['FACTURA_RELACIONADA'=>95]);
checkAcademic2008($matches($source,$settled));
checkAcademic2008($matches($source,$invoiced));
checkAcademic2008($matches($settled,$invoiced));
checkAcademic2008(!$matches($invoiced,array_replace($invoiced,['FACTURA_RELACIONADA'=>96])));
checkAcademic2008(!$matches($settled,$settled));
foreach (['ID'=>38,'IDPAG'=>53,'PAGAMENT'=>'89.99','A_PAGAR'=>'90.01','state'=>'0',
          'CURS'=>'ALT','Grup'=>'B','paid_at'=>'2026-11-20'] as $field=>$changed) {
    checkAcademic2008(!$matches($source,array_replace($invoiced,[$field=>$changed])));
}
checkAcademic2008(!$matches(array_replace($source,['PAGAMENT'=>'80.00']),$invoiced));
echo "OK reconciliation of first invoice reference and excess settlement scope\n";
