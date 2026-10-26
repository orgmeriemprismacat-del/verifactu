<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;
require_once __DIR__.'/CommercialPaymentSnapshot.php';
require_once __DIR__.'/CommercialRepository.php';

/** Durable commercial outbox and evidence of ACTUAL owner snapshot acceptance.
 * No method inserts CHARGE, changes WEB amounts or authorizes a bank request. */
final class CommercialPaymentHandoff
{
    private CommercialRepository $commercial;
    public function __construct(private \PDO $intranet, private CommercialSources $sources, private ?\PDO $sif = null,
        private mixed $confirmedRecipientResolver = null)
    {
        if ($confirmedRecipientResolver!==null&&!is_callable($confirmedRecipientResolver)) throw new \InvalidArgumentException('Recipient resolver required');
        $this->commercial=new CommercialRepository($intranet,'WEB',['uc130_payment_handoff','uc130_payment_handoff_request']);
    }

    public function prepare(string $actor,string $groupId,array $selectedIds,array $serverRecipientBindings,string $requestId,?int $expectedVersion=null): array
    {
        $requestId=CommercialValue::text($requestId);$ids=CommercialValue::ids($selectedIds);
        if ($expectedVersion===null) throw new Uc130Error('UC130_HANDOFF_EXPECTED_VERSION_REQUIRED');
        CommercialValue::integer($expectedVersion,1);
        $commandHash=CommercialValue::hash(['operation'=>'prepare','group_id'=>$groupId,'enrollment_ids'=>$ids,'commercial_version'=>$expectedVersion]);
        return $this->commercial->transaction(function()use($actor,$groupId,$ids,$serverRecipientBindings,$requestId,$expectedVersion,$commandHash):array {
            $group=$this->authorized($actor,$groupId,true);
            $replay=$this->replay($actor,$groupId,$requestId,$commandHash);
            if ($replay!==null) return $replay;
            if ($group['commercial_version']!==$expectedVersion) throw new Uc130Error('UC130_HANDOFF_STALE_VERSION',409);
            if ($this->sif===null) throw new Uc130Error('UC130_HANDOFF_OWNER_UNAVAILABLE',503);
            // Never substitute company CIF or client claims for actual frozen
            // owner fiscal consent. Resolve again while commercial version is locked.
            $freshBindings=$this->recipientBindings($group,$ids);
            if ($serverRecipientBindings!==[]&&CommercialValue::hash($freshBindings)!==CommercialValue::hash($serverRecipientBindings))
                throw new Uc130Error('UC130_HANDOFF_RECEIVER_CHANGED',409);
            $group['members']=$this->commercial->members($group);
            $built=CommercialPaymentSnapshot::build($group,$ids,$freshBindings);
            $q=$this->query("SELECT draft_id FROM uc130_commercial_draft WHERE group_id=? AND state='DRAFT' LIMIT 1 FOR UPDATE",[$groupId]);
            if ($q->fetchColumn()!==false) throw new Uc130Error('UC130_HANDOFF_UNCONFIRMED_DRAFT',409);
            $this->assertNoReviewedOverlap($groupId,$ids);
            $id=CommercialValue::uuid('UC130-HANDOFF:'.$built['payload_hash']);
            $row=$this->row($groupId,$id,true,false);
            if ($row!==null) self::assertLiveState($row);
            if ($row!==null&&!hash_equals($row['payload_hash'],$built['payload_hash'])) throw new Uc130Error('UC130_HANDOFF_SNAPSHOT_CONFLICT',409);
            if ($row===null) {
                $s=$built['snapshot'];
                $this->query("INSERT INTO uc130_payment_handoff
                    (handoff_id,group_id,commercial_version,recipient_reference,recipient_version,payload_hash,snapshot_json,state,created_by,request_id)
                    VALUES (?,?,?,?,?,?,?,'QUEUED',?,?)",[$id,$groupId,$s['commercial_version'],$s['recipient']['recipient_reference'],
                    $s['recipient']['recipient_version'],$built['payload_hash'],CommercialValue::json($s),$actor,$requestId]);
                $this->commercial->audit($groupId,$actor,'PAYMENT_HANDOFF_QUEUED',$group['commercial_version'],
                    ['handoff_id'=>$id,'payload_hash'=>$built['payload_hash'],'enrollment_ids'=>$ids],$requestId);
                $row=$this->row($groupId,$id,true);
            }
            $result=$this->dto($row,$group['commercial_version']);$result['request_id']=$requestId;
            $this->recordRequest($actor,$groupId,$requestId,$commandHash,$id,$result,'payment_prepare');
            return $result;
        });
    }

    public function list(string $actor,string $groupId): array
    {
        $group=$this->authorized($actor,$groupId);
        $rows=$this->query('SELECT * FROM uc130_payment_handoff WHERE group_id=? ORDER BY created_at DESC,handoff_id DESC LIMIT 50',[$groupId])->fetchAll(\PDO::FETCH_ASSOC);
        return ['handoffs'=>array_map(fn(array $row):array=>$this->dto($row,$group['commercial_version']),$rows)];
    }
    public function status(string $actor,string $groupId,string $handoffId): array
    {
        $group=$this->authorized($actor,$groupId);
        return $this->dto($this->row($groupId,CommercialValue::text($handoffId,36)),$group['commercial_version']);
    }
    public function export(string $actor,string $groupId,string $handoffId): array
    {
        CommercialValue::text($handoffId,36);
        // Use the same commercial group lock as stage/confirm/prepare so a
        // pending draft cannot slip between the version check and export.
        // This does NOT replace revalidation by the economic owner at commit.
        return $this->commercial->transaction(function()use($actor,$groupId,$handoffId):array {
            $group=$this->authorized($actor,$groupId,true);
            $row=$this->row($groupId,$handoffId,true);
            self::assertLiveState($row);
            if ((int)$row['commercial_version']!==$group['commercial_version'])
                throw new Uc130Error('UC130_HANDOFF_STALE_VERSION',409);
            $draft=$this->query("SELECT draft_id FROM uc130_commercial_draft WHERE group_id=? AND state='DRAFT' LIMIT 1 FOR UPDATE",[$groupId]);
            if ($draft->fetchColumn()!==false)
                throw new Uc130Error('UC130_HANDOFF_UNCONFIRMED_DRAFT',409);
            $draft->closeCursor();
            $frozen=$this->frozen($row);
            // A still-live handoff may overlap a *different* reviewed snapshot.
            // Do not export it to the owner before these enrollments are reconciled.
            $this->assertNoReviewedOverlap($groupId,CommercialValue::ids($frozen['enrollment_ids']??null));
            // The previously confirmed fiscal recipient must still match all
            // selected enrollments before handing off any commercial payload.
            if ($this->sif===null)
                throw new Uc130Error('UC130_HANDOFF_OWNER_UNAVAILABLE',503);
            $freshBindings=$this->recipientBindings($group,$frozen['enrollment_ids']);
            CommercialPaymentSnapshot::assertFreshRecipient($frozen,$freshBindings);
            if ($row['state']==='ACKNOWLEDGED') {
                // A saved ACK cannot substitute for a current owner intent.
                try {
                    $owner=CommercialPaymentSnapshot::verifyOwnerIntent($frozen,
                        $this->ownerIntent((string)$row['owner_intent_uuid']));
                    if (!is_string($row['owner_snapshot_hash']??null)
                        || !hash_equals($row['owner_snapshot_hash'],$owner['owner_snapshot_hash']))
                        throw new Uc130Error('UC130_HANDOFF_OWNER_CHANGED',409);
                } catch (\Throwable $error) {
                    throw new Uc130Error('UC130_HANDOFF_OWNER_REVIEW',409);
                }
            }
            return ['handoff_id'=>$row['handoff_id'],'payload_hash'=>$row['payload_hash'],
                'snapshot'=>$frozen,'payment_authorized'=>false];
        });
    }

    public function verifyOwnerIntent(string $actor,string $groupId,string $handoffId,string $intentUuid,string $requestId): array
    {
        CommercialValue::text($intentUuid,36);CommercialValue::text($handoffId,36);CommercialValue::text($requestId);
        $hash=CommercialValue::hash(['operation'=>'verify','group_id'=>$groupId,'handoff_id'=>$handoffId,'owner_intent_uuid'=>$intentUuid]);
        return $this->commercial->transaction(function()use($actor,$groupId,$handoffId,$intentUuid,$requestId,$hash):array {
            $group=$this->authorized($actor,$groupId,true);
            $replay=$this->replay($actor,$groupId,$requestId,$hash);if ($replay!==null) return $replay;
            $row=$this->row($groupId,$handoffId,true);
            self::assertLiveState($row);
            if ((int)$row['commercial_version']!==$group['commercial_version']) throw new Uc130Error('UC130_HANDOFF_STALE_VERSION',409);
            $snapshot=$this->frozen($row);
            $this->assertNoReviewedOverlap($groupId,CommercialValue::ids($snapshot['enrollment_ids']??null));
            $owner=$this->ownerIntent($intentUuid);
            $receipt=CommercialPaymentSnapshot::verifyOwnerIntent($snapshot,$owner);
            if ($row['state']==='ACKNOWLEDGED') {
                if (!hash_equals((string)$row['owner_intent_uuid'],$intentUuid)
                    ||!hash_equals((string)$row['owner_snapshot_hash'],$receipt['owner_snapshot_hash'])) throw new Uc130Error('UC130_HANDOFF_OWNER_CONFLICT',409);
            } else {
                $this->query("UPDATE uc130_payment_handoff SET state='ACKNOWLEDGED',owner_intent_uuid=?,owner_snapshot_hash=?,owner_receipt_json=?,acknowledged_at=UTC_TIMESTAMP(6) WHERE handoff_id=?",
                    [$intentUuid,$receipt['owner_snapshot_hash'],CommercialValue::json($receipt),$handoffId]);
                $this->commercial->audit($groupId,$actor,'PAYMENT_HANDOFF_OWNER_VERIFIED',$group['commercial_version'],
                    ['handoff_id'=>$handoffId,'owner_intent_uuid'=>$intentUuid,'owner_snapshot_hash'=>$receipt['owner_snapshot_hash']],$requestId);
            }
            $result=$this->dto($this->row($groupId,$handoffId,true),$group['commercial_version']);$result['request_id']=$requestId;
            $this->recordRequest($actor,$groupId,$requestId,$hash,$handoffId,$result,'payment_verify');return $result;
        });
    }

    /** Lock the group before declaring absence, synchronizing in-flight commands. */
    public function requestStatus(string $actor,string $groupId,string $requestId,?string $expectedAction=null): array
    {
        CommercialValue::text($requestId);
        if ($expectedAction!==null&&!in_array($expectedAction,['payment_prepare','payment_verify'],true)) throw new Uc130Error('UC130_HANDOFF_OPERATION_INVALID',422);
        return $this->commercial->transaction(function()use($actor,$groupId,$requestId,$expectedAction):array {
            $this->authorized($actor,$groupId,true);
            $row=$this->query('SELECT actor,operation,result_json FROM uc130_payment_handoff_request WHERE group_id=? AND request_id=? FOR UPDATE',[$groupId,$requestId])->fetch(\PDO::FETCH_ASSOC);
            if (!$row) return ['state'=>'NOT_FOUND','retry_same_request_id'=>true];
            if (!hash_equals($row['actor'],$actor)) throw new Uc130Error('UC130_REQUEST_ACTOR_CONFLICT',409);
            if ($expectedAction!==null&&!hash_equals($row['operation'],$expectedAction)) throw new Uc130Error('UC130_REQUEST_OPERATION_CONFLICT',409);
            return ['state'=>'COMMITTED','result'=>json_decode($row['result_json'],true,64,JSON_THROW_ON_ERROR),'request_id'=>$requestId,'operation'=>$row['operation']];
        });
    }

    /**
     * REVIEW is an operator-only incident state, never a reusable owner
     * preparation. Do not silently revive it on an idempotent new request or
     * accept an ACK against a row already placed under review.
     * Historical journal replays and read-only status remain available.
     */
    /** Caller holds the group row FOR UPDATE. Review snapshot hashes and
     * affected enrollments under the same transaction before new owner work. */
    private function assertNoReviewedOverlap(string $groupId,array $ids): void
    {
        $reviews=$this->query("SELECT * FROM uc130_payment_handoff WHERE group_id=? AND state='REVIEW' FOR UPDATE",[$groupId]);
        foreach ($reviews->fetchAll(\PDO::FETCH_ASSOC) as $review) {
            $frozen=$this->frozen($review); // invalid REVIEW evidence fails closed
            $reviewIds=CommercialValue::ids($frozen['enrollment_ids']??null);
            if (array_intersect($ids,$reviewIds)!==[])
                throw new Uc130Error('UC130_HANDOFF_IN_REVIEW',409);
        }
    }

    private static function assertLiveState(array $row): void
    {
        if (!in_array($row['state']??null,['QUEUED','ACKNOWLEDGED'],true)) {
            throw new Uc130Error('UC130_HANDOFF_IN_REVIEW',409);
        }
    }

    private function authorized(string $actor,string $groupId,bool $lock=false): array
    {
        CommercialValue::text($actor,120);CommercialValue::text($groupId,36);
        $group=$this->commercial->group($groupId,$lock);
        $this->sources->assertCompanyAccess($actor,$group['company_reference']);return $group;
    }
    private function recipientBindings(array $group,array $ids): array
    {
        if ($this->confirmedRecipientResolver!==null) return ($this->confirmedRecipientResolver)([
            'group_id'=>$group['group_id'],'commercial_version'=>$group['commercial_version'],
            'company_reference'=>$group['company_reference'],'enrollment_ids'=>$ids]);
        return CommercialPaymentSnapshot::resolveBindings($this->sif,$ids);
    }
    private function query(string $sql,array $params=[]): \PDOStatement
    {$q=$this->intranet->prepare($sql);$q->execute($params);return $q;}
    private function row(string $groupId,string $id,bool $lock=false,bool $required=true): ?array
    {
        $r=$this->query('SELECT * FROM uc130_payment_handoff WHERE group_id=? AND handoff_id=?'.($lock?' FOR UPDATE':''),[$groupId,$id])->fetch(\PDO::FETCH_ASSOC);
        if (!$r&&$required) throw new Uc130Error('UC130_HANDOFF_NOT_FOUND',404);return $r?:null;
    }
    private function replay(string $actor,string $groupId,string $requestId,string $hash): ?array
    {
        $r=$this->query('SELECT actor,payload_hash,result_json FROM uc130_payment_handoff_request WHERE group_id=? AND request_id=? FOR UPDATE',[$groupId,$requestId])->fetch(\PDO::FETCH_ASSOC);
        if (!$r) return null;
        if (!hash_equals($r['actor'],$actor)||!hash_equals($r['payload_hash'],$hash)) throw new Uc130Error('UC130_REQUEST_PAYLOAD_CONFLICT',409);
        return json_decode($r['result_json'],true,64,JSON_THROW_ON_ERROR);
    }
    private function recordRequest(string $actor,string $groupId,string $requestId,string $hash,string $handoffId,array $result,string $operation): void
    {
        $this->query('INSERT INTO uc130_payment_handoff_request (group_id,request_id,actor,operation,payload_hash,handoff_id,result_json) VALUES (?,?,?,?,?,?,?)',
            [$groupId,$requestId,$actor,$operation,$hash,$handoffId,CommercialValue::json($result)]);
    }
    private function ownerIntent(string $uuid): array
    {
        if ($this->sif===null) throw new Uc130Error('UC130_HANDOFF_OWNER_UNAVAILABLE',503);
        $q=$this->sif->prepare('SELECT UUID_INTENT,DS_ORDER,IDPAG,SOURCE_TYPE,SOURCE_ID,EXPECTED_AMOUNT,CURRENCY,STATUS,SNAPSHOT_JSON FROM redsys_payment_intent WHERE UUID_INTENT=? LIMIT 2');
        $q->execute([$uuid]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new Uc130Error('UC130_HANDOFF_OWNER_INTENT_NOT_FOUND',409);return $rows[0];
    }
    private function dto(array $row,int $currentVersion): array
    {
        $snapshot=$this->frozen($row);
        $verified=false;$verification=($row['state']??null)==='QUEUED'?'NOT_ACKNOWLEDGED':'REVIEW';$receipt=null;
        if ($row['state']==='ACKNOWLEDGED') {
            try {
                $receipt=CommercialPaymentSnapshot::verifyOwnerIntent($snapshot,$this->ownerIntent($row['owner_intent_uuid']));
                $verified=hash_equals((string)$row['owner_snapshot_hash'],$receipt['owner_snapshot_hash'])&&(int)$row['commercial_version']===$currentVersion;
                $verification=$verified?'MATCHED':'REVIEW';
            } catch (\Throwable) {$verification='REVIEW';}
        }
        return ['handoff_id'=>$row['handoff_id'],'group_id'=>$row['group_id'],'commercial_version'=>(int)$row['commercial_version'],
            'state'=>$row['state'],'payload_hash'=>$row['payload_hash'],'enrollment_ids'=>$snapshot['enrollment_ids'],
            'total_cents'=>$snapshot['total_cents'],'recipient_reference'=>$row['recipient_reference'],'recipient_version'=>$row['recipient_version'],
            'created_at'=>$row['created_at'],'request_id'=>$row['request_id'],'stale_commercial_version'=>(int)$row['commercial_version']!==$currentVersion,
            'owner_intent_uuid'=>$row['owner_intent_uuid'],'owner_snapshot_hash'=>$row['owner_snapshot_hash'],
            'owner_snapshot_verified'=>$verified,'verification_state'=>$verification,
            'edition_proof'=>$verified?($receipt['edition_proof']??null):null,
            'commercial_snapshot_consumed'=>$verified&&($receipt['commercial_snapshot_consumed']??false),
            'payment_authorized'=>false];
    }
    private function frozen(array $row): array
    {
        try {$snapshot=json_decode($row['snapshot_json'],true,64,JSON_THROW_ON_ERROR);}
        catch(\Throwable){throw new Uc130Error('UC130_HANDOFF_SNAPSHOT_CORRUPT',503);}
        if (!is_array($snapshot)||($snapshot['group_id']??null)!==$row['group_id']
            ||($snapshot['commercial_version']??null)!==(int)$row['commercial_version']
            ||!hash_equals($row['payload_hash'],CommercialValue::hash($snapshot)))
            throw new Uc130Error('UC130_HANDOFF_SNAPSHOT_CORRUPT',503);
        return $snapshot;
    }
}
