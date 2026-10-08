<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\GroupParticipantRemovalDecisionService;
use Prisma\Sif\Tests\Support\Assert;

final class GroupParticipantRemovalDecisionServiceTest
{
    public function testExecutableRemovalPlanRequiresCanonicalCancellationEngine(): void
    {
        $plan = (new GroupParticipantRemovalDecisionService())->plan(
            [
                'uuid_factura' =>
                    'aaaaaaaa-1111-2222-3333-bbbbbbbbbbbb',
                'participant' => [
                    'id_insc' => 751,
                    'billed' => '120.00',
                    'funds_attributed' => '120.00',
                ],
                'group' => [
                    'participants_after' => 3,
                ],
                'decision' => [
                    'fund_scope_ambiguous' => false,
                    'fund_scope_reason' => null,
                ],
            ],
            [
                'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
                'fiscal_action' => 'RECTIFY_PARTICIPANT_ONLY',
                'rectification_amount' => '-120.00',
                'refund_amount' => '120.00',
                'refund_reference' => 'RET-CANONICAL',
                'refund_movement_date' => '2030-10-02 12:00:00',
                'credit_amount' => '0.00',
                'non_refundable_amount' => '0.00',
            ]
        );

        Assert::same(true, $plan['executable']);
        Assert::same(
            'CANONICAL_CANCELLATION',
            $plan['execution_mode']
        );
        Assert::same(2, count($plan['actions']));
        Assert::same(
            'ACADEMIC_REMOVAL',
            $plan['actions'][0]['type']
        );
        Assert::same(
            'RECTIFICATION',
            $plan['actions'][1]['type']
        );
    }

    public function testAmbiguousFundScopeCannotProduceExecutableRemovalPlan(): void
    {
        $plan = (new GroupParticipantRemovalDecisionService())->plan(
            [
                'uuid_factura' => 'aaaaaaaa-1111-2222-3333-bbbbbbbbbbbb',
                'participant' => [
                    'id_insc' => 751,
                    'billed' => '120.00',
                    'funds_attributed' => '120.00',
                ],
                'group' => [
                    'participants_after' => 3,
                ],
                'decision' => [
                    'fund_scope_ambiguous' => true,
                    'fund_scope_reason' => 'INTERNAL_TRANSFER_WITHOUT_INVOICE_PROVENANCE',
                ],
            ],
            [
                'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
                'fiscal_action' => 'RECTIFY_PARTICIPANT_ONLY',
                'rectification_amount' => '-120.00',
                'refund_amount' => '120.00',
                'refund_reference' => 'RET-AMBIGUOUS',
                'refund_movement_date' => '2030-10-02 12:00:00',
                'credit_amount' => '0.00',
                'non_refundable_amount' => '0.00',
            ]
        );

        Assert::same(false, $plan['executable']);
        Assert::same('FUND_SCOPE_RECONCILIATION_REQUIRED', $plan['reason']);
        Assert::same(
            'INTERNAL_TRANSFER_WITHOUT_INVOICE_PROVENANCE',
            $plan['fund_scope_reason']
        );
        Assert::same([], $plan['actions']);
    }
}
