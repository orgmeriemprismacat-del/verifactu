<?php

final class CourseCheckoutToken
{
    private const PREFIX = 'v1';
    private const TTL_SECONDS = 1800;

    public static function issue(int $idPag, int $enrollmentId): string
    {
        if ($idPag < 1 || $enrollmentId < 1) {
            throw new RuntimeException('COURSE_CHECKOUT_IDENTITY_INVALID');
        }

        $expiresAt = time() + self::TTL_SECONDS;
        $payload = implode('.', [
            self::PREFIX,
            (string) $idPag,
            (string) $enrollmentId,
            (string) $expiresAt,
        ]);

        return $payload . '.' . self::signature($payload);
    }

    /**
     * @return array{idpag:int,enrollment_id:int,expires_at:int}
     */
    public static function verify(string $token): array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 5 || $parts[0] !== self::PREFIX) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_INVALID');
        }

        [, $idPagRaw, $enrollmentIdRaw, $expiresAtRaw, $signature] = $parts;
        if (!ctype_digit($idPagRaw)
            || !ctype_digit($enrollmentIdRaw)
            || !ctype_digit($expiresAtRaw)
            || (int) $idPagRaw < 1
            || (int) $enrollmentIdRaw < 1
            || $signature === ''
        ) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_INVALID');
        }

        $expiresAt = (int) $expiresAtRaw;
        $now = time();
        if ($expiresAt < $now || $expiresAt > ($now + self::TTL_SECONDS + 60)) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_EXPIRED');
        }

        $payload = implode('.', [
            self::PREFIX,
            $idPagRaw,
            $enrollmentIdRaw,
            $expiresAtRaw,
        ]);
        if (!hash_equals(self::signature($payload), $signature)) {
            throw new RuntimeException('COURSE_CHECKOUT_TOKEN_INVALID');
        }

        return [
            'idpag' => (int) $idPagRaw,
            'enrollment_id' => (int) $enrollmentIdRaw,
            'expires_at' => $expiresAt,
        ];
    }

    private static function signature(string $payload): string
    {
        $secret = (string) getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
        if (strlen($secret) < 32) {
            throw new RuntimeException('UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED');
        }

        $mac = hash_hmac(
            'sha256',
            'UC014|COURSE_CHECKOUT|' . $payload,
            $secret,
            true
        );

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
