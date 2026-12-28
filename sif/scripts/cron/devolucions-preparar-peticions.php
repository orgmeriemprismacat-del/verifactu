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
    $bootstrap->report('RUNNING','authority_course_owner_dependency');
    require_once dirname(__DIR__).'/authority/Fac044CourseOwnerSourceIssuer.php';
    $bootstrap->report('RUNNING','authority_batch_dependency');
    require_once dirname(__DIR__).'/authority/Fac044AuthorityBatch.php';
    $bootstrap->report('RUNNING','authority_settings');
    \Prisma\Sif\Service\Fac044AuthorityBatch::loadAuthoritySettings($bootstrap);
    $code=\Prisma\Sif\Service\Fac044AuthorityBatch::run('intake-prepare',$bootstrap);
    if ($code===0 && (getenv('SIF_ENV')!=='development'||getenv('FAC044_SOURCE_ISSUER_DEV')!=='1'))
        $bootstrap->report('DISABLED','existing_gate');
    elseif ($code===0) $bootstrap->report('FINISHED','authority_worker_returned',['exit_code'=>$code]);
    else $bootstrap->fail('AUTHORITY_WORKER_NONZERO',['exit_code'=>$code]);
    exit($code);
} catch (Throwable $e) {
    // Bootstrap may fail before the private status exists; never log raw exceptions.
    try {
        if (isset($bootstrap)) $bootstrap->fail('AUTHORITY_BOOTSTRAP_EXCEPTION',['php_error'=>$e instanceof Error]);
    } catch (Throwable) {fwrite(STDERR,"FAC044_STATUS_UNAVAILABLE\n");}
    fwrite(STDERR,"FAC044_AUTHORITY_REVIEW_REQUIRED\n");exit(1);
}
