<?php
declare(strict_types=1);

/** Private no-argument DEV cron. No decision, invoice, payment or grant is created. */
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
if (count($argv??[])!==1) {fwrite(STDERR,"UC111_NOTICE_CRON_ARGUMENTS_NOT_ALLOWED\n");exit(64);}
$root=dirname(__DIR__);$armed=false;
try {
    $config=require $root.'/config/sif.php';
    require_once $root.'/src/autoload.php';
    $recorder=\Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $role='NOVICE_SECRETARY_SMTP_QA';
    $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env=$policy::environment($config);
    if ($env==='production' && !$policy::productionMailReady('NOVICE')) {
        $recorder::blocked($root,$role,'NOVICE_PROD_DISABLED'); exit(0);
    }
    if ($env==='production') { $policy::assertTransitional($config); $policy::assertCronDatabases($config,true); }
    if ($env!=='production') foreach (['SIF_NOVICE_SECRETARY_DECISION_ENABLED','SIF_UC111_SECRETARY_SMTP_ENABLED'] as $flag) {
        if (getenv($flag)!=='1') {$recorder::blocked($root,$role,'DISCOUNT_NOTICE_SMTP_DISABLED');exit(0);}
    }
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1' || !$policy::mailReady('NOVICE')
        || (getenv('SIF_ENV') === 'development' && strpbrk($qa,"\r\n\0")!==false)
        || (getenv('SIF_ENV') === 'development' && !\Prisma\Sif\Service\CourseLegacyNoticePolicy::webRuntimeQaCompatible(
            getenv('WEB_DEV_SMTP_MODE'),getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),$qa))) {
        $recorder::blocked($root,$role,'DISCOUNT_NOTICE_QA_POLICY_UNAVAILABLE');exit(1);
    }
    if (!$recorder::arm($root,$role)) throw new RuntimeException('PRIVATE_REPORT_UNAVAILABLE');
    $armed=true;$argv=[$root.'/scripts/process-uc111-secretary-outbox-batch.php'];$argc=1;
    require $root.'/scripts/process-uc111-secretary-outbox-batch.php';
} catch (Throwable) {
    if (!$armed && isset($recorder,$role)) $recorder::blocked($root,$role,'DISCOUNT_NOTICE_SMTP_SETUP_FAILED');
    fwrite(STDERR,"UC111_NOTICE_SMTP_BLOCKED_OR_FAILED\n");exit(1);
}
