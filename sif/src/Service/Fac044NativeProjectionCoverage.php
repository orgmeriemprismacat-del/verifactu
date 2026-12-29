<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Native fixed private-config adapter. The shared fence owns the mutexes;
 * this callback only proves the live scope and deployment qualification.
 * It never opens a connection, acquires a lock, or changes a transaction.
 */
final class Fac044NativeProjectionCoverage
{
    public static function callback(): \Closure
    {
        return static function(PDO $sif,PDO $web,array $scope):bool {
            if (!self::runtimeScope($sif,$web,$scope)) return false;
            $qualification=Cur010PhpAdmissionReadiness::diagnostic($web,false,true);
            if ($qualification!=='QUALIFIED') {
                error_log('SIF_FAC044_PROJECTION_COVERAGE qualification='.$qualification);
                return false;
            }
            return self::runtimeScope($sif,$web,$scope);
        };
    }

    /** Exact physical DEV sessions and member/IDPAG identity under the
     * existing CURS, UC014 and WEB cancellation mutexes. This is runtime
     * readiness, NOT evidence that independent writers cooperate. */
    public static function runtimeScope(PDO $sif,PDO $web,array $scope):bool
    {
        if (!ManualLinkedRuntime::fenceEnabled() || $sif===$web) return false;
        $pair=Cur010ProjectionScope::pair($sif,$web);
        $tx=[$sif->inTransaction(),$web->inTransaction()];
        $ids=SharedTransitionalProjectionFence::enrollmentIds($scope);
        $expected=[];
        foreach (isset($scope['schema'])?$scope['rows']:$scope as $key=>$row) {
            $id=$row['enrollment_id']??$key;
            $members=isset($row['shared_family'])
                ?RefundRegistrationSharedFamily::normalize($row['shared_family'],$id)['members']
                :[$id=>null];
            foreach ($members as $member=>$edition) {
                $item=['idpag'=>$row['idpag'],'edition'=>$edition];
                if (isset($expected[$member]) && $expected[$member]!==$item) return false;
                $expected[$member]=$item;
            }
        }
        ksort($expected,SORT_NUMERIC);
        if (array_keys($expected)!==$ids) return false;
        $q=$web->prepare("SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'");
        if (!$q || !$q->execute() || $q->fetchAll(PDO::FETCH_COLUMN)!==['InnoDB']) return false;
        $q=$web->prepare('SELECT ID,IDPAG,`ANY`,MES,CURS FROM inscripcions WHERE ID IN ('
            .implode(',',array_fill(0,count($ids),'?')).') ORDER BY ID');
        if (!$q || !$q->execute($ids)) return false;
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==count($ids)) return false;
        foreach ($rows as $offset=>$row) {
            $id=$ids[$offset];
            if ((string)($row['ID']??'')!==(string)$id
                || (string)($row['IDPAG']??'')!==(string)$expected[$id]['idpag']) return false;
            $edition=$expected[$id]['edition'];
            if ($edition!==null && (!preg_match('/^[0-9]{4}$/D',(string)$row['ANY'])
                || !preg_match('/^(?:0?[1-9]|1[0-2])$/D',(string)$row['MES'])
                || sprintf('%s:%02d:%s',$row['ANY'],(int)$row['MES'],$row['CURS'])!==$edition)) return false;
            // Recovery may return after its borrowed CURS locks are released.
            if ((!isset($scope['schema']) || $tx[0] || $tx[1])
                && !self::owns($sif,TransitionalProjectionIngress::lockName($id),$pair[0][0])) return false;
            if (!self::owns($sif,'sif:uc014:course:'.$id,$pair[0][0])
                || !self::owns($web,'intra-cancel-2008:'.$id,$pair[0][1])) return false;
        }
        return $tx===[$sif->inTransaction(),$web->inTransaction()]
            && $pair===Cur010ProjectionScope::pair($sif,$web) && ManualLinkedRuntime::fenceEnabled();
    }

    private static function owns(PDO $db,string $name,string $session):bool
    {
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');
        if (!$q || !$q->execute([$name])) return false;
        $rows=$q->fetchAll(PDO::FETCH_COLUMN);
        return count($rows)===1 && (string)$rows[0]===$session;
    }
}
