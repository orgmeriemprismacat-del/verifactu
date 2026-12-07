<?php

declare(strict_types=1);

/** UC-069: explicit exemption classification on totals AND each fiscal line. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;

$builder = new InvoiceBeforePaymentPayloadBuilder();
$base = [
    'idempotency_key' => 'INTRANET|FACTURA_ABANS_COBRAR|TEST:EXPLICIT-E1',
    'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 11]],
    'totals' => ['iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1', 'total' => '100.00'],
    'lines' => [['iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1', 'total' => '100.00']],
];

$passed = 0;
$failed = 0;
$check = static function (bool $condition, string $label) use (&$passed, &$failed): void {
    $condition ? ++$passed : ++$failed;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
};
$reject422 = static function (array $payload, string $label) use ($builder, $check): void {
    try {
        $builder->build($payload);
        $check(false, $label);
    } catch (SifException $error) {
        $check($error->getCode() === 422, $label);
    }
};

$ok = $builder->build($base);
$check($ok['totals']['exemption_reason'] === 'E1'
    && $ok['lines'][0]['exemption_reason'] === 'E1'
    && $ok['uc004_invoice_before_payment'] === 1
    && $ok['source_channel'] === 'INTRANET'
    && $ok['idempotency_key'] === $base['idempotency_key'],
    'explicit E1 keeps original UC004 fiscal and idempotency contract');

$explicit = $base;
$explicit['totals']['exemption_reason'] = ' e1 ';
$explicit['lines'][0]['exemption_reason'] = 'e1';
$normalized = $builder->build($explicit);
$check($normalized['totals']['exemption_reason'] === 'E1'
    && $normalized['lines'][0]['exemption_reason'] === 'E1',
    'explicit E1 text is normalized without inventing an exemption');

$nonExempt = $base;
$nonExempt['totals'] = ['iva_regim' => 'GENERAL', 'total' => '100.00'];
$nonExempt['lines'][0] = ['iva_regim' => 'GENERAL', 'total' => '100.00'];
$unclassified = $builder->build($nonExempt);
$check(!isset($unclassified['totals']['exemption_reason'])
    && !isset($unclassified['lines'][0]['exemption_reason']),
    'non-EXEMPT blocks never gain invented E1');

foreach (['totals', 'line'] as $scope) {
    foreach (['missing', 'null', 'empty', 'whitespace', 'invalid_reason', 'number', 'array', 'boolean'] as $fault) {
        $changed = $base;
        if ($scope === 'totals') { $block =& $changed['totals']; }
        else { $block =& $changed['lines'][0]; }
        switch ($fault) {
            case 'missing': unset($block['exemption_reason']); break;
            case 'null': $block['exemption_reason'] = null; break;
            case 'empty': $block['exemption_reason'] = ''; break;
            case 'whitespace': $block['exemption_reason'] = '  '; break;
            case 'invalid_reason': $block['exemption_reason'] = 'E2'; break;
            case 'number': $block['exemption_reason'] = 1; break;
            case 'array': $block['exemption_reason'] = ['E1']; break;
            case 'boolean': $block['exemption_reason'] = true; break;
        }
        unset($block);
        $reject422($changed, $scope . ' EXEMPT requires explicit E1: ' . $fault);
    }
}

$payment = $base;
$payment['payment'] = ['value' => '100.00'];
$reject422($payment, 'UC004 still refuses initial payment block');

printf("UC069 explicit E1: %d PASS / %d FAIL\n", $passed, $failed);
exit($passed === 20 && $failed === 0 ? 0 : 1);
