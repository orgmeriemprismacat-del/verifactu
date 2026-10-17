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

require dirname(__DIR__) . '/inc/CourseBillingConfirmation.php';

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

echo "UC128 PAY session and CSRF smoke: {$checks}/12 PASS (synthetic token; no HTTP)\n";
