<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

final class InvoiceBeforePaymentCommandService
{
    public function __construct(
        private \PDO $legacyWebDb,
        private \PDO $legacyIntranetDb,
        private InvoiceBeforePaymentLegacyPreparationService $preparation,
        private ?InvoiceBeforePaymentService $issuer = null,
        private ?\PDO $sifDb = null,
        private ?InvoiceBeforePaymentCoverageRepository $coverage = null,
        private ?CrossChannelCoverageClassifier $crossChannelCoverage = null
    ) {
    }

    public function preview(
        array $inscriptionIds,
        int $entityId,
        string $actorId,
        array $context = []
    ): array {
        $actorId = trim($actorId);
        if ($actorId === '') {
            throw SifException::forbidden('Invoice-before-payment actor is required');
        }

        $context['created_by'] = $actorId;

        $prepared = $this->preparation->prepare(
            $this->legacyWebDb,
            $this->legacyIntranetDb,
            $inscriptionIds,
            $entityId,
            $context
        );

        $crossChannelCoverage = $this->assertCrossChannelCoverageAvailable(
            $prepared['payload'] ?? []
        );
        $this->assertPreviewCoverageAvailable($prepared['payload']['relations'] ?? []);

        return [
            'ok' => true,
            'action' => 'preview',
            'fingerprint' => $prepared['fingerprint'],
            'selection' => $prepared['selection'],
            'billing' => $prepared['billing'],
            'totals' => $prepared['payload']['totals'],
            'lines' => $prepared['payload']['lines'],
            'context' => $prepared['payload']['uc004_context'] ?? [],
            'coverage_classification' => $crossChannelCoverage,
            'payload' => $prepared['payload'],
        ];
    }

    private function assertCrossChannelCoverageAvailable(array $payload): array
    {
        if ($this->sifDb === null) {
            return [
                'status' => 'NOT_CHECKED',
                'blocking' => false,
            ];
        }

        if ($this->crossChannelCoverage === null) {
            throw new \RuntimeException(
                'Cross-channel invoice coverage classifier is not configured'
            );
        }

        $relations = $payload['relations'] ?? [];
        if (!is_array($relations)) {
            throw SifException::validation('Invalid invoice-before-payment relations');
        }

        return $this->crossChannelCoverage->assertCompatibleOrReview(
            $this->sifDb,
            $relations,
            (string) ($payload['idempotency_key'] ?? '')
        );
    }

    private function assertPreviewCoverageAvailable(array $relations): void
    {
        if ($this->sifDb === null || $this->coverage === null) {
            return;
        }

        $claims = $this->coverage->findClaims($this->sifDb, $relations);
        if ($claims === []) {
            return;
        }

        throw SifException::conflict(
            'One or more selected inscriptions are already claimed by an existing invoice-before-payment operation'
        );
    }

    public function confirm(
        array $inscriptionIds,
        int $entityId,
        string $actorId,
        string $expectedFingerprint,
        array $context = []
    ): array {
        $actorId = trim($actorId);
        if ($actorId === '') {
            throw SifException::forbidden('Invoice-before-payment actor is required');
        }

        $expectedFingerprint = strtolower(trim($expectedFingerprint));
        if (preg_match('/^[a-f0-9]{64}$/D', $expectedFingerprint) !== 1) {
            throw SifException::validation('Invalid invoice-before-payment expected fingerprint');
        }

        $context['created_by'] = $actorId;

        $prepared = $this->preparation->prepare(
            $this->legacyWebDb,
            $this->legacyIntranetDb,
            $inscriptionIds,
            $entityId,
            $context
        );

        if (!hash_equals($expectedFingerprint, $prepared['fingerprint'])) {
            throw SifException::conflict(
                'Invoice-before-payment preview changed before confirmation; create a new preview'
            );
        }

        $crossChannelCoverage = $this->assertCrossChannelCoverageAvailable(
            $prepared['payload'] ?? []
        );

        if ($this->issuer === null) {
            throw new \RuntimeException('Invoice-before-payment issuer is not configured');
        }

        $result = $this->issuer->issueBeforePayment($prepared['input']);

        $result['action'] = 'confirm';
        $result['fingerprint'] = $prepared['fingerprint'];
        $result['fingerprint_verified'] = true;
        $result['payment_registered'] = false;
        $result['selection'] = $prepared['selection'];
        $result['billing'] = $prepared['billing'];
        $result['coverage_classification'] = $crossChannelCoverage;

        return $result;
    }
}
