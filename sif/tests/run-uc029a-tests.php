<?php

require __DIR__ . '/bootstrap.php';

try {
    foreach (['pdo_mysql', 'openssl', 'mbstring'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("Missing PHP extension: {$extension}");
        }
    }
    $testLock = \Prisma\Sif\Tests\Support\TestDatabase::connect();
    $lockName = 'sif_tests:' . $testLock->query('SELECT DATABASE()')->fetchColumn();
    $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) {
        throw new RuntimeException('Another test suite is using this database.');
    }
    // Fail once before loading tests if migrations or configuration are broken.
    \Prisma\Sif\Tests\Support\TestDatabase::fresh();
} catch (Throwable $exception) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

$testFiles = [
    __DIR__ . '/Integration/Uc029aIntranetHttpTest.php',
    __DIR__ . '/Unit/Uc029aCompensationWorkflowTest.php',
    __DIR__ . '/Unit/CreditBalancePayloadBuilderTest.php',
    __DIR__ . '/Unit/PaymentExternalReceiptLookupTest.php',
    __DIR__ . '/Unit/PaymentExternalReceiptClaimTransactionTest.php',
    __DIR__ . '/Integration/Uc002VerifiedReceiptAliasAtomicityTest.php',
    __DIR__ . '/Integration/Uc002ExternalReceiptIdentityContractTest.php',
    __DIR__ . '/Integration/CreditBalanceServiceTest.php',
    __DIR__ . '/Integration/CreditBalanceActionServiceTest.php',
    __DIR__ . '/Integration/CreditCompensationPreviewScriptTest.php',
    __DIR__ . '/Integration/CreditCompensationPreproductionScriptTest.php',
    __DIR__ . '/Integration/PaymentRegistrationHttpAuditTest.php',
];

$passed = 0;
$failed = 0;
$parentConnection = (string) $testLock->query('SELECT CONNECTION_ID()')->fetchColumn();
foreach ($testFiles as $file) {
    $process = proc_open([PHP_BINARY, __DIR__ . '/run-test-file.php', $file, $parentConnection],
        [0=>['pipe','r'], 1=>['pipe','w'], 2=>['redirect',1]], $pipes);
    $name = substr($file, strlen(__DIR__) + 1);
    if (!is_resource($process)) {
        echo "[FAIL] PROCESS {$name}: could not start PHP worker\n";
        $failed++;
        continue;
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);
    $matched = preg_match('/\nSIF_TEST_FILE_RESULT:(\{[^\r\n]*\})\r?\n\z/', $output, $result);
    echo preg_replace('/\nSIF_TEST_FILE_RESULT:[^\r\n]*\r?\n\z/', '', $output);
    $counts = $matched === 1 ? json_decode($result[1], true) : null;
    if (!is_array($counts) || !is_int($counts['passed'] ?? null) || $counts['passed'] < 0
        || !is_int($counts['failed'] ?? null) || $counts['failed'] < 0
        || $exit !== ($counts['failed'] > 0 ? 1 : 0)) {
        // Fatal errors and exit() in a test remain failures, and the next file
        // still runs. Incomplete file totals never become a successful result.
        echo "[FAIL] PROCESS {$name}: incomplete worker result (exit {$exit})\n";
        $failed++;
        continue;
    }
    $passed += $counts['passed'];
    $failed += $counts['failed'];
}

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
