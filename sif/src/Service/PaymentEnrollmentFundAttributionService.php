<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

final class PaymentEnrollmentFundAttributionService
{
    public function __construct(private EnrollmentFundMovementRepository $movements)
    {
    }

    /**
     * Persist the per-enrollment attribution only when the payment payload
     * explicitly represents one installment for one invoice and one ID_INSC.
     *
     * This method is intended to run from PaymentService's afterPersist hook,
     * inside the same transaction as payment_transaction/payment_allocation.
     * Generic invoice payments and multi-invoice payments are deliberately
     * ignored because their enrollment split cannot be inferred safely.
     */
    public function allocateInstallmentIfApplicable(
        \PDO $db,
        array $paymentPayload,
        array $paymentResult
    ): ?array {
        $allocations = $paymentPayload['allocations'] ?? null;
        if (!is_array($allocations) || count($allocations) !== 1) {
            return null;
        }

        $allocation = reset($allocations);
        if (!is_array($allocation)
            || strtoupper(trim((string) ($allocation['allocation_type'] ?? ''))) !== 'INSTALLMENT_PAYMENT'
        ) {
            return null;
        }

        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'Enrollment fund installment attribution requires an active payment transaction'
            );
        }

        if (strtoupper(trim((string) ($paymentPayload['movement_type'] ?? ''))) !== 'CHARGE') {
            throw SifException::conflict(
                'Installment enrollment attribution requires a CHARGE payment'
            );
        }

        $idInsc = (int) ($paymentPayload['inscription_id'] ?? 0);
        if ($idInsc <= 0) {
            throw SifException::validation(
                'Installment enrollment attribution requires inscription_id'
            );
        }

        $uuidPayment = strtolower(trim((string) ($paymentResult['uuid_payment'] ?? '')));
        $uuidFactura = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
        if ($uuidPayment === '' || $uuidFactura === '') {
            throw SifException::validation(
                'Installment enrollment attribution requires payment and invoice UUIDs'
            );
        }

        $amount = $this->money($allocation['amount'] ?? null);
        if ($amount !== $this->money($paymentPayload['amount'] ?? null)) {
            throw SifException::conflict(
                'Installment enrollment attribution must match the payment amount'
            );
        }

        $payment = $this->movements->lockPayment($db, $uuidPayment);
        if ((string) ($payment['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE'
            || (string) ($payment['ESTAT'] ?? '') !== 'CONFIRMED'
            || $this->money($payment['IMPORT'] ?? null) !== $amount
        ) {
            throw SifException::conflict(
                'Payment is not eligible for installment enrollment attribution'
            );
        }

        $key = 'FUND|INSTALLMENT|PAYMENT:' . $uuidPayment;
        $movement = [
            'idempotency_key' => $key,
            'order' => 1,
            'uuid_payment' => $uuidPayment,
            'uuid_factura' => $uuidFactura,
            'invoice_line_id' => 0,
            'id_insc' => $idInsc,
            'amount' => $amount,
            'currency' => 'EUR',
            'correlation_id' => 'PAYMENT|' . $uuidPayment,
            'notes' => 'UC-002/UC-023 installment enrollment allocation',
        ];

        // A payment may fund only one installment attribution in this path.
        // Reusing the same UUID_PAYMENT for another ID_INSC must fail closed,
        // not silently redistribute an already confirmed external receipt.
        $existing = $this->movements->findByIdempotencyKey($db, $key, true);
        if ($existing !== null) {
            $movement['invoice_line_id'] = (int) ($existing['ID_FACTURA_LINIA'] ?? 0);

            return $this->movements->insertOrReuseExternalAllocation($db, $movement);
        }

        $line = $this->movements->findInvoiceLineForInscription(
            $db,
            $uuidFactura,
            $idInsc
        );
        $lineId = (int) ($line['ID'] ?? 0);
        $lineTotal = $this->cents($line['TOTAL'] ?? null);
        if ($lineId <= 0 || $lineTotal <= 0) {
            throw SifException::conflict(
                'Installment invoice line is not eligible for enrollment attribution'
            );
        }

        $alreadyAllocated = $this->cents(
            $this->movements->allocatedAmountForInvoiceLine($db, $lineId)
        );
        $incoming = $this->cents($amount);
        if ($alreadyAllocated + $incoming > $lineTotal) {
            throw SifException::conflict(
                'Installment enrollment attribution exceeds the invoice line total'
            );
        }

        $movement['invoice_line_id'] = $lineId;

        return $this->movements->insertOrReuseExternalAllocation($db, $movement);
    }

    private function money(mixed $value): string
    {
        $cents = $this->cents($value);

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function cents(mixed $value): int
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation('Invalid installment enrollment amount');
        }

        $text = trim(str_replace(',', '.', (string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $text) !== 1) {
            throw SifException::validation('Invalid installment enrollment amount');
        }

        [$whole, $decimal] = array_pad(explode('.', $text, 2), 2, '');
        $decimal = str_pad($decimal, 2, '0');

        $cents = ((int) $whole * 100) + (int) substr($decimal, 0, 2);
        if ($cents <= 0) {
            throw SifException::validation('Installment enrollment amount must be positive');
        }

        return $cents;
    }
}
