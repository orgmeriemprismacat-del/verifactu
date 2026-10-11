<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\GroupedInstallmentDiscountAllocationPlanner;
use Prisma\Sif\Tests\Support\Assert;

/** Cross-contract tests only: no external receipt is created in this suite. */
final class GroupedInstallmentFiscalRoutingContractTest
{
    private const PRIOR = '11111111-1111-4111-8111-111111111111';

    private function participant(int $id, string $before, string $new): array
    {
        return [
            'id_insc' => $id,
            'gross_total' => '120.00',
            'discount_total' => '20.00',
            'net_total' => '100.00',
            'invoiced_before' => $before,
            'new_invoice_amount' => $new,
        ];
    }

    public function testMixedReceiptCoversOldInvoiceAndOnlyNewFiscalRemainder(): void
    {
        $receipt = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            '200.00', '20.00', '50.00',
            [[
                'uuid_factura' => self::PRIOR,
                'issue_order' => 1,
                'covered_amount' => '50.00',
                'allocated_before' => '20.00',
            ]],
            991,
            'REDSYS-GROUP-MIXED-1'
        );
        Assert::same('ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER', $receipt['fiscal_action']);
        Assert::same('30.00', $receipt['invoice_allocations'][0]['amount']);
        Assert::same('20.00', $receipt['new_invoice_amount']);

        $newInvoice = (new GroupedInstallmentDiscountAllocationPlanner())->plan(
            [$this->participant(101, '50.00', '20.00'), $this->participant(102, '0.00', '0.00')],
            '200.00',
            $receipt['new_invoice_amount']
        );
        Assert::same('24.00', $newInvoice['invoice_gross']);
        Assert::same('4.00', $newInvoice['invoice_discount']);
        Assert::same('20.00', $newInvoice['invoice_net']);
        Assert::same(1, count($newInvoice['participants']));
    }

    public function testFullPreinvoiceRequiresOnlyCashAllocation(): void
    {
        $receipt = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            '200.00', '50.00', '40.00',
            [[
                'uuid_factura' => self::PRIOR,
                'issue_order' => 1,
                'covered_amount' => '200.00',
                'allocated_before' => '50.00',
            ]],
            991,
            'REDSYS-GROUP-FULL-PREVIOUS'
        );
        Assert::same('REGISTER_COLLECTION_ON_ISSUED_INVOICES', $receipt['fiscal_action']);
        Assert::same(null, $receipt['new_invoice_amount']);
        Assert::same('40.00', $receipt['invoice_allocations'][0]['amount']);
    }

    public function testFirstReceiptCanCreateOnlyPartialFiscalLines(): void
    {
        $receipt = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            '200.00', '0.00', '80.00', [], 991, 'REDSYS-GROUP-FIRST-80'
        );
        Assert::same('ISSUE_INVOICE_FOR_UNBILLED_RECEIPT', $receipt['fiscal_action']);
        Assert::same('80.00', $receipt['new_invoice_amount']);
        $newInvoice = (new GroupedInstallmentDiscountAllocationPlanner())->plan(
            [$this->participant(101, '0.00', '50.00'), $this->participant(102, '0.00', '30.00')],
            '200.00',
            $receipt['new_invoice_amount']
        );
        Assert::same('96.00', $newInvoice['invoice_gross']);
        Assert::same('16.00', $newInvoice['invoice_discount']);
        Assert::same('80.00', $newInvoice['invoice_net']);
    }
}
