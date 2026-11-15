<?php

declare(strict_types=1);

/**
 * Comvive no-argument AEAT incident mail worker. Always OFF until explicitly
 * enabled; no HTTP endpoint, no direct AEAT traffic and no payment/fiscal writes.
 *
 * php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-aeat-incident-mail.php
 * php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-aeat-incident-mail.php --dry-run
 *
 * In DEV SMTP is always redirected to SIF_DEV_SMTP_TEST_RECIPIENT, as enforced
 * by the shared private NotificationPhpMailerTransport.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$args = array_slice($argv ?? ($_SERVER['argv'] ?? []), 1);
if ($args !== [] && $args !== ['--dry-run']) {
    fwrite(STDERR, "AEAT_INCIDENT_MAIL_INVALID_ARGUMENTS\n");
    exit(2);
}
$dryRun = $args === ['--dry-run'];

try {
    require dirname(__DIR__) . '/src/autoload.php';
    $config = require dirname(__DIR__) . '/config/sif.php';

    $environment = (string) ($config['env'] ?? '');
    if (!$dryRun) {
        if (getenv('SIF_AEAT_INCIDENT_MAIL_ENABLED') !== '1') {
            echo json_encode(['ok' => true, 'status' => 'DISABLED'], JSON_THROW_ON_ERROR), PHP_EOL;
            exit(0);
        }
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
            || !in_array($environment, ['development', 'preproduction', 'production'], true)) {
            throw new \RuntimeException('AEAT incident SMTP cannot be enabled here');
        }
        if (in_array($environment, ['preproduction', 'production'], true)
            && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') {
            throw new \RuntimeException('AEAT incident mail release gate is closed');
        }
    }

    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $transport = $dryRun ? null : new \Prisma\Sif\Service\NotificationPhpMailerTransport([
        'env' => $environment,
        'host' => getenv('SIF_SMTP_HOST') ?: '',
        'port' => getenv('SIF_SMTP_PORT') ?: '587',
        'security' => getenv('SIF_SMTP_ENCRYPTION') ?: 'tls',
        'username' => getenv('SIF_SMTP_USERNAME') ?: '',
        'password' => getenv('SIF_SMTP_PASSWORD') ?: '',
        'from_email' => getenv('SIF_SMTP_FROM_EMAIL') ?: '',
        'from_name' => getenv('SIF_SMTP_FROM_NAME') ?: 'SIF PrisMa',
        'reply_to' => 'suport.informatic@prisma.cat',
        'timeout_seconds' => getenv('SIF_SMTP_TIMEOUT') ?: '15',
        'dev_test_recipient' => getenv('SIF_DEV_SMTP_TEST_RECIPIENT') ?: '',
    ]);
    $worker = new \Prisma\Sif\Service\AeatIncidentMailNotifier(
        $db,
        new \Prisma\Sif\Repository\NotificationOutboxRepository(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        $transport,
        $environment
    );
    $plan = $worker->planBatch(25, $dryRun);
    $closures = $plan['ok'] ? $worker->planResolvedBatch(25, $dryRun)
        : ['ok' => false, 'results' => []];
    $send = $plan['ok'] && $closures['ok']
        ? $worker->deliverBatch(100, !$dryRun)
        : ['ok' => false, 'results' => []];

    // Operational machine output only. Never echo SMTP errors, recipient
    // addresses, certificates, XML, invoice payloads or credentials.
    echo json_encode([
        'ok' => ($plan['ok'] && $closures['ok'] && $send['ok']),
        'mode' => $dryRun ? 'DRY_RUN' : 'SMTP',
        'planned' => count($plan['results']),
        'resolved_planned' => count($closures['results']),
        'delivery_checked' => count($send['results']),
        'plan' => $plan['results'],
        'resolutions' => $closures['results'],
        'delivery' => $send['results'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(($plan['ok'] && $closures['ok'] && $send['ok']) ? 0 : 1);
} catch (\Throwable) {
    fwrite(STDERR, "AEAT_INCIDENT_MAIL_WORKER_BLOCKED_CHECK_PRIVATE_EVIDENCE\n");
    exit(1);
}
