<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CourseBillingConfirmationPolicy;

$billing = [
    'name' => 'Associacio formacio', 'nif' => 'G12345678',
    'address' => 'Carrer Major 10', 'cp' => '17001',
    'city' => 'Girona', 'province' => 'Girona',
    'country' => 'ES', 'email' => 'billing@example.org',
];
$payer = ['name' => 'Persona pagadora', 'document' => '12345678Z', 'source' => 'PAY_CHECKOUT_DECLARED'];
$source = ['billing' => $billing, 'payer' => $payer, 'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z')];
$passes = 0;

function billingPolicyReject(callable $action): void
{
    try {
        $action();
    } catch (\Throwable) {
        return;
    }
    throw new RuntimeException('Invalid SIF billing payload accepted');
}

function billingPolicyPass(bool $condition, string $label): void
{
    global $passes;
    if (!$condition) throw new RuntimeException($label);
    $passes++;
}

$normalized = CourseBillingConfirmationPolicy::normalize($source);
billingPolicyPass($normalized['billing'] === $billing, 'confirmed invoice recipient');
billingPolicyPass($normalized['payer'] === $payer, 'separate declared payer');
billingPolicyReject(static fn () => CourseBillingConfirmationPolicy::normalize([]));
billingPolicyPass(true, 'missing confirmation denied');
billingPolicyReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    array_replace($source, ['billing' => array_replace($billing, ['nif' => 'invalid<>'])])
));
billingPolicyPass(true, 'invalid fiscal document denied');
billingPolicyReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    array_replace($source, ['confirmed_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600)])
));
billingPolicyPass(true, 'expired confirmation denied');
billingPolicyReject(static fn () => CourseBillingConfirmationPolicy::normalize(
    array_replace($source, ['payer' => array_replace($payer, ['source' => 'BROWSER_UNVERIFIED'])])
));
billingPolicyPass(true, 'unapproved payer origin denied');
CourseBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => $billing, 'declared_payer' => $payer,
], $normalized);
billingPolicyPass(true, 'matching fiscal replay accepted');
billingPolicyReject(static fn () => CourseBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => array_replace($billing, ['email' => 'another@example.org']),
    'declared_payer' => $payer,
], $normalized));
billingPolicyPass(true, 'changed invoice recipient rejected on replay');
billingPolicyReject(static fn () => CourseBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => $billing,
    'declared_payer' => array_replace($payer, ['document' => '87654321X']),
], $normalized));
billingPolicyPass(true, 'changed declared payer rejected on replay');

echo "UC014 SIF billing policy: {$passes}/9 PASS\n";
