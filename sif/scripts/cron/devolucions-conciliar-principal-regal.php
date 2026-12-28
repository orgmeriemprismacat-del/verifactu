<?php
declare(strict_types=1);
// Private candidate; deploying this file does not schedule or enable it.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
try {
    require_once dirname(__DIR__,2).'/src/autoload.php';
    $fac044ReconcileStatus=\Prisma\Sif\Service\Fac044CronStatus::start(dirname(__DIR__,2).'/private','fac044-gift-principal-status');
    if ($fac044ReconcileStatus===null) exit(0);
    $argv=[dirname(__DIR__).'/reconcile-fac044-gift-principal.php','--cron'];
    $argc=count($argv);
    require $argv[0];
} catch (Throwable) {
    if (isset($fac044ReconcileStatus)) {
        try {$fac044ReconcileStatus->fail('FAC044_CRON_BOOTSTRAP_FAILED');}
        catch (Throwable) {fwrite(STDERR,"FAC044_STATUS_UNAVAILABLE\n");}
    }
    fwrite(STDERR,"FAC044_CRON_REVIEW_REQUIRED\n");exit(1);
}
