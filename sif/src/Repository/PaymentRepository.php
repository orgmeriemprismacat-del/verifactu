<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

final class PaymentRepository
{
    public function __construct(
        private UuidGenerator $uuidGenerator,
        private PaymentStatusCalculator $statusCalculator
    ) {
    }

    public function findByIdempotencyKey(\PDO $db, string $key, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM payment_transaction WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$key]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findAllocationsForInvoice(
        \PDO $db,
        string $uuidPayment,
        string $uuidFactura,
        bool $forUpdate = false
    ): array {
        $sql = 'SELECT UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
                FROM payment_allocation
                WHERE UUID_PAYMENT = ? AND UUID_FACTURA = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidPayment, $uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function findByExternalReceipt(\PDO $db, array $payload, bool $forUpdate = false): ?array
    {
        $receipts = $this->externalReceipts($payload);
        if ($receipts === []) {
            return null;
        }

        $existing = null;
        foreach ($receipts as $receipt) {
            $claimKeys = $receipt['aliases'] ?? [$receipt['key']];
            $marks = implode(', ', array_fill(0, count($claimKeys), '?'));
            $sql = "SELECT DISTINCT pt.*
                    FROM payment_external_receipt_claim c
                    INNER JOIN payment_transaction pt ON pt.UUID_PAYMENT = c.UUID_PAYMENT
                    WHERE c.RECEIPT_KEY IN ({$marks})
                    ORDER BY pt.ID
                    LIMIT 2";
            if ($forUpdate) {
                $sql .= ' FOR UPDATE';
            }

            $stmt = $db->prepare($sql);
            $stmt->execute($claimKeys);
            $claimedRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (count($claimedRows) > 1) {
                throw SifException::conflict(
                    'External receipt aliases point to different payment transactions'
                );
            }
            $matched = $claimedRows[0] ?? null;

            if ($matched === null) {
                $column = match ($receipt['type']) {
                    'DS_ORDER' => 'DS_ORDER',
                    'PROVIDER_REF' => 'PROVIDER_REF',
                    default => 'REFERENCIA_BANCARIA',
                };
                $sql = "SELECT * FROM payment_transaction
                        WHERE {$column} = ?
                        ORDER BY ID ASC
                        LIMIT 2";
                if ($forUpdate) {
                    $sql .= ' FOR UPDATE';
                }

                $stmt = $db->prepare($sql);
                $stmt->execute([$receipt['value']]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                if (count($rows) > 1) {
                    throw SifException::conflict(
                        'External receipt matches multiple existing payments'
                    );
                }

                $matched = $rows[0] ?? null;
            }

            if ($matched === null) {
                continue;
            }

            if ($existing !== null
                && (string) ($existing['UUID_PAYMENT'] ?? '')
                    !== (string) ($matched['UUID_PAYMENT'] ?? '')
            ) {
                throw SifException::conflict(
                    'External receipt identifiers point to different payments'
                );
            }

            $this->assertReceiptCompatibleWithPayment($receipt, $matched);
            $existing = $matched;
        }

        if ($existing !== null) {
            foreach ($receipts as $receipt) {
                $this->assertReceiptCompatibleWithPayment(
                    $receipt,
                    $existing
                );
            }

            // Deliberately read-only: PaymentService verifies the full
            // economic receipt before new aliases can be persisted.
        }

        return $existing;
    }

    /**
     * Only call this after PaymentService has checked the movement amount,
     * type and invoice allocations. Isolate aliases inside the outer transaction
     * so callers cannot accidentally commit half a claim set after a conflict.
     */
    public function claimVerifiedExternalReceipts(
        \PDO $db,
        array $payload,
        string $uuidPayment
    ): void {
        if (!$db->inTransaction() || trim($uuidPayment) === '') {
            throw new \RuntimeException(
                'Verified external receipt claims require a payment and active transaction'
            );
        }

        $savepoint = 'sif_verified_receipt_claims';
        $db->exec('SAVEPOINT ' . $savepoint);
        try {
            $this->claimExternalReceipts($db, $payload, $uuidPayment);
            $db->exec('RELEASE SAVEPOINT ' . $savepoint);
        } catch (\Throwable $exception) {
            try {
                $db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
                $db->exec('RELEASE SAVEPOINT ' . $savepoint);
            } catch (\Throwable $rollbackException) {
                throw new \RuntimeException(
                    'Could not rollback partially claimed external receipt aliases',
                    0,
                    $rollbackException
                );
            }
            throw $exception;
        }
    }

    public function findAllocations(\PDO $db, string $uuidPayment): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
             FROM payment_allocation
             WHERE UUID_PAYMENT = ?
             ORDER BY UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO'
        );
        $stmt->execute([$uuidPayment]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function createPayment(\PDO $db, array $payload): array
    {
        $this->assertAllocationsWithinOutstanding($db, $payload);
        $this->assertInstallmentAllocationsAllowed($db, $payload);
        $uuid = $this->uuidGenerator->generate();

        $db->prepare(
            'INSERT INTO payment_transaction (
                UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                IMPORT, DATA_MOVIMENT, PROVIDER_REF, DS_ORDER, IDPAG, REFERENCIA_BANCARIA,
                BANK_NAME, PAYLOAD_HASH, PAYLOAD_HASH_VERSION, ESTAT, NOTES
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 2, \'CONFIRMED\', ?)'
        )->execute([
            $uuid,
            $payload['idempotency_key'],
            $payload['movement_type'],
            $payload['method'],
            $payload['source_channel'],
            $payload['amount'],
            $payload['movement_date'],
            $payload['provider_ref'] ?? null,
            $payload['ds_order'] ?? null,
            $payload['idpag'] ?? null,
            $payload['reference'] ?? null,
            $payload['bank'] ?? null,
            $this->hashPayload($payload),
            $payload['notes'] ?? null,
        ]);

        $this->claimExternalReceipts($db, $payload, $uuid);

        foreach ($payload['allocations'] as $allocation) {
            $this->createAllocation($db, $uuid, $allocation);
            $this->refreshInvoicePaymentStatus($db, $allocation['uuid_factura']);
        }

        return [
            'uuid_payment' => $uuid,
        ];
    }

    private function createAllocation(\PDO $db, string $uuidPayment, array $allocation): void
    {
        $db->prepare(
            'INSERT INTO payment_allocation (
                UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
            ) VALUES (?, ?, ?, ?)'
        )->execute([
            $uuidPayment,
            $allocation['uuid_factura'],
            $allocation['amount'],
            $allocation['allocation_type'],
        ]);
    }

    private function refreshInvoicePaymentStatus(\PDO $db, string $uuidFactura): void
    {
        $totalStmt = $db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
        $totalStmt->execute([$uuidFactura]);
        $total = $totalStmt->fetchColumn();

        if ($total === false) {
            throw new \RuntimeException('Invoice not found for payment allocation.');
        }

        $charges = $this->sumAllocationsByMovementTypes($db, $uuidFactura, ['CHARGE', 'COMPENSATION']);
        $refunds = $this->sumAllocationsByMovementTypes($db, $uuidFactura, ['REFUND']);
        $status = $this->statusCalculator->calculate((string) $total, $charges, $refunds);

        $db->prepare('UPDATE factura SET ESTAT_COBRAMENT = ? WHERE UUID_FACTURA = ?')
            ->execute([$status, $uuidFactura]);
    }

    private function sumAllocationsByMovementTypes(\PDO $db, string $uuidFactura, array $movementTypes): string
    {
        $marks = implode(', ', array_fill(0, count($movementTypes), '?'));
        $stmt = $db->prepare(
            "SELECT COALESCE(SUM(pa.IMPORT_ASSIGNAT), 0)
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?
               AND pt.TIPUS_MOVIMENT IN ({$marks})
               AND pt.ESTAT = 'CONFIRMED'"
        );
        $stmt->execute(array_merge([$uuidFactura], $movementTypes));

        $value = $stmt->fetchColumn();
        if ($value === false) {
            return '0.00';
        }

        return $this->amountFromCents(
            $this->toCents((string) $value)
        );
    }

    private function claimExternalReceipts(
        \PDO $db,
        array $payload,
        string $uuidPayment
    ): void {
        foreach ($this->externalReceipts($payload) as $receipt) {
            $claimKeys = $receipt['aliases'] ?? [$receipt['key']];
            $marks = implode(', ', array_fill(0, count($claimKeys), '?'));
            $existingStmt = $db->prepare(
                "SELECT UUID_PAYMENT
                 FROM payment_external_receipt_claim
                 WHERE RECEIPT_KEY IN ({$marks})
                 FOR UPDATE"
            );
            $existingStmt->execute($claimKeys);
            $claimedRows = $existingStmt->fetchAll(\PDO::FETCH_COLUMN);

            if ($claimedRows !== []) {
                foreach ($claimedRows as $claimedPayment) {
                    if ((string) $claimedPayment !== $uuidPayment) {
                        throw SifException::conflict(
                            'External receipt is already claimed by another payment'
                        );
                    }
                }

                // Preserve historical receipt claims instead of duplicating aliases.
                continue;
            }

            $db->prepare(
                'INSERT INTO payment_external_receipt_claim (
                    RECEIPT_KEY, RECEIPT_TYPE, RECEIPT_VALUE, UUID_PAYMENT
                ) VALUES (?, ?, ?, ?)'
            )->execute([
                $receipt['key'],
                $receipt['type'],
                $receipt['value'],
                $uuidPayment,
            ]);
        }
    }

    private function externalReceipts(array $payload): array
    {
        $receipts = [];

        $dsOrder = trim((string) ($payload['ds_order'] ?? ''));
        if ($dsOrder !== '') {
            $receipts[] = [
                'key' => 'DS_ORDER|' . $dsOrder,
                'aliases' => ['DS_ORDER|' . $dsOrder],
                'type' => 'DS_ORDER',
                'value' => $dsOrder,
            ];
        }

        $providerRef = trim((string) ($payload['provider_ref'] ?? ''));
        if ($providerRef !== '') {
            $receipts[] = [
                'key' => 'PROVIDER_REF|' . $providerRef,
                'aliases' => ['PROVIDER_REF|' . $providerRef],
                'type' => 'PROVIDER_REF',
                'value' => $providerRef,
            ];
        }

        $reference = trim((string) ($payload['reference'] ?? ''));
        if ($reference !== '') {
            $receipts[] = [
                'key' => 'BANK_REFERENCE|' . $reference,
                'aliases' => [
                    'BANK_REFERENCE|' . $reference,
                    'BANK_REF|' . $reference,
                ],
                'type' => 'BANK_REFERENCE',
                'value' => $reference,
            ];
        }

        return $receipts;
    }

    private function assertReceiptCompatibleWithPayment(
        array $receipt,
        array $payment
    ): void {
        $column = match ($receipt['type']) {
            'DS_ORDER' => 'DS_ORDER',
            'PROVIDER_REF' => 'PROVIDER_REF',
            default => 'REFERENCIA_BANCARIA',
        };
        $stored = trim((string) ($payment[$column] ?? ''));
        if ($stored !== '' && $stored !== (string) $receipt['value']) {
            throw SifException::conflict(
                'External receipt identifier conflicts with existing payment metadata'
            );
        }
    }

    private function assertAllocationsWithinOutstanding(\PDO $db, array $payload): void
    {
        $movementType = strtoupper(trim((string) ($payload['movement_type'] ?? '')));
        if (!in_array($movementType, ['CHARGE', 'COMPENSATION'], true)) {
            return;
        }

        $allocations = $payload['allocations'] ?? [];
        if (!is_array($allocations) || $allocations === []) {
            return;
        }

        $requestedByInvoice = [];
        foreach ($allocations as $allocation) {
            if (!is_array($allocation)) {
                continue;
            }

            $uuidFactura = trim((string) ($allocation['uuid_factura'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::validation('Payment allocation requires invoice UUID');
            }

            $requestedCents = $this->toCents((string) ($allocation['amount'] ?? '0'));
            if ($requestedCents <= 0) {
                throw SifException::validation('Payment allocation amount must be positive');
            }

            $requestedByInvoice[$uuidFactura] = ($requestedByInvoice[$uuidFactura] ?? 0)
                + $requestedCents;
        }

        ksort($requestedByInvoice, SORT_STRING);

        foreach ($requestedByInvoice as $uuidFactura => $requestedCents) {
            $invoiceStmt = $db->prepare(
                'SELECT TOTAL, ESTAT_FACTURA, TIPUS_SERIE, TIPUS_FACTURA
                 FROM factura
                 WHERE UUID_FACTURA = ?
                 FOR UPDATE'
            );
            $invoiceStmt->execute([$uuidFactura]);
            $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
            if ($invoice === false) {
                throw SifException::validation('Invoice not found for payment allocation');
            }

            $invoiceStatus = strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? '')));
            $series = strtoupper(trim((string) ($invoice['TIPUS_SERIE'] ?? '')));
            $invoiceType = strtoupper(trim((string) ($invoice['TIPUS_FACTURA'] ?? '')));
            if ($invoiceStatus === 'RECTIFIED'
                || $series === 'R'
                || str_starts_with($invoiceType, 'R')
            ) {
                throw SifException::conflict(
                    'Payment requires consolidated fiscal-family resolution for rectified invoice'
                );
            }

            $invoiceTotal = (string) $invoice['TOTAL'];

            $charges = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['CHARGE', 'COMPENSATION']
            );
            $refunds = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['REFUND']
            );
            $pendingCents = max(
                0,
                $this->toCents((string) $invoiceTotal)
                - ($this->toCents($charges) - $this->toCents($refunds))
            );

            if ($requestedCents > $pendingCents) {
                throw SifException::conflict(
                    'Payment allocation exceeds pending invoice balance; route excess through UC-104'
                );
            }
        }
    }

    private function assertInstallmentAllocationsAllowed(\PDO $db, array $payload): void
    {
        $allocations = $payload['allocations'] ?? [];
        if (!is_array($allocations)) {
            return;
        }

        $hasInstallment = false;
        foreach ($allocations as $allocation) {
            if (is_array($allocation)
                && (string) ($allocation['allocation_type'] ?? '') === 'INSTALLMENT_PAYMENT') {
                $hasInstallment = true;
                break;
            }
        }

        if (!$hasInstallment) {
            return;
        }

        $inscriptionId = (int) ($payload['inscription_id'] ?? 0);
        if ($inscriptionId <= 0) {
            throw SifException::validation('Installment payment requires inscription_id');
        }

        foreach ($allocations as $allocation) {
            if (!is_array($allocation)
                || (string) ($allocation['allocation_type'] ?? '') !== 'INSTALLMENT_PAYMENT') {
                continue;
            }

            $uuidFactura = trim((string) ($allocation['uuid_factura'] ?? ''));
            if ($uuidFactura === '') {
                throw SifException::validation('Installment allocation requires invoice UUID');
            }

            $invoiceStmt = $db->prepare(
                'SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
            );
            $invoiceStmt->execute([$uuidFactura]);
            $invoiceTotal = $invoiceStmt->fetchColumn();
            if ($invoiceTotal === false) {
                throw SifException::validation('Invoice not found for installment allocation');
            }

            $coverageStmt = $db->prepare(
                "SELECT 1
                 FROM fact_rels
                 WHERE UUID_FACTURA = ?
                   AND SOURCE_TYPE = 'INSCRIPCIO'
                   AND SOURCE_ID = ?
                   AND RELATION_TYPE = 'ORIGIN'
                 LIMIT 1"
            );
            $coverageStmt->execute([$uuidFactura, $inscriptionId]);
            if ($coverageStmt->fetchColumn() === false) {
                throw SifException::conflict('Inscription is not covered by the target invoice');
            }

            $charges = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['CHARGE', 'COMPENSATION']
            );
            $refunds = $this->sumAllocationsByMovementTypes(
                $db,
                $uuidFactura,
                ['REFUND']
            );

            $pendingCents = max(
                0,
                $this->toCents((string) $invoiceTotal)
                - ($this->toCents($charges) - $this->toCents($refunds))
            );
            $requestedCents = $this->toCents((string) ($allocation['amount'] ?? '0'));

            if ($requestedCents <= 0) {
                throw SifException::validation('Installment allocation amount must be positive');
            }

            if ($requestedCents > $pendingCents) {
                throw SifException::conflict('Installment amount exceeds pending invoice balance');
            }
        }
    }

    private function toCents(string $amount): int
    {
        $normalized = str_replace(',', '.', trim($amount));
        $negative = str_starts_with($normalized, '-');
        if ($negative) {
            $normalized = substr($normalized, 1);
        }

        [$whole, $decimal] = array_pad(explode('.', $normalized, 2), 2, '0');
        $decimal = substr(str_pad($decimal, 2, '0'), 0, 2);
        $cents = ((int) $whole * 100) + (int) $decimal;

        return $negative ? -$cents : $cents;
    }

    private function amountFromCents(int $cents): string
    {
        $negative = $cents < 0;
        $absolute = abs($cents);
        $value = intdiv($absolute, 100)
            . '.'
            . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return $negative ? '-' . $value : $value;
    }

    private function hashPayload(array $payload): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($payload);
    }
}
