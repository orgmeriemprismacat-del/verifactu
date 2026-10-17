<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\DiscountEvidenceDecisionNotificationPlan;
use Prisma\Sif\Service\DiscountEvidenceDecisionNotificationService;

$apply=count($argv)===2&&($argv[1]??'')==='--apply';
if(count($argv)>2 || (isset($argv[1])&&!in_array($argv[1],['--dry-run','--apply'],true))){
    fwrite(STDERR,"Usage: queue-uc116-decision-notifications.php [--dry-run|--apply]\n");
    exit(64);
}
try{
    if(!in_array((string)getenv('SIF_ENV'),['development','test','preproduction'],true)) {
        throw new RuntimeException('UC116_NOTICE_ENVIRONMENT_UNAVAILABLE');
    }
    if($apply&&getenv('SIF_UC116_NOTICE_QUEUE_ENABLED')!=='1'){
        throw new RuntimeException('UC116_NOTICE_QUEUE_DISABLED');
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $web=ConnectionFactory::makeLegacy($config); // Intentionally read-only.
    $source=$sif->query("SELECT DISTINCT CAST(o.SOURCE_ID AS UNSIGNED) AS ID_INSC "
        ."FROM commercial_operation o "
        ."JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION "
        ."JOIN discount_evidence_work w ON w.UUID_VALIDATION=v.UUID_VALIDATION AND w.WORK_KIND='REVIEW' "
        ."WHERE o.SOURCE_TYPE='UC116_DOC' AND o.SOURCE_ID REGEXP '^[1-9][0-9]*$' "
        ."AND w.STATUS IN ('PROJECTED','AWAITING_RECONFIRMATION','OFFER_ACCEPTED') "
        ."ORDER BY ID_INSC LIMIT 50");
    $ids=$source->fetchAll(PDO::FETCH_COLUMN);
    $counts=['checked'=>0,'queued'=>0,'already_queued'=>0,'review_required'=>0,'apply'=>$apply];
    $service=new DiscountEvidenceDecisionNotificationService(
        new NotificationOutboxRepository(new UuidGenerator()),
        new DiscountEvidenceDecisionNotificationPlan()
    );
    foreach($ids as $id){
        if(!is_scalar($id)||(int)$id<1){$counts['review_required']++;continue;}
        // There is deliberately no dry-run enqueue: inspection is non-mutating.
        if(!$apply){$counts['checked']++;continue;}
        try{
            $result=$service->enqueueCommitted($sif,$web,(int)$id);
            $counts['checked']++;
            if($result['idempotency_reused'])$counts['already_queued']++;
            else $counts['queued']++;
        }catch(Throwable $error){$counts['review_required']++;}
    }
    echo json_encode($counts,JSON_THROW_ON_ERROR).PHP_EOL;
    exit($counts['review_required']>0?1:0);
}catch(Throwable $error){
    fwrite(STDERR,"UC116 notification queue configuration/dependencies unavailable.\n");
    exit(2);
}