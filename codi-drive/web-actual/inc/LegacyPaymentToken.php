<?php

final class LegacyPaymentToken
{
    private const PREFIX = 'v2.';
    private const CIPHER = 'aes-256-gcm';
    private const TAG_BYTES = 16;

    public static function issue(int $id, string $secret, string $purpose): string
    {
        if ($id < 1) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }
        self::assertSecretAndPurpose($secret, $purpose);

        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        if ($ivLength <= 0) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $iv = random_bytes($ivLength);
        $tag = '';
        $ciphertext = openssl_encrypt(
            (string) $id . '.' . (string) (time() + self::ttlSeconds()),
            self::CIPHER,
            self::key($secret),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            self::aad($purpose),
            self::TAG_BYTES
        );

        if (!is_string($ciphertext) || strlen($tag) !== self::TAG_BYTES) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        return self::PREFIX . self::base64UrlEncode($iv . $tag . $ciphertext);
    }

    public static function decode(string $encoded, string $secret, string $purpose = 'payment'): int
    {
        $encoded = trim($encoded);
        if ($encoded === '' || strlen($encoded) > 4096) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }
        self::assertSecretAndPurpose($secret, $purpose);

        if (str_starts_with($encoded, self::PREFIX)) {
            return self::decodeV2(substr($encoded, strlen(self::PREFIX)), $secret, $purpose);
        }

        // Compatibility is explicit and time-bounded. New links MUST use v2.
        if (!self::legacyV1CompatibilityActive()) {
            throw new RuntimeException('Token de pagament legacy no acceptat.', 400);
        }

        return self::decodeLegacyV1($encoded, $secret);
    }

    private static function decodeV2(string $encoded, string $secret, string $purpose): int
    {
        $raw = self::base64UrlDecode($encoded);
        $ivLength = openssl_cipher_iv_length(self::CIPHER);

        if ($ivLength <= 0 || strlen($raw) <= ($ivLength + self::TAG_BYTES)) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $iv = substr($raw, 0, $ivLength);
        $tag = substr($raw, $ivLength, self::TAG_BYTES);
        $ciphertext = substr($raw, $ivLength + self::TAG_BYTES);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            self::key($secret),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            self::aad($purpose)
        );

        return self::unexpiredV2Identifier($plaintext);
    }

    private static function decodeLegacyV1(string $encoded, string $secret): int
    {
        $decoded = base64_decode($encoded, true);
        if ($decoded === false) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $cipher = 'AES-128-CBC';
        $ivLength = openssl_cipher_iv_length($cipher);
        $macLength = 32;
        if ($ivLength <= 0 || strlen($decoded) <= $ivLength + $macLength) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $iv = substr($decoded, 0, $ivLength);
        $receivedMac = substr($decoded, $ivLength, $macLength);
        $ciphertext = substr($decoded, $ivLength + $macLength);
        $calculatedMac = hash_hmac('sha256', $ciphertext, $secret, true);

        if (!hash_equals($receivedMac, $calculatedMac)) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            $cipher,
            $secret,
            OPENSSL_RAW_DATA,
            $iv
        );

        return self::positiveIdentifier($plaintext);
    }

    private static function legacyV1CompatibilityActive(): bool
    {
        $until = trim((string) getenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL'));
        if ($until === '') {
            return false;
        }

        try {
            $cutoff = new DateTimeImmutable($until);
        } catch (Throwable) {
            return false;
        }

        return $cutoff->getTimestamp() >= time();
    }

    private static function unexpiredV2Identifier(string|false $plaintext): int
    {
        if (!is_string($plaintext)) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $parts = explode('.', $plaintext);
        if (count($parts) !== 2
            || preg_match('/^[1-9][0-9]*$/D', $parts[0]) !== 1
            || preg_match('/^[1-9][0-9]*$/D', $parts[1]) !== 1
        ) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $expiresAt = (int) $parts[1];
        if ($expiresAt < time()) {
            throw new RuntimeException('Token de pagament caducat.', 400);
        }

        return (int) $parts[0];
    }

    private static function positiveIdentifier(string|false $plaintext): int
    {
        if (!is_string($plaintext) || preg_match('/^[1-9][0-9]*$/D', $plaintext) !== 1) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        return (int) $plaintext;
    }

    private static function ttlSeconds(): int
    {
        $raw = trim((string) getenv('UC014_COURSE_LINK_TTL_SECONDS'));
        if ($raw === '' || !ctype_digit($raw)) {
            throw new RuntimeException('UC014_COURSE_LINK_TTL_SECONDS_NOT_CONFIGURED', 500);
        }

        $ttl = (int) $raw;
        if ($ttl < 300 || $ttl > 31536000) {
            throw new RuntimeException('UC014_COURSE_LINK_TTL_SECONDS_INVALID', 500);
        }

        return $ttl;
    }

    private static function assertSecretAndPurpose(string $secret, string $purpose): void
    {
        if ($secret === '' || !in_array($purpose, ['payment', 'confirmation'], true)) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }
    }

    private static function key(string $secret): string
    {
        return hash('sha256', $secret, true);
    }

    private static function aad(string $purpose): string
    {
        return 'UC014|COURSE_LINK|' . $purpose . '|v2';
    }

    private static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $encoded): string
    {
        if ($encoded === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $encoded) !== 1) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        $padding = strlen($encoded) % 4;
        if ($padding !== 0) {
            $encoded .= str_repeat('=', 4 - $padding);
        }

        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        if (!is_string($raw)) {
            throw new RuntimeException('Token de pagament no vàlid.', 400);
        }

        return $raw;
    }
}
