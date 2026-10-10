<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

final class InstallmentEnrollmentFundAllocationService
{
    public function __construct(private EnrollmentFundMovementRepository $movements)
    {
    }

    public function allocate(
        \PDO $db,
        array $paymentPayload,
        array $paymentResult
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'Installment enrollment fund allocation requires an active transaction'
            );
        }

        $uuidPayment = trim((string) ($paymentResult['uuid_payment'] ?? ''));
        if ($uuidPayment === '') {
            throw SifException::validation(
                'Installment enrollment fund allocation requires payment UUID'
            );
        }

        $idInsc = (int) ($paymentPayload['inscription_id'] ?? 0);
        if ($idInsc <= 0) {
            throw SifException::validation(
                'Installment enrollment fund allocation requires inscription_id'
            );
        }

        $installmentAllocations = [];
        foreach ((array) ($paymentPayload['allocations'] ?? []) as $allocation) {
            if (!is_array($allocation)) {
                continue;
            }

            if (strtoupper(trim((string) ($allocation['allocation_type'] ?? '')))
                === 'INSTALLMENT_PAYMENT'
            ) {
                $installmentAllocations[] = $allocation;
            }
        }

        if (count($installmentAllocations) !== 1) {
            throw SifException::validation(
                'Installment enrollment fund allocation requires exactly one installment invoice allocation'
            );
        }

        $allocation = $installmentAllocations[0];
        $uuidFactura = trim((string) ($allocation['uuid_factura'] ?? ''));
        if ($uuidFactura === '') {
            throw SifException::validation(
                'Installment enrollment fund allocation requires invoice UUID'
            );
        }

        $amountCents = $this->cents($allocation['amount'] ?? null);
        if ($amountCents <= 0) {
            throw SifException::validation(
                'Installment enrollment fund allocation amount must be positive'
            );
        }

        $payment = $this->movements->lockPayment($db, $uuidPayment);
        if (strtoupper(trim((string) ($payment['TIPUS_MOVIMENT'] ?? ''))) !== 'CHARGE'
            || strtoupper(trim((string) ($payment['ESTAT'] ?? ''))) !== 'CONFIRMED'
            || $this->cents($payment['IMPORT'] ?? null) !== $amountCents
        ) {
            throw SifException::conflict(
                'Payment is not eligible for installment enrollment fund allocation'
            );
        }

        $line = $this->movements->findInvoiceLineForInscription(
            $db,
            $uuidFactura,
            $idInsc
        );
        $lineId = (int) ($line['ID'] ?? 0);
        $lineTotalCents = $this->cents($line['TOTAL'] ?? null);
        if ($lineId <= 0 || $lineTotalCents <= 0) {
            throw SifException::conflict(
                'Invalid invoice line for installment enrollment fund allocation'
            );
        }

        $existingForPayment = $this->movements->findExternalAllocationsForPayment(
            $db,
            $uuidPayment,
            true
        );
        if ($existingForPayment !== []) {
            if (count($existingForPayment) !== 1
                || !$this->matchesExisting(
                    $existingForPayment[0],
                    $uuidFactura,
                    $lineId,
                    $idInsc,
                    $amountCents
                )
            ) {
                throw SifException::conflict(
                    'Payment is already attributed to a different enrollment fund destination'
                );
            }

            return $this->existingResult($existingForPayment[0]);
        }

        $fundedCents = 0;
        foreach ($this->movements->findFundAllocationsForInvoiceLine(
            $db,
            $lineId,
            true
        ) as $fundMovement) {
            $movementCents = $this->cents($fundMovement['IMPORT'] ?? null);
            $fundedCents +=
                strtoupper(trim((string) ($fundMovement['MOVEMENT_TYPE'] ?? '')))
                    === 'REFUND_EXIT'
                ? -$movementCents
                : $movementCents;
        }

        if ($fundedCents < 0) {
            throw SifException::conflict(
                'Installment invoice line has negative net enrollment funding'
            );
        }

        if ($fundedCents + $amountCents > $lineTotalCents) {
            throw SifException::conflict(
                'Installment enrollment fund allocation exceeds invoice line amount'
            );
        }

        return $this->movements->insertOrReuseExternalAllocation(
            $db,
            [
                'idempotency_key' => sprintf(
                    'FUND|INSTALLMENT|PAYMENT:%s|INSC:%d',
                    $uuidPayment,
                    $idInsc
                ),
                'order' => (int) ($line['ORDRE'] ?? 1),
                'uuid_payment' => $uuidPayment,
                'uuid_factura' => $uuidFactura,
                'invoice_line_id' => $lineId,
                'id_insc' => $idInsc,
                'amount' => $this->amount($amountCents),
                'currency' => 'EUR',
                'correlation_id' => $this->correlationId(
                    $paymentPayload,
                    $uuidPayment
                ),
                'notes' => 'UC-002/UC-023 installment payment enrollment attribution',
            ]
        );
    }

    private function matchesExisting(
        array $existing,
        string $uuidFactura,
        int $lineId,
        int $idInsc,
        int $amountCents
    ): bool {
        return (string) ($existing['MOVEMENT_TYPE'] ?? '') === 'EXTERNAL_ALLOCATION'
            && (string) ($existing['UUID_FACTURA'] ?? '') === $uuidFactura
            && (int) ($existing['ID_FACTURA_LINIA'] ?? 0) === $lineId
            && (int) ($existing['ID_INSC_DESTI'] ?? 0) === $idInsc
            && $this->cents($existing['IMPORT'] ?? null) === $amountCents;
    }

    private function existingResult(array $existing): array
    {
        return [
            'uuid_movement' => (string) ($existing['UUID_MOVEMENT'] ?? ''),
            'movement_type' => 'EXTERNAL_ALLOCATION',
            'id_insc' => (int) ($existing['ID_INSC_DESTI'] ?? 0),
            'amount' => $this->amount($this->cents($existing['IMPORT'] ?? null)),
            'idempotency_reused' => true,
        ];
    }

    private function correlationId(array $payload, string $uuidPayment): string
    {
        $correlation = trim((string) ($payload['correlation_id'] ?? ''));
        if ($correlation !== '') {
            return mb_substr($correlation, 0, 120, 'UTF-8');
        }

        return 'PAYMENT|' . $uuidPayment;
    }

    private function cents(mixed $value): int
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation(
                'Invalid installment enrollment fund amount'
            );
        }

        $raw = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation(
                'Invalid installment enrollment fund amount'
            );
        }

        [$whole, $decimal] = array_pad(explode('.', $raw, 2), 2, '');

        return ((int) $whole * 100)
            + (int) str_pad($decimal, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
