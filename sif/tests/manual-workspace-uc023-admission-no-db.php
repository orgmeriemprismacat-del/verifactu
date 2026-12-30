<?php
declare(strict_types=1);

use Prisma\Sif\Service\ManualLinkedRuntime as PayRuntime;
use Prisma\Sif\Service\ManualWorkspaceUc023Command as PayCommand;
use Prisma\Sif\Service\ManualWorkspaceLaterInstallmentCommand as PayLater;

$root=dirname(__DIR__);
foreach(['TransitionalCronEnvironment','ManualLinkedRuntime','SensitiveDiscountPaymentFence',
    'ManualBankHumanReviewActionGateway','ManualWorkspaceUc023Command','ManualWorkspaceLaterInstallmentCommand'] as $name)
    require $root.'/src/Service/'.$name.'.php';
require $root.'/src/Exception/SifException.php';
foreach(['ManualInvoiceEnrollmentSelection','ManualLinkedCollectionSession','ManualWorkspaceUc023Session','ManualLinkedRuntime'] as $name)
    require dirname($root).'/intranet/app/'.$name.'.php';
$count=0;
function check(bool $ok,string $label):void{
    global $count;
    if(!$ok)throw new RuntimeException('FAIL '.$label);
    $count++;
}
function rejected(callable $run,int $code):void{
    try{$run();}catch(RuntimeException $e){check($e->getCode()===$code,'rejected '.$code);return;}
    throw new RuntimeException('Expected rejection');
}
$flags=[
    'SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED'=>'1','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_MANUAL_LINKED_UC023_DEV_ENABLED'=>'1','SIF_UC023_FISCAL_APPROVAL_PREVIEW_ENABLED'=>'1',
    'SIF_UC023_FISCAL_APPROVAL_WRITE_ENABLED'=>'1','SIF_UC023_HUMAN_BANK_REVIEW_ENABLED'=>'1',
    'SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED'=>'1','SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED'=>'1',
    'INTRA_MANUAL_LINKED_UC023_DEV_ENABLED'=>'1',
];
putenv('SIF_ENV=development');
foreach($flags as $key=>$value)putenv($key.'='.$value);
putenv('SIF_UC023_BBVA_ACCOUNT_CODE=QA_FIXTURE');
putenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED=1');
putenv('SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED=1');
$config=['env'=>'development','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
$ready=fn(bool $later=false,bool $snapshot=false,?array $cfg=null)=>PayCommand::executionReadiness($cfg??$config,'BBVA',$later,$snapshot);
check($ready()===['execution_available'=>true,'execution_blockers'=>[]],'qualified first');
check($ready(true,true)['execution_available']&&PayLater::enabled($config),'qualified later');
foreach($flags as $key=>$value){
    putenv($key);
    if(str_starts_with($key,'INTRA_')){
        check(!ManualLinkedRuntime::devWriteEnabled('UC023')&&in_array('INTRA_'.$key,ManualLinkedRuntime::uc023DevBlockers(),true),'INTRA mirror');
    }else{
        $result=$ready();
        check(!$result['execution_available']&&in_array('PAY_'.$key,$result['execution_blockers'],true),'PAY gate '.$key);
        check(!PayRuntime::devWriteEnabled('UC023',$config),'terminal remains blocked '.$key);
    }
    putenv($key.'='.$value);
}
putenv('SIF_UC023_BBVA_ACCOUNT_CODE');
check($ready()['execution_blockers']===['PAY_BANK_ACCOUNT_NOT_READY'],'missing bank');
putenv('SIF_UC023_BBVA_ACCOUNT_CODE=invalid code');
check($ready()['execution_blockers']===['PAY_BANK_ACCOUNT_NOT_READY'],'invalid bank');
putenv('SIF_UC023_BBVA_ACCOUNT_CODE=QA_FIXTURE');
putenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED');
check($ready()['execution_available'],'existing provenance not requiring new snapshot');
check(!$ready(false,true)['execution_available']&&in_array('PAY_SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED',$ready(false,true)['execution_blockers'],true),'first producer gate');
check(!$ready(true,true)['execution_available'],'later producer gate');
putenv('SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED=1');
putenv('SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED');
check($ready()['execution_available']&&!$ready(true,true)['execution_available'],'later isolation');
putenv('SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED=1');
$bad=$config;$bad['aeat']['send_enabled']=true;
check(!$ready(false,false,$bad)['execution_available']&&in_array('PAY_CONFIG_FISCAL_PAUSE',$ready(false,false,$bad)['execution_blockers'],true),'effective fiscal config');
$bad=$config;$bad['env']='production';
check(!$ready(false,false,$bad)['execution_available'],'wrong effective environment');

$session=[];$actor='qa';
$hash=str_repeat('a',64);
$id='11111111-1111-4111-8111-111111111111';
$key='CURS:123';
$search=ManualInvoiceEnrollmentSelection::remember($session,$actor,[['key'=>$key,'root_id'=>123,'fingerprint'=>$hash]]);
$preview=['status'=>'UC023_FISCAL_PREVIEW','execution_available'=>true,'command_id'=>$id,
    'candidate'=>['action'=>'CONFIRM_WORKSPACE_FIRST_MANUAL','command_id'=>$id,'anchor'=>123,
        'collection'=>[],'billing'=>[],'fingerprint'=>$hash,'fiscal_fingerprint'=>$hash,'uuid_operation'=>$id],
    'mail_previews'=>['GESTIO'=>['fingerprint'=>$hash]]];
$initial=$session;
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0');
check(ManualWorkspaceUc023Session::remember($session,$actor,$search,$key,$preview)===null,'no prepared command when local transport blocked');
check(ManualWorkspaceUc023Session::pending($session,$actor)===null,'no phantom dispatch');
check(in_array('INTRA_SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED',ManualWorkspaceUc023Session::executionBlockers($session,$actor,$preview),true),'exact transport reason');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
$oldPay=['execution_available'=>false,'execution_blockers'=>['untrusted value',['nested']]];
check(ManualWorkspaceUc023Session::executionBlockers($session,$actor,$oldPay)===['PAY_UC023_EXECUTION_UNAVAILABLE'],'unknown remote data suppressed');
$oldPay['execution_blockers']=['PAY_BANK_ACCOUNT_NOT_READY','arbitrary secret or text'];
check(ManualWorkspaceUc023Session::executionBlockers($session,$actor,$oldPay)===['PAY_BANK_ACCOUNT_NOT_READY'],'known remote code only');
check(ManualWorkspaceUc023Session::remember($session,$actor,$search,$key,$preview)===$id,'prepared qualified exact candidate');
$prepared=$session;
putenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED=0');
try{ManualWorkspaceUc023Session::reserve($session,$actor,$id,'UC023','GESTIO');throw new LogicException('Expected preflight denial');}
catch(ManualWorkspaceUc023AdmissionBlocked $e){
    check(in_array('INTRA_INTRA_MANUAL_LINKED_UC023_DEV_ENABLED',$e->blockers,true),'gate changed');
}
check($session===$prepared&&ManualWorkspaceUc023Session::pending($session,$actor)===null,'prepared journal unchanged');
rejected(fn()=>ManualWorkspaceUc023Session::reserve($session,'different',$id,'UC023','GESTIO'),409);
putenv('INTRA_MANUAL_LINKED_UC023_DEV_ENABLED=1');
$payload=ManualWorkspaceUc023Session::reserve($session,$actor,$id,'UC023','GESTIO');
check($payload['confirmed']===true&&$payload['command_id']===$id,'original confirmed payload');
check(ManualWorkspaceUc023Session::pending($session,$actor)===$id,'pending only after real reservation');
rejected(fn()=>ManualWorkspaceUc023Session::reserve($session,$actor,$id,'UC023','GESTIO'),409);
check(in_array('INTRA_PREVIOUS_FISCAL_COMMAND',ManualWorkspaceUc023Session::executionBlockers($session,$actor,$preview),true),'recover prior dispatch');
$laterSession=$initial;
$later=$preview;$later['status']='UC023_LATER_FISCAL_PREVIEW';
rejected(fn()=>ManualWorkspaceUc023Session::remember($laterSession,$actor,$search,$key,$later),503);
$later['candidate']['action']='CONFIRM_WORKSPACE_LATER_MANUAL';
check(ManualWorkspaceUc023Session::remember($laterSession,$actor,$search,$key,$later)===$id,'later command retains its own terminal');
putenv('SIF_ENV=preproduction');
check(!PayRuntime::devWriteEnabled('UC023',$config)&&!ManualLinkedRuntime::devWriteEnabled('UC023'),'DEV gate never admits PRE');
foreach(['MANUAL_WORKSPACE','MANUAL_LATER','PAYMENT_PROJECTION_FENCE','PAYMENT_PROJECTION_FENCE_QUALIFIED'] as $scope)
    putenv('SIF_TRANSITIONAL_'.$scope.'_PRE_ENABLED=1');
putenv('SIF_TRANSITIONAL_MANUAL_UC023_PRE_ENABLED=0');
$preSession=$initial;
check(ManualWorkspaceUc023Session::remember($preSession,$actor,$search,$key,$preview)===null,'first PRE gate stays closed');
check(ManualWorkspaceUc023Session::remember($preSession,$actor,$search,$key,$later)===$id,'later PRE respects LATER scope, not UC023');
putenv('SIF_TRANSITIONAL_MANUAL_LATER_PRE_ENABLED=0');
try{ManualWorkspaceUc023Session::reserve($preSession,$actor,$id,'UC023','GESTIO');throw new LogicException('Expected LATER preflight denial');}
catch(ManualWorkspaceUc023AdmissionBlocked $e){check($e->blockers===['INTRA_UC023_EXECUTION_UNAVAILABLE'],'later scope lost');}
echo 'UC023 admission and original session boundary: '.$count." PASS\n";
