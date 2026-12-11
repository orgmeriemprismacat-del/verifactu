<?php
// Offline smoke test. No SMTP connection, credentials, or real recipients.
require_once dirname(__DIR__) . '/app/IntranetPhpMailerLoader.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

function check(bool $ok, string $label): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: " . $label . PHP_EOL);
        exit(1);
    }
    echo "PASS: " . $label . PHP_EOL;
}
check(PHPMailer::VERSION === '7.5.0', 'PHPMailer version');
check(SMTP::VERSION === '7.5.0', 'SMTP version');
require_once dirname(__DIR__) . '/app/MailSMTPComvive.php';
require_once dirname(__DIR__) . '/app/MailSMTPComviveBBCC.php';
foreach (['MailSMTPComvive', 'MailSMTPComviveBBCC'] as $name) {
    $constructor = (new ReflectionClass($name))->getConstructor();
    check($constructor->getNumberOfParameters() === 12, $name . ' constructor contract');
}
$mail = new PHPMailer(true);
$mail->CharSet = 'UTF-8';
$mail->isSMTP();
$mail->Host = 'localhost';
$mail->Port = 587;
$mail->SMTPSecure = 'tls';
$mail->SMTPAuth = true;
$mail->setFrom('sender@example.invalid', 'PrisMa');
$mail->addReplyTo('reply@example.invalid', 'Resposta');
$mail->addAddress('recipient@example.invalid', 'Destinatari');
$mail->Subject = 'Prova de compatibilitat';
$mail->msgHTML('<p>Formació i inscripció</p>');
check($mail->preSend(), 'prepare MIME without network');
check(str_contains($mail->getSentMIMEMessage(), 'Subject:'), 'MIME subject present');
check(count($mail->getToAddresses()) === 1, 'recipient preserved');
echo "Offline only; SMTP and hosting verification pending." . PHP_EOL;
