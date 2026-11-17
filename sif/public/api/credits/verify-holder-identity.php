<?php
declare(strict_types=1);

/**
 * Dedicated HMAC WEB->SIF identity proof: returns a boolean ONLY.
 * No balance, NIF, credit UUID, Moodle ID or promotional amount leaves SIF.
 * OFF by default in every environment; only reviewed DEV configuration works.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST') {
    header('Allow: POST');
    http_response_code(405); echo '{"ok":false}'; return;
}
try {
    require dirname(__DIR__, 3) . '/src/autoload.php';
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    if (getenv('SIF_UC029_IDENTITY_VERIFY_ENABLED') !== '1'
        || ($config['env'] ?? null) !== 'development'
        || !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
        || ($_SERVER['HTTP_HOST'] ?? null) !== 'pay-dev.prisma.cat') {
        throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
    }
    $expectedOrigin = getenv('SIF_UC029_EXPECTED_CAMPUS_ORIGIN');
    $keyId = getenv('SIF_UC029_WEB_KEY_ID');
    $secret = getenv('SIF_UC029_WEB_HMAC_SECRET');
    $pepper = getenv('SIF_UC029_BINDING_PEPPER');
    $general = getenv('SIF_INTERNAL_API_SECRET');
    $campusParts = is_string($expectedOrigin) ? parse_url($expectedOrigin) : false;
    if (!is_array($campusParts) || ($campusParts['scheme'] ?? null) !== 'https'
        || !is_string($campusParts['host'] ?? null) || $campusParts['host'] === ''
        || isset($campusParts['user']) || isset($campusParts['pass'])
        || isset($campusParts['port']) || isset($campusParts['path'])
        || isset($campusParts['query']) || isset($campusParts['fragment'])
        || $expectedOrigin !== 'https://' . $campusParts['host']
        || $expectedOrigin === 'https://campus.prisma.cat'
        || !is_string($expectedOrigin) || !str_starts_with($expectedOrigin, 'https://')
        || !is_string($keyId) || $keyId === ''
        || !is_string($secret) || strlen($secret) < 32
        || !is_string($pepper) || strlen($pepper) < 32
        || hash_equals($secret, $pepper)
        || (is_string($general) && $general !== ''
            && (hash_equals($general, $secret) || hash_equals($general, $pepper)))) {
        throw new RuntimeException('UC029_IDENTITY_UNAVAILABLE', 503);
    }
    $length = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (!is_string($length) || !ctype_digit($length)
        || (int) $length < 2 || (int) $length > 1024) {
        throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
    }
    $body = file_get_contents('php://input', false, null, 0, 1025);
    if (!is_string($body) || strlen($body) !== (int) $length) {
        throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
    }
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $auth = new \Prisma\Sif\Service\InternalApiAuthenticator(
        $db,
        new \Prisma\Sif\Repository\InternalApiRequestRepository(),
        $keyId,
        $secret,
        90
    );
    $actor = $auth->authenticate($_SERVER, $body, 'POST',
        '/api/credits/verify-holder-identity.php');
    if (($actor['actor_id'] ?? null) !== 'WEB_UC029'
        || ($actor['roles'] ?? []) !== ['WEB_CREDIT_IDENTITY_PROOF']) {
        throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
    }
    $claim = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
    $valid = \Prisma\Sif\Service\VerifiedCreditHolderIdentity::verify(
        $claim,
        'development',
        $expectedOrigin,
        $pepper,
        static function (string $env, string $origin, string $userId, string $mac) use ($db): array {
            $stmt = $db->prepare(
                'SELECT STATE, HOLDER_NIF_CIF, VERIFICATION_REF, VERIFIED_AT, REVOKED_AT ' .
                'FROM credit_holder_identity_binding ' .
                'WHERE ENVIRONMENT = ? AND MOODLE_ORIGIN = ? ' .
                'AND MOODLE_USER_ID = ? AND MOODLE_USERNAME_MAC = ? LIMIT 2'
            );
            $stmt->execute([$env, $origin, $userId, $mac]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }
    );
    if (!$valid) throw new RuntimeException('UC029_IDENTITY_DENIED', 403);
    echo '{"ok":true,"verified":true}';
} catch (\Throwable $error) {
    http_response_code((int) $error->getCode() === 403 ? 403 : 503);
    echo '{"ok":false}';
}
