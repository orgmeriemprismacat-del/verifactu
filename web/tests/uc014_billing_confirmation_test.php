<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/CourseCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';

ob_start();
$previous = getenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=uc014-billing-test-secret-with-at-least-32-chars');
$passed = 0;

function bcCheck(bool $condition, string $description): void
{
    global $passed;
    if (!$condition) throw new RuntimeException($description);
    $passed++;
}

function bcReject(callable $action): void
{
    try {
        $action();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('Unsafe billing confirmation was accepted');
}

try {
    $token = CourseCheckoutToken::issue(777, 88);
    $approved = [
        'idpag' => '777', 'enrollment_id' => 88, 'payment_amount' => '70.00',
    ];
    $payer = ['name' => 'Persona pagadora', 'document' => '12345678Z'];
    $billing = [
        'name' => 'Entitat que rep factura',
        'nif' => 'B12345678',
        'address' => 'Carrer Exemple 10',
        'cp' => '08001',
        'city' => 'Barcelona',
        'province' => 'Barcelona',
        'country' => 'ES',
        'email' => 'factures@example.org',
    ];

    // Browser POST navigation under Referrer-Policy: no-referrer: Origin is
    // the literal 'null', while Fetch Metadata still proves same PAY origin.
    // Do not admit opaque/cross-origin requests or downgrade missing headers.
    $originCases = [
        [true, 'null', 'same-origin', 'navigate', 'document', 'Chrome same-origin POST'],
        [false, 'null', 'cross-site', 'navigate', 'document', 'cross-site denied'],
        [false, 'null', 'same-site', 'navigate', 'document', 'sibling subdomain denied'],
        [false, 'null', 'none', 'navigate', 'document', 'no initiator denied'],
        [false, 'null', '', 'navigate', 'document', 'missing fetch-site denied'],
        [false, 'null', 'same-origin', 'cors', 'document', 'CORS denied'],
        [false, 'null', 'same-origin', 'no-cors', 'document', 'no-cors denied'],
        [false, 'null', 'same-origin', 'navigate', 'empty', 'non-document denied'],
        [false, 'null', 'same-origin', 'navigate', 'iframe', 'iframe denied'],
        [false, 'null', 'same-origin', '', 'document', 'missing fetch-mode denied'],
        [false, 'null', 'same-origin', 'navigate', '', 'missing fetch-dest denied'],
        [false, 'https://pay-dev.prisma.cat', 'same-origin', 'navigate', 'document', 'normal Origin not a null exception'],
        [false, '', 'same-origin', 'navigate', 'document', 'absent Origin not a null exception'],
        [false, 'https://attacker.example', 'cross-site', 'navigate', 'document', 'foreign Origin denied'],
        [false, 'NULL', 'same-origin', 'navigate', 'document', 'literal null must match exactly'],
    ];
    foreach ($originCases as [$expected, $origin, $site, $mode, $dest, $description]) {
        bcCheck(
            CourseBillingConfirmation::isPrivacyNullOriginSameOriginNavigation(
                $origin, $site, $mode, $dest
            ) === $expected,
            'Origin privacy gate: ' . $description
        );
    }

    $csrf = CourseBillingConfirmation::begin($approved, $token, $payer);
    bcCheck((bool) preg_match('/^[a-f0-9]{64}$/D', $csrf), 'CSRF length');
    bcReject(static fn () => CourseBillingConfirmation::confirm($approved, $token, 'forged', $billing));
    bcCheck(true, 'forged CSRF rejected');
    bcReject(static fn () => CourseBillingConfirmation::requireConfirmed($approved, $token, str_repeat('0', 64)));
    bcCheck(true, 'missing confirmation rejected');

    $confirmation = CourseBillingConfirmation::confirm($approved, $token, $csrf, $billing);
    $resolved = CourseBillingConfirmation::requireConfirmed($approved, $token, $confirmation['nonce']);
    bcCheck($resolved['billing']['nif'] === 'B12345678'
        && $resolved['payer']['name'] === 'Persona pagadora'
        && $resolved['payer']['name'] !== $resolved['billing']['name'], 'payer and recipient independent');
    bcReject(static fn () => CourseBillingConfirmation::requireConfirmed($approved, $token, str_repeat('a', 64)));
    bcCheck(true, 'tampered nonce rejected');
    bcReject(static fn () => CourseBillingConfirmation::requireConfirmed(
        array_replace($approved, ['payment_amount' => '69.00']), $token, $confirmation['nonce']
    ));
    bcCheck(true, 'amount change requires reconfirmation');
    bcReject(static fn () => CourseBillingConfirmation::requireConfirmed(
        array_replace($approved, ['enrollment_id' => 89]), $token, $confirmation['nonce']
    ));
    bcCheck(true, 'enrollment change rejected');

    $freshCsrf = CourseBillingConfirmation::begin($approved, $token, $payer);
    bcReject(static fn () => CourseBillingConfirmation::requireConfirmed($approved, $token, $confirmation['nonce']));
    bcCheck(true, 'new billing session invalidates previous nonce');
    $invalidBilling = array_replace($billing, ['email' => 'bad@example.com\nX-Injected: yes']);
    bcReject(static fn () => CourseBillingConfirmation::confirm($approved, $token, $freshCsrf, $invalidBilling));
    bcCheck(true, 'invalid email rejected');

    echo "UC014 billing confirmation: {$passed}/" . (9 + count($originCases)) . " PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($previous === false) putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET');
    else putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . $previous);
    ob_end_flush();
}
