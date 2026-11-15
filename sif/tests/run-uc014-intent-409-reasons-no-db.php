<?php
declare(strict_types=1);

/** UC-014 diagnostic-contract regression; no DB, network or payment writes. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CourseIntentDiagnosticReason;

$cases = [
    'CURS bank renewal state requires reconciliation' => 'BANK_RENEWAL_RECONCILIATION',
    'Course payment event already has a Redsys callback and requires reconciliation' => 'PRIOR_CALLBACK_RECONCILIATION',
    'Unresolved or expired course intent requires reconciliation' => 'UNRESOLVED_OR_EXPIRED_INTENT',
    'UC014 Redsys pending intent has a different confirmed fiscal recipient or payer; reconcile first' => 'FROZEN_BILLING_MISMATCH',
    'Course payment event already has a fiscal invoice or confirmed payment; reconcile before retry' => 'COMMERCIAL_EVENT_ALREADY_SETTLED',
    'Course payment commercial operation conflicts with the authoritative pending state' => 'COMMERCIAL_FROZEN_STATE_MISMATCH',
    'Course commercial operation has an inconsistent Redsys intent link; reconciliation required' => 'COMMERCIAL_INTENT_LINK_INCOHERENT',
    'Course enrollment price differs from frozen contract' => 'ENROLLMENT_CONTRACT_MISMATCH',
    'First Redsys intent has no reliable opening balance.' => 'FIRST_INTENT_OPENING_BALANCE_MISSING',
    'SIF receipts exceed the legacy paid projection.' => 'SIF_EXCEEDS_WEB_PROJECTION',
    'Enrollment fund movement is not a confirmed SIF receipt.' => 'FUND_MOVEMENT_NOT_CONFIRMED',
    'Redsys payment is not attributable to this course enrollment.' => 'CHARGE_SCOPE_MISMATCH',
    'Course inscription is already fully paid' => 'COURSE_ALREADY_PAID',
    'Requested course payment amount is outside the pending balance' => 'AMOUNT_OUTSIDE_PENDING_BALANCE',
    'Pre-SIF course payments have not been reconciled into the SIF ledger.' => 'LEGACY_PAYMENTS_UNRECONCILED',
    'Multiple unsettled course intents require reconciliation' => 'MULTIPLE_UNSETTLED_INTENTS',
    'Another unresolved course bank attempt must be reconciled before checkout' => 'OTHER_UNRESOLVED_BANK_ATTEMPT',
    'This enrollment belongs to UC130; use its confirmed commercial checkout' => 'UC130_OWNED_CHECKOUT',
    'Documentary discount is not in a payable state.' => 'DOCUMENTARY_DISCOUNT_NOT_PAYABLE',
    'Alumne PrisMa discount is not in a payable state.' => 'PRISMA_STUDENT_NOT_PAYABLE',
    'USOC commercial state and intent pointer require reconciliation' => 'USOC_INTENT_POINTER_CONFLICT',
];
foreach ($cases as $message => $expected) {
    if (CourseIntentDiagnosticReason::fromMessage($message) !== $expected) {
        throw new RuntimeException('Incorrect fixed classification for ' . $expected);
    }
}
foreach ([
    '',
    'unknown checkout error',
    "SQLSTATE[HY000]: SELECT secret WHERE document='NIF_SECRET'",
    "Something happened for order 123456789012 and user@example.org",
] as $unknown) {
    if (CourseIntentDiagnosticReason::fromMessage($unknown) !== 'SIF_BUSINESS_REJECTION') {
        throw new RuntimeException('Unsafe unknown exception classification');
    }
}
$api = file_get_contents(dirname(__DIR__) . '/public/api/redsys/course-intent.php');
if (!is_string($api)
    || !str_contains($api, 'CourseIntentDiagnosticReason::fromMessage($exception->getMessage())')
    || !str_contains($api, 'UC014_SIF_COURSE_INTENT_FAILED')
    || str_contains($api, 'error_log($exception->getMessage())')
) {
    throw new RuntimeException('SIF API must use the safe fixed classifier');
}
echo 'UC-014 fixed 409 reasons: ' . (count($cases) + 4) . ' checks PASS (no DB)' . PHP_EOL;
