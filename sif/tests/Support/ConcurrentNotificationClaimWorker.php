<?php

declare(strict_types=1);

/**
 * Synthetic concurrent outbox claimant; no SMTP adapter and no real sending.
 * Parent test owns the isolated sif_test* database and starts two processes.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/bootstrap.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Tests\Support\TestDatabase;

$barrier = (string) ($argv[1] ?? '');
$uuid = (string) ($argv[2] ?? '');
$name = (string) ($argv[3] ?? '');
if (!is_dir($barrier)
    || preg_match('/^[a-f0-9-]{36}$/iD', $uuid) !== 1
    || !in_array($name, ['A', 'B'], true)) {
    fwrite(STDERR, "Invalid concurrency worker input\n");
    exit(2);
}
try {
    $db = TestDatabase::connect();
    file_put_contents($barrier . '/ready-' . $name, 'ready');
    $deadline = microtime(true) + 15;
    while (!is_file($barrier . '/go')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Concurrent claim barrier timed out');
        }
        usleep(10000);
    }
    $claim = (new NotificationOutboxDeliveryService(new UuidGenerator()))
        ->claim($db, $uuid);
    echo json_encode([
        'worker' => $name,
        'should_send' => (bool) $claim['should_send'],
        'reason' => (string) $claim['reason'],
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, 'Concurrent claim failed: ' . get_class($error) . PHP_EOL);
    exit(1);
}
