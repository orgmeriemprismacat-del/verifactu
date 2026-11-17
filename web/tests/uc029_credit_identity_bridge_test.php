<?php
declare(strict_types=1);
/** UC-029 pure end-to-end contract tests: no MySQL, Moodle, SIF HTTP or real student data. */
require dirname(__DIR__) . '/app/inc/Uc029CreditIdentityHandoff.php';
require dirname(__DIR__) . '/app/inc/Uc029CreditIdentityReplay.php';
require dirname(__DIR__) . '/app/inc/Uc029CreditIdentitySifClient.php';
require dirname(__DIR__, 2) . '/sif/src/Service/VerifiedCreditHolderIdentity.php';

use Prisma\Sif\Service\VerifiedCreditHolderIdentity as Holder;
putenv('SIF_ENV=development');
putenv('PRISMA_CAMPUS_EXPECTED_ORIGIN=https://campus-dev.example.test');
$secret = str_repeat('portal-to-web-identity-test-secret-', 2);
$pepper = str_repeat('sif-binding-pepper-unit-test-', 2);
$now = 1793952000;
$principal = [
    'origin' => 'https://campus-dev.example.test',
    'user_id' => '19',
    'username' => 'student.one',
];
$pass = 0;
$check = static function (bool $valid, string $why) use (&$pass): void {
    if (!$valid) throw new RuntimeException('UC029 FAIL: ' . $why);
    ++$pass;
};
$deny = static function (callable $f, string $why) use ($check): void {
    try {
        $f();
    } catch (RuntimeException $e) {
        $check(in_array($e->getCode(), [403,503], true), $why);
        return;
    }
    throw new RuntimeException('UC029 accepted: ' . $why);
};
$issue = Uc029CreditIdentityHandoff::issue(
    $principal, 'JASOM', 'development', 'web-dev.prisma.cat', $secret, $now,
    'ab' . str_repeat('0', 30)
);
$server = [
    'REQUEST_METHOD' => 'POST',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_X_UC029_IDENTITY_SIGNATURE' => $issue['headers']['X-UC029-Identity-Signature'],
];
$verify = static fn (string $body, array $meta, int $time) =>
    Uc029CreditIdentityHandoff::verify(
        $body, $meta, 'development', 'web-dev.prisma.cat',
        'https://campus-dev.example.test', $secret, $time
    );
$claim = $verify($issue['body'], $server, $now + 30);
$check($claim['moodle_user_id'] === '19'
    && $claim['moodle_username'] === 'student.one'
    && $claim['course_code'] === 'JASOM', 'valid authenticated issuer binding');
$deny(fn() => Uc029CreditIdentityHandoff::issue(
    [], 'JASOM', 'development', 'web-dev.prisma.cat', $secret, $now
), 'absent authenticated Moodle session');
$deny(fn() => Uc029CreditIdentityHandoff::issue(
    ['origin' => $principal['origin'], 'username' => $principal['username']],
    'JASOM', 'development', 'web-dev.prisma.cat', $secret, $now
), 'session without Moodle user id');
$deny(fn() => Uc029CreditIdentityHandoff::issue(
    $principal, 'JASOM', 'production', 'www.prisma.cat', $secret, $now
), 'cross-environment issuer');
$deny(fn() => $verify($issue['body'], $server, $now + 90), 'expired token');
$deny(fn() => $verify($issue['body'], $server, $now - 6), 'future timestamp');
$deny(fn() => $verify($issue['body'], ['REQUEST_METHOD' => 'GET'] + $server, $now),
    'method mismatch');
$deny(fn() => $verify(str_replace('JASOM', 'OTHER', $issue['body']), $server, $now),
    'modified course');
$deny(fn() => Uc029CreditIdentityHandoff::verify(
    $issue['body'], $server, 'development', 'web-dev.prisma.cat',
    'https://different.example.test', $secret, $now
), 'wrong campus origin');
$deny(fn() => Uc029CreditIdentityHandoff::verify(
    $issue['body'], $server, 'development', 'web-dev.prisma.cat',
    $principal['origin'], str_repeat('another-hmac-', 4), $now
), 'invalid HMAC key');
$journal = [];
$insert = static function (string $hash) use (&$journal): bool {
    if (isset($journal[$hash])) return false;
    $journal[$hash] = true;
    return true;
};
Uc029CreditIdentityReplay::claim($claim['nonce'], $insert);
$check(count($journal) === 1
    && !isset($journal[$claim['nonce']]), 'stores SHA-256 nonce only');
$deny(fn() => Uc029CreditIdentityReplay::claim($claim['nonce'], $insert),
    'one-time nonce replay');
$deny(fn() => Uc029CreditIdentityReplay::claim('not-a-nonce', $insert),
    'malformed nonce');

$payload = [
    'environment' => 'development',
    'campus_origin' => $principal['origin'],
    'moodle_user_id' => '19',
    'moodle_username' => 'student.one',
    'course_code' => 'JASOM',
];
$attestedRow = [[
    'STATE' => 'VERIFIED', 'HOLDER_NIF_CIF' => 'X1234567L',
    'VERIFICATION_REF' => 'approved-evidence-internal',
    'VERIFIED_AT' => '2026-11-06 08:00:00', 'REVOKED_AT' => null,
]];
$read = static function (string $env, string $origin, string $uid, string $mac)
    use ($attestedRow, $payload, $pepper): array {
    if ($env === 'development' && $origin === $payload['campus_origin']
        && $uid === '19' && hash_equals(
            hash_hmac('sha256', 'student.one', $pepper), $mac
        )) return $attestedRow;
    return [];
};
$verifyHolder = static fn (array $data, ?callable $lookup = null): bool =>
    Holder::verify($data, 'development', $principal['origin'], $pepper, $lookup ?? $read);
$check($verifyHolder($payload), 'SIF verified mapping of authenticated account');
$check(!$verifyHolder(array_replace($payload, ['moodle_user_id' => '20'])),
    'another Moodle account cannot access the owner');
$check(!$verifyHolder(array_replace($payload, ['moodle_username' => 'someone.else'])),
    'cannot replace the signed subject');
$check(!$verifyHolder(array_replace($payload, ['campus_origin' => 'https://another.test'])),
    'environment-scoped campus subject');
$check(!$verifyHolder(array_replace($payload, ['environment' => 'production'])),
    'cross-environment holder denied');
$check(!$verifyHolder($payload, static fn() => []),
    'no verified SIF binding -> deny');
$check(!$verifyHolder($payload, static fn() => [$attestedRow[0], $attestedRow[0]]),
    'ambiguous multiple SIF bindings denied');
$revoked = $attestedRow;
$revoked[0]['STATE'] = 'REVOKED';
$revoked[0]['REVOKED_AT'] = '2026-11-06 08:01:00';
$check(!$verifyHolder($payload, static fn() => $revoked),
    'revoked binding denied');
$unchecked = $attestedRow;
$unchecked[0]['VERIFICATION_REF'] = '';
$check(!$verifyHolder($payload, static fn() => $unchecked),
    'no attested verification evidence denied');
$check(is_bool($verifyHolder($payload)), 'SIF proof is boolean-only; no holder NIF');
$check(!str_contains(file_get_contents(dirname(__DIR__) .
        '/public/ajax/uc029CreditIdentityPortalInternal.php'), 'byIdentity('),
    'WEB never uses NIF-keyed internal balance summary as authorization');
$check(str_contains(file_get_contents(dirname(__DIR__) .
        '/database/migrations/2026_11_06_uc029_credit_identity_nonce.sql'),
        'PRIMARY KEY (NONCE_SHA256)'), 'replay key unique at SQL level');
$check(!str_contains(
    file_get_contents(dirname(__DIR__) .
        '/public/ajax/uc029CreditIdentityPortalInternal.php'),
    'credit_balance'), 'identity proof does not read monetary or promotional balances');
$check(!str_contains(
    file_get_contents(dirname(__DIR__,2) .
        '/sif/public/api/credits/verify-holder-identity.php'),
    'monetary_available_cents'), 'no money projection in identity proof');
$body = json_encode($payload, JSON_THROW_ON_ERROR);
$headers = Uc029CreditIdentitySifClient::signedHeaders(
    $body, 'test-key', str_repeat('web-to-sif-key-', 3),
    $now, '12345678-1234-4abc-8def-123456789012'
);
$canonical = implode("\n", [
    'POST', Uc029CreditIdentitySifClient::PATH, (string) $now,
    '12345678-1234-4abc-8def-123456789012', 'WEB_UC029',
    'WEB_CREDIT_IDENTITY_PROOF', hash('sha256', $body),
]);
$check(hash_equals(hash_hmac('sha256', $canonical,
        str_repeat('web-to-sif-key-', 3)), $headers['X-SIF-Signature']),
    'WEB HMAC canonicalization matches SIF internal API verifier');
echo "UC029 authenticated identity bridge: $pass PASS / 0 FAIL (synthetic, no DB/HTTP)\n";
