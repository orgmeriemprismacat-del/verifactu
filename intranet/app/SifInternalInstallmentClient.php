<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInternalApiClient.php';

/**
 * UC-023 envelope adapted from codi-drive/intranet-actual/
 * SifInternalInstallmentClient.php (blob 2becdf0c77a95c0cdaba74c6b66d182398de8bdc).
 * Uses the canonical transport/signature; never copies the old HTTP writer.
 */
final class SifInternalInstallmentClient
{
    public const CONTRACT = 'UC023-WORKSPACE-V1';
    private SifInternalApiClient $transport;

    public function __construct(
        ?string $url = null,
        ?string $signedPath = null,
        ?string $keyId = null,
        ?string $secret = null,
        ?string $environment = null,
        ?SifInternalApiClient $transport = null
    ) {
        $url ??= getenv('SIF_INTERNAL_INSTALLMENT_URL') ?: '';
        $signedPath ??= getenv('SIF_INTERNAL_INSTALLMENT_SIGNED_PATH') ?: '/api/payments/installment.php';
        $keyId ??= getenv('SIF_INTERNAL_API_KEY_ID') ?: '';
        $secret ??= getenv('SIF_INTERNAL_API_SECRET') ?: '';
        $environment ??= getenv('SIF_ENV') ?: '';
        $expectedHost = match ($environment) {
            'development', 'dev', 'local' => 'pay-dev.prisma.cat',
            'test', 'testing' => 'pay-test.prisma.cat',
            'pre', 'preproduction' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
            default => throw new RuntimeException('Entorn SIF de fraccions no configurat', 503),
        };
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') !== $expectedHost
            || ($parts['path'] ?? '') !== '/api/payments/installment.php'
            || $signedPath !== '/api/payments/installment.php'
            || (isset($parts['port']) && $parts['port'] !== 443)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/^[A-Za-z0-9_.-]{1,80}$/D', $keyId) !== 1 || $secret === ''
        ) {
            throw new RuntimeException('Configuració de fraccions SIF no vàlida per a aquest entorn', 503);
        }
        $this->transport = $transport ?? new SifInternalApiClient(
            url: $url, signedPath: $signedPath, keyId: $keyId, secret: $secret,
            paymentUrl: $url, paymentSignedPath: $signedPath
        );
    }

    public function registerWorkspace(string $actorId, array $roles, string $uuidFactura, array $payment): array
    {
        if (trim($actorId) === '' || preg_match('/[\r\n]/', $actorId) === 1 || $roles === []) {
            throw new InvalidArgumentException('Actor de fraccions no vàlid', 422);
        }
        foreach ($roles as $role) {
            if (!is_string($role) || trim($role) === '' || preg_match('/[\r\n,]/', $role) === 1) {
                throw new InvalidArgumentException('Rol de fraccions no vàlid', 422);
            }
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuidFactura) !== 1
            || !is_array($payment['allocations'] ?? null) || count($payment['allocations']) !== 1
            || ($payment['allocations'][0]['uuid_factura'] ?? null) !== $uuidFactura
            || ($payment['allocations'][0]['allocation_type'] ?? null) !== 'INSTALLMENT_PAYMENT'
        ) {
            throw new InvalidArgumentException('Assignació de fracció no vàlida', 422);
        }
        return $this->transport->registerPayment($actorId, $roles, [
            'contract_version' => self::CONTRACT,
            'action' => 'register',
            'uuid_factura' => $uuidFactura,
            'payment_payload' => $payment,
        ]);
    }
}
