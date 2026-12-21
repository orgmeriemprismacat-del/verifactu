<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Closure;
use PDO;
use Prisma\Sif\Domain\UuidGenerator;

/**
 * CUR010 root in the existing edition_lifecycle_event ledger.
 * PREPARED describes the frozen plan, NOT a committed academic cancellation.
 * The deployment owner must hold the continuous all-channel edition fence
 * before entry and through the callback. These SQL named locks serialize
 * root allocation only; they are not an enrollment/payment fence.
 */
final class EditionCancellationManifestRepository
{
    private const ACTION = 'CUR010_CANCEL_PREPARE';

    public static function childRequests(array $manifest): array
    {
        $digest=$manifest['digest']??null;
        $m=$manifest; unset($m['digest']);
        if (!is_string($digest) || !hash_equals(hash('sha256',json_encode($m,JSON_THROW_ON_ERROR)),$digest)
            || !is_string($m['operation_id']??null) || !preg_match('/^[a-f0-9]{32}$/D',$m['operation_id'])
            || !is_string($m['event_uuid']??null) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$m['event_uuid'])
            || !is_string($m['actor']??null) || trim($m['actor'])==='' || strlen($m['actor'])>100
            || !is_string($m['edition_id']??null)
            || !preg_match('/^(20[0-9]{2}):(0[1-9]|1[0-2]):([A-Za-z0-9_-]{1,50})$/D',$m['edition_id'],$parts)
            || ($m['year']??null)!==$parts[1] || ($m['month']??null)!==$parts[2] || ($m['course_code']??null)!==$parts[3]
            || !in_array($m['previous_state']??null,['ACTIU','PENDENT'],true)
            || ($m['target_state']??null)!=='ANUL·LAT' || ($m['reason']??null)!=='CURS ANUL·LAT'
            || !is_array($m['children']??null) || !array_is_list($m['children']))
            throw new \DomainException('CUR010 invalid durable manifest');
        $requests=[]; $last=0;
        foreach ($m['children'] as $c) {
            $id=$c['enrollment_id']??null;
            if (!is_array($c) || !is_int($id) || $id<=$last || ($c['original_state']??null)!=='0'
                || ($c['child_key']??null)!=='CUR010-'.hash('sha256',$m['operation_id'].':'.$id))
                throw new \DomainException('CUR010 invalid durable roster');
            $request='CANCEL-'.substr(hash('sha256','CUR010:UC006:'.$m['event_uuid'].':'.$c['child_key']),0,32);
            if (in_array($request,$requests,true)) throw new \DomainException('CUR010 child identity collision');
            $requests[$id]=$request; $last=$id;
        }
        return $requests;
    }

    /** Exact serialized bytes survive MySQL JSON object key normalization. */
    public static function metadata(array $manifest): string
    {
        return json_encode(['manifest_json'=>json_encode($manifest,JSON_THROW_ON_ERROR),
            'baixa_requests'=>self::childRequests($manifest)],JSON_THROW_ON_ERROR);
    }

    public static function decode(array $row): array
    {
        $data=json_decode((string)($row['METADATA_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $m=json_decode((string)($data['manifest_json']??''),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($m)) throw new \DomainException('CUR010 missing durable manifest');
        $requests=self::childRequests($m);
        $stored=$data['baixa_requests']??null;
        if (!is_array($stored) || count($stored)!==count($requests)) throw new \DomainException('CUR010 missing child requests');
        foreach ($requests as $id=>$request)
            if (($stored[$id]??null)!==$request) throw new \DomainException('CUR010 durable child request differs');
        if (($row['ACTION']??null)!==self::ACTION || ($row['RESULT']??null)!=='PREPARED'
            || ($row['PRODUCT_TYPE']??null)!=='CURS' || ($row['PRODUCT_CODE']??null)!==$m['course_code']
            || ($row['PRODUCT_EDITION']??null)!==$m['edition_id'] || ($row['UUID_EDITION_EVENT']??null)!==$m['event_uuid']
            || ($row['CORRELATION_ID']??null)!==$m['operation_id'] || ($row['ACTOR_ID']??null)!==$m['actor']
            || ($row['STATUS_BEFORE']??null)!==$m['previous_state'] || ($row['STATUS_AFTER']??null)!==$m['previous_state']
            || ($row['SNAPSHOT_AFTER_HASH']??null)!==$m['digest']
            || (string)($row['AFFECTED_OPERATION_COUNT']??'')!=='0'
            || !is_string($row['SNAPSHOT_BEFORE_HASH']??null) || !preg_match('/^[a-f0-9]{64}$/D',$row['SNAPSHOT_BEFORE_HASH']))
            throw new \DomainException('CUR010 durable lifecycle event differs');
        return ['manifest'=>$m,'baixa_requests'=>$requests,'fingerprint'=>$row['SNAPSHOT_BEFORE_HASH']];
    }

    /** $build(uuid) returns the trusted original preview fingerprint and
     * manifest, computed under the edition fence. Never called on recovery.
     * $assertFence(db,edition,request) must prove actual current lease.
     * $run(root) is invoked after durable commit, while allocation locks and
     * the external continuous fence remain held. No nested SIF transaction.
     */
    public function withRoot(PDO $db,string $request,string $edition,string $actor,string $previous,
        string $fingerprint,Closure $build,Closure $assertFence,Closure $run): array
    {
        if (getenv('SIF_ENV')!=='development' || $db->inTransaction()
            || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !preg_match('/^[a-f0-9]{32}$/D',$request)
            || !preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition)
            || trim($actor)==='' || strlen($actor)>100 || !in_array($previous,['ACTIU','PENDENT'],true)
            || ($fingerprint!=='' && !preg_match('/^[a-f0-9]{64}$/D',$fingerprint)))
            throw new \DomainException('CUR010 root scope or DEV unavailable');
        $locks=[];
        $fence=static function()use($db,$edition,$request,$assertFence):void {
            if ($assertFence($db,$edition,$request)!==true) throw new \DomainException('CUR010 edition fence unavailable');
        };
        try {
            foreach (['edition:'.$edition,'request:'.$request] as $scope) {
                $name='cur010:'.substr(hash('sha256',$scope),0,56);
                $q=$db->prepare('SELECT GET_LOCK(?, 0)'); $q->execute([$name]);
                if ((string)$q->fetchColumn()!=='1') throw new \DomainException('CUR010 root busy');
                $locks[]=$name;
            }
            $fence();
            $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE ACTION=? AND CORRELATION_ID=?');
            $q->execute([self::ACTION,$request]); $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)>1) throw new \DomainException('CUR010 ambiguous root');
            if ($rows!==[]) {
                $root=self::decode($rows[0]); $m=$root['manifest'];
                if ($m['edition_id']!==$edition || $m['actor']!==$actor || $m['previous_state']!==$previous
                    || ($fingerprint!=='' && !hash_equals($root['fingerprint'],$fingerprint)))
                    throw new \DomainException('CUR010 recovery scope differs');
            } else {
                // Until a canonical terminal ACK/reopening protocol exists,
                // fail closed rather than allocate a second root for an edition.
                $q=$db->prepare('SELECT UUID_EDITION_EVENT FROM edition_lifecycle_event WHERE ACTION=? AND PRODUCT_TYPE=? AND PRODUCT_EDITION=? LIMIT 1');
                $q->execute([self::ACTION,'CURS',$edition]);
                if ($q->fetchColumn()!==false) throw new \DomainException('CUR010 edition has existing root; reconcile it');
                $uuid=(new UuidGenerator())->generate();
                $built=$build($uuid); $m=$built['manifest']??null; $fp=$built['fingerprint']??null;
                if (!is_array($m) || !is_string($fp) || !preg_match('/^[a-f0-9]{64}$/D',$fp)
                    || ($fingerprint!=='' && !hash_equals($fp,$fingerprint))
                    || ($m['operation_id']??null)!==$request || ($m['event_uuid']??null)!==$uuid
                    || ($m['edition_id']??null)!==$edition || ($m['actor']??null)!==$actor
                    || ($m['previous_state']??null)!==$previous)
                    throw new \DomainException('CUR010 preview or manifest differs');
                $meta=self::metadata($m);
                $fence();
                if ($db->inTransaction()) throw new \LogicException('CUR010 builder changed transaction');
                $db->beginTransaction();
                try {
                    $db->prepare('INSERT INTO edition_lifecycle_event
                        (UUID_EDITION_EVENT,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,ACTION,RESULT,
                         STATUS_BEFORE,STATUS_AFTER,EFFECTIVE_AT,REASON_CODE,AFFECTED_OPERATION_COUNT,
                         AFFECTED_RESERVATION_COUNT,ACTOR_ID,CORRELATION_ID,SNAPSHOT_BEFORE_HASH,
                         SNAPSHOT_AFTER_HASH,METADATA_JSON,OCCURRED_AT)
                         VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),?,?,0,?,?,?,?,?,UTC_TIMESTAMP())')
                        ->execute([$uuid,'CURS',$m['course_code'],$edition,self::ACTION,'PREPARED',$previous,$previous,
                            'CUR010_COURSE_CANCELLED',0,$actor,$request,$fp,$m['digest'],$meta]);
                    $fence();
                    $db->commit();
                } catch (\Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    throw $e;
                }
                // Read the committed canonical row, not the in-memory builder.
                $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE UUID_EDITION_EVENT=?');
                $q->execute([$uuid]); $row=$q->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) throw new \DomainException('CUR010 root commit unknown');
                $root=self::decode($row);
                if ($root['manifest']!==$m || $root['fingerprint']!==$fp)
                    throw new \DomainException('CUR010 committed root differs');
            }
            $fence();
            $result=$run($root);
            $fence();
            if ($db->inTransaction()) throw new \LogicException('CUR010 owner left transaction open');
            return $result;
        } finally {
            // Do not silently release a root lock while an owner transaction
            // remains open; rollback only the uncommitted local work.
            if ($db->inTransaction()) $db->rollBack();
            foreach (array_reverse($locks) as $name) {
                $q=$db->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$name]);
            }
        }
    }

    /** Read actual root and child identity inside the existing SIF transaction. */
    public function child(PDO $db,string $event,string $edition,int $enrollment,string $actor): array
    {
        if (!$db->inTransaction() || getenv('SIF_ENV')!=='development')
            throw new \LogicException('CUR010 child requires DEV transaction');
        $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE UUID_EDITION_EVENT=? AND ACTION=?');
        $q->execute([$event,self::ACTION]); $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('CUR010 durable root unavailable');
        $root=self::decode($rows[0]); $m=$root['manifest'];
        if ($m['edition_id']!==$edition || $m['actor']!==$actor || !isset($root['baixa_requests'][$enrollment]))
            throw new \DomainException('CUR010 durable child scope differs');
        return ['manifest'=>$m,'child_key'=>'CUR010-'.hash('sha256',$m['operation_id'].':'.$enrollment),
            'baixa_request'=>$root['baixa_requests'][$enrollment]];
    }
}
