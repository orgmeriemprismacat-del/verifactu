<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocCancellationExecutionService;

// Run the REAL request-normalisation method without constructing PDO-backed
// services or issuing invoices. This does NOT replace the MySQL/E2E suite.
$service = (new ReflectionClass(UsocCancellationExecutionService::class))
    ->newInstanceWithoutConstructor();
$normalize = new ReflectionMethod(UsocCancellationExecutionService::class, 'normalizePayerDecision');

$delta = [
    'fiscal_action' => 'RECTIFY',
    'economic_action' => 'NO_REFUND',
    'rectification_mode' => 'DIFERENCIES',
    'rectification_amount' => '-75.00',
    'rectification_reason' => 'ANULACIO_TOTAL',
    'fiscal_reason' => 'Causa fiscal documentada de la baixa USOC',
    'uc74_decision_event_uuid' => '11111111-1111-4111-8111-111111111111',
];
$cases = [
    ['I student', $delta, null, '-75.00'],
    ['I entity', array_replace($delta, ['rectification_amount' => '-25.00']), null, '-25.00'],
    ['S signed delta denied', array_replace($delta, ['rectification_mode' => 'SUBSTITUCIO']), 422, null],
    ['S lowercase denied', array_replace($delta, ['rectification_mode' => 'substitucio']), 422, null],
    ['unknown mode', array_replace($delta, ['rectification_mode' => 'DIRECTE']), 422, null],
    ['empty mode', array_replace($delta, ['rectification_mode' => '']), 422, null],
    ['missing reason', array_replace($delta, ['rectification_reason' => '']), 422, null],
    ['one decimal exact normalization', array_replace($delta, ['rectification_amount' => '-75.5']), null, '-75.50'],
    ['overprecision fiscal delta rejected', array_replace($delta, ['rectification_amount' => '-75.005']), 422, null],
    ['fiscal scientific notation rejected', array_replace($delta, ['rectification_amount' => '-7.5e1']), 422, null],
    ['fiscal zero rejected', array_replace($delta, ['rectification_amount' => '-0.00']), 422, null],
    ['fiscal overflow rejected', array_replace($delta, ['rectification_amount' => '-10000000000.00']), 422, null],
    ['fiscal floating input rejected', array_replace($delta, ['rectification_amount' => -75.5]), 422, null],
    ['overprecision refund rejected', array_replace($delta, [
        'economic_action' => 'REFUND',
        'refund_amount' => '10.005',
        'refund_reference' => 'TEST-EXACT-REFUND',
        'refund_movement_date' => '2026-10-11 09:00:00',
    ]), 422, null],
    ['refund negative rejected', array_replace($delta, [
        'economic_action' => 'REFUND',
        'refund_amount' => '-10.00',
        'refund_reference' => 'TEST-NEGATIVE-REFUND',
        'refund_movement_date' => '2026-10-11 09:00:00',
    ]), 422, null],
    ['missing fiscal cause', array_replace($delta, ['fiscal_reason' => '']), 422, null],
    ['missing UC074 approval UUID', array_replace($delta, ['uc74_decision_event_uuid' => '']), 422, null],
    ['invalid UC074 approval UUID', array_replace($delta, ['uc74_decision_event_uuid' => 'not-a-uuid']), 422, null],
    ['approval cannot authorize deferred decision', array_replace($delta, [
        'fiscal_action' => 'DEFER_FISCAL',
    ]), 422, null],
    ['no fiscal effect', ['fiscal_action' => 'NO_FISCAL_EFFECT', 'economic_action' => 'NO_REFUND'], null, '0.00'],
    ['deferred', ['fiscal_action' => 'DEFER_FISCAL', 'economic_action' => 'DEFER_REFUND'], null, '0.00'],
    ['unknown fiscal action', array_replace($delta, ['fiscal_action' => 'SEND']), 422, null],
];

$pass = 0;
$fail = 0;
foreach ($cases as [$name, $input, $expectedCode, $expectedAmount]) {
    $ok = false;
    try {
        $actual = $normalize->invoke($service, $input, 'student');
        $ok = $expectedCode === null
            && is_array($actual)
            && ($actual['rectification_amount'] ?? null) === $expectedAmount;
    } catch (SifException $e) {
        $ok = $expectedCode !== null && $e->getCode() === $expectedCode;
    } catch (Throwable $e) {
        $ok = false;
    }

    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$pass : ++$fail;
}
echo "UC-013 USOC S/I request guard: {$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail === 0 && $pass === count($cases) ? 0 : 1);
