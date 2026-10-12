<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/TallerLegacyCallbackToken.php';

$before = getenv('SIF_UC014_TALLER_CALLBACK_HMAC_SECRET');
putenv('SIF_UC014_TALLER_CALLBACK_HMAC_SECRET=sandbox-taller-v1-protected-proof-hmac-secret-2026');
$passed = 0;
$reject = static function (callable $callback): void {
    try { $callback(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Expected fail-closed TALLER callback proof');
};
try {
    $proof = TallerLegacyCallbackToken::issue(9091, '123456789012', 12500, '1');
    $q = ['idPag' => '9091', 'order' => '123456789012',
          'import' => '125.00', 'frac' => '1', 'proof' => $proof];
    if (TallerLegacyCallbackToken::verify($q, '123456789012', 12500) !== 9091) {
        throw new RuntimeException('Valid HMAC binding failed');
    }
    ++$passed;
    foreach ([
        ['idPag', '9092'], ['frac', '0'], ['proof', 't1.1000.' . str_repeat('0', 64)]
    ] as [$field, $value]) {
        $invalid = $q;
        $invalid[$field] = $value;
        $reject(static fn() => TallerLegacyCallbackToken::verify($invalid, '123456789012', 12500));
        ++$passed;
    }
    $reject(static fn() => TallerLegacyCallbackToken::verify($q, '123456789013', 12500));
    ++$passed;
    $reject(static fn() => TallerLegacyCallbackToken::verify($q, '123456789012', 12501));
    ++$passed;
    $missing = $q;
    unset($missing['proof']);
    $reject(static fn() => TallerLegacyCallbackToken::verify($missing, '123456789012', 12500));
    ++$passed;
    echo "TALLER callback HMAC identity: {$passed}/7 PASS (not payment E2E)\n";
} finally {
    if ($before === false) putenv('SIF_UC014_TALLER_CALLBACK_HMAC_SECRET');
    else putenv('SIF_UC014_TALLER_CALLBACK_HMAC_SECRET=' . $before);
}
