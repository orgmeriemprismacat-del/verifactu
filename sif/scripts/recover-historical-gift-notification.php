<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\GiftHistoricalNotificationRecoveryService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

try {
    $options = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (!preg_match('/^--(uuid|reviewer|evidence-sha256|confirm)=(.+)$/D', $arg, $m)
            || isset($options[$m[1]])) {
            throw new InvalidArgumentException();
        }
        $options[$m[1]] = $m[2];
    }
    foreach (['uuid', 'reviewer', 'evidence-sha256'] as $required) {
        if (!isset($options[$required])) {
            throw new InvalidArgumentException();
        }
    }
    if (isset($options['confirm']) && $options['confirm'] !== 'SUPERSEDE_REVIEWED_UNSENT_NOTICE') {
        throw new InvalidArgumentException();
    }
} catch (Throwable) {
    fwrite(STDERR, "Usage: php recover-historical-gift-notification.php --uuid=UUID --reviewer=OPERATOR --evidence-sha256=HASH [--confirm=SUPERSEDE_REVIEWED_UNSENT_NOTICE]\n");
    exit(2);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $env = $config['env'] ?? null;
    if ($env !== getenv('SIF_ENV') || !in_array($env, ['development', 'test', 'preproduction'], true)) {
        throw new RuntimeException();
    }
    $service = new GiftHistoricalNotificationRecoveryService(
        new NotificationOutboxRepository(new UuidGenerator()),
        new SifAuditEventRepository()
    );
    // The operator must independently verify absence of legacy/SMTP delivery,
    // message necessity and authorization; the hash identifies reviewed evidence.
    // Preview by default. This command never invokes SMTP.
    $report = $service->recover(
        ConnectionFactory::make($config),
        ConnectionFactory::makeLegacy($config),
        $options['uuid'],
        $options['reviewer'],
        $options['evidence-sha256'],
        $env,
        isset($options['confirm'])
    );
    echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "Historical recipient recovery unavailable; inspect original, replacement, audit and private evidence before retrying.\n");
    exit(1);
}
