<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\VerifactuQrUrlBuilder;
use Prisma\Sif\Contract\{PdfRendererInterface, QrDecoderVerifierInterface, QrRendererInterface};
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\{
    DocumentJobRepository,
    DocumentRepository,
    IncidentRepository,
    InvoiceReadRepository
};

final class FiscalDocumentWorker
{
    public function __construct(
        private \PDO $db,
        private DocumentJobRepository $jobs,
        private InvoiceReadRepository $invoices,
        private DocumentRepository $documents,
        private PrivateDocumentStore $store,
        private QrRendererInterface $qrRenderer,
        private QrDecoderVerifierInterface $qrVerifier,
        private FiscalInvoiceHtmlBuilder $htmlBuilder,
        private PdfRendererInterface $pdfRenderer,
        private VerifactuQrUrlBuilder $qrUrls,
        private int $baseRetrySeconds = 60,
        private int $maxRetrySeconds = 3600,
        private ?string $environment = null,
        private ?string $issuerNif = null
    ) {
        if ($baseRetrySeconds < 1 || $maxRetrySeconds < $baseRetrySeconds) {
            throw new \InvalidArgumentException('Invalid fiscal document retry configuration.');
        }
    }

    public function runOnce(bool $recoverStale = false): array
    {
        if ($recoverStale) {
            $this->recoverStaleLocks(900);
        }

        $transactions = new TransactionRunner($this->db);
        $job = $transactions->run(
            fn (\PDO $db): ?array => $this->jobs->claimNext($db)
        );

        if ($job === null) {
            return ['ok' => true, 'processed' => false, 'reason' => 'EMPTY'];
        }

        try {
            $result = $this->generate($job);

            $document = $transactions->run(function (\PDO $db) use ($job, $result): array {
                $registered = $this->documents->registerVerifiedDocument(
                    $db,
                    (string) $job['UUID_FACTURA'],
                    (string) $job['DOCUMENT_TYPE'],
                    $result['storage']['path'],
                    $result['bytes'],
                    $result['storage']['hash']
                );
                $this->jobs->complete(
                    $db,
                    $job,
                    (int) $registered['document_id'],
                    (string) $result['storage']['path'],
                    (string) $result['storage']['hash']
                );

                return $registered;
            });

            return [
                'ok' => true,
                'processed' => true,
                'job_id' => (int) $job['ID'],
                'uuid_job' => (string) $job['UUID_JOB'],
                'uuid_factura' => (string) $job['UUID_FACTURA'],
                'document_type' => (string) $job['DOCUMENT_TYPE'],
                'document_id' => (int) $document['document_id'],
                'hash' => (string) $document['hash'],
                'storage_reused' => (bool) ($result['storage']['reused'] ?? false),
                'qr_url_sha256' => hash('sha256', $result['qr_url']),
            ];
        } catch (\Throwable $exception) {
            return $this->fail($job, $exception);
        }
    }

    public function recoverStaleLocks(int $olderThanSeconds): int
    {
        if ($olderThanSeconds < 60) {
            throw new \InvalidArgumentException('Stale document lock threshold must be at least 60 seconds.');
        }
        $lockedBefore = (new \DateTimeImmutable('now'))
            ->modify('-' . $olderThanSeconds . ' seconds')
            ->format('Y-m-d H:i:s.u');

        return (new TransactionRunner($this->db))->run(
            fn (\PDO $db): int => $this->jobs->recoverStale($db, $lockedBefore)
        );
    }

    private function generate(array $job): array
    {
        $uuidFactura = trim((string) ($job['UUID_FACTURA'] ?? ''));
        $type = strtoupper(trim((string) ($job['DOCUMENT_TYPE'] ?? '')));
        $version = trim((string) ($job['GENERATOR_VERSION'] ?? ''));

        if ($uuidFactura === '' || !in_array($type, ['QR', 'PDF'], true)
            || preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $version) !== 1) {
            throw new \RuntimeException('Invalid fiscal document job payload.');
        }

        $invoice = $this->invoices->findByUuid($this->db, $uuidFactura);
        if ($invoice === null) {
            throw new \RuntimeException('Fiscal document invoice no longer exists.');
        }
        $lines = $this->invoices->findLines($this->db, $uuidFactura);
        if ($lines === []) {
            throw new \RuntimeException('Fiscal document invoice has no persisted lines.');
        }

        $environment = $this->environment ?? (string) (getenv('SIF_ENV') ?: 'DEVELOPMENT');
        $issuerNif = strtoupper(trim((string) (
            $this->issuerNif ?? (getenv('SIF_ISSUER_NIF') ?: '')
        )));
        $qrUrl = $this->qrUrls->build(
            $environment,
            $issuerNif,
            (string) $invoice['NUM_VISIBLE'],
            (string) $invoice['DATA_EMISSIO'],
            $invoice['TOTAL']
        );

        $qrPng = $this->qrRenderer->renderPng($qrUrl);
        $this->qrVerifier->assertDecodesTo($qrPng, $qrUrl);

        if ($type === 'QR') {
            $bytes = $qrPng;
            $relativePath = $uuidFactura . '/qr/' . $version . '.png';
        } else {
            $html = $this->htmlBuilder->build($invoice, $lines, $qrPng);
            $bytes = $this->pdfRenderer->render($html);
            $relativePath = $uuidFactura . '/pdf/' . $version . '.pdf';
        }

        $storage = $this->store->writeVerified($relativePath, $bytes);

        return [
            'bytes' => $bytes,
            'storage' => $storage,
            'qr_url' => $qrUrl,
        ];
    }

    private function fail(array $job, \Throwable $exception): array
    {
        $attempt = max(1, (int) ($job['ATTEMPTS'] ?? 1));
        $delay = min($this->maxRetrySeconds, $this->baseRetrySeconds * (2 ** max(0, $attempt - 1)));
        $next = (new \DateTimeImmutable('now'))
            ->modify('+' . $delay . ' seconds')
            ->format('Y-m-d H:i:s');

        $transactions = new TransactionRunner($this->db);
        $status = $transactions->run(
            fn (\PDO $db): string => $this->jobs->fail(
                $db,
                $job,
                $exception->getMessage(),
                $next
            )
        );

        $incident = null;
        if ($status === 'DEAD_LETTER') {
            $incident = $transactions->run(function (\PDO $db) use ($job, $exception): array {
                return (new IncidentRepository())->openDetailed($db, [
                    'uuid_factura' => (string) $job['UUID_FACTURA'],
                    'resource_type' => 'DOCUMENT_JOB',
                    'resource_id' => (string) $job['ID'],
                    'source_type' => 'DOCUMENT_WORKER',
                    'source_id' => (string) $job['UUID_JOB'],
                    'type' => 'DOCUMENT_DEAD_LETTER',
                    'message' => 'Document job ' . $job['ID'] . ': ' . $exception->getMessage(),
                    'severity' => 'HIGH',
                    'correlation_id' => (string) $job['CORRELATION_ID'],
                    'idempotency_key' => 'DOCUMENT_DEAD_LETTER|JOB:' . $job['ID'],
                    'reason_code' => 'DOCUMENT_GENERATION_FAILED',
                ]);
            });
        }

        return [
            'ok' => false,
            'processed' => true,
            'job_id' => (int) $job['ID'],
            'uuid_job' => (string) $job['UUID_JOB'],
            'uuid_factura' => (string) $job['UUID_FACTURA'],
            'document_type' => (string) $job['DOCUMENT_TYPE'],
            'attempts' => $attempt,
            'status' => $status,
            'next_attempt_at' => $status === 'RETRY' ? $next : null,
            'incident_id' => is_array($incident) ? $incident['incident_id'] : null,
            'error' => $exception->getMessage(),
        ];
    }
}
