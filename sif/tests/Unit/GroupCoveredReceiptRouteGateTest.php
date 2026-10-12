<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupCoveredReceiptRouteGate;
use Prisma\Sif\Tests\Support\Assert;

final class GroupCoveredReceiptRouteGateTest
{
    private const INVOICE = '11111111-1111-4111-8111-111111111111';

    private function route(): array
    {
        return [
            'source_type' => 'GRUP',
            'receipt_amount' => '30.00',
            'fiscal_action' => 'REGISTER_COLLECTION_ON_ISSUED_INVOICES',
            'new_invoice_amount' => null,
            'invoice_allocations' => [
                ['uuid_factura' => self::INVOICE, 'amount' => '30.00'],
            ],
        ];
    }

    public function testFullExistingInvoiceReceiptIsSupported(): void
    {
        (new GroupCoveredReceiptRouteGate())->assertCompatible(
            $this->route(), self::INVOICE, '30.00'
        );
        Assert::same(true, true);
    }

    public function testCannotClaimMixedReceiptAsCovered(): void
    {
        $r = $this->route();
        $r['fiscal_action'] = 'ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER';
        $r['new_invoice_amount'] = '10.00';
        Assert::throws(SifException::class, fn () =>
            (new GroupCoveredReceiptRouteGate())->assertCompatible(
                $r, self::INVOICE, '30.00'
            ), 409);
    }

    public function testCannotClaimTwoInvoicesAsSingleInvoice(): void
    {
        $r = $this->route();
        $r['invoice_allocations'][] = [
            'uuid_factura' => '22222222-2222-4222-8222-222222222222',
            'amount' => '10.00',
        ];
        Assert::throws(SifException::class, fn () =>
            (new GroupCoveredReceiptRouteGate())->assertCompatible(
                $r, self::INVOICE, '30.00'
            ), 409);
    }

    public function testCannotChangeFiscalInvoiceIdentity(): void
    {
        Assert::throws(SifException::class, fn () =>
            (new GroupCoveredReceiptRouteGate())->assertCompatible(
                $this->route(),
                '22222222-2222-4222-8222-222222222222',
                '30.00'
            ), 409);
    }

    public function testCannotAttachWrongAmountToInvoice(): void
    {
        $r = $this->route();
        $r['invoice_allocations'][0]['amount'] = '29.99';
        Assert::throws(SifException::class, fn () =>
            (new GroupCoveredReceiptRouteGate())->assertCompatible(
                $r, self::INVOICE, '30.00'
            ), 409);
    }
}
