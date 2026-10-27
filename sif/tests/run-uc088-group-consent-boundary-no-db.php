<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupBillingConfirmationPolicy;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;

$source = [
    'billing' => [
        'name' => 'Associacio formacio', 'nif' => 'G12345678',
        'address' => 'Carrer Major 10', 'cp' => '17001',
        'city' => 'Girona', 'province' => 'Girona',
        'country' => 'ES', 'email' => 'billing@example.org',
    ],
    'payer' => ['name' => 'Persona pagadora', 'document' => '12345678Z',
        'source' => 'PAY_CHECKOUT_DECLARED'],
    'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'group_scope' => ['idpag' => 42, 'amount' => '200.00', 'inscription_ids' => [11, 12]],
];
$snapshot = ['items' => [
    ['inscription' => ['ID' => 11]], ['inscription' => ['ID' => 12]],
]];
$passes = 0;
$normalized = GroupBillingConfirmationPolicy::normalize($source, $snapshot, 42, '200.00');
if ($normalized['group_scope'] !== $source['group_scope']
    || $normalized['billing'] !== $source['billing']) {
    throw new RuntimeException('Valid full-group fiscal confirmation changed');
}
++$passes;
// Before the fix these fields were silently discarded by normalization.
foreach ([
    'recipient_payment_scope', 'confirmed_recipient_payment_scope',
    'selected_inscription_ids', 'recipient_key', 'fiscal_recipients',
    'billing_by_inscription', 'recipient_by_inscription',
    'recipient_map', 'recipient_partitions', 'billing_recipients',
] as $field) {
    foreach (['confirmation', 'group_scope', 'snapshot', 'item', 'inscription'] as $location) {
        foreach ([null, ['NIF:A11111111', 'NIF:B22222222']] as $value) {
            $input = $source;
            $trusted = $snapshot;
            if ($location === 'confirmation') $input[$field] = $value;
            if ($location === 'group_scope') $input['group_scope'][$field] = $value;
            if ($location === 'snapshot') $trusted[$field] = $value;
            if ($location === 'item') $trusted['items'][0][$field] = $value;
            if ($location === 'inscription') $trusted['items'][0]['inscription'][$field] = $value;
            try {
                GroupBillingConfirmationPolicy::normalize($input, $trusted, 42, '200.00');
            } catch (SifException $error) {
                if ($error->getCode() !== 409) throw $error;
                ++$passes;
                continue;
            }
            throw new RuntimeException("Unsupported GRUP {$location} {$field} was discarded");
        }
    }
}
// No initialized dependencies or DB connection: forbidden scopes must fail
// before either intent service can stage commercial rows or reserve DS_ORDER.
$db = new class extends PDO { public function __construct() {} };
$groupService = (new ReflectionClass(RedsysGroupPaymentIntentService::class))->newInstanceWithoutConstructor();
$packService = (new ReflectionClass(RedsysPackPaymentIntentService::class))->newInstanceWithoutConstructor();
foreach (['recipient_payment_scope', 'confirmed_recipient_payment_scope',
          'selected_inscription_ids', 'recipient_key'] as $field) {
    foreach (['GRUP', 'PACK'] as $type) {
        try {
            if ($type === 'GRUP') {
                (new ReflectionMethod($groupService, 'createInternal'))->invoke(
                    $groupService, $db, $db, [$field => null]
                );
            } else {
                (new ReflectionMethod($packService, 'createInternal'))->invoke(
                    $packService, $db, [
                        'source_type' => 'PACK', 'idpag' => 42,
                        'expected_amount' => '200.00', 'terminal' => '1',
                        'snapshot' => ['items' => [['inscription' => [$field => null]]]],
                    ]
                );
            }
        } catch (SifException $error) {
            if ($error->getCode() !== 409) throw $error;
            ++$passes;
            continue;
        }
        throw new RuntimeException("{$type} opened intent staging for {$field}");
    }
}
GroupBillingConfirmationPolicy::assertSameFrozen([
    'confirmed_billing' => $normalized['billing'],
    'declared_payer' => $normalized['payer'],
    'confirmed_group_scope' => $normalized['group_scope'],
], $normalized);
++$passes;
echo "UC-088 group fiscal consent boundary: {$passes} PASS, 0 FAIL (no DB)\n";
