<?php

declare(strict_types=1);

/**
 * Dedicated private PAY session for a withdrawn-course bearer credential.
 * It is NOT proof of fiscal debt, billing approval or bank payment.
 */
final class WithdrawnDebtPaySession
{
    public static function start(): void
    {
        if (getenv('SIF_WITHDRAWAL_DEBT_PUBLIC_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'test'], true)
        ) {
            throw new RuntimeException('Withdrawn debt PAY is not enabled');
        }
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        $expected = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
        if ($expected === '' || !in_array($host, ['pay-dev.prisma.cat', 'pay-test.prisma.cat'], true)
            || !hash_equals($expected, $host)
            || (string) ($_SERVER['HTTPS'] ?? '') === ''
                && (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https'
        ) {
            throw new RuntimeException('Withdrawn course payment host is not authorized');
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('prisma_deute_baixa');
            session_set_cookie_params([
                'lifetime' => 0, 'path' => '/deute-baixa', 'secure' => true,
                'httponly' => true, 'samesite' => 'Strict',
            ]);
            session_start();
        }
        if (!isset($_SESSION['withdrawn_csrf'])
            || !is_string($_SESSION['withdrawn_csrf'])
        ) {
            $_SESSION['withdrawn_csrf'] = bin2hex(random_bytes(32));
        }
    }

    public static function requireSameOrigin(): void
    {
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $fetchSite = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        if (($origin !== '' && !hash_equals('https://' . $host, $origin))
            || ($fetchSite !== '' && $fetchSite !== 'same-origin')
        ) {
            throw new RuntimeException('Cross-origin PAY checkout request rejected');
        }
    }

    public static function token(): string
    {
        $token = $_SESSION['withdrawn_token'] ?? null;
        $setAt = $_SESSION['withdrawn_token_received_at'] ?? null;
        if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/D', $token)
            || !is_int($setAt) || $setAt <= time() - 1800
        ) {
            throw new RuntimeException('Withdrawn debt link is missing or expired');
        }
        return $token;
    }

    public static function storeToken(string $token): void
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $token)) {
            throw new RuntimeException('Invalid withdrawn debt bearer credential');
        }
        session_regenerate_id(true);
        $_SESSION['withdrawn_token'] = $token;
        $_SESSION['withdrawn_token_received_at'] = time();
        unset($_SESSION['withdrawn_billing_sha256']);
    }

    public static function billingHash(): string
    {
        $hash = $_SESSION['withdrawn_billing_sha256'] ?? null;
        if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            throw new RuntimeException('Original invoice billing confirmation was not prepared');
        }
        return $hash;
    }

    public static function storeBillingHash(string $hash): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            throw new RuntimeException('Invalid original invoice billing fingerprint');
        }
        $_SESSION['withdrawn_billing_sha256'] = $hash;
    }

    public static function csrf(): string
    {
        return (string) ($_SESSION['withdrawn_csrf'] ?? '');
    }
}
