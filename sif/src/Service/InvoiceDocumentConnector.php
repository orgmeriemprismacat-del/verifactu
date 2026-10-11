<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;

/** The committed invoice is the durable recovery source after a queue outage. */
final class InvoiceDocumentConnector
{
    public static function generatorVersion(): string
    {
        return getenv('SIF_DOCUMENT_GENERATOR_VERSION') ?: 'uc004-fiscal-pdf-v1';
    }

    public function attach(TransactionRunner $transactions, array $invoice): array
    {
        try {
            $job = $transactions->run(function (\PDO $db) use ($invoice): array {
                // A specialized issuer may already have queued its PDF at commit.
                // Replays must not regenerate it merely because config changed.
                $existing = $db->prepare("SELECT GENERATOR_VERSION FROM document_job
                    WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = 'PDF' ORDER BY ID DESC LIMIT 1");
                $existing->execute([$invoice['uuid_factura']]);
                $version = $existing->fetchColumn();
                return (new DocumentJobRepository())->ensurePending(
                    $db, $invoice['uuid_factura'], 'PDF', $version === false ? self::generatorVersion() : $version,
                    'INVOICE-DOC:' . $invoice['uuid_factura']
                );
            });
            $invoice['document_status'] = $job['status'];
            $invoice['document_job'] = [
                'id' => $job['document_job_id'], 'uuid_job' => $job['uuid_job'],
                'type' => $job['document_type'], 'generator_version' => $job['generator_version'],
                'status' => $job['status'], 'reused' => $job['reused'],
            ];
        } catch (\Throwable) {
            // Fiscal commit has already succeeded. Do not report issuance failure.
            $invoice['document_status'] = 'ERROR';
            $invoice['document_error_code'] = 'DOCUMENT_QUEUE_FAILED';
        }
        $invoice['status']['document'] = $invoice['document_status'];
        $invoice['status']['document_type'] = 'PDF';
        return $invoice;
    }

    /** Recover only newly issued fiscal invoices, never imported historical PDFs. */
    public function recoverMissing(\PDO $db, int $limit = 100): int
    {
        $limit = max(1, min(1000, $limit));
        $rows = $db->query(
            "SELECT f.UUID_FACTURA FROM factura f
             WHERE f.ESTAT_FACTURA <> 'HISTORICAL'
               AND EXISTS (SELECT 1 FROM factura_registres r WHERE r.UUID_FACTURA = f.UUID_FACTURA)
               AND NOT EXISTS (SELECT 1 FROM document_job j
                   WHERE j.UUID_FACTURA = f.UUID_FACTURA AND j.DOCUMENT_TYPE = 'PDF')
               AND NOT EXISTS (SELECT 1 FROM factura_documents d
                   WHERE d.UUID_FACTURA = f.UUID_FACTURA AND d.TIPUS = 'PDF'
                     AND d.ESTAT IN ('CREATED', 'READY', 'ARCHIVED'))
             ORDER BY f.ID LIMIT " . $limit
        )->fetchAll(\PDO::FETCH_ASSOC);
        $jobs = new DocumentJobRepository();
        foreach ($rows as $row) {
            $jobs->ensurePending($db, $row['UUID_FACTURA'], 'PDF', self::generatorVersion(),
                'INVOICE-DOC:' . $row['UUID_FACTURA']);
        }
        return count($rows);
    }
}
