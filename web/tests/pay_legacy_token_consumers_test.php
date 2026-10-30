<?php
declare(strict_types=1);

/**
 * Synthetic local test: the existing legacy token format validates MAC before
 * decrypting. This DOES NOT certify legacy IV authenticity, TTL or replay.
 * Run: php web/tests/pay_legacy_token_consumers_test.php
 */
require_once dirname(__DIR__) . '/app/inc/LegacyPaymentToken.php';

function checkPay(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('FAILED: ' . $message);
}
function rejectsPay(string $token, string $key): bool {
    try { LegacyPaymentToken::decode($token, $key); return false; }
    catch (Throwable $error) { return true; }
}
function makePayLegacy(string $plaintext, string $key): string {
    $iv = str_repeat("\x01", 16);
    $ciphertext = openssl_encrypt($plaintext, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv);
    checkPay(is_string($ciphertext), 'fixture encrypt');
    return base64_encode($iv . hash_hmac('sha256', $ciphertext, $key, true) . $ciphertext);
}

$key = 'synthetic-only-local-test-key';
$encoded = makePayLegacy('12345', $key);
checkPay(LegacyPaymentToken::decode($encoded, $key) === 12345, 'valid legacy token');
$raw = base64_decode($encoded, true);
checkPay(is_string($raw), 'fixture base64');
$badMac = $raw;
$badMac[16] = chr(ord($badMac[16]) ^ 1);
checkPay(rejectsPay(base64_encode($badMac), $key), 'tampered MAC');
$badCipher = $raw;
$badCipher[48] = chr(ord($badCipher[48]) ^ 1);
checkPay(rejectsPay(base64_encode($badCipher), $key), 'tampered ciphertext');
// Legacy IV remains UNAUTHENTICATED: a diagnostic demonstrating the NO-GO
// vulnerability, not an acceptance of this format for new links.
$changedIv = $raw;
$changedIv[1] = chr(ord($changedIv[1]) ^ 1);
checkPay(LegacyPaymentToken::decode(base64_encode($changedIv), $key) === 13345,
    'documented unauthenticated legacy IV vulnerability');
checkPay(rejectsPay('not!base64', $key), 'non-base64');
checkPay(rejectsPay(base64_encode(substr($raw, 0, 44)), $key), 'truncated payload');
checkPay(rejectsPay(makePayLegacy('0', $key), $key), 'zero ID');
checkPay(rejectsPay(makePayLegacy('abc', $key), $key), 'nonnumeric ID');
checkPay(rejectsPay($encoded, ''), 'missing key');

$root = dirname(__DIR__) . '/public/ajax/';
$paths = [
    'mostrar_confirmacio_bescanvia.php',
    'mostrar_confirmacio_taller_automatic.php',
    'mostrar_pagina_pagament_grup_automatic.php',
];
foreach ($paths as $path) {
    $source = file_get_contents($root . $path);
    checkPay(is_string($source), 'read ' . $path);
    checkPay(str_contains($source, 'PayBrowserAccess::token('), 'cookie access in ' . $path);
    // TALLER already migrated to the authenticated, scoped UC107 v2 token
    // before this layout change; assert its exact decoder instead of the old one.
    $decoder = $path === 'mostrar_confirmacio_taller_automatic.php'
        ? "Uc107ConfirmationTokenV2::decode(\$encr, (string) \$keyEncr, 'TALLER')"
        : 'LegacyPaymentToken::decode(';
    checkPay(str_contains($source, $decoder), 'authenticated decode in ' . $path);
    checkPay(!str_contains($source, 'openssl_decrypt('), 'no decrypt-before-MAC in ' . $path);
    checkPay(!str_contains($source, 'base64_decode('), 'no permissive base64 in ' . $path);
}
$redeem = file_get_contents($root . 'mostrar_confirmacio_bescanvia.php');
checkPay(is_string($redeem) && str_contains($redeem, 'htmlspecialchars((string) $codiRegal')
    && str_contains($redeem, 'htmlspecialchars((string) $email'), 'escape redemption PII in HTML');
echo "PASS: legacy MAC/ciphertext/shape rejection and 3 PAY cookie consumers, synthetic only\n";
