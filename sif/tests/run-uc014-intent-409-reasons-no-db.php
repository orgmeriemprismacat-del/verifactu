<?php
declare(strict_types=1);

/** UC-014 diagnostic-contract regression; no DB, network or payment writes. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CourseIntentDiagnosticReason;

$cases = [
    'Signed refusal recovery requires sif_dev' => 'DENIAL_DEV_SCHEMA_REQUIRED',
    'Course denial owner lock lookup unavailable' => 'DENIAL_OWNER_LOCK_UNAVAILABLE',
    'Course signed denial retirement requires source lock' => 'DENIAL_OWNER_LOCK_NOT_HELD',
    'Terminal refused course intent discovery unavailable' => 'DENIAL_DISCOVERY_UNAVAILABLE',
    'Refused course intent candidate read unavailable' => 'DENIAL_CANDIDATE_READ_UNAVAILABLE',
    'Multiple declined bank intents require operator reconciliation' => 'DENIAL_MULTIPLE_CANDIDATES',
    'Refused course bank order identity invalid' => 'DENIAL_ORDER_IDENTITY_INVALID',
    'Refused course reconciliation transaction unavailable' => 'DENIAL_TRANSACTION_UNAVAILABLE',
    'Course payment coordination record missing' => 'DENIAL_COORDINATION_RECORD_MISSING',
    'Original refused bank intent lock unavailable' => 'DENIAL_INTENT_LOCK_UNAVAILABLE',
    'Previous refused bank intent changed' => 'DENIAL_INTENT_CHANGED',
    'Frozen refused course payment source inconsistent' => 'DENIAL_FROZEN_SOURCE_MISMATCH',
    'Refused commercial operation lock unavailable' => 'DENIAL_OPERATION_LOCK_UNAVAILABLE',
    'Refused commercial operation not safe to reopen' => 'DENIAL_OPERATION_NOT_REOPENABLE',
    'Commercial intent owner scope unavailable' => 'DENIAL_COMMERCIAL_OWNER_READ_UNAVAILABLE',
    'Multiple commercial owners of signed bank refusal' => 'DENIAL_MULTIPLE_COMMERCIAL_OWNERS',
    'Competing bank order proof unavailable' => 'DENIAL_COMPETING_ORDER_READ_UNAVAILABLE',
    'Other unresolved enrollment bank result prevents retry' => 'DENIAL_COMPETING_BANK_RESULT',
    'Signed refusal retirement proof not saved' => 'DENIAL_RETIREMENT_PROOF_WRITE_FAILED',
    'Refused bank order cancellation not confirmed' => 'DENIAL_INTENT_CANCEL_NOT_CONFIRMED',
    'Refused course operation reopening not confirmed' => 'DENIAL_OPERATION_REOPEN_NOT_CONFIRMED',
    'Refused course retirement commit not confirmed' => 'DENIAL_COMMIT_NOT_CONFIRMED',
    'Signed denial retirement requires locked CURS identity' => 'DENIAL_LOCKED_IDENTITY_MISMATCH',
    'Signed bank denial is missing or ambiguous' => 'DENIAL_BANK_CALLBACK_MISSING_OR_AMBIGUOUS',
    'Signed bank result is not a coherent terminal refusal' => 'DENIAL_BANK_RESULT_NOT_FINAL_OR_MISMATCH',
    'Signed Redsys journal is incomplete or contradictory' => 'DENIAL_SIGNED_JOURNAL_CONFLICT',
    'Bank refusal has a money, fiscal or queued settlement' => 'DENIAL_SETTLEMENT_EVIDENCE_PRESENT',
    'Signed denial retirement identity inconsistent' => 'DENIAL_PROOF_IDENTITY_CHANGED',
    'Signed denial proof changed after retirement' => 'DENIAL_PROOF_MUTATED',
    'Signed refusal custody read unavailable' => 'DENIAL_CUSTODY_READ_UNAVAILABLE',
    'Signed refusal custody fetch unavailable' => 'DENIAL_CUSTODY_FETCH_UNAVAILABLE',
    'Individual READY_FOR_PAYMENT requires verified unpaid bank retirement' => 'BANK_RETIREMENT_PROOF_MISSING',
    'Individual bank retirement lacks valid immutable verification evidence' => 'BANK_RETIREMENT_PROOF_INVALID',
    'Individual retired order changed or is no longer terminal' => 'BANK_RETIREMENT_ORDER_CHANGED',
    'Verified bank retirement ledger unavailable' => 'BANK_RETIREMENT_LEDGER_UNAVAILABLE',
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
// A PHP Error at CONNECT_WEB_DB was indistinguishable from a WEB PDO
// outage because the entire service graph was constructed in that phase.
// Assert an explicit stage boundary and only fixed, non-sensitive logs.
$stages = [
    "ConnectionFactory::makeLegacy(\$config)",
    "'INIT_BANK_INTENT_SERVICE'",
    "'INIT_PRISMA_STUDENT_SERVICE'",
    "'INIT_USOC_SERVICES'",
    "'INIT_COURSE_SERVICE'",
    "'CREATE_SIF_INTENT'",
];
$previous = -1;
foreach ($stages as $stage) {
    $offset = strpos($api, $stage);
    if ($offset === false || $offset <= $previous) {
        throw new RuntimeException('Incorrect course intent runtime diagnostic phase order');
    }
    $previous = $offset;
}
foreach ([
    "'PHP_CLASS_UNAVAILABLE'",
    "'PHP_METHOD_UNAVAILABLE'",
    "'PHP_CONSTRUCTOR_ARGUMENT_MISMATCH'",
    "'PHP_RUNTIME_ERROR'",
    "' source_file='",
    "' source_line='",
    '$exception instanceof \\Error',
] as $safeDiagnostic) {
    if (!str_contains($api, $safeDiagnostic)) {
        throw new RuntimeException('Missing non-sensitive PHP runtime diagnostic marker');
    }
}
if (str_contains($api, 'error_log($exception->getMessage())')
    || str_contains($api, 'error_log($exception->getFile())')) {
    throw new RuntimeException('Course intent logs may not expose exception contents or paths');
}
$preflight = file_get_contents(dirname(__DIR__) . '/scripts/preflight-uc014-dev.php');
if (!is_string($preflight)) {
    throw new RuntimeException('UC014 DEV preflight unavailable');
}
foreach ([
    "course_intent_runtime_classes_loadable",
    "course_intent_legacy_factory_available",
    "course_intent_named_constructor_compatible",
    "course_intent_missing_runtime_classes",
] as $contract) {
    if (!str_contains($preflight, $contract)) {
        throw new RuntimeException('Missing read-only course intent bootstrap preflight');
    }
}
echo 'UC-014 fixed 409 and runtime 500 diagnostics: '
    . (count($cases) + 4 + count($stages) + 7 + 4)
    . ' checks PASS (no DB)' . PHP_EOL;
