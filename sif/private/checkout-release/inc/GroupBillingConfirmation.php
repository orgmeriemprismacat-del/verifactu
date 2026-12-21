<?php

declare(strict_types=1);

/**
 * Session-backed GRUP fiscal confirmation. The signed PAY -> SIF intent is
 * only created in the subsequent POST after this CSRF and nonce validation.
 */
final class GroupBillingConfirmation
{
    private const SESSION_KEY = 'uc014_group_billing_confirmation_v1';
    private const MAX_SCOPES = 8;

    public static function begin(array $scope, string $token, array $payer): string
    {
        self::assertToken($scope, $token);
        $validatedPayer = self::normalizePayer($payer);
        self::openSession();
        $csrf = bin2hex(random_bytes(32));
        // Two distinct GRUP IDPAGs must not cancel each other's browser tabs.
        // Reopening the SAME IDPAG revokes its previous CSRF and fiscal nonce.
        $entries = self::liveEntries();
        $slot = self::scopeSlot($scope);
        unset($entries[$slot]);
        $entries[$slot] = [
            'key' => self::identity($scope, $token),
            'csrf' => $csrf,
            'expires_at' => GroupCheckoutToken::verify($token)['expires_at'],
            'payer' => $validatedPayer,
        ];
        if (count($entries) > self::MAX_SCOPES) {
            array_shift($entries);
        }
        $_SESSION[self::SESSION_KEY] = ['entries' => $entries];
        session_write_close();
        return $csrf;
    }

    public static function confirm(
        array $scope,
        string $token,
        string $csrf,
        array $billing,
        ?array $declaredPayer = null,
        bool $actionValid = true
    ): array {
        self::assertToken($scope, $token);
        self::openSession();
        $session = self::currentEntry($scope);
        if (!self::entryMatches($session, $scope, $token)
            || !is_string($session['csrf'] ?? null)
            || !hash_equals($session['csrf'], $csrf)) {
            session_write_close();
            throw new RuntimeException('GROUP_BILLING_CONFIRMATION_STALE');
        }
        // A valid CSRF replacement revokes the previous fiscal nonce even
        // if the edited data later fails validation. Other IDPAGs survive.
        if (self::isLegacyEntry()) {
            unset($_SESSION[self::SESSION_KEY]['confirmed']);
        } else {
            $entries = self::liveEntries();
            $slot = self::scopeSlot($scope);
            if (!isset($entries[$slot]) || !self::entryMatches($entries[$slot], $scope, $token)) {
                session_write_close();
                throw new RuntimeException('GROUP_BILLING_CONFIRMATION_STALE');
            }
            unset($entries[$slot]['confirmed']);
            $_SESSION[self::SESSION_KEY] = ['entries' => $entries];
        }
        // Validate consent and session BEFORE inspecting editable fiscal data.
        // Keep the PAY session lock until the authorized confirmation is saved.
        try {
            // A missing or malformed action is still an authenticated edit;
            // it revokes old consent, but cannot create a replacement nonce.
            if (!$actionValid) {
                throw new RuntimeException('GROUP_BILLING_CONFIRMATION_POST_MALFORMED');
            }
            $fiscal = CourseBillingConfirmation::normalize($billing);
            $checkedPayer = $declaredPayer === null ? null : self::normalizePayer($declaredPayer);
        } catch (Throwable $error) {
            session_write_close();
            throw $error;
        }
        $nonce = bin2hex(random_bytes(32));
        $confirmed = [
            'billing' => $fiscal,
            'payer' => $checkedPayer ?? $session['payer'],
            'group_scope' => $scope['group_scope'],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'nonce_hash' => hash('sha256', $nonce),
        ];
        if (self::isLegacyEntry()) {
            // Existing V1 single-slot sessions are readable until their token
            // expires, but a new begin() converts them to bounded multi-scope.
            $_SESSION[self::SESSION_KEY]['confirmed'] = $confirmed;
        } else {
            $entries = self::liveEntries();
            $slot = self::scopeSlot($scope);
            if (!isset($entries[$slot]) || !self::entryMatches($entries[$slot], $scope, $token)) {
                session_write_close();
                throw new RuntimeException('GROUP_BILLING_CONFIRMATION_STALE');
            }
            $entries[$slot]['confirmed'] = $confirmed;
            $_SESSION[self::SESSION_KEY] = ['entries' => $entries];
        }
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
        $session = self::currentEntry($scope);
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

    /** One active confirmation per GRUP IDPAG, with independent other groups. */
    private static function scopeSlot(array $scope): string
    {
        return 'idpag:' . (string) $scope['group_scope']['idpag'];
    }

    /** @return array<string,array<string,mixed>> */
    private static function liveEntries(): array
    {
        $stored = $_SESSION[self::SESSION_KEY] ?? null;
        $entries = is_array($stored) ? ($stored['entries'] ?? null) : null;
        if (!is_array($entries)) return [];
        $live = [];
        foreach ($entries as $slot => $entry) {
            if (!is_string($slot) || !preg_match('/^idpag:[1-9][0-9]*$/D', $slot)
                || !is_array($entry) || !is_string($entry['key'] ?? null)
                || preg_match('/^[a-f0-9]{64}$/D', $entry['key']) !== 1
                || (int) ($entry['expires_at'] ?? 0) <= time()) {
                continue;
            }
            $live[$slot] = $entry;
        }
        return $live;
    }

    private static function isLegacyEntry(): bool
    {
        $stored = $_SESSION[self::SESSION_KEY] ?? null;
        return is_array($stored) && isset($stored['key']) && !isset($stored['entries']);
    }

    private static function currentEntry(array $scope): ?array
    {
        $stored = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($stored)) return null;
        if (self::isLegacyEntry()) return $stored;
        $entry = is_array($stored['entries'] ?? null)
            ? ($stored['entries'][self::scopeSlot($scope)] ?? null)
            : null;
        return is_array($entry) ? $entry : null;
    }

    private static function normalizePayer(array $payer): array
    {
        // Preserve typed, Unicode and XML-safe payer checks integrated at
        // main (UC-128); never cast browser form arrays to "Array".
        if (!is_string($payer['name'] ?? null)
            || !is_string($payer['document'] ?? null)) {
            throw new RuntimeException('GROUP_DECLARED_PAYER_INVALID');
        }
        $name = trim($payer['name']);
        $document = strtoupper(trim($payer['document']));
        $payerCharacters = preg_match_all('/./us', $name);
        if (!is_int($payerCharacters) || $payerCharacters < 2 || $payerCharacters > 150
            || preg_match('/[^\p{Z}\p{C}]/u', $name) !== 1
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
        $identity = [$token, $scope['group_scope']];
        if (getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED')==='1'
            && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')==='1') {
            $access=$GLOBALS['prisma_payment_verified_payer']['grouped_payment_access']??null;
            if (!is_array($access)||($access['source']??null)!=='GRUP'
                || ($access['idpag']??null)!==($scope['group_scope']['idpag']??null)
                || !is_string($access['scope_sha256']??null))
                throw new RuntimeException('GROUPED_BILLING_ACCESS_CHANGED');
            $identity[]=$access['scope_sha256'];
        }
        return hash('sha256', json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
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
