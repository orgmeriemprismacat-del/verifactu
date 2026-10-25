<?php

declare(strict_types=1);

/**
 * UC-074: direct PHP service legacy mutators must be default-deny even if a
 * caller bypasses the guarded CLI entry point. No DB or external side effects.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordLegacyTestAuthorization;
use Prisma\Sif\Service\FiscalRecordService;

$reflection = new \ReflectionClass(FiscalRecordService::class);
$service = $reflection->newInstanceWithoutConstructor();
$reflection->getProperty('legacyTestAuthorization')->setValue($service, null);

$cases = [
    'legacy cancellation by UUID' => 'createCancellationByUuid',
    'legacy cancellation by visible number' => 'createCancellationByNumVisible',
    'legacy subsanation by UUID' => 'createSubsanationByUuid',
    'legacy subsanation by visible number' => 'createSubsanationByNumVisible',
];

$pass = 0;
$fail = 0;
foreach ($cases as $name => $method) {
    try {
        $service->$method('untrusted-selector', ['reason' => 'UNAPPROVED']);
        echo "[FAIL] {$name}: unexpected approval\n";
        ++$fail;
    } catch (SifException $error) {
        if ($error->getCode() !== 403) {
            echo "[FAIL] {$name}: unexpected {$error->getCode()}\n";
            ++$fail;
        } else {
            echo "[PASS] {$name}: 403 before any database call\n";
            ++$pass;
        }
    }
}

foreach ([
    'disallow production capability' => ['production', 'mysql:host=localhost;dbname=sif_test'],
    'disallow real database capability' => ['test', 'mysql:host=localhost;dbname=factures'],
    'disallow remote test capability' => ['test', 'mysql:host=remote.example;dbname=sif_test'],
] as $name => [$env, $dsn]) {
    try {
        FiscalRecordLegacyTestAuthorization::forIsolatedTest($env, $dsn);
        echo "[FAIL] {$name}: capability granted\n";
        ++$fail;
    } catch (SifException $error) {
        if ($error->getCode() !== 403) {
            echo "[FAIL] {$name}: unexpected {$error->getCode()}\n";
            ++$fail;
        } else {
            echo "[PASS] {$name}: 403\n";
            ++$pass;
        }
    }
}

$isTestRuntime = strtolower(trim((string) getenv('SIF_ENV'))) === 'test';
try {
    $approved = FiscalRecordLegacyTestAuthorization::forIsolatedTest(
        'test',
        'mysql:host=127.0.0.1;dbname=sif_test_uc074'
    );
    if (!$isTestRuntime || !$approved instanceof FiscalRecordLegacyTestAuthorization) {
        throw new \RuntimeException('Test capability granted in wrong runtime');
    }
    echo "[PASS] isolated test runtime capability\n";
    ++$pass;
} catch (SifException $error) {
    if ($isTestRuntime || $error->getCode() !== 403) {
        throw $error;
    }
    echo "[PASS] test label forged from non-test runtime denied\n";
    ++$pass;
}

echo "UC-074 default-deny service: {$pass} PASS / {$fail} FAIL\n";
exit($pass === 8 && $fail === 0 ? 0 : 1);
