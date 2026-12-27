<?php
declare(strict_types=1);
// Unit-only: no connection, HMAC, writes or real configuration. The private
// request context is injected solely to test the downstream role contract.
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualLinkedRuntime as Runtime;
use Prisma\Sif\Service\ManualWorkspaceUc023Command as Command;
use Prisma\Sif\Service\ManualWorkspaceTpvRecovery as Tpv;
use Prisma\Sif\Service\ManualBankHumanReviewActionGateway as Bank;
use Prisma\Sif\Service\ManualFirstFractionEvidenceAuditRecorder as Audit;
use Prisma\Sif\Database\ConnectionFactory;
function ok(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
function denied(callable $f,string $message):void {try{$f();}catch(SifException|LogicException){return;}throw new RuntimeException($message);}
$settings=['SIF_INVOICE_ISSUE_WRITE_ROLES','SIF_INSTALLMENT_PAYMENT_WRITE_ROLES',
    'SIF_UC023_FISCAL_APPROVAL_ROLES','SIF_UC023_HUMAN_BANK_REVIEW_WRITE_ROLES'];
foreach($settings as $setting)putenv($setting);
putenv('SIF_ENV=development');
$actor=['actor_id'=>'unit-actor','request_id'=>'12345678-1234-4234-8234-123456789abc','roles'=>['78','0']];
$config=['env'=>'development','manual_workspace_acl_roles'=>['0'],'shared_dev_owner'=>'MANUAL_WORKSPACE',
    'aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
ok(Command::roles($actor,$settings,$config)===['0'],'role zero allowed by verified preview');
ok(Command::roles($actor,$settings)===[],'preview config does not authorize fiscal writer');
denied(fn()=>Command::executionRole($actor),'standalone writer cannot use preview role');
ok(!ConnectionFactory::sharedUc023Projection($config),'no context cannot elevate projection');
$flags=['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_REDSYS_COURSE_CUTOVER_ENABLED',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED','SIF_MANUAL_LINKED_UC023_DEV_ENABLED',
    'SIF_UC023_FISCAL_APPROVAL_PREVIEW_ENABLED','SIF_UC023_FISCAL_APPROVAL_WRITE_ENABLED','SIF_UC023_HUMAN_BANK_REVIEW_ENABLED',
    'SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED','SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED',
    'SIF_UC023_LATER_MANUAL_ATOMIC_ENABLED','SIF_UC023_MANUAL_COMMERCIAL_SNAPSHOT_WRITE_ENABLED'];
foreach($flags as $flag)putenv($flag.'=1');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
ok(!Runtime::active(null,true),'flags alone never authenticate');
$set=static function(string $p,mixed $v):void{(new ReflectionProperty(Runtime::class,$p))->setValue(null,$v);};
$set('devOperator',['actor_id'=>$actor['actor_id'],'request_id'=>$actor['request_id'],'roles'=>['0']]);
$set('write',true);
foreach(['UC023','LATER'] as $scope){
    $set('scope',$scope);
    ok(Command::executionRole($actor)==='0','verified native role '.$scope);
    ok((new Audit())->requireAuthorizedActor($actor+['actor_role'=>'0','authenticated_internal'=>true],'development')['actor_role']==='0','same audit role');
    denied(fn()=>Command::executionRole(array_replace($actor,['request_id'=>'other'])),'wrong signed request');
    denied(fn()=>Command::executionRole(array_replace($actor,['roles'=>['78']])),'wrong role');
    ok(ConnectionFactory::sharedUc023Projection($config),'qualified DEV postcommit only');
    denied(fn()=>ConnectionFactory::makeUc023Projection($config,'invalid'),'unknown projection stage');
    putenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=0');
    denied(fn()=>Command::executionRole($actor),'gate OFF closes role context');
    ok(!ConnectionFactory::sharedUc023Projection($config),'gate OFF closes WEB context');
    putenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=1');
}
$set('scope','TPV');
denied(fn()=>Command::executionRole($actor),'TPV admission cannot authorize transfer');
$set('scope',null);
putenv('SIF_UC023_BBVA_ACCOUNT_CODE');
ok(!Bank::accountReady('BBVA'),'missing bank config blocked before journal');
putenv('SIF_UC023_BBVA_ACCOUNT_CODE=test-only');
ok(Bank::accountReady('BBVA'),'valid configured account');
putenv('SIF_UC023_BBVA_ACCOUNT_CODE=invalid code');
ok(!Bank::accountReady('BBVA'),'invalid account blocked');
$ack=['recovery_action'=>'ACK_EXISTING_FISCAL_RESULT','amount'=>'35.00'];
$plan=['action'=>'ALREADY_INVOICED','receipt'=>['method'=>'REDSYS','total'=>'35.00','unreconciled'=>'0.00','attribution_state'=>'RECONCILED_ORIGINAL_LOTS']];
ok(Tpv::matchesPlan($ack,$plan),'complete original ledger can ACK');
$bad=$plan;$bad['receipt']['attribution_state']='LOT_ASSIGNMENT_REVIEW';
ok(!Tpv::matchesPlan($ack,$bad),'uncertain fund attribution cannot ACK');
$missing=['recovery_action'=>'ENQUEUE_MISSING_JOB'];
ok(Tpv::matchesPlan($missing,['receipt'=>null]),'only absent receipt can enqueue');
ok(!Tpv::matchesPlan($missing,$plan),'materialized receipt cannot enqueue');
ok(!Tpv::matchesPlan($missing,[]),'missing plan does not imply absence');
echo "PASS native UC023 role context, projection scope, bank preflight, TPV original plan\n";
