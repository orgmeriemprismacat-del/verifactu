<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\ExternalDocumentGrantAdministrationService;
use Prisma\Sif\Service\ExternalDocumentGrantIssuer;
use Prisma\Sif\Service\ExternalDocumentGrantPolicy;
use Prisma\Sif\Service\ExternalDocumentPrincipalResolver;
use Prisma\Sif\Service\InternalApiAuthenticator;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

// PAY may provide feature flags through its private runtime INI. Load that
// file before the gate, without constructing configuration or opening SQL.
try {
    @require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
} catch (\Throwable $error) {
    JsonResponse::send(['ok'=>false,'error'=>'Fiscal grant administration unavailable'], 503);
    return;
}

if (getenv('SIF_UC080_GRANT_ADMIN_ENABLED') !== '1') {
    JsonResponse::send(['ok'=>false,'error'=>'Fiscal grant administration unavailable'], 503);
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'], 405);
    return;
}
$body = file_get_contents('php://input', false, null, 0, 131073);
if (!is_string($body) || strlen($body) > 131072) {
    JsonResponse::send(['ok'=>false,'error'=>'Invalid document administration request'], 413);
    return;
}
$db = null;
$operator = null;
$phase = 'AUTH';
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $keyId = getenv('SIF_UC080_ADMIN_KEY_ID');
    $secret = getenv('SIF_UC080_ADMIN_HMAC_SECRET');
    $portalKeyId = getenv('SIF_UC080_PORTAL_KEY_ID');
    $portalSecret = getenv('SIF_UC080_PORTAL_HMAC_SECRET');
    $allowed = getenv('SIF_UC080_GRANT_ADMIN_ROLES');
    if (!is_string($keyId) || preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $keyId) !== 1
        || !is_string($secret)
        || strlen($secret) < 32 || !is_string($allowed) || trim($allowed) === '') {
        throw SifException::unavailable('Fiscal grant administration not configured');
    }
    // A campus signer must never be able to sign administrative operations.
    if ((is_string($portalKeyId) && hash_equals($keyId, $portalKeyId))
        || (is_string($portalSecret) && hash_equals($secret, $portalSecret))) {
        throw SifException::unavailable('Fiscal document credentials must be separate');
    }
    $roles = array_values(array_filter(array_map(
        static fn(string $v):string=>strtoupper(trim($v)),
        explode(',', $allowed)
    )));
    if (in_array('EXTERNAL_CAMPUS', $roles, true) || $roles === []) {
        throw SifException::unavailable('Fiscal grant administration roles invalid');
    }
    $db = ConnectionFactory::make($config);
    $operator = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(), $keyId, $secret
    ))->authenticate($_SERVER, $body, 'POST', '/api/documents/external-admin.php');
    $phase = 'INPUT';
    try {
        $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    } catch (\JsonException $error) {
        throw SifException::validation('Invalid fiscal administration JSON');
    }
    if (!is_array($data) || !is_string($data['operation'] ?? null)) {
        throw SifException::validation('Invalid fiscal administration operation');
    }
    $administration = new ExternalDocumentGrantAdministrationService(
        $db, new SifAuditEventRepository(), new UuidGenerator(),
        $roles, (string) ($config['env'] ?? '')
    );
    $phase = 'OPERATION';
    $op = $data['operation'];
    if ($op === 'VERIFY_BINDING') {
        $uuid = $administration->verifyBinding($operator, $data);
        JsonResponse::send(['ok'=>true,'identity_binding_id'=>$uuid], 200);
    } elseif ($op === 'REVOKE_BINDING') {
        $revoked = $administration->revokeBinding($operator, (string) ($data['identity_binding_id'] ?? ''));
        JsonResponse::send(['ok'=>true,'revoked'=>$revoked], 200);
    } elseif ($op === 'REVOKE_GRANT') {
        $revoked = $administration->revokeGrant($operator, (string) ($data['uuid_grant'] ?? ''));
        JsonResponse::send(['ok'=>true,'revoked'=>$revoked], 200);
    } elseif ($op === 'ISSUE_GRANT') {
        // The issuer independently checks operator role, live identity
        // binding and the frozen fiscal recipient of the selected invoice.
        $issuer = new ExternalDocumentGrantIssuer(
            $db, new DocumentAccessRepository(), new InvoiceReadRepository(),
            new ExternalDocumentGrantPolicy(), new ExternalDocumentPrincipalResolver(),
            new SifAuditEventRepository(), new UuidGenerator(),
            $roles, (string) ($config['env'] ?? ''), true
        );
        $origin = $data['campus_origin'] ?? null;
        $user = $data['moodle_user_id'] ?? null;
        $binding = $data['identity_binding_id'] ?? null;
        $evidence = $data['evidence_id'] ?? null;
        $id = $data['document_id'] ?? null;
        $ttl = $data['ttl_seconds'] ?? null;
        if (!is_string($origin) || !is_string($user) || !is_string($binding)
            || !is_string($evidence) || !is_int($id) || !is_int($ttl)) {
            throw SifException::validation('Invalid fiscal grant issue input');
        }
        $grant = $issuer->issue($operator, $origin, $user, $binding, $id, $ttl, $evidence);
        JsonResponse::send(['ok'=>true,'grant'=>$grant], 200);
    } else {
        throw SifException::validation('Unknown fiscal grant administration operation');
    }
} catch (\Throwable $error) {
    $code = $error instanceof SifException ? (int) $error->getCode() : 503;
    $status = match ($code) {
        401, 403 => 403,
        409 => 409,
        422 => 422,
        default => 503,
    };
    if ($db instanceof \PDO) {
        try {
            if ($db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
                || $db->inTransaction()) {
                throw SifException::unavailable('Document admin audit not durable');
            }
            $requestId = is_array($operator)
                ? $operator['request_id'] : (new UuidGenerator())->generate();
            (new SifAuditEventRepository())->append($db, [
                'request_id'=>$requestId,'correlation_id'=>$requestId,
                'action'=>'DOCUMENT_GRANT_ADMIN_ATTEMPT',
                'result'=>$status >= 500 ? 'FAILED' : 'DENIED',
                'resource_type'=>'FISCAL_DOCUMENT','resource_id'=>null,
                'source_environment'=>strtoupper((string) ($config['env'] ?? 'UNKNOWN')),
                'source_channel'=>'INTERNAL_API',
                'actor_type'=>$operator === null ? 'UNAUTHENTICATED' : 'INTERNAL_USER',
                'actor_id'=>is_array($operator) ? $operator['actor_id'] : null,
                'actor_role'=>null,
                'reason_code'=>$phase === 'AUTH' ? 'AUTHENTICATION_REJECTED'
                    : ($phase === 'INPUT' ? 'INVALID_JSON' : 'OPERATION_REJECTED'),
            ]);
            if ($db->inTransaction()) throw SifException::unavailable('Document admin audit not committed');
        } catch (\Throwable $auditFailure) {
            $status = 503;
        }
    }
    JsonResponse::send(['ok'=>false,'error'=>'Fiscal grant administration unavailable'], $status);
}
