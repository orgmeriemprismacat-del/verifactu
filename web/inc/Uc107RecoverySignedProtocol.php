<?php
declare(strict_types=1);

/**
 * Machine-to-machine UC107 confirmation recovery.
 * Only the WEB backend holds the AES-GCM master key. Moodle and Intranet have
 * distinct purpose-limited HMAC credentials, never the WEB fiscal/confirm key.
 */
final class Uc107RecoverySignedProtocol
{
    public const PATH = '/ajax/uc107ConfirmationRecoveryInternal.php';
    private const CONTEXT = "prisma:uc107:recover:v1";
    private const CLOCK_SKEW_SECONDS = 90;
    private const MAX_BODY_BYTES = 1536;

    public static function sign(
        string $channel, string $body, string $secret,
        ?int $timestamp = null, ?string $nonce = null
    ): array {
        self::channel($channel);
        self::secret($secret);
        if ($body === '' || strlen($body) > self::MAX_BODY_BYTES) {
            throw new InvalidArgumentException('UC107_RECOVERY_REQUEST_INVALID');
        }
        $timestamp ??= time();
        $nonce ??= bin2hex(random_bytes(16));
        if ($timestamp < 1 || preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1) {
            throw new InvalidArgumentException('UC107_RECOVERY_REQUEST_INVALID');
        }
        $stamp = (string)$timestamp;
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-UC107-Recovery-Channel' => $channel,
            'X-UC107-Recovery-Timestamp' => $stamp,
            'X-UC107-Recovery-Nonce' => $nonce,
            'X-UC107-Recovery-Signature' => self::signature(
                $channel, $stamp, $nonce, $body, $secret
            ),
        ];
    }

    /** @return array{channel:string,request_hash:string,payload:array} */
    public static function verify(array $server, string $body, ?int $now = null): array
    {
        if (($server['REQUEST_METHOD'] ?? null) !== 'POST'
            || ($server['CONTENT_TYPE'] ?? '') !== 'application/json'
            || $body === '' || strlen($body) > self::MAX_BODY_BYTES) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 403);
        }
        $channel = $server['HTTP_X_UC107_RECOVERY_CHANNEL'] ?? null;
        $stamp = $server['HTTP_X_UC107_RECOVERY_TIMESTAMP'] ?? null;
        $nonce = $server['HTTP_X_UC107_RECOVERY_NONCE'] ?? null;
        $provided = $server['HTTP_X_UC107_RECOVERY_SIGNATURE'] ?? null;
        if (!is_string($channel) || !is_string($stamp) || !is_string($nonce)
            || !is_string($provided) || preg_match('/^[0-9]{10}$/D', $stamp) !== 1
            || preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $provided) !== 1) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 403);
        }
        self::channel($channel);
        $current = $now ?? time();
        if (abs($current - (int)$stamp) > self::CLOCK_SKEW_SECONDS) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_EXPIRED', 403);
        }
        $secretName = $channel === 'PORTAL'
            ? 'UC107_RECOVERY_PORTAL_HMAC_SECRET'
            : 'UC107_RECOVERY_SECRETARY_HMAC_SECRET';
        $secret = getenv($secretName);
        if (!is_string($secret)) throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
        self::secret($secret);
        // Refuse a deployment that accidentally grants both channels the same key.
        $other = getenv($channel === 'PORTAL'
            ? 'UC107_RECOVERY_SECRETARY_HMAC_SECRET'
            : 'UC107_RECOVERY_PORTAL_HMAC_SECRET');
        if (is_string($other) && $other !== '' && hash_equals($secret, $other)) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
        }
        if (!hash_equals(self::signature($channel,$stamp,$nonce,$body,$secret), $provided)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 403);
        }
        try {
            $data = json_decode($body,true,8,JSON_THROW_ON_ERROR);
        } catch (Throwable $failure) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 422);
        }
        if (!is_array($data)) throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 422);
        $keys = array_keys($data);
        sort($keys, SORT_STRING);
        $expected = $channel === 'PORTAL'
            ? ['channel','idInsc','origin','userId','username']
            : ['actor','channel','idInsc','roles','verificationRef','verified'];
        sort($expected, SORT_STRING);
        if ($keys !== $expected || $data['channel'] !== $channel) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 422);
        }
        if (!is_string($data['idInsc']) || !is_string($data[$channel==='PORTAL'?'username':'actor'])) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 422);
        }
        if ($channel === 'PORTAL') {
            $origin=$data['origin']??null;
            $userId=$data['userId']??null;
            $username=$data['username']??null;
            $parts=is_string($origin)?parse_url($origin):false;
            if (!is_array($parts) || ($parts['scheme']??null)!=='https'
                || !is_string($parts['host']??null) || $parts['host']===''
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
                || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
                || !is_string($userId) || preg_match('/^[1-9][0-9]*$/D',$userId)!==1
                || (string)(int)$userId!==$userId
                || !is_string($username) || $username==='' || $username==='0'
                || strlen($username)>100 || trim($username)!==$username
                || preg_match('/[\\x00-\\x20\\x7f]/',$username)) {
                throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID',422);
            }
        }
        if ($channel === 'SECRETARIA'
            && (!is_array($data['roles']) || count($data['roles']) > 30
                || !array_is_list($data['roles']) || !is_string($data['verificationRef'])
                || !is_bool($data['verified'])
                || count(array_filter($data['roles'], 'is_string')) !== count($data['roles']))) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 422);
        }
        // Only authenticated, signed server requests can reach a DB lookup.
        return [
            'channel'=>$channel,
            'request_hash'=>hash('sha256', $channel . ':' . $nonce),
            'payload'=>$data,
        ];
    }

    private static function signature(
        string $channel, string $stamp, string $nonce,
        string $body, string $secret
    ): string {
        return hash_hmac('sha256', implode("\n", [
            self::CONTEXT, 'POST', self::PATH, $channel, $stamp, $nonce,
            hash('sha256', $body),
        ]), $secret);
    }

    private static function channel(string $channel): void
    {
        if (!in_array($channel, ['PORTAL','SECRETARIA'], true)) {
            throw new RuntimeException('UC107_RECOVERY_REQUEST_INVALID', 403);
        }
    }

    private static function secret(string $secret): void
    {
        if (strlen($secret) < 32 || strlen($secret) > 4096) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
        }
    }
}
