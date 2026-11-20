<?php
declare(strict_types=1);

/**
 * Pure PHP contract suite runner for Comvive (DEV, CLI, no arguments).
 *
 * This script deliberately DOES NOT open PDO, load credentials, issue an
 * invoice, stage notification mail, access AEAT or create a CHARGE. Every
 * included test defines its own fake/no-db source boundary.
 *
 * Result only in the standard private cron heartbeat and stdout. Neither
 * exceptions nor paths/PII are exposed to the cron public output.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    else fwrite(STDERR, "MANUAL_PURE_QA_CLI_NO_ARGS_ONLY\n");
    exit(1);
}
$root=dirname(__DIR__,2);
require_once $root.'/src/Service/PostPaymentCronResultRecorder.php';
$recorder=\Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
$role='MANUAL_INVOICE_PURE_QA';
if (getenv('SIF_ENV') !== 'development') {
    $recorder::blocked($root,$role,'PURE_QA_DEV_ONLY');
    exit(1);
}
$tests=[
    'manual-workspace-boundary-pure.php',
    'manual-independent-pending-payment-scope-no-db.php',
    'manual-independent-pending-payment-bypass-no-db.php',
];
foreach ($tests as $file) {
    $path=$root.'/tests/'.$file;
    if (!is_file($path) || is_link($path) || !is_readable($path)) {
        $recorder::blocked($root,$role,'PURE_QA_SOURCE_MISSING');
        exit(1);
    }
}
if (!$recorder::arm($root,$role)) {
    fwrite(STDERR,"MANUAL_PURE_QA_PRIVATE_REPORT_UNAVAILABLE\n");
    exit(1);
}
$passed=0;$failed=0;
$baseline=ob_get_level();
foreach ($tests as $file) {
    ob_start();
    try {
        require $root.'/tests/'.$file;
        $passed++;
    } catch (\Throwable) {
        $failed++;
    } finally {
        while(ob_get_level()>$baseline) ob_end_clean();
    }
}
echo json_encode([
    'ok'=>$failed===0,
    'status'=>$failed===0?'BATCH_COMPLETED':'BATCH_REVIEW',
    'selected'=>count($tests),
    'processed'=>$passed,
    'failed'=>$failed,
    'not_sent'=>0,
    'safe_to_deploy'=>false,
    'no_database'=>true,
    'no_smtp'=>true,
],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
exit($failed===0?0:1);
