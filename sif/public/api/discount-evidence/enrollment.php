<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Http\Uc116EnrollmentFailureDiagnostic;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentStager;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentWebConnection;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\Uc020bEnrollmentEvidenceBridge;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$uc116Phase = 'REQUEST_BODY';
try {
    // This endpoint is an authenticated server-to-server action, not a public upload.
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) throw SifException::validation('UC116 request body invalid.');
    $uc116Phase = 'SIF_RUNTIME';
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $uc116Phase = 'UC116_ROLE_POLICY';
    $evidencePolicy = require dirname(__DIR__, 3) . '/config/discount-evidence.php';
    $uc116Phase = 'UC116_AUTH_CONFIG';
    $expectedActor = (string) (getenv('SIF_UC116_ENROLLMENT_ACTOR') ?: '');
    $expectedRole = (string) (getenv('SIF_UC116_ENROLLMENT_ROLE') ?: '');
    $ttlRaw = (string) (getenv('SIF_UC116_SUBMIT_GRANT_TTL') ?: '');
    if ($expectedActor === '' || $expectedRole === '' || !ctype_digit($ttlRaw)
        || (int) $ttlRaw < 300 || (int) $ttlRaw > 604800) {
        throw SifException::unavailable('UC116 enrollment authorization is not configured.');
    }
    $uc116Phase = 'SIF_DATABASE';
    $db = ConnectionFactory::make($config);
    $auth = $config['internal_api'] ?? [];
    $uc116Phase = 'HMAC_AUTHENTICATION';
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(), (string) ($auth['key_id'] ?? ''),
        (string) ($auth['secret'] ?? ''), (int) ($auth['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/discount-evidence/enrollment.php');
    $uc116Phase = 'ACTOR_AUTHORITY';
    $actorId = (string) ($actor['actor_id'] ?? '');
    $roles = $actor['roles'] ?? [];
    $allowedSubmissionRoles = $evidencePolicy['roles_by_action']['SUBMIT_EVIDENCE'] ?? [];
    if (!hash_equals($expectedActor, $actorId) || !is_array($roles)
        || !in_array($expectedRole, $roles, true)
        || !is_array($allowedSubmissionRoles) || !in_array($expectedRole, $allowedSubmissionRoles, true)) {
        throw SifException::forbidden('UC116 enrollment actor has no submitted-document authority.');
    }
    $uc116Phase = 'PAYLOAD_VALIDATION';
    try { $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw SifException::validation('UC116 request JSON invalid.'); }
    if (!is_array($payload) || array_is_list($payload)) {
        throw SifException::validation('UC116 enrollment request must be an object.');
    }
    $action = $payload['action'] ?? null;
    if ($action === 'create_pending_uc020b') {
        $uc116Phase = 'UC020B_FEATURE_GATES';
        // Separate, explicitly gated DEV path; never construct UC116_DOC.
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED') !== '1'
            || getenv('SIF_UC020B_INTAKE_DEV_ENABLED') !== '1') {
            throw SifException::unavailable('UC020b enrollment document intake disabled.');
        }
        if (array_keys($payload) !== ['action','id_insc','idpag','request_hash']
            || !is_int($payload['id_insc']) || !is_int($payload['idpag'])
            || $payload['id_insc'] < 1 || $payload['id_insc'] > 2147483647
            || $payload['idpag'] < 1 || $payload['idpag'] > 2147483647
            || !is_string($payload['request_hash'])
            || preg_match('/^[a-f0-9]{64}$/D', $payload['request_hash']) !== 1) {
            throw SifException::validation('UC020b signed enrollment proof contract invalid.');
        }
        $uc116Phase = 'UC020B_INTAKE_POLICY';
        $policy = require dirname(__DIR__, 3) . '/config/uc020b-intake.php';
        $uc116Phase = 'WEB_READONLY_DATABASE';
        $webDb = ConnectionFactory::makeLegacy($config); // read-only WEB account
        $uc116Phase = 'UC020B_CASE_REGISTRATION';
        $result = (new Uc020bEnrollmentEvidenceBridge($policy))->stage(
            $db, $webDb, $payload['id_insc'], $payload['idpag'],
            $payload['request_hash'], $actorId, $expectedRole, (int)$ttlRaw
        );
    } else {
        $uc116Phase = 'UC116_LEGACY_ENROLLMENT';
        if (array_keys($payload) !== ['action', 'id_insc', 'idpag']
            || $action !== 'create_pending') {
            throw SifException::validation('UC116 enrollment request contract invalid.');
        }
        foreach (['id_insc', 'idpag'] as $key) {
            if ((!is_int($payload[$key]) && !is_string($payload[$key]))
                || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $payload[$key])
                || (int) $payload[$key] < 1) {
                throw SifException::validation('UC116 enrollment identifier invalid.');
            }
        }
        $webDb = DiscountEvidenceEnrollmentWebConnection::make();
        $result = (new DiscountEvidenceEnrollmentStager(new UuidGenerator()))->stage(
            $db, $webDb, (int) $payload['id_insc'], (int) $payload['idpag'], $actorId, (int) $ttlRaw
        );
    }
    JsonResponse::send(['ok' => true, 'result' => $result]);
} catch (Throwable $error) {
    // Never expose SQL, private actor IDs or enrollment details to clients.
    $code = $error->getCode();
    $status = is_int($code) && in_array($code, [401,403,409,422,503], true) ? $code : 503;
    // PAY-DEV private diagnostics only: no free-form messages, PII, HMAC,
    // body, enrollment identifier, database values or request headers.
    if (strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) === (getenv('SIF_ENV') === 'preproduction' ? 'pay-pre.prisma.cat' : 'pay-dev.prisma.cat')) {
        $reference = Uc116EnrollmentFailureDiagnostic::reference();
        $reason = Uc116EnrollmentFailureDiagnostic::reason($error);
        error_log('UC116_ENROLLMENT_FAILURE ref='.$reference.' phase='.$uc116Phase
            .' reason='.$reason.' http='.$status);
        header('X-Prisma-UC116-Reference: '.$reference);
    }
    JsonResponse::send(['ok' => false, 'error' => 'UC116_ENROLLMENT_REJECTED'], $status);
}
