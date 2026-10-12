<?php

declare(strict_types=1);

/**
 * Pure PACK multi-recipient contract. No DB, Redsys, AEAT, credential or FTP
 * access. This is NOT end-to-end authorization of any payment or invoice.
 */
require __DIR__ . '/bootstrap.php';

$class = \Prisma\Sif\Tests\Unit\PackMultiRecipientReceiptPartitionPlannerTest::class;
require_once __DIR__ . '/Unit/PackMultiRecipientReceiptPartitionPlannerTest.php';

$test = new $class();
$passed = 0;
$failed = 0;
foreach (get_class_methods($test) as $name) {
    if (!str_starts_with($name, 'test')) continue;
    try {
        $test->$name();
        ++$passed;
    } catch (\Throwable $e) {
        ++$failed;
        fwrite(STDERR, "[FAIL] {$class}::{$name}: " . $e->getMessage() . "\n");
    }
}
echo "PACK multi-recipient pure contract: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
