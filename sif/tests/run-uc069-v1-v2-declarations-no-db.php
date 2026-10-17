<?php

declare(strict_types=1);

/**
 * UC-069/UC-004: a signed V1 preview must never carry a V2 fiscal
 * recipient declaration. V1 supports a consultative province-only preview;
 * V2 alone can confirm explicit fiscal acceptance. No DB, HTTP, credentials.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;

$base = [
    'contract_version' => 'UC004-V1',
    'action' => 'preview',
    'inscription_ids' => [11],
    'entity_id' => 7,
];
$passed = 0;
$failed = 0;
$check = static function (bool $valid, string $name) use (&$passed, &$failed): void {
    if ($valid) ++$passed; else ++$failed;
    echo ($valid ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
};
$denied = static function (array $payload, string $name) use ($check): void {
    try {
        InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    } catch (SifException $error) {
        $check($error->getCode() === 422, $name);
        return;
    }
    $check(false, $name . ' was accepted');
};

$legacy = InvoiceBeforePaymentHttpInputValidator::normalize($base);
$check($legacy['contract_version'] === 'UC004-V1'
    && $legacy['action'] === 'preview' && $legacy['context'] === [],
    'V1 consultative preview without fiscal declarations remains available');

$province = InvoiceBeforePaymentHttpInputValidator::normalize(array_replace($base, [
    'billing_province' => ' Girona ', 'observations' => 'Revisar dades',
]));
$check(($province['context']['billing_province'] ?? '') === 'Girona'
    && ($province['context']['observations'] ?? '') === 'Revisar dades',
    'V1 province-only consultative preview remains compatible');

foreach ([
    'domicile country' => ['billing_country' => 'ES'],
    'fiscal document type' => ['billing_id_type' => 'NIF'],
    'document country' => ['billing_id_country' => 'ES'],
    'explicit document correction' => ['billing_document' => 'A12345678'],
    'country plus legacy province' => ['billing_country' => 'FR', 'billing_province' => 'Girona'],
] as $label => $declaration) {
    $denied(array_replace($base, $declaration), 'V1 rejects ' . $label . ' before fiscal preview');
}

$denied(array_replace($base, [
    'action' => 'confirm',
    'expected_fingerprint' => str_repeat('a', 64),
    'confirmed_fiscal_snapshot' => true,
]), 'V1 cannot confirm even with a fingerprint and boolean consent');

$v2 = array_replace($base, [
    'contract_version' => 'UC004-V2',
    'billing_country' => 'FR',
    'billing_id_type' => 'NIF',
    'billing_id_country' => 'ES',
    'billing_document' => 'A12345678',
    'billing_province' => 'Girona',
]);
$preview = InvoiceBeforePaymentHttpInputValidator::normalize($v2);
$check($preview['contract_version'] === 'UC004-V2'
    && ($preview['context']['billing_country'] ?? null) === 'FR'
    && ($preview['context']['billing_id_country'] ?? null) === 'ES'
    && ($preview['context']['billing_document'] ?? null) === 'A12345678',
    'V2 preview preserves explicit fiscal context without reclassifying NIF');

$check(!array_key_exists('confirmed_fiscal_snapshot', $preview['context']),
    'V2 preview cannot create fiscal confirmation authority');

$confirm = array_replace($v2, [
    'action' => 'confirm',
    'expected_fingerprint' => str_repeat('B', 64),
    'confirmed_fiscal_snapshot' => true,
]);
$result = InvoiceBeforePaymentHttpInputValidator::normalize($confirm);
$check($result['action'] === 'confirm'
    && $result['expected_fingerprint'] === str_repeat('b', 64),
    'V2 confirm keeps the declared context and accepted fingerprint');

$check(($result['context']['confirmed_fiscal_snapshot'] ?? null) === true,
    'Literal V2 consent reaches the domain command without changing fingerprint');

$denied(array_replace($confirm, ['confirmed_fiscal_snapshot' => 'true']),
    'Textual consent cannot be promoted to a literal boolean');
$denied(array_replace($confirm, ['confirmed_fiscal_snapshot' => false]),
    'V2 confirm without literal consent is rejected');
$missing = $v2;
unset($missing['billing_country']);
$denied($missing, 'V2 fiscal context requires declared country');

printf("UC069 SIF V1/V2 fiscal downgrade boundary: %d PASS / %d FAIL\n", $passed, $failed);
exit($passed === 15 && $failed === 0 ? 0 : 1);
