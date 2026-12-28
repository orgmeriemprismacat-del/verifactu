<?php
declare(strict_types=1);

/** WEB transaction boundary shared by native PHP writers and CUR010.
 * The actual curs parent is the serialization point, not the optional marker
 * row. A writer must keep the same transaction through its durable write.
 * This only protects participating callers; raw SQL is not qualified here. */
final class Cur010WebEditionAdmission
{
    private static function q(PDO $web,string $sql,array $args):array
    {
        $q=$web->prepare($sql);
        if (!$q||!$q->execute($args)) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Read the exact parent and auxiliary row. Exclusive claim/release and
     * shared native writes use the same parent-first locking order. */
    public static function marker(PDO $web,string $edition,?string $lock=null):?string
    {
        if (!preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition)
            || !in_array($lock,[null,'SHARE','UPDATE'],true)
            || ($lock!==null&&!$web->inTransaction()))
            throw new DomainException('CUR010_ADMISSION',409);
        $args=explode(':',$edition,3);
        $suffix=$lock===null?'':' FOR '.$lock;
        $parents=self::q($web,'SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=?'.$suffix,$args);
        if (count($parents)!==1) throw new DomainException('CUR010_ADMISSION',409);
        $rows=self::q($web,'SELECT REQUEST_ID FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=?'.$suffix,$args);
        if (count($rows)>1||($rows!==[]&&(!is_string($rows[0])||!preg_match('/^[a-f0-9]{32}$/D',$rows[0]))))
            throw new DomainException('CUR010_ADMISSION',409);
        return $rows[0]??null;
    }

    /** Existing DEV fence only; no new flag. Read from the actual row, not
     * request parameters. A malformed or unqualified edition cannot be
     * treated as a clear marker. */
    public static function requested():bool
    {return getenv('SIF_ENV')==='development'&&getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1';}

    public static function editionForRow(array $row):string
    {
        $year=(string)($row['ANY']??'');$month=(string)($row['MES']??'');$course=(string)($row['CURS']??'');
        if (!preg_match('/^20[0-9]{2}$/D',$year)||!preg_match('/^(0?[1-9]|1[0-2])$/D',$month)||!preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$course))
            throw new DomainException('CUR010_EDITION',409);
        return sprintf('%s:%02d:%s',$year,(int)$month,$course);
    }

    public static function leaseName(string $edition):string
    {
        if (!preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition)) throw new DomainException('CUR010_EDITION',409);
        return 'cur010:'.substr(hash('sha256','edition:'.$edition),0,56);
    }

    /** Acquire before opening a row transaction. The caller must release
     * only after its transaction has committed or rolled back. */
    public static function acquireEnrollmentEdition(PDO $web,int $id):?string
    {
        if (!self::requested()) return null;
        if ($web->inTransaction()||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        $q=$web->prepare('SELECT `ANY`,MES,CURS FROM inscripcions WHERE ID=?');
        if (!$q||!$q->execute([$id])) throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new DomainException('CUR010_EDITION',409);
        $edition=self::editionForRow($rows[0]);
        $name=self::leaseName($edition);
        if ((string)(self::q($web,'SELECT GET_LOCK(?,0)',[$name])[0]??'')!=='1')
            throw new DomainException('CUR010_EDITION_BUSY',409);
        return $name;
    }

    public static function assertEnrollmentWrite(PDO $web,array $row,?string $name):void
    {
        if (!self::requested()) return;
        $edition=self::editionForRow($row);
        if ($name!==self::leaseName($edition)
            || (string)(self::q($web,'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',[$name])[0]??'')!=='1')
            throw new DomainException('CUR010_EDITION_BUSY',409);
        self::assertClearForWrite($web,$edition);
    }

    /** The root itself is excluded by exactly our request; other editions
     * of the commercial family must be clear even without a SIF ledger root.
     * Caller owns every edition's named lock for the entire operation. */
    public static function assertCommercialMarkers(PDO $web,array $editions,string $root,string $request,?string $lock=null):void
    {
        if (!array_is_list($editions)||!in_array($root,$editions,true)||!preg_match('/^[a-f0-9]{32}$/D',$request))
            throw new DomainException('CUR010_COMMERCIAL_LEASE',409);
        $editions=array_unique($editions);sort($editions,SORT_STRING);
        foreach ($editions as $edition) {
            if (!is_string($edition)||self::marker($web,$edition,$lock)!==($edition===$root?$request:null))
                throw new DomainException('CUR010_ADMISSION_BUSY',409);
        }
    }

    public static function assertClearForWrite(PDO $web,string $edition):void
    {
        if (!$web->inTransaction()||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        if ((string)$web->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curs' AND COLUMN_NAME='CUR010_ADMISSION_REQUEST'")->fetchColumn()!=='0')
            throw new RuntimeException('CUR010_ADMISSION_UNQUALIFIED',503);
        if (self::marker($web,$edition,'SHARE')!==null)
            throw new DomainException('CUR010_EDITION_EXCLUDED',409);
    }
}
