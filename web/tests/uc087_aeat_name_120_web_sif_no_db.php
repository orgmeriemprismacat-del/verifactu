<?php

declare(strict_types=1);

/**
 * UC087 no-database execution of the actual promoted WEB and signed SIF
 * confirmation policies. No sessions, Redsys intents, HTTP, AEAT or MySQL.
 */
require dirname(__DIR__, 2) . '/sif/src/autoload.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseBillingConfirmationPolicy;

$checks = 0;
function name120Check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('UC087 name boundary: ' . $message);
    ++$checks;
}
function name120RejectWeb(array $billing): void
{
    try {
        CourseBillingConfirmation::normalize($billing);
    } catch (RuntimeException $error) {
        name120Check($error->getMessage() === 'BILLING_FIELD_INVALID_name'
            && CourseBillingConfirmation::validationMessage($error) !== null,
            'WEB rejects 121 fiscal recipient with a correctable error');
        return;
    }
    throw new RuntimeException('WEB accepted oversized AEAT recipient');
}
function name120RejectSif(array $signed): void
{
    try {
        CourseBillingConfirmationPolicy::normalize($signed);
    } catch (SifException $error) {
        name120Check($error->getCode() === 422,
            'signed SIF rejects 121 fiscal recipient before intent');
        return;
    }
    throw new RuntimeException('SIF accepted oversized AEAT recipient');
}

$billing = [
    'name' => 'Receptor Sintètic',
    'nif' => 'B12345678',
    'address' => 'Carrer Sintètic 1',
    'cp' => '17001',
    'city' => 'Girona',
    'province' => 'Girona',
    'country' => 'ES',
    'email' => 'synthetic@example.invalid',
];
$payer = [
    'name' => str_repeat('P', 150),
    'document' => 'B12345678',
    'source' => 'PAY_CHECKOUT_DECLARED',
];
foreach (['ASCII' => 'A', 'Unicode' => 'É'] as $label => $letter) {
    $valid = $billing;
    $valid['name'] = str_repeat($letter, 120);
    $web = CourseBillingConfirmation::normalize($valid);
    name120Check($web['name'] === $valid['name'],
        $label . ' WEB accepts fiscal recipient at 120 characters');
    $signed = [
        'billing' => $web,
        'payer' => $payer,
        'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ];
    $sif = CourseBillingConfirmationPolicy::normalize($signed);
    name120Check($sif['billing']['name'] === $valid['name']
        && $sif['payer']['name'] === $payer['name'],
        $label . ' SIF accepts 120-char fiscal recipient, 150-char payer remains separate');

    $invalid = $valid;
    $invalid['name'] = str_repeat($letter, 121);
    name120RejectWeb($invalid);
    $signed['billing'] = $invalid;
    name120RejectSif($signed);
}
echo "UC087 120-char WEB/SIF pure contract: {$checks} PASS (no DB, no Redsys).\n";
