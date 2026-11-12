<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Manual evidence decision only. Commercial price projection is a separate consumer. */
final class DiscountEvidenceResolutionService
{
    public function __construct(private DiscountEvidenceReviewGate $gate) {}

    /** Explicit administrative denial. A valid, reviewable document must use resolve(). */
    public function rejectWithoutEvidence(\PDO $db,string $actor,array $roles,string $validation,string $operation,string $subject,string $request,string $reason,string $expectedStateHash,\DateTimeImmutable $now):array
    {
        if($db->inTransaction())throw new \LogicException('UC116 resolution owns its transaction.');
        if(!preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$request)||!in_array($reason,DiscountEvidenceReviewRecord::REASONS,true)
            ||!preg_match('/^[a-f0-9]{64}$/D',$expectedStateHash))throw SifException::validation('Invalid administrative denial.');
        $this->gate->assertCaseAccess(DiscountEvidenceReviewGate::DECIDE,$actor,$roles,$validation,$operation,$subject);
        $p=['actor'=>$actor,'validation'=>$validation,'operation'=>$operation,'subject'=>$subject,'decision'=>'REJECTED','content_hash'=>null,
            'mode'=>DiscountEvidenceReviewRecord::WITHOUT_EVIDENCE,'reason'=>$reason,'evidence_state_sha256'=>$expectedStateHash];
        $json=DiscountEvidenceReviewRecord::canonical($p);$hash=hash('sha256',$json);
        $db->beginTransaction();
        try{
            $s=$db->prepare('SELECT * FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE');
            if($s===false||$s->execute([$validation])!==true)throw SifException::unavailable('UC116 case unavailable.');
            $case=$s->fetch(\PDO::FETCH_ASSOC);
            $s=$db->prepare('SELECT * FROM discount_evidence_work WHERE REQUEST_ID=? FOR UPDATE');
            if($s===false||$s->execute([$request])!==true)throw SifException::unavailable('UC116 request lookup unavailable.');
            $previous=$s->fetch(\PDO::FETCH_ASSOC);
            if(is_array($previous)){
                if(!is_array($case)||($previous['WORK_KIND']??null)!=='REVIEW'
                    ||($previous['UUID_VALIDATION']??null)!==$validation
                    ||!hash_equals((string)$previous['PAYLOAD_HASH'],$hash))
                    throw SifException::conflict('UC116 administrative denial replay differs.');
                DiscountEvidenceReviewRecord::decode($case,$previous);
                $db->commit();return ['uuid_validation'=>$validation,'status'=>'REJECTED','projection_status'=>$previous['STATUS'],'idempotency_reused'=>true,'resolution_mode'=>DiscountEvidenceReviewRecord::WITHOUT_EVIDENCE];
            }
            $state=$this->gate->administrativeState($db,$actor,$roles,$validation,$operation,$subject,true);
            if($state['evidence_state']!==$reason||!hash_equals($state['evidence_state_hash'],$expectedStateHash))
                throw SifException::conflict('UC116 evidence changed since administrative review.');
            $s=$db->prepare("SELECT REQUEST_ID FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE");
            if($s===false||$s->execute([$validation])!==true||$s->fetchAll(\PDO::FETCH_ASSOC)!==[])
                throw SifException::conflict('UC116 case already has a review.');
            $s=$db->prepare("INSERT INTO discount_evidence_work (REQUEST_ID,WORK_KIND,UUID_VALIDATION,UUID_EVIDENCE,ACTOR_ID,PAYLOAD_HASH,PAYLOAD_JSON,STATUS) VALUES (?,'REVIEW',?,NULL,?,?,?,'PENDING_PROJECTION')");
            if($s===false||$s->execute([$request,$validation,$actor,$hash,$json])!==true||$s->rowCount()!==1)
                throw SifException::unavailable('UC116 administrative denial was not recorded.');
            $resolved=$now->setTimezone(new \DateTimeZone('UTC'));
            $utc=$resolved->format('Y-m-d H:i:s');
            $s=$db->prepare("UPDATE discount_validation SET STATUS='REJECTED',VALIDATED_AT=?,VALIDATED_BY=?,REJECTION_REASON=? WHERE UUID_VALIDATION=? AND STATUS='PENDING'");
            if($s===false||$s->execute([$utc,$actor,$reason,$validation])!==true||$s->rowCount()!==1)
                throw SifException::conflict('UC116 administrative decision changed concurrently.');
            // A denial without usable bytes does not extend the approved
            // retention period of any metadata or private file already held.
            $due=DiscountEvidenceRetentionGate::dueAfterManualResolution($resolved)->format('Y-m-d H:i:s');
            $s=$db->prepare("UPDATE discount_evidence SET DELETE_AFTER=? WHERE UUID_VALIDATION=? AND STORAGE_STATUS<>'DELETED' AND DELETED_AT IS NULL AND DELETE_AFTER IS NULL");
            if($s===false||$s->execute([$due,$validation])!==true||$s->rowCount()>1)
                throw SifException::unavailable('UC116 administrative retention scheduling failed.');
            $retentionScheduled=$s->rowCount()===1;
            SensitiveDiscountCommitAcknowledgement::commit($db,'UC116 administrative denial commit requires reconciliation.');
            return ['uuid_validation'=>$validation,'status'=>'REJECTED','projection_status'=>'PENDING_PROJECTION','idempotency_reused'=>false,
                'resolution_mode'=>DiscountEvidenceReviewRecord::WITHOUT_EVIDENCE,'retention_scheduled'=>$retentionScheduled];
        }catch(\Throwable $e){SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db);throw $e;}
    }
    public function resolve(\PDO $db,string $actor,array $roles,string $validation,string $operation,string $subject,string $request,string $decision,string $expectedContentHash,\DateTimeImmutable $now): array
    {
        if($db->inTransaction())throw new \LogicException('UC116 resolution owns its transaction.');
        if(!preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$request)||!in_array($decision,['APPROVED','REJECTED'],true)||!preg_match('/^[a-f0-9]{64}$/D',$expectedContentHash))
            throw SifException::validation('Invalid UC116 manual decision.');
        $this->gate->assertCaseAccess(DiscountEvidenceReviewGate::DECIDE,$actor,$roles,$validation,$operation,$subject);
        $payload=json_encode(['actor'=>$actor,'validation'=>$validation,'operation'=>$operation,'subject'=>$subject,'decision'=>$decision,'content_hash'=>$expectedContentHash],JSON_THROW_ON_ERROR);
        $hash=hash('sha256',$payload);
        $db->beginTransaction();
        try {
            // Serialize first decisions and replays on the same parent.
            $s=$db->prepare('SELECT STATUS FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE');
            $s->execute([$validation]); $status=$s->fetchColumn();
            $s=$db->prepare('SELECT * FROM discount_evidence_work WHERE REQUEST_ID=? FOR UPDATE');
            $s->execute([$request]); $previous=$s->fetch(\PDO::FETCH_ASSOC);
            if(is_array($previous)) {
                if($previous['WORK_KIND']!=='REVIEW'||$previous['UUID_VALIDATION']!==$validation
                    ||!hash_equals($previous['PAYLOAD_HASH'],$hash)||$status!==$decision)
                    throw SifException::conflict('UC116 decision replay differs from its persisted binding.');
                $db->commit();return ['uuid_validation'=>$validation,'status'=>$decision,'projection_status'=>(string)$previous['STATUS'],'idempotency_reused'=>true];
            }
            $proof=$this->gate->assertDecidable($db,$actor,$roles,$validation,$operation,$subject);
            if(!hash_equals($expectedContentHash,$proof['content_hash']))throw SifException::conflict('UC116 reviewed evidence version changed.');
            $utc=$now->setTimezone(new \DateTimeZone('UTC'));
            $due=DiscountEvidenceRetentionGate::dueAfterManualResolution($utc)->format('Y-m-d H:i:s');
            $s=$db->prepare('INSERT INTO discount_evidence_work
                (REQUEST_ID,WORK_KIND,UUID_VALIDATION,UUID_EVIDENCE,ACTOR_ID,PAYLOAD_HASH,PAYLOAD_JSON,STATUS)
                VALUES (?,\'REVIEW\',?,?,?,?,?,\'PENDING_PROJECTION\')');
            $s->execute([$request,$validation,$proof['uuid_evidence'],$actor,$hash,$payload]);
            $s=$db->prepare('UPDATE discount_validation SET STATUS=?,VALIDATED_AT=?,VALIDATED_BY=?,REJECTION_REASON=?
                WHERE UUID_VALIDATION=? AND STATUS=\'PENDING\'');
            $s->execute([$decision,$utc->format('Y-m-d H:i:s'),$actor,$decision==='REJECTED'?'NOT_CONFIRMED':null,$validation]);
            if($s->rowCount()!==1)throw SifException::conflict('UC116 review changed concurrently.');
            $s=$db->prepare('UPDATE discount_evidence SET DELETE_AFTER=? WHERE UUID_EVIDENCE=? AND STORAGE_STATUS=\'READY\' AND DELETED_AT IS NULL');
            $s->execute([$due,$proof['uuid_evidence']]);
            $db->commit();
            return ['uuid_validation'=>$validation,'status'=>$decision,'projection_status'=>'PENDING_PROJECTION','retention_scheduled'=>$due!==null,'idempotency_reused'=>false];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
