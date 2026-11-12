<?php
declare(strict_types=1);

// Internal WEB -> PAY balance reader. Disabled unless all private DEV
// prerequisites are explicitly configured. Never call from a browser.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");

$reject = static function (int $status): void {
    http_response_code($status);
    echo '{"ok":false}';
};
if (($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST') {
    header('Allow: POST');
    $reject(405);
    return;
}

try {
    $root = dirname(__DIR__, 3);
    require_once $root . '/config/load-runtime-secrets.php';
    if (getenv('SIF_UC029_DEV_BALANCE_READ_ENABLED') !== '1'
        || getenv('SIF_ENV') !== 'development'
        || ($_SERVER['HTTP_HOST'] ?? null) !== 'pay-dev.prisma.cat'
        || !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
        throw new \RuntimeException('UC029_BALANCE_NOT_ENABLED', 503);
    }
    $keyId = getenv('SIF_UC029_BALANCE_KEY_ID');
    $secret = getenv('SIF_UC029_BALANCE_HMAC_SECRET');
    $pepper = getenv('SIF_UC029_BINDING_PEPPER');
    $origin = getenv('SIF_UC029_EXPECTED_CAMPUS_ORIGIN');
    $course = getenv('SIF_UC029_DEV_BALANCE_COURSE_CODE');
    $general = getenv('SIF_INTERNAL_API_SECRET');
    $identitySecret = getenv('SIF_UC029_WEB_HMAC_SECRET');
    $campus = is_string($origin) ? parse_url($origin) : false;
    $campusOk = is_array($campus)
        && ($campus['scheme'] ?? null) === 'https'
        && is_string($campus['host'] ?? null)
        && $campus['host'] !== ''
        && $origin === 'https://' . $campus['host']
        && $origin !== 'https://campus.prisma.cat'
        && !isset($campus['port'], $campus['user'], $campus['pass'],
            $campus['path'], $campus['query'], $campus['fragment']);
    if (!is_string($keyId) || trim($keyId) === ''
        || !is_string($secret) || strlen($secret) < 32
        || !is_string($pepper) || strlen($pepper) < 32
        || !$campusOk
        || !is_string($course) || preg_match('/^[A-Z0-9_-]{2,32}$/D', $course) !== 1
        || hash_equals($secret, $pepper)
        || (is_string($general) && $general !== '' && hash_equals($secret, $general))
        || (is_string($identitySecret) && $identitySecret !== '' && hash_equals($secret, $identitySecret))) {
        throw new \RuntimeException('UC029_BALANCE_NOT_ENABLED', 503);
    }

    $length = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (!is_string($length) || !ctype_digit($length)
        || (int) $length < 2 || (int) $length > 1024) {
        throw new \RuntimeException('UC029_BALANCE_DENIED', 403);
    }
    $body = file_get_contents('php://input', false, null, 0, 1025);
    if (!is_string($body) || strlen($body) !== (int) $length) {
        throw new \RuntimeException('UC029_BALANCE_DENIED', 403);
    }

    require_once $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development') {
        throw new \RuntimeException('UC029_BALANCE_NOT_ENABLED', 503);
    }
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $schema = $db->query('SELECT DATABASE()')->fetchColumn();
    if ($schema !== 'sif_dev') {
        throw new \RuntimeException('UC029_BALANCE_NOT_ENABLED', 503);
    }
    $actor = (new \Prisma\Sif\Service\InternalApiAuthenticator(
        $db,
        new \Prisma\Sif\Repository\InternalApiRequestRepository(),
        $keyId,
        $secret,
        90
    ))->authenticate(
        $_SERVER,
        $body,
        'POST',
        '/api/credits/eligible-balance.php'
    );
    if (($actor['actor_id'] ?? null) !== 'WEB_UC029_BALANCE'
        || ($actor['roles'] ?? null) !== ['WEB_CREDIT_BALANCE_READ']) {
        throw new \RuntimeException('UC029_BALANCE_DENIED', 403);
    }
    $claim = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
    if (!is_array($claim) || array_is_list($claim)) {
        throw new \RuntimeException('UC029_BALANCE_DENIED', 403);
    }
    $result = \Prisma\Sif\Service\Uc029DevVerifiedCreditBalanceReader::read(
        $claim, 'development', $origin, $pepper, $schema, $course,
        static function (string $env, string $campus, string $uid, string $mac) use ($db): array {
            $q = $db->prepare(
                'SELECT STATE, HOLDER_NIF_CIF, VERIFICATION_REF, VERIFIED_AT, REVOKED_AT '
                . 'FROM credit_holder_identity_binding '
                . 'WHERE ENVIRONMENT=? AND MOODLE_ORIGIN=? '
                . 'AND MOODLE_USER_ID=? AND MOODLE_USERNAME_MAC=? LIMIT 2'
            );
            $q->execute([$env, $campus, $uid, $mac]);
            return $q->fetchAll(\PDO::FETCH_ASSOC);
        },
        static function (string $holderNif) use ($db): array {
            $q = $db->prepare(
                "SELECT HOLDER_NIF_CIF, IMPORT_ORIGINAL, IMPORT_DISPONIBLE, "
                . "SOURCE_TYPE, SOURCE_ID, REVIEW_AFTER, ESTAT "
                . "FROM credit_balance "
                . "WHERE UPPER(REPLACE(REPLACE(REPLACE(COALESCE(HOLDER_NIF_CIF,''), ' ', ''), '-', ''), '.', ''))=? "
                . "ORDER BY UUID_CREDIT LIMIT 101"
            );
            $q->execute([$holderNif]);
            return $q->fetchAll(\PDO::FETCH_ASSOC);
        }
    );
    echo json_encode(['ok' => true] + $result, JSON_THROW_ON_ERROR);
} catch (\Throwable $error) {
    // Non-enumerating responses: no user identity, balance, SQL or exception
    // details. Do not turn an unavailable database into an empty wallet.
    $reject((int) $error->getCode() === 403 ? 403 : 503);
}
