<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
require_once PrismaWebLayout::path('inc/CourseBillingConfirmation.php');

/** One authenticated checkout consent and one stable request key per nonce. */
final class RecipientScopedBillingConfirmation
{
    private const KEY = 'uc088_recipient_billing_v1';
    private const LIMIT = 16;

    public static function begin(array $scope, string $token, ?string $settledRequestKey = null): string
    {
        $identity = RecipientScopedCheckout::token($scope['source_type'], $token, $scope['idpag']);
        $scope = RecipientScopedCheckout::scope($scope, $scope['source_type'], $scope['idpag']);
        self::open();
        try {
            $entries = self::entries();
            $slot = self::slot($scope['source_type'], $scope['idpag']);
            $previous = $entries[$slot] ?? null;
            if (is_array($previous) && !empty($previous['confirmed']['attempted'])
                && (!is_string($settledRequestKey)
                    || ($previous['confirmed']['request']['request_key'] ?? null) !== $settledRequestKey)) {
                throw new RuntimeException('RECIPIENT_PAYMENT_ALREADY_STARTED', 409);
            }
            unset($entries[$slot]);
            $csrf = bin2hex(random_bytes(32));
            $entries[$slot] = [
                'token_hash' => hash('sha256', $token), 'scope' => $scope,
                'access_binding'=>self::accessBinding(),
                'expires_at' => $identity['expires_at'], 'csrf' => $csrf,
            ];
            while (count($entries) > self::LIMIT) {
                $removable = null;
                foreach ($entries as $candidate => $entry) {
                    if ($candidate !== $slot && empty($entry['confirmed']['attempted'])) { $removable = $candidate; break; }
                }
                if ($removable === null) throw new RuntimeException('RECIPIENT_BILLING_SESSION_LIMIT', 409);
                unset($entries[$removable]);
            }
            $_SESSION[self::KEY] = $entries;
            return $csrf;
        } finally { session_write_close(); }
    }

    public static function confirm(
        array $scope, string $token, string $csrf,
        mixed $selectedIds, mixed $amount, array $billing, array $payer,
        bool $inputValid = true, ?string $fiscalChoice = null
    ): array {
        RecipientScopedCheckout::token($scope['source_type'], $token, $scope['idpag']);
        $scope = RecipientScopedCheckout::scope($scope, $scope['source_type'], $scope['idpag']);
        self::open();
        try {
            $slot = self::slot($scope['source_type'], $scope['idpag']);
            $entries = self::entries(); $entry = $entries[$slot] ?? null;
            if (!self::matches($entry, $token) || !is_string($entry['csrf'] ?? null)
                || !hash_equals($entry['csrf'], $csrf)
                || ($entry['scope'] ?? null) !== $scope) {
                throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_STALE', 409);
            }
            if (!empty($entry['confirmed']['attempted'])) {
                throw new RuntimeException('RECIPIENT_PAYMENT_ALREADY_STARTED', 409);
            }
            // An authenticated correction revokes an older nonce even when
            // its replacement fields subsequently need a recoverable 422.
            unset($_SESSION[self::KEY][$slot]['confirmed']);
            // The page parses action and field types without rejecting before
            // this authenticated boundary. Malformed corrections must not leave
            // an earlier recipient resumable or mint a replacement nonce.
            if (!$inputValid) {
                throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
            }
            // The user must explicitly have the enrollment fiscal-data option
            // or the alternative-recipient option on every new checkout.
            // The choice never substitutes for validation of submitted fields.
            $allowedFiscalChoices = ['other'];
            foreach ($scope['billing_proposals'] ?? [] as $proposal) {
                $allowedFiscalChoices[] = $proposal['choice'];
            }
            if (!is_string($fiscalChoice) || !in_array($fiscalChoice, $allowedFiscalChoices, true)) {
                throw new RuntimeException('RECIPIENT_FISCAL_CHOICE_REQUIRED', 422);
            }
            $selected = RecipientScopedCheckout::selection($scope, $selectedIds, $amount);
            $billing = CourseBillingConfirmation::normalize($billing);
            $payer = CourseBillingConfirmation::normalizePayer($payer);
            if (($billing['id_type'] ?? 'NIF') !== 'NIF') {
                throw new RuntimeException('BILLING_IDENTIFICATION_REVIEW_REQUIRED', 422);
            }
            $recipient = 'NIF:' . $billing['nif'];
            foreach ($scope['lines'] as $line) {
                if (in_array($line['id_insc'], $selected['inscription_ids'], true)
                    && $line['recipient_key'] !== null && $line['recipient_key'] !== $recipient) {
                    throw new RuntimeException('RECIPIENT_BILLING_SELECTION_DIFFERENT_RECEIVER', 409);
                }
            }
            $nonce = bin2hex(random_bytes(32));
            $request = [
                'source_type' => $scope['source_type'], 'idpag' => $scope['idpag'],
                'requested_amount' => $selected['receipt_amount'],
                'selected_inscription_ids' => $selected['inscription_ids'],
                'scope_sha256' => $scope['scope_sha256'],
                'request_key' => hash('sha256', 'UC088|' . $nonce),
                'billing_confirmation' => [
                    'billing' => $billing, 'payer' => $payer,
                    'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
                    'recipient_payment_scope' => [
                        'source_type' => $scope['source_type'], 'idpag' => $scope['idpag'],
                        'recipient_key' => $recipient, 'receipt_amount' => $selected['receipt_amount'],
                        'inscription_ids' => $selected['inscription_ids'],
                        'snapshot_sha256' => $scope['scope_sha256'],
                    ],
                ],
            ];
            $_SESSION[self::KEY][$slot]['confirmed'] = [
                'nonce_hash' => hash('sha256', $nonce), 'request' => $request,
                'fiscal_choice' => $fiscalChoice,
            ];
            return ['nonce' => $nonce, 'request' => $request];
        } finally { session_write_close(); }
    }

    /**
     * Reopen an unlaunched review. The session lock makes this mutually
     * exclusive with forLaunch(): a bank attempt can never become editable.
     * Invalidate both the final nonce and the old CSRF before returning data.
     */
    public static function editConfirmed(
        string $sourceType, int $idpag, string $token, string $csrf, string $nonce
    ): array {
        RecipientScopedCheckout::token($sourceType, $token, $idpag);
        if (!preg_match('/^[a-f0-9]{64}$/D', $csrf) || !preg_match('/^[a-f0-9]{64}$/D', $nonce)) {
            throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_STALE', 409);
        }
        self::open();
        try {
            $slot = self::slot($sourceType, $idpag);
            $entry = self::entries()[$slot] ?? null;
            $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
            if (!self::matches($entry, $token) || !is_array($confirmed)
                || !is_string($entry['csrf'] ?? null) || !hash_equals($entry['csrf'], $csrf)
                || !is_string($confirmed['nonce_hash'] ?? null)
                || !hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce))
                || !is_array($confirmed['request'] ?? null)
                || !is_array($entry['scope'] ?? null)
                || ($confirmed['request']['source_type'] ?? null) !== $sourceType
                || ($confirmed['request']['idpag'] ?? null) !== $idpag
                || ($confirmed['request']['scope_sha256'] ?? null) !== ($entry['scope']['scope_sha256'] ?? null)) {
                throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_STALE', 409);
            }
            if (!empty($confirmed['attempted'])) {
                throw new RuntimeException('RECIPIENT_PAYMENT_ALREADY_STARTED', 409);
            }
            $request = $confirmed['request'];
            $newCsrf = bin2hex(random_bytes(32));
            unset($_SESSION[self::KEY][$slot]['confirmed']);
            $_SESSION[self::KEY][$slot]['csrf'] = $newCsrf;
            return [
                'scope' => $entry['scope'],
                'csrf' => $newCsrf,
                'billing' => $request['billing_confirmation']['billing'],
                'payer' => $request['billing_confirmation']['payer'],
                'selected_inscription_ids' => $request['selected_inscription_ids'],
                'requested_amount' => $request['requested_amount'],
                'fiscal_choice' => is_string($confirmed['fiscal_choice'] ?? null)
                    ? $confirmed['fiscal_choice'] : 'other',
            ];
        } finally { session_write_close(); }
    }

    public static function requireConfirmed(string $sourceType, int $idpag, string $token, string $nonce): array
    {
        return self::confirmed($sourceType, $idpag, $token, $nonce, false);
    }

    /** Persist before HTTP: even a lost SIF response leaves a resumable request key. */
    public static function forLaunch(string $sourceType, int $idpag, string $token, string $nonce, ?array &$scope = null): array
    {
        return self::confirmed($sourceType, $idpag, $token, $nonce, true, $scope);
    }

    /** Fresh screens resume the exact request before attempting another scope read. */
    public static function resume(string $sourceType, int $idpag, string $token): ?array
    {
        return self::resumeEntry($sourceType, $idpag, $token, null, true);
    }

    /**
     * A repeated confirmation may recover an already attempted receipt, but
     * only after authenticating its original CSRF. An unattempted correction
     * revokes prior consent before any SIF scope lookup; confirm() alone may
     * create a replacement after revalidating the current scope and fields.
     */
    public static function resumeForConfirmation(
        string $sourceType, int $idpag, string $token, string $csrf,
        bool $inputValid = true
    ): ?array {
        return self::resumeEntry($sourceType, $idpag, $token, $csrf, $inputValid);
    }

    private static function resumeEntry(
        string $sourceType, int $idpag, string $token, ?string $csrf, bool $inputValid
    ): ?array
    {
        $identity = RecipientScopedCheckout::token($sourceType, $token, $idpag);
        self::open();
        try {
            $slot = self::slot($sourceType, $idpag);
            $entry = self::entries()[$slot] ?? null;
            $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
            if ($csrf !== null && (!self::matches($entry, $token)
                || !is_string($entry['csrf'] ?? null)
                || !hash_equals($entry['csrf'], $csrf))) {
                // A forged correction cannot rotate a valid nonce or rebind
                // its token, even when the bank request has already started.
                throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_STALE', 409);
            }
            if (!is_array($entry) || !is_array($confirmed)
                || !is_array($confirmed['request'] ?? null) || !is_array($entry['scope'] ?? null)
                || ($confirmed['request']['source_type'] ?? null) !== $sourceType
                || ($confirmed['request']['idpag'] ?? null) !== $idpag) return null;
            // Never skip the mandatory fiscal-choice screen for an unlaunched
            // receipt merely because a previous browser visit reached its
            // summary. The fresh begin() revokes that obsolete review/nonce.
            // Once the bank launch was attempted, the frozen fiscal identity
            // must instead be recovered read-only with its same request key.
            if ($csrf === null && empty($confirmed['attempted'])) {
                return null;
            }
            if ($csrf !== null) {
                if (empty($confirmed['attempted'])) {
                    // Do this before the caller reads the SIF scope: an outage
                    // or a changed balance must not resurrect the old recipient.
                    unset($_SESSION[self::KEY][$slot]['confirmed']);
                    if (!$inputValid) {
                        throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
                    }
                    return null;
                }
                if (!$inputValid) {
                    // Preserve the unresolved immutable request for a fresh
                    // recovery; an invalid action cannot silently resume it.
                    throw new RuntimeException('RECIPIENT_CHECKOUT_POST_INVALID', 409);
                }
            }
            if (($entry['access_binding']??null)!==self::accessBinding()) {
                // Preserve an attempted request for reconciliation, but never
                // expose or relaunch a receipt authorized for another payer.
                throw new RuntimeException('RECIPIENT_BILLING_ACCESS_CHANGED',409);
            }
            $nonce = bin2hex(random_bytes(32));
            // A renewed, authenticated token for this same family may recover
            // the original attempt; it never creates a different request key.
            $_SESSION[self::KEY][$slot]['token_hash'] = hash('sha256', $token);
            $_SESSION[self::KEY][$slot]['expires_at'] = $identity['expires_at'];
            $_SESSION[self::KEY][$slot]['confirmed']['nonce_hash'] = hash('sha256', $nonce);
            return ['nonce' => $nonce, 'request' => $confirmed['request'], 'scope' => $entry['scope'],
                'attempted' => !empty($confirmed['attempted'])];
        } finally { session_write_close(); }
    }

    private static function confirmed(string $sourceType, int $idpag, string $token, string $nonce, bool $markAttempted, ?array &$scope = null): array
    {
        RecipientScopedCheckout::token($sourceType, $token, $idpag);
        if (!preg_match('/^[a-f0-9]{64}$/D', $nonce)) {
            throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_REQUIRED', 409);
        }
        self::open();
        try {
            $entry = self::entries()[self::slot($sourceType, $idpag)] ?? null;
            $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
            if (!self::matches($entry, $token) || !is_array($confirmed)
                || !is_string($confirmed['nonce_hash'] ?? null)
                || !hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce))
                || !is_array($confirmed['request'] ?? null)) {
                throw new RuntimeException('RECIPIENT_BILLING_CONFIRMATION_REQUIRED', 409);
            }
            if ($markAttempted) {
                $_SESSION[self::KEY][self::slot($sourceType, $idpag)]['confirmed']['attempted'] = true;
                $_SESSION[self::KEY][self::slot($sourceType, $idpag)]['confirmed']['resume_until']
                    ??= time() + 43200;
            }
            $request = $confirmed['request'];
            if ($markAttempted) {
                $scope = $entry['scope'] ?? null;
                $stamp = $request['billing_confirmation']['confirmed_at'] ?? null;
                $confirmedAt = is_string($stamp) ? strtotime($stamp) : false;
                // This explicit, authenticated launch may occur after a
                // recovered handoff. Refresh only transport freshness; SIF
                // preserves the first timestamp and compares all fiscal data.
                if ($confirmedAt !== false && $confirmedAt < time() - 900) {
                    $request['billing_confirmation']['confirmed_at'] = gmdate('Y-m-d\TH:i:s\Z');
                }
            }
            return $request;
        } finally { session_write_close(); }
    }

    private static function matches(mixed $entry, string $token): bool
    {
        return is_array($entry) && is_string($entry['token_hash'] ?? null)
            && hash_equals($entry['token_hash'], hash('sha256', $token))
            && ($entry['access_binding']??null)===self::accessBinding()
            && is_int($entry['expires_at'] ?? null) && $entry['expires_at'] > time();
    }

    private static function accessBinding(): ?string
    {
        if (getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED')!=='1'
            || getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')!=='1') return null;
        $access=$GLOBALS['prisma_payment_verified_payer']['grouped_payment_access']??null;
        if (!is_array($access)||!is_string($access['scope_sha256']??null))
            throw new RuntimeException('RECIPIENT_BILLING_ACCESS_REQUIRED',403);
        return $access['scope_sha256'];
    }

    private static function slot(string $sourceType, int $idpag): string { return $sourceType . ':' . $idpag; }

    private static function entries(): array
    {
        $entries = $_SESSION[self::KEY] ?? [];
        if (!is_array($entries)) throw new RuntimeException('RECIPIENT_BILLING_SESSION_INVALID', 503);
        return array_filter($entries, static fn(mixed $entry): bool => is_array($entry)
            && ((is_int($entry['expires_at'] ?? null) && $entry['expires_at'] > time())
                || (!empty($entry['confirmed']['attempted'])
                    && is_int($entry['confirmed']['resume_until'] ?? null)
                    && $entry['confirmed']['resume_until'] > time())));
    }

    private static function open(): void
    {
        if (session_status() !== PHP_SESSION_NONE) throw new RuntimeException('RECIPIENT_BILLING_SESSION_ACTIVE', 503);
        ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_BILLING');
        $cookie = $_COOKIE['PRISMA_BILLING'] ?? null;
        session_id(is_string($cookie) && preg_match('/^[A-Za-z0-9,-]{16,128}$/D', $cookie) ? $cookie : '');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict']);
        if (!session_start()) throw new RuntimeException('RECIPIENT_BILLING_SESSION_UNAVAILABLE', 503);
    }
}
