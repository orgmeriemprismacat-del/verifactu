<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;

/**
 * Edition exclusion for independent postcommit WEB projections.
 * Reuses CUR010's SIF edition owner (same physical MySQL server as WEB).
 * A terminal historical cancellation is not a new enrollment admission:
 * the native projector, not this lease, decides whether its receipt can be
 * projected to a withdrawn member. An open root or marker always excludes it.
 */
final class Cur010ProjectionScope
{
    /** No new gate: the existing DEV fence controls qualification. */
    public static function requested(): bool
    {
        return getenv('SIF_ENV')==='development' && ManualLinkedRuntime::fenceRequested();
    }

    /** Normalize from the actual parent, never from a browser or fiscal label. */
    public static function identity(array $row): array
    {
        $year=(string)($row['ANY']??'');
        $month=(string)($row['MES']??'');
        $course=(string)($row['CURS']??'');
        $id=(string)($row['ID']??'');
        $pay=(string)($row['IDPAG']??'');
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$id) || (int)$id>2147483647
            || !preg_match('/^[1-9][0-9]{0,9}$/D',$pay) || (int)$pay>2147483647
            || !preg_match('/^20[0-9]{2}$/D',$year)
            || !preg_match('/^(0?[1-9]|1[0-2])$/D',$month)
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$course)
            || !isset($row['ESTAT']))
            throw SifException::conflict('CUR010 invalid projection member identity');
        return ['id'=>(int)$id,'idpag'=>(int)$pay,
            'edition'=>sprintf('%s:%02d:%s',$year,(int)$month,$course),
            'state'=>(string)$row['ESTAT']];
    }

    private static function query(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw SifException::unavailable('CUR010 projection scope unavailable');
        return $q;
    }

    private static function scalar(PDO $db,string $sql,array $args=[]): mixed
    {
        $rows=self::query($db,$sql,$args)->fetchAll(PDO::FETCH_NUM);
        if (count($rows)!==1 || count($rows[0])!==1)
            throw SifException::unavailable('CUR010 projection scope unavailable');
        return $rows[0][0];
    }

    private static function scope(PDO $web,array $ids): array
    {
        $out=[];
        foreach ($ids as $id) {
            $rows=self::query($web,'SELECT i.ID,i.IDPAG,c.`ANY`,c.MES,c.CURS,c.ESTAT
                FROM inscripcions i JOIN curs c ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS
                WHERE i.ID=? LIMIT 2'.($web->inTransaction()?' FOR SHARE':''),[$id])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1) throw SifException::conflict('CUR010 projection member edition unavailable');
            $item=self::identity($rows[0]);
            if ($item['id']!==$id) throw SifException::conflict('CUR010 projection member changed');
            $out[$id]=$item;
        }
        return $out;
    }

    public static function pair(PDO $sif,PDO $web,bool $individual=false): array
    {
        foreach ([$sif,$web] as $db) {
            if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
                throw SifException::unavailable('CUR010 projection requires disposable sessions');
        }
        if ($individual && getenv('SIF_ENV')==='preproduction' && TransitionalBusinessRuntime::individualCancellation()) {
            $sessions=[];
            foreach (['sif'=>$sif,'web'=>$web] as $kind=>$db) {
                TransitionalBusinessRuntime::assertDatabase($db,$kind);
                $id=(string)self::scalar($db,'SELECT CONNECTION_ID()');
                if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql' || !preg_match('/^[1-9][0-9]*$/D',$id))
                    throw SifException::unavailable('Invalid PRE cancellation session');
                $sessions[]=$id;
            }
        } else $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $server=self::scalar($sif,'SELECT @@server_uuid');
        if (!is_string($server) || $server==='' || self::scalar($web,'SELECT @@server_uuid')!==$server
            || $sessions[0]===$sessions[1])
            throw SifException::unavailable('CUR010 projection sessions not on the same server');
        return [$sessions,$server];
    }

    /**
     * Caller owns its transactions and existing payment/enrollment locks.
     * Hold all edition locks first, checkpoint their ownership and exact
     * membership immediately before and after the original commit.
     */
    public static function run(PDO $sif,PDO $web,array $ids,callable $project,bool $allowCancelled=true): array
    {
        if (!self::requested()) return $project(static function():void {});
        ManualLinkedRuntime::assertCoherentFence();
        if ($sif===$web || $sif->inTransaction() || $web->inTransaction()
            || !array_is_list($ids) || $ids===[] || count($ids)>2000)
            throw SifException::conflict('CUR010 invalid projection scope');
        $unique=[];
        foreach ($ids as $id) {
            if (!is_int($id) || $id<1 || $id>2147483647 || isset($unique[$id]))
                throw SifException::conflict('CUR010 invalid projection scope');
            $unique[$id]=true;
        }
        sort($ids,SORT_NUMERIC);
        $pair=self::pair($sif,$web);
        $original=self::scope($web,$ids);
        if (!$allowCancelled && in_array('0',array_column($original,'state'),true))
            throw SifException::conflict('CUR010 cancelled edition');
        $editions=array_values(array_unique(array_column($original,'edition')));
        return CourseCancellationIngressFence::withProjectionEditions($sif,$editions,
            static function()use($sif,$web,$ids,$pair,$original,$editions,$project):array {
                $checkpoint=static function()use($sif,$web,$ids,$pair,$original,$editions):void {
                    if (!ManualLinkedRuntime::fenceEnabled() || self::pair($sif,$web)!==$pair)
                        throw SifException::unavailable('CUR010 projection session changed; recover original receipt');
                    foreach ($editions as $edition) {
                        $name=Roots::editionLock($edition);
                        foreach ([$sif,$web] as $db) {
                            if ((string)self::scalar($db,'SELECT IS_USED_LOCK(?)',[$name])!==$pair[0][0])
                                throw SifException::conflict('CUR010 projection edition lease lost; recover original receipt');
                        }
                    }
                    if (self::scope($web,$ids)!==$original)
                        throw SifException::conflict('CUR010 projection member scope changed; recover original receipt');
                };
                $checkpoint();
                try {
                    $result=$project($checkpoint);
                    if ($sif->inTransaction() || $web->inTransaction())
                        throw SifException::unavailable('CUR010 projection transaction not closed');
                    $checkpoint();
                    return $result;
                } finally {
                    // Native owners normally close their transactions themselves.
                    // An open transaction must never outlive our edition lease.
                    foreach ([$web,$sif] as $db) {
                        if ($db->inTransaction() && (!$db->rollBack() || $db->inTransaction()))
                            throw SifException::unavailable('CUR010 projection rollback uncertain; discard sessions');
                    }
                }
            },
            static fn():bool=>!$sif->inTransaction() && !$web->inTransaction() && self::pair($sif,$web)===$pair,$web);
    }
}
