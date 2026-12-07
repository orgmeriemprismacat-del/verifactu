<?php

declare(strict_types=1);

/**
 * Pure source contract: AEAT/PDF diagnostic changes must remain read-only
 * until their original, independently gated worker is explicitly invoked.
 * Never opens MySQL, SMTP, SOAP, PHP CLI subprocesses or a fiscal queue.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
$root = dirname(__DIR__);
$read = static function (string $path) use ($root): string {
    $contents = file_get_contents($root . '/' . $path);
    if (!is_string($contents) || $contents === '') {
        throw new RuntimeException('Missing diagnostic source');
    }
    token_get_all($contents, TOKEN_PARSE);
    return $contents;
};

$wrapper = $read('scripts/comvive-postpayment-aeat-readiness.php');
$testWorkerWrapper = $read('scripts/comvive-postpayment-aeat-test.php');
$preflight = $read('scripts/preflight-aeat-worker.php');
$worker = $read('scripts/run-aeat-worker.php');
$pdf = $read('scripts/run-document-worker.php');
$recorder = $read('src/Service/PostPaymentCronResultRecorder.php');
$inspector = $read('src/Service/PostPaymentPipelineInspector.php');
$smtpProfile = $read('src/Service/CoursePaymentLegacySmtpProfile.php');
$smtpPreflight = $read('scripts/comvive-course-legacy-notice-preflight.php');
$manifest = json_decode($read('config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);

$checks = [
    'new Comvive AEAT readiness is CLI and DEV TEST only' =>
        str_contains($wrapper, "PHP_SAPI !== 'cli'")
        && str_contains($wrapper, "'development'")
        && str_contains($wrapper, "'test'"),
    'AEAT tasks initialize private log writer before loading configuration' =>
        strpos($wrapper, 'require_once $root . \'/src/Service/PostPaymentCronResultRecorder.php\'')
            < strpos($wrapper, '$config = require $root . \'/config/sif.php\'')
        && strpos($testWorkerWrapper, 'require_once $root . \'/src/Service/PostPaymentCronResultRecorder.php\'')
            < strpos($testWorkerWrapper, '$config = require $root . \'/config/sif.php\'')
        && str_contains($wrapper, "'AEAT_READINESS_CONFIG_BOOTSTRAP_FAILED'")
        && str_contains($testWorkerWrapper, "'AEAT_CONFIG_BOOTSTRAP_FAILED'"),
    'missing private reports are reported to Comvive stderr' =>
        str_contains($recorder, 'POSTPAYMENT_PRIVATE_REPORT_WRITE_FAILED')
        && str_contains($recorder, "'AEAT_WORKER_EXITED_BEFORE_RESULT'")
        && str_contains($recorder, "'NO_MACHINE_RESULT'"),
    'preflight never dispatches AEAT or fiscal/payment writes' =>
        str_contains($wrapper, "'/scripts/preflight-aeat-worker.php'")
        && !str_contains($wrapper, 'run-aeat-worker.php')
        && !str_contains($wrapper, '--send-test')
        && !str_contains($wrapper, 'runOnce(')
        && !str_contains($wrapper, 'processNext(')
        && !str_contains($wrapper, 'issueInvoice(')
        && !str_contains($wrapper, 'registerPayment('),
    'preflight checks migration hashes and columns read-only' =>
        str_contains($preflight, 'MigrationRunner(')
        && str_contains($preflight, '->inspect($db)')
        && !str_contains($preflight, '->migrate(')
        && str_contains($preflight, "'schema_audit'")
        && str_contains($preflight, "'failed_check_keys'")
        && str_contains($preflight, "'failed_check_count'")
        && str_contains($preflight, "'configuration_failed_checks'"),
    'preflight distinguishes schema, queue and tax-scope checks' =>
        str_contains($preflight, "'SCHEMA_AUDIT'")
        && str_contains($preflight, "'QUEUE_READ'")
        && str_contains($preflight, "'INVOICE_TYPE_SCOPE'")
        && str_contains($preflight, "'error_stage'"),
    'AEAT worker reports safe failure stage but retains canonical queue' =>
        str_contains($worker, "'TRANSPORT_SETUP'")
        && str_contains($worker, "'SIF_DATABASE'")
        && str_contains($worker, "'SCHEMA_AUDIT'")
        && str_contains($worker, "'INVOICE_TYPE_SCOPE'")
        && str_contains($worker, "'QUEUE_PROCESS'")
        && str_contains($worker, '->runOnce(')
        && !str_contains($worker, '$error->getMessage()'),
    'PDF reports redacted errors without changing its queue runner' =>
        str_contains($pdf, "'DOCUMENT_QUEUE'")
        && str_contains($pdf, "'PRIVATE_STORAGE'")
        && str_contains($pdf, '->processNext()')
        && !str_contains($pdf, '$error->getMessage()'),
    'private reporter stores sanitized failure names and no raw stderr' =>
        str_contains($recorder, "'AEAT_READINESS'")
        && str_contains($recorder, "'postpayment-aeat-readiness-last.json'")
        && str_contains($recorder, "'schema_failed_checks'")
        && str_contains($recorder, "'configuration_failed_checks'")
        && str_contains($recorder, "'reason'")
        && !str_contains($recorder, 'stream_get_contents(STDERR)'),
    'pipeline lists independent, effective AEAT/PDF/mail flags' =>
        str_contains($inspector, "'aeat_test_dev_enabled'")
        && str_contains($inspector, "'pdf_dev_enabled'")
        && str_contains($inspector, "'course_fiscal_smtp_dev_enabled'")
        && str_contains($inspector, "'aeat_readiness_script_present'")
        && !str_contains($inspector, 'runOnce('),
    'SMTP diagnostics classify WEB.params issues without exposing credentials' =>
        str_contains($smtpProfile, "'PROFILE_MISSING_OR_MULTIPLE'")
        && str_contains($smtpProfile, "'PROFILE_FIELDS_INVALID'")
        && str_contains($smtpProfile, "'SOURCE_NOT_WEB_DEV'")
        && str_contains($smtpProfile, "'status_code'")
        && str_contains($inspector, "'smtp_profile_status_code'")
        && str_contains($smtpPreflight, "'WEB_CONNECTION_UNAVAILABLE'"),
    'private diagnostic deployed exactly once to PAY' =>
        count(array_filter(
            $manifest['sifFiles'] ?? [],
            static fn (mixed $path): bool =>
                $path === 'scripts/comvive-postpayment-aeat-readiness.php'
        )) === 1,
];
$failed = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL '), $name, PHP_EOL;
    if (!$ok) ++$failed;
}
echo 'UC058 AEAT/PDF diagnostic read-only: ',
    count($checks) - $failed, '/', count($checks),
    ' contracts PASS (no DB, SOAP or SMTP)', PHP_EOL;
exit($failed === 0 ? 0 : 1);
