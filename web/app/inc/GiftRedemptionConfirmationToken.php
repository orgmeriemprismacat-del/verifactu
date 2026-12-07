<?php

declare(strict_types=1);

/** UC-018: read-only access to a committed gift redemption, never permission to redeem or charge. */
final class GiftRedemptionConfirmationToken
{
    private const PREFIX = 'giftconf2.';
    private const TTL = 900;

    public static function assertConfigured(): void
    {
        self::key();
        if (!in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
            throw new RuntimeException('GIFT_CONFIRMATION_UNAVAILABLE', 503);
        }
    }

    public static function issue(int $enrollmentId, ?int $now = null): string
    {
        if ($enrollmentId < 1) {
            throw new InvalidArgumentException('GIFT_CONFIRMATION_INVALID');
        }
        $now ??= time();
        $nonce = random_bytes(12);
        $tag = '';
        $plain = json_encode(['id' => $enrollmentId, 'iat' => $now,
            'exp' => $now + self::TTL], JSON_THROW_ON_ERROR);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA,
            $nonce, $tag, self::context(), 16);
        if (!is_string($cipher) || strlen($tag) !== 16) {
            throw new RuntimeException('GIFT_CONFIRMATION_UNAVAILABLE', 503);
        }
        return self::PREFIX . self::encode($nonce . $tag . $cipher);
    }

    public static function parse(string $token, ?int $now = null): int
    {
        $now ??= time();
        if (strlen($token) > 512 || preg_match('/^giftconf2\.[A-Za-z0-9_-]+$/D', $token) !== 1) {
            throw self::invalid();
        }
        $encoded = substr($token, strlen(self::PREFIX));
        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        if (!is_string($raw) || strlen($raw) <= 28 || self::encode($raw) !== $encoded) {
            throw self::invalid();
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16), self::context());
        if (!is_string($plain)) {
            throw self::invalid();
        }
        try {
            $claims = json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw self::invalid();
        }
        if (!is_array($claims) || !is_int($claims['id'] ?? null) || $claims['id'] < 1
            || !is_int($claims['iat'] ?? null) || !is_int($claims['exp'] ?? null)
            || $claims['iat'] > $now + 30 || $claims['exp'] - $claims['iat'] !== self::TTL
            || $claims['exp'] <= $now) {
            throw self::invalid();
        }
        return $claims['id'];
    }

    private static function context(): string
    {
        $environment = (string) getenv('SIF_ENV');
        if (!in_array($environment, ['development', 'test', 'preproduction', 'production'], true)) {
            throw new RuntimeException('GIFT_CONFIRMATION_UNAVAILABLE', 503);
        }
        return 'UC018|REDEEM_CONFIRMATION|v2|' . $environment;
    }

    private static function key(): string
    {
        $secret = (string) getenv('SIF_GIFT_REDEMPTION_CONFIRMATION_SECRET');
        if (preg_match('/^[0-9a-fA-F]{64}$/D', $secret) !== 1) {
            throw new RuntimeException('GIFT_CONFIRMATION_UNAVAILABLE', 503);
        }
        return hash_hmac('sha256', self::context(), hex2bin($secret), true);
    }

    private static function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function invalid(): RuntimeException
    {
        return new RuntimeException('GIFT_CONFIRMATION_INVALID_OR_EXPIRED', 400);
    }
}
