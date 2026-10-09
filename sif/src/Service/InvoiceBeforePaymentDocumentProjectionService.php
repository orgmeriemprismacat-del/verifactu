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

        return [
            'document_status' => $documentStatus,
            'download_available' => $downloadAvailable,
            'document_id' => $downloadAvailable ? $documentId : null,
            'job' => $pdfJob,
        ];
    }

    public function assertCurrentDownload(array $jobs, int $documentId): void
    {
        $pdfJob = $this->latestPdfJob($jobs);
        if ($pdfJob === null) {
            return;
        }

        $status = strtoupper((string) ($pdfJob['STATUS'] ?? ''));
        $latestDocumentId = (int) ($pdfJob['FACTURA_DOCUMENT_ID'] ?? 0);

        if ($status !== 'COMPLETED' || $latestDocumentId !== $documentId) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Requested document is not the current completed UC-004 PDF representation'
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
