<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\MoneyTrailGraphPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class MoneyTrailGraphPolicyTest
{
    public function testPackFundingCanBeSplitAcrossCourseChangeRefundAndCredit(): void
    {
        $nodes = [
            $this->node(1, 'a', 'EXTERNAL_ALLOCATION', '120.00', null, 11, 'invoice-pack', 'payment-1'),
            $this->node(2, 'b', 'EXTERNAL_ALLOCATION', '90.00', null, 12, 'invoice-pack', 'payment-1'),
            $this->node(3, 'transfer', 'INTERNAL_TRANSFER', '50.00', 11, 13),
            $this->node(4, 'refund', 'REFUND_EXIT', '40.00', 11, null, 'invoice-pack', 'refund-1'),
            $this->node(5, 'credit', 'CREDIT_CREATE', '30.00', 11),
        ];
        $links = [
            $this->link('transfer', 'a', '50.00'),
            $this->link('refund', 'a', '40.00'),
            $this->link('credit', 'a', '30.00'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect($nodes, $links);
        Assert::same('GRAPH_AMOUNTS_ONLY', $result['classification']);
        Assert::same([], $result['issues']);
        Assert::same(['a'], $result['refund_source_movement_uuids']['refund']);
        Assert::same(false, $result['payer_identity_verified']);
    }

    public function testUsocRefundIsRejectedWhenConsumingEntityInvoiceLot(): void
    {
        $nodes = [
            $this->node(1, 'student', 'EXTERNAL_ALLOCATION', '75.00', null, 880, 'invoice-student', 'payment-student'),
            $this->node(2, 'entity', 'EXTERNAL_ALLOCATION', '25.00', null, 880, 'invoice-entity', 'payment-entity'),
            $this->node(3, 'refund', 'REFUND_EXIT', '25.00', 880, null, 'invoice-student', 'refund-student'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect(
            $nodes, [$this->link('refund', 'entity', '25.00')]
        );
        Assert::same('REVIEW_REQUIRED', $result['classification']);
        Assert::same(['REFUND_CONSUMES_OTHER_INVOICE_FUNDS'], $result['issues']);
    }

    public function testSuccessiveCourseChangePreservesOriginalPhysicalPayment(): void
    {
        $nodes = [
            $this->node(1, 'origin', 'EXTERNAL_ALLOCATION', '100.00', null, 10, 'invoice-a', 'payment-a'),
            $this->node(2, 'a-to-b', 'INTERNAL_TRANSFER', '80.00', 10, 11),
            $this->node(3, 'b-to-c', 'INTERNAL_TRANSFER', '60.00', 11, 12),
            $this->node(4, 'refund-c', 'REFUND_EXIT', '40.00', 12, null, 'invoice-c', 'payment-refund-c'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect($nodes, [
            $this->link('a-to-b', 'origin', '80.00'),
            $this->link('b-to-c', 'a-to-b', '60.00'),
            $this->link('refund-c', 'b-to-c', '40.00'),
        ]);
        Assert::same(['origin'], $result['refund_source_movement_uuids']['refund-c']);
        // Strict root-invoice matching is an ownership flag, not proof that
        // a legitimate A→B→C authorization did not exist. It needs review.
        Assert::same(['REFUND_CONSUMES_OTHER_INVOICE_FUNDS'], $result['issues']);
    }

    public function testSourceCannotFundTwoRefundsThatExceedItsValue(): void
    {
        $nodes = [
            $this->node(1, 'origin', 'EXTERNAL_ALLOCATION', '100.00', null, 10, 'invoice-a', 'pay-a'),
            $this->node(2, 'refund-1', 'REFUND_EXIT', '70.00', 10, null, 'invoice-a', 'refund-1'),
            $this->node(3, 'refund-2', 'REFUND_EXIT', '50.00', 10, null, 'invoice-a', 'refund-2'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect($nodes, [
            $this->link('refund-1', 'origin', '70.00'),
            $this->link('refund-2', 'origin', '50.00'),
        ]);
        Assert::same(['SOURCE_OVERCONSUMED'], $result['issues']);
    }

    public function testConsumerWithoutMatchingSourceIsIncomplete(): void
    {
        $nodes = [
            $this->node(1, 'origin', 'EXTERNAL_ALLOCATION', '100.00', null, 10, 'invoice-a', 'pay-a'),
            $this->node(2, 'refund', 'REFUND_EXIT', '25.00', 10, null, 'invoice-a', 'refund'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect($nodes, []);
        Assert::same([
            'CONSUMPTION_NOT_FULLY_BACKED',
            'CONSUMPTION_WITHOUT_ROOT',
        ], $result['issues']);
    }

    public function testGiftOrCreditValueCannotProveRefundOwnership(): void
    {
        $nodes = [
            $this->node(1, 'value', 'COMPENSATION_ALLOCATION', '50.00', null, 88),
            $this->node(2, 'refund', 'REFUND_EXIT', '20.00', 88, null, 'invoice-dest', 'refund-dest'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect($nodes, [
            $this->link('refund', 'value', '20.00'),
        ]);
        Assert::same(['REFUND_CREDIT_OR_GIFT_OWNER_NOT_VERIFIED'], $result['issues']);
    }

    public function testCannotUseMoneyFromAnotherEnrollmentEvenWhenAmountsMatch(): void
    {
        $nodes = [
            $this->node(1, 'a', 'EXTERNAL_ALLOCATION', '25.00', null, 100, 'invoice-a', 'payment-a'),
            $this->node(2, 'refund', 'REFUND_EXIT', '25.00', 200, null, 'invoice-a', 'refund-a'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect($nodes, [
            $this->link('refund', 'a', '25.00'),
        ]);
        Assert::same(['PROVENANCE_ENROLLMENT_MISMATCH'], $result['issues']);
    }

    public function testReversalCannotLeaveOriginalConsumptionDoubleCounted(): void
    {
        $nodes = [
            $this->node(1, 'a', 'EXTERNAL_ALLOCATION', '100.00', null, 10, 'invoice-a', 'pay-a'),
            $this->node(2, 'transfer', 'INTERNAL_TRANSFER', '40.00', 10, 11),
            $this->node(3, 'reverse', 'REVERSAL', '40.00', null, null, null, null, 'transfer'),
            $this->node(4, 'refund', 'REFUND_EXIT', '100.00', 10, null, 'invoice-a', 'refund-a'),
        ];
        $result = (new MoneyTrailGraphPolicy())->inspect($nodes, [
            $this->link('transfer', 'a', '40.00'),
            $this->link('refund', 'a', '100.00'),
        ]);
        Assert::same([], $result['issues']);
    }

    private function node(
        int $id,
        string $uuid,
        string $type,
        string $amount,
        ?int $source,
        ?int $destination = null,
        ?string $invoice = null,
        ?string $payment = null,
        ?string $reverses = null
    ): array {
        return [
            'ID' => $id,
            'UUID_MOVEMENT' => $uuid,
            'MOVEMENT_TYPE' => $type,
            'IMPORT' => $amount,
            'CURRENCY' => 'EUR',
            'ID_INSC_ORIGEN' => $source,
            'ID_INSC_DESTI' => $destination,
            'UUID_FACTURA' => $invoice,
            'UUID_PAYMENT' => $payment,
            'REVERSES_UUID_MOVEMENT' => $reverses,
        ];
    }

    private function link(string $consumer, string $source, string $amount): array
    {
        return [
            'UUID_MOVEMENT' => $consumer,
            'UUID_SOURCE_MOVEMENT' => $source,
            'IMPORT' => $amount,
        ];
    }
}
