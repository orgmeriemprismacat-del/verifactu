<?php
declare(strict_types=1);

/**
 * Read-only UC-002 release gate. The shared manifest belongs to #976.
 * This checker never adds files to the manifest or deploys anything.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

const UC002_PAY_RUNTIME = [
    'public/api/payments/manual-notice.php',
    'scripts/process-uc002-manual-receipt-notice.php',
    'scripts/queue-uc002-manual-receipt-notice.php',
    'scripts/recover-uc002-web-payment.php',
    'src/Domain/EnrollmentInvoiceNetCapacity.php',
    'src/Service/ManualCourseReceiptDeliveryWorker.php',
    'src/Service/ManualCourseReceiptMailComposer.php',
    'src/Service/ManualCourseReceiptNoticePlan.php',
    'src/Service/ManualCourseReceiptNoticeService.php',
    'src/Service/Uc002ManualInvoiceScopeGuard.php',
    'src/Service/OrderedEnrollmentPaymentPlan.php',
    'src/Service/OrdinaryEnrollmentPaymentProjection.php',
    'src/Service/Uc002ManualNoticeWebReader.php',
    'src/Service/Uc002WebPaymentProjectionRuntime.php',
    'src/Service/Uc002PostcommitAckGuard.php',
    'src/Service/Uc002PostcommitReceiptSourceGuard.php',
    'src/Service/Uc002OrdinaryInvoiceChargeScope.php',
];

function uc002ReleaseCheck(array $manifest, callable $exists): array
{
    $files = $manifest['sifFiles'] ?? null;
    if (!is_array($files) || !array_is_list($files)) {
        return ['status' => 'INVALID_MANIFEST', 'missing' => [], 'absent_source' => []];
    }
    $present = [];
    foreach ($files as $file) {
        if (!is_string($file) || $file === '' || isset($present[$file])) {
            return ['status' => 'INVALID_MANIFEST', 'missing' => [], 'absent_source' => []];
        }
        $present[$file] = true;
    }
    $missing = [];
    $absent = [];
    foreach (UC002_PAY_RUNTIME as $path) {
        if (!isset($present[$path])) $missing[] = $path;
        if (!$exists($path)) $absent[] = $path;
    }
    return [
        'status' => $absent !== [] ? 'MISSING_SOURCE'
            : ($missing !== [] ? 'NO_GO_MANIFEST' : 'STATIC_CANDIDATE_REQUIRES_RUNTIME'),
        'missing' => $missing,
        'absent_source' => $absent,
    ];
}

if (count($argv) === 2 && $argv[1] === '--self-test') {
    $complete = ['sifFiles' => UC002_PAY_RUNTIME];
    $checks = [
        'complete does not certify runtime' =>
            uc002ReleaseCheck($complete, static fn(string $p): bool => true)['status'] === 'STATIC_CANDIDATE_REQUIRES_RUNTIME',
        'one missing manifest entry is NO_GO' =>
            uc002ReleaseCheck(['sifFiles' => array_slice(UC002_PAY_RUNTIME, 1)], static fn(string $p): bool => true)['status'] === 'NO_GO_MANIFEST',
        'missing source has distinct failure' =>
            uc002ReleaseCheck($complete, static fn(string $p): bool => false)['status'] === 'MISSING_SOURCE',
        'duplicate file rejects malformed manifest' =>
            uc002ReleaseCheck(['sifFiles' => [UC002_PAY_RUNTIME[0], UC002_PAY_RUNTIME[0]]], static fn(string $p): bool => true)['status'] === 'INVALID_MANIFEST',
        'non-list manifest is invalid' =>
            uc002ReleaseCheck(['sifFiles' => ['key' => 'value']], static fn(string $p): bool => true)['status'] === 'INVALID_MANIFEST',
        'all seventeen files detected when not listed' =>
            count(uc002ReleaseCheck(['sifFiles' => []], static fn(string $p): bool => true)['missing']) === 17,
    ];
    $passed = 0;
    foreach ($checks as $name => $pass) {
        echo ($pass ? '[PASS] ' : '[FAIL] '), $name, PHP_EOL;
        if ($pass) ++$passed;
    }
    echo "UC002 release gate: {$passed}/", count($checks), PHP_EOL;
    exit($passed === count($checks) ? 0 : 1);
}
if (count($argv) !== 1) {
    fwrite(STDERR, "Usage: php run-uc002-release-contract-no-db.php [--self-test]\n");
    exit(2);
}

$root = dirname(__DIR__);
$raw = @file_get_contents($root . '/config/pay-domain-deployment.json');
if (!is_string($raw)) {
    fwrite(STDERR, "UC002 release manifest unavailable\n");
    exit(2);
}
try { $manifest = json_decode($raw, true, 128, JSON_THROW_ON_ERROR); }
catch (JsonException) { $manifest = null; }
if (!is_array($manifest)) {
    fwrite(STDERR, "UC002 release manifest JSON invalid\n");
    exit(2);
}
$report = uc002ReleaseCheck(
    $manifest,
    static fn(string $path): bool => is_file($root . '/' . $path)
);
echo json_encode([
    'uc' => 'UC-002',
    'inspection' => 'static_read_only',
    'required_runtime_paths' => count(UC002_PAY_RUNTIME),
    'verified_at_runtime' => false,
    'production_authorized' => false,
] + $report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit(match ($report['status']) {
    'STATIC_CANDIDATE_REQUIRES_RUNTIME' => 0,
    'NO_GO_MANIFEST' => 3,
    default => 2,
});
