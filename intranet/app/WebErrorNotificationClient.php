<?php
declare(strict_types=1);
require_once __DIR__ . '/ApplicationErrorNotificationFeedProtocol.php';

final class WebErrorNotificationClient
{
    public static function fetch(array $cursor): array
    {
        if (getenv('SIF_ENV') !== 'development' || getenv('INTRA_ERROR_NOTIFICATIONS_WEB_SYNC_ENABLED') !== '1') {
            throw new RuntimeException('WEB_ERROR_SYNC_DISABLED');
        }
        // Exact host, scheme, port and path; no redirect or credential forwarding.
        $url = 'https://web-dev.prisma.cat' . ApplicationErrorNotificationFeedProtocol::PATH;
        $body = json_encode($cursor + ['limit' => 50], JSON_THROW_ON_ERROR);
        $headers = ApplicationErrorNotificationFeedProtocol::headers($body,
            (string)getenv('WEB_ERROR_NOTIFICATIONS_HMAC_SECRET'));
        $handle = curl_init($url);
        if ($handle === false) throw new RuntimeException('WEB_ERROR_SYNC_CURL_UNAVAILABLE');
        $response = '';
        try {
            $ok = curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 10,
                CURLOPT_WRITEFUNCTION => static function ($unused, string $bytes) use (&$response): int {
                    if (strlen($response) + strlen($bytes) > 65536) return 0;
                    $response .= $bytes;
                    return strlen($bytes);
                }]);
            if (!$ok || curl_exec($handle) === false || curl_getinfo($handle, CURLINFO_HTTP_CODE) !== 200) {
                throw new RuntimeException('WEB_ERROR_SYNC_FEED_REJECTED');
            }
        } finally { curl_close($handle); }
        $data = json_decode($response, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('WEB_ERROR_SYNC_RESPONSE_INVALID');
        return $data;
    }
}
