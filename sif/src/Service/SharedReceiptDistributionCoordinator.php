<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Two-phase, PURE contract for a shared PACK/GROUP receipt.
 *
 * Phase A routes the receipt against pre-existing fiscal coverage. Phase B,
 * AFTER issuing any required new invoice, verifies the exact invoice/line/
 * inscription/fund-owner partition that the SIF must persist together with
 * ONE confirmed CHARGE. This is NOT a database connector or worker.
 */
final class SharedReceiptDistributionCoordinator
{
    private ConfirmedReceiptInvoiceRoutingPolicy $routing;
    private EconomicPaymentDistributionPlanner $distribution;

    public function __construct(
        ?ConfirmedReceiptInvoiceRoutingPolicy $routing = null,
        ?EconomicPaymentDistributionPlanner $distribution = null
    ) {
        $this->routing = $routing ?? new ConfirmedReceiptInvoiceRoutingPolicy();
        $this->distribution = $distribution ?? new EconomicPaymentDistributionPlanner();
    }

    /**
     * @param list<array{id_insc:int,recipient_key:string}> $participants
     * @param list<array{uuid_factura:string,issue_order:int,covered_amount:string,allocated_before:string,recipient_key:string}> $issuedCoverage
     * @return array<string,mixed>
     */
    public function route(
        string $sourceType,
        int $idpag,
        string $receiptReference,
        string $contractTotal,
        string $paidBefore,
        string $receiptAmount,
        array $participants,
        array $issuedCoverage,
        string $fiscalTiming = 'ON_RECEIPT'
    ): array {
        if (!in_array($sourceType, ['PACK', 'GRUP'], true)) {
            throw SifException::validation('Shared receipt must belong to a PACK or GRUP');
        }
        if ($participants === []) {
            throw SifException::validation('Shared receipt requires immutable participant fiscal scopes');
        }

        $unique = [];
        $receiver = null;
        foreach ($participants as $participant) {
            if (!is_array($participant)) {
                throw SifException::validation('Invalid participant fiscal scope');
            }
            $id = $participant['id_insc'] ?? null;
            $key = $participant['recipient_key'] ?? null;
            if (!is_int($id) || $id <= 0 || !is_string($key)
                || trim($key) === '' || strlen($key) > 160 || isset($unique[$id])) {
                throw SifException::validation('Participant ID and frozen fiscal recipient are required and unique');
            }
            $unique[$id] = true;
            $key = trim($key);
            if ($receiver !== null && $receiver !== $key) {
                // One group receipt can cross several fiscal receivers, but the
                // existing course settlement can issue at most ONE new invoice.
                // A multiple-new-invoice connector is required before posting.
                throw SifException::conflict('Different fiscal recipients require separate invoice partitions and review');
            }
            $receiver = $key;
        }

        $validCoverage = [];
        foreach ($issuedCoverage as $row) {
            if (!is_array($row)
                || !is_string($row['recipient_key'] ?? null)
                || trim($row['recipient_key']) !== $receiver) {
                throw SifException::conflict('Issued invoice belongs to a different fiscal recipient');
            }
            $validCoverage[] = [
                'uuid_factura' => $row['uuid_factura'] ?? null,
                'issue_order' => $row['issue_order'] ?? null,
                'covered_amount' => $row['covered_amount'] ?? null,
                'allocated_before' => $row['allocated_before'] ?? null,
            ];
        }

        $result = $this->routing->plan(
            $contractTotal,
            $paidBefore,
            $receiptAmount,
            $validCoverage,
            $idpag,
            $receiptReference,
            $fiscalTiming
        );
        $result['source_type'] = $sourceType;
        $result['idpag'] = $idpag;
        $result['receipt_reference'] = $receiptReference;
        $result['fiscal_recipient_key'] = $receiver;

        return $result;
    }

    /**
     * Verify the posted allocation/fund partition AFTER any new invoice
     * exists. Inputs MUST be loaded from locked SIF rows, not browser JSON.
     *
     * @param array<string,mixed> $route Result of route()
     * @param list<array<string,mixed>> $frozenInvoiceLines Complete fiscal line partitions
     * @param list<array<string,mixed>> $requestedAttributions Payer/owner evidence per partition
     * @param array{type:string,ref:string} $verifiedPayer
     * @return array<string,mixed>
     */
    public function verifyDistribution(
        array $route,
        array $frozenInvoiceLines,
        array $requestedAttributions,
        array $verifiedPayer,
        ?string $newInvoiceUuid = null
    ): array {
        if (!in_array(($route['source_type'] ?? null), ['PACK', 'GRUP'], true)
            || !is_string($route['fiscal_recipient_key'] ?? null)
            || trim($route['fiscal_recipient_key']) === '') {
            throw SifException::validation('Missing prior shared receipt fiscal route');
        }

        $expected = [];
        foreach (($route['invoice_allocations'] ?? []) as $allocation) {
            if (!is_array($allocation)) {
                throw SifException::validation('Invalid existing invoice allocation');
            }
            $uuid = $this->invoiceUuid($allocation['uuid_factura'] ?? null);
            if (isset($expected[$uuid])) {
                throw SifException::conflict('Duplicated routed invoice');
            }
            $expected[$uuid] = $this->cents($allocation['amount'] ?? null);
        }

        $newAmount = $route['new_invoice_amount'] ?? null;
        if ($newAmount !== null) {
            $newUuid = $this->invoiceUuid($newInvoiceUuid);
            if (isset($expected[$newUuid])) {
                throw SifException::conflict('New fiscal invoice cannot also be an existing invoice');
            }
            $expected[$newUuid] = $this->cents($newAmount);
            if ($expected[$newUuid] <= 0) {
                throw SifException::conflict('New fiscal invoice must cover real unbilled money');
            }
        } elseif ($newInvoiceUuid !== null) {
            throw SifException::conflict('Unexpected newly issued invoice for fully covered receipt');
        }

        $receipt = $route['receipt_amount'] ?? null;
        if (array_sum($expected) !== $this->cents($receipt)) {
            throw SifException::conflict('Fiscal route does not match the real receipt');
        }

        $plan = $this->distribution->plan(
            $frozenInvoiceLines,
            $requestedAttributions,
            $receipt,
            $verifiedPayer
        );

        $actual = [];
        foreach ($plan['invoice_allocations'] as $allocation) {
            $actual[$this->invoiceUuid($allocation['uuid_factura'])] =
                $this->cents($allocation['amount']);
        }
        ksort($actual, SORT_STRING);
        ksort($expected, SORT_STRING);
        if ($expected !== $actual) {
            throw SifException::conflict('Fund distribution differs from fiscal invoice routing');
        }

        $plan['fiscal_recipient_key'] = $route['fiscal_recipient_key'];
        $plan['fiscal_action'] = $route['fiscal_action'];

        return $plan;
    }

    private function invoiceUuid(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $value) !== 1) {
            throw SifException::validation('Expected canonical fiscal invoice UUID');
        }
        return strtolower($value);
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Expected exact decimal receipt amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
