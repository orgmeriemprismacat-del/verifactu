<?php
// UC004 transitional DEV only. The AEAT pause must be explicit, not implicit.
try {
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    $uc004Enabled = getenv('SIF_ENV') === 'development'
        && getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED') === '1'
        && getenv('SIF_AEAT_ENABLED') === '0'
        && in_array($_SERVER['HTTP_HOST'] ?? '', ['pay-dev.prisma.cat', 'pay-dev.prisma.cat:443'], true)
        && (in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
} catch (Throwable) {
    $uc004Enabled = false;
}
if (!$uc004Enabled) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    http_response_code(503);
    echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE','code'=>'UC004_TRANSITIONAL_DEV_REQUIRED']);
    return;
}

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentProjectionService;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    // Same physical DEV connections as the UC004 issuer; no new roles or credentials.
    $sifSharedDevOwner='UC004';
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
        (string) (
            $internalApi['invoice_before_payment_document_signed_path']
            ?? '/api/factures/before-payment-document.php'
        )
    );

    $config['invoice_before_payment']['write_roles'] = \Prisma\Sif\Service\ManualWorkspaceSectionAcl::roles(
        $config, $db, $actor, \Prisma\Sif\Service\ManualWorkspaceSectionAcl::UC004
    );
    $writeConfig = $config['invoice_before_payment'] ?? [];
    $actor = (new InternalInvoiceBeforePaymentScopeResolver(
        (array) ($writeConfig['write_roles'] ?? [])
    ))->resolve($actor);

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = is_string($payload['action'] ?? null)
        ? strtolower(trim($payload['action']))
        : '';
    $uuidFactura = is_string($payload['uuid_factura'] ?? null)
        ? strtolower(trim($payload['uuid_factura']))
        : '';
    if ($action !== 'lookup' && preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
        $uuidFactura
    ) !== 1) {
        throw SifException::validation('Invalid UC-004 invoice UUID');
    }

    $invoiceRepository = new InvoiceReadRepository();
    $resultService = new \Prisma\Sif\Service\Uc004IssuedResultStatus();
    $invoice = $action === 'lookup'
        ? $resultService->findByNumber($db, is_string($payload['num_visible'] ?? null) ? trim($payload['num_visible']) : '', (string) $actor['actor_id'])
        : $invoiceRepository->findByUuid($db, $uuidFactura);
    if ($action === 'lookup') $uuidFactura = (string) $invoice['UUID_FACTURA'];
    if ($invoice === null) {
        throw SifException::notFound('UC-004 invoice not found');
    }

    if ((int) ($invoice['EMESA_ABANS_COBRAMENT'] ?? 0) !== 1) {
        throw SifException::conflict('Invoice is not an UC-004 invoice-before-payment invoice');
    }

    if ($action === 'status' || $action === 'lookup') {
        try {
            $projection = (new InvoiceBeforePaymentDocumentProjectionService())->project(
                $invoiceRepository->findDocumentMetadata($db, $uuidFactura),
                $invoiceRepository->findDocumentJobs($db, $uuidFactura)
            );
        } catch (\Throwable $failure) {
            // A document read/permission failure must not mask a committed F1
            // or the independently available mail, payment and link states.
            error_log('SIF_UC004_RESULT_PDF_REVIEW kind='.get_class($failure));
            $projection = ['document_status'=>'REVIEW_REQUIRED','download_available'=>false,'document_id'=>null,'job'=>null];
        }
        $pdfJob = is_array($projection['job'] ?? null) ? $projection['job'] : null;

        JsonResponse::send([
            'ok' => true,
            'uuid_factura' => $uuidFactura,
            'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
            'document_status' => (string) $projection['document_status'],
            'download_available' => (bool) $projection['download_available'],
            'document_id' => $projection['document_id'],
            'job' => $pdfJob === null ? null : [
                'uuid_job' => (string) ($pdfJob['UUID_JOB'] ?? ''),
                'status' => strtoupper((string) ($pdfJob['STATUS'] ?? '')),
                'attempts' => (int) ($pdfJob['ATTEMPTS'] ?? 0),
                'max_attempts' => (int) ($pdfJob['MAX_ATTEMPTS'] ?? 0),
                'next_attempt_at' => $pdfJob['NEXT_ATTEMPT_AT'] ?? null,
                'finished_at' => $pdfJob['FINISHED_AT'] ?? null,
            ],
        ] + $resultService->read($db, $invoice) + ($action === 'lookup' ? $resultService->summary($db, $invoice) : []));
        return;
    }

    if ($action === 'download') {
        $rawDocumentId = $payload['document_id'] ?? null;
        if (!(is_int($rawDocumentId)
            || (is_string($rawDocumentId)
                && preg_match('/^[1-9][0-9]*$/D', $rawDocumentId) === 1))) {
            throw SifException::validation('Invalid UC-004 document id');
        }
        $documentId = filter_var(
            $rawDocumentId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($documentId === false) {
            throw SifException::validation('Invalid UC-004 document id');
        }

        $documentRepository = new DocumentAccessRepository();
        $document = $documentRepository->findById($db, $documentId);
        if ($document === null) {
            throw SifException::notFound('UC-004 document not found');
        }

        if (!hash_equals(
            $uuidFactura,
            strtolower(trim((string) ($document['UUID_FACTURA'] ?? '')))
        )) {
            throw SifException::conflict('Document does not belong to the requested UC-004 invoice');
        }

        if (strtoupper((string) ($document['TIPUS'] ?? '')) !== 'PDF') {
            throw SifException::conflict('UC-004 download only exposes the fiscal PDF');
        }

        (new InvoiceBeforePaymentDocumentProjectionService())->assertCurrentDownload(
            $invoiceRepository->findDocumentMetadata($db, $uuidFactura),
            $invoiceRepository->findDocumentJobs($db, $uuidFactura),
            $documentId
        );

        $actor['invoice_scope'] = [
            'invoices' => [
                $uuidFactura => 'FULL',
            ],
        ];
        $actor['invoice_scope_role'] = 'UC004_WRITE';

        $documentsConfig = $config['documents'] ?? [];
        $service = new InvoiceDocumentAccessService(
            $db,
            $documentRepository,
            $invoiceRepository,
            new ResolvedDocumentAuthorizationPolicy(),
            new PrivateDocumentStore(
                (string) ($documentsConfig['root'] ?? ''),
                (int) ($documentsConfig['max_bytes'] ?? 20971520)
            ),
            new FiscalDocumentAccessRepository(new UuidGenerator())
        );

        $result = $service->download($actor, $documentId);
        $bytes = (string) $result['bytes'];
        $number = preg_replace(
            '/[^A-Za-z0-9._-]+/',
            '-',
            (string) ($result['document']['num_visible'] ?? 'factura')
        );
        $filename = trim((string) $number, '-');
        if ($filename === '') {
            $filename = 'factura-' . $documentId;
        }

        http_response_code(200);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($bytes));
        header('X-SIF-Invoice-UUID: ' . $uuidFactura);
        header('X-SIF-Document-Type: PDF');
        header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
        echo $bytes;
        return;
    }

    throw SifException::validation('Unknown UC-004 document action');
} catch (\Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}
