<?php

declare(strict_types=1);

/**
 * Private UC-002 opt-in notice queue. Inspect-only by default.
 *
 * No payment, invoice, SMTP or legacy WEB write is reachable from this script.
 * A queue retry uses the same UUID_PAYMENT idempotency key, never a new charge.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\ManualCourseReceiptNoticeService;
use Prisma\Sif\Service\Uc002ManualNoticeWebReader;

$args = array_slice($argv, 1);
$apply = false;
if (count($args) === 2 && $args[1] === '--enqueue') {
    $apply = true;
    array_pop($args);
}
if (count($args) !== 1
    || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $args[0])) {
    fwrite(STDERR, "Usage: php queue-uc002-manual-receipt-notice.php UUID_PAYMENT [--enqueue]\n");
    exit(2);
}

$env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
if (!in_array($env, ['development', 'test', 'preproduction'], true)) {
    fwrite(STDERR, "UC002 manual notice queue is prohibited in this environment.\n");
    exit(2);
}
if ($apply && (string) getenv('SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED') !== '1') {
    fwrite(STDERR, "UC002 notice enqueue disabled; explicit private opt-in required.\n");
    exit(2);
}

try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $sif = ConnectionFactory::make($config);
    \Prisma\Sif\Service\PaymentCliReportAudit::start($sif, $config, 'queue-uc002-manual-receipt-notice', 'EXPORT');
    // Must be a WEB reader, never the SIF writer or INTRANET DB.
    $web = Uc002ManualNoticeWebReader::connect($env, $sif, $config);
    $actualSif = (string) $sif->query('SELECT DATABASE()')->fetchColumn();
    $actualWeb = (string) $web->query('SELECT DATABASE()')->fetchColumn();
    $expected = match ($env) {
        'development' => ['sif_dev', 'web_dev'],
        'preproduction' => ['sif_pre', 'web_pre'],
        'test' => ['sif_test_uc002_notice', 'sif_test_uc002_notice_web'],
    };
    if ($actualSif !== $expected[0] || $actualWeb !== $expected[1]) {
        throw new RuntimeException('UC002 manual notice: SIF/WEB database pair not verified');
    }
    $service = new ManualCourseReceiptNoticeService(
        new NotificationOutboxRepository(new UuidGenerator())
    );
    $uuid = strtolower($args[0]);

    $result = $apply
        ? $service->queue($sif, $web, $uuid)
        : $service->preview($sif, $web, $uuid);

    $response = $apply ? [
        'ok' => true,
        'action' => 'ENQUEUED_NOT_SENT',
        'uuid_payment' => $uuid,
        'uuid_notification' => $result['uuid_notification'],
        'status' => $result['status'],
        'idempotency_reused' => $result['idempotency_reused'],
    ] : [
        'ok' => true,
        'action' => 'INSPECT_ONLY',
        'uuid_payment' => $uuid,
        'template_code' => $result['template_code'],
        'recipient_type' => $result['recipient_type'],
        'uuid_factura' => $result['uuid_factura'],
        'idempotency_key' => $result['idempotency_key'],
    ];
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    // Do not leak credentials, SQL, email address or source data in CLI logs.
    fwrite(STDERR, "UC002 manual notice: blocked or failed ("
        . str_replace('\\', '.', $error::class) . ").\n");
    exit(1);
}
