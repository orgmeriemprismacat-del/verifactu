<?php

declare(strict_types=1);

/**
 * Server-only PAY→SIF HMAC bridge for a separately issued withdrawn-debt
 * bearer link. Never sends the token to Redsys or external analytics.
 */
final class SifWithdrawnDebtCheckoutClient
{
    public function preview(string $token): array
    {
        return $this->request(['action' => 'preview', 'token' => $token]);
    }

    public function start(
        string $token, string $billingFingerprint, string $payerName, string $payerDocument
    ): array {
        return $this->request([
            'action' => 'start',
            'token' => $token,
            'confirmed' => true,
            'billing_fingerprint' => $billingFingerprint,
            'payer' => [
                'name' => $payerName, 'document' => $payerDocument,
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
        ]);
    }

    private function request(array $body): array
    {
        if (getenv('SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)
        ) {
            throw new RuntimeException('Withdrawn-debt PAY is not enabled');
        }
        $baseUrl = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = trim((string) getenv('SIF_INTERNAL_API_SECRET'));
        $host = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || $host === '' || strtolower((string) ($parts['host'] ?? '')) !== $host
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
            || $keyId === '' || $secret === ''
        ) {
            throw new RuntimeException('Withdrawn-debt SIF origin or API authentication unavailable');
        }
        $path = '/api/withdrawn-course-debt/checkout.php';
        $json = json_encode(
            $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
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
            'POST', $path, $timestamp, $requestId, $actorId, $roles, hash('sha256', $json),
        ]);
        $signature = hash_hmac('sha256', $canonical, $secret);
        $curl = curl_init($baseUrl . $path);
        if ($curl === false) {
            throw new RuntimeException('SIF PAY client initialization failed');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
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
            throw new RuntimeException('The SIF refused withdrawn-course PAY authorization');
        }
        $response = json_decode($raw, true);
        $result = is_array($response) ? ($response['result'] ?? null) : null;
        if (!is_array($response) || ($response['ok'] ?? null) !== true
            || !is_array($result) || ($result['ok'] ?? null) !== true
        ) {
            throw new RuntimeException('Invalid SIF withdrawn debt response');
        }
        return $result;
    }
}
