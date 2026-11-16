<?php
declare(strict_types=1);
// Pure CLI contract: no MySQL, PAY, HTTP, SMTP or payment side effects.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require_once dirname(__DIR__) . '/app/inc/Uc118GroupConfirmationTokenV2.php';
require_once dirname(__DIR__) . '/app/inc/GroupEnrollmentConfirmation.php';

$pass = 0;
$check = static function (bool $condition, string $name) use (&$pass): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $name);
    ++$pass;
};
$key = 'synthetic-group-key-used-only-in-test';
$n1 = Uc118GroupConfirmationTokenV2::prepareNonce();
$n2 = Uc118GroupConfirmationTokenV2::prepareNonce();
$check(strlen($n1) === 32 && strlen($n2) === 32, '32-byte nonce');
$check(!hash_equals($n1, $n2), 'non-repeated nonce');
$token = Uc118GroupConfirmationTokenV2::issue(77, $key, $n1);
$check(preg_match('/^gc2\.[a-f0-9]{64}$/D', $token) === 1, 'canonical path-safe hash');
$check(Uc118GroupConfirmationTokenV2::validEnvelope($token), 'v2 envelope');
$check(GroupEnrollmentConfirmation::validEnvelope($token), 'academic reader accepts v2 shape');
$check($token === Uc118GroupConfirmationTokenV2::issue(77, $key, $n1), 'stable same inputs');
$check($token !== Uc118GroupConfirmationTokenV2::issue(78, $key, $n1), 'IDPAG scope');
$check($token !== Uc118GroupConfirmationTokenV2::issue(77, $key . 'changed', $n1), 'key scope');
$check($token !== Uc118GroupConfirmationTokenV2::issue(77, $key, $n2), 'nonce scope');
foreach ([
    '', 'gc2.invalid', 'GC2.' . str_repeat('a', 64),
    'gc2.' . str_repeat('a', 63), 'gc2.' . str_repeat('A', 64),
    'gc2.' . str_repeat('a', 64) . '/',
    'gc2.' . str_repeat('a', 64) . '?view=123',
] as $invalid) {
    $check(!Uc118GroupConfirmationTokenV2::validEnvelope($invalid), 'reject malformed token');
    $check(!GroupEnrollmentConfirmation::validEnvelope($invalid), 'reader rejects malformed token');
}
foreach ([
    [0, $key, $n1], [-1, $key, $n1],
    [77, '', $n1], [77, '   ', $n1],
    [77, str_repeat('X', 4097), $n1],
    [77, $key, 'bad'],
] as [$id, $master, $nonce]) {
    try {
        Uc118GroupConfirmationTokenV2::issue($id, $master, $nonce);
        throw new RuntimeException('Invalid V2 context accepted');
    } catch (InvalidArgumentException) { ++$pass; }
}
$legacy = base64_encode(str_repeat('B', 64));
$check(GroupEnrollmentConfirmation::validEnvelope($legacy), 'historic receipt envelope stays readable');
echo 'UC118 group academic gc2 pure: ' . $pass . ' PASS' . PHP_EOL;
