<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

/**
 * UC-002: one opt-in receipt notice for one persisted ordinary course CHARGE.
 *
 * Does not send, create money, invent DS_ORDER or select a payer from the browser.
 * The caller must obtain all rows from trusted SIF/WEB readers and enqueue inside
 * an explicit SIF transaction. Special/shared funding remains in its own route.
 */
final class ManualCourseReceiptNoticePlan
{
    public static function build(
        array $payment,
        array $allocation,
        array $invoice,
        array $fund,
        array $enrollment
    ): array {
        $uuidPayment = self::uuid($payment['UUID_PAYMENT'] ?? null, 'payment');
        $uuidInvoice = self::uuid($allocation['UUID_FACTURA'] ?? null, 'invoice');
        $allocationType = $allocation['TIPUS_ASSIGNACIO'] ?? null;
        if (!in_array($allocationType, ['INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT'], true)) {
            throw SifException::conflict('Unknown manual receipt allocation type');
        }
        $installment = $allocationType === 'INSTALLMENT_PAYMENT';
        if ($installment) {
            // Old receipt identities lacking a stable economic event must not
            // be promoted into new installment notices without reconciliation.
            $key = $payment['IDEMPOTENCY_KEY'] ?? null;
            $workspaceIdentity = is_string($key)
                && preg_match('/^INTRANET\\|PAGAMENT\\|COMMAND:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $key) === 1;
            $directIdentity = is_string($key)
                && preg_match('/^MANUAL\\|FRACCIO\\|EVENT:[^\\x00-\\x20\\x7F]{1,90}$/D', $key) === 1;
            // The dedicated UC-023 first-F1+CHARGE issuer creates this
            // canonical immutable key through ConfirmedReceiptInvoiceRoutingPolicy.
            // It is NOT a generic bank-reference key: bind the asserted IDPAG
            // and its SHA-256 receipt identity to the persisted movement.
            $canonicalFirstInvoiceIdentity = false;
            if (is_string($key)
                && preg_match('/^PAYMENT\\|SIF\\|ISSUE\\|IDPAG:([1-9][0-9]*)\\|RECEIPT:([a-f0-9]{64})$/D',
                    $key, $canonical) === 1
                && is_string($payment['REFERENCIA_BANCARIA'] ?? null)
                && $payment['REFERENCIA_BANCARIA'] !== ''
                && trim($payment['REFERENCIA_BANCARIA']) === $payment['REFERENCIA_BANCARIA']
                && hash_equals($canonical[2], hash('sha256', $payment['REFERENCIA_BANCARIA']))) {
                $idpag = self::positiveId($payment['IDPAG'] ?? null);
                $canonicalFirstInvoiceIdentity = $canonical[1] === (string) $idpag;
            }
            if (!$workspaceIdentity && !$directIdentity && !$canonicalFirstInvoiceIdentity) {
                throw SifException::conflict('Installment notice requires immutable receipt identity');
            }
        }
        // Existing-invoice receipts and installments share the same F1/A
        // fiscal boundary. The notice must not describe an F2, credit note
        // or a different fiscal series as an ordinary paid original invoice.
        if (($invoice['TIPUS_SERIE'] ?? null) !== 'A'
            || ($invoice['TIPUS_FACTURA'] ?? null) !== 'F1') {
            throw SifException::conflict('Manual receipt has no ordinary valid F1/A fiscal invoice');
        }
        if (($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($payment['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || !in_array($payment['METODE'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || !in_array($payment['DS_ORDER'] ?? null, [null, ''], true)
            || !is_string($payment['REFERENCIA_BANCARIA'] ?? null)
            || trim($payment['REFERENCIA_BANCARIA']) === ''
        ) {
            throw SifException::conflict('Manual notice requires a confirmed ordinary INTRANET receipt');
        }

        $amount = self::cents($payment['IMPORT'] ?? null);
        if ($amount <= 0
            || self::cents($allocation['IMPORT_ASSIGNAT'] ?? null) !== $amount
            || self::uuid($invoice['UUID_FACTURA'] ?? null, 'invoice') !== $uuidInvoice
            || ($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
            || !in_array($invoice['SOURCE_TYPE'] ?? null, ['INSCRIPCIO'], true)
        ) {
            throw SifException::conflict('Manual notice has no unique issued ordinary invoice coverage');
        }

        $invoiceNumber = $invoice['NUM_VISIBLE'] ?? null;
        if (!is_string($invoiceNumber) || trim($invoiceNumber) === ''
            || strlen($invoiceNumber) > 80
            || preg_match('/[\x00-\x1F\x7F]/', $invoiceNumber) === 1) {
            throw SifException::conflict('Manual notice lacks issued invoice identity');
        }

        $id = self::positiveId($fund['ID_INSC_DESTI'] ?? null);
        if (self::uuid($fund['UUID_PAYMENT'] ?? null, 'payment') !== $uuidPayment
            || self::uuid($fund['UUID_FACTURA'] ?? null, 'invoice') !== $uuidInvoice
            || ($fund['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
            || ($fund['CURRENCY'] ?? null) !== 'EUR'
            || self::cents($fund['IMPORT'] ?? null) !== $amount
            || self::positiveId($enrollment['ID'] ?? null) !== $id
            || !in_array($enrollment['TIPUS_INSC'] ?? null, [null, ''], true)
        ) {
            throw SifException::conflict('Manual notice fund and ordinary enrollment do not match');
        }

        $expectedIdpag = $payment['IDPAG'] ?? null;
        if ($expectedIdpag !== null
            && self::positiveId($expectedIdpag) !== self::positiveId($enrollment['IDPAG'] ?? null)) {
            throw SifException::conflict('Manual notice payment owner changed');
        }

        $email = $enrollment['CORREU'] ?? null;
        if (!is_string($email)) {
            throw SifException::validation('Manual notice recipient must be resolved by WEB');
        }
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strlen($email) > 254 || strpbrk($email, "\r\n") !== false) {
            throw SifException::validation('Manual notice has no verified recipient');
        }

        $template = $installment ? 'MANUAL_INSTALLMENT_RECEIPT' : 'MANUAL_COURSE_RECEIPT';
        return [
            'idempotency_key' => 'NOTIFY|' . $template . '|PAYMENT:' . $uuidPayment,
            'template_code' => $template,
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256', $email),
            'uuid_factura' => $uuidInvoice,
            'uuid_payment' => $uuidPayment,
            'correlation_id' => 'MANUAL|' . $uuidPayment,
            'payload' => [
                'confirmation_scope' => $installment ? 'INSTALLMENT_RECEIPT_ONLY' : 'RECEIPT_ONLY',
                'recipient_resolution' => 'WEB_INSCRIPCIO_EMAIL_HASH',
                'id_insc' => $id,
                'uuid_payment' => $uuidPayment,
                'uuid_factura' => $uuidInvoice,
                'num_visible' => trim($invoiceNumber),
                'receipt_amount' => self::money($amount),
                'method' => $payment['METODE'],
                'receipt_reference_hash' => hash('sha256', trim($payment['REFERENCIA_BANCARIA'])),
            ],
        ];
    }

    private static function uuid(mixed $value, string $label): string
    {
        if (!is_string($value)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $value) !== 1) {
            throw SifException::conflict('Invalid manual notice ' . $label . ' UUID');
        }
        return strtolower($value);
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && (!is_string($value)
            || preg_match('/^[1-9][0-9]*$/D', $value) !== 1)) {
            throw SifException::conflict('Invalid manual notice enrollment identity');
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($number === false) {
            throw SifException::conflict('Invalid manual notice enrollment identity');
        }
        return $number;
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid manual notice monetary amount');
        }
        return StrictMoneyCents::parse((string) $value);
    }

    private static function money(int $value): string
    {
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }
}
