<?php

declare(strict_types=1);

/**
 * Private one-notice UC-002 consumer. Read-only dry-run unless --send is
 * explicitly requested with TWO environment opt-ins. DEV SMTP goes to QA.
 * Never processes COURSE_PAYMENT_CONFIRMED, PACK, GRUP or GIFT templates.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\ManualCourseReceiptDeliveryWorker;
use Prisma\Sif\Service\ManualCourseReceiptMailComposer;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\Uc002ManualNoticeWebReader;

$args = array_slice($argv, 1);
$send = count($args) === 2 && $args[1] === '--send';
if ($send) {
    array_pop($args);
}
if (count($args) !== 1
    || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $args[0]) !== 1) {
    fwrite(STDERR, "Usage: php process-uc002-manual-receipt-notice.php UUID_NOTIFICATION [--send]\n");
    exit(2);
}

$env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
if (!in_array($env, ['development', 'test', 'preproduction'], true)) {
    fwrite(STDERR, "Manual receipt notification consumer unavailable in this environment.\n");
    exit(2);
}
if ($send && ($env !== 'development'
    || getenv('SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED') !== '1'
    || getenv('SIF_UC002_MANUAL_RECEIPT_SMTP_ENABLED') !== '1')) {
    fwrite(STDERR, "Manual receipt SMTP blocked; private DEV two-step authorization required.\n");
    exit(2);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    $web = Uc002ManualNoticeWebReader::connect($env, $sif, $config);
    $actualSif = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
    $actualWeb = (string) $web->query('SELECT DATABASE()')->fetchColumn();
    $expected = match ($env) {
        'development' => [(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev'), (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')],
        'preproduction' => ['sif_pre', 'web_pre'],
        'test' => ['sif_test_uc002_notice', 'sif_test_uc002_notice_web'],
    };
    if ($actualSif !== $expected[0] || $actualWeb !== $expected[1]) {
        throw new RuntimeException('Manual receipt notification database pair not verified');
    }

    $transport = $send
        ? new NotificationPhpMailerTransport([
            'env' => $env,
            'host' => (string) getenv('SIF_SMTP_HOST'),
            'username' => (string) getenv('SIF_SMTP_USERNAME'),
            'password' => (string) getenv('SIF_SMTP_PASSWORD'),
            'from_email' => (string) getenv('SIF_SMTP_FROM_EMAIL'),
            'from_name' => (string) (getenv('SIF_SMTP_FROM_NAME') ?: 'Secretaria PrisMa'),
            'reply_to' => (string) getenv('SIF_SMTP_REPLY_TO'),
            'port' => (int) (getenv('SIF_SMTP_PORT') ?: 587),
            'security' => (string) (getenv('SIF_SMTP_ENCRYPTION') ?: 'tls'),
            'dev_test_recipient' => (string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'),
        ])
        : null;
    $worker = new ManualCourseReceiptDeliveryWorker(
        new NotificationOutboxDeliveryService(new UuidGenerator()),
        new ManualCourseReceiptMailComposer(),
        $transport
    );

    $result = $worker->processOne($sif, $web, strtolower($args[0]), $send);
    $result['mode'] = $send ? 'DEV_QA_SMTP' : 'INSPECT_ONLY';
    $result['ok'] = in_array($result['status'] ?? '', [
        'SIMULATED_READY', 'SENT', 'SENDING', 'FAILED', 'CANCELLED',
    ], true);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($result['ok'] ? 0 : 3);
} catch (Throwable $error) {
    // Never emit addresses, SQL, configuration or SMTP passwords.
    fwrite(STDERR, 'UC002 manual receipt consumer blocked or failed ('
        . str_replace('\\', '.', $error::class) . ").\n");
    exit(1);
}
