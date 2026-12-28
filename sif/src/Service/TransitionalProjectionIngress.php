<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Shared #1986 admission/checkpoints for the existing CURS mutex.
 * No separate lock namespace or monetary authority. */
final class TransitionalProjectionIngress
{
    public static function lockName(int $id):string
    {
        if ($id<1 || $id>2147483647) throw new \DomainException('Invalid enrollment fence scope');
        return 'SIF.CURS.'.substr(hash('sha256',(string)$id),0,40);
    }

    /** Called under the canonical FLOW lock, before any mutation. An active
     * CURS owner on another connection always wins; the caller must rollback
     * and retry the original operation, not wait retaining FLOW. */
    public static function assertNoForeignOwner(PDO $db,int $id):void
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()) return;
        $session=self::session($db);
        $owner=self::scalar($db,'SELECT IS_USED_LOCK(?)',[self::lockName($id)]);
        if ($owner!==null && (!self::validSession($owner)||(string)$owner!==$session))
            throw SifException::conflict('Enrollment projection is busy; retry original operation');
        ManualExternalTpvInvoiceReceipt::assertPendingMember($db,$id);
    }

    /** Existing ordinary WEB projectors hold SIF.CURS across their WEB
     * transaction already. Check PREPARE/ACK (including the UC028 gap) under
     * FLOW before opening WEB. No new monetary operation or new lock. */
    public static function admitOrdinary(PDO $sif,array $ids):?string
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()) return null;
        if ($sif->inTransaction() || $ids===[]) throw new \LogicException('Fresh ordinary projection required');
        $session=self::session($sif);
        self::assertStillOwned($sif,$ids,$session);
        try {
            if (!$sif->beginTransaction()) throw new \RuntimeException('Projection fence transaction unavailable');
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,$ids);
            foreach($ids as $id)ManualExternalTpvInvoiceReceipt::assertPendingMember($sif,$id);
            self::assertStillOwned($sif,$ids,$session);
            if (!$sif->commit() || $sif->inTransaction()) throw new \RuntimeException('Projection fence commit uncertain');
            self::assertStillOwned($sif,$ids,$session);
        } finally {
            if ($sif->inTransaction() && (!$sif->rollBack() || $sif->inTransaction()))
                throw new \RuntimeException('Projection fence rollback uncertain');
        }
        return $session;
    }

    public static function assertStillOwned(PDO $db,array $ids,?string $session):void
    {
        if ($session===null) {
            if (SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled())
                throw new \RuntimeException('Projection fence not admitted');
            return;
        }
        if (self::session($db)!==$session) throw new \RuntimeException('Projection session replaced');
        foreach ($ids as $id) {
            $owner=self::scalar($db,'SELECT IS_USED_LOCK(?)',[self::lockName($id)]);
            if (!self::validSession($owner)||(string)$owner!==$session)
                throw new \RuntimeException('Projection lease lost; reconcile original receipt');
        }
    }

    /** Admission for existing projectors without a CURS mutex. Scope is
     * derived from the durable receipt by the caller, never the browser.
     * The callback owns its WEB commit and calls the supplied checkpoint
     * immediately before it. This wrapper cleans both transactions first. */
    public static function runOrdinary(PDO $sif,PDO $web,int $id,\Closure $project):array
    {
        return self::runOrdinaryScope($sif,$web,[$id],$project);
    }

    /** The same CURS namespace for PACK/GRUP and recipient-scoped receipts.
     * Hold the entire immutable fiscal family, not just the recipient row:
     * money/adjustment reads span the family. Take all locks before such reads. */
    public static function runOrdinaryScope(PDO $sif,PDO $web,array $ids,\Closure $project):array
    {
        ManualLinkedRuntime::assertCoherentFence();
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled())
            return $project(static function():void {});
        return Cur010ProjectionScope::run($sif,$web,$ids,
            static fn(callable $editionCheckpoint):array=>self::runOrdinaryScopeOwned($sif,$web,$ids,$project,$editionCheckpoint));
    }

    private static function runOrdinaryScopeOwned(PDO $sif,PDO $web,array $ids,\Closure $project,callable $editionCheckpoint):array
    {
        if ($sif===$web || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($sif->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            || !in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
            throw new \LogicException('Own fresh DEV projection sessions required');
        if (!array_is_list($ids) || $ids===[] || count($ids)>256)
            throw new \DomainException('Invalid ordinary projection scope');
        $names=[];
        foreach ($ids as $id) {
            if (!is_int($id) || isset($names[$id]))
                throw new \DomainException('Ambiguous ordinary projection scope');
            $names[$id]=self::lockName($id);
        }
        ksort($names,SORT_NUMERIC);$ids=array_keys($names);
        $pair=self::pairIdentity($sif,$web);
        $requested=[];$webLease=null;
        try {
            foreach ($names as $name) {
                self::assertPairIdentity($sif,$web,$pair);
                if (self::scalar($sif,'SELECT IS_USED_LOCK(?)',[$name])!==null)
                    throw SifException::conflict('Enrollment projection already busy');
                // Track even a missing acquisition reply; never reenter.
                $requested[$name]=false;
                $got=self::scalar($sif,'SELECT GET_LOCK(?,0)',[$name]);
                if (in_array($got,[0,'0'],true)) {
                    unset($requested[$name]);
                    throw SifException::conflict('Enrollment projection already busy');
                }
                if (!in_array($got,[1,'1'],true)) throw new \RuntimeException('Projection acquisition uncertain');
                $requested[$name]=true;
            }
            // The PRE/PROD lease also excludes INTRA academic writers and
            // preserves an outer callback lock on the same physical WEB session.
            if(ManualLinkedRuntime::fenceEnabled())$webLease=CrossChannelEnrollmentLease::acquire($web,$ids);
            $session=self::admitOrdinary($sif,$ids);
            if ($session===null) throw new \RuntimeException('Shared projection gate lost');
            $checkpoint=static function()use($sif,$web,$ids,$session,$pair,$webLease,$editionCheckpoint):void {
                if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled())
                    throw new \RuntimeException('Shared projection gate lost');
                self::assertPairIdentity($sif,$web,$pair);
                self::assertStillOwned($sif,$ids,$session);
                $webLease?->checkpoint();
                $editionCheckpoint();
            };
            if (Cur010ProjectionScope::requested()) $checkpoint();
            $result=$project($checkpoint);
            $checkpoint();
            if ($sif->inTransaction() || $web->inTransaction())
                throw new \RuntimeException('Projection returned before commit');
            return $result;
        } finally {
            // Complete both rollbacks first, then release only our original
            // session locks, in reverse order. A lost lock never excuses
            // leakage of other owned locks or release of a replacement's lock.
            $cleanup=null;
            foreach ([$web,$sif] as $db) {
                try {
                    if ($db->inTransaction() && (!$db->rollBack() || $db->inTransaction()))
                        throw new \RuntimeException('Projection rollback uncertain');
                } catch (\Throwable $e) { $cleanup??=$e; }
            }
            $transactionsClosed=$cleanup===null;
            if($transactionsClosed&&$webLease!==null){try{$webLease->release();}catch(\Throwable $e){$cleanup??=$e;}}
            if ($transactionsClosed && $requested!==[]) {
                self::assertPairIdentity($sif,$web,$pair);
                foreach (array_reverse($requested,true) as $name=>$confirmed) {
                    try {
                        if ((string)self::scalar($sif,'SELECT IS_USED_LOCK(?)',[$name])===$pair[0]) {
                            if (!in_array(self::scalar($sif,'SELECT RELEASE_LOCK(?)',[$name]),[1,'1'],true)
                                || (string)self::scalar($sif,'SELECT IS_USED_LOCK(?)',[$name])===$pair[0])
                                throw new \RuntimeException('Projection release uncertain');
                        } elseif ($confirmed) throw new \RuntimeException('Projection owner lost; reconcile original receipt');
                    } catch (\Throwable $e) { $cleanup??=$e; }
                }
            }
            if ($cleanup!==null) throw new \RuntimeException('Projection cleanup uncertain; reconcile original receipt',0,$cleanup);
        }
    }

    private static function pairIdentity(PDO $sif,PDO $web):array
    {
        if(getenv('SIF_ENV')==='development')return PendingRefundRegistration::devSessionIdentity($sif,$web);
        if($sif===$web||$web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||!in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            ||self::scalar($web,'SELECT DATABASE()')!==ManualLinkedRuntime::schema('web'))throw new \LogicException('Projection pair mismatch');
        $id=self::scalar($web,'SELECT CONNECTION_ID()');
        if(!self::validSession($id))throw new \RuntimeException('WEB connection unavailable');
        return [self::session($sif),(string)$id];
    }
    private static function assertPairIdentity(PDO $sif,PDO $web,array $pair):void
    {
        if(getenv('SIF_ENV')==='development'){PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$pair);return;}
        if(self::pairIdentity($sif,$web)!==$pair)throw new \RuntimeException('Projection pair changed');
    }

    private static function session(PDO $db):string
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || (ManualLinkedRuntime::suffix()!==null&&($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)))
            || self::scalar($db,'SELECT DATABASE()')!==ManualLinkedRuntime::schema('sif'))
            throw new \LogicException('Physical DEV SIF fence required');
        $session=self::scalar($db,'SELECT CONNECTION_ID()');
        if (!self::validSession($session)) throw new \RuntimeException('Projection session unavailable');
        return (string)$session;
    }

    private static function validSession(mixed $value):bool
    {
        return (is_int($value)||is_string($value)) && preg_match('/^[1-9][0-9]*$/D',(string)$value)===1;
    }

    private static function scalar(PDO $db,string $sql,array $args=[]):mixed
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('Projection fence unavailable');
        $value=$q->fetchColumn();
        if ($value===false) throw new \RuntimeException('Projection fence result unavailable');
        return $value;
    }
}
