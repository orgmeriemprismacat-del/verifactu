<?php
declare(strict_types=1);

/**
 * UC-107 confirmation capability: authenticated AES-256-GCM with domain separation.
 *
 * Only opaque enrollment IDs belong here. Legacy AES-CBC confirmations cannot
 * authenticate their IV and must NOT be accepted by a V2 confirmation reader.
 * No token, key or personal data is logged.
 */
final class Uc107ConfirmationTokenV2
{
    public const PREFIX = 'uc107v2.';
    private const CIPHER = 'aes-256-gcm';
    private const AAD = 'prisma:uc107:confirmation:v2';
    private const KEY_INFO = 'prisma:uc107:confirmation:key:v2';
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;
    private const MAX_TOKEN_LENGTH = 256;

    public static function issue(int $enrollmentId, string $masterKey, string $scope): string
    {
        if ($enrollmentId <= 0) {
            throw new InvalidArgumentException('UC107_INVALID_CONFIRMATION_ID');
        }

        $key = self::deriveKey($masterKey);
        $aad = self::associatedData($scope);
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $ciphertext = openssl_encrypt(
            (string) $enrollmentId,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
            self::TAG_LENGTH
        );
        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new RuntimeException('UC107_CONFIRMATION_ENCRYPT_FAILED');
        }

        // Base64url is safe in the existing PAY fragment/cookie transport.
        return self::PREFIX . self::base64UrlEncode($iv . $tag . $ciphertext);
    }

    public static function decode(string $token, string $masterKey, string $scope): int
    {
        // Explicitly reject old IV-unbound CBC tokens, including ones that
        // happen to decrypt to a valid numeric enrollment ID.
        if (strlen($token) > self::MAX_TOKEN_LENGTH
            || !str_starts_with($token, self::PREFIX)
            || $token !== trim($token)) {
            throw new RuntimeException('UC107_SECURE_CONFIRMATION_REQUIRED', 400);
        }

        $encoded = substr($token, strlen(self::PREFIX));
        if (preg_match('/^[A-Za-z0-9_-]{39,240}$/D', $encoded) !== 1) {
            throw new RuntimeException('UC107_CONFIRMATION_INVALID', 400);
        }

        $raw = base64_decode(
            strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4),
            true
        );
        if ($raw === false || strlen($raw) <= self::IV_LENGTH + self::TAG_LENGTH
            || !hash_equals(self::base64UrlEncode($raw), $encoded)) {
            throw new RuntimeException('UC107_CONFIRMATION_INVALID', 400);
        }

        $key = self::deriveKey($masterKey);
        $aad = self::associatedData($scope);
        $iv = substr($raw, 0, self::IV_LENGTH);
        $tag = substr($raw, self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($raw, self::IV_LENGTH + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad
        );
        if (!is_string($plaintext)
            || preg_match('/^[1-9][0-9]*$/D', $plaintext) !== 1
            || (string) (int) $plaintext !== $plaintext) {
            throw new RuntimeException('UC107_CONFIRMATION_INVALID', 400);
        }

        return (int) $plaintext;
    }

    private static function associatedData(string $scope): string
    {
        // CURS and USOC use the normal-course confirmation reader; TALLER
        // must never reinterpret that token as a workshop confirmation.
        if ($scope !== 'COURSE' && $scope !== 'TALLER') {
            throw new InvalidArgumentException('UC107_CONFIRMATION_SCOPE_INVALID');
        }
        return self::AAD . ':' . $scope;
    }

    private static function deriveKey(string $masterKey): string
    {
        // A length-valid but whitespace-only key has zero useful entropy.
        // Refuse it on both the issuer and the reader; keep all bytes of a
        // nonblank historical master key intact for V2 compatibility.
        if ($masterKey === '' || strlen($masterKey) > 4096
            || trim($masterKey) === '') {
            throw new RuntimeException('UC107_CONFIRMATION_KEY_REQUIRED', 400);
        }
        $key = hash_hkdf('sha256', $masterKey, 32, self::KEY_INFO);
        if (strlen($key) !== 32) {
            throw new RuntimeException('UC107_CONFIRMATION_KEY_UNAVAILABLE');
        }
        return $key;
    }

    private static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
