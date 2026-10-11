<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

final class EnrollmentCancellationFundReconciliationService
{
    public function __construct(
        private \PDO $db,
        private InvoiceReadRepository $invoices,
        private EnrollmentFundMovementRepository $funds
    ) {
    }

    public function reconcile(
        int $enrollmentId,
        array $invoiceSummaries,
        string $correlationId
    ): array {
        if ($enrollmentId <= 0) {
            throw SifException::validation(
                'Invalid cancellation enrollment for fund reconciliation'
            );
        }

        $expectedInvoiceUuids = [];
        foreach ($invoiceSummaries as $invoice) {
            $uuid = strtolower(trim((string) (
                $invoice['uuid_factura'] ?? ''
            )));
            if ($uuid !== '') {
                $expectedInvoiceUuids[$uuid] = true;
            }
        }

        $owns = !$this->db->inTransaction();
        if ($owns) {
            $this->db->beginTransaction();
        }

        try {
            $createdOrReused = [];
            foreach (array_keys($expectedInvoiceUuids) as $uuidFactura) {
                $line = $this->funds->findInvoiceLineForInscription(
                    $this->db,
                    $uuidFactura,
                    $enrollmentId
                );
                $payments = $this->invoices->findPayments(
                    $this->db,
                    $uuidFactura
                );

                $order = 0;
                foreach ($payments as $payment) {
                    if (strtoupper((string) ($payment['ESTAT'] ?? ''))
                        !== 'CONFIRMED'
                    ) {
                        continue;
                    }

                    $amount = $this->money(
                        $payment['IMPORT_ASSIGNAT'] ?? '0.00'
                    );
                    if ($amount === '0.00') {
                        continue;
                    }

                    $order++;
                    $uuidPayment = strtolower(trim((string) (
                        $payment['UUID_PAYMENT'] ?? ''
                    )));
                    $type = strtoupper(trim((string) (
                        $payment['TIPUS_MOVIMENT'] ?? ''
                    )));
                    if ($uuidPayment === '') {
                        throw SifException::conflict(
                            'Confirmed allocation has no payment UUID'
                        );
                    }

                    $locked = $this->funds->lockPayment(
                        $this->db,
                        $uuidPayment
                    );
                    if ((string) $locked['ESTAT'] !== 'CONFIRMED') {
                        throw SifException::conflict(
                            'Payment changed while reconciling cancellation funds'
                        );
                    }

                    if ($type === 'CHARGE') {
                        if ((string) $locked['TIPUS_MOVIMENT'] !== 'CHARGE') {
                            throw SifException::conflict(
                                'Cancellation charge allocation changed type'
                            );
                        }

                        $createdOrReused[] =
                            $this->funds->insertOrReuseExternalAllocation(
                                $this->db,
                                [
                                    'idempotency_key' =>
                                        'RECON|CANCEL|EXT|PAY:'
                                        . $uuidPayment
                                        . '|FACT:' . $uuidFactura
                                        . '|LINE:' . (int) $line['ID'],
                                    'order' => $order,
                                    'uuid_payment' => $uuidPayment,
                                    'uuid_factura' => $uuidFactura,
                                    'invoice_line_id' => (int) $line['ID'],
                                    'id_insc' => $enrollmentId,
                                    'amount' => $amount,
                                    'currency' => 'EUR',
                                    'correlation_id' => $correlationId,
                                    'notes' =>
                                        'Cancellation reconciliation from confirmed SIF allocation',
                                ]
                            );
                        continue;
                    }

                    if ($type === 'COMPENSATION') {
                        $uuidCredit = strtolower(trim((string) (
                            $locked['PROVIDER_REF'] ?? ''
                        )));
                        if ($uuidCredit === '') {
                            throw SifException::conflict(
                                'Compensation allocation has no credit UUID'
                            );
                        }

                        $createdOrReused[] =
                            $this->funds->insertOrReuseCreditCompensationAllocation(
                                $this->db,
                                [
                                    'idempotency_key' =>
                                        'RECON|CANCEL|COMP|PAY:'
                                        . $uuidPayment
                                        . '|FACT:' . $uuidFactura
                                        . '|LINE:' . (int) $line['ID'],
                                    'order' => $order,
                                    'uuid_payment' => $uuidPayment,
                                    'uuid_credit' => $uuidCredit,
                                    'uuid_factura' => $uuidFactura,
                                    'invoice_line_id' => (int) $line['ID'],
                                    'id_insc' => $enrollmentId,
                                    'amount' => $amount,
                                    'currency' => 'EUR',
                                    'correlation_id' => $correlationId,
                                    'notes' =>
                                        'Cancellation reconciliation from credit compensation',
                                ]
                            );
                        continue;
                    }

                    if ($type === 'REFUND') {
                        $createdOrReused[] =
                            $this->funds->insertOrReuseRefundExit(
                                $this->db,
                                [
                                    'idempotency_key' =>
                                        'RECON|CANCEL|REFUND|PAY:'
                                        . $uuidPayment
                                        . '|FACT:' . $uuidFactura
                                        . '|INSC:' . $enrollmentId,
                                    'order' => $order,
                                    'uuid_payment' => $uuidPayment,
                                    'uuid_factura' => $uuidFactura,
                                    'id_insc_origin' => $enrollmentId,
                                    'amount' => $amount,
                                    'currency' => 'EUR',
                                    'correlation_id' => $correlationId,
                                    'notes' =>
                                        'Cancellation reconciliation from confirmed SIF refund',
                                ]
                            );
                        continue;
                    }

                    throw SifException::conflict(
                        'Unsupported confirmed payment type in cancellation reconciliation: '
                        . $type
                    );
                }
            }

            $available = $this->funds->availableAmountForInscription(
                $this->db,
                $enrollmentId,
                true
            );

            if ($owns) {
                $this->db->commit();
            }

            return [
                'available_funds' => $available,
                'movements' => $createdOrReused,
            ];
        } catch (\Throwable $exception) {
            if ($owns && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function money(mixed $value): string
    {
        $raw = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation(
                'Invalid payment allocation amount during cancellation reconciliation'
            );
        }

        // Confirmed payment allocations come from DECIMAL(12,2).
        // Preserve their exact cents; never introduce float rounding while
        // reconstructing the source fund ledger.
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (ltrim($whole, '0') ?: '0') . '.' . str_pad($fraction, 2, '0');
    }
}
