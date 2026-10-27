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
$actor = null;
$phase = 'AUTH';
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $keyId = getenv('SIF_UC080_ADMIN_KEY_ID');
    $secret = getenv('SIF_UC080_ADMIN_HMAC_SECRET');
    $allowed = getenv('SIF_UC080_GRANT_ADMIN_ROLES');
    if (!is_string($keyId) || $keyId === '' || !is_string($secret)
        || strlen($secret) < 32 || !is_string($allowed) || trim($allowed) === '') {
        throw SifException::unavailable('Fiscal grant administration not configured');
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
    $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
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
    if ($db instanceof \PDO) {
        try {
            if ($db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
                || $db->inTransaction()) {
                throw SifException::unavailable('Document admin audit not durable');
            }
            $eventId = (new UuidGenerator())->generate();
            (new SifAuditEventRepository())->append($db, [
                'request_id'=>$eventId,'correlation_id'=>$eventId,
                'action'=>'DOCUMENT_GRANT_ADMIN_ATTEMPT',
                'result'=>((int) $error->getCode() >= 500 ? 'FAILED' : 'DENIED'),
                'resource_type'=>'FISCAL_DOCUMENT','resource_id'=>null,
                'source_environment'=>strtoupper((string) ($config['env'] ?? 'UNKNOWN')),
                'source_channel'=>'INTERNAL_API',
                'actor_type'=>$actor === null ? 'UNAUTHENTICATED' : 'INTERNAL_USER',
                'actor_id'=>is_array($actor) ? ($actor['actor_id'] ?? null) : null,
                'actor_role'=>null,
                'reason_code'=>$phase === 'AUTH' ? 'AUTHENTICATION_REJECTED'
                    : ($phase === 'INPUT' ? 'INVALID_JSON' : 'OPERATION_REJECTED'),
            ]);
            if ($db->inTransaction()) throw SifException::unavailable('Document admin audit not committed');
        } catch (\Throwable $auditFailure) {
            $error = SifException::unavailable('Document admin audit unavailable');
        }
    }
    $code = (int) $error->getCode();
    $status = $code === 422 ? 422 : ($code === 403 || $code === 401 ? 403 : 503);
    JsonResponse::send(['ok'=>false,'error'=>'Fiscal grant administration unavailable'], $status);
}
