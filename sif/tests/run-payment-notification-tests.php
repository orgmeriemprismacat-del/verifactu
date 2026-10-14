<?php

declare(strict_types=1);

/**
 * Isolated MySQL notification contract test selection.
 * No SMTP socket or real email sender is instantiated.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Support\TestDatabase;

$files = [
    'Integration/NotificationOutboxDeliveryServiceTest.php',
    'Integration/GiftPaymentNotificationServiceTest.php',
    'Integration/GiftReservationNotificationServiceTest.php',
    'Integration/GiftRedemptionNotificationBundleServiceTest.php',
    'Integration/PrivatePaymentNotificationWorkerTest.php',
    'Integration/NotificationManualAcceptanceReconciliationServiceTest.php',
];

try {
    foreach (['pdo_mysql', 'openssl', 'mbstring'] as $ext) {
        if (!extension_loaded($ext)) {
            throw new RuntimeException('Missing PHP extension ' . $ext);
        }
    }
    $lockDb = TestDatabase::connect();
    $lockName = 'sif_tests:' . $lockDb->query('SELECT DATABASE()')->fetchColumn();
    $stmt = $lockDb->prepare('SELECT GET_LOCK(?, 0)');
    $stmt->execute([$lockName]);
    if ((int) $stmt->fetchColumn() !== 1) {
        throw new RuntimeException('Another SIF test suite is running');
    }
    TestDatabase::fresh();
} catch (Throwable $error) {
    fwrite(STDERR, '[INFRASTRUCTURE FAIL] ' . $error->getMessage() . PHP_EOL);
    exit(2);
}

foreach ($files as $relative) {
    $file = __DIR__ . '/' . $relative;
    if (!is_file($file)) {
        fwrite(STDERR, "[MISSING TEST] $relative\n");
        exit(2);
    }
    require_once $file;
}

$passed = 0;
$failed = 0;
foreach (get_declared_classes() as $class) {
    if (!str_starts_with($class, 'Prisma\\Sif\\Tests\\Integration\\')
        || !str_ends_with($class, 'Test')) {
        continue;
    }
    $ref = new ReflectionClass($class);
    if ($ref->isAbstract()) {
        continue;
    }
    $suite = $ref->newInstance();
    foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($suite);
            echo '[PASS] ', $class, '::', $method->getName(), PHP_EOL;
            $passed++;
        } catch (Throwable $error) {
            echo '[FAIL] ', $class, '::', $method->getName(), ': ',
                $error::class, ' ', $error->getMessage(), PHP_EOL;
            $failed++;
        }
    }
}
echo "Notification tests: {$passed} PASS / {$failed} FAIL\n";
exit($passed > 0 && $failed === 0 ? 0 : 1);
