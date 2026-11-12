<?php
declare(strict_types=1);

/**
 * WEB -> SIF private read-only adapter for a verified UC029 subject.
 *
 * This class is NOT a public AJAX handler. It must be called only after a
 * browser-bound WEB session has been independently authenticated and tied
 * to a verified Moodle account. A self-declared form NIF/user ID cannot
 * authorize this call. The SIF revalidates the holder binding on every read.
 */
final class Uc029DevVerifiedBalanceSifClient
{
    public const PATH = '/api/credits/eligible-balance.php';
    private const ROLE = 'WEB_CREDIT_BALANCE_READ';
    private const ACTOR = 'WEB_UC029_BALANCE';

    /** @return array<string,string> */
    public static function signedHeaders(
        string $body,
        string $keyId,
        string $secret,
        ?int $timestamp = null,
        ?string $requestId = null
    ): array {
        if (trim($keyId) === '' || strlen($keyId) > 100
            || strlen($secret) < 32 || strlen($secret) > 4096) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        $shared = getenv('SIF_INTERNAL_API_SECRET');
        $proof = getenv('UC029_SIF_WEB_HMAC_SECRET');
        if ((is_string($shared) && $shared !== '' && hash_equals($secret, $shared))
            || (is_string($proof) && $proof !== '' && hash_equals($secret, $proof))) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        $stamp = (string) ($timestamp ?? time());
        $requestId ??= self::uuidV4();
        if (preg_match('/^[0-9]{10}$/D', $stamp) !== 1
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $requestId) !== 1) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        $canonical = implode("\n", ['POST', self::PATH, $stamp, $requestId,
            self::ACTOR, self::ROLE, hash('sha256', $body)]);
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-SIF-Key-Id' => $keyId,
            'X-SIF-Timestamp' => $stamp,
            'X-SIF-Request-Id' => $requestId,
            'X-SIF-Actor-Id' => self::ACTOR,
            'X-SIF-Actor-Roles' => self::ROLE,
            'X-SIF-Signature' => hash_hmac('sha256', $canonical, $secret),
        ];
    }

    /**
     * Strict trust boundary: only a trusted browser-bound identity session may
     * call this method. Do not expose signedClaim as request JSON from a browser.
     *
     * @return array{monetary_available_cents:int,promotional_available_cents:int,eligible_credit_count:int,mode:string}
     */
    public function forTrustedHolder(array $signedClaim): array
    {
        if (getenv('WEB_UC029_DEV_BALANCE_READ_ENABLED') !== '1'
            || getenv('SIF_ENV') !== 'development'
            || getenv('WEB_DB_NAME') !== 'web_dev'
            || getenv('WEB_UC029_SIF_BASE_URL') !== 'https://pay-dev.prisma.cat'
            || !function_exists('curl_init')) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        // No browser-supplied identity, credit UUID, tax ID or amount.
        $expected = ['environment','campus_origin','moodle_user_id','moodle_username','course_code'];
        $keys = array_keys($signedClaim);
        sort($keys);
        sort($expected);
        if ($keys !== $expected
            || ($signedClaim['environment'] ?? null) !== 'development'
            || ($signedClaim['campus_origin'] ?? null) !== getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN')
            || ($signedClaim['course_code'] ?? null) !== getenv('WEB_UC029_DEV_BALANCE_COURSE_CODE')
            || !is_string($signedClaim['moodle_user_id'] ?? null)
            || !is_string($signedClaim['moodle_username'] ?? null)) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        $keyId = getenv('WEB_UC029_BALANCE_KEY_ID');
        $secret = getenv('WEB_UC029_BALANCE_HMAC_SECRET');
        if (!is_string($keyId) || !is_string($secret)) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        $body = json_encode($signedClaim, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($body) > 1024) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        $headers = self::signedHeaders($body, $keyId, $secret);
        $headerLines = [];
        foreach ($headers as $name => $value) $headerLines[] = $name . ': ' . $value;

        $curl = curl_init('https://pay-dev.prisma.cat' . self::PATH);
        if ($curl === false) throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        $response = '';
        try {
            $options = [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headerLines,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $data) use (&$response): int {
                    if (strlen($response) + strlen($data) > 512) return 0;
                    $response .= $data;
                    return strlen($data);
                },
            ];
            if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
                $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            }
            if (!curl_setopt_array($curl, $options)
                || curl_exec($curl) === false
                || (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
                throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
            }
        } finally {
            curl_close($curl);
        }
        return self::normalizeResponse($response);
    }

    /** @return array{monetary_available_cents:int,promotional_available_cents:int,eligible_credit_count:int,mode:string} */
    public static function normalizeResponse(string $body): array
    {
        try {
            $json = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        if (!is_array($json) || array_is_list($json)) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        $expected = ['ok', 'monetary_available_cents',
            'promotional_available_cents', 'eligible_credit_count', 'mode'];
        $actual = array_keys($json);
        sort($expected);
        sort($actual);
        if ($actual !== $expected
            || ($json['ok'] ?? null) !== true
            || ($json['mode'] ?? null) !== 'DEV_FIXTURE_ONLY'
            || ($json['promotional_available_cents'] ?? null) !== 0
            || !is_int($json['monetary_available_cents'] ?? null)
            || $json['monetary_available_cents'] < 0
            || !is_int($json['eligible_credit_count'] ?? null)
            || $json['eligible_credit_count'] < 0
            || $json['eligible_credit_count'] > 100) {
            throw new RuntimeException('UC029_BALANCE_UNAVAILABLE', 503);
        }
        unset($json['ok']);
        return $json;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex,0,8) . '-' . substr($hex,8,4) . '-'
            . substr($hex,12,4) . '-' . substr($hex,16,4) . '-'
            . substr($hex,20);
    }
}
