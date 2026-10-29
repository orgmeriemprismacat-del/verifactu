<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentStager;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentWebConnection;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

try {
    // This endpoint is an authenticated server-to-server action, not a public upload.
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) throw SifException::validation('UC116 request body invalid.');
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $evidencePolicy = require dirname(__DIR__, 3) . '/config/discount-evidence.php';
    $expectedActor = (string) (getenv('SIF_UC116_ENROLLMENT_ACTOR') ?: '');
    $expectedRole = (string) (getenv('SIF_UC116_ENROLLMENT_ROLE') ?: '');
    $ttlRaw = (string) (getenv('SIF_UC116_SUBMIT_GRANT_TTL') ?: '');
    if ($expectedActor === '' || $expectedRole === '' || !ctype_digit($ttlRaw)
        || (int) $ttlRaw < 300 || (int) $ttlRaw > 604800) {
        throw SifException::unavailable('UC116 enrollment authorization is not configured.');
    }
    $db = ConnectionFactory::make($config);
    $auth = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(), (string) ($auth['key_id'] ?? ''),
        (string) ($auth['secret'] ?? ''), (int) ($auth['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/discount-evidence/enrollment.php');
    $actorId = (string) ($actor['actor_id'] ?? '');
    $roles = $actor['roles'] ?? [];
    $allowedSubmissionRoles = $evidencePolicy['roles_by_action']['SUBMIT_EVIDENCE'] ?? [];
    if (!hash_equals($expectedActor, $actorId) || !is_array($roles)
        || !in_array($expectedRole, $roles, true)
        || !is_array($allowedSubmissionRoles) || !in_array($expectedRole, $allowedSubmissionRoles, true)) {
        throw SifException::forbidden('UC116 enrollment actor has no submitted-document authority.');
    }
    try { $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw SifException::validation('UC116 request JSON invalid.'); }
    if (!is_array($payload) || array_keys($payload) !== ['action', 'id_insc', 'idpag']
        || ($payload['action'] ?? null) !== 'create_pending') {
        throw SifException::validation('UC116 enrollment request contract invalid.');
    }
    foreach (['id_insc', 'idpag'] as $key) {
        if ((!is_int($payload[$key]) && !is_string($payload[$key]))
            || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $payload[$key])
            || (int) $payload[$key] < 1) throw SifException::validation('UC116 enrollment identifier invalid.');
    }
    $webDb = DiscountEvidenceEnrollmentWebConnection::make();
    $result = (new DiscountEvidenceEnrollmentStager(new UuidGenerator()))->stage(
        $db, $webDb, (int) $payload['id_insc'], (int) $payload['idpag'], $actorId, (int) $ttlRaw
    );
    JsonResponse::send(['ok' => true, 'result' => $result]);
} catch (Throwable $error) {
    // Never expose SQL, private actor IDs or enrollment details to clients.
    $code = $error->getCode();
    $status = is_int($code) && in_array($code, [401,403,409,422,503], true) ? $code : 503;
    JsonResponse::send(['ok' => false, 'error' => 'UC116_ENROLLMENT_REJECTED'], $status);
}
