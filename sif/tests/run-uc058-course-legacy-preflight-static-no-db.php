<?php

declare(strict_types=1);

/**
 * No database/network/SMTP. Statically verifies the new no-arguments private
 * PAY-DEV preflight cannot perform economic/fiscal/email side effects.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
$root = dirname(__DIR__);
$path = $root . '/scripts/comvive-course-legacy-notice-preflight.php';
$php = @file_get_contents($path);
if (!is_string($php) || $php === '') exit(2);
token_get_all($php, TOKEN_PARSE);
$manifest = json_decode(
    (string) file_get_contents($root . '/config/pay-domain-deployment.json'),
    true, 128, JSON_THROW_ON_ERROR
);
$checks = [
    'private PHP CLI only' => str_contains($php, "PHP_SAPI !== 'cli'"),
    'isolated DEV environment' => str_contains($php, "'development'")
        && str_contains($php, "getenv('SIF_ENV') !== 'development'"),
    'no SMTP or Redsys processing' =>
        !str_contains($php, '->send(')
        && !str_contains($php, '->runBatch(')
        && !str_contains($php, '->enqueue(')
        && !str_contains($php, '->issueInvoice(')
        && !str_contains($php, '->registerPayment('),
    'read-only PHP parse validation' =>
        str_contains($php, 'token_get_all($source, TOKEN_PARSE)')
        && str_contains($php, "'PHP_PARSE_ERROR'"),
    'real original WEB params source without secrets in output' =>
        str_contains($php, 'CoursePaymentLegacySmtpProfile')
        && str_contains($php, "->inspect($web, 'development')")
        && str_contains($php, "'transport_verified' => false")
        && !str_contains($php, 'VALOR FROM params'),
    'read-only SIF inventory, not DDL' =>
        str_contains($php, 'information_schema.TABLES')
        && str_contains($php, "'course_payment_fiscal_link'")
        && !preg_match('/\b(?:ALTER\s+TABLE|DROP\s+TABLE|UPDATE\s+\w+\s+SET|INSERT\s+INTO|DELETE\s+FROM)\b/i', $php),
    'real read-only column inventory gates readiness' =>
        str_contains($php, 'information_schema.COLUMNS')
        && str_contains($php, "'schema_columns'")
        && str_contains($php, "'MISSING_COLUMNS'")
        && str_contains($php, '$allColumns')
        && str_contains($php, '&& $allColumns')
        && str_contains($php, "'notification_delivery_attempt'"),
    'private PHPMailer deployment is part of preflight readiness' =>
        str_contains($php, "'phpmailer_private_library_present'")
        && str_contains($php, "'/vendor/phpmailer/src/'")
        && str_contains($php, "'SMTP_TRANSPORT'")
        && str_contains($php, "'NotificationPhpMailerTransport.php'")
        && str_contains($php, '&& $report[\'phpmailer_private_library_present\']')
        && str_contains($php, 'count($report[\'code\']) === 10'),
    'QA SMTP and enqueue authorization are independent from each other' =>
        str_contains($php, "'qa_enqueue_gates_ready'")
        && str_contains($php, "'qa_send_gates_ready'")
        && str_contains($php, "'global_smtp_enabled'")
        && str_contains($php, "'enqueuing_enabled'")
        && str_contains($php, "'mailing_enabled'")
        && str_contains($php, '&& $report[\'enqueuing_enabled\']')
        && str_contains($php, '&& $report[\'mailing_enabled\']'),
    'existing WEB mail runtime is inspected without loading WEB bootstrap' =>
        str_contains($php, "'web_runtime_mail_mode'")
        && str_contains($php, "'web_runtime_qa_compatible'")
        && str_contains($php, "'WEB_DEV_SMTP_MODE'")
        && str_contains($php, "'WEB_DEV_SMTP_TEST_RECIPIENT'")
        && str_contains($php, 'CourseLegacyNoticePolicy::webRuntimeQaCompatible')
        && str_contains($php, '&& $report[\'web_runtime_qa_compatible\']')
        && !str_contains($php, 'WebRuntimeSecrets::load'),
    'calendar-valid rollout cutoff only' =>
        str_contains($php, 'CourseLegacyNoticePolicy::validCutoff')
        && !str_contains($php, "preg_match('/^20\\d\\d"),
    'development QA inbox required' =>
        str_contains($php, "'SIF_DEV_SMTP_TEST_RECIPIENT'")
        && str_contains($php, "'qa_recipient_valid'"),
    'migration cutoff is required' =>
        str_contains($php, "'SIF_COURSE_LEGACY_NOTICES_START_AT'")
        && str_contains($php, "'rollout_cutoff_configured'"),
    'mail and enqueue remain separate opt-in controls' =>
        str_contains($php, "'SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED'")
        && str_contains($php, "'SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED'"),
    'private atomic 0600 report' =>
        str_contains($php, 'course-legacy-notice-preflight-last.json')
        && str_contains($php, '@chmod($temp, 0600)')
        && str_contains($php, '@rename($temp, $target)')
        && str_contains($php, "is_link($target)"),
    'never considers SMTP transport verified' =>
        str_contains($php, "'transport_verified' => false")
        && !str_contains($php, 'SMTP->send('),
    'release includes exactly one preflight' =>
        count(array_filter((array) ($manifest['sifFiles'] ?? []),
            static fn (mixed $v): bool =>
                $v === 'scripts/comvive-course-legacy-notice-preflight.php')) === 1,
];
$failed = 0;
foreach ($checks as $label => $valid) {
    echo ($valid ? 'PASS ' : 'FAIL '), $label, PHP_EOL;
    if (!$valid) ++$failed;
}
echo 'UC058 private preflight: ', count($checks)-$failed,
    '/', count($checks), ' checks PASS (no DB/SMTP)', PHP_EOL;
exit($failed === 0 ? 0 : 1);
