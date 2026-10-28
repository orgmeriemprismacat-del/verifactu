<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * UC090 private documentary upload: durable DB PREPARED -> canonical private
 * filesystem putVerified -> DB READY. Safe retries with the SAME upload UUID.
 * No private bytes/path in fiscal records, no automatic commercial approval.
 * The caller must already have a signed authenticated staff actor and an
 * authorized, bounded local temporary source file on PAY/SIF (not a path from POST).
 */
final class LateDiscountPostpaymentProofUploadService
{
    /** @param list<string> $attachRoles Explicit backend role allowlist. */
    public function __construct(
        private DiscountEvidencePrivateStorage $storage,
        private array $attachRoles
    ) {
        if ($attachRoles === []) throw new \LogicException('UC090 proof upload roles are not configured.');
    }

    /**
     * Upload is a TWO-TRANSACTION operation since DB and filesystem are not
     * XA-atomic. If the second phase fails, PREPARED can be retried/reconciled.
     */
    public function upload(\PDO $db, array $actor, string $request, int $idInsc,
        string $payment, string $uploadId, string $localTempSource): array
    {
        if ($db->inTransaction()) throw new \LogicException('UC090 upload owns its DB transactions.');
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$uploadId)!==1
            || $idInsc < 1 || !is_file($localTempSource) || is_link($localTempSource)) {
            throw new \InvalidArgumentException('UC090 requires a real bounded upload and UUIDv4.');
        }
        $uploadId = strtolower($uploadId);
        $ref = 'discount-evidence/'.$uploadId.'.bin';
        $meta = $this->storage->inspectSource($localTempSource);
        $hash = $meta['content_hash'] ?? null;
        $mime = $meta['mime_type'] ?? null;
        $size = $meta['size_bytes'] ?? null;
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D',$hash)!==1
            || !is_int($size) || $size < 1 || $size > 2097152
            || !in_array($mime,['image/jpeg','image/png','application/pdf'],true)) {
            throw new \DomainException('UC090 attached private file is not an approved type.');
        }
        $first = $this->transaction($db,function(\PDO $db) use (
            $actor,$request,$idInsc,$payment,$uploadId,$ref,$hash,$size,$mime): array {
            $intake = $this->intake($db,$request,$idInsc,$payment);
            $who = $this->authorize($db,$actor,$intake);
            $payload = self::payload($intake,$who,$uploadId,$ref,$hash,$size,$mime);
            $old = self::one($db,'SELECT * FROM uc090_postpayment_proof_upload '
                .'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$request]);
            if ($old!==null) {
                self::assertRow($old,$payload);
                return ['reused'=>$old['STATUS']==='READY'];
            }
            $stmt=$db->prepare('INSERT INTO uc090_postpayment_proof_upload '
                .'(REQUEST_ID,UPLOAD_ID,ID_INSC,UUID_PAYMENT,DISCOUNT_TYPE,INTAKE_SOURCE_HASH,'
                .'EVIDENCE_REF,EVIDENCE_HASH,EVIDENCE_SIZE_BYTES,EVIDENCE_MIME,UPLOADED_BY,'
                .'STATUS,SNAPSHOT_HASH) VALUES (?,?,?,?,?,?,?,?,?,?,?,\'PREPARED\',?)');
            if (!$stmt instanceof \PDOStatement || !$stmt->execute([
                $request,$uploadId,$idInsc,$intake['uuid_payment'],
                $intake['requested_discount_type'],$intake['source_fingerprint'],
                $ref,$hash,$size,$mime,$who,self::digest($payload),
            ]) || $stmt->rowCount()!==1) {
                throw new \RuntimeException('UC090 private upload intent was not persisted.');
            }
            return ['reused'=>false];
        });

        // No transaction spans filesystem IO: the intent survives a process
        // crash and the same upload UUID resumes without changing source.
        if (!$first['reused']) {
            $this->storage->putVerified($localTempSource,$ref,$hash,$size);
        }
        $this->storage->verifyPrivate($ref,$hash,$size);

        $this->transaction($db,function(\PDO $db) use (
            $actor,$request,$idInsc,$payment,$uploadId,$ref,$hash,$size,$mime):void {
            $intake=$this->intake($db,$request,$idInsc,$payment);
            $who=$this->authorize($db,$actor,$intake);
            $payload=self::payload($intake,$who,$uploadId,$ref,$hash,$size,$mime);
            $row=self::one($db,'SELECT * FROM uc090_postpayment_proof_upload '
                .'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$request]);
            if ($row===null)throw new \DomainException('UC090 private upload intent vanished.');
            self::assertRow($row,$payload);
            $this->storage->verifyPrivate($ref,$hash,$size);
            if (($row['STATUS'] ?? null)==='READY') return;
            $stmt=$db->prepare("UPDATE uc090_postpayment_proof_upload SET STATUS='READY' "
                ."WHERE REQUEST_ID=? AND STATUS='PREPARED'");
            if (!$stmt instanceof \PDOStatement || !$stmt->execute([$request])
                || $stmt->rowCount()!==1) {
                throw new \RuntimeException('UC090 private proof not finalized.');
            }
        });
        return [
            'request_id'=>$request,
            'status'=>'PRIVATE_UPLOAD_READY_PENDING_ATTACHMENT',
            'upload_id'=>$uploadId, 'content_hash'=>$hash,
            'mime_type'=>$mime,'size_bytes'=>$size,
            'reused'=>$first['reused'],
            'commercial_grant_recorded'=>false,
            'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false,
        ];
    }

    /** Immutable saved intent fingerprint; does not include PREPARED/READY. */
    public static function payload(array $intake,string $who,string $uploadId,
        string $ref,string $hash,int $size,string $mime):array
    {
        return [
            'request_id'=>$intake['request_id'], 'upload_id'=>$uploadId,
            'id_insc'=>$intake['id_insc'], 'uuid_payment'=>$intake['uuid_payment'],
            'discount_type'=>$intake['requested_discount_type'],
            'intake_source_hash'=>$intake['source_fingerprint'],
            'evidence_ref'=>$ref, 'evidence_hash'=>$hash,
            'evidence_size_bytes'=>$size, 'evidence_mime'=>$mime,
            'uploaded_by'=>$who,
        ];
    }

    public static function digest(array $payload):string
    {
        return hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }

    /** Check uploaded object to prevent cross-enrollment or UC116 file reuse. */
    public static function assertRow(array $row,array $payload):void
    {
        $mapping=[
            'REQUEST_ID'=>'request_id', 'UPLOAD_ID'=>'upload_id',
            'ID_INSC'=>'id_insc','UUID_PAYMENT'=>'uuid_payment',
            'DISCOUNT_TYPE'=>'discount_type','INTAKE_SOURCE_HASH'=>'intake_source_hash',
            'EVIDENCE_REF'=>'evidence_ref','EVIDENCE_HASH'=>'evidence_hash',
            'EVIDENCE_SIZE_BYTES'=>'evidence_size_bytes','EVIDENCE_MIME'=>'evidence_mime',
            'UPLOADED_BY'=>'uploaded_by',
        ];
        foreach($mapping as $column=>$field){
            if ((string)($row[$column]??'')!==(string)$payload[$field]) {
                throw new \DomainException('UC090 private upload case/source identity changed.');
            }
        }
        if (!in_array($row['STATUS']??null,['PREPARED','READY'],true)
            || !is_string($row['SNAPSHOT_HASH']??null)
            || !hash_equals(self::digest($payload),$row['SNAPSHOT_HASH'])) {
            throw new \DomainException('UC090 immutable proof upload intent changed.');
        }
    }

    private function intake(\PDO $db,string $request,int $idInsc,string $payment):array
    {
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$idInsc);
        return (new LateDiscountPostpaymentRequestEvidenceReader())
            ->inspect($db,$request,$idInsc,$payment);
    }

    private function authorize(\PDO $db,array $actor,array $intake):string
    {
        $who=$actor['actor_id']??null;
        if(!is_string($who)||!is_array($actor['roles']??null)) {
            throw new \DomainException('UC090 proof uploader not authenticated.');
        }
        (new LateDiscountPostpaymentCaseAccess($this->attachRoles,'UC090_ATTACH_PROOF'))
            ->allowed($db,$who,$actor['roles'],$intake);
        return $who;
    }

    private function transaction(\PDO $db,\Closure $fn):mixed
    {
        if ($db->inTransaction() || !$db->beginTransaction()) {
            throw new \RuntimeException('UC090 private upload could not start a transaction.');
        }
        try {
            $result=$fn($db);
            if (!$db->commit())throw new \RuntimeException('UC090 upload commit unknown.');
            return $result;
        }catch(\Throwable $e){
            if($db->inTransaction()){
                try{$db->rollBack();}catch(\Throwable $rollback){
                    throw new \RuntimeException('UC090 private upload rollback unknown: reconcile before retry.',0,$e);
                }
            }
            throw $e;
        }
    }

    private static function one(\PDO $db,string $sql,array $args):?array
    {
        $stmt=$db->prepare($sql);
        if(!$stmt instanceof \PDOStatement||!$stmt->execute($args)) {
            throw new \RuntimeException('UC090 private upload metadata unavailable.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>1) {
            throw new \DomainException('UC090 duplicate private upload intent.');
        }
        return $rows[0]??null;
    }
}
