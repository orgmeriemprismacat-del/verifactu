<?php
declare(strict_types=1);

/**
 * Offline test of Contacte's two distinct SMTP envelopes. PHPMailer is an
 * in-memory stub: neither DNS, SMTP, MySQL, HTTP nor a real recipient is used.
 */
final class PHPMailer
{
    public static array $outbox = [];
    public string $CharSet = '';
    public string $Host = '';
    public string $Port = '';
    public string $SMTPSecure = '';
    public bool $SMTPAuth = false;
    public string $Username = '';
    public string $Password = '';
    public string $Subject = '';
    public string $Debugoutput = '';
    public int $SMTPDebug = 0;
    public string $ErrorInfo = '';
    private array $from = [];
    private array $reply = [];
    private array $to = [];
    private string $html = '';

    public function isSMTP(): void {}
    public function setFrom(string $email, string $name): void
    {
        $this->from = [$name, $email];
    }
    public function addReplyTo(string $email, string $name): void
    {
        $this->reply[] = [$name, $email];
    }
    public function addAddress(string $email, string $name): void
    {
        $this->to[] = [$name, $email];
    }
    public function msgHTML(string $html): void
    {
        $this->html = $html;
    }
    public function send(): bool
    {
        self::$outbox[] = [
            'from' => $this->from, 'reply' => $this->reply,
            'to' => $this->to, 'subject' => $this->Subject,
            'html' => $this->html, 'host' => $this->Host,
            'port' => (string) $this->Port,
            'secure' => $this->SMTPSecure, 'auth' => $this->SMTPAuth,
        ];
        return true;
    }
}

require_once dirname(__DIR__) . '/app/inc/PublicContactSubmission.php';

function checkIdentity(bool $value, string $label): void
{
    if (!$value) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

putenv('SIF_ENV=development');
putenv('WEB_CONTACT_FORM_ENABLED=1');
putenv('WEB_SMTP_USERNAME=qa-smtp@example.test');
putenv('WEB_SMTP_PASSWORD=synthetic-only');
putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
putenv('WEB_SMTP_FROM_EMAIL=ignored-global@example.test');
putenv('WEB_SMTP_FROM_NAME=Ignored global sender');
putenv('WEB_CONTACT_TO_EMAIL=ignored-global-to@example.test');
$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';

$post = [
    'name' => 'Núria Exemple',
    'email' => 'visita@example.test',
    'telf' => '678 123 687',
    'message' => "Vull informació <b>sobre cursos</b>.\nGràcies.",
    'comprovaSpam' => '',
    'csrf_token' => str_repeat('a', 64),
];
$data = PublicContactSubmission::validate($post);
$ticket = 'DEV-20261103194120-1234abcd';
$messages = PublicContactSubmission::mailMessages($data, $ticket);
checkIdentity(array_keys($messages) === ['confirmation', 'internal'],
    'exactly two distinct messages, ordered as legacy');
checkIdentity($messages['confirmation']['fromEmail'] === 'no-reply@prisma.cat'
    && $messages['confirmation']['replyEmail'] === 'secretaria@prisma.cat'
    && $messages['confirmation']['toEmail'] === 'visita@example.test',
    'confirmation matches original roles');
checkIdentity($messages['internal']['fromEmail'] === 'secretaria@prisma.cat'
    && $messages['internal']['replyEmail'] === 'visita@example.test'
    && $messages['internal']['toEmail'] === 'secretaria@prisma.cat',
    'internal notice uses authorized From and visitor Reply-To');
checkIdentity(!str_contains($messages['internal']['html'], '<b>sobre cursos</b>')
    && str_contains($messages['internal']['html'], '&lt;b&gt;'),
    'HTML in visitor message is escaped');
checkIdentity(!str_contains(json_encode($messages, JSON_THROW_ON_ERROR),
    'ignored-global@example.test'), 'global From setting is ignored');
try {
    PublicContactSubmission::mailMessages(array_replace($data,
        ['name' => "From\r\nBcc: injected@example.test"]), $ticket);
    checkIdentity(false, 'injected header name must fail');
} catch (InvalidArgumentException $e) {
    checkIdentity($e->getMessage() === 'WEB_CONTACT_INVALID_MAIL_DATA',
        'malformed header identity rejected');
}

putenv('WEB_DEV_SMTP_MODE=redirect');
checkIdentity(PublicContactSubmission::dispatch($data) === 'TEST_TRANSPORT_ACCEPTED',
    'DEV redirect accepts both messages with stub transport');
checkIdentity(count(PHPMailer::$outbox) === 2, 'two SMTP messages, not one global sender');
[$ack, $staff] = PHPMailer::$outbox;
checkIdentity($ack['from'] === ['Secretaria PrisMa', 'no-reply@prisma.cat']
    && $staff['from'] === ['Secretaria PrisMa', 'secretaria@prisma.cat'],
    'SMTP From differs per message, despite same credentials');
foreach ([$ack, $staff] as $record) {
    checkIdentity($record['to'] === [['Proves PrisMa', 'qa@example.test']],
        'redirect never transmits to the visitor or real Secretaria');
    checkIdentity($record['reply'] === [['Proves PrisMa', 'qa@example.test']],
        'redirect Reply-To is confined to QA');
    checkIdentity($record['host'] === 'prisma.cat'
        && $record['port'] === '587' && $record['secure'] === 'tls'
        && $record['auth'] === true, 'redirect uses authenticated transport stub');
}
checkIdentity(str_contains($ack['html'], 'visita@example.test'),
    'QA copy records intended recipient');
checkIdentity(str_contains($staff['html'], 'secretaria@prisma.cat')
    && str_contains($staff['html'], 'visita@example.test'),
    'QA internal copy records intended address and visitor safely');

PHPMailer::$outbox = [];
putenv('WEB_DEV_SMTP_MODE=sink');
checkIdentity(PublicContactSubmission::dispatch($data) === 'TEST_TRANSPORT_ACCEPTED',
    'sink path accepts messages in stub');
checkIdentity(count(PHPMailer::$outbox) === 2
    && PHPMailer::$outbox[0]['to'] === [['Núria Exemple', 'visita@example.test']]
    && PHPMailer::$outbox[1]['to'] === [['PrisMa Secretaria', 'secretaria@prisma.cat']]
    && PHPMailer::$outbox[1]['reply'] === [['Núria Exemple', 'visita@example.test']],
    'sink preserves logical recipient and visitor Reply-To');
foreach (PHPMailer::$outbox as $record) {
    checkIdentity($record['host'] === '127.0.0.1'
        && $record['port'] === '1025' && $record['auth'] === false,
        'sink is restricted to loopback');
}

PHPMailer::$outbox = [];
putenv('WEB_DEV_SMTP_MODE=mock');
checkIdentity(PublicContactSubmission::dispatch($data) === 'MOCK_NOT_SENT'
    && PHPMailer::$outbox === [], 'mock never constructs a delivery');
putenv('WEB_DEV_SMTP_MODE=redirect');
putenv('WEB_DEV_SMTP_TEST_RECIPIENT');
try {
    PublicContactSubmission::dispatch($data);
    checkIdentity(false, 'missing QA recipient must fail closed');
} catch (RuntimeException $e) {
    checkIdentity($e->getMessage() === 'WEB_CONTACT_MAIL_CONFIGURATION_INVALID'
        && PHPMailer::$outbox === [], 'no partial SMTP when QA recipient missing');
}


putenv('WEB_DEV_SMTP_TEST_RECIPIENT=not-an-email');
try {
    PublicContactSubmission::dispatch($data);
    checkIdentity(false, 'invalid QA recipient must fail closed');
} catch (RuntimeException $e) {
    checkIdentity($e->getMessage() === 'WEB_CONTACT_MAIL_CONFIGURATION_INVALID'
        && PHPMailer::$outbox === [], 'invalid QA recipient denied before SMTP');
}

putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
putenv('WEB_SMTP_PASSWORD');
try {
    PublicContactSubmission::dispatch($data);
    checkIdentity(false, 'missing SMTP password must fail closed');
} catch (RuntimeException $e) {
    checkIdentity($e->getMessage() === 'WEB_CONTACT_MAIL_CONFIGURATION_INVALID'
        && PHPMailer::$outbox === [], 'missing SMTP credentials denied before SMTP');
}

echo "Contact SMTP per-message identities: PASS (offline, no network)\n";
