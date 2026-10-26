<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;

/**
 * Append-only document PREVIEW audit gate. No mail, payment or fiscal writer.
 *
 * REQUESTED is durably appended before the private PDF is ever read; an
 * ALLOWED, DENIED or FAILED event follows. On crash a lone REQUESTED remains
 * conservatively ambiguous, never evidence of a successful email or preview.
 *
 * Uses existing fiscal_document_access without changing DDL or other writers.
 */
final class Uc049PreviewAuditService
{
    public function __construct(
        private \PDO $db,
        private DocumentAccessRepository $documents,
        private FiscalDocumentAccessRepository $access,
        private Uc049InvoiceMailInspectionService $inspector,
        private ?\Closure $inspectForTest = null
    ) {
    }

    public function inspect(array $actor, int $documentId): array
    {
        Uc049InvoiceEmailPreflight::assertInternalFullReader($actor);
        // REQUESTED must be committed independently before custody bytes are
        // read; an outer fiscal transaction could otherwise roll it back.
        if ($this->db->inTransaction()) {
            throw SifException::conflict('UC049 preview audit requires autocommit boundary');
        }
        if ($this->db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            // Canonical ConnectionFactory uses ERRMODE_EXCEPTION. A silent
            // failed INSERT cannot be counted as a durable audit event.
            throw SifException::unavailable('UC049 preview audit requires PDO exception mode');
        }
        if ($documentId <= 0 || $documentId > 2147483647) {
            throw SifException::validation('UC049 preview document id is invalid');
        }

        // Only a server-verified HMAC identity may create a document audit.
        // A CLI actor label or HTTP JSON input can never supply these fields.
        $actorId = $actor['actor_id'] ?? null;
        $role = $actor['invoice_scope_role'] ?? null;
        $requestId = $actor['request_id'] ?? null;
        if (($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($actorId) || !is_string($role)
            || !is_string($requestId)
            || preg_match(
                '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',
                $requestId
            ) !== 1
        ) {
            throw SifException::forbidden('UC049 audit requires signed internal actor and request');
        }

        $document = $this->documents->findById($this->db, $documentId);
        if (!is_array($document)) {
            // Invalid or absent IDs are covered by the HMAC request journal;
            // fiscal_document_access cannot insert a non-existent FK.
            throw SifException::notFound('UC049 fiscal PDF not found');
        }

        $invoiceUuid = $document['UUID_FACTURA'] ?? null;
        $storedId = $document['ID'] ?? null;
        if (!is_string($invoiceUuid)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $invoiceUuid) !== 1
            || (!is_string($storedId) && !is_int($storedId))
            || (string) $storedId !== (string) $documentId
        ) {
            throw SifException::conflict('UC049 fiscal document audit identity mismatch');
        }

        // Pin the first document metadata snapshot; the inspector re-reads
        // the document under its own verified custody boundary. If the hash
        // changes between these reads, the PREVIEW must not be marked ALLOWED.
        $rawHash = $document['HASH_FITXER'] ?? null;
        // Keep malformed DB fields auditable: never coerce an array/object
        // outside the REQUESTED/FAILED boundary or leak a PHP warning.
        $expectedHash = is_string($rawHash) ? strtolower(trim($rawHash)) : '';

        $event = [
            'document_id' => $documentId,
            'uuid_factura' => strtolower($invoiceUuid),
            'action' => 'PREVIEW',
            'actor_type' => 'INTERNAL_USER',
            'actor_id' => $actorId,
            'actor_role' => $role,
            'source_channel' => 'INTERNAL_API',
            'request_id' => $requestId,
            'correlation_id' => $requestId,
        ];
        $this->append($event, 'REQUESTED', 'BEFORE_PRIVATE_READ');

        try {
            // Reject invalid persisted SHA-256 before opening private custody bytes.
            // REQUESTED is already durable; the catch appends FAILED without a read.
            if (preg_match('/^[0-9a-f]{64}$/D', $expectedHash) !== 1) {
                throw SifException::conflict('UC049 persisted PDF checksum is invalid');
            }
            $review = $this->inspectForTest !== null
                ? ($this->inspectForTest)($actor, $documentId)
                : $this->inspector->inspect($actor, $documentId);
            if (!is_array($review)
                || ($review['ok'] ?? null) !== true
                || ($review['status'] ?? null) !== 'REVIEW_REQUIRED'
                || ($review['recipient_authorization'] ?? null) !== 'NOT_PROVEN'
                || ($review['send_allowed'] ?? null) !== false
                || ($review['outbox_queued'] ?? null) !== false
                || ($review['document_id'] ?? null) !== $documentId
                || !is_string($review['invoice_uuid'] ?? null)
                || strtolower($review['invoice_uuid']) !== strtolower($invoiceUuid)
                || !is_string($review['document_sha256'] ?? null)
                || !hash_equals($expectedHash, strtolower($review['document_sha256']))
                || ($review['document_integrity_verified'] ?? null) !== true
                || !in_array($review['fiscal_contact_evidence'] ?? null, [
                    'NO_OPERATOR_CONFIRMATION_RECORD',
                    'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
                ], true)
                || !in_array($review['relation_scope'] ?? null, [
                    'SINGLE_ENROLLMENT_UNVERIFIED',
                    'COMPLEX_REVIEW_REQUIRED',
                ], true)
                || ($review['reason'] ?? null) !== match ($review['relation_scope']) {
                    'SINGLE_ENROLLMENT_UNVERIFIED' => 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
                    'COMPLEX_REVIEW_REQUIRED' => 'COMPLEX_FISCAL_RECEIVER_SCOPE',
                }
                || !is_string($review['subject_preview'] ?? null)
                || ($review['subject_preview'] ?? '') === ''
                || strlen($review['subject_preview']) > 180
                || strpbrk($review['subject_preview'], "\r\n\0") !== false
                || !is_string($review['text_preview'] ?? null)
                || ($review['text_preview'] ?? '') === ''
                || strlen($review['text_preview']) > 1000
                || str_contains($review['text_preview'], "\0")
            ) {
                throw SifException::conflict('UC049 preview returned an unauthorized or changed scope');
            }
        } catch (\Throwable $error) {
            $code = $error instanceof SifException ? (int) $error->getCode() : 0;
            $result = $code === 401 || $code === 403 ? 'DENIED' : 'FAILED';
            $reason = match ($code) {
                401, 403 => 'SCOPE_DENIED',
                404 => 'DOCUMENT_NOT_FOUND',
                409 => 'DOCUMENT_CONFLICT',
                422 => 'INVALID_INPUT',
                503 => 'SOURCE_UNAVAILABLE',
                default => 'UNKNOWN_ERROR',
            };
            $this->append($event, $result, $reason);
            throw $error;
        }

        // A successful preview is NOT authorization to send or proof of SMTP.
        // Never reveal the preview if its terminal audit entry did not persist.
        $this->append($event, 'ALLOWED', 'REVIEW_ONLY_NO_SEND');

        return $review;
    }

    private function append(array $event, string $result, string $reason): void
    {
        try {
            $uuid = $this->access->append(
                $this->db,
                $event + ['result' => $result, 'reason_code' => $reason]
            );
            if (!is_string($uuid)
                || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $uuid) !== 1
            ) {
                throw new \RuntimeException('Invalid audit identifier');
            }
        } catch (\Throwable) {
            throw SifException::unavailable('UC049 fiscal preview audit could not be persisted');
        }
    }
}
