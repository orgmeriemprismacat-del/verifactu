<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\DiscountEvidenceCommercialProjectionService;
use Prisma\Sif\Service\DiscountEvidenceWebWriterConnection;

$apply = count($argv) === 2 && ($argv[1] ?? '') === '--apply';
if (count($argv) > 2 || (isset($argv[1]) && !in_array($argv[1],['--dry-run','--apply'],true))) {
    fwrite(STDERR,"Usage: project-discount-evidence.php [--dry-run|--apply]\n"); exit(64);
}
try {
    $env=(string)(getenv('SIF_ENV')?:'');
    if (!in_array($env,['development','test','preproduction'],true)) {
        throw new RuntimeException('UC116_NOT_ENABLED_FOR_THIS_ENVIRONMENT');
    }
    if ($apply && getenv('SIF_UC116_PROJECTION_ENABLED') !== '1') {
        throw new RuntimeException('UC116_PROJECTION_FLAG_NOT_ENABLED');
    }
    $config=require dirname(__DIR__) . '/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $web=DiscountEvidenceWebWriterConnection::make();
    $query=$sif->prepare("SELECT REQUEST_ID FROM discount_evidence_work WHERE WORK_KIND='REVIEW' "
        ."AND STATUS='PENDING_PROJECTION' ORDER BY CREATED_AT,REQUEST_ID LIMIT 50");
    $query->execute();$jobs=$query->fetchAll(PDO::FETCH_COLUMN);
    $counts=['checked'=>0,'approved'=>0,'pending_acceptance'=>0,'review_required'=>0,'apply'=>$apply];
    foreach ($jobs as $request) {
        try {
            $result=(new DiscountEvidenceCommercialProjectionService())->project($sif,$web,(string)$request,$apply);
            $counts['checked']++;
            if (($result['state']??null)==='APPLIED')$counts['approved']++;
            elseif (($result['state']??null)==='AWAITING_RECONFIRMATION')$counts['pending_acceptance']++;
        } catch (Throwable $error) {
            // Leave the review pending for analysis/retry; never expose cause, UUID or PII.
            $counts['review_required']++;
        }
    }
    echo json_encode($counts,JSON_THROW_ON_ERROR) . PHP_EOL;
    exit($counts['review_required']===0?0:1);
} catch(Throwable $error) {
    fwrite(STDERR,"UC116 projection configuration or data dependencies unavailable.\n");exit(2);
}
