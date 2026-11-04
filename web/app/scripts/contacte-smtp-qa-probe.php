<?php
declare(strict_types=1);

/**
 * WEB-DEV Contacte / SMTP QA — one-shot, private, CLI-only.
 * --check inspects local readiness without sending any email.
 * --send-qa sends exactly two synthetic messages via PublicContactSubmission
 *            while the existing Comvive SMTP transport redirects both to QA.
 * Never place this file under public/ or schedule --send-qa repeatedly.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
if (count($argv) !== 2 || !in_array($argv[1], ['--check', '--send-qa'], true)) {
    fwrite(STDERR, "WEB_CONTACT_QA_PROBE_ARGUMENTS_INVALID\n");
    exit(2);
}

umask(0077);
$action = $argv[1];
$root = realpath(dirname(__DIR__, 2));
$report = [
    'probe' => 'WEB_CONTACT_SMTP_QA_V1',
    'tested_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'action' => $action,
    'checks' => [],
    'send_attempted' => false,
    'smtp_accepted_count' => 0,
    'delivery_to_inbox_verified' => false,
    'manual_review_required' => false,
    'status' => 'NOT_READY',
    'code' => null,
];

/** @param array<string,mixed> $data */
function contactQaJson(array $data): string
{
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
}

function contactQaPersist(array $data, ?string $output): bool
{
    if ($output === null) return false;
    $tmp = $output . '.tmp-' . getmypid();
    if (@file_put_contents($tmp, contactQaJson($data), LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $output)) { @unlink($tmp); return false; }
    return true;
}

$output = null;
try {
    $rootSafe = is_string($root) && $root !== ''
        && preg_match('~(?:^|/)web-dev\.prisma\.cat(?:/|$)~D',
            str_replace('\\', '/', $root)) === 1;
    $public = is_string($root) ? realpath($root . '/public') : false;
    $private = is_string($root) ? realpath($root . '/private') : false;
    $privateSafe = $rootSafe && is_string($private) && is_string($public)
        && str_starts_with($private, $root . DIRECTORY_SEPARATOR)
        && !str_starts_with($private, $public . DIRECTORY_SEPARATOR)
        && $private !== $public;
    $report['checks']['web_dev_physical_root'] = $rootSafe;
    $report['checks']['private_outside_public'] = $privateSafe;
    if (!$privateSafe) throw new RuntimeException('PRIVATE_OUTPUT_UNAVAILABLE');

    $outputDir = $private . '/diagnostics';
    if (!is_dir($outputDir) && !@mkdir($outputDir, 0700)) {
        throw new RuntimeException('PRIVATE_OUTPUT_UNAVAILABLE');
    }
    $resolvedOutputDir = realpath($outputDir);
    if (is_link($outputDir) || !is_string($resolvedOutputDir)
        || !str_starts_with($resolvedOutputDir, $private . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('PRIVATE_OUTPUT_UNAVAILABLE');
    }
    $output = $resolvedOutputDir . '/contacte_smtp_qa_probe_result.json';

    require_once dirname(__DIR__) . '/PrismaWebLayout.php';
    $report['checks']['environment_development'] = getenv('SIF_ENV') === 'development';
    $report['checks']['database_web_dev'] = getenv('WEB_DB_NAME') === 'web_dev';
    $report['checks']['form_enabled'] = getenv('WEB_CONTACT_FORM_ENABLED') === '1';
    $report['checks']['smtp_redirect_mode'] = getenv('WEB_DEV_SMTP_MODE') === 'redirect';
    $qa = trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
    $report['checks']['qa_recipient_safe'] = filter_var($qa, FILTER_VALIDATE_EMAIL) !== false
        && strpbrk($qa, "\r\n\0") === false
        && !in_array(strtolower($qa), [
            'secretaria@prisma.cat', 'no-reply@formacio.prisma.cat',
        ], true);
    unset($qa);
    $report['checks']['mysqli_extension'] = extension_loaded('mysqli');
    $report['checks']['smtp_phpmailer_sources'] = is_file(
        PrismaWebLayout::path('vendor/phpmailer/src/PHPMailer.php')
    ) && is_file(PrismaWebLayout::path('vendor/phpmailer/src/SMTP.php'))
        && is_file(PrismaWebLayout::path('vendor/phpmailer/src/Exception.php'));

    if (in_array(false, $report['checks'], true)) {
        throw new RuntimeException('WEB_CONTACT_QA_PREFLIGHT_FAILED');
    }

    require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
    require_once PrismaWebLayout::path('inc/PublicContactSmtpCredentials.php');
    $config = WebDatabaseConfig::read();
    if ($config['name'] !== 'web_dev') {
        throw new RuntimeException('WEB_CONTACT_QA_PREFLIGHT_FAILED');
    }
    $db = new mysqli($config['host'], $config['user'], $config['password'],
        $config['name'], $config['port']);
    unset($config);
    try {
        $db->set_charset('utf8mb4');
        $account = PublicContactSmtpCredentials::read($db);
        $report['checks']['auth_param_active_unique'] = true;
        $report['checks']['auth_credentials_format_valid'] =
            $account['username'] !== '' && $account['password'] !== '';
        unset($account);
    } finally {
        $db->close();
    }
    if ($report['checks']['auth_credentials_format_valid'] !== true) {
        throw new RuntimeException('WEB_CONTACT_QA_PREFLIGHT_FAILED');
    }
    $report['status'] = 'PREFLIGHT_PASS_NO_SMTP_ATTEMPT';
    if ($action === '--send-qa') {
        // O_EXCL ensures a scheduled cron invocation cannot silently send twice.
        $marker = $resolvedOutputDir . '/contacte_smtp_qa_probe_attempted.lock';
        $handle = @fopen($marker, 'x');
        if ($handle === false) {
            throw new RuntimeException('WEB_CONTACT_QA_ALREADY_ATTEMPTED');
        }
        fwrite($handle, $report['tested_at_utc'] . "\n");
        fclose($handle);
        @chmod($marker, 0600);
        $report['status'] = 'SMTP_READY_ATTEMPT_LOCKED';
        if (!contactQaPersist($report, $output)) {
            throw new RuntimeException('PRIVATE_OUTPUT_UNAVAILABLE');
        }
        $report['send_attempted'] = true;
        $report['status'] = 'SMTP_OUTCOME_UNKNOWN_REVIEW';
        $report['manual_review_required'] = true;
        if (!contactQaPersist($report, $output)) {
            throw new RuntimeException('PRIVATE_OUTPUT_UNAVAILABLE');
        }
        // CLI has no Host header. Set the synthetic controller host only
        // after verifying the physical dev-only site and all DEV gates.
        $_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
        require_once PrismaWebLayout::path('inc/PublicContactSubmission.php');
        $data = PublicContactSubmission::validate([
            'name' => 'Comprovació tècnica PrisMa',
            'email' => 'contacte-qa-probe@example.test',
            'telf' => '678123687',
            'message' => 'Prova SMTP controlada de Contacte a WEB-DEV. No respondre.',
            'comprovaSpam' => '',
            'csrf_token' => str_repeat('a', 64),
        ]);
        $response = PublicContactSubmission::dispatch($data);
        if ($response !== 'TEST_TRANSPORT_ACCEPTED') {
            throw new RuntimeException('WEB_CONTACT_QA_SMTP_OUTCOME_UNKNOWN');
        }
        $report['smtp_accepted_count'] = 2;
        $report['status'] = 'SMTP_ACCEPTED_BOTH_QA_CHECK_INBOX';
        $report['manual_review_required'] = false;
    }
    $report['code'] = 'OK';
} catch (Throwable $error) {
    // Whitelist status codes; never serialize DB exception / PHPMailer ErrorInfo,
    // which might contain server details or sensitive configuration.
    $safeCodes = [
        'PRIVATE_OUTPUT_UNAVAILABLE', 'WEB_CONTACT_QA_PREFLIGHT_FAILED',
        'WEB_CONTACT_QA_ALREADY_ATTEMPTED',
        'WEB_CONTACT_ACK_UNAVAILABLE', 'WEB_CONTACT_MAIL_UNAVAILABLE',
        'WEB_CONTACT_MAIL_CONFIGURATION_INVALID',
        'WEB_CONTACT_QA_SMTP_OUTCOME_UNKNOWN',
    ];
    $code = $error->getMessage();
    $report['code'] = in_array($code, $safeCodes, true)
        ? $code : 'WEB_CONTACT_QA_UNAVAILABLE';
    if ($report['send_attempted'] === true) {
        $report['status'] = 'SMTP_OUTCOME_UNKNOWN_REVIEW';
        // A failure in the second message means the first may be accepted.
        $report['manual_review_required'] = true;
        if ($report['code'] === 'WEB_CONTACT_MAIL_UNAVAILABLE') {
            $report['smtp_accepted_count'] = 1;
        }
    } else {
        $report['status'] = 'NOT_READY_NO_SEND';
    }
}
contactQaPersist($report, $output);
echo contactQaJson($report);
exit($report['code'] === 'OK' ? 0 : 1);
