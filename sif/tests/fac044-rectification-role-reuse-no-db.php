<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver as Fiscal;
use Prisma\Sif\Service\FiscalCorrectionCaseExecutor as Executor;

// Pure authorization regression: no fiscal documents, bank calls, schema
// changes, real identities or hosted configuration changes.
$n=0;
function check(bool $ok):void {global $n;if(!$ok)throw new RuntimeException('contract failed at '.$n);++$n;}
function denied(callable $fn,string $message,int $code=0):void {
    try {$fn();} catch (RuntimeException $e) {
        check($e->getMessage()===$message && $e->getCode()===$code);return;
    }
    check(false);
}
$actor=['actor_id'=>'unit-operator','request_id'=>'unit-request','roles'=>[' 17 ','Other']];
$cfg=['env'=>'development','fiscal_correction'=>['enabled'=>true,'workflow_enabled'=>true,'write_roles'=>[],'policy_version'=>'unit-policy'],
    'rectification'=>['enabled'=>true,'write_roles'=>['17']]];
$result=Fiscal::resolveForRectification($cfg,$actor);
check(($result['fiscal_correction_scope']['approve_rectification']??null)===true);
check((string)$result['fiscal_correction_role']==='17');
check($result['actor_id']===$actor['actor_id'] && $result['request_id']===$actor['request_id']);
check(!isset($result['rectification_scope']));
denied(fn()=>Fiscal::resolveForRectification($cfg,array_replace($actor,['roles'=>['other'],
    'rectification_scope'=>['issue'=>true],'rectification_role'=>'17','fiscal_correction_scope'=>['approve_rectification'=>true]])),
    'Rectification write role is not authorized',403);
denied(fn()=>Fiscal::resolveForRectification($cfg,array_replace($actor,['actor_id'=>''])),'Authenticated actor is required',403);
denied(fn()=>Fiscal::resolveForRectification($cfg,array_replace($actor,['roles'=>'17'])),'Authenticated actor roles are required',403);
$bad=$cfg;$bad['rectification']['write_roles']=[];
denied(fn()=>Fiscal::resolveForRectification($bad,$actor),'Rectification internal write roles are not configured');
$bad=$cfg;$bad['rectification']['enabled']=false;
denied(fn()=>Fiscal::resolveForRectification($bad,$actor),'UC-005 rectification is disabled',403);
$bad=$cfg;$bad['fiscal_correction']['enabled']=false;
denied(fn()=>Fiscal::resolveForRectification($bad,$actor),'UC-074 fiscal classification is disabled',403);
foreach(['preproduction','production','local','test'] as $env){
    denied(fn()=>Fiscal::resolveForRectification(array_replace($cfg,['env'=>$env]),$actor),'Fiscal correction classification write roles are not configured');
}
$explicit=$cfg;$explicit['fiscal_correction']['write_roles']=['FISCAL'];
denied(fn()=>Fiscal::resolveForRectification($explicit,$actor),'Fiscal correction classification role is not authorized',403);
$approver=array_replace($actor,['roles'=>['fiscal']]);
check(Fiscal::resolveForRectification($explicit,$approver)['fiscal_correction_role']==='FISCAL');
$both=array_replace($actor,['roles'=>['17','fiscal']]);
check(Fiscal::resolveForRectification($explicit,$both)['fiscal_correction_role']==='FISCAL');
denied(fn()=> (new Fiscal([]))->resolve($actor),'Fiscal correction classification write roles are not configured');
$invalid=$cfg;$invalid['fiscal_correction']['write_roles']=[' '];
denied(fn()=>Fiscal::resolveForRectification($invalid,$actor),'Fiscal correction classification write roles are not configured');

// Exercise the actual case executor authorization without issuing anything.
// PDO is an empty in-memory connection, no SQL or domain writes.
$db=new PDO('sqlite::memory:');
$case=['case_uuid'=>'a0000000-0000-4000-8000-000000000001','uuid_factura'=>'a0000000-0000-4000-8000-000000000002',
    'actor_id'=>$actor['actor_id'],'environment'=>'DEVELOPMENT','policy_version'=>'unit-policy',
    'proposal'=>['decision'=>'RECTIFICATION','target_uc'=>'UC-005','available'=>true,'plan'=>[]]];
(new Executor($db,$cfg))->assertCanExecute($actor,$case);check(true);
(new Executor($db,$cfg,true))->assertCanExecute($actor,$case);check(true);
denied(fn()=>(new Executor($db,$explicit))->assertCanExecute($actor,$case),'Fiscal correction classification role is not authorized',403);
denied(fn()=>(new Executor($db,$explicit))->assertCanExecute($approver,$case),'Rectification write role is not authorized',403);
(new Executor($db,$explicit))->assertCanExecute($both,$case);check(true);
$bad=$cfg;$bad['fiscal_correction']['workflow_enabled']=false;
denied(fn()=>(new Executor($db,$bad))->assertCanExecute($actor,$case),'UC-074 workflow execution is disabled',403);
denied(fn()=>(new Executor($db,$cfg))->assertCanExecute(array_replace($actor,['actor_id'=>'other']),$case),
    'UC-074 executor case owner, environment or policy is invalid',403);
foreach(['ANULACIO'=>'UC-075','SUBSANACIO'=>'UC-076','NO_FISCAL_EFFECT'=>'UC-074','NEW_INVOICE'=>'UC-001'] as $decision=>$target){
    $other=$case;$other['proposal']['decision']=$decision;$other['proposal']['target_uc']=$target;
    denied(fn()=>(new Executor($db,$cfg))->assertCanExecute($actor,$other),'Fiscal correction classification write roles are not configured');
}
$wrong=$case;$wrong['proposal']['target_uc']='UC-075';
denied(fn()=>(new Executor($db,$cfg))->assertCanExecute($actor,$wrong),'UC-074 proposal has no available canonical executor',409);
$wrong=$case;$wrong['proposal']['available']=false;
denied(fn()=>(new Executor($db,$cfg))->assertCanExecute($actor,$wrong),'UC-074 proposal has no available canonical executor',409);

// All native rectification call sites use the same narrow resolver; the
// unrestricted classification endpoint retains the separate role list.
$root=dirname(__DIR__);
foreach(['public/api/factures/rectify.php','public/api/enrollment-cancellations/manage.php',
    'src/Service/Fac044MassCancellationRectification.php','src/Service/Fac044IndividualCancellationRectification.php',
    'src/Service/FiscalCorrectionCaseExecutor.php','src/Service/StudentWalletFiscalProducer.php',
    'src/Service/TransitionalCourseChangeFiscalProducer.php'] as $path){
    check(str_contains(file_get_contents($root.'/'.$path),'InternalFiscalCorrectionScopeResolver::resolveForRectification'));
}
$rect=file_get_contents($root.'/public/api/factures/rectify.php');
check(str_contains($rect,'$fiscalActor = $workspace'.PHP_EOL.'                ? InternalFiscalCorrectionScopeResolver::resolveForRectification'));
$general=file_get_contents($root.'/public/api/factures/classify-correction.php');
check(!str_contains($general,'resolveForRectification') && str_contains($general,'new InternalFiscalCorrectionScopeResolver'));
// The closed diagnostic vocabulary must distinguish the two role policies,
// preserve generic codes from older PAY deployments, and stay bounded to the
// authenticated manual workspace. No operator data are exposed.
$intra=file_get_contents(dirname($root).'/intranet/app/ajax/facturacio/facturaManual.php');
foreach([
    'Fiscal correction classification write roles are not configured'=>'FISCAL_UC074_ROLES_CONFIG',
    'Rectification internal write roles are not configured'=>'FISCAL_UC005_ROLES_CONFIG',
    'Fiscal correction classification role is not authorized'=>'FISCAL_UC074_PERMISSION',
    'Rectification write role is not authorized'=>'FISCAL_UC005_PERMISSION',
] as $message=>$code){
    check(str_contains($rect,"'$message'=>'$code'"));
    check(str_contains($intra,"'$code'"));
}
check(str_contains($intra,"'FISCAL_ROLES_CONFIG'=>['FISCAL_ROLES_CONFIG'"));
check(str_contains($intra,"'FISCAL_PERMISSION'=>['FISCAL_PERMISSION'"));
check(str_contains($rect,"if((\$workspace??false)===true&&isset(\$actor,\$action))"));
check(str_contains($rect,"JsonResponse::send(['ok'=>false,'error'=>\$reason,'reference'=>\$ref],\$status)"));
echo "PASS $n rectification authorization checks\n";
