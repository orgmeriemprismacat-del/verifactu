<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Integration\RecipientScopedSignedHttpTest;
use Prisma\Sif\Tests\Support\TestDatabase;

try {
    $db = TestDatabase::connect();
    $lock = $db->prepare('SELECT GET_LOCK(?,0)');
    $lock->execute(['sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn()]);
    if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('Another suite owns this test database');
    (new RecipientScopedSignedHttpTest())->testSignedScopeIntentStatusAndBankWorkerShareOneFrozenSelection();
    echo "[PASS] Signed HTTP scope/intent/status, permissions, nonce, authoritative WEB and actual bank worker\n1 passed, 0 failed\n";
} catch (Throwable $error) {
    fwrite(STDERR, '[FAIL] ' . get_class($error) . ': ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n");
    exit(1);
}
