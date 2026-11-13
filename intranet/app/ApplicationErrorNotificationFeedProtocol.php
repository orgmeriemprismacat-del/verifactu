<?php
declare(strict_types=1);

/** Read-only DEV WEB feed. Canonical source: WEB; INTRANET carries an exact copy. */
final class ApplicationErrorNotificationFeedProtocol
{
    public const PATH = '/ajax/errorNotificationsFeed.php';

    public static function headers(string $body, string $secret, ?int $timestamp = null): array
    {
        self::secret($secret);
        if ($body === '' || strlen($body) > 512) throw new DomainException('ERROR_FEED_REQUEST_INVALID');
        $stamp = (string)($timestamp ?? time());
        return ['Content-Type: application/json', 'Accept: application/json',
            'X-Error-Feed-Timestamp: ' . $stamp,
            'X-Error-Feed-Signature: ' . self::signature($body, $secret, $stamp)];
    }

    public static function verify(array $server, string $body, string $secret, ?int $now = null): array
    {
        self::secret($secret);
        $stamp = $server['HTTP_X_ERROR_FEED_TIMESTAMP'] ?? null;
        $signature = $server['HTTP_X_ERROR_FEED_SIGNATURE'] ?? null;
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST' || ($server['CONTENT_TYPE'] ?? '') !== 'application/json'
            || ($server['REQUEST_URI'] ?? '') !== self::PATH || strlen($body) > 512 || $body === ''
            || !is_string($stamp) || preg_match('/^[0-9]{10}$/D', $stamp) !== 1
            || !is_string($signature) || preg_match('/^[a-f0-9]{64}$/D', $signature) !== 1
            || abs(($now ?? time()) - (int)$stamp) > 90
            || !hash_equals(self::signature($body, $secret, $stamp), $signature)) {
            throw new RuntimeException('ERROR_FEED_NOT_AUTHORIZED', 403);
        }
        try { $request = json_decode($body, true, 4, JSON_THROW_ON_ERROR); }
        catch (Throwable $error) { throw new RuntimeException('ERROR_FEED_REQUEST_INVALID', 422); }
        if (!is_array($request)) throw new RuntimeException('ERROR_FEED_REQUEST_INVALID', 422);
        $keys = array_keys($request); sort($keys);
        if ($keys !== ['limit','offset','stream'] || !is_int($request['offset']) || $request['offset'] < 0
            || $request['offset'] > 67108864 || !is_int($request['limit']) || $request['limit'] < 1 || $request['limit'] > 100
            || ($request['stream'] !== null && (!is_string($request['stream'])
                || preg_match('/^[a-f0-9]{32}$/D', $request['stream']) !== 1))
            || ($request['stream'] === null && $request['offset'] !== 0)) {
            throw new RuntimeException('ERROR_FEED_REQUEST_INVALID', 422);
        }
        return $request;
    }

    private static function signature(string $body, string $secret, string $stamp): string
    {
        return hash_hmac('sha256', "prisma:dev:error-feed:v1\nPOST\n" . self::PATH . "\n" . $stamp . "\n" . hash('sha256', $body), $secret);
    }
    private static function secret(string $secret): void
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $secret) !== 1) throw new RuntimeException('ERROR_FEED_KEY_UNAVAILABLE', 503);
    }
}
