<?php
declare(strict_types=1);

// Private no-argument Comvive cron. Run only on PAY-DEV. No HTTP, no TPV.
// PREFLIGHT is the default; no configuration or flag is enabled by this file.
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
$root=dirname(__DIR__);
try{
    $config=require $root.'/config/sif.php';
    require_once $root.'/src/autoload.php';
    $policy=\Prisma\Sif\Service\ExpiredRedsysRecoveryPolicy::class;
    if(($config['env']??null)!=='development'||getenv('SIF_ENV')!=='development')throw new RuntimeException('RECOVERY_ENVIRONMENT_MISMATCH');
    $mode=$policy::mode();
    $actor=$policy::actor();
    $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $inbox=\Prisma\Sif\Service\ExpiredRedsysRecoveryInbox::open($root);
    $job=new \Prisma\Sif\Service\ExpiredRedsysRecoveryJob($db,(string)($config['redsys']['merchant_code']??''),$actor);
    $report=$job->run($inbox,(string)getenv('SIF_REDSYS_EXPIRED_RECOVERY_HMAC_KEY'),$mode==='APPLY');
    echo json_encode($report,JSON_THROW_ON_ERROR),PHP_EOL;
    exit(($report['status']??null)==='ERROR'||($mode==='APPLY'&&in_array($report['status']??null,['WAITING_PRIVATE_INBOX','WAITING_BANK_EVIDENCE'],true))?1:0);
}catch(Throwable $e){
    // Do not write raw exception strings: they may contain SQL values, paths or bank references.
    $reason=$e->getMessage();
    $safe=preg_match('/^RECOVERY_[A-Z_]{1,60}$/D',$reason)===1?$reason:'RECOVERY_UNAVAILABLE';
    fwrite(STDERR,$safe.PHP_EOL);exit(1);
}
