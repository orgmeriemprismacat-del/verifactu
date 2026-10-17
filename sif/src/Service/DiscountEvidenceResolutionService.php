<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Manual evidence decision only. Commercial price projection is a separate consumer. */
final class DiscountEvidenceResolutionService
{
    public function __construct(private DiscountEvidenceReviewGate $gate) {}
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
            $anniversary=$utc->add(new \DateInterval('P3M'));
            // An unresolved month-end interpretation holds purge; it must not
            // prevent recording a valid manual review or silently select a date.
            $due=$anniversary->format('d')===$utc->format('d')?$anniversary->format('Y-m-d H:i:s'):null;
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
