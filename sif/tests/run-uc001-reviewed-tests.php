<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Reuse the existing UC-001 tests. --mysql is destructive only within the
// localhost sif_test* boundary enforced by TestDatabase; never run on hosting.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

$mode = $argv[1] ?? '--unit';
if (!in_array($mode, ['--unit', '--mysql'], true) || count($argv) > 2) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc001-reviewed-tests.php [--unit|--mysql]\n");
    exit(2);
}

$files = $mode === '--unit' ? [
    'Unit/FiscalYearResolverTest.php',
    'Unit/InvoicePayloadValidatorTest.php',
    'Unit/ManualInvoicePayloadBuilderTest.php',
    'Unit/InternalInvoiceIssueScopeResolverTest.php',
    'Unit/InternalInvoiceIssuePayloadPolicyTest.php',
    'Unit/PayloadIdempotencyValidatorTest.php',
    'Unit/FiscalPdfPreissueValidationTest.php',
    'Integration/InvoiceIssueHttpEndpointTest.php',
    'Integration/InvoiceIssuePreflightScriptTest.php',
] : [
    'Integration/IssueInvoiceTest.php',
    'Integration/CommercialCourseInstallmentInvoiceCoverageTest.php',
    'Integration/InvoicePdfJobRecoveryServiceTest.php',
    'Integration/InvoiceIssuePreproductionVerificationTest.php',
    'Integration/InternalApiAuthenticatorTest.php',
    'Integration/InvoiceIssueContentionTest.php',
    'Integration/InvoiceIssueSignedHttpTest.php',
    'Integration/Uc001RuntimeTraceExportTest.php',
    'Integration/ManualInvoiceServiceTest.php',
    'Integration/ManualCourseInvoiceServiceTest.php',
    'Integration/InvoiceBeforePaymentServiceTest.php',
];

$lockDb = null;
$lockName = null;
$results = [];
$infrastructureError = null;
try {
    // Report missing runtime prerequisites as infrastructure errors, before
    // any case can be misreported as a functional regression or use MySQL.
    if (!function_exists('mb_strlen')) {
        throw new RuntimeException(
            'Missing required PHP function mb_strlen (enable mbstring); no UC-001 tests executed.'
        );
    }
    if ($mode === '--mysql') {
        $lockDb = TestDatabase::connect();
        $lockName = 'sif_tests:' . $lockDb->query('SELECT DATABASE()')->fetchColumn();
        $lock = $lockDb->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            $lockName = null;
            throw new RuntimeException('Another suite owns the isolated test database.');
        }
        TestDatabase::fresh();
    }
    foreach ($files as $relative) {
        require_once __DIR__ . '/' . $relative;
        $class = 'Prisma\\Sif\\Tests\\' . str_replace('/', '\\', substr($relative, 0, -4));
        $reflection = new ReflectionClass($class);
        $instance = $reflection->newInstance();
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), 'test')) {
                continue;
            }
            $result = ['test' => $class . '::' . $method->getName(), 'passed' => true];
            try {
                $method->invoke($instance);
            } catch (Throwable $exception) {
                $result['passed'] = false;
                $result['error'] = $exception->getMessage();
            }
            $results[] = $result;
        }
    }
} catch (Throwable $exception) {
    $infrastructureError = $exception->getMessage();
} finally {
    if ($lockDb !== null && $lockName !== null) {
        $lockDb->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

$passed = count(array_filter($results, static fn (array $result): bool => $result['passed']));
$failed = count($results) - $passed;
echo json_encode([
    'uc' => 'UC-001', 'mode' => $mode, 'php_version' => PHP_VERSION,
    'date_utc' => gmdate('c'), 'passed' => $passed, 'failed' => $failed,
    'infrastructure_error' => $infrastructureError, 'tests' => $results,
    'limits' => '--unit includes static endpoint assertions, not real HTTP; --mysql uses synthetic local data, not hosting/PROD or browser E2E.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
exit($infrastructureError !== null || $failed > 0 || $passed === 0 ? 1 : 0);
