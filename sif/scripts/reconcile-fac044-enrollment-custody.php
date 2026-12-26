<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\RedsysCustodyEnrollmentAssignment;
use Prisma\Sif\Service\RedsysUnallocatedReceiptOwner;
use Prisma\Sif\Service\ManualLinkedRuntime;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;

if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require dirname(__DIR__).'/src/autoload.php';
try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if(!RedsysUnallocatedReceiptOwner::enabled()||!ManualLinkedRuntime::fenceEnabled()){echo "DISABLED\n";exit(0);}
    if($argc!==3||!in_array($argv[1],['--preview','--apply'],true))throw new RuntimeException('Invalid invocation');
    $config=require dirname(__DIR__).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    $web=ConnectionFactory::makeLegacy(Uc002WebPaymentProjectionRuntime::writerConfig($config));
    $result=RedsysCustodyEnrollmentAssignment::run($db,$web,$argv[2],$argv[1]==='--apply');
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
} catch(Throwable) {fwrite(STDERR,"FAC044_ENROLLMENT_CUSTODY_REVIEW_REQUIRED\n");exit(1);}
