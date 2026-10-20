<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/**
 * Actual SIF read-only entrypoint: repo lookup -> role -> private bytes -> review.
 * Never writes an outbox, accesses SMTP, or returns the raw PDF to a caller.
 */
final class Uc049InvoiceMailInspectionService
{
    public function __construct(
        private \PDO $db,
        private DocumentAccessRepository $documents,
        private InvoiceReadRepository $invoices,
        private PrivateDocumentStore $store,
        private Uc049InvoiceEmailPreflight $preflight,
        private ?\Closure $frozenReader = null
    ) {
    }

    public function inspect(array $authenticatedResolvedActor, int $documentId, ?string $recipient = null): array
    {
        Uc049InvoiceEmailPreflight::assertInternalFullReader($authenticatedResolvedActor);
        if ($documentId <= 0 || $documentId > 2147483647) {
            throw SifException::validation('UC049 document id is invalid');
        }
        $document = $this->documents->findById($this->db, $documentId);
        if (!is_array($document)) {
            throw SifException::notFound('UC049 document not found');
        }
        $uuid = (string) ($document['UUID_FACTURA'] ?? '');
        $invoice = $this->invoices->findByUuid($this->db, $uuid);
        if (!is_array($invoice)) {
            throw SifException::notFound('UC049 invoice not found');
        }
        // Existing canonical snapshot verifier enforces ALTA hash, frozen
        // fiscal snapshot equivalence and rectification identity before this
        // read-only preview claims an invoice has actually been issued.
        $frozen = $this->frozenReader !== null
            ? ($this->frozenReader)($this->db, $uuid)
            : (new InvoiceDocumentSnapshotRepository())->loadFrozen($this->db, $uuid);
        if (!is_array($frozen)) {
            throw SifException::conflict('UC049 frozen fiscal evidence is unavailable');
        }
        $frozenEmail = $frozen['payload']['billing']['email'] ?? null;
        if (!is_array($frozen['invoice'] ?? null)
            || strtolower((string) ($frozen['invoice']['uuid_factura'] ?? '')) !== strtolower($uuid)
            || (string) ($frozen['invoice']['num_visible'] ?? '') !== (string) ($invoice['NUM_VISIBLE'] ?? '')
            || ($frozen['record']['record_type'] ?? '') !== 'ALTA'
            || preg_match('/^[0-9a-f]{64}$/D', strtolower((string) ($frozen['record']['hash'] ?? ''))) !== 1
            || !is_string($frozenEmail)
            || strtolower(trim($frozenEmail)) !== strtolower(trim((string) ($invoice['BILLING_EMAIL'] ?? '')))
        ) {
            throw SifException::conflict('UC049 frozen fiscal invoice or recipient snapshot is inconsistent');
        }
        $relations = $this->invoices->findRelations($this->db, $uuid);
        if (!is_array($relations)) {
            throw SifException::unavailable('UC049 invoice relations unavailable');
        }
        if (!in_array(strtoupper(trim((string) ($document['ESTAT'] ?? ''))), ['READY', 'ARCHIVED'], true)
            || strtoupper(trim((string) ($document['TIPUS'] ?? ''))) !== 'PDF'
        ) {
            throw SifException::conflict('UC049 document is not a published PDF');
        }
        $storageRef = trim((string) ($document['STORAGE_REF'] ?? ''));
        $path = $storageRef !== '' ? $storageRef : (string) ($document['PATH_FITXER'] ?? '');
        // PrivateDocumentStore fails closed on traversal, symlinks, missing bytes
        // and mismatching hashes. Do not copy a public storage URL into the mail.
        $bytes = $this->store->readVerified($path, (string) ($document['HASH_FITXER'] ?? ''));

        return $this->preflight->inspect(
            $authenticatedResolvedActor, $invoice, $relations, $document, $bytes, $recipient
        );
    }
}
