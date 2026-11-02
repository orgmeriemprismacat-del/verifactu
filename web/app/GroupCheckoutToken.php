<?php

declare(strict_types=1);

/** Signed handoff identity for UC-014 group checkout; never authorizes money. */
final class GroupCheckoutToken
{
    private const TTL = 1800;

    public static function issue(int $idpag): string
    {
        if ($idpag < 1) throw new RuntimeException('GROUP_CHECKOUT_ID_INVALID');
        $payload = 'g1.' . $idpag . '.' . (time() + self::TTL);
        return $payload . '.' . self::mac($payload);
    }

    /** @return array{idpag:int,expires_at:int} */
    public static function verify(string $token): array
    {
        if ($token === '' || strlen($token) > 256 || trim($token) !== $token) {
            throw new RuntimeException('GROUP_CHECKOUT_TOKEN_INVALID');
        }
        $parts = explode('.', $token);
        if (count($parts) !== 4 || $parts[0] !== 'g1'
            || !preg_match('/^[1-9][0-9]*$/D', $parts[1])
            || (string) (int) $parts[1] !== $parts[1]
            || !preg_match('/^[1-9][0-9]*$/D', $parts[2])
            || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $parts[3])) {
            throw new RuntimeException('GROUP_CHECKOUT_TOKEN_INVALID');
        }
        $payload = implode('.', array_slice($parts, 0, 3));
        if (!hash_equals(self::mac($payload), $parts[3])) {
            throw new RuntimeException('GROUP_CHECKOUT_TOKEN_INVALID');
        }
        $now = time();
        $expires = (int) $parts[2];
        if ($expires <= $now || $expires > $now + self::TTL + 60) {
            throw new RuntimeException('GROUP_CHECKOUT_TOKEN_EXPIRED');
        }
        return ['idpag' => (int) $parts[1], 'expires_at' => $expires];
    }

    private static function mac(string $payload): string
    {
        $secret = (string) getenv('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET');
        if (strlen($secret) < 32) {
            throw new RuntimeException('SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED');
        }
        return rtrim(strtr(base64_encode(
            hash_hmac('sha256', 'UC014|GROUP_CHECKOUT|' . $payload, $secret, true)
        ), '+/', '-_'), '=');
    }
}
