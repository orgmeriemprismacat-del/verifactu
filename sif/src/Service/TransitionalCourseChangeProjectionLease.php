<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** UC071 adapter for the shared #1986/FAC044 projection owner. This is not
 * a second mutex, a source of approval or a fallback coverage provider.
 * The canonical projector owns the CURS locks; the shared owner acquires
 * the remaining locks only inside the exact PREPARE recovery callback. */
final class TransitionalCourseChangeProjectionLease
{
    /** Reuse the same deployment-owned provider, never a request-selected
     * file or a boolean synthesized from a preview. */
    public static function load(array $config):?PendingRefundRuntimeFence
    {
        if (getenv('SIF_ENV')!=='development'
            || !SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()) return null;
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/config');
        $path=$directory.'/fac044-projection-owner.php';
        if (!is_file($path)||is_link($path)||(fileperms($path)&0022)!==0
            ||is_writable($directory)||is_writable($path))
            throw new \RuntimeException('UC071 shared projection owner not provisioned');
        $owner=(static fn(string $p)=>require $p)($path);
        if (is_array($owner)) $owner=SharedTransitionalProjectionFence::fromPrivateConfiguration($config,$owner);
        if (!$owner instanceof PendingRefundRuntimeFence)
            throw new \RuntimeException('UC071 shared projection owner contract missing');
        return $owner;
    }

    /**
     * $recover invokes the canonical projector with these two callbacks.
     * Acquisition happens at most once; every checkpoint checks the same
     * PDO pair and exact manifest, including WEB COMMIT and SIF ACK COMMIT.
     * An already acknowledged replay never acquires or releases a lease.
     */
    public static function run(PDO $sif,PDO $web,PendingRefundRuntimeFence $owner,
        array $manifest,\Closure $checkApproval,\Closure $recover):array
    {
        if ($sif===$web||$sif->inTransaction()||$web->inTransaction())
            throw new \LogicException('Fresh UC071 projection sessions required');
        $attempted=false;$acquired=false;$primary=null;
        $held=static function(PDO $s,PDO $w,array $scope)use($sif,$web,$owner,$manifest,&$acquired):bool {
            if (!$acquired||$s!==$sif||$w!==$web||$scope!==$manifest) return false;
            $transactions=[$s->inTransaction(),$w->inTransaction()];
            return $owner->held($s,$w,$scope)===true
                &&[$s->inTransaction(),$w->inTransaction()]===$transactions;
        };
        $acquire=static function(PDO $s,PDO $w,array $scope)use($sif,$web,$owner,$manifest,
            $checkApproval,$held,&$attempted,&$acquired):bool {
            if ($attempted||$s!==$sif||$w!==$web||$scope!==$manifest
                ||!$s->inTransaction()||!$w->inTransaction()) return false;
            $attempted=true; // record even partial/uncertain acquisition
            $acquired=$owner->acquire($s,$w,$scope)===true;
            return $acquired&&$held($s,$w,$scope)
                &&$checkApproval($s,$w,$scope)===true
                &&$s->inTransaction()&&$w->inTransaction()&&$held($s,$w,$scope);
        };
        try {
            $result=$recover($acquire,$held);
            if (!is_array($result)||$sif->inTransaction()||$web->inTransaction()
                ||($attempted&&(!$acquired||!$held($sif,$web,$manifest))))
                throw new \RuntimeException('UC071 shared projection outcome uncertain');
            return $result;
        } catch (\Throwable $e) { $primary=$e;throw $e; }
        finally {
            $clean=true;
            foreach ([$web,$sif] as $db) {
                try {
                    if ($db->inTransaction()&&(!$db->rollBack()||$db->inTransaction())) $clean=false;
                } catch (\Throwable) { $clean=false; }
            }
            // Never release on uncertain transaction cleanup. Discard these
            // sessions; the deployment owner must retain exclusion until safe.
            if ($attempted&&$clean) {
                try { $clean=$owner->release($sif,$web)===true; }
                catch (\Throwable) { $clean=false; }
            }
            if (!$clean) throw new \RuntimeException('UC071 projection lease cleanup uncertain; reconcile original intent',0,$primary);
        }
    }
}
