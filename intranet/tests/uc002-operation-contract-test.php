<?php

declare(strict_types=1);

/**
 * UC-002: disallow browser-defined payment operations outside the explicit
 * ordinary payment/reallocation contract before a PAY/SIF write is prepared.
 * Canonical workspace is loaded, never the codi-drive source. No DB/HTTP.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require_once dirname(__DIR__) . '/SifPaymentWorkspace.php';

$context = [
    'invoice' => ['uuid_factura' => '11111111-1111-4111-8111-111111111111'],
    'financial' => ['total' => '100.00', 'paid' => '0.00', 'outstanding' => '100.00'],
    'flow_variant' => 'CURS',
    'read_integrity' => true,
    'payments' => [],
    'relations' => [],
    'resolved_relations' => [],
    'lines' => [],
];
$base = ['amount' => '25.00', 'method' => 'MANUAL'];
$passed = 0;
$failed = 0;
$check = static function (string $name, callable $assertion) use (&$passed, &$failed): void {
    try {
        $assertion();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        ++$failed;
        echo "FAIL {$name}: {$e->getMessage()}\n";
    }
};
foreach ([null, 'PAY', 'pay', ' PAY '] as $operation) {
    $check('ordinary PAY ' . var_export($operation, true), static function () use ($context, $base, $operation): void {
        $input = $base;
        if ($operation !== null) $input['operation'] = $operation;
        $decision = SifPaymentWorkspace::decide($context, $input);
        if (($decision['action'] ?? null) !== 'REGISTER_PAYMENT'
            || ($decision['mutation_allowed'] ?? null) !== true) {
            throw new RuntimeException('Ordinary payment unexpectedly blocked');
        }
    });
}
foreach (['REALLOCATE', 'SPLIT', 'UNALLOCATE'] as $operation) {
    $check("governed {$operation}", static function () use ($context, $base, $operation): void {
        $decision = SifPaymentWorkspace::decide($context, $base + ['operation' => $operation]);
        if (($decision['action'] ?? null) !== 'ROUTE_UC105'
            || ($decision['mutation_allowed'] ?? null) !== false) {
            throw new RuntimeException('Reallocation did not route to UC-105');
        }
    });
}
foreach (['', ' ', 'REFUND', 'CHARGE', 'COMPENSATION', 'CLAIM_PAYMENT', 'UNKNOWN',
    false, true, 0, 1, [], ['PAY'], null] as $operation) {
    $check('reject unsupported operation ' . var_export($operation, true), static function () use ($context, $base, $operation): void {
        $input = $base + ['operation' => $operation];
        foreach (['decide', 'build'] as $method) {
            try {
                if ($method === 'decide') {
                    SifPaymentWorkspace::decide($context, $input);
                } else {
                    SifPaymentWorkspace::buildPaymentPayload($context, $input, 'staff-test');
                }
            } catch (InvalidArgumentException $e) {
                if ($e->getCode() === 422) continue;
                throw new RuntimeException('Unexpected error status from ' . $method, 0, $e);
            }
            throw new RuntimeException('Unsupported operation reached ' . $method);
        }
    });
}
printf("UC002 operation allowlist: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 && $passed > 0 ? 0 : 1);
