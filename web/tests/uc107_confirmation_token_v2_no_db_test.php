<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/inc/Uc107ConfirmationTokenV2.php';

// Synthetic-only unit contract. No database, HTTP, real email or secrets.
if (!extension_loaded('openssl')) {
    echo "UC107 AEAD V2 SKIP: openssl extension unavailable\n";
    exit(0);
}

$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('UC107_V2_TEST_FAILED: ' . $label);
    $checks++;
};
$rejected = static function (string $token, string $key, string $label) use ($check): void {
    try {
        Uc107ConfirmationTokenV2::decode($token, $key, 'COURSE');
    } catch (RuntimeException $invalid) {
        $check(true, $label);
        return;
    }
    throw new RuntimeException('UC107_V2_ACCEPTED_INVALID: ' . $label);
};
$key = 'synthetic-uc107-key-no-real-credentials';
foreach ([1, 91, 17001, PHP_INT_MAX] as $id) {
    $token = Uc107ConfirmationTokenV2::issue($id, $key, 'COURSE');
    $check(str_starts_with($token, Uc107ConfirmationTokenV2::PREFIX), 'version prefix');
    $check(Uc107ConfirmationTokenV2::decode($token, $key, 'COURSE') === $id, 'authenticated round trip');
    $check(strlen($token) < 256 && !str_contains($token, '/'), 'URL-safe token');
    $rejected($token, $key . '-wrong', 'wrong key rejected');
}

$token = Uc107ConfirmationTokenV2::issue(91, $key, 'COURSE');
$rejected($token, $key . '-wrong', 'different key refused');
try { Uc107ConfirmationTokenV2::decode($token, $key, 'TALLER'); throw new LogicException('scope mismatch allowed'); }
catch (RuntimeException $invalidScope) { $check(true, 'course token refused by workshop reader'); }

$encoded = substr($token, strlen(Uc107ConfirmationTokenV2::PREFIX));
$raw = base64_decode(strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4), true);
$check(is_string($raw) && strlen($raw) > 28, 'well-formed AEAD bytes');
foreach ([0, 11, 12, 27, 28] as $offset) {
    $changed = $raw;
    $changed[$offset] = chr(ord($changed[$offset]) ^ 1);
    $altered = Uc107ConfirmationTokenV2::PREFIX
        . rtrim(strtr(base64_encode($changed), '+/', '-_'), '=');
    $rejected($altered, $key, 'tampered nonce/tag/ciphertext rejected ' . $offset);
}

$rejected('', $key, 'empty');
$rejected('%%%garbage', $key, 'invalid encoding');
$rejected(str_repeat('x', 1000), $key, 'oversize');
$rejected(substr($token, 1), $key, 'modified prefix');
$rejected($token . '!', $key, 'invalid alphabet');
$rejected($token . '=', $key, 'noncanonical padding');
$rejected('uc107v2.' . str_repeat('A', 64), $key, 'arbitrary unauthenticated bytes');

$iv = random_bytes(16);
$cipher = openssl_encrypt('91', 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
$legacy = base64_encode($iv . hash_hmac('sha256', $cipher, $key, true) . $cipher);
$rejected($legacy, $key, 'historical IV-unbound CBC refused by V2 reader');

echo "UC107 AEAD confirmation V2: {$checks} checks PASS (synthetic only)\n";
