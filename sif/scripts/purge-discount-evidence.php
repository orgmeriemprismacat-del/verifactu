<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\DiscountEvidenceServices;

// Default is inspection. Deploying this file never schedules or runs it.
$apply=in_array('--apply',$argv,true);
if(count($argv)>2||isset($argv[1])&&!in_array($argv[1],['--apply','--dry-run'],true)) {
    fwrite(STDERR,"Usage: php sif/scripts/purge-discount-evidence.php [--dry-run|--apply]\n");exit(64);
}
try {
    // An explicit CLI --apply is necessary but not sufficient for irreversible
    // deletion. A separate runtime gate and a non-production environment are
    // mandatory; unattended publication or a misconfigured cron cannot opt in.
    $environment=(string)(getenv('SIF_ENV')?:'');
    if(!in_array($environment,['development','test','preproduction'],true)
        ||($apply&&getenv('SIF_UC116_PURGE_ENABLED')!=='1')) {
        throw new RuntimeException('UC116 physical purge is disabled.');
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $policy=require dirname(__DIR__).'/config/discount-evidence.php';
    if($policy['purge_actor']===''||$policy['purge_roles']===[])throw new RuntimeException('UC116 purge identity is not configured.');
    $db=ConnectionFactory::make($config);
    $services=new DiscountEvidenceServices($db,$policy,$policy['purge_roles']);
    $s=$db->prepare("SELECT UUID_EVIDENCE FROM discount_evidence
        WHERE EVIDENCE_TYPE='SOCIAL_DISCOUNT_PROOF' AND STORAGE_STATUS='READY'
          AND DELETE_AFTER<=UTC_TIMESTAMP() AND DELETED_AT IS NULL
        ORDER BY DELETE_AFTER,UUID_EVIDENCE LIMIT 50");
    $s->execute();$ids=$s->fetchAll(PDO::FETCH_COLUMN);$failed=0;
    foreach($ids as $id) {
        try {
            $r=$services->purge->purge($db,$policy['purge_actor'],$policy['purge_roles'],$id,new DateTimeImmutable('now',new DateTimeZone('UTC')),!$apply);
            echo json_encode($r,JSON_THROW_ON_ERROR).PHP_EOL;
        }catch(Throwable $e){$failed++;echo json_encode(['uuid_evidence'=>$id,'status'=>'REVIEW_REQUIRED'],JSON_THROW_ON_ERROR).PHP_EOL;}
    }
    exit($failed?1:0);
}catch(Throwable $e){fwrite(STDERR,"UC116 purge configuration or dependency unavailable.\n");exit(2);}
