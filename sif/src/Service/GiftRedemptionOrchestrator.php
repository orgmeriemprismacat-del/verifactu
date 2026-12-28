<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

final class GiftRedemptionOrchestrator
{
    public function __construct(
        private GiftRedemptionTrustedContextResolver $contextResolver,
        private GiftEnrollmentStager $stager,
        private GiftRedemptionService $redemption,
        private LegacyGiftUsageReconciler $legacyReconciler
    ) {
    }

    public function execute(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $enrollmentId,
        string $giftCode,
        string $sourceChannel,
        string $correlationId,
        string $actorId
    ): array {
        return CourseCancellationIngressFence::withCurrentEnrollment($sifDb,$legacyDb,$enrollmentId,null,
            fn():array=>$this->executeOwned($sifDb,$legacyDb,$enrollmentId,$giftCode,$sourceChannel,$correlationId,$actorId));
    }

    private function executeOwned(\PDO $sifDb,\PDO $legacyDb,int $enrollmentId,string $giftCode,
        string $sourceChannel,string $correlationId,string $actorId):array
    {
        $trustedContext = $this->contextResolver->resolve(
            $sifDb,
            $legacyDb,
            $enrollmentId,
            $giftCode
        );

        $holderPartyKey = (string) $trustedContext['holder_party_key'];
        $trustedPrice = (array) $trustedContext['trusted_price_snapshot'];

        $stage = $this->stager->stage(
            $sifDb,
            $legacyDb,
            $enrollmentId,
            $giftCode,
            $holderPartyKey,
            $trustedPrice,
            $sourceChannel
        );

        $result = $this->redemption->redeem(
            $sifDb,
            [
                'code' => $giftCode,
                'holder_party_key' => $holderPartyKey,
                'document_verification_key' => $trustedPrice['document_verification_key'],
                'destination_operation_uuid' => (string) $stage['uuid_operation'],
                'idempotency_key' => (string) $stage['redemption_idempotency_key'],
                'correlation_id' => $correlationId,
                'actor_id' => $actorId,
            ]
        );

        // SIF is authoritative. USAT is only a compatibility projection.
        if ($sifDb->inTransaction()
            || ($result['status'] ?? null) !== 'CONSUMED'
            || (string) ($result['enrollment_id'] ?? '') !== (string) $enrollmentId
            || (string) ($result['uuid_operation'] ?? '') !== (string) $stage['uuid_operation']
            || (string) ($result['uuid_entitlement'] ?? '') !== (string) $stage['uuid_entitlement']
            || trim((string) ($result['fund_movement_uuid'] ?? '')) === '') {
            throw \Prisma\Sif\Exception\SifException::conflict('Gift consumption is not confirmed for this enrollment');
        }

        $legacyReconciliation = $this->legacyReconciler->reconcile(
            $legacyDb,
            $giftCode,
            $enrollmentId,
            $sifDb
        );

        return [
            'stage' => $stage,
            'redemption' => $result,
            'legacy_reconciliation' => $legacyReconciliation,
        ];
    }
}
