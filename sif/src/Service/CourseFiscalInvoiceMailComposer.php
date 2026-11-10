<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;

/**
 * Second, invoice-only mail for a confirmed CURS receipt.
 * The first COURSE_PAYMENT_CONFIRMED mail remains a receipt without an invoice.
 * A different fiscal contact is never silently replaced by the student email.
 */
final class CourseFiscalInvoiceMailComposer
{
    /** @return array<string,mixed> */
    public function prepare(\PDO $db, array $row, string $documentRoot): array
    {
        if (($row['TEMPLATE_CODE'] ?? null) !== 'COURSE_FISCAL_INVOICE_READY'
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'FISCAL_CONTACT'
            || !in_array($row['STATUS'] ?? null, ['PENDING', 'SENDING'], true)) {
            throw SifException::conflict('Unexpected course fiscal invoice mail scope');
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload) || array_is_list($payload)) {
            throw SifException::conflict('Invalid course fiscal invoice mail snapshot');
        }
        $uuid = $payload['invoice_uuid'] ?? null;
        $sourceUuid = $payload['source_notification_uuid'] ?? null;
        $paymentUuid = $payload['source_payment_uuid'] ?? null;
        $sourceOrder = $payload['source_ds_order'] ?? null;
        $docId = $payload['document_id'] ?? null;
        $sha = $payload['document_sha256'] ?? null;
        if (($payload['purpose'] ?? null) !== 'COURSE_FISCAL_INVOICE_READY'
            || count($payload) !== 7
            || !is_string($uuid) || !self::validUuid($uuid)
            || !is_string($sourceUuid) || !self::validUuid($sourceUuid)
            || !is_string($paymentUuid) || !self::validUuid($paymentUuid)
            || !is_string($sourceOrder)
            || preg_match('/^[A-Za-z0-9]{4,40}$/D', $sourceOrder) !== 1
            || !is_int($docId) || $docId < 1
            || !is_string($sha) || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1
            || ($row['UUID_FACTURA'] ?? null) !== $uuid
            || ($row['UUID_PAYMENT'] ?? null) !== $paymentUuid
            || ($row['IDEMPOTENCY_KEY'] ?? null) !== 'COURSE_FISCAL_INVOICE|FACTURA:' . $uuid
            || ($row['CORRELATION_ID'] ?? null) !== 'COURSE_FISCAL_INVOICE|FACTURA:' . $uuid
            || !is_string($row['RECIPIENT_HASH'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $row['RECIPIENT_HASH']) !== 1) {
            throw SifException::conflict('Course fiscal invoice mail identity has changed');
        }

        // Postponed without SMTP claim until the exact immutable ALTA is
        // acknowledged; the worker calls prepare again just before SMTP.
        $accepted = (new AeatInvoiceDeliveryGate())->inspect($db, $uuid);
        if ($accepted['ready'] !== true) {
            return [
                'ready' => false,
                'reason' => $accepted['reason'] === 'AEAT_PENDING' ? 'WAIT_AEAT' : $accepted['reason'],
            ];
        }

        $source = self::one($db,
            "SELECT TEMPLATE_CODE, UUID_FACTURA, UUID_PAYMENT, RECIPIENT_HASH, PAYLOAD_JSON
             FROM notification_outbox WHERE UUID_NOTIFICATION = ? LIMIT 1",
            [$sourceUuid]);
        if ($source === null
            || ($source['TEMPLATE_CODE'] ?? null) !== 'COURSE_PAYMENT_CONFIRMED'
            || ($source['UUID_FACTURA'] ?? null) !== $uuid
            || ($source['UUID_PAYMENT'] ?? null) !== $paymentUuid) {
            throw SifException::conflict('Course invoice mail has no confirmed originating receipt');
        }
        $original = json_decode((string) ($source['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($original)
            || ($original['ds_order'] ?? null) !== $sourceOrder
            || ($original['source_type'] ?? null) !== 'CURS'
            || ($original['recipient_resolution'] ?? null) !== 'FROZEN_PAY_BILLING_EMAIL_HASH'
            || !is_string($source['RECIPIENT_HASH'] ?? null)
            || !hash_equals(
                strtolower((string) $row['RECIPIENT_HASH']),
                strtolower($source['RECIPIENT_HASH'])
            )) {
            // The UC-058 canonical course notification binds to frozen PAY
            // fiscal billing. Never convert an old academic recipient silently.
            throw SifException::conflict('Course invoice mail does not match original signed checkout');
        }
        $payment = self::one($db,
            "SELECT TIPUS_MOVIMENT, ESTAT FROM payment_transaction WHERE UUID_PAYMENT = ? LIMIT 1",
            [$paymentUuid]);
        if ($payment === null || ($payment['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE'
            || ($payment['ESTAT'] ?? '') !== 'CONFIRMED') {
            throw SifException::conflict('Course invoice mail source CHARGE is not confirmed');
        }
        $allocation = self::one($db,
            'SELECT 1 AS FOUND FROM payment_allocation
             WHERE UUID_PAYMENT = ? AND UUID_FACTURA = ? LIMIT 1',
            [$paymentUuid, $uuid]);
        $fiscalLink = self::one($db,
            'SELECT UUID_PAYMENT, UUID_FACTURA FROM course_payment_fiscal_link
             WHERE DS_ORDER = ? LIMIT 1',
            [$sourceOrder]);
        if ($allocation === null
            || ($fiscalLink['UUID_PAYMENT'] ?? null) !== $paymentUuid
            || ($fiscalLink['UUID_FACTURA'] ?? null) !== $uuid) {
            throw SifException::conflict('Course invoice mail is not linked to original fiscal receipt');
        }
        $invoice = self::one($db,
            "SELECT NUM_VISIBLE, BILLING_EMAIL FROM factura WHERE UUID_FACTURA = ? LIMIT 1",
            [$uuid]);
        $email = is_array($invoice) ? strtolower(trim((string) ($invoice['BILLING_EMAIL'] ?? ''))) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || !hash_equals((string) $row['RECIPIENT_HASH'], hash('sha256', $email))) {
            throw SifException::conflict('Course invoice fiscal email differs from confirmed student contact');
        }
        // The checkout's confirmed fiscal contact may differ from the student.
        // Check both immutable fiscal ALTA and original signed PAY confirmation.
        (new Uc049FiscalAttachmentRecipientGuard())->assertCanAttach($db, $uuid, $email);
        (new CourseFiscalCheckoutContactGuard())->assertConfirmed($db, $sourceOrder, $uuid, $email);

        $document = self::one($db,
            "SELECT ID, HASH_FITXER, STORAGE_REF, PATH_FITXER
             FROM factura_documents
             WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT = 'READY'
             ORDER BY ID DESC LIMIT 1",
            [$uuid]);
        if ($document === null) {
            return ['ready' => false, 'reason' => 'WAIT_DOCUMENT'];
        }
        if ((int) ($document['ID'] ?? 0) !== $docId
            || !is_string($document['HASH_FITXER'] ?? null)
            || !hash_equals($sha, strtolower((string) $document['HASH_FITXER']))) {
            throw SifException::conflict('Course fiscal invoice PDF changed since enqueue');
        }
        $ref = trim((string) ($document['STORAGE_REF'] ?? ''));
        if ($ref === '') {
            $ref = trim((string) ($document['PATH_FITXER'] ?? ''));
        }
        if ($ref === '') {
            throw SifException::conflict('Course fiscal PDF private custody missing');
        }
        // Match UC-049's durable document-access evidence. The private
        // fiscal PDF must be audited before any SMTP preparation can finish.
        $access = new FiscalDocumentAccessRepository(new UuidGenerator());
        $event = [
            'document_id' => $docId,
            'uuid_factura' => $uuid,
            'action' => 'MAIL_PREPARE',
            'actor_type' => 'SYSTEM',
            'actor_id' => 'COURSE_FISCAL_INVOICE_WORKER',
            'actor_role' => 'UC049_COURSE_INVOICE_WORKER',
            'source_channel' => 'WORKER',
            'request_id' => 'COURSE_FISCAL_INVOICE|' . $uuid,
            'correlation_id' => (string) $row['CORRELATION_ID'],
        ];
        $access->append($db, $event + [
            'result' => 'REQUESTED', 'reason_code' => 'BEFORE_CUSTODY',
        ]);
        try {
            $bytes = (new PrivateDocumentStore($documentRoot))->readVerified($ref, $sha);
            if (!str_starts_with($bytes, '%PDF-')
                || preg_match('/%%EOF[ \t\r\n]*\z/', $bytes) !== 1) {
                throw SifException::conflict('Course fiscal invoice PDF invalid');
            }
            $access->append($db, $event + [
                'result' => 'ALLOWED', 'reason_code' => 'COURSE_FISCAL_PDF_MAIL',
            ]);
        } catch (\Throwable $error) {
            $access->append($db, $event + [
                'result' => 'FAILED', 'reason_code' => 'PRE_SEND_DENIED',
            ]);
            throw $error;
        }
        $number = trim((string) ($invoice['NUM_VISIBLE'] ?? ''));
        if ($number === '' || strlen($number) > 60 || preg_match('/[\x00-\x1f\x7f]/', $number)) {
            throw SifException::conflict('Invoice number cannot be rendered in email');
        }
        $safeNumber = htmlspecialchars($number, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = "Adjunt trobaràs la factura " . $number
            . " de PrisMa, amb el codi QR tributari VERI*FACTU.\n"
            . "El registre de la factura consta com a acceptat per l'AEAT.\n\nSecretaria PrisMa";
        return [
            'ready' => true,
            'to' => $email,
            'subject' => 'Factura ' . $number . ' · PrisMa',
            'text' => $text,
            'html' => '<p>Adjunt trobaràs la factura <strong>' . $safeNumber
                . '</strong> de PrisMa, amb el codi QR tributari VERI*FACTU.</p>'
                . '<p>El registre de la factura consta com a acceptat per l’AEAT.</p>'
                . '<p>Secretaria PrisMa</p>',
            'attachments' => [['name' => 'factura-' . $uuid . '.pdf', 'bytes' => $bytes]],
        ];
    }

    private static function validUuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value) === 1;
    }

    /** @return array<string,mixed>|null */
    private static function one(\PDO $db, string $sql, array $args): ?array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || $stmt->execute($args) !== true) {
            throw SifException::unavailable('Course invoice mail source unavailable');
        }
        $record = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::unavailable('Course invoice mail source fetch unavailable');
        }
        if ($record === false) return null;
        if (!is_array($record)) {
            throw SifException::conflict('Course invoice mail source row malformed');
        }
        return $record;
    }
}
