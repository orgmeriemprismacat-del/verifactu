<?php
declare(strict_types=1);

// Offline UC-011 WEB/SIF bridge checks; never connects to MySQL.
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Unit\WebSifInvoiceBridgePlannerTest;

$test = new WebSifInvoiceBridgePlannerTest();
$passed = 0;
$failed = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) {
        continue;
    }
    try {
        $method->invoke($test);
        echo '[PASS] ' . $method->getName() . PHP_EOL;
        $passed++;
    } catch (Throwable $error) {
        fwrite(STDERR, '[FAIL] ' . $method->getName() . ': '
            . get_class($error) . PHP_EOL);
        $failed++;
    }
}
echo json_encode([
    'suite'=>'UC011_WEB_SIF_GROUP_BRIDGE_OFFLINE',
    'passed'=>$passed,'failed'=>$failed,
    'mysql_executed'=>false,'ftp_executed'=>false,
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
