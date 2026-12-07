<?php

declare(strict_types=1);

/**
 * UC-111 A111-02: HMAC-only PRIVATE academic evidence intake from WEB.
 * Inert until both domains explicitly enable it and #965 storage is integrated.
 * Never accept the old unauthenticated browser upload in this route.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\NovicePromotionEvidenceIngress;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405);
    return;
}
if (getenv('SIF_NOVICE_EVIDENCE_INGRESS_ENABLED') !== '1') {
    JsonResponse::send(['ok' => false, 'error' => 'UC111_EVIDENCE_DISABLED'], 503);
    return;
}

try {
    $maximum = filter_var(getenv('SIF_NOVICE_EVIDENCE_MAX_BYTES'), FILTER_VALIDATE_INT);
    if (!is_int($maximum) || $maximum < 1 || $maximum > NovicePromotionEvidenceIngress::HARD_MAX_BYTES) {
        throw SifException::unavailable('Private evidence upload maximum has not been configured.');
    }
    $rawLimit = intdiv($maximum + 2, 3) * 4 + 4096;
    $contentLength = (string) ($_SERVER['CONTENT_LENGTH'] ?? '');
    if ($contentLength !== '' && (!ctype_digit($contentLength) || (int) $contentLength > $rawLimit)) {
        throw SifException::validation('Restricted qualification payload is too large.');
    }
    // Bound memory use even when Content-Length is absent or dishonest.
    $input = fopen('php://input', 'rb');
    if ($input === false) {
        throw SifException::validation('Missing restricted qualification body.');
    }
    try {
        $raw = stream_get_contents($input, $rawLimit + 1);
    } finally {
        fclose($input);
    }
    if (!is_string($raw) || $raw === '' || strlen($raw) > $rawLimit) {
        throw SifException::validation('Restricted qualification body is invalid.');
    }

    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $sifDb = ConnectionFactory::make($config);
    $internal = (array) ($config['internal_api'] ?? []);
    $actor = (new InternalApiAuthenticator(
        $sifDb, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/novice-promotion/evidence.php');

    $permittedRoles = array_values(array_filter(array_map(
        static fn (string $role): string => strtoupper(trim($role)),
        explode(',', (string) getenv('SIF_NOVICE_EVIDENCE_WRITE_ROLES'))
    )));
    $actorRoles = array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    );
    if ($permittedRoles === [] || array_intersect($permittedRoles, $actorRoles) === []
        || ($actor['actor_id'] ?? '') !== 'web-novice-evidence') {
        throw SifException::forbidden('Restricted WEB documentary submission not authorized.');
    }

    $allowedMime = array_values(array_filter(array_map(
        static fn (string $mime): string => strtolower(trim($mime)),
        explode(',', (string) getenv('SIF_NOVICE_EVIDENCE_ALLOWED_MIME'))
    )));
    if ($allowedMime === [] || array_diff($allowedMime, ['application/pdf', 'image/jpeg', 'image/png']) !== []) {
        throw SifException::unavailable('Restricted documentary MIME policy not configured.');
    }
    $retentionDays = filter_var(getenv('SIF_NOVICE_EVIDENCE_RETENTION_DAYS'), FILTER_VALIDATE_INT);
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw SifException::validation('Invalid restricted documentary JSON.');
    }
    $webDb = ConnectionFactory::makeLegacy($config);
    $result = (new NovicePromotionEvidenceIngress())->submit(
        $sifDb, $webDb, $data, (string) $actor['actor_id'],
        (string) getenv('SIF_NOVICE_EVIDENCE_PRIVATE_ROOT'),
        $maximum, $allowedMime,
        (string) getenv('SIF_NOVICE_EVIDENCE_RETENTION_POLICY_CODE'),
        is_int($retentionDays) ? $retentionDays : 0,
        isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : null
    );
    JsonResponse::send(['ok' => true, 'evidence' => $result]);
} catch (Throwable $error) {
    // Never return SQL, uploaded bytes, file names, email, NIF or private paths.
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 409, 422, 503], true) ? $code : 503;
    JsonResponse::send(['ok' => false, 'error' => 'UC111_EVIDENCE_UNAVAILABLE'], $status);
}
