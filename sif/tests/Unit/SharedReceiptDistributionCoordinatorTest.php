<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptDistributionCoordinator;
use Prisma\Sif\Tests\Support\Assert;

final class SharedReceiptDistributionCoordinatorTest
{
    private const OLD = '11111111-1111-4111-8111-111111111111';
    private const NEW = '22222222-2222-4222-8222-222222222222';

    private function service(): SharedReceiptDistributionCoordinator
    {
        return new SharedReceiptDistributionCoordinator();
    }

    private function participants(): array
    {
        return [
            ['id_insc' => 1001, 'recipient_key' => 'NIF:ENTITY-001'],
            ['id_insc' => 1002, 'recipient_key' => 'NIF:ENTITY-001'],
        ];
    }

    private function frozen(string $uuid, int $line, int $enrollment, string $amount, string $paid = '0.00'): array
    {
        return [
            'uuid_factura' => $uuid,
            'invoice_line_id' => $line,
            'id_insc' => $enrollment,
            'total' => $amount,
            'line_total' => $amount,
            'paid_before' => $paid,
        ];
    }

    private function attribution(string $uuid, int $line, int $enrollment, string $amount): array
    {
        return [
            'uuid_factura' => $uuid,
            'invoice_line_id' => $line,
            'id_insc' => $enrollment,
            'amount' => $amount,
            'owner_type' => 'ENTITY',
            'owner_ref' => 'ENTITY-001',
            'ownership_basis' => 'DIRECT',
        ];
    }

    private function payer(): array
    {
        return ['type' => 'ENTITY', 'ref' => 'ENTITY-001'];
    }

    public function testPackNewPaymentOnlyInvoicesNewReceipt(): void
    {
        $route = $this->service()->route(
            'PACK', 55, 'DS123', '100.00', '0.00', '40.00',
            $this->participants(), []
        );
        Assert::same('ISSUE_INVOICE_FOR_UNBILLED_RECEIPT', $route['fiscal_action']);
        Assert::same('40.00', $route['new_invoice_amount']);

        $plan = $this->service()->verifyDistribution(
            $route,
            [$this->frozen(self::NEW, 1, 1001, '25.00'),
             $this->frozen(self::NEW, 2, 1002, '15.00')],
            [$this->attribution(self::NEW, 1, 1001, '25.00'),
             $this->attribution(self::NEW, 2, 1002, '15.00')],
            $this->payer(),
            self::NEW
        );
        Assert::same('40.00', $plan['payment_amount']);
        Assert::same([self::NEW], array_column($plan['invoice_allocations'], 'uuid_factura'));
    }

    public function testGroupPriorInvoiceOnlyRegistersCollection(): void
    {
        $route = $this->service()->route(
            'GRUP', 56, 'DS124', '100.00', '20.00', '30.00',
            $this->participants(),
            [['uuid_factura' => self::OLD, 'issue_order' => 1,
              'covered_amount' => '100.00', 'allocated_before' => '20.00',
              'recipient_key' => 'NIF:ENTITY-001']]
        );
        Assert::same(null, $route['new_invoice_amount']);
        Assert::same('REGISTER_COLLECTION_ON_ISSUED_INVOICES', $route['fiscal_action']);
        $plan = $this->service()->verifyDistribution(
            $route,
            [$this->frozen(self::OLD, 1, 1001, '60.00', '20.00'),
             $this->frozen(self::OLD, 2, 1002, '40.00')],
            [$this->attribution(self::OLD, 1, 1001, '20.00'),
             $this->attribution(self::OLD, 2, 1002, '10.00')],
            $this->payer()
        );
        Assert::same('30.00', $plan['invoice_allocations'][0]['amount']);
    }

    public function testMixedReceiptSplitsThirtyAndTwentyWithoutSecondCharge(): void
    {
        $route = $this->service()->route(
            'GRUP', 57, 'DS125', '100.00', '20.00', '50.00',
            $this->participants(),
            [['uuid_factura' => self::OLD, 'issue_order' => 1,
              'covered_amount' => '50.00', 'allocated_before' => '20.00',
              'recipient_key' => 'NIF:ENTITY-001']]
        );
        Assert::same('20.00', $route['new_invoice_amount']);
        $plan = $this->service()->verifyDistribution(
            $route,
            [$this->frozen(self::OLD, 1, 1001, '50.00', '20.00'),
             $this->frozen(self::NEW, 2, 1002, '20.00')],
            [$this->attribution(self::OLD, 1, 1001, '30.00'),
             $this->attribution(self::NEW, 2, 1002, '20.00')],
            $this->payer(),
            self::NEW
        );
        Assert::same(['30.00', '20.00'], array_column($plan['attributions'], 'amount'));
        Assert::same('50.00', $plan['payment_amount']);
    }

    public function testDifferentFiscalRecipientsDoNotCreateOneGroupInvoice(): void
    {
        $participants = $this->participants();
        $participants[1]['recipient_key'] = 'NIF:ENTITY-002';
        Assert::throws(SifException::class, fn () => $this->service()->route(
            'GRUP', 58, 'DS126', '100.00', '0.00', '20.00', $participants, []
        ), 409);
    }

    public function testCannotAttachNewMoneyToUnrelatedInvoice(): void
    {
        $route = $this->service()->route(
            'PACK', 59, 'DS127', '100.00', '0.00', '20.00', $this->participants(), []
        );
        Assert::throws(SifException::class, fn () => $this->service()->verifyDistribution(
            $route,
            [$this->frozen(self::OLD, 1, 1001, '20.00')],
            [$this->attribution(self::OLD, 1, 1001, '20.00')],
            $this->payer(),
            self::NEW
        ), 409);
    }

    public function testThirdPartyFundOwnershipRequiresEvidence(): void
    {
        $route = $this->service()->route(
            'PACK', 60, 'DS128', '100.00', '0.00', '20.00', $this->participants(), []
        );
        $attribution = $this->attribution(self::NEW, 1, 1001, '20.00');
        $attribution['owner_ref'] = 'USOC';
        $attribution['ownership_basis'] = 'THIRD_PARTY';
        Assert::throws(SifException::class, fn () => $this->service()->verifyDistribution(
            $route,
            [$this->frozen(self::NEW, 1, 1001, '20.00')],
            [$attribution],
            $this->payer(),
            self::NEW
        ), 409);
    }
}
