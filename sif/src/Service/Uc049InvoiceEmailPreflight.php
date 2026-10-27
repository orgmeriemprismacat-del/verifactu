<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-049: conservative, read-only review of an existing fiscal PDF email.
 *
 * This is NOT a recipient-authorization decision and never queues/sends mail.
 * Billing email and document-download permission do not prove that the
 * mailbox holder may receive a fiscal PDF (especially for GRUP/enterprise).
 */
final class Uc049InvoiceEmailPreflight
{
    public static function assertInternalFullReader(array $actor): void
    {
        $actorId = $actor['actor_id'] ?? null;
        $roles = $actor['roles'] ?? null;
        $scope = $actor['invoice_scope'] ?? null;
        $scopeRole = $actor['invoice_scope_role'] ?? null;
        // InternalApiAuthenticator accepts signed UTF-8 actor identities up
        // to 120 characters. Match that boundary, but reject control/format
        // characters that could corrupt audit trails or log presentation.
        $actorLength = is_string($actorId) && preg_match('//u', $actorId) === 1
            ? preg_match_all('/./us', $actorId)
            : false;
        if (!is_int($actorLength) || $actorLength < 1 || $actorLength > 120
            || preg_match('/[\\p{C}<>]/u', $actorId) === 1
            || !is_array($roles) || !is_array($scope)
            || ($actor['invoice_scope_source'] ?? null) !== 'INTERNAL_ROLE'
            || ($scope['all'] ?? null) !== true
            || ($scope['projection'] ?? null) !== 'FULL'
            || !is_string($scopeRole) || $scopeRole === ''
            || !in_array($scopeRole, $roles, true)
        ) {
            throw SifException::forbidden('UC049 fiscal document preview requires resolved internal full-read actor');
        }
    }

    /**
     * @param array<string,mixed> $invoice Frozen, persisted invoice row.
     * @param list<array<string,mixed>> $relations Direct SIF fact_rels, not caller HTML.
     * @param array<string,mixed> $document Persisted factura_documents row.
     * @param string $bytes Bytes already read+hash-checked with PrivateDocumentStore.
     * @return array<string,mixed> Sanitized preview, deliberately not sendable.
     */
    public function inspect(
        array $actor,
        array $invoice,
        array $relations,
        array $document,
        string $bytes,
        ?string $requestedRecipient = null
    ): array {
        self::assertInternalFullReader($actor);
        $uuidRaw = $invoice['UUID_FACTURA'] ?? null;
        $uuid = is_string($uuidRaw) ? strtolower(trim($uuidRaw)) : '';
        $documentUuid = $document['UUID_FACTURA'] ?? null;
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1
            || !is_string($documentUuid) || strtolower(trim($documentUuid)) !== $uuid
        ) {
            throw SifException::conflict('UC049 document does not belong to a valid frozen invoice');
        }
        $statusRaw = $invoice['ESTAT_FACTURA'] ?? null;
        $invoiceStatus = is_string($statusRaw) ? strtoupper(trim($statusRaw)) : '';
        if ($invoiceStatus !== 'ISSUED') {
            throw SifException::conflict('UC049 cannot claim an invoice is issued from this status');
        }
        $numberRaw = $invoice['NUM_VISIBLE'] ?? null;
        $number = is_string($numberRaw) ? trim($numberRaw) : '';
        if (preg_match('~^[A-Za-z0-9._/-]{1,40}$~D', $number) !== 1) {
            throw SifException::conflict('UC049 invoice number is not safe for a mail subject');
        }
        $id = $document['ID'] ?? null;
        if ((!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
            || (int) $id > 2147483647
        ) {
            throw SifException::validation('UC049 document id is invalid');
        }
        $documentType = $document['TIPUS'] ?? null;
        $documentStatus = $document['ESTAT'] ?? null;
        if (!is_string($documentType) || strtoupper(trim($documentType)) !== 'PDF'
            || !is_string($documentStatus)
            || !in_array(strtoupper(trim($documentStatus)), ['READY', 'ARCHIVED'], true)
        ) {
            throw SifException::conflict('UC049 fiscal PDF is not available');
        }
        $hashRaw = $document['HASH_FITXER'] ?? null;
        $hash = is_string($hashRaw) ? strtolower(trim($hashRaw)) : '';
        if (preg_match('/^[0-9a-f]{64}$/D', $hash) !== 1
            || strlen($bytes) < 10
            || !str_starts_with($bytes, '%PDF-')
            || !str_contains(substr($bytes, -1024), '%%EOF')
            || !hash_equals($hash, hash('sha256', $bytes))
        ) {
            throw SifException::conflict('UC049 PDF bytes or checksum are not valid');
        }
        $emailRaw = $invoice['BILLING_EMAIL'] ?? null;
        $email = is_string($emailRaw) ? strtolower(trim($emailRaw)) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpbrk($email, "\r\n") !== false
            || strlen($email) > 180
        ) {
            throw SifException::conflict('UC049 billing email is missing or not usable');
        }
        if ($requestedRecipient !== null) {
            $target = strtolower(trim($requestedRecipient));
            if (!filter_var($target, FILTER_VALIDATE_EMAIL)
                || strpbrk($target, "\r\n") !== false
                || !hash_equals($email, $target)
            ) {
                throw SifException::forbidden('UC049 requested mailbox is not the frozen billing email');
            }
        }

        $complex = $relations === [];
        $allowedSources = ['INSCRIPCIO', 'CURS', 'COURSE'];
        if (count($relations) !== 1) {
            $complex = true;
        }
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                $complex = true;
                continue;
            }
            $relationUuid = $relation['UUID_FACTURA'] ?? null;
            $relationSource = $relation['SOURCE_TYPE'] ?? null;
            $visible = $relation['VISIBLE_ALUMNE'] ?? null;
            if (!is_string($relationUuid) || strtolower(trim($relationUuid)) !== $uuid
                || !is_string($relationSource)
                || !in_array(strtoupper(trim($relationSource)), $allowedSources, true)
                || ($visible !== '1' && $visible !== 1)
            ) {
                $complex = true;
            }
        }
        // Technical integrity is proven only for this instant. It is NOT a
        // durable eligibility token: any future sender must re-resolve and
        // re-verify actor, destination, PDF and fiscal state before SMTP.
        $subject = 'Factura ' . $number . ' — PrisMa';
        $text = 'S\'ha emès la factura ' . $number . '. '
            . 'Per consultar-la, utilitza únicament un canal autoritzat de PrisMa. '
            . 'Aquest avís no acredita el cobrament.';
        return [
            'ok' => true,
            'uc' => 'UC-049',
            'kind' => 'INVOICE_PDF_REVIEW',
            'invoice_uuid' => $uuid,
            'document_id' => (int) $id,
            'document_sha256' => $hash,
            'recipient_hash' => hash('sha256', $email),
            'subject_preview' => $subject,
            'text_preview' => $text,
            'document_integrity_verified' => true,
            'relation_scope' => $complex ? 'COMPLEX_REVIEW_REQUIRED' : 'SINGLE_ENROLLMENT_UNVERIFIED',
            'status' => 'REVIEW_REQUIRED',
            'recipient_authorization' => 'NOT_PROVEN',
            'send_allowed' => false,
            'outbox_queued' => false,
            'reason' => $complex ? 'COMPLEX_FISCAL_RECEIVER_SCOPE' : 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
        ];
    }
}
