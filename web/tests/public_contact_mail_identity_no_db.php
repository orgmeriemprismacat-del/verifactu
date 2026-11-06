<?php
declare(strict_types=1);

// No live DB, SMTP connection, or PHP mail transport in these tests.
require_once dirname(__DIR__) . '/app/inc/PublicContactSubmission.php';
require_once dirname(__DIR__) . '/app/inc/PublicContactSmtpCredentials.php';

function expectContact(bool $ok, string $case): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$case}\n");
        exit(1);
    }
}

$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
putenv('SIF_ENV=development');
putenv('WEB_CONTACT_FORM_ENABLED=1');
putenv('WEB_DEV_SMTP_MODE=redirect');
putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');

$post = [
    'name' => 'Núria Prova',
    'email' => 'visitant@example.test',
    'telf' => '678 123 687',
    'message' => "Necessito informació <script>alert(1)</script>.\nGràcies.",
    'comprovaSpam' => '',
    'csrf_token' => str_repeat('a', 64),
];
$data = PublicContactSubmission::validate($post);
$messages = PublicContactSubmission::mailMessages($data, 'DEV-20261104100000-abcdef12');
expectContact(array_keys($messages) === ['confirmation', 'internal'], 'two original messages in order');
expectContact($messages['confirmation']['fromEmail'] === 'no-reply@formacio.prisma.cat'
    && $messages['confirmation']['replyEmail'] === 'secretaria@prisma.cat'
    && $messages['confirmation']['toEmail'] === 'visitant@example.test',
    'confirmation From/Reply-To/To unchanged');
expectContact($messages['internal']['fromEmail'] === 'no-reply@formacio.prisma.cat'
    && $messages['internal']['replyEmail'] === 'visitant@example.test'
    && $messages['internal']['toEmail'] === 'secretaria@prisma.cat',
    'both SMTP From identities use authenticated no-reply; internal To is Secretaria');
expectContact(str_contains($messages['confirmation']['post'], '24-48 hores laborables')
    && str_contains($messages['internal']['html'], '&lt;script&gt;')
    && !str_contains($messages['internal']['html'], '<script>'),
    'original text and HTML escaping preserved');

$creds = ['username' => 'no-reply@formacio.prisma.cat', 'password' => 'offline-fake'];
$reads = 0;
$load = static function () use ($creds, &$reads): array { ++$reads; return $creds; };
$sent = [];
$stub = static function (array $message, array $account) use (&$sent): bool {
    $sent[] = ['message' => $message, 'account' => $account];
    return true;
};
expectContact(PublicContactSubmission::dispatch($data, $stub, $load)
    === 'TEST_TRANSPORT_ACCEPTED', 'two accepted SMTP messages');
expectContact($reads === 1 && count($sent) === 2, 'single credentials read before both messages');
expectContact($sent[0]['message']['toEmail'] === 'visitant@example.test'
    && $sent[1]['message']['toEmail'] === 'secretaria@prisma.cat',
    'logical destinations given to safe shared transport');
foreach ($sent as $item) {
    expectContact($item['account'] === $creds, 'same approved params login');
    expectContact(str_contains($item['message']['body'], 'background-color: #e8ecf5')
        && str_contains($item['message']['body'], '&lt;script&gt;')
        && !str_contains($item['message']['body'], '<script>alert(1)</script>'),
        'Mail.php style ticket wrapper preserved without active HTML');
    expectContact(!str_contains($item['message']['body'], $creds['password']),
        'password never copied into message');
}

$sent = [];
$reads = 0;
putenv('WEB_DEV_SMTP_MODE=mock');
expectContact(PublicContactSubmission::dispatch($data, $stub, $load) === 'MOCK_NOT_SENT'
    && $reads === 0 && $sent === [], 'mock makes no DB or delivery calls');

putenv('WEB_DEV_SMTP_MODE=sink');
expectContact(PublicContactSubmission::available(), 'local SMTP sink allowed');
expectContact(PublicContactSubmission::dispatch($data, $stub, $load)
    === 'TEST_TRANSPORT_ACCEPTED', 'sink dispatch uses same two-message composer');

putenv('WEB_DEV_SMTP_MODE=redirect');
foreach (['', 'not-an-email'] as $bad) {
    $sent = [];
    $reads = 0;
    putenv('WEB_DEV_SMTP_TEST_RECIPIENT=' . $bad);
    try {
        PublicContactSubmission::dispatch($data, $stub, $load);
        expectContact(false, 'invalid QA address denied');
    } catch (RuntimeException $error) {
        expectContact($error->getMessage() === 'WEB_CONTACT_MAIL_CONFIGURATION_INVALID'
            && $sent === [] && $reads === 0, 'invalid QA stops before credential lookup');
    }
}
putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');

foreach ([1, 2] as $failAt) {
    $seen = 0;
    $fail = static function (array $message, array $account) use (&$seen, $failAt): bool {
        ++$seen;
        return $seen !== $failAt;
    };
    try {
        PublicContactSubmission::dispatch($data, $fail, $load);
        expectContact(false, 'failed SMTP send must not report success');
    } catch (RuntimeException $error) {
        expectContact($seen === $failAt
            && $error->getMessage() === ($failAt === 1
                ? 'WEB_CONTACT_ACK_UNAVAILABLE' : 'WEB_CONTACT_MAIL_UNAVAILABLE'),
            'partial delivery fails closed without automatic resend');
    }
}

putenv('SIF_ENV=production');
expectContact(!PublicContactSubmission::available(), 'production cannot send');
putenv('SIF_ENV=development');
$_SERVER['HTTP_HOST'] = 'www.prisma.cat';
expectContact(!PublicContactSubmission::available(), 'other hosts cannot send');

$parsed = PublicContactSmtpCredentials::parse('no-reply@formacio.prisma.cat|offline-fake|Formació PrisMa');
expectContact($parsed === $creds, 'three-field legacy params parsing');
foreach (['', 'one', 'one|two', 'one||name', 'one|two|',
    'one|two|three|four', "user\nX|pass|name"] as $bad) {
    try {
        PublicContactSmtpCredentials::parse($bad);
        expectContact(false, 'malformed params value denied');
    } catch (RuntimeException $error) {
        expectContact($error->getMessage() === 'WEB_CONTACT_SMTP_CONFIG_UNAVAILABLE',
            'params format fails closed');
    }
}

echo "Contacte SMTP params + message identities: PASS (offline, no DB/SMTP)\n";
