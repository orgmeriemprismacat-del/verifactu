<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\ReservedTransferProjection;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection;
use Prisma\Sif\Service\TransitionalProjectionRecoveryQueue;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/src/autoload.php';

// Preview by default. Applying requires BOTH explicit invocation and private
// all-channel authority. No payment/refund/transfer executor is called here.
$apply=false;$ack=false;$after=null;$limit=30;$explicit=[];
foreach (array_slice($argv,1) as $option) {
    if ($option==='--apply') $apply=true;
    elseif ($option==='--ack-projection-only') $ack=true;
    elseif (str_starts_with($option,'--operation=')) {
        $key=substr($option,12);
        if (!TransitionalProjectionRecoveryQueue::operation($key)) { fwrite(STDERR,"Invalid operation\n");exit(2); }
        $explicit[$key]=true;
    } elseif (str_starts_with($option,'--after=')) {
        $after=substr($option,8);
        if (!TransitionalProjectionRecoveryQueue::operation($after)) { fwrite(STDERR,"Invalid cursor\n");exit(2); }
    } elseif (preg_match('/^--limit=([1-9][0-9]?|100)$/D',$option,$match)===1) $limit=(int)$match[1];
    else { fwrite(STDERR,"Invalid option\n");exit(2); }
}
if (count($explicit)>100 || ($explicit!==[] && $after!==null)) { fwrite(STDERR,"Invalid recovery scope\n");exit(2); }
$config=require dirname(__DIR__).'/config/sif.php';
if (($config['env']??null)!=='development' || getenv('SIF_ENV')!=='development') {
    fwrite(STDERR,"Recovery restricted to DEV\n");exit(2);
}
function projectionDevDatabase(PDO $db,string $expected):void {
    if ($db->inTransaction() || $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
        || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
        || $db->query('SELECT DATABASE()')->fetchColumn()!==$expected) {
        throw new LogicException('Unexpected physical recovery database or session');
    }
}
$private=null;
if ($apply) {
    $path=dirname(__DIR__).'/private/transitional-projection-recovery.php';
    if (!$ack || getenv('SIF_TRANSITIONAL_PROJECTION_RECOVERY_DEV')!=='1'
        || getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
        || !is_file($path) || is_link($path)) {
        fwrite(STDERR,"Recovery disabled: private authority and DEV gates required\n");exit(2);
    }
    $private=require $path;
    if (!is_array($private) || !is_array($private['web_db']??null)
        || !($private['all_channel_fence']??null) instanceof Closure
        || (isset($private['refund_config']) && (!is_array($private['refund_config'])
            || ($private['refund_config']['transitional_only']??null)!==true))) {
        fwrite(STDERR,"Invalid private recovery authority\n");exit(2);
    }
}
try {
    $read=ConnectionFactory::make($config);
    projectionDevDatabase($read,'sif_dev');
    $page=$explicit!==[]?['operations'=>array_keys($explicit),'next_cursor'=>null]
        :(new TransitionalProjectionRecoveryQueue())->pendingOperations($read,$limit,$after);
    $read=null;
} catch (Throwable $e) {
    fwrite(STDERR,"Projection discovery failed; no effects attempted\n");exit(1);
}
$failed=false;$report=[];
foreach ($page['operations'] as $operation) {
    try {
        // Scope connections to one attempt so retries never reuse an
        // uncertain COMMIT, ACK or advisory-lock session.
        $attempt = static function (string $operation) use ($config, $private, $apply): array {
            $sif = ConnectionFactory::make($config);
            projectionDevDatabase($sif, 'sif_dev');
            $projector = new TransitionalEnrollmentPaymentProjection();
            $state = $projector->load($sif, $operation, false);
            if ($state === null) {
                throw new DomainException('Missing projection journal');
            }
            if ($state['acknowledged']) {
                return ['operation'=>$operation,'status'=>'ACKNOWLEDGED','reused'=>true];
            }
            if (!$apply) {
                return ['operation'=>$operation,'status'=>'PENDING','kind'=>$state['plan']['kind']];
            }
            $web = ConnectionFactory::make(['db'=>$private['web_db']]);
            projectionDevDatabase($web, 'web_dev');
            return $projector->recover($sif, $web, $operation, [
                'request_id'=>(new UuidGenerator())->generate(),
                'source_environment'=>'DEVELOPMENT','source_channel'=>'SIF','actor_type'=>'SYSTEM',
                'actor_id'=>'TRANSITIONAL_PROJECTION_RECOVERY','reason_code'=>'FUND1986_WEB_ACK',
            ], $private['all_channel_fence'], $private['refund_config'] ?? null);
        };
        $result = $apply ? ReservedTransferProjection::retry($operation, $attempt) : $attempt($operation);
        if ($result === null) {
            throw new DomainException('Projection acknowledgement unavailable');
        }
        $report[]=$result;
    } catch (Throwable $e) {
        $failed=true;
        // Never repeat the original monetary operation or claim ACK on error.
        // Read it again on a subsequent invocation using the SAME operation.
        $report[]=['operation'=>$operation,'status'=>'REVIEW_OR_RETRY_SAME_INTENT'];
    }
}
echo json_encode(['ok'=>!$failed,'apply'=>$apply,'next_cursor'=>$page['next_cursor'],'results'=>$report],
    JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
exit($failed?1:0);
