<?php

declare(strict_types=1);

/**
 * Comvive private no-args planner. INSPECT by default: absolutely no outbox
 * mutations. A separate DEV-only enable flag allows idempotent insertions.
 * No Redsys callback, invoice, fiscal queue, PDF or SMTP can be run here.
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
    if ($env==='production') {
        $blocker = $policy::productionMailBlockReason('LEGACY_COURSE', false);
        if ($blocker !== null) {
            $recorder::blocked($root,'COURSE_LEGACY_PLAN',$blocker); exit(0);
        }
        $policy::assertTransitional($config); $policy::assertDatabases($config);
    }
    if ($env==='preproduction') {
        if (getenv('SIF_COURSE_LEGACY_NOTICE_PLAN_PRE_ENABLED')!=='1') {
            $recorder::blocked($root,'COURSE_LEGACY_PLAN','LEGACY_NOTICE_PLAN_PRE_DISABLED');
            exit(0);
        }
        $policy::assertTransitional($config);
        $policy::assertDatabases($config);
    }
    $cutoff=(string)(getenv('SIF_COURSE_LEGACY_NOTICES_START_AT')?:'');
    if (!\Prisma\Sif\Service\CourseLegacyNoticePolicy::validCutoff($cutoff)) {
        $recorder::blocked($root,'COURSE_LEGACY_PLAN','LEGACY_NOTICES_CUTOFF_REQUIRED');
        exit(1);
    }
    if (!$recorder::arm($root,'COURSE_LEGACY_PLAN')) {
        throw new \RuntimeException('Private notification planner heartbeat unavailable');
    }
    $armed=true;
    $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $apply=getenv($env==='production'?'SIF_COURSE_LEGACY_NOTICE_ENQUEUE_PROD_ENABLED':'SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED')==='1';
    $result=(new \Prisma\Sif\Service\CourseLegacyNoticeOutboxPlanner())
        ->run($db,$cutoff,$apply,20);
    echo json_encode($result,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
    exit(($result['ok'] ?? false) === true ? 0 : 1);
} catch (\Throwable) {
    // Fail before the first outbox operation or SMTP socket. An armed worker
    // already has a shutdown recorder that will mark the run unsuccessful.
    if (!$armed && isset($recorder)) {
        $recorder::blocked($root,'COURSE_LEGACY_PLAN','LEGACY_NOTICE_PLAN_SETUP_FAILED');
    }
    fwrite(STDERR,"COURSE_LEGACY_NOTICE_PLANNER_BLOCKED\n");
    exit(1);
}
