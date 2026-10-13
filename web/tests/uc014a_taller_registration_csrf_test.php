<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/TallerRegistrationCsrf.php';

function expectRejected(callable $call, string $reason): void
{
    try {
        $call();
    } catch (RuntimeException $exception) {
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $reason);
}

$server = [
    'HTTP_HOST' => 'www.prisma.cat',
    'HTTP_ORIGIN' => 'https://www.prisma.cat',
    'HTTP_SEC_FETCH_SITE' => 'same-origin',
];
$token = TallerRegistrationCsrf::issue();
$posted = ['registration_csrf' => $token];

expectRejected(static fn () => TallerRegistrationCsrf::verifyRequest('GET', $posted, $server), 'GET');
expectRejected(static fn () => TallerRegistrationCsrf::verifyRequest('POST', $posted, [
    'HTTP_HOST' => 'www.prisma.cat', 'HTTP_ORIGIN' => 'https://evil.example',
]), 'cross-site origin');
expectRejected(static fn () => TallerRegistrationCsrf::verifyRequest('POST', [
    'registration_csrf' => str_repeat('0', 64),
], $server), 'forged token');

TallerRegistrationCsrf::verifyRequest('POST', $posted, $server);
expectRejected(static fn () => TallerRegistrationCsrf::verifyRequest('POST', $posted, $server), 'replay');

$second = TallerRegistrationCsrf::issue();
expectRejected(static fn () => TallerRegistrationCsrf::verifyRequest('POST', [
    'registration_csrf' => ['array-instead-of-string'],
], $server), 'token type');
TallerRegistrationCsrf::verifyRequest('POST', ['registration_csrf' => $second], $server);

echo "UC-014a registration CSRF pure PHP: PASS (not DB/FTP/E2E)\n";
