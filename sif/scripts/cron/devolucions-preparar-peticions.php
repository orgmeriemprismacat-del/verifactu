<?php
declare(strict_types=1);
// Only on the independent FAC044 source authority, NEVER install keys on PAY.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}
try {
    require_once dirname(__DIR__,2).'/src/autoload.php';
    $bootstrap=\Prisma\Sif\Service\Fac044CronStatus::start(dirname(__DIR__,2).'/private',
        'fac044-authority-intake-prepare-bootstrap-status');
    if ($bootstrap===null) exit(0);
    $bootstrap->report('RUNNING','runtime_secrets');
    require_once dirname(__DIR__,2).'/config/load-runtime-secrets.php';
    require_once dirname(__DIR__).'/authority/Fac044CourseOwnerSourceIssuer.php';
    require_once dirname(__DIR__).'/authority/Fac044AuthorityBatch.php';
    \Prisma\Sif\Service\Fac044AuthorityBatch::loadAuthoritySettings();
    $bootstrap->report('RUNNING','authority_worker');
    $code=\Prisma\Sif\Service\Fac044AuthorityBatch::run('intake-prepare');
    $bootstrap->report('FINISHED','authority_worker_returned',['exit_code'=>$code]);
    exit($code);
} catch (Throwable) {fwrite(STDERR,"FAC044_AUTHORITY_REVIEW_REQUIRED\n");exit(1);}
