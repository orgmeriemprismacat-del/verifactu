<?php
declare(strict_types=1);

/**
 * Tests the SIF vendor without WEB files or SMTP/network access.
 * Run in isolated PHP CLI only (CI); no mail is sent.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = dirname(__DIR__);
$source = $root . '/vendor/phpmailer/src';
$files = ['Exception.php', 'OAuthTokenProvider.php', 'PHPMailer.php', 'SMTP.php'];
foreach ($files as $file) {
    if (!is_file($source . '/' . $file)) {
        throw new RuntimeException('SIF_PHPMAILER_FILE_MISSING: ' . $file);
    }
    require_once $source . '/' . $file;
}
foreach ([
    'PHPMailer\\PHPMailer\\PHPMailer',
    'PHPMailer\\PHPMailer\\SMTP',
    'PHPMailer\\PHPMailer\\Exception',
] as $className) {
    if (!class_exists($className)) {
        throw new RuntimeException('SIF_PHPMAILER_CLASS_MISSING: ' . $className);
    }
}
$mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
if (!$mailer instanceof \PHPMailer\PHPMailer\PHPMailer) {
    throw new RuntimeException('SIF_PHPMAILER_INITIALIZATION_FAILED');
}
echo "SIF local PHPMailer load: PASS (no SMTP opened, no email sent)\n";
