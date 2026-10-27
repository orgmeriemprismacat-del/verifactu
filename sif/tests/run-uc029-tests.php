<?php

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

$unitOnly = in_array('--unit', $argv, true);
$classes = [Prisma\Sif\Tests\Unit\CreditBalancePayloadBuilderTest::class, Prisma\Sif\Tests\Unit\CreditCreationRequestTest::class];
if (!$unitOnly) {
    try {
        $lockDb = TestDatabase::connect();
        $lockName = 'sif_tests:' . $lockDb->query('SELECT DATABASE()')->fetchColumn();
        $lock = $lockDb->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Another test suite is using this database.');
        }
    } catch (Throwable $e) {
        fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    $classes = array_merge($classes, [
        Prisma\Sif\Tests\Integration\CreditCreationWorkflowTest::class,
        Prisma\Sif\Tests\Integration\CreditCreationHttpConcurrencyTest::class,
        Prisma\Sif\Tests\Integration\CreditBalanceServiceTest::class,
        Prisma\Sif\Tests\Integration\CreditBalanceActionServiceTest::class,
        Prisma\Sif\Tests\Integration\CreditInvoiceLotIsolationTest::class,
        Prisma\Sif\Tests\Integration\RefundInvoiceLotIsolationTest::class,
        Prisma\Sif\Tests\Integration\CreditBalancePreviewScriptTest::class,
        Prisma\Sif\Tests\Integration\CreditBalancePreproductionScriptTest::class,
        Prisma\Sif\Tests\Unit\PaymentExternalReceiptClaimTransactionTest::class,
        Prisma\Sif\Tests\Integration\Uc002ExternalReceiptIdentityContractTest::class,
    ]);
    if (in_array('--extended', $argv, true)) {
        $classes[] = Prisma\Sif\Tests\Integration\BankReceiptPaymentServiceTest::class;
    }
}
$pass = 0; $fail = 0;
foreach ($classes as $class) {
    $test = new $class();
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) continue;
        try {
            $method->invoke($test);
            ++$pass;
            echo "[PASS] {$class}::{$method->getName()}\n";
        } catch (Throwable $e) {
            ++$fail;
            fwrite(STDERR, "[FAIL] {$class}::{$method->getName()}: {$e->getMessage()}\n");
        }
    }
}
if (isset($lockDb)) {
    $release = $lockDb->prepare('SELECT RELEASE_LOCK(?)');
    $release->execute([$lockName]);
}
echo "UC029: {$pass} PASS / {$fail} FAIL\n";
exit($pass > 0 && $fail === 0 ? 0 : 1);
