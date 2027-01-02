<?php
declare(strict_types=1);

/**
 * End-to-end composition test of the original Mail.php class with a fake
 * mb_send_mail callback. Never opens a network connection or calls PHP mail().
 */
require_once dirname(__DIR__) . '/app/inc/PublicContactSubmission.php';

function expectMail(bool $ok, string $case): void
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
// These old env credentials are deliberately ignored by Contacte's Mail.php.
putenv('WEB_SMTP_USERNAME=unused-user');
putenv('WEB_SMTP_PASSWORD=unused-password');
putenv('WEB_SMTP_FROM_EMAIL=wrong-from@example.test');
putenv('WEB_CONTACT_TO_EMAIL=wrong-to@example.test');

$post = [
    'name' => 'Núria Prova',
    'email' => 'visitant@example.test',
    'telf' => '678 123 687',
    'message' => "Necessito informació <script>alert(1)</script>.\nGràcies.",
    'comprovaSpam' => '',
    'csrf_token' => str_repeat('a', 64),
];
$data = PublicContactSubmission::validate($post);
$messages = PublicContactSubmission::mailMessages($data, 'DEV-20261103192000-abcdef12');
expectMail(array_keys($messages) === ['confirmation', 'internal'],
    'the historical order is confirmation then internal notice');
expectMail($messages['confirmation']['fromEmail'] === 'no-reply@formacio.prisma.cat'
    && $messages['confirmation']['replyEmail'] === 'secretaria@prisma.cat'
    && $messages['confirmation']['toEmail'] === 'visitant@example.test',
    'original confirmation header identity');
expectMail($messages['internal']['fromEmail'] === 'secretaria@prisma.cat'
    && $messages['internal']['replyEmail'] === 'visitant@example.test'
    && $messages['internal']['toEmail'] === 'secretaria@prisma.cat',
    'safe internal From with historical visitor Reply-To');
expectMail(str_contains($messages['confirmation']['pre'], 'Nou tiquet')
    && str_contains($messages['confirmation']['pre'], 'La teva consulta:')
    && !str_contains($messages['confirmation']['html'], 'La teva consulta:')
    && str_contains($messages['confirmation']['post'], '24-48 hores laborables'),
    'historical ticket and 24-48h confirmation copy');
expectMail(!str_contains($messages['internal']['html'], '<script>')
    && str_contains($messages['internal']['html'], '&lt;script&gt;'),
    'visitor HTML is escaped before the Mail.php template');
try {
    PublicContactSubmission::mailMessages(array_replace($data,
        ['name' => "Visitant\r\nBcc: injected@example.test"]), 'DEV-20261103192000-abcdef12');
    expectMail(false, 'header injection must fail');
} catch (InvalidArgumentException $e) {
    expectMail($e->getMessage() === 'WEB_CONTACT_INVALID_MAIL_DATA',
        'header injection rejected');
}

$captured = [];
$stub = static function (string $to, string $subject, string $html, string $headers)
    use (&$captured): bool {
    $captured[] = compact('to', 'subject', 'html', 'headers');
    return true;
};
expectMail(PublicContactSubmission::available(), 'DEV redirect available');
expectMail(PublicContactSubmission::dispatch($data, $stub) === 'TEST_TRANSPORT_ACCEPTED',
    'Mail.php dispatch reports accepted delivery only after both succeed');
expectMail(count($captured) === 2, 'exactly two Mail.php calls');
expectMail($captured[0]['to'] === 'qa@example.test'
    && $captured[1]['to'] === 'qa@example.test',
    'actual PHP mail() To would be QA for both, never the real addressees');
expectMail(str_contains($captured[0]['headers'], 'From: Secretaria PrisMa <no-reply@formacio.prisma.cat>')
    && str_contains($captured[1]['headers'], 'From: Secretaria PrisMa <secretaria@prisma.cat>'),
    'each Mail.php message retains its own original From');
foreach ($captured as $mail) {
    expectMail(str_contains($mail['headers'], "Reply-To: qa@example.test")
        && !str_contains($mail['headers'], 'visitant@example.test'),
        'QA Reply-To cannot accidentally reply to the visitor');
    expectMail(str_starts_with($mail['subject'], '[DEV] [Consulta enviada] Tiquet núm. DEV-'),
        'QA subject is clearly tagged as a development test');
    expectMail(str_contains($mail['html'], 'Prova WEB-DEV')
        && str_contains($mail['html'], 'background-color: #e8ecf5')
        && str_contains($mail['html'], '&lt;script&gt;')
        && !str_contains($mail['html'], '<script>alert(1)</script>'),
        'Mail.php original ticket wrapper and escaped message preserved');
    expectMail(!str_contains($mail['headers'], 'wrong-from@example.test')
        && $mail['to'] !== 'wrong-to@example.test',
        'no global emitter or recipient');
}
expectMail(str_contains($captured[0]['html'], 'visitant@example.test')
    && str_contains($captured[1]['html'], 'secretaria@prisma.cat'),
    'QA body identifies the original intended recipient');
expectMail(str_contains($captured[0]['html'], '24-48 hores laborables'),
    'confirmation carries the historical promised follow-up');

$captured = [];
putenv('WEB_DEV_SMTP_MODE=mock');
expectMail(PublicContactSubmission::dispatch($data, $stub) === 'MOCK_NOT_SENT'
    && $captured === [], 'mock never calls Mail.php delivery');

putenv('WEB_DEV_SMTP_MODE=sink');
expectMail(!PublicContactSubmission::available(), 'sink is not supported by native sendmail');
try {
    PublicContactSubmission::dispatch($data, $stub);
    expectMail(false, 'sink must not fall through to host mail transport');
} catch (RuntimeException $e) {
    expectMail($e->getMessage() === 'WEB_CONTACT_FORM_NOT_READY' && $captured === [],
        'sink fails closed without sending');
}

putenv('WEB_DEV_SMTP_MODE=redirect');
foreach (['', 'not-an-email'] as $bad) {
    $captured = [];
    putenv('WEB_DEV_SMTP_TEST_RECIPIENT=' . $bad);
    try {
        PublicContactSubmission::dispatch($data, $stub);
        expectMail(false, 'missing or invalid QA destination must reject');
    } catch (RuntimeException $e) {
        expectMail($e->getMessage() === 'WEB_CONTACT_MAIL_CONFIGURATION_INVALID'
            && $captured === [], 'invalid QA address denied before any mail');
    }
}
putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');

$seen = 0;
$failFirst = static function (string $to, string $subject, string $html, string $headers)
    use (&$seen): bool { ++$seen; return false; };
try {
    PublicContactSubmission::dispatch($data, $failFirst);
    expectMail(false, 'first PHP mail failure must report error');
} catch (RuntimeException $e) {
    expectMail($e->getMessage() === 'WEB_CONTACT_ACK_UNAVAILABLE' && $seen === 1,
        'first failure stops without attempting second message');
}
$seen = 0;
$failSecond = static function (string $to, string $subject, string $html, string $headers)
    use (&$seen): bool { ++$seen; return $seen === 1; };
try {
    PublicContactSubmission::dispatch($data, $failSecond);
    expectMail(false, 'second PHP mail failure must report error');
} catch (RuntimeException $e) {
    expectMail($e->getMessage() === 'WEB_CONTACT_MAIL_UNAVAILABLE' && $seen === 2,
        'second failure is reported, with no automatic resend');
}

putenv('SIF_ENV=production');
expectMail(!PublicContactSubmission::available(), 'production cannot send on DEV host');
$_SERVER['HTTP_HOST'] = 'www.prisma.cat';
putenv('WEB_CONTACT_FORM_ENABLED=0');
expectMail(!PublicContactSubmission::available(), 'production requires independent form flag');
putenv('WEB_CONTACT_FORM_ENABLED=1');
$captured = [];
expectMail(PublicContactSubmission::available(), 'production on canonical WEB host');
expectMail(PublicContactSubmission::dispatch($data, $stub) === 'TRANSPORT_ACCEPTED',
    'PROD uses original recipients, delivery stub only');
expectMail(count($captured) === 2 && $captured[0]['to'] === 'visitant@example.test'
    && $captured[1]['to'] === 'secretaria@prisma.cat'
    && str_contains($captured[0]['headers'], 'Reply-To: secretaria@prisma.cat')
    && str_contains($captured[1]['headers'], 'Reply-To: visitant@example.test')
    && str_starts_with($captured[0]['subject'], '[Consulta enviada] Tiquet núm. PROD-'),
    'PROD identity, ticket and real logical recipients preserved without sending');
$_SERVER['HTTP_HOST'] = 'evil.example';
expectMail(!PublicContactSubmission::available(), 'unknown production host denied');
putenv('SIF_ENV=development');
$_SERVER['HTTP_HOST'] = 'www.prisma.cat';
expectMail(!PublicContactSubmission::available(),
    'this implementation cannot send from another host');

echo "Contacte Mail.php native composition: PASS (offline delivery stub; no SMTP/mail network)\n";
