<?php
declare(strict_types=1);

// UC-058 source-only regression: never executes fiscal or notification code.
// PHP execution intentionally deferred by #1239.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$path = dirname(__DIR__) . '/src/Service/Uc023FirstManualSettlementDispatcher.php';
$source = file_get_contents($path);
if (!is_string($source)) {
    fwrite(STDERR, "UC-058 dispatcher source unavailable\n");
    exit(2);
}
token_get_all($source, TOKEN_PARSE);
$tests = [
    'single canonical money writer' =>
        substr_count($source, '->executeHumanReviewed(') === 1,
    'original confirmed SIF receipt retained' =>
        str_contains($source, "'status'=>'SIF_ATOMIC_FIRST_MANUAL_SETTLEMENT_COMMITTED'"),
    'summary fallback is pending' =>
        str_contains($source, "'UC047_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW'") &&
        str_contains($source, "'invoice_issued'=>false"),
    'notice fallback is pending' =>
        str_contains($source, "'UC058_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW'") &&
        str_contains($source, "'notification_queued'=>false"),
    'no retry payment' =>
        str_contains($source, "'safe_to_repeat_settlement'=>false") &&
        str_contains($source, "'retry_payment'=>false"),
    'no implied SMTP delivery' =>
        str_contains($source, "'smtp_attempted'=>false"),
    'summary has a whitelisted review code' =>
        str_contains($source, "'web_summary_code'=>self::safePostcommitCode(") &&
        str_contains($source, "'UC047_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW'"),
    'notice has a whitelisted review code' =>
        str_contains($source, "'notification_code'=>self::safePostcommitCode(") &&
        str_contains($source, "'UC058_POSTCOMMIT_EXCEPTION_REQUIRES_REVIEW'"),
    'raw errors not reflected in ACK' =>
        str_contains($source, 'private static function safePostcommitCode(') &&
        str_contains($source, 'in_array($code, $allowed, true)'),

];
$commit = strpos($source, '$issued = (new ManualFirstFractionApprovedSettlement())->executeHumanReviewed(');
$web = strpos($source, '$projection = (new Uc023WebPaymentProjectionRuntime())->afterCommit(');
$summary = strpos($source, '$summary = (new Uc047PostcommitInvoiceSummaryRuntime())->afterCommit(');
$notice = strpos($source, '$notice = (new Uc023PostcommitManualNoticeRuntime())->afterCommit(');
$tests['ordered postcommit consumers'] =
    $commit !== false && $web !== false && $summary !== false && $notice !== false &&
    $commit < $web && $web < $summary && $summary < $notice;
$start = strpos($source, '$summary = [', $web ?: 0);
$tests['summary exception fence'] = $start !== false && $summary !== false &&
    str_contains(substr($source, $start, $summary - $start), 'try {') &&
    str_contains(substr($source, $summary, 450), 'catch (\\Throwable)');
$start = strpos($source, '$notice = [', $summary ?: 0);
$tests['notice exception fence'] = $start !== false && $notice !== false &&
    str_contains(substr($source, $start, $notice - $start), 'try {') &&
    str_contains(substr($source, $notice, 450), 'catch (\\Throwable)');
foreach ($tests as $name => $pass) {
    if (!$pass) {
        fwrite(STDERR, "FAIL: ".$name."\n");
        exit(1);
    }
}
echo "UC-058 first F1 postcommit exception fence: ".count($tests)." structural checks ready\n";
