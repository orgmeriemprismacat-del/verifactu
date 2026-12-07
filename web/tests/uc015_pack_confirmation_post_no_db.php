<?php

declare(strict_types=1);

/** UC-015: pure PAY checkout transport, with no DB, HMAC, session or bank. */
require dirname(__DIR__) . '/app/inc/PackPaymentConfirmationPost.php';

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$deny = static function (array $post, string $label) use ($check): void {
    try {
        PackPaymentConfirmationPost::requireFields($post);
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'PACK_PAYMENT_CONFIRMATION_POST_INVALID'
            && $error->getCode() === 409, 'denied ' . $label);
        return;
    }
    throw new RuntimeException('FAIL: accepted ' . $label);
};

$valid = [
    'pack_checkout_token' => 'p1.940.9999999999.' . str_repeat('a', 43),
    'pack_billing_nonce' => str_repeat('f', 64),
];
$check(PackPaymentConfirmationPost::requireFields($valid) === [
    'checkout_token' => $valid['pack_checkout_token'],
    'billing_nonce' => $valid['pack_billing_nonce'],
], 'valid strings pass unchanged to existing HMAC/scope validator');

foreach ([
    ['pack_checkout_token' => ['bad']],
    ['pack_checkout_token' => new stdClass()],
    ['pack_checkout_token' => true],
    ['pack_checkout_token' => 940],
    ['pack_checkout_token' => ''],
    ['pack_checkout_token' => str_repeat('a', 257)],
    ['pack_billing_nonce' => ['bad']],
    ['pack_billing_nonce' => true],
    ['pack_billing_nonce' => 1234],
    ['pack_billing_nonce' => ''],
    ['pack_billing_nonce' => str_repeat('f', 63)],
    ['pack_billing_nonce' => str_repeat('f', 65)],
    ['pack_billing_nonce' => str_repeat('F', 64)],
    ['pack_billing_nonce' => str_repeat('g', 64)],
    ['pack_billing_nonce' => str_repeat('0', 63) . "\n"],
] as $index => $replacement) {
    $deny(array_replace($valid, $replacement), 'malformed shape #' . $index);
}
$deny(['pack_checkout_token' => $valid['pack_checkout_token']], 'missing nonce');
$deny(['pack_billing_nonce' => $valid['pack_billing_nonce']], 'missing signed token');
$deny([], 'missing form');

$check(PackPaymentConfirmationPost::requireFields($valid + ['importPagare' => ['untrusted']])
    === PackPaymentConfirmationPost::requireFields($valid),
    'transport guard never interprets amount or prices');

echo "UC015 PACK confirmed POST transport: {$checks} PASS / 0 FAIL (no DB)\n";
