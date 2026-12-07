<?php

declare(strict_types=1);

// UC-078: scope projection values must be trusted strings, not coercible
// objects/arrays. Synthetic document and actor only; no PDO/HTTP/AEAT.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/Contract/DocumentAuthorizationPolicyInterface.php';
require dirname(__DIR__) . '/src/Service/ResolvedDocumentAuthorizationPolicy.php';

use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

final class ProjectionCastsToFull
{
    public function __toString(): string { return 'FULL'; }
}
final class ProjectionThrowsOnCast
{
    public function __toString(): string { throw new RuntimeException('Never coerce an untrusted permission'); }
}
$uuid = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
$other = 'bc2e0c4a-0436-4f3a-afe1-ef036f1a9bcd';
$invoice = ['UUID_FACTURA' => $uuid];
$document = ['UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF'];
$cases = [
    'specific FULL string' => [['invoices' => [$uuid => 'FULL']], true],
    'specific full lowercase string' => [['invoices' => [$uuid => 'full']], true],
    'specific MINIMAL string' => [['invoices' => [$uuid => 'MINIMAL']], false],
    'global FULL string' => [['all' => true, 'projection' => 'FULL'], true],
    'global full lowercase string' => [['all' => true, 'projection' => 'full'], true],
    'global MINIMAL string' => [['all' => true, 'projection' => 'MINIMAL'], false],
    'specific Stringable FULL is not a permission' => [['invoices' => [$uuid => new ProjectionCastsToFull()]], false],
    'global Stringable FULL is not a permission' => [['all' => true, 'projection' => new ProjectionCastsToFull()], false],
    'specific throwing Stringable cannot break policy' => [['invoices' => [$uuid => new ProjectionThrowsOnCast()]], false],
    'global throwing Stringable cannot break policy' => [['all' => true, 'projection' => new ProjectionThrowsOnCast()], false],
    'specific array projection cannot emit PHP warning' => [['invoices' => [$uuid => ['FULL']]], false],
    'global array projection cannot emit PHP warning' => [['all' => true, 'projection' => ['FULL']], false],
    'specific null projection' => [['invoices' => [$uuid => null]], false],
    'global null projection' => [['all' => true, 'projection' => null], false],
    'specific boolean projection' => [['invoices' => [$uuid => true]], false],
    'global integer projection' => [['all' => true, 'projection' => 1], false],
    'specific MINIMAL overrides global FULL' => [['invoices' => [$uuid => 'MINIMAL'], 'all' => true, 'projection' => 'FULL'], false],
    'unrelated specific scope retains valid global FULL' => [['invoices' => [$other => 'MINIMAL'], 'all' => true, 'projection' => 'FULL'], true],
    'case alias still denies' => [['invoices' => [strtoupper($uuid) => 'FULL'], 'all' => true, 'projection' => 'FULL'], false],
    'malformed invoice scope map fails closed' => [['invoices' => 'FULL', 'all' => true, 'projection' => 'FULL'], false],
];
$passed = 0;
$failed = 0;
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
try {
    $policy = new ResolvedDocumentAuthorizationPolicy();
    foreach ($cases as $label => [$scope, $expected]) {
        try {
            $actual = $policy->canDownload(['invoice_scope' => $scope], $invoice, [], $document);
            if ($actual !== $expected) {
                throw new RuntimeException('expected ' . ($expected ? 'ALLOW' : 'DENY') . ', got ' . ($actual ? 'ALLOW' : 'DENY'));
            }
            ++$passed;
            echo '[PASS] ', $label, PHP_EOL;
        } catch (Throwable $error) {
            ++$failed;
            fwrite(STDERR, '[FAIL] ' . $label . ': ' . $error->getMessage() . PHP_EOL);
        }
    }
} finally {
    restore_error_handler();
}
echo "UC-078 scope projection types: {$passed}/", count($cases), " PASS, {$failed} FAIL\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
