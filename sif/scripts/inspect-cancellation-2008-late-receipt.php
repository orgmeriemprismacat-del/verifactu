<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\CancellationLateReceiptHandoff;

// Private targeted read. No payment, allocation, reservation, refund or
// incident status is authored. The temporary FLOW insert is rolled back.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
if ($argc!==3 || !preg_match('/^[1-9][0-9]{0,9}$/D',$argv[1])
    || (int)$argv[1]>2147483647 || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$argv[2])) exit(2);
try {
    require dirname(__DIR__).'/src/autoload.php';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development') exit(2);
    $proof=(new CancellationLateReceiptHandoff())->inspect(
        ConnectionFactory::make($config),ConnectionFactory::makeLegacy($config),(int)$argv[1],$argv[2]);
    // Do not export the signed envelope, MAC, names or payer details.
    echo json_encode(['status'=>$proof['status'],'amount_cents'=>$proof['amount_cents']],
        JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
} catch (Throwable) {fwrite(STDERR,"REVIEW_REQUIRED\n");exit(1);}
