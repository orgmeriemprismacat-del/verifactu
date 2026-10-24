<?php

declare(strict_types=1);

/**
 * UC-023 focused no-DB regression: the signed installment endpoint must
 * never downgrade an installment allocation or coerce an inscription ID.
 * Run: php sif/tests/run-uc023-payload-no-db.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;

$builder = new ManualInstallmentPaymentPayloadBuilder();
$invoice = '11111111-1111-4111-8111-111111111111';
$input = [
    'amount' => '40.00',
    'movement_date' => '2026-06-12 10:30:00',
    'id_insc' => 77,
    'user' => 'adam',
];
$passed = 0;
$failures = [];
$check = static function (bool $ok, string $name) use (&$passed, &$failures): void {
    if ($ok) {
        ++$passed;
    } else {
        $failures[] = $name;
    }
};
$reject422 = static function (array $candidate) use ($builder, $invoice): bool {
    try {
        $builder->forExistingInvoice($invoice, $candidate);
    } catch (SifException $exception) {
        return $exception->getCode() === 422;
    }
    return false;
};

$base = $builder->forExistingInvoice($invoice, $input);
$check($base['allocations'][0]['allocation_type'] === 'INSTALLMENT_PAYMENT', 'default type');
$check($base['inscription_id'] === 77, 'exact inscription');
$check($base['amount'] === '40.00', 'exact amount');
$check($base['idempotency_key'] === 'MANUAL|FRACCIO|ID_INSC:77|DATA:2026-06-12|IMPORT:40.00|USUARI:adam', 'legacy idempotency');

foreach (['INVOICE_PAYMENT', 'PAYMENT', 'installment_payment', 33, false, []] as $invalid) {
    $check($reject422($input + ['allocation_type' => $invalid]), 'reject allocation_type ' . get_debug_type($invalid) . ':' . (is_scalar($invalid) ? (string) $invalid : 'complex'));
}
foreach (['', ' ', 'INSTALLMENT_PAYMENT', ' INSTALLMENT_PAYMENT '] as $accepted) {
    $actual = $builder->forExistingInvoice($invoice, $input + ['allocation_type' => $accepted]);
    $check($actual['allocations'][0]['allocation_type'] === 'INSTALLMENT_PAYMENT', 'canonical allocation:' . $accepted);
    $check($actual['idempotency_key'] === $base['idempotency_key'], 'stable idempotency:' . $accepted);
    $check($actual['provider_ref'] === $base['provider_ref'], 'stable receipt ref:' . $accepted);
}
foreach (['id_insc', 'id_inscripcio', 'inscription_id'] as $alias) {
    $other = $input;
    unset($other['id_insc']);
    $other[$alias] = '77';
    $actual = $builder->forExistingInvoice($invoice, $other);
    $check($actual['inscription_id'] === 77, 'alias identity:' . $alias);
    $check($actual['idempotency_key'] === $base['idempotency_key'], 'alias replay:' . $alias);
}
foreach (['7.8', 7.8, '1e2', '007', '-7', 0, true, (string) PHP_INT_MAX . '0', []] as $invalid) {
    $other = $input;
    $other['id_insc'] = $invalid;
    $check($reject422($other), 'reject inscription ' . get_debug_type($invalid));
}
$event = $builder->forExistingInvoice($invoice, $input + ['operation_id' => 'BANK-20260612-0001']);
$check($event['idempotency_key'] === 'MANUAL|FRACCIO|EVENT:BANK-20260612-0001', 'stable explicit event key');
$check($event['provider_ref'] === 'FRACCIO|ID_INSC:77|EVENT:BANK-20260612-0001', 'stable explicit event receipt');


// External receipt aliases must retain precedence over synthetic provider refs.
// The existing gateway integration fixture includes reference=TRF-AUDIT-001.
foreach (['reference', 'referencia', 'referencia_bancaria', 'ds_order', 'dsOrder'] as $alias) {
    $actual = $builder->forExistingInvoice($invoice, $input + [
        $alias => 'BANK-RECEIPT-001',
        'operation_id' => 'BANK-20260612-0001',
    ]);
    $field = in_array($alias, ['ds_order', 'dsOrder'], true) ? 'ds_order' : 'reference';
    $check(!array_key_exists('provider_ref', $actual), 'external receipt overrides synthetic ref:' . $alias);
    $check($actual[$field] === 'BANK-RECEIPT-001', 'external alias preserved:' . $alias);
}
$nullType = $builder->forExistingInvoice($invoice, $input + ['allocation_type' => null]);
$check($nullType === $base, 'null allocation type compatibility');
foreach ([PHP_INT_MAX, (string) PHP_INT_MAX] as $maxId) {
    $other = $input;
    $other['id_insc'] = $maxId;
    $check($builder->forExistingInvoice($invoice, $other)['inscription_id'] === PHP_INT_MAX, 'maximum exact inscription:' . get_debug_type($maxId));
}

foreach ($failures as $failure) {
    fwrite(STDERR, "[FAIL] {$failure}\n");
}
printf("UC-023 payload no-DB: %d PASS, %d FAIL\n", $passed, count($failures));
exit($failures === [] ? 0 : 1);
