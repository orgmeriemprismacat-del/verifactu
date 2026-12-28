<?php
declare(strict_types=1);

/**
 * Cooperative CUR010 lease for PDO WEB writers. The connection that writes
 * owns the named lock until commit/rollback. No new runtime switch or account.
 * Mirrored verbatim into PAY; never load another application's private root.
 */
final class Cur010PdoEditionLease
{
    private function __construct(private PDO $db, private string $edition,
        private string $name, private ?int $enrollment, private string $session,
        private bool $borrowed) {}

    public static function requested(): bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1';
    }

    private static function rows(PDO $db,string $sql,array $args=[]): array
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function scalar(PDO $db,string $sql,array $args=[]): mixed
    {
        $rows=self::rows($db,$sql,$args);
        if (count($rows)!==1 || count($rows[0])!==1) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        return array_values($rows[0])[0];
    }

    public static function edition(array $row): string
    {
        $year=(string)($row['ANY']??'');$month=(string)($row['MES']??'');$course=(string)($row['CURS']??'');
        if (!preg_match('/^20[0-9]{2}$/D',$year)||!preg_match('/^(0?[1-9]|1[0-2])$/D',$month)
            ||!preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$course)) throw new DomainException('CUR010_EDITION',409);
        return sprintf('%s:%02d:%s',$year,(int)$month,$course);
    }

    public static function leaseName(string $edition): string
    {
        if (!preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition))
            throw new DomainException('CUR010_EDITION',409);
        return 'cur010:'.substr(hash('sha256','edition:'.$edition),0,56);
    }

    private static function parent(PDO $db,string $edition,bool $locked): array
    {
        $rows=self::rows($db,'SELECT `ANY`,MES,CURS,ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=?'
            .($locked?' FOR SHARE':''),explode(':',$edition,3));
        if (count($rows)!==1) throw new DomainException('CUR010_EDITION',409);
        return $rows[0];
    }

    private static function enrolled(PDO $db,int $id,bool $locked): string
    {
        $rows=self::rows($db,'SELECT `ANY`,MES,CURS FROM inscripcions WHERE ID=?'
            .($locked?' FOR SHARE':''),[$id]);
        if (count($rows)!==1) throw new DomainException('CUR010_EDITION',409);
        return self::edition($rows[0]);
    }

    private static function authority(PDO $db): void
    {
        if ($db->inTransaction() || self::scalar($db,'SELECT DATABASE()')!=='web_dev'
            || $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
            throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
    }

    public static function forEnrollment(PDO $db,int $id): ?self
    {
        if (!self::requested()) return null;
        self::authority($db);
        return self::acquire($db,self::enrolled($db,$id,false),$id);
    }

    public static function forEdition(PDO $db,array $identity): ?self
    {
        if (!self::requested()) return null;
        self::authority($db);
        return self::acquire($db,self::edition($identity),null);
    }

    private static function acquire(PDO $db,string $candidate,?int $id): self
    {
        // Use the canonical spelling from the actual parent, never POST casing.
        $edition=self::edition(self::parent($db,$candidate,false));
        $name=self::leaseName($edition);
        $session=(string)self::scalar($db,'SELECT CONNECTION_ID()');
        if (!preg_match('/^[1-9][0-9]*$/D',$session)) throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        $owner=self::scalar($db,'SELECT IS_USED_LOCK(?)',[$name]);
        if ($owner!==null) {
            if ((string)$owner!==$session) throw new DomainException('CUR010_EDITION_BUSY',409);
            // Nested owner already holds the lease; never release its lock.
            return new self($db,$edition,$name,$id,$session,true);
        }
        try {
            $got=self::scalar($db,'SELECT GET_LOCK(?,0)',[$name]);
            if (in_array($got,[0,'0'],true)) throw new DomainException('CUR010_EDITION_BUSY',409);
            if ((string)$got!=='1' || (string)self::scalar($db,'SELECT IS_USED_LOCK(?)',[$name])!==$session)
                throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        } catch (DomainException $busy) { throw $busy; }
        catch (Throwable $e) {
            // Acquisition may have succeeded despite a lost reply. Only release
            // if the exact original session demonstrably holds the new lock.
            if ((string)self::scalar($db,'SELECT CONNECTION_ID()')!==$session)
                throw new RuntimeException('CUR010_WEB_LEASE_RELEASE_UNCERTAIN',409,$e);
            if ((string)self::scalar($db,'SELECT IS_USED_LOCK(?)',[$name])===$session
                && (string)self::scalar($db,'SELECT RELEASE_LOCK(?)',[$name])!=='1')
                throw new RuntimeException('CUR010_WEB_LEASE_RELEASE_UNCERTAIN',409,$e);
            throw $e;
        }
        return new self($db,$edition,$name,$id,$session,false);
    }

    public function assertClear(): void
    {
        if (!$this->db->inTransaction()
            || (string)self::scalar($this->db,'SELECT CONNECTION_ID()')!==$this->session
            || (string)self::scalar($this->db,'SELECT IS_USED_LOCK(?)',[$this->name])!==$this->session)
            throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        $parent=self::parent($this->db,$this->edition,true);
        if (self::edition($parent)!==$this->edition || (string)$parent['ESTAT']==='0')
            throw new DomainException('CUR010_EDITION_EXCLUDED',409);
        if ($this->enrollment!==null) {
            $actual=self::enrolled($this->db,$this->enrollment,true);
            if (self::edition(self::parent($this->db,$actual,true))!==$this->edition)
                throw new DomainException('CUR010_EDITION_CHANGED',409);
        }
        if ((string)self::scalar($this->db,"SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curs' AND COLUMN_NAME='CUR010_ADMISSION_REQUEST'")!=='0')
            throw new RuntimeException('CUR010_ADMISSION_UNQUALIFIED',503);
        // Before migration, tolerate proven absence only (as UC107 does).
        if ((string)self::scalar($this->db,"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_cur010_edition_admission'")==='0') {
            try {
                self::rows($this->db,'SELECT REQUEST_ID FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE',explode(':',$this->edition,3));
            } catch (PDOException $e) {
                if ((int)($e->errorInfo[1]??0)===1146) return;
                throw $e;
            }
            throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        }
        if (self::rows($this->db,'SELECT REQUEST_ID FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE',explode(':',$this->edition,3))!==[])
            throw new DomainException('CUR010_EDITION_EXCLUDED',409);
    }

    public function release(): void
    {
        // Do not relinquish a lock while an uncertain transaction is open.
        if ($this->db->inTransaction()
            || (string)self::scalar($this->db,'SELECT CONNECTION_ID()')!==$this->session
            || (string)self::scalar($this->db,'SELECT IS_USED_LOCK(?)',[$this->name])!==$this->session)
            throw new RuntimeException('CUR010_WEB_LEASE_RELEASE_UNCERTAIN',409);
        if (!$this->borrowed && ((string)self::scalar($this->db,'SELECT RELEASE_LOCK(?)',[$this->name])!=='1'
            || (string)self::scalar($this->db,'SELECT IS_USED_LOCK(?)',[$this->name])===$this->session))
            throw new RuntimeException('CUR010_WEB_LEASE_RELEASE_UNCERTAIN',409);
    }
}
