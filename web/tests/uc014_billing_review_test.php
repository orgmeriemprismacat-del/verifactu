<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/CourseCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';

ob_start();
$previous = getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=uc014-reviewed-checkout-test-key-at-least-32-characters');
$passed = 0;
$check = static function (bool $valid, string $name) use (&$passed): void {
    if (!$valid) throw new RuntimeException($name);
    $passed++;
};
$reject = static function (callable $action, string $name) use (&$passed): void {
    try {
        $action();
    } catch (RuntimeException) {
        $passed++;
        return;
    }
    throw new RuntimeException('Unsafe review action accepted: ' . $name);
};

try {
    $approved = ['idpag' => '777', 'enrollment_id' => 88, 'payment_amount' => '70.00'];
    $token = CourseCheckoutToken::issue(777, 88);
    $payer = ['name' => 'Persona pagadora', 'document' => '12345678Z'];
    $student = ['name' => 'Alumna Exemple', 'document' => '12345678Z', 'email' => 'alumna@example.org'];
    $billing = [
        'name' => 'Escola contractant', 'nif' => 'B12345678',
        'address' => 'Carrer Exemple 10', 'cp' => '08001',
        'city' => 'Barcelona', 'province' => 'Barcelona',
        'country' => 'ES', 'email' => 'factures@example.org',
    ];
    $csrf = CourseBillingConfirmation::begin($approved, $token, $payer, $student);
    $reject(static fn () => CourseBillingConfirmation::confirmReviewed(
        $approved, $token, $csrf, str_repeat('0', 64)
    ), 'no review');
    $review = CourseBillingConfirmation::review($approved, $token, $csrf, $billing);
    $check($review['student']['name'] === 'Alumna Exemple'
        && $review['payer']['name'] === 'Persona pagadora'
        && $review['billing']['name'] === 'Escola contractant',
        'student, payer and fiscal recipient independent');
    $check(preg_match('/^[a-f0-9]{64}$/D', $review['review_nonce']) === 1,
        'nonce cryptographically opaque');
    $reject(static fn () => CourseBillingConfirmation::confirmReviewed(
        $approved, $token, $csrf, str_repeat('a', 64)
    ), 'forged review nonce');
    $reject(static fn () => CourseBillingConfirmation::review(
        $approved, $token, str_repeat('a', 64), $billing
    ), 'forged csrf');
    $edited = CourseBillingConfirmation::editReviewed(
        $approved, $token, $csrf, $review['review_nonce']
    );
    $check($edited['csrf'] !== $csrf && $edited['billing']['name'] === 'Escola contractant',
        'edit invalidates challenge and retains draft');
    $reject(static fn () => CourseBillingConfirmation::confirmReviewed(
        $approved, $token, $csrf, $review['review_nonce']
    ), 'edited stale review');
    // Each new fiscal confirmation can use the current recipient's data.
    $nextBilling = array_replace($billing, [
        'name' => 'Persona receptora nova', 'nif' => '87654321X',
        'address' => 'Carrer Nou 22', 'cp' => '17001',
        'city' => 'Girona', 'province' => 'Girona',
        'email' => 'nova@example.org',
    ]);
    $second = CourseBillingConfirmation::review(
        $approved, $token, $edited['csrf'], $nextBilling
    );
    $check($second['billing']['email'] === 'nova@example.org'
        && $second['billing']['nif'] === '87654321X',
        'new recipient and single billing email accepted');
    $reject(static fn () => CourseBillingConfirmation::confirmReviewed(
        array_replace($approved, ['payment_amount' => '69.00']),
        $token, $edited['csrf'], $second['review_nonce']
    ), 'altered amount');
    $final = CourseBillingConfirmation::confirmReviewed(
        $approved, $token, $edited['csrf'], $second['review_nonce']
    );
    $confirmed = CourseBillingConfirmation::requireConfirmed($approved, $token, $final['nonce']);
    $check($confirmed['billing']['nif'] === '87654321X'
        && $confirmed['payer']['name'] === 'Persona pagadora',
        'only frozen fiscal review is confirmed');
    $reject(static fn () => CourseBillingConfirmation::confirmReviewed(
        $approved, $token, $edited['csrf'], $second['review_nonce']
    ), 'replayed review');
    $csrf2 = CourseBillingConfirmation::begin($approved, $token, $payer, $student);
    $reject(static fn () => CourseBillingConfirmation::requireConfirmed(
        $approved, $token, $final['nonce']
    ), 'new session invalidates prior final');
    $third = CourseBillingConfirmation::review($approved, $token, $csrf2, $billing);
    $reject(static fn () => CourseBillingConfirmation::review(
        $approved, $token, $csrf2, array_replace($billing, ['email' => 'bad-email'])
    ), 'bad fiscal data');
    $reject(static fn () => CourseBillingConfirmation::confirmReviewed(
        $approved, $token, $csrf2, $third['review_nonce']
    ), 'bad correction revokes existing review');
    $csrf3 = CourseBillingConfirmation::begin($approved, $token, $payer, $student);
    $reject(static fn () => CourseBillingConfirmation::review(
        $approved, $token, $csrf3, $billing, false
    ), 'required offer acceptance missing');
    echo "UC014 two-stage billing review: {$passed} checks PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($previous === false) putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
    else putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . $previous);
    ob_end_flush();
}
