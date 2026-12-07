<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Durable erasure intent before unlink; locks protect review and erasure state. */
final class DiscountEvidencePurgeService
{
    public function __construct(private DiscountEvidencePrivateStorage $storage,private DiscountEvidenceRetentionGate $retention,private DiscountEvidenceCaseAccess $access) {}
    public function purge(\PDO $db,string $actor,array $roles,string $evidence,\DateTimeImmutable $now,bool $dryRun=false): array
    {
        if($db->inTransaction())throw new \LogicException('UC116 purge owns its transactions.');
        $request='uc116-erase:'.$evidence;
        if(!preg_match('/^uc116-erase:[0-9a-f-]{36}$/D',$request))throw SifException::validation('Invalid UC116 evidence id.');
        // First fetch does not authorize; row and binding are checked under lock below.
        $s=$db->prepare('SELECT UUID_VALIDATION FROM discount_evidence WHERE UUID_EVIDENCE=?');
        $s->execute([$evidence]);$validation=$s->fetchColumn();
        if(!is_string($validation))throw SifException::conflict('UC116 purge case is unavailable.');
        $prepared=false;
        for($phase=0;$phase<2;$phase++) {
            $db->beginTransaction();
            try {
                $v=$this->one($db,'SELECT * FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE',[$validation]);
                $e=$this->one($db,'SELECT * FROM discount_evidence WHERE UUID_EVIDENCE=? FOR UPDATE',[$evidence]);
                if($v===null||$e===null||$e['UUID_VALIDATION']!==$validation)throw SifException::conflict('UC116 purge binding changed.');
                if(($e['EVIDENCE_TYPE']??null)!=='SOCIAL_DISCOUNT_PROOF')throw SifException::conflict('UC116 evidence kind is not supported.');
                $this->access->assertAllowed($actor,$validation,$v['UUID_OPERATION'],$v['SUBJECT_PARTY_KEY'],'PURGE_EVIDENCE',$roles);
                // -03: always erase at the retention deadline. A discretionary
                // hold cannot extend the owner's approved retention period.
                // The manual decision must be durable. A stalled commercial
                // projection is recovered from the review and erasure journals;
                // it cannot prolong storage of the document.
                $reviewQuery=$db->prepare(
                    "SELECT * FROM discount_evidence_work "
                    . "WHERE WORK_KIND='REVIEW' AND UUID_VALIDATION=? LIMIT 2 FOR UPDATE"
                );
                $reviewQuery->execute([$validation]);
                $reviews=$reviewQuery->fetchAll(\PDO::FETCH_ASSOC);
                $resolved=in_array((string)$v['STATUS'],['APPROVED','REJECTED'],true);
                if(!$resolved || count($reviews)!==1
                    ||!in_array((string)$reviews[0]['STATUS'],['PENDING_PROJECTION','PROJECTED','DONE','AWAITING_RECONFIRMATION'],true)) {
                    throw SifException::conflict('UC116 erasure requires a durable manual review.');
                }
                if(($reviews[0]['UUID_EVIDENCE']??null)!==$evidence){
                    $administrative=DiscountEvidenceReviewRecord::decode($v,$reviews[0]);
                    if(!DiscountEvidenceReviewRecord::withoutEvidence($administrative))
                        throw SifException::conflict('UC116 erasure review is bound to another document.');
                    DiscountEvidenceReviewRecord::assertCustody($db,$v,$reviews[0],$administrative);
                }
                $work=$this->one($db,'SELECT * FROM discount_evidence_work WHERE REQUEST_ID=? FOR UPDATE',[$request]);
                $payload=json_encode(['validation'=>$validation,'evidence'=>$evidence,'ref'=>$e['STORAGE_REF'],'hash'=>$e['CONTENT_HASH'],'size'=>(int)$e['SIZE_BYTES'],'actor'=>$actor],JSON_THROW_ON_ERROR);
                $hash=hash('sha256',$payload);
                if($work!==null&&($work['WORK_KIND']!=='ERASURE'||!hash_equals($work['PAYLOAD_HASH'],$hash)))
                    throw SifException::conflict('UC116 purge journal has a different binding.');
                if($e['STORAGE_STATUS']==='DELETED') {
                    if($work===null||$work['STATUS']!=='DONE'||empty($e['DELETION_PROOF_HASH']))
                        throw SifException::conflict('UC116 deleted evidence lacks a completed journal.');
                    $db->commit();return ['uuid_evidence'=>$evidence,'deleted'=>true,'idempotency_reused'=>true];
                }
                $scheduleMissing=($e['DELETE_AFTER']??null)===null;
                if($scheduleMissing){
                    // Recover pre--03 month-end resolutions without keeping
                    // their documents indefinitely. Dry-run remains read-only.
                    $resolved=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($v['VALIDATED_AT']??''),new \DateTimeZone('UTC'));
                    if($resolved===false||$resolved->format('Y-m-d H:i:s')!==($v['VALIDATED_AT']??null)){
                        throw SifException::conflict('UC116 manual resolution date is invalid.');
                    }
                    $e['DELETE_AFTER']=DiscountEvidenceRetentionGate::dueAfterManualResolution($resolved)->format('Y-m-d H:i:s');
                }
                if(!is_string($e['DELETE_AFTER']))throw SifException::conflict('UC116 retention date is not scheduled.');
                $due=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$e['DELETE_AFTER'],new \DateTimeZone('UTC'));
                if(!$due)throw SifException::conflict('UC116 retention date is invalid.');
                $this->retention->assertEligible($v,$e,$due,$now,false);
                if($dryRun) {$db->commit();return ['uuid_evidence'=>$evidence,'eligible'=>true,'dry_run'=>true];}
                if($scheduleMissing){
                    $schedule=$db->prepare('UPDATE discount_evidence SET DELETE_AFTER=? WHERE UUID_EVIDENCE=? AND STORAGE_STATUS=\'READY\' AND DELETED_AT IS NULL AND DELETE_AFTER IS NULL');
                    $schedule->execute([$e['DELETE_AFTER'],$evidence]);
                    if($schedule->rowCount()!==1)throw SifException::conflict('UC116 retention scheduling changed concurrently.');
                }
                if($phase===0) {
                    if($work===null) {
                        // Missing bytes before a durable deletion intent are corruption,
                        // not evidence that this service performed an erasure.
                        $this->storage->verifyPrivate($e['STORAGE_REF'],$e['CONTENT_HASH'],(int)$e['SIZE_BYTES']);
                        $s=$db->prepare('INSERT INTO discount_evidence_work
                            (REQUEST_ID,WORK_KIND,UUID_VALIDATION,UUID_EVIDENCE,ACTOR_ID,PAYLOAD_HASH,PAYLOAD_JSON,STATUS)
                            VALUES (?,\'ERASURE\',?,?,?,?,?,\'PREPARED\')');
                        $s->execute([$request,$validation,$evidence,$actor,$hash,$payload]);
                    } elseif($work['STATUS']!=='PREPARED')throw SifException::conflict('UC116 purge journal is inconsistent.');
                    $db->commit();$prepared=true;continue;
                }
                if(!$prepared||$work===null||$work['STATUS']!=='PREPARED')throw SifException::conflict('UC116 erasure intent is not durable.');
                $removed=$this->storage->eraseVerified($e['STORAGE_REF'],$e['CONTENT_HASH'],(int)$e['SIZE_BYTES'],true);
                $at=$now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $proof=hash('sha256',json_encode(['request'=>$request,'binding_hash'=>$hash,'absent_at'=>$at],JSON_THROW_ON_ERROR));
                $s=$db->prepare('UPDATE discount_evidence SET STORAGE_STATUS=\'DELETED\',DELETED_AT=?,DELETION_PROOF_HASH=? WHERE UUID_EVIDENCE=? AND STORAGE_STATUS=\'READY\'');
                $s->execute([$at,$proof,$evidence]);
                if($s->rowCount()!==1)throw SifException::conflict('UC116 erasure state changed.');
                $s=$db->prepare('UPDATE discount_evidence_work SET STATUS=\'DONE\',COMPLETED_AT=? WHERE REQUEST_ID=? AND STATUS=\'PREPARED\'');
                $s->execute([$at,$request]);
                if($s->rowCount()!==1)throw SifException::conflict('UC116 erasure journal changed.');
                $db->commit();return ['uuid_evidence'=>$evidence,'deleted'=>true,'idempotency_reused'=>$removed['already_absent']];
            }catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
        }
        throw new \LogicException('UC116 purge did not complete.');
    }
    private function one(\PDO $db,string $sql,array $params): ?array
    {$s=$db->prepare($sql);$s->execute($params);$row=$s->fetch(\PDO::FETCH_ASSOC);return is_array($row)?$row:null;}
}
