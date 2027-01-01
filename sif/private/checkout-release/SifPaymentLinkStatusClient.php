<?php

declare(strict_types=1);

/**
 * Server-only PAY preflight. Checks link revocation, not a financial balance.
 * A positive answer is NOT permission to issue an invoice or bypass Redsys.
 */
final class SifPaymentLinkStatusClient
{
    public function assertUsable(int $idInsc, int $idpag): void
    {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw new RuntimeException('Invalid original payment identity');
        }
        if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1') {
            // Caller uses this only with explicit revocation support.
            throw new RuntimeException('PAY revocation status guard is not enabled');
        }
        // Qualified PROD checkout runs inside PAY/SIF. The gateway supplies
        // a server-owned closure for the exact CURS rendering/final routes.
        // Do not call the legacy DEV/TEST-only HTTP endpoint from PROD, and
        // do not turn an unavailable or revoked ledger into a positive result.
        if (getenv('SIF_ENV') === 'production' && array_key_exists('prisma_course_link_status_assert', $GLOBALS)) {
            $assert = $GLOBALS['prisma_course_link_status_assert'];
            if (!$assert instanceof Closure) {
                throw new RuntimeException('SIF PAY local revocation guard unavailable');
            }
            $assert($idInsc, $idpag);
            return;
        }
        $baseUrl = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $expectedHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = trim((string) getenv('SIF_INTERNAL_API_SECRET'));
        $parts = parse_url($baseUrl);
        if (!is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || $expectedHost === ''
            || strtolower((string) ($parts['host'] ?? '')) !== $expectedHost
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
            || $keyId === '' || $secret === ''
        ) {
            throw new RuntimeException('SIF PAY revocation status origin is not configured');
        }

        $path = '/api/redsys/payment-link/status.php';
        $body = json_encode(
            ['id_insc' => $idInsc, 'idpag' => $idpag],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
        $timestamp = (string) time();
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        $requestId = sprintf('%s-%s-%s-%s-%s',
            substr($hex, 0, 8), substr($hex, 8, 4),
            substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12)
        );
        $actorId = 'pay-prisma-cat';
        $roles = 'PAYMENT_CHANNEL';
        $canonical = implode("\n", [
            'POST', $path, $timestamp, $requestId, $actorId, $roles,
            hash('sha256', $body),
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);

        $curl = curl_init($baseUrl . $path);
        if ($curl === false) {
            throw new RuntimeException('Could not initialize SIF PAY status request');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-SIF-Key-Id: ' . $keyId,
                'X-SIF-Timestamp: ' . $timestamp,
                'X-SIF-Request-Id: ' . $requestId,
                'X-SIF-Actor-Id: ' . $actorId,
                'X-SIF-Actor-Roles: ' . $roles,
                'X-SIF-Signature: ' . $signature,
            ],
        ]);
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if (!is_string($raw) || $error !== '' || $status !== 200) {
            throw new RuntimeException('Could not verify SIF payment link revocation');
        }
        $result = json_decode($raw, true);
        if (!is_array($result)
            || ($result['ok'] ?? null) !== true
            || !is_bool($result['blocked'] ?? null)
            || (int) ($result['id_insc'] ?? 0) !== $idInsc
            || (int) ($result['idpag'] ?? 0) !== $idpag
        ) {
            throw new RuntimeException('Invalid SIF link revocation status response');
        }
        if ($result['blocked']) {
            throw new RuntimeException('This original course payment link has been cancelled');
        }
    }
}
