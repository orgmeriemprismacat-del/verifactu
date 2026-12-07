<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Service/DiscountEvidenceIntegrityInspector.php';

use Prisma\Sif\Service\DiscountEvidenceIntegrityInspector;

$tests = 0;
function check(bool $condition, string $message): void
{
    global $tests;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    $tests++;
}
function present(array $result, string $bucket, string $code): bool
{
    return in_array($code, $result[$bucket], true);
}

$service = new DiscountEvidenceIntegrityInspector(['5', '6', '7', '8'], 'UC116_3M_FROM_MANUAL_RESOLUTION_V1');
$uuid = '00000000-0000-4000-8000-000000000116';
$proofId = '00000000-0000-4000-8000-000000000117';
$hash = str_repeat('a', 64);
$case = [
    'UUID_VALIDATION' => $uuid,
    'UUID_OPERATION' => 'op-123',
    'SUBJECT_PARTY_KEY' => 'synthetic-party',
    'DISCOUNT_TYPE' => '5',
    'STATUS' => 'PENDING',
    'VALIDATED_AT' => null,
    'VALIDATED_BY' => null,
];
$proof = [
    'UUID_EVIDENCE' => $proofId,
    'UUID_VALIDATION' => $uuid,
    'EVIDENCE_TYPE' => 'SOCIAL_DISCOUNT_PROOF',
    'STORAGE_STATUS' => 'READY',
    'STORAGE_REF' => 'discount-evidence/' . $proofId . '.bin',
    'CONTENT_HASH' => $hash,
    'MIME_TYPE' => 'application/pdf',
    'SIZE_BYTES' => 123,
    'STORED_AT' => '2026-10-16 00:00:00',
    'ACCESS_CLASSIFICATION' => 'RESTRICTED',
    'PURPOSE_CODE' => 'DISCOUNT_VALIDATION',
    'RETENTION_POLICY_CODE' => 'UC116_3M_FROM_MANUAL_RESOLUTION_V1',
    'DELETE_AFTER' => null,
    'DELETED_AT' => null,
    'DELETION_PROOF_HASH' => null,
];
$work = [
    'UUID_VALIDATION' => $uuid,
    'UUID_EVIDENCE' => $proofId,
    'WORK_KIND' => 'REVIEW',
    'STATUS' => 'PENDING_PROJECTION',
];
$verify = static fn (string $ref, string $expectedHash, int $size): array => [
    'content_hash' => $expectedHash, 'size_bytes' => $size, 'mime_type' => 'application/pdf',
];

$r = $service->inspect($case, [$proof], [], [], $verify);
check($r['blockers'] === [] && $r['follow_up'] === [], 'pending with verified single READY proof');
check($r['ready_seen'] === 1 && $r['bytes_verified'] === 1, 'exact bytes verification coverage');
$r = $service->inspect($case, [$proof], [], []);
check($r['bytes_verified'] === 0 && $r['ready_seen'] === 1, 'without optional byte verification coverage is not invented');
$r = $service->inspect($case, [], [], []);
check(present($r, 'follow_up', 'PENDING_WITHOUT_EVIDENCE'), 'pending can have no proof without fake approval');
$r = $service->inspect($case, [$proof, array_replace($proof, ['UUID_EVIDENCE' => 'extra'])], [], []);
check(present($r, 'blockers', 'MULTIPLE_ACTIVE_EVIDENCE_VERSIONS'), 'multiple active versions need reconciliation');
$r = $service->inspect($case, [array_replace($proof, ['STORAGE_STATUS' => 'PREPARED'])], [], []);
check(present($r, 'follow_up', 'STORAGE_RECOVERY_OR_LEGACY_REVIEW'), 'prepared bytes need review');
$r = $service->inspect($case, [array_replace($proof, ['STORAGE_STATUS' => 'FAILED'])], [], []);
check(present($r, 'follow_up', 'STORAGE_RECOVERY_OR_LEGACY_REVIEW'), 'failed bytes need review');
$r = $service->inspect($case, [array_replace($proof, ['STORAGE_STATUS' => 'LEGACY_UNVERIFIED'])], [], []);
check(present($r, 'follow_up', 'STORAGE_RECOVERY_OR_LEGACY_REVIEW'), 'legacy status is not trusted custody');
$r = $service->inspect($case, [$proof], [], [], static fn (): array => [
    'content_hash' => str_repeat('b', 64), 'size_bytes' => 123, 'mime_type' => 'application/pdf',
]);
check(present($r, 'blockers', 'PRIVATE_BYTES_INTEGRITY_UNVERIFIED'), 'hash mismatch fails closed');
$r = $service->inspect($case, [$proof], [], [], static function (): array { throw new RuntimeException('synthetic fail'); });
check(present($r, 'blockers', 'PRIVATE_BYTES_INTEGRITY_UNVERIFIED'), 'IO failure has generic issue code');
$r = $service->inspect($case, [array_replace($proof, ['CONTENT_HASH' => 'bad'])], [], [], $verify);
check(present($r, 'blockers', 'READY_METADATA_INVALID'), 'malformed digest');
$r = $service->inspect($case, [array_replace($proof, ['STORAGE_REF' => '../other.pdf'])], [], []);
check(present($r, 'blockers', 'READY_METADATA_INVALID'), 'noncanonical storage ref');
$r = $service->inspect($case, [array_replace($proof, ['MIME_TYPE' => 'text/html'])], [], []);
check(present($r, 'blockers', 'READY_METADATA_INVALID'), 'unapproved MIME metadata');
$r = $service->inspect($case, [array_replace($proof, ['RETENTION_POLICY_CODE' => 'wrong'])], [], []);
check(present($r, 'blockers', 'READY_METADATA_INVALID'), 'wrong retention policy');
$r = $service->inspect($case, [array_replace($proof, ['DELETE_AFTER' => '2027-01-16 00:00:00'])], [], []);
check(present($r, 'blockers', 'PENDING_RETENTION_DATE_CONFLICT'), 'pending cannot schedule expiry');
$r = $service->inspect($case, [array_replace($proof, ['STORAGE_STATUS' => 'READY', 'DELETED_AT' => '2026-10-16 00:00:00'])], [], []);
check(present($r, 'blockers', 'EVIDENCE_DELETED_DATE_CONFLICT'), 'ready with deleted date is inconsistent');
$r = $service->inspect($case, [array_replace($proof, ['STORAGE_STATUS' => 'UNKNOWN'])], [], []);
check(present($r, 'blockers', 'STORAGE_STATE_UNRECOGNIZED'), 'unknown status is not silently healthy');

$resolved = array_replace($case, [
    'STATUS' => 'APPROVED', 'VALIDATED_AT' => '2026-10-16 00:00:00', 'VALIDATED_BY' => 'secretary-synthetic',
]);
$r = $service->inspect($resolved, [$proof], [$work], []);
check(present($r, 'follow_up', 'COMMERCIAL_PROJECTION_PENDING'), 'resolution is not commercial application');
check(present($r, 'follow_up', 'RETENTION_DEADLINE_REVIEW'), 'due date needs policy review');
$r = $service->inspect($resolved, [$proof], [], []);
check(present($r, 'follow_up', 'HISTORICAL_DECISION_PROVENANCE_REVIEW'), 'unknown legacy review not assumed lost');
$r = $service->inspect($case, [$proof], [$work], []);
check(present($r, 'blockers', 'REVIEW_JOB_PENDING_CASE_CONFLICT'), 'review work does not match pending case');
$r = $service->inspect($resolved, [$proof], [$work, $work], []);
check(present($r, 'blockers', 'MULTIPLE_REVIEW_JOBS'), 'multiple review work entries');
$r = $service->inspect($resolved, [$proof], [array_replace($work, ['UUID_VALIDATION' => 'other'])], []);
check(present($r, 'blockers', 'WORK_EVIDENCE_BINDING_INVALID'), 'foreign work is blocked');
$r = $service->inspect($resolved, [$proof], [array_replace($work, ['WORK_KIND' => 'ERASURE', 'STATUS' => 'PREPARED'])], []);
check(present($r, 'follow_up', 'ERASURE_JOURNAL_RECOVERY'), 'journal is durable but not completion');
$r = $service->inspect($resolved, [$proof], [array_replace($work, ['WORK_KIND' => 'ERASURE', 'STATUS' => 'DONE'])], []);
check(present($r, 'blockers', 'ERASURE_COMPLETION_STATE_MISMATCH'), 'completed erasure requires deleted row');
$r = $service->inspect($resolved, [$proof], [$work], [['UUID_EVIDENCE' => $proofId, 'RELEASED_AT' => null]]);
check(present($r, 'follow_up', 'ACTIVE_RETENTION_HOLD'), 'hold is never silently ignored');
$r = $service->inspect($resolved, [$proof], [$work], [['UUID_EVIDENCE' => 'other', 'RELEASED_AT' => null]]);
check(present($r, 'blockers', 'HOLD_EVIDENCE_BINDING_INVALID'), 'foreign hold flagged');
$r = $service->inspect($resolved, [array_replace($proof, [
    'STORAGE_STATUS' => 'DELETED', 'DELETED_AT' => '2026-10-16 00:00:00', 'DELETION_PROOF_HASH' => null,
])], [$work], []);
check(present($r, 'blockers', 'DELETION_TOMBSTONE_INVALID'), 'tombstone without proof not accepted');
$erasedAt = '2027-01-16 00:00:00';
$erasureRequest = 'uc116-erase:' . $proofId;
$bindingHash = str_repeat('c',64);
$erasureProof = hash('sha256',json_encode([
    'request'=>$erasureRequest,'binding_hash'=>$bindingHash,'absent_at'=>$erasedAt,
],JSON_THROW_ON_ERROR));
$deleted = array_replace($proof, [
    'STORAGE_STATUS'=>'DELETED','DELETED_AT'=>$erasedAt,
    'DELETION_PROOF_HASH'=>$erasureProof,
]);
$erasure = [
    'REQUEST_ID'=>$erasureRequest,
    'UUID_VALIDATION'=>$uuid,'UUID_EVIDENCE'=>$proofId,
    'WORK_KIND'=>'ERASURE','STATUS'=>'DONE',
    'PAYLOAD_HASH'=>$bindingHash,'COMPLETED_AT'=>$erasedAt,
];
$r=$service->inspect($resolved,[$deleted],[$work],[]);
check(present($r,'blockers','ERASURE_JOURNAL_MISSING_OR_AMBIGUOUS'),
    'DELETED row without durable ERASURE/DONE is a blocker');
$r=$service->inspect($resolved,[$deleted],[$work,$erasure],[]);
check(!present($r,'blockers','ERASURE_JOURNAL_MISSING_OR_AMBIGUOUS')
    && !present($r,'blockers','ERASURE_JOURNAL_BINDING_INVALID')
    && !present($r,'blockers','ERASURE_JOURNAL_PROOF_MISMATCH'),
    'matching completed erasure proof is accepted');
$r=$service->inspect($resolved,[$deleted],[$work,$erasure,$erasure],[]);
check(present($r,'blockers','ERASURE_JOURNAL_MISSING_OR_AMBIGUOUS'),
    'two completed erasure journals cannot prove one deletion');
foreach ([
    ['STATUS','PREPARED'],
    ['REQUEST_ID','uc116-erase:different'],
    ['PAYLOAD_HASH',str_repeat('d',64)],
    ['COMPLETED_AT','2027-01-16 00:00:01'],
    ['UUID_VALIDATION','different'],
    ['UUID_EVIDENCE','different'],
] as [$field,$value]) {
    $altered=$erasure;$altered[$field]=$value;
    $r=$service->inspect($resolved,[$deleted],[$work,$altered],[]);
    check(
        present($r,'blockers','ERASURE_JOURNAL_BINDING_INVALID')
            || present($r,'blockers','ERASURE_JOURNAL_MISSING_OR_AMBIGUOUS'),
        'altered erasure journal '.$field.' must block'
    );
}
$brokenDeleted=$deleted;$brokenDeleted['DELETION_PROOF_HASH']=str_repeat('d',64);
$r=$service->inspect($resolved,[$brokenDeleted],[$work,$erasure],[]);
check(present($r,'blockers','ERASURE_JOURNAL_PROOF_MISMATCH'),
    'forged but well-formed deletion digest cannot pass');
$r = $service->inspect($resolved, [array_replace($proof, ['UUID_VALIDATION' => 'other'])], [], []);
check(present($r, 'blockers', 'EVIDENCE_BINDING_INVALID'), 'evidence may not change parent');
$r = $service->inspect(array_replace($case, ['UUID_OPERATION' => '']), [$proof], [], []);
check(present($r, 'blockers', 'CASE_BINDING_INVALID'), 'missing authoritative operation');
$r = $service->inspect(array_replace($case, ['STATUS' => 'mystery']), [$proof], [], []);
check(present($r, 'blockers', 'CASE_STATUS_UNRECOGNIZED'), 'unknown case status');
$thrown = false;
try { new DiscountEvidenceIntegrityInspector([], 'policy'); } catch (InvalidArgumentException $e) { $thrown = true; }
check($thrown, 'missing policy rejected');

print "UC116 integrity inspection: {$tests} PASS / 0 FAIL\n";
