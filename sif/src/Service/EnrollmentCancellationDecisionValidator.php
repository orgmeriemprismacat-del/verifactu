<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class EnrollmentCancellationDecisionValidator
{
    public function capabilities(array $snapshot): array
    {
        $available = $this->cents($snapshot['available_funds'] ?? '0.00');
        $invoiceCount = (int) ($snapshot['invoice_count'] ?? 0);

        $attributionReview = (bool) (
            $snapshot['fund_attribution_review_required'] ?? false
        );

        return [
            'economic_actions' => $attributionReview
                ? ['PENDING']
                : ($available > 0
                    ? ['RETURN', 'CREDIT', 'COMPENSATE', 'PARTIAL', 'NO_RETURN', 'PENDING']
                    : ['NO_RETURN', 'PENDING']),
            'fiscal_actions' => $invoiceCount > 0
                ? ['RECTIFICATION_COMPLETED', 'NO_FISCAL_EFFECT', 'PENDING']
                : ['NO_FISCAL_EFFECT', 'PENDING'],
            'requires_economic_decision' => $available > 0 || $attributionReview,
            'fund_attribution_review_required' => $attributionReview,
            'requires_fiscal_review' => $invoiceCount > 0,
        ];
    }

    public function validate(array $snapshot, array $input): array
    {
        $available = $this->cents($snapshot['available_funds'] ?? '0.00');
        $invoiceCount = (int) ($snapshot['invoice_count'] ?? 0);
        $economic = strtoupper(trim((string) ($input['economic_action'] ?? '')));
        $fiscal = strtoupper(trim((string) ($input['fiscal_action'] ?? '')));
        $administrativeReason = trim((string) (
            $input['administrative_reason'] ?? ''
        ));
        if ($administrativeReason === '' || mb_strlen($administrativeReason, 'UTF-8') > 80) {
            throw SifException::validation(
                'Cancellation administrative reason is required'
            );
        }

        $capabilities = $this->capabilities($snapshot);
        if (!in_array($economic, $capabilities['economic_actions'], true)) {
            throw SifException::validation('Invalid cancellation economic action for canonical funds');
        }
        if (!in_array($fiscal, $capabilities['fiscal_actions'], true)) {
            throw SifException::validation('Invalid cancellation fiscal action');
        }

        $return = $this->cents($input['return_amount'] ?? '0.00');
        $credit = $this->cents($input['credit_amount'] ?? '0.00');
        $compensation = $this->cents($input['compensation_amount'] ?? '0.00');
        $nonReturn = $this->cents($input['non_return_amount'] ?? '0.00');
        $resolved = $return + $credit + $compensation + $nonReturn;
        $targetEnrollment = (int) ($input['target_enrollment_id'] ?? 0);

        if ($economic === 'RETURN') {
            $return = $available;
            $credit = $compensation = $nonReturn = 0;
        } elseif ($economic === 'CREDIT') {
            $credit = $available;
            $return = $compensation = $nonReturn = 0;
        } elseif ($economic === 'COMPENSATE') {
            $compensation = $available;
            $return = $credit = $nonReturn = 0;
        } elseif ($economic === 'NO_RETURN') {
            $nonReturn = $available;
            $return = $credit = $compensation = 0;
        } elseif ($economic === 'PENDING') {
            $return = $credit = $compensation = $nonReturn = 0;
        } elseif ($economic === 'PARTIAL') {
            if ($available <= 0 || $resolved !== $available) {
                throw SifException::validation('Partial cancellation decision must resolve all available funds');
            }
            $parts = count(array_filter(
                [$return, $credit, $compensation, $nonReturn],
                static fn (int $value): bool => $value > 0
            ));
            if ($parts < 2) {
                throw SifException::validation('Partial cancellation decision requires at least two destinations');
            }
        }

        if ($compensation > 0 && $targetEnrollment <= 0) {
            throw SifException::validation('Cancellation compensation requires target enrollment');
        }
        if ($targetEnrollment > 0
            && $targetEnrollment === (int) ($snapshot['enrollment_id'] ?? 0)
        ) {
            throw SifException::validation('Cancellation compensation target must be another enrollment');
        }

        $economicReason = trim((string) ($input['economic_reason'] ?? ''));
        if (in_array($economic, ['NO_RETURN', 'PENDING', 'PARTIAL'], true)
            && $economicReason === ''
        ) {
            throw SifException::validation('Cancellation economic decision requires a reason');
        }

        $refundConfirmed = filter_var(
            $input['refund_confirmed'] ?? false,
            FILTER_VALIDATE_BOOL
        );
        $refundMethod = strtoupper(trim((string) (
            $input['refund_method'] ?? ''
        )));
        $refundReference = trim((string) (
            $input['refund_reference'] ?? ''
        ));
        $refundMovementDate = trim((string) (
            $input['refund_movement_date'] ?? ''
        ));

        if ($return > 0) {
            if (!$refundConfirmed) {
                throw SifException::validation(
                    'A refund decision cannot create a REFUND until the external refund is confirmed; use PENDING meanwhile'
                );
            }
            if (!in_array(
                $refundMethod,
                ['REDSYS', 'TRANSFERENCIA', 'MANUAL'],
                true
            )) {
                throw SifException::validation(
                    'Confirmed cancellation refund requires a valid refund method'
                );
            }
            if ($refundReference === '' || strlen($refundReference) > 120) {
                throw SifException::validation(
                    'Confirmed cancellation refund requires an external reference'
                );
            }
            if (!$this->validMovementDate($refundMovementDate)) {
                throw SifException::validation(
                    'Confirmed cancellation refund requires a valid movement date'
                );
            }
        }

        $classificationEvent = strtolower(trim((string) (
            $input['classification_event_uuid'] ?? ''
        )));
        $rectifyingInvoice = strtolower(trim((string) (
            $input['uuid_rectifying_invoice'] ?? ''
        )));
        $fiscalReason = trim((string) ($input['fiscal_reason'] ?? ''));

        if ($invoiceCount > 0
            && $fiscal === 'NO_FISCAL_EFFECT'
            && $classificationEvent === ''
        ) {
            throw SifException::validation(
                'Issued invoice requires UC-74 evidence before declaring no fiscal effect'
            );
        }
        if ($fiscal === 'RECTIFICATION_COMPLETED') {
            if ($rectifyingInvoice === '') {
                throw SifException::validation(
                    'Rectification completion requires rectifying invoice UUID'
                );
            }
            if ($classificationEvent === '') {
                throw SifException::validation(
                    'Rectification completion requires approved UC-74 classification event UUID'
                );
            }
        }
        if ($fiscal === 'PENDING' && $fiscalReason === '') {
            throw SifException::validation('Pending fiscal decision requires a reason');
        }

        return [
            'administrative_reason' => $administrativeReason,
            'economic_action' => $economic,
            'return_amount' => $this->money($return),
            'credit_amount' => $this->money($credit),
            'compensation_amount' => $this->money($compensation),
            'non_return_amount' => $this->money($nonReturn),
            'target_enrollment_id' => $compensation > 0 ? $targetEnrollment : null,
            'economic_reason' => $economicReason !== '' ? $economicReason : null,
            'refund_confirmed' => $return > 0 ? true : false,
            'refund_method' => $return > 0 ? $refundMethod : null,
            'refund_reference' => $return > 0 ? $refundReference : null,
            'refund_movement_date' => $return > 0 ? $refundMovementDate : null,
            'fiscal_action' => $fiscal,
            'classification_event_uuid' => $classificationEvent !== ''
                ? $classificationEvent
                : null,
            'uuid_rectifying_invoice' => $rectifyingInvoice !== ''
                ? $rectifyingInvoice
                : null,
            'fiscal_reason' => $fiscalReason !== '' ? $fiscalReason : null,
            'requires_review' => $economic === 'PENDING' || $fiscal === 'PENDING',
        ];
    }

    private function validMovementDate(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $value,
            new \DateTimeZone('Europe/Madrid')
        );

        return $date instanceof \DateTimeImmutable
            && $date->format('Y-m-d H:i:s') === $value;
    }

    private function cents(mixed $value): int
    {
        $text = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $text) !== 1) {
            throw SifException::validation('Invalid cancellation monetary value');
        }
        [$whole, $decimal] = array_pad(explode('.', $text, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($decimal, 2, '0');
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
