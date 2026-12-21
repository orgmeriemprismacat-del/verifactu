<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection;
use Prisma\Sif\Service\TransitionalProjectionRecoveryQueue;

// Private diagnostics only. Recovery/ACK remains the original authenticated
// FAC044 route and runtime owner. Never introduce a second monetary executor.
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/src/autoload.php';
try {
    require_once dirname(__DIR__).'/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DEV')!=='1')
        throw new RuntimeException('Disabled');
    $limit=30;$after=null;
    foreach (array_slice($argv,1) as $argument) {
        if (preg_match('/^--limit=([1-9][0-9]?|100)$/D',$argument,$m)) $limit=(int)$m[1];
        elseif (str_starts_with($argument,'--after=') && $after===null
            && TransitionalProjectionRecoveryQueue::operation(substr($argument,8))) $after=substr($argument,8);
        else throw new RuntimeException('Invalid scope');
    }
    $config=require dirname(__DIR__).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    if ($db->inTransaction() || $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
        || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
        || $db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new RuntimeException('Invalid target');
    $page=(new TransitionalProjectionRecoveryQueue())->pendingOperations($db,$limit,$after);
    $results=[];$projector=new TransitionalEnrollmentPaymentProjection();
    foreach ($page['operations'] as $operation) {
        try {
            $state=$projector->load($db,$operation,false);
            if ($state===null) throw new DomainException('Missing projection journal');
            $results[]=['operation'=>$operation,'status'=>$state['acknowledged']?'ACKNOWLEDGED':'PENDING',
                'kind'=>$state['plan']['kind']];
        } catch (DomainException|JsonException $e) {
            $results[]=['operation'=>$operation,'status'=>'REVIEW'];
        }
    }
    echo json_encode(['status'=>'READ_ONLY','results'=>$results,'next_cursor'=>$page['next_cursor']],JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    fwrite(STDERR,"TRANSITIONAL_PROJECTION_INSPECTION_UNAVAILABLE\n");exit(1);
}
