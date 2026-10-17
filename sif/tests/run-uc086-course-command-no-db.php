<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !extension_loaded('mbstring')) { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/RedsysCallbackAuditFixture.php';
require __DIR__ . '/Support/CourseChangeAuditFixture.php';
use Prisma\Sif\Service\{CourseChangeCommandService, CourseChangePreviewService, CourseChangeEconomicPlanner};
use Prisma\Sif\Repository\{CourseChangeRepository, NotificationOutboxRepository};
use Prisma\Sif\Tests\Support\{CallbackAuditPdo, CallbackAuditFaultWriter};

$uuid = '11111111-1111-4111-8111-111111111111';
$row = ['UUID_EVENT' => $uuid, 'STATUS' => 'ACADEMIC_PENDING', 'ECONOMIC_ACTION' => 'NONE', 'FISCAL_ACTION' => 'NONE',
    'SOURCE_ENROLLMENT_ID' => 7, 'SOURCE_COURSE' => 'SOURCE', 'TARGET_COURSE' => 'TARGET',
    'PREVIEW_FINGERPRINT' => str_repeat('a', 64), 'TARGET_ENROLLMENT_ID' => 8, 'PARENT_UUID_EVENT' => null,
    'CORRELATION_ID' => 'course-correlation', 'DECISION_JSON' => '{}', 'IDEMPOTENCY_KEY' => 'key'];
$preview = ['can_confirm' => true, 'source_enrollment_id' => 7, 'source_course' => 'SOURCE', 'target_course' => 'TARGET',
    'impact' => ['fiscal_decision' => 'NONE'], 'holder' => ['name' => 'DO_NOT_LOG_NAME']];
$actor = ['actor_id' => 'operator', 'roles' => ['GESTIO'], 'request_id' => '22222222-2222-4222-8222-222222222222'];
$baseInput = ['uuid_event' => $uuid, 'target_enrollment_id' => 8, 'academic_result' => [],
    'idempotency_key' => 'key', 'reason' => 'DO_NOT_LOG_REASON',
    'classification_event_uuid' => '88888888-8888-4888-8888-888888888888',
    'rectification_invoice_uuid' => '99999999-9999-4999-8999-999999999999',
    'replacement_invoice_uuid' => '44444444-4444-4444-8444-444444444444'];
$cases = [
    ['preview', 'preview', '', [], false, ['REQUESTED', 'SUCCEEDED']],
    ['status', 'status', '', [], false, ['REQUESTED', 'SUCCEEDED']],
    ['confirm', 'confirm', '', [], false, ['REQUESTED', 'SUCCEEDED']],
    ['confirm effective role', 'confirm', 'MULTI_ROLE', [], false, ['REQUESTED', 'SUCCEEDED']],
    ['confirm denied', 'confirm', 'DENIED', [], true, ['REQUESTED', 'REJECTED']],
    ['confirm stale preview', 'confirm', 'BAD_HASH', [], true, ['REQUESTED', 'FAILED']],
    ['confirm audit failure', 'confirm', '', [2], true, ['REQUESTED', 'FAILED']],
    ['fiscal reused', 'completeFiscal', '', [], false, ['REQUESTED', 'REUSED']],
    ['fiscal evidence conflict', 'completeFiscal', 'BAD_FISCAL', [], true, ['REQUESTED', 'FAILED']],
    ['academic success queues notification', 'completeAcademic', 'NOTIFY', [], false, ['REQUESTED', 'SUCCEEDED']],
    ['academic reused', 'completeAcademic', 'COMPLETED', [], false, ['REQUESTED', 'REUSED']],
    ['academic wrong phase', 'completeAcademic', 'WRONG_PHASE', [], true, ['REQUESTED', 'FAILED']],
    ['academic bad recipient rolls back phase', 'completeAcademic', 'BAD_RECIPIENT', [], true, ['REQUESTED', 'FAILED']],
    ['academic outbox failure rolls back phase', 'completeAcademic', 'OUTBOX_FAIL', [], true, ['REQUESTED', 'FAILED']],
    ['status not found', 'status', 'MISSING', [], true, ['REQUESTED', 'FAILED']],
    ['read audit unavailable', 'status', '', [2], true, ['REQUESTED', 'FAILED']],
    ['read forbidden', 'preview', 'NO_ROLES', [], true, ['REQUESTED', 'REJECTED']],
    ['false commit', 'status', 'COMMIT_FALSE', [], true, ['REQUESTED', 'FAILED']],
    ['economic forbidden before executor', 'completeEconomic', 'DENIED', [], true, ['REJECTED']],
    ['economic executor unavailable', 'completeEconomic', '', [], true, ['REJECTED']],
];
$passed = $failed = 0;
foreach ($cases as [$name, $method, $mode, $failAt, $expectError, $expectedEvents]) {
    $GLOBALS['course_case'] = ['event' => $row, 'preview' => $preview, 'movements' => [], 'outbox_failure' => $mode === 'OUTBOX_FAIL'];
    if ($mode === 'COMPLETED') { $GLOBALS['course_case']['event']['STATUS'] = 'COMPLETED'; }
    if ($mode === 'WRONG_PHASE') { $GLOBALS['course_case']['event']['STATUS'] = 'ECONOMIC_PENDING'; }
    if ($mode === 'MISSING') { $GLOBALS['course_case']['event'] = null; }
    if (in_array($mode, ['NOTIFY', 'BAD_RECIPIENT', 'OUTBOX_FAIL'], true)) {
        $GLOBALS['course_case']['event']['DECISION_JSON'] = json_encode(['notification_recipients' => [[
            'recipient_hash' => $mode === 'BAD_RECIPIENT' ? 'bad' : str_repeat('b', 64), 'recipient_type' => 'STUDENT']]]);
    }
    // Obtain the actual preview fingerprint through the public service in an
    // independent fixture; no copied implementation of the hash algorithm.
    $previewDb = new CallbackAuditPdo();
    $previewService = new CourseChangeCommandService($previewDb, new CourseChangePreviewService(), new CourseChangeEconomicPlanner(),
        new CourseChangeRepository(), new NotificationOutboxRepository(), ['GESTIO'], null, new CallbackAuditFaultWriter([]), 'test');
    $fingerprint = $previewService->preview($actor, [])['preview_fingerprint'];
    $input = $baseInput + ['expected_preview_fingerprint' => $fingerprint];
    if ($mode === 'BAD_HASH') { $input['expected_preview_fingerprint'] = str_repeat('0', 64); }
    if ($mode === 'BAD_FISCAL') { $input['classification_event_uuid'] = '33333333-3333-4333-8333-333333333333'; }
    $currentActor = $actor;
    if ($mode === 'MULTI_ROLE') { $currentActor['roles'] = ['READ', 'GESTIO']; }
    if ($mode === 'DENIED') { $currentActor['roles'] = ['READ']; }
    if ($mode === 'NO_ROLES') { $currentActor['roles'] = []; }
    $db = new CallbackAuditPdo(); $db->failCommit = $mode === 'COMMIT_FALSE';
    $service = new CourseChangeCommandService($db, new CourseChangePreviewService(), new CourseChangeEconomicPlanner(),
        new CourseChangeRepository(), new NotificationOutboxRepository(), ['GESTIO'], null, new CallbackAuditFaultWriter($failAt), 'test');
    $error = null; $result = null;
    try { $result = $service->$method($currentActor, $input); } catch (Throwable $caught) { $error = $caught; }
    $errors = [];
    if (($error !== null) !== $expectError) { $errors[] = $error?->getMessage() ?? 'expected failure'; }
    if (array_column($db->events, 'RESULT') !== $expectedEvents) { $errors[] = 'wrong audit outcomes'; }
    if ($db->inTransaction() || ($expectError && $db->business !== [])) { $errors[] = 'phase survived failure'; }
    if ($name === 'confirm' && !in_array('created', $db->business, true)) { $errors[] = 'event not created'; }
    if ($mode === 'NOTIFY' && (!in_array('outbox', $db->business, true) || ($result['status'] ?? '') !== 'COMPLETED')) { $errors[] = 'missing phase/outbox'; }
    if (count($db->events) === 2) {
        if ($db->events[1]['CAUSATION_ID'] !== $db->events[0]['UUID_EVENT']) { $errors[] = 'missing causal pair'; }
        if ($db->events[0]['REQUEST_ID'] !== $actor['request_id']) { $errors[] = 'transport request lost'; }
    }
    if ($mode === 'MULTI_ROLE' && $db->events[1]['ACTOR_ROLE'] !== 'GESTIO') { $errors[] = 'wrong authorizing role'; }
    if (str_contains(json_encode($db->events), 'DO_NOT_LOG')) { $errors[] = 'private phase details logged'; }
    if ($errors) { ++$failed; echo "FAIL $name: " . implode(', ', $errors) . PHP_EOL; }
    else { ++$passed; echo "PASS $name\n"; }
}
echo "$passed passed, $failed failed (command service real; repositories/domain/DB doubles)\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
