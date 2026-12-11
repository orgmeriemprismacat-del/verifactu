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
// Exercise the real BBCC wrapper without sending or constructing the legacy signature.
$wrapperReflection = new ReflectionClass('MailSMTPComviveBBCC');
$wrapper = $wrapperReflection->newInstanceWithoutConstructor();
$proposal = new PHPMailer(true);
$proposal->isSMTP();
$proposal->setFrom('secretaria@example.invalid', 'Secretaria');
$proposal->addAddress('tutor-prisma@example.invalid', 'Tutor');
$proposal->Subject = 'Propera edició del curs Prova';
$proposal->msgHTML('<p>Proposta de tutorització</p>');
$wrapperReflection->getProperty('mailer')->setValue($wrapper, $proposal);
$wrapper->addAddress('secretaria@example.invalid', 'Secretaria');
$wrapper->addBCC('tutor-personal@example.invalid', 'Tutor');
$wrapper->addBCC('secretaria@example.invalid', 'Duplicate fixture');
check(array_column($proposal->getToAddresses(), 0) === ['tutor-prisma@example.invalid','secretaria@example.invalid'], 'two visible TO addresses');
check(array_column($proposal->getBccAddresses(), 0) === ['tutor-personal@example.invalid'], 'personal tutor email is sole BCC');
check($proposal->preSend(), 'prepare tutor MIME without network');
$mime = $proposal->getSentMIMEMessage();
$headers = preg_split('/\r?\n\r?\n/', $mime, 2)[0];
check(str_contains($headers, 'tutor-prisma@example.invalid') && str_contains($headers, 'secretaria@example.invalid'), 'visible addresses in MIME');
check(!str_contains($headers, 'tutor-personal@example.invalid') && !preg_match('/^Bcc:/mi', $headers), 'personal email hidden from SMTP message headers');
foreach (['Intranet.php','IntranetProva.php'] as $file) {
    $source = file_get_contents(dirname(__DIR__) . '/app/' . $file);
    $visible = strpos($source, '$mailCoord->addAddress($userCoord,');
    $hidden = strpos($source, '$mailCoord->addBCC($mailPersonalTutor,');
    check($visible !== false && $hidden !== false && $visible < $hidden && !str_contains($source, '$mailCoord->addBCC($userCoord,'), $file . ' recipient wiring and visible priority');
}
echo "Offline only; SMTP and hosting verification pending." . PHP_EOL;
