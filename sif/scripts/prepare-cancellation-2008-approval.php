<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{EnrollmentCancellationCaseRepository,EnrollmentFundMovementRepository,InvoiceReadRepository};
use Prisma\Sif\Service\{EnrollmentCancellationApprovalContext,EnrollmentCancellationApprovalProducer,EnrollmentCancellationRouteAuthority,EnrollmentCancellationSnapshotService};

// Read two signed source proofs and a private explicit accreditation selection.
// Produce the unsigned exact approval message; PAY never handles a private key.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
if ($argc!==4 || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$argv[1])
    || !preg_match('/^[A-Za-z0-9._@-]{1,120}$/D',$argv[2])
    || !preg_match('/^[1-9][0-9]{0,9}$/D',$argv[3]) || (int)$argv[3]>2147483647) exit(2);
$out=fstat(STDOUT);
if (!is_array($out) || ($out['mode']&0170000)!==0100000 || ($out['mode']&0077)!==0 || ($out['nlink']??null)!==1) exit(2);
try {
    require dirname(__DIR__).'/src/autoload.php';
    $config=require dirname(__DIR__).'/config/sif.php';
    if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development'
        || getenv('SIF_CANCELLATION_2008_PAID')!=='1' || getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL')!=='1') exit(2);
    $raw=stream_get_contents(STDIN,6291457);
    if (!is_string($raw)||strlen($raw)>6291456) exit(2);
    $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($input)||count($input)!==2 || !is_array($input['pair']??null)
        || !is_array($input['selection']??null)) exit(2);
    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
    $intra=ConnectionFactory::makeLegacyIntranet($config);
    if ($intra===$sif || $intra===$web) exit(2);
    $web->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    $web->exec("SET time_zone='+00:00'");
    $uuid=new UuidGenerator();
    $service=new EnrollmentCancellationApprovalContext(new EnrollmentCancellationCaseRepository($uuid),
        new EnrollmentCancellationSnapshotService($sif,new InvoiceReadRepository(),new EnrollmentFundMovementRepository($uuid)));
    $authority=new EnrollmentCancellationRouteAuthority($intra);
    $bundle=$service->prepare($sif,$web,$argv[1],$argv[2],(int)$argv[3],$authority->canPrepare(...),
        static function(PDO $sif,PDO $web,array $packet,array $draft,array $snapshot) use($input,$authority):array {
            if (!is_array($input['selection']['fiscal']??null)) throw new DomainException('Missing fiscal references');
            // The producer first constructs a candidate, then validates the
            // cited immutable documents under the same locks before output.
            $candidate=EnrollmentCancellationApprovalProducer::assemble($packet,$input['pair'],$input['selection'],
                $authority->actorName($packet['context']['actor_id']),$authority(...),
                static fn()=>EnrollmentCancellationApprovalProducer::display($sif,$web,$draft,$snapshot,$packet));
            EnrollmentCancellationApprovalProducer::checkFiscal($sif,$input['selection']['fiscal']);
            return $candidate;
        });
    echo json_encode($bundle,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
} catch (Throwable) {fwrite(STDERR,"REVIEW_REQUIRED\n");exit(1);}
