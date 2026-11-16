<?php
declare(strict_types=1);

/**
 * UC118 GRUP academic confirmation capability (V2).
 *
 * Opaque, path-safe HMAC-SHA256; never reveals IDPAG or participant identity.
 * The immutable, byte-for-byte RETURN_TOKEN committed in
 * group_enrollment_attempts is the only read authorization. This token is
 * NOT a gp2 payment capability and cannot start any fiscal operation.
 *
 * V1 CBC envelopes remain readable for historical confirmations only.
 */
final class Uc118GroupConfirmationTokenV2
{
    public const PREFIX = 'gc2.';
    private const CONTEXT = "prisma:uc118:group-academic-confirmation:v2";
    private const KEY_INFO = "prisma:uc118:group-academic-confirmation:key:v2";

    /** Prepare cryptographic randomness before reserving IDPAG/UC107 receipts. */
    public static function prepareNonce(): string
    {
        return random_bytes(32);
    }

    public static function issue(int $idpag, string $existingKey, string $nonce): string
    {
        if ($idpag <= 0 || $existingKey === '' || trim($existingKey) === ''
            || strlen($existingKey) > 4096 || strlen($nonce) !== 32) {
            throw new InvalidArgumentException('UC118_GROUP_CONFIRMATION_V2_CONTEXT_INVALID');
        }
        $key = hash_hkdf('sha256', $existingKey, 32, self::KEY_INFO);
        if (!is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('UC118_GROUP_CONFIRMATION_V2_KEY_UNAVAILABLE');
        }
        // Include scope, durable IDPAG and independent 256-bit nonce.
        // Only the derived digest is published; never the source IDPAG.
        $digest = hash_hmac(
            'sha256',
            self::CONTEXT . "\0" . (string) $idpag . "\0" . $nonce,
            $key
        );
        return self::PREFIX . $digest;
    }

    public static function validEnvelope(string $token): bool
    {
        return preg_match('/^gc2\.[a-f0-9]{64}$/D', $token) === 1;
    }
}
