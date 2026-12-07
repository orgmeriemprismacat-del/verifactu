<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\DiscountEvidenceNoticeQueueService;
// Explicitly gated, DEV-only, dry-run by default. Never sends mail.
$apply=in_array('--apply',$argv,true);
if(count($argv)>2||isset($argv[1])&&!in_array($argv[1],['--apply','--dry-run'],true)){
    fwrite(STDERR,"Usage: php queue-discount-evidence-notices.php [--dry-run|--apply]\n");exit(64);
}
try {
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||($apply && getenv('SIF_UC116_NOTICES_ENABLED')!=='1')){
        throw new RuntimeException('UC116 notices not enabled.');
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $sif=ConnectionFactory::make($config);$web=ConnectionFactory::makeLegacy($config);
    if((string)$sif->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
        ||(string)$web->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')){
        throw new RuntimeException('UC116 notice schemas are not DEV.');
    }
    // Exclude cases that already have any durable notice (even SENT/SENDING/FAILED).
    // Otherwise repeatedly scanning the first 30 would starve subsequent cases.
    $q=$sif->prepare("SELECT w.REQUEST_ID FROM discount_evidence_work w "
        ."JOIN discount_validation v ON v.UUID_VALIDATION=w.UUID_VALIDATION "
        ."JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION "
        ."WHERE w.WORK_KIND='REVIEW' AND w.STATUS IN ('PROJECTED','AWAITING_RECONFIRMATION') "
        ."AND o.SOURCE_TYPE='UC116_DOC' "
        ."AND NOT EXISTS (SELECT 1 FROM notification_outbox n "
        ."WHERE n.IDEMPOTENCY_KEY=CONCAT('NOTIFY|UC116|REVIEW|ID_INSC:',o.SOURCE_ID)) "
        .'ORDER BY w.CREATED_AT,w.REQUEST_ID LIMIT 30');
    $q->execute();$jobs=$q->fetchAll(PDO::FETCH_COLUMN);
    $report=['inspected'=>0,'enqueued'=>0,'requires_review'=>0,'dry_run'=>!$apply];
    foreach($jobs as $request){
        try{$res=(new DiscountEvidenceNoticeQueueService())->queue($sif,$web,(string)$request,$apply);
            $report['inspected']++;if($res['enqueue']===true&&!($res['idempotency_reused']??false))$report['enqueued']++;
        }catch(Throwable){$report['requires_review']++;}
    }
    echo json_encode($report,JSON_THROW_ON_ERROR).PHP_EOL;
    exit($report['requires_review']===0?0:1);
}catch(Throwable){fwrite(STDERR,"UC116 notice queue configuration or dependencies unavailable.\n");exit(2);}
