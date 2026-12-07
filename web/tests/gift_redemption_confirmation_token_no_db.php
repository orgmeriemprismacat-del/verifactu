<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/GiftRedemptionConfirmationToken.php';

function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}
function denied(callable $fn, string $label, int $code = 400): void {
    try { $fn(); } catch (RuntimeException $e) { check($e->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL: accepted ' . $label);
}
function mutate(string $token, int $offset): string {
    $encoded = substr($token, strlen('giftconf2.'));
    $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
    $raw[$offset] = chr(ord($raw[$offset]) ^ 1);
    return 'giftconf2.' . rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

putenv('SIF_ENV=development');
putenv('SIF_GIFT_REDEMPTION_CONFIRMATION_SECRET=' . str_repeat('ab', 32));
GiftRedemptionConfirmationToken::assertConfigured();
$time = 1800000000;
$token = GiftRedemptionConfirmationToken::issue(1234, $time);
check(GiftRedemptionConfirmationToken::parse($token, $time) === 1234, 'round trip');
check(GiftRedemptionConfirmationToken::parse($token, $time + 899) === 1234, 'last second of TTL');
check($token !== GiftRedemptionConfirmationToken::issue(1234, $time), 'random nonce');
denied(fn() => GiftRedemptionConfirmationToken::parse($token, $time + 900), 'expired');
denied(fn() => GiftRedemptionConfirmationToken::parse($token, $time - 31), 'future issuance');
foreach ([0 => 'nonce', 12 => 'tag', 28 => 'ciphertext'] as $offset => $name) {
    denied(fn() => GiftRedemptionConfirmationToken::parse(mutate($token, $offset), $time), 'tampered ' . $name);
}
denied(fn() => GiftRedemptionConfirmationToken::parse('v2.' . substr($token, 10), $time), 'wrong purpose/version');
denied(fn() => GiftRedemptionConfirmationToken::parse(base64_encode(str_repeat('x', 64)), $time), 'legacy CBC rejected');
denied(fn() => GiftRedemptionConfirmationToken::parse($token . '=', $time), 'noncanonical encoding');
denied(fn() => GiftRedemptionConfirmationToken::parse(str_repeat('x', 513), $time), 'oversized token');
putenv('SIF_ENV=preproduction');
denied(fn() => GiftRedemptionConfirmationToken::parse($token, $time), 'different environment');
putenv('SIF_ENV=development');
putenv('SIF_GIFT_REDEMPTION_CONFIRMATION_SECRET=' . str_repeat('cd', 32));
denied(fn() => GiftRedemptionConfirmationToken::parse($token, $time), 'different secret');
putenv('SIF_GIFT_REDEMPTION_CONFIRMATION_SECRET');
denied(fn() => GiftRedemptionConfirmationToken::assertConfigured(), 'missing secret fails before mutation', 503);
echo "UC-018 confirmation cryptographic regressions complete." . PHP_EOL;
