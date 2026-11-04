<?php
declare(strict_types=1);

/**
 * UC-107: crypto hardening at the WEB issuer and PAY reader. Synthetic keys.
 * This script does NOT use MySQL, Moodle, HTTP, payments, fiscal APIs or
 * the deferred UC107-FIN-01..17 full environment tests.
 */
require_once dirname(__DIR__) . '/app/inc/Uc107ConfirmationTokenV2.php';

$count = 0;
$check = static function (bool $condition, string $label) use (&$count): void {
    if (!$condition) throw new LogicException('UC107_V2_MASTER_KEY_TEST_FAILED ' . $label);
    ++$count;
};
$reject = static function (callable $action, string $label) use ($check): void {
    try {
        $action();
    } catch (RuntimeException $ex) {
        $check($ex->getMessage() === 'UC107_CONFIRMATION_KEY_REQUIRED'
            && $ex->getCode() === 400, $label . ' rejected with bounded error');
        return;
    }
    throw new LogicException('UC107_V2_MASTER_KEY_UNEXPECTED_ACCEPT ' . $label);
};

$master = 'synthetic-uc107-V2-private-key-with-meaningful-characters';
foreach (['COURSE', 'TALLER'] as $scope) {
    foreach ([1, 42, PHP_INT_MAX] as $enrollmentId) {
        $token = Uc107ConfirmationTokenV2::issue($enrollmentId, $master, $scope);
        $check(str_starts_with($token, 'uc107v2.'), 'V2 opaque prefix unchanged');
        $check(Uc107ConfirmationTokenV2::decode($token, $master, $scope) === $enrollmentId,
            'scope-bound positive authenticated roundtrip');
    }
}

foreach ([str_repeat(' ', 32), str_repeat("\t", 48),
          str_repeat("\r\n", 20), str_repeat("\0", 32)] as $blank) {
    $reject(static fn () => Uc107ConfirmationTokenV2::issue(700, $blank, 'COURSE'),
        'predictable blank master key forbidden for issuer');

    // This represents a token any attacker can forge if the whole secret is
    // spaces/control whitespace. The decoder must refuse it without trusting
    // a valid AEAD tag generated under that publicly guessable key.
    $key = hash_hkdf('sha256', $blank, 32, 'prisma:uc107:confirmation:key:v2');
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt('700', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv,
        $tag, 'prisma:uc107:confirmation:v2:COURSE', 16);
    $check(is_string($cipher) && strlen($tag) === 16, 'forged payload is valid AEAD data');
    $forged = 'uc107v2.' . rtrim(strtr(base64_encode($iv . $tag . $cipher), '+/', '-_'), '=');
    $reject(static fn () => Uc107ConfirmationTokenV2::decode($forged, $blank, 'COURSE'),
        'predictable blank master key forbidden for decoder');
}

$reject(static fn () => Uc107ConfirmationTokenV2::issue(700, '', 'COURSE'), 'empty issuer key');
$reject(static fn () => Uc107ConfirmationTokenV2::issue(700, str_repeat('x', 4097), 'COURSE'),
    'oversized issuer key');

// Do not trim a VALID existing key as part of derivation: whitespace can
// legitimately be part of a high-entropy, pre-existing WEB params value.
$spaceBearing = ' ' . $master . ' ';
$token = Uc107ConfirmationTokenV2::issue(700, $spaceBearing, 'COURSE');
$check(Uc107ConfirmationTokenV2::decode($token, $spaceBearing, 'COURSE') === 700,
    'mixed valid secret preserves exact bytes of historical HKDF input');
try {
    Uc107ConfirmationTokenV2::decode($token, trim($spaceBearing), 'COURSE');
    throw new LogicException('trimmed legitimate key incorrectly accepted');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'UC107_CONFIRMATION_INVALID',
        'derived AEAD remains byte-exact across whitespace-bearing valid keys');
}

// A forged course token must still be rejected by the workshop reader.
try {
    Uc107ConfirmationTokenV2::decode($token, $spaceBearing, 'TALLER');
    throw new LogicException('cross-scope token accepted');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'UC107_CONFIRMATION_INVALID', 'AAD scope separation preserved');
}

echo "UC107 V2 master key fail-closed: $count PASS, 0 FAIL (synthetic only)\n";
