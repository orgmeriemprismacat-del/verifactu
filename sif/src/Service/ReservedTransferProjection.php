<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;

/** Called only after the SIF owner committed and released both CURS locks.
 * Never call the monetary writer on an uncertain WEB/ACK outcome. */
final class ReservedTransferProjection
{
    public static function afterCommit(array $base,array $committed):array
    {
        $operation=$committed['operation']??null;
        unset($committed['operation']);
        if (($committed['status']??null)!=='PROJECTION_PENDING'
            || !TransitionalProjectionRecoveryQueue::operation($operation)
            || ($base['env']??null)!=='development'||getenv('SIF_ENV')!=='development'
            || getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            || getenv('SIF_TRANSITIONAL_PROJECTION_RECOVERY_DEV')!=='1') return $committed;
        try {
            $file=dirname(__DIR__,2).'/private/transitional-projection-recovery.php';
            if (!is_file($file)||is_link($file)) return $committed;
            $runtime=(static fn(string $path)=>require $path)($file);
            if (!is_array($runtime['web_db']??null)||!($runtime['all_channel_fence']??null) instanceof \Closure)
                return $committed;
            $ack=self::retry($operation,static function(string $op) use ($base,$runtime):array {
                $sif=ConnectionFactory::make($base);
                $web=ConnectionFactory::make(['db'=>$runtime['web_db']]);
                self::check($sif,'sif_dev');self::check($web,'web_dev');
                $projector=new TransitionalEnrollmentPaymentProjection();
                $state=$projector->load($sif,$op,false);
                if (($state['plan']['kind']??null)!=='TRANSFER') throw new \DomainException();
                return $projector->recover($sif,$web,$op,[
                    'request_id'=>(new UuidGenerator())->generate(),'source_environment'=>'DEVELOPMENT',
                    'source_channel'=>'SIF','actor_type'=>'SYSTEM','actor_id'=>'TRANSITIONAL_PROJECTION_RECOVERY',
                    'reason_code'=>'FUND1986_WEB_ACK',
                ],$runtime['all_channel_fence']);
            });
            if ($ack) $committed['status']='ACKNOWLEDGED';
        } catch (\Throwable) {
            // The committed PREPARE is the retry queue. Never report a failed transfer here.
            error_log('FAC044 projection pending after commit');
        }
        return $committed;
    }

    private static function check(PDO $db,string $expected):void
    {
        if ($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || $db->query('SELECT DATABASE()')->fetchColumn()!==$expected) throw new \LogicException();
    }

    /** Four attempts at most. Only transport, deadlock and ambiguous commit
     * failures can be retried. A business REVIEW needs operator attention. */
    public static function retry(string $operation,\Closure $freshAttempt):?array
    {
        if (!TransitionalProjectionRecoveryQueue::operation($operation)) throw new \DomainException();
        for ($i=0;$i<4;$i++) {
            try {
                $result=$freshAttempt($operation);
                return ($result['operation']??null)===$operation && ($result['status']??null)==='ACKNOWLEDGED'
                    ? $result : null;
            } catch (\PDOException $failure) {
                if (!in_array((int)($failure->errorInfo[1]??0),[1205,1213,2006,2013],true)
                    && !str_starts_with((string)$failure->getCode(),'08')) throw $failure;
            } catch (\RuntimeException $failure) {
                if ($failure->getMessage()!=='Projection outcome requires reconciliation; recover same durable intent')
                    throw $failure;
            }
            unset($failure);
            if ($i<3) usleep(25000*(1<<$i));
        }
        return null;
    }
}
