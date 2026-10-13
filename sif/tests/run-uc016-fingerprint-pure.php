<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\GroupParticipantChangeFingerprintTest();
$pass = 0; $fail = 0;
foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->getName(), 'test')) continue;
    try { $method->invoke($test); ++$pass; }
    catch (Throwable $e) { ++$fail; fwrite(STDERR, "[FAIL] {$method->getName()}: {$e->getMessage()}\n"); }
}
echo "UC016 fingerprint pure: {$pass} PASS / {$fail} FAIL\n";
exit($pass > 0 && $fail === 0 ? 0 : 1);
