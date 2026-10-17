<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

/**
 * Synthetic-only GIFT fixture consistent with the real UC-017/018 ledger.
 * Never used by production code or migration scripts.
 *
 * A GIFT with a canonical assigned holder must have an original ISSUE event
 * AND a successful CLAIM event; an unclaimed GIFT only has ISSUE.
 */
final class CanonicalGiftEventFixture
{
    public static function seed(
        \PDO $db,
        string $uuidEntitlement,
        string $originOperation,
        string $codeHash,
        string $issuerCause,
        string $issuedAt,
        ?string $claimedHolder = null
    ): void {
        $ownedTransaction = !$db->inTransaction();
        if ($ownedTransaction) {
            $db->beginTransaction();
        }
        try {
            $repository = new CommercialEntitlementRepository(new UuidGenerator());
            $repository->appendEvent($db, [
                'uuid_entitlement'=>$uuidEntitlement,
                'action'=>'ISSUE',
                'result'=>'SUCCESS',
                'from_status'=>null,
                'to_status'=>'ACTIVE',
                'uuid_operation'=>$originOperation,
                'actor_type'=>'SYSTEM',
                'actor_id'=>'uc117-synthetic-fixture',
                'correlation_id'=>'UC117-FIXTURE-ISSUE-' . substr(hash('sha256', $uuidEntitlement), 0, 16),
                'causation_id'=>$issuerCause,
                'reason_code'=>'UC017_GIFT_PURCHASE',
                'changeset'=>[
                    'holder_state'=>'UNCLAIMED',
                    'code_hash'=>$codeHash,
                ],
                'occurred_at'=>$issuedAt,
            ]);
            if ($claimedHolder !== null) {
                $repository->appendEvent($db, [
                    'uuid_entitlement'=>$uuidEntitlement,
                    'action'=>'CLAIM',
                    'result'=>'SUCCESS',
                    'from_status'=>'ACTIVE',
                    'to_status'=>'ACTIVE',
                    'uuid_operation'=>null,
                    'actor_type'=>'SYSTEM',
                    'actor_id'=>'uc117-synthetic-fixture',
                    'correlation_id'=>'UC117-FIXTURE-CLAIM-' . substr(hash('sha256', $uuidEntitlement), 0, 16),
                    'causation_id'=>'UC018|FIXTURE|CLAIM:' . $uuidEntitlement,
                    'reason_code'=>'UC018_CLAIM_HOLDER',
                    'changeset'=>[
                        'previous_holder_state'=>'UNCLAIMED',
                        'holder_key_hash'=>hash('sha256', $claimedHolder),
                    ],
                    'occurred_at'=>$issuedAt,
                ]);
            }
            if ($ownedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $error) {
            if ($ownedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public static function resetToUnclaimed(\PDO $db): void
    {
        // Test fixture only: never delete an operational event in real SIF.
        $db->exec("DELETE FROM commercial_entitlement_event WHERE ACTION = 'CLAIM'");
    }
}
