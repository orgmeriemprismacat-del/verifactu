<?php
declare(strict_types=1);
// No PDO, network, SMTP, cron or real mutations. Flags are confined to this standalone test process.
require dirname(__DIR__).'/src/Service/TransitionalCronEnvironment.php';
require dirname(__DIR__).'/src/Service/ManualLinkedRuntime.php';
use Prisma\Sif\Service\ManualLinkedRuntime as Runtime;
require dirname(__DIR__,2).'/intranet/app/ManualLinkedRuntime.php';
function verify(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
$scopes=['UC004','UC023','LATER','COLLECTION','SHARED_COLLECTION','SHARED_FISCAL','HISTORICAL_RECEIPT','HISTORICAL_FISCAL','TPV','RECTIFICATION','MAIL','RECOVERY'];
foreach(['preproduction'=>'PRE','production'=>'PROD'] as $env=>$suffix) {
    putenv('SIF_ENV='.$env);putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
    $cfg=['env'=>$env,'aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
    foreach(['PRE','PROD'] as $target) {
        foreach(array_merge(['MANUAL_WORKSPACE','PAYMENT_PROJECTION_FENCE','PAYMENT_PROJECTION_FENCE_QUALIFIED'],array_map(fn($s)=>'MANUAL_'.($s==='UC004'?'UC004_WRITE':$s),$scopes)) as $flag)
            putenv('SIF_TRANSITIONAL_'.$flag.'_'.$target.'_ENABLED=0');
    }
    verify(!Runtime::readEnabled($cfg),'master disabled');
    putenv('SIF_TRANSITIONAL_MANUAL_UC004_'.$suffix.'_ENABLED=1');
    verify(!Runtime::writeEnabled('UC004',$cfg),'legacy read flag cannot open write');
    putenv('SIF_TRANSITIONAL_MANUAL_WORKSPACE_'.$suffix.'_ENABLED=1');
    verify(Runtime::readEnabled($cfg)&&\ManualLinkedRuntime::readEnabled(),'read candidate matches Intranet');
    foreach($scopes as $scope) {
        $flag='SIF_TRANSITIONAL_MANUAL_'.($scope==='UC004'?'UC004_WRITE':$scope).'_'.$suffix.'_ENABLED';
        putenv($flag.'=1');
        putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED=0');
        putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED=0');
        verify(!Runtime::writeEnabled($scope,$cfg),'write must have fence');
        putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED=1');
        verify(!Runtime::writeEnabled($scope,$cfg),'unqualified fence denied');
        putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED=1');
        verify(Runtime::writeEnabled($scope,$cfg)&&\ManualLinkedRuntime::writeEnabled($scope),'qualified synthetic candidate matches Intranet');
        foreach($scopes as $other)if($other!==$scope)verify(!Runtime::writeEnabled($other,$cfg),'scope isolation');
        verify(!Runtime::active(null,true),'flags never authenticate actor');
        verify(!Runtime::writeEnabled($scope,array_replace($cfg,['env'=>'development'])),'config mismatch');
        putenv('SIF_AEAT_ENABLED=1');verify(!Runtime::writeEnabled($scope,$cfg),'AEAT blocks');putenv('SIF_AEAT_ENABLED=0');
        putenv('SIF_FISCAL_QR_ENABLED=1');verify(!Runtime::writeEnabled($scope,$cfg),'QR blocks');putenv('SIF_FISCAL_QR_ENABLED=0');
        putenv($flag.'=0');
    }
    echo "$env: PASS\n";
}
verify(Runtime::action('ISSUE')===null,'independent writer forbidden');
verify(Runtime::action('CONFIRM_WORKSPACE_UC004')===['UC004',true],'UC004 route');
verify(Runtime::action('LINKED_INVOICE_MAIL_QUEUE')===['MAIL',true],'mail route');
verify(Runtime::action('SHARED_WORKSPACE_RECOVER_PROJECTION')===['RECOVERY',true],'recovery route');
putenv('SIF_ENV=development');verify(!Runtime::readEnabled()&&!Runtime::writeEnabled('UC004'),'DEV not promoted');
echo "Action allowlist and DEV isolation: PASS\n";
$dev=['env'=>'development','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
$baseFlags=['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED'];
foreach($baseFlags as $flag)putenv($flag.'=0');
putenv('SIF_MANUAL_UC004_WORKSPACE_WRITE_ENABLED=1');
putenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED=1');
verify(!Runtime::writeEnabled('UC004',$dev),'existing UC004 flags cannot release by themselves');
foreach($baseFlags as $flag)putenv($flag.'=1');
verify(Runtime::writeEnabled('UC004',$dev),'explicit qualified DEV UC004');
verify(!Runtime::writeEnabled('UC023',$dev),'distinct DEV UC023 scope');
verify(!Runtime::active(null,true),'DEV flags never authenticate actor');
foreach($baseFlags as $flag){
    putenv($flag.'=0');verify(!Runtime::writeEnabled('UC004',$dev),'each DEV prerequisite mandatory '.$flag);
    putenv($flag.'=1');
}
foreach(['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'] as $flag){
    putenv($flag.'=1');verify(!Runtime::writeEnabled('UC004',$dev),'fiscal flag on denies');
    putenv($flag);verify(!Runtime::writeEnabled('UC004',$dev),'implicit fiscal pause denies');
    putenv($flag.'=0');
}
verify(!Runtime::writeEnabled('UC004',array_replace($dev,['env'=>'production'])),'DEV physical configuration mismatch');
verify(!Runtime::writeEnabled('INVALID',$dev),'unknown scope');
putenv('INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED=1');
verify(\ManualLinkedRuntime::devWriteEnabled('UC004'),'INTRA DEV local mirror');
putenv('INTRA_MANUAL_UC004_WORKSPACE_DEV_ENABLED=0');
verify(!\ManualLinkedRuntime::devWriteEnabled('UC004'),'INTRA disabled by its own flag');
echo "DEV release matrix: PASS\n";
