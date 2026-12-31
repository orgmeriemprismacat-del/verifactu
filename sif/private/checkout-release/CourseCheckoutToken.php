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

    /**
     * Resolve the complete delivery mode BEFORE claiming a receipt. The
     * returned signer only takes the newly reserved IDPAG. Never turn
     * incomplete native configuration into a less protected invitation.
     */
    public static function enrollmentSigner(string $database, string $master): Closure
    {
        if (trim($master) === '' || strlen($master) > 4096) {
            throw new RuntimeException('COURSE_INVITATION_KEY_INVALID');
        }
        $expectedDb = ['development'=>'web_dev', 'preproduction'=>'web_pre'][getenv('SIF_ENV')] ?? null;
        if (getenv('SIF_ENV') === 'production' && self::productionInvitationEnabled()
            && in_array($database, ['gestio', 'web'], true)) $expectedDb = $database;
        if ($expectedDb === null || $database !== $expectedDb) {
            throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        }
        if (self::invitationEnabled()) {
            // Distinguish invalid private signing configuration from policy denial.
            // Never fall back to ct1 when native OTP is required.
            try {
                self::invitationMac('preflight');
            } catch (RuntimeException $error) {
                throw new RuntimeException('COURSE_INVITATION_SIGNING_SECRET_INVALID', 503, $error);
            }
            return static fn(int $id): string => self::issueInvitation($id);
        }
        $key = self::transitionalKey($database, $master);
        return static function (int $id) use ($key): string {
            if ($id < 1) throw new RuntimeException('COURSE_INVITATION_IDENTITY_INVALID');
            $payload = 'ct1.' . $id;
            return $payload . '.' . hash_hmac('sha256', $payload, $key);
        };
    }

    /** DEV locator only. PAY still checks the current payer, source and balance. */
    public static function verifyTransitional(string $token, string $database, string $master): int
    {
        if (!preg_match('/^ct1[.]([1-9][0-9]{0,18})[.]([a-f0-9]{64})$/D', $token, $m)
            || (string)(int)$m[1] !== $m[1]) {
            throw new RuntimeException('COURSE_INVITATION_INVALID', 403);
        }
        $key = self::transitionalKey($database, $master);
        if (!hash_equals(hash_hmac('sha256', 'ct1.' . $m[1], $key), $m[2])) {
            throw new RuntimeException('COURSE_INVITATION_INVALID', 403);
        }
        return (int)$m[1];
    }

    private static function transitionalKey(string $database, string $master): string
    {
        if (getenv('SIF_ENV') !== 'development' || $database !== 'web_dev'
            || trim($master) === '' || strlen($master) > 4096) {
            throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        }
        foreach (['SIF_AEAT_ENABLED', 'SIF_FISCAL_QR_ENABLED', 'SIF_PAYMENT_ACCESS_OTP_ENABLED',
                  'SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED'] as $name) {
            if (!in_array(getenv($name), [false, '', '0'], true)) {
                throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
            }
        }
        $enabled = static function (string $name): bool {
            $value = getenv($name);
            if (!in_array($value, [false, '', '0', '1'], true)) {
                throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
            }
            return $value === '1';
        };
        $cutover = $enabled('SIF_REDSYS_COURSE_CUTOVER_ENABLED');
        $drained = $enabled('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED');
        $fence = $enabled('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV');
        $revocation = $enabled('SIF_PAYMENT_LINK_REVOCATION_ENABLED');
        if ($cutover !== $drained || (!$cutover && ($fence || $revocation))) {
            throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        }
        if ($cutover) {
            self::signature('preflight');
        }
        return hash_hkdf('sha256', $master, 32, 'prisma:development:web_dev:UC107:course-link:ct1');
    }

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
        $prefix = match ($source) { 'CURS' => 'ci2', default => throw new RuntimeException('COURSE_INVITATION_IDENTITY_INVALID') };
        if (!self::invitationEnabled($source)) throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        $payload = $prefix . '.' . $idpag;
        return $payload . '.' . self::invitationMac($payload);
    }

    public static function verifyInvitation(string $token, string $source = 'CURS'): int
    {
        $prefix = match ($source) { 'CURS' => 'ci2', default => throw new RuntimeException('COURSE_INVITATION_INVALID') };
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
        if (!in_array($environment, ['development', 'preproduction'], true) && !self::productionInvitationEnabled()
            || strlen($secret) < 32 || str_contains($secret, '<') || str_contains($secret, '>')) {
            throw new RuntimeException('COURSE_INVITATION_UNAVAILABLE');
        }
        return hash_hmac('sha256', 'UC014|COURSE_INVITATION|' . $environment . '|' . $payload, $secret);
    }

    /** Separate opt-in: PROD is never enabled by promotion or the DEV flags alone. */
    public static function productionInvitationEnabled(): bool
    {
        if (getenv('SIF_ENV') !== 'production') return false;
        foreach (['SIF_PAYMENT_COURSE_ACCESS_PROD_ENABLED', 'SIF_PAYMENT_ACCESS_OTP_ENABLED',
            'SIF_PAYMENT_LINK_REVOCATION_ENABLED', 'SIF_REDSYS_COURSE_CUTOVER_ENABLED',
            'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED', 'SIF_NOTIFICATION_ALLOW_PRODUCTION',
            'SIF_NOTIFICATION_SMTP_ENABLED'] as $name) {
            if (getenv($name) !== '1') return false;
        }
        // WEB shares only its course-signing secret with PAY; the OTP
        // challenge secret remains exclusively in PAY/SIF.
        $secret = (string) getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
        if (strlen($secret) < 32 || trim($secret) === '' || strpbrk($secret, '<>') !== false) return false;
        return true;
    }

    public static function invitationEnabled(string $source = 'CURS'): bool
    {
        if (getenv('SIF_ENV') === 'production') return $source === 'CURS' && self::productionInvitationEnabled();
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'
            || getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1') return false;
        return match ($source) {
            'CURS' => getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') === '1'
                && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') === '1',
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
