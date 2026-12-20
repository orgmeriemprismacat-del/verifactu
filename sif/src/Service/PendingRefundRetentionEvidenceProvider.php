<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Optional capability of the SAME deployment-owned all-channel fence provider.
 * Neither FAC044 nor a browser creates or signs protection here.
 *
 * The protection source must be independently approved and durable before
 * FAC044 reduces a hold, visible to every funds consumer and protected from
 * withdrawal while the funds remain at origin. A lease-local value or the
 * proposed agreement/amount alone is not evidence. Return the exact persisted
 * proof for scope_hash, including after the FAC044 event has been written.
 * Keep the relevant source/receipt locks until the owning transaction ends.
 * No writes, transaction ownership, new ledger, consent or fiscal decision.
 */
interface PendingRefundRetentionEvidenceProvider extends PendingRefundRuntimeFence
{
    /** Canonical #1986 protection proof for the exact locked source and case decision. */
    public function retentionProtection(PDO $sif,PDO $web,array $source,array $scope):array;

    /** Canonical #2179 live approval of the exact receipt-only scope.
     * Called again for EVERY affected lot just before the SIF COMMIT; do
     * not reuse a cached approval or infer it from the FAC044 event. */
    public function retentionReceiptApproval(PDO $sif,PDO $web,array $receiptScope):bool;
}
