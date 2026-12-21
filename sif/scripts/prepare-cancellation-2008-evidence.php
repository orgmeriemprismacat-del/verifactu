<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{EnrollmentCancellationCaseRepository,EnrollmentFundMovementRepository,InvoiceReadRepository};
use Prisma\Sif\Service\{EnrollmentCancellationApprovalContext,EnrollmentCancellationRouteAuthority,EnrollmentCancellationSnapshotService};

// Private receipt context only. Redirect stdout to a mode-0600 file in a
// provisioned private directory; never expose it via HTTP or cron logs.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
if ($argc!==4 || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$argv[1])
    || !preg_match('/^[A-Za-z0-9._@-]{1,120}$/D',$argv[2])
    || !preg_match('/^[1-9][0-9]{0,9}$/D',$argv[3]) || (int)$argv[3]>2147483647) exit(2);
// Refuse a terminal, pipe or broadly readable output; operators must
// intentionally redirect the dossier to a private regular file.
$out=fstat(STDOUT);
if (!is_array($out) || ($out['mode']&0170000)!==0100000 || ($out['mode']&0077)!==0 || ($out['nlink']??null)!==1) exit(2);
try {
    require dirname(__DIR__).'/src/autoload.php';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
        || getenv('SIF_CANCELLATION_2008_PAID')!=='1'
        || getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL')!=='1') exit(2);
    $sif=ConnectionFactory::make($config);
    $web=ConnectionFactory::makeLegacy($config);
    $intra=ConnectionFactory::makeLegacyIntranet($config);
    if ($intra===$sif || $intra===$web) exit(2);
    $web->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    $web->exec("SET time_zone='+00:00'");
    $uuid=new UuidGenerator();
    $service=new EnrollmentCancellationApprovalContext(new EnrollmentCancellationCaseRepository($uuid),
        new EnrollmentCancellationSnapshotService($sif,new InvoiceReadRepository(),new EnrollmentFundMovementRepository($uuid)));
    $authority=new EnrollmentCancellationRouteAuthority($intra);
    $output=$service->prepare($sif,$web,$argv[1],$argv[2],(int)$argv[3],$authority->canPrepare(...));
    echo json_encode($output,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
} catch (Throwable) {fwrite(STDERR,"REVIEW_REQUIRED\n");exit(1);}
