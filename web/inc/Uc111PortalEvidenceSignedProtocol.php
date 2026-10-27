<?php
declare(strict_types=1);

/** Purpose-separated, short-lived evidence handoff. No SIF internal key on Moodle. */
final class Uc111PortalEvidenceSignedProtocol
{
    public const PATH = '/ajax/uc111PortalEvidenceInternal.php';
    public const MAX_BYTES = 5242880;
    private const PURPOSE = 'prisma:uc111:campus-evidence:v1';
    private const SKEW = 90;

    public static function webOrigin(string $url, string $environment): void
    {
        $host = match ($environment) {
            'development' => 'web-dev.prisma.cat',
            'preproduction' => 'web-pre.prisma.cat',
            'production' => 'www.prisma.cat',
            default => '', // No confirmed WEB TEST or browser-local endpoint.
        };
        $u = parse_url($url);
        if ($host === '' || !is_array($u) || ($u['scheme'] ?? '') !== 'https'
            || ($u['host'] ?? '') !== $host || isset($u['port']) || isset($u['user'])
            || isset($u['pass']) || isset($u['query']) || isset($u['fragment'])
            || !in_array($u['path'] ?? '', ['', '/'], true)
            || str_contains($url, '\\') || preg_match('/[\x00-\x20]/', $url)) {
            throw new RuntimeException('UC111_PORTAL_EVIDENCE_ORIGIN_UNAVAILABLE', 503);
        }
    }

    public static function sign(string $body, string $secret, ?int $time = null, ?string $nonce = null): array
    {
        self::secret($secret);
        self::bodySize($body);
        $time ??= time();
        $nonce ??= bin2hex(random_bytes(16));
        if ($time < 1 || preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1) {
            throw new InvalidArgumentException('UC111_EVIDENCE_SIGNING_INVALID');
        }
        $stamp = (string) $time;
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-UC111-Evidence-Timestamp' => $stamp,
            'X-UC111-Evidence-Nonce' => $nonce,
            'X-UC111-Evidence-Signature' => self::mac($body, $secret, $stamp, $nonce),
        ];
    }

    public static function verify(array $server, string $body, ?int $now = null): array
    {
        self::bodySize($body);
        if (($server['REQUEST_METHOD'] ?? null) !== 'POST'
            || ($server['CONTENT_TYPE'] ?? null) !== 'application/json') {
            throw new RuntimeException('UC111_EVIDENCE_NOT_AUTHORIZED', 403);
        }
        $stamp = $server['HTTP_X_UC111_EVIDENCE_TIMESTAMP'] ?? null;
        $nonce = $server['HTTP_X_UC111_EVIDENCE_NONCE'] ?? null;
        $signature = $server['HTTP_X_UC111_EVIDENCE_SIGNATURE'] ?? null;
        if (!is_string($stamp) || preg_match('/^[0-9]{10}$/D', $stamp) !== 1
            || !is_string($nonce) || preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1
            || !is_string($signature) || preg_match('/^[a-f0-9]{64}$/D', $signature) !== 1
            || abs(($now ?? time()) - (int)$stamp) > self::SKEW) {
            throw new RuntimeException('UC111_EVIDENCE_NOT_AUTHORIZED', 403);
        }
        $secret = getenv('UC111_PORTAL_EVIDENCE_HMAC_SECRET');
        if (!is_string($secret)) {
            throw new RuntimeException('UC111_EVIDENCE_UNAVAILABLE', 503);
        }
        self::secret($secret);
        // Do not accidentally reuse the high-privilege PAY internal secret.
        foreach (['SIF_INTERNAL_API_SECRET', 'UC107_RECOVERY_PORTAL_HMAC_SECRET'] as $key) {
            $other = getenv($key);
            if (is_string($other) && $other !== '' && hash_equals($secret, $other)) {
                throw new RuntimeException('UC111_EVIDENCE_KEY_REUSE', 503);
            }
        }
        if (!hash_equals(self::mac($body, $secret, $stamp, $nonce), $signature)) {
            throw new RuntimeException('UC111_EVIDENCE_NOT_AUTHORIZED', 403);
        }
        try { $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR); }
        catch (Throwable $ignored) { throw new RuntimeException('UC111_EVIDENCE_BAD_BODY', 422); }
        return self::validate($data);
    }

    /** Validates the signed backend principal, not browser-supplied identity. */
    public static function validate(mixed $data): array
    {
        if (!is_array($data) || array_is_list($data)) {
            throw new RuntimeException('UC111_EVIDENCE_BAD_BODY', 422);
        }
        $keys = array_keys($data); sort($keys);
        $expected = ['id_insc','moodle_origin','moodle_user_id','moodle_username','mime_type','evidence_base64']; sort($expected);
        if ($keys !== $expected || !is_string($data['id_insc'])
            || preg_match('/^[1-9][0-9]*$/D', $data['id_insc']) !== 1
            || filter_var($data['id_insc'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false
            || !is_string($data['moodle_user_id'])
            || preg_match('/^[1-9][0-9]*$/D', $data['moodle_user_id']) !== 1
            || filter_var($data['moodle_user_id'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false
            || !is_string($data['moodle_username'])
            || $data['moodle_username'] === '' || strlen($data['moodle_username']) > 100
            || trim($data['moodle_username']) !== $data['moodle_username']
            || preg_match('/[\x00-\x20\x7f]/', $data['moodle_username'])
            || !is_string($data['moodle_origin']) || strlen($data['moodle_origin']) > 255
            || !self::httpsOrigin($data['moodle_origin'])
            || !in_array($data['mime_type'] ?? null, ['application/pdf','image/jpeg','image/png'], true)
            || !is_string($data['evidence_base64'])
            || strlen($data['evidence_base64']) > intdiv(self::MAX_BYTES + 2, 3) * 4
            || strlen($data['evidence_base64']) % 4 !== 0) {
            throw new RuntimeException('UC111_EVIDENCE_BAD_BODY', 422);
        }
        $bytes = base64_decode($data['evidence_base64'], true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_BYTES
            || !hash_equals(base64_encode($bytes), $data['evidence_base64'])) {
            throw new RuntimeException('UC111_EVIDENCE_BAD_BODY', 422);
        }
        unset($data['evidence_base64']);
        return $data + ['evidence_bytes' => $bytes];
    }

    private static function httpsOrigin(string $origin): bool
    {
        $u = parse_url($origin);
        return is_array($u) && ($u['scheme'] ?? null) === 'https'
            && is_string($u['host'] ?? null) && $u['host'] !== ''
            && !isset($u['user']) && !isset($u['pass']) && !isset($u['port'])
            && !isset($u['path']) && !isset($u['query']) && !isset($u['fragment']);
    }

    private static function bodySize(string $body): void
    {
        if ($body === '' || strlen($body) > intdiv(self::MAX_BYTES+2,3)*4+4096) {
            throw new RuntimeException('UC111_EVIDENCE_BAD_BODY', 422);
        }
    }

    private static function secret(string $secret): void
    {
        if (strlen($secret) < 32 || strlen($secret) > 4096) {
            throw new RuntimeException('UC111_EVIDENCE_KEY_UNAVAILABLE', 503);
        }
    }

    private static function mac(string $body, string $secret, string $stamp, string $nonce): string
    {
        return hash_hmac('sha256', implode("\n", [
            self::PURPOSE, 'POST', self::PATH, $stamp, $nonce, hash('sha256', $body),
        ]), $secret);
    }
}
