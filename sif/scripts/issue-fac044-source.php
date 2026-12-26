<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\PendingRefundIntakePreparation;
use Prisma\Sif\Service\PendingRefundIntakeSourceIssuer;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;

// Execute on the independent evidence owner's restricted DEV host/account,
// NEVER on PAY or from HTTP. Each installation holds only its own RSA key.
// php issue-fac044-source.php <approved-document-sha256> < pair.json
// php issue-fac044-source.php --native-reduction < pair.json
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/src/autoload.php';
try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    $native=($argv[1]??null)==='--native-reduction';
    $purpose=getenv('FAC044_SOURCE_ISSUER_PURPOSE');
    $directory=getenv('FAC044_SOURCE_ISSUER_PRIVATE_DIR');
    if (getenv('SIF_ENV')!=='development' || getenv('FAC044_SOURCE_ISSUER_DEV')!=='1'
        || !in_array($purpose,['REQUEST','OWNERSHIP'],true) || $argc!==2
        || !is_string($directory) || (!$native && !Prisma\Sif\Service\CourseReceiptOwnershipJournal::sha($argv[1])))
        throw new RuntimeException('Evidence owner unavailable');
    $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory);
    $key=openssl_pkey_get_private(RefundRegistrationEvidenceSource::readPrivateFile($directory.'/'.strtolower($purpose).'.pem',32768));
    if ($key===false) throw new RuntimeException('Evidence key unavailable');
    $bytes=stream_get_contents(STDIN,3145729);
    if (!is_string($bytes)||strlen($bytes)>3145728) throw new RuntimeException('Invalid input');
    $pair=json_decode($bytes,true,5,JSON_THROW_ON_ERROR);
    if (!is_array($pair)) throw new RuntimeException('Invalid pair');
    [$decision,$protection,$issued]=PendingRefundIntakeSourceIssuer::inputs($pair);
    $config=require dirname(__DIR__).'/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $web=ConnectionFactory::makeLegacy($config);
    try {
        if (!$sif->beginTransaction() || !$web->beginTransaction()) throw new RuntimeException('Evidence owner unavailable');
        if ($native) {
            // Each independent owner must privately approve the same roster.
            // No private key, roster or automatic approval is loaded in PAY.
            if (($decision['kind']??null)!=='PRICE_REDUCTION' || !is_string($protection['approval_id']??null))
                throw new RuntimeException('Native reduction source required');
            $grants=json_decode(RefundRegistrationEvidenceSource::readPrivateFile(
                $directory.'/native-reduction-grants.json',32768),true,5,JSON_THROW_ON_ERROR);
            if (!is_array($grants)) throw new RuntimeException('Native grant roster unavailable');
            $fresh=PendingRefundIntakePreparation::prepareNativeReduction($sif,$web,$protection['approval_id'],$grants,$issued);
            // signReviewed compares BOTH regenerated documents, validates
            // any other owner's signature, and signs only this owner's bytes.
            $approved=hash('sha256',$fresh['pair'][strtolower($purpose)]);
        } else {
            $fresh=PendingRefundIntakePreparation::prepare($sif,$web,$decision,$protection,$issued);
            $approved=$argv[1];
        }
        $signed=PendingRefundIntakeSourceIssuer::signReviewed($pair,$fresh,$purpose,$approved,$key);
    } finally {
        $cleanup=null;
        foreach ([$web,$sif] as $db) {
            try {
                if ($db->inTransaction() && (!$db->rollBack() || $db->inTransaction())) throw new RuntimeException('Evidence cleanup uncertain');
            } catch (Throwable $e) { $cleanup??=$e; }
        }
        if ($cleanup!==null) throw $cleanup;
    }
    echo json_encode($signed,JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    fwrite(STDERR,"FAC044_SOURCE_REVIEW_REQUIRED\n");exit(1);
}
