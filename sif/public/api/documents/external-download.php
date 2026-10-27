<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\ExternalDocumentGrantRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\ExternalDocumentAccessService;
use Prisma\Sif\Service\ExternalDocumentGrantPolicy;
use Prisma\Sif\Service\ExternalDocumentPrincipalResolver;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

// Read private PAY feature flags before evaluating the OFF gate. Errors
// remain generic and do not initialize configuration, SQL or authentication.
try {
    @require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
} catch (\Throwable $error) {
    JsonResponse::send(['ok' => false, 'error' => 'Document access unavailable'], 503);
    return;
}

// This endpoint never accepts a browser session, a public bearer alone, a
// WEB username, or a staff FULL role. It is server-to-server only and OFF
// until UC102/126 binding and portal transport pass the acceptance gate.
if (getenv('SIF_UC080_EXTERNAL_ENABLED') !== '1') {
    JsonResponse::send(['ok' => false, 'error' => 'Document access unavailable'], 503);
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
$body = file_get_contents('php://input', false, null, 0, 131073);
if (!is_string($body) || strlen($body) > 131072) {
    JsonResponse::send(['ok' => false, 'error' => 'Document request invalid'], 413);
    return;
}
$db = null;
$actor = null;
$phase = 'AUTH';
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $expectedOrigin = getenv('SIF_UC080_CAMPUS_ORIGIN');
    $keyId = getenv('SIF_UC080_PORTAL_KEY_ID');
    $secret = getenv('SIF_UC080_PORTAL_HMAC_SECRET');
    $adminKeyId = getenv('SIF_UC080_ADMIN_KEY_ID');
    $adminSecret = getenv('SIF_UC080_ADMIN_HMAC_SECRET');
    if (!is_string($expectedOrigin) || $expectedOrigin === ''
        || !is_string($keyId) || preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $keyId) !== 1
        || !is_string($secret) || strlen($secret) < 32) {
        throw SifException::unavailable('UC080 external channel is not configured');
    }
    if ((is_string($adminKeyId) && hash_equals($keyId, $adminKeyId))
        || (is_string($adminSecret) && hash_equals($secret, $adminSecret))) {
        throw SifException::unavailable('Fiscal document credentials must be separate');
    }
    $db = ConnectionFactory::make($config);
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(), $keyId, $secret
    ))->authenticate($_SERVER, $body, 'POST', '/api/documents/external-download.php');
    if (($actor['roles'] ?? null) !== ['EXTERNAL_CAMPUS']) {
        throw SifException::forbidden('UC080 portal role denied');
    }
    $actorId = $actor['actor_id'] ?? null;
    if (!is_string($actorId) || preg_match('/^[1-9][0-9]{0,18}$/D', $actorId) !== 1) {
        throw SifException::forbidden('UC080 portal principal denied');
    }
    $phase = 'INPUT';
    try {
        $params = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    } catch (\JsonException $error) {
        throw SifException::validation('Invalid external document JSON');
    }
    if (!is_array($params) || array_keys($params) !== ['document_id', 'token', 'campus_origin']) {
        throw SifException::validation('Invalid external document request');
    }
    $id = $params['document_id'];
    $token = $params['token'];
    $origin = $params['campus_origin'];
    if (!is_int($id) || $id < 1 || $id > 2147483647
        || !is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1
        || !is_string($origin) || !hash_equals($expectedOrigin, $origin)) {
        throw SifException::forbidden('External document request denied');
    }

    $phase = 'PRE_DOCUMENT';
    $documentsConfig = $config['documents'] ?? [];
    $service = new InvoiceDocumentAccessService(
        $db, new DocumentAccessRepository(), new InvoiceReadRepository(),
        new ResolvedDocumentAuthorizationPolicy(),
        new PrivateDocumentStore(
            (string) ($documentsConfig['root'] ?? ''),
            (int) ($documentsConfig['max_bytes'] ?? 20971520)
        ),
        new FiscalDocumentAccessRepository(new UuidGenerator())
    );
    $phase = 'SERVICE';
    $result = (new ExternalDocumentAccessService(
        $db, new ExternalDocumentGrantRepository(),
        new ExternalDocumentGrantPolicy(), new ExternalDocumentPrincipalResolver(),
        $service, new SifAuditEventRepository(), new UuidGenerator(),
        (string) ($config['env'] ?? '')
    ))->download($origin, $actorId, $token, $id);
    $bytes = $result['bytes'] ?? null;
    $document = $result['document'] ?? [];
    if (!is_string($bytes) || $bytes === ''
        || ($document['type'] ?? null) !== 'PDF'
        || ($document['id'] ?? null) !== $id
        || !str_starts_with($bytes, '%PDF-')
        || preg_match('/%%EOF[ \t\r\n]*\z/', $bytes) !== 1) {
        throw SifException::unavailable('Invalid fiscal PDF');
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($bytes));
    header('X-SIF-Document-Type: PDF');
    header('X-SIF-Document-Id: ' . $id);
    header('Content-Disposition: attachment; filename="factura-' . $id . '.pdf"');
    echo $bytes;
} catch (\Throwable $error) {
    $code = $error instanceof SifException ? (int) $error->getCode() : 503;
    $status = match ($code) {
        409 => 409,
        422 => 422,
        401, 403, 404 => 403,
        default => 503,
    };
    // DEC-UC080: failures before resolving an invoice must never be
    // assigned to an invented UUID_FACTURA. Preserve a trusted authenticated
    // request ID; otherwise generate one server-side for the existing journal.
    if ($db instanceof \PDO && in_array($phase, ['AUTH','INPUT','PRE_DOCUMENT'], true)) {
        try {
            if ($db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
                || $db->inTransaction()) {
                throw SifException::unavailable('External audit not durable');
            }
            $requestId = is_array($actor)
                ? $actor['request_id'] : (new UuidGenerator())->generate();
            $event = [
                'request_id'=>$requestId, 'correlation_id'=>$requestId,
                'action'=>'DOCUMENT_DOWNLOAD_ATTEMPT',
                'result'=>$status >= 500 ? 'FAILED' : 'DENIED',
                'resource_type'=>'FISCAL_DOCUMENT', 'resource_id'=>null,
                'source_environment'=>strtoupper((string) ($config['env'] ?? 'UNKNOWN')),
                'source_channel'=>'EXTERNAL_PORTAL',
                'actor_type'=>$actor === null ? 'UNAUTHENTICATED' : 'EXTERNAL_USER',
                'actor_id'=>is_array($actor) ? $actor['actor_id'] : null,
                'actor_role'=>null,
                'reason_code'=>$phase === 'AUTH' ? 'AUTHENTICATION_REJECTED'
                    : ($phase === 'INPUT' ? 'INVALID_DOCUMENT_ID' : 'DOCUMENT_UNAVAILABLE'),
            ];
            (new SifAuditEventRepository())->append($db, $event);
            if ($db->inTransaction()) throw SifException::unavailable('External audit not committed');
        } catch (\Throwable $auditError) {
            $status = 503;
        }
    }
    // The client cannot tell whether the token, subject, invoice or
    // representation caused a rejection. Do not expose SQL or tax details.
    JsonResponse::send(['ok' => false, 'error' => 'Fiscal document unavailable'], $status);
}
