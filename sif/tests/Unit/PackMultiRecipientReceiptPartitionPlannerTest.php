<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackMultiRecipientReceiptPartitionPlanner;
use Prisma\Sif\Tests\Support\Assert;

final class PackMultiRecipientReceiptPartitionPlannerTest
{
    private const OPERATION = '11111111-1111-4111-8111-111111111111';
    private const OLD_INVOICE = '22222222-2222-4222-8222-222222222222';

    private function scope(): array
    {
        return [
            [
                'id_insc' => 703,
                'uuid_line' => 'aaaa0003-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'recipient_key' => 'NIF:B12345678',
                'invoice_uuid' => null, 'invoice_state' => 'NOT_ISSUED',
                'issue_order' => null, 'pending_amount' => '0.60',
                'coverage_status' => 'LOCKED_RECONCILED',
            ],
            [
                'id_insc' => 701,
                'uuid_line' => 'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'recipient_key' => 'NIF:12345678Z',
                'invoice_uuid' => self::OLD_INVOICE,
                'invoice_state' => 'ISSUED_F1_UNRECTIFIED',
                'issue_order' => 18, 'pending_amount' => '0.10',
                'coverage_status' => 'LOCKED_RECONCILED',
            ],
            [
                'id_insc' => 702,
                'uuid_line' => 'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'recipient_key' => 'NIF:12345678Z',
                'invoice_uuid' => null, 'invoice_state' => 'NOT_ISSUED',
                'issue_order' => null, 'pending_amount' => '0.30',
                'coverage_status' => 'LOCKED_RECONCILED',
            ],
        ];
    }

    private function plan(array $scope, string $amount = '0.70'): array
    {
        return PackMultiRecipientReceiptPartitionPlanner::plan(
            self::OPERATION, 940, '123456789012', $amount, $scope
        );
    }

    public function testOneChargeExistingAndNewInvoicesInEnrollmentOrder(): void
    {
        $result = $this->plan($this->scope());
        Assert::same(1, $result['required_charge_count']);
        Assert::same('0.70', $result['receipt_amount']);
        Assert::same('0.00', $result['unallocated_amount']);
        Assert::same([701, 702, 703], array_column($result['enrollment_allocations'], 'id_insc'));
        Assert::same(self::OLD_INVOICE, $result['existing_invoice_allocations'][0]['uuid_factura']);
        Assert::same('0.10', $result['existing_invoice_allocations'][0]['amount']);
        Assert::same(2, count($result['new_invoice_partitions']));
        Assert::same('0.30', $result['new_invoice_partitions'][0]['amount']);
        Assert::same('0.30', $result['new_invoice_partitions'][1]['amount']);
        Assert::same([702], $result['new_invoice_partitions'][0]['inscription_ids']);
        Assert::same([703], $result['new_invoice_partitions'][1]['inscription_ids']);
    }

    public function testEarlyPartialReceiptCannotJumpEarlierEnrollment(): void
    {
        $result = $this->plan($this->scope(), '0.15');
        Assert::same([701, 702], array_column($result['enrollment_allocations'], 'id_insc'));
        Assert::same('0.10', $result['existing_invoice_allocations'][0]['amount']);
        Assert::same('0.05', $result['new_invoice_partitions'][0]['amount']);
        Assert::same(1, count($result['new_invoice_partitions']));
    }

    public function testInvoiceIdempotencyKeysStableAndRecipientSpecific(): void
    {
        $first = $this->plan($this->scope());
        $second = $this->plan(array_reverse($this->scope()));
        Assert::same($first, $second);
        $parts = $first['new_invoice_partitions'];
        if ($parts[0]['invoice_idempotency_key'] === $parts[1]['invoice_idempotency_key']) {
            throw new \RuntimeException('Different recipients share one F1 idempotency key');
        }
        if (str_contains($parts[0]['invoice_idempotency_key'], '12345678Z')) {
            throw new \RuntimeException('Sensitive fiscal document exposed in idempotency key');
        }
    }

    public function testOverpaymentAndUntrustedCoverageFailClosed(): void
    {
        Assert::throws(SifException::class, fn () =>
            $this->plan($this->scope(), '1.01'), 409);
        $scope = $this->scope();
        $scope[0]['coverage_status'] = 'REVIEW';
        Assert::throws(SifException::class, fn () => $this->plan($scope), 409);
    }

    public function testDuplicateCoverageAndCrossRecipientInvoiceFailClosed(): void
    {
        $scope = $this->scope();
        $scope[] = $scope[0];
        Assert::throws(SifException::class, fn () => $this->plan($scope), 409);
        $scope = $this->scope();
        $scope[0]['invoice_uuid'] = self::OLD_INVOICE;
        $scope[0]['invoice_state'] = 'ISSUED_F1_UNRECTIFIED';
        $scope[0]['issue_order'] = 19;
        Assert::throws(SifException::class, fn () => $this->plan($scope), 409);
    }

    public function testCommercialLineCannotChangeRecipientOrEnrollment(): void
    {
        $scope = $this->scope();
        // An already invoiced commercial line cannot be re-used for
        // another recipient's unissued enrollment.
        $scope[0]['uuid_line'] = $scope[1]['uuid_line'];
        Assert::throws(SifException::class, fn () => $this->plan($scope), 409);

        $scope = $this->scope();
        $scope[0]['recipient_key'] = 'NIF:12345678Z';
        $scope[0]['invoice_uuid'] = null;
        $scope[0]['invoice_state'] = 'NOT_ISSUED';
        $scope[0]['issue_order'] = null;
        $scope[0]['id_insc'] = 702;
        Assert::throws(SifException::class, fn () => $this->plan($scope), 409);
    }

    public function testInvalidFiscalStateAndExtraPrecisionFailClosed(): void
    {
        $scope = $this->scope();
        $scope[1]['invoice_state'] = 'RECTIFIED';
        Assert::throws(SifException::class, fn () => $this->plan($scope), 409);
        $scope = $this->scope();
        $scope[0]['pending_amount'] = '0.601';
        Assert::throws(SifException::class, fn () => $this->plan($scope), 422);
    }

    public function testRejectsNonCanonicalOrForeignRecipientKeysBeforePlanning(): void
    {
        // UC-087's enabled NIF field is exactly 9 ASCII alphanumerics.
        // IDOtro classification is not enabled for multi-recipient PACK.
        foreach ([
            'NIF:ABCDE',
            'NIF:ABCDEFGHIJ',
            'NIF:12345678',
            'NIF:1234567890',
            'NIF:1234 678Z',
            'NIF:12345678z',
            'IDOtro:12345678Z',
        ] as $invalid) {
            $scope = $this->scope();
            $scope[0]['recipient_key'] = $invalid;
            Assert::throws(SifException::class, fn () => $this->plan($scope), 422);
        }
        $valid = $this->plan($this->scope());
        Assert::same('NIF:B12345678', $valid['new_invoice_partitions'][1]['recipient_key']);
        Assert::same(1, $valid['required_charge_count']);
    }

    public function testSingleRecipientMustUseExistingRoute(): void
    {
        $scope = $this->scope();
        $scope[0]['recipient_key'] = 'NIF:12345678Z';
        Assert::throws(SifException::class, fn () => $this->plan($scope), 409);
    }
}
