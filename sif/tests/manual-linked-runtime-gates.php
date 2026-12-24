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
