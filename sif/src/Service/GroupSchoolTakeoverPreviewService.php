<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Internal-only, read-only school-debt preview. No route or permissions
 * are exposed by this class: the caller must have already authenticated
 * and validated the backoffice authority.
 */
final class GroupSchoolTakeoverPreviewService
{
    public function inspect(
        \PDO $sifDb,
        string $uuidOperation,
        int $idpag,
        array $trustedAdministrativeDecision
    ): array {
        if ($sifDb->inTransaction()) {
            throw new \LogicException('School preview owns its short-lived read transaction');
        }
        $sifDb->beginTransaction();
        try {
            // Active generic links are included in the frozen snapshot;
            // preview does not revoke them. COMMIT must re-lock/revalidate
            // and revoke all of them atomically or perform no writes.
            $locked = (new GroupSchoolTakeoverLockedSnapshotReader())->read(
                $sifDb, $uuidOperation, $idpag, true
            );
            $proposal = (new GroupSchoolPayerTakeoverPolicy())->prepare(
                $locked, $trustedAdministrativeDecision
            );
            // No lock or unsaved authorization may be reused after rollback.
            // A future executor MUST re-read and compare under fresh locks.
            $sifDb->rollBack();
            return $proposal + [
                'read_only' => true,
                'can_commit_takeover' => false,
                'can_start_redsys' => false,
                'can_issue_payment_link' => false,
                'requires_fresh_locked_revalidation' => true,
            ];
        } catch (\Throwable $exception) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }
}
