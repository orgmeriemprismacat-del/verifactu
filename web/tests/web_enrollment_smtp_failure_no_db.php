<?php
declare(strict_types=1);
// No DB, TLS, DNS, HTTP or SMTP. Exercise real application classes with a fake transport.
putenv('SIF_ENV=development');
putenv('WEB_DEV_SMTP_MODE=redirect');
putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
class Text {
    public function __construct(private string $value) {}
    public function obtenirText(): string { return $this->value; }
}
class phpmailerException extends RuntimeException {}
#[AllowDynamicProperties]
class PHPMailer {
    public static ?self $last = null;
    public static string $throw = '';
    public static int $sendCalls = 0;
    public static int $connectCalls = 0;
    public static array $envelopes = [];
    public static array $recipients = [];
    public static bool $closed = false;
    public string $Username = '';
    public string $Password = '';
    public string $From = '';
    public string $Sender = '';
    public string $AltBody = '';
    public string $ErrorInfo = '';
    public array $to = [];
    public array $replyTo = [];
    public function __construct(public bool $exceptions = false) { self::$last = $this; }
    public function isSMTP(): void {}
    public function setFrom($a, $n): void { $this->From = $a; $this->Sender = $a; }
    public function addReplyTo($a, $n): void { $this->replyTo[] = $a; }
    public function addAddress($a, $n): void { $this->to[] = $a; }
    public function msgHTML($html): void {}
    public function send(): bool {
        self::$sendCalls++;
        if (self::$throw !== '') {
            if ($this->exceptions) throw new phpmailerException(self::$throw);
            return false;
        }
        return $this->Sender === $this->Username || $this->From === $this->Sender;
    }
    public function smtpConnect(): bool {
        self::$connectCalls++;
        if (self::$throw !== '') throw new phpmailerException(self::$throw);
        return true;
    }
    public function getSMTPInstance(): self { return $this; }
    public function mail($sender): bool { self::$envelopes[] = $sender; return $sender === $this->Username || (!$this->SMTPAuth && $sender === $this->Sender); }
    public function reset(): bool { return true; }
    public function recipient($recipient): bool { self::$recipients[] = $recipient; return true; }
    public function smtpClose(): void { self::$closed = true; }
}
require_once __DIR__ . '/../app/MailSMTPComvive.php';
require_once __DIR__ . '/../app/inc/Uc106EnrollmentAttemptJournal.php';
require_once __DIR__ . '/../app/inc/Uc107CourseFailureDiagnostic.php';
$make = static fn() => new MailSMTPComvive(' account@formacio.prisma.cat ', 'private-password', 'Secretaria',
    'inscripcions@formacio.prisma.cat', 'Learner', 'learner@example.test', 'Learner', 'learner@example.test',
    'Test', '<p>Private body</p>');
$mail = $make();
$m = PHPMailer::$last;
if (!$mail->enviat() || !$m->exceptions || $m->Sender !== 'account@formacio.prisma.cat'
    || $m->From !== 'inscripcions@formacio.prisma.cat' || $m->Password !== 'private-password'
    || $m->to !== ['qa@example.test'] || $m->replyTo !== ['qa@example.test']) {
    throw new RuntimeException('DEV sender or recipient contract changed');
}
$relay = new MailSMTPComvive('secretaria@prisma.cat', 'stale-password', 'Secretaria',
    'secretaria@prisma.cat', 'Learner', 'learner@example.test', 'Learner', 'learner@example.test', 'Test', '<p>Body</p>');
$m = PHPMailer::$last;
if (!$relay->enviat() || $m->Host !== 'smtp-relay.gmail.com' || $m->SMTPAuth || $m->Username !== '' || $m->Password !== ''
    || $m->Sender !== 'secretaria@prisma.cat' || $m->to !== ['qa@example.test']) throw new RuntimeException('Workspace relay contract invalid');
putenv('SIF_ENV=preproduction');
$mail = $make();
$m = PHPMailer::$last;
if ($m->From !== 'inscripcions@formacio.prisma.cat' || $m->Sender !== 'inscripcions@formacio.prisma.cat'
    || $m->to !== ['learner@example.test']) throw new RuntimeException('PRE address contract changed');
putenv('SIF_ENV=development');
PHPMailer::$throw = 'SMTP Error: Could not authenticate. private-password learner@example.test';
$prior = PHPMailer::$sendCalls;
$mail = $make();
if ($mail->enviat() || PHPMailer::$sendCalls !== $prior + 1
    || $mail->obtenirMotiuError() !== 'SMTP_AUTH_REFUSED') throw new RuntimeException('SMTP false/exception mishandled');
try {
    Uc106EnrollmentAttemptJournal::requireMailConfirmed($mail);
    throw new LogicException('Unconfirmed mail accepted');
} catch (RuntimeException $error) {
    $incident = Uc107CourseFailureDiagnostic::inspect($error, 'PRECOMMIT_SMTP_SECRETARIA', true, false);
    if ($incident['reason'] !== 'SMTP_AUTH_REFUSED' || $incident['code'] !== 'CURS_SMTP_UNCONFIRMED'
        || $incident['committed'] || str_contains(json_encode($incident), 'private-password')
        || str_contains(json_encode($incident), 'learner@example.test')) throw new RuntimeException('Unsafe incident');
    $post = Uc107CourseFailureDiagnostic::inspect($error, 'POSTCOMMIT_SMTP_STUDENT', true, true);
    if ($post['code'] !== 'CURS_POSTCOMMIT_UNCERTAIN' || !$post['committed']) throw new RuntimeException('Postcommit uncertainty lost');
}
PHPMailer::$throw = '';
$prior = PHPMailer::$sendCalls;
$probe = MailSMTPComvive::probeDevTransport('account@formacio.prisma.cat', 'private-password', 'inscripcions@formacio.prisma.cat');
if ($probe !== ['provider'=>'COMVIVE','auth'=>'ACCEPTED','legacy_envelope'=>'REFUSED','authenticated_envelope'=>'ACCEPTED','qa_recipient'=>'ACCEPTED']
    || PHPMailer::$sendCalls !== $prior || PHPMailer::$recipients !== ['qa@example.test']
    || !PHPMailer::$closed) throw new RuntimeException('Probe may transmit or report incorrectly');
$relayProbe = MailSMTPComvive::probeDevTransport('secretaria@prisma.cat', '', 'secretaria@prisma.cat');
if ($relayProbe['provider'] !== 'WORKSPACE_RELAY' || $relayProbe['auth'] !== 'NOT_REQUIRED_RELAY'
    || $relayProbe['qa_recipient'] !== 'ACCEPTED' || PHPMailer::$sendCalls !== $prior) throw new RuntimeException('Relay probe invalid');
PHPMailer::$throw = 'SMTP Error: Could not authenticate. private-password';
$probe = MailSMTPComvive::probeDevTransport('account@formacio.prisma.cat', 'private-password', 'inscripcions@formacio.prisma.cat');
if ($probe['auth'] !== 'SMTP_AUTH_REFUSED' || PHPMailer::$sendCalls !== $prior) throw new RuntimeException('Auth failure not classified');
putenv('SIF_ENV=preproduction');
try {
    MailSMTPComvive::probeDevTransport('account@formacio.prisma.cat', 'private-password', 'inscripcions@formacio.prisma.cat');
    throw new LogicException('PRE probe accepted');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'WEB_DEV_SMTP_PROBE_REFUSED') throw $error;
}
putenv('SIF_ENV=development');
putenv('WEB_DEV_SMTP_MODE=mock');
$mail = $make();
if ($mail->enviat() || $mail->obtenirError() !== 'DEV_SMTP_MOCK_NOT_SENT' || PHPMailer::$sendCalls !== $prior) throw new RuntimeException('Mock contract changed');
Uc106EnrollmentAttemptJournal::requireMailConfirmed($mail);
echo "PASS SMTP envelope, redirection, real auth classification, no retry/probe DATA, PRE refusal, mock and commit distinction (fake transport)\n";
