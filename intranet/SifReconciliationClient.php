<?php

declare(strict_types=1);

require_once __DIR__ . '/SifInternalApiClient.php';

/** Reuses the canonical HMAC signer; no shared client edits or silent retries. */
final class SifReconciliationClient
{
    private function client(string $path): SifInternalApiClient
    {
        $env = (string) getenv('SIF_ENV');
        $hosts = ['development' => 'pay-dev.prisma.cat', 'test' => 'pay-test.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat', 'production' => 'pay.prisma.cat'];
        $origin = rtrim(trim((string) getenv('INTRANET_RECONCILIATION_SIF_ORIGIN')), '/');
        $parts = parse_url($origin);
        if (!isset($hosts[$env]) || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') !== $hosts[$env] || isset($parts['port'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
            || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new RuntimeException('Destí SIF de conciliació no configurat per a aquest entorn', 503);
        }
        return new SifInternalApiClient(
            url: $origin . '/api/factures/query.php',
            paymentReconciliationUrl: $origin . $path,
            paymentReconciliationSignedPath: $path
        );
    }

    public function reconcile(string $actor, array $roles, array $payload): array
    {
        return $this->client('/api/payments/reconcile.php')->reconcileTpvFile($actor, $roles, $payload);
    }

    public function inspect(string $actor, array $roles, array $payload): array
    {
        return $this->client('/api/payments/idpag-inspection.php')->reconcileTpvFile($actor, $roles, $payload);
    }
}
