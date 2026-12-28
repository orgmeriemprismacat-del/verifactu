<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\DocumentDownloadId;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

// Denials and unavailable-document responses are sensitive too. Apply the
// same cache policy before every early return and exception response.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

// Same 128 KiB limit as the authenticated INTRANET document proxy.
// The extra byte makes oversized requests fail before configuration, SQL,
// HMAC replay claims or private document reads. Never hash a truncated body.
$rawBody = file_get_contents('php://input', false, null, 0, 131073);
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}
if (strlen($rawBody) > 131072) {
    JsonResponse::send(['ok' => false, 'error' => 'Document request body too large'], 413);
    return;
}

// UC-080 / DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01:
// Record only denials without a resolved fiscal document in the existing
// transversal journal. Never invent a UUID_FACTURA or trust unsigned headers.
$recordUnresolvedAttempt = static function (
    \PDO $db,
    array $config,
    ?array $trustedActor,
    string $reasonCode
): void {
    $allowedReasons = [
        'AUTHENTICATION_REJECTED',
        'AUTHENTICATION_UNAVAILABLE',
        'INVALID_JSON',
        'INVALID_DOCUMENT_ID',
        'SCOPE_REJECTED',
        'SCOPE_UNAVAILABLE',
        'DOCUMENT_NOT_FOUND',
    ];
    if (!in_array($reasonCode, $allowedReasons, true)) {
        throw SifException::validation('Invalid document audit reason');
    }
    // The existing SifAuditEventRepository relies on PDO exception mode.
    // Avoid falsely reporting durable audit with a silent error or rollback.
    if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
        throw SifException::unavailable('Document request audit requires durable PDO');
    }

    $trustedRequestId = $trustedActor['request_id'] ?? null;
    $requestId = is_string($trustedRequestId)
        && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $trustedRequestId) === 1
        ? $trustedRequestId
        : (new UuidGenerator())->generate();

    $environment = strtolower(trim((string) ($config['env'] ?? '')));
    $sourceEnvironment = [
        'local' => 'LOCAL',
        'development' => 'DEVELOPMENT',
        'test' => 'TEST',
        'preproduction' => 'PREPRODUCTION',
        'production' => 'PRODUCTION',
    ][$environment] ?? 'UNKNOWN';
    // $trustedActor is populated exclusively AFTER a valid HMAC/replay claim.
    $actorId = $trustedActor['actor_id'] ?? null;
    if (!is_string($actorId) || $actorId === '' || strlen($actorId) > 120) {
        $actorId = null;
    }

    (new SifAuditEventRepository())->append($db, [
        'request_id' => $requestId,
        'correlation_id' => $requestId,
        'action' => 'DOCUMENT_DOWNLOAD_ATTEMPT',
        'result' => in_array($reasonCode, ['AUTHENTICATION_UNAVAILABLE', 'SCOPE_UNAVAILABLE'], true)
            ? 'FAILED' : 'DENIED',
        'resource_type' => 'FISCAL_DOCUMENT',
        'resource_id' => null,
        'source_environment' => $sourceEnvironment,
        'source_channel' => 'INTERNAL_API',
        'actor_type' => $trustedActor === null ? 'UNAUTHENTICATED' : 'INTERNAL_USER',
        'actor_id' => $trustedActor === null ? null : $actorId,
        'actor_role' => null,
        'reason_code' => $reasonCode,
    ]);

    if ($db->inTransaction()) {
        throw SifException::unavailable('Document request audit was not committed');
    }
};

$db = null;
$config = [];
$actor = null;
$phase = 'AUTHENTICATION';

try {
    // Only the signed manual route may use the existing DEV workspace account.
    // The candidate selects the credential profile, NOT the authorization.
    $candidate=json_decode($rawBody,true);
    if(is_array($candidate)&&($candidate['manual_workspace']??null)===true)
        $sifSharedDevOwner='MANUAL_WORKSPACE';
    unset($candidate);
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internalApi['document_signed_path'] ?? '/api/documents/download.php')
    );

    $phase = 'JSON';
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $phase = 'DOCUMENT_ID';
    $documentId = DocumentDownloadId::fromJson($payload['document_id'] ?? null);
    $phase = 'SCOPE';

    $expectedInvoice=null;
    $queryConfig = $config['invoice_query'] ?? [];
    if(array_key_exists('manual_workspace',$payload)){
        if(($payload['manual_workspace']??null)!==true
            ||array_diff(array_keys($payload),['document_id','manual_workspace','uuid_factura'])!==[]
            ||!is_string($payload['uuid_factura']??null)
            ||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$payload['uuid_factura']))
            throw SifException::validation('Invalid manual document scope');
        $expectedInvoice=$payload['uuid_factura'];
        $queryConfig['full_read_roles']=\Prisma\Sif\Service\ManualWorkspaceSectionAcl::roles(
            $config,$db,$actor,\Prisma\Sif\Service\ManualWorkspaceSectionAcl::MANUAL);
        $queryConfig['minimal_read_roles']=[];
        // Prove the ID belongs to this exact fiscal invoice before delivery.
        $q=$db->prepare("SELECT UUID_FACTURA FROM factura_documents WHERE ID=? AND TIPUS='PDF' AND ESTAT IN ('READY','ARCHIVED')");
        $q->execute([$documentId]);
        if($q->fetchColumn()!==$expectedInvoice)throw SifException::forbidden('Document does not belong to requested invoice');
    }
    $actor = (new InternalInvoiceScopeResolver(
        (array) ($queryConfig['full_read_roles'] ?? []),
        (array) ($queryConfig['minimal_read_roles'] ?? [])
    ))->resolve($actor);

    $phase = 'DOCUMENT';
    $documentsConfig = $config['documents'] ?? [];
    $service = new InvoiceDocumentAccessService(
        $db,
        new DocumentAccessRepository(),
        new InvoiceReadRepository(),
        new ResolvedDocumentAuthorizationPolicy(),
        new PrivateDocumentStore(
            (string) ($documentsConfig['root'] ?? ''),
            (int) ($documentsConfig['max_bytes'] ?? 20971520)
        ),
        new FiscalDocumentAccessRepository(new UuidGenerator())
    );

    $result = $service->download($actor, $documentId);
    $phase = 'COMPLETED';
    $document = $result['document'];
    $bytes = $result['bytes'];

    $type = strtoupper((string) ($document['type'] ?? ''));
    if($expectedInvoice!==null&&($type!=='PDF'||($document['uuid_factura']??null)!==$expectedInvoice))
        throw SifException::conflict('Manual invoice document identity differs');
    $mime = match ($type) {
        'PDF' => 'application/pdf',
        'XML' => 'application/xml; charset=utf-8',
        'QR' => 'image/png',
        default => 'application/octet-stream',
    };

    $extension = match ($type) {
        'PDF' => 'pdf',
        'XML' => 'xml',
        'QR' => 'png',
        default => strtolower($type !== '' ? $type : 'bin'),
    };

    $number = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($document['num_visible'] ?? 'factura'));
    $filename = trim($number, '-') . '.' . $extension;

    http_response_code(200);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($bytes));
    header('X-SIF-Document-Id: ' . (int) $document['id']);
    header('X-SIF-Document-Type: ' . $type);
    header('X-SIF-Invoice-UUID: ' . (string) $document['uuid_factura']);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $bytes;
} catch (\Throwable $exception) {
    // A known document is audited by InvoiceDocumentAccessService. Failures
    // before a resolved document use sif_audit_event, never fake fiscal rows.
    // GET and oversize-body failures still short-circuit before any SQL.
    $httpCode = (int) $exception->getCode();
    $auditReason = match ($phase) {
        'AUTHENTICATION' => $httpCode >= 500 ? 'AUTHENTICATION_UNAVAILABLE' : 'AUTHENTICATION_REJECTED',
        'JSON' => 'INVALID_JSON',
        'DOCUMENT_ID' => 'INVALID_DOCUMENT_ID',
        'SCOPE' => $httpCode >= 500 ? 'SCOPE_UNAVAILABLE' : 'SCOPE_REJECTED',
        'DOCUMENT' => $httpCode === 404 ? 'DOCUMENT_NOT_FOUND' : null,
        default => null,
    };
    if ($db instanceof \PDO && $auditReason !== null) {
        try {
            $recordUnresolvedAttempt($db, $config, $actor, $auditReason);
        } catch (\Throwable $auditFailure) {
            // No raw exception, actor, header, token or path in diagnostics.
            error_log('UC-080 unresolved document access audit unavailable');
            $exception = SifException::unavailable('Document request audit unavailable');
        }
    }

    // Never return PDO, private filesystem or configuration exception text
    // through the document API. Keep client-safe 4xx reasons for existing
    // callers, but redact every 5xx message without changing its status.
    $code = $exception->getCode();
    $status = is_int($code) && $code >= 400 && $code <= 599 ? $code : 500;
    error_log('SIF_DOCUMENT_DOWNLOAD_FAILURE phase='.$phase.' http='.$status.' type='.get_class($exception)
        .' mysql_errno='.(int)($exception instanceof \PDOException?($exception->errorInfo[1]??0):0));
    if ($status >= 500) {
        JsonResponse::send(['ok' => false, 'error' => 'Document service unavailable'], $status);
    } else {
        JsonResponse::fromThrowable($exception);
    }
}
