<?php

declare(strict_types=1);

/**
 * Live Moodle campus identity and same-origin consent boundary. Never trust
 * an email, NIF, payer key, requested amount or account from browser data.
 */
final class CampusUC090PayerSession
{
    public static function principal(bool $mutation): array
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_UC090_PAYER_DEV_ENABLED') !== '1') {
            throw new RuntimeException('UC090_PAYER_DISABLED', 503);
        }
        $origin = (string)(getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN') ?: '');
        if (preg_match('/^https:\/\/[a-z0-9.-]{3,150}$/D', $origin) !== 1
            || $origin === 'https://campus.prisma.cat') {
            throw new RuntimeException('UC090_CAMPUS_UNAVAILABLE', 503);
        }
        if ($mutation && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')) {
            throw new RuntimeException('UC090_METHOD_NOT_ALLOWED', 405);
        }
        if ($mutation && (($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin)) {
            throw new RuntimeException('UC090_ORIGIN_DENIED', 403);
        }
        if ($mutation && ((isset($_SERVER['HTTP_SEC_FETCH_SITE'])
                && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')
            || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest')) {
            throw new RuntimeException('UC090_CROSS_ORIGIN_DENIED', 403);
        }

        $portal = realpath(dirname(__DIR__));
        $configured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
        $root = is_string($configured) ? realpath($configured) : false;
        $helper = $root === false ? false : realpath($root . '/inc/PrismaPayUrls.php');
        if ($portal === false || $root === false || $helper === false
            || $root === $portal || str_starts_with($root, $portal . '/')
            || str_starts_with($helper, $portal . '/')
            || !is_file($helper) || !is_readable($helper)) {
            throw new RuntimeException('UC090_PRIVATE_CAMPUS_BRIDGE_UNAVAILABLE', 503);
        }
        require_once $helper;
        require_once __DIR__ . '/CampusPaymentSession.php';
        $principal = CampusPaymentSession::principal();
        if (($principal['origin'] ?? null) !== $origin
            || !is_string($principal['user_id'] ?? null)
            || !function_exists('sesskey') || session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException('UC090_MOODLE_SESSION_UNAVAILABLE', 401);
        }
        if ($mutation) {
            $csrf = $_SERVER['HTTP_X_MOODLE_SESSKEY'] ?? null;
            if (!is_string($csrf) || $csrf === ''
                || !hash_equals((string)sesskey(), $csrf)) {
                throw new RuntimeException('UC090_MOODLE_CSRF_DENIED', 403);
            }
        }
        return $principal;
    }

    /** Only expose an amount and an option already attested by PAY/SIF. */
    public static function safe(array $result, string $case): array
    {
        if (($result['case_id'] ?? null) !== $case
            || !in_array($result['status'] ?? null, [
                'AWAITING_CHOICE', 'CHOICE_RECORDED_PENDING_SETTLEMENT',
            ], true)
            || !is_int($result['amount_cents'] ?? null)
            || $result['amount_cents'] < 1 || $result['amount_cents'] > 99999999999
            || ($result['currency'] ?? null) !== 'EUR'
            || ($result['financial_effect_authorized'] ?? null) !== false
            || ($result['notification_dispatched_by_this_call'] ?? null) !== false
            || ($result['terms_version'] ?? null) !== 'UC090_PAYER_CHOICE_V1'
            || !is_string($result['terms'] ?? null)
            || strlen($result['terms']) > 4000
            || !is_string($result['view_fingerprint'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $result['view_fingerprint']) !== 1
            || ($result['status'] === 'AWAITING_CHOICE' && ($result['choice'] ?? null) !== null)
            || ($result['status'] === 'CHOICE_RECORDED_PENDING_SETTLEMENT'
                && !in_array($result['choice'] ?? null, ['REFUND','CREDIT_BALANCE'], true))) {
            throw new RuntimeException('UC090_PAYER_RESPONSE_INVALID', 503);
        }
        return [
            'case_id'=>$case, 'status'=>$result['status'],
            'amount_cents'=>$result['amount_cents'], 'currency'=>'EUR',
            'terms_version'=>$result['terms_version'], 'terms'=>$result['terms'],
            'choice'=>$result['choice'] ?? null,
            'reused'=>($result['reused'] ?? false) === true,
            'financial_effect_authorized'=>false,
        ];
    }

    public static function requestId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4)
            . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4)
            . '-' . substr($hex, 20);
    }
}
