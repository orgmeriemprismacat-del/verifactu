<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * WEB half of the existing cross-channel enrollment exclusion.
 * No new lock namespace: cancellation/change and callback use
 * intra-cancel-2008:<ID>. Always NOWAIT, after SIF.CURS, before WEB rows.
 * A callback already owning this exact WEB session may lend its lock;
 * the inner projector must not increment its reentrant count or release it.
 */
final class CrossChannelEnrollmentLease
{
    private array $owned=[];
    private array $borrowed=[];
    private string $session;
    private bool $closed=false;
    private array $ids=[];
    private ?array $stagedPair=null;

    private function __construct(private PDO $web)
    {
        $this->session=$this->identity();
    }

    public static function names(array $ids):array
    {
        if (!array_is_list($ids)||$ids===[]||count($ids)>2000)
            throw new \DomainException('Invalid cross-channel enrollment scope');
        $names=[];
        foreach($ids as $id) {
            if(!is_int($id)||$id<1||$id>2147483647||isset($names[$id]))
                throw new \DomainException('Ambiguous cross-channel enrollment scope');
            $names[$id]='intra-cancel-2008:'.$id;
        }
        ksort($names,SORT_NUMERIC);
        return array_values($names);
    }

    public static function acquire(PDO $web,array $ids,?array $stagedPair=null):self
    {
        if($web->inTransaction())throw SifException::conflict('WEB lease requires a fresh session');
        $names=self::names($ids);
        $lease=new self($web);
        $lease->ids=$ids;
        if ($stagedPair!==null && (count($ids)!==2 || $stagedPair!==$ids))
            throw new \DomainException('Exact staged course-change pair required');
        $lease->stagedPair=$stagedPair;
        try {
            foreach($names as $name) {
                $lease->assertIdentity();
                $owner=$lease->owner($name);
                if($owner===$lease->session){$lease->borrowed[]=$name;continue;}
                if($owner!==null)throw SifException::conflict('Enrollment lifecycle busy; retry original operation');
                // Track even an uncertain acquisition answer. Never retry
                // GET_LOCK on that session: it might increment a held lock.
                $lease->owned[$name]=false;
                $got=$lease->value('SELECT GET_LOCK(?,0)',[$name]);
                if(in_array($got,[0,'0'],true)){
                    unset($lease->owned[$name]);
                    throw SifException::conflict('Enrollment lifecycle busy; retry original operation');
                }
                if(!in_array($got,[1,'1'],true)||$lease->owner($name)!==$lease->session)
                    throw new \RuntimeException('WEB lease acquisition uncertain');
                $lease->owned[$name]=true;
            }
            $lease->checkpoint();
            return $lease;
        }catch(\Throwable $e){
            try{$lease->release();}catch(\Throwable $cleanup){
                throw new \RuntimeException('WEB lease cleanup uncertain; discard session',0,$cleanup);
            }
            throw $e;
        }
    }

    public function checkpoint():void
    {
        $this->assertIdentity();
        foreach(array_merge(array_keys($this->owned),$this->borrowed) as $name)
            if($this->owner($name)!==$this->session)
                throw new \RuntimeException('WEB lifecycle lease lost; reconcile original operation');
        if (getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()) {
            $marks=implode(',',array_fill(0,count($this->ids),'?'));
            // The named lifecycle locks above already protect every target.
            // In autocommit FOR SHARE protects nothing beyond this SELECT and
            // on older MySQL requires a write privilege on this read-only table.
            // Preserve the locking read for an actual WEB writer transaction.
            try {
            $q=$this->web->prepare("SELECT source_id,target_id,phase FROM intra_course_change_2007
                WHERE (target_id IN ($marks) AND phase IN ('PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'))
                OR ((source_id IN ($marks) OR target_id IN ($marks)) AND phase IN ('MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'))"
                .($this->web->inTransaction()?' FOR SHARE':''));
            if (!$q||!$q->execute(array_merge($this->ids,$this->ids,$this->ids)))
                throw new \RuntimeException('WEB course-change fence unavailable');
            self::assertStagedAdmission($q->fetchAll(PDO::FETCH_ASSOC),$this->stagedPair);
            } catch (\PDOException $error) {
                throw new SifException('UC004_SQL_WEB_LIFECYCLE_ADMISSION',503,$error);
            }
        }
    }

    /** Only the original staged pair's private owner may pass this fence;
     * callers must derive the pair from their locked native approval. */
    public static function assertStagedAdmission(array $rows,?array $pair):void
    {
        foreach($rows as $row){
            // A no-money academic transition is not a paid staged pair.
            // Neither enrollment may enter a participating financial or
            // cancellation writer before the independent notice ACK commits.
            // Invitation publication has its own signed, locked owner.
            if(in_array($row['phase']??null,['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'],true))
                throw SifException::conflict('Unpaid course change awaits verified completion');
            $source=(int)($row['source_id']??0);$target=(int)($row['target_id']??0);
            if($source<1||$target<1||$source===$target||$pair!==[$source,$target])
                throw SifException::conflict('Course-change destination awaits academic completion');
        }
    }

    /** Caller must close its own transaction before cleanup. Never release a
     * replacement connection's locks. Release all original owned locks even
     * if one disappeared; never release an outer callback's borrowed lock. */
    public function release():void
    {
        if($this->closed)return;
        if($this->web->inTransaction())throw new \RuntimeException('WEB transaction still active at lease cleanup');
        $this->assertIdentity();
        $failure=null;
        foreach(array_reverse($this->owned,true) as $name=>$confirmed){
            try{
                if($this->owner($name)===$this->session){
                    if(!in_array($this->value('SELECT RELEASE_LOCK(?)',[$name]),[1,'1'],true)
                        ||$this->owner($name)===$this->session)
                        throw new \RuntimeException('WEB lease release uncertain');
                }elseif($confirmed)throw new \RuntimeException('WEB lease owner lost');
            }catch(\Throwable $e){$failure??=$e;}
        }
        $this->closed=true;
        if($failure!==null)throw new \RuntimeException('WEB lease cleanup uncertain; discard session',0,$failure);
    }

    private function identity():string
    {
        if($this->web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            ||$this->web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||!in_array($this->web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            ||$this->value('SELECT DATABASE()')!==TransitionalBusinessRuntime::schema('web'))
            throw new \RuntimeException('Exact disposable WEB lifecycle session required');
        $id=$this->value('SELECT CONNECTION_ID()');
        if(!self::valid($id))throw new \RuntimeException('WEB connection identity unavailable');
        return (string)$id;
    }
    private function assertIdentity():void
    {
        if($this->closed||$this->identity()!==$this->session)
            throw new \RuntimeException('WEB lifecycle session changed');
    }
    private static function valid(mixed $v):bool
    {return (is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]*$/D',(string)$v)===1;}
    private function owner(string $name):?string
    {
        $v=$this->value('SELECT IS_USED_LOCK(?)',[$name]);
        if($v===null)return null;
        if(!self::valid($v))throw new \RuntimeException('WEB lease ownership unavailable');
        return (string)$v;
    }
    private function value(string $sql,array $args=[]):mixed
    {
        $q=$this->web->prepare($sql);
        if(!$q||!$q->execute($args))throw new \RuntimeException('WEB lease query failed');
        $v=$q->fetchColumn();
        if($v===false)throw new \RuntimeException('WEB lease response unavailable');
        return $v;
    }
}

