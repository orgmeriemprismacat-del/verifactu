<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only consistency checks. A matched row count is NOT proof that a bank
 * or Redsys transfer happened; provider/bank evidence must be verified apart.
 */
final class MoneyTrailCoveragePolicy
{
    public function inspect(array $payment, array $allocations, array $fundMovements): array
    {
        $uuid = strtolower(trim((string) ($payment['UUID_PAYMENT'] ?? '')));
        $type = strtoupper(trim((string) ($payment['TIPUS_MOVIMENT'] ?? '')));
        $state = strtoupper(trim((string) ($payment['ESTAT'] ?? '')));
        if ($uuid === '' || !in_array($type, ['CHARGE', 'REFUND', 'COMPENSATION'], true)) {
            throw SifException::validation('Unsupported payment for money trail coverage');
        }

        $amount = $this->cents($payment['IMPORT'] ?? null);
        if ($amount <= 0) {
            throw SifException::validation('Invalid payment amount for money trail');
        }

        $expectedMovement = match ($type) {
            'CHARGE' => 'EXTERNAL_ALLOCATION',
            'REFUND' => 'REFUND_EXIT',
            'COMPENSATION' => 'COMPENSATION_ALLOCATION',
        };

        $allocated = 0;
        $attributed = 0;
        $issues = [];
        foreach ($allocations as $allocation) {
            if (!is_array($allocation)
                || strtolower(trim((string) ($allocation['UUID_PAYMENT'] ?? $uuid))) !== $uuid
            ) {
                throw SifException::validation('Foreign payment allocation in money trail');
            }
            $allocated += $this->cents($allocation['IMPORT_ASSIGNAT'] ?? null);
        }
        foreach ($fundMovements as $movement) {
            if (!is_array($movement)
                || strtolower(trim((string) ($movement['UUID_PAYMENT'] ?? ''))) !== $uuid
            ) {
                throw SifException::validation('Foreign fund movement in money trail');
            }
            if (strtoupper(trim((string) ($movement['MOVEMENT_TYPE'] ?? ''))) !== $expectedMovement) {
                $issues[] = 'UNEXPECTED_PAYMENT_LEDGER_MOVEMENT';
                continue;
            }
            $attributed += $this->cents($movement['IMPORT'] ?? null);
        }

        if ($allocated !== $amount) {
            $issues[] = 'PAYMENT_ALLOCATION_MISMATCH';
        }
        if ($attributed !== $amount) {
            $issues[] = $type === 'REFUND'
                ? 'REFUND_WITHOUT_COMPLETE_ENROLLMENT_EXIT'
                : ($type === 'COMPENSATION'
                    ? 'COMPENSATION_WITHOUT_COMPLETE_ENROLLMENT_ALLOCATION'
                    : 'CHARGE_WITHOUT_COMPLETE_ENROLLMENT_ALLOCATION');
        }
        if ($state !== 'CONFIRMED') {
            $issues[] = 'PAYMENT_NOT_CONFIRMED_IN_SIF';
        }

        return [
            'uuid_payment' => $uuid,
            'movement_type' => $type,
            'money_kind' => $type === 'COMPENSATION'
                ? 'INTERNAL_CREDIT_APPLICATION'
                : ($type === 'CHARGE' ? 'EXTERNAL_RECEIPT' : 'EXTERNAL_REFUND'),
            'status_in_sif' => $state,
            'amount' => $this->amount($amount),
            'allocated_to_invoices' => $this->amount($allocated),
            'attributed_to_enrollment_ledger' => $this->amount($attributed),
            'external_provider_confirmation_verified' => false,
            'issues' => array_values(array_unique($issues)),
            'classification' => $issues === [] ? 'DIRECT_LEDGER_MATCH_ONLY' : 'REVIEW_REQUIRED',
        ];
    }

    private function cents(mixed $value): int
    {
        $raw = trim((string) $value);
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid decimal in money trail coverage');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
