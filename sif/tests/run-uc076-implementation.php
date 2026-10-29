<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$class = Prisma\Sif\Tests\Unit\FiscalSubsanationWorkflowTest::class;
$instance = new $class();
$pass = $fail = 0;
foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->name, 'test')) continue;
    try {
        $method->invoke($instance);
        echo "[PASS] $method->name\n";
        $pass++;
    } catch (Throwable $e) {
        echo "[FAIL] $method->name: {$e->getMessage()}\n";
        $fail++;
    }
}
echo "UC076 implementation: $pass PASS / $fail FAIL; SQLite memory fixture, no MySQL/HTTP/AEAT\n";
exit($fail > 0 || $pass === 0 ? 1 : 0);
