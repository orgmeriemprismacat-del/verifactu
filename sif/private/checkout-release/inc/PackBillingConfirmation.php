<?php

declare(strict_types=1);

/**
 * Session-backed pack confirmation. Read-only until Redsys intent is created
 * by the server-side signed PAY -> SIF client in a subsequent request.
 */
final class PackBillingConfirmation
{
    private const SESSION_KEY = 'uc015_pack_billing_confirmation_v1';
    private const MAX_SCOPES = 8;

    public static function begin(array $scope, string $token, array $payer): string
    {
        self::assertToken($scope, $token);
        $validatedPayer = self::normalizePayer($payer);
        self::openSession();
        $csrf = bin2hex(random_bytes(32));
        // Independent PACK checkouts in two tabs must not overwrite each other.
        // Reopening the SAME IDPAG revokes its previous CSRF and nonce.
        $entries = self::liveEntries();
        $slot = self::scopeSlot($scope);
        unset($entries[$slot]);
        $entries[$slot] = [
            'key' => self::identity($scope, $token),
            'csrf' => $csrf,
            'expires_at' => PackCheckoutToken::verify($token)['expires_at'],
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
    ): array
    {
        self::assertToken($scope, $token);
        self::openSession();
        $session = self::currentEntry($scope);
        if (!self::entryMatches($session, $scope, $token)
            || !is_string($session['csrf'] ?? null)
            || !hash_equals($session['csrf'], $csrf)) {
            session_write_close();
            throw new RuntimeException('PACK_BILLING_CONFIRMATION_STALE');
        }
        // A CSRF-authenticated attempt to replace confirmed fiscal data
        // revokes the OLD nonce even if the new fields fail with a recoverable
        // 422. Only the matching IDPAG is affected; keep unrelated PACKs.
        // Do not let a forged CSRF revoke another person's consent.
        if (self::isLegacyEntry()) {
            unset($_SESSION[self::SESSION_KEY]['confirmed']);
        } else {
            unset($_SESSION[self::SESSION_KEY]['entries'][self::scopeSlot($scope)]['confirmed']);
        }
        // Never expose an editable fiscal field error to a request whose
        // PACK session, commercial scope or CSRF has not been authenticated.
        // Keep the lock until validated consent is written to this IDPAG.
        try {
            // A missing or malformed action is still an authenticated edit;
            // it revokes old consent, but cannot create a replacement nonce.
            if (!$actionValid) {
                throw new RuntimeException('PACK_BILLING_CONFIRMATION_POST_MALFORMED');
            }
            $fiscal = CourseBillingConfirmation::normalize($billing);
            // The AEAT immutable NombreRazon is at most 120 Unicode chars.
            // Check only the fiscal recipient AFTER CSRF and scope validation,
            // so an authenticated invalid correction yields an editable 422
            // with the previous nonce already revoked. The declared payer
            // has its own independent 150-character limit.
            $nameCharacters = preg_match_all('/./us', $fiscal['name']);
            if (!is_int($nameCharacters) || $nameCharacters > 120) {
                throw new RuntimeException('BILLING_FIELD_INVALID_name');
            }
            // The declared payer remains distinct from the invoice recipient.
            $checkedPayer = $declaredPayer === null ? null : self::normalizePayer($declaredPayer);
        } catch (\Throwable $error) {
            session_write_close();
            throw $error;
        }
        $nonce = bin2hex(random_bytes(32));
        $confirmed = [
            'billing' => $fiscal,
            'payer' => $checkedPayer ?? $session['payer'],
            'pack_scope' => $scope['pack_scope'],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'nonce_hash' => hash('sha256', $nonce),
        ];
        if (self::isLegacyEntry()) {
            // A pre-existing single-slot session remains readable until it
            // expires or another checkout is started (safe re-confirmation).
            $_SESSION[self::SESSION_KEY]['confirmed'] = $confirmed;
        } else {
            $entries = self::liveEntries();
            $slot = self::scopeSlot($scope);
            // Expiry may occur between CSRF validation and this write.
            if (!isset($entries[$slot]) || !self::entryMatches($entries[$slot], $scope, $token)) {
                session_write_close();
                throw new RuntimeException('PACK_BILLING_CONFIRMATION_STALE');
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
            throw new RuntimeException('PACK_BILLING_CONFIRMATION_REQUIRED');
        }
        self::assertToken($scope, $token);
        self::openSession();
        $session = self::currentEntry($scope);
        $confirmed = is_array($session) ? ($session['confirmed'] ?? null) : null;
        $valid = self::entryMatches($session, $scope, $token)
            && is_array($confirmed)
            && is_string($confirmed['nonce_hash'] ?? null)
            && hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce))
            && ($confirmed['pack_scope'] ?? null) === $scope['pack_scope'];
        session_write_close();
        if (!$valid) throw new RuntimeException('PACK_BILLING_CONFIRMATION_REQUIRED');
        return [
            'billing' => CourseBillingConfirmation::normalize($confirmed['billing']),
            'payer' => $confirmed['payer'],
            'confirmed_at' => $confirmed['confirmed_at'],
            'pack_scope' => $confirmed['pack_scope'],
        ];
    }

    /** Each IDPAG has at most one live fiscal confirmation in this PAY session. */
    private static function scopeSlot(array $scope): string
    {
        return 'idpag:' . (string) $scope['pack_scope']['idpag'];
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
                || !preg_match('/^[a-f0-9]{64}$/D', $entry['key'])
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
        // Reject forged array-valued form fields before any string cast:
        // the billing payer must be explicitly declared visible text.
        if (!is_string($payer['name'] ?? null)
            || !is_string($payer['document'] ?? null)) {
            throw new RuntimeException('PACK_DECLARED_PAYER_INVALID');
        }
        $name = trim($payer['name']);
        $document = strtoupper(trim($payer['document']));
        // PHP strlen counts UTF-8 bytes, not the form's Unicode characters.
        $payerCharacters = preg_match_all('/./us', $name);
        if (!is_int($payerCharacters) || $payerCharacters < 2 || $payerCharacters > 150
            || preg_match('/[^\p{Z}\p{C}]/u', $name) !== 1
            // Prevent bidirectional and zero-width spoofing inside a visible payer name.
            || preg_match('/\p{Cf}/u', $name) === 1
            // A name with XML 1.0 noncharacters can pass Unicode presence
            // but cannot become a valid immutable fiscal document/preview.
            || preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/uD', $name) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/', $name)
            || !preg_match('/^[A-Z0-9.\- ]{5,30}$/D', $document)) {
            throw new RuntimeException('PACK_DECLARED_PAYER_INVALID');
        }
        return [
            'name' => $name, 'document' => $document,
            'source' => 'PAY_CHECKOUT_DECLARED',
        ];
    }

    private static function assertToken(array $scope, string $token): void
    {
        $identity = PackCheckoutToken::verify($token);
        if (!is_array($scope['pack_scope'] ?? null)
            || $identity['idpag'] !== ($scope['pack_scope']['idpag'] ?? null)
            || !is_string($scope['amount'] ?? null)
            || $scope['amount'] !== ($scope['pack_scope']['amount'] ?? null)
            || !is_array($scope['pack_scope']['inscription_ids'] ?? null)
            || $scope['pack_scope']['inscription_ids'] === []
            || (int) ($scope['pack_scope']['pack_id'] ?? 0) <= 0
            || !preg_match('/^[a-f0-9]{64}$/D', (string) ($scope['pack_scope']['snapshot_sha256'] ?? ''))) {
            throw new RuntimeException('PACK_BILLING_SCOPE_MISMATCH');
        }
    }

    private static function identity(array $scope, string $token): string
    {
        $identity = [$token, $scope['pack_scope']];
        if (getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED')==='1'
            && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')==='1') {
            $access=$GLOBALS['prisma_payment_verified_payer']['grouped_payment_access']??null;
            if (!is_array($access)||($access['source']??null)!=='PACK'
                || ($access['idpag']??null)!==($scope['pack_scope']['idpag']??null)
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
            throw new RuntimeException('PACK_BILLING_SESSION_ALREADY_ACTIVE');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_BILLING');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) throw new RuntimeException('PACK_BILLING_SESSION_UNAVAILABLE');
    }
}
