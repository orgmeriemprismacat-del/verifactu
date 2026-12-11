<?php
declare(strict_types=1);

/** Fixed canonical UC-029 JSON transport; browser data can never select a URL. */
final class CreditCreationClient
{
    private const PATH = '/api/credits/create.php';
    private const MAX_BYTES = 1048576;
    private string $url;
    private string $key;
    private string $secret;

    public function __construct()
    {
        $url = getenv('SIF_INTERNAL_CREDIT_CREATION_API_URL');
        if (!is_string($url) || $url === '') {
            $base = (string) (getenv('SIF_INTERNAL_QUERY_API_URL') ?: getenv('SIF_INTERNAL_API_URL'));
            $parts = parse_url($base);
            if (!is_array($parts) || ($parts['path'] ?? '') !== '/api/factures/query.php'
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                throw new RuntimeException('Canonical credit endpoint unavailable', 503);
            }
            $url = substr($base, 0, -strlen('/api/factures/query.php')) . self::PATH;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['path'] ?? '') !== self::PATH || isset($parts['user'])
            || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new RuntimeException('Canonical credit endpoint unavailable', 503);
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $development = getenv('SIF_ENV') === 'development' && $scheme === 'https' && $host === 'pay-dev.prisma.cat'
            && (!isset($parts['port']) || $parts['port'] === 443);
        $test = getenv('SIF_ENV') === 'test' && getenv('SIF_INTERNAL_API_ALLOW_HTTP') === '1'
            && $scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
        $signedPath = getenv('SIF_INTERNAL_CREDIT_CREATION_SIGNED_PATH');
        $prepared = false;
        if (in_array(getenv('SIF_ENV'), ['preproduction', 'production'], true)) {
            require_once __DIR__ . '/IntranetIdentityEnvironment.php';
            IntranetIdentityEnvironment::assertPrepared();
            $expected = getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay.prisma.cat';
            $prepared = $scheme === 'https' && $host === $expected && (!isset($parts['port']) || $parts['port'] === 443);
        }
        if ((!$development && !$test && !$prepared) || (is_string($signedPath) && $signedPath !== '' && $signedPath !== self::PATH)) {
            throw new RuntimeException('Credit endpoint outside authorized environment', 503);
        }
        $this->key = (string) getenv('SIF_INTERNAL_API_KEY_ID');
        $this->secret = (string) getenv('SIF_INTERNAL_API_SECRET');
        if (preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $this->key) !== 1 || strlen($this->secret) < 32) {
            throw new RuntimeException('Credit internal identity unavailable', 503);
        }
        $this->url = $url;
    }

    public function request(string $actor, array $roles, array $request): array
    {
        $actor = trim($actor);
        if ($actor === '' || strlen($actor) > 120 || preg_match('/[\x00-\x1F\x7F]/', $actor) === 1) {
            throw new RuntimeException('Invalid authenticated credit actor', 401);
        }
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role) && !is_int($role)) throw new RuntimeException('Invalid authenticated credit role', 401);
            $value = strtoupper(trim((string) $role));
            if ($value === '' || strlen($value) > 80 || preg_match('/[,\x00-\x1F\x7F]/', $value) === 1) {
                throw new RuntimeException('Invalid authenticated credit role', 401);
            }
            $normalized[$value] = true;
        }
        if ($normalized === []) throw new RuntimeException('Authenticated credit roles unavailable', 401);
        if (!in_array($request['action'] ?? null, ['preview_credit', 'confirm_credit', 'credit_status', 'review_credits', 'review_credit'], true)) {
            throw new InvalidArgumentException('Invalid credit command', 422);
        }
        $body = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($body) > 65536) throw new InvalidArgumentException('Credit command too large', 413);
        $timestamp = (string) time();
        $requestId = self::uuid();
        $canonicalRoles = implode(',', array_keys($normalized));
        $signature = hash_hmac('sha256', implode("\n", ['POST', self::PATH, $timestamp, $requestId,
            $actor, $canonicalRoles, hash('sha256', $body)]), $this->secret);
        $headers = ['Content-Type: application/json; charset=utf-8', 'Accept: application/json',
            'X-SIF-Key-Id: ' . $this->key, 'X-SIF-Timestamp: ' . $timestamp, 'X-SIF-Request-Id: ' . $requestId,
            'X-SIF-Actor-Id: ' . $actor, 'X-SIF-Actor-Roles: ' . $canonicalRoles, 'X-SIF-Signature: ' . $signature];
        [$status, $bytes] = $this->send($headers, $body);
        try { $decoded = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR); }
        catch (JsonException $error) { throw new RuntimeException('Invalid canonical credit response', 502); }
        if (!is_array($decoded) || array_is_list($decoded)) throw new RuntimeException('Invalid canonical credit response', 502);
        $decoded['_http_status'] = $status;
        return $decoded;
    }

    private function send(array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $handle = curl_init($this->url);
            if ($handle === false) throw new RuntimeException('Credit transport unavailable', 502);
            $bytes = '';
            $overflow = false;
            curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_RETURNTRANSFER => false,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$bytes, &$overflow): int {
                    if (strlen($chunk) > self::MAX_BYTES - strlen($bytes)) { $overflow = true; return 0; }
                    $bytes .= $chunk;
                    return strlen($chunk);
                }]);
            $result = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            unset($handle);
            if ($result === false || $overflow || $status < 100 || $status >= 300 && $status < 400) {
                throw new RuntimeException('Credit transport unavailable', 502);
            }
            return [$status, $bytes];
        }
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers),
            'content' => $body, 'timeout' => 20, 'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        http_clear_last_response_headers();
        $bytes = @file_get_contents($this->url, false, $context, 0, self::MAX_BYTES + 1);
        $streamResponseHeaders = http_get_last_response_headers() ?? [];
        if ($bytes === false) {
            http_clear_last_response_headers();
        }
        $status = 0;
        foreach ($streamResponseHeaders ?? [] as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $header, $match) === 1) $status = (int) $match[1];
        }
        if (!is_string($bytes) || strlen($bytes) > self::MAX_BYTES || $status < 100 || $status >= 300 && $status < 400) {
            throw new RuntimeException('Credit transport unavailable', 502);
        }
        return [$status, $bytes];
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
