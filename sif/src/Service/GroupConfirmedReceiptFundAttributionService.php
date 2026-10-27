<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/**
 * Server-side group attribution. Call before the receipt's enclosing COMMIT.
 * Existing settlement and enrollment shares are recomputed from locked SIF rows.
 */
final class GroupConfirmedReceiptFundAttributionService
{
    private EnrollmentFundMovementRepository $movements;
    private PaymentFundAttributionIntegrityGuard $integrity;

    public function __construct()
    {
        $this->movements = new EnrollmentFundMovementRepository(new UuidGenerator());
        $this->integrity = new PaymentFundAttributionIntegrityGuard();
    }

    public function allocate(\PDO $db, string $uuidFactura, string $uuidPayment, string $correlationId): array
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException('Group attribution must be atomic with the confirmed receipt');
        }
        if ($uuidFactura === '' || $uuidPayment === '' || $correlationId === '') {
            throw SifException::validation('Group attribution requires invoice, payment and correlation ID');
        }

        $invoice = $db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
        $invoice->execute([$uuidFactura]);
        $invoiceAmount = $invoice->fetchColumn();
        if ($invoiceAmount === false) {
            throw SifException::conflict('Group invoice is missing');
        }

        $lineStmt = $db->prepare('SELECT SOURCE_TYPE, SOURCE_ID, TOTAL
            FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID FOR UPDATE');
        $lineStmt->execute([$uuidFactura]);
        $lineRows = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
        $lines = [];
        $lineSum = 0;
        foreach ($lineRows as $row) {
            $sourceId = $row['SOURCE_ID'] ?? null;
            if (strtoupper((string) ($row['SOURCE_TYPE'] ?? '')) !== 'INSCRIPCIO'
                || (!is_int($sourceId) && !is_string($sourceId))
                || preg_match('/^[1-9][0-9]*$/D', (string) $sourceId) !== 1
                || filter_var($sourceId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw SifException::conflict('Group receipt has unmapped or discount-only invoice lines');
            }
            $idInsc = (int) $sourceId;
            $cents = $this->cents($row['TOTAL']);
            if ($cents <= 0) {
                throw SifException::conflict('Group participant invoice line must be positive');
            }
            $lineSum += $cents;
            $lines[] = ['id_insc' => $idInsc, 'amount' => $this->money($cents)];
        }
        if ($lineSum <= 0 || $lineSum !== $this->cents($invoiceAmount)) {
            throw SifException::conflict('Group invoice lines do not match the immutable invoice total');
        }

        $payments = $db->prepare('SELECT pt.ID, pt.UUID_PAYMENT, pt.IMPORT, pt.TIPUS_MOVIMENT,
                pt.ESTAT, pa.IMPORT_ASSIGNAT
            FROM payment_allocation pa
            JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA = ? ORDER BY pt.ID, pa.ID FOR UPDATE');
        $payments->execute([$uuidFactura]);
        $rows = $payments->fetchAll(\PDO::FETCH_ASSOC);
        $current = null;
        foreach ($rows as $row) {
            if ($row['UUID_PAYMENT'] === $uuidPayment) {
                if ($current !== null) {
                    throw SifException::conflict('Duplicate group payment invoice allocation');
                }
                $current = $row;
            }
        }
        if ($current === null || $current['ESTAT'] !== 'CONFIRMED'
            || $current['TIPUS_MOVIMENT'] !== 'CHARGE'
            || $this->cents($current['IMPORT_ASSIGNAT']) !== $this->cents($current['IMPORT'])) {
            throw SifException::conflict('Group payment must be one confirmed charge fully assigned to this invoice');
        }

        $before = 0;
        foreach ($rows as $row) {
            if ($row['ESTAT'] !== 'CONFIRMED' || $row['TIPUS_MOVIMENT'] !== 'CHARGE'
                || $this->cents($row['IMPORT_ASSIGNAT']) !== $this->cents($row['IMPORT'])) {
                throw SifException::conflict('Group has unsettled or mixed historical allocations requiring review');
            }
            if ((int) $row['ID'] < (int) $current['ID']) {
                $this->integrity->assertCompleteCharge($db, (string) $row['UUID_PAYMENT']);
                $before += $this->cents($row['IMPORT_ASSIGNAT']);
            }
        }
        $currentAmount = $this->cents($current['IMPORT_ASSIGNAT']);
        $plan = (new GroupPaymentAllocationPlanner())->plan(
            $lines, $this->money($before), $this->money($before + $currentAmount)
        );
        $frozen = (new GroupPaymentAllocationPayloadAdapter())->adapt($uuidFactura, $plan);
        $parts = [];
        foreach ($frozen as $row) {
            $parts[$row['id_insc']] = $row['amount'];
        }
        $result = (new JointInvoiceEnrollmentFundAllocationService($this->movements))
            ->allocate($db, $uuidPayment, $uuidFactura, $parts, $correlationId);
        $this->integrity->assertCompleteCharge($db, $uuidPayment);
        return $result;
    }

    private function cents(mixed $value): int
    {
        // MySQL DECIMAL values must cross this fiscal boundary as exact
        // strings. Casting floats/bools (or trimming values) would silently
        // normalize evidence before reconciliation with the banked CHARGE.
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid exact group receipt amount');
        }
        [$euros, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
