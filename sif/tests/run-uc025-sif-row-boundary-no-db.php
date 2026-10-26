<?php

declare(strict_types=1);

// Exact production TpvReconciliationService::normalizeRow(), reached through
// Reflection and the regular SIF autoloader. Requires PHP CLI only; never DB.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TpvReconciliationService;

$service = (new ReflectionClass(TpvReconciliationService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(TpvReconciliationService::class, 'normalizeRow');
$base = ['ds_order' => '000123AB', 'movement_type' => 'charge',
    'amount' => '23.4', 'source_line' => 2, 'movement_date' => '2024-02-29'];
$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('[FAIL] ' . $label);
    ++$passed;
    echo '[PASS] ', $label, PHP_EOL;
};
$normalized = $method->invoke($service, $base, 0);
$check($normalized['ds_order'] === '000123AB', 'leading zeros preserved');
$check($normalized['movement_type'] === 'CHARGE', 'movement canonicalized');
$check($normalized['amount'] === '23.40', 'exact cents canonicalized');
$check($normalized['movement_date'] === '2024-02-29', 'valid leap date accepted');
$changed = $base;
unset($changed['source_line']);
$check($method->invoke($service, $changed, 0)['source_line'] === 1,
    'legacy default source index preserved');

$invalid = [
    'ds_order' => ['', ' ', 'AB-123', 'AB 123', '<script>', str_repeat('A', 41),
        [], 1234, 1.5, null, true, 'É123'],
    'movement_type' => ['CHARGED', [], 1, null],
    'movement_date' => ['', '2026-02-29', '2026-13-01', '2026-10-32',
        '16/10/2026', '2026-10-16T12:00:00', '2026-10-16 ', [], false, null],
];
foreach ($invalid as $field => $values) {
    foreach ($values as $value) {
        $candidate = $base;
        $candidate[$field] = $value;
        try {
            $method->invoke($service, $candidate, 0);
            throw new RuntimeException('[FAIL] invalid ' . $field . ' accepted');
        } catch (SifException $error) {
            $check($error->getCode() === 422, $field . ' invalid value rejected');
        }
    }
}
$changed = $base;
unset($changed['movement_date']);
try {
    $method->invoke($service, $changed, 0);
    throw new RuntimeException('[FAIL] missing movement_date accepted');
} catch (SifException $error) {
    $check($error->getCode() === 422, 'missing movement date rejected');
}
echo "UC025 SIF signed row boundary: $passed PASS / 0 FAIL (no DB)\n";
