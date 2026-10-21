<?php

declare(strict_types=1);

// UC-002 manual receipt notification handoff. It NEVER registers a payment.
// No public cutover by flag: this explicit 503 remains until HTTP/ACL/HMAC,
// schema, recipient, SMTP and operational acceptance is independently approved.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode([
    'ok' => false,
    'status' => 'UNAVAILABLE',
    'notification_queued' => false,
    'message' => 'L’enviament de rebuts manuals està pendent de validació.',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\ManualCourseReceiptNoticeService;
use Prisma\Sif\Service\Uc002ManualNoticeWebReader;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

try {
    $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
    if (!in_array($environment, ['development', 'test', 'preproduction'], true)
        || (string) getenv('SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED') !== '1') {
        throw SifException::unavailable('Manual receipt notice handoff is disabled');
    }

    $body = file_get_contents('php://input', false, null, 0, 2049);
    if (!is_string($body) || strlen($body) > 2048) {
        throw SifException::validation('Invalid manual receipt notice request size');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $body, 'POST', '/api/payments/manual-notice.php');

    $roles = array_values(array_unique(array_filter(array_map(
        static fn(mixed $v): string => strtoupper(trim((string) $v)),
        (array) ($actor['roles'] ?? [])
    ))));
    $allowed = array_values(array_unique(array_filter(array_map(
        static fn(mixed $v): string => strtoupper(trim((string) $v)),
        (array) ($config['payments']['write_roles'] ?? [])
    ))));
    if ($allowed === [] || array_intersect($roles, $allowed) === []) {
        throw SifException::forbidden('Manual receipt notice requires payment write role');
    }

    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0])) !== 'application/json') {
        throw SifException::validation('Manual receipt notice requires JSON');
    }
    try {
        $payload = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        throw SifException::validation('Invalid manual receipt notice JSON');
    }
    if (!is_array($payload) || !str_starts_with(ltrim($body), '{')
        || array_keys($payload) !== ['uuid_payment']
        || !is_string($payload['uuid_payment'])) {
        throw SifException::validation('Manual receipt notice accepts only payment UUID');
    }
    $uuidPayment = strtolower(trim($payload['uuid_payment']));
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuidPayment) !== 1) {
        throw SifException::validation('Invalid manual receipt payment UUID');
    }

    $web = Uc002ManualNoticeWebReader::connect($environment, $db, $config);
    $names = [
        (string) $db->query('SELECT DATABASE()')->fetchColumn(),
        (string) $web->query('SELECT DATABASE()')->fetchColumn(),
    ];
    $expected = match ($environment) {
        'development' => ['sif_dev', 'web_dev'],
        'preproduction' => ['sif_pre', 'web_pre'],
        'test' => ['sif_test_uc002_notice', 'sif_test_uc002_notice_web'],
    };
    if ($names !== $expected) {
        throw SifException::conflict('Manual notice SIF/WEB database pair is not verified');
    }

    $notice = (new ManualCourseReceiptNoticeService(
        new NotificationOutboxRepository(new UuidGenerator())
    ))->queue($db, $web, $uuidPayment);
    JsonResponse::send([
        'ok' => true,
        'notification_queued' => true,
        'uuid_payment' => $uuidPayment,
        'uuid_notification' => $notice['uuid_notification'],
        'notice_status' => $notice['status'],
        'idempotency_reused' => $notice['idempotency_reused'],
        'mail_sent' => false,
    ]);
} catch (\Throwable $error) {
    $status = $error instanceof SifException
        && in_array($error->getCode(), [400, 401, 403, 404, 409, 422, 503], true)
        ? $error->getCode() : 502;
    JsonResponse::send([
        'ok' => false,
        'notification_queued' => false,
        'error' => $status >= 500
            ? 'Manual receipt notice is unavailable'
            : 'Manual receipt notice requires review or an authorized request',
    ], $status);
}
