<?php

final class LegacyPaymentToken
{
    public static function decode(string $encoded, string $key): int
    {
        $encoded = trim($encoded);
        if ($encoded === '' || strlen($encoded) > 4096 || $key === '') {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $decoded = base64_decode($encoded, true);
        if ($decoded === false) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $cipher = 'AES-128-CBC';
        $ivLength = openssl_cipher_iv_length($cipher);
        $macLength = 32;
        if (strlen($decoded) <= $ivLength + $macLength) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $iv = substr($decoded, 0, $ivLength);
        $receivedMac = substr($decoded, $ivLength, $macLength);
        $ciphertext = substr($decoded, $ivLength + $macLength);
        $calculatedMac = hash_hmac('sha256', $ciphertext, $key, true);

        if (!hash_equals($receivedMac, $calculatedMac)) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            $cipher,
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );
        if ($plaintext === false || !preg_match('/^[1-9][0-9]*$/D', (string) $plaintext)) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        return (int) $plaintext;
    }
}

/** Opaque access to a decided enrollment, never an authorization to charge. */
final class UsocPaymentHandoffToken
{
    private const PREFIX = 'usoc2.';
    private const TTL = 86400;

    public static function matches(string $token): bool
    {
        return str_starts_with($token, self::PREFIX);
    }

    public static function issue(int $idInsc, int $idpag, string $model, string $emailHash, string $requestId, ?int $now = null): string
    {
        $now ??= time();
        $claims = ['id_insc' => $idInsc, 'idpag' => $idpag, 'model' => $model,
            'recipient_hash' => $emailHash, 'request_id' => $requestId,
            'issued_at' => $now, 'expires_at' => $now + self::TTL];
        self::validateClaims($claims, $now);
        $nonce = random_bytes(12);
        $ciphertext = openssl_encrypt(json_encode($claims, JSON_THROW_ON_ERROR),
            'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag, self::context(), 16);
        if ($ciphertext === false) {
            throw new RuntimeException('USOC_HANDOFF_ENCRYPTION_FAILED', 503);
        }
        return self::PREFIX . rtrim(strtr(base64_encode($nonce . $tag . $ciphertext), '+/', '-_'), '=');
    }

    public static function verify(string $token, ?int $now = null): array
    {
        $now ??= time();
        if (!self::matches($token) || strlen($token) > 2048
            || preg_match('/^usoc2\.[A-Za-z0-9_-]+$/D', $token) !== 1) {
            throw new RuntimeException('USOC_HANDOFF_INVALID', 400);
        }
        $encoded = substr($token, strlen(self::PREFIX));
        $bytes = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($bytes === false || strlen($bytes) <= 28
            || rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') !== $encoded) {
            throw new RuntimeException('USOC_HANDOFF_INVALID', 400);
        }
        $plain = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', self::key(),
            OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), self::context());
        if ($plain === false) {
            throw new RuntimeException('USOC_HANDOFF_INVALID', 400);
        }
        try {
            $claims = json_decode($plain, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('USOC_HANDOFF_INVALID', 400);
        }
        if (!is_array($claims)) {
            throw new RuntimeException('USOC_HANDOFF_INVALID', 400);
        }
        self::validateClaims($claims, $now);
        return $claims;
    }

    /** Recheck the current WEB row every time the access token is redeemed. */
    public static function assertEnrollment(array $claims, array $row): void
    {
        self::validateClaims($claims, time());
        foreach (['ID' => 'id_insc', 'IDPAG' => 'idpag'] as $column => $field) {
            if ((string) ($row[$column] ?? '') !== (string) $claims[$field]) {
                throw new RuntimeException('USOC_HANDOFF_ENROLLMENT_CHANGED', 409);
            }
        }
        $email = strtolower(trim((string) ($row['CORREU'] ?? '')));
        $denied = in_array($claims['model'], ['DENIED_USOC_ORDINARY', 'DENIED_USOC_PRISMA'], true);
        $targetType = $denied ? ($claims['model'] === 'DENIED_USOC_PRISMA' ? '1' : '0') : '4';
        if ((string) ($row['TIPUS_DESC'] ?? '') !== $targetType
            || (string) ($row['VALID_DESC'] ?? '') !== ($denied ? '2' : '1')
            || ($denied ? (($row['USOC_PAYMENT_MODEL'] ?? null) !== null || trim((string) ($row['ENTITAT'] ?? '')) !== '')
                : ($row['USOC_PAYMENT_MODEL'] ?? null) !== $claims['model'])
            || ($claims['model'] === 'ENTITY_FINANCING'
                && strtoupper(trim((string) ($row['ENTITAT'] ?? ''))) !== 'USOC')
            || !in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true)
            || ($row['TIPUS_INSC'] ?? null) === 'T'
            || !hash_equals($claims['recipient_hash'], hash('sha256', $email))) {
            throw new RuntimeException('USOC_HANDOFF_ENROLLMENT_CHANGED', 409);
        }
    }

    private static function validateClaims(array $claims, int $now): void
    {
        if (!is_int($claims['id_insc'] ?? null) || $claims['id_insc'] < 1
            || !is_int($claims['idpag'] ?? null) || $claims['idpag'] < 1
            || !in_array($claims['model'] ?? null, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING', 'DENIED_USOC_ORDINARY', 'DENIED_USOC_PRISMA'], true)
            || !is_string($claims['recipient_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $claims['recipient_hash']) !== 1
            || !is_string($claims['request_id'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $claims['request_id']) !== 1
            || !is_int($claims['issued_at'] ?? null) || !is_int($claims['expires_at'] ?? null)
            || $claims['issued_at'] > $now + 60
            || $claims['expires_at'] - $claims['issued_at'] !== self::TTL
            || $claims['expires_at'] <= $now) {
            throw new RuntimeException('USOC_HANDOFF_INVALID_OR_EXPIRED', 400);
        }
    }

    private static function context(): string
    {
        // Production token context is independent; keep previously issued DEV/PRE
        // tokens compatible. This is access-only, not payment authorization.
        if (getenv('SIF_ENV') === 'production') {
            if (getenv('SIF_UC019_PAYMENT_HANDOFF_PROD_ENABLED') !== '1') {
                throw new RuntimeException('USOC_HANDOFF_NOT_ENABLED', 503);
            }
            return 'UC019|ENROLLMENT_ACCESS|production|v2';
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC019_SECRETARIA_DEV_ENABLED') !== '1') {
            throw new RuntimeException('USOC_HANDOFF_NOT_ENABLED', 503);
        }
        return 'UC019|ENROLLMENT_ACCESS|development|v2';
    }

    private static function key(): string
    {
        self::context();
        $secret = (string) getenv('SIF_UC019_PAYMENT_HANDOFF_SECRET');
        if (strlen($secret) < 32) {
            throw new RuntimeException('USOC_HANDOFF_KEY_NOT_CONFIGURED', 503);
        }
        return hash('sha256', self::context() . '|' . $secret, true);
    }
}
