<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;

/** Coordinate the existing WEB finalizer and SIF lifecycle ledger. There is
 * no XA claim: PREPARE without ACK is UNKNOWN and never authorizes replay.
 * All methods are private-runtime composition only, not a public endpoint. */
final class CourseCancellationEditionCommit
{
    private const PREPARE='CUR010_EDITION_COMMIT_PREPARE';
    private const ACK='CUR010_EDITION_COMMIT_ACK';

    private static function root(PDO $sif,array $m,bool $lock=false):array
    {
        if (getenv('SIF_ENV')!=='development' || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev') throw new \DomainException('CUR010 edition commit DEV only');
        $q=$sif->prepare('SELECT * FROM edition_lifecycle_event WHERE UUID_EDITION_EVENT=? AND ACTION=?'.($lock?' FOR UPDATE':''));
        $q->execute([$m['event_uuid'],'CUR010_CANCEL_PREPARE']);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || EditionCancellationManifestRepository::decode($rows[0])['manifest']!==$m)
            throw new \DomainException('CUR010 edition commit root differs');
        return EditionCancellationManifestRepository::decode($rows[0]);
    }

    private function event(PDO $db,array $m,string $action):?array
    {
        $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE ACTION=? AND CORRELATION_ID=?');
        $q->execute([$action,$m['operation_id']]);$r=$q->fetchAll(PDO::FETCH_ASSOC);
        if($r===[])return null;
        if(count($r)!==1)throw new \DomainException('CUR010 ambiguous edition commit');
        $row=$r[0];$data=json_decode($row['METADATA_JSON'],true,64,JSON_THROW_ON_ERROR);
        $json=$data['proof_json']??'';$p=json_decode($json,true,64,JSON_THROW_ON_ERROR);
        $ack=$action===self::ACK;
        if (($p['event_uuid']??null)!==$m['event_uuid'] || ($p['manifest_digest']??null)!==$m['digest']
            || ($row['PRODUCT_EDITION']??null)!==$m['edition_id'] || ($row['PRODUCT_CODE']??null)!==$m['course_code']
            || ($row['PRODUCT_TYPE']??null)!=='CURS' || ($row['ACTOR_ID']??null)!==$m['actor']
            || ($row['STATUS_BEFORE']??null)!==$m['previous_state']
            || ($row['STATUS_AFTER']??null)!==($ack?'ANUL·LAT':$m['previous_state'])
            || ($row['RESULT']??null)!==($ack?'COMMITTED':'PREPARED')
            || ($row['SNAPSHOT_BEFORE_HASH']??null)!==$m['digest']
            || ($row['SNAPSHOT_AFTER_HASH']??null)!==hash('sha256',$json)
            || !NotificationOutboxStatusInspector::validUuid($row['UUID_EDITION_EVENT']??''))
            throw new \DomainException('CUR010 invalid edition receipt');
        return ['uuid'=>$row['UUID_EDITION_EVENT'],'proof'=>$p];
    }

    private static function snapshot(array $m,array $s):array
    {
        $expected=['edition_id'=>$m['edition_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'classroom_id'=>$s['classroom_id']??null,'state'=>'0','room_cuho'=>13,'legacy_cuho'=>13,
            'legacy_tutor'=>'0','legacy_udg'=>'','cancelled_children'=>array_column($m['children'],'enrollment_id')];
        if (!is_int($expected['classroom_id']) || $expected['classroom_id']<1 || $expected!==$s)
            throw new \DomainException('CUR010 final edition readback differs');
        return $expected;
    }

    public function facts(PDO $sif,array $m):array
    {
        self::root($sif,$m);
        $p=$this->event($sif,$m,self::PREPARE);$a=$this->event($sif,$m,self::ACK);
        if ($a!==null) {
            if ($p===null || ($a['proof']['prepare_uuid']??null)!==$p['uuid']
                || !is_array($a['proof']['web_snapshot']??null))
                throw new \DomainException('CUR010 edition ACK missing PREPARE');
            self::snapshot($m,$a['proof']['web_snapshot']);
            return ['edition_commit'=>'COMMITTED','edition_commit_ref'=>$a['uuid'],'web_snapshot'=>$a['proof']['web_snapshot']];
        }
        return ['edition_commit'=>$p===null?'NOT_STARTED':'UNKNOWN','edition_commit_ref'=>null]
            +($p===null?[]:['edition_prepare_ref'=>$p['uuid']]);
    }

    private static function ownsRootLocks(PDO $db,array $m):bool
    {
        foreach (['edition:'.$m['edition_id'],'request:'.$m['operation_id']] as $scope) {
            $q=$db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
            $q->execute(['cur010:'.substr(hash('sha256',$scope),0,56)]);
            if ((string)$q->fetchColumn()!=='1') return false;
        }
        return true;
    }

    private function append(PDO $db,array $m,string $action,array $proof,Closure $fence,?Closure $delegatedLocks=null):array
    {
        if ($db->inTransaction() || $fence()!==true || !($delegatedLocks===null?self::ownsRootLocks($db,$m):$delegatedLocks()===true) || !$db->beginTransaction()) throw new \DomainException('CUR010 edition commit fence unavailable');
        try {
            $root=self::root($db,$m,true);
            if ($action===self::PREPARE) {
                $roots=new EditionCancellationManifestRepository();
                foreach ($root['baixa_requests'] as $id=>$request) {
                    $child=$roots->child($db,$m['event_uuid'],$m['edition_id'],$id,$m['actor']);
                    if ($roots->childAck($db,$child)===null) throw new \DomainException('CUR010 edition child ACK missing');
                }
            }
            if ($this->event($db,$m,$action)!==null) throw new \DomainException('CUR010 existing edition receipt');
            $uuid=(new UuidGenerator())->generate();$json=json_encode($proof,JSON_THROW_ON_ERROR);$ack=$action===self::ACK;
            $db->prepare('INSERT INTO edition_lifecycle_event
              (UUID_EDITION_EVENT,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,ACTION,RESULT,STATUS_BEFORE,STATUS_AFTER,EFFECTIVE_AT,
               REASON_CODE,AFFECTED_OPERATION_COUNT,AFFECTED_RESERVATION_COUNT,ACTOR_ID,CORRELATION_ID,SNAPSHOT_BEFORE_HASH,SNAPSHOT_AFTER_HASH,METADATA_JSON,OCCURRED_AT)
              VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),?,?,0,?,?,?,?,?,UTC_TIMESTAMP())')
              ->execute([$uuid,'CURS',$m['course_code'],$m['edition_id'],$action,$ack?'COMMITTED':'PREPARED',$m['previous_state'],
                $ack?'ANUL·LAT':$m['previous_state'],'CUR010_COURSE_CANCELLED',0,$m['actor'],$m['operation_id'],$m['digest'],
                hash('sha256',$json),json_encode(['proof_json'=>$json],JSON_THROW_ON_ERROR)]);
            if ($fence()!==true || !($delegatedLocks===null?self::ownsRootLocks($db,$m):$delegatedLocks()===true) || !$db->commit()) throw new \RuntimeException('CUR010 edition receipt commit unknown');
        } catch (\Throwable $e) {if($db->inTransaction())$db->rollBack();throw $e;}
        $r=$this->event($db,$m,$action);
        if ($r===null || $r['uuid']!==$uuid || $r['proof']!==$proof || $fence()!==true)
            throw new \DomainException('CUR010 edition receipt not acknowledged');
        return $r;
    }


    /** HMAC caller owns the continuous edition/request locks and the WEB
     * writer. PAY records only the preparation/readback required by the
     * economic lifecycle journal; no academic writes run in PAY. */
    public function prepareExternal(PDO $sif,array $m,Closure $fence):array
    {
        if ($fence()!==true || $this->facts($sif,$m)['edition_commit']!=='NOT_STARTED')
            throw new \DomainException('CUR010 external commit already started');
        return $this->append($sif,$m,self::PREPARE,
            ['event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest']],$fence,$fence);
    }

    /** Record the exact committed WEB outcome; independently re-read it
     * on PAY's separate connection with the original root and PREPARE.
     * A recovered acknowledgement does not replay the WEB transaction. */
    public function acknowledgeExternal(PDO $sif,array $m,string $prepare,array $snapshot,Closure $fence,Closure $read):array
    {
        if ($fence()!==true || self::snapshot($m,$read())!==self::snapshot($m,$snapshot))
            throw new \DomainException('CUR010 external WEB snapshot differs');
        $attempt=$this->event($sif,$m,self::PREPARE);
        if ($attempt===null || $attempt['uuid']!==$prepare) throw new \DomainException('CUR010 preparation differs');
        $current=$this->facts($sif,$m);
        if ($current['edition_commit']==='COMMITTED') {
            if ($current['web_snapshot']!==$snapshot) throw new \DomainException('CUR010 existing commit differs');
            return $current;
        }
        $this->append($sif,$m,self::ACK,['event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'prepare_uuid'=>$prepare,'web_snapshot'=>$snapshot],$fence,$fence);
        return $this->facts($sif,$m);
    }

    /** Apply exactly the existing academic writer, under continuous private
     * fence and the actual WEB transaction. No recovery by assuming target.
     * $stage calls the existing academic finalizer, $read its verified snapshot.
     * A confirmed rollback or uncertain commit leaves PREPARE for reconciliation. */
    public function run(PDO $sif,PDO $web,array $m,Closure $fence,Closure $stage,Closure $read):array
    {
        if ($sif->inTransaction() || $web->inTransaction() || $fence()!==true || !self::ownsRootLocks($sif,$m)
            || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \DomainException('CUR010 edition commit fence unavailable');
        $current=$this->facts($sif,$m);
        if ($current['edition_commit']==='COMMITTED') {
            if (self::snapshot($m,$read($web,$m))!==$current['web_snapshot']) throw new \DomainException('CUR010 final edition changed');
            return $current;
        }
        if ($current['edition_commit']!=='NOT_STARTED') return $current;
        $binding=['event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest']];
        $attempt=$this->append($sif,$m,self::PREPARE,$binding,$fence);
        if ($fence()!==true || !$web->beginTransaction()) throw new \RuntimeException('CUR010 WEB BEGIN unknown');
        try {
            $stage($web,$m);
            if (!$web->inTransaction() || $fence()!==true) throw new \DomainException('CUR010 WEB commit fence unavailable');
            $staged=self::snapshot($m,$read($web,$m));
            if (!$web->commit()) throw new \RuntimeException('CUR010 WEB COMMIT unknown');
        } catch (\Throwable $e) {if($web->inTransaction())$web->rollBack();throw $e;}
        if ($fence()!==true || self::snapshot($m,$read($web,$m))!==$staged)
            throw new \DomainException('CUR010 WEB postcommit differs');
        $proof=$binding+['prepare_uuid'=>$attempt['uuid'],'web_snapshot'=>$staged];
        try {
            $this->append($sif,$m,self::ACK,$proof,$fence);
        } catch (\Throwable $failure) {
            // Only this invocation observed a successful WEB COMMIT. While
            // the original lease/session still holds both locks, resolve a
            // lost SIF ACK response, or append the missing ACK once. Never
            // repeat the WEB writer and never infer a commit in a new run.
            if ($sif->inTransaction() || $web->inTransaction() || $fence()!==true
                || !self::ownsRootLocks($sif,$m)
                || self::snapshot($m,$read($web,$m))!==$staged) throw $failure;
            $actual=$this->facts($sif,$m);
            $persisted=$this->event($sif,$m,self::PREPARE);
            if ($persisted!==$attempt) throw $failure;
            if ($actual['edition_commit']==='COMMITTED') {
                if ($actual['web_snapshot']!==$staged) throw $failure;
                return $actual;
            }
            if ($actual['edition_commit']!=='UNKNOWN') throw $failure;
            $this->append($sif,$m,self::ACK,$proof,$fence);
        }
        return $this->facts($sif,$m);
    }
}
