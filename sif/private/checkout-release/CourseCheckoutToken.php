<?php

declare(strict_types=1);

/**
 * UC-014: short-lived, integrity-protected handoff from course checkout to the payment page.
 * Not an authorization to charge: the receiving endpoint MUST reread the enrollment and balance.
 * This class is inactive until the checkout endpoints are deliberately wired to it.
 */
final class CourseCheckoutToken
{
    private const VERSION = 'v1';
    private const TTL_SECONDS = 1800;
    private const CLOCK_SKEW_SECONDS = 60;
    private const MAX_TOKEN_LENGTH = 256;
    private const HMAC_CONTEXT = 'UC014|COURSE_CHECKOUT|';

    public static function issue(int $idPag, int $enrollmentId): string
    {
        if ($idPag < 1 || $enrollmentId < 1) {
            throw new RuntimeException('COURSE_CHECKOUT_IDENTITY_INVALID');
        }

        $payload = implode('.', [self::VERSION, (string) $idPag, (string) $enrollmentId,
            (string) (time() + self::TTL_SECONDS)]);
        return $payload . '.' . self::signature($payload);
    }

    /**
     * Durable, authenticated IDPAG locator for payment mail. No enrollment
     * is created from this token and it never authorizes checkout by itself.
     * Each opening must resolve the current scope and pass OTP/revocation.
     */
    public static function issueInvitation(int $idpag, string $source = 'CURS'): string
    {
        if ($idpag < 1) throw new RuntimeException('COURSE_INVITATION_IDENTITY_INVALID');
        $prefix = match ($source) { 'CURS' => 'ci2', 'TALLER' => 'ti2', default => throw new RuntimeException('COURSE_INVITATION_IDENTITY_INVALID') };
        if (!self::invitationEnabled($source)) throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        $payload = $prefix . '.' . $idpag;
        return $payload . '.' . self::invitationMac($payload);
    }

    public static function verifyInvitation(string $token, string $source = 'CURS'): int
    {
        $prefix = match ($source) { 'CURS' => 'ci2', 'TALLER' => 'ti2', default => throw new RuntimeException('COURSE_INVITATION_INVALID') };
        if (!self::invitationEnabled($source) || strlen($token) > 256 || !preg_match('/^' . $prefix . '[.]([1-9][0-9]*)[.]([a-f0-9]{64})$/D', $token, $m)
            || ($id = self::positiveCanonicalInt($m[1])) === null
            || !hash_equals(self::invitationMac($prefix . '.' . $m[1]), $m[2])) {
            throw new RuntimeException('COURSE_INVITATION_INVALID');
        }
        return $id;
    }

    private static function invitationMac(string $payload): string
    {
        $environment = (string) getenv('SIF_ENV');
        $secret = (string) getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
        if (!in_array($environment, ['development', 'preproduction'], true)
            || strlen($secret) < 32 || str_contains($secret, '<') || str_contains($secret, '>')) {
            throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        }
        return hash_hmac('sha256', 'UC014|COURSE_INVITATION|' . $environment . '|' . $payload, $secret);
    }

    public static function invitationEnabled(string $source = 'CURS'): bool
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'
            || getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1') return false;
        return match ($source) {
            'CURS' => getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') === '1'
                && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') === '1',
            // Existing separate DEV-only TALLER access; no bank cutover.
            'TALLER' => getenv('SIF_ENV') === 'development'
                && getenv('SIF_PAYMENT_TALLER_ACCESS_CODE_ENABLED') === '1',
            default => false,
        };
    }

    /** @return array{idpag:int,enrollment_id:int,expires_at:int} */
    public static function verify(string $token): array
    {
        if ($token === '' || strlen($token) > self::MAX_TOKEN_LENGTH || trim($token) !== $token) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_INVALID');
        }
        $parts = explode('.', $token);
        if (count($parts) !== 5 || $parts[0] !== self::VERSION) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_INVALID');
        }
        [, $rawIdPag, $rawEnrollment, $rawExpiry, $receivedMac] = $parts;
        $idPag = self::positiveCanonicalInt($rawIdPag);
        $enrollmentId = self::positiveCanonicalInt($rawEnrollment);
        $expiresAt = self::positiveCanonicalInt($rawExpiry);
        if ($idPag === null || $enrollmentId === null || $expiresAt === null
            || preg_match('/^[A-Za-z0-9_-]{43}$/D', $receivedMac) !== 1) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_INVALID');
        }

        $payload = implode('.', [self::VERSION, $rawIdPag, $rawEnrollment, $rawExpiry]);
        if (!hash_equals(self::signature($payload), $receivedMac)) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_INVALID');
        }
        $now = time();
        if ($expiresAt <= $now || $expiresAt > $now + self::TTL_SECONDS + self::CLOCK_SKEW_SECONDS) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_EXPIRED');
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
        $secret = (string) getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
        if (strlen($secret) < 32) {
            throw new RuntimeException('UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED');
        }
        $mac = hash_hmac('sha256', self::HMAC_CONTEXT . $payload, $secret, true);
        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
