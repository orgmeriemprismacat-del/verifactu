<?php

declare(strict_types=1);

/** UC-069 non-TEST UC-004 issuance guard. No DB, secrets or fiscal execution. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentFiscalConsentGate;
use Prisma\Sif\Service\InvoiceBeforePaymentService;

$ok = 0;
$failed = 0;

foreach (['', 'local', 'development', 'dev', 'preproduction', 'production'] as $environment) {
    try {
        InvoiceBeforePaymentFiscalConsentGate::assertCanIssue(null, $environment);
        throw new RuntimeException('A non-test invoice was authorized without confirmation');
    } catch (SifException $error) {
        if ($error->getCode() !== 403) {
            $failed++;
            echo '[FAIL] Incorrect refusal status for ' . $environment . PHP_EOL;
            continue;
        }
        $ok++;
        echo '[PASS] No callback blocked in ' . ($environment ?: '(empty)') . PHP_EOL;
    } catch (Throwable $error) {
        $failed++;
        echo '[FAIL] ' . $error->getMessage() . PHP_EOL;
    }
}

foreach (['test', 'testing', 'TEST'] as $environment) {
    try {
        InvoiceBeforePaymentFiscalConsentGate::assertCanIssue(null, $environment);
        $ok++;
        echo '[PASS] Isolated ' . $environment . ' synthetic compatibility' . PHP_EOL;
    } catch (Throwable $error) {
        $failed++;
        echo '[FAIL] ' . $error->getMessage() . PHP_EOL;
    }
}

foreach (['development', 'production'] as $environment) {
    try {
        InvoiceBeforePaymentFiscalConsentGate::assertCanIssue(static function (): void {}, $environment);
        $ok++;
        echo '[PASS] Explicit confirmation writer accepted in ' . $environment . PHP_EOL;
    } catch (Throwable $error) {
        $failed++;
        echo '[FAIL] ' . $error->getMessage() . PHP_EOL;
    }
}

// Exercise the actual service entry point before any invoice builder or DB
// dependency is initialized. A malicious/no-callback caller must fail early.
$previousEnv = getenv('SIF_ENV');
putenv('SIF_ENV=development');
try {
    $reflection = new ReflectionClass(InvoiceBeforePaymentService::class);
    $uninitializedService = $reflection->newInstanceWithoutConstructor();
    try {
        $uninitializedService->issueBeforePayment([], null);
        throw new RuntimeException('Unconfirmed service call passed the UC-069 gate');
    } catch (SifException $error) {
        if ($error->getCode() !== 403) {
            throw $error;
        }
        $ok++;
        echo '[PASS] Real InvoiceBeforePaymentService entry point rejects no callback' . PHP_EOL;
    }
} catch (Throwable $error) {
    $failed++;
    fwrite(STDERR, '[FAIL] Service gate: ' . $error->getMessage() . PHP_EOL);
} finally {
    if ($previousEnv === false) {
        putenv('SIF_ENV');
    } else {
        putenv('SIF_ENV=' . $previousEnv);
    }
}

printf("UC-069 UC004 consent gate: %d PASS / %d FAIL\n", $ok, $failed);
exit($ok === 12 && $failed === 0 ? 0 : 1);
