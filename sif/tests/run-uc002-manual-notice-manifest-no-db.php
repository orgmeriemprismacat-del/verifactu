<?php
declare(strict_types=1);

/**
 * Static release-fence inventory for the UC-002/UC-058 manual receipt notice.
 * This checks staged code and manifest consistency, NOT delivery or deployment.
 * Never connects to MySQL, runs SMTP, changes an invoice or invokes a worker.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
if (count($argv) !== 1) {
    fwrite(STDERR, "Usage: php run-uc002-manual-notice-manifest-no-db.php\n");
    exit(2);
}

$root = dirname(__DIR__);
$required = [
    'public/api/payments/manual-notice.php',
    'scripts/process-uc002-manual-receipt-notice.php',
    'scripts/queue-uc002-manual-receipt-notice.php',
    'src/Service/ManualCourseReceiptDeliveryWorker.php',
    'src/Service/ManualCourseReceiptMailComposer.php',
    'src/Service/ManualCourseReceiptNoticePlan.php',
    'src/Service/ManualCourseReceiptNoticeService.php',
    'src/Service/Uc002ManualNoticeWebReader.php',
];
$manifestFile = $root . '/config/pay-domain-deployment.json';
if (!is_file($manifestFile) || is_link($manifestFile)) {
    fwrite(STDERR, "UC002 notice manifest not found or unsafe\n");
    exit(2);
}
try {
    $json = json_decode((string) file_get_contents($manifestFile), true, 256, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    fwrite(STDERR, "Invalid UC002 PAY manifest\n");
    exit(2);
}
$sifFiles = is_array($json) ? ($json['sifFiles'] ?? null) : null;
$checks = [];
$checks['manifest_is_unique_list'] = is_array($sifFiles) && array_is_list($sifFiles)
    && count($sifFiles) === count(array_unique($sifFiles));
$realRoot = realpath($root);
foreach ($required as $path) {
    $file = $root . '/' . $path;
    $realFile = realpath($file);
    $checks['listed:' . $path] = is_array($sifFiles)
        && in_array($path, $sifFiles, true)
        && is_string($realRoot) && is_string($realFile)
        && str_starts_with($realFile, $realRoot . DIRECTORY_SEPARATOR)
        && is_file($file) && !is_link($file);
}
$read = static function (string $path) use ($root): string {
    $file = $root . '/' . $path;
    return is_file($file) && !is_link($file)
        ? (string) file_get_contents($file) : '';
};
$endpoint = $read($required[0]);
$code503 = strpos($endpoint, 'http_response_code(503);');
$return = strpos($endpoint, "return;\n\nrequire dirname(__DIR__, 3) . '/src/autoload.php';");
$checks['http_remains_503_before_dispatch'] = $code503 !== false && $return !== false
    && $code503 < $return;
$worker = $read('src/Service/ManualCourseReceiptDeliveryWorker.php');
$checks['smtp_requires_two_explicit_optins_and_development'] =
    str_contains($worker, "getenv('SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED') !== '1'")
    && str_contains($worker, "getenv('SIF_UC002_MANUAL_RECEIPT_SMTP_ENABLED') !== '1'")
    && str_contains($worker, "!== 'development'")
    && str_contains($worker, "'SENDING', 'FAILED', 'CANCELLED'");
$queue = $read($required[2]);
$checks['queue_defaults_to_preview_and_needs_optin'] =
    str_contains($queue, "\$apply = false;")
    && str_contains($queue, "getenv('SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED') !== '1'")
    && str_contains($queue, ': $service->preview($sif, $web, $uuid)');
$process = $read($required[1]);
$checks['smtp_cli_requires_explicit_send_and_no_prod'] =
    str_contains($process, "\$send = count(\$args) === 2 && \$args[1] === '--send';")
    && str_contains($process, "\$env !== 'development'")
    && str_contains($process, "'INSPECT_ONLY'");
$failed = array_keys(array_filter($checks, static fn(bool $ok): bool => !$ok));
echo json_encode([
    'uc' => 'UC-002/UC-058',
    'status' => $failed === [] ? 'STAGED_MANIFEST_STATIC_OK_NO_GO' : 'STATIC_GATE_FAILED',
    'checks' => $checks,
    'failed' => $failed,
    'http_tested' => false,
    'mysql_tested' => false,
    'smtp_tested' => false,
    'deploy_allowed' => false,
    'production_authorized' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
