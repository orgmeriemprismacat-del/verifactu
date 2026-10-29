<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A completed manual review survives verified retention erasure, never an unexplained missing file. */
final class DiscountEvidenceReviewedCustody
{
    public static function assertReviewed(
        \PDO $db, array $case, array $evidence, string $expectedContentHash, bool $lock = true
    ): void {
        if (($evidence['ACCESS_CLASSIFICATION'] ?? null) !== 'RESTRICTED'
            || !preg_match('/^[a-f0-9]{64}$/D', $expectedContentHash)
            || !is_string($evidence['CONTENT_HASH'] ?? null)
            || !hash_equals($expectedContentHash, $evidence['CONTENT_HASH'])) {
            throw SifException::conflict('Reviewed evidence custody or content binding changed.');
        }
        if (($evidence['STORAGE_STATUS'] ?? null) === 'READY'
            && in_array($evidence['DELETED_AT'] ?? null, [null, ''], true)
            && in_array($evidence['DELETION_PROOF_HASH'] ?? null, [null, ''], true)) {
            return;
        }
        $validation = (string)($case['UUID_VALIDATION'] ?? '');
        if (($evidence['STORAGE_STATUS'] ?? null) !== 'DELETED'
            || $validation === '' || ($evidence['UUID_VALIDATION'] ?? null) !== $validation
            || !in_array($case['STATUS'] ?? null, ['APPROVED', 'REJECTED'], true)
            || trim((string)($case['VALIDATED_BY'] ?? '')) === ''
            || empty($case['VALIDATED_AT'])) {
            throw SifException::conflict('Reviewed evidence has no completed custody lineage.');
        }
        try {
            $stmt = $db->prepare('SELECT * FROM discount_evidence_work WHERE REQUEST_ID=? AND WORK_KIND=\'ERASURE\''
                . ($lock ? ' FOR UPDATE' : ''));
            if ($stmt === false || $stmt->execute(['uc116-erase:'.($evidence['UUID_EVIDENCE'] ?? '')]) !== true) {
                throw SifException::unavailable('Reviewed evidence erasure lookup unavailable.');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000','02000'], true)) {
                throw SifException::unavailable('Reviewed evidence erasure lookup unavailable.');
            }
            if (count($rows) !== 1) {
                throw SifException::conflict('Reviewed evidence erasure journal missing or ambiguous.');
            }
        } catch (\PDOException $error) {
            throw SifException::unavailable('Reviewed evidence erasure lookup unavailable.');
        }
        $erasure = $rows[0];
        DiscountEvidenceCheckoutProvenancePolicy::assertErasureProof($evidence, $erasure, $validation);
        // Reconstruct the durable deletion intent as written by the purge service.
        $binding = json_encode([
            'validation'=>$validation, 'evidence'=>$evidence['UUID_EVIDENCE'],
            'ref'=>$evidence['STORAGE_REF'] ?? null, 'hash'=>$evidence['CONTENT_HASH'],
            'size'=>(int)($evidence['SIZE_BYTES'] ?? 0), 'actor'=>$erasure['ACTOR_ID'] ?? null,
        ], JSON_THROW_ON_ERROR);
        if (!hash_equals((string)$erasure['PAYLOAD_HASH'], hash('sha256', $binding))) {
            throw SifException::conflict('Reviewed evidence erasure intent has a different content binding.');
        }
    }
}
