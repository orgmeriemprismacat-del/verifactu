<?php

declare(strict_types=1);

/**
 * Server-only WEB→PAY UC-111 staging. Caller supplies stable identity and
 * fiscal price from its authoritative BACKEND, never from browser POST.
 * Does not write an enrollment, invoice, email or a bank payment.
 */
final class SifNoviceEnrollmentStageClient
{
    public static function assertOrigin(string $url, string $environment): void
    {
        $allowed = match (strtolower(trim($environment))) {
            'development', 'dev' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'preproduction', 'pre' => 'pay-pre.prisma.cat',
            'production' => 'pay.prisma.cat',
            default => '',
        };
        $parts = parse_url($url);
        if ($allowed === '' || !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $allowed
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['port']) || isset($parts['query'])
            || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)) {
            throw new RuntimeException('UC111 PAY staging origin does not match WEB environment.');
        }
    }

    /** @return array{uuid_operation:string,uuid_validation:string,status:string,idempotency_reused:bool} */
    public function stageCommitted(
        int $idInsc,
        string $canonicalPartyKey,
        array $trustedPriceSnapshot
    ): array {
        if (getenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED') !== '1') {
            throw new RuntimeException('UC111 JASOM staging not enabled.');
        }
        if ($idInsc <= 0 || $canonicalPartyKey === '' || strlen($canonicalPartyKey) > 100
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]*$/D', $canonicalPartyKey)) {
            throw new InvalidArgumentException('Invalid trusted JASOM identity.');
        }
        $url = rtrim(trim((string) getenv('SIF_INTERNAL_API_BASE_URL')), '/');
        self::assertOrigin($url, (string) (getenv('SIF_ENV') ?: getenv('PRISMA_ENV') ?: ''));
        $keyId = trim((string) getenv('SIF_INTERNAL_API_KEY_ID'));
        $secret = (string) getenv('SIF_INTERNAL_API_SECRET');
        if ($keyId === '' || strlen($secret) < 32) {
            throw new RuntimeException('UC111 HMAC runtime not configured.');
        }

        $path = '/api/novice-promotion/stage.php';
        $body = json_encode([
            'action' => 'stage_jasom',
            'source' => 'WEB_SERVER_CANONICAL',
            'id_insc' => $idInsc,
            'canonical_party_key' => $canonicalPartyKey,
            'trusted_price_snapshot' => $trustedPriceSnapshot,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($body) > 8192) {
            throw new InvalidArgumentException('Trusted JASOM snapshot is too large.');
        }
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        $requestId = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
        $actor = 'web-novice-enrollment';
        $roles = 'NOVICE_ENROLLMENT_CHANNEL';
        $timestamp = (string) time();
        $signed = implode("\n", [
            'POST', $path, $timestamp, $requestId, $actor, $roles, hash('sha256', $body),
        ]);
        $signature = hash_hmac('sha256', $signed, $secret);
        if (!function_exists('curl_init')) {
            throw new RuntimeException('UC111 secure cURL transport unavailable.');
        }
        $curl = curl_init($url . $path);
        if ($curl === false) throw new RuntimeException('Cannot start UC111 staging client.');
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
                'X-SIF-Actor-Id: ' . $actor,
                'X-SIF-Actor-Roles: ' . $roles,
                'X-SIF-Signature: ' . $signature,
            ],
        ]);
        $json = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if (!is_string($json) || $error !== '' || $status !== 200) {
            throw new RuntimeException('UC111 JASOM staging outcome requires reconciliation.');
        }
        $reply = json_decode($json, true);
        $op = is_array($reply) ? ($reply['operation'] ?? null) : null;
        if (($reply['ok'] ?? false) !== true || !is_array($op)
            || !is_string($op['uuid_operation'] ?? null)
            || !is_string($op['uuid_validation'] ?? null)
            || !in_array((string) ($op['status'] ?? ''), ['PENDING_VALIDATION'], true)
            || !is_bool($op['idempotency_reused'] ?? null)) {
            throw new RuntimeException('Untrusted UC111 staging reply.');
        }
        return $op;
    }
}
