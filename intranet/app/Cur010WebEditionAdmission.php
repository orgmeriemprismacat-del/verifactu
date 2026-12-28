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
