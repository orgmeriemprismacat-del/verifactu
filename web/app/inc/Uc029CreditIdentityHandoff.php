<?php
declare(strict_types=1);

/**
 * UC-029: authenticated Moodle server -> WEB short-lived identity assertion.
 *
 * This class is NOT a wallet reader and cannot authorize credit consumption.
 * Issue only after CampusPaymentSession::principal() and Moodle CSRF checks.
 * Nothing in a browser form may supply the principal.
 */
final class Uc029CreditIdentityHandoff
{
    public const PATH = '/ajax/uc029CreditIdentityPortalInternal.php';
    public const PURPOSE = 'UC029_VERIFIED_HOLDER_PROOF_V1';
    public const TTL = 90;

    /** @return array{body:string,headers:array<string,string>} */
    public static function issue(
        array $moodlePrincipal,
        string $courseCode,
        string $environment,
        string $webHost,
        string $secret,
        ?int $now = null,
        ?string $nonce = null
    ): array {
        self::secret($secret);
        self::context($environment, $webHost);
        self::principal($moodlePrincipal);
        self::course($courseCode);
        $issuedAt = $now ?? time();
        $nonce ??= bin2hex(random_bytes(16));
        self::nonce($nonce);
        if ($issuedAt < 1700000000 || $issuedAt > 4102444800) {
            throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
        }
        $claim = [
            'v' => 1,
            'purpose' => self::PURPOSE,
            'env' => $environment,
            'aud' => $webHost,
            'origin' => $moodlePrincipal['origin'],
            'moodle_user_id' => $moodlePrincipal['user_id'],
            'moodle_username' => $moodlePrincipal['username'],
            'course_code' => $courseCode,
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::TTL,
            'nonce' => $nonce,
        ];
        $body = json_encode($claim, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (strlen($body) > 1024) {
            throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
        }
        return [
            'body' => $body,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-UC029-Identity-Signature' => self::mac($body, $secret),
            ],
        ];
    }

    /** Validates origin, principal, course and nonce from the signed server body. */
    public static function verify(
        string $body,
        array $server,
        string $environment,
        string $webHost,
        string $campusOrigin,
        string $secret,
        ?int $now = null
    ): array {
        self::secret($secret);
        self::context($environment, $webHost);
        if (($server['REQUEST_METHOD'] ?? null) !== 'POST'
            || ($server['CONTENT_TYPE'] ?? null) !== 'application/json'
            || strlen($body) < 30 || strlen($body) > 1024) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        $mac = $server['HTTP_X_UC029_IDENTITY_SIGNATURE'] ?? null;
        if (!is_string($mac) || preg_match('/^[a-f0-9]{64}$/D', $mac) !== 1
            || !hash_equals(self::mac($body, $secret), $mac)) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        try {
            $claim = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        if (!is_array($claim) || array_is_list($claim)) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        $keys = array_keys($claim);
        sort($keys);
        $expected = ['v','purpose','env','aud','origin','moodle_user_id',
            'moodle_username','course_code','iat','exp','nonce'];
        sort($expected);
        $clock = $now ?? time();
        if ($keys !== $expected
            || $claim['v'] !== 1 || $claim['purpose'] !== self::PURPOSE
            || $claim['env'] !== $environment || $claim['aud'] !== $webHost
            || $claim['origin'] !== $campusOrigin
            || !is_int($claim['iat']) || !is_int($claim['exp'])
            || $claim['exp'] - $claim['iat'] !== self::TTL
            || $clock < $claim['iat'] - 5 || $clock >= $claim['exp']) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        self::principal([
            'origin' => $claim['origin'],
            'user_id' => $claim['moodle_user_id'],
            'username' => $claim['moodle_username'],
        ]);
        self::course($claim['course_code']);
        self::nonce($claim['nonce']);
        return $claim;
    }

    private static function context(string $env, string $host): void
    {
        // Start in DEV only. PRE/PROD require a separate GO and origin policy.
        if ($env !== 'development' || $host !== 'web-dev.prisma.cat') {
            throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
        }
    }

    private static function principal(array $principal): void
    {
        $origin = $principal['origin'] ?? null;
        $uid = $principal['user_id'] ?? null;
        $username = $principal['username'] ?? null;
        $configured = getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
        if (!is_string($configured) || $configured === ''
            || !is_string($origin) || $origin !== $configured
            || !str_starts_with($origin, 'https://')
            || !is_string($uid) || preg_match('/^[1-9][0-9]{0,17}$/D', $uid) !== 1
            || !is_string($username) || $username === '' || strlen($username) > 100
            || trim($username) !== $username
            || preg_match('/[\x00-\x20\x7f]/', $username)) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
        // Moodle user_id and username are distinct claims. Neither is a NIF proof.
    }

    private static function course(mixed $code): void
    {
        if (!is_string($code)
            || preg_match('/^[A-Z0-9_-]{2,32}$/D', $code) !== 1) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
    }

    private static function nonce(mixed $nonce): void
    {
        if (!is_string($nonce)
            || preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1) {
            throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
        }
    }

    private static function secret(string $secret): void
    {
        if (strlen($secret) < 32 || strlen($secret) > 4096) {
            throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
        }
        $globalKey = getenv('SIF_INTERNAL_API_SECRET');
        if (is_string($globalKey) && $globalKey !== ''
            && hash_equals($secret, $globalKey)) {
            throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
        }
    }

    private static function mac(string $body, string $secret): string
    {
        return hash_hmac('sha256', implode("\n", [
            self::PURPOSE, 'POST', self::PATH, hash('sha256', $body),
        ]), $secret);
    }
}
