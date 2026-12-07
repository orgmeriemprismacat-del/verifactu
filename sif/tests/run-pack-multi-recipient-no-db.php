<?php

declare(strict_types=1);

/**
 * Pure PACK multi-recipient contract tests.
 * NO PDO connection, no Redsys/AEAT calls and no fiscal DB mutations.
 */
require __DIR__ . '/bootstrap.php';

$classes = [
    \Prisma\Sif\Tests\Unit\PackMultiRecipientReceiptPartitionPlannerTest::class,
    \Prisma\Sif\Tests\Unit\PackMultiRecipientLockedCoverageRepositoryTest::class,
    \Prisma\Sif\Tests\Unit\PackMultiRecipientFrozenRecipientGuardTest::class,
    \Prisma\Sif\Tests\Unit\PackMultiRecipientAtomicResultGuardTest::class,
];
$passed = 0;
$failed = 0;
foreach ($classes as $class) {
    $test = new $class();
    foreach (get_class_methods($test) as $name) {
        if (!str_starts_with($name, 'test')) {
            continue;
        }
        try {
            $test->$name();
            ++$passed;
        } catch (\Throwable $error) {
            ++$failed;
            fwrite(STDERR, "[FAIL] {$class}::{$name}: " . $error->getMessage() . "\n");
        }
    }
}
echo "PACK multi-recipient pure tests: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
