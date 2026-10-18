<?php

declare(strict_types=1);

/**
 * Session-backed group confirmation. Read-only until Redsys intent is created
 * by the server-side signed PAY -> SIF client in a subsequent request.
 */
final class GroupBillingConfirmation
{
    private const SESSION_KEY = 'uc014_group_billing_confirmation_v1';

    public static function begin(array $scope, string $token, array $payer): string
    {
        self::assertToken($scope, $token);
        $validatedPayer = self::normalizePayer($payer);
        self::openSession();
        $csrf = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = [
            'key' => self::identity($scope, $token),
            'csrf' => $csrf,
            'expires_at' => GroupCheckoutToken::verify($token)['expires_at'],
            'payer' => $validatedPayer,
        ];
        session_write_close();
        return $csrf;
    }

    public static function confirm(
        array $scope,
        string $token,
        string $csrf,
        array $billing,
        ?array $declaredPayer = null
    ): array
    {
        self::assertToken($scope, $token);
        self::openSession();
        $session = $_SESSION[self::SESSION_KEY] ?? null;
        if (!self::entryMatches($session, $scope, $token)
            || !is_string($session['csrf'] ?? null)
            || !hash_equals($session['csrf'], $csrf)) {
            session_write_close();
            throw new RuntimeException('GROUP_BILLING_CONFIRMATION_STALE');
        }
        // Authenticated correction replaces the previous consent attempt.
        // If fiscal validation now fails (422), the old nonce must not remain
        // payable with an obsolete recipient. Never revoke on forged CSRF.
        unset($_SESSION[self::SESSION_KEY]['confirmed']);
        // A payer distinct from the fiscal recipient is explicitly declared;
        // authenticate the session CSRF before any correctable field error.
        try {
            $fiscal = CourseBillingConfirmation::normalize($billing);
            $checkedPayer = $declaredPayer === null ? null : self::normalizePayer($declaredPayer);
        } catch (\Throwable $error) {
            session_write_close();
            throw $error;
        }
        $nonce = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY]['confirmed'] = [
            'billing' => $fiscal,
            'payer' => $checkedPayer ?? $session['payer'],
            'group_scope' => $scope['group_scope'],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'nonce_hash' => hash('sha256', $nonce),
        ];
        session_write_close();
        return [
            'nonce' => $nonce, 'billing' => $fiscal,
            'payer' => $checkedPayer ?? $session['payer'],
        ];
    }

    public static function requireConfirmed(array $scope, string $token, string $nonce): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $nonce)) {
            throw new RuntimeException('GROUP_BILLING_CONFIRMATION_REQUIRED');
        }
        self::assertToken($scope, $token);
        self::openSession();
        $session = $_SESSION[self::SESSION_KEY] ?? null;
        $confirmed = is_array($session) ? ($session['confirmed'] ?? null) : null;
        $valid = self::entryMatches($session, $scope, $token)
            && is_array($confirmed)
            && is_string($confirmed['nonce_hash'] ?? null)
            && hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce))
            && ($confirmed['group_scope'] ?? null) === $scope['group_scope'];
        session_write_close();
        if (!$valid) throw new RuntimeException('GROUP_BILLING_CONFIRMATION_REQUIRED');
        return [
            'billing' => CourseBillingConfirmation::normalize($confirmed['billing']),
            'payer' => $confirmed['payer'],
            'confirmed_at' => $confirmed['confirmed_at'],
            'group_scope' => $confirmed['group_scope'],
        ];
    }

    private static function normalizePayer(array $payer): array
    {
        // Never turn array-valued POST inputs into the literal word "Array".
        if (!is_string($payer['name'] ?? null) || !is_string($payer['document'] ?? null)) {
            throw new RuntimeException('GROUP_DECLARED_PAYER_INVALID');
        }
        $name = trim($payer['name']);
        $document = strtoupper(trim($payer['document']));
        $payerCharacters = preg_match_all('/./us', $name);
        if (!is_int($payerCharacters) || $payerCharacters < 2 || $payerCharacters > 150
            || preg_match('/[^\p{Z}\p{C}]/u', $name) !== 1
            // Embedded bidi/zero-width controls and XML noncharacters are
            // unsafe even if other visible letters are present.
            || preg_match('/\p{Cf}/u', $name) === 1
            || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $name) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/', $name)
            || !preg_match('/^[A-Z0-9.\- ]{5,30}$/D', $document)) {
            throw new RuntimeException('GROUP_DECLARED_PAYER_INVALID');
        }
        return [
            'name' => $name, 'document' => $document,
            'source' => 'PAY_CHECKOUT_DECLARED',
        ];
    }

    private static function assertToken(array $scope, string $token): void
    {
        $identity = GroupCheckoutToken::verify($token);
        if (!is_array($scope['group_scope'] ?? null)
            || $identity['idpag'] !== ($scope['group_scope']['idpag'] ?? null)
            || !is_string($scope['amount'] ?? null)
            || $scope['amount'] !== ($scope['group_scope']['amount'] ?? null)
            || !is_array($scope['group_scope']['inscription_ids'] ?? null)
            || $scope['group_scope']['inscription_ids'] === []) {
            throw new RuntimeException('GROUP_BILLING_SCOPE_MISMATCH');
        }
    }

    private static function identity(array $scope, string $token): string
    {
        return hash('sha256', json_encode([
            $token, $scope['group_scope'],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function entryMatches(mixed $session, array $scope, string $token): bool
    {
        return is_array($session)
            && is_string($session['key'] ?? null)
            && hash_equals($session['key'], self::identity($scope, $token))
            && (int) ($session['expires_at'] ?? 0) > time();
    }

    private static function openSession(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            throw new RuntimeException('GROUP_BILLING_SESSION_ALREADY_ACTIVE');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_BILLING');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) throw new RuntimeException('GROUP_BILLING_SESSION_UNAVAILABLE');
    }
}
