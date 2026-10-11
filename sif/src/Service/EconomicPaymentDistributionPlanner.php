<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure SIF distribution policy for COURSE, PACK, GROUP and MANUAL collections.
 *
 * Coverage MUST be loaded from immutable invoice lines + explicit enrollment
 * relations, and "paid_before" from the locked SIF economic ledger. Payer
 * identity MUST come from the verified receipt/internal authenticated workflow.
 *
 * This class never issues a fiscal invoice and never inserts a CHARGE.
 * It does not authorize posting; callers must persist and recheck the plan,
 * including ownership evidence, atomically with the unique payment event.
 */
final class EconomicPaymentDistributionPlanner
{
    /**
     * @param list<array{uuid_factura:string,invoice_line_id:int,id_insc:?int,total:string,line_total:string,paid_before:string}> $coverage
     * @param list<array{uuid_factura:string,invoice_line_id:int,id_insc:?int,amount:string,owner_type:string,owner_ref:string,ownership_basis:string,evidence_ref?:?string}> $requested
     * @param array{type:string,ref:string} $payer
     * @return array{payment_amount:string,invoice_allocations:list<array{uuid_factura:string,amount:string}>,attributions:list<array<string,mixed>>,pending_after:list<array<string,mixed>>}
     */
    public function plan(array $coverage, array $requested, string $paymentAmount, array $payer): array
    {
        $paymentCents = $this->cents($paymentAmount);
        if ($paymentCents <= 0 || $coverage === [] || $requested === []) {
            throw SifException::validation('A positive payment, frozen coverage and explicit distribution are required');
        }

        $payerType = $this->partyType($payer['type'] ?? null);
        $payerRef = $this->partyRef($payer['ref'] ?? null);
        $due = [];
        $fiscalLines = [];
        $invoices = [];

        foreach ($coverage as $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid frozen coverage');
            }
            $invoice = $this->invoiceUuid($row['uuid_factura'] ?? null);
            $line = $this->positiveInt($row['invoice_line_id'] ?? null);
            $inscription = $this->inscription($row['id_insc'] ?? null);
            $key = $this->key($invoice, $line, $inscription);
            if (isset($due[$key])) {
                throw SifException::conflict('Duplicate frozen invoice-line/enrollment coverage');
            }

            $total = $this->cents($row['total'] ?? null);
            $lineTotal = $this->cents($row['line_total'] ?? null);
            $previous = $this->cents($row['paid_before'] ?? null);
            if ($total <= 0 || $lineTotal <= 0 || $total > $lineTotal || $previous > $total) {
                throw SifException::conflict('Inconsistent or exhausted frozen invoice coverage');
            }

            // An invoice line can cover multiple enrollments. A row's share
            // alone is not proof that the entire fiscal line is reconciled.
            $lineKey = $invoice . '|' . $line;
            if (!isset($fiscalLines[$lineKey])) {
                $fiscalLines[$lineKey] = ['total' => $lineTotal, 'assigned' => 0, 'paid' => 0];
            } elseif ($fiscalLines[$lineKey]['total'] !== $lineTotal) {
                throw SifException::conflict('Conflicting immutable total for the same fiscal invoice line');
            }
            // Subtract before addition: neither an enormous imported history
            // nor duplicate shares may overflow into a floating point number.
            if ($total > $lineTotal - $fiscalLines[$lineKey]['assigned']
                || $previous > $lineTotal - $fiscalLines[$lineKey]['paid']) {
                throw SifException::conflict('Invoice line is over-covered by its enrollment partitions');
            }
            $fiscalLines[$lineKey]['assigned'] += $total;
            $fiscalLines[$lineKey]['paid'] += $previous;

            $due[$key] = [
                'uuid_factura' => $invoice,
                'invoice_line_id' => $line,
                'id_insc' => $inscription,
                'total' => $total,
                'paid_before' => $previous,
                'added' => 0,
            ];
        }

        foreach ($fiscalLines as $line) {
            if ($line['assigned'] !== $line['total']) {
                throw SifException::conflict(
                    'Invoice line partition is incomplete; every fiscal cent must have explicit coverage'
                );
            }
        }

        $assigned = [];
        $sum = 0;
        foreach ($requested as $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid distribution row');
            }
            $invoice = $this->invoiceUuid($row['uuid_factura'] ?? null);
            $line = $this->positiveInt($row['invoice_line_id'] ?? null);
            $inscription = $this->inscription($row['id_insc'] ?? null);
            $key = $this->key($invoice, $line, $inscription);
            if (!isset($due[$key])) {
                throw SifException::conflict('Distribution is not covered by the frozen SIF invoice lines');
            }
            if (isset($assigned[$key])) {
                throw SifException::conflict('Duplicate economic attribution for invoice-line/enrollment');
            }

            $amount = $this->cents($row['amount'] ?? null);
            if ($amount <= 0) {
                throw SifException::validation('Distribution amount must be positive');
            }
            if ($amount > $due[$key]['total'] - $due[$key]['paid_before']) {
                throw SifException::conflict('Distribution exceeds pending invoice-line/enrollment balance');
            }
            if ($sum > PHP_INT_MAX - $amount) {
                throw SifException::validation('Distribution total is outside the supported range');
            }

            $ownerType = $this->partyType($row['owner_type'] ?? null);
            $ownerRef = $this->partyRef($row['owner_ref'] ?? null);
            $basis = strtoupper(trim((string) ($row['ownership_basis'] ?? '')));
            $evidence = trim((string) ($row['evidence_ref'] ?? ''));
            $sameOwner = $payerType === $ownerType && $payerRef === $ownerRef;
            if ($sameOwner && $basis !== 'DIRECT') {
                throw SifException::conflict('Direct ownership requires DIRECT basis');
            }
            if (!$sameOwner && (!in_array($basis, ['THIRD_PARTY', 'ASSIGNMENT'], true)
                || $evidence === '' || strlen($evidence) > 120)) {
                throw SifException::conflict('Different fund owner requires documented authorization/assignment');
            }

            $due[$key]['added'] = $amount;
            $sum += $amount;
            $invoices[$invoice] = ($invoices[$invoice] ?? 0) + $amount;
            $assigned[$key] = [
                'uuid_factura' => $invoice,
                'invoice_line_id' => $line,
                'id_insc' => $inscription,
                'amount' => $this->money($amount),
                'payer_type' => $payerType,
                'payer_ref' => $payerRef,
                'fund_owner_type' => $ownerType,
                'fund_owner_ref' => $ownerRef,
                'ownership_basis' => $basis,
                'ownership_evidence_ref' => $evidence === '' ? null : $evidence,
            ];
        }

        if ($sum !== $paymentCents) {
            throw SifException::conflict('Distributed money does not equal the real external payment');
        }

        ksort($assigned, SORT_STRING);
        ksort($invoices, SORT_STRING);
        ksort($due, SORT_STRING);

        $invoiceAllocations = [];
        foreach ($invoices as $uuid => $amount) {
            $invoiceAllocations[] = ['uuid_factura' => $uuid, 'amount' => $this->money($amount)];
        }
        $pending = [];
        foreach ($due as $row) {
            $pending[] = [
                'uuid_factura' => $row['uuid_factura'],
                'invoice_line_id' => $row['invoice_line_id'],
                'id_insc' => $row['id_insc'],
                'pending_after' => $this->money($row['total'] - $row['paid_before'] - $row['added']),
            ];
        }

        return [
            'payment_amount' => $this->money($paymentCents),
            'invoice_allocations' => $invoiceAllocations,
            'attributions' => array_values($assigned),
            'pending_after' => $pending,
        ];
    }

    private function key(string $invoice, int $line, ?int $inscription): string
    {
        return $invoice . '|' . $line . '|' . ($inscription === null ? '-' : $inscription);
    }

    private function invoiceUuid(mixed $value): string
    {
        if (!is_string($value) ||
            preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $value) !== 1) {
            throw SifException::validation('Expected canonical invoice UUID');
        }
        return strtolower($value);
    }

    private function positiveInt(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw SifException::validation('Expected positive invoice-line identifier');
        }
        return (int) $value;
    }

    private function inscription(mixed $value): ?int
    {
        return $value === null ? null : $this->positiveInt($value);
    }

    private function partyType(mixed $value): string
    {
        if (!is_string($value) || !in_array($value, ['PERSON', 'ENTITY'], true)) {
            throw SifException::validation('Fund payer/owner type must be PERSON or ENTITY');
        }
        return $value;
    }

    private function partyRef(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > 120) {
            throw SifException::validation('Verified payer/fund-owner identifier is required');
        }
        return trim($value);
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Money must be an exact decimal string (no float)');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
