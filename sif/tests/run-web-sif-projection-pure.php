<?php
declare(strict_types=1);

/**
 * Exact WEB document bridge contract (no DB). This does not authorize writes.
 * Usage: php sif/tests/run-web-sif-projection-pure.php
 */
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Unit/WebInvoiceRelationProjectionPlanTest.php';

$test = new \Prisma\Sif\Tests\Unit\WebSifInvoiceBridgePlannerTest();
$passed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    $method->invoke($test);
    ++$passed;
    echo '[PASS] ' . $method->getName() . PHP_EOL;
}
if ($passed === 0) {
    throw new RuntimeException('Expected WEB/SIF bridge policy tests');
}

// The schema (rather than an unrelated English alias) defines the only
// admitted rectification type. An incorrect enum must never reach a writer.
$schema = file_get_contents(__DIR__ . '/../../web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql');
if ($schema === false
    || !str_contains($schema, "TIPUS_DOCUMENT` IN ('INVOICE','RECTIFICATIVA')")
) {
    throw new RuntimeException('WEB fact_rels schema no longer declares canonical RECTIFICATIVA');
}
echo "WEB/SIF bridge contract: {$passed} planner tests PASS; canonical schema checked" . PHP_EOL;
