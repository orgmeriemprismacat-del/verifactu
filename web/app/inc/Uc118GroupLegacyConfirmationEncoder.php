<?php
declare(strict_types=1);

/**
 * UC-118 legacy group enrollment bearer, preserving the exact V1 wire format:
 * base64(IV[16] || HMAC-SHA256(ciphertext)[32] || AES-128-CBC ciphertext).
 * This is NOT a PAY gp2 token or a replacement for journal bearer equality.
 */
final class Uc118GroupLegacyConfirmationEncoder
{
    private const CIPHER = 'AES-128-CBC';

    /** Prepare the random IV before claiming UC107 receipts or IDPAG. */
    public static function prepareIv(): string
    {
        $length = openssl_cipher_iv_length(self::CIPHER);
        if ($length !== 16) {
            throw new RuntimeException('UC118_GROUP_CONFIRMATION_CRYPTO_UNAVAILABLE');
        }
        $strong = false;
        $iv = openssl_random_pseudo_bytes($length, $strong);
        if (!is_string($iv) || strlen($iv) !== $length || !$strong) {
            throw new RuntimeException('UC118_GROUP_CONFIRMATION_CRYPTO_UNAVAILABLE');
        }
        return $iv;
    }

    /** Use only the durable IDPAG after reservation, never mint a new one. */
    public static function issue(int $idpag, string $existingKey, string $iv): string
    {
        if ($idpag <= 0 || $existingKey === '' || strlen($iv) !== 16) {
            throw new InvalidArgumentException('UC118_GROUP_CONFIRMATION_CONTEXT_INVALID');
        }
        $ciphertext = openssl_encrypt((string) $idpag, self::CIPHER,
            $existingKey, OPENSSL_RAW_DATA, $iv);
        if (!is_string($ciphertext) || $ciphertext === ''
            || strlen($ciphertext) % 16 !== 0) {
            throw new RuntimeException('UC118_GROUP_CONFIRMATION_CRYPTO_UNAVAILABLE');
        }
        $mac = hash_hmac('sha256', $ciphertext, $existingKey, true);
        return base64_encode($iv . $mac . $ciphertext);
    }
}
