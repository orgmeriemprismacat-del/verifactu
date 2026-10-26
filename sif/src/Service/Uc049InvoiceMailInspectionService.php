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
        private ?\Closure $frozenReader = null,
        private ?Uc049FiscalContactEvidenceReader $contactEvidenceReader = null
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
        $documentUuid = $document['UUID_FACTURA'] ?? null;
        $rowDocumentId = $document['ID'] ?? null;
        if (!is_string($documentUuid)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $documentUuid) !== 1
            || (!is_string($rowDocumentId) && !is_int($rowDocumentId))
            || (string) $rowDocumentId !== (string) $documentId
        ) {
            throw SifException::conflict('UC049 document identity is inconsistent');
        }
        $uuid = strtolower($documentUuid);
        $invoice = $this->invoices->findByUuid($this->db, $uuid);
        if (!is_array($invoice)) {
            throw SifException::notFound('UC049 invoice not found');
        }
        $invoiceUuid = $invoice['UUID_FACTURA'] ?? null;
        if (!is_string($invoiceUuid) || strtolower($invoiceUuid) !== $uuid) {
            throw SifException::conflict('UC049 invoice and document identity differ');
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
        $frozenInvoice = $frozen['invoice'] ?? null;
        $frozenRecord = $frozen['record'] ?? null;
        $frozenUuid = is_array($frozenInvoice) ? ($frozenInvoice['uuid_factura'] ?? null) : null;
        $frozenNumber = is_array($frozenInvoice) ? ($frozenInvoice['num_visible'] ?? null) : null;
        $frozenHash = is_array($frozenRecord) ? ($frozenRecord['hash'] ?? null) : null;
        $invoiceNumber = $invoice['NUM_VISIBLE'] ?? null;
        $invoiceEmail = $invoice['BILLING_EMAIL'] ?? null;
        if (!is_string($frozenUuid) || strtolower($frozenUuid) !== $uuid
            || !is_string($frozenNumber) || !is_string($invoiceNumber)
            || $frozenNumber !== $invoiceNumber
            || !is_array($frozenRecord) || ($frozenRecord['record_type'] ?? null) !== 'ALTA'
            || !is_string($frozenHash)
            || preg_match('/^[0-9a-f]{64}$/D', strtolower($frozenHash)) !== 1
            || !is_string($frozenEmail) || !is_string($invoiceEmail)
            || strtolower(trim($frozenEmail)) !== strtolower(trim($invoiceEmail))
        ) {
            throw SifException::conflict('UC049 frozen fiscal invoice or recipient snapshot is inconsistent');
        }
        $relations = $this->invoices->findRelations($this->db, $uuid);
        if (!is_array($relations)) {
            throw SifException::unavailable('UC049 invoice relations unavailable');
        }
        // Reject invalid sender metadata before opening immutable private PDF bytes.
        // The preflight repeats these checks after a verified read; neither
        // precheck grants mailbox authorization or permission to send email.
        $invoiceStatus = $invoice['ESTAT_FACTURA'] ?? null;
        if (!is_string($invoiceStatus) || strtoupper(trim($invoiceStatus)) !== 'ISSUED') {
            throw SifException::conflict('UC049 cannot preview a non-issued invoice');
        }
        $visibleNumber = $invoice['NUM_VISIBLE'] ?? null;
        if (!is_string($visibleNumber)
            || preg_match('~^[A-Za-z0-9._/-]{1,40}$~D', trim($visibleNumber)) !== 1
        ) {
            throw SifException::conflict('UC049 invoice number is not safe for preview');
        }
        $billingEmailRaw = $invoice['BILLING_EMAIL'] ?? null;
        $billingEmail = is_string($billingEmailRaw) ? strtolower(trim($billingEmailRaw)) : '';
        if (!filter_var($billingEmail, FILTER_VALIDATE_EMAIL)
            || strpbrk($billingEmail, "\r\n") !== false
            || strlen($billingEmail) > 180
        ) {
            throw SifException::conflict('UC049 frozen billing mailbox is invalid');
        }
        if ($recipient !== null) {
            $candidate = strtolower(trim($recipient));
            if (!filter_var($candidate, FILTER_VALIDATE_EMAIL)
                || strpbrk($candidate, "\r\n") !== false
                || !hash_equals($billingEmail, $candidate)
            ) {
                throw SifException::forbidden('UC049 recipient differs from frozen billing mailbox');
            }
        }
        $documentHash = $document['HASH_FITXER'] ?? null;
        if (!is_string($documentHash)
            || preg_match('/^[0-9a-f]{64}$/D', strtolower(trim($documentHash))) !== 1
        ) {
            throw SifException::conflict('UC049 persisted PDF SHA-256 is invalid');
        }
        $documentStatus = $document['ESTAT'] ?? null;
        $documentType = $document['TIPUS'] ?? null;
        if (!is_string($documentStatus)
            || !in_array(strtoupper(trim($documentStatus)), ['READY', 'ARCHIVED'], true)
            || !is_string($documentType) || strtoupper(trim($documentType)) !== 'PDF'
        ) {
            throw SifException::conflict('UC049 document is not a published PDF');
        }
        $storageRefRaw = $document['STORAGE_REF'] ?? null;
        $legacyPath = $document['PATH_FITXER'] ?? null;
        if ($storageRefRaw !== null && !is_string($storageRefRaw)) {
            throw SifException::conflict('UC049 document storage reference is invalid');
        }
        $storageRef = trim($storageRefRaw ?? '');
        $path = $storageRef !== '' ? $storageRef : $legacyPath;
        if (!is_string($path) || trim($path) === '') {
            throw SifException::conflict('UC049 document storage path is invalid');
        }
        // When the fiscal contact reader is wired, pin *all* issuer-facing
        // recipient identity fields to the immutable ALTA, not just the email.
        // Invoice rows can be edited independently of frozen fiscal records;
        // such a divergence must be rejected before custody bytes are opened.
        // The private QA CLI without the reader preserves its review-only
        // compatibility path; it never enables delivery.
        $frozenBilling = $frozen['payload']['billing'] ?? null;
        if ($this->contactEvidenceReader !== null) {
            $currentFiscalName = $invoice['BILLING_NOM_RAO'] ?? null;
            $currentFiscalNif = $invoice['BILLING_NIF_CIF'] ?? null;
            $frozenFiscalName = is_array($frozenBilling) ? ($frozenBilling['name'] ?? null) : null;
            $frozenFiscalNif = is_array($frozenBilling) ? ($frozenBilling['nif'] ?? null) : null;
            if (!is_string($currentFiscalName) || trim($currentFiscalName) === ''
                || !is_string($currentFiscalNif) || trim($currentFiscalNif) === ''
                || !is_string($frozenFiscalName) || trim($frozenFiscalName) === ''
                || !is_string($frozenFiscalNif) || trim($frozenFiscalNif) === ''
                || !hash_equals(trim($frozenFiscalName), trim($currentFiscalName))
                || !hash_equals(
                    strtoupper(trim($frozenFiscalNif)),
                    strtoupper(trim($currentFiscalNif))
                )
            ) {
                throw SifException::conflict('UC049 current fiscal receiver differs from immutable ALTA');
            }
        }
        // An operator-confirmed UC069 fiscal snapshot is useful evidence,
        // but even a perfect match is NOT proof of mailbox ownership or a
        // license to attach/transmit a fiscal PDF. Absence is not approval.
        $contact = $this->contactEvidenceReader !== null
            ? $this->contactEvidenceReader->inspect(
                $this->db, $uuid, $billingEmail, $frozenBilling
            )
            : [
                'state' => 'NOT_EVALUATED',
                'mailbox_authorization' => 'NOT_PROVEN',
                'send_allowed' => false,
            ];
        if (!is_array($contact)
            || !in_array($contact['state'] ?? null, [
                'NOT_EVALUATED',
                'NO_OPERATOR_CONFIRMATION_RECORD',
                'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            ], true)
            || ($contact['mailbox_authorization'] ?? null) !== 'NOT_PROVEN'
            || ($contact['send_allowed'] ?? null) !== false
        ) {
            throw SifException::conflict('UC049 contact evidence must not authorize email delivery');
        }
        // PrivateDocumentStore fails closed on traversal, symlinks, missing bytes
        // and mismatching hashes. Do not copy a public storage URL into the mail.
        $bytes = $this->store->readVerified($path, $documentHash);

        $review = $this->preflight->inspect(
            $authenticatedResolvedActor, $invoice, $relations, $document, $bytes, $recipient
        );
        $review['fiscal_contact_evidence'] = $contact['state'];

        return $review;
    }
}
