<?php

// Origen funcional: codi-drive/intranet-actual/SifInternalDocumentClient.php.
// Manté l'adaptació canònica de #809: entorns, HMAC i cap redirecció.
require_once __DIR__ . '/Uc001ReadChannelGate.php';

class SifInternalDocumentClient
{
    private const MAX_RESPONSE_BYTES = 20971520;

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
        int $timeout = 20
    ) {
        $this->url = trim((string) ($url ?? getenv('SIF_INTERNAL_DOCUMENT_API_URL') ?: ''));
        $this->signedPath = trim((string) ($signedPath ?? getenv('SIF_INTERNAL_DOCUMENT_SIGNED_PATH') ?: '/api/documents/download.php'));
        $this->keyId = trim((string) ($keyId ?? getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
        $configuredSecret = $secret !== null
            ? $secret
            : (getenv('SIF_INTERNAL_API_SECRET') ?: '');
        $this->secret = (string) $configuredSecret;
        $this->timeout = max(1, min(60, $timeout));

        if ($this->url === '' || $this->keyId === '' || $this->secret === '') {
            throw new RuntimeException('SIF internal document API is not configured');
        }

        $this->assertSecureUrl($this->url);
        Uc001ReadChannelGate::assertSifTarget($this->url, $this->signedPath);
    }

    public function download(string $actorId, array $roles, int $documentId): array
    {
        return $this->downloadScoped($actorId,$roles,$documentId,null);
    }

    public function downloadManualInvoice(string $actorId,array $roles,int $documentId,string $uuid):array
    {
        return $this->downloadScoped($actorId,$roles,$documentId,$uuid);
    }

    private function downloadScoped(string $actorId, array $roles, int $documentId, ?string $manualInvoiceUuid): array
    {
        Uc001ReadChannelGate::assertSifTarget($this->url, $this->signedPath);
        if ($documentId <= 0) {
            throw new InvalidArgumentException('Invalid SIF document id');
        }

        $actorId = trim($actorId);
        $roles = $this->normalizeRoles($roles);
        // Header values must be plain validated scalar identities. A CR/LF
        // in a session-derived actor would be interpreted as a second HTTP
        // header by some transports, bypassing the intended HMAC envelope.
        if ($actorId === '' || $roles === []
            || strlen($actorId) > 480 || preg_match('//u', $actorId) !== 1
            || preg_match('/[\\x00-\\x1f\\x7f]/', $actorId) === 1) {
            throw new InvalidArgumentException('Invalid SIF actor identity', 403);
        }

        $request=['document_id'=>$documentId];
        if($manualInvoiceUuid!==null){
            if(getenv('SIF_ENV')!=='development'
                ||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$manualInvoiceUuid))
                throw new InvalidArgumentException('Invalid manual invoice document scope',403);
            $request+=['manual_workspace'=>true,'uuid_factura'=>strtolower($manualInvoiceUuid)];
        }
        $body = json_encode(
            $request,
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
            // DEC-UC078: only the fiscal PDF with embedded QR is deliverable.
            'Accept: application/pdf',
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
            $bytes = '';
            $limitExceeded = false;
            $curl = curl_init($this->url);
            if ($curl === false) {
                throw new RuntimeException('Could not initialize SIF document client');
            }

            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $body,
                // Collect only a bounded body; reject before buffering an
                // overflowing chunk, including responses without Content-Length.
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$bytes, &$limitExceeded): int {
                    $length = strlen($chunk);
                    if ($length > self::MAX_RESPONSE_BYTES - strlen($bytes)) {
                        $limitExceeded = true;
                        return 0; // Abort this transfer; never retry implicitly.
                    }
                    $bytes .= $chunk;
                    return $length;
                },
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                    $trimmed = trim($line);
                    if ($trimmed !== '' && str_contains($trimmed, ':')) {
                        [$name, $value] = explode(':', $trimmed, 2);
                        $responseHeaders[strtolower(trim($name))] = trim($value);
                    }
                    return strlen($line);
                },
            ]);

            $received = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);

            if ($limitExceeded) {
                throw new RuntimeException('Document response exceeds the reader limit');
            }
            if ($received === false) {
                throw new RuntimeException(
                    $error !== '' ? 'Could not reach SIF document API: ' . $error : 'Could not reach SIF document API'
                );
            }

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
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
        ]);

        $bytes = file_get_contents($this->url, false, $context, 0, self::MAX_RESPONSE_BYTES + 1);
        if ($bytes === false) {
            throw new RuntimeException('Could not reach SIF document API');
        }
        if (strlen($bytes) > self::MAX_RESPONSE_BYTES) throw new RuntimeException('Document response exceeds the reader limit');

        $responseHeaders = [];
        $status = 0;
        foreach (($http_response_header ?? []) as $line) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', (string) $line, $matches) === 1) {
                $status = (int) $matches[1];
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
            && in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true)) {
            return;
        }

        throw new RuntimeException('SIF internal API requires HTTPS');
    }

    private function normalizeRoles(array $roles): array
    {
        $normalized = [];
        foreach ($roles as $role) {
            // Values must already be roles provided by the refreshed session.
            // Never coerce arrays or objects and never let embedded commas or
            // control bytes smuggle another signed role into the header.
            if (!is_string($role) || preg_match('//u', $role) !== 1
                || preg_match('/[\\x00-\\x1f\\x7f,]/', $role) === 1) {
                throw new InvalidArgumentException('Invalid SIF actor role', 403);
            }
            $value = strtoupper(trim($role));
            if ($value !== '') {
                if (strlen($value) > 80) {
                    throw new InvalidArgumentException('Invalid SIF actor role', 403);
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
