<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class GroupParticipantRemovalCanonicalBridge
{
    public function buildDecision(array $groupPreview, array $groupDecision, array $evidence = []): array
    {
        $participant = $groupPreview['participant'] ?? null;
        if (!is_array($participant)) {
            throw SifException::validation('Invalid group participant removal preview');
        }

        $decisionContext = $groupPreview['decision'] ?? [];
        if (is_array($decisionContext)
            && ($decisionContext['fund_scope_ambiguous'] ?? false) === true
        ) {
            throw SifException::conflict(
                'Group participant fund provenance must be reconciled before canonical cancellation'
            );
        }

        $repricing = strtoupper(trim((string) ($groupDecision['repricing_policy'] ?? '')));
        if ($repricing === 'REPRICE_REMAINING_SEPARATELY') {
            throw SifException::conflict(
                'Group repricing must be classified and completed before canonical participant cancellation'
            );
        }
        if ($repricing !== 'KEEP_EXISTING_MEMBER_PRICES') {
            throw SifException::validation('Explicit supported group repricing policy is required');
        }

        $available = $this->cents(array_key_exists('funds_attributed', $participant) ? $participant['funds_attributed'] : '0.00');
        $refund = $this->cents(array_key_exists('refund_amount', $groupDecision) ? $groupDecision['refund_amount'] : '0.00');
        $credit = $this->cents(array_key_exists('credit_amount', $groupDecision) ? $groupDecision['credit_amount'] : '0.00');
        $nonReturn = $this->cents(array_key_exists('non_refundable_amount', $groupDecision) ? $groupDecision['non_refundable_amount'] : '0.00');
        $compensation = $this->cents(array_key_exists('compensation_amount', $groupDecision) ? $groupDecision['compensation_amount'] : '0.00');

        $resolved = $refund + $credit + $nonReturn + $compensation;
        if ($resolved > $available) {
            throw SifException::conflict(
                'Group cancellation dispositions exceed participant attributed funds'
            );
        }

        $economicAction = $this->economicAction(
            $available,
            $refund,
            $credit,
            $compensation,
            $nonReturn
        );

        $administrativeReason = trim((string) (
            $groupDecision['administrative_reason']
            ?? $groupDecision['reason']
            ?? 'BAIXA_PARTICIPANT_GRUP'
        ));
        if ($administrativeReason === '') {
            throw SifException::validation('Group cancellation administrative reason is required');
        }

        $economicReason = trim((string) (
            $groupDecision['economic_reason']
            ?? $groupDecision['non_refundable_reason']
            ?? ''
        ));

        $fiscal = strtoupper(trim((string) ($groupDecision['fiscal_action'] ?? '')));
        [$canonicalFiscal, $classificationEvent, $rectifyingInvoice, $fiscalReason]
            = $this->fiscalEvidence($fiscal, $groupDecision, $evidence);

        $decision = [
            'administrative_reason' => $administrativeReason,
            'economic_action' => $economicAction,
            'return_amount' => $this->amount($refund),
            'credit_amount' => $this->amount($credit),
            'compensation_amount' => $this->amount($compensation),
            'non_return_amount' => $this->amount($nonReturn),
            'economic_reason' => $economicReason,
            'fiscal_action' => $canonicalFiscal,
        ];

        $targetEnrollment = (int) (
            $groupDecision['target_enrollment_id']
            ?? $evidence['target_enrollment_id']
            ?? 0
        );
        if ($compensation > 0) {
            if ($targetEnrollment <= 0) {
                throw SifException::validation(
                    'Group cancellation compensation requires target enrollment'
                );
            }
            $decision['target_enrollment_id'] = $targetEnrollment;
        }

        if ($refund > 0) {
            $decision['refund_confirmed'] = filter_var(
                $groupDecision['refund_confirmed']
                    ?? $evidence['refund_confirmed']
                    ?? false,
                FILTER_VALIDATE_BOOL
            );
            $decision['refund_method'] = strtoupper(trim((string) (
                $groupDecision['refund_method']
                ?? $evidence['refund_method']
                ?? ''
            )));
            $decision['refund_reference'] = trim((string) (
                $groupDecision['refund_reference']
                ?? $evidence['refund_reference']
                ?? ''
            ));
            $decision['refund_movement_date'] = trim((string) (
                $groupDecision['refund_movement_date']
                ?? $evidence['refund_movement_date']
                ?? ''
            ));
        }

        if ($classificationEvent !== null) {
            $decision['classification_event_uuid'] = $classificationEvent;
        }
        if ($rectifyingInvoice !== null) {
            $decision['uuid_rectifying_invoice'] = $rectifyingInvoice;
        }
        if ($fiscalReason !== null) {
            $decision['fiscal_reason'] = $fiscalReason;
        }

        if ($economicAction === 'PENDING' && $economicReason === '') {
            $decision['economic_reason'] =
                'UC-016B group participant funds remain pending explicit disposition';
        }
        if ($economicAction === 'PARTIAL' && $economicReason === '') {
            $decision['economic_reason'] =
                'UC-016B participant funds distributed among multiple approved destinations';
        }
        if ($economicAction === 'NO_RETURN' && $decision['economic_reason'] === '') {
            if ($available === 0) {
                $decision['economic_reason'] =
                    'Sense fons atribuïts disponibles segons el ledger SIF';
            } else {
                throw SifException::validation(
                    'Non-return group cancellation requires an explicit economic reason'
                );
            }
        }

        return $decision;
    }

    private function economicAction(
        int $available,
        int $refund,
        int $credit,
        int $compensation,
        int $nonReturn
    ): string {
        $parts = array_values(array_filter(
            [
                'RETURN' => $refund,
                'CREDIT' => $credit,
                'COMPENSATE' => $compensation,
                'NO_RETURN' => $nonReturn,
            ],
            static fn (int $value): bool => $value > 0
        ));

        $resolved = $refund + $credit + $compensation + $nonReturn;
        if ($resolved < $available) {
            return 'PENDING';
        }
        if ($resolved === 0) {
            return $available === 0 ? 'NO_RETURN' : 'PENDING';
        }
        if (count($parts) > 1) {
            return 'PARTIAL';
        }
        if ($refund > 0) {
            return 'RETURN';
        }
        if ($credit > 0) {
            return 'CREDIT';
        }
        if ($compensation > 0) {
            return 'COMPENSATE';
        }

        return 'NO_RETURN';
    }

    private function fiscalEvidence(
        string $fiscal,
        array $decision,
        array $evidence
    ): array {
        if ($fiscal === 'RECTIFY_PARTICIPANT_ONLY') {
            $uuid = strtolower(trim((string) (
                $evidence['uuid_rectifying_invoice']
                ?? $decision['uuid_rectifying_invoice']
                ?? ''
            )));
            if ($uuid === '') {
                return [
                    'PENDING',
                    null,
                    null,
                    'UC-016B participant rectification must be completed before academic cancellation',
                ];
            }

            $this->assertEvidenceUuid($uuid);
            $event = strtolower(trim((string) (
                $evidence['classification_event_uuid']
                ?? $decision['classification_event_uuid']
                ?? ''
            )));
            if ($event === '') {
                return [
                    'PENDING', null, $uuid,
                    'UC-016B rectification requires approved UC-74 classification evidence',
                ];
            }
            $this->assertEvidenceUuid($event);
            return ['RECTIFICATION_COMPLETED', $event, $uuid, null];
        }

        if ($fiscal === 'NO_RECTIFICATION_APPROVED') {
            $event = strtolower(trim((string) (
                $evidence['classification_event_uuid']
                ?? $decision['classification_event_uuid']
                ?? ''
            )));
            if ($event === '') {
                return [
                    'PENDING',
                    null,
                    null,
                    'UC-016B requires UC-74 evidence before declaring no fiscal effect',
                ];
            }

            $this->assertEvidenceUuid($event);
            return ['NO_FISCAL_EFFECT', $event, null, null];
        }

        if ($fiscal === 'REVIEW_REQUIRED') {
            return [
                'PENDING',
                null,
                null,
                trim((string) (
                    $decision['fiscal_reason']
                    ?? 'UC-016B fiscal review required'
                )),
            ];
        }

        throw SifException::validation('Unsupported group participant fiscal action');
    }

    private function assertEvidenceUuid(string $uuid): void
    {
        if (preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('Invalid UC-016B canonical fiscal evidence UUID');
        }
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid UC-016B canonical bridge monetary value');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation('Invalid UC-016B canonical bridge monetary value');
        }
        if ($cents < 0) {
            throw SifException::validation('Negative UC-016B canonical bridge monetary value');
        }
        return $cents;
    }

    private function amount(int $cents): string
    {
        return DecimalAmount::format($cents);
    }
}
