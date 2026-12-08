<?php
declare(strict_types=1);

/** A human confirmation on PAY is short-lived, stored on server and immutable. */
final class GiftBillingConfirmation
{
    private const KEY = 'uc017_billing_confirmation_v1';

    /** Only PAY's verified fresh context can select the automatic buyer recipient.
     *  Never pass request fields into $verified or $trusted.
     */
    public static function forFreshBuyer(array $trusted, string $token, array $verified): array
    {
        self::assertGift($trusted, $token);
        $billing = $trusted['billing'] ?? null;
        if (($verified['source'] ?? null) !== 'PAY_ACCESS_FRESH_ENROLLMENT'
            || ($verified['source_type'] ?? null) !== 'REGAL'
            || ($verified['kind'] ?? null) !== 'GIFT_BUYER'
            || ($verified['idpag'] ?? null) !== $trusted['gift_scope']['gift_id']
            || !is_array($billing)
            || ($trusted['buyer_address_declared'] ?? false) !== true
            || !is_array($trusted['buyer_document'] ?? null)
            || !GiftBillingScopeReader::supportsDirectBuyerDocument($trusted['buyer_document'])) {
            throw new RuntimeException('GIFT_FRESH_BUYER_BILLING_REQUIRED');
        }
        foreach (['name'=>'name','document'=>'nif','email'=>'email'] as $payerKey => $billingKey) {
            if (!is_string($verified[$payerKey] ?? null) || !is_string($billing[$billingKey] ?? null)
                || trim($verified[$payerKey]) === '') throw new RuntimeException('GIFT_FRESH_BUYER_CHANGED');
            $left = trim($verified[$payerKey]); $right = trim($billing[$billingKey]);
            if ($payerKey === 'email') { $left = strtolower($left); $right = strtolower($right); }
            if (!hash_equals($left, $right)) throw new RuntimeException('GIFT_FRESH_BUYER_CHANGED');
        }
        // PAY proposes NIF only for a trusted typed DNI/NIE issued by Spain.
        // No IDOtro or fiscal type is read from WEB. The SIF normalizes again.
        unset($billing['id_country']);
        $billing['id_type'] = 'NIF';
        $billing = CourseBillingConfirmation::normalize($billing);
        return [
            'billing' => $billing,
            // Existing signed SIF contract: the payer is not the cardholder proof.
            'payer' => CourseBillingConfirmation::normalizePayer([
                'name'=>$verified['name'], 'document'=>$verified['document'], 'source'=>'PAY_CHECKOUT_DECLARED',
            ]),
            'gift_scope' => $trusted['gift_scope'],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    public static function begin(array $trusted, string $token, array $payer): string
    {
        self::assertGift($trusted, $token);
        // Never turn array-valued POST inputs into the literal word "Array".
        if (!is_string($payer['name'] ?? null) || !is_string($payer['document'] ?? null)) {
            throw new RuntimeException('GIFT_DECLARED_PAYER_INVALID');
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
            // Same declared-payer format as the signed SIF boundary; not fiscal IDOtro.
            || !preg_match('/^[A-Z0-9.\/\- ]{3,30}$/D', $document)) {
            throw new RuntimeException('GIFT_DECLARED_PAYER_INVALID');
        }
        self::open();
        $csrf = bin2hex(random_bytes(32));
        $_SESSION[self::KEY] = [
            'identity' => self::identity($trusted, $token),
            'csrf' => $csrf,
            'expires_at' => time() + 1800,
            'payer' => [
                'name' => $name,
                'document' => $document,
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
        ];
        session_write_close();
        return $csrf;
    }

    public static function confirm(array $trusted, string $token, string $csrf, array $input): array
    {
        self::assertGift($trusted, $token);
        self::open();
        $entry = $_SESSION[self::KEY] ?? null;
        if (!self::matches($entry, $trusted, $token)
            || !is_string($entry['csrf'] ?? null)
            || !hash_equals($entry['csrf'], $csrf)) {
            session_write_close();
            throw new RuntimeException('GIFT_BILLING_CSRF_INVALID');
        }
        // Do not classify a fiscal field error as correctable until the
        // session CSRF, scope and expiry have all been verified.
        try {
            // A foreign or unknown buyer document must not silently become NIF
            // because the postal domicile happens to be Spain. The recipient
            // may be different, so require a deliberate fiscal selection in PAY.
            if (array_key_exists('buyer_document', $trusted)
                && !GiftBillingScopeReader::supportsDirectBuyerDocument($trusted['buyer_document'])
                && (!is_string($input['id_type'] ?? null) || trim($input['id_type']) === '')) {
                throw new RuntimeException('BILLING_IDENTIFICATION_INVALID');
            }
            $billing = CourseBillingConfirmation::normalize($input);
        } catch (\Throwable $error) {
            session_write_close();
            throw $error;
        }
        // Confirmation is single-use: a replay of the same CSRF must not
        // overwrite a fiscal recipient already confirmed in this checkout.
        unset($_SESSION[self::KEY]['csrf']);
        $nonce = bin2hex(random_bytes(32));
        $_SESSION[self::KEY]['confirmed'] = [
            'billing' => $billing,
            'payer' => $entry['payer'],
            'gift_scope' => $trusted['gift_scope'],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'nonce_hash' => hash('sha256', $nonce),
        ];
        session_write_close();
        return ['billing' => $billing, 'nonce' => $nonce];
    }

    public static function requireConfirmed(array $trusted, string $token, string $nonce): array
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $nonce)) {
            throw new RuntimeException('GIFT_BILLING_CONFIRMATION_REQUIRED');
        }
        self::assertGift($trusted, $token);
        self::open();
        $entry = $_SESSION[self::KEY] ?? null;
        $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
        $valid = self::matches($entry, $trusted, $token)
            && is_array($confirmed)
            && ($confirmed['gift_scope'] ?? null) === $trusted['gift_scope']
            && is_string($confirmed['nonce_hash'] ?? null)
            && hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce));
        session_write_close();
        if (!$valid) throw new RuntimeException('GIFT_BILLING_CONFIRMATION_REQUIRED');
        return [
            'billing' => CourseBillingConfirmation::normalize($confirmed['billing']),
            'payer' => $confirmed['payer'],
            'gift_scope' => $confirmed['gift_scope'],
            'confirmed_at' => $confirmed['confirmed_at'],
        ];
    }

    /** Reopen the current review atomically; the prior nonce cannot be reused. */
    public static function reopenForEdit(array $trusted, string $token, string $nonce): array
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $nonce)) {
            throw new RuntimeException('GIFT_BILLING_CONFIRMATION_REQUIRED');
        }
        self::assertGift($trusted, $token);
        self::open();
        try {
            $entry = $_SESSION[self::KEY] ?? null;
            $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
            if (!self::matches($entry, $trusted, $token)
                || !is_array($confirmed)
                || ($confirmed['gift_scope'] ?? null) !== $trusted['gift_scope']
                || !is_string($confirmed['nonce_hash'] ?? null)
                || !hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce))) {
                throw new RuntimeException('GIFT_BILLING_CONFIRMATION_REQUIRED');
            }
            $billing = CourseBillingConfirmation::normalize($confirmed['billing']);
            $csrf = bin2hex(random_bytes(32));
            unset($_SESSION[self::KEY]['confirmed']);
            $_SESSION[self::KEY]['csrf'] = $csrf;
            return ['billing' => $billing, 'csrf' => $csrf];
        } finally {
            session_write_close();
        }
    }

    private static function assertGift(array $trusted, string $token): void
    {
        $giftId = GiftCheckoutToken::verify($token);
        if (!is_array($trusted['gift_scope'] ?? null)
            || $giftId !== ($trusted['gift_scope']['gift_id'] ?? null)
            || !is_string($trusted['amount'] ?? null)
            || $trusted['amount'] !== ($trusted['gift_scope']['amount'] ?? null)) {
            throw new RuntimeException('GIFT_BILLING_IDENTITY_MISMATCH');
        }
    }

    private static function identity(array $trusted, string $token): string
    {
        return hash('sha256', json_encode(
            [$token, $trusted['gift_scope']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));
    }

    private static function matches(mixed $entry, array $trusted, string $token): bool
    {
        return is_array($entry)
            && is_string($entry['identity'] ?? null)
            && hash_equals($entry['identity'], self::identity($trusted, $token))
            && (int) ($entry['expires_at'] ?? 0) > time();
    }

    private static function open(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            throw new RuntimeException('GIFT_BILLING_SESSION_ALREADY_ACTIVE');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_BILLING');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) throw new RuntimeException('GIFT_BILLING_SESSION_NOT_AVAILABLE');
    }
}
