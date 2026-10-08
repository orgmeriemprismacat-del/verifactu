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
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver;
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

    $writeConfig = $config['invoice_before_payment'] ?? [];
    $actor = (new InternalInvoiceBeforePaymentScopeResolver(
        (array) ($writeConfig['write_roles'] ?? [])
    ))->resolve($actor);

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $uuidFactura = strtolower(trim((string) ($payload['uuid_factura'] ?? '')));
    if (preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
        $uuidFactura
    ) !== 1) {
        throw SifException::validation('Invalid UC-004 invoice UUID');
    }

    $invoiceRepository = new InvoiceReadRepository();
    $invoice = $invoiceRepository->findByUuid($db, $uuidFactura);
    if ($invoice === null) {
        throw SifException::notFound('UC-004 invoice not found');
    }

    if ((int) ($invoice['EMESA_ABANS_COBRAMENT'] ?? 0) !== 1) {
        throw SifException::conflict('Invoice is not an UC-004 invoice-before-payment invoice');
    }

    if ($action === 'status') {
        $documents = $invoiceRepository->findDocumentMetadata($db, $uuidFactura);
        $jobs = $invoiceRepository->findDocumentJobs($db, $uuidFactura);
        $pdfDocument = latestPdfDocument($documents);
        $pdfJob = latestPdfJob($jobs);

        $documentId = 0;
        $downloadAvailable = false;

        if ($pdfJob !== null) {
            $jobStatus = strtoupper((string) ($pdfJob['STATUS'] ?? 'PENDING'));
            $jobDocumentId = (int) ($pdfJob['FACTURA_DOCUMENT_ID'] ?? 0);

            if ($jobStatus === 'COMPLETED' && $jobDocumentId > 0) {
                $jobDocument = documentById($documents, $jobDocumentId);
                $jobDocumentStatus = $jobDocument === null
                    ? ''
                    : strtoupper((string) ($jobDocument['ESTAT'] ?? ''));

                if (in_array($jobDocumentStatus, ['CREATED', 'READY', 'ARCHIVED'], true)) {
                    $documentId = $jobDocumentId;
                    $documentStatus = 'READY';
                    $downloadAvailable = true;
                } else {
                    $documentStatus = 'ERROR';
                }
            } else {
                $documentStatus = $jobStatus;
            }
        } elseif ($pdfDocument !== null) {
            // Compatibility fallback for a pre-job document already under SIF custody.
            $documentStatus = strtoupper((string) ($pdfDocument['ESTAT'] ?? 'READY'));
            $documentId = (int) ($pdfDocument['ID'] ?? 0);
            $downloadAvailable = $documentId > 0
                && in_array($documentStatus, ['CREATED', 'READY', 'ARCHIVED'], true);
        } else {
            $documentStatus = 'NOT_ENQUEUED';
        }

        JsonResponse::send([
            'ok' => true,
            'uuid_factura' => $uuidFactura,
            'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
            'document_status' => $documentStatus,
            'download_available' => $downloadAvailable,
            'document_id' => $downloadAvailable ? $documentId : null,
            'job' => $pdfJob === null ? null : [
                'uuid_job' => (string) ($pdfJob['UUID_JOB'] ?? ''),
                'status' => strtoupper((string) ($pdfJob['STATUS'] ?? '')),
                'attempts' => (int) ($pdfJob['ATTEMPTS'] ?? 0),
                'max_attempts' => (int) ($pdfJob['MAX_ATTEMPTS'] ?? 0),
                'next_attempt_at' => $pdfJob['NEXT_ATTEMPT_AT'] ?? null,
                'finished_at' => $pdfJob['FINISHED_AT'] ?? null,
            ],
        ]);
        return;
    }

    if ($action === 'download') {
        $documentId = (int) ($payload['document_id'] ?? 0);
        if ($documentId <= 0) {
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

        $latestPdfJob = latestPdfJob($invoiceRepository->findDocumentJobs($db, $uuidFactura));
        if ($latestPdfJob !== null) {
            $latestStatus = strtoupper((string) ($latestPdfJob['STATUS'] ?? ''));
            $latestDocumentId = (int) ($latestPdfJob['FACTURA_DOCUMENT_ID'] ?? 0);
            if ($latestStatus !== 'COMPLETED' || $latestDocumentId !== $documentId) {
                throw SifException::conflict(
                    'Requested document is not the current completed UC-004 PDF representation'
                );
            }
        }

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

function latestPdfDocument(array $documents): ?array
{
    $latest = null;
    foreach ($documents as $document) {
        if (!is_array($document) || strtoupper((string) ($document['TIPUS'] ?? '')) !== 'PDF') {
            continue;
        }
        $latest = $document;
    }

    return $latest;
}

function documentById(array $documents, int $documentId): ?array
{
    foreach ($documents as $document) {
        if (is_array($document) && (int) ($document['ID'] ?? 0) === $documentId) {
            return $document;
        }
    }

    return null;
}

function latestPdfJob(array $jobs): ?array
{
    $latest = null;
    foreach ($jobs as $job) {
        if (!is_array($job) || strtoupper((string) ($job['DOCUMENT_TYPE'] ?? '')) !== 'PDF') {
            continue;
        }
        $latest = $job;
    }

    return $latest;
}
