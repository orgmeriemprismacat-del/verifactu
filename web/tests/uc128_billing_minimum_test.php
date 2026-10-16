<?php
declare(strict_types=1);

/**
 * UC-128 minimum fiscal address: PAY-side regression without DB, session or network.
 * This tests only normalization. The real confirmation/CSRF/E2E belong to UC-069/014.
 */
require dirname(__DIR__) . '/inc/CourseBillingConfirmation.php';

$billing = [
    'name' => 'Escola de prova', 'nif' => 'B12345678',
    'address' => 'Carrer de Prova 10', 'cp' => '08001',
    'city' => 'Barcelona', 'province' => 'Barcelona',
    'country' => 'ES', 'email' => 'factura@example.org',
];
$passed = 0;

function uc128PayCheck(bool $condition, string $description): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException('UC128 PAY FAIL: ' . $description);
    }
    $passed++;
}

function uc128PayReject(callable $action, string $description): void
{
    try {
        $action();
    } catch (RuntimeException $e) {
        uc128PayCheck(true, $description);
        return;
    }
    throw new RuntimeException('UC128 PAY accepted invalid data: ' . $description);
}

$received = CourseBillingConfirmation::normalize($billing);
uc128PayCheck($received['province'] === 'Barcelona'
    && $received['country'] === 'ES'
    && $received['name'] === 'Escola de prova', 'Spanish fiscal recipient preserved');

$lowerCountry = CourseBillingConfirmation::normalize(array_replace($billing, ['country' => 'es']));
uc128PayCheck($lowerCountry['country'] === 'ES', 'Country normalized before Spanish province check');

uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => ''])),
    'Spanish province missing'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => '  '])),
    'Spanish province whitespace only'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => null])),
    'Spanish province non-string'
);

$foreign = CourseBillingConfirmation::normalize(array_replace($billing, [
    'country' => 'FR', 'cp' => '75001', 'city' => 'Paris', 'province' => '',
]));
uc128PayCheck($foreign['country'] === 'FR' && $foreign['province'] === '',
    'Foreign province can be empty without imposing ES-only format');

$foreignWithRegion = CourseBillingConfirmation::normalize(array_replace($billing, [
    'country' => 'US', 'cp' => '10001', 'city' => 'New York', 'province' => 'NY',
]));
uc128PayCheck($foreignWithRegion['province'] === 'NY',
    'Foreign declared region remains unchanged');

$notPostalValidated = CourseBillingConfirmation::normalize(array_replace($billing, [
    'city' => 'Girona', 'cp' => '08001',
]));
uc128PayCheck($notPostalValidated['cp'] === '08001' && $notPostalValidated['city'] === 'Girona',
    'Postal correspondence deliberately deferred; no silent rewrite');

uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['address' => ''])),
    'Missing fiscal address still fails'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['country' => ''])),
    'Server does not silently infer undeclared country'
);
uc128PayReject(
    static fn () => CourseBillingConfirmation::normalize(array_replace($billing, ['province' => 'Bad<script>'])),
    'Unsafe province text is rejected'
);

echo "UC128 PAY minimum fiscal address: {$passed}/11 PASS\n";
