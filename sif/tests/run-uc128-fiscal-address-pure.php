<?php
declare(strict_types=1);

/**
 * UC-128 signed PAY -> SIF boundary. No PDO, HTTP, Redsys or secrets.
 * The acceptance of a real order/recipient is covered separately by UC-069/112.
 * Province validation is implemented in UC-128 PR #945, not yet in main. Do not infer a foreign-recipient/AEAT release.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseBillingConfirmationPolicy;

$billing = [
    'name' => 'Escola de prova', 'nif' => 'B12345678',
    'address' => 'Carrer de Prova 10', 'cp' => '08001',
    'city' => 'Barcelona', 'province' => 'Barcelona',
    'country' => 'ES', 'email' => 'factura@example.org',
];
$payer = [
    'name' => 'Persona pagadora', 'document' => '12345678Z',
    'source' => 'PAY_CHECKOUT_DECLARED',
];
$input = [
    'billing' => $billing,
    'payer' => $payer,
    'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
];
$passed = 0;

function uc128SifCheck(bool $valid, string $name): void
{
    global $passed;
    if (!$valid) throw new RuntimeException('UC128 SIF FAIL: ' . $name);
    $passed++;
}
function uc128SifReject(callable $callback, string $name): void
{
    try {
        $callback();
    } catch (SifException $e) {
        uc128SifCheck(true, $name);
        return;
    }
    throw new RuntimeException('UC128 SIF accepted invalid data: ' . $name);
}
function uc128SifWithBilling(array $input, array $overrides): array
{
    return array_replace($input, ['billing' => array_replace($input['billing'], $overrides)]);
}

$confirmed = CourseBillingConfirmationPolicy::normalize($input);
uc128SifCheck($confirmed['billing'] === $billing && $confirmed['payer'] === $payer,
    'Spanish confirmed receiver and separate payer');
$lower = CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling($input, ['country' => 'es']));
uc128SifCheck($lower['billing']['country'] === 'ES',
    'Normalize lowercase Spanish country before province guard');

uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => ''])), 'Reject missing ES province');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => '   '])), 'Reject blank ES province');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => null])), 'Reject non-string ES province');

// UC-087 #942 currently gates foreign-document identification separately.
// Do not equate optional foreign province with approval to charge a foreign recipient.
// The foreign postal field rule remains part of a later, classified AEAT path.

$noPostcodeHeuristics = CourseBillingConfirmationPolicy::normalize(uc128SifWithBilling($input, [
    'city' => 'Girona', 'cp' => '08001',
]));
uc128SifCheck($noPostcodeHeuristics['billing']['city'] === 'Girona'
    && $noPostcodeHeuristics['billing']['cp'] === '08001',
    'No silent postal normalization before advanced UC128 phase');

uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['address' => ''])), 'Missing address still fails');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['country' => ''])), 'Missing country still fails');
uc128SifReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    uc128SifWithBilling($input, ['province' => '<div>'])), 'Injection province fails');

CourseBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => $confirmed['billing'],
    'declared_payer' => $confirmed['payer'],
], $confirmed);
uc128SifCheck(true, 'Matching frozen billing and payer reused');

uc128SifReject(static fn () => CourseBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => array_replace($confirmed['billing'], ['province' => 'Girona']),
    'declared_payer' => $confirmed['payer'],
], $confirmed), 'Changed frozen province cannot reuse intent');

echo "UC128 SIF signed billing minimum: {$passed}/11 PASS\n";
