<?php
declare(strict_types=1);

/**
 * Prepared, NOT EXECUTED: declared-payer academic-format compatibility at
 * the real PAY session and signed SIF boundaries. No DB, HTTP or Redsys.
 * IDOtro remains OFF; a payer document never becomes the invoice identifier.
 * After explicit authorization: php web/tests/uc087_pay_payer_document_no_db.php
 */
require dirname(__DIR__, 2) . '/sif/src/autoload.php';
require dirname(__DIR__) . '/app/CourseCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__) . '/app/inc/Uc087StudentDocument.php';

use Prisma\Sif\Service\CourseBillingConfirmationPolicy;

ob_start();
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('UC087_PAY_PAYER_FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $action, int $code, string $label) use ($check): void {
    try { $action(); }
    catch (RuntimeException $error) {
        $check($error->getCode() === $code, $label . ' error code');
        return;
    }
    throw new RuntimeException('UC087_PAY_PAYER_ACCEPTED_UNSAFE: ' . $label);
};
$saved = [];
foreach (['UC014_COURSE_CHECKOUT_HMAC_SECRET', 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'] as $key) {
    $saved[$key] = getenv($key);
}
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=uc087-pay-payer-synthetic-at-least-thirty-two-character-secret');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=0');
try {
    $approved = ['idpag' => '777', 'enrollment_id' => 88, 'payment_amount' => '70.00'];
    $token = CourseCheckoutToken::issue(777, 88);
    $billing = [
        'name' => 'Independent Invoice Recipient', 'nif' => 'B12345678', 'id_type' => 'NIF',
        'address' => 'Synthetic Street 1', 'cp' => '08001', 'city' => 'Barcelona',
        'province' => 'Barcelona', 'country' => 'ES', 'email' => 'test@example.invalid',
    ];
    $signed = static fn (mixed $document): array => [
        'billing' => $billing,
        'payer' => ['name' => 'Declared Payer', 'document' => $document,
            'source' => 'PAY_CHECKOUT_DECLARED'],
        'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
    foreach (['ABC', 'AB12', 'AB/12', str_repeat('P', 30)] as $document) {
        $academic = Uc087StudentDocument::fromRequest([
            'dni' => $document, 'tipus_document' => 'PASSAPORT', 'pais_emissor_document' => 'FR',
        ]);
        $check($academic['number'] === $document, 'accepted academic document for declared payer');
        $csrf = CourseBillingConfirmation::begin($approved, $token,
            ['name' => 'Declared Payer', 'document' => $document]);
        $confirmed = CourseBillingConfirmation::confirm($approved, $token, $csrf, $billing);
        $resolved = CourseBillingConfirmation::requireConfirmed($approved, $token, $confirmed['nonce']);
        $sif = CourseBillingConfirmationPolicy::normalize($resolved);
        $check($resolved['payer']['document'] === $document && $sif === $resolved,
            'PAY session and signed SIF preserve declared short/long/slash document');
        $check($sif['billing']['nif'] === 'B12345678' && $sif['billing']['id_type'] === 'NIF',
            'payer passport does not replace or classify fiscal recipient');
    }
    foreach (['12345678Z', 'X1234567L', '-ABCD', 'AB. 12', '.....'] as $legacy) {
        $csrf = CourseBillingConfirmation::begin($approved, $token,
            ['name' => 'Declared Payer', 'document' => $legacy]);
        $check(strlen($csrf) === 64
            && CourseBillingConfirmationPolicy::normalize($signed($legacy))['payer']['document'] === $legacy,
            'preserve old declared-payer accepted forms without stricter endpoints');
    }
    foreach (['AB', str_repeat('P', 31), 'AB<12', 'AB_12', "AB\u{200B}12", "AB\0CD", ['ABC']] as $invalid) {
        $reject(static fn () => CourseBillingConfirmation::begin($approved, $token,
            ['name' => 'Declared Payer', 'document' => $invalid]), 0,
            'invalid payer rejected before session consent');
        $reject(static fn () => CourseBillingConfirmationPolicy::normalize($signed($invalid)), 422,
            'invalid payer rejected at signed SIF boundary');
    }
    $foreign = $billing;
    $foreign['nif'] = 'AB/12';
    $reject(static fn () => CourseBillingConfirmation::normalize($foreign), 422,
        'declared-payer format does not relax Spanish fiscal NIF');
    $foreign['id_type'] = '03'; $foreign['id_country'] = 'FR';
    $reject(static fn () => CourseBillingConfirmation::normalize($foreign), 409,
        'same valid passport as fiscal recipient stays blocked with IDOtro OFF');
    $foreignSigned = $signed('AB/12'); $foreignSigned['billing'] = $foreign;
    $reject(static fn () => CourseBillingConfirmationPolicy::normalize($foreignSigned), 409,
        'signed SIF also retains IDOtro OFF before payment');
    echo 'UC087 PAY declared-payer document: ' . $checks . " PASS (no DB/HTTP/Redsys)\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach ($saved as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    ob_end_flush();
}
