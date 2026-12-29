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
            $before=self::snapshot($sif,$web,$scope);
            if ($before===null) return false;
            $qualification=Cur010PhpAdmissionReadiness::diagnostic($web,false,true);
            if ($qualification!=='QUALIFIED') {
                error_log('SIF_FAC044_PROJECTION_COVERAGE qualification='.$qualification);
                return false;
            }
            return self::snapshot($sif,$web,$scope)===$before;
        };
    }

    /** Exact physical DEV sessions and member/IDPAG identity under the
     * existing CURS, UC014 and WEB cancellation mutexes. This is runtime
     * readiness, NOT evidence that independent writers cooperate. */
    public static function runtimeScope(PDO $sif,PDO $web,array $scope):bool
    {return self::snapshot($sif,$web,$scope)!==null;}

    /** Exact current identity and all siblings by IDPAG. The LEFT JOIN is
     * deliberate: an extra member without a parent must not disappear from
     * the census. No new locks or writes; the existing fence owns the mutexes.
     * Return a bounded snapshot so the coverage callback can recheck it. */
    private static function snapshot(PDO $sif,PDO $web,array $scope):?array
    {
        if (!ManualLinkedRuntime::fenceEnabled() || $sif===$web) return null;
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
                if (isset($expected[$member]) && $expected[$member]!==$item) return null;
                $expected[$member]=$item;
            }
        }
        ksort($expected,SORT_NUMERIC);
        if (array_keys($expected)!==$ids) return null;
        $payments=array_values(array_unique(array_column($expected,'idpag')));
        sort($payments,SORT_NUMERIC);
        $q=$web->prepare("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('curs','inscripcions') ORDER BY TABLE_NAME");
        if (!$q || !$q->execute()
            || $q->fetchAll(PDO::FETCH_ASSOC)!==[
                ['TABLE_NAME'=>'curs','ENGINE'=>'InnoDB'],
                ['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB']]) return null;
        // Bound the returned census (including duplicate joined editions).
        // MAX_EXECUTION_TIME bounds the optional legacy no-IDPAG-index path.
        $q=$web->prepare('SELECT /*+ MAX_EXECUTION_TIME(2000) */ i.ID,i.IDPAG,i.`ANY`,i.MES,i.CURS,
                c.`ANY` AS edition_year,c.MES AS edition_month,c.CURS AS edition_course
            FROM inscripcions i LEFT JOIN curs c
                ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS
            WHERE i.IDPAG IN ('.implode(',',array_fill(0,count($payments),'?')).')
            ORDER BY i.ID LIMIT '.(count($ids)+1));
        if (!$q || !$q->execute($payments)) return null;
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==count($ids)) return null;
        $identities=[];
        foreach ($rows as $offset=>$row) {
            $id=$ids[$offset];
            if ((string)($row['ID']??'')!==(string)$id
                || (string)($row['IDPAG']??'')!==(string)$expected[$id]['idpag']) return null;
            $actual=self::edition($row['ANY']??null,$row['MES']??null,$row['CURS']??null);
            $parent=self::edition($row['edition_year']??null,$row['edition_month']??null,$row['edition_course']??null);
            $edition=$expected[$id]['edition'];
            if ($actual===null||$parent!==$actual||($edition!==null&&$actual!==$edition)) return null;
            $identities[$id]=['idpag'=>$expected[$id]['idpag'],'edition'=>$actual];
            // Recovery may return after its borrowed CURS locks are released.
            if ((!isset($scope['schema']) || $tx[0] || $tx[1])
                && !self::owns($sif,TransitionalProjectionIngress::lockName($id),$pair[0][0])) return null;
            if (!self::owns($sif,'sif:uc014:course:'.$id,$pair[0][0])
                || !self::owns($web,'intra-cancel-2008:'.$id,$pair[0][1])) return null;
        }
        if ($tx!==[$sif->inTransaction(),$web->inTransaction()]
            || $pair!==Cur010ProjectionScope::pair($sif,$web) || !ManualLinkedRuntime::fenceEnabled()) return null;
        return ['pair'=>$pair,'transactions'=>$tx,'members'=>$identities];
    }

    private static function edition(mixed $year,mixed $month,mixed $course):?string
    {
        if ((!is_int($year)&&!is_string($year))||(!is_int($month)&&!is_string($month))||!is_string($course)
            ||preg_match('/^[0-9]{4}$/D',(string)$year)!==1
            ||preg_match('/^(?:0?[1-9]|1[0-2])$/D',(string)$month)!==1
            ||preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$course)!==1) return null;
        return sprintf('%s:%02d:%s',$year,(int)$month,$course);
    }

    private static function owns(PDO $db,string $name,string $session):bool
    {
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');
        if (!$q || !$q->execute([$name])) return false;
        $rows=$q->fetchAll(PDO::FETCH_COLUMN);
        return count($rows)===1 && (string)$rows[0]===$session;
    }
}
