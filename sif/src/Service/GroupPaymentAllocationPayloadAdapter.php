<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure UC-016/UC-002 boundary adapter. Converts the incremental projection
 * produced by GroupPaymentAllocationPlanner into the enrollment_allocations
 * list expected by UC-002's PaymentEnrollmentFundAllocationService.
 *
 * Never accepts browser amounts as authoritative. The caller must obtain a
 * frozen fiscal invoice, verified SIF payment totals and an approved policy,
 * inside a transaction. No payment, fund movement or invoice is persisted.
 */
final class GroupPaymentAllocationPayloadAdapter
{
    /**
     * @param array<string, mixed> $plan Output of GroupPaymentAllocationPlanner::plan()
     * @return list<array{uuid_factura:string,id_insc:int,amount:string,order:int}>
     */
    public function adapt(string $uuidFactura, array $plan): array
    {
        if (preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $uuidFactura) !== 1) {
            throw SifException::validation('Missing or noncanonical group invoice UUID');
        }

        $total = $this->cents($plan['invoice_total'] ?? null);
        $before = $this->cents($plan['paid_before'] ?? null);
        $after = $this->cents($plan['paid_after'] ?? null);
        $payment = $this->cents($plan['payment_amount'] ?? null);

        if ($total <= 0 || $before > $after || $after > $total
            || $payment <= 0 || $after - $before !== $payment
        ) {
            throw SifException::conflict('Inconsistent group incremental payment plan');
        }

        $allocations = $plan['allocations'] ?? null;
        if (!is_array($allocations) || !array_is_list($allocations) || $allocations === []) {
            throw SifException::validation('Group payment requires an ordered nonempty attribution plan');
        }

        $rows = [];
        $sum = 0;
        $previousId = 0;
        foreach ($allocations as $index => $allocation) {
            if (!is_array($allocation)) {
                throw SifException::validation('Invalid group attribution row');
            }
            $rawId = $allocation['id_insc'] ?? null;
            if ((!is_string($rawId) && !is_int($rawId))
                || preg_match('/^[1-9][0-9]*$/D', (string) $rawId) !== 1
                || filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            ) {
                throw SifException::validation('Invalid group attribution inscription ID');
            }

            $id = (int) $rawId;
            if ($id <= $previousId) {
                throw SifException::conflict('Group attribution inscriptions must be unique and ascending');
            }
            $previousId = $id;

            $amount = $this->cents($allocation['amount'] ?? null);
            $attributedBefore = $this->cents($allocation['attributed_before'] ?? null);
            $attributedAfter = $this->cents($allocation['attributed_after'] ?? null);

            if ($amount <= 0 || $attributedAfter > $total
                || $attributedAfter < $attributedBefore
                || $attributedAfter - $attributedBefore !== $amount
            ) {
                throw SifException::conflict('Inconsistent group participant attribution');
            }

            if ($sum > PHP_INT_MAX - $amount) {
                throw SifException::validation('Group allocation amount exceeds supported range');
            }
            $sum += $amount;

            $rows[] = [
                'uuid_factura' => $uuidFactura,
                'id_insc' => $id,
                'amount' => $this->money($amount),
                'order' => $index + 1,
            ];
        }

        if ($sum !== $payment) {
            throw SifException::conflict('Group attribution sum does not match payment');
        }

        return $rows;
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1
        ) {
            throw SifException::validation('Invalid group exact decimal amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
