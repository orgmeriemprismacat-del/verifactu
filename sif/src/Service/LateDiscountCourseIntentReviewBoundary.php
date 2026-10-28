<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Every generic CURS/USOC Redsys intent entrypoint must hold the SAME SIF
 * enrollment mutex as its review and payment writers. This applies to fresh
 * issuance AND replay: no unreviewed discount can be turned into a payable
 * DS_ORDER by bypassing the specialized checkout service.
 *
 * Transaction ownership is explicit. PAY callers with an existing transaction
 * keep responsibility for its commit; standalone callers receive an atomic
 * issue/reuse + gate with no success if COMMIT acknowledgment is uncertain.
 */
final class LateDiscountCourseIntentReviewBoundary
{
    public function issue(\PDO $db, int $inscriptionId, \Closure $persist): array
    {
        if ($inscriptionId < 1 || $inscriptionId > 2147483647) {
            throw new \InvalidArgumentException('UC090 Redsys intent enrollment identifier invalid.');
        }
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction
            && ($db->beginTransaction() !== true || !$db->inTransaction())) {
            throw new \RuntimeException('UC090 generic bank intent transaction unavailable.');
        }
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $inscriptionId);
            (new LateDiscountPendingReviewFence())->assertEnrollmentReady($db, $inscriptionId);
            $result = $persist();
            if (!is_array($result)
                || !in_array($result['status'] ?? null, ['PENDING'], true)
                || !is_string($result['ds_order'] ?? null)
                || $result['ds_order'] === '') {
                throw new \DomainException('UC090 bank-intent producer did not acknowledge its locked result.');
            }
            if ($ownsTransaction
                && ($db->commit() !== true || $db->inTransaction())) {
                throw new \RuntimeException(
                    'UC090 bank-intent commit ACK unknown; reconcile DS_ORDER before any further intent.'
                );
            }
            return $result;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $db->inTransaction()) {
                try {
                    if ($db->rollBack() !== true || $db->inTransaction()) {
                        throw new \RuntimeException('Rollback not acknowledged.');
                    }
                } catch (\Throwable $rollback) {
                    throw new \RuntimeException('UC090 bank-intent rollback ACK unknown.', 0, $error);
                }
            }
            throw $error;
        }
    }
}
