<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Closure;
use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\ManualLinkedRuntime;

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
    private const ACK = 'CUR010_CANCEL_ACK';
    private const CHILD_ACK = 'CUR010_CANCEL_CHILD_ACK';
    private const COMPLETE = 'ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE';

    /** Shared namespace for the original root and participating ingress owners. */
    public static function editionLock(string $edition):string
    {
        if (!preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition))
            throw new \DomainException('CUR010 invalid edition scope');
        return 'cur010:'.substr(hash('sha256','edition:'.$edition),0,56);
    }

    /** Must be read under the same named lock as root allocation. An open
     * root is a durable exclusion even when the cancellation process died. */
    public function assertIngressAvailable(PDO $db,string $edition,?Closure $delegatedLock=null):void
    {
        // withEditions already admits qualified production ingress. The
        // read-only exclusion check must use the same physical ledger there;
        // root allocation/acknowledgement/writes retain their DEV-only gates.
        $environment=getenv('SIF_ENV');
        $schema=match($environment) {
            'development'=>'sif_dev',
            'production'=>ManualLinkedRuntime::fenceEnabled()?ManualLinkedRuntime::schema('sif'):null,
            default=>null,
        };
        if ($schema===null || $db->inTransaction()
            || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $db->query('SELECT DATABASE()')->fetchColumn()!==$schema)
            throw new \DomainException('CUR010 ingress authority unavailable');
        $q=$db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
        if (!$q || !$q->execute([self::editionLock($edition)]))
            throw new \DomainException('CUR010 ingress lock lookup unavailable');
        if ((string)$q->fetchColumn()!=='1' && ($delegatedLock===null || $delegatedLock()!==true)) throw new \DomainException('CUR010 ingress lock not owned');
        $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE ACTION=? AND PRODUCT_TYPE=? AND PRODUCT_EDITION=?');
        if (!$q || !$q->execute([self::ACTION,'CURS',$edition]))
            throw new \DomainException('CUR010 ingress ledger lookup unavailable');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $root=self::decode($row);
            if ($root['manifest']['edition_id']!==$edition || $this->terminal($db,$root)===null)
                throw new \DomainException('CUR010 edition cancellation pending');
        }
    }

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
        if (array_key_exists('notice_tutors',$m)) {
            if (!is_array($m['notice_tutors']) || !array_is_list($m['notice_tutors']))
                throw new \DomainException('CUR010 invalid durable tutor scope');
            $prev='';
            foreach ($m['notice_tutors'] as $entry) {
                if (!is_array($entry) || array_keys($entry)!==['id_hash','contact_hash','corporate_hash','personal_hash']
                    || !is_string($entry['id_hash']) || !preg_match('/^[a-f0-9]{64}$/D',$entry['id_hash'])
                    || !is_string($entry['contact_hash']) || !preg_match('/^[a-f0-9]{64}$/D',$entry['contact_hash'])
                    || !is_string($entry['corporate_hash']) || !preg_match('/^[a-f0-9]{64}$/D',$entry['corporate_hash'])
                    || !is_string($entry['personal_hash']) || !preg_match('/^[a-f0-9]{64}$/D',$entry['personal_hash'])
                    || strcmp($prev,$entry['id_hash'])>=0) throw new \DomainException('CUR010 invalid durable tutor scope');
                $prev=$entry['id_hash'];
            }
        }
        $requests=[]; $last=0;
        foreach ($m['children'] as $c) {
            $id=$c['enrollment_id']??null;
            if (!is_array($c) || !is_int($id) || $id<=$last || ($c['original_state']??null)!=='0'
                || ($c['child_key']??null)!=='CUR010-'.hash('sha256',$m['operation_id'].':'.$id))
                throw new \DomainException('CUR010 invalid durable roster');
            if (array_key_exists('commercial_owner',$c) && !in_array($c['commercial_owner'],['ORDINARY','PACK','GRUP','USOC','REGAL',
                'AMBIGUOUS_COMMERCIAL_OWNER','SHARED_RECEIPT_REVIEW','CERTIFICATE_REVIEW','UNVERIFIED_COMMERCIAL_OWNER'],true))
                throw new \DomainException('CUR010 invalid durable commercial owner');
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
        string $fingerprint,Closure $build,Closure $assertFence,Closure $run,?Closure $readCompletion=null,bool $resumeOnly=false,?string $delegatedUuid=null,?Closure $delegatedLocks=null): array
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
            if ($delegatedLocks!==null && $delegatedLocks()!==true) throw new \DomainException('CUR010 delegated root locks unavailable');
            foreach ($delegatedLocks===null?['edition:'.$edition,'request:'.$request]:[] as $scope) {
                $name=$scope==='edition:'.$edition?self::editionLock($edition):'cur010:'.substr(hash('sha256',$scope),0,56);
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
                if ($resumeOnly) throw new \DomainException('CUR010 original root not found; no new operation created',409);
                // Only an exact terminal receipt permits a fresh root after
                // reopening. The source builder still verifies ACTIU/PENDENT
                // in the actual edition under the continuous owner fence.
                $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE ACTION=? AND PRODUCT_TYPE=? AND PRODUCT_EDITION=?');
                $q->execute([self::ACTION,'CURS',$edition]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $old) {
                    if ($this->terminal($db,self::decode($old))===null)
                        throw new \DomainException('CUR010 edition has existing root; reconcile it');
                }
                $uuid=$delegatedLocks===null?(new UuidGenerator())->generate():$delegatedUuid;
                if (!is_string($uuid)||!self::reference($uuid)) throw new \DomainException('CUR010 delegated UUID invalid');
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
                    if (!$db->commit()) throw new \RuntimeException('CUR010 root commit unknown');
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
            $ack=$this->terminal($db,$root);
            if ($ack!==null) {
                $fence();
                return $this->completed($db,$root,$ack,$fence);
            }
            $result=$run($root);
            $fence();
            if ($db->inTransaction()) throw new \LogicException('CUR010 owner left transaction open');
            if (($result['status']??null)!==self::COMPLETE) return $result;
            // Do not turn the executor's return value into a durable ACK.
            // Re-read independent, exact owner receipts while still fenced.
            if ($readCompletion===null)
                return ['status'=>'OWNER_TERMINAL_ACK_PENDING','http_status'=>409,'request_id'=>$request];
            $evidence=$readCompletion($root);
            $fence();
            $proof=self::terminalProof($root,$evidence);
            if ($db->inTransaction()) throw new \LogicException('CUR010 completion reader changed transaction');
            $ack=$this->appendTerminal($db,$root,$proof,$fence);
            return $this->completed($db,$root,$ack,$fence);
        } finally {
            // Do not silently release a root lock while an owner transaction
            // remains open; rollback only the uncommitted local work.
            if ($db->inTransaction()) $db->rollBack();
            foreach (array_reverse($locks) as $name) {
                $q=$db->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$name]);
            }
        }
    }

    /** Receipt recorded in the SAME SIF transaction as the original FAC044
     * reconcile. A null result is only supplied after the canonical absence
     * check; this method never creates a refund case or economic approval.
     * FLOW must still be held by the original receiver. */
    public function recordChildAck(PDO $db,array $root,array $committed,?string $caseId,int $released):array
    {
        if (!$db->inTransaction() || getenv('SIF_ENV')!=='development' || $released<0)
            throw new \LogicException('CUR010 child receipt requires owner transaction');
        $m=$root['manifest'];$request=$root['baixa_request'];$key=$root['child_key'];
        $id=(int)($committed['case']['ENROLLMENT_ID']??0);
        if ($id<1 || $this->child($db,$m['event_uuid'],$m['edition_id'],$id,$m['actor'])!==$root
            || ($committed['baixa_request']??null)!==$request
            || !self::reference($committed['uuid_academic_event']??null)
            || !is_string($committed['baixa_decision_hash']??null)
            || !preg_match('/^[a-f0-9]{64}$/D',$committed['baixa_decision_hash'])
            || ($caseId===null && $released!==0)
            || ($caseId!==null && !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$caseId)))
            throw new \DomainException('CUR010 invalid child receipt');
        $proof=['event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],'enrollment_id'=>$id,
            'baixa_request'=>$request,'child_key'=>$key,'baixa_decision_hash'=>$committed['baixa_decision_hash'],
            'uuid_academic_event'=>$committed['uuid_academic_event'],'case_id'=>$caseId,'released_cents'=>$released,
            'reservation'=>$caseId===null?'NO_CASE_VERIFIED':($released===0?'FISCAL_ONLY':'RESERVED')];
        return $this->persistChildAck($db,$root,$proof);
    }

    /** Native FAC044 ACK: only after writing and independently reading all
     * exact owner partitions under the same SIF transaction. No UC006 row
     * is synthesized for a specialist. */
    public function recordSpecialistChildAck(PDO $db,array $root,array $b,array $native,array $cases,array $scope):array
    {
        if (!$db->inTransaction() || getenv('SIF_ENV')!=='development'
            || $this->child($db,$b['event_uuid'],$b['edition_id'],$b['enrollment_id'],$b['actor'])!==$root
            || $root['child_key']!==$b['child_key'] || $root['baixa_request']!==$b['baixa_request']
            || $root['manifest']['digest']!==$b['manifest_digest'] || ($native['binding']??null)!==$b
            || ($native['phase']??null)!=='FAC044_READY' || !self::reference($native['uuid_academic_event']??null)
            || !is_string($native['decision_hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$native['decision_hash']))
            throw new \DomainException('CUR010 invalid native child receipt');
        $owner=null;
        foreach ($root['manifest']['children'] as $c) if ($c['enrollment_id']===$b['enrollment_id']) $owner=$c['commercial_owner']??null;
        if ($owner!==$b['owner'] || !in_array($owner,['PACK','GRUP','USOC','REGAL'],true))
            throw new \DomainException('CUR010 native owner differs from root');
        if (($scope['owner']??null)!==$owner || ($scope['enrollment_id']??null)!==$b['enrollment_id'])
            throw new \DomainException('CUR010 native scope differs');
        $proofCases=self::specialistCases($owner,$cases);
        foreach ($proofCases['cases'] as $role=>$case) {
            $key=\Prisma\Sif\Service\CourseCancellationSpecialistFac044::originKey($b,$role);
            $q=$db->prepare('SELECT c.case_id,c.state,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,c.display_json
                FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
                WHERE c.origin_key=? AND a.actor_id=? AND a.can_manage=1 AND a.can_decide=1 FOR UPDATE');
            $q->execute([hash('sha256',$key,true),$b['actor']]);$r=$q->fetchAll(PDO::FETCH_ASSOC);
            if ($case['case_id']===null) {
                if ($r!==[]) throw new \DomainException('CUR010 unexpected native case');
                continue;
            }
            $display=count($r)===1?json_decode($r[0]['display_json'],true,16,JSON_THROW_ON_ERROR):null;
            if (($display['enrollment_ids']??null)!==[$b['enrollment_id']] || ($display['cancelled_edition']??null)!==$b['edition_id']
                || $r[0]['case_id']!==$case['case_id'] || $r[0]['state']!==$case['kind']
                || (int)$r[0]['requested_cents']!==$case['cents'] || (int)$r[0]['reserved_cents']!==$case['cents']
                || (int)$r[0]['authorized_cents']!==0 || (int)$r[0]['confirmed_cents']!==0)
                throw new \DomainException('CUR010 native case readback differs');
        }
        $proof=['event_uuid'=>$b['event_uuid'],'manifest_digest'=>$b['manifest_digest'],'enrollment_id'=>$b['enrollment_id'],
            'baixa_request'=>$b['baixa_request'],'child_key'=>$b['child_key'],'baixa_decision_hash'=>$native['decision_hash'],
            'uuid_academic_event'=>$native['uuid_academic_event'],'case_id'=>$proofCases['case_id'],
            'released_cents'=>$proofCases['released_cents'],'reservation'=>$proofCases['reservation'],
            'specialist_owner'=>$owner,'specialist_cases'=>$proofCases['cases']];
        if ($owner==='REGAL') {
            if (!is_int($scope['gift_id']??null) || $scope['gift_id']<1 || !is_string($scope['gift_binding_hash']??null)
                || !preg_match('/^[a-f0-9]{64}$/D',$scope['gift_binding_hash']))
                throw new \DomainException('CUR010 REGAL entitlement receipt unavailable');
            $proof['gift_id']=$scope['gift_id'];$proof['gift_binding_hash']=$scope['gift_binding_hash'];
        }
        return $this->persistChildAck($db,$root,$proof);
    }

    /** Normalize distinct cases and preserve zero-value entitlement review.
     * The old scalar fields remain for the existing terminal journal. */
    public static function specialistCases(string $owner,array $cases):array
    {
        if ($cases===[] || count($cases)>100) throw new \DomainException('CUR010 native case set missing');
        ksort($cases,SORT_STRING);$ids=[];$sum=0;$first=null;$gift=false;
        foreach ($cases as $role=>$c) {
            $keyOk=match($owner){
                'PACK','GRUP'=>is_string($role) && (preg_match('/^OWNER-[a-f0-9]{64}$/D',$role)===1 || $role==='UNPAID'),
                'USOC'=>in_array($role,['STUDENT','ENTITY'],true),'REGAL'=>$role==='REGAL',default=>false};
            if (!$keyOk || !is_array($c) || !array_key_exists('case_id',$c) || !is_int($c['cents']??null)
                || $c['cents']<0 || $c['cents']>999999999999-$sum
                || !in_array($c['kind']??null,['NO_CASE','DECISION_REQUIRED','FISCAL_REVIEW','ENTITLEMENT_REVIEW'],true)
                || ($c['kind']==='NO_CASE')!==($c['case_id']===null)
                || ($c['kind']==='DECISION_REQUIRED')!==($c['cents']>0)
                || ($owner==='REGAL')!==($c['kind']==='ENTITLEMENT_REVIEW'))
                throw new \DomainException('CUR010 invalid native case partition');
            if ($c['case_id']!==null) {
                if (!is_string($c['case_id']) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$c['case_id'])
                    || isset($ids[$c['case_id']])) throw new \DomainException('CUR010 duplicate native case');
                $ids[$c['case_id']]=true;$first??=$c['case_id'];
            }
            $sum+=$c['cents'];$gift=$gift || $c['kind']==='ENTITLEMENT_REVIEW';
            $cases[$role]=['case_id'=>$c['case_id'],'cents'=>$c['cents'],'kind'=>$c['kind']];
        }
        if ($owner==='USOC' && !isset($cases['STUDENT'])) throw new \DomainException('CUR010 student partition missing');
        return ['cases'=>$cases,'case_id'=>$first,'released_cents'=>$sum,'reservation'=>$gift?'ENTITLEMENT_ONLY':
            ($first===null?'NO_CASE_VERIFIED':($sum>0?'RESERVED':'FISCAL_ONLY'))];
    }

    private function persistChildAck(PDO $db,array $root,array $proof):array
    {
        $m=$root['manifest'];$key=$root['child_key'];
        $saved=$this->childAck($db,$root);
        if ($saved!==null) {
            if ($saved['proof']!==$proof) throw new \DomainException('CUR010 child receipt changed');
            return $saved;
        }
        $uuid=(new UuidGenerator())->generate();$json=json_encode($proof,JSON_THROW_ON_ERROR);
        $db->prepare('INSERT INTO edition_lifecycle_event
            (UUID_EDITION_EVENT,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,ACTION,RESULT,
             STATUS_BEFORE,STATUS_AFTER,EFFECTIVE_AT,REASON_CODE,AFFECTED_OPERATION_COUNT,
             AFFECTED_RESERVATION_COUNT,ACTOR_ID,CORRELATION_ID,SNAPSHOT_BEFORE_HASH,
             SNAPSHOT_AFTER_HASH,METADATA_JSON,OCCURRED_AT)
             VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),?,?,0,?,?,?,?,?,UTC_TIMESTAMP())')
            ->execute([$uuid,'CURS',$m['course_code'],$m['edition_id'],self::CHILD_ACK,'COMMITTED',
                $m['previous_state'],$m['previous_state'],'CUR010_COURSE_CANCELLED',0,$m['actor'],$key,
                $m['digest'],hash('sha256',$json),json_encode(['proof_json'=>$json],JSON_THROW_ON_ERROR)]);
        $saved=$this->childAck($db,$root);
        if ($saved===null || $saved['uuid']!==$uuid || $saved['proof']!==$proof)
            throw new \DomainException('CUR010 child receipt write not acknowledged');
        return $saved;
    }

    /** Read-only recovery of the original committed receipt, never retry a
     * monetary effect from presence/absence of a transport response. */
    public function childAck(PDO $db,array $root):?array
    {
        $m=$root['manifest'];
        $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE ACTION=? AND CORRELATION_ID=?');
        $q->execute([self::CHILD_ACK,$root['child_key']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        if (count($rows)!==1) throw new \DomainException('CUR010 ambiguous child receipt');
        $r=$rows[0];$data=json_decode((string)($r['METADATA_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $proof=json_decode((string)($data['proof_json']??''),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($proof) || ($proof['event_uuid']??null)!==$m['event_uuid']
            || ($proof['manifest_digest']??null)!==$m['digest'] || ($proof['baixa_request']??null)!==$root['baixa_request']
            || ($proof['child_key']??null)!==$root['child_key'] || !is_int($proof['enrollment_id']??null)
            || ($root['child_key']!=='CUR010-'.hash('sha256',$m['operation_id'].':'.$proof['enrollment_id']))
            || ($r['RESULT']??null)!=='COMMITTED' || ($r['PRODUCT_TYPE']??null)!=='CURS'
            || ($r['PRODUCT_CODE']??null)!==$m['course_code'] || ($r['PRODUCT_EDITION']??null)!==$m['edition_id']
            || ($r['ACTOR_ID']??null)!==$m['actor'] || ($r['STATUS_BEFORE']??null)!==$m['previous_state']
            || ($r['STATUS_AFTER']??null)!==$m['previous_state'] || ($r['SNAPSHOT_BEFORE_HASH']??null)!==$m['digest']
            || ($r['SNAPSHOT_AFTER_HASH']??null)!==hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR))
            || !self::reference($r['UUID_EDITION_EVENT']??null))
            throw new \DomainException('CUR010 durable child receipt differs');
        if (array_key_exists('specialist_cases',$proof)) {
            $set=self::specialistCases($proof['specialist_owner']??'', $proof['specialist_cases']);
            if ($set['cases']!==$proof['specialist_cases'] || $set['case_id']!==$proof['case_id']
                || $set['released_cents']!==$proof['released_cents'] || $set['reservation']!==$proof['reservation']
                || ($proof['specialist_owner']==='REGAL' && (!is_int($proof['gift_id']??null) || $proof['gift_id']<1
                    || !is_string($proof['gift_binding_hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$proof['gift_binding_hash']))))
                throw new \DomainException('CUR010 native child receipt case set differs');
        }
        return ['uuid'=>$r['UUID_EDITION_EVENT'],'proof'=>$proof];
    }

    /** Exact, bounded identity receipt from the original owner after fresh
     * independent reads. References must identify durable owner evidence;
     * this validator is not an authority for a new approval or SMTP send.
     * The owner checks the canonical UC006/FAC044 and shared notification
     * journals; HTTP return values are not accepted as proof. */
    public static function terminalProof(array $root,array $e):array
    {
        $m=$root['manifest'];
        if (($e['operation_id']??null)!==$m['operation_id'] || ($e['event_uuid']??null)!==$m['event_uuid']
            || ($e['manifest_digest']??null)!==$m['digest'] || ($e['edition_id']??null)!==$m['edition_id']
            || ($e['edition_state']??null)!=='ANUL·LAT' || ($e['edition_commit']??null)!=='COMMITTED'
            || ($e['notifications']??null)!=='ACKNOWLEDGED'
            || !self::reference($e['edition_commit_ref']??null) || !self::reference($e['notification_ack_ref']??null)
            || !is_array($e['children']??null) || count($e['children'])!==count($root['baixa_requests']))
            throw new \DomainException('CUR010 incomplete terminal owner proof');
        $children=[];
        foreach ($root['baixa_requests'] as $id=>$request) {
            $c=$e['children'][$id]??null;
            if (!is_array($c) || ($c['enrollment_id']??null)!==$id || ($c['baixa_request']??null)!==$request
                || ($c['child_key']??null)!=='CUR010-'.hash('sha256',$m['operation_id'].':'.$id)
                || ($c['pay']??null)!=='VERIFIED' || ($c['academic']??null)!=='COMMITTED'
                || ($c['individual_notice_excluded']??null)!==true
                || !in_array($c['reservation']??null,['RESERVED','FISCAL_ONLY','ENTITLEMENT_ONLY','NO_CASE_VERIFIED'],true)
                || !self::reference($c['uuid_academic_event']??null) || !self::reference($c['fac044_evidence_ref']??null)
                || !is_string($c['baixa_decision_hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$c['baixa_decision_hash']))
                throw new \DomainException('CUR010 incomplete terminal child proof');
            $children[$id]=array_intersect_key($c,array_flip(['enrollment_id','baixa_request','child_key','pay','academic',
                'individual_notice_excluded','reservation','uuid_academic_event','fac044_evidence_ref','baixa_decision_hash']));
            // Normalize object keys independently of JSON storage ordering.
            ksort($children[$id],SORT_STRING);
        }
        return ['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'edition_id'=>$m['edition_id'],'edition_state'=>'ANUL·LAT','edition_commit'=>'COMMITTED',
            'notifications'=>'ACKNOWLEDGED','edition_commit_ref'=>$e['edition_commit_ref'],
            'notification_ack_ref'=>$e['notification_ack_ref'],'children'=>$children];
    }

    private static function reference(mixed $value):bool
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._:|-]{1,120}$/D',$value)===1;
    }

    private function terminal(PDO $db,array $root):?array
    {
        $m=$root['manifest'];
        $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE ACTION=? AND CORRELATION_ID=?');
        $q->execute([self::ACK,$m['operation_id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        if (count($rows)!==1) throw new \DomainException('CUR010 ambiguous terminal receipt');
        $r=$rows[0];$data=json_decode((string)($r['METADATA_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $proof=json_decode((string)($data['proof_json']??''),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($proof) || self::terminalProof($root,$proof)!==$proof
            || ($r['RESULT']??null)!=='COMMITTED' || ($r['PRODUCT_TYPE']??null)!=='CURS'
            || ($r['PRODUCT_CODE']??null)!==$m['course_code'] || ($r['PRODUCT_EDITION']??null)!==$m['edition_id']
            || ($r['ACTOR_ID']??null)!==$m['actor'] || ($r['STATUS_BEFORE']??null)!==$m['previous_state']
            || ($r['STATUS_AFTER']??null)!=='ANUL·LAT' || ($r['SNAPSHOT_BEFORE_HASH']??null)!==$m['digest']
            || ($r['SNAPSHOT_AFTER_HASH']??null)!==hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR))
            || !self::reference($r['UUID_EDITION_EVENT']??null))
            throw new \DomainException('CUR010 terminal receipt differs');
        return ['uuid'=>$r['UUID_EDITION_EVENT'],'proof'=>$proof];
    }

    private function appendTerminal(PDO $db,array $root,array $proof,Closure $fence):array
    {
        $m=$root['manifest']; $uuid=(new UuidGenerator())->generate();
        $json=json_encode($proof,JSON_THROW_ON_ERROR);
        $db->beginTransaction();
        try {
            foreach ($proof['children'] as $id=>$row) {
                $child=$this->child($db,$m['event_uuid'],$m['edition_id'],$id,$m['actor']);
                $saved=$this->childAck($db,$child);
                if ($saved===null || $saved['uuid']!==$row['fac044_evidence_ref']
                    || ($saved['proof']['reservation']??null)!==$row['reservation']
                    || ($saved['proof']['uuid_academic_event']??null)!==$row['uuid_academic_event']
                    || ($saved['proof']['baixa_decision_hash']??null)!==$row['baixa_decision_hash'])
                    throw new \DomainException('CUR010 missing durable FAC044 child receipt');
            }
            if (array_key_exists('notice_tutors',$m)) {
                $edition=(new \Prisma\Sif\Service\CourseCancellationEditionCommit())->facts($db,$m);
                if (($edition['edition_commit']??null)!=='COMMITTED' || ($edition['edition_commit_ref']??null)!==$proof['edition_commit_ref'])
                    throw new \DomainException('CUR010 missing durable edition commit ACK');
                $mail=(new \Prisma\Sif\Service\CourseCancellationNoticeOutbox())->facts($db,$m,
                    static function()use($fence):bool {$fence();return true;});
                if (($mail['notifications']??null)!=='ACKNOWLEDGED'
                    || ($mail['notification_ack_ref']??null)!==$proof['notification_ack_ref'])
                    throw new \DomainException('CUR010 missing durable notification ACK');
            }
            $db->prepare('INSERT INTO edition_lifecycle_event
                (UUID_EDITION_EVENT,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,ACTION,RESULT,
                 STATUS_BEFORE,STATUS_AFTER,EFFECTIVE_AT,REASON_CODE,AFFECTED_OPERATION_COUNT,
                 AFFECTED_RESERVATION_COUNT,ACTOR_ID,CORRELATION_ID,SNAPSHOT_BEFORE_HASH,
                 SNAPSHOT_AFTER_HASH,METADATA_JSON,OCCURRED_AT)
                 VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),?,?,0,?,?,?,?,?,UTC_TIMESTAMP())')
                ->execute([$uuid,'CURS',$m['course_code'],$m['edition_id'],self::ACK,'COMMITTED',
                    $m['previous_state'],'ANUL·LAT','CUR010_COURSE_CANCELLED',0,$m['actor'],$m['operation_id'],
                    $m['digest'],hash('sha256',$json),json_encode(['proof_json'=>$json],JSON_THROW_ON_ERROR)]);
            $fence();
            if (!$db->commit()) throw new \RuntimeException('CUR010 terminal commit unknown');
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $fence();
        $ack=$this->terminal($db,$root);
        if ($ack===null || $ack['uuid']!==$uuid || $ack['proof']!==$proof)
            throw new \DomainException('CUR010 terminal receipt unavailable after commit');
        return $ack;
    }

    private function completed(PDO $db,array $root,array $ack,Closure $fence):array
    {
        $m=$root['manifest'];$facts=$ack['proof'];
        // Use the immutable terminal receipts, not today's WEB state (the
        // edition might have been reopened since). Supplemental summary
        // read errors never turn a completed operation into a new mutation.
        try {
            foreach ($m['children'] as $c) {
                $id=$c['enrollment_id'];$row=$facts['children'][$id];
                $saved=$this->childAck($db,['manifest'=>$m,'child_key'=>$c['child_key'],'baixa_request'=>$root['baixa_requests'][$id]]);
                $projection=self::terminalCaseProjection($c,$row,$saved);
                if ($projection!==null) {
                    $facts['children'][$id]+=$projection;
                    if (isset($projection['reservation_cases'])) {
                        $decisions=[];
                        foreach ($projection['reservation_cases'] as $role=>$part) {
                            if ($part['case_id']===null) continue;
                            $decisions[$role]=\Prisma\Sif\Service\CourseCancellationOperationSummary::specialistDecisionPending(
                                $db,$m['actor'],['edition_id'=>$m['edition_id'],'enrollment_id'=>$id,'owner'=>$projection['specialist_owner']],$role,$part);
                        }
                        $facts['children'][$id]['case_decisions']=$decisions;
                    } elseif ($row['reservation']==='RESERVED')
                        $facts['children'][$id]['decision_pending']=\Prisma\Sif\Service\CourseCancellationOperationSummary::decisionPending(
                            $db,$m['actor'],$id,$projection['reservation_case_id']);
                }
            }
            if (array_key_exists('notice_tutors',$m)) {
                $mail=(new \Prisma\Sif\Service\CourseCancellationNoticeOutbox())->facts($db,$m,static function()use($fence):bool {$fence();return true;});
                if (($mail['notification_ack_ref']??null)===$facts['notification_ack_ref'])
                    $facts['notice_groups']=$mail['notice_groups']??null;
            }
            $fence();
        } catch (\Throwable) { /* Only optional summary enrichment is unavailable. */ }
        return ['status'=>self::COMPLETE,'academic'=>'COMMITTED','communications'=>'ACKNOWLEDGED',
            'economic'=>'SEPARATE_DECISIONS','request_id'=>$m['operation_id'],
            'terminal_ack_uuid'=>$ack['uuid'],'http_status'=>200,
            'summary'=>\Prisma\Sif\Service\CourseCancellationOperationSummary::fromFacts($m,$facts)];
    }

    /** Recover the exact reservation partition from the immutable child ACK,
     * not the first case only. Optional projection never changes terminal state. */
    public static function terminalCaseProjection(array $child,array $row,?array $saved):?array
    {
        $p=$saved['proof']??null;
        if ($saved===null||!is_array($p)||($saved['uuid']??null)!==($row['fac044_evidence_ref']??null)
            ||($p['reservation']??null)!==($row['reservation']??null)
            ||($p['enrollment_id']??null)!==($child['enrollment_id']??null)
            ||($p['child_key']??null)!==($child['child_key']??null)
            ||($p['uuid_academic_event']??null)!==($row['uuid_academic_event']??null)
            ||($p['baixa_decision_hash']??null)!==($row['baixa_decision_hash']??null)) return null;
        $result=['reservation_case_id'=>$p['case_id']??null,'initial_reserved_cents'=>$p['released_cents']??null];
        if (isset($p['specialist_cases'])) {
            $owner=$p['specialist_owner']??null;
            if (!is_string($owner)||($child['commercial_owner']??null)!==$owner) return null;
            $set=self::specialistCases($owner,$p['specialist_cases']);
            if ($set['case_id']!==$result['reservation_case_id']||$set['released_cents']!==$result['initial_reserved_cents']
                ||$set['reservation']!==$row['reservation']) return null;
            $result+=['specialist_owner'=>$owner,'reservation_cases'=>$set['cases']];
        } elseif ($row['reservation']==='ENTITLEMENT_ONLY') return null;
        return $result;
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
