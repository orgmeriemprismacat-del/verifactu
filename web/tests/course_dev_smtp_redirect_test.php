<?php
declare(strict_types=1);

// In-memory PHPMailer stub: tests actual code without any SMTP connection.
putenv('SIF_ENV=development');
putenv('WEB_DEV_SMTP_MODE=redirect');
putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa-test@example.test');
set_include_path(dirname(__DIR__) . PATH_SEPARATOR . get_include_path());

class Text {
    public function __construct(private string $value) {}
    public function obtenirText(): string { return $this->value; }
}
#[AllowDynamicProperties]
class PHPMailer {
    public array $recipients = [];
    public array $replyTo = [];
    public string $Subject = '';
    public string $html = '';
    public bool $sent = false;
    public string $Host = '';
    public string $ErrorInfo = '';
    public string $AltBody = '';
    public function isSMTP(): void {}
    public function setFrom(string $address, string $name): void {}
    public function addReplyTo(string $address, string $name): void { $this->replyTo[] = $address; }
    public function addAddress(string $address, string $name): void { $this->recipients[] = $address; }
    public function msgHTML(string $html): void { $this->html = $html; }
    public function send(): bool { $this->sent = true; return true; }
}

require_once dirname(__DIR__) . '/app/MailSMTPComvive.php';
$mail = new MailSMTPComvive(
    'secretaria@prisma.cat', '', 'Secretaria', 'secretaria@prisma.cat',
    'Alumne', 'original-reply@example.test',
    'Alumne', 'real-student@example.test',
    'Inscripció 15 octubre', '<p>Contingut que veuria alumne</p>'
);

$ref = new ReflectionClass($mail);
$property = $ref->getProperty('mailer');
$handler = $property->getValue($mail);
if (!$mail->enviat()
    || $handler->recipients !== ['qa-test@example.test']
    || $handler->replyTo !== ['qa-test@example.test']
    || !$handler->sent
    || !str_contains($handler->Subject, '[DEV')
    || !str_contains($handler->html, 'real-student@example.test')
    || !str_contains($handler->html, 'Contingut que veuria alumne')) {
    throw new RuntimeException('DEV redirect changed recipients incorrectly');
}
putenv('WEB_DEV_SMTP_TEST_RECIPIENT');
try {
    new MailSMTPComvive('secretaria@prisma.cat', '', 'From', 'secretaria@prisma.cat',
        'Reply', 'reply@example.test', 'Student', 'student@example.test', 'Subject', '<p>Body</p>');
    throw new LogicException('Allowed redirect without a verified QA inbox');
} catch (RuntimeException $e) {
    if ($e instanceof LogicException || $e->getMessage() !== 'WEB_DEV_SMTP_TEST_RECIPIENT_REQUIRED') throw $e;
}
echo "DEV redirect SMTP: fake transport verified; original learner never an SMTP recipient (2 PASS)\n";
