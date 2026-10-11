<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * Records each verified Redsys receipt against an ALREADY ISSUED SIF invoice.
 *
 * Does not create a fiscal invoice or trust a browser-reported installment.
 * PaymentRepository enforces the invoice/INSCRIPCIO fact_rels coverage, locks
 * outstanding amounts, prevents overpayment and updates ESTAT_COBRAMENT.
 *
 * This is a building block for the UC-014 callback worker cutover, not an HTTP
 * endpoint. Callers must resolve and authorize the issued invoice first.
 */
final class RedsysCourseInstallmentPaymentService
{
    public function __construct(
        private RedsysPaymentIntentRepository $intents,
        private RedsysNotificationRepository $notifications,
        private PaymentService $payments
    ) {
    }

    public function registerOnIssuedInvoice(
        \PDO $db,
        string $dsOrder,
        string $uuidFactura,
        int $inscriptionId
    ): array {
        $dsOrder = trim($dsOrder);
        if ($dsOrder === '' || $inscriptionId <= 0 || trim($uuidFactura) === '') {
            throw SifException::validation('Installment receipt requires order, invoice and enrollment');
        }

        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        if ($intent === null || $notification === null) {
            throw SifException::conflict('A confirmed Redsys intent and notification are required');
        }

        $payload = self::buildConfirmedPaymentPayload($intent, $notification, $uuidFactura, $inscriptionId);
        $result = $this->payments->registerPayment($payload);
        $result['uuid_factura'] = $uuidFactura;
        $result['ds_order'] = $dsOrder;

        return $result;
    }

    /**
     * Pure boundary suitable for unit tests; no money is persisted here.
     */
    public static function buildConfirmedPaymentPayload(
        array $intent,
        array $notification,
        string $uuidFactura,
        int $inscriptionId
    ): array {
        $dsOrder = trim((string) ($intent['DS_ORDER'] ?? ''));
        $invoice = trim($uuidFactura);
        $idpag = (int) ($intent['IDPAG'] ?? 0);
        if ($dsOrder === '' || $invoice === '' || $inscriptionId <= 0 || $idpag <= 0
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'CURS'
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $inscriptionId
            || (string) ($intent['CURRENCY'] ?? '') !== 'EUR'
            || (string) ($notification['DS_ORDER'] ?? '') !== $dsOrder
            || (int) ($notification['IDPAG'] ?? 0) !== $idpag
            || (string) ($notification['STATUS'] ?? '') !== 'VALIDATED'
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
        ) {
            throw SifException::conflict('Redsys installment fiscal identity or confirmation mismatch');
        }

        $expected = self::cents((string) ($intent['EXPECTED_AMOUNT'] ?? ''));
        $received = self::cents((string) ($notification['IMPORT'] ?? ''));
        if ($received <= 0 || $expected !== $received) {
            throw SifException::conflict('Confirmed installment does not match the signed payment intent');
        }

        $date = trim((string) ($notification['CREATED_AT'] ?? ''));
        if ($date === '') {
            throw SifException::validation('Redsys installment receipt date is required');
        }

        $amount = self::money($received);
        return [
            'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $dsOrder,
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'amount' => $amount,
            'movement_date' => $date,
            'provider_ref' => $dsOrder,
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'inscription_id' => $inscriptionId,
            'allocations' => [[
                'uuid_factura' => $invoice,
                'amount' => $amount,
                'allocation_type' => 'INSTALLMENT_PAYMENT',
            ]],
        ];
    }

    private static function cents(string $amount): int
    {
        $value = trim($amount);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid confirmed installment amount');
        }
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($decimal, 2, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

