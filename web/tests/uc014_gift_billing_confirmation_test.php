<?php

declare(strict_types=1);

require dirname(__DIR__) . '/GiftCheckoutToken.php';
require dirname(__DIR__) . '/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/inc/GiftBillingConfirmation.php';

$before = getenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');
$beforeSif = getenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET');
putenv('UC017_GIFT_CHECKOUT_HMAC_SECRET');
putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=gift-billing-unit-test-secret-with-at-least-32-characters');
$passed = 0;
function gbCheck(bool $ok, string $label): void
{
    global $passed;
    if (!$ok) throw new RuntimeException($label);
    ++$passed;
}
function gbReject(callable $fn): void
{
    try { $fn(); } catch (RuntimeException) { return; }
    throw new RuntimeException('Unsafe gift billing confirmation accepted');
}
try {
    $token = GiftCheckoutToken::issue(17);
    gbCheck(GiftCheckoutToken::verify($token) === 17, 'gift token validates');
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=<example-secret-that-must-not-be-used>');
    gbReject(fn () => GiftCheckoutToken::issue(17));
    gbCheck(true, 'INI placeholder cannot sign browser checkout');
    putenv('SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=gift-billing-unit-test-secret-with-at-least-32-characters');
    $trusted = [
        'gift_scope' => ['gift_id' => 17, 'amount' => '80.00'],
        'code_hash' => hash('sha256', 'SYNTHETIC-CODE'),
    ];
    $payer = ['name' => 'Persona Pagadora', 'document' => '12345678Z'];
    $billing = [
        'name' => 'Entitat Facturable', 'nif' => 'B12345678',
        'address' => 'Carrer Fictici 10', 'cp' => '17001', 'city' => 'Girona',
        'province' => 'Girona', 'country' => 'ES', 'email' => 'factures@example.org',
    ];
    $csrf = GiftBillingConfirmation::begin($trusted, $token, $payer);
    gbCheck(strlen($csrf) === 64, 'CSRF length');
    gbReject(fn () => GiftBillingConfirmation::confirm($trusted, $token, 'invalid', $billing));
    gbCheck(true, 'CSRF required');
    $result = GiftBillingConfirmation::confirm($trusted, $token, $csrf, $billing);
    $resolved = GiftBillingConfirmation::requireConfirmed($trusted, $token, $result['nonce']);
    gbCheck($resolved['billing']['nif'] === 'B12345678'
        && $resolved['payer']['document'] === '12345678Z', 'payer and billing are distinct');
    $changed = $trusted;
    $changed['gift_scope']['amount'] = '79.00';
    gbReject(fn () => GiftBillingConfirmation::requireConfirmed($changed, $token, $result['nonce']));
    gbCheck(true, 'amount mutation requires new confirmation');
    $changed = $trusted;
    $changed['code_hash'] = hash('sha256', 'CHANGED-CODE');
    gbReject(fn () => GiftBillingConfirmation::requireConfirmed($changed, $token, $result['nonce']));
    gbCheck(true, 'gift code revision invalidates confirmation');
    GiftBillingConfirmation::begin($trusted, $token, $payer);
    gbReject(fn () => GiftBillingConfirmation::requireConfirmed($trusted, $token, $result['nonce']));
    gbCheck(true, 'new session invalidates old nonce');
    echo "UC014 gift fiscal confirmation: {$passed}/8 PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    putenv($before === false ? 'UC017_GIFT_CHECKOUT_HMAC_SECRET' :
        'UC017_GIFT_CHECKOUT_HMAC_SECRET=' . $before);
    putenv($beforeSif === false ? 'SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET' :
        'SIF_UC017_GIFT_CHECKOUT_HMAC_SECRET=' . $beforeSif);
}
