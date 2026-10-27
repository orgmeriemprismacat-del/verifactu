<?php

declare(strict_types=1);

// Private signed UC-049 manual DEV QA sender. Queues only; UC-058 worker
// subsequently sends to the privately configured TEST inbox, never clients.
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\NotificationMailComposer;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\NotificationPhpMailerTransport;
use Prisma\Sif\Service\PrivatePaymentNotificationWorker;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\Uc049DevQaSendRequest;
use Prisma\Sif\Service\Uc049DevQaSendService;
use Prisma\Sif\Service\Uc049FiscalContactEvidenceReader;
use Prisma\Sif\Service\Uc049InvoiceEmailPreflight;
use Prisma\Sif\Service\Uc049InvoiceMailInspectionService;
use Prisma\Sif\Service\Uc049PreviewAuditService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

try {
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
} catch (\Throwable) {
    JsonResponse::send(['ok' => false, 'status' => 'UNAVAILABLE'], 503);
    return;
}
// Not a production fiscal-recipient authority. Never downgrade this gate
// to opt-in flags or a browser-selected target email.
if (getenv('SIF_ENV') !== 'development') {
    JsonResponse::send(['ok' => false, 'status' => 'UNAVAILABLE'], 503);
    return;
}
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'status' => 'METHOD_NOT_ALLOWED'], 405);
    return;
}
$contentType = trim((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD', $contentType) !== 1) {
    JsonResponse::send(['ok' => false, 'status' => 'INVALID_MEDIA_TYPE'], 415);
    return;
}
$raw = file_get_contents('php://input', false, null, 0, 8193);
if (!is_string($raw) || strlen($raw) > 8192) {
    JsonResponse::send(['ok' => false, 'status' => 'INVALID_BODY_SIZE'], 413);
    return;
}

try {
    try {
        $payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        throw SifException::validation('UC049 invalid send JSON');
    }
    if (!is_array($payload) || array_is_list($payload)) {
        throw SifException::validation('UC049 send JSON object required');
    }
    $command = Uc049DevQaSendRequest::parse($payload);
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development') {
        throw SifException::unavailable('UC049 QA configuration environment mismatch');
    }
    $roles = $config['invoice_query']['full_read_roles'] ?? null;
    if (!is_array($roles) || $roles === []) {
        throw SifException::forbidden('UC049 no fiscal full-read roles');
    }
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $raw, 'POST', '/api/notifications/uc049-send-dev.php'
    );
    $actor = (new InternalInvoiceScopeResolver($roles))->resolve($actor);
    $docRoot = (string) ($config['documents']['root'] ?? '');
    $inspection = new Uc049InvoiceMailInspectionService(
        $db, new DocumentAccessRepository(), new InvoiceReadRepository(),
        new PrivateDocumentStore(
            $docRoot, (int) ($config['documents']['max_bytes'] ?? 20971520)
        ),
        new Uc049InvoiceEmailPreflight(), null,
        new Uc049FiscalContactEvidenceReader()
    );
    $preview = new Uc049PreviewAuditService(
        $db, new DocumentAccessRepository(),
        new FiscalDocumentAccessRepository(new UuidGenerator()),
        $inspection
    );
    // Check private SMTP configuration before creating any new outbox row.
    // No browser-supplied recipient and no fallback to production addresses.
    $transport = new NotificationPhpMailerTransport([
        'env' => (string) ($config['env'] ?? ''),
        'host' => getenv('SIF_SMTP_HOST') ?: '',
        'port' => getenv('SIF_SMTP_PORT') ?: '587',
        'security' => getenv('SIF_SMTP_ENCRYPTION') ?: 'tls',
        'username' => getenv('SIF_SMTP_USERNAME') ?: '',
        'password' => getenv('SIF_SMTP_PASSWORD') ?: '',
        'from_email' => getenv('SIF_SMTP_FROM_EMAIL') ?: '',
        'from_name' => getenv('SIF_SMTP_FROM_NAME') ?: 'Secretaria PrisMa',
        'reply_to' => getenv('SIF_SMTP_REPLY_TO') ?: '',
        'timeout_seconds' => getenv('SIF_SMTP_TIMEOUT') ?: '15',
        'dev_test_recipient' => getenv('SIF_DEV_SMTP_TEST_RECIPIENT') ?: '',
    ]);
    $result = (new Uc049DevQaSendService(
        $preview,
        new NotificationOutboxRepository(new UuidGenerator()),
        new SifAuditEventRepository(new UuidGenerator())
    ))->queue($db, $actor, $command);

    // The producer has ALREADY committed. Reuse UC-058's claim, two
    // private-PDF revalidations, SMTP and delivery-attempt ACK. This same
    // message cannot be sent twice on HTTP retry, crash or SMTP uncertainty.
    // The QA composer does not use legacy WEB PDO: SIF serves both slots.
    $worker = new PrivatePaymentNotificationWorker(
        new NotificationOutboxDeliveryService(new UuidGenerator()),
        new NotificationMailComposer(),
        $transport
    );
    $delivery = $worker->processOne(
        $db, $db, $result['uuid_notification'], $docRoot, true
    );
    $deliveryStatus = (string) ($delivery['status'] ?? 'REVIEW_REQUIRED');
    $delivered = $deliveryStatus === 'SENT';

    // Never equate a transport timeout or missing ACK with confirmed SENT.
    // No PDF, email, fiscal UUID/hash, address, signed URL or token in HTTP.
    JsonResponse::send([
        'ok' => true,
        'status' => $deliveryStatus,
        'uuid_notification' => $result['uuid_notification'],
        'idempotency_reused' => $result['idempotency_reused'],
        'delivery_scope' => 'DEV_QA_REDIRECT_ONLY',
        'real_recipient_authorized' => false,
    ], $delivered ? 200 : 202);
} catch (\Throwable $error) {
    $status = $error instanceof SifException ? (int) $error->getCode() : 503;
    if (!in_array($status, [401, 403, 404, 409, 422, 503], true)) {
        $status = 503;
    }
    JsonResponse::send(['ok' => false, 'status' => 'UC049_SEND_UNAVAILABLE'], $status);
}
