<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Integration\RecipientScopedPayBrowserHttpTest;
use Prisma\Sif\Tests\Support\TestDatabase;

try {
    $db = TestDatabase::connect();
    $lock = $db->prepare('SELECT GET_LOCK(?,0)');
    $lock->execute(['sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn()]);
    if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('Another suite owns this test database');
    (new RecipientScopedPayBrowserHttpTest())->testTwoRecipientsCompleteCheckoutThroughPayFormsAndLostResponseRecovery();
    echo "[PASS] PAY router, form consent, lost-response recovery, signed SIF, two recipients/two receipts, return and completed balance\n1 passed, 0 failed\n";
} catch (Throwable $error) {
    fwrite(STDERR, '[FAIL] ' . get_class($error) . ': ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    exit(1);
}
