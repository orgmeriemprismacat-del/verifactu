<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-116 read-only triage of documentary discount evidence.
 * The result contains issue CODES ONLY, never people, UUIDs, file paths or hashes.
 * It cannot approve a discount, change a price or authorize erasure.
 */
final class DiscountEvidenceIntegrityInspector
{
    /** @var array<string,true> */
    private array $types = [];

    /** @param list<string> $discountTypes Trusted SIF config, not a browser field. */
    public function __construct(array $discountTypes, private string $retentionPolicyCode)
    {
        if ($discountTypes === [] || $retentionPolicyCode === '') {
            throw new \InvalidArgumentException('UC116 diagnostic policy is missing.');
        }
        foreach ($discountTypes as $type) {
            if (!is_string($type) || $type === '') {
                throw new \InvalidArgumentException('UC116 diagnostic discount category is invalid.');
            }
            $this->types[$type] = true;
        }
    }

    /**
     * @param array<string,mixed> $validation Authoritative discount_validation row.
     * @param list<array<string,mixed>> $evidence discount_evidence rows for this validation.
     * @param list<array<string,mixed>> $work discount_evidence_work rows for this validation.
     * @param list<array<string,mixed>> $holds discount_evidence_hold rows for this validation.
     * @param null|callable(string,string,int):array<string,mixed> $verifyPrivate
     *   Optional trusted storage integrity check; NEVER a public path lookup.
     * @return array{blockers:list<string>,follow_up:list<string>,ready_seen:int,bytes_verified:int}
     */
    public function inspect(
        array $validation,
        array $evidence,
        array $work,
        array $holds,
        ?callable $verifyPrivate = null
    ): array {
        $blockers = [];
        $followUp = [];
        $validationId = (string) ($validation['UUID_VALIDATION'] ?? '');
        $state = (string) ($validation['STATUS'] ?? '');
        $readySeen = 0;
        $verified = 0;
        if ($validationId === '' || !isset($this->types[(string) ($validation['DISCOUNT_TYPE'] ?? '')])
            || (string) ($validation['UUID_OPERATION'] ?? '') === ''
            || (string) ($validation['SUBJECT_PARTY_KEY'] ?? '') === '') {
            $blockers[] = 'CASE_BINDING_INVALID';
        }
        if (!in_array($state, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
            $blockers[] = 'CASE_STATUS_UNRECOGNIZED';
        }
        if (in_array($state, ['APPROVED', 'REJECTED'], true)
            && (empty($validation['VALIDATED_AT']) || empty($validation['VALIDATED_BY']))) {
            $blockers[] = 'DECISION_AUDIT_MISSING';
        }
        $active = 0;
        $evidenceIds = [];
        $deletedEvidence = [];
        foreach ($evidence as $proof) {
            $id = (string) ($proof['UUID_EVIDENCE'] ?? '');
            $status = (string) ($proof['STORAGE_STATUS'] ?? '');
            $deleted = $proof['DELETED_AT'] ?? null;
            if ($id === '' || (string) ($proof['UUID_VALIDATION'] ?? '') !== $validationId
                || (string) ($proof['EVIDENCE_TYPE'] ?? '') !== 'SOCIAL_DISCOUNT_PROOF') {
                $blockers[] = 'EVIDENCE_BINDING_INVALID';
            }
            if ($id !== '') {
                $evidenceIds[$id] = true;
            }
            if ($status === 'DELETED') {
                if (empty($deleted) || !preg_match('/^[a-f0-9]{64}$/D', (string) ($proof['DELETION_PROOF_HASH'] ?? ''))) {
                    $blockers[] = 'DELETION_TOMBSTONE_INVALID';
                }
                if ($id !== '') {
                    $deletedEvidence[$id] = [
                        'deleted_at' => $deleted,
                        'proof_hash' => (string) ($proof['DELETION_PROOF_HASH'] ?? ''),
                    ];
                }
                continue;
            }
            if ($deleted !== null) {
                $blockers[] = 'EVIDENCE_DELETED_DATE_CONFLICT';
            }
            $active++;
            if (in_array($status, ['PREPARED', 'FAILED', 'LEGACY_UNVERIFIED'], true)) {
                $followUp[] = 'STORAGE_RECOVERY_OR_LEGACY_REVIEW';
            } elseif ($status !== 'READY') {
                $blockers[] = 'STORAGE_STATE_UNRECOGNIZED';
            }
            if ($status !== 'READY') {
                continue;
            }
            $readySeen++;
            $ref = (string) ($proof['STORAGE_REF'] ?? '');
            $hash = (string) ($proof['CONTENT_HASH'] ?? '');
            $size = (int) ($proof['SIZE_BYTES'] ?? 0);
            $mime = (string) ($proof['MIME_TYPE'] ?? '');
            if (empty($proof['STORED_AT']) || $size < 1
                || !preg_match('/^discount-evidence\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.bin$/D', $ref)
                || !in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)
                || !preg_match('/^[a-f0-9]{64}$/D', $hash)
                || (string) ($proof['ACCESS_CLASSIFICATION'] ?? '') !== 'RESTRICTED'
                || (string) ($proof['PURPOSE_CODE'] ?? '') !== 'DISCOUNT_VALIDATION'
                || (string) ($proof['RETENTION_POLICY_CODE'] ?? '') !== $this->retentionPolicyCode) {
                $blockers[] = 'READY_METADATA_INVALID';
                continue;
            }
            if ($state === 'PENDING' && ($proof['DELETE_AFTER'] ?? null) !== null) {
                $blockers[] = 'PENDING_RETENTION_DATE_CONFLICT';
            }
            if (in_array($state, ['APPROVED', 'REJECTED'], true)
                && ($proof['DELETE_AFTER'] ?? null) === null) {
                $followUp[] = 'RETENTION_DEADLINE_REVIEW';
            }
            if ($verifyPrivate !== null) {
                try {
                    $observed = $verifyPrivate($ref, $hash, $size);
                    if (!is_array($observed)
                        || ($observed['content_hash'] ?? null) !== $hash
                        || ($observed['size_bytes'] ?? null) !== $size
                        || ($observed['mime_type'] ?? null) !== $mime) {
                        $blockers[] = 'PRIVATE_BYTES_INTEGRITY_UNVERIFIED';
                    } else {
                        $verified++;
                    }
                } catch (\Throwable $ignored) {
                    $blockers[] = 'PRIVATE_BYTES_INTEGRITY_UNVERIFIED';
                }
            }
        }
        if ($active > 1) {
            $blockers[] = 'MULTIPLE_ACTIVE_EVIDENCE_VERSIONS';
        }
        if ($state === 'PENDING' && $active === 0) {
            $followUp[] = 'PENDING_WITHOUT_EVIDENCE';
        }
        $reviews = 0;
        $erasures = [];
        foreach ($work as $job) {
            $kind = (string) ($job['WORK_KIND'] ?? '');
            $jobEvidenceId = (string) ($job['UUID_EVIDENCE'] ?? '');
            if ((string) ($job['UUID_VALIDATION'] ?? '') !== $validationId
                || !isset($evidenceIds[$jobEvidenceId])) {
                $blockers[] = 'WORK_EVIDENCE_BINDING_INVALID';
            }
            if ($kind === 'REVIEW') {
                $reviews++;
                if ($state === 'PENDING') {
                    $blockers[] = 'REVIEW_JOB_PENDING_CASE_CONFLICT';
                }
                if ((string) ($job['STATUS'] ?? '') === 'PENDING_PROJECTION') {
                    $followUp[] = 'COMMERCIAL_PROJECTION_PENDING';
                }
            } elseif ($kind === 'ERASURE') {
                if ($jobEvidenceId !== '') {
                    $erasures[$jobEvidenceId][] = $job;
                }
                if ((string) ($job['STATUS'] ?? '') === 'PREPARED') {
                    $followUp[] = 'ERASURE_JOURNAL_RECOVERY';
                } elseif ((string) ($job['STATUS'] ?? '') === 'DONE') {
                    $matching = false;
                    foreach ($evidence as $proof) {
                        if (($proof['UUID_EVIDENCE'] ?? null) === $jobEvidenceId
                            && ($proof['STORAGE_STATUS'] ?? null) === 'DELETED') {
                            $matching = true;
                            break;
                        }
                    }
                    if (!$matching) {
                        $blockers[] = 'ERASURE_COMPLETION_STATE_MISMATCH';
                    }
                }
            } else {
                $blockers[] = 'WORK_KIND_UNRECOGNIZED';
            }
        }
        foreach ($deletedEvidence as $proofId => $deletedRow) {
            $jobs = $erasures[$proofId] ?? [];
            if (count($jobs) !== 1) {
                $blockers[] = 'ERASURE_JOURNAL_MISSING_OR_AMBIGUOUS';
                continue;
            }
            $job = $jobs[0];
            $request = 'uc116-erase:' . $proofId;
            $bindingHash = (string) ($job['PAYLOAD_HASH'] ?? '');
            $completedAt = (string) ($job['COMPLETED_AT'] ?? '');
            $deletedAt = (string) ($deletedRow['deleted_at'] ?? '');
            if (($job['STATUS'] ?? null) !== 'DONE'
                || (string) ($job['REQUEST_ID'] ?? '') !== $request
                || (string) ($job['UUID_VALIDATION'] ?? '') !== $validationId
                || (string) ($job['UUID_EVIDENCE'] ?? '') !== $proofId
                || !preg_match('/^[a-f0-9]{64}$/D', $bindingHash)
                || $completedAt === '' || $deletedAt === ''
                || $completedAt !== $deletedAt) {
                $blockers[] = 'ERASURE_JOURNAL_BINDING_INVALID';
                continue;
            }
            $expected = hash('sha256', json_encode([
                'request' => $request,
                'binding_hash' => $bindingHash,
                'absent_at' => $deletedAt,
            ], JSON_THROW_ON_ERROR));
            if (!hash_equals($expected, (string) ($deletedRow['proof_hash'] ?? ''))) {
                $blockers[] = 'ERASURE_JOURNAL_PROOF_MISMATCH';
            }
        }
        if ($reviews > 1) {
            $blockers[] = 'MULTIPLE_REVIEW_JOBS';
        }
        if ($reviews === 0 && in_array($state, ['APPROVED', 'REJECTED'], true)) {
            // May be a historical decision, not automatically missing data.
            $followUp[] = 'HISTORICAL_DECISION_PROVENANCE_REVIEW';
        }
        foreach ($holds as $hold) {
            if (!isset($evidenceIds[(string) ($hold['UUID_EVIDENCE'] ?? '')])) {
                $blockers[] = 'HOLD_EVIDENCE_BINDING_INVALID';
            } elseif (($hold['RELEASED_AT'] ?? null) === null) {
                $followUp[] = 'ACTIVE_RETENTION_HOLD';
            }
        }
        $blockers = array_values(array_unique($blockers));
        $followUp = array_values(array_unique($followUp));
        sort($blockers, SORT_STRING);
        sort($followUp, SORT_STRING);
        return [
            'blockers' => $blockers,
            'follow_up' => $followUp,
            'ready_seen' => $readySeen,
            'bytes_verified' => $verified,
        ];
    }
}
