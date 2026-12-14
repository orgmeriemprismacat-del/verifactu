<?php
declare(strict_types=1);

// CLI-only regression: a Comvive task may begin without SIF_ENV exported.
// Loads a synthetic private INI, then MUST fail on deliberately incomplete
// SMTP settings. No MySQL, HTTP, PHPMailer or SMTP operation can be reached.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaPreflight.php';

$path = tempnam(sys_get_temp_dir(), 'intra-qa-private-');
if (!is_string($path) || file_put_contents($path, "SIF_ENV=development\n") === false) {
    throw new RuntimeException('QA_BOOTSTRAP_FIXTURE_UNAVAILABLE');
}
@chmod($path, 0600);
$old = [];
foreach (['SIF_ENV','INTRA_RUNTIME_SECRETS_FILE',
    'INTRA_PENDING_NOTICE_QUEUE_ENABLED',
    'INTRA_PENDING_NOTICE_SMTP_QA_ENABLED',
    'INTRA_PENDING_NOTICE_SMTP_HOST'] as $name) {
    $old[$name] = getenv($name);
}
$checks = 0;
$assert = static function (bool $truth, string $label) use (&$checks): void {
    if (!$truth) {
        fwrite(STDERR, 'FAIL ' . $label . PHP_EOL);
        exit(1);
    }
    ++$checks;
    echo 'PASS ' . $label . PHP_EOL;
};
try {
    putenv('SIF_ENV');
    putenv('INTRA_RUNTIME_SECRETS_FILE=' . $path);
    putenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED=0');
    putenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=0');
    // Ensures settings() rejects even if all other SMTP variables happen
    // to exist in the parent's environment: no library or network is used.
    putenv('INTRA_PENDING_NOTICE_SMTP_HOST=invalid;host');
    $failure = null;
    try {
        IntranetPendingNoticeQaPreflight::inspect();
    } catch (RuntimeException $error) {
        $failure = $error->getMessage();
    }
    $assert(getenv('SIF_ENV') === 'development',
        'private INI supplies SIF_ENV to bare CLI preflight');
    $assert(in_array($failure, [
        'INTRA_NOTICE_SMTP_QA_CONFIG_INVALID',
        'INTRA_NOTICE_SMTP_QA_DESTINATION_UNSAFE',
    ], true), 'preflight reaches read-only SMTP configuration validation');
    $assert(getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') === '0'
        && getenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED') === '0',
        'preflight does not enable delivery flags');
} finally {
    foreach ($old as $name => $value) {
        putenv($value === false ? $name : $name . '=' . $value);
    }
    @unlink($path);
}
echo $checks . ' private CLI bootstrap checks PASS (no DB or SMTP)' . PHP_EOL;
