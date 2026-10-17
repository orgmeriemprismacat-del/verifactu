<?php

declare(strict_types=1);

/**
 * PAY-only, server-held UC-014 billing confirmation.
 * A billing confirmation is not a receipt and never authorizes a Redsys charge.
 * The immutable fiscal copy is written to the SIF intent snapshot later.
 */
final class CourseBillingConfirmation
{
    private const TTL = 1800;
    private const SESSION_KEY = 'uc014_billing_confirmation_v1';

    public static function begin(array $approved, string $checkoutToken, array $payer): string
    {
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $canonicalPayer = self::payer($payer);
        self::start();
        $csrf = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = [
            'key' => self::key($approved, $checkoutToken),
            'csrf' => $csrf,
            'payer' => $canonicalPayer,
            'expires_at' => min($identity['expires_at'], time() + self::TTL),
        ];
        session_write_close();
        return $csrf;
    }

    /** @return array{nonce:string,billing:array<string,string>} */
    public static function confirm(array $approved, string $checkoutToken, string $csrf, array $billing): array
    {
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        $canonical = self::normalize($billing);
        self::start();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($entry) || !is_string($entry['key'] ?? null)
            || !hash_equals($entry['key'], self::key($approved, $checkoutToken))
            || !is_string($entry['csrf'] ?? null)
            || !hash_equals($entry['csrf'], $csrf)
            || (int) ($entry['expires_at'] ?? 0) <= time()) {
            session_write_close();
            throw new RuntimeException('BILLING_CONFIRMATION_STALE');
        }
        $nonce = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY]['confirmed'] = [
            'billing' => $canonical,
            'payer' => $entry['payer'],
            'nonce_hash' => hash('sha256', $nonce),
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
        session_write_close();
        return ['nonce' => $nonce, 'billing' => $canonical];
    }

    /** @return array{billing:array<string,string>,payer:array<string,string>,confirmed_at:string} */
    public static function requireConfirmed(array $approved, string $checkoutToken, string $nonce): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $nonce)) {
            throw new RuntimeException('BILLING_CONFIRMATION_REQUIRED');
        }
        $identity = CourseCheckoutToken::verify($checkoutToken);
        self::assertIdentity($approved, $identity);
        self::start();
        $entry = $_SESSION[self::SESSION_KEY] ?? null;
        $confirmed = is_array($entry) ? ($entry['confirmed'] ?? null) : null;
        $valid = is_array($entry) && is_array($confirmed)
            && is_string($entry['key'] ?? null)
            && hash_equals($entry['key'], self::key($approved, $checkoutToken))
            && (int) ($entry['expires_at'] ?? 0) > time()
            && is_string($confirmed['nonce_hash'] ?? null)
            && hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce));
        session_write_close();
        if (!$valid) {
            throw new RuntimeException('BILLING_CONFIRMATION_REQUIRED');
        }
        return [
            'billing' => self::normalize($confirmed['billing']),
            'payer' => self::payer($confirmed['payer']),
            'confirmed_at' => (string) $confirmed['confirmed_at'],
        ];
    }

    /** @return array<string,string> */
    public static function normalize(array $input): array
    {
        $rules = [
            'name' => [2, 150], 'nif' => [5, 20], 'address' => [3, 180],
            'cp' => [2, 20], 'city' => [2, 100], 'province' => [0, 100],
            'country' => [2, 2], 'email' => [3, 190],
        ];
        $result = [];
        foreach ($rules as $field => [$min, $max]) {
            if (!is_string($input[$field] ?? null)) {
                throw new RuntimeException('BILLING_FIELD_INVALID_' . $field);
            }
            $value = trim($input[$field]);
            if (strlen($value) < $min || strlen($value) > $max
                || preg_match('/[\x00-\x1F\x7F<>]/', $value)) {
                throw new RuntimeException('BILLING_FIELD_INVALID_' . $field);
            }
            $result[$field] = $value;
        }
        $result['nif'] = strtoupper(preg_replace('/[\s.\-]/', '', $result['nif']));
        $result['country'] = strtoupper($result['country']);
        if (!preg_match('/^[A-Z0-9]{5,20}$/D', $result['nif'])
            || !preg_match('/^[A-Z]{2}$/D', $result['country'])
            || filter_var($result['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('BILLING_DOCUMENT_OR_EMAIL_INVALID');
        }
        return $result;
    }

    private static function payer(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $document = strtoupper(trim((string) ($data['document'] ?? '')));
        if (strlen($name) < 2 || strlen($name) > 150 || preg_match('/[\x00-\x1F\x7F<>]/', $name)
            || !preg_match('/^[A-Z0-9.\- ]{5,30}$/D', $document)) {
            throw new RuntimeException('PAYMENT_PAYER_DATA_INVALID');
        }
        return ['name' => $name, 'document' => $document, 'source' => 'PAY_CHECKOUT_DECLARED'];
    }

    private static function key(array $approved, string $token): string
    {
        $parts = [
            $token, (string) $approved['idpag'], (string) $approved['enrollment_id'],
            (string) $approved['payment_amount'],
        ];
        // UC-019: billing confirmation for a denied offer must also bind
        // the immutable REQUEST_ID, target and total that the student
        // explicitly accepted. Do not change normal course session keys.
        if (($approved['uc019_denied_offer'] ?? null) !== null
            || ((int) ($approved['discount_status'] ?? -1) === 2
                && in_array((int) ($approved['discount_type'] ?? -1), [0, 1], true))) {
            require_once __DIR__ . '/Uc019DeniedOfferConsentPolicy.php';
            $identity = Uc019DeniedOfferConsentPolicy::identity($approved);
            if ($identity === null) {
                throw new RuntimeException('UC019_DENIAL_BILLING_PROOF_MISSING');
            }
            $parts[] = $identity;
        }
        return hash('sha256', implode('|', $parts));
    }

    private static function assertIdentity(array $approved, array $token): void
    {
        if ((int) ($approved['idpag'] ?? 0) !== $token['idpag']
            || (int) ($approved['enrollment_id'] ?? 0) !== $token['enrollment_id']
            || !preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D', (string) ($approved['payment_amount'] ?? ''))) {
            throw new RuntimeException('BILLING_CONFIRMATION_IDENTITY_MISMATCH');
        }
    }

    private static function start(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            throw new RuntimeException('BILLING_SESSION_ALREADY_ACTIVE');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('PRISMA_BILLING');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        if (!session_start()) {
            throw new RuntimeException('BILLING_SESSION_UNAVAILABLE');
        }
    }
}
