<?php
declare(strict_types=1);
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CoursePayerV2;

if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development'||getenv('SIF_PAYER_V2_WORKER_DEV')!=='1') exit(1);
require dirname(__DIR__).'/src/autoload.php';
try {
    $config=require dirname(__DIR__).'/config/sif.php';
    if ($config['env']!=='development') exit(1);
    if ($argc===3&&$argv[1]==='--reconcile-directory') {
        echo CoursePayerV2::reconcileDirectory(ConnectionFactory::make($config),$argv[2]),PHP_EOL;
    } elseif ($argc===1) {
        echo CoursePayerV2::consume(ConnectionFactory::make($config),ConnectionFactory::makeLegacy($config)),PHP_EOL;
    } else exit(1);
} catch (Throwable $e) {
    error_log('COURSE_PAYER_V2 '.get_class($e));
    exit(1);
}
