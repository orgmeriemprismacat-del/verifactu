<?php
declare(strict_types=1);

/**
 * UC-063 / owner UC-116: invoke the real full-course service's private
 * enrollment parser without constructing commercial dependencies.
 * This is type/identity validation, not a live checkout or MySQL test.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;

$service = (new ReflectionClass(RedsysCoursePaymentIntentService::class))
    ->newInstanceWithoutConstructor();
$parser = new ReflectionMethod(RedsysCoursePaymentIntentService::class, 'positiveInt');
$pass = 0;
$fail = 0;
$check = static function (string $name, bool $okay) use (&$pass, &$fail): void {
    echo ($okay ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $okay ? ++$pass : ++$fail;
};
foreach ([1, '1', 42, '42', PHP_INT_MAX, (string) PHP_INT_MAX] as $value) {
    $check('valid IDPAG ' . get_debug_type($value),
        $parser->invoke($service, $value, 'IDPAG') === (int) $value);
}
foreach ([true, false, 42.0, 42.5, 0, '0', '042', ' 42', '42 ', '+42', '-42',
    '1e2', [], new stdClass(), (string) PHP_INT_MAX . '0', '9223372036854775808',
    null, ''] as $value) {
    $rejected = false;
    try { $parser->invoke($service, $value, 'IDPAG'); }
    catch (SifException $e) { $rejected = $e->getCode() === 422; }
    $check('invalid IDPAG ' . get_debug_type($value), $rejected);
}
echo $pass . ' passed, ' . $fail . ' failed' . PHP_EOL;
exit($fail === 0 && $pass === 24 ? 0 : 1);
