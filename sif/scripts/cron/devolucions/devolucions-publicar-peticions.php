<?php
declare(strict_types=1);
// Private Comvive cron candidate. No scheduling or activation on deployment.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
try {
    require_once dirname(__DIR__, 3).'/src/autoload.php';
    $fac044PublicationStatus=\Prisma\Sif\Service\Fac044CronStatus::start(dirname(__DIR__, 3).'/private',
        'fac044-intake-publish-status');
    if ($fac044PublicationStatus===null) exit(0);
    $argv=[dirname(__DIR__, 2).'/publish-fac044-intake.php','--cron'];
    $argc=count($argv);
    require $argv[0];
} catch (Throwable) {fwrite(STDERR,"FAC044_PUBLICATION_REVIEW_REQUIRED\n");exit(1);}
