<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\EnrollmentCancellationDecisionValidator;
use Prisma\Sif\Service\GroupParticipantRemovalCanonicalBridge;
use Prisma\Sif\Tests\Support\Assert;

final class GroupParticipantRemovalCanonicalBridgeTest
{
    public function testBuildsPartialCanonicalCancellationWithRectificationEvidence(): void
    {
        $decision = (new GroupParticipantRemovalCanonicalBridge())->buildDecision(
            $this->preview('120.00'),
            [
                'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
                'fiscal_action' => 'RECTIFY_PARTICIPANT_ONLY',
                'administrative_reason' => 'BAIXA_GRUP',
                'refund_amount' => '60.00',
                'refund_confirmed' => true,
                'refund_method' => 'TRANSFERENCIA',
                'refund_reference' => 'RET-UC016B-751',
                'refund_movement_date' => '2030-10-02 12:00:00',
                'credit_amount' => '40.00',
                'non_refundable_amount' => '20.00',
                'non_refundable_reason' => 'Retenció aprovada',
            ],
            [
                'uuid_rectifying_invoice' => '11111111-2222-3333-4444-555555555555',
                'classification_event_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            ]
        );

        Assert::same('PARTIAL', $decision['economic_action']);
        Assert::same('60.00', $decision['return_amount']);
        Assert::same('40.00', $decision['credit_amount']);
        Assert::same('20.00', $decision['non_return_amount']);
        Assert::same('RECTIFICATION_COMPLETED', $decision['fiscal_action']);
        Assert::same(
            '11111111-2222-3333-4444-555555555555',
            $decision['uuid_rectifying_invoice']
        );
        Assert::same(true, $decision['refund_confirmed']);
    }

    public function testBridgeOutputIsAcceptedByCanonicalCancellationValidator(): void
    {
        $bridge = new GroupParticipantRemovalCanonicalBridge();
        $decision = $bridge->buildDecision(
            $this->preview('120.00'),
            [
                'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
                'fiscal_action' => 'RECTIFY_PARTICIPANT_ONLY',
                'administrative_reason' => 'BAIXA_GRUP',
                'refund_amount' => '60.00',
                'refund_confirmed' => true,
                'refund_method' => 'TRANSFERENCIA',
                'refund_reference' => 'RET-UC016B-751-CONTRACT',
                'refund_movement_date' => '2030-10-02 12:00:00',
                'credit_amount' => '40.00',
                'non_refundable_amount' => '20.00',
                'non_refundable_reason' => 'Retenció aprovada',
            ],
            [
                'uuid_rectifying_invoice' => '11111111-2222-3333-4444-555555555555',
                'classification_event_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            ]
        );

        $validated = (new EnrollmentCancellationDecisionValidator())->validate(
            [
                'enrollment_id' => 751,
                'available_funds' => '120.00',
                'invoice_count' => 1,
                'fund_attribution_review_required' => false,
            ],
            $decision
        );

        Assert::same('PARTIAL', $validated['economic_action']);
        Assert::same('RECTIFICATION_COMPLETED', $validated['fiscal_action']);
        Assert::same('120.00', number_format(
            (float) $validated['return_amount']
            + (float) $validated['credit_amount']
            + (float) $validated['non_return_amount'],
            2,
            '.',
            ''
        ));
    }

    public function testKeepsCanonicalFiscalDecisionPendingUntilRectificationExists(): void
    {
        $decision = (new GroupParticipantRemovalCanonicalBridge())->buildDecision(
            $this->preview('120.00'),
            [
                'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
                'fiscal_action' => 'RECTIFY_PARTICIPANT_ONLY',
                'administrative_reason' => 'BAIXA_GRUP',
                'refund_amount' => '0.00',
                'credit_amount' => '0.00',
                'non_refundable_amount' => '0.00',
            ]
        );

        Assert::same('PENDING', $decision['economic_action']);
        Assert::same('PENDING', $decision['fiscal_action']);
        Assert::stringContainsString(
            'rectification',
            strtolower((string) $decision['fiscal_reason'])
        );
    }

    public function testMapsApprovedNoFiscalEffectWithUc74Evidence(): void
    {
        $decision = (new GroupParticipantRemovalCanonicalBridge())->buildDecision(
            $this->preview('0.00'),
            [
                'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
                'fiscal_action' => 'NO_RECTIFICATION_APPROVED',
                'administrative_reason' => 'BAIXA_GRUP',
                'refund_amount' => '0.00',
                'credit_amount' => '0.00',
                'non_refundable_amount' => '0.00',
            ],
            [
                'classification_event_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            ]
        );

        Assert::same('NO_RETURN', $decision['economic_action']);
        Assert::same('NO_FISCAL_EFFECT', $decision['fiscal_action']);
        Assert::same(
            'Sense fons atribuïts disponibles segons el ledger SIF',
            $decision['economic_reason']
        );
        Assert::same(
            'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            $decision['classification_event_uuid']
        );
    }

    public function testRejectsCanonicalHandoffWhenRemainingGroupMustBeRepriced(): void
    {
        Assert::throws(
            SifException::class,
            function (): void {
                (new GroupParticipantRemovalCanonicalBridge())->buildDecision(
                    $this->preview('120.00'),
                    [
                        'repricing_policy' => 'REPRICE_REMAINING_SEPARATELY',
                        'fiscal_action' => 'REVIEW_REQUIRED',
                        'administrative_reason' => 'BAIXA_GRUP',
                        'refund_amount' => '0.00',
                        'credit_amount' => '0.00',
                        'non_refundable_amount' => '0.00',
                    ]
                );
            },
            409
        );
    }

    public function testRejectsCanonicalHandoffWhenFundProvenanceIsAmbiguous(): void
    {
        $preview = $this->preview('120.00');
        $preview['decision'] = [
            'fund_scope_ambiguous' => true,
            'fund_scope_reason' => 'INTERNAL_TRANSFER_WITHOUT_INVOICE_PROVENANCE',
        ];

        Assert::throws(
            SifException::class,
            function () use ($preview): void {
                (new GroupParticipantRemovalCanonicalBridge())->buildDecision(
                    $preview,
                    [
                        'repricing_policy' => 'KEEP_EXISTING_MEMBER_PRICES',
                        'fiscal_action' => 'REVIEW_REQUIRED',
                        'administrative_reason' => 'BAIXA_GRUP',
                        'refund_amount' => '0.00',
                        'credit_amount' => '0.00',
                        'non_refundable_amount' => '0.00',
                    ]
                );
            },
            409
        );
    }

    public function testRejectsNonExactMonetaryInputs(): void
    {
        foreach ([1.005, 1.2, '1,20', '1e2', '1.005', '-1.00', null] as $value) {
            $preview = $this->preview('120.00');
            $preview['participant']['funds_attributed'] = $value;
            Assert::throws(SifException::class, static function () use ($preview): void {
                (new GroupParticipantRemovalCanonicalBridge())->buildDecision($preview, [
                    'repricing_policy'=>'KEEP_EXISTING_MEMBER_PRICES',
                    'fiscal_action'=>'REVIEW_REQUIRED',
                ]);
            }, 422);
        }
    }

    public function testRejectsMalformedFiscalEvidence(): void
    {
        foreach (['RECTIFY_PARTICIPANT_ONLY'=>'uuid_rectifying_invoice', 'NO_RECTIFICATION_APPROVED'=>'classification_event_uuid'] as $action=>$key) {
            Assert::throws(SifException::class, static function () use ($action, $key): void {
                (new GroupParticipantRemovalCanonicalBridge())->buildDecision([
                    'participant'=>['funds_attributed'=>'0.00'],
                ], [
                    'repricing_policy'=>'KEEP_EXISTING_MEMBER_PRICES',
                    'fiscal_action'=>$action,
                ], [$key=>'not-a-uuid']);
            },422);
        }
    }

    public function testRectificationWithoutClassificationStaysPending(): void
    {
        $decision = (new GroupParticipantRemovalCanonicalBridge())->buildDecision(
            $this->preview('0.00'), [
                'repricing_policy'=>'KEEP_EXISTING_MEMBER_PRICES',
                'fiscal_action'=>'RECTIFY_PARTICIPANT_ONLY',
            ], ['uuid_rectifying_invoice'=>'11111111-2222-3333-4444-555555555555']
        );
        Assert::same('PENDING', $decision['fiscal_action']);
        Assert::stringContainsString('UC-74', $decision['fiscal_reason']);
    }

    private function preview(string $funds): array
    {
        return [
            'uuid_factura' => 'aaaaaaaa-1111-2222-3333-bbbbbbbbbbbb',
            'participant' => [
                'id_insc' => 751,
                'billed' => '120.00',
                'funds_attributed' => $funds,
            ],
        ];
    }
}
