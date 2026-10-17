<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !extension_loaded('mbstring')) { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/RedsysCallbackAuditFixture.php';
use Prisma\Sif\Repository\{RedsysPaymentIntentRepository, RedsysNotificationRepository, RedsysCallbackQueueRepository, IncidentRepository};
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Tests\Support\{CallbackAuditPdo, CallbackAuditFaultWriter};

$intent = ['DS_ORDER' => '1234ABCx', 'IDPAG' => 7, 'EXPECTED_AMOUNT' => '10.00', 'CURRENCY' => 'EUR',
    'TERMINAL' => '1', 'STATUS' => 'PENDING', 'EXPIRES_AT' => null,
    'UUID_INTENT' => '11111111-1111-4111-8111-111111111111', 'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '7'];
$payload = ['ds_order' => '1234ABCx', 'amount' => '10.00', 'response_code' => '0000', 'currency' => 'EUR', 'terminal' => '1', 'unused_sensitive' => 'DO_NOT_LOG_THIS'];
$cases = [
    ['accepted queued', [], [], true, [], false, ['REQUESTED', 'QUEUED'], ['notification', 'queue']],
    ['bank denial', [], ['response_code' => '0101'], true, [], false, ['REQUESTED', 'REJECTED'], ['notification']],
    ['expired review', ['intent' => $intent + []], [], true, [], false, ['REQUESTED', 'PARTIAL'], ['notification', 'review', 'incident']],
    ['reused callback', ['duplicate' => true, 'existing' => ['STATUS' => 'VALIDATED'], 'job' => ['STATUS' => 'PENDING', 'UUID_JOB' => 'job']], [], true, [], false, ['REQUESTED', 'REUSED'], []],
    ['reused without job does not enqueue', ['duplicate' => true, 'existing' => ['STATUS' => 'VALIDATED']], [], true, [], false, ['REQUESTED', 'REUSED'], []],
    ['untrusted signature rejected before audit', [], [], false, [], true, [], []],
    ['unknown intent', ['intent' => null], [], true, [], true, ['REQUESTED', 'FAILED'], []],
    ['intent mismatch', [], ['amount' => '11.00'], true, [], true, ['REQUESTED', 'FAILED'], []],
    ['malformed trusted payload', [], ['currency' => ''], true, [], true, ['REQUESTED', 'FAILED'], []],
    ['request audit unavailable', [], [], true, [1], true, [], []],
    ['terminal unavailable rolls back queue', [], [], true, [2], true, ['REQUESTED', 'FAILED'], []],
    ['double audit failure preserves original error', [], [], true, [2, 3], true, ['REQUESTED'], []],
    ['domain conflict keeps independent incident', ['conflict' => true], [], true, [], true, ['REQUESTED', 'FAILED'], ['incident']],
    ['false commit is not acknowledged', ['fail_commit' => true], [], true, [], true, ['REQUESTED', 'FAILED'], []],
];
$passed = $failed = 0;
foreach ($cases as [$name, $caseOverrides, $payloadOverrides, $signature, $failAt, $expectError, $expectedEvents, $business]) {
    $GLOBALS['callback_case'] = array_merge(['intent' => $intent, 'existing' => null, 'duplicate' => false, 'job' => null, 'conflict' => false], $caseOverrides);
    if ($name === 'expired review') { $GLOBALS['callback_case']['intent']['EXPIRES_AT'] = '2000-01-01 00:00:00'; }
    $db = new CallbackAuditPdo(); $db->failCommit = $caseOverrides['fail_commit'] ?? false;
    $writer = new CallbackAuditFaultWriter($failAt);
    $service = new RedsysCallbackService(new RedsysPaymentIntentRepository(), new RedsysNotificationRepository(),
        new RedsysCallbackQueueRepository(), new IncidentRepository(), $writer, 'test');
    $error = null;
    try { $service->receiveCallback($db, array_merge($payload, $payloadOverrides), $signature); }
    catch (Throwable $caught) { $error = $caught; }
    $errors = [];
    if (($error !== null) !== $expectError) { $errors[] = $error?->getMessage() ?? 'expected exception'; }
    if (array_column($db->events, 'RESULT') !== $expectedEvents) { $errors[] = 'wrong audit outcomes'; }
    if ($db->business !== $business || $db->inTransaction()) { $errors[] = 'wrong transaction outcome'; }
    if (count($db->events) === 2 && $db->events[1]['CAUSATION_ID'] !== $db->events[0]['UUID_EVENT']) { $errors[] = 'wrong causal pair'; }
    foreach ($db->events as $event) {
        if ($event['SOURCE_ENVIRONMENT'] !== 'TEST' || $event['SOURCE_CHANNEL'] !== 'REDSYS_CALLBACK'
            || $event['ACTOR_ID'] !== 'REDSYS_CALLBACK' || $event['UUID_PAYMENT'] !== null) { $errors[] = 'wrong trusted context'; }
    }
    if ($name === 'accepted queued' && $db->activeAtInsert !== [false, true]) { $errors[] = 'terminal not atomic'; }
    if (str_contains(json_encode($db->events), 'DO_NOT_LOG_THIS') || str_contains(json_encode($db->events), '1234ABCx')) { $errors[] = 'raw callback logged'; }
    if ($name === 'double audit failure preserves original error' && $error?->getMessage() !== 'terminal audit unavailable') { $errors[] = 'original error lost'; }
    if ($errors) { ++$failed; echo 'FAIL ' . $name . ': ' . implode(', ', $errors) . PHP_EOL; }
    else { ++$passed; echo 'PASS ' . $name . PHP_EOL; }
}
echo "$passed passed, $failed failed (callback service real; repositories/DB doubles)\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
