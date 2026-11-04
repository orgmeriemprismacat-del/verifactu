<?php
declare(strict_types=1);

// Exercise the ACTUAL MailSMTPComvive constructor using an in-process
// PHPMailer stand-in. No SMTP socket, database, or real email is opened.
class PHPMailer
{
    public static array $sent = [];
    public string $CharSet = '';
    public int $SMTPDebug = 0;
    public string $Debugoutput = '';
    public string $Host = '';
    public int $Port = 0;
    public string $SMTPSecure = '';
    public bool $SMTPAuth = false;
    public string $Username = '';
    public string $Password = '';
    public string $Subject = '';
    public string $ErrorInfo = '';
    public string $from = '';
    public array $to = [];
    public array $replyTo = [];
    public string $html = '';
    public function isSMTP(): void {}
    public function setFrom(string $email, string $name): void { $this->from = $email; }
    public function addReplyTo(string $email, string $name): void { $this->replyTo[] = $email; }
    public function addAddress(string $email, string $name): void { $this->to[] = $email; }
    public function msgHTML(string $html): void { $this->html = $html; }
    public function send(): bool
    {
        self::$sent[] = [
            'host' => $this->Host, 'port' => $this->Port,
            'smtp_auth' => $this->SMTPAuth, 'from' => $this->from,
            'to' => $this->to, 'reply_to' => $this->replyTo,
            'subject' => $this->Subject, 'html' => $this->html,
        ];
        return true;
    }
}

require_once dirname(__DIR__) . '/app/inc/PublicContactSubmission.php';
function checkSmtp(bool $condition, string $case): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $case);
}
$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
putenv('SIF_ENV=development');
putenv('WEB_CONTACT_FORM_ENABLED=1');
putenv('WEB_DEV_SMTP_MODE=redirect');
putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
$data = PublicContactSubmission::validate([
    'name' => 'Marta', 'email' => 'visitant@example.test',
    'telf' => '678123687', 'message' => 'Necessito informació.',
    'comprovaSpam' => '', 'csrf_token' => str_repeat('a', 64),
]);
$load = static fn (): array => [
    'username' => 'no-reply@formacio.prisma.cat', 'password' => 'fake-never-used',
];
checkSmtp(PublicContactSubmission::dispatch($data, null, $load)
    === 'TEST_TRANSPORT_ACCEPTED', 'real Comvive wrapper in redirect mode');
checkSmtp(count(PHPMailer::$sent) === 2, 'exactly two SMTP messages');
checkSmtp(PHPMailer::$sent[0]['from'] === 'no-reply@formacio.prisma.cat'
    && PHPMailer::$sent[1]['from'] === 'no-reply@formacio.prisma.cat',
    'both messages use the authorized no-reply SMTP From');
foreach (PHPMailer::$sent as $sent) {
    checkSmtp($sent['to'] === ['qa@example.test']
        && $sent['reply_to'] === ['qa@example.test'],
        'redirect transports only to QA, including Reply-To');
    checkSmtp(str_starts_with($sent['subject'], '[DEV')
        && str_contains($sent['html'], 'Prova DEV')
        && str_contains($sent['html'], 'background-color: #e8ecf5'),
        'transport marks QA and preserves ticket HTML');
}
checkSmtp(str_contains(PHPMailer::$sent[0]['html'], 'visitant@example.test')
    && str_contains(PHPMailer::$sent[1]['html'], 'secretaria@prisma.cat'),
    'QA message identifies original destination');

PHPMailer::$sent = [];
putenv('WEB_DEV_SMTP_MODE=sink');
checkSmtp(PublicContactSubmission::dispatch($data, null, $load)
    === 'TEST_TRANSPORT_ACCEPTED', 'loopback sink supported');
checkSmtp(count(PHPMailer::$sent) === 2, 'two messages to local SMTP sink');
foreach (PHPMailer::$sent as $sent) {
    checkSmtp($sent['host'] === '127.0.0.1' && $sent['port'] === 1025
        && $sent['smtp_auth'] === false,
        'sink cannot connect to an external SMTP host');
}
checkSmtp(PHPMailer::$sent[0]['to'] === ['visitant@example.test']
    && PHPMailer::$sent[1]['to'] === ['secretaria@prisma.cat'],
    'sink captures logical recipients locally');

PHPMailer::$sent = [];
putenv('WEB_DEV_SMTP_MODE=mock');
checkSmtp(PublicContactSubmission::dispatch($data, null, $load) === 'MOCK_NOT_SENT'
    && PHPMailer::$sent === [], 'mock never starts SMTP');

echo "Contacte Comvive SMTP transport: PASS (PHPMailer fake; no sockets)\n";
