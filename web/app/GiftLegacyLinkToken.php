<?php

final class GiftLegacyLinkToken
{
    private const PREFIX = 'v2.';
    private const CIPHER = 'aes-256-gcm';
    private const TAG_BYTES = 16;

    public static function issue(string $value, string $secret, string $purpose): string
    {
        $value = trim($value);
        self::assertInput($value, $secret, $purpose);

        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        if ($ivLength <= 0) {
            throw new RuntimeException('UC017_GIFT_LINK_CIPHER_UNAVAILABLE');
        }

        $iv = random_bytes($ivLength);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $value,
            self::CIPHER,
            self::key($secret),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            self::aad($purpose),
            self::TAG_BYTES
        );

        if (!is_string($ciphertext) || strlen($tag) !== self::TAG_BYTES) {
            throw new RuntimeException('UC017_GIFT_LINK_ENCRYPTION_FAILED');
        }

        return self::PREFIX . self::base64UrlEncode($iv . $tag . $ciphertext);
    }

    public static function verify(string $token, string $secret, string $purpose): string
    {
        $token = trim($token);
        if ($token === '') {
            throw new RuntimeException('UC017_GIFT_LINK_TOKEN_MISSING');
        }
        self::assertSecretAndPurpose($secret, $purpose);

        if (str_starts_with($token, self::PREFIX)) {
            return self::verifyV2(substr($token, strlen(self::PREFIX)), $secret, $purpose);
        }

        return self::verifyLegacyV1($token, $secret);
    }

    private static function verifyV2(string $encoded, string $secret, string $purpose): string
    {
        $raw = self::base64UrlDecode($encoded);
        $ivLength = openssl_cipher_iv_length(self::CIPHER);
        if ($ivLength <= 0 || strlen($raw) <= ($ivLength + self::TAG_BYTES)) {
            throw new RuntimeException('UC017_GIFT_LINK_TOKEN_INVALID');
        }

        $iv = substr($raw, 0, $ivLength);
        $tag = substr($raw, $ivLength, self::TAG_BYTES);
        $ciphertext = substr($raw, $ivLength + self::TAG_BYTES);

        $value = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            self::key($secret),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            self::aad($purpose)
        );

        if (!is_string($value) || trim($value) === '') {
            throw new RuntimeException('UC017_GIFT_LINK_TOKEN_INVALID');
        }

        return $value;
    }

    /**
     * Compatibility decoder for already-issued legacy links.
     * New links MUST use v2, where IV and ciphertext are authenticated by GCM.
     */
    private static function verifyLegacyV1(string $token, string $secret): string
    {
        $raw = base64_decode($token, true);
        $cipher = 'AES-128-CBC';
        $ivLength = openssl_cipher_iv_length($cipher);
        $macLength = 32;

        if (!is_string($raw) || $ivLength <= 0 || strlen($raw) <= ($ivLength + $macLength)) {
            throw new RuntimeException('UC017_GIFT_LINK_LEGACY_TOKEN_INVALID');
        }

        $iv = substr($raw, 0, $ivLength);
        $mac = substr($raw, $ivLength, $macLength);
        $ciphertext = substr($raw, $ivLength + $macLength);
        $expected = hash_hmac('sha256', $ciphertext, $secret, true);

        if (!hash_equals($expected, $mac)) {
            throw new RuntimeException('UC017_GIFT_LINK_LEGACY_TOKEN_INVALID');
        }

        $value = openssl_decrypt(
            $ciphertext,
            $cipher,
            $secret,
            OPENSSL_RAW_DATA,
            $iv
        );

        if (!is_string($value) || trim($value) === '') {
            throw new RuntimeException('UC017_GIFT_LINK_LEGACY_TOKEN_INVALID');
        }

        return $value;
    }

    private static function assertInput(string $value, string $secret, string $purpose): void
    {
        if ($value === '' || strlen($value) > 255) {
            throw new RuntimeException('UC017_GIFT_LINK_VALUE_INVALID');
        }
        self::assertSecretAndPurpose($secret, $purpose);
    }

    private static function assertSecretAndPurpose(string $secret, string $purpose): void
    {
        if (strlen($secret) < 16) {
            throw new RuntimeException('UC017_GIFT_LINK_SECRET_INVALID');
        }
        if (!in_array($purpose, ['payment', 'confirmation'], true)) {
            throw new RuntimeException('UC017_GIFT_LINK_PURPOSE_INVALID');
        }
    }

    private static function key(string $secret): string
    {
        return hash('sha256', $secret, true);
    }

    private static function aad(string $purpose): string
    {
        return 'UC017|GIFT_LINK|' . $purpose . '|v2';
    }

    private static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $encoded): string
    {
        if ($encoded === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $encoded) !== 1) {
            throw new RuntimeException('UC017_GIFT_LINK_TOKEN_INVALID');
        }

        $padding = strlen($encoded) % 4;
        if ($padding !== 0) {
            $encoded .= str_repeat('=', 4 - $padding);
        }

        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        if (!is_string($raw)) {
            throw new RuntimeException('UC017_GIFT_LINK_TOKEN_INVALID');
        }

        return $raw;
    }
}
