<?php
// PHP 8-compatible bridge for the existing global PHPMailer API.
// PHPMailer 7.1.1 sources and LGPL licence are retained under vendor/phpmailer/.
require_once __DIR__ . '/vendor/phpmailer/src/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/src/OAuthTokenProvider.php';
require_once __DIR__ . '/vendor/phpmailer/src/SMTP.php';
require_once __DIR__ . '/vendor/phpmailer/src/PHPMailer.php';
if (!class_exists('PHPMailer', false)) class_alias(\PHPMailer\PHPMailer\PHPMailer::class, 'PHPMailer');
if (!class_exists('SMTP', false)) class_alias(\PHPMailer\PHPMailer\SMTP::class, 'SMTP');
if (!class_exists('phpmailerException', false)) class_alias(\PHPMailer\PHPMailer\Exception::class, 'phpmailerException');
