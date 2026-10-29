<?php

declare(strict_types=1);

// Private CLI only; never place under sif/public/ or expose over HTTP.
// Reads a single SIF outbox row and bounded attempt metadata without SMTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\NotificationOutboxStatusInspector;

if (count($argv) !== 2
    || !NotificationOutboxStatusInspector::validUuid((string) $argv[1])) {
    fwrite(STDERR, "Usage: inspect-notification-outbox.php UUID_NOTIFICATION\n");
    exit(2);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $snapshot = (new NotificationOutboxStatusInspector())->inspect(
        $db, (string) $argv[1]
    );
    if ($snapshot === null) {
        echo json_encode(
            ['ok' => false, 'status' => 'NOT_FOUND'],
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ), PHP_EOL;
        exit(1);
    }

    echo json_encode(
        ['ok' => true] + $snapshot,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ), PHP_EOL;
    exit(0);
} catch (\Throwable $error) {
    // Intentionally omit connection strings, payloads, email and provider data.
    error_log('UC058_NOTIFICATION_INSPECTION_FAILED ' . get_class($error));
    echo '{"ok":false,"status":"ERROR","error_code":"UC058_NOTIFICATION_INSPECTION_FAILED"}',
        PHP_EOL;
    exit(1);
}
