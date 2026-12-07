<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/PublicContactSubmission.php';

function expectSubmission(bool $ok, string $name): void
{
    if (!$ok) { fwrite(STDERR, "FAIL: $name\n"); exit(1); }
}
$valid = [
    'name' => 'Núria Exemple',
    'email' => 'NurIa@example.org',
    'telf' => '678 12 36 87',
    'message' => "Bon dia,\nNecessito informació.",
    'comprovaSpam' => '',
    'csrf_token' => str_repeat('a', 64),
];
$data = PublicContactSubmission::validate($valid);
expectSubmission($data['email'] === 'nuria@example.org', 'email normalized');
expectSubmission($data['message'] === $valid['message'], 'message preserved as text');
expectSubmission($data['name'] === $valid['name'], 'UTF8 name accepted without mbstring');

foreach ([
    ['name' => '<script>bad()</script>'],
    ['name' => str_repeat('a', 241)],
    ['email' => "bad@example.org\nBcc: victim@example.org"],
    ['email' => 'not-an-email'],
    ['telf' => '12345'],
    ['message' => ''],
    ['message' => str_repeat('X', 8001)],
    ['comprovaSpam' => 'robot'],
    ['csrf_token' => 'not-hex'],
    ['name' => ['injected']],
    ['unexpected' => 'extra'],
] as $patch) {
    try {
        PublicContactSubmission::validate(array_replace($valid, $patch));
        expectSubmission(false, 'invalid posted payload rejected ' . json_encode($patch));
    } catch (InvalidArgumentException $error) {
        expectSubmission($error->getMessage() === 'WEB_CONTACT_INVALID_REQUEST',
            'invalid posted payload explicit error');
    }
}
$missing = $valid;
unset($missing['name']);
try {
    PublicContactSubmission::validate($missing);
    expectSubmission(false, 'missing field rejected');
} catch (InvalidArgumentException $error) {
    expectSubmission(true, 'missing field rejected');
}

$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
putenv('SIF_ENV=development');
putenv('WEB_CONTACT_FORM_ENABLED=1');
putenv('WEB_DEV_SMTP_MODE=mock');
expectSubmission(PublicContactSubmission::available(), 'DEV-only mock available');
expectSubmission(PublicContactSubmission::dispatch($data) === 'MOCK_NOT_SENT',
    'mock does not invoke SMTP or contact real people');
putenv('WEB_DEV_SMTP_MODE=sink');
expectSubmission(!PublicContactSubmission::available(),
    'native Mail.php form does not activate unsupported local SMTP sink');
putenv('WEB_DEV_SMTP_MODE=');
expectSubmission(!PublicContactSubmission::available(), 'form disabled if contact transport policy absent');
putenv('WEB_DEV_SMTP_MODE=mock');
putenv('SIF_ENV=production');
expectSubmission(!PublicContactSubmission::available(), 'form disabled in production');
putenv('SIF_ENV=development');
$_SERVER['HTTP_HOST'] = 'www.prisma.cat';
expectSubmission(!PublicContactSubmission::available(), 'form disabled on other hosts');

echo "Public contact POST validation and DEV mock transport PASS (no DB/SMTP/network)\n";
