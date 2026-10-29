<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/**
 * Reconcile old issued SIF invoices that lost the PDF outbox entry.
 * This service never issues invoices, touches the fiscal chain or changes a
 * completed PDF. Only immutable ALTA records are eligible for backfill.
 */
final class InvoicePdfJobRecoveryService
{
    public function __construct(
        private \PDO $db,
        private TransactionRunner $transactions,
        private DocumentJobRepository $jobs,
        private InvoiceDocumentSnapshotRepository $snapshots,
        private string $generatorVersion
    ) {
        $this->generatorVersion = trim($this->generatorVersion);
        if ($this->generatorVersion === '' || strlen($this->generatorVersion) > 80) {
            throw new \RuntimeException('PDF generator version is not configured');
        }
    }

    public function run(int $limit = 100, bool $apply = false): array
    {
        $limit = max(1, min(500, $limit));
        $rows = $this->db->query(
            "SELECT f.UUID_FACTURA
             FROM factura f
             WHERE f.ESTAT_FACTURA <> 'HISTORICAL'
               AND f.ESTAT_AEAT <> 'NO_VERIFACTU'
               AND UPPER(f.SOURCE_CHANNEL) NOT IN ('MIGRACIO', 'MIGRATION')
               AND EXISTS (
                   SELECT 1 FROM factura_registres fr
                   WHERE fr.UUID_FACTURA = f.UUID_FACTURA AND fr.TIPUS_REGISTRE = 'ALTA'
               )
               AND NOT EXISTS (
                   SELECT 1 FROM document_job j
                   WHERE j.UUID_FACTURA = f.UUID_FACTURA AND j.DOCUMENT_TYPE = 'PDF'
               )
               AND NOT EXISTS (
                   SELECT 1 FROM factura_documents d
                   WHERE d.UUID_FACTURA = f.UUID_FACTURA
                     AND d.TIPUS = 'PDF' AND d.ESTAT = 'READY'
               )
             ORDER BY f.DATA_EMISSIO ASC, f.UUID_FACTURA ASC
             LIMIT " . $limit
        )->fetchAll(\PDO::FETCH_COLUMN);

        $report = [
            'ok' => true,
            'mode' => $apply ? 'APPLY' : 'DRY_RUN',
            'candidates' => count($rows),
            'enqueued' => 0,
            'already_reconciled' => 0,
            'failed' => 0,
            'failures' => [],
        ];

        if (!$apply) {
            return $report;
        }

        foreach ($rows as $uuid) {
            $uuid = (string) $uuid;
            try {
                $result = $this->transactions->run(function (\PDO $db) use ($uuid): ?array {
                    // Lock the fiscal invoice and repeat the original eligibility
                    // predicates. A row could have been marked historical,
                    // non-VERI*FACTU or migration-only since the preview.
                    // Never enqueue a PDF for an ineligible invoice.
                    // Other workers may also have recovered it.
                    $lock = $db->prepare(
                        "SELECT UUID_FACTURA
                         FROM factura
                         WHERE UUID_FACTURA = ?
                           AND ESTAT_FACTURA <> 'HISTORICAL'
                           AND ESTAT_AEAT <> 'NO_VERIFACTU'
                           AND UPPER(SOURCE_CHANNEL) NOT IN ('MIGRACIO', 'MIGRATION')
                         FOR UPDATE"
                    );
                    $lock->execute([$uuid]);
                    if (!$lock->fetchColumn()) {
                        return null;
                    }

                    $guard = $db->prepare(
                        "SELECT (
                            EXISTS(SELECT 1 FROM document_job
                                WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = 'PDF')
                            OR EXISTS(SELECT 1 FROM factura_documents
                                WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT = 'READY')
                        ) AS already_present"
                    );
                    $guard->execute([$uuid, $uuid]);
                    if ((int) $guard->fetchColumn() === 1) {
                        return null;
                    }

                    // Do not manufacture a PDF from a missing/corrupt
                    // fiscal record. The underlying snapshot is frozen.
                    $this->snapshots->loadFrozen($db, $uuid);

                    return $this->jobs->ensurePending(
                        $db,
                        $uuid,
                        'PDF',
                        $this->generatorVersion,
                        'INVOICE-PDF:' . hash('sha256', strtolower($uuid))
                    );
                });

                if ($result === null || ($result['reused'] ?? false)) {
                    ++$report['already_reconciled'];
                } else {
                    ++$report['enqueued'];
                }
            } catch (\Throwable $error) {
                $report['ok'] = false;
                ++$report['failed'];
                $report['failures'][] = [
                    'uuid_factura' => $uuid,
                    'error_code' => 'PDF_RECOVERY_FAILED',
                ];
            }
        }

        return $report;
    }
}
