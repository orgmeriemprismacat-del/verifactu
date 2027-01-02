<?php
declare(strict_types=1);
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CoursePayerV2;

if (PHP_SAPI!=='cli') exit(1);
$stage='RUNTIME';
try {
    // The cron process may only have the canonical private INI, not exported
    // SIF variables. Resolve it before enforcing the existing DEV-only gate.
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (!defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')) {
        throw new RuntimeException('Payer runtime configuration unavailable');
    }
    if (getenv('SIF_ENV')!=='development'||getenv('SIF_PAYER_V2_WORKER_DEV')!=='1') exit(1);
    if ($argc!==1&&!($argc===3&&$argv[1]==='--reconcile-directory')) exit(1);
    $stage='AUTOLOAD';
    require dirname(__DIR__).'/src/autoload.php';
    $stage='CONFIG';
    $config=require dirname(__DIR__).'/config/sif.php';
    if ($config['env']!=='development') exit(1);
    $stage='SIF_DB';
    $db=ConnectionFactory::make($config);
    if ($argc===3&&$argv[1]==='--reconcile-directory') {
        $stage='RECONCILE';
        echo CoursePayerV2::reconcileDirectory($db,$argv[2]),PHP_EOL;
    } else {
        $stage='WEB_DB';
        $web=ConnectionFactory::makeLegacy($config);
        $stage='CONSUME';
        echo CoursePayerV2::consume($db,$web),PHP_EOL;
    }
} catch (Throwable $e) {
    // Private diagnostic only; no exception message, credentials or job data.
    error_log('COURSE_PAYER_V2 stage='.$stage.' class='.get_class($e));
    exit(1);
}
