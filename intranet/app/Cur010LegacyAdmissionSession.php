<?php
declare(strict_types=1);
require_once __DIR__.'/Cur010WebEditionAdmission.php';

/** The legacy mysqli boundary borrows the exact CUR010 edition mutex for
 * the lifetime of the existing non-persistent WEB session. No COMMIT or
 * rollback here: the legacy caller still owns its transaction. */
final class Cur010LegacyAdmissionSession
{
    public static function requested():bool
    {return Cur010WebEditionAdmission::requested();}

    private static function rows(mysqli $db,string $sql,string $types='',array $args=[]):array
    {
        $q=$db->prepare($sql);
        if (!$q) throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
        try {
            if ($types!==''&&!$q->bind_param($types,...$args)) throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
            if (!$q->execute()||!$q->store_result()) throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
            $n=$q->field_count;$values=array_fill(0,$n,null);$refs=[];
            foreach ($values as $i=>$_) $refs[$i]=&$values[$i];
            if (!$q->bind_result(...$refs)) throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
            $out=[];
            while (($ok=$q->fetch())===true) {
                $out[]=array_map(static fn($v)=>$v,$values);
                if (count($out)>2) throw new DomainException('CUR010_LEGACY_SCOPE_AMBIGUOUS',409);
            }
            if ($ok===false) throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
            return $out;
        } finally {$q->close();}
    }

    private static function scalar(mysqli $db,string $sql,string $types='',array $args=[]):mixed
    {
        $rows=self::rows($db,$sql,$types,$args);
        if (count($rows)!==1||count($rows[0])!==1) throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
        return $rows[0][0];
    }

    private static function authority(mysqli $db):void
    {
        if (self::scalar($db,'SELECT DATABASE()')!=='web_dev'
            || (string)self::scalar($db,'SELECT CONNECTION_ID()')!==(string)$db->thread_id)
            throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
        if ((string)self::scalar($db,"SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curs' AND COLUMN_NAME='CUR010_ADMISSION_REQUEST'")!=='0')
            throw new RuntimeException('CUR010_ADMISSION_UNQUALIFIED',503);
    }

    /** Reuse already held lock without incrementing MySQL reference count.
     * NOWAIT avoids inversion when a legacy transaction has row locks. */
    private static function acquire(mysqli $db,string $edition):void
    {
        $name=Cur010WebEditionAdmission::leaseName($edition);
        $session=(string)$db->thread_id;
        $owned=self::scalar($db,'SELECT IS_USED_LOCK(?)','s',[$name]);
        if ($owned===null) {
            if ((string)self::scalar($db,'SELECT GET_LOCK(?,0)','s',[$name])!=='1')
                throw new DomainException('CUR010_EDITION_BUSY',409);
        } elseif ((string)$owned!==$session) throw new DomainException('CUR010_EDITION_BUSY',409);
        if ((string)self::scalar($db,'SELECT IS_USED_LOCK(?)','s',[$name])!==$session)
            throw new DomainException('CUR010_EDITION_BUSY',409);
    }

    private static function edition(array $row):string
    {return Cur010WebEditionAdmission::editionForRow(['ANY'=>$row[0]??null,'MES'=>$row[1]??null,'CURS'=>$row[2]??null]);}

    private static function parent(mysqli $db,string $edition):array
    {
        return self::rows($db,'SELECT `ANY`,MES,CURS FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE','sss',explode(':',$edition,3));
    }

    private static function clear(mysqli $db,string $edition):void
    {
        try {
            $r=self::rows($db,'SELECT REQUEST_ID FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE','sss',explode(':',$edition,3));
        } catch (mysqli_sql_exception $e) {
            // Before migration only: prove true absence, not missing permission.
            if ($e->getCode()!==1146||(string)self::scalar($db,"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_cur010_edition_admission'")!=='0') throw $e;
            return;
        }
        if ($r!==[]) throw new DomainException('CUR010_ADMISSION_BUSY',409);
    }

    public static function forCourseId(mysqli $db,mixed $id):void
    {
        if (!self::requested()) return;
        if (!is_string($id)||$id===''||strlen($id)>100) throw new DomainException('CUR010_LEGACY_SCOPE',409);
        self::authority($db);
        $sql='SELECT `ANY`,MES,CURS FROM curs WHERE ID_CURS=? FOR SHARE';
        $original=self::rows($db,$sql,'s',[$id]);
        if (count($original)!==1) throw new DomainException('CUR010_LEGACY_SCOPE',409);
        $edition=self::edition($original[0]);self::acquire($db,$edition);
        if (self::rows($db,$sql,'s',[$id])!==$original||self::parent($db,$edition)!==$original)
            throw new DomainException('CUR010_LEGACY_SCOPE_CHANGED',409);
        self::clear($db,$edition);
    }

    private static function forEnrollment(mysqli $db,mixed $id):void
    {
        if ((!is_int($id)&&!is_string($id)&&!is_float($id))||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)||(float)$id>2147483647)
            throw new DomainException('CUR010_LEGACY_SCOPE',409);
        self::authority($db);
        $sql='SELECT `ANY`,MES,CURS FROM inscripcions WHERE ID=? FOR SHARE';
        $original=self::rows($db,$sql,'i',[(int)$id]);
        if (count($original)!==1) throw new DomainException('CUR010_LEGACY_SCOPE',409);
        $parent=self::parent($db,self::edition($original[0]));
        if (count($parent)!==1) throw new DomainException('CUR010_LEGACY_SCOPE',409);
        $edition=self::edition($parent[0]);
        self::acquire($db,$edition);
        if (self::rows($db,$sql,'i',[(int)$id])!==$original||self::parent($db,$edition)!==$parent)
            throw new DomainException('CUR010_LEGACY_SCOPE_CHANGED',409);
        self::clear($db,$edition);
    }

    private static function forNewEdition(mysqli $db,array $params):void
    {
        self::authority($db);
        $edition=self::edition(array_slice($params,1,3));
        self::acquire($db,$edition);
        if (self::parent($db,$edition)!==[]) throw new DomainException('CUR010_LEGACY_SCOPE',409);
        self::clear($db,$edition);
    }

    public static function assertWrite(mysqli $db,array $policy,array $params):void
    {
        if (!self::requested()) throw new RuntimeException('CUR010_LEGACY_ADMISSION_UNAVAILABLE',503);
        if (count($params)!==$policy[2]||!array_is_list($params)) throw new DomainException('CUR010_LEGACY_SCOPE',409);
        match($policy[1]) {
            'COURSE_ID'=>self::forCourseId($db,$params[count($params)-1]),
            'ENROLLMENT_ID'=>self::forEnrollment($db,$params[count($params)-1]),
            'NEW_EDITION'=>self::forNewEdition($db,$params),
            default=>throw new DomainException('CUR010_LEGACY_REQUIRES_CANONICAL_OWNER',409),
        };
    }
}
