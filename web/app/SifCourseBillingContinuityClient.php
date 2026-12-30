<?php

declare(strict_types=1);

/** Server-only HMAC bridge; never exposes the historic fiscal recipient. */
final class SifCourseBillingContinuityClient
{
    private const PATH = '/api/redsys/course-billing-check.php';
    private readonly Closure $transport;

    public function __construct(?callable $transport = null)
    {
        $this->transport = $transport === null ? self::send(...) : Closure::fromCallable($transport);
    }

    public function assertMatching(int $idpag, int $enrollmentId, array $billing): void
    {
        $trace = 'NONE';
        if ($idpag < 1 || $enrollmentId < 1) {
            throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE', 503);
        }
        $base = rtrim((string) getenv('SIF_INTERNAL_API_BASE_URL'), '/');
        $key = (string) getenv('SIF_INTERNAL_API_KEY_ID');
        $secret = (string) getenv('SIF_INTERNAL_API_SECRET');
        $expectedHost = strtolower(trim((string) getenv('SIF_REDSYS_EXPECTED_PAY_HOST')));
        $parts = parse_url($base);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || !is_string($parts['host'] ?? null)
            || strtolower($parts['host']) !== $expectedHost
            || $expectedHost === ''
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array((string) ($parts['path'] ?? ''), ['', '/'], true)
            || $key === '' || preg_match('/[\x00-\x20\x7f]/', $key)
            || $secret === '') {
            self::logFailure('CONFIG', $trace);
            throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE', 503);
        }

        $body = json_encode(['idpag' => $idpag,
            'enrollment_id' => $enrollmentId, 'billing' => $billing],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($body) > 8192) {
            throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE', 503);
        }
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        $requestId = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
        $trace = substr(hash('sha256', $requestId), 0, 16);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', implode("\n", [
            'POST', self::PATH, $timestamp, $requestId,
            'pay-prisma-cat', 'PAYMENT_CHANNEL', hash('sha256', $body),
        ]), $secret);
        $headers = [
            'Content-Type: application/json', 'Accept: application/json',
            'X-SIF-Key-Id: ' . $key,
            'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $requestId,
            'X-SIF-Actor-Id: pay-prisma-cat',
            'X-SIF-Actor-Roles: PAYMENT_CHANNEL',
            'X-SIF-Signature: ' . $signature,
        ];
        try {
            $http = ($this->transport)($base . self::PATH, $body, $headers);
        } catch (Throwable) {
            self::logFailure('TRANSPORT', $trace);
            throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE', 503);
        }
        if (!is_array($http) || !is_int($http['status'] ?? null)
            || !is_string($http['body'] ?? null) || strlen($http['body']) > 16384) {
            self::logFailure('RESPONSE_SHAPE', $trace);
            throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE', 503);
        }
        try {
            $answer = json_decode($http['body'], true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::logFailure('RESPONSE_JSON', $trace, $http['status']);
            throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE', 503);
        }
        if ($http['status'] === 409 && is_array($answer)
            && ($answer['ok'] ?? null) === false
            && ($answer['error_code'] ?? null) === 'COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED') {
            throw new RuntimeException('COURSE_INSTALLMENT_BILLING_REVIEW_REQUIRED', 409);
        }
        if ($http['status'] !== 200 || !is_array($answer)
            || ($answer['ok'] ?? null) !== true
            || !in_array($answer['status'] ?? null, [
                'NO_PREVIOUS_INVOICE', 'MATCHED_PREVIOUS_INVOICES',
            ], true)) {
            self::logFailure('RESPONSE_DENIED', $trace, $http['status']);
            throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE', 503);
        }
    }

    private static function logFailure(string $stage, string $trace, int $status = 0): void
    {
        error_log('COURSE_BILLING_CLIENT_FAILED trace=' . $trace . ' stage=' . $stage
            . ' http=' . $status . ' build=COURSE-BILLING-20261230-01');
    }

    private static function send(string $url, string $body, array $headers): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('CURL_UNAVAILABLE');
        }
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('CURL_UNAVAILABLE');
        }
        $received = '';
        try {
            if (!curl_setopt_array($curl, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$received): int {
                    if (strlen($received) + strlen($chunk) > 16384) {
                        return 0;
                    }
                    $received .= $chunk;
                    return strlen($chunk);
                },
            ])) {
                throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE');
            }
            if (curl_exec($curl) === false || curl_errno($curl) !== 0) {
                throw new RuntimeException('COURSE_BILLING_CHECK_UNAVAILABLE');
            }
            return ['status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
                'body' => $received];
        } finally {
            curl_close($curl);
        }
    }
}
