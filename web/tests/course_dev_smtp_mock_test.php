<?php
declare(strict_types=1);
// Offline native test, no database or PHPMailer required; SMTP can NEVER fire.
putenv('SIF_ENV=development');
putenv('WEB_DEV_SMTP_MODE=mock');
require_once dirname(__DIR__) . '/app/MailSMTPComvive.php';

$mail = new MailSMTPComvive(
    'unused-user', 'unused-secret', 'From', 'from@example.test',
    'Reply', 'reply@example.test', 'Recipient', 'recipient@example.test',
    'Course mock', '<p>Internal recovery test</p>'
);
if ($mail->enviat() !== false || $mail->obtenirError() !== 'DEV_SMTP_MOCK_NOT_SENT') {
    throw new RuntimeException('DEV mail mock must never report a real delivery');
}
putenv('WEB_DEV_SMTP_MODE');
try {
    new MailSMTPComvive(
        'unused-user', 'unused-secret', 'From', 'from@example.test',
        'Reply', 'reply@example.test', 'Recipient', 'recipient@example.test',
        'Course mock', '<p>Recovery test</p>'
    );
    throw new LogicException('Missing DEV SMTP isolation was not rejected');
} catch (RuntimeException $e) {
    if ($e instanceof LogicException) throw $e;
    if ($e->getMessage() !== 'WEB_DEV_SMTP_MODE_MUST_BE_MOCK_SINK_OR_REDIRECT') throw $e;
}
echo "DEV SMTP: mock prevents delivery; unconfigured SMTP fails closed (2 PASS)\n";
