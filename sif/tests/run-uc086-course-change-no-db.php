<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !extension_loaded('mbstring')) { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/RedsysCallbackAuditFixture.php';
require __DIR__ . '/Support/CourseChangeAuditFixture.php';
use Prisma\Sif\Repository\{CourseChangeRepository, EnrollmentFundMovementRepository, OperationalEventRepository};
use Prisma\Sif\Service\{CourseChangeEconomicExecutionService, ManualRefundService, CreditBalanceService, CourseChangeFundReconciliationService, CourseChangeTargetInvoiceBindingService};
use Prisma\Sif\Tests\Support\{CallbackAuditPdo, CallbackAuditFaultWriter};

$preview = ['source_funds' => ['provenance' => 'SIF_INVOICE_RECONCILABLE'], 'invoices' => [],
    'impact' => ['paid_amount' => '10.00', 'target_total' => '10.00'],
    'invoice' => ['uuid_factura' => '44444444-4444-4444-8444-444444444444', 'billing_name' => 'DO_NOT_LOG_NAME', 'billing_nif' => 'DO_NOT_LOG_NIF']];
$event = ['STATUS' => 'ECONOMIC_PENDING', 'TARGET_ENROLLMENT_ID' => 8, 'PREVIEW_JSON' => json_encode($preview),
    'CORRELATION_ID' => 'course-correlation', 'SOURCE_ENROLLMENT_ID' => 7];
$input = ['refund' => ['confirmed' => true, 'reference' => 'DO_NOT_LOG_REFERENCE', 'movement_date' => '2026-10-16', 'method' => 'MANUAL']];
$cases = [
    ['reallocate funds', ['REALLOCATE_COLLECTED_FUNDS'], [], [], [], false, ['REQUESTED', 'SUCCEEDED', 'SUCCEEDED']],
    ['create excess credit', ['CREATE_CREDIT_EXCESS'], [], [], [], false, ['REQUESTED', 'SUCCEEDED', 'SUCCEEDED']],
    ['refund excess', ['REFUND_EXCESS'], [], [], [], false, ['REQUESTED', 'SUCCEEDED', 'SUCCEEDED']],
    ['apply credit', ['APPLY_CREDIT'], [], [], [], false, ['REQUESTED', 'SUCCEEDED', 'SUCCEEDED']],
    ['two economic movements', ['REALLOCATE_COLLECTED_FUNDS', 'REFUND_EXCESS'], [], [], [], false, ['REQUESTED', 'SUCCEEDED', 'SUCCEEDED', 'SUCCEEDED']],
    ['same type movements', ['REALLOCATE_COLLECTED_FUNDS', 'REALLOCATE_COLLECTED_FUNDS'], [], [], [], false, ['REQUESTED', 'SUCCEEDED', 'SUCCEEDED', 'SUCCEEDED']],
    ['reused phase', [], ['event' => $event + []], [], [], false, ['REQUESTED', 'REUSED']],
    ['wrong phase', [], [], [], [], true, ['REQUESTED', 'FAILED']],
    ['funds changed', [], ['available' => '9.00'], [], [], true, ['REQUESTED', 'FAILED']],
    ['unresolved funds', ['REALLOCATE_COLLECTED_FUNDS'], ['remaining' => '1.00'], [], [], true, ['REQUESTED', 'FAILED']],
    ['unsupported movement', ['UNKNOWN'], [], [], [], true, ['REQUESTED', 'FAILED']],
    ['unconfirmed refund', ['REFUND_EXCESS'], [], ['refund' => []], [], true, ['REQUESTED', 'FAILED']],
    ['missing payment identity', ['REFUND_EXCESS'], ['missing_payment' => true], [], [], true, ['REQUESTED', 'FAILED']],
    ['terminal audit failure', ['REALLOCATE_COLLECTED_FUNDS'], [], [], [2], true, ['REQUESTED', 'FAILED']],
    ['item audit failure', ['REFUND_EXCESS'], [], [], [3], true, ['REQUESTED', 'FAILED']],
    ['audit unavailable before mutation', ['REFUND_EXCESS'], [], [], [1], true, []],
    ['double audit failure', ['REFUND_EXCESS'], [], [], [2, 3], true, ['REQUESTED']],
];
$passed = $failed = 0;
foreach ($cases as [$name, $types, $overrides, $inputOverrides, $failAt, $expectedError, $expectedEvents]) {
    $GLOBALS['course_case'] = array_merge(['event' => $event, 'movements' => [], 'available' => '10.00', 'remaining' => '0.00', 'missing_payment' => false], $overrides);
    if ($name === 'reused phase') { $GLOBALS['course_case']['event']['STATUS'] = 'ACADEMIC_PENDING'; }
    if ($name === 'wrong phase') { $GLOBALS['course_case']['event']['STATUS'] = 'FISCAL_PENDING'; }
    foreach ($types as $i => $type) {
        $GLOBALS['course_case']['movements'][] = ['UUID_MOVEMENT' => 'movement-' . $i, 'STATUS' => 'PLANNED',
            'MOVEMENT_TYPE' => $type, 'AMOUNT' => count($types) > 1 ? '5.00' : '10.00', 'DETAILS_JSON' => json_encode(['uuid_credit' => '66666666-6666-4666-8666-666666666666'])];
    }
    $db = new CallbackAuditPdo(); $writer = new CallbackAuditFaultWriter($failAt);
    $service = new CourseChangeEconomicExecutionService($db, new CourseChangeRepository(), new EnrollmentFundMovementRepository(),
        new ManualRefundService(), new CreditBalanceService(), new OperationalEventRepository(),
        new CourseChangeFundReconciliationService(), new CourseChangeTargetInvoiceBindingService(), $writer, 'test');
    $error = null;
    try { $service->execute('11111111-1111-4111-8111-111111111111', 8, 'operator', 'GESTIO', array_merge($input, $inputOverrides)); }
    catch (Throwable $caught) { $error = $caught; }
    $errors = [];
    if (($error !== null) !== $expectedError) { $errors[] = $error?->getMessage() ?? 'expected error'; }
    if (array_column($db->events, 'RESULT') !== $expectedEvents) { $errors[] = 'wrong audit results'; }
    if ($db->inTransaction() || ($expectedError && $db->business !== [])) { $errors[] = 'mutation survived failure'; }
    if (!$expectedError && $name !== 'reused phase' && !in_array('transition', $db->business, true)) { $errors[] = 'phase not advanced'; }
    foreach (array_slice($db->events, 1) as $row) {
        if ($row['CAUSATION_ID'] !== $db->events[0]['UUID_EVENT']) { $errors[] = 'wrong attempt link'; }
    }
    if ($name === 'same type movements') {
        $ids = array_map(static fn (array $row): string => json_decode($row['CHANGESET_JSON'], true)['uuid_movement'], array_slice($db->events, 2));
        if ($ids !== ['movement-0', 'movement-1']) { $errors[] = 'same-type movement lost'; }
    }
    $encoded = json_encode($db->events);
    if (str_contains($encoded, 'DO_NOT_LOG') || str_contains($encoded, 'creates_payments')) { $errors[] = 'private or false TPV metadata'; }
    if (!$expectedError && count($db->events) > 2) {
        $actions = array_column(array_slice($db->events, 2), 'ACTION');
        if ($name === 'refund excess' && ($actions !== ['LINK_REFUND'] || $db->events[2]['UUID_PAYMENT'] === null)) { $errors[] = 'refund not linked'; }
        if ($name === 'apply credit' && ($actions !== ['LINK_COMPENSATION'] || $db->events[2]['UUID_PAYMENT'] === null)) { $errors[] = 'compensation not linked'; }
    }
    if ($errors) { ++$failed; echo "FAIL $name: " . implode(', ', $errors) . PHP_EOL; }
    else { ++$passed; echo "PASS $name\n"; }
}
echo "$passed passed, $failed failed (economic phase real; domain/DB doubles)\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
