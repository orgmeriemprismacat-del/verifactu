<?php

declare(strict_types=1);

/** PAY session confirmation of gift's *invoice recipient*, not a Redsys payment. */
final class GiftBillingConfirmation
{
    private const SESSION_KEY = 'uc014_gift_billing_confirmation_v1';
    private const TTL = 1800;

    public static function begin(array $trusted, string $token, array $payer): string
    {
        self::assertToken($trusted, $token);
        $name = trim((string) ($payer['name'] ?? ''));
        $document = strtoupper(trim((string) ($payer['document'] ?? '')));
        if (strlen($name) < 2 || strlen($name) > 150
            || preg_match('/[\x00-\x1f\x7f<>]/', $name)
            || !preg_match('/^[A-Z0-9.\- ]{5,30}$/D', $document)) {
            throw new RuntimeException('GIFT_PAYER_INVALID');
        }
        self::session();
        $csrf = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = [
            'key' => self::key($trusted, $token),
            'expires_at' => time() + self::TTL,
            'csrf' => $csrf,
            'payer' => [
                'name' => $name, 'document' => $document,
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
        ];
        session_write_close();
        return $csrf;
    }

    public static function confirm(array $trusted, string $token, string $csrf, array $fields): array
    {
        self::assertToken($trusted, $token);
        $billing = CourseBillingConfirmation::normalize($fields);
        self::session();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        if (!self::same($entry, $trusted, $token)
            || !is_string($entry['csrf'] ?? null)
            || !hash_equals($entry['csrf'], $csrf)) {
            session_write_close();
            throw new RuntimeException('GIFT_BILLING_CONFIRMATION_STALE');
        }
        $nonce = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY]['confirmed'] = [
            'billing' => $billing,
            'payer' => $entry['payer'],
            'gift_scope' => $trusted['gift_scope'],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'nonce_hash' => hash('sha256', $nonce),
        ];
        session_write_close();
        return ['nonce' => $nonce, 'billing' => $billing];
    }

    public static function requireConfirmed(array $trusted, string $token, string $nonce): array
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $nonce)) {
            throw new RuntimeException('GIFT_BILLING_CONFIRMATION_REQUIRED');
        }
        self::assertToken($trusted, $token);
        self::session();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
        $valid = self::same($entry, $trusted, $token)
            && is_array($confirmed)
            && is_string($confirmed['nonce_hash'] ?? null)
            && hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce))
            && ($confirmed['gift_scope'] ?? null) === $trusted['gift_scope'];
        session_write_close();
        if (!$valid) throw new RuntimeException('GIFT_BILLING_CONFIRMATION_REQUIRED');
        return [
            'billing' => CourseBillingConfirmation::normalize($confirmed['billing']),
            'payer' => $confirmed['payer'],
            'gift_scope' => $confirmed['gift_scope'],
            'confirmed_at' => $confirmed['confirmed_at'],
        ];
    }

    private static function assertToken(array $trusted, string $token): void
    {
        $id = GiftCheckoutToken::verify($token);
        if ($id !== ($trusted['gift_scope']['gift_id'] ?? null)
            || !is_string($trusted['gift_scope']['amount'] ?? null)
            || !is_string($trusted['code_hash'] ?? null)) {
            throw new RuntimeException('GIFT_BILLING_IDENTITY_MISMATCH');
        }
    }

    private static function key(array $trusted, string $token): string
    {
        return hash('sha256', json_encode(
            [$token, $trusted['gift_scope'], $trusted['code_hash']], JSON_THROW_ON_ERROR
        ));
    }

    private static function same(mixed $entry, array $trusted, string $token): bool
    {
        return is_array($entry)
            && is_string($entry['key'] ?? null)
            && hash_equals($entry['key'], self::key($trusted, $token))
            && (int) ($entry['expires_at'] ?? 0) > time();
    }

    private static function session(): void
    {
        if (session_status() !== PHP_SESSION_NONE) throw new RuntimeException('GIFT_SESSION_ACTIVE');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_BILLING');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) throw new RuntimeException('GIFT_SESSION_FAILED');
    }
}
