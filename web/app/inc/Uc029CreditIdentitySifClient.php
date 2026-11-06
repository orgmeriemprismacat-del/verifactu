<?php
declare(strict_types=1);

/**
 * UC-029. WEB sends an HMAC-authenticated, read-only account proof to SIF.
 * Uses an independent key restricted to one endpoint/actor/role.
 * The only accepted response is a boolean verification; not a credit balance.
 */
final class Uc029CreditIdentitySifClient
{
    public const PATH = '/api/credits/verify-holder-identity.php';

    /** @return array<string,string> */
    public static function signedHeaders(
        string $body,
        string $keyId,
        string $secret,
        ?int $timestamp = null,
        ?string $requestId = null
    ): array {
        if ($keyId === '' || strlen($keyId) > 100
            || strlen($secret) < 32 || strlen($secret) > 4096) {
            throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        }
        $shared = getenv('SIF_INTERNAL_API_SECRET');
        $portalSecret = getenv('UC029_PORTAL_WEB_HMAC_SECRET');
        if ((is_string($shared) && $shared !== '' && hash_equals($secret, $shared))
            || (is_string($portalSecret) && $portalSecret !== ''
                && hash_equals($secret, $portalSecret))) {
            throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        }
        $stamp = (string) ($timestamp ?? time());
        $requestId ??= self::uuidV4();
        if (preg_match('/^[0-9]{10}$/D', $stamp) !== 1
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $requestId) !== 1) {
            throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        }
        $actor = 'WEB_UC029';
        $role = 'WEB_CREDIT_IDENTITY_PROOF';
        $canonical = implode("\n", ['POST', self::PATH, $stamp,
            $requestId, $actor, $role, hash('sha256', $body)]);
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-SIF-Key-Id' => $keyId,
            'X-SIF-Timestamp' => $stamp,
            'X-SIF-Request-Id' => $requestId,
            'X-SIF-Actor-Id' => $actor,
            'X-SIF-Actor-Roles' => $role,
            'X-SIF-Signature' => hash_hmac('sha256', $canonical, $secret),
        ];
    }

    public function assertHolder(array $signedClaim): void
    {
        if (getenv('UC029_IDENTITY_WEB_ENABLED') !== '1'
            || getenv('SIF_ENV') !== 'development'
            || getenv('WEB_DB_NAME') !== 'web_dev') {
            throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        }
        $origin = getenv('UC029_SIF_INTERNAL_BASE_URL');
        if ($origin !== 'https://pay-dev.prisma.cat') {
            throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        }
        $keyId = getenv('UC029_SIF_WEB_KEY_ID');
        $secret = getenv('UC029_SIF_WEB_HMAC_SECRET');
        if (!is_string($keyId) || !is_string($secret) || !function_exists('curl_init')) {
            throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        }
        $payload = [
            'environment' => $signedClaim['env'],
            'campus_origin' => $signedClaim['origin'],
            'moodle_user_id' => $signedClaim['moodle_user_id'],
            'moodle_username' => $signedClaim['moodle_username'],
            'course_code' => $signedClaim['course_code'],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = self::signedHeaders($body, $keyId, $secret);
        $lines = [];
        foreach ($headers as $name => $value) $lines[] = $name . ': ' . $value;

        $curl = curl_init($origin . self::PATH);
        if ($curl === false) throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        $reply = '';
        try {
            $opts = [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $lines,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $data) use (&$reply): int {
                    if (strlen($reply) + strlen($data) > 256) return 0;
                    $reply .= $data; return strlen($data);
                },
            ];
            if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
                $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            }
            if (!curl_setopt_array($curl, $opts)
                || curl_exec($curl) === false
                || (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
                throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
            }
        } finally {
            curl_close($curl);
        }
        $result = json_decode($reply, true);
        if (!is_array($result) || count($result) !== 2
            || ($result['ok'] ?? null) !== true
            || ($result['verified'] ?? null) !== true) {
            throw new RuntimeException('UC029_SIF_UNAVAILABLE', 503);
        }
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex,0,8) . '-' . substr($hex,8,4) . '-' .
            substr($hex,12,4) . '-' . substr($hex,16,4) . '-' . substr($hex,20);
    }
}
