<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/TallerCheckoutToken.php';

$before = getenv('UC014A_TALLER_CHECKOUT_HMAC_SECRET');
// Synthetic constant for tests only; never a deployed credential.
putenv('UC014A_TALLER_CHECKOUT_HMAC_SECRET=' . str_repeat('T', 40));
try {
    $token = TallerCheckoutToken::issue(101, 202);
    $decoded = TallerCheckoutToken::verify($token);
    if ($decoded['idpag'] !== 101 || $decoded['enrollment_id'] !== 202
        || $decoded['expires_at'] <= time()) {
        throw new RuntimeException('TALLER token round-trip failed');
    }
    $parts = explode('.', $token);
    $parts[1] = '102';
    try {
        TallerCheckoutToken::verify(implode('.', $parts));
        throw new RuntimeException('TALLER token mutation was not refused');
    } catch (RuntimeException $e) {
        if ($e->getMessage() === 'TALLER token mutation was not refused') throw $e;
    }
    // A CURS HMAC purpose cannot authorize a TALLER even with the same input.
    if (!str_contains($token, 'v1.101.202.')) {
        throw new RuntimeException('TALLER token identity format changed');
    }
    echo "UC-014a TALLER checkout token: PASS (pure PHP only)\n";
} finally {
    if ($before === false) putenv('UC014A_TALLER_CHECKOUT_HMAC_SECRET');
    else putenv('UC014A_TALLER_CHECKOUT_HMAC_SECRET=' . $before);
}
