<?php

declare(strict_types=1);

// UC-049 private read-only preview. It is not an email sender.
// DEV preview is available by default; TEST keeps explicit opt-in, PRE/PROD stay unavailable.
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\Uc049InvoiceEmailPreflight;
use Prisma\Sif\Service\Uc049InvoiceMailInspectionService;
use Prisma\Sif\Service\Uc049FiscalContactEvidenceReader;
use Prisma\Sif\Service\Uc049PreviewRequest;
use Prisma\Sif\Service\Uc049PreviewAuditService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

// Read the private environment before the gate (FTP installations use INI).
// No DB or replay claim is touched here. Configuration failures are sanitized.
try {
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
} catch (\Throwable) {
    JsonResponse::send(['ok' => false, 'status' => 'UNAVAILABLE'], 503);
    return;
}
// DEC-DEV-MAIL-REDIRECT-2026-10-26-01: do not blanket-block DEV previews.
$environment = strtolower(trim((string) getenv('SIF_ENV')));
if ($environment !== 'development'
    && ($environment !== 'test' || getenv('SIF_UC049_PREVIEW_ENABLED') !== '1')
) {
    JsonResponse::send(['ok' => false, 'status' => 'UNAVAILABLE'], 503);
    return;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'status' => 'METHOD_NOT_ALLOWED'], 405);
    return;
}

$contentType = trim((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD', $contentType) !== 1) {
    JsonResponse::send(['ok' => false, 'status' => 'INVALID_MEDIA_TYPE'], 415);
    return;
}

// Reject before HMAC replay journaling or SIF SQL. Never sign a truncated body.
$rawBody = file_get_contents('php://input', false, null, 0, 8193);
if (!is_string($rawBody) || strlen($rawBody) > 8192) {
    JsonResponse::send(['ok' => false, 'status' => 'INVALID_BODY_SIZE'], 413);
    return;
}

try {
    try {
        $payload = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
    } catch (\JsonException $error) {
        throw SifException::validation('UC049 invalid JSON');
    }
    if (!is_array($payload) || array_is_list($payload)) {
        throw SifException::validation('UC049 preview JSON object required');
    }
    $documentId = Uc049PreviewRequest::documentId($payload);

    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    if (strtolower((string) ($config['env'] ?? '')) !== $environment) {
        throw SifException::unavailable('UC049 environment mismatch');
    }
    $queryConfig = $config['invoice_query'] ?? [];
    $fullRoles = $queryConfig['full_read_roles'] ?? [];
    if (!is_array($fullRoles) || $fullRoles === []) {
        throw SifException::forbidden('UC049 full-read role configuration absent');
    }

    $db = ConnectionFactory::make($config);
    $internalApi = $config['internal_api'] ?? [];
    // Exact path is signed; never reuse the general invoice query signature.
    // The existing replay repository may write an HMAC request claim.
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
        '/api/notifications/uc049-preview.php'
    );
    $actor = (new InternalInvoiceScopeResolver($fullRoles))->resolve($actor);

    $documentsConfig = $config['documents'] ?? [];
    $service = new Uc049InvoiceMailInspectionService(
        $db,
        new DocumentAccessRepository(),
        new InvoiceReadRepository(),
        new PrivateDocumentStore(
            (string) ($documentsConfig['root'] ?? ''),
            (int) ($documentsConfig['max_bytes'] ?? 20971520)
        ),
        new Uc049InvoiceEmailPreflight(),
        null,
        new Uc049FiscalContactEvidenceReader()
    );
    // Security replay claim is already persisted by authenticate(). The audit
    // wrapper appends PREVIEW/REQUESTED BEFORE custody access and a terminal
    // outcome afterwards; a failed audit never returns even a summary.
    $review = (new Uc049PreviewAuditService(
        $db,
        new DocumentAccessRepository(),
        new FiscalDocumentAccessRepository(new UuidGenerator()),
        $service
    ))->inspect($actor, $documentId);

    // Deliberately no mailbox, identifier/hash, PDF bytes, path, URL or token.
    // The request has no recipient override and can NEVER queue/send a notice.
    JsonResponse::send([
        'ok' => true,
        'status' => 'REVIEW_REQUIRED',
        'kind' => 'INVOICE_PDF_REVIEW',
        'relation_scope' => $review['relation_scope'],
        'reason' => $review['reason'],
        'subject_preview' => $review['subject_preview'],
        'text_preview' => $review['text_preview'],
        'document_integrity_verified' => true,
        // This is UC069 operator fiscal-profile evidence, NOT email consent.
        'fiscal_contact_evidence' => $review['fiscal_contact_evidence'],
        'recipient_authorization' => 'NOT_PROVEN',
        'send_allowed' => false,
        'outbox_queued' => false,
    ]);
} catch (\Throwable $error) {
    // Do not expose PDO errors, filesystem paths, fiscal payloads, key IDs,
    // addresses or raw exception text to even a signed client.
    $status = $error instanceof SifException ? (int) $error->getCode() : 503;
    if (!in_array($status, [401, 403, 404, 409, 422, 503], true)) {
        $status = 503;
    }
    JsonResponse::send(['ok' => false, 'status' => 'REVIEW_UNAVAILABLE'], $status);
}
