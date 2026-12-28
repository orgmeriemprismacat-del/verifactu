<?php

class SifUc004DocumentClient
{
    private string $url;
    private string $signedPath;
    private string $keyId;
    private string $secret;
    private int $timeout;

    /** Resolve the direct DEV sibling without requiring redundant runtime URLs. */
    public static function resolveDevEndpoint(): array
    {
        $setting = static function (string $name, string $default): string {
            $value = getenv($name);
            return trim($value === false || $value === '' ? $default : $value);
        };
        $sourceUrl = $setting('SIF_INTERNAL_UC004_URL', 'https://pay-dev.prisma.cat/api/factures/before-payment.php');
        $sourcePath = $setting('SIF_INTERNAL_UC004_SIGNED_PATH', '/api/factures/before-payment.php');
        $path = $setting('SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH', '/api/factures/before-payment-document.php');
        $url = $setting('SIF_INTERNAL_UC004_DOCUMENT_API_URL', 'https://pay-dev.prisma.cat/api/factures/before-payment-document.php');
        if ($sourceUrl !== 'https://pay-dev.prisma.cat/api/factures/before-payment.php'
            || $sourcePath !== '/api/factures/before-payment.php'
            || $url !== 'https://pay-dev.prisma.cat/api/factures/before-payment-document.php'
            || $path !== '/api/factures/before-payment-document.php') {
            throw new RuntimeException('UC004 DEV document endpoint required', 503);
        }
        return [$url, $path];
    }

    public function __construct(
        ?string $url = null,
        ?string $signedPath = null,
        ?string $keyId = null,
        ?string $secret = null,
        int $timeout = 20
    ) {
        $this->url = trim((string) ($url ?? getenv('SIF_INTERNAL_UC004_DOCUMENT_API_URL') ?: ''));
        $this->signedPath = trim((string) ($signedPath ?? getenv('SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH') ?: '/api/factures/before-payment-document.php'));
        $this->keyId = trim((string) ($keyId ?? getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
        $configuredSecret = $secret !== null
            ? $secret
            : (getenv('SIF_INTERNAL_API_SECRET') ?: '');
        $this->secret = (string) $configuredSecret;
        $this->timeout = max(1, min(60, $timeout));

        if ($this->url === '' || $this->keyId === '' || strlen($this->keyId) > 128) {
            throw new RuntimeException('SIF internal document API is not configured');
        }
        if (strlen($this->secret) < 32) {
            throw new RuntimeException('SIF internal document API secret must be at least 32 characters');
        }

        $this->assertUc004Target();
        $this->assertSecureUrl($this->url);
    }

    public function download(string $actorId, array $roles, int $documentId): array
    {
        if ($documentId <= 0) {
            throw new InvalidArgumentException('Invalid SIF document id');
        }

        return $this->requestPayload(
            $actorId,
            $roles,
            ['document_id' => $documentId],
            'application/octet-stream, application/pdf, application/xml, image/png'
        );
    }

    public function beforePaymentStatus(
        string $actorId,
        array $roles,
        string $uuidFactura
    ): array {
        $uuidFactura = strtolower(trim($uuidFactura));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
            $uuidFactura
        ) !== 1) {
            throw new InvalidArgumentException('Invalid UC-004 invoice UUID');
        }

        return $this->requestPayload(
            $actorId,
            $roles,
            [
                'action' => 'status',
                'uuid_factura' => $uuidFactura,
            ],
            'application/json'
        );
    }

    public function lookupBeforePayment(string $actorId, array $roles, string $number): array
    {
        if (preg_match('~^A[0-9]{4}/[0-9]{1,12}$~D', $number) !== 1) {
            throw new InvalidArgumentException('Invalid UC004 fiscal number', 422);
        }
        return $this->requestPayload($actorId, $roles, ['action'=>'lookup','num_visible'=>$number], 'application/json');
    }

    public function downloadBeforePayment(
        string $actorId,
        array $roles,
        string $uuidFactura,
        int $documentId
    ): array {
        $uuidFactura = strtolower(trim($uuidFactura));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
            $uuidFactura
        ) !== 1 || $documentId <= 0) {
            throw new InvalidArgumentException('Invalid UC-004 document request');
        }

        return $this->requestPayload(
            $actorId,
            $roles,
            [
                'action' => 'download',
                'uuid_factura' => $uuidFactura,
                'document_id' => $documentId,
            ],
            'application/octet-stream, application/pdf'
        );
    }

    private function requestPayload(
        string $actorId,
        array $roles,
        array $payload,
        string $accept
    ): array {
        $this->assertUc004Target();
        $actorId = trim($actorId);
        $roles = $this->normalizeRoles($roles);
        if ($actorId === '' || strlen($actorId) > 120 || $roles === []
            || preg_match('/[\\x00-\\x1F\\x7F]/', $actorId) === 1
            || strlen(implode(',', $roles)) > 500
        ) {
            throw new InvalidArgumentException('Invalid SIF actor identity or roles');
        }

        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($body === false) {
            throw new RuntimeException('Could not encode SIF document request');
        }

        $timestamp = (string) time();
        $requestId = $this->uuidV4();
        $canonicalRoles = implode(',', $roles);
        $canonical = implode("\n", [
            'POST',
            $this->signedPath,
            $timestamp,
            $requestId,
            $actorId,
            $canonicalRoles,
            hash('sha256', $body),
        ]);
        $signature = hash_hmac('sha256', $canonical, $this->secret);

        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: ' . $accept,
            'X-SIF-Key-Id: ' . $this->keyId,
            'X-SIF-Timestamp: ' . $timestamp,
            'X-SIF-Request-Id: ' . $requestId,
            'X-SIF-Actor-Id: ' . $actorId,
            'X-SIF-Actor-Roles: ' . $canonicalRoles,
            'X-SIF-Signature: ' . $signature,
        ];

        return $this->send($headers, $body);
    }

    private function send(array $headers, string $body): array
    {
        if (function_exists('curl_init')) {
            $responseHeaders = [];
            $curl = curl_init($this->url);
            if ($curl === false) {
                throw new RuntimeException('Could not initialize SIF document client');
            }

            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                    $trimmed = trim($line);
                    if (preg_match('~^HTTP/\\S+\\s+\\d{3}\\b~', $trimmed) === 1) {
                        // Do not retain headers from an interim 100 Continue or a proxy.
                        $responseHeaders = [];
                    } elseif ($trimmed !== '' && str_contains($trimmed, ':')) {
                        [$name, $value] = explode(':', $trimmed, 2);
                        $responseHeaders[strtolower(trim($name))] = trim($value);
                    }
                    return strlen($line);
                },
            ]);

            $bytes = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);

            if (!is_string($bytes)) {
                throw new RuntimeException(
                    $error !== '' ? 'Could not reach SIF document API: ' . $error : 'Could not reach SIF document API'
                );
            }

            if (strlen($bytes) > 20971520) throw new RuntimeException('Document response exceeds the reader limit');

            return [
                'status' => $status,
                'headers' => $responseHeaders,
                'bytes' => $bytes,
            ];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => $this->timeout,
                'ignore_errors' => true,
                // PHP streams follow redirects by default. Signed requests must
                // never be replayed to an untrusted Location target.
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
        ]);

        $bytes = file_get_contents($this->url, false, $context, 0, 20971521);
        if ($bytes === false) {
            throw new RuntimeException('Could not reach SIF document API');
        }

        if (strlen($bytes) > 20971520) throw new RuntimeException('Document response exceeds the reader limit');

        $responseHeaders = [];
        $status = 0;
        foreach (($http_response_header ?? []) as $line) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', (string) $line, $matches) === 1) {
                $status = (int) $matches[1];
                $responseHeaders = [];
            } elseif (str_contains((string) $line, ':')) {
                [$name, $value] = explode(':', (string) $line, 2);
                $responseHeaders[strtolower(trim($name))] = trim($value);
            }
        }

        return [
            'status' => $status,
            'headers' => $responseHeaders,
            'bytes' => $bytes,
        ];
    }

    private function assertUc004Target(): void
    {
        $parts = parse_url($this->url);
        $env = getenv('SIF_ENV');
        $path = '/api/factures/before-payment-document.php';
        if (!is_array($parts) || $this->signedPath !== $path
            || ($parts['path'] ?? '') !== $path
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($env, ['development', 'test', 'preproduction'], true)
            || preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $this->keyId) !== 1) {
            throw new RuntimeException('UC004 document target is not authorized', 503);
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $expected = match ($env) {
            'development' => 'pay-dev.prisma.cat',
            'preproduction' => 'pay-pre.prisma.cat',
            default => 'pay-test.prisma.cat',
        };
        $secure = $scheme === 'https' && $host === $expected
            && (!isset($parts['port']) || $parts['port'] === 443);
        $local = $env === 'test' && getenv('SIF_INTERNAL_API_ALLOW_HTTP') === '1'
            && $scheme === 'http' && in_array($host, ['127.0.0.1','localhost','[::1]'], true);
        if (!$secure && !$local) throw new RuntimeException('UC004 document target is outside the qualified environment', 503);
    }

    private function assertSecureUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('Invalid SIF internal API URL');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme === 'https') {
            return;
        }

        $allowLocalHttp = filter_var(
            getenv('SIF_INTERNAL_API_ALLOW_HTTP') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );

        if ($allowLocalHttp
            && $scheme === 'http'
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            return;
        }

        throw new RuntimeException('SIF internal API requires HTTPS');
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            if (!is_string($role)) {
                throw new InvalidArgumentException('Invalid SIF actor role type');
            }
            $value = strtoupper(trim($role));
            if ($value !== '') {
                if (preg_match('/[\\x00-\\x1F\\x7F,]/', $value) === 1) {
                    throw new InvalidArgumentException('Invalid SIF actor role characters');
                }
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
