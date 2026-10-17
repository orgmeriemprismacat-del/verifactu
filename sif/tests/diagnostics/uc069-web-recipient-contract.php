<?php

declare(strict_types=1);

/** Cross-front contract diagnostic: exit 1 = defect reproduced; no DB/network. */
require dirname(__DIR__, 2) . '/src/autoload.php';
$policy = $argv[1] ?? '';
$recipientRoot = $argv[2] ?? '';
if (!is_file($policy) || !is_file($recipientRoot . '/Service/FiscalRecipientIdentificationBoundary.php')
    || !is_file($recipientRoot . '/Aeat/AeatRecipientCountryCatalog.php')) {
    fwrite(STDERR, "NO EXECUTAT: supply policy.php and UC087 src directory from the reviewed candidates.\n");
    exit(2);
}
require $policy;
require $recipientRoot . '/Service/FiscalRecipientIdentificationBoundary.php';
require $recipientRoot . '/Aeat/AeatRecipientCountryCatalog.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseBillingConfirmationPolicy;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;

$input = ['billing' => ['name' => 'Entitat sintetica', 'nif' => 'B12345678',
    'address' => 'Adresse de test 1', 'cp' => '75001', 'city' => 'Paris',
    'province' => '', 'country' => 'FR', 'email' => 'test@example.test', 'id_type' => 'NIF'],
    'payer' => ['name' => 'Pagador test', 'document' => 'B12345678', 'source' => 'PAY_CHECKOUT_DECLARED'],
    'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z')];
try {
    $result = CourseBillingConfirmationPolicy::normalize($input);
    $retained = ($result['billing']['id_type'] ?? null) === 'NIF';
    echo 'id_type retained: ' . ($retained ? 'yes' : 'no') . "\n";
    FiscalRecipientIdentificationBoundary::assertReadyToIssue($result['billing']);
    if (!$retained) {
        fwrite(STDERR, "FAIL: explicit document classification lost by WEB/PAY normalizer\n");
        exit(1);
    }
    echo "PASS: FR domicile + explicitly confirmed Spanish NIF survives WEB/PAY and UC087\n";
} catch (SifException $error) {
    fwrite(STDERR, 'FAIL: consumer denies the confirmed recipient with ' . $error->getCode() . "\n");
    exit(1);
}
