<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

final class PaymentEnrollmentFundAllocationService
{
    public function __construct(private EnrollmentFundMovementRepository $movements)
    {
    }

    public function assertAttributionContract(array $paymentPayload, \PDO $db): void
    {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'Enrollment attribution contract check requires an active transaction'
            );
        }

        $hasExplicitPlan = isset($paymentPayload['enrollment_allocations'])
            && is_array($paymentPayload['enrollment_allocations'])
            && $paymentPayload['enrollment_allocations'] !== [];

        $hasInstallment = false;
        foreach ((array) ($paymentPayload['allocations'] ?? []) as $allocation) {
            if (is_array($allocation)
                && strtoupper(trim((string) ($allocation['allocation_type'] ?? '')))
                    === 'INSTALLMENT_PAYMENT'
            ) {
                $hasInstallment = true;
                break;
            }
        }

        if ($hasExplicitPlan || $hasInstallment) {
            return;
        }

        foreach ((array) ($paymentPayload['allocations'] ?? []) as $allocation) {
            if (!is_array($allocation)) {
                continue;
            }

            $uuidFactura = trim((string) ($allocation['uuid_factura'] ?? ''));
            if ($uuidFactura !== ''
                && $this->movements->invoiceHasEnrollmentCoverage(
                    $db,
                    $uuidFactura
                )
            ) {
                throw SifException::conflict(
                    'Enrollment-backed payment requires explicit enrollment attribution'
                );
            }
        }
    }

    public function allocate(
        \PDO $db,
        array $paymentPayload,
        array $paymentResult,
        bool $uc002Ordinary = false
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'Enrollment fund allocation requires an active transaction'
            );
        }

        $uuidPayment = trim((string) ($paymentResult['uuid_payment'] ?? ''));
        if ($uuidPayment === '') {
            throw SifException::validation(
                'Enrollment fund allocation requires payment UUID'
            );
        }

        // Only the explicitly enabled UC-002 ordinary branch tightens DECIMAL
        // and net-discount handling. All established callers retain the old
        // allocation contract when the optional fourth argument is omitted.
        if ($uc002Ordinary) {
            if (!is_string($paymentPayload['amount'] ?? null)) {
                throw SifException::validation('UC002 requires exact textual receipt amount');
            }
            foreach (($paymentPayload['allocations'] ?? []) as $row) {
                if (!is_array($row) || !is_string($row['amount'] ?? null)) {
                    throw SifException::validation('UC002 requires exact invoice allocation amount strings');
                }
            }
            foreach (($paymentPayload['enrollment_allocations'] ?? []) as $row) {
                if (!is_array($row) || !is_string($row['amount'] ?? null)) {
                    throw SifException::validation('UC002 requires exact enrollment amount strings');
                }
            }
        }

        $plan = $this->normalizePlan($paymentPayload);
        if ($plan === []) {
            throw SifException::validation(
                'Enrollment fund allocation requires an explicit plan'
            );
        }

        $payment = $this->movements->lockPayment($db, $uuidPayment);
        if (strtoupper(trim((string) ($payment['TIPUS_MOVIMENT'] ?? ''))) !== 'CHARGE'
            || strtoupper(trim((string) ($payment['ESTAT'] ?? ''))) !== 'CONFIRMED'
        ) {
            throw SifException::conflict(
                'Payment is not eligible for enrollment fund allocation'
            );
        }

        if ($uc002Ordinary && !is_string($payment['IMPORT'] ?? null)) {
            throw SifException::conflict('UC002 confirmed ledger amount is not an exact DECIMAL string');
        }
        $paymentCents = $this->cents($payment['IMPORT'] ?? null);
        $planCents = array_sum(array_column($plan, 'amount_cents'));
        if ($paymentCents <= 0 || $planCents !== $paymentCents) {
            throw SifException::conflict(
                'Enrollment fund allocation plan does not match payment amount'
            );
        }

        $this->assertPlanMatchesInvoiceAllocations($paymentPayload, $plan);

        $existing = $this->movements->findExternalAllocationsForPayment($db,$uuidPayment,true);
        $replay=($paymentResult['idempotency_reused']??false)===true;
        foreach ($plan as &$item) {
            $groupedReplay=$replay&&GroupedUc004Coverage::isShared($db,$item['uuid_factura'],true);
            if($groupedReplay&&$existing===[])throw SifException::conflict('Grouped replay lacks original member lots');
            $line=$groupedReplay?(GroupedUc004Coverage::readAll($db,$item['uuid_factura'],true,true)[$item['id_insc']]??null):null;
            if($groupedReplay&&$line===null)throw SifException::conflict('Grouped replay member missing');
            $line ??= $uc002Ordinary && isset($paymentPayload['manual_linked_scope'])
                ? ManualUc004NetCoverage::read($db,$item['uuid_factura'],$item['id_insc'],true) : null;
            $line ??= $uc002Ordinary
                ? $this->movements->findNetInvoiceLineForInscription(
                    $db, $item['uuid_factura'], $item['id_insc']
                )
                : $this->movements->findInvoiceLineForInscription(
                    $db, $item['uuid_factura'], $item['id_insc']
                );
            if ($uc002Ordinary) {
                // A discount line is not a second destination for payment funds.
                foreach (($line['DISCOUNT_LINE_IDS'] ?? []) as $discountLineId) {
                    foreach ($this->movements->findFundAllocationsForInvoiceLine($db, $discountLineId, true) as $discountMovement) {
                        if ((int) ($discountMovement['ID_FACTURA_LINIA'] ?? 0) === $discountLineId
                            && in_array(strtoupper((string) ($discountMovement['MOVEMENT_TYPE'] ?? '')), ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION'], true)) {
                            throw SifException::conflict('Discount line has historical fund movements; explicit review required');
                        }
                    }
                }
            }
            $item['shared_uc004'] = ($line['SHARED_UC004'] ?? null) === true;
            $item['invoice_line_id'] = (int) ($line['ID'] ?? 0);
            $item['line_total_cents'] = $this->cents($line['TOTAL'] ?? null);
            if ($item['invoice_line_id'] <= 0
                || $item['line_total_cents'] <= 0
                || $item['amount_cents'] > $item['line_total_cents']
            ) {
                throw SifException::conflict(
                    'Enrollment fund allocation exceeds target invoice line'
                );
            }
        }
        unset($item);

        if ($existing !== []) {
            $this->assertExistingPlanMatches($existing, $plan, $uc002Ordinary);

            return [
                'count' => count($existing),
                'amount' => $this->amount($planCents),
                'idempotency_reused' => true,
                'movements' => array_map(
                    fn (array $row): array => $this->existingResult($row),
                    $existing
                ),
            ];
        }

        if ($uc002Ordinary && ($paymentResult['idempotency_reused'] ?? false) === true) {
            throw SifException::conflict(
                'Confirmed UC002 replay has no original enrollment fund attribution'
            );
        }

        $results = [];
        foreach ($plan as $item) {
            $alreadyFundedCents = 0;
            foreach ($this->movements->findFundAllocationsForInvoiceLine(
                $db,
                $item['invoice_line_id'],
                true
            ) as $movement) {
                if ($item['shared_uc004'] && !GroupedUc004Coverage::belongsToMember($movement,$item['id_insc'])) continue;
                $movementCents = $this->cents($movement['IMPORT'] ?? null);
                $alreadyFundedCents +=
                    strtoupper(trim((string) ($movement['MOVEMENT_TYPE'] ?? '')))
                        === 'REFUND_EXIT'
                    ? -$movementCents
                    : $movementCents;
            }

            if ($alreadyFundedCents < 0) {
                throw SifException::conflict(
                    'Enrollment fund line has negative net funding'
                );
            }

            if ($alreadyFundedCents + $item['amount_cents'] > $item['line_total_cents']) {
                throw SifException::conflict(
                    'Enrollment fund allocation exceeds invoice line amount'
                );
            }

            $results[] = $this->movements->insertOrReuseExternalAllocation(
                $db,
                [
                    'idempotency_key' => sprintf(
                        'FUND|PAYMENT:%s|INV:%s|INSC:%d',
                        $uuidPayment,
                        $item['uuid_factura'],
                        $item['id_insc']
                    ),
                    'order' => $item['order'],
                    'uuid_payment' => $uuidPayment,
                    'uuid_factura' => $item['uuid_factura'],
                    'invoice_line_id' => $item['invoice_line_id'],
                    'id_insc' => $item['id_insc'],
                    'amount' => $this->amount($item['amount_cents']),
                    'currency' => 'EUR',
                    'correlation_id' => $this->correlationId(
                        $paymentPayload,
                        $uuidPayment
                    ),
                    'notes' => 'UC-002 deterministic enrollment attribution',
                ]
            );
        }

        $verified=[];
        foreach($plan as $item)if($item['shared_uc004']&&!isset($verified[$item['uuid_factura']])){
            $uuid=$item['uuid_factura'];
            $members=GroupedUc004Coverage::readAll($db,$uuid,true);
            GroupedUc004Coverage::paidByMember($db,$uuid,$members,true);
            $verified[$uuid]=true;
        }
        return [
            'count' => count($results),
            'amount' => $this->amount($planCents),
            'idempotency_reused' => false,
            'movements' => $results,
        ];
    }

    private function normalizePlan(array $payload): array
    {
        $rawPlan = $payload['enrollment_allocations'] ?? null;
        if (!is_array($rawPlan) || $rawPlan === []) {
            return [];
        }

        $plan = [];
        $seen = [];
        $seenInscriptions = [];
        foreach ($rawPlan as $index => $item) {
            if (!is_array($item)) {
                throw SifException::validation(
                    'Invalid enrollment fund allocation item'
                );
            }

            $uuidFactura = trim((string) ($item['uuid_factura'] ?? ''));

            $hasInscriptionId = array_key_exists('inscription_id', $item);
            $hasIdInsc = array_key_exists('id_insc', $item);
            if (!$hasInscriptionId && !$hasIdInsc) {
                throw SifException::validation(
                    'Invalid enrollment fund allocation values'
                );
            }

            $idInsc = $this->positiveInteger(
                $hasInscriptionId ? $item['inscription_id'] : $item['id_insc'],
                'Invalid enrollment fund allocation values'
            );
            if ($hasInscriptionId && $hasIdInsc
                && $this->positiveInteger(
                    $item['id_insc'],
                    'Invalid enrollment fund allocation values'
                ) !== $idInsc
            ) {
                throw SifException::validation(
                    'Conflicting enrollment identifiers in allocation plan'
                );
            }

            $amountCents = $this->cents($item['amount'] ?? null);
            $order = $this->positiveInteger(
                $item['order'] ?? ($index + 1),
                'Invalid enrollment fund allocation values'
            );

            if ($uuidFactura === '' || $amountCents <= 0) {
                throw SifException::validation(
                    'Invalid enrollment fund allocation values'
                );
            }

            $key = $uuidFactura . '|' . $idInsc;
            if (isset($seen[$key]) || isset($seenInscriptions[$idInsc])) {
                throw SifException::validation(
                    'Duplicate enrollment destination in allocation plan'
                );
            }
            $seen[$key] = true;
            $seenInscriptions[$idInsc] = true;

            $plan[] = [
                'uuid_factura' => $uuidFactura,
                'id_insc' => $idInsc,
                'amount_cents' => $amountCents,
                'order' => $order,
            ];
        }

        usort(
            $plan,
            static fn (array $left, array $right): int =>
                ($left['order'] <=> $right['order'])
                ?: ($left['id_insc'] <=> $right['id_insc'])
        );

        return $plan;
    }

    private function assertPlanMatchesInvoiceAllocations(
        array $payload,
        array $plan
    ): void {
        $paymentByInvoice = [];
        foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
            if (!is_array($allocation)) {
                continue;
            }
            $uuid = trim((string) ($allocation['uuid_factura'] ?? ''));
            if ($uuid === '') {
                continue;
            }
            $paymentByInvoice[$uuid] = ($paymentByInvoice[$uuid] ?? 0)
                + $this->cents($allocation['amount'] ?? null);
        }

        $planByInvoice = [];
        foreach ($plan as $item) {
            $planByInvoice[$item['uuid_factura']] =
                ($planByInvoice[$item['uuid_factura']] ?? 0)
                + $item['amount_cents'];
        }

        ksort($paymentByInvoice, SORT_STRING);
        ksort($planByInvoice, SORT_STRING);
        if ($paymentByInvoice !== $planByInvoice) {
            throw SifException::conflict(
                'Enrollment fund plan does not match invoice allocations'
            );
        }
    }

    private function assertExistingPlanMatches(array $existing, array $plan, bool $uc002Ordinary = false): void
    {
        $actual = array_map(
            fn (array $row): array => [
                'uuid_factura' => (string) ($row['UUID_FACTURA'] ?? ''),
                'id_insc' => (int) ($row['ID_INSC_DESTI'] ?? 0),
                'amount_cents' => $this->cents($row['IMPORT'] ?? null),
                'invoice_line_id' => (int) ($row['ID_FACTURA_LINIA'] ?? 0),
                'order' => $uc002Ordinary ? (int) ($row['ORDRE'] ?? 0) : null,
                'currency' => $uc002Ordinary ? ($row['CURRENCY'] ?? null) : null,
            ],
            $existing
        );
        $expected = array_map(
            static fn (array $item): array => [
                'uuid_factura' => $item['uuid_factura'],
                'id_insc' => $item['id_insc'],
                'amount_cents' => $item['amount_cents'],
                'invoice_line_id' => $item['invoice_line_id'],
                'order' => $uc002Ordinary ? $item['order'] : null,
                'currency' => $uc002Ordinary ? 'EUR' : null,
            ],
            $plan
        );

        $sort = static function (array &$rows): void {
            usort(
                $rows,
                static fn (array $left, array $right): int =>
                    ($left['uuid_factura'] <=> $right['uuid_factura'])
                    ?: ($left['id_insc'] <=> $right['id_insc'])
            );
        };
        $sort($actual);
        $sort($expected);

        if ($actual !== $expected) {
            throw SifException::conflict(
                'Payment is already attributed to a different enrollment plan'
            );
        }
    }

    private function existingResult(array $row): array
    {
        return [
            'uuid_movement' => (string) ($row['UUID_MOVEMENT'] ?? ''),
            'movement_type' => 'EXTERNAL_ALLOCATION',
            'id_insc' => (int) ($row['ID_INSC_DESTI'] ?? 0),
            'amount' => $this->amount($this->cents($row['IMPORT'] ?? null)),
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

    private function positiveInteger(mixed $value, string $message): int
    {
        if (is_int($value)) {
            if ($value > 0) {
                return $value;
            }

            throw SifException::validation($message);
        }

        if (!is_string($value)) {
            throw SifException::validation($message);
        }

        $raw = trim($value);
        if (preg_match('/^[1-9]\d*$/D', $raw) !== 1) {
            throw SifException::validation($message);
        }

        $max = (string) PHP_INT_MAX;
        if (strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)
        ) {
            throw SifException::validation($message);
        }

        return (int) $raw;
    }

    private function cents(mixed $value): int
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation('Invalid enrollment fund amount');
        }

        $raw = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid enrollment fund amount');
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
