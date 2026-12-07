<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$suite = new \Prisma\Sif\Tests\Unit\InvoiceBeforePaymentHttpInputValidatorTest();
$passed = 0;
foreach (get_class_methods($suite) as $method) {
    if (!str_starts_with($method, 'test')) continue;
    $suite->$method();
    $passed++;
    echo "[PASS] {$method}\n";
}
if ($passed === 0) throw new RuntimeException('No HTTP validator unit tests executed');
echo "UC-069 HTTP validator unit methods: {$passed} PASS / 0 FAIL (no DB/network)\n";
