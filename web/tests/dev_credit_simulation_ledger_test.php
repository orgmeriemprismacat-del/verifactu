<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/DevCreditSimulationLedger.php';

function check(bool $condition, string $name): void {
    if (!$condition) { throw new RuntimeException('FAIL: ' . $name); }
}
function reject(callable $fn, string $expected): void {
    try { $fn(); } catch (DomainException $e) {
        check($e->getMessage() === $expected, 'expected ' . $expected);
        return;
    }
    throw new RuntimeException('FAIL: missing ' . $expected);
}

$ledger = [];
DevCreditSimulationLedger::reset($ledger, '35.00');
check($ledger['available'] === 3500, 'starting balance');
$id = '550e8400-e29b-41d4-a716-446655440000';
$result = DevCreditSimulationLedger::consume($ledger, $id, '20.00', '90.00', '35.00');
check($result['balance_after'] === '15.00', 'partial consumption');
check($result['card_due_preview'] === '70.00', 'remaining amount');
check($result['enrollment_created'] === false, 'no enrollment');
check($result['payment_created'] === false, 'no payment');
check($ledger['available'] === 1500, 'persisted in session state');

$retry = DevCreditSimulationLedger::consume($ledger, $id, '20.00', '90.00', '35.00');
check($retry['idempotency_reused'] === true, 'replay');
check($ledger['available'] === 1500, 'replay does not spend twice');
reject(fn() => DevCreditSimulationLedger::consume($ledger, $id, '21.00', '90.00', '35.00'), 'SIM_IDEMPOTENCY_CONFLICT');
reject(fn() => DevCreditSimulationLedger::consume($ledger, '550e8400-e29b-41d4-a716-446655440001', '20.00', '90.00', '35.00'), 'SIM_BALANCE_CHANGED_RESET_REQUIRED');
reject(fn() => DevCreditSimulationLedger::consume($ledger, '550e8400-e29b-41d4-a716-446655440001', '16.00', '90.00', '15.00'), 'SIM_AMOUNT_NOT_APPLICABLE');
reject(fn() => DevCreditSimulationLedger::consume($ledger, '550e8400-e29b-41d4-a716-446655440001', '0', '90.00', '15.00'), 'SIM_AMOUNT_NOT_APPLICABLE');
reject(fn() => DevCreditSimulationLedger::parseMoney('1e3'), 'SIM_MONEY_INVALID');
reject(fn() => DevCreditSimulationLedger::parseMoney('0.001'), 'SIM_MONEY_INVALID');
reject(fn() => DevCreditSimulationLedger::parseMoney('100000.01'), 'SIM_MONEY_OUT_OF_RANGE');

$full = DevCreditSimulationLedger::consume($ledger, '550e8400-e29b-41d4-a716-446655440001', '15.00', '15.00', '15.00');
check($full['balance_after'] === '0.00', 'balance exhausted');
check($full['card_due_preview'] === '0.00', 'zero due test-only, not Redsys');
DevCreditSimulationLedger::reset($ledger, '100000.00');
check(DevCreditSimulationLedger::status($ledger)['balance'] === '100000.00', 'explicit reset');
check(DevCreditSimulationLedger::status($ledger)['operations'] === 0, 'reset clears replay');
echo "DEV credit simulation ledger: PASS\n";
