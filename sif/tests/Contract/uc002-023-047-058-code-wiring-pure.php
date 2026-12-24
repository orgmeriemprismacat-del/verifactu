<?php
declare(strict_types=1);

/**
 * UC-002/023/047/058 code-wiring audit for the single composed checkout.
 *
 * Read-only source contract: never instantiates a SIF service, reads a DB,
 * makes an HTTP/SMTP call, issues money or changes release flags.
 * Running this contract does NOT authorize removing 503/410 or a cutover.
 * Native PHP execution is deferred under issue #1239.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__, 3);
$read = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Missing or untrusted composition source: ' . $relative);
    }
    $source = file_get_contents($path);
    if (!is_string($source)) {
        throw new RuntimeException('Cannot inspect composition source: ' . $relative);
    }
    if (str_ends_with($relative, '.php')) {
        token_get_all($source, TOKEN_PARSE);
    }
    return $source;
};

$manifest = json_decode($read('sif/config/pay-domain-deployment.json'),
    true, 64, JSON_THROW_ON_ERROR);
if (!is_array($manifest) || !is_array($manifest['sifFiles'] ?? null)
    || !is_array($manifest['webFiles'] ?? null)
    || !is_array($manifest['webRuntimeFiles'] ?? null)) {
    throw new RuntimeException('Incomplete PAY release manifest');
}
$required = [
    'scripts/recover-uc023-web-family.php',
    'src/Service/Uc023FamilyPostcommitRecovery.php',
    'src/Service/Uc047PostcommitInvoiceSummaryRuntime.php',
    'src/Service/Uc023PostcommitManualNoticeRuntime.php',
    'src/Service/ManualCourseReceiptNoticeService.php',
    'src/Service/ManualCourseReceiptDeliveryWorker.php',
    'src/Service/ManualCourseReceiptNoticeService.php',
    'src/Service/ManualCourseReceiptNoticePlan.php',
    'src/Service/Uc002OrdinaryManualReceiptPostcommitRuntime.php',
    'public/api/payments/register.php',
    'public/api/payments/uc023-first-manual-settlement.php',
    'scripts/process-redsys-callback-queue.php',
    'src/Service/LegacySyncService.php',
];
$checks = [];
foreach ($required as $relative) {
    $checks['PAY manifest requires '.$relative] =
        in_array($relative, $manifest['sifFiles'], true);
}
$checks['PAY manifest has no duplicate SIF paths'] =
    count($manifest['sifFiles']) === count(array_unique($manifest['sifFiles']));
$cli = $read('sif/scripts/recover-uc023-web-family.php');
$helper = $read('sif/src/Service/Uc023FamilyPostcommitRecovery.php');
$summary = $read('sif/src/Service/Uc047PostcommitInvoiceSummaryRuntime.php');
$notice = $read('sif/src/Service/Uc023PostcommitManualNoticeRuntime.php');
$worker = $read('sif/src/Service/ManualCourseReceiptDeliveryWorker.php');
$redsys = $read('sif/scripts/process-redsys-callback-queue.php');
$redsysProcessor = $read('sif/src/Service/RedsysLegacySyncingProcessor.php');
$api = $read('sif/public/api/payments/uc023-first-manual-settlement.php');
$intraApi = $read('intranet/SifInternalApiClient.php');
$intraPayment = $read('intranet/app/ajax/alumnes/efectuarPagament.php');
$intraF1 = $read('intranet/app/ajax/alumnes/uc023FirstManualSettlement.php');
$intraPage = $read('intranet/alumnes-pagaments.php');
$front = $read('intranet/js/uc023-first-manual-settlement.js');
$register = $read('sif/public/api/payments/register.php');
$ordinaryRecovery = $read('sif/scripts/recover-uc002-web-payment.php');
$ordinary = $read('sif/src/Service/Uc002OrdinaryManualReceiptPostcommitRuntime.php');
$manualNotice = $read('sif/src/Service/ManualCourseReceiptNoticeService.php');
$manualPlan = $read('sif/src/Service/ManualCourseReceiptNoticePlan.php');
$manualNoticeApi = $read('sif/public/api/payments/manual-notice.php');

$pos = static fn (string $source, string $needle): int => strpos($source, $needle) === false
    ? -1 : (int) strpos($source, $needle);
$checks['one private CLI resumes only after WEB projection'] =
    $pos($cli, '->sync($sif, $web, $idInsc)') >= 0
    && $pos($cli, '->resume($sif, $config, $idInsc, $result)') >
        $pos($cli, '->sync($sif, $web, $idInsc)');
$checks['original payment owner IDPAG is checked before UC047'] =
    str_contains($helper, "self::positiveId(\$row['IDPAG'] ?? null) !== \$expectedIdpag")
    && str_contains($helper, "(\$row['idpag'] ?? null) !== \$familyIdpag");
$checks['original cents never exceed verified WEB paid total'] =
    str_contains($helper, "if (\$recoveredCents > self::cents(\$family['projected_payment']))");
$checks['only one original F1 invoice can support receipt summary'] =
    str_contains($helper, "(\$summary['invoice_count'] ?? null) === 1");
$checks['UC047 versioned verified summary precedes UC058'] =
    $pos($helper, 'if (self::verifiedSummary($summary, $payment))') >= 0
    && $pos($helper, 'new Uc023PostcommitManualNoticeRuntime()') >
        $pos($helper, 'if (self::verifiedSummary($summary, $payment))');
$checks['no economic or SMTP writers in recovery'] =
    !str_contains($cli, '->executeHumanReviewed(')
    && !str_contains($helper, '->executeHumanReviewed(')
    && !str_contains($cli, '->send(')
    && !str_contains($helper, '->send(');
$checks['postcommit original journal/notice opt-in remains OFF by default'] =
    str_contains($summary, "SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED")
    && str_contains($notice, "SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED");
$checks['manual mail worker requires explicit SMTP opt-in'] =
    str_contains($worker, 'SIF_UC002_MANUAL_RECEIPT_SMTP_ENABLED')
    && str_contains($worker, 'SIF_UC023_MANUAL_INSTALLMENT_SMTP_ENABLED');
$checks['Redsys UC047 summary writer opens only if flag ON'] =
    str_contains($redsys, "getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'")
    && str_contains($redsys, 'Uc047LegacyWebWriterConnection::open(')
    && str_contains($redsysProcessor, '$this->summaryWriterDb');
$checks['Intranet uses existing signed settlement path'] =
    str_contains($intraApi, '/api/payments/uc023-first-manual-settlement.php')
    && str_contains($intraF1, '->settleUc023FirstManual(')
    && str_contains($api, "'/api/payments/uc023-first-manual-settlement.php'");
$checks['terminal browser does not submit new fiscal or monetary data'] =
    str_contains($front, "JSON.stringify({action:'ISSUE_FIRST_MANUAL_F1',uuid_review:review})");
$checks['intranet page 503 is before any component load'] =
    $pos($intraPage, 'http_response_code(503);') >= 0
    && $pos($intraPage, 'http_response_code(503);') <
        $pos($intraPage, 'require_once');
$checks['intranet monetary routes remain hard 503'] =
    $pos($intraPayment, 'http_response_code(503);') >= 0
    && $pos($intraPayment, 'http_response_code(503);') <
        $pos($intraPayment, 'require_once')
    && $pos($intraF1, 'http_response_code(503);') >= 0
    && $pos($intraF1, 'http_response_code(503);') <
        $pos($intraF1, 'require_once');
$checks['SIF signed first F1 route remains hard 503'] =
    $pos($api, 'http_response_code(503);') >= 0
    && $pos($api, 'http_response_code(503);') <
        $pos($api, 'require dirname(__DIR__,3)');
$checks['UC002 ordinary notice follows committed SIF and WEB projection'] =
    $pos($register, 'PaymentActionGateway(') >= 0
    && $pos($register, '$result[\'web_projection\'] =') >= 0
    && $pos($register, '$result[\'manual_receipt_notice\'] =') >
        $pos($register, '$result[\'web_projection\'] =');
$checks['UC002 ordinary recovery resumes after successful WEB commit'] =
    $pos($ordinaryRecovery, '->sync($sif, $web, $invoice)') >= 0
    && $pos($ordinaryRecovery, '->afterCommit($sif, $config, $originalCommand, $typedReceipt, $projectionAck)') >
        $pos($ordinaryRecovery, '->sync($sif, $web, $invoice)')
    && str_contains($ordinaryRecovery, 'UC002_WEB_RECOVERY_ACK_NOT_VERIFIED');
$checks['UC002 recovery source is persisted SIF, not browser'] =
    str_contains($ordinaryRecovery, 'pt.IDEMPOTENCY_KEY, pt.IDPAG')
    && str_contains($ordinaryRecovery, 'pt.REFERENCIA_BANCARIA, pt.BANK_NAME')
    && str_contains($ordinaryRecovery, "'idempotency_reused' => true");
$checks['UC002 recovery postcommit construction is within try'] =
    str_contains($ordinaryRecovery,
        "try {\n                \$notice = (new Uc002OrdinaryManualReceiptPostcommitRuntime())")
    && str_contains($ordinaryRecovery, "'UC002_RECOVERED_NOTICE_REQUIRES_REVIEW'");
$checks['UC002 recovery keeps inspection and no CHARGE retry'] =
    str_contains($ordinaryRecovery, "if (!$apply)")
    && str_contains($ordinaryRecovery, "count($receipts) > 100")
    && !str_contains($ordinaryRecovery, '->registerPayment(')
    && !str_contains($ordinaryRecovery, '->executeHumanReviewed(')
    && !str_contains($ordinaryRecovery, '->send(');
$checks['UC002 ordinary notice keeps separate original and UC047 gates'] =
    str_contains($ordinary, 'SIF_UC002_ORDINARY_POSTCOMMIT_NOTICE_ENABLED')
    && str_contains($ordinary, 'SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED')
    && str_contains($ordinary, 'SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED')
    && str_contains($ordinary, 'SIF_UC047_WEB_WRITE_ENABLED');
$checks['UC002 ordinary notice requires original ACK and cents before UC047 writer'] =
    str_contains($ordinary, 'Uc002PostcommitAckGuard::assertCoherent($receipt)')
    && str_contains($ordinary, 'Uc002PostcommitReceiptSourceGuard::assertPayload($command)')
    && str_contains($ordinary, 'StrictMoneyCents::parse(')
    && $pos($ordinary, 'if ($amount <= 0 || $allocated !== $amount)') <
        $pos($ordinary, 'new Uc047PostcommitInvoiceSummaryRuntime(');
$checks['UC047 only accepts static flow flags, preserving UC023 default'] =
    str_contains($summary, "SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED")
    && str_contains($summary, "SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED")
    && str_contains($summary, "getenv($this->flowGate)")
    && str_contains($summary, "Unsupported UC-047 postcommit flow gate");
$checks['UC058 manual receipts require live F1/A even for ordinary existing invoice'] =
    str_contains($manualNotice, "Manual receipt requires an ordinary original F1/A invoice")
    && str_contains($manualNotice, "Manual receipt invoice has a linked rectification")
    && str_contains($manualPlan, "Manual receipt has no ordinary valid F1/A fiscal invoice");
$checks['UC002 ordinary notice does not create money or SMTP'] =
    !str_contains($ordinary, '->registerPayment(')
    && !str_contains($ordinary, '->executeHumanReviewed(')
    && !str_contains($ordinary, '->send(');
$checks['existing HMAC manual-notice endpoint remains hard 503'] =
    in_array('public/api/payments/manual-notice.php', $manifest['sifFiles'], true)
    && $pos($manualNoticeApi, 'http_response_code(503);') >= 0
    && $pos($manualNoticeApi, 'http_response_code(503);') <
        $pos($manualNoticeApi, "require dirname(__DIR__, 3)")
    && str_contains($manualNoticeApi, 'InternalApiAuthenticator')
    && !str_contains($intraApi, 'function queueManualReceiptNotice(');
$checks['old money GET never used for UC023 first F1'] =
    str_contains($api, "strtoupper((string) (\$_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST'")
    && str_contains($intraF1, "strtoupper((string)(\$_SERVER['REQUEST_METHOD']??''))!=='POST'");

$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
foreach ($failed as $name) {
    fwrite(STDERR, 'FAIL: ' . $name . PHP_EOL);
}
echo sprintf("UC-002/023/047/058 wiring source contract: %d PASS / %d FAIL (NO_DB_NO_SMTP)\n",
    count($checks) - count($failed), count($failed));
exit($failed === [] ? 0 : 1);
