<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;

/** Keeps legacy card producers from charging a UC130 commercial member. */
final class Uc130LegacyCheckoutOwnershipGuard
{
    public static function withLegacyIdpag(\PDO $sif,\PDO $web,mixed $idpag,callable $operation,int $timeoutSeconds=8): mixed
    {
        if(getenv('PRISMA_UC130_ENABLED')!=='1') return $operation();
        if($sif->inTransaction()||$web->inTransaction()) {
            throw new \LogicException('UC130 legacy admission must precede owner transactions');
        }
        $limits=Uc130CheckoutWaitLimits::apply([$sif,$web],$timeoutSeconds);
        $completed=false;
        try{
        $idpag=RedsysCoursePaymentStatusService::requireCanonicalIdpag($idpag);
        $environment=(string)getenv('SIF_ENV');
        $databases=match($environment) {
            'development'=>['sif_dev','web_dev','intra_dev'],
            'test'=>['uc130_legacy_guard_sif','uc130_legacy_guard_web','uc130_legacy_guard_commercial'],
            default=>throw SifException::unavailable('UC130 legacy ownership authority environment is unavailable'),
        };
        $sifName=self::database($sif); $webName=self::database($web);
        if($sifName!==$databases[0]||$webName!==$databases[1]) {
            throw SifException::unavailable('UC130 legacy source database authority mismatch');
        }
        $admission='uc130:admission:'.substr(hash('sha256',$sifName),0,32);
        if((int)self::query($sif,'SELECT GET_LOCK(?,?)',[$admission,$timeoutSeconds])->fetchColumn()!==1) {
            throw SifException::unavailable('UC130 economic admission is busy');
        }
        $ownsWebRead=false;
        try {
            $path=realpath((string)getenv('SIF_UC130_RUNTIME_FILE'));
            $public=realpath(dirname(__DIR__,2).'/public');
            if($path===false||!is_file($path)||$public===false||$path===$public
                ||str_starts_with($path,$public.DIRECTORY_SEPARATOR)) {
                throw SifException::unavailable('Private UC130 ownership authority is unavailable');
            }
            $runtime=require $path;
            $commercial=is_array($runtime)?($runtime['commercial_db']??null):null;
            if(!$commercial instanceof \PDO||$commercial===$sif||$commercial===$web
                ||$commercial->inTransaction()||!$commercial->getAttribute(\PDO::ATTR_AUTOCOMMIT)
                ||self::database($commercial)!==$databases[2]
                ||!is_string($runtime['grant_secret']??null)||strlen($runtime['grant_secret'])<32) {
                throw SifException::unavailable('UC130 commercial ownership authority is invalid');
            }
            $limits->add($commercial);
            if(self::query($commercial,'SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',['uc130_membership'])->fetchColumn()!=='InnoDB') {
                throw SifException::unavailable('UC130 membership authority requires InnoDB');
            }
            // Retain the original IDPAG's records and insertion range while the
            // native creator reloads WEB. READ COMMITTED would omit gap locks.
            $web->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $web->beginTransaction();$ownsWebRead=true;
            $web->query('SELECT 1 FROM inscripcions LIMIT 0'); // retain MDL before engine attestation
            if(self::query($web,'SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',['inscripcions'])->fetchColumn()!=='InnoDB') {
                throw SifException::unavailable('UC130 legacy enrollment source requires InnoDB locks');
            }
            $ids=self::query($web,'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID FOR SHARE',[$idpag])->fetchAll(\PDO::FETCH_COLUMN);
            if(!$ids) throw SifException::conflict('Legacy original IDPAG source is missing or ambiguous');
            foreach($ids as &$id) $id=RedsysCoursePaymentStatusService::requireCanonicalIdpag($id);
            unset($id);
            // Fresh autocommit read: global admission excludes concurrent UC130
            // confirmation until the entire existing owner operation completes.
            foreach(array_chunk($ids,200) as $batch) {
                $assigned=self::query($commercial,"SELECT enrollment_id FROM uc130_membership
                    WHERE source_system='WEB' AND ended_at IS NULL AND enrollment_id IN ("
                    .implode(',',array_fill(0,count($batch),'?')).') LIMIT 1',$batch)->fetchColumn();
                if($assigned!==false) throw SifException::conflict('This enrollment belongs to UC130; use its confirmed commercial checkout');
            }
            $result=$operation();$completed=true;return $result;
        } finally {
            if($ownsWebRead&&$web->inTransaction()) {
                try{$web->rollBack();}catch(\Throwable){
                    // Only a source-read transaction is owned here. Never turn
                    // a known native SIF commit into an uncertain retry result.
                    error_log('UC130 legacy source read-lock cleanup unavailable');
                }
            }
            if((int)self::query($sif,'SELECT RELEASE_LOCK(?)',[$admission])->fetchColumn()!==1) {
                throw SifException::unavailable('UC130 economic admission release is uncertain');
            }
        }
        }catch(\PDOException $error){
            if(in_array((int)($error->errorInfo[1]??0),[1205,1213],true))
                throw SifException::unavailable('UC130 legacy checkout lock wait requires reconciliation of the original request');
            throw $error;
        }finally{$limits->restore($completed);}
    }

    /** PACK has no WEB PDO argument; use the existing native configured reader. */
    public static function withConfiguredLegacyIdpag(\PDO $sif,mixed $idpag,callable $operation,int $timeoutSeconds=8,?array $courseItems=null,?\PDO $checkoutReader=null): mixed
    {
        $editionGuard=$courseItems!==null && getenv('SIF_ENV')==='development';
        if(getenv('PRISMA_UC130_ENABLED')!=='1' && !$editionGuard) return $operation();
        if($sif->inTransaction()) throw new \LogicException('UC130 legacy admission must precede owner transactions');
        // The signed PAY PACK endpoint has already opened its dedicated
        // checkout reader. Other callers retain the original grant fence.
        if ($checkoutReader !== null && (!$checkoutReader instanceof \Prisma\Sif\Database\PayCheckoutWebReader
            || getenv('SIF_ENV') !== 'development' || !ManualLinkedRuntime::fenceEnabled()))
            throw SifException::unavailable('PAY_CHECKOUT_WEB_READER_CONTEXT');
        $web=$checkoutReader??ConnectionFactory::makeLegacy(require dirname(__DIR__,2).'/config/sif.php');
        $run=$editionGuard?fn()=>CourseCancellationIngressFence::withIdpag($sif,$web,
            RedsysCoursePaymentStatusService::requireCanonicalIdpag($idpag),$operation,$courseItems):$operation;
        return self::withLegacyIdpag($sif,$web,$idpag,$run,$timeoutSeconds);
    }
    private static function database(\PDO $db): string
    {
        if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql') throw SifException::unavailable('UC130 ownership authority requires MySQL');
        $name=$db->query('SELECT DATABASE()')->fetchColumn();
        if(!is_string($name)||$name==='') throw SifException::unavailable('UC130 ownership authority requires an explicit database');
        return $name;
    }
    private static function query(\PDO $db,string $sql,array $args): \PDOStatement { $q=$db->prepare($sql);$q->execute($args);return $q; }
}
