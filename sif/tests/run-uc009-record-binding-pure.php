<?php

declare(strict_types=1);

/**
 * Pure UC-009 record/queue/attempt linkage checks.
 * Does not require MySQL, a fiscal schema, a certificate or network.
 *
 * Run: php sif/tests/run-uc009-record-binding-pure.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatReconciliationRecordGuard;

$invoice = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
$queue = ['ID' => '0007', 'UUID_FACTURA' => $invoice];
$attempt = ['FISCAL_QUEUE_ID' => 7, 'FACTURA_REGISTRE_ID' => '042'];
$payload = ['fiscal_order' => 3];
$record = ['ID' => 42, 'UUID_FACTURA' => strtoupper($invoice), 'FISCAL_ORDER' => '003'];
$passed = 0;
$failed = 0;

$case = static function (string $name, bool $shouldPass, array $q, array $a, array $p, array $r) use (&$passed, &$failed): void {
    try {
        AeatReconciliationRecordGuard::assertTuple($q, $a, $p, $r);
        if (!$shouldPass) {
            throw new RuntimeException('An invalid fiscal record/attempt pair was accepted');
        }
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        if (!$shouldPass && $error instanceof SifException && $error->getCode() === 409) {
            $passed++;
            echo "[PASS] {$name} blocked (409)\n";
            return;
        }
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
    }
};

$case('valid MySQL numeric strings, leading zeroes and UUID case', true, $queue, $attempt, $payload, $record);
$case('different queue id', false, $queue, array_replace($attempt, ['FISCAL_QUEUE_ID' => 8]), $payload, $record);
$case('different frozen record id', false, $queue, array_replace($attempt, ['FACTURA_REGISTRE_ID' => 43]), $payload, $record);
$case('different invoice UUID', false, $queue, $attempt, $payload, array_replace($record, [
    'UUID_FACTURA' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'
]));
$case('different fiscal order', false, $queue, $attempt, $payload, array_replace($record, ['FISCAL_ORDER' => 4]));
$case('missing attempt record FK', false, $queue, ['FISCAL_QUEUE_ID' => 7], $payload, $record);
$case('missing attempt queue FK', false, $queue, ['FACTURA_REGISTRE_ID' => 42], $payload, $record);
$case('zero record FK', false, $queue, array_replace($attempt, ['FACTURA_REGISTRE_ID' => '0']), $payload, $record);
$case('missing queue invoice', false, ['ID' => 7], $attempt, $payload, $record);
$case('missing fiscal order', false, $queue, $attempt, [], $record);
$case('scientific record id must be rejected', false, $queue, array_replace($attempt, ['FACTURA_REGISTRE_ID' => '4.2e1']), $payload, $record);
$case('noninteger order must be rejected', false, $queue, $attempt, ['fiscal_order' => 3.0], $record);

echo "UC-009 record binding pure: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 12 ? 0 : 1);
