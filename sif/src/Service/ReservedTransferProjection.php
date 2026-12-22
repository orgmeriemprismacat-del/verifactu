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
            $ack=self::retry($operation,static function(string $op) use ($base):array {
                return self::recoverWithSharedOwner($base,$op);
            });
            if ($ack) $committed['status']='ACKNOWLEDGED';
        } catch (\Throwable) {
            // The committed PREPARE is the retry queue. Never report a failed transfer here.
            error_log('FAC044 projection pending after commit');
        }
        return $committed;
    }

    /** Same fixed private deployment owner as FAC044, never a second fence.
     * Only the reserved transfer journal can authorize this recovery entry. */
    public static function recoverWithSharedOwner(array $base,string $operation):array
    {
        if (($base['env']??null)!=='development'||getenv('SIF_ENV')!=='development'
            ||getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')!=='1'
            ||getenv('SIF_TRANSITIONAL_PROJECTION_RECOVERY_DEV')!=='1')
            throw new \LogicException('Shared recovery disabled');
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/config');
        $path=$directory.'/fac044-projection-owner.php';
        if (!is_file($path)||is_link($path)||(fileperms($path)&0022)!==0
            ||is_writable($directory)||is_writable($path))
            throw new \LogicException('Shared recovery owner unavailable');
        $owner=(static fn(string $file)=>require $file)($path);
        if (is_array($owner)) $owner=SharedTransitionalProjectionFence::fromPrivateConfiguration($base,$owner);
        if (!$owner instanceof PendingRefundRuntimeFence) throw new \LogicException('Shared owner contract required');
        $sif=ConnectionFactory::make($base);$web=$owner->openWeb(true);
        self::check($sif,'sif_dev');self::check($web,'web_dev');
        $projector=new TransitionalEnrollmentPaymentProjection();
        $state=$projector->load($sif,$operation,false);
        if (($state['plan']['kind']??null)!=='TRANSFER') throw new \DomainException('Use original refund owner');
        $anchor=$sif->prepare("SELECT IDEMPOTENCY_KEY FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?");
        $reserved=0;
        foreach ($state['plan']['movements'] as $move) {
            if (!$anchor->execute([$move])) throw new \RuntimeException('Recovery identity unavailable');
            if (str_starts_with((string)$anchor->fetchColumn(),'FAC044|TRANSFER|')) ++$reserved;
            $anchor->closeCursor();
        }
        if ($reserved!==1) throw new \DomainException('Use original projection owner');
        $attempted=false;$failure=null;
        try {
            return $projector->recover($sif,$web,$operation,[
                'request_id'=>(new UuidGenerator())->generate(),'source_environment'=>'DEVELOPMENT',
                'source_channel'=>'SIF','actor_type'=>'SYSTEM','actor_id'=>'TRANSITIONAL_PROJECTION_RECOVERY',
                'reason_code'=>'FUND1986_WEB_ACK',
            ],static function(PDO $s, PDO $w,array $plan) use ($owner,&$attempted):bool {
                if ($attempted) throw new \LogicException('Shared recovery lease already attempted');
                $attempted=true;
                return $owner->acquire($s,$w,$plan)===true && $owner->held($s,$w,$plan)===true;
            },null,static fn(PDO $s,PDO $w,array $plan):bool=>$owner->held($s,$w,$plan)===true);
        } catch (\Throwable $e) { $failure=$e;throw $e; }
        finally {
            $clean=true;
            foreach ([$sif,$web] as $db) {
                try { if ($db->inTransaction()&&!$db->rollBack()) $clean=false; }
                catch (\Throwable) { $clean=false; }
            }
            if ($attempted&&$clean) {
                try { $clean=$owner->release($sif,$web)===true; }
                catch (\Throwable) { $clean=false; }
            }
            if (!$clean) throw new \RuntimeException('Projection outcome requires reconciliation; recover same durable intent',0,$failure);
        }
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
