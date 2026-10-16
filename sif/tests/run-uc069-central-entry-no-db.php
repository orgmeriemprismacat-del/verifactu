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
    echo "UC-069 central entry: {$passed} PASS / 0 FAIL (no invoice/DB)\n";
} finally {
    $previous === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previous);
}
