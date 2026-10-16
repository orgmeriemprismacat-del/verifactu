<?php

declare(strict_types=1);

// UC-047 focused execution of the actual versioned tests. No SQL connection,
// bootstrap, extracted method body or replacement production class is used.
spl_autoload_register(static function (string $class): void {
    foreach ([
        'Prisma\\Sif\\Tests\\' => __DIR__ . '/',
        'Prisma\\Sif\\' => dirname(__DIR__) . '/src/',
    ] as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $path = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($path)) {
                require_once $path;
            }
            return;
        }
    }
});

$classes = [
    Prisma\Sif\Tests\Integration\RedsysLegacySyncingProcessorTest::class,
    Prisma\Sif\Tests\Integration\GiftLegacySyncProjectionTest::class,
    Prisma\Sif\Tests\Unit\RedsysLegacySyncingProcessorCourseTest::class,
];
$passed = $failed = 0;
foreach ($classes as $class) {
    $instance = new $class();
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        $name = $class . '::' . $method->getName();
        try {
            $method->invoke($instance);
            echo "[PASS] {$name}\n";
            $passed++;
        } catch (Throwable $error) {
            fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
            $failed++;
        }
    }
}
echo "UC-047 focused no-DB: {$passed} PASS / {$failed} FAIL\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
