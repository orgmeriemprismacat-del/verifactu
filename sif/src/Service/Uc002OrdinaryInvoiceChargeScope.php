<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure guard for every confirmed CHARGE in an ordinary invoice's source ledger.
 * The postcommit projector cannot classify only its latest ACK as ordinary:
 * a previous installment, split or partial allocation contaminates the entire
 * invoice-level summary and belongs to a dedicated reconciliation route.
 *
 * Non-CHARGE movements retain their existing refund/compensation handling.
 * This class never writes or retries any payment.
 */
final class Uc002OrdinaryInvoiceChargeScope
{
    public static function assert(array $payment, int $allocatedCents, int $paymentTotalCents): void
    {
        if (($payment['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE') {
            return;
        }
        if (($payment['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'
            || !in_array($payment['PAYMENT_ALLOCATION_COUNT'] ?? null, [1, '1'], true)
            || $allocatedCents <= 0
            || $paymentTotalCents <= 0
            || $allocatedCents !== $paymentTotalCents) {
            throw SifException::conflict(
                'Ordinary invoice projection requires one complete, non-shared CHARGE allocation'
            );
        }
    }
}
