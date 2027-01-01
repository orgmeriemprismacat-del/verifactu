<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\TransitionalCourseChangeNativePreparation as Native;

function rejected(callable $run):void {
    try{$run();}catch(DomainException){return;}
    throw new RuntimeException('Changed intent was accepted');
}

$actor='secretaria';$id=17;$key='cc2007:'.str_repeat('a',48);
$draft=['price'=>7200,'fee'=>500,'paid'=>0,'expected'=>[7200,0,7200],'notes'=>''];
ksort($draft,SORT_STRING);
$target=['year'=>2027,'month'=>'01','course'=>'TEST'];
$input=['target'=>$target,'draft'=>$draft];
$hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$id,123,$input],
    JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$amounts=['price'=>7200,'fee'=>500,'paid'=>0,'destination_paid'=>0,'reserved_at_origin'=>0,
    'refund'=>0,'pending'=>7700,'excess'=>0,'due'=>7700,'fee_prior'=>0,'fee_increment'=>500];
$request=['source_id'=>$id,'actor'=>$actor,'operation_key'=>$key,'source_idpag'=>123,'input_hash'=>$hash,
    'sif_attempted_at'=>null,'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),
    'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR)];
$approval=['origin'=>$id,'actor'=>$actor,'operation_key'=>$key,'request_input_hash'=>$hash,
    'source_idpag'=>123,'target_edition'=>[2027,'01','TEST'],'paid_cents'=>0,
    'source_price_cents'=>7200,'destination_price_cents'=>7700,'destination_notes'=>'',
    'fiscal_plan'=>'MANUAL_UNPAID_NEW','fee_prior_cents'=>0,'fee_increment_cents'=>500];
Native::assertIntent($approval,$request);
foreach(['request_input_hash'=>str_repeat('b',64),'source_idpag'=>124,'target_edition'=>[2027,'02','TEST'],
    'paid_cents'=>1,'source_price_cents'=>7300,'destination_price_cents'=>7200,'destination_notes'=>'changed',
    'fiscal_plan'=>'MANUAL_REPLACEMENT','fee_prior_cents'=>500,'fee_increment_cents'=>0] as $field=>$value) {
    $changed=array_replace($approval,[$field=>$value]);
    rejected(static fn()=>Native::assertIntent($changed,$request));
}
$changed=array_replace($request,['sif_attempted_at'=>'2027-01-01 10:00:00']);
rejected(static fn()=>Native::assertIntent($approval,$changed));
echo "PASS native preparation intent binding, unpaid management fees, wrong identity/amount/plan and attempted request\n";

$draft['paid']=7700;ksort($draft,SORT_STRING);
$input=['target'=>$target,'draft'=>$draft];
$hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$id,123,$input],
    JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$amounts=array_replace($amounts,['paid'=>7700,'destination_paid'=>7700,'pending'=>0,'due'=>0]);
$request=array_replace($request,['input_hash'=>$hash,'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),
    'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR)]);
$approval=array_replace($approval,['request_input_hash'=>$hash,'paid_cents'=>7700,
    'fiscal_action'=>'RECTIFY_AND_REISSUE','fiscal_resolved'=>false,'requires_invoice_scope'=>true]);
unset($approval['fiscal_plan']);
Native::assertIntent($approval,$request);
foreach (['fiscal_action'=>'NONE','fiscal_resolved'=>true,'requires_invoice_scope'=>false,'fee_increment_cents'=>499] as $field=>$value) {
    $bad=array_replace($approval,[$field=>$value]);rejected(static fn()=>Native::assertIntent($bad,$request));
}
echo "PASS native first fully funded fee preparation intent\n";

$draft['paid']=5000;$draft['expected']=[7200,5000,7200];ksort($draft,SORT_STRING);
$input=['target'=>$target,'draft'=>$draft];
$hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$id,123,$input],
    JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$amounts=array_replace($amounts,['paid'=>5000,'destination_paid'=>5000,'pending'=>2700,'due'=>2700,'treatment'=>'']);
$request=array_replace($request,['input_hash'=>$hash,'reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),
    'reviewed_amounts'=>json_encode($amounts,JSON_THROW_ON_ERROR)]);
$ids=['00000000-0000-4000-8000-000000000001','00000000-0000-4000-8000-000000000002'];
$approval=array_replace($approval,['request_input_hash'=>$hash,'paid_cents'=>5000,'fiscal_action'=>'NONE',
    'fiscal_plan'=>'MANUAL_MULTI_REPLACEMENT','source_invoices'=>$ids]);
Native::assertIntent($approval,$request);
foreach ([['source_invoices'=>[$ids[0],$ids[0]]],['source_invoices'=>array_reverse($ids)],['source_invoices'=>[$ids[0]]],
    ['fee_prior_cents'=>500],['fee_increment_cents'=>0],['paid_cents'=>7700]] as $patch)
    rejected(static fn()=>Native::assertIntent(array_replace($approval,$patch),$request));
echo "PASS partial multi-first-fee native preparation binds actual sorted original F1 identities and amounts\n";
$mixed=array_replace($approval,['fiscal_plan'=>'MANUAL_MIXED_REPLACEMENT','source_unfunded_invoices'=>[$ids[1]]]);
Native::assertIntent($mixed,$request);
foreach([[],[$ids[0],$ids[1]],[$ids[1],$ids[1]],['00000000-0000-4000-8000-000000000003']] as $wrong)
    rejected(static fn()=>Native::assertIntent(array_replace($mixed,['source_unfunded_invoices'=>$wrong]),$request));
rejected(static fn()=>Native::assertIntent(array_replace($mixed,['fiscal_plan'=>'MANUAL_MULTI_REPLACEMENT']),$request));
echo "PASS V7 independently signed exact unpaid subset in native preparation\n";
rejected(static fn()=>Native::assertIntent(array_replace($mixed,['fiscal_plan'=>'MANUAL_REPLACEMENT']),$request));
