<?php
declare(strict_types=1);

/** A durable locator, not a checkout credential. Context binds product, release
 * and environment; callers still verify current payer, generation, debt and OTP.
 * Separate HKDF keys for the stable synthetic nonce and authenticated cipher.
 * Equality of identical invitations is intentional (idempotent mail rendering).
 * No timestamp, database write, new secret, or fallback on a failed tag. */
if (!class_exists(PermanentPaymentInvitation::class,false)) {
final class PermanentPaymentInvitation
{
    private static function keys(string $secret, string $context): array
    {
        if (strlen($secret) < 32 || trim($secret) === '' || !in_array(getenv('SIF_ENV'),
            ['development','test','preproduction','production'], true)) {
            throw new RuntimeException('PERMANENT_INVITATION_KEY_UNAVAILABLE', 503);
        }
        $aad = 'PRISMA|PAY|PERMANENT|1|' . getenv('SIF_ENV') . '|' . $context;
        return [hash_hkdf('sha256', $secret, 32, $aad . '|cipher'),
            hash_hkdf('sha256', $secret, 32, $aad . '|nonce'), $aad];
    }

    public static function seal(string $plain, string $secret, string $context): string
    {
        if ($plain === '' || strlen($plain) > 256) throw new RuntimeException('PERMANENT_INVITATION_INVALID');
        [$key,$nonceKey,$aad] = self::keys($secret,$context);
        $nonce = substr(hash_hmac('sha256', $plain, $nonceKey, true), 0, 12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if (!is_string($cipher) || strlen($tag) !== 16) throw new RuntimeException('PERMANENT_INVITATION_CIPHER_UNAVAILABLE',503);
        return self::base64url($nonce . $tag . $cipher);
    }

    public static function open(string $encoded, string $secret, string $context): string
    {
        if (strlen($encoded) > 380 || !preg_match('/^[A-Za-z0-9_-]{39,380}$/D',$encoded))
            throw new RuntimeException('PERMANENT_INVITATION_INVALID',403);
        $raw = base64_decode(strtr($encoded,'-_','+/'),true);
        if (!is_string($raw) || strlen($raw) <= 28 || self::base64url($raw) !== $encoded)
            throw new RuntimeException('PERMANENT_INVITATION_INVALID',403);
        [$key,$nonceKey,$aad] = self::keys($secret,$context);
        $nonce = substr($raw,0,12);
        $plain = openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,substr($raw,12,16),$aad);
        if (!is_string($plain) || $plain === '' || !hash_equals($nonce,substr(hash_hmac('sha256',$plain,$nonceKey,true),0,12)))
            throw new RuntimeException('PERMANENT_INVITATION_INVALID',403);
        return $plain;
    }

    public static function positiveInt(string $raw): int
    {
        if (!preg_match('/^[1-9][0-9]*$/D',$raw) || (int)$raw <= 0 || (string)(int)$raw !== $raw)
            throw new RuntimeException('PERMANENT_INVITATION_INVALID',403);
        return (int)$raw;
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');
    }
}
}
