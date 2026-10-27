<?php
declare(strict_types=1);

/**
 * UC-080 campus host -> SIF. This class is private PHP used only after a
 * live CampusPaymentSession principal; never issue HMAC keys to Javascript.
 */
final class CampusFiscalDocumentClient
{
    private const PATH = '/api/documents/external-download.php';
    private const MAX_BYTES = 20971520;

    public function download(string $userId, string $origin, int $documentId, string $token): array
    {
        $url = getenv('PRISMA_UC080_SIF_URL');
        $key = getenv('PRISMA_UC080_SIF_HMAC_KEY_ID');
        $secret = getenv('PRISMA_UC080_SIF_HMAC_SECRET');
        $approved = getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
        if (getenv('SIF_UC080_EXTERNAL_ENABLED') !== '1'
            || !is_string($url) || !is_string($key) || !is_string($secret)
            || !is_string($approved) || $approved === ''
            || $origin !== $approved || strlen($secret) < 32
            || preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $key) !== 1
            || preg_match('/^[1-9][0-9]{0,18}$/D', $userId) !== 1
            || $documentId <= 0 || $documentId > 2147483647
            || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            throw new RuntimeException('UC080 fiscal document unavailable', 503);
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
            || isset($parts['fragment']) || isset($parts['port'])
            || ($parts['path'] ?? null) !== self::PATH
            || $url !== 'https://' . $parts['host'] . self::PATH) {
            throw new RuntimeException('UC080 SIF host unavailable', 503);
        }
        // The private canonical helper is loaded by the authenticated campus
        // boundary. Bind PAY to SIF_ENV before constructing any signed request.
        try {
            if (!class_exists('PrismaPayUrls', false)
                || $url !== PrismaPayUrls::url(self::PATH)) {
                throw new RuntimeException('UC080 SIF host unavailable', 503);
            }
        } catch (\Throwable $error) {
            throw new RuntimeException('UC080 SIF host unavailable', 503);
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('UC080 HTTPS transport unavailable', 503);
        }
        $body = json_encode([
            'document_id' => $documentId, 'token' => $token, 'campus_origin' => $origin
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $requestId = $this->uuid();
        $stamp = (string) time();
        $canonical = implode("\n", [
            'POST', self::PATH, $stamp, $requestId,
            $userId, 'EXTERNAL_CAMPUS', hash('sha256', $body)
        ]);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/pdf',
            'X-SIF-Key-Id: ' . $key,
            'X-SIF-Timestamp: ' . $stamp,
            'X-SIF-Request-Id: ' . $requestId,
            'X-SIF-Actor-Id: ' . $userId,
            'X-SIF-Actor-Roles: EXTERNAL_CAMPUS',
            'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, $secret),
        ];
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('UC080 HTTPS transport unavailable', 503);
        }
        $bytes = '';
        $responseHeaders = [];
        $tooLarge = false;
        try {
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_HEADERFUNCTION => static function ($h, string $line) use (&$responseHeaders): int {
                    $lineLength = strlen($line);
                    if (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $responseHeaders[strtolower(trim($name))] = trim($value);
                    }
                    return $lineLength;
                },
                CURLOPT_WRITEFUNCTION => static function ($h, string $chunk) use (&$bytes, &$tooLarge): int {
                    if (strlen($chunk) > self::MAX_BYTES - strlen($bytes)) {
                        $tooLarge = true;
                        return 0;
                    }
                    $bytes .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        } finally {
            curl_close($curl);
        }
        if (!$ok || $tooLarge) {
            throw new RuntimeException('UC080 document transport failed', 503);
        }
        return ['status' => $status, 'headers' => $responseHeaders, 'bytes' => $bytes];
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $hex = bin2hex($bytes);
        return substr($hex,0,8) . '-' . substr($hex,8,4) . '-'
            . substr($hex,12,4) . '-' . substr($hex,16,4) . '-' . substr($hex,20);
    }
}
