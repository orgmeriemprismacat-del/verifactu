<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\{LockedCourseTermsAuthority,CourseTermsMailWorker,CourseTermsDevMail};

if (PHP_SAPI!=='cli' || getenv('SIF_ENV')!=='development' || getenv('SIF_COURSE_TERMS_MAIL_DEV')!=='1'
    || getenv('SIF_COURSE_TERMS_DEV')!=='1') exit(1);
require dirname(__DIR__).'/src/autoload.php';
try {
    $config=require dirname(__DIR__).'/config/sif.php';
    if ($config['env']!=='development') exit(1);
    $terms=require dirname(__DIR__).'/config/course-terms.php';
    $web=ConnectionFactory::makeLegacy($config);
    // Resolve the original SMTP profile before taking a job; never reserve a
    // PENDING record just because the transport configuration is unavailable.
    $deliver=CourseTermsDevMail::open($web);
    $worker=new CourseTermsMailWorker(new LockedCourseTermsAuthority($terms['funds'],$terms['pay']),$deliver);
    echo $worker->next(ConnectionFactory::make($config),$web),PHP_EOL;
} catch (Throwable $e) {
    error_log('COURSE_TERMS_MAIL '.get_class($e));
    exit(1);
}
