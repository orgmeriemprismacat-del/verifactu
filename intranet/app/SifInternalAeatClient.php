<?php

final class SifInternalAeatClient
{
    private string $url;
    private string $signedPath;
    private string $keyId;
    private string $secret;
    private int $timeout;

    public function __construct(
        ?string $url = null,
        ?string $signedPath = null,
        ?string $keyId = null,
        ?string $secret = null,
        int $timeout = 10
    ) {
        $this->url = trim((string) ($url ?? getenv('SIF_INTERNAL_AEAT_URL') ?: ''));
        $this->signedPath = trim((string) (
            $signedPath ?? getenv('SIF_INTERNAL_AEAT_OPERATIONS_SIGNED_PATH') ?: '/api/aeat/operations.php'
        ));
        $this->keyId = trim((string) ($keyId ?? getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
        $this->secret = trim((string) ($secret ?? getenv('SIF_INTERNAL_API_SECRET') ?: ''));
        $this->timeout = max(1, min(30, $timeout));

        if ($this->url === '' || $this->keyId === '' || $this->secret === '') {
            throw new RuntimeException('SIF AEAT internal API is not configured');
        }

        if (strlen($this->secret) < 32) {
            throw new RuntimeException('SIF AEAT internal API secret is too weak');
        }
        $this->assertSecureUrl($this->url);
    }

    public function request(string $actorId, array $roles, array $payload): array
    {
        $actorId = trim($actorId);
        if ($actorId === '') {
            throw new InvalidArgumentException('Missing SIF actor id');
        }

        $roles = $this->normalizeRoles($roles);
        if ($roles === []) {
            throw new InvalidArgumentException('Missing SIF actor roles');
        }

        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF AEAT payload');
        }

        $timestamp = (string) time();
        $requestId = $this->uuidV4();
        $canonicalRoles = implode(',', $roles);
        $bodyHash = hash('sha256', $body);
        $canonical = implode("\n", [
            'POST',
            $this->signedPath,
            $timestamp,
            $requestId,
            $actorId,
            $canonicalRoles,
            $bodyHash,
        ]);
        $signature = hash_hmac('sha256', $canonical, $this->secret);

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
            'X-SIF-Key-Id: ' . $this->keyId,
            'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $requestId,
            'X-SIF-Actor-Id: ' . $actorId,
            'X-SIF-Actor-Roles: ' . $canonicalRoles,
            'X-SIF-Signature: ' . $signature,
        ];

        [$status, $response] = $this->send($headers, $body);
        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid SIF AEAT internal API response');
        }

        $decoded['_http_status'] = $status;
        return $decoded;
    }

    private function send(array $headers, string $body): array
    {
        $curl = curl_init($this->url);
        if ($curl === false) {
            throw new RuntimeException('Could not initialize SIF AEAT HTTP client');
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
            // Pin TLS verification and the configured scheme even if cURL defaults change.
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => parse_url($this->url, PHP_URL_SCHEME) === 'https'
                ? CURLPROTO_HTTPS
                : CURLPROTO_HTTP,
        ]);

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if (!is_string($response)) {
            throw new RuntimeException(
                $error !== '' ? 'Could not reach SIF AEAT internal API: ' . $error : 'Could not reach SIF AEAT internal API'
            );
        }

        return [$status, $response];
    }

    private function assertSecureUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            throw new RuntimeException('Invalid SIF AEAT internal API URL components');
        }
        if ($this->signedPath === '' || $this->signedPath[0] !== '/'
            || str_contains($this->signedPath, '?') || str_contains($this->signedPath, '#')
            || (string) ($parts['path'] ?? '') !== $this->signedPath
        ) {
            throw new RuntimeException('SIF AEAT URL does not match signed path');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $hosts = [
            'dev' => 'pay-dev.prisma.cat',
            'development' => 'pay-dev.prisma.cat',
            'test' => 'pay-test.prisma.cat',
            'pre' => 'pay-pre.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            'prod' => 'pay.prisma.cat',
            'production' => 'pay.prisma.cat',
        ];
        if (!isset($hosts[$environment])) {
            throw new RuntimeException('SIF AEAT environment is not configured');
        }
        $allowLocalHttp = getenv('SIF_INTERNAL_API_ALLOW_HTTP') === '1'
            && in_array($environment, ['dev', 'development', 'test'], true);
        if ($allowLocalHttp && $scheme === 'http'
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
        ) {
            return;
        }
        if ($scheme !== 'https') {
            throw new RuntimeException('SIF AEAT internal API requires HTTPS');
        }
        if ($host !== $hosts[$environment]) {
            throw new RuntimeException('SIF AEAT host does not match configured environment');
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw new RuntimeException('SIF AEAT URL has an unsupported port');
        }
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            $value = strtoupper(trim((string) $role));
            if ($value !== '') {
                $normalized[$value] = true;
            }
        }
        return array_keys($normalized);
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
