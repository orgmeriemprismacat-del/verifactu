<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Fixed, non-sensitive reason codes for internal UC-014 checkout failures.
 * Never log the raw exception message: it may contain financial/personal context.
 * The mapping is diagnostic only; it MUST NOT authorize a new Redsys attempt.
 */
final class CourseIntentDiagnosticReason
{
    public static function fromMessage(string $message): string
    {
        return match ($message) {
            'Course checkout is already being prepared' => 'SOURCE_LOCK_BUSY',
            'Course inscription missing, excluded or ambiguous for IDPAG' => 'ENROLLMENT_NOT_UNIQUE',
            'Legacy course not found for inscription' => 'COURSE_NOT_FOUND',
            'Legacy original IDPAG source is missing or ambiguous' => 'LEGACY_IDPAG_NOT_UNIQUE',
            'This enrollment belongs to UC130; use its confirmed commercial checkout' => 'UC130_OWNED_CHECKOUT',
            'UC130 legacy source database authority mismatch' => 'UC130_DB_AUTHORITY_MISMATCH',
            'Multiple unsettled course intents require reconciliation' => 'MULTIPLE_UNSETTLED_INTENTS',
            'Multiple unresolved enrollment bank attempts require reconciliation' => 'MULTIPLE_BANK_ATTEMPTS',
            'Another unresolved course bank attempt must be reconciled before checkout' => 'OTHER_UNRESOLVED_BANK_ATTEMPT',
            'Course retry does not match persisted SIF intent' => 'RETRY_INTENT_MISMATCH',
            'Unresolved or expired course intent requires reconciliation' => 'UNRESOLVED_OR_EXPIRED_INTENT',
            'Stored course bank intent expired or has an invalid UTC deadline' => 'STORED_INTENT_EXPIRED',
            'Course payment intent is not pending and requires reconciliation before retry' => 'PRIOR_INTENT_NOT_PENDING',
            'Redsys payment intent is not pending; reconcile before retry' => 'REDSYS_INTENT_NOT_PENDING',
            'Redsys payment intent expired and requires reconciliation before retry' => 'REDSYS_INTENT_EXPIRED',
            'Course payment event already has a Redsys callback and requires reconciliation' => 'PRIOR_CALLBACK_RECONCILIATION',
            'Course payment event is already linked to another Redsys order' => 'PRIOR_ORDER_CONFLICT',
            'CURS bank renewal state requires reconciliation' => 'BANK_RENEWAL_RECONCILIATION',
            'Course commercial operation references a missing Redsys intent' => 'COMMERCIAL_INTENT_MISSING',
            'Existing Redsys intent conflicts with the staged course payment event' => 'COMMERCIAL_INTENT_MISMATCH',
            'Pending course intent snapshot is unavailable' => 'PENDING_SNAPSHOT_MISSING',
            'Pending course intent lacks original billing confirmation' => 'PENDING_BILLING_MISSING',
            'UC014 Redsys pending intent has a different confirmed fiscal recipient or payer; reconcile first' => 'FROZEN_BILLING_MISMATCH',
            'Course retry changed the original prior-invoice collection route' => 'PRIOR_INVOICE_ROUTE_MISMATCH',
            'Course payment event already has a fiscal invoice or confirmed payment; reconcile before retry' => 'COMMERCIAL_EVENT_ALREADY_SETTLED',
            'Course payment commercial operation conflicts with the authoritative pending state' => 'COMMERCIAL_FROZEN_STATE_MISMATCH',
            'Course commercial operation has an inconsistent Redsys intent link; reconciliation required' => 'COMMERCIAL_INTENT_LINK_INCOHERENT',
            'Course intent cannot link to an ineligible commercial operation' => 'COMMERCIAL_INTENT_LINK_DENIED',
            'Course commercial participant conflicts with the authoritative snapshot' => 'COMMERCIAL_PARTICIPANT_MISMATCH',
            'Course commercial line conflicts with the authoritative snapshot' => 'COMMERCIAL_LINE_MISMATCH',
            'Course receipt exceeds frozen commercial balance' => 'COMMERCIAL_FROZEN_BALANCE_EXCEEDED',
            'Course enrollment price differs from frozen contract' => 'ENROLLMENT_CONTRACT_MISMATCH',
            'First Redsys intent has no reliable opening balance.' => 'FIRST_INTENT_OPENING_BALANCE_MISSING',
            'SIF receipts exceed the legacy paid projection.' => 'SIF_EXCEEDS_WEB_PROJECTION',
            'Enrollment fund movement is not a confirmed SIF receipt.' => 'FUND_MOVEMENT_NOT_CONFIRMED',
            'Redsys payment is not attributable to this course enrollment.' => 'CHARGE_SCOPE_MISMATCH',
            'Course bank ledger result is unavailable' => 'COURSE_LEDGER_RESULT_UNAVAILABLE',
            'Course bank ledger cannot be verified' => 'COURSE_LEDGER_UNVERIFIABLE',
            'Course inscription is already fully paid' => 'COURSE_ALREADY_PAID',
            'Requested course payment amount is outside the pending balance' => 'AMOUNT_OUTSIDE_PENDING_BALANCE',
            'Partial payment is not enabled for this course inscription' => 'PARTIAL_PAYMENT_DISABLED',
            'Course installment exceeds the reconciled SIF pending balance.' => 'INSTALLMENT_EXCEEDS_SIF_BALANCE',
            'Course payment total differs from the SIF frozen obligation; fiscal review required.' => 'FROZEN_OBLIGATION_MISMATCH',
            'Pre-SIF course payments have not been reconciled into the SIF ledger.' => 'LEGACY_PAYMENTS_UNRECONCILED',
            'Legacy paid amount differs from confirmed SIF enrollment funds; reconcile before another Redsys order.' => 'LEGACY_SIF_BALANCE_MISMATCH',
            'Course has a transfer, refund or reversal requiring SIF balance reconciliation.' => 'TRANSFER_REFUND_RECONCILIATION',
            'SIF payment has an unallocated amount or a reversal; reconcile before checkout.' => 'UNALLOCATED_OR_REVERSED_PAYMENT',
            'Redsys intent conflicts with invoice-before-payment enrollment coverage' => 'PRIOR_INVOICE_COVERAGE_CONFLICT',
            'Special course checkout with pre-issued invoice requires reconciliation' => 'SPECIAL_PRIOR_INVOICE_RECONCILIATION',
            'Preissued invoice has unresolved payment movement' => 'PREISSUED_INVOICE_MOVEMENT_UNRESOLVED',
            'Requested Redsys amount exceeds preissued invoice pending balance' => 'PREISSUED_INVOICE_BALANCE_EXCEEDED',
            'Documentary discount is not in a payable state.' => 'DOCUMENTARY_DISCOUNT_NOT_PAYABLE',
            'Alumne PrisMa discount is not in a payable state.' => 'PRISMA_STUDENT_NOT_PAYABLE',
            'Existing course bank intent is not reconciled; no new fiscal checkout allowed' => 'PRISMA_STUDENT_INTENT_UNRECONCILED',
            'Previous course bank intent is not payable; reconcile its terminal or review state' => 'PRISMA_STUDENT_PREVIOUS_INTENT',
            'USOC discount is not in a payable state' => 'USOC_NOT_PAYABLE',
            'USOC commercial state and intent pointer require reconciliation' => 'USOC_INTENT_POINTER_CONFLICT',
            default => 'SIF_BUSINESS_REJECTION',
        };
    }
}
