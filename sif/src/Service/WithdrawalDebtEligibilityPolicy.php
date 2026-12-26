<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Conservative, pure eligibility policy for preparing a future payment link
 * for the ORIGINAL course of a withdrawn enrollment.
 *
 * PREPARED is NOT a charge, a Redsys intent, or a valid payment URL.
 * Financial changes, rectifications and group invoices must fail closed.
 */
final class WithdrawalDebtEligibilityPolicy
{
    /**
     * @param array<string,mixed> $enrollment Trusted WEB original enrollment.
     * @param array<int,array<string,mixed>> $invoices All SIF invoices linked as original.
     * @param array<int,array<string,mixed>> $lines Lines of the single invoice.
     * @param array<int,array<string,mixed>> $allocations All allocations on that invoice
     *   with payment status/type, confirmed or otherwise.
     * @param array<int,array<string,mixed>> $movements All movements referencing the
     *   enrollment (origin or destination), including refunds/transfers/reversals.
     * @return array{uuid_factura:string,amount:string,pending_cents:int,fingerprint:string}
     */
    public function evaluate(
        array $enrollment, array $invoices, array $lines, array $allocations,
        array $movements, bool $hasWithdrawnSourceBlock, bool $hasCredit,
        bool $hasUnresolvedIntent, bool $activeFinal = false, bool $payableFinal = false
    ): array {
        $id = (int) ($enrollment['ID'] ?? 0);
        $idpag = (int) ($enrollment['IDPAG'] ?? 0);
        if ($id <= 0 || $idpag <= 0 || ($payableFinal && !$activeFinal)
            || ($activeFinal ? (!in_array($enrollment['INSC CURS'] ?? null,$payableFinal?['1','M']:['1'],true) || $hasWithdrawnSourceBlock)
                : (trim((string) ($enrollment['DATA_BAIXA'] ?? '')) === '' || !$hasWithdrawnSourceBlock))
            || $hasCredit || $hasUnresolvedIntent
        ) {
            throw SifException::conflict('Original withdrawn-course obligation is not ready for payment authorization');
        }
        if (count($invoices) !== 1) {
            throw SifException::conflict('Withdrawn-course debt requires exactly one reconciled original invoice');
        }
        $invoice = $invoices[0];
        $uuid = (string) ($invoice['UUID_FACTURA'] ?? '');
        $total = $this->cents($invoice['TOTAL'] ?? null);
        if ($activeFinal && $total !== $this->cents($enrollment['A_PAGAR'] ?? null)) {
            throw SifException::conflict('Active course price does not reconcile with the original invoice');
        }
        if (!preg_match('/^[0-9a-f-]{36}$/iD', $uuid)
            || (string) ($invoice['TIPUS_SERIE'] ?? '') !== 'A'
            || (string) ($invoice['TIPUS_FACTURA'] ?? '') !== 'F1'
            || (string) ($invoice['ESTAT_FACTURA'] ?? '') !== 'ISSUED'
            || (int) ($invoice['HAS_RECTIFICATION'] ?? 1) !== 0
            || $total <= 0
        ) {
            throw SifException::conflict('Original fiscal invoice is not eligible for collection');
        }

        // The original course invoice can include a single positive course
        // product line plus discounts explicitly tied to that one invoice.
        if ($lines === [] || count($lines) > 21) {
            throw SifException::conflict('Course invoice has missing or ambiguous fiscal lines');
        }
        $product = 0;
        $net = 0;
        foreach ($lines as $line) {
            $amount = $this->cents($line['TOTAL'] ?? null, true);
            $sourceType = trim((string) ($line['SOURCE_TYPE'] ?? ''));
            $sourceId = trim((string) ($line['SOURCE_ID'] ?? ''));
            if ($sourceType === 'INSCRIPCIO' && $sourceId === (string) $id && $amount > 0) {
                if ($this->cents($line['DESC_IMPORT'] ?? null) !== 0) {
                    throw SifException::conflict('Original course product line has an unsupported inline discount');
                }
                ++$product;
            } elseif ($amount >= 0 || $sourceType !== '' || $sourceId !== ''
                || $this->cents($line['IMPORT_BASE'] ?? null) !== 0
                || $this->cents($line['DESC_IMPORT'] ?? null) !== -$amount
            ) {
                throw SifException::conflict('Shared, duplicate or unverified fiscal invoice line');
            }
            $net += $amount;
        }
        if ($product !== 1 || $net !== $total) {
            throw SifException::conflict('Original course fiscal lines do not reconcile');
        }

        $paid = 0;
        $byPayment = [];
        $paymentTotals = [];
        foreach ($allocations as $allocation) {
            $payment = trim((string) ($allocation['UUID_PAYMENT'] ?? ''));
            $allocated = $this->cents($allocation['IMPORT_ASSIGNAT'] ?? null);
            if ($payment === '' || $allocated <= 0
                || (string) ($allocation['UUID_FACTURA'] ?? '') !== $uuid
                || (string) ($allocation['ESTAT'] ?? '') !== 'CONFIRMED'
                || (string) ($allocation['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE'
            ) {
                throw SifException::conflict('Course has non-standard or incomplete previous payment allocation');
            }
            $chargeAmount = $this->cents($allocation['PAYMENT_IMPORT'] ?? null);
            if ($chargeAmount <= 0) {
                throw SifException::conflict('Previous payment has no valid confirmed gross amount');
            }
            $paymentTotals[$payment] = $chargeAmount;
            $paid += $allocated;
            $byPayment[$payment] = ($byPayment[$payment] ?? 0) + $allocated;
        }

        foreach ($byPayment as $paymentId => $allocatedCents) {
            if ($paymentTotals[$paymentId] !== $allocatedCents) {
                throw SifException::conflict(
                    'Previous confirmed payment contains uncovered or foreign allocations'
                );
            }
        }

        $fundsByPayment = [];
        foreach ($movements as $movement) {
            $payment = trim((string) ($movement['UUID_PAYMENT'] ?? ''));
            $amount = $this->cents($movement['IMPORT'] ?? null);
            if ((string) ($movement['MOVEMENT_TYPE'] ?? '') !== 'EXTERNAL_ALLOCATION'
                || (int) ($movement['ID_INSC_DESTI'] ?? 0) !== $id
                || (int) ($movement['ID_INSC_ORIGEN'] ?? 0) !== 0
                || (string) ($movement['UUID_FACTURA'] ?? '') !== $uuid
                || $payment === '' || $amount <= 0
            ) {
                throw SifException::conflict(
                    'Refund, transfer, compensation, reversal or incomplete fund requires review'
                );
            }
            $fundsByPayment[$payment] = ($fundsByPayment[$payment] ?? 0) + $amount;
        }
        ksort($byPayment, SORT_STRING);
        ksort($fundsByPayment, SORT_STRING);
        if ($byPayment !== $fundsByPayment) {
            throw SifException::conflict('Confirmed charge allocations do not match original enrollment fund lots');
        }

        $pending = $total - $paid;
        if ($pending <= 0 || $pending > $total) {
            throw SifException::conflict('Withdrawn course has no eligible positive pending balance');
        }
        $money = sprintf('%d.%02d', intdiv($pending, 100), $pending % 100);
        $snapshot = [
            'source_type' => 'INSCRIPCIO',
            'source_id' => $id,
            'idpag' => $idpag,
            'academic_course' => [
                'any' => (string) ($enrollment['ANY'] ?? ''),
                'mes' => (string) ($enrollment['MES'] ?? ''),
                'curs' => (string) ($enrollment['CURS'] ?? ''),
            ],
            // A payable FINAL M keeps the exact original obligation. The
            // academic suspension timestamp is deliberately not a fiscal fact.
            'withdrawal_recorded_at' => $payableFinal?'':(string) $enrollment['DATA_BAIXA'],
            'uuid_factura' => $uuid,
            'fiscal_total_cents' => $total,
            'paid_cents' => $paid,
            'pending_cents' => $pending,
            'confirmed_allocations_by_payment' => $byPayment,
        ];
        $encoded = json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return [
            'uuid_factura' => $uuid,
            'amount' => $money,
            'pending_cents' => $pending,
            'fingerprint' => hash('sha256', $encoded),
        ];
    }

    private function cents(mixed $raw, bool $signed = false): int
    {
        $value = (string) $raw;
        if (!preg_match($signed ? '/^-?\d{1,10}\.\d{2}$/D' : '/^\d{1,10}\.\d{2}$/D', $value)) {
            throw SifException::conflict('Ambiguous course financial precision');
        }
        $negative = str_starts_with($value, '-');
        $parts = explode('.', ltrim($value, '-'));
        $cents = (int) $parts[0] * 100 + (int) $parts[1];
        return $negative ? -$cents : $cents;
    }
}
