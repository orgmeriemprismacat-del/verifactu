<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInternalApiClient.php';

/**
 * Staged server-to-server transport for the privileged human-bank review.
 * Reuses the canonical HMAC signer and actor envelope, never a browser fetch.
 * The corresponding SIF API is intentionally hard-503 until joint release.
 */
final class SifUc023HumanBankReviewClient
{
    private SifInternalApiClient $transport;

    public function __construct(?SifInternalApiClient $transport = null)
    {
        $env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $host = match ($env) {
            'development' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            default => throw new RuntimeException('UC023 bank review service environment disabled', 503),
        };
        $path = '/api/payments/human-bank-review.php';
        $url = 'https://' . $host . $path;
        $this->transport = $transport ?? new SifInternalApiClient(
            url: $url,
            signedPath: $path,
            keyId: (string) (getenv('SIF_INTERNAL_API_KEY_ID') ?: ''),
            secret: (string) (getenv('SIF_INTERNAL_API_SECRET') ?: ''),
            paymentUrl: $url,
            paymentSignedPath: $path
        );
    }

    /**
     * $scope is supplied by a trusted SIF-frozen server resolver; NEVER
     * forward browser-selected UUID_OPERATION, IDPAG or enrollment as truth.
     * This method records ONLY a human review, not a payment.
     */
    public function recordReview(string $actorId, array $roles, array $normalised, array $scope): array
    {
        if (($normalised['route'] ?? null) !== 'RECORD_HUMAN_BANK_REVIEW'
            || ($normalised['review']['requires_durable_server_record'] ?? null) !== true
            || ($normalised['creates_payment'] ?? null) !== false
            || ($normalised['creates_invoice'] ?? null) !== false
            || !is_string($actorId) || trim($actorId) === '' || $roles === []
            || ($normalised['review']['actor_id'] ?? null) !== $actorId
            || ($scope['origin'] ?? null) !== 'SIF_FROZEN_COMMERCIAL_SCOPE') {
            throw new InvalidArgumentException('UC023 does not accept untrusted bank review or scope', 422);
        }
        $receipt = $normalised['receipt'];
        if (($receipt['method'] ?? null) !== 'TRANSFERENCIA'
            || !in_array($receipt['bank'] ?? null, ['BBVA','CAIXA'], true)
            || ($receipt['bank_reference'] ?? null) !== ($receipt['reference'] ?? null)
            || ($receipt['ds_order'] ?? null) !== null) {
            throw new InvalidArgumentException('UC023 TPV or conflicting receipt cannot become human bank review', 422);
        }
        return $this->transport->registerPayment($actorId, $roles, [
            'action'=>'record_human_bank_review',
            'payment_origin'=>$receipt['bank'],
            'payment_reference'=>$receipt['reference'],
            'amount'=>$receipt['amount'],
            'movement_date'=>$receipt['movement_date'],
            'bank_review_confirmed'=>true,
            'uuid_operation'=>$scope['uuid_operation'] ?? null,
            'inscription_id'=>$scope['inscription_id'] ?? null,
            'idpag'=>$scope['idpag'] ?? null,
            'command_id'=>$scope['command_id'] ?? null,
        ]);
    }
}
