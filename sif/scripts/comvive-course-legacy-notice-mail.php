<?php

declare(strict_types=1);

/**
 * Comvive private no-args worker for ACCEPTED CURS staff/resguard notices only.
 * Denied CURS/PACK/GRUP notices have a separate dedicated CLI worker. Uses original WEB_DEV.params credentials, but
 * sends exclusively to the already configured QA mailbox in DEV.
 *
 * Does NOT compete with canonical buyer fiscal email or generic PACK/GIFT
 * sender. No invoice/payment/AEAT/REDSYS mutations. SENDING is never replayed.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$root=dirname(__DIR__);
$armed=false;
try {
    $config=require $root.'/config/sif.php';
    require_once $root.'/src/autoload.php';
    require_once $root.'/src/Service/PostPaymentCronResultRecorder.php';
    $recorder=\Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $policy=\Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env=$policy::environment($config);
    $blocker = $env === 'production' ? $policy::productionMailBlockReason('LEGACY_COURSE')
        : (getenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED') !== '1' ? 'LEGACY_SMTP_QA_DISABLED' : null);
    if ($blocker !== null) {
        $recorder::blocked($root,'COURSE_LEGACY_SMTP_QA',$blocker);
        exit(0);
    }
    $qa=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'
        || !$policy::mailReady('LEGACY_COURSE')
        || (getenv('SIF_ENV') === 'development' && strpbrk($qa,"\r\n")!==false)) {
        $recorder::blocked($root,'COURSE_LEGACY_SMTP_QA','QA_RECIPIENT_UNAVAILABLE');
        exit(1);
    }
    // Mirror an already configured WEB runtime policy, without loading its
    // host-locked bootstrap, copying credentials, or changing SIF QA defaults.
    // WEB mock/sink must not accidentally trigger remote SMTP from this job.
    if ((getenv('SIF_ENV') === 'development' && !\Prisma\Sif\Service\CourseLegacyNoticePolicy::webRuntimeQaCompatible(
        getenv('WEB_DEV_SMTP_MODE'),
        getenv('WEB_DEV_SMTP_TEST_RECIPIENT'),
        $qa
    ))) {
        $recorder::blocked($root,'COURSE_LEGACY_SMTP_QA','WEB_RUNTIME_SMTP_MODE_CONFLICT');
        exit(1);
    }
    $cutoff=trim((string)getenv('SIF_COURSE_LEGACY_NOTICES_START_AT'));
    if (!\Prisma\Sif\Service\CourseLegacyNoticePolicy::validCutoff($cutoff)) {
        $recorder::blocked($root,'COURSE_LEGACY_SMTP_QA','LEGACY_NOTICES_CUTOFF_REQUIRED');
        exit(1);
    }
    if ($env==='production') { $policy::assertTransitional($config); $policy::assertCronDatabases($config,true); }
    try {
        $web=\Prisma\Sif\Database\ConnectionFactory::makeCronWebReader($config);
        $smtp=(new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
            ->resolve($web,$env,false,false,false,'LEGACY_COURSE');
    } catch (\Throwable) {
        $recorder::blocked($root,'COURSE_LEGACY_SMTP_QA','SMTP_PROFILE_UNAVAILABLE');
        exit(1);
    }
    $smtp['env']=(string)getenv('SIF_ENV');
    $smtp['dev_test_recipient']=$qa;
    $transport=new \Prisma\Sif\Service\NotificationPhpMailerTransport($smtp);

    // The recorder arms before any outbox claim or external SMTP transport.
    if (!$recorder::arm($root,'COURSE_LEGACY_SMTP_QA')) {
        throw new \RuntimeException('Private SMTP worker heartbeat unavailable');
    }
    $armed=true;
    $sif=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $scope=\Prisma\Sif\Service\CourseLegacyNoticePolicy::acceptedCodes();
    $worker=new \Prisma\Sif\Service\PrivatePaymentNotificationWorker(
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationMailComposer(),
        $transport,$scope
    );
    $results=$worker->runBatch($sif,$web,'',20,true);
    $accepted=count(array_filter($results,static fn(array $x): bool =>
        ($x['status']??null)==='SENT' && ($x['sent']??null)===true
    ));
    $review=count(array_filter($results,static fn(array $x): bool =>
        in_array((string)($x['status']??''),[
            'FAILED','FAILED_PRE_SEND','AMBIGUOUS_REVIEW','REVIEW_REQUIRED',
            'ACCEPTED_UNRECORDED_REVIEW'
        ],true)
    ));
    $blocked=count($results)-$accepted-$review;
    // "processed" means SMTP ACK and persisted SENT, not simply a selected
    // PENDING row. Ambiguous acceptance is NOT reported as a success.
    echo json_encode([
        'ok'=>$review===0,'status'=>$review===0?'BATCH_COMPLETED':'BATCH_REVIEW',
        'selected'=>count($results),'processed'=>$accepted,'failed'=>$review,
        'not_sent'=>$blocked,
    ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
    exit($review===0?0:1);
} catch (\Throwable) {
    // Fail before the first outbox operation or SMTP socket. An armed worker
    // already has a shutdown recorder that will mark the run unsuccessful.
    if (!$armed && isset($recorder)) {
        $recorder::blocked($root,'COURSE_LEGACY_SMTP_QA','LEGACY_NOTICE_SMTP_SETUP_FAILED');
    }
    fwrite(STDERR,"COURSE_LEGACY_NOTICE_SMTP_BLOCKED_OR_FAILED\n");
    exit(1);
}
