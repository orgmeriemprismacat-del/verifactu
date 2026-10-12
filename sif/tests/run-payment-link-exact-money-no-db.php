<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Unit\PaymentLinkExactMoneyTest;

$test = new PaymentLinkExactMoneyTest();
$passed = 0; $failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(),'test')) continue;
    try {
        $method->invoke($test);
        $passed++;
        echo '[PASS] ' . $method->getName() . PHP_EOL;
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR,'[FAIL] ' . $method->getName() . ': '.get_class($error).PHP_EOL);
    }
}
echo json_encode(['suite'=>'PAYMENT_LINK_EXACT_MONEY','passed'=>$passed,'failed'=>$failed,
    'mysql_executed'=>false],JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed===0 && $passed>0 ? 0 : 1);
