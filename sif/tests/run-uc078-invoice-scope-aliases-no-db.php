<?php

declare(strict_types=1);

// UC-078 regression: invoice-specific MINIMAL must not be bypassed by a
// differently-cased UUID key or a malformed invoices map under global FULL.
// No DB, HTTP, HMAC, invoices, filesystem custody, email or AEAT.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/Contract/DocumentAuthorizationPolicyInterface.php';
require dirname(__DIR__) . '/src/Service/ResolvedDocumentAuthorizationPolicy.php';

use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

$p = new ResolvedDocumentAuthorizationPolicy();
$uuid = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
$other = 'bc2e0c4a-0436-4f3a-afe1-ef036f1a9bcd';
$upper = strtoupper($uuid);
$invoice = ['UUID_FACTURA' => $uuid];
$pdf = ['UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF'];
$cases = [
    'exact FULL invoice' => [['invoices' => [$uuid => 'FULL']], true],
    'exact MINIMAL overrides global FULL' => [['invoices' => [$uuid => 'MINIMAL'], 'all' => true, 'projection' => 'FULL'], false],
    'case alias MINIMAL blocks global FULL' => [['invoices' => [$upper => 'MINIMAL'], 'all' => true, 'projection' => 'FULL'], false],
    'case alias FULL cannot gain access from global FULL' => [['invoices' => [$upper => 'FULL'], 'all' => true, 'projection' => 'FULL'], false],
    'case alias FULL alone is not canonical' => [['invoices' => [$upper => 'FULL']], false],
    'mixed exact FULL and alias MINIMAL fail closed' => [['invoices' => [$uuid => 'FULL', $upper => 'MINIMAL']], false],
    'mixed exact FULL and alias FULL fail closed' => [['invoices' => [$uuid => 'FULL', $upper => 'FULL']], false],
    'exact MINIMAL with alias FULL fail closed' => [['invoices' => [$uuid => 'MINIMAL', $upper => 'FULL'], 'all' => true, 'projection' => 'FULL'], false],
    'unrelated MINIMAL does not override exact FULL' => [['invoices' => [$uuid => 'FULL', $other => 'MINIMAL']], true],
    'unrelated MINIMAL does not override global FULL' => [['invoices' => [$other => 'MINIMAL'], 'all' => true, 'projection' => 'FULL'], true],
    'empty per-invoice map and global FULL' => [['invoices' => [], 'all' => true, 'projection' => 'FULL'], true],
    'global FULL without invoice map' => [['all' => true, 'projection' => 'FULL'], true],
    'invalid string invoice map cannot inherit global FULL' => [['invoices' => 'FULL', 'all' => true, 'projection' => 'FULL'], false],
    'invalid null invoice map cannot inherit global FULL' => [['invoices' => null, 'all' => true, 'projection' => 'FULL'], false],
    'invalid false invoice map cannot inherit global FULL' => [['invoices' => false, 'all' => true, 'projection' => 'FULL'], false],
    'invalid scalar invoice map cannot inherit global FULL' => [['invoices' => 1, 'all' => true, 'projection' => 'FULL'], false],
    'global MINIMAL remains denied' => [['all' => true, 'projection' => 'MINIMAL'], false],
    'no scope remains denied' => [[], false],
];
$passed = 0;
$failed = 0;
foreach ($cases as $name => [$scope, $expected]) {
    $actual = $p->canDownload(['invoice_scope' => $scope], $invoice, [], $pdf);
    if ($actual !== $expected) {
        ++$failed;
        fwrite(STDERR, "[FAIL] {$name}: expected " . ($expected ? 'ALLOW' : 'DENY') . "\n");
    } else {
        ++$passed;
        echo '[PASS] ', $name, PHP_EOL;
    }
}
echo "UC-078 scoped UUID aliases: {$passed}/", count($cases), " PASS, {$failed} FAIL\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
