<?php

declare(strict_types=1);

/** UC-069 non-TEST UC-004 issuance guard. No DB, secrets or fiscal execution. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentFiscalConsentGate;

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

printf("UC-069 UC004 consent gate: %d PASS / %d FAIL\n", $ok, $failed);
exit($ok === 11 && $failed === 0 ? 0 : 1);
