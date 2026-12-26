<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\ManualWorkspaceSpecialistCommand as Command;
function check(bool $value,string $message):void {
    if (!$value) throw new RuntimeException($message);
}
$gate=new ReflectionMethod(Command::class,'canWrite');
$cfg=['env'=>'development','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false],
    'invoice_issue'=>['write_roles'=>['GESTIO']],'payments'=>['reconcile_roles'=>['GESTIO']]];
$actor=['actor_id'=>'test','roles'=>['GESTIO']];
putenv('SIF_ENV=development');
putenv('SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=0');
check(!$gate->invoke(null,$cfg,$actor,'ISSUE','REGAL'),'REGAL write gate bypass');
check(!$gate->invoke(null,$cfg,$actor,'COLLECT','REGAL'),'unsupported partial REGAL');
$transfer=new ReflectionMethod(Command::class,'transfer');
$input=$transfer->invoke(null,['mode'=>'TRANSFER','amount'=>'150.0','date'=>'2025-01-01','bank'=>'BBVA','reference'=>'test-reference']);
check($input['amount']==='150.00'&&$input['method']==='TRANSFERENCIA','transfer normalization');
try {
    $transfer->invoke(null,['mode'=>'TPV','reference'=>'1234567890']);
    throw new RuntimeException('TPV was treated as transfer');
} catch (\Prisma\Sif\Exception\SifException $e) {}
echo "REGAL specialist gate and transfer request: PASS\n";
