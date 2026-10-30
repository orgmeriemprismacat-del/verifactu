<?php
// PHP 8-compatible bridge for the existing global PHPMailer API.
// PHPMailer 7.1.1 sources and LGPL licence are retained under vendor/phpmailer/.
// WEB-DEV htdocs/public uses private app/ for legacy PHP and htdocs/vendor
// for libraries. Keep the existing flat WEB/PAY private checkout compatible
// until their release layouts are migrated independently.
$phpMailerSource = dirname(__DIR__) . '/vendor/phpmailer/src';
if (!is_file($phpMailerSource . '/PHPMailer.php')) {
    $phpMailerSource = __DIR__ . '/vendor/phpmailer/src';
}
foreach (['Exception.php', 'OAuthTokenProvider.php', 'SMTP.php', 'PHPMailer.php'] as $file) {
    require_once $phpMailerSource . '/' . $file;
}
unset($phpMailerSource, $file);
if (!class_exists('PHPMailer', false)) class_alias(\PHPMailer\PHPMailer\PHPMailer::class, 'PHPMailer');
if (!class_exists('SMTP', false)) class_alias(\PHPMailer\PHPMailer\SMTP::class, 'SMTP');
if (!class_exists('phpmailerException', false)) class_alias(\PHPMailer\PHPMailer\Exception::class, 'phpmailerException');
