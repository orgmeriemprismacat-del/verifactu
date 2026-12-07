<?php

namespace Prisma\Sif\Service;

final class InvoiceBeforePaymentDocumentProjectionService
{
    public function project(array $documents, array $jobs): array
    {
        $pdfDocument = $this->latestPdfDocument($documents);
        $pdfJob = $this->latestPdfJob($jobs);

        $documentId = 0;
        $downloadAvailable = false;

        if ($pdfJob !== null) {
            $jobStatus = strtoupper((string) ($pdfJob['STATUS'] ?? 'PENDING'));
            $jobDocumentId = (int) ($pdfJob['FACTURA_DOCUMENT_ID'] ?? 0);

            if ($jobStatus === 'COMPLETED' && $jobDocumentId > 0) {
                $jobDocument = $this->documentById($documents, $jobDocumentId);
                $jobDocumentStatus = $jobDocument === null
                    ? ''
                    : strtoupper((string) ($jobDocument['ESTAT'] ?? ''));

                if ($jobDocument !== null
                    && strtoupper((string) ($jobDocument['TIPUS'] ?? '')) === 'PDF'
                    && in_array($jobDocumentStatus, ['READY', 'ARCHIVED'], true)) {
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
            // CREATED metadata alone never authorizes delivery: READY/ARCHIVED are the
            // only states accepted by InvoiceDocumentAccessService::download().
            $storageStatus = strtoupper((string) ($pdfDocument['ESTAT'] ?? ''));
            $documentId = (int) ($pdfDocument['ID'] ?? 0);
            $downloadAvailable = $documentId > 0
                && in_array($storageStatus, ['READY', 'ARCHIVED'], true);
            // Preserve the actual CREATED/ERROR status when bytes are not yet
            // downloadable, rather than publishing a false READY marker.
            $documentStatus = $downloadAvailable ? 'READY' : $storageStatus;
        } else {
            $documentStatus = 'NOT_ENQUEUED';
        }

        return [
            'document_status' => $documentStatus,
            'download_available' => $downloadAvailable,
            'document_id' => $downloadAvailable ? $documentId : null,
            'job' => $pdfJob,
        ];
    }

    public function assertCurrentDownload(array $documents, array $jobs, int $documentId): void
    {
        // No job is not an authorization bypass: fallback PDFs must be the latest
        // available representation of this invoice, never any older PDF by ID.
        $projection = $this->project($documents, $jobs);
        if ($documentId <= 0
            || ($projection['download_available'] ?? false) !== true
            || (int) ($projection['document_id'] ?? 0) !== $documentId
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Requested document is not the current ready UC-004 PDF representation'
            );
        }
    }

    private function latestPdfDocument(array $documents): ?array
    {
        $latest = null;
        foreach ($documents as $document) {
            if (!is_array($document)
                || strtoupper((string) ($document['TIPUS'] ?? '')) !== 'PDF'
            ) {
                continue;
            }
            $latest = $document;
        }

        return $latest;
    }

    private function documentById(array $documents, int $documentId): ?array
    {
        foreach ($documents as $document) {
            if (is_array($document) && (int) ($document['ID'] ?? 0) === $documentId) {
                return $document;
            }
        }

        return null;
    }

    private function latestPdfJob(array $jobs): ?array
    {
        $latest = null;
        foreach ($jobs as $job) {
            if (!is_array($job)
                || strtoupper((string) ($job['DOCUMENT_TYPE'] ?? '')) !== 'PDF'
            ) {
                continue;
            }
            $latest = $job;
        }

        return $latest;
    }
}
