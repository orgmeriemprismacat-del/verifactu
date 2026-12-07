<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentAuthorizationPolicyInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

final class InvoiceDocumentAccessService
{
    public function __construct(
        private \PDO $db,
        private DocumentAccessRepository $documents,
        private InvoiceReadRepository $invoices,
        private DocumentAuthorizationPolicyInterface $authorization,
        private PrivateDocumentStore $store,
        private FiscalDocumentAccessRepository $accessLog
    ) {
    }

    public function download(array $actor, int $documentId): array
    {
        if ($documentId <= 0) {
            throw SifException::validation('Invalid document id');
        }

        // InvoiceReadRepository uses multiple SELECTs. Without strict PDO
        // exceptions, a silently failed SELECT could masquerade as a missing
        // invoice or an empty relation set and yield an incorrect decision.
        if ($this->db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::unavailable('Document access requires strict SQL errors');
        }

        // A successful INSERT inside a caller-owned transaction could later
        // be rolled back after bytes have escaped. UC-080 must never report
        // an audited delivery unless its journal is independently durable.
        if ($this->db->inTransaction()) {
            throw SifException::unavailable('Document access audit requires autocommit');
        }

        $document = $this->documents->findById($this->db, $documentId);
        if ($document === null) {
            throw SifException::notFound('Document not found');
        }

        $uuidFactura = (string) $document['UUID_FACTURA'];
        $invoice = $this->invoices->findByUuid($this->db, $uuidFactura);
        $relations = $this->invoices->findRelations($this->db, $uuidFactura);

        if ($invoice === null || !$this->authorization->canDownload($actor, $invoice, $relations, $document)) {
            // UC-078 owns the PDF-only authorization policy; UC-080 owns the
            // audit reason. Distinguish a forbidden delivery format from an
            // invoice-scope denial without changing the generic HTTP 403.
            $type = $document['TIPUS'] ?? null;
            $formatApproved = is_string($type) && strtoupper($type) === 'PDF';
            $this->audit($actor, $document, 'DENIED',
                $formatApproved ? 'INVOICE_SCOPE' : 'DOCUMENT_FORMAT_NOT_APPROVED');
            throw SifException::forbidden('Document access denied');
        }

        $status = strtoupper((string) ($document['ESTAT'] ?? ''));
        // CREATED is persisted metadata, not a published downloadable file.
        // READY is the worker's committed state; ARCHIVED remains readable
        // for immutable historical documents already placed in custody.
        if (!in_array($status, ['READY', 'ARCHIVED'], true)) {
            $this->audit($actor, $document, 'FAILED', 'DOCUMENT_STATUS');
            throw SifException::unavailable('Document is not available');
        }

        $storageRef = trim((string) ($document['STORAGE_REF'] ?? ''));
        $storedPath = $storageRef !== ''
            ? $storageRef
            : (string) $document['PATH_FITXER'];

        try {
            $bytes = $this->store->readVerified(
                $storedPath,
                (string) $document['HASH_FITXER']
            );
        } catch (\Throwable $exception) {
            $reason = match ((int) $exception->getCode()) {
                403 => 'PATH_OUTSIDE_STORAGE',
                409 => 'HASH_MISMATCH',
                default => 'STORAGE_UNAVAILABLE',
            };
            $this->audit($actor, $document, 'FAILED', $reason);
            throw $exception;
        }

        // DEC-UC078-FORMATS: authorization and SHA-256 integrity alone are
        // insufficient when a legacy metadata row is mislabeled as PDF.
        // The PDF producer requires %PDF- and a terminal %%EOF; do not deliver XML,
        // PNG, unfinished revisions or arbitrary bytes with application/pdf even if their stored
        // hash matches. Never rewrite or regenerate immutable custody here.
        if (!str_starts_with($bytes, '%PDF-')
            || preg_match('/%%EOF[ \t\r\n]*\z/', $bytes) !== 1) {
            $this->audit($actor, $document, 'FAILED', 'PDF_SIGNATURE_INVALID');
            throw SifException::conflict('Stored fiscal document is not a PDF');
        }

        $this->audit($actor, $document, 'ALLOWED', 'OK');

        return [
            'ok' => true,
            'document' => [
                'id' => (int) $document['ID'],
                'uuid_factura' => $uuidFactura,
                'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
                'type' => strtoupper((string) $document['TIPUS']),
                'hash' => strtolower((string) $document['HASH_FITXER']),
                'status' => $status,
                'private_storage' => $storageRef !== '',
            ],
            'bytes' => $bytes,
        ];
    }

    private function audit(array $actor, array $document, string $result, string $reason): void
    {
        // Recheck just before the INSERT: even a SELECT may start an implicit
        // transaction on a connection with autocommit disabled.
        if ($this->db->inTransaction()) {
            throw SifException::unavailable('Document access audit requires autocommit');
        }

        $roles = is_array($actor['roles'] ?? null) ? $actor['roles'] : [];
        $scopeRole = trim((string) ($actor['invoice_scope_role'] ?? ''));
        $role = $scopeRole !== ''
            ? $scopeRole
            : ($roles !== [] ? (string) reset($roles) : null);

        $this->accessLog->append($this->db, [
            'document_id' => (int) $document['ID'],
            'uuid_factura' => (string) $document['UUID_FACTURA'],
            'action' => 'DOWNLOAD',
            'result' => $result,
            'token_fingerprint' => $actor['token_fingerprint'] ?? null,
            'actor_type' => $actor['actor_type'] ?? 'INTERNAL_USER',
            'actor_id' => $actor['actor_id'] ?? null,
            'actor_role' => $role,
            'source_channel' => $actor['source_channel'] ?? 'INTERNAL_API',
            'request_id' => $actor['request_id'] ?? 'UNTRACKED',
            'correlation_id' => $actor['correlation_id'] ?? ($actor['request_id'] ?? 'UNTRACKED'),
            'reason_code' => $reason,
        ]);

        // Never hand off bytes if the INSERT silently opened an implicit
        // transaction whose later rollback would erase ALLOWED/DENIED/FAILED.
        if ($this->db->inTransaction()) {
            throw SifException::unavailable('Document access audit was not committed');
        }
    }
}
