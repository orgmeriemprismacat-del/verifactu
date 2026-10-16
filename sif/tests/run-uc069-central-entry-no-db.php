<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
$combinedRoot = getenv('UC069_GATE_ROOT');
if (is_string($combinedRoot) && $combinedRoot !== '') {
    require $combinedRoot . '/autoload.php';
}

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceService;

// Deliberately no constructor, PDO, config, queue or fiscal graph. The central
// gate must reject UC-004 before any uninitialized dependency can be touched.
$service = (new ReflectionClass(InvoiceService::class))->newInstanceWithoutConstructor();
$previous = getenv('SIF_ENV');
$passed = 0;
try {
    foreach (['development', 'preproduction', 'production', ''] as $environment) {
        putenv('SIF_ENV=' . $environment);
        try {
            $service->issueInvoice(['uc004_invoice_before_payment' => 1]);
            throw new RuntimeException('Direct unconfirmed UC004 entry accepted');
        } catch (SifException $error) {
            if ($error->getCode() !== 403) throw $error;
            $passed++;
        }
    }
    // Other families and explicit synthetic tests reach the existing validator
    // rather than a new UC004-only denial. The expected Error is the deliberate
    // uninitialized fixture, not a successful invoice or validation test.
    foreach ([['development', []], ['test', ['uc004_invoice_before_payment' => 1]]] as [$environment, $payload]) {
        putenv('SIF_ENV=' . $environment);
        try {
            $service->issueInvoice($payload);
            throw new RuntimeException('Expected uninitialized validator seam');
        } catch (Error $error) {
            if (!str_contains($error->getMessage(), 'validator')) throw $error;
            $passed++;
        }
    }
    // Inspect the ACTUAL InvoiceService fallback predicate, with synthetic
    // SAPIs. pay-test HTTP must not become a bypass for UC-069 evidence.
    $fallback = new ReflectionMethod(InvoiceService::class, 'allowsMissingUc004GateForSyntheticCli');
    foreach ([
        ['test', 'cli', true],
        ['testing', 'cli', true],
        ['TEST', 'cli', true],
        [' test ', 'cli', true],
        ['test', 'cli-server', false],
        ['test', 'fpm-fcgi', false],
        ['test', 'cgi-fcgi', false],
        ['test', 'apache2handler', false],
        ['test', 'phpdbg', false],
        ['production', 'cli', false],
        ['development', 'cli', false],
        ['', 'cli', false],
    ] as [$environment, $sapi, $allowed]) {
        if ($fallback->invoke(null, $environment, $sapi) !== $allowed) {
            throw new RuntimeException('UC069 missing-gate fallback permits wrong SAPI/environment');
        }
        $passed++;
    }
        echo "UC-069 central entry: {$passed} PASS / 0 FAIL (no invoice/DB)\n";
} finally {
    $previous === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previous);
}
