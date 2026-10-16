<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * UC-116 SIF-side metadata/byte coordinator. This is NOT an HTTP controller.
 * A future caller must resolve and authorize actor, subject, enrollment and
 * commercial operation on the server BEFORE invoking submit(). In particular,
 * no unsigned WEB POST field can supply an authoritative binding.
 *
 * Uses the existing discount_validation + discount_evidence schema including
 * the additive UC-111 000031 STORAGE_STATUS fields; no fiscal writes or mail.
 */
final class DiscountEvidenceSubmissionService
{
    public const EVIDENCE_TYPE = 'SOCIAL_DISCOUNT_PROOF';
    public const PURPOSE_CODE = 'DISCOUNT_VALIDATION';

    /** @var array<string,true> */
    private array $allowedDiscountTypes = [];

    /** @param list<string> $allowedDiscountTypes Verified SIF rule types, never browser values. */
    public function __construct(
        private UuidGenerator $uuids,
        private DiscountEvidencePrivateStorage $storage,
        array $allowedDiscountTypes,
        private string $retentionPolicyCode
    ) {
        if ($allowedDiscountTypes === [] || trim($retentionPolicyCode) === ''
            || strlen($retentionPolicyCode) > 60) {
            throw SifException::validation('UC-116 evidence policy is not configured.');
        }
        foreach ($allowedDiscountTypes as $type) {
            if ($type === '' || strlen($type) > 40) {
                throw SifException::validation('UC-116 evidence discount type policy is invalid.');
            }
            $this->allowedDiscountTypes[$type] = true;
        }
    }

    /**
     * @return array{uuid_evidence:string,uuid_validation:string,content_hash:string,mime_type:string,size_bytes:int,storage_status:string,idempotency_reused:bool}
     */
    public function submit(
        \PDO $db,
        string $uuidValidation,
        string $uuidOperation,
        string $subjectPartyKey,
        string $actorId,
        string $sourceLocalPath,
        string $uploadIdempotencyKey
    ): array {
        if ($db->inTransaction()) {
            throw new \LogicException('UC-116 storage must own its DB transactions.');
        }
        foreach ([
            'uuid_validation' => $uuidValidation,
            'uuid_operation' => $uuidOperation,
            'subject_party_key' => $subjectPartyKey,
            'actor_id' => $actorId,
            'idempotency_key' => $uploadIdempotencyKey,
        ] as $field => $value) {
            if (trim($value) === '') {
                throw SifException::validation('UC-116 missing internal evidence context: ' . $field);
            }
        }
        if (strlen($subjectPartyKey) > 100 || strlen($actorId) > 100
            || strlen($uploadIdempotencyKey) > 140
            || preg_match('/^[A-Za-z0-9._:-]{8,140}$/D', $uploadIdempotencyKey) !== 1
        ) {
            throw SifException::validation('UC-116 internal evidence context is malformed.');
        }
        $meta = $this->storage->inspectSource($sourceLocalPath);
        $row = $this->prepare($db, $uuidValidation, $uuidOperation,
            $subjectPartyKey, $actorId, $uploadIdempotencyKey, $meta);

        $storageRef = (string) $row['STORAGE_REF'];
        $uuidEvidence = (string) $row['UUID_EVIDENCE'];
        $reused = (string) $row['STORAGE_STATUS'] === 'READY';
        if ($reused) {
            $this->storage->verifyPrivate($storageRef, $meta['content_hash'], $meta['size_bytes']);
        } else {
            try {
                $this->storage->putVerified(
                    $sourceLocalPath, $storageRef, $meta['content_hash'], $meta['size_bytes']
                );
            } catch (\Throwable $error) {
                $this->markFailed($db, $uuidEvidence);
                throw $error;
            }
        }

        $db->beginTransaction();
        try {
            // Physical storage occurs between transactions. Re-lock the parent
            // first, then the evidence: a concurrent decision/deletion must not
            // be overwritten with READY or reported as a successful upload.
            $this->assertPendingOwner($db, $uuidValidation, $uuidOperation, $subjectPartyKey);
            $current = $this->one($db,
                'SELECT * FROM discount_evidence WHERE UUID_EVIDENCE=? FOR UPDATE', [$uuidEvidence]);
            if ($current === null || (string) $current['STORAGE_REF'] !== $storageRef) {
                throw SifException::conflict('UC-116 evidence binding changed during private storage.');
            }
            $this->assertReusableEvidence($current, $uuidValidation, $actorId, $meta);
            $stmt = $db->prepare(
                "UPDATE discount_evidence SET STORAGE_STATUS='READY',
                    STORED_AT=UTC_TIMESTAMP(), STORAGE_FAILED_AT=NULL,
                    LAST_STORAGE_ERROR_CODE=NULL
                 WHERE UUID_EVIDENCE=? AND STORAGE_STATUS IN ('PREPARED','FAILED')"
            );
            $stmt->execute([$uuidEvidence]);
            if ($stmt->rowCount() !== 1) {
                $current = $this->one($db,
                    'SELECT * FROM discount_evidence WHERE UUID_EVIDENCE=? FOR UPDATE', [$uuidEvidence]);
                if ($current === null || (string) $current['STORAGE_STATUS'] !== 'READY') {
                    throw SifException::conflict('UC-116 evidence status changed during private storage.');
                }
            }
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $ready = $this->one($db, 'SELECT * FROM discount_evidence WHERE UUID_EVIDENCE=?', [$uuidEvidence]);
        if ($ready === null || (string) $ready['STORAGE_STATUS'] !== 'READY') {
            throw SifException::conflict('UC-116 private evidence metadata is not ready.');
        }
        $this->storage->verifyPrivate($storageRef, $meta['content_hash'], $meta['size_bytes']);
        return $this->result($ready, $reused);
    }

    /** @param array{content_hash:string,mime_type:string,size_bytes:int} $meta */
    private function prepare(\PDO $db, string $validation, string $operation,
        string $subject, string $actor, string $key, array $meta): array
    {
        $db->beginTransaction();
        try {
            $this->assertPendingOwner($db, $validation, $operation, $subject);
            $existing = $this->one($db,
                'SELECT * FROM discount_evidence WHERE UPLOAD_IDEMPOTENCY_KEY=? FOR UPDATE', [$key]);
            if ($existing === null) {
                $existing = $this->one($db,
                    'SELECT * FROM discount_evidence WHERE UUID_VALIDATION=? AND CONTENT_HASH=? FOR UPDATE',
                    [$validation, $meta['content_hash']]);
            }
            if ($existing !== null) {
                $this->assertReusableEvidence($existing, $validation, $actor, $meta);
                $db->commit();
                return $existing;
            }
            $uuidEvidence = $this->uuids->generate();
            $storageRef = 'discount-evidence/' . strtolower($uuidEvidence) . '.bin';
            $stmt = $db->prepare(
                "INSERT INTO discount_evidence (
                    UUID_EVIDENCE, UUID_VALIDATION, EVIDENCE_TYPE, STORAGE_REF,
                    CONTENT_HASH, MIME_TYPE, SIZE_BYTES, ACCESS_CLASSIFICATION,
                    PURPOSE_CODE, RETENTION_POLICY_CODE, DELETE_AFTER, UPLOADED_BY,
                    STORAGE_STATUS, UPLOAD_IDEMPOTENCY_KEY
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, 'RESTRICTED', ?, ?, NULL, ?, 'PREPARED', ?)"
            );
            $stmt->execute([
                $uuidEvidence, $validation, self::EVIDENCE_TYPE, $storageRef,
                $meta['content_hash'], $meta['mime_type'], $meta['size_bytes'],
                self::PURPOSE_CODE, $this->retentionPolicyCode, $actor, $key,
            ]);
            $db->commit();
            return [
                'UUID_EVIDENCE' => $uuidEvidence,
                'UUID_VALIDATION' => $validation,
                'STORAGE_REF' => $storageRef,
                'CONTENT_HASH' => $meta['content_hash'],
                'MIME_TYPE' => $meta['mime_type'],
                'SIZE_BYTES' => $meta['size_bytes'],
                'STORAGE_STATUS' => 'PREPARED',
            ];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    private function assertPendingOwner(\PDO $db, string $validation, string $operation, string $subject): void
    {
        $owner = $this->one($db,
            'SELECT UUID_VALIDATION, UUID_OPERATION, SUBJECT_PARTY_KEY, DISCOUNT_TYPE, STATUS
             FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE', [$validation]);
        if ($owner === null || (string) $owner['UUID_OPERATION'] !== $operation
            || (string) $owner['SUBJECT_PARTY_KEY'] !== $subject
            || !isset($this->allowedDiscountTypes[(string) $owner['DISCOUNT_TYPE']])
            || (string) $owner['STATUS'] !== 'PENDING'
        ) {
            throw SifException::conflict('UC-116 validation is not pending for this internal subject and operation.');
        }
    }

    /** @param array{content_hash:string,mime_type:string,size_bytes:int} $meta */
    private function assertReusableEvidence(array $existing, string $validation, string $actor, array $meta): void
    {
        if ((string) $existing['UUID_VALIDATION'] !== $validation
            || (string) $existing['UPLOADED_BY'] !== $actor
            || (string) $existing['EVIDENCE_TYPE'] !== self::EVIDENCE_TYPE
            || (string) $existing['PURPOSE_CODE'] !== self::PURPOSE_CODE
            || (string) $existing['RETENTION_POLICY_CODE'] !== $this->retentionPolicyCode
            || (string) $existing['ACCESS_CLASSIFICATION'] !== 'RESTRICTED'
            || !array_key_exists('DELETE_AFTER', $existing) || $existing['DELETE_AFTER'] !== null
            || !array_key_exists('DELETED_AT', $existing) || $existing['DELETED_AT'] !== null
            || !array_key_exists('DELETION_PROOF_HASH', $existing) || $existing['DELETION_PROOF_HASH'] !== null
            || (string) $existing['CONTENT_HASH'] !== $meta['content_hash']
            || strtolower((string) $existing['MIME_TYPE']) !== $meta['mime_type']
            || (int) $existing['SIZE_BYTES'] !== $meta['size_bytes']
            || !in_array((string) $existing['STORAGE_STATUS'], ['PREPARED', 'FAILED', 'READY'], true)
        ) {
            throw SifException::conflict('UC-116 evidence retry conflicts with an existing record.');
        }
    }

    private function markFailed(\PDO $db, string $evidence): void
    {
        $stmt = $db->prepare(
            "UPDATE discount_evidence SET STORAGE_STATUS='FAILED',
                STORED_AT=NULL, STORAGE_FAILED_AT=UTC_TIMESTAMP(),
                LAST_STORAGE_ERROR_CODE='PRIVATE_STORAGE_WRITE_FAILED'
             WHERE UUID_EVIDENCE=? AND STORAGE_STATUS IN ('PREPARED','FAILED')"
        );
        $stmt->execute([$evidence]);
    }

    /** @return array<string,mixed>|null */
    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function result(array $row, bool $reused): array
    {
        return [
            'uuid_evidence' => (string) $row['UUID_EVIDENCE'],
            'uuid_validation' => (string) $row['UUID_VALIDATION'],
            'content_hash' => (string) $row['CONTENT_HASH'],
            'mime_type' => (string) $row['MIME_TYPE'],
            'size_bytes' => (int) $row['SIZE_BYTES'],
            'storage_status' => (string) $row['STORAGE_STATUS'],
            'idempotency_reused' => $reused,
        ];
    }
}

