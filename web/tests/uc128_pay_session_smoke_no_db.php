<?php

declare(strict_types=1);

/** PAY UC-128 synthetic session/CSRF/nonce smoke; no HTTP, DB, or Redsys. */
final class CourseCheckoutToken
{
    public static function verify(string $token): array
    {
        if ($token !== 'UC128-SYNTHETIC-TOKEN') {
            throw new RuntimeException('Invalid synthetic checkout token');
        }
        return [
            'idpag' => 41, 'enrollment_id' => 11,
            'expires_at' => time() + 900,
        ];
    }
}

require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';

$dir = sys_get_temp_dir() . '/uc128-smoke-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700) && !is_dir($dir)) throw new RuntimeException('Unable to create test session directory');
register_shutdown_function(static function () use ($dir): void {
    foreach (glob($dir . '/*') ?: [] as $file) {
        if (is_file($file)) unlink($file);
    }
    rmdir($dir);
});
ini_set('session.save_path', $dir);
$approved = ['idpag' => 41, 'enrollment_id' => 11, 'payment_amount' => '90.00'];
$token = 'UC128-SYNTHETIC-TOKEN';
$payer = ['name' => 'Persona pagadora', 'document' => '12345678Z'];
$billing = [
    'name' => 'Empresa fiscal', 'nif' => 'B12345678',
    'address' => 'Carrer Fiscal 10', 'cp' => '08001',
    'city' => 'Barcelona', 'province' => 'Barcelona',
    'country' => 'ES', 'email' => 'fiscal@example.org',
];
$checks = 0;
function uc128Check(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('UC128 smoke FAIL: ' . $label);
    $checks++;
}
function uc128Reject(callable $action, string $code, string $label): void
{
    try {
        $action();
    } catch (RuntimeException $error) {
        uc128Check($error->getMessage() === $code, $label . ': ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('UC128 smoke accepted invalid data: ' . $label);
}
foreach (["\u{00A0}\u{00A0}", "\u{200B}\u{200B}",
          "\u{E000}\u{E000}", "\u{0378}\u{0378}"] as $notVisible) {
    uc128Reject(
        static fn () => CourseBillingConfirmation::begin($approved, $token,
            ['name' => $notVisible, 'document' => $payer['document']]),
        'PAYMENT_PAYER_DATA_INVALID', 'Invisible-only payer cannot open a checkout'
    );
}
foreach (['name', 'document'] as $payerField) {
    $malformedPayer = $payer;
    $malformedPayer[$payerField] = ['forged'];
    uc128Reject(
        static fn () => CourseBillingConfirmation::begin($approved, $token, $malformedPayer),
        'PAYMENT_PAYER_DATA_INVALID', 'Array-valued payer field must never become "Array"'
    );
}
uc128Reject(static fn () => CourseBillingConfirmation::begin($approved, $token,
    ['name' => 'À', 'document' => $payer['document']]),
    'PAYMENT_PAYER_DATA_INVALID', 'One accented payer character cannot satisfy min 2');
uc128Reject(static fn () => CourseBillingConfirmation::begin($approved, $token,
    ['name' => str_repeat('À', 151), 'document' => $payer['document']]),
    'PAYMENT_PAYER_DATA_INVALID', '151 accented payer characters exceed max 150');
$unicodePayer = $payer;
$unicodePayer['name'] = str_repeat('À', 150);
$accentCsrf = CourseBillingConfirmation::begin($approved, $token, $unicodePayer);
uc128Check(preg_match('/^[a-f0-9]{64}$/D', $accentCsrf) === 1,
    '150 accented payer characters are valid regardless of UTF-8 byte length');
$unicodePayer['name'] = 'Àè';
$accentCsrf = CourseBillingConfirmation::begin($approved, $token, $unicodePayer);
uc128Check(preg_match('/^[a-f0-9]{64}$/D', $accentCsrf) === 1,
    'Two accented characters meet payer minimum');

foreach (["Persona\u{200B}Pagadora", "Persona\u{202E}Pagadora",
          "Persona\u{FFFE}Pagadora"] as $spoofedPayer) {
    uc128Reject(static fn () => CourseBillingConfirmation::begin($approved, $token,
        ['name' => $spoofedPayer, 'document' => $payer['document']]),
        'PAYMENT_PAYER_DATA_INVALID',
        'Embedded invisible or XML noncharacter cannot identify payer');
}
$csrf = CourseBillingConfirmation::begin($approved, $token, $payer);
uc128Check(preg_match('/^[a-f0-9]{64}$/D', $csrf) === 1, 'Synthetic checkout gets CSRF');
$broken = $billing;
$broken['province'] = '';
uc128Reject(static fn () => CourseBillingConfirmation::confirm($approved, $token, 'forged', $broken),
    'BILLING_CONFIRMATION_STALE', 'Invalid CSRF is checked before correctable billing input');
uc128Reject(static fn () => CourseBillingConfirmation::confirm($approved, $token, $csrf, $broken),
    'BILLING_FIELD_INVALID_province', 'Authorized correctable billing input rejected before nonce');
$confirmed = CourseBillingConfirmation::confirm($approved, $token, $csrf, $billing);
uc128Check(preg_match('/^[a-f0-9]{64}$/D', $confirmed['nonce'] ?? '') === 1,
    'Valid confirmed billing produces a nonce');
$frozen = CourseBillingConfirmation::requireConfirmed($approved, $token, $confirmed['nonce']);
uc128Check($frozen['billing'] === $billing && $frozen['payer']['name'] === $payer['name'],
    'Immutable recipient and separate payer recovered by nonce');
uc128Reject(static fn () => CourseBillingConfirmation::requireConfirmed($approved, $token,
    str_repeat('0', 64)), 'BILLING_CONFIRMATION_REQUIRED', 'Mismatched nonce denied');

// An authenticated attempt to correct an already-confirmed invoice replaces
// that consent. A failed 422 must not leave the earlier nonce payable.
uc128Reject(static fn () => CourseBillingConfirmation::confirm($approved, $token, 'forged', $broken),
    'BILLING_CONFIRMATION_STALE', 'Forged correction cannot revoke prior fiscal nonce');
uc128Check(CourseBillingConfirmation::requireConfirmed(
    $approved, $token, $confirmed['nonce'])['billing'] === $billing,
    'Forged CSRF leaves the prior authorized nonce intact');
uc128Reject(static fn () => CourseBillingConfirmation::confirm($approved, $token, $csrf, $broken),
    'BILLING_FIELD_INVALID_province', 'Authorized failed correction returns correctable error');
uc128Reject(static fn () => CourseBillingConfirmation::requireConfirmed(
    $approved, $token, $confirmed['nonce']),
    'BILLING_CONFIRMATION_REQUIRED', 'Authorized failed correction revokes the earlier nonce');
$fresh = CourseBillingConfirmation::confirm($approved, $token, $csrf, $billing);
uc128Check(CourseBillingConfirmation::requireConfirmed(
    $approved, $token, $fresh['nonce'])['billing'] === $billing,
    'Corrected fiscal input receives a fresh valid confirmation');
uc128Reject(static fn () => CourseBillingConfirmation::requireConfirmed(
    $approved, $token, $confirmed['nonce']),
    'BILLING_CONFIRMATION_REQUIRED', 'Fresh confirmation cannot revive old nonce');


// UC-019 is already canonical in main: a denied USOC offer requires separate
// commercial acceptance, and the fiscal consent is bound to REQUEST_ID/total.
$missingOffer = array_replace($approved, ['discount_status' => 2, 'discount_type' => 1]);
uc128Reject(static fn () => CourseBillingConfirmation::begin($missingOffer, $token, $payer),
    'UC019_DENIED_OFFER_PREVIEW_MISSING', 'Denied offer without approved WEB evidence is refused');
uc128Check(session_status() === PHP_SESSION_NONE,
    'Missing denied-offer proof is rejected before opening the PHP session');

$offer = array_replace($missingOffer, [
    'total_amount' => '120.00',
    'uc019_denied_offer' => [
        'source' => 'WEB_DENIAL_PREVIEW_ONLY',
        'target_type' => 1,
        'request_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'amount' => '120.00',
    ],
]);
$badSource = $offer;
$badSource['uc019_denied_offer']['source'] = 'BROWSER_POST';
uc128Reject(static fn () => CourseBillingConfirmation::begin($badSource, $token, $payer),
    'UC019_DENIED_OFFER_PREVIEW_CHANGED', 'Forged commercial source cannot open checkout');
uc128Check(session_status() === PHP_SESSION_NONE,
    'Forged offer evidence leaves no active PAY session');

$offerCsrf = CourseBillingConfirmation::begin($offer, $token, $payer);
uc128Check(preg_match('/^[a-f0-9]{64}$/D', $offerCsrf) === 1,
    'Denied offer opens a scoped CSRF challenge');
uc128Reject(static fn () => CourseBillingConfirmation::confirm(
    $badSource, $token, $offerCsrf, $billing),
    'UC019_DENIED_OFFER_PREVIEW_CHANGED',
    'Invalid commercial identity cannot enter an authorized fiscal session');
uc128Check(session_status() === PHP_SESSION_NONE,
    'Rejected confirmation leaves no locked PHP session');
uc128Reject(static fn () => Uc019DeniedOfferConsentPolicy::assertConfirmed($offer, []),
    'UC019_DENIED_OFFER_EXPLICIT_ACCEPTANCE_REQUIRED', 'No silent price acceptance');
uc128Reject(static fn () => Uc019DeniedOfferConsentPolicy::assertConfirmed(
    $offer, ['uc019_accept_offer' => 'true']),
    'UC019_DENIED_OFFER_EXPLICIT_ACCEPTANCE_REQUIRED', 'No noncanonical price acceptance');
Uc019DeniedOfferConsentPolicy::assertConfirmed($offer, ['uc019_accept_offer' => '1']);
uc128Check(true, 'Canonical price acceptance verified separately from fiscal data');

$changedRequest = $offer;
$changedRequest['uc019_denied_offer']['request_id'] = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
uc128Reject(static fn () => CourseBillingConfirmation::confirm(
    $changedRequest, $token, $offerCsrf, $billing),
    'BILLING_CONFIRMATION_STALE', 'Changed offer REQUEST_ID invalidates fiscal CSRF');
$changedTotal = $offer;
$changedTotal['total_amount'] = '121.00';
$changedTotal['uc019_denied_offer']['amount'] = '121.00';
uc128Reject(static fn () => CourseBillingConfirmation::confirm(
    $changedTotal, $token, $offerCsrf, $billing),
    'BILLING_CONFIRMATION_STALE', 'Changed offer NET invalidates fiscal CSRF');
$deniedConfirmed = CourseBillingConfirmation::confirm($offer, $token, $offerCsrf, $billing);
uc128Check(preg_match('/^[a-f0-9]{64}$/D', $deniedConfirmed['nonce']) === 1,
    'Accepted original commercial offer may confirm unchanged fiscal billing');
uc128Reject(static fn () => CourseBillingConfirmation::requireConfirmed(
    $changedRequest, $token, $deniedConfirmed['nonce']),
    'BILLING_CONFIRMATION_REQUIRED', 'Changed offer cannot reuse frozen billing nonce');
uc128Reject(static fn () => CourseBillingConfirmation::requireConfirmed(
    $badSource, $token, $deniedConfirmed['nonce']),
    'UC019_DENIED_OFFER_PREVIEW_CHANGED',
    'Corrupted approved offer cannot enter frozen billing session');
uc128Check(session_status() === PHP_SESSION_NONE,
    'Rejected frozen commercial proof leaves no locked session');
$offerFrozen = CourseBillingConfirmation::requireConfirmed(
    $offer, $token, $deniedConfirmed['nonce']);
uc128Check($offerFrozen['billing'] === $billing && $offerFrozen['payer']['name'] === $payer['name'],
    'Original approved offer and recipient remain immutable after confirmation');

echo "UC128 PAY session and CSRF smoke: {$checks}/42 PASS (synthetic token; no HTTP)\n";
