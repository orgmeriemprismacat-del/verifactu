<?php
declare(strict_types=1);
// Private Comvive cron candidate; deploy does not schedule or enable it.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
try {
    require_once dirname(__DIR__, 3).'/src/autoload.php';
    $fac044OwnerStatus=\Prisma\Sif\Service\Fac044CronStatus::start(dirname(__DIR__, 3).'/private',
        'fac044-course-owner-accredit-status');
    if ($fac044OwnerStatus===null) exit(0);
    $argv=[dirname(__DIR__, 2).'/process-fac044-course-owners.php','--cron'];
    $argc=count($argv);
    require $argv[0];
} catch (Throwable) {fwrite(STDERR,"FAC044_COURSE_OWNER_REVIEW_REQUIRED\n");exit(1);}
