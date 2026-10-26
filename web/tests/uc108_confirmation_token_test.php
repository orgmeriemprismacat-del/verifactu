<?php
// Adapted from codi-drive/web-actual/tests/uc108_confirmation_token_test.php
// at main 78e6878c15b86092f80fc294c69df74a97a77d6c, blob 0f3598fbd60a9d6af144946c2b2f6f8ef9e7fbbd.
// Synthetic data only. No network, database, SMTP, Moodle or production keys.
require_once __DIR__ . '/../Uc108ConfirmationToken.php';

$checks = 0;
$errors = [];
function checkToken(string $label, bool $ok): void {
    global $checks, $errors;
    ++$checks;
    if (!$ok) $errors[] = $label;
}
function encodeV2Fixture(array $payload, string $key): string {
    $iv = str_repeat("\x02", 16);
    $encryptionKey = substr(hash_hmac('sha256', 'uc108-encryption', $key, true), 0, 16);
    $macKey = hash_hmac('sha256', 'uc108-authentication', $key, true);
    $ciphertext = openssl_encrypt(json_encode($payload, JSON_THROW_ON_ERROR), Uc108ConfirmationToken::CIPHER, $encryptionKey, OPENSSL_RAW_DATA, $iv);
    $raw = $iv . hash_hmac('sha256', $iv . $ciphertext, $macKey, true) . $ciphertext;
    return 'v2.' . rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}
$key = 'uc108-test-key-32-bytes-minimum';
$route = '/tastets/demo';
$token = Uc108ConfirmationToken::issue(123, $route, $key, 1700000000);
$payload = Uc108ConfirmationToken::verify($token, $route, $key);
checkToken('prefix v2', str_starts_with($token, 'v2.'));
checkToken('URL safe', preg_match('/^[A-Za-z0-9._-]+$/D', $token) === 1);
checkToken('valid payload', ($payload['id'] ?? null) === 123);
checkToken('iat retained without inventing TTL', ($payload['iat'] ?? null) === 1700000000);
checkToken('wrong route rejected', Uc108ConfirmationToken::verify($token, '/tastets/other', $key) === null);
checkToken('wrong key rejected', Uc108ConfirmationToken::verify($token, $route, 'wrong-key') === null);
checkToken('empty request route rejected', Uc108ConfirmationToken::verify($token, '', $key) === null);
checkToken('empty key rejected', Uc108ConfirmationToken::verify($token, $route, '') === null);
checkToken('array token rejected', Uc108ConfirmationToken::verify([], $route, $key) === null);
checkToken('array request route rejected', Uc108ConfirmationToken::verify($token, [], $key) === null);
checkToken('truncated v2 rejected', Uc108ConfirmationToken::verify('v2.AA', $route, $key) === null);
foreach (['', null, [], 0] as $invalidRoute) {
    $rejected = false;
    try { Uc108ConfirmationToken::issue(123, $invalidRoute, $key); }
    catch (InvalidArgumentException $e) { $rejected = true; }
    checkToken('issuer rejects non-bound route ' . get_debug_type($invalidRoute), $rejected);
}
foreach (['', null, [], 123, '/tastets/other'] as $invalidRoute) {
    $fixture = encodeV2Fixture(['id' => 123, 'url' => $invalidRoute, 'iat' => 1700000000], $key);
    checkToken('signed payload route rejected ' . get_debug_type($invalidRoute), Uc108ConfirmationToken::verify($fixture, $route, $key) === null);
}
$missingRoute = encodeV2Fixture(['id' => 123, 'iat' => 1700000000], $key);
checkToken('signed payload without route rejected', Uc108ConfirmationToken::verify($missingRoute, $route, $key) === null);

$iv = str_repeat("\x01", 16);
$ciphertext = openssl_encrypt('1234', Uc108ConfirmationToken::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
$unsafeMac = hash_hmac('sha256', $ciphertext, $key, true);
$unsafeRaw = $iv . $unsafeMac . $ciphertext;
checkToken('ciphertext-only legacy refused', Uc108ConfirmationToken::verifyLegacy(base64_encode($unsafeRaw), $key) === null);
$forged = $unsafeRaw;
$forged[0] = chr(ord($forged[0]) ^ ord('1') ^ ord('9'));
checkToken('IV substitution cannot change registration ID', Uc108ConfirmationToken::verifyLegacy(base64_encode($forged), $key) === null);
$authenticatedRaw = $iv . hash_hmac('sha256', $iv . $ciphertext, $key, true) . $ciphertext;
checkToken('IV-authenticated legacy retained', Uc108ConfirmationToken::verifyLegacy(base64_encode($authenticatedRaw), $key) === 1234);
checkToken('legacy wrong key refused', Uc108ConfirmationToken::verifyLegacy(base64_encode($authenticatedRaw), 'wrong-key') === null);
checkToken('legacy empty key refused', Uc108ConfirmationToken::verifyLegacy(base64_encode($authenticatedRaw), '') === null);
checkToken('legacy array refused', Uc108ConfirmationToken::verifyLegacy([], $key) === null);
checkToken('legacy truncated refused', Uc108ConfirmationToken::verifyLegacy('AA==', $key) === null);
// Mutate decoded bytes, not the final Base64 character (which may contain only padding bits).
for ($i = 0; $i < strlen($authenticatedRaw); ++$i) {
    $mutated = $authenticatedRaw;
    $mutated[$i] = chr(ord($mutated[$i]) ^ 1);
    checkToken('legacy authenticated byte ' . $i, Uc108ConfirmationToken::verifyLegacy(base64_encode($mutated), $key) === null);
}
$v2Raw = base64_decode(strtr(substr($token, 3), '-_', '+/'), true);
for ($i = 0; $i < strlen($v2Raw); ++$i) {
    $mutated = $v2Raw;
    $mutated[$i] = chr(ord($mutated[$i]) ^ 1);
    $encoded = 'v2.' . rtrim(strtr(base64_encode($mutated), '+/', '-_'), '=');
    checkToken('v2 authenticated byte ' . $i, Uc108ConfirmationToken::verify($encoded, $route, $key) === null);
}
if ($errors !== []) {
    fwrite(STDERR, "UC-108 token FAIL: " . count($errors) . "/$checks\n" . implode("\n", $errors) . "\n");
    exit(1);
}
echo "UC-108 token PASS: $checks/$checks (synthetic, no external services)\n";
