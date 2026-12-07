<?php
declare(strict_types=1);

/**
 * UC-063: execute the actual private parsers from the full service class.
 * No constructor, PDO query, schema, bank or economic side-effect is run.
 * Keep these gates in the owning branches; do not duplicate their service.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPaymentIntentService;

$service = (new ReflectionClass(RedsysPaymentIntentService::class))->newInstanceWithoutConstructor();
$order = new ReflectionMethod(RedsysPaymentIntentService::class, 'dsOrder');
$idpag = new ReflectionMethod(RedsysPaymentIntentService::class, 'optionalPositiveInt');
$passed = 0;
$failed = 0;
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$passed : ++$failed;
};
foreach (['1234', '1234A', '1234abcdef12', '0000'] as $value) {
    $check('literal DS_ORDER accepted ' . $value, $order->invoke($service, $value) === $value);
}
foreach ([1234, true, false, 1234.0, null, [], new stdClass(), ' 1234', '1234 ', 'abc', '123',
    '1234abcdefgh9', '１２３４'] as $value) {
    $invalid = false;
    try { $order->invoke($service, $value); }
    catch (SifException $e) { $invalid = $e->getCode() === 422; }
    $check('nonliteral DS_ORDER rejected ' . get_debug_type($value), $invalid);
}
foreach ([null, ''] as $value) {
    $check('legacy optional IDPAG absent ' . get_debug_type($value), $idpag->invoke($service, $value) === null);
}
foreach ([1, '1', 42, '42', PHP_INT_MAX, (string) PHP_INT_MAX] as $value) {
    $check('canonical IDPAG ' . get_debug_type($value), $idpag->invoke($service, $value) === (int) $value);
}
foreach ([true, false, 1.0, 42.5, 0, '0', '042', ' 42', '42 ', '+42', '-42',
    '1e2', [], new stdClass(), (string) PHP_INT_MAX . '0', '9223372036854775808'] as $value) {
    $invalid = false;
    try { $idpag->invoke($service, $value); }
    catch (SifException $e) { $invalid = $e->getCode() === 422; }
    $check('noncanonical IDPAG rejected ' . get_debug_type($value), $invalid);
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed === 41 ? 0 : 1);
