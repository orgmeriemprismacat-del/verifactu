<?php

declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Assert.php';
require __DIR__ . '/Unit/LegacyUsocSnapshotRepositoryTest.php';
$target = new \Prisma\Sif\Tests\Unit\LegacyUsocSnapshotRepositoryTest();
$passed=$failed=0;
foreach ((new ReflectionClass($target))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try {$method->invoke($target); ++$passed;}
    catch (Throwable $error) {++$failed; echo '[FAIL] '.$method->getName().': '.$error->getMessage().PHP_EOL;}
}
echo "UC019 entity unit: {$passed} PASS / {$failed} FAIL\n";
exit($failed===0 && $passed===12 ? 0 : 1);
