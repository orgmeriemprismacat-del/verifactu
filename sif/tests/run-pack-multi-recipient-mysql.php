<?php

declare(strict_types=1);

// Destructive MySQL fixture: ONLY local sif_test* with TestDatabase guards.
// Never run against DEV/PRE/PROD or the hosting web database.
require __DIR__ . '/bootstrap.php';

$class = \Prisma\Sif\Tests\Integration\PackMultiRecipientLockedPreflightMysqlTest::class;
$test = new $class();
try {
    $test->testOldSinglePayerPackCannotMasqueradeAsMultiRecipient();
    echo "PACK multi-recipient MySQL PAYER boundary: PASS\n";
} catch (\Throwable $error) {
    fwrite(STDERR, "PACK multi-recipient MySQL boundary: FAIL: " . $error->getMessage() . "\n");
    exit(1);
}
