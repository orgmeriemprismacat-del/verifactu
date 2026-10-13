<?php

declare(strict_types=1);

/**
 * UC-014: short-lived, integrity-protected handoff from course checkout to the payment page.
 * Not an authorization to charge: the receiving endpoint MUST reread the enrollment and balance.
 * This class is inactive until the checkout endpoints are deliberately wired to it.
 */
final class TallerCheckoutToken
{
    private const VERSION = 'v1';
    private const TTL_SECONDS = 1800;
    private const CLOCK_SKEW_SECONDS = 60;
    private const MAX_TOKEN_LENGTH = 256;
    private const HMAC_CONTEXT = 'UC014A|TALLER_CHECKOUT|';

    public static function issue(int $idPag, int $enrollmentId): string
    {
        if ($idPag < 1 || $enrollmentId < 1) {
            throw new RuntimeException('TALLER_CHECKOUT_IDENTITY_INVALID');
        }

        $payload = implode('.', [self::VERSION, (string) $idPag, (string) $enrollmentId,
            (string) (time() + self::TTL_SECONDS)]);
        return $payload . '.' . self::signature($payload);
    }

    /** @return array{idpag:int,enrollment_id:int,expires_at:int} */
    public static function verify(string $token): array
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH || trim($token) !== $token) {
            throw new RuntimeException('TALLER_CHECKOUT_TOKEN_INVALID');
        }
        $parts = explode('.', $token);
        if (count($parts) !== 5 || $parts[0] !== self::VERSION) {
            throw new RuntimeException('TALLER_CHECKOUT_TOKEN_INVALID');
        }
        [, $rawIdPag, $rawEnrollment, $rawExpiry, $receivedMac] = $parts;
        $idPag = self::positiveCanonicalInt($rawIdPag);
        $enrollmentId = self::positiveCanonicalInt($rawEnrollment);
        $expiresAt = self::positiveCanonicalInt($rawExpiry);
        if ($idPag === null || $enrollmentId === null || $expiresAt === null
            || preg_match('/^[A-Za-z0-9_-]{43}$/D', $receivedMac) !== 1) {
            throw new RuntimeException('TALLER_CHECKOUT_TOKEN_INVALID');
        }

        $payload = implode('.', [self::VERSION, $rawIdPag, $rawEnrollment, $rawExpiry]);
        if (!hash_equals(self::signature($payload), $receivedMac)) {
            throw new RuntimeException('TALLER_CHECKOUT_TOKEN_INVALID');
        }
        $now = time();
        if ($expiresAt <= $now || $expiresAt > $now + self::TTL_SECONDS + self::CLOCK_SKEW_SECONDS) {
            throw new RuntimeException('TALLER_CHECKOUT_TOKEN_EXPIRED');
        }

        return ['idpag' => $idPag, 'enrollment_id' => $enrollmentId, 'expires_at' => $expiresAt];
    }

    private static function positiveCanonicalInt(string $raw): ?int
    {
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1) {
            return null;
        }
        $integer = (int) $raw;
        return $integer > 0 && (string) $integer === $raw ? $integer : null;
    }

    private static function signature(string $payload): string
    {
        $secret = (string) getenv('UC014A_TALLER_CHECKOUT_HMAC_SECRET');
        if (strlen($secret) < 32) {
            throw new RuntimeException('UC014A_TALLER_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED');
        }
        $mac = hash_hmac('sha256', self::HMAC_CONTEXT . $payload, $secret, true);
        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
